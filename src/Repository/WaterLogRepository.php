<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\WaterLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<WaterLog> */
class WaterLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, WaterLog::class); }

    /** @return WaterLog[] les prises d'une journée, de la plus ancienne à la plus récente */
    public function findForDay(User $user, \DateTimeImmutable $day): array
    {
        $start = $day->setTime(0, 0);

        return $this->createQueryBuilder('w')
            ->andWhere('w.user = :u')->andWhere('w.drankAt >= :s')->andWhere('w.drankAt < :e')
            ->setParameter('u', $user)->setParameter('s', $start)->setParameter('e', $start->modify('+1 day'))
            ->orderBy('w.drankAt', 'ASC')->addOrderBy('w.id', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return WaterLog[] depuis une date, de la plus ancienne à la plus récente */
    public function findSince(User $user, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('w')
            ->andWhere('w.user = :u')->andWhere('w.drankAt >= :s')
            ->setParameter('u', $user)->setParameter('s', $since->setTime(0, 0))
            ->orderBy('w.drankAt', 'ASC')
            ->getQuery()->getResult();
    }

    public function findOwned(int $id, User $user): ?WaterLog
    {
        return $this->findOneBy(['id' => $id, 'user' => $user]);
    }
}
