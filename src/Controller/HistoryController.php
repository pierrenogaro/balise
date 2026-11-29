<?php

namespace App\Controller;

use App\Chart\ChartBuilder;
use App\History\DayRecap;
use App\History\DayRecapBuilder;
use App\Repository\ProfileRepository;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Historiques : un historique par thème (sommeil, sport, nutrition) et un « Historique total » qui
 * réunit tout, jour par jour, avec des graphiques.
 *
 * Flux : Request → HistoryController → DayRecapBuilder (lit la base une fois) → un récap par jour →
 * le contrôleur calcule les séries des graphiques → Twig affiche.
 */
final class HistoryController extends AbstractAppController
{
    private const RANGES = [30, 60, 90];
    /** Sous ce seuil (en heures), la barre de sommeil est colorée en ambre, comme sur la page Récup. */
    private const SHORT_NIGHT = 6.5;

    public function __construct(private readonly ChartBuilder $charts)
    {
    }

    /** Ancienne adresse du journal : on garde les liens et favoris existants. */
    #[Route('/journal', name: 'app_journal_legacy', methods: ['GET'])]
    public function legacy(Request $request): RedirectResponse
    {
        return $this->redirectToRoute('app_history', ['jours' => $request->query->getInt('jours', 30)], 301);
    }

