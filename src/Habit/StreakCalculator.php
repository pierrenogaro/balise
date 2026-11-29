<?php

namespace App\Habit;

/**
 * Calcule la « série » d'une habitude : le nombre de jours d'affilée où elle a été faite.
 *
 * Règle : tant que la journée n'est pas finie, une habitude pas encore cochée ne casse PAS la série
 * (on compte alors à partir d'hier). Elle ne se casse que si hier aussi a été manqué.
 * Analogie : une chaîne de jours qu'on ne veut pas interrompre.
 */
final class StreakCalculator
{
    /**
     * @param list<string> $doneDays jours faits, au format Y-m-d
     */
    public function currentStreak(array $doneDays, \DateTimeImmutable $today): int
    {
        $done = array_flip($doneDays);
        $cursor = $today->setTime(0, 0);
        if (!isset($done[$cursor->format('Y-m-d')])) {
            $cursor = $cursor->modify('-1 day');
        }

        $streak = 0;
        while (isset($done[$cursor->format('Y-m-d')])) {
            ++$streak;
            $cursor = $cursor->modify('-1 day');
        }

        return $streak;
    }
}
