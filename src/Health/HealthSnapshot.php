<?php

namespace App\Health;

use App\Entity\WellnessDay;
use App\Scoring\FitnessScore;
use App\Scoring\Recommendation;

/** Photo de l'état de forme « maintenant » : tout ce que l'écran Aujourd'hui et le coach utilisent. */
final readonly class HealthSnapshot
{
    public function __construct(
        public \DateTimeImmutable $today,
        public ?WellnessDay $todayWellness,  // ligne de santé UTILISÉE pour le score : celle du jour, sinon la plus récente disponible (≤ 3 jours)
        public ?\DateTimeImmutable $referenceDay, // date de cette ligne (null = aucune donnée de récupération récente)
        public bool $nightSynced,          // false = la nuit du jour n'est pas encore remontée de la montre
        public FitnessScore $score,
        public Recommendation $recommendation,
        public ?int $daysSinceLong,
        public ?int $daysSinceStrength,
        public ?float $hrvAvg28,
        public ?float $restingHrAvg28,
        public ?float $sleepAvg28Hours,
        public float $load7,
        public float $load28,
        public bool $hasAnyData,
    ) {
    }
}
