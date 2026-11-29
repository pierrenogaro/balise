<?php

namespace App\Controller;

use App\Chart\ChartBuilder;
use App\Repository\ActivityRepository;
use App\Repository\MealRepository;
use App\Repository\WellnessDayRepository;
use App\Repository\WorkoutSetRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Journal jour par jour : pour chaque journée, la santé (sommeil, VFC…), les séances, la musculation et les repas.
 * Les jours sans donnée sont affichés quand même (« rien de synchronisé ce jour-là »), jamais avec des zéros.
 */
final class JournalController extends AbstractAppController
{
    private const RANGES = [30, 60, 90];

    #[Route('/journal', name: 'app_journal', methods: ['GET'])]
    public function __invoke(
        Request $request,
        WellnessDayRepository $wellnessRepo,
        ActivityRepository $activityRepo,
        MealRepository $mealRepo,
        WorkoutSetRepository $setRepo,
        ChartBuilder $charts,
    ): Response {
        $user = $this->user();
        $days = $request->query->getInt('jours', 30);
        $days = in_array($days, self::RANGES, true) ? $days : 30;
        $today = new \DateTimeImmutable('today');
        $since = $today->modify('-'.($days - 1).' days');

        // On regroupe tout par date (Y-m-d).
        $wellness = $activities = $meals = $sets = [];
        foreach ($wellnessRepo->findSince($user, $since) as $w) {
            $wellness[$w->getDay()->format('Y-m-d')] = $w;
        }
        foreach ($activityRepo->findSince($user, $since) as $a) {
            $activities[$a->getStartedAt()->format('Y-m-d')][] = $a;
        }
        foreach ($mealRepo->findSince($user, $since) as $m) {
            $meals[$m->getEatenAt()->format('Y-m-d')][] = $m;
        }
        foreach ($setRepo->findSince($user, $since) as $s) {
            $sets[$s->getPerformedOn()->format('Y-m-d')][$s->getExercise()][] = $s;
        }

        $rows = [];
        for ($i = 0; $i < $days; ++$i) {
            $d = $today->modify("-$i days");
            $key = $d->format('Y-m-d');
            $w = $wellness[$key] ?? null;
            $hasWellness = $w !== null && ($w->getSleepSecs() !== null || $w->getHrv() !== null || $w->getRestingHr() !== null || $w->getSteps() !== null || $w->getWeight() !== null);
            $dayMeals = $meals[$key] ?? [];
            $daySets = $sets[$key] ?? [];
            $volume = 0.0;
            foreach ($daySets as $list) {
                foreach ($list as $s) {
                    $volume += $s->getReps() * $s->getWeightKg();
                }
            }
            $rows[] = [
                'date' => $d,
                'wellness' => $hasWellness ? $w : null,
                'activities' => $activities[$key] ?? [],
                'meals' => $dayMeals,
                'kcal' => array_sum(array_map(static fn ($m) => $m->getKcal(), $dayMeals)),
                'sets' => $daySets,
                'volume' => $volume,
                'empty' => !$hasWellness && empty($activities[$key]) && $dayMeals === [] && $daySets === [],
            ];
        }

        $chronological = array_reverse($rows);
        $kcalValues = array_map(static fn ($row) => $row['meals'] === [] ? null : (float) $row['kcal'], $chronological);
        $kcalLabels = array_map(static fn ($row) => $row['date']->format('d/m'), $chronological);
        $kcalPresent = array_filter($kcalValues, static fn ($value) => $value !== null);
        $kcalAverage = $kcalPresent === [] ? null : array_sum($kcalPresent) / count($kcalPresent);

        return $this->render('journal/index.html.twig', [
            'rows' => $rows,
            'days' => $days,
            'ranges' => self::RANGES,
            'withData' => count(array_filter($rows, static fn ($r) => !$r['empty'])),
            'calorieCharts' => $charts->sized(fn (int $w, int $h) => $charts->line($kcalValues, $kcalLabels, $kcalAverage, ' kcal', $w, $h), 1100, 260),
            'calorieAverage' => $kcalAverage,
        ]);
    }
}
