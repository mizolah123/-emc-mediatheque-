<?php

namespace App\Entity;

use App\Enum\CopyStatus;
use App\Repository\CopyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Exemplaire physique d'une édition.
 * homeSite = site propriétaire ; currentSite = où il se trouve (ou sa destination s'il est en transit).
 */
#[ORM\Entity(repositoryClass: CopyRepository::class)]
#[ORM\Table(name: 'copy_item')]
#[ORM\Index(columns: ['status'])]
#[UniqueEntity('barcode')]
class Copy
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 20, unique: true)]
    #[Assert\NotBlank]
    private string $barcode = '';

    #[ORM\ManyToOne(inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Edition $edition = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $homeSite = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $currentSite = null;

    #[ORM\Column(length: 20, enumType: CopyStatus::class)]
    private CopyStatus $status = CopyStatus::Available;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $acquiredAt;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    public function __construct()
    {
        $this->acquiredAt = new \DateTimeImmutable('today');
    }

    public function getId(): ?int { return $this->id; }

    public function getBarcode(): string { return $this->barcode; }
    public function setBarcode(?string $b): static { $this->barcode = $b ?? ''; return $this; }

    public function getEdition(): ?Edition { return $this->edition; }
    public function setEdition(?Edition $e): static { $this->edition = $e; return $this; }

    public function getHomeSite(): ?Site { return $this->homeSite; }
    public function setHomeSite(?Site $s): static
    {
        $this->homeSite = $s;
        $this->currentSite ??= $s;
        return $this;
    }

    public function getCurrentSite(): ?Site { return $this->currentSite; }
    public function setCurrentSite(?Site $s): static { $this->currentSite = $s; return $this; }

    public function getStatus(): CopyStatus { return $this->status; }
    public function setStatus(CopyStatus $s): static { $this->status = $s; return $this; }

    public function getAcquiredAt(): \DateTimeImmutable { return $this->acquiredAt; }
    /** Champ vidé dans le formulaire : on garde la date par défaut (aujourd'hui). */
    public function setAcquiredAt(?\DateTimeImmutable $d): static { $this->acquiredAt = $d ?? $this->acquiredAt; return $this; }

    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $n): static { $this->note = $n; return $this; }

    public function __toString(): string
    {
        return sprintf('%s — %s', $this->barcode, $this->edition?->getWork());
    }
}
