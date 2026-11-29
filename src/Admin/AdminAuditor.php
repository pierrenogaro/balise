<?php

namespace App\Admin;

use App\Entity\AdminLog;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** Écrit une ligne dans le journal à CHAQUE action d'administration (suspension, suppression…). */
final class AdminAuditor
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function record(User $admin, string $action, ?string $targetEmail): void
    {
        $this->em->persist(new AdminLog($admin->getEmail(), $action, $targetEmail));
        $this->em->flush();
    }
}
