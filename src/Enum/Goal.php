<?php

namespace App\Enum;

/** Objectif de poids : sert à ajuster les calories cibles. */
enum Goal: string
{
    case Lose = 'lose';
    case Maintain = 'maintain';
    case Gain = 'gain';

    public function label(): string
    {
        return match ($this) {
            self::Lose => 'Perte de poids',
            self::Maintain => 'Maintien',
            self::Gain => 'Prise de masse',
        };
    }
}
