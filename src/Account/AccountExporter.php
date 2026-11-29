<?php

namespace App\Account;

use App\Entity\CoachMessage;
use App\Entity\Routine;
use App\Entity\User;
use App\Entity\WaterLog;
use App\Entity\WorkoutSession;
use App\Repository\ActivityRepository;
use App\Repository\CoachMessageRepository;
use App\Repository\DailyReportRepository;
use App\Repository\HabitLogRepository;
use App\Repository\HabitRepository;
use App\Repository\MealRepository;
use App\Repository\ProfileRepository;
use App\Repository\RoutineRepository;
use App\Repository\WaterLogRepository;
use App\Repository\WellnessDayRepository;
use App\Repository\WorkoutSessionRepository;
use App\Repository\WorkoutSetRepository;

/**
 * Droit d'accès et à la portabilité (RGPD art. 15 et 20) :
 * toutes les données de l'utilisateur dans un fichier JSON structuré et lisible par machine.
 * Les clés API ne sont PAS exportées (secrets) : on indique seulement si elles sont enregistrées.
 */
final class AccountExporter
{
    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly WellnessDayRepository $wellness,
        private readonly ActivityRepository $activities,
        private readonly MealRepository $meals,
        private readonly WorkoutSetRepository $sets,
        private readonly DailyReportRepository $reports,
        private readonly CoachMessageRepository $coachMessages,
        private readonly WorkoutSessionRepository $sessions,
        private readonly RoutineRepository $routines,
        private readonly WaterLogRepository $water,
        private readonly HabitRepository $habits,
        private readonly HabitLogRepository $habitLogs,
    ) {
    }

    /**
     * Les habitudes avec les jours où elles ont été faites.
     *
     * @return list<array{name: string, catalog_key: ?string, created_at: string, days_done: list<string>}>
     */
    private function habitsExport(User $user, \DateTimeImmutable $since): array
    {
        $days = [];
        foreach ($this->habitLogs->findSince($user, $since) as $log) {
            $days[$log->getHabit()->getId()][] = $log->getDay()->format('Y-m-d');
        }

        return array_map(static fn ($h) => [
            'name' => $h->getName(),
            'catalog_key' => $h->getCatalogKey(),
            'created_at' => $h->getCreatedAt()->format(DATE_ATOM),
            'days_done' => $days[$h->getId()] ?? [],
        ], $this->habits->findForUser($user));
    }

    /** @return array<string, mixed> */
    public function export(User $user): array
    {
        $profile = $this->profiles->getOrCreate($user);
        $since = new \DateTimeImmutable('1970-01-01');
        $iso = static fn (\DateTimeImmutable $d): string => $d->format(DATE_ATOM);

        return [
            'exported_at' => (new \DateTimeImmutable())->format(DATE_ATOM),
            'account' => [
                'email' => $user->getEmail(),
                'first_name' => $user->getFirstName(),
                'created_at' => $iso($user->getCreatedAt()),
                'terms_accepted_at' => $user->getTermsAcceptedAt()?->format(DATE_ATOM),
                'health_consent_at' => $user->getHealthConsentAt()?->format(DATE_ATOM),
            ],
            'profile' => [
                'weight_kg' => $profile->getWeightKg(),
                'sleep_target_hours' => $profile->getSleepTargetHours(),
                'goal' => $profile->getGoal()->value,
                'target_event' => $profile->getTargetEvent(),
                'coach_tone' => $profile->getCoachTone()->value,
                'intervals_athlete_id' => $profile->getIntervalsAthleteId(),
                'intervals_api_key_saved' => $profile->hasIntervalsKey(),
                'ai_provider' => $profile->getAiProvider()->value,
                'ai_model' => $profile->getAiModel(),
                'ai_api_key_saved' => $profile->hasAiKey(),
                'daily_report_enabled' => $profile->isDailyReportEnabled(),
                'water_goal_ml' => $profile->getWaterGoalMl(),
            ],
            'wellness' => array_map(static fn ($w) => [
                'date' => $w->getDay()->format('Y-m-d'),
                'sleep_seconds' => $w->getSleepSecs(), 'sleep_score' => $w->getSleepScore(),
                'hrv_ms' => $w->getHrv(), 'resting_hr' => $w->getRestingHr(), 'avg_sleeping_hr' => $w->getAvgSleepingHr(),
                'spo2' => $w->getSpo2(), 'steps' => $w->getSteps(), 'weight_kg' => $w->getWeight(),
            ], $this->wellness->findSince($user, $since)),
            'activities' => array_map(static fn ($a) => [
                'id' => $a->getExternalId(), 'started_at' => $iso($a->getStartedAt()), 'type' => $a->getType(), 'name' => $a->getName(),
                'moving_time_s' => $a->getMovingTime(), 'distance_m' => $a->getDistance(), 'elevation_gain_m' => $a->getElevationGain(),
                'avg_hr' => $a->getAvgHr(), 'training_load' => $a->getTrainingLoad(), 'calories' => $a->getCalories(),
                'source' => $a->getSource(), 'strava_limited' => $a->isStravaLimited(),
            ], $this->activities->findSince($user, $since)),
            'meals' => array_map(static fn ($m) => [
                'eaten_at' => $iso($m->getEatenAt()), 'name' => $m->getName(), 'kcal' => $m->getKcal(),
                'protein_g' => $m->getProtein(), 'carbs_g' => $m->getCarbs(), 'fat_g' => $m->getFat(), 'advice' => $m->getAdvice(),
            ], $this->meals->findBy(['user' => $user], ['eatenAt' => 'ASC'])),
            'daily_reports' => array_map(static fn ($r) => ['date' => $r->getDay()->format('Y-m-d'), 'source' => $r->getSource(), 'content' => $r->getContent()], $this->reports->findBy(['user' => $user], ['day' => 'ASC'])),
            'coach_messages' => array_map(static fn (CoachMessage $m) => ['role' => $m->getRole(), 'content' => $m->getContent(), 'created_at' => $m->getCreatedAt()->format(DATE_ATOM)], $this->coachMessages->findRecent($user, PHP_INT_MAX)),
            'strength_sets' => array_map(static fn ($s) => [
                'date' => $s->getPerformedOn()->format('Y-m-d'), 'exercise' => $s->getExercise(), 'reps' => $s->getReps(), 'weight_kg' => $s->getWeightKg(),
                'session' => $s->getSession()?->getName(),
            ], $this->sets->findSince($user, $since)),
            'strength_sessions' => array_map(static fn (WorkoutSession $s) => [
                'date' => $s->getPerformedOn()->format('Y-m-d'), 'name' => $s->getName(),
                'duration_minutes' => $s->getDurationMinutes(), 'notes' => $s->getNotes(), 'sets' => count($s->getSets()),
            ], $this->sessions->findSince($user, $since)),
            'routines' => array_map(static fn (Routine $r) => ['name' => $r->getName(), 'exercises' => $r->getExercises()], $this->routines->findForUser($user)),
            'water' => array_map(static fn (WaterLog $w) => ['drank_at' => $w->getDrankAt()->format(DATE_ATOM), 'amount_ml' => $w->getAmountMl()], $this->water->findSince($user, $since)),
            'habits' => $this->habitsExport($user, $since),
        ];
    }
}
