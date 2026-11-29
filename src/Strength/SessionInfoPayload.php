<?php

namespace App\Strength;

use Symfony\Component\Validator\Constraints as Assert;

/** Formulaire « Infos de la séance » : nom, durée en minutes, notes. */
final readonly class SessionInfoPayload
{
    public function __construct(
        #[Assert\Length(max: 120)]
        public string $name = '',
        public string $duration = '',
        #[Assert\Length(max: 1000)]
        public string $notes = '',
    ) {
    }
}
