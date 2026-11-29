<?php

namespace App\History;

use App\Entity\Activity;
use App\Entity\User;
use App\Repository\ActivityRepository;
use App\Repository\MealRepository;
use App\Repository\HabitLogRepository;
use App\Repository\WaterLogRepository;
use App\Repository\WellnessDayRepository;
use App\Repository\WorkoutSessionRepository;
use App\Repository\WorkoutSetRepository;

/**
 * Construit la liste des récaps journaliers d'un utilisateur sur une période.
 *
 * Flux : les 4 « tiroirs » de la base (santé, séances, repas, séries) sont lus UNE fois pour toute la
 * période, puis rangés par date. On évite ainsi de faire 4 requêtes par jour.
 */
final class DayRecapBuilder
{
    public function __construct(
        private readonly WellnessDayRepository $wellness,
        private readonly ActivityRepository $activities,
        private readonly MealRepository $meals,
        private readonly WorkoutSetRepository $sets,
        private readonly WorkoutSessionRepository $sessions,
        private readonly WaterLogRepository $water,
        private readonly HabitLogRepository $habitLogs,
    ) {
    }

    /**
     * @return list<DayRecap> un récap par jour, du plus récent (aujourd'hui) au plus ancien
     */
    public function build(User $user, int $days, ?\DateTimeImmutable $today = null): array
    {
        $today ??= new \DateTimeImmutable('today');
        $since = $today->modify('-'.($days - 1).' days');

        $wellnessByDay = $outdoorByDay = $strengthByDay = $mealsByDay = $setsByDay = $sessionsByDay = [];
        foreach ($this->wellness->findSince($user, $since) as $w) {
            $wellnessByDay[$w->getDay()->format('Y-m-d')] = $w;
        }
        foreach ($this->activities->findSince($user, $since) as $a) {
            $key = $a->getStartedAt()->format('Y-m-d');
            if ($a->getCategory() === Activity::CATEGORY_STRENGTH) {
                $strengthByDay[$key][] = $a;
            } else {
                $outdoorByDay[$key][] = $a;
            }
        }
        foreach ($this->meals->findSince($user, $since) as $m) {
            $mealsByDay[$m->getEatenAt()->format('Y-m-d')][] = $m;
        }
        foreach ($this->sets->findSince($user, $since) as $s) {
            $setsByDay[$s->getPerformedOn()->format('Y-m-d')][$s->getExercise()][] = $s;
        }
        foreach ($this->sessions->findSince($user, $since) as $session) {
            $sessionsByDay[$session->getPerformedOn()->format('Y-m-d')][] = $session;
        }
        $waterByDay = $habitsByDay = [];
        foreach ($this->water->findSince($user, $since) as $log) {
            $key = $log->getDrankAt()->format('Y-m-d');
            $waterByDay[$key] = ($waterByDay[$key] ?? 0) + $log->getAmountMl();
        }
        foreach ($this->habitLogs->findSince($user, $since) as $log) {
            $habitsByDay[$log->getDay()->format('Y-m-d')][] = $log->getHabit()->getName();
        }

        $recaps = [];
        for ($i = 0; $i < $days; ++$i) {
            $date = $today->modify("-$i days");
            $key = $date->format('Y-m-d');
            $w = $wellnessByDay[$key] ?? null;
            // Une ligne de santé vide (aucune mesure) ne compte pas comme « donnée ».
            $hasWellness = $w !== null && ($w->getSleepSecs() !== null || $w->getHrv() !== null || $w->getRestingHr() !== null || $w->getSteps() !== null || $w->getWeight() !== null);

            $recaps[] = new DayRecap(
                $date,
                $hasWellness ? $w : null,
                $outdoorByDay[$key] ?? [],
                $strengthByDay[$key] ?? [],
                $mealsByDay[$key] ?? [],
                $setsByDay[$key] ?? [],
                $sessionsByDay[$key] ?? [],
                $waterByDay[$key] ?? 0,
                $habitsByDay[$key] ?? [],
            );
        }

        return $recaps;
    }
}
