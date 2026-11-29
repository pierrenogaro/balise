<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Compte de connexion. En v1 il n'y en a qu'un (créé via app:create-user). */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '"user"')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180, unique: true)]
    private string $email;

    #[ORM\Column]
    private string $password = '';

    #[ORM\Column(length: 60, nullable: true)]
    private ?string $firstName = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /** Date d'acceptation des CGU et de la politique de confidentialité (preuve du consentement). */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $termsAcceptedAt = null;

    /** Date du consentement EXPLICITE au traitement des données de santé (RGPD art. 9). */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $healthConsentAt = null;

    /** Rôles en plus de ROLE_USER (ex. ROLE_ADMIN). Tout le monde a ROLE_USER : voir getRoles(). */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    private array $roles = [];

    /** Dernière connexion par formulaire de connexion (null = jamais connecté). */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    /** Dernière activité (dernière page ouverte, à 5 minutes près). */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt = null;

    /** Date de suspension du compte par un administrateur (null = compte actif). */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $disabledAt = null;

    public const ROLE_ADMIN = 'ROLE_ADMIN';

    public function __construct() { $this->createdAt = new \DateTimeImmutable(); }

    public function isAdmin(): bool { return in_array(self::ROLE_ADMIN, $this->roles, true); }

    public function setAdmin(bool $admin): static
    {
        $roles = array_values(array_diff($this->roles, [self::ROLE_ADMIN]));
        $this->roles = $admin ? [...$roles, self::ROLE_ADMIN] : $roles;

        return $this;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable { return $this->lastLoginAt; }
    public function getLastSeenAt(): ?\DateTimeImmutable { return $this->lastSeenAt; }
    public function getDisabledAt(): ?\DateTimeImmutable { return $this->disabledAt; }
    public function isDisabled(): bool { return $this->disabledAt !== null; }
    public function disable(): static { $this->disabledAt ??= new \DateTimeImmutable(); return $this; }
    public function enable(): static { $this->disabledAt = null; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getTermsAcceptedAt(): ?\DateTimeImmutable { return $this->termsAcceptedAt; }
    public function getHealthConsentAt(): ?\DateTimeImmutable { return $this->healthConsentAt; }
    public function recordConsents(): static { $this->termsAcceptedAt = $this->healthConsentAt = new \DateTimeImmutable(); return $this; }

    public function getId(): ?int { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): static { $this->email = mb_strtolower($email); return $this; }
    public function getFirstName(): ?string { return $this->firstName; }
    public function setFirstName(?string $name): static { $name = $name !== null ? trim(preg_replace('/\s+/u', ' ', $name)) : ''; $this->firstName = $name !== '' ? mb_substr($name, 0, 60) : null; return $this; }
    public function getUserIdentifier(): string { return $this->email; }
    public function getRoles(): array { return array_values(array_unique([...$this->roles, 'ROLE_USER'])); }
    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): static { $this->password = $password; return $this; }
}
