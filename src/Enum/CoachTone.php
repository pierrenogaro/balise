<?php

namespace App\Enum;

/** Ton du coach IA, réglable dans les réglages. */
enum CoachTone: string
{
    case Motivating = 'motivating';
    case Demanding = 'demanding';
    case Gentle = 'gentle';

    public function label(): string
    {
        return match ($this) {
            self::Motivating => 'Motivant',
            self::Demanding => 'Exigeant',
            self::Gentle => 'Doux',
        };
    }

    /** Consigne injectée dans le prompt système. */
    public function instruction(): string
    {
        return match ($this) {
            self::Motivating => 'Ton chaleureux et encourageant, tu valorises les progrès sans minimiser les signaux de fatigue.',
            self::Demanding => 'Ton direct et exigeant, tu pousses à la rigueur et tu ne caches pas les écarts, sans jamais être blessant.',
            self::Gentle => 'Ton doux et bienveillant, tu privilégies l\'écoute, la récupération et les petits pas.',
        };
    }
}
