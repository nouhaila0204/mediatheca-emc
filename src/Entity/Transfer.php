<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\TransferStatus;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use LogicException;

#[ORM\Entity]
#[ORM\Table(name: 'copy_transfer')]
#[ORM\Index(name: 'idx_transfer_copy_status', columns: ['copy_id', 'status'])]
#[ORM\Index(name: 'idx_transfer_destination_status', columns: ['destination_library_id', 'status'])]
class Transfer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: TransferStatus::class)]
    private TransferStatus $status = TransferStatus::REQUESTED;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $sentAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $receivedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Copy $copy,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Library $originLibrary,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Library $destinationLibrary,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private User $requestedBy,
        #[ORM\Column]
        private DateTimeImmutable $requestedAt,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
        private ?Reservation $reservation = null,
    ) {
        if ($originLibrary === $destinationLibrary || $copy->getLibrary() !== $originLibrary) {
            throw new InvalidArgumentException('Le transfert exige deux sites distincts et un départ au site actuel de l’exemplaire.');
        }

        if ($reservation !== null && ($reservation->getAssignedCopy() !== $copy || $reservation->getPickupLibrary() !== $destinationLibrary)) {
            throw new InvalidArgumentException('Le transfert doit correspondre à l’affectation et au site de retrait.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCopy(): Copy
    {
        return $this->copy;
    }

    public function getOriginLibrary(): Library
    {
        return $this->originLibrary;
    }

    public function getDestinationLibrary(): Library
    {
        return $this->destinationLibrary;
    }

    public function getRequestedBy(): User
    {
        return $this->requestedBy;
    }

    public function getRequestedAt(): DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function getReservation(): ?Reservation
    {
        return $this->reservation;
    }

    public function getStatus(): TransferStatus
    {
        return $this->status;
    }

    public function getSentAt(): ?DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function getReceivedAt(): ?DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function send(DateTimeImmutable $at): void
    {
        if ($this->status !== TransferStatus::REQUESTED || $at < $this->requestedAt) {
            throw new LogicException('Le transfert doit être demandé avant l’envoi.');
        }

        $this->status = TransferStatus::IN_TRANSIT;
        $this->sentAt = $at;
    }

    public function receive(DateTimeImmutable $at): void
    {
        if ($this->status !== TransferStatus::IN_TRANSIT || $at < $this->sentAt) {
            throw new LogicException('Le transfert doit être expédié avant la réception.');
        }

        $this->status = TransferStatus::RECEIVED;
        $this->receivedAt = $at;
    }

    public function cancel(): void
    {
        if ($this->status !== TransferStatus::REQUESTED) {
            throw new LogicException('Le transfert peut être annulé avant son expédition.');
        }

        $this->status = TransferStatus::CANCELLED;
    }

    public function __toString(): string
    {
        return sprintf('Transfert nº %s · %s', $this->id ?? 'nouveau', $this->copy->getBarcode());
    }
}
