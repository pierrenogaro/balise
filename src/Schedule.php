<?php

namespace App;

use App\Message\DailyReportMessage;
use App\Message\SyncAllMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule as SymfonySchedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

#[AsSchedule]
class Schedule implements ScheduleProviderInterface
{
    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    public function getSchedule(): SymfonySchedule
    {
        return (new SymfonySchedule())
            ->stateful($this->cache) // ensure missed tasks are executed
            ->processOnlyLastMissedRun(true) // ensure only last missed task is run

            // Rafraîchit le cache Intervals.icu toutes les 15 minutes.
            ->add(RecurringMessage::every('15 minutes', new SyncAllMessage()))
            // Bilan du jour : chaque matin à 7 h 30 (fuseau APP_TIMEZONE), pour les utilisateurs qui l'ont activé.
            ->add(RecurringMessage::every('1 day', new DailyReportMessage(), from: new \DateTimeImmutable('07:30')))
        ;
    }
}
