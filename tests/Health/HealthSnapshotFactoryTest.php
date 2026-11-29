<?php

namespace App\Tests\Health;

use App\Entity\User;
use App\Entity\WellnessDay;
use App\Health\HealthSnapshotFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Quand la nuit du jour n'est pas encore remontée de la montre, l'écran doit utiliser la dernière nuit disponible. */
final class HealthSnapshotFactoryTest extends KernelTestCase
{
    private ?User $user = null;

    protected function tearDown(): void
    {
        if ($this->user !== null) {
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $em->clear();
            if ($u = $em->find(User::class, $this->user->getId())) {
                $em->remove($u);
                $em->flush();
            }
        }
        parent::tearDown();
    }

    private function seed(array $nights): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->user = (new User())->setEmail('snap-'.bin2hex(random_bytes(4)).'@example.test')->setPassword('x');
        $em->persist($this->user);
        foreach ($nights as $daysAgo => $data) {
            $em->persist((new WellnessDay($this->user, new \DateTimeImmutable("-$daysAgo days")))->hydrate($data));
        }
        $em->flush();
    }

    public function testFallsBackToLatestNightWhenTodayIsEmpty(): void
    {
        $night = fn (float $h, float $hrv, float $rhr) => ['sleepSecs' => (int) ($h * 3600), 'hrv' => $hrv, 'restingHR' => $rhr];
        $this->seed([0 => [], 1 => $night(7.5, 62, 52), 2 => $night(7.0, 60, 53), 3 => $night(6.5, 58, 54), 4 => $night(7.2, 61, 53)]);
        $snap = static::getContainer()->get(HealthSnapshotFactory::class)->create($this->user);

        self::assertNotNull($snap->score->score, 'Le score ne doit pas rester vide quand la veille est disponible.');
        self::assertFalse($snap->nightSynced);
        self::assertSame((new \DateTimeImmutable('-1 day'))->format('Y-m-d'), $snap->referenceDay->format('Y-m-d'));
        self::assertEqualsWithDelta(7.5, $snap->todayWellness->getSleepHours(), 0.01);
    }

    public function testUsesTodayWhenItHasData(): void
    {
        $this->seed([0 => ['sleepSecs' => 8 * 3600, 'hrv' => 65, 'restingHR' => 50], 1 => ['sleepSecs' => 6 * 3600, 'hrv' => 50, 'restingHR' => 58]]);
        $snap = static::getContainer()->get(HealthSnapshotFactory::class)->create($this->user);

        self::assertTrue($snap->nightSynced);
        self::assertSame((new \DateTimeImmutable('today'))->format('Y-m-d'), $snap->referenceDay->format('Y-m-d'));
    }

    public function testNothingRecentMeansNoScore(): void
    {
        // Dernières données il y a 6 jours : trop ancien pour servir de référence.
        $this->seed([6 => ['sleepSecs' => 7 * 3600, 'hrv' => 60, 'restingHR' => 55]]);
        $snap = static::getContainer()->get(HealthSnapshotFactory::class)->create($this->user);

        self::assertNull($snap->score->score);
        self::assertNull($snap->referenceDay);
    }
}
