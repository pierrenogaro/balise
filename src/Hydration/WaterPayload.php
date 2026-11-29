<?php

namespace App\Hydration;

/** Formulaire « Ajouter de l'eau » (lu par #[MapRequestPayload]). Champs en texte, convertis dans le contrôleur. */
final readonly class WaterPayload
{
    public function __construct(
        /** Quantité en millilitres (ml). */
        public string $amount = '',
        /** Page d'où vient la demande, pour y revenir : « today » ou « nutrition ». */
        public string $from = 'nutrition',
    ) {
    }
}
