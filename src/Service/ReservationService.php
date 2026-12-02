<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Repository\CirculationRepository;
use App\Security\CirculationAccess;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

final class ReservationService
{
    public function __construct(
        private CirculationTransaction $transaction,
        private EntityManagerInterface $manager,
        private CirculationRepository $repository,
        private ClockInterface $clock,
    ) {
    }

    public function reserve(int $editionId, int $memberId, int $siteId, User $actor): Reservation
    {
        CirculationAccess::memberOrStaff($actor, $memberId);

        return $this->transaction->run($editionId, $memberId, function (Edition $edition, User $member) use ($siteId): Reservation {
            if (!in_array('ROLE_ADHERENT', $member->getRoles(), true)) {
                throw new CirculationException('Choisis un compte adhérent.');
            }
            $site = $this->manager->find(Library::class, $siteId) ?? throw new CirculationException('Le site de retrait est introuvable.');
            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
            $active = $this->repository->activeReservations($edition);
            $this->expireReady($active, $now);
            foreach ($active as $existing) {
                if ($existing->getMember() === $member && $existing->getStatus() !== ReservationStatus::EXPIRED) {
                    throw new CirculationException('Cet adhérent a déjà une réservation active pour cette édition.');
                }
            }

            $reservation = new Reservation($edition, $member, $site, $now);
            $this->manager->persist($reservation);
            $active[] = $reservation;
            $this->allocate($active, $edition, $now);

            return $reservation;
        });
    }

    public function cancel(int $id, User $actor): Reservation
    {
        return $this->transaction->forRecord(Reservation::class, $id, function (Reservation $reservation, Edition $edition) use ($actor): Reservation {
            CirculationAccess::memberOrStaff($actor, $reservation->getMember()->getId());
            if (!in_array($reservation->getStatus(), [ReservationStatus::WAITING, ReservationStatus::READY, ReservationStatus::IN_TRANSFER], true)) {
                throw new CirculationException('Cette réservation est déjà clôturée.');
            }

            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
            $active = $this->repository->activeReservations($edition);
            $this->expireReady($active, $now);
            if ($reservation->getStatus() !== ReservationStatus::EXPIRED) {
                $copy = $reservation->getAssignedCopy();
                if ($reservation->getStatus() === ReservationStatus::READY) {
                    $copy->changeStatus(CopyStatus::AVAILABLE);
                } elseif ($reservation->getStatus() === ReservationStatus::IN_TRANSFER) {
                    $transfer = $this->manager->getRepository(Transfer::class)->findOneBy(['reservation' => $reservation, 'status' => TransferStatus::REQUESTED]);
                    if ($transfer !== null) {
                        $transfer->cancel();
                        $copy->changeStatus(CopyStatus::AVAILABLE);
                    }
                }
                $reservation->cancel();
            }
            $this->allocate($active, $edition, $now);

            return $reservation;
        });
    }

    public function expireDue(): int
    {
        $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
        $expired = 0;
        foreach ($this->repository->editionsWithExpiredReservations($now) as $editionId) {
            $expired += $this->transaction->run($editionId, null, function (Edition $edition) use ($now): int {
                $active = $this->repository->activeReservations($edition);
                $count = $this->expireReady($active, $now);
                $this->allocate($active, $edition, $now);

                return $count;
            });
            $this->manager->clear();
        }

        return $expired;
    }

    /** À utiliser sous verrou de l’édition depuis les autres services de circulation. @return list<Reservation> */
    public function synchronize(Edition $edition, DateTimeImmutable $now): array
    {
        $active = $this->repository->activeReservations($edition);
        $this->expireReady($active, $now);
        $this->allocate($active, $edition, $now);

        return $active;
    }

    /** @param list<Reservation> $reservations */
    public function firstWaiting(array $reservations): ?Reservation
    {
        foreach ($reservations as $reservation) {
            if ($reservation->getStatus() === ReservationStatus::WAITING) {
                return $reservation;
            }
        }

        return null;
    }

    /** @param list<Reservation> $reservations */
    private function expireReady(array $reservations, DateTimeImmutable $now): int
    {
        $count = 0;
        foreach ($reservations as $reservation) {
            if ($reservation->getStatus() === ReservationStatus::READY && $reservation->getExpiresAt() <= $now) {
                $reservation->expire($now);
                $reservation->getAssignedCopy()->changeStatus(CopyStatus::AVAILABLE);
                ++$count;
            }
        }

        return $count;
    }

    /** @param list<Reservation> $reservations */
    private function allocate(array $reservations, Edition $edition, DateTimeImmutable $now): void
    {
        $available = [];
        foreach ($this->repository->copies($edition) as $copy) {
            if ($copy->getStatus() === CopyStatus::AVAILABLE) {
                $available[$copy->getLibrary()->getId()][$copy->getId()] = $copy;
            }
        }

        foreach ($reservations as $reservation) {
            if ($reservation->getStatus() !== ReservationStatus::WAITING) {
                continue;
            }
            $siteId = $reservation->getPickupLibrary()->getId();
            $copiesAtSite = $available[$siteId] ?? [];
            $copy = reset($copiesAtSite);
            if (!$copy instanceof Copy) {
                // La tête de file doit être servie avant les autres sites.
                return;
            }

            $reservation->markReady($copy, $now);
            $copy->changeStatus(CopyStatus::RESERVED);
            unset($available[$siteId][$copy->getId()]);
        }
    }
}
