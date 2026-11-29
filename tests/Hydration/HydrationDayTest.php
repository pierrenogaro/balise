<?php

namespace App\Tests\Hydration;

use App\Hydration\HydrationDay;
use PHPUnit\Framework\TestCase;

final class HydrationDayTest extends TestCase
{
    private function day(int $total, int $goal = 2000): HydrationDay
    {
        return new HydrationDay(new \DateTimeImmutable('2026-11-29'), $total, $goal, false);
    }

    public function testPercentAndRemaining(): void
    {
        $day = $this->day(500);

        self::assertSame(25, $day->percent());
        self::assertSame(1500, $day->remainingMl());
        self::assertFalse($day->isReached());
    }

    public function testPercentIsCappedAt100AndGoalIsReached(): void
    {
        $day = $this->day(3000);

        self::assertSame(100, $day->percent(), 'La barre de progression ne dépasse jamais 100 %.');
        self::assertSame(0, $day->remainingMl());
        self::assertTrue($day->isReached());
    }

    public function testNothingDrunkIsZeroPercent(): void
    {
        self::assertSame(0, $this->day(0)->percent());
    }
}
