<?php

namespace App\Scoring;

/** 1RM estimé (la charge max sur 1 répétition) avec la formule d'Epley. */
final class OneRepMax
{
    public static function epley(float $weightKg, int $reps): float
    {
        if ($reps <= 1) {
            return $weightKg;
        }

        return $weightKg * (1 + $reps / 30);
    }
}
