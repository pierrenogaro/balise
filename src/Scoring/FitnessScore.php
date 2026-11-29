<?php

namespace App\Scoring;

/** Résultat du calcul : score global, verdict et détail de chaque composante. */
final readonly class FitnessScore
{
    public const VERDICT_GREEN = 'green';       // Feu vert
    public const VERDICT_MODERATE = 'moderate'; // Allure modérée
    public const VERDICT_RECOVERY = 'recovery'; // Jour de récupération

    /**
     * @param array<string, array{value: float, weight: float}> $components composantes utilisées (clés : sleep, hrv, restingHr, load)
     */
    public function __construct(
        public ?int $score,
        public ?string $verdict,
        public array $components,
    ) {
    }

    public function verdictLabel(): string
    {
        return match ($this->verdict) {
            self::VERDICT_GREEN => 'Feu vert',
            self::VERDICT_MODERATE => 'Allure modérée',
            self::VERDICT_RECOVERY => 'Jour de récupération',
            default => 'Données insuffisantes',
        };
    }
}
