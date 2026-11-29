<?php

namespace App\Repository;

use App\Entity\DailyReport;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<DailyReport> */
class DailyReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, DailyReport::class); }

    public function findOneByDay(User $user, \DateTimeImmutable $day): ?DailyReport
    {
        return $this->findOneBy(['user' => $user, 'day' => $day->setTime(0, 0)]);
    }
}
