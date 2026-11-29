<?php

namespace App\Coach;

/** Estimation d'un repas renvoyée par l'IA (déjà validée). */
final readonly class MealEstimate
{
    public function __construct(
        public string $name,
        public int $kcal,
        public float $protein,
        public float $carbs,
        public float $fat,
        public ?string $advice,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'name' => $this->name, 'kcal' => $this->kcal, 'protein' => $this->protein,
            'carbs' => $this->carbs, 'fat' => $this->fat, 'advice' => $this->advice,
        ];
    }
}
