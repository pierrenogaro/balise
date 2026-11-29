<?php

namespace App\Habit;

use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire « Ajouter une habitude » : soit une suggestion du catalogue (key), soit un nom libre (name). */
final readonly class AddHabitPayload
{
    public function __construct(
        #[Assert\Length(max: 40)]
        public string $key = '',
        #[Assert\Length(max: 120)]
        public string $name = '',
    ) {
    }
}
