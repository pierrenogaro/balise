<?php

namespace App\Controller;

use App\Chart\ChartBuilder;
use App\Entity\Activity;
use App\Repository\ActivityRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Sport : volume hebdomadaire, totaux sur 7 jours, séances récentes. */
final class SportController extends AbstractAppController
{
    private const CATEGORIES = [
        Activity::CATEGORY_RUN => 'Trail / course',
        Activity::CATEGORY_HIKE => 'Rando',
        Activity::CATEGORY_STRENGTH => 'Musculation',
        Activity::CATEGORY_OTHER => 'Autre',
    ];

    #[Route('/sport', name: 'app_sport', methods: ['GET'])]
    public function __invoke(ActivityRepository $repo, ChartBuilder $charts): Response
    {
        $user = $this->user();
        $today = new \DateTimeImmutable('today');
        $monday = $today->modify('monday this week');
        $activities = $repo->findSince($user, $monday->modify('-7 weeks'));

        // 8 semaines (lundi → dimanche), du plus ancien au plus récent.
        $columns = [];
        for ($w = 7; $w >= 0; $w--) {
            $start = $monday->modify("-$w weeks");
            $parts = [];
            foreach ($activities as $a) {
                $d = $a->getStartedAt();
                if ($d >= $start && $d < $start->modify('+1 week') && $a->getMovingTime() !== null) {
                    $parts[$a->getCategory()] = ($parts[$a->getCategory()] ?? 0) + $a->getMovingTime() / 3600;
                }
            }
            $columns[] = ['label' => $start->format('d/m'), 'parts' => $parts];
        }

        // Totaux : 7 derniers jours vs les 7 jours précédents (pour la tendance).
        $current = $this->totals($activities, $today->modify('-6 days'), $today->modify('+1 day'));
        $previous = $this->totals($activities, $today->modify('-13 days'), $today->modify('-6 days'));

        return $this->render('sport/index.html.twig', [
            'charts' => $charts->sized(fn (int $w, int $h) => $charts->stacked($columns, array_keys(self::CATEGORIES), ' h', $w, $h), 700, 260),
            'categories' => self::CATEGORIES,
            'current' => $current,
            'previous' => $previous,
            'recent' => $repo->findRecent($user, 12),
            'hasStravaLimited' => array_filter($repo->findRecent($user, 12), static fn (Activity $a) => $a->isStravaLimited()) !== [],
            'hasData' => $activities !== [],
            'tab' => 'sessions',
        ]);
    }

    /**
     * @param Activity[] $activities
     *
     * @return array{distance: ?float, elevation: ?float, time: ?int, count: int}
     */
    private function totals(array $activities, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $distance = $elevation = $time = null;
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
        }

        return ['distance' => $distance, 'elevation' => $elevation, 'time' => $time, 'count' => $count];
    }
}
