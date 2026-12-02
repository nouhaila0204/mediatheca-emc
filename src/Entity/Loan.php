<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\LoanStatus;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'loan')]
#[ORM\Index(name: 'idx_loan_copy_status', columns: ['copy_id', 'status'])]
#[ORM\Index(name: 'idx_loan_status_due', columns: ['status', 'due_at'])]
class Loan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    #[Assert\GreaterThan(propertyPath: 'borrowedAt')]
    private DateTimeImmutable $dueAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'RESTRICT')]
    private ?Library $returnLibrary = null;

    #[ORM\Column(length: 20, enumType: LoanStatus::class)]
    private LoanStatus $status = LoanStatus::ACTIVE;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $renewalCount = 0;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Copy $copy,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Subscription $subscription,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Library $checkoutLibrary,
        #[ORM\Column]
        private DateTimeImmutable $borrowedAt,
    ) {
        if ($borrowedAt < $subscription->getStartsAt() || $borrowedAt >= $subscription->getEndsAt()) {
            throw new InvalidArgumentException('L’abonnement doit être valide à la date du prêt.');
        }

        $this->dueAt = $borrowedAt->modify(sprintf('+%d days', $subscription->getLoanDurationDays()));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCopy(): Copy
    {
        return $this->copy;
    }

    public function getSubscription(): Subscription
    {
        return $this->subscription;
    }

    public function getCheckoutLibrary(): Library
    {
        return $this->checkoutLibrary;
    }

    public function getBorrowedAt(): DateTimeImmutable
    {
        return $this->borrowedAt;
    }

    public function getDueAt(): DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function getClosedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getReturnLibrary(): ?Library
    {
        return $this->returnLibrary;
    }

    public function getStatus(): LoanStatus
    {
        return $this->status;
    }

    public function getRenewalCount(): int
    {
        return $this->renewalCount;
    }

    public function isOverdue(DateTimeImmutable $now): bool
    {
        return $this->status === LoanStatus::ACTIVE && $now > $this->dueAt;
    }

    public function renew(): void
    {
        if ($this->status !== LoanStatus::ACTIVE) {
            throw new LogicException('Seul un prêt actif peut être prolongé.');
        }

        $this->dueAt = $this->dueAt->modify(sprintf('+%d days', $this->subscription->getLoanDurationDays()));
        ++$this->renewalCount;
    }

    public function recordReturn(DateTimeImmutable $at, Library $returnLibrary): void
    {
        $this->close(LoanStatus::RETURNED, $at);
        $this->returnLibrary = $returnLibrary;
    }

    public function recordLoss(DateTimeImmutable $at): void
    {
        $this->close(LoanStatus::LOST, $at);
    }

    private function close(LoanStatus $status, DateTimeImmutable $at): void
    {
        if ($this->status !== LoanStatus::ACTIVE || $at < $this->borrowedAt) {
            throw new LogicException('La clôture exige un prêt actif et une date valide.');
        }

        $this->status = $status;
        $this->closedAt = $at;
    }

    public function __toString(): string
    {
        return sprintf('Prêt #%s — %s', $this->id ?? 'nouveau', $this->copy->getBarcode());
    }
}
