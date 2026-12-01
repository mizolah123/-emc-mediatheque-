<?php

namespace App\Entity;

use App\Repository\MemberRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Adhérent : profil métier rattaché à un compte utilisateur.
 */
#[ORM\Entity(repositoryClass: MemberRepository::class)]
#[UniqueEntity('cardNumber')]
class Member
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne(inversedBy: 'member', cascade: ['persist'])]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?User $user = null;

    #[ORM\Column(length: 20, unique: true)]
    #[Assert\NotBlank]
    private string $cardNumber = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?SubscriptionPlan $plan = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $homeSite = null;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $subscriptionEndsAt;

    #[ORM\Column(length: 30, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Loan> */
    #[ORM\OneToMany(targetEntity: Loan::class, mappedBy: 'member')]
    #[ORM\OrderBy(['loanedAt' => 'DESC'])]
    private Collection $loans;

    /** @var Collection<int, Reservation> */
    #[ORM\OneToMany(targetEntity: Reservation::class, mappedBy: 'member')]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $reservations;

    /** @var Collection<int, Penalty> */
    #[ORM\OneToMany(targetEntity: Penalty::class, mappedBy: 'member')]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    private Collection $penalties;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->subscriptionEndsAt = new \DateTimeImmutable('+1 year midnight');
        $this->loans = new ArrayCollection();
        $this->reservations = new ArrayCollection();
        $this->penalties = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }

    public function getUser(): ?User { return $this->user; }
    public function setUser(?User $u): static
    {
        $this->user = $u;
        $u?->setMember($this);
        return $this;
    }

    public function getCardNumber(): string { return $this->cardNumber; }
    public function setCardNumber(?string $n): static { $this->cardNumber = $n ?? ''; return $this; }

    public function getPlan(): ?SubscriptionPlan { return $this->plan; }
    public function setPlan(?SubscriptionPlan $p): static { $this->plan = $p; return $this; }

    public function getHomeSite(): ?Site { return $this->homeSite; }
    public function setHomeSite(?Site $s): static { $this->homeSite = $s; return $this; }

    public function getSubscriptionEndsAt(): \DateTimeImmutable { return $this->subscriptionEndsAt; }
    /** Champ vidé dans le formulaire : on garde l'échéance par défaut (dans un an). */
    public function setSubscriptionEndsAt(?\DateTimeImmutable $d): static { $this->subscriptionEndsAt = $d ?? $this->subscriptionEndsAt; return $this; }

    public function isSubscriptionActive(\DateTimeImmutable $at): bool
    {
        return $this->subscriptionEndsAt->setTime(0, 0) >= $at->setTime(0, 0);
    }

    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $p): static { $this->phone = $p; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function setCreatedAt(\DateTimeImmutable $d): static { $this->createdAt = $d; return $this; }

    /** @return Collection<int, Loan> */
    public function getLoans(): Collection { return $this->loans; }

    /** @return Collection<int, Reservation> */
    public function getReservations(): Collection { return $this->reservations; }

    /** @return Collection<int, Penalty> */
    public function getPenalties(): Collection { return $this->penalties; }

    public function getFullName(): string { return $this->user?->getFullName() ?? ''; }

    public function __toString(): string
    {
        return sprintf('%s (%s)', $this->getFullName(), $this->cardNumber);
    }
}
