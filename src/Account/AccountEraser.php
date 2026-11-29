<?php

namespace App\Account;

use App\Entity\Activity;
use App\Entity\CoachMessage;
use App\Entity\DailyReport;
use App\Entity\Habit;
use App\Entity\Meal;
use App\Entity\Routine;
use App\Entity\SyncState;
use App\Entity\User;
use App\Entity\WaterLog;
use App\Entity\WellnessDay;
use App\Entity\WorkoutSession;
use App\Entity\WorkoutSet;
use App\Repository\ProfileRepository;
use Doctrine\ORM\EntityManagerInterface;

/** Droit à l'effacement (RGPD art. 17) : suppression des données de santé, ou du compte entier. */
final class AccountEraser
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ProfileRepository $profiles,
    ) {
    }

    /**
     * Efface les données de santé : cache de la montre, repas, séries, poids et objectif du profil.
     * La connexion Intervals.icu est aussi coupée : sinon la synchro automatique les rapatrierait
     * aussitôt. Le compte et les autres réglages sont conservés.
     */
    public function eraseHealthData(User $user): void
    {
        foreach ([WellnessDay::class, Activity::class, Meal::class, WorkoutSet::class, WorkoutSession::class, Routine::class, WaterLog::class, Habit::class, SyncState::class, DailyReport::class, CoachMessage::class] as $class) {
            $this->em->createQuery("DELETE FROM $class e WHERE e.user = :u")->setParameter('u', $user)->execute();
        }
        $profile = $this->profiles->findOneBy(['user' => $user]);
        if ($profile !== null) {
            $profile->setWeightKg(null)->setSleepTargetHours(8.0)->setTargetEvent(null)->setIntervalsApiKeyEnc(null)->setIntervalsAthleteId(null);
            $this->em->flush();
        }
    }

    /** Efface seulement les données issues d'Intervals.icu (ex. quand l'utilisateur change de compte Intervals). */
    public function eraseSyncedData(User $user): void
    {
        foreach ([WellnessDay::class, Activity::class, SyncState::class] as $class) {
            $this->em->createQuery("DELETE FROM $class e WHERE e.user = :u")->setParameter('u', $user)->execute();
        }
    }

    /**
     * Supprime le compte et TOUTES ses données (profil, clés chiffrées, santé, repas, séries).
     * Les tables liées ont « ON DELETE CASCADE » : la base efface tout ce qui dépend de l'utilisateur.
     */
    public function deleteAccount(User $user): void
    {
        $this->em->remove($user);
        $this->em->flush();
    }
}
