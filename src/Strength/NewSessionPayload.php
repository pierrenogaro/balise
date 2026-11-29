<?php

namespace App\Strength;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulaire « Nouvelle séance » (lu par #[MapRequestPayload]).
 * Les champs sont des chaînes : un formulaire HTML n'envoie que du texte, on convertit dans le contrôleur.
 */
final readonly class NewSessionPayload
{
    public function __construct(
        #[Assert\Length(max: 120)]
        public string $name = '',
        public string $date = '',
        /** Identifiant de la routine de départ (« 0 » ou vide = séance vide). */
        public string $routine = '',
    ) {
    }
}
