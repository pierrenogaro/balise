<?php

namespace App\Habit;

/**
 * Le catalogue d'habitudes suggérées. Chaque entrée explique pourquoi elle aide et donne un exemple
 * pour la mettre en pratique. Ce sont des repères de bien-être, pas des conseils médicaux.
 *
 * Esprit « kaizen » : une petite habitude tenue chaque jour vaut mieux qu'un grand changement abandonné.
 */
final class HabitCatalog
{
    /** @var list<CatalogHabit>|null */
    private static ?array $all = null;

    /** @return list<CatalogHabit> */
    public static function all(): array
    {
        return self::$all ??= [
            new CatalogHabit('bed_early', 'Se coucher avant 23 h', 'Sommeil',
                'Un coucher régulier stabilise l\'horloge interne et améliore la qualité du sommeil, donc la récupération.',
                'Réglez une alarme « on se prépare » à 22 h 15 : lumière tamisée, téléphone en charge hors de la chambre.'),
            new CatalogHabit('no_screens', 'Pas d\'écran 30 min avant de dormir', 'Sommeil',
                'La lumière des écrans retarde l\'endormissement et fragmente le sommeil.',
                'Remplacez l\'écran par 10 pages d\'un livre ou quelques étirements doux.'),
            new CatalogHabit('regular_wake', 'Se lever à heure régulière', 'Sommeil',
                'Se lever à peu près à la même heure, même le week-end, ancre le rythme veille-sommeil.',
                'Gardez le même réveil à ±30 minutes, 7 jours sur 7.'),
            new CatalogHabit('no_caffeine_pm', 'Pas de caféine après 14 h', 'Sommeil',
                'La caféine reste plusieurs heures dans le corps et peut gêner l\'endormissement.',
                'Passez au déca ou à un thé léger l\'après-midi.'),
            new CatalogHabit('morning_light', '10 min de lumière naturelle le matin', 'Récupération',
                'La lumière du matin cale l\'horloge biologique et aide à s\'endormir le soir.',
                'Prenez votre café dehors ou sur le balcon.'),
            new CatalogHabit('stretch', '10 min d\'étirements ou de mobilité', 'Récupération',
                'Entretenir la mobilité limite les raideurs après les séances.',
                'Après la douche : hanches, arrière des cuisses, mollets, 30 secondes par zone.'),
            new CatalogHabit('breathing', '5 min de respiration ou de méditation', 'Mental',
                'Ralentir la respiration calme le système nerveux, ce qui aide la récupération et le sommeil.',
                'Cohérence cardiaque : inspirez 5 secondes, expirez 5 secondes, pendant 5 minutes.'),
            new CatalogHabit('gratitude', 'Noter 1 chose positive de la journée', 'Mental',
                'Un petit rituel du soir encourage un état d\'esprit constructif : un pas à la fois.',
                'Une ligne dans les notes de votre téléphone avant de dormir.'),
            new CatalogHabit('walk', 'Marcher 8 000 pas', 'Mouvement',
                'Les jours sans séance, la marche garde le corps actif sans ajouter de fatigue.',
                'Descendez un arrêt plus tôt, marchez 10 minutes après le déjeuner.'),
            new CatalogHabit('prep_bag', 'Préparer ses affaires de sport la veille', 'Mouvement',
                'Réduire les petites frictions rend la séance du lendemain beaucoup plus probable.',
                'Sac, chaussures et gourde posés près de la porte avant d\'aller dormir.'),
            new CatalogHabit('veggies', 'Des légumes à chaque repas', 'Nutrition',
                'Fibres, vitamines et satiété : utile pour l\'énergie et la récupération.',
                'Ajoutez une poignée de légumes verts à midi et au dîner.'),
            new CatalogHabit('protein_breakfast', 'Petit-déjeuner avec des protéines', 'Nutrition',
                'Les protéines aident la satiété et la récupération musculaire.',
                'Œufs, skyr ou fromage blanc avec un fruit et des flocons d\'avoine.'),
            new CatalogHabit('water_goal', 'Boire son objectif d\'eau', 'Hydratation',
                'Une bonne hydratation soutient l\'énergie, la concentration et la performance.',
                'Une bouteille pleine à finir avant le déjeuner, une seconde avant le soir (suivez-la dans Nutrition).'),
        ];
    }

    public static function find(string $key): ?CatalogHabit
    {
        foreach (self::all() as $habit) {
            if ($habit->key === $key) {
                return $habit;
            }
        }

        return null;
    }
}
