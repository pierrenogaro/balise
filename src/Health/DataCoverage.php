<?php

namespace App\Health;

use App\Entity\User;
use App\Repository\ActivityRepository;
use App\Repository\WellnessDayRepository;

/**
 * « Qu'est-ce qui arrive vraiment d'Intervals.icu ? » : pour chaque type de donnée, le nombre de jours renseignés
 * sur les 28 derniers jours. Utile car selon la marque de la montre, certaines données n'existent pas
 * (ex. pas de VFC, pas de poids) : Balise affiche alors « n/a » au lieu d'inventer.
 */
final class DataCoverage
{
    public const DAYS = 28;

    public function __construct(
        private readonly WellnessDayRepository $wellness,
        private readonly ActivityRepository $activities,
    ) {
    }

    /**
     * @return array{days: int, health: list<array{label: string, count: int, optional?: bool, note?: string}>, activities: array{total: int, withDistance: int, withHr: int, withLoad: int, stravaLimited: int}}
     */
    public function compute(User $user): array
    {
        $today = new \DateTimeImmutable('today');
        $rows = $this->wellness->findSince($user, $today->modify('-'.(self::DAYS - 1).' days'));
        $count = static fn (callable $has): int => count(array_filter($rows, $has));

        $acts = $this->activities->findSince($user, $today->modify('-'.(self::DAYS - 1).' days'));
        $real = array_filter($acts, static fn ($a) => !$a->isStravaLimited());

        return [
            'days' => self::DAYS,
            'health' => [
                ['label' => 'Sommeil', 'count' => $count(static fn ($w) => $w->getSleepSecs() !== null)],
                ['label' => 'VFC', 'count' => $count(static fn ($w) => $w->getHrv() !== null)],
                ['label' => 'FC de repos', 'count' => $count(static fn ($w) => $w->getRestingHr() !== null)],
                ['label' => 'Pas', 'count' => $count(static fn ($w) => $w->getSteps() !== null)],
                ['label' => 'SpO₂', 'count' => $count(static fn ($w) => $w->getSpo2() !== null)],
                [
                    'label' => 'Poids',
                    'count' => $count(static fn ($w) => $w->getWeight() !== null),
                    // Facultatif : la plupart des montres n'envoient pas le poids (il faut une balance connectée).
                    'optional' => true,
                    'note' => 'Normal : la plupart des montres n\'envoient pas le poids (il faut une balance connectée ou une saisie dans l\'appli de la marque). Balise utilise alors le poids de votre profil.',
                ],
            ],
            'activities' => [
                'total' => count($acts),
                'withDistance' => count(array_filter($real, static fn ($a) => $a->getDistance() !== null)),
                'withHr' => count(array_filter($real, static fn ($a) => $a->getAvgHr() !== null)),
                'withLoad' => count(array_filter($real, static fn ($a) => $a->getTrainingLoad() !== null)),
                'stravaLimited' => count($acts) - count($real),
            ],
        ];
    }
}
