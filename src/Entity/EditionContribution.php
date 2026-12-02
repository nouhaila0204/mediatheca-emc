<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ContributorRole;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Entity]
#[ORM\Table(name: 'edition_contribution')]
#[ORM\UniqueConstraint(name: 'uniq_edition_contribution', columns: ['edition_id', 'contributor_id', 'role'])]
class EditionContribution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Edition $edition,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Contributor $contributor,
        #[ORM\Column(length: 20, enumType: ContributorRole::class)]
        private ContributorRole $role,
    ) {
        if ($role === ContributorRole::AUTHOR) {
            throw new InvalidArgumentException('Les auteurs sont associés à l’œuvre.');
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEdition(): Edition
    {
        return $this->edition;
    }

    public function getContributor(): Contributor
    {
        return $this->contributor;
    }

    public function getRole(): ContributorRole
    {
        return $this->role;
    }
}
