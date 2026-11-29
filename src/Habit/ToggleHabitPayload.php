<?php

namespace App\Habit;

/** Formulaire « Cocher / décocher » : le jour concerné (Y-m-d, par défaut aujourd'hui) et la page de retour. */
final readonly class ToggleHabitPayload
{
    public function __construct(
        public string $day = '',
        /** « today » (écran Aujourd'hui) ou « habits » (page Habitudes). */
        public string $from = 'habits',
    ) {
    }
}
