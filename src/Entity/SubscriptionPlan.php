<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'subscription_plan')]
#[UniqueEntity(fields: ['name'], message: 'Ce nom de formule est déjà utilisé.')]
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
        private string $name = '',
        #[ORM\Column]
        #[Assert\Positive]
        private int $maxConcurrentLoans = 1,
        #[ORM\Column]
        #[Assert\Positive]
        private int $loanDurationDays = 14,
        #[ORM\Column]
        #[Assert\Positive]
        private int $validityDays = 365,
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

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function setMaxConcurrentLoans(int $maxConcurrentLoans): void
    {
        $this->maxConcurrentLoans = $maxConcurrentLoans;
    }

    public function setLoanDurationDays(int $loanDurationDays): void
    {
        $this->loanDurationDays = $loanDurationDays;
    }

    public function setValidityDays(int $validityDays): void
    {
        $this->validityDays = $validityDays;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
