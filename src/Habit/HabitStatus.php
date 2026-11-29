<?php

namespace App\Habit;

use App\Entity\Habit;

/** L'état d'une habitude pour l'affichage : fait aujourd'hui ?, série en cours, 7 derniers jours. */
final readonly class HabitStatus
{
    /**
     * @param list<array{date: \DateTimeImmutable, done: bool}> $last7 les 7 derniers jours, du plus ancien à aujourd'hui
     */
    public function __construct(
        public Habit $habit,
        public bool $doneToday,
        public int $streak,
        public array $last7,
    ) {
    }

    /** Nombre de jours faits sur les 7 derniers. */
    public function doneOver7(): int
    {
        return count(array_filter($this->last7, static fn (array $d): bool => $d['done']));
    }
}
