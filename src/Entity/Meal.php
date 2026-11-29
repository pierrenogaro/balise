<?php

namespace App\Entity;

use App\Repository\MealRepository;
use Doctrine\ORM\Mapping as ORM;

/** Un repas estimé par l'IA (ce sont des ESTIMATIONS, pas des mesures). */
#[ORM\Entity(repositoryClass: MealRepository::class)]
class Meal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $eatenAt;

    #[ORM\Column(length: 255)] private string $name;
    #[ORM\Column] private int $kcal = 0;
    #[ORM\Column] private float $protein = 0;
    #[ORM\Column] private float $carbs = 0;
    #[ORM\Column] private float $fat = 0;
    #[ORM\Column(type: 'text', nullable: true)] private ?string $advice = null;

    public function __construct(User $user, string $name, \DateTimeImmutable $eatenAt)
    {
        $this->user = $user;
        $this->name = mb_substr($name, 0, 255);
        $this->eatenAt = $eatenAt;
    }

    public function getId(): ?int { return $this->id; }
    public function getEatenAt(): \DateTimeImmutable { return $this->eatenAt; }

    /** Corrige la date et l'heure du repas (ex. repas saisi après coup). */
    public function setEatenAt(\DateTimeImmutable $eatenAt): static
    {
        $this->eatenAt = $eatenAt;

        return $this;
    }
    public function getName(): string { return $this->name; }
    public function getKcal(): int { return $this->kcal; }
    public function getProtein(): float { return $this->protein; }
    public function getCarbs(): float { return $this->carbs; }
    public function getFat(): float { return $this->fat; }
    public function getAdvice(): ?string { return $this->advice; }

    public function setMacros(int $kcal, float $protein, float $carbs, float $fat, ?string $advice): static
    {
        $this->kcal = max(0, $kcal);
        $this->protein = max(0, $protein);
        $this->carbs = max(0, $carbs);
        $this->fat = max(0, $fat);
        $this->advice = $advice;

        return $this;
    }
}
