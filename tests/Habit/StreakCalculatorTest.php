<?php

namespace App\Tests\Habit;

use App\Habit\StreakCalculator;
use PHPUnit\Framework\TestCase;

/** La série d'une habitude : jours d'affilée, sans la casser tant que la journée n'est pas finie. */
final class StreakCalculatorTest extends TestCase
{
    private const TODAY = '2026-11-29';

    private function streak(array $doneDays): int
    {
        return (new StreakCalculator())->currentStreak($doneDays, new \DateTimeImmutable(self::TODAY));
    }

    public function testNoDayDoneMeansNoStreak(): void
    {
        self::assertSame(0, $this->streak([]));
    }

    public function testConsecutiveDaysIncludingTodayAreCounted(): void
    {
        self::assertSame(3, $this->streak(['2026-11-29', '2026-11-28', '2026-11-27']));
    }

    public function testTodayNotYetDoneDoesNotBreakTheStreak(): void
    {
        // Il est encore possible de la faire aujourd'hui : la série part d'hier.
        self::assertSame(2, $this->streak(['2026-11-28', '2026-11-27']));
    }

    public function testMissingYesterdayAndTodayBreaksTheStreak(): void
    {
        self::assertSame(0, $this->streak(['2026-11-27', '2026-11-26']));
    }

    public function testAGapStopsTheCountAtTheGap(): void
    {
        self::assertSame(2, $this->streak(['2026-11-29', '2026-11-28', '2026-11-26', '2026-11-25']));
    }

    public function testOnlyTodayIsAStreakOfOne(): void
    {
        self::assertSame(1, $this->streak(['2026-11-29']));
    }
}
