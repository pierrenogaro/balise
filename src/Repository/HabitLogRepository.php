<?php

namespace App\Repository;

use App\Entity\Habit;
use App\Entity\HabitLog;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<HabitLog> */
class HabitLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, HabitLog::class); }

    /** @return HabitLog[] les jours « faits » de toutes les habitudes de l'utilisateur depuis une date */
    public function findSince(User $user, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('h')->join('l.habit', 'h')
            ->andWhere('h.user = :u')->andWhere('l.day >= :since')
            ->setParameter('u', $user)->setParameter('since', $since->setTime(0, 0))
            ->orderBy('l.day', 'ASC')
            ->getQuery()->getResult();
    }

    public function findOneForDay(Habit $habit, \DateTimeImmutable $day): ?HabitLog
    {
        return $this->findOneBy(['habit' => $habit, 'day' => $day->setTime(0, 0)]);
    }
}
