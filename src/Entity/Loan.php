<?php

namespace App\Entity;

use App\Repository\LoanRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LoanRepository::class)]
#[ORM\Index(columns: ['returned_at'])]
#[ORM\Index(columns: ['due_at'])]
class Loan
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Copy $copy = null;

    #[ORM\ManyToOne(inversedBy: 'loans')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Member $member = null;

    /** Site où le prêt a été enregistré. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $site = null;

    #[ORM\Column]
    private \DateTimeImmutable $loanedAt;

    #[ORM\Column]
    private \DateTimeImmutable $dueAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    #[ORM\Column]
    private int $renewals = 0;

    public function __construct()
    {
        $this->loanedAt = new \DateTimeImmutable();
        $this->dueAt = new \DateTimeImmutable('+21 days');
    }

    public function getId(): ?int { return $this->id; }

    public function getCopy(): ?Copy { return $this->copy; }
    public function setCopy(?Copy $c): static { $this->copy = $c; return $this; }

    public function getMember(): ?Member { return $this->member; }
    public function setMember(?Member $m): static { $this->member = $m; return $this; }

    public function getSite(): ?Site { return $this->site; }
    public function setSite(?Site $s): static { $this->site = $s; return $this; }

    public function getLoanedAt(): \DateTimeImmutable { return $this->loanedAt; }
    public function setLoanedAt(\DateTimeImmutable $d): static { $this->loanedAt = $d; return $this; }

    public function getDueAt(): \DateTimeImmutable { return $this->dueAt; }
    public function setDueAt(\DateTimeImmutable $d): static { $this->dueAt = $d; return $this; }

    public function getReturnedAt(): ?\DateTimeImmutable { return $this->returnedAt; }
    public function setReturnedAt(?\DateTimeImmutable $d): static { $this->returnedAt = $d; return $this; }

    public function getRenewals(): int { return $this->renewals; }
    public function setRenewals(?int $n): static { $this->renewals = $n ?? 0; return $this; }

    public function isOpen(): bool { return $this->returnedAt === null; }

    public function isOverdue(\DateTimeImmutable $at): bool
    {
        return $this->getDaysLate($at) > 0;
    }

    /** Jours calendaires de retard (0 si rendu à temps ou pas encore échu). */
    public function getDaysLate(\DateTimeImmutable $at): int
    {
        $end = ($this->returnedAt ?? $at)->setTime(0, 0);
        $due = $this->dueAt->setTime(0, 0);
        if ($end <= $due) {
            return 0;
        }
        return (int) $due->diff($end)->days;
    }

    public function __toString(): string
    {
        return sprintf('#%d %s → %s', $this->id, $this->copy, $this->member);
    }
}
