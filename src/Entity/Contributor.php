<?php

namespace App\Entity;

use App\Repository\ContributorRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ContributorRepository::class)]
#[ORM\Index(columns: ['name'])]
class Contributor
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $name = '';

    /** Identifiant Open Library de l'auteur (ex. OL23919A), si connu. */
    #[ORM\Column(length: 30, nullable: true)]
    private ?string $openLibraryKey = null;

    public function getId(): ?int { return $this->id; }

    public function getName(): string { return $this->name; }
    public function setName(?string $name): static { $this->name = $name ?? ''; return $this; }

    public function getOpenLibraryKey(): ?string { return $this->openLibraryKey; }
    public function setOpenLibraryKey(?string $k): static { $this->openLibraryKey = $k; return $this; }

    public function __toString(): string { return $this->name; }
}
