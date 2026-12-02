<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContributorRole;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'edition_contribution')]
#[ORM\UniqueConstraint(name: 'uniq_edition_contribution', columns: ['edition_id', 'contributor_id', 'role'])]
#[UniqueEntity(fields: ['edition', 'contributor', 'role'], message: 'Cette contribution existe déjà.')]
class EditionContribution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        #[Assert\NotNull]
        private ?Edition $edition = null,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        #[Assert\NotNull]
        private ?Contributor $contributor = null,
        #[ORM\Column(length: 20, enumType: ContributorRole::class)]
        private ContributorRole $role = ContributorRole::TRANSLATOR,
    ) {
        if ($role === ContributorRole::AUTHOR) {
            throw new InvalidArgumentException('Les auteurs sont associés à l’œuvre.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEdition(): ?Edition
    {
        return $this->edition;
    }

    public function getContributor(): ?Contributor
    {
        return $this->contributor;
    }

    public function getRole(): ContributorRole
    {
        return $this->role;
    }

    public function setEdition(?Edition $edition): void
    {
        $this->edition = $edition;
    }

    public function setContributor(?Contributor $contributor): void
    {
        $this->contributor = $contributor;
    }

    public function setRole(ContributorRole $role): void
    {
        if ($role === ContributorRole::AUTHOR) {
            throw new InvalidArgumentException('Les auteurs sont associés à l’œuvre.');
        }

        $this->role = $role;
    }
}
