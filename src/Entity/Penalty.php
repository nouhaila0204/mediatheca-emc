<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\PenaltyStatus;
use App\Enum\PenaltyType;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use LogicException;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'penalty')]
#[ORM\UniqueConstraint(name: 'uniq_penalty_loan_type', columns: ['loan_id', 'type'])]
class Penalty
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: PenaltyStatus::class)]
    private PenaltyStatus $status = PenaltyStatus::UNPAID;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Loan $loan,
        #[ORM\Column(length: 20, enumType: PenaltyType::class)]
        private PenaltyType $type,
        #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
        #[Assert\Regex('/^(?!0{1,8}\.00$)[0-9]{1,8}\.[0-9]{2}$/D')]
        private string $amount,
        #[ORM\Column]
        private DateTimeImmutable $createdAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLoan(): Loan
    {
        return $this->loan;
    }

    public function getType(): PenaltyType
    {
        return $this->type;
    }

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStatus(): PenaltyStatus
    {
        return $this->status;
    }

    public function settle(PenaltyStatus $status): void
    {
        if ($this->status !== PenaltyStatus::UNPAID || $status === PenaltyStatus::UNPAID) {
            throw new LogicException('Seule une pénalité impayée peut être réglée ou remise.');
        }

        $this->status = $status;
    }

    public function __toString(): string
    {
        return sprintf('%s · %s MAD', $this->type->label(), $this->amount);
    }
}
