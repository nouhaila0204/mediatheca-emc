<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EditionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EditionRepository::class)]
#[ORM\Table(name: 'edition')]
class Edition
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
        private Work $work,
        #[ORM\Column(length: 255)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        private string $title,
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
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWork(): Work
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
}
