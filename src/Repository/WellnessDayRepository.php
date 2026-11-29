<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\WellnessDay;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<WellnessDay> */
class WellnessDayRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, WellnessDay::class); }

    /** @return WellnessDay[] triés du plus ancien au plus récent */
    public function findSince(User $user, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('w')
            ->andWhere('w.user = :u')->andWhere('w.day >= :since')
            ->setParameter('u', $user)->setParameter('since', $since->setTime(0, 0))
            ->orderBy('w.day', 'ASC')
            ->getQuery()->getResult();
    }

    public function findOneByDay(User $user, \DateTimeImmutable $day): ?WellnessDay
    {
        return $this->findOneBy(['user' => $user, 'day' => $day->setTime(0, 0)]);
    }
}
