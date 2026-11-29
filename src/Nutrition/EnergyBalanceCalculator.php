<?php

namespace App\Nutrition;

use App\Entity\User;
use App\Health\WeightResolver;
use App\Repository\ActivityRepository;
use App\Repository\MealRepository;
use App\Repository\ProfileRepository;
use App\Scoring\NutritionTargetCalculator;

/**
 * Calcule le bilan d'énergie (mangé vs dépensé) jour par jour.
 *
 * Flux : les repas et les séances de TOUTE la période sont lus une seule fois, le poids et le profil aussi,
 * puis on range tout par jour. Utilisé par la page Nutrition, le bilan du jour et le coach.
 */
final class EnergyBalanceCalculator
{
    public function __construct(
        private readonly MealRepository $meals,
        private readonly ActivityRepository $activities,
        private readonly ProfileRepository $profiles,
        private readonly WeightResolver $weights,
        private readonly NutritionTargetCalculator $targets,
    ) {
    }

    public function forDay(User $user, \DateTimeImmutable $day): EnergyDay
    {
        return $this->forPeriod($user, 1, $day)[0];
    }

    /**
     * @param int $days nombre de jours, en remontant depuis $lastDay (aujourd'hui par défaut)
     *
     * @return list<EnergyDay> du plus récent au plus ancien
     */
    public function forPeriod(User $user, int $days, ?\DateTimeImmutable $lastDay = null): array
    {
        $lastDay = ($lastDay ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $since = $lastDay->modify('-'.($days - 1).' days');

        $mealsByDay = $burnedByDay = [];
        foreach ($this->meals->findSince($user, $since) as $meal) {
            $mealsByDay[$meal->getEatenAt()->format('Y-m-d')][] = $meal;
        }
        foreach ($this->activities->findSince($user, $since) as $activity) {
            if ($activity->getCalories() !== null) {
                $key = $activity->getStartedAt()->format('Y-m-d');
                $burnedByDay[$key] = ($burnedByDay[$key] ?? 0) + $activity->getCalories();
            }
        }

        $weight = $this->weights->resolve($user)->kg;
        $goal = $this->profiles->getOrCreate($user)->getGoal();

        $out = [];
        for ($i = 0; $i < $days; ++$i) {
            $date = $lastDay->modify("-$i days");
            $key = $date->format('Y-m-d');
            $dayMeals = $mealsByDay[$key] ?? [];
            $burned = $burnedByDay[$key] ?? null;
            $targets = $this->targets->calculate($weight, $goal, $burned ?? 0);

            $out[] = new EnergyDay(
                $date,
                count($dayMeals),
                array_sum(array_map(static fn ($m): int => $m->getKcal(), $dayMeals)),
                array_sum(array_map(static fn ($m): float => $m->getProtein(), $dayMeals)),
                array_sum(array_map(static fn ($m): float => $m->getCarbs(), $dayMeals)),
                array_sum(array_map(static fn ($m): float => $m->getFat(), $dayMeals)),
                $burned,
                $targets?->baseKcal,
                $targets?->kcal,
            );
        }

        return $out;
    }
}
