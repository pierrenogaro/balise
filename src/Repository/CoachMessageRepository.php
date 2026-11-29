<?php

namespace App\Repository;

use App\Entity\CoachMessage;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<CoachMessage> */
class CoachMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, CoachMessage::class); }

    /** @return list<CoachMessage> */
    public function findRecent(User $user, int $limit = 40): array
    {
        $messages = $this->createQueryBuilder('m')
            ->andWhere('m.user = :user')->setParameter('user', $user)
            ->orderBy('m.createdAt', 'DESC')->addOrderBy('m.id', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()->getResult();

        return array_reverse($messages);
    }

    public function deleteForUser(User $user): void
    {
        $this->createQueryBuilder('m')->delete()
            ->andWhere('m.user = :user')->setParameter('user', $user)
            ->getQuery()->execute();
    }
}
