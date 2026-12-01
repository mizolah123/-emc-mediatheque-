<?php

namespace App\Entity;

use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Réservation d'une édition. La file d'attente est l'ordre de createdAt (puis id)
 * parmi les réservations en attente de la même édition.
 */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\Index(columns: ['status'])]
class Reservation
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Member $member = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Edition $edition = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $pickupSite = null;

    #[ORM\Column(length: 20, enumType: ReservationStatus::class)]
    private ReservationStatus $status = ReservationStatus::Waiting;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** Exemplaire attribué quand vient son tour. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Copy $assignedCopy = null;

    /** Date de mise de côté au site de retrait. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $readyAt = null;

    /** Date limite de retrait. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $expiresAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function getMember(): ?Member { return $this->member; }
    public function setMember(?Member $m): static { $this->member = $m; return $this; }

    public function getEdition(): ?Edition { return $this->edition; }
    public function setEdition(?Edition $e): static { $this->edition = $e; return $this; }

    public function getPickupSite(): ?Site { return $this->pickupSite; }
    public function setPickupSite(?Site $s): static { $this->pickupSite = $s; return $this; }

    public function getStatus(): ReservationStatus { return $this->status; }
    public function setStatus(ReservationStatus $s): static { $this->status = $s; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $d): static { $this->createdAt = $d; return $this; }

    public function getAssignedCopy(): ?Copy { return $this->assignedCopy; }
    public function setAssignedCopy(?Copy $c): static { $this->assignedCopy = $c; return $this; }

    public function getReadyAt(): ?\DateTimeImmutable { return $this->readyAt; }
    public function setReadyAt(?\DateTimeImmutable $d): static { $this->readyAt = $d; return $this; }

    public function getExpiresAt(): ?\DateTimeImmutable { return $this->expiresAt; }
    public function setExpiresAt(?\DateTimeImmutable $d): static { $this->expiresAt = $d; return $this; }

    public function getClosedAt(): ?\DateTimeImmutable { return $this->closedAt; }
    public function setClosedAt(?\DateTimeImmutable $d): static { $this->closedAt = $d; return $this; }

    public function isActive(): bool { return $this->status->isActive(); }

    public function __toString(): string
    {
        return sprintf('#%d %s — %s', $this->id, $this->edition?->getWork(), $this->member);
    }
}
