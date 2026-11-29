<?php

namespace App\Tests\Nutrition;

use App\Nutrition\EnergyDay;
use PHPUnit\Framework\TestCase;

/** Le bilan d'énergie d'une journée : on ne doit jamais afficher un « écart » trompeur ni transformer l'inconnu en 0. */
final class EnergyDayTest extends TestCase
{
    private function day(int $meals = 2, int $eaten = 1800, ?float $burned = 500.0, ?int $base = 2268): EnergyDay
    {
        return new EnergyDay(new \DateTimeImmutable('2026-11-28'), $meals, $eaten, 80.0, 200.0, 60.0, $burned, $base, $base === null ? null : 2700);
    }

    public function testExpenditureAddsBaseAndSessionCalories(): void
    {
        self::assertSame(2768, $this->day()->expenditureKcal());
    }

    public function testBalanceIsEatenMinusExpenditure(): void
    {
        self::assertSame(-968, $this->day()->balanceKcal());
        self::assertSame(332, $this->day(eaten: 3100)->balanceKcal());
    }

    public function testNoSessionCaloriesMeansBaseOnlyNotAGuessedZeroBurn(): void
    {
        $day = $this->day(burned: null);

        self::assertNull($day->burnedKcal, 'Les calories des séances restent « inconnues », pas 0.');
        self::assertSame(2268, $day->expenditureKcal());
    }

    public function testUnknownWeightMeansNoExpenditureAndNoBalance(): void
    {
        $day = $this->day(base: null);

        self::assertNull($day->expenditureKcal());
        self::assertNull($day->balanceKcal());
    }

    public function testADayWithoutMealsHasNoBalance(): void
    {
        self::assertNull($this->day(meals: 0, eaten: 0)->balanceKcal(), 'Un jour non renseigné n\'est pas un déficit de 2 700 kcal.');
    }
}
