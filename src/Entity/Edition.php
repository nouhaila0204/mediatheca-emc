<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EditionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EditionRepository::class)]
#[ORM\Table(name: 'edition')]
#[UniqueEntity(fields: ['isbn'], message: 'Cet ISBN est déjà utilisé par une autre édition.')]
#[ORM\UniqueConstraint(name: 'uniq_edition_ol_id', columns: ['open_library_id'])]
class Edition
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
        #[ORM\Column(length: 255)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        private string $title = '',
        #[ORM\Column(length: 13, nullable: true, unique: true)]
        #[Assert\Isbn(type: Assert\Isbn::ISBN_13)]
        #[Assert\Regex('/^97[89][0-9]{10}$/D')]
        #[Assert\Length(max: 13)]
        private ?string $isbn = null,
        #[ORM\Column(length: 150, nullable: true)]
        #[Assert\Length(max: 150)]
        private ?string $publisher = null,
        #[ORM\Column(nullable: true)]
        #[Assert\Range(min: 1, max: 9999)]
        private ?int $publicationYear = null,
        #[ORM\Column(length: 2048, nullable: true)]
        #[Assert\Url]
        #[Assert\Length(max: 2048)]
        private ?string $coverUrl = null,
        #[ORM\Column(length: 16, nullable: true)]
        #[Assert\Regex('/^OL[0-9]{1,12}M$/D')]
        private ?string $openLibraryId = null,
        #[ORM\Column(length: 100, nullable: true)]
        #[Assert\Length(max: 100)]
        private ?string $publicationDateLabel = null,
        #[ORM\Column(length: 3, nullable: true)]
        #[Assert\Regex('/^[a-z]{3}$/D')]
        private ?string $language = null,
        #[ORM\Column(type: 'text', nullable: true)]
        #[Assert\Length(max: 5000)]
        private ?string $description = null,
    ) {
    }

    public function getOpenLibraryId(): ?string
    {
        return $this->openLibraryId;
    }

    public function getPublicationDateLabel(): ?string
    {
        return $this->publicationDateLabel;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWork(): ?Work
    {
        return $this->work;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getIsbn(): ?string
    {
        return $this->isbn;
    }

    public function getPublisher(): ?string
    {
        return $this->publisher;
    }

    public function getPublicationYear(): ?int
    {
        return $this->publicationYear;
    }

    public function getCoverUrl(): ?string
    {
        return $this->coverUrl;
    }

    public function setWork(?Work $work): void
    {
        $this->work = $work;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function setIsbn(?string $isbn): void
    {
        $this->isbn = $isbn;
    }

    public function setPublisher(?string $publisher): void
    {
        $this->publisher = $publisher;
    }

    public function setPublicationYear(?int $publicationYear): void
    {
        $this->publicationYear = $publicationYear;
    }

    public function setCoverUrl(?string $coverUrl): void
    {
        $this->coverUrl = $coverUrl;
    }

    public function __toString(): string
    {
        return sprintf('%s (#%s)', $this->title, $this->id ?? 'nouveau');
    }
}
