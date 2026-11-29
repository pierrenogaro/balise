<?php

namespace App\Hydration;

use App\Entity\User;
use App\Health\WeightResolver;
use App\Repository\ActivityRepository;
use App\Repository\ProfileRepository;
use App\Repository\WaterLogRepository;

/**
 * Calcule ce qu'on a bu, et l'objectif d'eau, jour par jour.
 *
 * Objectif automatique (repères courants, ce n'est pas un avis médical) :
 *   33 ml par kg de poids actuel  +  500 ml par heure d'entraînement du jour (plafonné à +1,5 L).
 * Sans poids connu : 2 L de base. Si l'utilisateur a fixé son propre objectif, c'est lui qui s'applique.
 */
final class HydrationTracker
{
    public const ML_PER_KG = 33;
    public const DEFAULT_GOAL_ML = 2000;
    public const TRAINING_ML_PER_HOUR = 500;
    public const MAX_TRAINING_BONUS_ML = 1500;

    public function __construct(
        private readonly WaterLogRepository $logs,
        private readonly ActivityRepository $activities,
        private readonly ProfileRepository $profiles,
        private readonly WeightResolver $weights,
    ) {
    }

    public function forDay(User $user, \DateTimeImmutable $day): HydrationDay
    {
        return $this->forPeriod($user, 1, $day)[0];
    }

    /**
     * @return list<HydrationDay> du plus récent au plus ancien, en remontant depuis $lastDay (aujourd'hui par défaut)
     */
    public function forPeriod(User $user, int $days, ?\DateTimeImmutable $lastDay = null): array
    {
        $lastDay = ($lastDay ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $since = $lastDay->modify('-'.($days - 1).' days');

        $drunk = $trainingSeconds = [];
        foreach ($this->logs->findSince($user, $since) as $log) {
            $key = $log->getDrankAt()->format('Y-m-d');
            $drunk[$key] = ($drunk[$key] ?? 0) + $log->getAmountMl();
        }
        foreach ($this->activities->findSince($user, $since) as $activity) {
            if ($activity->getMovingTime() !== null) {
                $key = $activity->getStartedAt()->format('Y-m-d');
                $trainingSeconds[$key] = ($trainingSeconds[$key] ?? 0) + $activity->getMovingTime();
            }
        }

        $custom = $this->profiles->getOrCreate($user)->getWaterGoalMl();
        $weight = $this->weights->resolve($user)->kg;
        $base = $weight !== null ? $this->roundTo50($weight * self::ML_PER_KG) : self::DEFAULT_GOAL_ML;

        $out = [];
        for ($i = 0; $i < $days; ++$i) {
            $date = $lastDay->modify("-$i days");
            $key = $date->format('Y-m-d');

            if ($custom !== null) {
                $out[] = new HydrationDay($date, $drunk[$key] ?? 0, $custom, true);
                continue;
            }
            $bonus = min(self::MAX_TRAINING_BONUS_ML, $this->roundTo50(($trainingSeconds[$key] ?? 0) / 3600 * self::TRAINING_ML_PER_HOUR));
            $out[] = new HydrationDay($date, $drunk[$key] ?? 0, $base + $bonus, false, $bonus);
        }

        return $out;
    }

    private function roundTo50(float $ml): int
    {
        return (int) (round($ml / 50) * 50);
    }
}
