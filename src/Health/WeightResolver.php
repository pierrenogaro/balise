<?php

namespace App\Health;

use App\Entity\User;
use App\Repository\ProfileRepository;
use App\Repository\WellnessDayRepository;

/**
 * Choisit LE poids que Balise utilise (calories, protéines, coach).
 *
 * Règle : la dernière mesure de la montre si elle a moins de 14 jours, sinon le poids du profil.
 * Analogie : on regarde d'abord la balance de la salle de bain (la montre) ; si elle n'a rien
 * donné récemment, on prend le poids que tu as noté toi-même.
 */
final class WeightResolver
{
    /** Au-delà, une mesure de la montre est jugée trop ancienne pour calculer des apports du jour. */
    public const FRESH_DAYS = 14;

    public function __construct(
        private readonly WellnessDayRepository $wellness,
        private readonly ProfileRepository $profiles,
    ) {
    }

    public function resolve(User $user, ?\DateTimeImmutable $today = null): CurrentWeight
    {
        $today ??= new \DateTimeImmutable('today');

        $latest = null;
        foreach ($this->wellness->findSince($user, $today->modify('-'.self::FRESH_DAYS.' days')) as $day) {
            if ($day->getWeight() !== null && ($latest === null || $day->getDay() > $latest->getDay())) {
                $latest = $day;
            }
        }
        if ($latest !== null) {
            return new CurrentWeight($latest->getWeight(), CurrentWeight::SOURCE_WATCH, $latest->getDay());
        }

        $profileWeight = $this->profiles->getOrCreate($user)->getWeightKg();

        return $profileWeight !== null
            ? new CurrentWeight($profileWeight, CurrentWeight::SOURCE_PROFILE)
            : new CurrentWeight(null, CurrentWeight::SOURCE_NONE);
    }
}
