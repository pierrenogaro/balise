<?php

namespace App\Controller;

use App\Chart\ChartBuilder;
use App\Entity\WellnessDay;
use App\Repository\WellnessDayRepository;
use App\Repository\ProfileRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Récupération : sommeil, VFC et FC repos sur 28 jours. */
final class RecoveryController extends AbstractAppController
{
    #[Route('/recup', name: 'app_recovery', methods: ['GET'])]
    public function __invoke(WellnessDayRepository $repo, ProfileRepository $profiles, ChartBuilder $charts): Response
    {
        $user = $this->user();
        $sleepTargetHours = $profiles->getOrCreate($user)->getSleepTargetHours();
        $today = new \DateTimeImmutable('today');
        $rows = $repo->findSince($user, $today->modify('-27 days'));

        // Une entrée par jour (null si la montre n'a rien remonté ce jour-là).
        $byDay = [];
        foreach ($rows as $w) {
            $byDay[$w->getDay()->format('Y-m-d')] = $w;
        }
        $labels = $sleep = $hrv = $rhr = [];
        for ($i = 27; $i >= 0; $i--) {
            $d = $today->modify("-$i days");
            /** @var WellnessDay|null $w */
            $w = $byDay[$d->format('Y-m-d')] ?? null;
            $labels[] = $d->format('d/m');
            $sleep[] = $w?->getSleepHours();
            $hrv[] = $w?->getHrv();
            $rhr[] = $w?->getRestingHr();
        }

        $avg = static function (array $v): ?float {
            $v = array_filter($v, static fn ($x) => $x !== null);

            return $v === [] ? null : array_sum($v) / count($v);
        };

        $sleepAvg = $avg($sleep);
        $hrvAvg = $avg($hrv);
        $rhrAvg = $avg($rhr);

        // « Lecture des tendances » : phrases simples générées par des règles (pas d'IA, pas de diagnostic).
        $insights = [];
        $last7 = array_slice(array_filter($sleep, static fn ($v) => $v !== null), -7);
        if ($sleepAvg !== null) {
            $target = number_format($sleepTargetHours, 2, ',', '');
            $insights[] = sprintf('Sur 28 nuits, vous dormez en moyenne %s h. %s', number_format($sleepAvg, 1, ',', ''), $sleepAvg >= $sleepTargetHours - 0.5 ? "C'est proche de votre cible de $target h." : "Votre cible est de $target h : une nuit un peu plus longue aide la récupération.");
        }
        if (count($last7) >= 3 && $sleepAvg !== null) {
            $recent = array_sum($last7) / count($last7);
            $insights[] = $recent >= $sleepAvg + 0.3 ? 'Vos dernières nuits sont plus longues que votre moyenne.' : ($recent <= $sleepAvg - 0.3 ? 'Vos dernières nuits sont un peu plus courtes que votre moyenne.' : 'Vos dernières nuits sont dans votre moyenne.');
        }
        $hrvLast = array_slice(array_filter($hrv, static fn ($v) => $v !== null), -7);
        if ($hrvAvg !== null && count($hrvLast) >= 3) {
            $r = array_sum($hrvLast) / count($hrvLast);
            $insights[] = $r >= $hrvAvg * 1.03 ? 'Votre VFC récente est au-dessus de votre moyenne : un signal plutôt favorable.' : ($r <= $hrvAvg * 0.97 ? 'Votre VFC récente est sous votre moyenne : une raison de ménager vos efforts si la fatigue se confirme.' : 'Votre VFC récente est stable par rapport à votre moyenne.');
        }

        return $this->render('recovery/index.html.twig', [
            'insights' => $insights,
            'lastSleep' => $sleep[27] ?? null,
            'sleepCharts' => $charts->sized(fn (int $w, int $h) => $charts->bars($sleep, $labels, $sleepTargetHours, 6.5, ' h', $w, $h), 1100, 260),
            'sleepTargetHours' => $sleepTargetHours,
            'hrvCharts' => $charts->sized(fn (int $w, int $h) => $charts->line($hrv, $labels, $hrvAvg, ' ms', $w, $h), 500, 230),
            'rhrCharts' => $charts->sized(fn (int $w, int $h) => $charts->line($rhr, $labels, $rhrAvg, ' bpm', $w, $h), 500, 230),
            'sleepAvg' => $sleepAvg,
            'hrvAvg' => $hrvAvg,
            'rhrAvg' => $rhrAvg,
            'lastNights' => array_reverse(array_slice($rows, -7)),
            'hasData' => $rows !== [],
        ]);
    }
}
