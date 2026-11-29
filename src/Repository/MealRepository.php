<?php

namespace App\Repository;

use App\Entity\Meal;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Meal> */
class MealRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Meal::class); }

    /** @return Meal[] repas d'une journée, dans l'ordre */
    public function findForDay(User $user, \DateTimeImmutable $day): array
    {
        $start = $day->setTime(0, 0);

        return $this->createQueryBuilder('m')
            ->andWhere('m.user = :u')->andWhere('m.eatenAt >= :s')->andWhere('m.eatenAt < :e')
            ->setParameter('u', $user)->setParameter('s', $start)->setParameter('e', $start->modify('+1 day'))
            ->orderBy('m.eatenAt', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return Meal[] repas depuis une date, du plus ancien au plus récent */
    public function findSince(User $user, \DateTimeImmutable $since): array
    {
        return $this->createQueryBuilder('m')
            ->andWhere('m.user = :u')->andWhere('m.eatenAt >= :s')
            ->setParameter('u', $user)->setParameter('s', $since->setTime(0, 0))
            ->orderBy('m.eatenAt', 'ASC')
            ->getQuery()->getResult();
    }

    /**
     * Repas récents distincts (par nom) pour le « rajouter en un geste ».
     *
     * @return Meal[]
     */
    public function findRecentDistinct(User $user, int $limit = 6): array
    {
        $all = $this->findBy(['user' => $user], ['eatenAt' => 'DESC'], 40);
        $seen = [];
        $out = [];
        foreach ($all as $meal) {
            $key = mb_strtolower($meal->getName());
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $meal;
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }
}
