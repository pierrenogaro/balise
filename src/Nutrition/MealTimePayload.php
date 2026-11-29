<?php

namespace App\Nutrition;

/** Formulaire « Modifier l'heure » d'un repas (lu par #[MapRequestPayload]) : une heure au format HH:MM. */
final readonly class MealTimePayload
{
    public function __construct(
        public string $time = '',
    ) {
    }
}
