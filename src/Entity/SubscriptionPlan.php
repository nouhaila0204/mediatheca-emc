<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'subscription_plan')]
class SubscriptionPlan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 100, unique: true)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 100)]
        private string $name,
        #[ORM\Column]
        #[Assert\Positive]
        private int $maxConcurrentLoans,
        #[ORM\Column]
        #[Assert\Positive]
        private int $loanDurationDays,
        #[ORM\Column]
        #[Assert\Positive]
        private int $validityDays,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getMaxConcurrentLoans(): int
    {
        return $this->maxConcurrentLoans;
    }

    public function getLoanDurationDays(): int
    {
        return $this->loanDurationDays;
    }

    public function getValidityDays(): int
    {
        return $this->validityDays;
    }

    public function reviseTerms(int $maxConcurrentLoans, int $loanDurationDays, int $validityDays): void
    {
        $this->maxConcurrentLoans = $maxConcurrentLoans;
        $this->loanDurationDays = $loanDurationDays;
        $this->validityDays = $validityDays;
    }
}
