<?php

namespace App\Tests\Scoring;

use App\Enum\Goal;
use App\Scoring\NutritionTargetCalculator;
use App\Scoring\OneRepMax;
use PHPUnit\Framework\TestCase;

final class NutritionTargetCalculatorTest extends TestCase
{
    public function testNoWeightGivesNoTargets(): void
    {
        self::assertNull((new NutritionTargetCalculator())->calculate(null, Goal::Maintain));
    }

    public function testMaintainWithoutActivity(): void
    {
        // 70 × 24 × 1.35 = 2268
        $t = (new NutritionTargetCalculator())->calculate(70, Goal::Maintain);
        self::assertSame(2268, $t->kcal);
        self::assertSame(126, $t->proteinMin); // 70 × 1.8
        self::assertSame(140, $t->proteinMax); // 70 × 2.0
    }

    public function testActivityIsAdded(): void
    {
        $t = (new NutritionTargetCalculator())->calculate(70, Goal::Maintain, 600);
        self::assertSame(2868, $t->kcal);
        self::assertSame(600, $t->activityKcal);
    }

    public function testGoalAdjustment(): void
    {
        $calc = new NutritionTargetCalculator();
        self::assertSame((int) round(2268 * 0.85), $calc->calculate(70, Goal::Lose)->kcal);
        self::assertSame((int) round(2268 * 1.10), $calc->calculate(70, Goal::Gain)->kcal);
    }

    public function testMacrosRoughlyAddUp(): void
    {
        $t = (new NutritionTargetCalculator())->calculate(70, Goal::Maintain);
        $fromMacros = (($t->proteinMin + $t->proteinMax) / 2) * 4 + $t->carbs * 4 + $t->fat * 9;
        self::assertEqualsWithDelta($t->kcal, $fromMacros, 15);
    }

    public function testCalorieFloor(): void
    {
        // 35 kg + objectif « perte » donnerait ~810 kcal : on remonte au plancher de sécurité.
        $t = (new NutritionTargetCalculator())->calculate(35, Goal::Lose);
        self::assertSame(1200, $t->kcal);
    }

    public function testEpley(): void
    {
        self::assertSame(100.0, OneRepMax::epley(100, 1));
        self::assertEqualsWithDelta(116.67, OneRepMax::epley(100, 5), 0.01);
        self::assertEqualsWithDelta(133.33, OneRepMax::epley(100, 10), 0.01);
    }
}
