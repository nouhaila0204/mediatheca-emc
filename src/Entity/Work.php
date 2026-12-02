<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\DocumentType;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'catalog_work')]
#[ORM\Index(name: 'idx_work_title', columns: ['title'])]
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
        private string $title,
        #[ORM\Column(length: 20, enumType: DocumentType::class)]
        private DocumentType $documentType,
    ) {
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
}
