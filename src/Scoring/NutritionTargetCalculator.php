<?php

namespace App\Scoring;

use App\Enum\Goal;

/**
 * Objectif calorique du jour :
 *   (poids × 24 × 1,35  +  calories des séances du jour) ajusté selon l'objectif.
 * Protéines : 1,8 à 2 g/kg. Lipides : 25 % des calories. Glucides : le reste.
 */
final class NutritionTargetCalculator
{
    public function calculate(?float $weightKg, Goal $goal, float $activityKcal = 0): ?NutritionTargets
    {
        if ($weightKg === null || $weightKg <= 0) {
            return null; // sans poids, impossible d'estimer
        }

        $base = $weightKg * 24 * 1.35;
        $adjust = match ($goal) {
            Goal::Lose => 0.85,
            Goal::Maintain => 1.0,
            Goal::Gain => 1.10,
        };
        // Plancher de sécurité : on ne propose jamais moins de 1 200 kcal (restriction dangereuse sinon).
        $kcal = max(1200.0, ($base + $activityKcal) * $adjust);

        $proteinMin = $weightKg * 1.8;
        $proteinMax = $weightKg * 2.0;
        $fat = $kcal * 0.25 / 9;
        // Glucides = calories restantes une fois les protéines (moyenne) et lipides retirés, 4 kcal/g.
        $carbs = max(0, ($kcal - ($proteinMin + $proteinMax) / 2 * 4 - $fat * 9) / 4);

        return new NutritionTargets(
            (int) round($kcal),
            (int) round($proteinMin),
            (int) round($proteinMax),
            (int) round($carbs),
            (int) round($fat),
            (int) round($base),
            (int) round($activityKcal),
        );
    }
}
