<?php

namespace App\Health;

/**
 * Le « poids actuel » utilisé par Balise, avec sa source, pour ne jamais laisser l'utilisateur deviner.
 *
 * - watch   : dernière mesure envoyée par la montre (via Intervals.icu), récente
 * - profile : poids saisi dans Réglages → Profil (poids de secours)
 * - none    : aucun poids connu
 */
final readonly class CurrentWeight
{
    public const SOURCE_WATCH = 'watch';
    public const SOURCE_PROFILE = 'profile';
    public const SOURCE_NONE = 'none';

    public function __construct(
        public ?float $kg,
        public string $source,
        /** Date de la mesure de la montre (null si le poids vient du profil). */
        public ?\DateTimeImmutable $measuredOn = null,
    ) {
    }
}
