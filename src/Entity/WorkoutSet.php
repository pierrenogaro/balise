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

    /** La séance à laquelle appartient cette série (null = série « rapide », saisie sans séance). */
    #[ORM\ManyToOne(inversedBy: 'sets')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?WorkoutSession $session = null;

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
    public function getSession(): ?WorkoutSession { return $this->session; }

    /** Rattache la série à une séance ; elle prend alors la date de la séance. */
    public function inSession(WorkoutSession $session): static
    {
        $this->session = $session;
        $this->performedOn = $session->getPerformedOn();
        // On tient aussi l'autre côté de la relation à jour : la séance voit la série sans être rechargée.
        if (!$session->getSets()->contains($this)) {
            $session->getSets()->add($this);
        }

        return $this;
    }
}
