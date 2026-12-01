<?php

namespace App\Entity;

use App\Enum\ContributionRole;
use App\Enum\DocumentType;
use App\Repository\WorkRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Œuvre : la création intellectuelle, indépendamment de ses publications.
 */
#[ORM\Entity(repositoryClass: WorkRepository::class)]
#[ORM\Index(columns: ['title'])]
class Work
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $title = '';

    #[ORM\Column(length: 10, enumType: DocumentType::class)]
    private DocumentType $type = DocumentType::Book;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $summary = null;

    #[ORM\Column(nullable: true)]
    private ?int $firstPublishedYear = null;

    /** @var Collection<int, Edition> */
    #[ORM\OneToMany(targetEntity: Edition::class, mappedBy: 'work', cascade: ['persist'], orphanRemoval: true)]
    private Collection $editions;

    /** @var Collection<int, Contribution> */
    #[ORM\OneToMany(targetEntity: Contribution::class, mappedBy: 'work', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributions;

    public function __construct()
    {
        $this->editions = new ArrayCollection();
        $this->contributions = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getTitle(): string { return $this->title; }
    public function setTitle(?string $title): static { $this->title = $title ?? ''; return $this; }

    public function getType(): DocumentType { return $this->type; }
    public function setType(DocumentType $type): static { $this->type = $type; return $this; }

    public function getSummary(): ?string { return $this->summary; }
    public function setSummary(?string $summary): static { $this->summary = $summary; return $this; }

    public function getFirstPublishedYear(): ?int { return $this->firstPublishedYear; }
    public function setFirstPublishedYear(?int $y): static { $this->firstPublishedYear = $y; return $this; }

    /** @return Collection<int, Edition> */
    public function getEditions(): Collection { return $this->editions; }

    public function addEdition(Edition $edition): static
    {
        if (!$this->editions->contains($edition)) {
            $this->editions->add($edition);
            $edition->setWork($this);
        }
        return $this;
    }

    public function removeEdition(Edition $edition): static
    {
        $this->editions->removeElement($edition);
        return $this;
    }

    /** @return Collection<int, Contribution> */
    public function getContributions(): Collection { return $this->contributions; }

    public function addContribution(Contribution $c): static
    {
        if (!$this->contributions->contains($c)) {
            $this->contributions->add($c);
            $c->setWork($this);
        }
        return $this;
    }

    public function removeContribution(Contribution $c): static
    {
        $this->contributions->removeElement($c);
        return $this;
    }

    /** Noms des créateurs principaux (auteurs, scénaristes, illustrateurs, réalisateurs). */
    public function getCreatorsLabel(): string
    {
        $names = [];
        foreach ($this->contributions as $c) {
            if ($c->getRole() !== ContributionRole::Translator) {
                $names[] = $c->getContributor()?->getName();
            }
        }
        return implode(', ', array_filter(array_unique($names)));
    }

    public function getCoverUrl(): ?string
    {
        foreach ($this->editions as $e) {
            if ($e->getCoverUrl()) {
                return $e->getCoverUrl();
            }
        }
        return null;
    }

    public function __toString(): string { return $this->title; }
}
