<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use LogicException;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'subscription')]
#[ORM\Index(name: 'idx_subscription_member_validity', columns: ['member_id', 'starts_at', 'ends_at'])]
class Subscription
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    #[Assert\GreaterThan(propertyPath: 'startsAt')]
    private DateTimeImmutable $endsAt;

    #[ORM\Column]
    #[Assert\Positive]
    private int $maxConcurrentLoans = 1;

    #[ORM\Column]
    #[Assert\Positive]
    private int $loanDurationDays = 1;

    #[ORM\Column]
    private DateTimeImmutable $startsAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        #[Assert\NotNull]
        private ?User $member = null,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        #[Assert\NotNull]
        private ?SubscriptionPlan $plan = null,
        ?DateTimeImmutable $startsAt = null,
    ) {
        $this->startsAt = $startsAt ?? new DateTimeImmutable('today UTC');
        $this->snapshotTerms();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMember(): ?User
    {
        return $this->member;
    }

    public function getPlan(): ?SubscriptionPlan
    {
        return $this->plan;
    }

    public function getStartsAt(): DateTimeImmutable
    {
        return $this->startsAt;
    }

    public function getEndsAt(): DateTimeImmutable
    {
        return $this->endsAt;
    }

    public function getMaxConcurrentLoans(): int
    {
        return $this->maxConcurrentLoans;
    }

    public function getLoanDurationDays(): int
    {
        return $this->loanDurationDays;
    }

    public function __toString(): string
    {
        return sprintf('%s — %s', $this->member?->getDisplayName() ?? '', $this->plan?->getName() ?? '');
    }

    public function setMember(?User $member): void
    {
        $this->requireDraft();
        $this->member = $member;
    }

    public function setPlan(?SubscriptionPlan $plan): void
    {
        $this->requireDraft();
        $this->plan = $plan;
        $this->snapshotTerms();
    }

    public function setStartsAt(DateTimeImmutable $startsAt): void
    {
        $this->requireDraft();
        $this->startsAt = $startsAt;
        $this->snapshotTerms();
    }

    #[Assert\IsTrue(message: 'Choisir un compte qui possède le rôle Adhérent.')]
    public function isMemberEligible(): bool
    {
        return $this->member === null || in_array('ROLE_ADHERENT', $this->member->getRoles(), true);
    }

    private function snapshotTerms(): void
    {
        $this->endsAt = $this->startsAt->modify(sprintf('+%d days', $this->plan?->getValidityDays() ?? 1));
        $this->maxConcurrentLoans = $this->plan?->getMaxConcurrentLoans() ?? 1;
        $this->loanDurationDays = $this->plan?->getLoanDurationDays() ?? 1;
    }

    private function requireDraft(): void
    {
        if ($this->id !== null) {
            throw new LogicException('Les conditions d’un abonnement enregistré sont historiques.');
        }
    }
}
