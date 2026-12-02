<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Library;
use App\Entity\Transfer;
use App\Entity\User;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Repository\CirculationRepository;
use App\Security\CirculationAccess;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

final class TransferService
{
    public function __construct(
        private CirculationTransaction $transaction,
        private ReservationService $reservations,
        private CirculationRepository $repository,
        private EntityManagerInterface $manager,
        private ClockInterface $clock,
    ) {
    }

    public function request(int $copyId, int $destinationId, User $actor): Transfer
    {
        CirculationAccess::staff($actor);

        return $this->transaction->forRecord(Copy::class, $copyId, function (Copy $copy, Edition $edition) use ($destinationId, $actor): Transfer {
            $destination = $this->manager->find(Library::class, $destinationId) ?? throw new CirculationException('Le site de destination est introuvable.');
            $origin = $copy->getLibrary();
            if ($origin === $destination) {
                throw new CirculationException('La destination doit être différente du site actuel de l’exemplaire.');
            }
            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
            $head = $this->reservations->firstWaiting($this->reservations->synchronize($edition, $now));
            if ($copy->getStatus() !== CopyStatus::AVAILABLE || $this->repository->isLoaned($copy)) {
                throw new CirculationException('Seul un exemplaire disponible peut être transféré.');
            }
            if ($head !== null && $head->getPickupLibrary() !== $destination) {
                throw new CirculationException('La destination doit correspondre au site de retrait de la réservation prioritaire.');
            }

            $head?->assignForTransfer($copy);
            $transfer = new Transfer($copy, $origin, $destination, $this->manager->getReference(User::class, $actor->getId()), $now, $head);
            $copy->changeStatus(CopyStatus::IN_TRANSFER);
            $this->manager->persist($transfer);

            return $transfer;
        });
    }

    public function send(int $id, User $actor): Transfer
    {
        CirculationAccess::staff($actor);

        return $this->transaction->forRecord(Transfer::class, $id, function (Transfer $transfer, Edition $edition): Transfer {
            if ($transfer->getStatus() !== TransferStatus::REQUESTED || $transfer->getCopy()->getStatus() !== CopyStatus::IN_TRANSFER) {
                throw new CirculationException('Ce transfert ne peut pas être expédié.');
            }
            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
            $transfer->send($now);
            $this->reservations->synchronize($edition, $now);

            return $transfer;
        });
    }

    public function receive(int $id, User $actor): Transfer
    {
        CirculationAccess::staff($actor);

        return $this->transaction->forRecord(Transfer::class, $id, function (Transfer $transfer, Edition $edition): Transfer {
            if ($transfer->getStatus() !== TransferStatus::IN_TRANSIT || $transfer->getCopy()->getStatus() !== CopyStatus::IN_TRANSFER) {
                throw new CirculationException('Seul un transfert expédié peut être réceptionné.');
            }
            $now = $this->clock->now()->setTimezone(new DateTimeZone('UTC'));
            $transfer->receive($now);
            $copy = $transfer->getCopy();
            $copy->relocate($transfer->getDestinationLibrary());
            $reservation = $transfer->getReservation();
            if ($reservation?->getStatus() === ReservationStatus::IN_TRANSFER) {
                $reservation->markReady($copy, $now);
                $copy->changeStatus(CopyStatus::RESERVED);
            } else {
                $copy->changeStatus(CopyStatus::AVAILABLE);
            }
            $this->reservations->synchronize($edition, $now);

            return $transfer;
        });
    }
}
