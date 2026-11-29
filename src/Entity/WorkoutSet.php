<?php

namespace App\Entity;

use App\Repository\WorkoutSetRepository;
use Doctrine\ORM\Mapping as ORM;

/** Une série de musculation (exercice, reps, charge). */
#[ORM\Entity(repositoryClass: WorkoutSetRepository::class)]
#[ORM\Index(columns: ['user_id', 'performed_on'])]
class WorkoutSet
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $performedOn;

    #[ORM\Column(length: 120)]
    private string $exercise;

    #[ORM\Column]
    private int $reps;

    #[ORM\Column]
    private float $weightKg;

    public function __construct(User $user, \DateTimeImmutable $performedOn, string $exercise, int $reps, float $weightKg)
    {
        $this->user = $user;
        $this->performedOn = $performedOn->setTime(0, 0);
        $this->exercise = mb_substr(trim($exercise), 0, 120);
        $this->reps = max(1, $reps);
        $this->weightKg = max(0, $weightKg);
    }

    public function getId(): ?int { return $this->id; }
    public function getPerformedOn(): \DateTimeImmutable { return $this->performedOn; }
    public function getExercise(): string { return $this->exercise; }
    public function getReps(): int { return $this->reps; }
    public function getWeightKg(): float { return $this->weightKg; }
}
