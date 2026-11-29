<?php

namespace App\Strength;

use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire « Ajouter une série » d'une séance (champs en texte, convertis dans le contrôleur). */
final readonly class SetPayload
{
    public function __construct(
        #[Assert\Length(max: 120)]
        public string $exercise = '',
        public string $reps = '',
        /** Charge en kg, virgule ou point (« 0 » = poids du corps). */
        public string $weight = '',
        public string $series = '1',
    ) {
    }
}
