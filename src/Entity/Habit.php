<?php

namespace App\Entity;

use App\Repository\HabitRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une habitude à cocher chaque jour (« Marcher 8 000 pas »).
 * Elle vient soit du catalogue de suggestions (catalogKey renseignée), soit de l'utilisateur.
 *
 * Les jours où elle a été faite sont des HabitLog ; si on supprime l'habitude, ses jours partent avec
 * (ON DELETE CASCADE en base).
 */
#[ORM\Entity(repositoryClass: HabitRepository::class)]
class Habit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(length: 120)]
    private string $name;

    /** Clé du catalogue de suggestions (null = habitude créée à la main). */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $catalogKey = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, string $name, ?string $catalogKey = null)
    {
        $this->user = $user;
        $this->name = mb_substr(trim($name), 0, 120);
        $this->catalogKey = $catalogKey;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getName(): string { return $this->name; }
    public function getCatalogKey(): ?string { return $this->catalogKey; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
