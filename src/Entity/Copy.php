<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\CopyStatus;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'catalog_copy')]
#[ORM\Index(name: 'idx_copy_edition_status_library', columns: ['edition_id', 'status', 'library_id'])]
class Copy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, enumType: CopyStatus::class)]
    private CopyStatus $status = CopyStatus::AVAILABLE;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Edition $edition,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Library $library,
        #[ORM\Column(length: 64, unique: true)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 64)]
        private string $barcode,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEdition(): Edition
    {
        return $this->edition;
    }

    public function getLibrary(): Library
    {
        return $this->library;
    }

    public function getBarcode(): string
    {
        return $this->barcode;
    }

    public function getStatus(): CopyStatus
    {
        return $this->status;
    }

    public function changeStatus(CopyStatus $status): void
    {
        $this->status = $status;
    }

    public function relocate(Library $library): void
    {
        $this->library = $library;
    }
}
