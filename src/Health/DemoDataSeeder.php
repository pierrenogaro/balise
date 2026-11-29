<?php

namespace App\Health;

use App\Entity\Activity;
use App\Entity\Meal;
use App\Entity\User;
use App\Entity\WellnessDay;
use App\Entity\WorkoutSet;
use App\Enum\Goal;
use App\Repository\ProfileRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Génère 90 jours de données FICTIVES réalistes pour la démo et les captures d'écran.
 * Déterministe (même graine = mêmes données) pour des captures reproductibles.
 * ⚠ Efface les données santé existantes de l'utilisateur : à utiliser AVANT de connecter ta montre.
 */
final class DemoDataSeeder
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ProfileRepository $profiles,
    ) {
    }

    public function seed(User $user): void
    {
        mt_srand(42);
        $this->purge($user);

        $profile = $this->profiles->getOrCreate($user);
        $profile->setWeightKg(72.0)->setGoal(Goal::Maintain)->setTargetEvent('Trail 45 km en septembre');

        $today = new \DateTimeImmutable('today');

        // --- Santé : 90 nuits ---
        for ($i = 89; $i >= 0; $i--) {
            $day = $today->modify("-$i days");
            $sleepHours = $this->rand(5.8, 8.6);
            $hrv = $this->rand(52, 82) - ($i % 9 === 0 ? 12 : 0);
            $w = (new WellnessDay($user, $day))->hydrate([
                'sleepSecs' => (int) ($sleepHours * 3600),
                'sleepScore' => max(40, min(98, (int) ($sleepHours / 8 * 88 + $this->rand(-8, 8)))),
                'hrv' => round($hrv, 1),
                'restingHR' => round($this->rand(48, 56) + ($i % 9 === 0 ? 4 : 0)),
                'avgSleepingHR' => round($this->rand(44, 50)),
                'spO2' => round($this->rand(94, 98), 1),
                'steps' => (int) $this->rand(4000, 16000),
                'weight' => round(72 + $this->rand(-0.6, 0.6), 1),
            ]);
            $this->em->persist($w);
        }

        // --- Séances : un planning type sur 13 semaines ---
        $n = 0;
        for ($i = 89; $i >= 0; $i--) {
            $day = $today->modify("-$i days");
            $dow = (int) $day->format('N'); // 1 = lundi
            $sessions = match ($dow) {
                2 => [['TrailRun', 'Footing facile', 3000, 8000, 110, 135, 42]],
                3 => [['WeightTraining', 'Muscu : jambes', 3600, 0, 0, 108, 48]],
                4 => [['TrailRun', 'Côtes', 3300, 9500, 380, 152, 78]],
                6 => [['WeightTraining', 'Muscu : haut du corps', 3300, 0, 0, 104, 42]],
                7 => $i % 14 < 7
                    ? [['TrailRun', 'Sortie longue trail', 12600, 24000, 1250, 143, 168]]
                    : [['Hike', 'Randonnée en montagne', 16200, 17000, 1100, 118, 132]],
                default => [],
            };
            foreach ($sessions as [$type, $name, $secs, $dist, $elev, $hr, $load]) {
                $a = new Activity($user, 'demo-'.(++$n), $day->setTime(8, 30));
                $a->hydrate([
                    'type' => $type,
                    'name' => $name,
                    'moving_time' => $secs,
                    'distance' => $dist,
                    'total_elevation_gain' => $elev,
                    'average_heartrate' => $hr,
                    'icu_training_load' => (int) ($load * $this->rand(0.9, 1.1)),
                    'calories' => (int) ($secs / 3600 * ($type === 'WeightTraining' ? 330 : 620)),
                    'source' => 'GARMIN_CONNECT',
                ]);
                $this->em->persist($a);
            }
        }
        // Une séance importée via Strava (date seule) pour montrer le message d'avertissement.
        $strava = new Activity($user, 'demo-strava', $today->modify('-12 days')->setTime(17, 0));
        $strava->hydrate(['type' => 'Run', 'name' => 'Sortie importée de Strava', 'source' => 'STRAVA']);
        $this->em->persist($strava);

        // --- Musculation : séries sur les dernières séances ---
        $lifts = [
            'Squat' => [[8, 70], [8, 70], [6, 75]],
            'Développé couché' => [[8, 60], [8, 60], [6, 65]],
            'Soulevé de terre' => [[5, 90], [5, 90], [3, 100]],
            'Tractions' => [[8, 0], [7, 0], [6, 0]],
        ];
        foreach ([21, 14, 7, 0] as $k => $weeksAgoDays) {
            $day = $today->modify("-$weeksAgoDays days");
            // On ne garde que des jours de muscu réels (samedi) : on cale sur le samedi précédent.
            $day = $day->modify('last saturday');
            foreach ($lifts as $exercise => $sets) {
                foreach ($sets as [$reps, $kg]) {
                    $this->em->persist(new WorkoutSet($user, $day, $exercise, $reps, $kg + ($k * 2.5 * ($kg > 0 ? 1 : 0))));
                }
            }
        }

        // --- Repas d'aujourd'hui ---
        $meals = [
            ['Porridge, banane, beurre de cacahuète', 520, 18, 72, 17, 8],
            ['Poulet, riz, brocolis', 640, 48, 70, 14, 12],
        ];
        foreach ($meals as [$name, $kcal, $p, $c, $f, $hour]) {
            $this->em->persist((new Meal($user, $name, $today->setTime($hour, 15)))
                ->setMacros($kcal, $p, $c, $f, 'Estimation de démonstration.'));
        }

        $this->em->flush();
    }

    private function purge(User $user): void
    {
        foreach ([WellnessDay::class, Activity::class, Meal::class, WorkoutSet::class] as $class) {
            $this->em->createQuery("DELETE FROM $class e WHERE e.user = :u")->setParameter('u', $user)->execute();
        }
    }

    private function rand(float $min, float $max): float
    {
        return $min + mt_rand() / mt_getrandmax() * ($max - $min);
    }
}
