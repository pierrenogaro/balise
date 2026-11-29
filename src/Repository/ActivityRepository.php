<?php

namespace App\Repository;

use App\Entity\Activity;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Activity> */
class ActivityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Activity::class); }

    /** @return Activity[] du plus ancien au plus récent */
    public function findSince(User $user, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.user = :u')->andWhere('a.startedAt >= :since')
            ->setParameter('u', $user)->setParameter('since', $since)
            ->orderBy('a.startedAt', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return Activity[] du plus récent au plus ancien */
    public function findRecent(User $user, int $limit = 15): array
    {
        return $this->findBy(['user' => $user], ['startedAt' => 'DESC'], $limit);
    }

    public function findOneByExternalId(User $user, string $externalId): ?Activity
    {
        return $this->findOneBy(['user' => $user, 'externalId' => $externalId]);
    }
}
