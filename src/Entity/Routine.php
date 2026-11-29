<?php

namespace App\Entity;

use App\Repository\RoutineRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une routine : un modèle de séance enregistré (« Haut du corps ») qu'on relance en un geste.
 *
 * Les exercices sont stockés en JSON : [{exercise, sets, reps, weightKg}, …].
 */
#[ORM\Entity(repositoryClass: RoutineRepository::class)]
class Routine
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

    /** @var list<array{exercise: string, sets: int, reps: int, weightKg: float}> */
    #[ORM\Column(type: Types::JSON)]
    private array $exercises = [];

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /** @param list<array{exercise: string, sets: int, reps: int, weightKg: float}> $exercises */
    public function __construct(User $user, string $name, array $exercises)
    {
        $this->user = $user;
        $name = mb_substr(trim($name), 0, 120);
        $this->name = $name === '' ? 'Ma routine' : $name;
        $this->exercises = array_values($exercises);
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getUser(): User { return $this->user; }
    public function getName(): string { return $this->name; }

    /** @return list<array{exercise: string, sets: int, reps: int, weightKg: float}> */
    public function getExercises(): array { return $this->exercises; }
}
