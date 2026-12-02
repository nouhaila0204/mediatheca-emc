<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Loan;
use App\Entity\Penalty;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use App\Repository\CirculationRepository;
use App\Security\CirculationAccess;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

final class LoanService
{
    public function __construct(
        private CirculationTransaction $transaction,
        private ReservationService $reservations,
        private PenaltyService $penalties,
        private CirculationRepository $repository,
        private EntityManagerInterface $manager,
        private ClockInterface $clock,
    ) {
    }

    public function checkout(int $copyId, int $memberId, User $actor): Loan
    {
        CirculationAccess::staff($actor);

        return $this->transaction->forRecord(Copy::class, $copyId, function (Copy $copy, Edition $edition, User $member): Loan {
            if (!in_array('ROLE_ADHERENT', $member->getRoles(), true)) {
                throw new CirculationException('Choisis un compte adhérent.');
            }
            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
            $subscription = $this->repository->activeSubscription($member, $now)
                ?? throw new CirculationException('Cet adhérent ne possède pas d’abonnement valide.');
            if ($this->repository->activeLoans($member) >= $subscription->getMaxConcurrentLoans()) {
                throw new CirculationException('Le plafond de prêts de cet adhérent est atteint.');
            }
            $active = $this->reservations->synchronize($edition, $now);
            $pickup = null;
            foreach ($active as $reservation) {
                if ($reservation->getStatus() === ReservationStatus::READY && $reservation->getAssignedCopy() === $copy) {
                    $pickup = $reservation;
                    break;
                }
            }
            if ($pickup !== null && $pickup->getMember() !== $member) {
                throw new CirculationException('Cet exemplaire est mis de côté pour un autre adhérent.');
            }
            if ($this->repository->isLoaned($copy) || !in_array($copy->getStatus(), [CopyStatus::AVAILABLE, CopyStatus::RESERVED], true)) {
                throw new CirculationException('Cet exemplaire ne peut pas être emprunté dans son état actuel.');
            }
            if ($pickup === null && ($copy->getStatus() === CopyStatus::RESERVED || $this->reservations->firstWaiting($active) !== null)) {
                throw new CirculationException('Une réservation prioritaire doit être traitée avant cet emprunt.');
            }

            $loan = new Loan($copy, $subscription, $copy->getLibrary(), $now);
            $pickup?->collect($now);
            $copy->changeStatus(CopyStatus::BORROWED);
            $this->manager->persist($loan);

            return $loan;
        }, $memberId);
    }

    /** @return array{loan: Loan, lateDays: int, penalty: ?Penalty, next: ?Reservation} */
    public function returnLoan(int $loanId, int $siteId, User $actor): array
    {
        CirculationAccess::staff($actor);

        return $this->transaction->forRecord(Loan::class, $loanId, function (Loan $loan, Edition $edition) use ($siteId): array {
            if ($loan->getStatus() !== LoanStatus::ACTIVE || $loan->getCopy()->getStatus() !== CopyStatus::BORROWED) {
                throw new CirculationException('Ce prêt est déjà clôturé ou l’exemplaire est indisponible.');
            }
            $library = $this->manager->find(Library::class, $siteId) ?? throw new CirculationException('Le site de retour est introuvable.');
            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
            $loan->recordReturn($now, $library);
            $copy = $loan->getCopy();
            $copy->relocate($library);
            $copy->changeStatus(CopyStatus::AVAILABLE);
            $penalty = $this->penalties->recordLateCharge($loan, $now);
            $next = null;
            $active = $this->reservations->synchronize($edition, $now);
            foreach ($active as $reservation) {
                if ($reservation->getStatus() === ReservationStatus::READY && $reservation->getAssignedCopy() === $copy) {
                    $next = $reservation;
                    break;
                }
            }

            return [
                'loan' => $loan,
                'lateDays' => PenaltyService::lateDays($loan->getDueAt(), $now),
                'penalty' => $penalty,
                'next' => $next ?? $this->reservations->firstWaiting($active),
            ];
        });
    }

    public function renew(int $loanId, User $actor): Loan
    {
        return $this->transaction->forRecord(Loan::class, $loanId, function (Loan $loan, Edition $edition, User $member) use ($actor): Loan {
            CirculationAccess::memberOrStaff($actor, $member->getId());
            if ($loan->getStatus() !== LoanStatus::ACTIVE) {
                throw new CirculationException('Seul un prêt actif peut être prolongé.');
            }
            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
            if ($this->reservations->firstWaiting($this->reservations->synchronize($edition, $now)) !== null) {
                throw new CirculationException('Une réservation est en attente pour cette édition.');
            }
            $loan->renew();

            return $loan;
        });
    }
}
