<?php

namespace App\Intervals;

use App\Security\IntervalsCredentials;

/** Contrat du client Intervals.icu (pratique pour le remplacer dans les tests). */
interface IntervalsClientInterface
{
    /** @return list<array<string, mixed>> un objet par jour ("id" = la date) */
    public function fetchWellness(IntervalsCredentials $credentials, \DateTimeImmutable $from, \DateTimeImmutable $to): array;

    /** @return list<array<string, mixed>> */
    public function fetchActivities(IntervalsCredentials $credentials, \DateTimeImmutable $from, \DateTimeImmutable $to): array;

    /** Vérifie la clé et l'ID athlète. Renvoie le nom de l'athlète si disponible. */
    public function testConnection(IntervalsCredentials $credentials): ?string;
}
