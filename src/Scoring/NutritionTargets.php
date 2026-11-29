<?php

namespace App\Scoring;

/** Objectifs nutritionnels du jour (ce sont des ESTIMATIONS). */
final readonly class NutritionTargets
{
    public function __construct(
        public int $kcal,
        public int $proteinMin,
        public int $proteinMax,
        public int $carbs,
        public int $fat,
        public int $baseKcal,       // dépense de base (poids × 24 × 1,35)
        public int $activityKcal,   // dépense des séances du jour
    ) {
    }
}
