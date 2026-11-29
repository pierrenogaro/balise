<?php

namespace App\Repository;

use App\Entity\SyncState;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SyncState> */
class SyncStateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, SyncState::class); }

    public function getOrCreate(User $user): SyncState
    {
        $state = $this->findOneBy(['user' => $user]);
        if ($state === null) {
            $state = new SyncState($user);
            $this->getEntityManager()->persist($state);
        }

        return $state;
    }
}
