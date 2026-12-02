<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContributorRole;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'work_contribution')]
#[ORM\UniqueConstraint(name: 'uniq_work_contribution', columns: ['work_id', 'contributor_id', 'role'])]
#[UniqueEntity(fields: ['work', 'contributor', 'role'], message: 'Cette contribution existe déjà.')]
class WorkContribution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        #[Assert\NotNull]
        private ?Work $work = null,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        #[Assert\NotNull]
        private ?Contributor $contributor = null,
        #[ORM\Column(length: 20, enumType: ContributorRole::class)]
        private ContributorRole $role = ContributorRole::AUTHOR,
    ) {
        if ($role !== ContributorRole::AUTHOR) {
            throw new InvalidArgumentException('Une contribution à une œuvre doit avoir le rôle AUTHOR.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWork(): ?Work
    {
        return $this->work;
    }

    public function getContributor(): ?Contributor
    {
        return $this->contributor;
    }

    public function getRole(): ContributorRole
    {
        return $this->role;
    }

    public function setWork(?Work $work): void
    {
        $this->work = $work;
    }

    public function setContributor(?Contributor $contributor): void
    {
        $this->contributor = $contributor;
    }
}
