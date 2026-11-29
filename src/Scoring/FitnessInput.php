<?php

namespace App\Scoring;

/**
 * Les données brutes nécessaires au score de forme.
 * Chaque valeur peut être null = donnée indisponible (jamais 0 par défaut).
 */
final readonly class FitnessInput
{
    public function __construct(
        public ?float $sleepScore = null,   // score de sommeil de la montre (0-100)
        public ?float $sleepHours = null,   // durée de la nuit en heures
        public ?float $hrvToday = null,     // VFC (rMSSD, ms) du jour
        public ?float $hrvAvg28 = null,     // moyenne de la VFC sur 28 jours
        public ?float $restingHrToday = null,
        public ?float $restingHrAvg28 = null,
        public ?float $load7 = null,        // charge d'entraînement cumulée sur 7 jours
        public ?float $load28 = null,       // idem sur 28 jours
        public float $sleepTargetHours = 8.0,
    ) {
    }
}
