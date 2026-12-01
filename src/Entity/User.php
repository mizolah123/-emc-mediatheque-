<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[UniqueEntity('email')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const ROLE_MEMBER = 'ROLE_MEMBER';
    public const ROLE_LIBRARIAN = 'ROLE_LIBRARIAN';
    public const ROLE_ADMIN = 'ROLE_ADMIN';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank, Assert\Email]
    private string $email = '';

    /** @var list<string> */
    #[ORM\Column]
    private array $roles = [];

    #[ORM\Column]
    private string $password = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private string $firstName = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private string $lastName = '';

    #[ORM\OneToOne(targetEntity: Member::class, mappedBy: 'user')]
    private ?Member $member = null;

    public function getId(): ?int { return $this->id; }

    public function getEmail(): string { return $this->email; }
    public function setEmail(?string $email): static { $this->email = mb_strtolower(trim((string) $email)); return $this; }

    public function getUserIdentifier(): string { return $this->email; }

    /** @return list<string> */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';
        return array_values(array_unique($roles));
    }

    /** @param list<string> $roles */
    public function setRoles(array $roles): static { $this->roles = array_values($roles); return $this; }

    public function getPassword(): string { return $this->password; }
    public function setPassword(?string $password): static { $this->password = $password ?? ''; return $this; }

    public function getFirstName(): string { return $this->firstName; }
    public function setFirstName(?string $n): static { $this->firstName = $n ?? ''; return $this; }

    public function getLastName(): string { return $this->lastName; }
    public function setLastName(?string $n): static { $this->lastName = $n ?? ''; return $this; }

    public function getFullName(): string { return trim($this->firstName.' '.$this->lastName); }

    public function getMember(): ?Member { return $this->member; }
    public function setMember(?Member $m): static { $this->member = $m; return $this; }

    public function eraseCredentials(): void {}

    public function __toString(): string { return $this->getFullName().' <'.$this->email.'>'; }
}
