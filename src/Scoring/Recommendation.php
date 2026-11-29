<?php

namespace App\Scoring;

/** Séance conseillée pour aujourd'hui. */
final readonly class Recommendation
{
    public function __construct(
        public string $kind,            // recovery | easy | strength | long | quality | unknown
        public string $title,
        public string $description,
        public string $duration = '',   // ex. « 45 à 60 min »
        public string $intensity = '',  // ex. « Facile (allure conversation) »
    ) {
    }
}
