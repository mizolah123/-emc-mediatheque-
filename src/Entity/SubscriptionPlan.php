<?php

namespace App\Entity;

use App\Repository\SubscriptionPlanRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formule d'abonnement : fixe le nombre de prêts simultanés, leur durée et les prolongations.
 */
#[ORM\Entity(repositoryClass: SubscriptionPlanRepository::class)]
class SubscriptionPlan
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 80, unique: true)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column]
    #[Assert\Positive]
    private int $maxLoans = 5;

    #[ORM\Column]
    #[Assert\Positive]
    private int $loanDurationDays = 21;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $maxRenewals = 1;

    /** Prix annuel en centimes. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    private int $yearlyPriceCents = 0;

    public function getId(): ?int { return $this->id; }

    public function getName(): string { return $this->name; }
    public function setName(?string $n): static { $this->name = $n ?? ''; return $this; }

    public function getMaxLoans(): int { return $this->maxLoans; }
    public function setMaxLoans(?int $n): static { $this->maxLoans = $n ?? 0; return $this; }

    public function getLoanDurationDays(): int { return $this->loanDurationDays; }
    public function setLoanDurationDays(?int $n): static { $this->loanDurationDays = $n ?? 0; return $this; }

    public function getMaxRenewals(): int { return $this->maxRenewals; }
    public function setMaxRenewals(?int $n): static { $this->maxRenewals = $n ?? 0; return $this; }

    public function getYearlyPriceCents(): int { return $this->yearlyPriceCents; }
    public function setYearlyPriceCents(?int $c): static { $this->yearlyPriceCents = $c ?? 0; return $this; }

    public function __toString(): string
    {
        return sprintf('%s (%d prêts / %d j)', $this->name, $this->maxLoans, $this->loanDurationDays);
    }
}
