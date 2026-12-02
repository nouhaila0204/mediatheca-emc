<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'contributor')]
#[ORM\UniqueConstraint(name: 'uniq_contributor_ol_id', columns: ['open_library_id'])]
class Contributor
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 255)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        private string $name = '',
        #[ORM\Column(length: 16, nullable: true)]
        #[Assert\Regex('/^OL[0-9]{1,12}A$/D')]
        private ?string $openLibraryId = null,
    ) {
    }

    public function getOpenLibraryId(): ?string
    {
        return $this->openLibraryId;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
