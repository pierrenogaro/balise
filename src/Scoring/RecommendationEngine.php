<?php

namespace App\Scoring;

/**
 * Recommande une séance avec de simples RÈGLES (pas d'IA : c'est instantané).
 *
 * Entrées : le verdict du jour + le nombre de jours depuis la dernière sortie
 * longue et la dernière séance de muscu (null = jamais).
 */
final class RecommendationEngine
{
    /** Au-delà de ce nombre de jours sans sortie longue, on la recommande. */
    private const LONG_OUTING_EVERY_DAYS = 7;
    /** Au-delà de ce nombre de jours sans muscu, on la recommande. */
    private const STRENGTH_EVERY_DAYS = 3;

    public function recommend(?string $verdict, ?int $daysSinceLong, ?int $daysSinceStrength): Recommendation
    {
        $needsLong = $daysSinceLong === null || $daysSinceLong >= self::LONG_OUTING_EVERY_DAYS;
        $needsStrength = $daysSinceStrength === null || $daysSinceStrength >= self::STRENGTH_EVERY_DAYS;

        return match ($verdict) {
            FitnessScore::VERDICT_RECOVERY => new Recommendation(
                'recovery',
                'Récupération active',
                'Marche tranquille ou mobilité, hydratation, coucher tôt. Votre corps absorbe le travail récent.',
                '30 à 40 min',
                'Très facile',
            ),
            FitnessScore::VERDICT_MODERATE => $needsStrength
                ? new Recommendation('strength', 'Muscu technique, charges modérées', '2 à 3 séries par exercice, sans aller à l\'échec. Priorité à la qualité du geste.', '40 à 50 min', 'Modérée')
                : new Recommendation('easy', 'Sortie facile en endurance', 'Allure conversation : vous pouvez parler sans souffler. Un peu de dénivelé est bienvenu, sans forcer.', '45 à 60 min', 'Facile'),
            FitnessScore::VERDICT_GREEN => match (true) {
                $needsLong => new Recommendation('long', 'Sortie longue', 'Votre dernière sortie longue date : trail ou rando avec du dénivelé. Mangez et buvez régulièrement.', '2 h 30 ou plus', 'Modérée, régulière'),
                $needsStrength => new Recommendation('strength', 'Séance de musculation', 'Jambes ou haut du corps, séries lourdes (5 à 8 reps) sur les mouvements de base.', '60 min', 'Soutenue'),
                default => new Recommendation('quality', 'Séance de qualité', '10 min d\'échauffement, puis 6 × 3 min soutenues (côte ou fractionné), récupération égale, retour au calme.', '60 min environ', 'Soutenue par intervalles'),
            },
            default => new Recommendation(
                'unknown',
                'Pas assez de données',
                'Synchronisez votre montre pour obtenir une recommandation adaptée. En attendant, une sortie facile reste un bon choix.',
            ),
        };
    }
}
