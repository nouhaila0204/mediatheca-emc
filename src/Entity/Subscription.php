<?php

declare(strict_types=1);

namespace App\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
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
    private int $maxConcurrentLoans;

    #[ORM\Column]
    #[Assert\Positive]
    private int $loanDurationDays;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private User $member,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private SubscriptionPlan $plan,
        #[ORM\Column]
        private DateTimeImmutable $startsAt,
    ) {
        $this->endsAt = $startsAt->modify(sprintf('+%d days', $plan->getValidityDays()));
        $this->maxConcurrentLoans = $plan->getMaxConcurrentLoans();
        $this->loanDurationDays = $plan->getLoanDurationDays();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMember(): User
    {
        return $this->member;
    }

    public function getPlan(): SubscriptionPlan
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
}
