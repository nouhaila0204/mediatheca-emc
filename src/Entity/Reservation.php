<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ReservationStatus;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use LogicException;

#[ORM\Entity]
#[ORM\Table(name: 'reservation')]
#[ORM\Index(name: 'idx_reservation_fifo', columns: ['edition_id', 'status', 'created_at', 'id'])]
#[ORM\Index(name: 'idx_reservation_expiration', columns: ['status', 'expires_at'])]
#[ORM\Index(name: 'idx_reservation_member_status', columns: ['member_id', 'status'])]
class Reservation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Copy $assignedCopy = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $readyAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $expiresAt = null;

    #[ORM\Column(length: 20, enumType: ReservationStatus::class)]
    private ReservationStatus $status = ReservationStatus::WAITING;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Edition $edition,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private User $member,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Library $pickupLibrary,
        #[ORM\Column]
        private DateTimeImmutable $createdAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEdition(): Edition
    {
        return $this->edition;
    }

    public function getMember(): User
    {
        return $this->member;
    }

    public function getPickupLibrary(): Library
    {
        return $this->pickupLibrary;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getAssignedCopy(): ?Copy
    {
        return $this->assignedCopy;
    }

    public function getReadyAt(): ?DateTimeImmutable
    {
        return $this->readyAt;
    }

    public function getExpiresAt(): ?DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function assignForTransfer(Copy $copy): void
    {
        $this->checkAssignment($copy);
        if ($copy->getLibrary() === $this->pickupLibrary) {
            throw new LogicException('L’exemplaire est déjà au site de retrait.');
        }

        $this->assignedCopy = $copy;
        $this->status = ReservationStatus::IN_TRANSFER;
    }

    public function markReady(Copy $copy, DateTimeImmutable $at): void
    {
        $this->checkAssignment($copy);
        if ($copy->getLibrary() !== $this->pickupLibrary || $at < $this->createdAt) {
            throw new LogicException('La mise de côté commence au site de retrait à une date valide.');
        }

        $this->assignedCopy = $copy;
        $this->readyAt = $at;
        $this->expiresAt = $at->add(new \DateInterval('PT72H'));
        $this->status = ReservationStatus::READY;
    }

    public function collect(DateTimeImmutable $at): void
    {
        if ($this->status !== ReservationStatus::READY || $at < $this->readyAt || $at >= $this->expiresAt) {
            throw new LogicException('La collecte exige une mise de côté en cours.');
        }

        $this->status = ReservationStatus::COLLECTED;
    }

    public function expire(DateTimeImmutable $at): void
    {
        if ($this->status !== ReservationStatus::READY || $at < $this->expiresAt) {
            throw new LogicException('La mise de côté doit être échue pour expirer.');
        }

        $this->status = ReservationStatus::EXPIRED;
    }

    public function cancel(): void
    {
        if (!in_array($this->status, [ReservationStatus::WAITING, ReservationStatus::IN_TRANSFER, ReservationStatus::READY], true)) {
            throw new LogicException('Seule une réservation en cours peut être annulée.');
        }

        $this->status = ReservationStatus::CANCELLED;
    }

    private function checkAssignment(Copy $copy): void
    {
        $canAssign = $this->status === ReservationStatus::WAITING
            || ($this->status === ReservationStatus::IN_TRANSFER && $copy === $this->assignedCopy);

        if (!$canAssign || $copy->getEdition() !== $this->edition) {
            throw new LogicException('L’affectation exige une réservation en attente ou en transfert et un exemplaire de la même édition.');
        }
    }

    public function __toString(): string
    {
        return sprintf('Réservation #%s — %s', $this->id ?? 'nouveau', $this->edition->getTitle());
    }
}
