<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Copy;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\PenaltyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Repository\CirculationRepository;
use App\Service\CirculationException;
use App\Service\CirculationTransaction;
use App\Service\LoanService;
use App\Service\PenaltyService;
use App\Service\ReservationService;
use App\Service\TransferService;
use App\Tests\Support\CirculationScenario;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

final class CirculationTest extends KernelTestCase
{
    private CirculationScenario $scenario;
    private MockClock $clock;
    private EntityManagerInterface $manager;
    private LoanService $loans;
    private ReservationService $reservations;
    private TransferService $transfers;
    private PenaltyService $penalties;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->clock = new MockClock('2026-12-02T10:00:00+00:00');
        $this->connectServices();
        $this->scenario = new CirculationScenario($this->manager, self::getContainer()->get(UserPasswordHasherInterface::class), $this->clock->now(), 1);
    }

    protected function tearDown(): void
    {
        if (isset($this->scenario)) {
            $this->scenario->clean($this->manager->getConnection());
        }
        parent::tearDown();
    }

    private function connectServices(bool $reset = false): void
    {
        $doctrine = self::getContainer()->get('doctrine');
        $this->manager = $reset ? $doctrine->resetManager() : $doctrine->getManager();
        $transaction = new CirculationTransaction($this->manager);
        $repository = new CirculationRepository($this->manager);
        $this->reservations = new ReservationService($transaction, $this->manager, $repository, $this->clock);
        $this->penalties = new PenaltyService($transaction, $this->reservations, $this->manager, $this->clock);
        $this->loans = new LoanService($transaction, $this->reservations, $this->penalties, $repository, $this->manager, $this->clock);
        $this->transfers = new TransferService($transaction, $this->reservations, $repository, $this->manager, $this->clock);
    }

    private function reject(callable $operation, string $reason): void
    {
        try {
            $operation();
            self::fail('L’opération aurait dû être refusée.');
        } catch (CirculationException $error) {
            self::assertStringContainsString($reason, $error->getMessage());
        } finally {
            $this->connectServices(true);
        }
    }

    public function testCheckoutSnapshotAndRenewal(): void
    {
        $s = $this->scenario;
        $loan = $this->loans->checkout($s->copies[0]->getId(), $s->members[0]->getId(), $s->staff);
        self::assertEquals($this->clock->now()->modify('+14 days'), $loan->getDueAt());
        self::assertSame(CopyStatus::BORROWED, $loan->getCopy()->getStatus());
        $s->plan->reviseTerms(10, 30, 365);
        $this->manager->flush();
        $loan = $this->loans->renew($loan->getId(), $s->members[0]);
        self::assertEquals($this->clock->now()->modify('+28 days'), $loan->getDueAt());
        self::assertSame(1, $loan->getRenewalCount());
        $return = $this->loans->returnLoan($loan->getId(), $s->sites[1]->getId(), $s->staff);
        self::assertSame(LoanStatus::RETURNED, $return['loan']->getStatus());
        self::assertSame($s->sites[1]->getId(), $return['loan']->getReturnLibrary()->getId());
        self::assertSame(CopyStatus::AVAILABLE, $return['loan']->getCopy()->getStatus());
        self::assertSame(0, $return['lateDays']);
        self::assertNull($return['penalty']);
    }

    public function testExpiredSubscriptionQuotaDoubleLoanAndUnavailableCopy(): void
    {
        $s = $this->scenario;
        $this->reject(fn () => $this->loans->checkout($s->copies[0]->getId(), $s->members[3]->getId(), $s->staff), 'abonnement valide');
        $this->loans->checkout($s->copies[0]->getId(), $s->members[0]->getId(), $s->staff);
        $this->reject(fn () => $this->loans->checkout($s->copies[1]->getId(), $s->members[0]->getId(), $s->staff), 'plafond');
        $this->reject(fn () => $this->loans->checkout($s->copies[0]->getId(), $s->members[1]->getId(), $s->staff), 'état actuel');
        $copy = $this->manager->find(Copy::class, $s->copies[1]->getId());
        $copy->changeStatus(CopyStatus::DAMAGED);
        $this->manager->flush();
        $this->reject(fn () => $this->loans->checkout($s->copies[1]->getId(), $s->members[1]->getId(), $s->staff), 'état actuel');
    }

    public function testFifoReturnHoldExpiryDuplicateAndCancellation(): void
    {
        $s = $this->scenario;
        $edition = $s->editions[0]->getId();
        $site = $s->sites[0]->getId();
        $copy = $s->copies[0]->getId();
        $loan = $this->loans->checkout($copy, $s->members[0]->getId(), $s->staff);
        $first = $this->reservations->reserve($edition, $s->members[1]->getId(), $site, $s->members[1]);
        $second = $this->reservations->reserve($edition, $s->members[2]->getId(), $site, $s->members[2]);
        self::assertEquals($first->getCreatedAt(), $second->getCreatedAt());
        self::assertLessThan($second->getId(), $first->getId());
        $this->reject(fn () => $this->reservations->reserve($edition, $s->members[1]->getId(), $site, $s->staff), 'déjà une réservation');
        $this->reject(fn () => $this->loans->renew($loan->getId(), $s->members[0]), 'réservation');
        $outcome = $this->loans->returnLoan($loan->getId(), $site, $s->staff);
        self::assertSame($first->getId(), $outcome['next']->getId());
        self::assertSame(ReservationStatus::READY, $outcome['next']->getStatus());
        self::assertEquals($this->clock->now()->modify('+72 hours'), $outcome['next']->getExpiresAt());
        $this->reject(fn () => $this->loans->checkout($copy, $s->members[2]->getId(), $s->staff), 'un autre adhérent');

        $this->clock->modify('+72 hours');
        self::assertSame(1, $this->reservations->expireDue());
        self::assertSame(0, $this->reservations->expireDue());
        self::assertSame(ReservationStatus::EXPIRED, $this->manager->find(Reservation::class, $first->getId())->getStatus());
        self::assertSame(ReservationStatus::READY, $this->manager->find(Reservation::class, $second->getId())->getStatus());
        self::assertSame(0, $this->manager->getRepository(Penalty::class)->count(['loan' => $loan->getId()]));
        self::assertSame(ReservationStatus::CANCELLED, $this->reservations->cancel($second->getId(), $s->members[2])->getStatus());
        self::assertSame(CopyStatus::AVAILABLE, $this->manager->find(Copy::class, $copy)->getStatus());
    }

    public function testInterSiteTransferAndPickup(): void
    {
        $s = $this->scenario;
        $destination = $s->sites[1]->getId();
        $copy = $s->copies[0]->getId();
        $reservation = $this->reservations->reserve($s->editions[0]->getId(), $s->members[0]->getId(), $destination, $s->members[0]);
        self::assertSame(ReservationStatus::WAITING, $reservation->getStatus());
        self::assertNull($reservation->getReadyAt());
        $this->reject(fn () => $this->loans->checkout($copy, $s->members[1]->getId(), $s->staff), 'prioritaire');
        $transfer = $this->transfers->request($copy, $destination, $s->staff);
        self::assertSame(TransferStatus::REQUESTED, $transfer->getStatus());
        self::assertSame(ReservationStatus::IN_TRANSFER, $transfer->getReservation()->getStatus());
        self::assertNull($transfer->getReservation()->getExpiresAt());
        $this->reject(fn () => $this->loans->checkout($copy, $s->members[0]->getId(), $s->staff), 'état actuel');
        self::assertSame(TransferStatus::IN_TRANSIT, $this->transfers->send($transfer->getId(), $s->staff)->getStatus());
        $this->clock->modify('+1 day');
        $received = $this->transfers->receive($transfer->getId(), $s->admin);
        self::assertSame($destination, $received->getCopy()->getLibrary()->getId());
        self::assertSame(TransferStatus::RECEIVED, $received->getStatus());
        self::assertEquals($this->clock->now(), $received->getReservation()->getReadyAt());
        self::assertEquals($this->clock->now()->modify('+72 hours'), $received->getReservation()->getExpiresAt());
        $this->loans->checkout($copy, $s->members[0]->getId(), $s->staff);
        self::assertSame(ReservationStatus::COLLECTED, $this->manager->find(Reservation::class, $reservation->getId())->getStatus());
    }

    public function testLateFeeIsPreciseAndCannotBeDuplicated(): void
    {
        $s = $this->scenario;
        $loan = $this->loans->checkout($s->copies[0]->getId(), $s->members[0]->getId(), $s->staff);
        $this->clock->modify('+15 days +1 second');
        $outcome = $this->loans->returnLoan($loan->getId(), $s->sites[0]->getId(), $s->staff);
        self::assertSame(2, $outcome['lateDays']);
        self::assertSame('4.00', $outcome['penalty']->getAmount());
        self::assertSame(PenaltyStatus::PAID, $this->penalties->settle($outcome['penalty']->getId(), $s->staff)->getStatus());
        $this->reject(fn () => $this->loans->returnLoan($loan->getId(), $s->sites[0]->getId(), $s->staff), 'déjà clôturé');
        self::assertSame(1, $this->manager->getRepository(Penalty::class)->count(['loan' => $loan->getId()]));
    }

    public function testLossDamageAndAdminWaiver(): void
    {
        $s = $this->scenario;
        $first = $this->loans->checkout($s->copies[0]->getId(), $s->members[0]->getId(), $s->staff);
        $second = $this->loans->checkout($s->copies[1]->getId(), $s->members[1]->getId(), $s->staff);
        $loss = $this->penalties->declareLoss($first->getId(), $s->staff);
        $damage = $this->penalties->declareDamage($second->getId(), $s->sites[0]->getId(), $s->staff);
        self::assertSame(CopyStatus::LOST, $first->getCopy()->getStatus());
        self::assertSame(LoanStatus::LOST, $first->getStatus());
        self::assertSame('100.00', $loss->getAmount());
        self::assertSame(CopyStatus::DAMAGED, $second->getCopy()->getStatus());
        self::assertSame(LoanStatus::RETURNED, $second->getStatus());
        self::assertSame('30.00', $damage->getAmount());
        self::assertSame(PenaltyStatus::WAIVED, $this->penalties->waive($damage->getId(), $s->admin)->getStatus());
        $this->expectException(AccessDeniedException::class);
        $this->penalties->waive($loss->getId(), $s->staff);
    }

    public function testCheckoutReconcilesExpiredHoldBeforeServingNextMember(): void
    {
        $s = $this->scenario;
        $edition = $s->editions[0]->getId();
        $site = $s->sites[0]->getId();
        $first = $this->reservations->reserve($edition, $s->members[0]->getId(), $site, $s->members[0]);
        $second = $this->reservations->reserve($edition, $s->members[1]->getId(), $site, $s->members[1]);
        self::assertSame(ReservationStatus::READY, $first->getStatus());
        self::assertSame(ReservationStatus::WAITING, $second->getStatus());

        $this->clock->modify('+72 hours');
        $loan = $this->loans->checkout($s->copies[0]->getId(), $s->members[1]->getId(), $s->staff);
        self::assertSame($s->members[1]->getId(), $loan->getSubscription()->getMember()->getId());
        self::assertSame(ReservationStatus::EXPIRED, $first->getStatus());
        self::assertSame(ReservationStatus::COLLECTED, $second->getStatus());
    }

    public function testCancellingReservationInTransitKeepsCopyBlockedUntilReceipt(): void
    {
        $s = $this->scenario;
        $reservation = $this->reservations->reserve($s->editions[0]->getId(), $s->members[0]->getId(), $s->sites[1]->getId(), $s->members[0]);
        $transfer = $this->transfers->request($s->copies[0]->getId(), $s->sites[1]->getId(), $s->staff);
        $this->transfers->send($transfer->getId(), $s->staff);
        $this->reservations->cancel($reservation->getId(), $s->members[0]);
        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(CopyStatus::IN_TRANSFER, $s->copies[0]->getStatus());
        $this->transfers->receive($transfer->getId(), $s->staff);
        self::assertSame(CopyStatus::AVAILABLE, $s->copies[0]->getStatus());
        self::assertSame($s->sites[1]->getId(), $s->copies[0]->getLibrary()->getId());
    }

    public function testAnotherMemberCannotRenewAValidLoan(): void
    {
        $s = $this->scenario;
        $loan = $this->loans->checkout($s->copies[0]->getId(), $s->members[0]->getId(), $s->staff);
        try {
            $this->loans->renew($loan->getId(), $s->members[1]);
            self::fail('Un autre adhérent ne peut pas prolonger ce prêt.');
        } catch (AccessDeniedException) {
            self::assertSame(0, (int) $this->manager->getConnection()->fetchOne(
                'SELECT renewal_count FROM loan WHERE id = ?', [$loan->getId()],
            ));
        }
    }

    public function testConcurrentCheckoutsCannotBorrowCopyTwice(): void
    {
        $s = $this->scenario;
        $results = $this->race(
            'SELECT id FROM edition WHERE id = ? FOR UPDATE',
            $s->editions[0]->getId(),
            [$s->copies[0]->getId(), $s->members[0]->getId()],
            [$s->copies[0]->getId(), $s->members[1]->getId()],
        );
        self::assertContains('Cet exemplaire ne peut pas être emprunté dans son état actuel.', $results);
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM loan WHERE copy_id = ? AND status = 'ACTIVE'", [$s->copies[0]->getId()],
        ));
    }

    public function testConcurrentCheckoutsAtDifferentEditionsRespectMemberQuota(): void
    {
        $s = $this->scenario;
        $results = $this->race(
            'SELECT id FROM app_user WHERE id = ? FOR UPDATE',
            $s->members[0]->getId(),
            [$s->copies[0]->getId(), $s->members[0]->getId()],
            [$s->copies[1]->getId(), $s->members[0]->getId()],
        );
        self::assertContains('Le plafond de prêts de cet adhérent est atteint.', $results);
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM loan l JOIN subscription s ON s.id = l.subscription_id WHERE s.member_id = ? AND l.status = 'ACTIVE'",
            [$s->members[0]->getId()],
        ));
    }

    public function testConcurrentReservationsCannotCreateADuplicate(): void
    {
        $s = $this->scenario;
        $edition = $s->editions[0]->getId();
        $member = $s->members[0]->getId();
        $results = $this->race(
            'SELECT id FROM edition WHERE id = ? FOR UPDATE',
            $edition,
            [$edition, $member],
            [$edition, $member],
            'reserve',
        );
        self::assertContains('Cet adhérent a déjà une réservation active pour cette édition.', $results);
        self::assertSame(1, (int) $this->manager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM reservation WHERE edition_id = ? AND member_id = ?', [$edition, $member],
        ));
    }

    /** @param array{int, int} $first @param array{int, int} $second @return list<string> */
    private function race(string $lockSql, int $id, array $first, array $second, string $operation = 'checkout'): array
    {
        $db = $this->manager->getConnection();
        $workers = [];
        $db->beginTransaction();
        try {
            $db->fetchOne($lockSql, [$id]);
            foreach ([$first, $second] as [$copyId, $memberId]) {
                $worker = proc_open(
                    [PHP_BINARY, dirname(__DIR__).'/Support/circulation-worker.php', (string) $copyId, (string) $memberId,
                        (string) $this->scenario->staff->getId(), $this->clock->now()->format(DATE_ATOM), $operation, (string) $this->scenario->sites[0]->getId()],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                    $pipes,
                );
                self::assertIsResource($worker);
                $workers[] = [$worker, $pipes];
            }
            foreach ($workers as [, $pipes]) {
                stream_set_timeout($pipes[1], 10);
                self::assertSame("ready\n", fgets($pipes[1]));
            }
            $waiting = array_map(static fn (array $worker) => $worker[1][1], $workers);
            $write = $except = null;
            self::assertSame(0, stream_select($waiting, $write, $except, 0, 250_000), 'Les deux connexions doivent attendre le verrou.');
            $db->commit();

            $results = array_map(static fn (array $worker): string => trim((string) fgets($worker[1][1])), $workers);
            self::assertSame(1, count(array_keys($results, 'accepted', true)));

            return $results;
        } finally {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }
            foreach ($workers as [$worker, $pipes]) {
                foreach ($pipes as $pipe) {
                    fclose($pipe);
                }
                proc_close($worker);
            }
        }
    }
}