    #[Route('/historique', name: 'app_history', methods: ['GET'])]
    public function total(Request $request, DayRecapBuilder $recaps, ProfileRepository $profiles): Response
    {
        $user = $this->user();
        $days = $this->days($request);
        $rows = $recaps->build($user, $days);
        $sleepTarget = $profiles->getOrCreate($user)->getSleepTargetHours();

        return $this->render('history/total.html.twig', [
            'rows' => $rows,
            'days' => $days,
            'ranges' => self::RANGES,
            'withData' => count(array_filter($rows, static fn (DayRecap $r): bool => !$r->isEmpty())),
            'sleepTarget' => $sleepTarget,
            'sleep' => $this->barChart($rows, static fn (DayRecap $r): ?float => $r->wellness?->getSleepHours(), $sleepTarget),
            'hrv' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->wellness?->getHrv(), ' ms'),
            'rhr' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->wellness?->getRestingHr(), ' bpm'),
            'kcal' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->meals === [] ? null : (float) $r->kcal(), ' kcal'),
            'burned' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->burnedKcal(), ' kcal'),
            'water' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->waterMl > 0 ? (float) $r->waterMl : null, ' ml'),
            // Habitudes : nombre d'habitudes cochées par jour (les jours sans habitude cochée sont laissés vides).
            'habits' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->habitsDone === [] ? null : (float) count($r->habitsDone), ''),
            'load' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->load(), ''),
        ]);
    }

    #[Route('/recup/historique', name: 'app_history_sleep', methods: ['GET'])]
    public function sleep(Request $request, DayRecapBuilder $recaps, ProfileRepository $profiles): Response
    {
        $user = $this->user();
        $days = $this->days($request);
        $rows = $recaps->build($user, $days);
        $sleepTarget = $profiles->getOrCreate($user)->getSleepTargetHours();

        return $this->render('history/sleep.html.twig', [
            // Seules les nuits avec une mesure sont listées : les autres sont visibles dans l'Historique total.
            'nights' => array_values(array_filter($rows, static fn (DayRecap $r): bool => $r->wellness !== null)),
            'days' => $days,
            'ranges' => self::RANGES,
            'sleepTarget' => $sleepTarget,
            'sleep' => $this->barChart($rows, static fn (DayRecap $r): ?float => $r->wellness?->getSleepHours(), $sleepTarget),
            'hrv' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->wellness?->getHrv(), ' ms'),
            'rhr' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->wellness?->getRestingHr(), ' bpm'),
        ]);
    }

    #[Route('/sport/historique', name: 'app_history_sport', methods: ['GET'])]
    public function sport(Request $request, DayRecapBuilder $recaps): Response
    {
        $days = $this->days($request);
        $rows = $recaps->build($this->user(), $days);
        $sportRows = array_values(array_filter($rows, static fn (DayRecap $r): bool => $r->hasSport()));

        // Totaux de la période : on n'additionne que les valeurs connues (null = indisponible, jamais 0).
        $sessions = 0;
        $seconds = $distance = $burned = null;
        foreach ($sportRows as $row) {
            foreach ($row->activities() as $a) {
                ++$sessions;
                $seconds = $a->getMovingTime() !== null ? ($seconds ?? 0) + $a->getMovingTime() : $seconds;
                $distance = $a->getDistance() !== null ? ($distance ?? 0) + $a->getDistance() : $distance;
                $burned = $a->getCalories() !== null ? ($burned ?? 0) + $a->getCalories() : $burned;
            }
        }

        return $this->render('history/sport.html.twig', [
            'rows' => $sportRows,
            'days' => $days,
            'ranges' => self::RANGES,
            'sessions' => $sessions,
            'seconds' => $seconds,
            'distance' => $distance,
            'burned' => $burned,
            'burnedChart' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->burnedKcal(), ' kcal'),
            'strengthDays' => count(array_filter($sportRows, static fn (DayRecap $r): bool => $r->strengthSessions !== [] || $r->sets !== [] || $r->sessions !== [])),
            'duration' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->durationHours(), ' h'),
            'load' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->load(), ''),
        ]);
    }

    #[Route('/nutrition/historique', name: 'app_history_nutrition', methods: ['GET'])]
    public function nutrition(Request $request, DayRecapBuilder $recaps): Response
    {
        $days = $this->days($request);
        $rows = $recaps->build($this->user(), $days);
        $mealRows = array_values(array_filter($rows, static fn (DayRecap $r): bool => $r->meals !== []));

        return $this->render('history/nutrition.html.twig', [
            'rows' => $mealRows,
            'days' => $days,
            'ranges' => self::RANGES,
            'water' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->waterMl > 0 ? (float) $r->waterMl : null, ' ml'),
            'kcal' => $this->lineChart($rows, static fn (DayRecap $r): ?float => $r->meals === [] ? null : (float) $r->kcal(), ' kcal'),
        ]);
    }

    /** Période demandée (?jours=30|60|90). Une valeur inconnue retombe sur 30 jours. */
    private function days(Request $request): int
    {
        $days = $request->query->getInt('jours', 30);

        return in_array($days, self::RANGES, true) ? $days : 30;
    }

    /**
     * Met les récaps (du plus récent au plus ancien) dans l'ordre chronologique pour un graphique.
     *
     * @param list<DayRecap>                $rows
     * @param \Closure(DayRecap): ?float    $pick valeur du jour (null = pas de donnée)
     *
     * @return array{0: list<?float>, 1: list<string>, 2: ?float} valeurs, libellés (jj/mm) et moyenne des jours renseignés
     */
    private function series(array $rows, \Closure $pick): array
    {
        $chronological = array_reverse($rows);
        $values = array_map($pick, $chronological);
        $labels = array_map(static fn (DayRecap $r): string => $r->date->format('d/m'), $chronological);
        $present = array_filter($values, static fn (?float $v): bool => $v !== null);

        return [$values, $labels, $present === [] ? null : array_sum($present) / count($present)];
    }

    /**
     * @param list<DayRecap>             $rows
     * @param \Closure(DayRecap): ?float $pick
     *
     * @return array{charts: array<string, mixed>, avg: ?float}
     */
    private function lineChart(array $rows, \Closure $pick, string $unit): array
    {
        [$values, $labels, $avg] = $this->series($rows, $pick);

        return [
            'charts' => $this->charts->sized(fn (int $w, int $h) => $this->charts->line($values, $labels, $avg, $unit, $w, $h), 500, 230),
            'avg' => $avg,
        ];
    }

    /**
     * @param list<DayRecap>             $rows
     * @param \Closure(DayRecap): ?float $pick
     *
     * @return array{charts: array<string, mixed>, avg: ?float}
     */
    private function barChart(array $rows, \Closure $pick, float $target): array
    {
        [$values, $labels, $avg] = $this->series($rows, $pick);

        return [
            'charts' => $this->charts->sized(fn (int $w, int $h) => $this->charts->bars($values, $labels, $target, self::SHORT_NIGHT, ' h', $w, $h), 1100, 260),
            'avg' => $avg,
        ];
    }

}
