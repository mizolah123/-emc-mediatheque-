<?php

namespace App\Entity;

use App\Enum\TransferStatus;
use App\Repository\TransferRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Circulation d'un exemplaire d'un site à l'autre (pour une réservation ou un retour au site propriétaire).
 */
#[ORM\Entity(repositoryClass: TransferRepository::class)]
class Transfer
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Copy $copy = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $fromSite = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $toSite = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Reservation $reservation = null;

    #[ORM\Column(length: 20, enumType: TransferStatus::class)]
    private TransferStatus $status = TransferStatus::InProgress;

    #[ORM\Column]
    private \DateTimeImmutable $sentAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $reason = null;

    public function __construct()
    {
        $this->sentAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function getCopy(): ?Copy { return $this->copy; }
    public function setCopy(?Copy $c): static { $this->copy = $c; return $this; }

    public function getFromSite(): ?Site { return $this->fromSite; }
    public function setFromSite(?Site $s): static { $this->fromSite = $s; return $this; }

    public function getToSite(): ?Site { return $this->toSite; }
    public function setToSite(?Site $s): static { $this->toSite = $s; return $this; }

    public function getReservation(): ?Reservation { return $this->reservation; }
    public function setReservation(?Reservation $r): static { $this->reservation = $r; return $this; }

    public function getStatus(): TransferStatus { return $this->status; }
    public function setStatus(TransferStatus $s): static { $this->status = $s; return $this; }

    public function getSentAt(): \DateTimeImmutable { return $this->sentAt; }
    public function setSentAt(\DateTimeImmutable $d): static { $this->sentAt = $d; return $this; }

    public function getReceivedAt(): ?\DateTimeImmutable { return $this->receivedAt; }
    public function setReceivedAt(?\DateTimeImmutable $d): static { $this->receivedAt = $d; return $this; }

    public function getReason(): ?string { return $this->reason; }
    public function setReason(?string $r): static { $this->reason = $r; return $this; }

    public function __toString(): string
    {
        return sprintf('%s : %s → %s', $this->copy?->getBarcode(), $this->fromSite, $this->toSite);
    }
}
