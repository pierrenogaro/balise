<?php

namespace App\Controller;

use App\Chart\ChartBuilder;
use App\Entity\Activity;
use App\Repository\ActivityRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sport > Outdoor : volume hebdomadaire, totaux sur 7 jours, séances récentes, avec un filtre par sport.
 * La musculation a son propre onglet (StrengthController) : elle n'apparaît donc pas ici.
 */
final class SportController extends AbstractAppController
{
    private const CATEGORIES = [
        Activity::CATEGORY_RUN => 'Trail / course',
        Activity::CATEGORY_HIKE => 'Rando',
        Activity::CATEGORY_OTHER => 'Autre',
    ];

    #[Route('/sport', name: 'app_sport', methods: ['GET'])]
    public function __invoke(Request $request, ActivityRepository $repo, ChartBuilder $charts): Response
    {
        $user = $this->user();
        $today = new \DateTimeImmutable('today');
        $monday = $today->modify('monday this week');

        // Outdoor = toutes les séances sauf la musculation, de la plus récente à la plus ancienne.
        $outdoor = array_values(array_filter(
            $repo->findSince($user, $monday->modify('-7 weeks')),
            static fn (Activity $a): bool => $a->getCategory() !== Activity::CATEGORY_STRENGTH,
        ));
        usort($outdoor, static fn (Activity $a, Activity $b): int => $b->getStartedAt() <=> $a->getStartedAt());

        // Filtre par sport : on propose les types réellement présents dans les données, du plus fréquent au moins fréquent.
        $counts = [];
        foreach ($outdoor as $a) {
            $counts[$a->getType()] = ($counts[$a->getType()] ?? 0) + 1;
        }
        arsort($counts);
        $sports = array_map(static fn (string $type, int $count): array => ['type' => $type, 'count' => $count], array_keys($counts), array_values($counts));

        // Un sport inconnu dans l'adresse (?sport=…) est ignoré : on retombe sur « Tous ».
        $sport = $request->query->getString('sport');
        $sport = isset($counts[$sport]) ? $sport : null;
        $shown = $sport === null ? $outdoor : array_values(array_filter($outdoor, static fn (Activity $a): bool => $a->getType() === $sport));
        $recent = array_slice($shown, 0, 12);

        // 8 semaines (lundi → dimanche), du plus ancien au plus récent.
        $columns = [];
        for ($w = 7; $w >= 0; $w--) {
            $start = $monday->modify("-$w weeks");
            $parts = [];
            foreach ($shown as $a) {
                $d = $a->getStartedAt();
                if ($d >= $start && $d < $start->modify('+1 week') && $a->getMovingTime() !== null) {
                    $parts[$a->getCategory()] = ($parts[$a->getCategory()] ?? 0) + $a->getMovingTime() / 3600;
                }
            }
            $columns[] = ['label' => $start->format('d/m'), 'parts' => $parts];
        }

        // Totaux : 7 derniers jours vs les 7 jours précédents (pour la tendance).
        $current = $this->totals($shown, $today->modify('-6 days'), $today->modify('+1 day'));
        $previous = $this->totals($shown, $today->modify('-13 days'), $today->modify('-6 days'));

        return $this->render('sport/index.html.twig', [
            'charts' => $charts->sized(fn (int $w, int $h) => $charts->stacked($columns, array_keys(self::CATEGORIES), ' h', $w, $h), 700, 260),
            'categories' => self::CATEGORIES,
            'current' => $current,
            'previous' => $previous,
            'recent' => $recent,
            'hasStravaLimited' => array_filter($recent, static fn (Activity $a): bool => $a->isStravaLimited()) !== [],
            'hasData' => $outdoor !== [],
            'sports' => $sports,
            'sport' => $sport,
            'tab' => 'outdoor',
        ]);
    }

    /**
     * @param Activity[] $activities
     *
     * @return array{distance: ?float, elevation: ?float, time: ?int, calories: ?float, load: ?float, count: int}
     */
    private function totals(array $activities, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $distance = $elevation = $time = $calories = $load = null;
        $count = 0;
        foreach ($activities as $a) {
            if ($a->getStartedAt() < $from || $a->getStartedAt() >= $to) {
                continue;
            }
            ++$count;
            // null = indisponible : on n'additionne que les valeurs connues.
            if ($a->getDistance() !== null) { $distance = ($distance ?? 0) + $a->getDistance(); }
            if ($a->getElevationGain() !== null) { $elevation = ($elevation ?? 0) + $a->getElevationGain(); }
            if ($a->getMovingTime() !== null) { $time = ($time ?? 0) + $a->getMovingTime(); }
            if ($a->getCalories() !== null) { $calories = ($calories ?? 0) + $a->getCalories(); }
            if ($a->getTrainingLoad() !== null) { $load = ($load ?? 0) + $a->getTrainingLoad(); }
        }

        return ['distance' => $distance, 'elevation' => $elevation, 'time' => $time, 'calories' => $calories, 'load' => $load, 'count' => $count];
    }
}
