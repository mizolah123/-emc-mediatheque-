<?php

namespace App\Entity;

use App\Enum\ContributionRole;
use App\Repository\ContributionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Lien Contributeur <-> Œuvre ou Édition, qualifié par un rôle.
 * Les rôles de création (auteur, scénariste, réalisateur) vont sur l'œuvre ;
 * les rôles propres à une publication (traducteur…) vont sur l'édition.
 */
#[ORM\Entity(repositoryClass: ContributionRepository::class)]
class Contribution
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Contributor $contributor = null;

    #[ORM\Column(length: 20, enumType: ContributionRole::class)]
    private ContributionRole $role = ContributionRole::Author;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Work $work = null;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Edition $edition = null;

    #[ORM\Column]
    private int $position = 0;

    #[Assert\Callback]
    public function validateTarget(ExecutionContextInterface $context): void
    {
        if (($this->work === null) === ($this->edition === null)) {
            $context->buildViolation('Une contribution porte soit sur une œuvre, soit sur une édition.')
                ->atPath('work')->addViolation();
        }
    }

    public function getId(): ?int { return $this->id; }

    public function getContributor(): ?Contributor { return $this->contributor; }
    public function setContributor(?Contributor $c): static { $this->contributor = $c; return $this; }

    public function getRole(): ContributionRole { return $this->role; }
    public function setRole(ContributionRole $r): static { $this->role = $r; return $this; }

    public function getWork(): ?Work { return $this->work; }
    public function setWork(?Work $w): static { $this->work = $w; return $this; }

    public function getEdition(): ?Edition { return $this->edition; }
    public function setEdition(?Edition $e): static { $this->edition = $e; return $this; }

    public function getPosition(): int { return $this->position; }
    public function setPosition(?int $p): static { $this->position = $p ?? 0; return $this; }

    public function __toString(): string
    {
        return sprintf('%s (%s)', $this->contributor, $this->role->label());
    }
}
