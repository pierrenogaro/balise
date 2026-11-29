<?php

namespace App\Strength;

use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire « Enregistrer comme routine » : le nom de la routine. */
final readonly class RoutineNamePayload
{
    public function __construct(
        #[Assert\Length(max: 120)]
        public string $name = '',
    ) {
    }
}
