<?php

namespace App\Habit;

use App\Entity\User;
use App\Repository\HabitLogRepository;
use App\Repository\HabitRepository;

/**
 * Prépare l'affichage des habitudes : état du jour, série en cours, 7 derniers jours.
 * Les jours « faits » d'une année sont lus en une seule requête, puis rangés par habitude.
 */
final class HabitTracker
{
    public function __construct(
        private readonly HabitRepository $habits,
        private readonly HabitLogRepository $logs,
        private readonly StreakCalculator $streaks,
    ) {
    }

    /** @return list<HabitStatus> */
    public function overview(User $user, ?\DateTimeImmutable $today = null): array
    {
        $today = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0);

        $doneByHabit = [];
        foreach ($this->logs->findSince($user, $today->modify('-364 days')) as $log) {
            $doneByHabit[$log->getHabit()->getId()][] = $log->getDay()->format('Y-m-d');
        }

        $out = [];
        foreach ($this->habits->findForUser($user) as $habit) {
            $done = $doneByHabit[$habit->getId()] ?? [];
            $set = array_flip($done);
            $last7 = [];
            for ($i = 6; $i >= 0; --$i) {
                $date = $today->modify("-$i days");
                $last7[] = ['date' => $date, 'done' => isset($set[$date->format('Y-m-d')])];
            }

            $out[] = new HabitStatus($habit, isset($set[$today->format('Y-m-d')]), $this->streaks->currentStreak($done, $today), $last7);
        }

        return $out;
    }
}
