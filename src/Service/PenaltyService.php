<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\Penalty;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use App\Security\CirculationAccess;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

final class PenaltyService
{
    public function __construct(
        private CirculationTransaction $transaction,
        private ReservationService $reservations,
        private EntityManagerInterface $manager,
        private ClockInterface $clock,
    ) {
    }

    public static function lateDays(DateTimeImmutable $dueAt, DateTimeImmutable $at): int
    {
        $seconds = $at->getTimestamp() - $dueAt->getTimestamp();

        return $seconds <= 0 ? 0 : intdiv($seconds - 1, 86_400) + 1;
    }

    /** À appeler après clôture du prêt dans sa transaction. */
    public function recordLateCharge(Loan $loan, DateTimeImmutable $at): ?Penalty
    {
        $days = self::lateDays($loan->getDueAt(), $at);

        return $days === 0 ? null : $this->charge($loan, PenaltyType::LATE, 200 * $days, $at);
    }

    public function declareLoss(int $loanId, User $actor): Penalty
    {
        return $this->closeWithIncident($loanId, $actor, null, PenaltyType::LOSS);
    }

    public function declareDamage(int $loanId, int $siteId, User $actor): Penalty
    {
        return $this->closeWithIncident($loanId, $actor, $siteId, PenaltyType::DAMAGE);
    }

    private function closeWithIncident(int $loanId, User $actor, ?int $siteId, PenaltyType $type): Penalty
    {
        CirculationAccess::staff($actor);

        return $this->transaction->forRecord(Loan::class, $loanId, function (Loan $loan, Edition $edition) use ($siteId, $type): Penalty {
            if ($loan->getStatus() !== LoanStatus::ACTIVE || $loan->getCopy()->getStatus() !== CopyStatus::BORROWED) {
                throw new CirculationException('L’incident doit concerner un prêt actif.');
            }
            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
            if ($type === PenaltyType::LOSS) {
                $loan->recordLoss($now);
                $loan->getCopy()->changeStatus(CopyStatus::LOST);
            } else {
                $library = $this->manager->find(Library::class, $siteId) ?? throw new CirculationException('Le site de retour est introuvable.');
                $loan->recordReturn($now, $library);
                $loan->getCopy()->relocate($library);
                $loan->getCopy()->changeStatus(CopyStatus::DAMAGED);
                $this->recordLateCharge($loan, $now);
            }
            $this->reservations->synchronize($edition, $now);

            return $this->charge($loan, $type, $type === PenaltyType::LOSS ? 10_000 : 3_000, $now);
        });
    }

    public function settle(int $id, User $actor): Penalty
    {
        CirculationAccess::staff($actor);

        return $this->closePenalty($id, PenaltyStatus::PAID);
    }

    public function waive(int $id, User $actor): Penalty
    {
        CirculationAccess::admin($actor);

        return $this->closePenalty($id, PenaltyStatus::WAIVED);
    }

    private function closePenalty(int $id, PenaltyStatus $status): Penalty
    {
        return $this->transaction->forRecord(Penalty::class, $id, static function (Penalty $penalty) use ($status): Penalty {
            if ($penalty->getStatus() !== PenaltyStatus::UNPAID) {
                throw new CirculationException('Cette pénalité est déjà clôturée.');
            }
            $penalty->settle($status);

            return $penalty;
        });
    }

    private function charge(Loan $loan, PenaltyType $type, int $centimes, DateTimeImmutable $at): Penalty
    {
        $existing = $this->manager->getRepository(Penalty::class)->findOneBy(['loan' => $loan, 'type' => $type]);
        if ($existing !== null) {
            return $existing;
        }

        $penalty = new Penalty($loan, $type, sprintf('%d.%02d', intdiv($centimes, 100), $centimes % 100), $at);
        $this->manager->persist($penalty);

        return $penalty;
    }
}
