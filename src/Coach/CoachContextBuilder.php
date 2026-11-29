<?php

namespace App\Coach;

use App\Entity\Activity;
use App\Entity\User;
use App\Entity\WellnessDay;
use App\Health\CurrentWeight;
use App\Health\HealthSnapshotFactory;
use App\Habit\HabitTracker;
use App\Health\WeightResolver;
use App\Hydration\HydrationTracker;
use App\Nutrition\EnergyBalanceCalculator;
use App\Repository\ActivityRepository;
use App\Repository\MealRepository;
use App\Repository\ProfileRepository;
use App\Repository\WellnessDayRepository;
use App\Repository\WorkoutSessionRepository;
use App\Repository\WorkoutSetRepository;
use App\Scoring\OneRepMax;

/**
 * Construit le bloc CONTEXTE envoyé à Claude : profil, score, 14 j de santé,
 * 21 j de séances, muscu récente et repas du jour. Format texte compact.
 */
final class CoachContextBuilder
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly HealthSnapshotFactory $snapshots,
        private readonly WellnessDayRepository $wellnessRepo,
        private readonly ActivityRepository $activityRepo,
        private readonly WorkoutSetRepository $setRepo,
        private readonly MealRepository $mealRepo,
        private readonly WorkoutSessionRepository $sessionRepo,
        private readonly WeightResolver $weightResolver,
        private readonly EnergyBalanceCalculator $energy,
        private readonly HydrationTracker $hydration,
        private readonly HabitTracker $habits,
    ) {
    }

    public function build(User $user): string
    {
        $today = new \DateTimeImmutable('today');
        $profile = $this->profiles->getOrCreate($user);
        $snap = $this->snapshots->create($user);

        $out = ["CONTEXTE (date : {$today->format('Y-m-d')})", ''];

        $out[] = '## Profil';
        $weight = $this->weightResolver->resolve($user);
        $out[] = 'Poids actuel : '.$this->n($weight->kg, ' kg').match ($weight->source) {
            CurrentWeight::SOURCE_WATCH => " (mesuré par la montre le {$weight->measuredOn?->format('Y-m-d')})",
            CurrentWeight::SOURCE_PROFILE => ' (poids saisi dans le profil, aucune mesure récente de la montre)',
            default => '',
        };
        $out[] = 'Objectif poids : '.$profile->getGoal()->label();
        $out[] = 'Objectif sportif : '.($profile->getTargetEvent() ?? 'n/a');
        $out[] = '';

        $out[] = '## Score de forme du jour';
        if ($snap->score->score === null) {
            $out[] = 'n/a (pas assez de données)';
        } else {
            $out[] = "{$snap->score->score}/100 : {$snap->score->verdictLabel()}";
            $labels = ['sleep' => 'sommeil', 'hrv' => 'VFC', 'restingHr' => 'FC repos', 'load' => 'charge'];
            foreach ($snap->score->components as $key => $c) {
                $out[] = sprintf('- %s : %d/100 (poids %d %%)', $labels[$key], round($c['value']), round($c['weight'] * 100));
            }
        }
        if (!$snap->nightSynced) {
            $out[] = 'Attention : la nuit du jour n\'est pas encore synchronisée.';
        }
        $out[] = sprintf(
            'Moyennes 28 j : VFC %s, FC repos %s, sommeil %s. Charge 7 j : %d, charge 28 j : %d.',
            $this->n($snap->hrvAvg28, ' ms', 0),
            $this->n($snap->restingHrAvg28, ' bpm', 0),
            $this->n($snap->sleepAvg28Hours, ' h', 1),
            round($snap->load7),
            round($snap->load28),
        );
        $out[] = '';

        $out[] = '## Santé, 14 derniers jours (date | sommeil | score sommeil | VFC | FC repos | pas)';
        foreach ($this->wellnessRepo->findSince($user, $today->modify('-13 days')) as $w) {
            /** @var WellnessDay $w */
            $out[] = sprintf(
                '%s | %s | %s | %s | %s | %s',
                $w->getDay()->format('Y-m-d'),
                $this->n($w->getSleepHours(), ' h', 1),
                $this->n($w->getSleepScore(), '', 0),
                $this->n($w->getHrv(), ' ms', 0),
                $this->n($w->getRestingHr(), ' bpm', 0),
                $w->getSteps() ?? 'n/a',
            );
        }
        $out[] = '';

        $out[] = '## Séances, 21 derniers jours (date | type | durée | distance | D+ | FC moy | charge | kcal brûlées)';
        foreach ($this->activityRepo->findSince($user, $today->modify('-21 days')) as $a) {
            /** @var Activity $a */
            if ($a->isStravaLimited()) {
                $out[] = $a->getStartedAt()->format('Y-m-d').' | '.$a->getType().' | détails indisponibles (import Strava)';
                continue;
            }
            $out[] = sprintf(
                '%s | %s | %s | %s | %s | %s | %s | %s',
                $a->getStartedAt()->format('Y-m-d'),
                $a->getType(),
                $a->getMovingTime() !== null ? round($a->getMovingTime() / 60).' min' : 'n/a',
                $a->getDistance() !== null ? round($a->getDistance() / 1000, 1).' km' : 'n/a',
                $this->n($a->getElevationGain(), ' m', 0),
                $this->n($a->getAvgHr(), ' bpm', 0),
                $this->n($a->getTrainingLoad(), '', 0),
                $this->n($a->getCalories(), ' kcal', 0),
            );
        }
        $out[] = '';

        $out[] = '## Musculation récente (meilleure série estimée par exercice, 1RM Epley)';
        $best = [];
        foreach ($this->setRepo->findSince($user, $today->modify('-28 days')) as $s) {
            $e = OneRepMax::epley($s->getWeightKg(), $s->getReps());
            if (!isset($best[$s->getExercise()]) || $e > $best[$s->getExercise()]['rm']) {
                $best[$s->getExercise()] = ['rm' => $e, 'txt' => sprintf('%d × %s kg le %s', $s->getReps(), rtrim(rtrim(number_format($s->getWeightKg(), 1, '.', ''), '0'), '.'), $s->getPerformedOn()->format('Y-m-d'))];
            }
        }
        if ($best === []) {
            $out[] = 'n/a';
        }
        foreach ($best as $exercise => $b) {
            $out[] = sprintf('- %s : %s (1RM ≈ %d kg)', $exercise, $b['txt'], round($b['rm']));
        }
        $out[] = '';

        $out[] = '## Séances de musculation enregistrées (28 derniers jours)';
        $sessions = $this->sessionRepo->findSince($user, $today->modify('-28 days'));
        if ($sessions === []) {
            $out[] = 'Aucune séance enregistrée.';
        }
        foreach ($sessions as $session) {
            $out[] = sprintf(
                '- %s : %s (%d série(s) : %s)%s',
                $session->getPerformedOn()->format('Y-m-d'),
                $session->getName(),
                count($session->getSets()),
                implode(', ', $session->exerciseNames()) ?: 'aucun exercice',
                $session->getDurationMinutes() !== null ? ', '.$session->getDurationMinutes().' min' : '',
            );
        }
        $out[] = '';

        // Alimentation ET dépense sur 7 jours : de quoi parler d'apports, de déficit ou de surplus, avec des chiffres.
        $out[] = '## Alimentation et dépense, 7 derniers jours, estimations (date | repas | kcal mangées | P g | G g | L g | kcal brûlées en séance | dépense totale estimée | écart mangé − dépense)';
        $energy = $this->energy->forPeriod($user, 7);
        foreach ($energy as $day) {
            $has = $day->mealCount > 0;
            $out[] = sprintf(
                '%s | %d | %s | %s | %s | %s | %s | %s | %s',
                $day->date->format('Y-m-d'),
                $day->mealCount,
                $has ? $day->eatenKcal : 'aucun repas enregistré',
                $has ? round($day->protein) : 'n/a',
                $has ? round($day->carbs) : 'n/a',
                $has ? round($day->fat) : 'n/a',
                $this->n($day->burnedKcal, '', 0),
                $day->expenditureKcal() ?? 'n/a',
                $day->balanceKcal() !== null ? sprintf('%+d', $day->balanceKcal()) : 'n/a',
            );
        }
        $out[] = sprintf(
            'Repère calorique du jour : %s kcal. Dépense de base estimée : %s kcal par jour. Le jour en cours n\'est pas terminé : son écart est provisoire.',
            $energy[0]->targetKcal ?? 'n/a',
            $energy[0]->baseKcal ?? 'n/a',
        );
        $out[] = '';

        // Repas détaillés avec leur heure : hier (journée complète) et aujourd'hui (en cours).
        $out[] = '## Repas détaillés d\'hier et d\'aujourd\'hui (heure | repas | kcal | P | G | L), estimations';
        foreach ([$today->modify('-1 day'), $today] as $day) {
            $meals = $this->mealRepo->findForDay($user, $day);
            $out[] = $day->format('Y-m-d').($day == $today ? ' (aujourd\'hui, en cours)' : ' (hier)').' :'.($meals === [] ? ' aucun repas enregistré' : '');
            foreach ($meals as $m) {
                $out[] = sprintf('- %s | %s | %d kcal | P %d g | G %d g | L %d g', $m->getEatenAt()->format('H:i'), $m->getName(), $m->getKcal(), round($m->getProtein()), round($m->getCarbs()), round($m->getFat()));
            }
        }
        $out[] = '';

        // Eau : ce qui a été bu chaque jour face à l'objectif (calculé d'après le poids et le sport, ou choisi par l'utilisateur).
        $out[] = '## Hydratation, 7 derniers jours (date | bu | objectif | objectif atteint)';
        foreach ($this->hydration->forPeriod($user, 7) as $day) {
            $out[] = sprintf(
                '%s | %d ml | %d ml (%s) | %s',
                $day->date->format('Y-m-d'),
                $day->totalMl,
                $day->goalMl,
                $day->customGoal ? 'objectif choisi' : 'calculé : poids + sport du jour',
                $day->isReached() ? 'oui' : ($day->date == $today ? 'en cours' : 'non'),
            );
        }
        $out[] = '';

        // Habitudes : ce que l'utilisateur coche chaque jour, avec sa série de jours d'affilée.
        $out[] = '## Habitudes du quotidien (cochées chaque jour par l\'utilisateur)';
        $statuses = $this->habits->overview($user);
        if ($statuses === []) {
            $out[] = 'Aucune habitude suivie pour le moment.';
        }
        foreach ($statuses as $status) {
            $out[] = sprintf(
                '- %s : série en cours %d jour(s) ; faite %d jour(s) sur les 7 derniers ; aujourd\'hui : %s',
                $status->habit->getName(),
                $status->streak,
                $status->doneOver7(),
                $status->doneToday ? 'faite' : 'pas encore faite',
            );
        }

        return implode("\n", $out);
    }

    /** Formate une valeur, ou « n/a » si elle est absente (jamais 0 par défaut). */
    private function n(?float $v, string $unit = '', int $decimals = 1): string
    {
        return $v === null ? 'n/a' : number_format($v, $decimals, '.', '').$unit;
    }
}
