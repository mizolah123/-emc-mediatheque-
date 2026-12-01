<?php

namespace App\Entity;

use App\Repository\EditionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Édition : une publication donnée d'une œuvre (ISBN, éditeur, langue…).
 */
#[ORM\Entity(repositoryClass: EditionRepository::class)]
#[UniqueEntity('isbn')]
class Edition
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'editions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'Choisissez l\'œuvre dont c\'est une édition.')]
    private ?Work $work = null;

    /** ISBN normalisé (sans tirets), ou EAN pour les DVD. */
    #[ORM\Column(length: 13, unique: true, nullable: true)]
    #[Assert\Regex('/^(\d{9}[\dX]|\d{13})$/', message: 'ISBN-10 ou ISBN-13 attendu.')]
    private ?string $isbn = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $publisher = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1400, max: 2100)]
    private ?int $publishedYear = null;

    #[ORM\Column(length: 40, nullable: true)]
    private ?string $language = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    private ?int $pageCount = null;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $coverUrl = null;

    /** Prix de remplacement en centimes, facturé en cas de perte. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $replacementPriceCents = 15000;

    /** @var Collection<int, Copy> */
    #[ORM\OneToMany(targetEntity: Copy::class, mappedBy: 'edition', cascade: ['persist'])]
    private Collection $copies;

    /** @var Collection<int, Contribution> */
    #[ORM\OneToMany(targetEntity: Contribution::class, mappedBy: 'edition', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributions;

    public function __construct()
    {
        $this->copies = new ArrayCollection();
        $this->contributions = new ArrayCollection();
    }

    public static function normalizeIsbn(?string $isbn): ?string
    {
        if ($isbn === null) {
            return null;
        }
        $n = strtoupper(preg_replace('/[^0-9Xx]/', '', $isbn));
        return $n === '' ? null : $n;
    }

    public function getId(): ?int { return $this->id; }

    public function getWork(): ?Work { return $this->work; }
    public function setWork(?Work $work): static { $this->work = $work; return $this; }

    public function getIsbn(): ?string { return $this->isbn; }
    public function setIsbn(?string $isbn): static { $this->isbn = self::normalizeIsbn($isbn); return $this; }

    public function getPublisher(): ?string { return $this->publisher; }
    public function setPublisher(?string $p): static { $this->publisher = $p; return $this; }

    public function getPublishedYear(): ?int { return $this->publishedYear; }
    public function setPublishedYear(?int $y): static { $this->publishedYear = $y; return $this; }

    public function getLanguage(): ?string { return $this->language; }
    public function setLanguage(?string $l): static { $this->language = $l; return $this; }

    public function getPageCount(): ?int { return $this->pageCount; }
    public function setPageCount(?int $n): static { $this->pageCount = $n; return $this; }

    public function getCoverUrl(): ?string { return $this->coverUrl; }
    public function setCoverUrl(?string $u): static { $this->coverUrl = $u; return $this; }

    public function getReplacementPriceCents(): int { return $this->replacementPriceCents; }
    public function setReplacementPriceCents(?int $c): static { $this->replacementPriceCents = $c ?? 0; return $this; }

    /** @return Collection<int, Copy> */
    public function getCopies(): Collection { return $this->copies; }

    public function addCopy(Copy $copy): static
    {
        if (!$this->copies->contains($copy)) {
            $this->copies->add($copy);
            $copy->setEdition($this);
        }
        return $this;
    }

    /** @return Collection<int, Contribution> */
    public function getContributions(): Collection { return $this->contributions; }

    public function addContribution(Contribution $c): static
    {
        if (!$this->contributions->contains($c)) {
            $this->contributions->add($c);
            $c->setEdition($this);
        }
        return $this;
    }

    public function removeContribution(Contribution $c): static
    {
        $this->contributions->removeElement($c);
        return $this;
    }

    public function __toString(): string
    {
        $label = (string) $this->work;
        if ($this->publisher) {
            $label .= ' — '.$this->publisher;
        }
        if ($this->publishedYear) {
            $label .= ' ('.$this->publishedYear.')';
        }
        return $label;
    }
}
