<?php

namespace App\Nutrition;

/**
 * Le bilan d'énergie d'UNE journée : ce qu'on a mangé, ce qu'on a brûlé, et l'écart.
 *
 * Analogie : un livret de comptes. « Mangé » = les entrées, « dépense » = les sorties
 * (métabolisme de base estimé + calories des séances). Tout est une ESTIMATION.
 */
final readonly class EnergyDay
{
    public function __construct(
        public \DateTimeImmutable $date,
        public int $mealCount,
        public int $eatenKcal,
        public float $protein,
        public float $carbs,
        public float $fat,
        /** Calories brûlées pendant les séances (valeurs de la montre). null = aucune valeur connue, jamais 0. */
        public ?float $burnedKcal,
        /** Dépense de base estimée sur 24 h (poids × 24 × 1,35). null si le poids est inconnu. */
        public ?int $baseKcal,
        /** Repère calorique du jour (dépense ajustée selon l'objectif de poids). null si le poids est inconnu. */
        public ?int $targetKcal,
    ) {
    }

    /** Dépense totale estimée : base + séances. null si on ne connaît pas le poids. */
    public function expenditureKcal(): ?int
    {
        return $this->baseKcal === null ? null : $this->baseKcal + (int) round($this->burnedKcal ?? 0);
    }

    /**
     * Mangé − dépensé. Positif = surplus, négatif = déficit. null s'il manque la dépense ou s'il n'y a aucun repas
     * (sans repas, « −2 500 » ne voudrait rien dire : ce serait juste un jour non renseigné).
     */
    public function balanceKcal(): ?int
    {
        $expenditure = $this->expenditureKcal();

        return $expenditure === null || $this->mealCount === 0 ? null : $this->eatenKcal - $expenditure;
    }
}
