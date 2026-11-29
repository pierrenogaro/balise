<?php

namespace App\Health;

use App\Entity\Activity;
use App\Entity\User;
use App\Entity\WellnessDay;
use App\Repository\ActivityRepository;
use App\Repository\ProfileRepository;
use App\Repository\WellnessDayRepository;
use App\Scoring\FitnessInput;
use App\Scoring\FitnessScoreCalculator;
use App\Scoring\RecommendationEngine;

/** Assemble les données en cache et appelle les calculs purs (score, recommandation). */
final class HealthSnapshotFactory
{
    /** Une sortie est « longue » à partir de 2 h en mouvement. */
    private const LONG_OUTING_SECONDS = 7200;

    public function __construct(
        private readonly WellnessDayRepository $wellnessRepo,
        private readonly ActivityRepository $activityRepo,
        private readonly ProfileRepository $profileRepo,
        private readonly FitnessScoreCalculator $calculator,
        private readonly RecommendationEngine $engine,
    ) {
    }

    public function create(User $user): HealthSnapshot
    {
        $sleepTargetHours = $this->profileRepo->getOrCreate($user)->getSleepTargetHours();
        $today = new \DateTimeImmutable('today');
        $wellness = $this->wellnessRepo->findSince($user, $today->modify('-28 days'));
        $activities = $this->activityRepo->findSince($user, $today->modify('-60 days'));

        // Ligne de référence : la nuit du jour si elle est remontée de la montre ; sinon la plus récente
        // disponible (3 jours maximum). Sans ça, l'écran resterait vide tant que la montre n'a pas synchronisé.
        $hasRecoveryData = static fn (WellnessDay $w): bool => $w->getSleepSecs() !== null || $w->getHrv() !== null || $w->getRestingHr() !== null;
        $byDay = [];
        foreach ($wellness as $w) {
            $byDay[$w->getDay()->format('Y-m-d')] = $w;
        }
        $todayRow = null;
        for ($i = 0; $i <= 3 && $todayRow === null; ++$i) {
            $candidate = $byDay[$today->modify("-$i days")->format('Y-m-d')] ?? null;
            if ($candidate !== null && $hasRecoveryData($candidate)) {
                $todayRow = $candidate;
            }
        }
        // Les moyennes sur 28 jours excluent la ligne de référence (on ne se compare pas à soi-même).
        $history = array_values(array_filter($wellness, static fn (WellnessDay $w) => $w !== $todayRow && $w->getDay() != $today));

        $hrvAvg = $this->average(array_map(fn (WellnessDay $w) => $w->getHrv(), $history));
        $rhrAvg = $this->average(array_map(fn (WellnessDay $w) => $w->getRestingHr(), $history));
        $sleepAvg = $this->average(array_map(fn (WellnessDay $w) => $w->getSleepHours(), $history));

        $load7 = $this->loadSince($activities, $today->modify('-6 days'));
        $load28 = $this->loadSince($activities, $today->modify('-27 days'));

        $input = new FitnessInput(
            sleepScore: $todayRow?->getSleepScore(),
            sleepHours: $todayRow?->getSleepHours(),
            hrvToday: $todayRow?->getHrv(),
            hrvAvg28: $hrvAvg,
            restingHrToday: $todayRow?->getRestingHr(),
            restingHrAvg28: $rhrAvg,
            load7: $load28 > 0 ? $load7 : null,
            load28: $load28 > 0 ? $load28 : null,
            sleepTargetHours: $sleepTargetHours,
        );
        $score = $this->calculator->calculate($input);

        $daysSinceLong = $this->daysSince($activities, $today, fn (Activity $a) => in_array($a->getCategory(), [Activity::CATEGORY_RUN, Activity::CATEGORY_HIKE], true)
            && ($a->getMovingTime() ?? 0) >= self::LONG_OUTING_SECONDS);
        $daysSinceStrength = $this->daysSince($activities, $today, fn (Activity $a) => $a->getCategory() === Activity::CATEGORY_STRENGTH);

        // La nuit est « synchronisée » si la ligne utilisée est celle d'aujourd'hui.
        $nightSynced = $todayRow !== null && $todayRow->getDay() == $today;

        return new HealthSnapshot(
            today: $today,
            todayWellness: $todayRow,
            referenceDay: $todayRow?->getDay(),
            nightSynced: $nightSynced,
            score: $score,
            recommendation: $this->engine->recommend($score->verdict, $daysSinceLong, $daysSinceStrength),
            daysSinceLong: $daysSinceLong,
            daysSinceStrength: $daysSinceStrength,
            hrvAvg28: $hrvAvg,
            restingHrAvg28: $rhrAvg,
            sleepAvg28Hours: $sleepAvg,
            load7: $load7,
            load28: $load28,
            hasAnyData: $wellness !== [] || $activities !== [],
        );
    }

    /** Moyenne en ignorant les valeurs absentes (null). */
    private function average(array $values): ?float
    {
        $values = array_filter($values, static fn ($v) => $v !== null);

        return $values === [] ? null : array_sum($values) / count($values);
    }

    /** @param Activity[] $activities */
    private function loadSince(array $activities, \DateTimeImmutable $since): float
    {
        $sum = 0.0;
        foreach ($activities as $a) {
            if ($a->getStartedAt() >= $since && $a->getTrainingLoad() !== null) {
                $sum += $a->getTrainingLoad();
            }
        }

        return $sum;
    }

    /**
     * @param Activity[] $activities
     * @param callable(Activity): bool $matches
     */
    private function daysSince(array $activities, \DateTimeImmutable $today, callable $matches): ?int
    {
        $latest = null;
        foreach ($activities as $a) {
            if ($matches($a) && ($latest === null || $a->getStartedAt() > $latest)) {
                $latest = $a->getStartedAt();
            }
        }

        return $latest === null ? null : (int) $latest->setTime(0, 0)->diff($today)->format('%a');
    }
}
