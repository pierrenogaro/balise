<?php

namespace App\History;

use App\Entity\Activity;
use App\Entity\Meal;
use App\Entity\WellnessDay;
use App\Entity\WorkoutSession;
use App\Entity\WorkoutSet;

/**
 * Le récap d'UNE journée : tout ce que l'app sait de ce jour-là (santé, sport, musculation, repas).
 *
 * Analogie : la fiche du jour dans un carnet d'entraînement. Les pages d'historique (total, sommeil,
 * sport, nutrition) lisent toutes cette même fiche, chacune ne montrant que sa partie.
 */
final readonly class DayRecap
{
    /**
     * @param list<Activity>                  $outdoor          sorties (trail, rando, vélo…)
     * @param list<Activity>                  $strengthSessions séances de musculation enregistrées par la montre
     * @param list<Meal>                      $meals
     * @param array<string, list<WorkoutSet>> $sets             séries saisies à la main, regroupées par exercice
     * @param list<WorkoutSession>            $sessions         séances de musculation créées dans Balise
     * @param list<string>                    $habitsDone       noms des habitudes cochées ce jour-là
     */
    public function __construct(
        public \DateTimeImmutable $date,
        public ?WellnessDay $wellness,
        public array $outdoor,
        public array $strengthSessions,
        public array $meals,
        public array $sets,
        public array $sessions = [],
        public int $waterMl = 0,
        public array $habitsDone = [],
    ) {
    }

    /** @return list<Activity> toutes les séances de la montre (outdoor + musculation) */
    public function activities(): array
    {
        return [...$this->outdoor, ...$this->strengthSessions];
    }

    public function hasSport(): bool
    {
        return $this->outdoor !== [] || $this->strengthSessions !== [] || $this->sets !== [] || $this->sessions !== [];
    }

    public function kcal(): int
    {
        return array_sum(array_map(static fn (Meal $m): int => $m->getKcal(), $this->meals));
    }

    public function protein(): float
    {
        return array_sum(array_map(static fn (Meal $m): float => $m->getProtein(), $this->meals));
    }

    public function carbs(): float
    {
        return array_sum(array_map(static fn (Meal $m): float => $m->getCarbs(), $this->meals));
    }

    public function fat(): float
    {
        return array_sum(array_map(static fn (Meal $m): float => $m->getFat(), $this->meals));
    }

    /** Volume soulevé (répétitions × charge) des séries saisies à la main. */
    public function volume(): float
    {
        $volume = 0.0;
        foreach ($this->sets as $list) {
            foreach ($list as $set) {
                $volume += $set->getReps() * $set->getWeightKg();
            }
        }

        return $volume;
    }

    /** Charge d'entraînement du jour : somme des valeurs connues, null si la montre n'en a donné aucune. */
    public function load(): ?float
    {
        $known = array_filter(array_map(static fn (Activity $a): ?float => $a->getTrainingLoad(), $this->activities()), static fn (?float $v): bool => $v !== null);

        return $known === [] ? null : array_sum($known);
    }

    /** Calories brûlées pendant les séances (valeurs de la montre) : somme des valeurs connues, null si aucune. */
    public function burnedKcal(): ?float
    {
        $known = array_filter(array_map(static fn (Activity $a): ?float => $a->getCalories(), $this->activities()), static fn (?float $v): bool => $v !== null);

        return $known === [] ? null : array_sum($known);
    }

    /** Durée d'entraînement du jour en heures, null si aucune durée connue. */
    public function durationHours(): ?float
    {
        $known = array_filter(array_map(static fn (Activity $a): ?int => $a->getMovingTime(), $this->activities()), static fn (?int $v): bool => $v !== null);

        return $known === [] ? null : array_sum($known) / 3600;
    }

    /** Une journée sans aucune donnée (rien de synchronisé, aucun repas, aucune série). */
    public function isEmpty(): bool
    {
        return $this->wellness === null && $this->activities() === [] && $this->meals === [] && $this->sets === [] && $this->sessions === [] && $this->waterMl === 0 && $this->habitsDone === [];
    }
}
