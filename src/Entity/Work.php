<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DocumentType;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'catalog_work')]
#[ORM\Index(name: 'idx_work_title', columns: ['title'])]
#[ORM\UniqueConstraint(name: 'uniq_work_ol_id', columns: ['open_library_id'])]
class Work
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 255)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        private string $title = '',
        #[ORM\Column(length: 20, enumType: DocumentType::class)]
        private DocumentType $documentType = DocumentType::BOOK,
        #[ORM\Column(length: 16, nullable: true)]
        #[Assert\Regex('/^OL[0-9]{1,12}W$/D')]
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

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDocumentType(): DocumentType
    {
        return $this->documentType;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function setDocumentType(DocumentType $documentType): void
    {
        $this->documentType = $documentType;
    }

    public function __toString(): string
    {
        return $this->title;
    }
}
