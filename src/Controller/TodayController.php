<?php

namespace App\Controller;

use App\Health\HealthSnapshotFactory;
use App\Security\CredentialsProvider;
use App\Repository\ActivityRepository;
use App\Repository\DailyReportRepository;
use App\Repository\ProfileRepository;
use App\Repository\SyncStateRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Écran d'accueil : « je fais quoi aujourd'hui ? » en 3 secondes. */
final class TodayController extends AbstractAppController
{
    #[Route('/app', name: 'app_today', methods: ['GET'])]
    public function __invoke(
        HealthSnapshotFactory $snapshots,
        CredentialsProvider $credentials,
        SyncStateRepository $syncStates,
        ProfileRepository $profiles,
        ActivityRepository $activities,
        DailyReportRepository $reports,
    ): Response {
        $user = $this->user();
        $snap = $snapshots->create($user);
        $configured = $credentials->intervalsFor($user) !== null;

        // Date en français, ex. « samedi 28 novembre »
        $dateLabel = (new \IntlDateFormatter('fr_FR', \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, null, null, 'EEEE d MMMM'))->format(new \DateTimeImmutable());

        return $this->render('today/index.html.twig', [
            'dateLabel' => $dateLabel,
            'report' => $reports->findOneByDay($user, new \DateTimeImmutable('today')),
            'snap' => $snap,
            'configured' => $configured,
            // Données affichées mais Intervals.icu pas branché = données de démonstration.
            'demo' => !$configured && $snap->hasAnyData,
            'sync' => $syncStates->findOneBy(['user' => $user]),
            'profile' => $profiles->getOrCreate($user),
            'lastActivity' => $activities->findRecent($user, 1)[0] ?? null,
        ]);
    }
}
