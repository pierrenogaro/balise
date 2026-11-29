<?php

namespace App\Tests\Hydration;

use App\Entity\Activity;
use App\Entity\User;
use App\Entity\WaterLog;
use App\Hydration\HydrationTracker;
use App\Repository\ProfileRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * L'objectif d'eau : 33 ml par kg + 500 ml par heure de sport (plafonné), ou l'objectif choisi par l'utilisateur.
 * Les règles sont testées avec de vrais chiffres : un objectif absurde se voit tout de suite.
 */
final class HydrationTrackerTest extends KernelTestCase
{
    /** @var list<string> */
    private array $emails = [];

    protected function tearDown(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        foreach ($this->emails as $email) {
            if ($user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email])) {
                $em->remove($user);
            }
        }
        $em->flush();
        parent::tearDown();
    }

    private function user(?float $weight = 70.0, ?int $customGoal = null): User
    {
        self::bootKernel();
        $email = 'water-'.bin2hex(random_bytes(4)).'@example.test';
        $this->emails[] = $email;
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = (new User())->setEmail($email)->recordConsents();
        $user->setPassword('x');
        $em->persist($user);
        $em->flush();
        self::getContainer()->get(ProfileRepository::class)->getOrCreate($user)->setWeightKg($weight)->setWaterGoalMl($customGoal);
        $em->flush();

        return $user;
    }

    private function train(User $user, int $seconds, string $when = 'today 00:10'): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new Activity($user, uniqid(), new \DateTimeImmutable($when)))->hydrate(['type' => 'Run', 'moving_time' => $seconds]));
        $em->flush();
    }

    private function today(User $user): \App\Hydration\HydrationDay
    {
        return self::getContainer()->get(HydrationTracker::class)->forDay($user, new \DateTimeImmutable('today'));
    }

    public function testGoalIs33MlPerKgRoundedTo50(): void
    {
        $day = $this->today($this->user(70.0));

        self::assertSame(2300, $day->goalMl, '70 kg × 33 ml = 2 310 ml, arrondi à 2 300.');
        self::assertFalse($day->customGoal);
        self::assertSame(0, $day->trainingBonusMl);
    }

    public function testNoWeightFallsBackToTwoLiters(): void
    {
        self::assertSame(2000, $this->today($this->user(null))->goalMl);
    }

    public function testTrainingAdds500MlPerHour(): void
    {
        $user = $this->user(70.0);
        $this->train($user, 5400); // 1 h 30

        $day = $this->today($user);

        self::assertSame(750, $day->trainingBonusMl);
        self::assertSame(3050, $day->goalMl);
    }

    public function testTrainingBonusIsCapped(): void
    {
        $user = $this->user(70.0);
        $this->train($user, 4 * 3600); // 4 h : 2 000 ml demandés, plafonné à 1 500

        self::assertSame(1500, $this->today($user)->trainingBonusMl);
    }

    public function testACustomGoalReplacesTheCalculatedOneWithoutBonus(): void
    {
        $user = $this->user(70.0, 2500);
        $this->train($user, 3600);

        $day = $this->today($user);

        self::assertSame(2500, $day->goalMl);
        self::assertTrue($day->customGoal);
        self::assertSame(0, $day->trainingBonusMl);
    }

    public function testOnlyTodaysDrinksCountForToday(): void
    {
        $user = $this->user();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new WaterLog($user, 500, new \DateTimeImmutable('today 00:05')));
        $em->persist(new WaterLog($user, 250, new \DateTimeImmutable('today 00:06')));
        $em->persist(new WaterLog($user, 1000, new \DateTimeImmutable('yesterday 12:00')));
        $em->flush();

        self::assertSame(750, $this->today($user)->totalMl);
        $period = self::getContainer()->get(HydrationTracker::class)->forPeriod($user, 2);
        self::assertSame(1000, $period[1]->totalMl, 'Hier garde ses propres prises.');
    }
}
