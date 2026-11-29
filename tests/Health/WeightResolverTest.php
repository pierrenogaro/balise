<?php

namespace App\Tests\Health;

use App\Entity\User;
use App\Entity\WellnessDay;
use App\Health\CurrentWeight;
use App\Health\WeightResolver;
use App\Repository\ProfileRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Le « poids actuel » : la montre si la mesure est récente (14 jours), sinon le poids du profil.
 * Ces tests protègent la règle qui évite d'avoir deux poids qui se contredisent sans que personne le dise.
 */
final class WeightResolverTest extends KernelTestCase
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

    private function user(?float $profileWeight = null): User
    {
        self::bootKernel();
        $email = 'weight-'.bin2hex(random_bytes(4)).'@example.test';
        $this->emails[] = $email;
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $user = (new User())->setEmail($email)->recordConsents();
        $user->setPassword('x');
        $em->persist($user);
        $em->flush();
        self::getContainer()->get(ProfileRepository::class)->getOrCreate($user)->setWeightKg($profileWeight);
        $em->flush();

        return $user;
    }

    private function wellnessWeight(User $user, string $when, float $kg): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new WellnessDay($user, new \DateTimeImmutable($when)))->hydrate(['weight' => $kg]));
        $em->flush();
    }

    private function resolve(User $user): CurrentWeight
    {
        return self::getContainer()->get(WeightResolver::class)->resolve($user);
    }

    public function testRecentWatchWeightWinsOverTheProfileWeight(): void
    {
        $user = $this->user(80.0);
        $this->wellnessWeight($user, '-3 days', 71.9);

        $weight = $this->resolve($user);

        self::assertSame(CurrentWeight::SOURCE_WATCH, $weight->source);
        self::assertSame(71.9, $weight->kg);
        self::assertNotNull($weight->measuredOn);
    }

    public function testTheMostRecentWatchMeasureIsUsed(): void
    {
        $user = $this->user();
        $this->wellnessWeight($user, '-10 days', 74.0);
        $this->wellnessWeight($user, '-2 days', 72.5);

        self::assertSame(72.5, $this->resolve($user)->kg);
    }

    public function testStaleWatchWeightFallsBackToTheProfile(): void
    {
        $user = $this->user(80.0);
        $this->wellnessWeight($user, '-20 days', 71.9);

        $weight = $this->resolve($user);

        self::assertSame(CurrentWeight::SOURCE_PROFILE, $weight->source);
        self::assertSame(80.0, $weight->kg);
        self::assertNull($weight->measuredOn);
    }

    public function testNoWeightAtAllIsReportedAsUnknownNotZero(): void
    {
        $weight = $this->resolve($this->user());

        self::assertSame(CurrentWeight::SOURCE_NONE, $weight->source);
        self::assertNull($weight->kg);
    }
}
