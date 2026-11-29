<?php

namespace App\Repository;

use App\Entity\User;
use App\Entity\WorkoutSet;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<WorkoutSet> */
class WorkoutSetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, WorkoutSet::class); }

    /** @return WorkoutSet[] du plus ancien au plus récent */
    public function findSince(User $user, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.user = :u')->andWhere('s.performedOn >= :since')
            ->setParameter('u', $user)->setParameter('since', $since->setTime(0, 0))
            ->orderBy('s.performedOn', 'ASC')->addOrderBy('s.id', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return WorkoutSet[] les dernières séries saisies (plus récentes d'abord) */
    public function findRecent(User $user, int $limit = 30): array
    {
        return $this->findBy(['user' => $user], ['performedOn' => 'DESC', 'id' => 'DESC'], $limit);
    }

    /** @return string[] noms d'exercices déjà utilisés (pour l'auto-complétion) */
    public function findExerciseNames(User $user): array
    {
        $rows = $this->createQueryBuilder('s')->select('DISTINCT s.exercise')
            ->andWhere('s.user = :u')->setParameter('u', $user)->orderBy('s.exercise')
            ->getQuery()->getSingleColumnResult();

        return $rows;
    }
}
