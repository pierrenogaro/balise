<?php

namespace App\Hydration;

/**
 * L'hydratation d'UNE journée : ce qui a été bu, l'objectif, et d'où vient cet objectif.
 * Les quantités sont en millilitres (ml) : 1 000 ml = 1 litre.
 */
final readonly class HydrationDay
{
    public function __construct(
        public \DateTimeImmutable $date,
        public int $totalMl,
        public int $goalMl,
        /** true = objectif choisi par l'utilisateur dans ses réglages ; false = calculé (poids + sport). */
        public bool $customGoal,
        /** Part de l'objectif ajoutée à cause du sport du jour (0 si objectif choisi ou pas de séance). */
        public int $trainingBonusMl = 0,
    ) {
    }

    /** Pourcentage de l'objectif atteint, plafonné à 100 pour la barre de progression. */
    public function percent(): int
    {
        return $this->goalMl <= 0 ? 0 : (int) min(100, round($this->totalMl / $this->goalMl * 100));
    }

    public function remainingMl(): int
    {
        return max(0, $this->goalMl - $this->totalMl);
    }

    public function isReached(): bool
    {
        return $this->goalMl > 0 && $this->totalMl >= $this->goalMl;
    }
}
