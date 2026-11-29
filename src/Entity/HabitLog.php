<?php

namespace App\Entity;

use App\Repository\HabitLogRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * « Cette habitude a été faite ce jour-là ». Une seule ligne par habitude et par jour
 * (contrainte d'unicité en base : cocher deux fois ne crée pas de doublon).
 */
#[ORM\Entity(repositoryClass: HabitLogRepository::class)]
#[ORM\UniqueConstraint(name: 'habit_day_unique', columns: ['habit_id', 'day'])]
class HabitLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Habit $habit;

    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $day;

    public function __construct(Habit $habit, \DateTimeImmutable $day)
    {
        $this->habit = $habit;
        $this->day = $day->setTime(0, 0);
    }

    public function getId(): ?int { return $this->id; }
    public function getHabit(): Habit { return $this->habit; }
    public function getDay(): \DateTimeImmutable { return $this->day; }
}
