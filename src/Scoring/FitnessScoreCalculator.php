<?php

namespace App\Scoring;

/**
 * Calcule le score de forme /100.
 *
 * Analogie : c'est le « bulletin du matin » de ton corps. Quatre matières
 * (sommeil, VFC, FC repos, charge d'entraînement) ont chacune un coefficient.
 * Si une matière n'a pas de note (montre pas synchronisée), on l'ignore et on
 * recalcule la moyenne avec les coefficients des matières restantes.
 */
final class FitnessScoreCalculator
{
    private const WEIGHTS = ['sleep' => 0.35, 'hrv' => 0.30, 'restingHr' => 0.15, 'load' => 0.20];

    public function calculate(FitnessInput $in): FitnessScore
    {
        $values = [
            'sleep' => $this->sleep($in),
            'hrv' => $this->hrv($in),
            'restingHr' => $this->restingHr($in),
            'load' => $this->load($in),
        ];

        $components = [];
        $totalWeight = 0.0;
        $sum = 0.0;
        foreach ($values as $key => $value) {
            if ($value === null) {
                continue; // composante manquante : ignorée puis repondérée
            }
            $components[$key] = ['value' => $value, 'weight' => self::WEIGHTS[$key]];
            $sum += $value * self::WEIGHTS[$key];
            $totalWeight += self::WEIGHTS[$key];
        }

        // La charge d'entraînement seule ne dit rien de la récupération : sans sommeil, VFC ni FC repos,
        // on préfère afficher « pas assez de données » plutôt qu'un score trompeur.
        $hasRecovery = isset($components['sleep']) || isset($components['hrv']) || isset($components['restingHr']);
        if ($totalWeight === 0.0 || !$hasRecovery) {
            return new FitnessScore(null, null, []);
        }

        $score = (int) round($sum / $totalWeight);

        return new FitnessScore($score, self::verdictFor($score), $components);
    }

    public static function verdictFor(int $score): string
    {
        return match (true) {
            $score >= 75 => FitnessScore::VERDICT_GREEN,
            $score >= 55 => FitnessScore::VERDICT_MODERATE,
            default => FitnessScore::VERDICT_RECOVERY,
        };
    }

    /** Sommeil : le score de la montre, sinon heures / cible personnelle × 100. */
    private function sleep(FitnessInput $in): ?float
    {
        if ($in->sleepScore !== null) {
            return $this->clamp($in->sleepScore);
        }
        if ($in->sleepHours !== null) {
            return $this->clamp($in->sleepHours / $in->sleepTargetHours * 100);
        }

        return null;
    }

    /** VFC : 50 + (VFC du jour / moyenne 28 j − 1) × 250. Plus haut que d'habitude = mieux. */
    private function hrv(FitnessInput $in): ?float
    {
        if ($in->hrvToday === null || $in->hrvAvg28 === null || $in->hrvAvg28 <= 0) {
            return null;
        }

        return $this->clamp(50 + ($in->hrvToday / $in->hrvAvg28 - 1) * 250);
    }

    /** FC repos : 60 + (moyenne 28 j − FC du jour) × 8. Plus bas que d'habitude = mieux. */
    private function restingHr(FitnessInput $in): ?float
    {
        if ($in->restingHrToday === null || $in->restingHrAvg28 === null) {
            return null;
        }

        return $this->clamp(60 + ($in->restingHrAvg28 - $in->restingHrToday) * 8);
    }

    /** Charge : ratio charge 7 j / (charge 28 j / 4) = « cette semaine vs ma semaine moyenne ». */
    private function load(FitnessInput $in): ?float
    {
        if ($in->load7 === null || $in->load28 === null || $in->load28 <= 0) {
            return null;
        }

        $r = $in->load7 / ($in->load28 / 4);

        return $this->clamp(match (true) {
            $r <= 0.8 => 90,
            $r <= 1.1 => 100 - ($r - 0.8) * 20,
            $r <= 1.4 => 94 - ($r - 1.1) * 150,
            default => max(10, 49 - ($r - 1.4) * 100),
        });
    }

    private function clamp(float $v): float
    {
        return max(0.0, min(100.0, $v));
    }
}
