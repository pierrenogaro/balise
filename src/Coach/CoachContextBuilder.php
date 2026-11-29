<?php

namespace App\Coach;

use App\Entity\Activity;
use App\Entity\User;
use App\Entity\WellnessDay;
use App\Health\CurrentWeight;
use App\Health\HealthSnapshotFactory;
use App\Health\WeightResolver;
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

        $out[] = '## Séances, 21 derniers jours (date | type | durée | distance | D+ | FC moy | charge)';
        foreach ($this->activityRepo->findSince($user, $today->modify('-21 days')) as $a) {
            /** @var Activity $a */
            if ($a->isStravaLimited()) {
                $out[] = $a->getStartedAt()->format('Y-m-d').' | '.$a->getType().' | détails indisponibles (import Strava)';
                continue;
            }
            $out[] = sprintf(
                '%s | %s | %s | %s | %s | %s | %s',
                $a->getStartedAt()->format('Y-m-d'),
                $a->getType(),
                $a->getMovingTime() !== null ? round($a->getMovingTime() / 60).' min' : 'n/a',
                $a->getDistance() !== null ? round($a->getDistance() / 1000, 1).' km' : 'n/a',
                $this->n($a->getElevationGain(), ' m', 0),
                $this->n($a->getAvgHr(), ' bpm', 0),
                $this->n($a->getTrainingLoad(), '', 0),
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

        $out[] = '## Repas du jour (estimations)';
        $meals = $this->mealRepo->findForDay($user, $today);
        if ($meals === []) {
            $out[] = 'Aucun repas enregistré.';
        }
        foreach ($meals as $m) {
            $out[] = sprintf('- %s : %d kcal, P %d g, G %d g, L %d g', $m->getName(), $m->getKcal(), round($m->getProtein()), round($m->getCarbs()), round($m->getFat()));
        }

        return implode("\n", $out);
    }

    /** Formate une valeur, ou « n/a » si elle est absente (jamais 0 par défaut). */
    private function n(?float $v, string $unit = '', int $decimals = 1): string
    {
        return $v === null ? 'n/a' : number_format($v, $decimals, '.', '').$unit;
    }
}
