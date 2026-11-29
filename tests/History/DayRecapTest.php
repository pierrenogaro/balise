<?php

namespace App\Tests\History;

use App\Entity\Activity;
use App\Entity\Meal;
use App\Entity\User;
use App\History\DayRecap;
use PHPUnit\Framework\TestCase;

/** Le « récap d'une journée » : les totaux ne doivent jamais inventer de valeur (null = indisponible, pas 0). */
final class DayRecapTest extends TestCase
{
    private function recap(array $outdoor = [], array $strength = [], array $meals = [], array $sets = []): DayRecap
    {
        return new DayRecap(new \DateTimeImmutable('2026-11-28'), null, $outdoor, $strength, $meals, $sets);
    }

    private function activity(array $data): Activity
    {
        return (new Activity(new User(), uniqid(), new \DateTimeImmutable('2026-11-28 08:00')))->hydrate($data);
    }

    public function testEmptyDayIsDetected(): void
    {
        self::assertTrue($this->recap()->isEmpty());
        self::assertFalse($this->recap()->hasSport());
    }

    public function testLoadAndDurationAreNullWhenTheWatchGaveNoValue(): void
    {
        $recap = $this->recap([$this->activity(['type' => 'Hike'])]);

        self::assertNull($recap->load(), 'Sans charge connue, on ne doit pas afficher 0.');
        self::assertNull($recap->durationHours());
        self::assertFalse($recap->isEmpty());
    }

    public function testLoadAndDurationAddKnownValuesAcrossOutdoorAndStrength(): void
    {
        $recap = $this->recap(
            [$this->activity(['type' => 'TrailRun', 'icu_training_load' => 80, 'moving_time' => 3600])],
            [$this->activity(['type' => 'WeightTraining', 'icu_training_load' => 40, 'moving_time' => 1800])],
        );

        self::assertSame(120.0, $recap->load());
        self::assertSame(1.5, $recap->durationHours());
        self::assertTrue($recap->hasSport());
    }

    public function testMealTotalsAreSummed(): void
    {
        $user = new User();
        $recap = $this->recap(meals: [
            (new Meal($user, 'Porridge', new \DateTimeImmutable('2026-11-28 08:00')))->setMacros(450, 15.0, 70.0, 10.0, null),
            (new Meal($user, 'Poulet riz', new \DateTimeImmutable('2026-11-28 12:00')))->setMacros(640, 48.0, 70.0, 14.0, null),
        ]);

        self::assertSame(1090, $recap->kcal());
        self::assertSame(63.0, $recap->protein());
        self::assertSame(140.0, $recap->carbs());
        self::assertSame(24.0, $recap->fat());
    }
}
