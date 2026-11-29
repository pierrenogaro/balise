<?php

namespace App\Repository;

use App\Entity\Profile;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Profile> */
class ProfileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Profile::class); }

    /** Renvoie le profil de l'utilisateur, en le créant s'il n'existe pas encore. */
    public function getOrCreate(User $user): Profile
    {
        $profile = $this->findOneBy(['user' => $user]);
        if ($profile === null) {
            $profile = new Profile($user);
            $this->getEntityManager()->persist($profile);
            $this->getEntityManager()->flush();
        }

        return $profile;
    }
}
