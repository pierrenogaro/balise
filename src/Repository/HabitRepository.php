<?php

namespace App\Repository;

use App\Entity\Habit;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Habit> */
class HabitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Habit::class); }

    /** @return Habit[] les habitudes de l'utilisateur, dans l'ordre où il les a ajoutées */
    public function findForUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /** Une habitude, seulement si elle appartient à cet utilisateur. */
    public function findOwned(int $id, User $user): ?Habit
    {
        return $this->findOneBy(['id' => $id, 'user' => $user]);
    }
}
