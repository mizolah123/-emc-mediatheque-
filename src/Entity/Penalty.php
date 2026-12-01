<?php

namespace App\Entity;

use App\Enum\PenaltyReason;
use App\Repository\PenaltyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: PenaltyRepository::class)]
class Penalty
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'penalties')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Choisissez l\'adhérent concerné.')]
    private ?Member $member = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Loan $loan = null;

    #[ORM\Column(length: 20, enumType: PenaltyReason::class)]
    private PenaltyReason $reason = PenaltyReason::Late;

    #[ORM\Column]
    #[Assert\Positive(message: 'Le montant doit être supérieur à zéro.')]
    private int $amountCents = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $note = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function getMember(): ?Member { return $this->member; }
    public function setMember(?Member $m): static { $this->member = $m; return $this; }

    public function getLoan(): ?Loan { return $this->loan; }
    public function setLoan(?Loan $l): static { $this->loan = $l; return $this; }

    public function getReason(): PenaltyReason { return $this->reason; }
    public function setReason(PenaltyReason $r): static { $this->reason = $r; return $this; }

    public function getAmountCents(): int { return $this->amountCents; }
    public function setAmountCents(?int $c): static { $this->amountCents = $c ?? 0; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $d): static { $this->createdAt = $d; return $this; }

    public function getPaidAt(): ?\DateTimeImmutable { return $this->paidAt; }
    public function setPaidAt(?\DateTimeImmutable $d): static { $this->paidAt = $d; return $this; }

    public function isPaid(): bool { return $this->paidAt !== null; }

    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $n): static { $this->note = $n; return $this; }

    public function __toString(): string
    {
        return sprintf('%s %.2f DH', $this->reason->label(), $this->amountCents / 100);
    }
}
