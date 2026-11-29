<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\WorkoutSession;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<WorkoutSession> */
class WorkoutSessionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, WorkoutSession::class); }

    /** @return WorkoutSession[] les séances les plus récentes d'abord */
    public function findRecent(User $user, int $limit = 8): array
    {
        return $this->findBy(['user' => $user], ['performedOn' => 'DESC', 'id' => 'DESC'], $limit);
    }

    /** @return WorkoutSession[] depuis une date, de la plus ancienne à la plus récente */
    public function findSince(User $user, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.user = :u')->andWhere('s.performedOn >= :since')
            ->setParameter('u', $user)->setParameter('since', $since->setTime(0, 0))
            ->orderBy('s.performedOn', 'ASC')->addOrderBy('s.id', 'ASC')
            ->getQuery()->getResult();
    }

    /** Une séance, seulement si elle appartient à cet utilisateur (impossible d'ouvrir celle d'un autre). */
    public function findOwned(int $id, User $user): ?WorkoutSession
    {
        return $this->findOneBy(['id' => $id, 'user' => $user]);
    }
}
