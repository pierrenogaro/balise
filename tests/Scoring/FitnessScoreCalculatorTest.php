<?php

namespace App\Tests\Scoring;

use App\Scoring\FitnessInput;
use App\Scoring\FitnessScore;
use App\Scoring\FitnessScoreCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FitnessScoreCalculatorTest extends TestCase
{
    private FitnessScoreCalculator $calc;

    protected function setUp(): void
    {
        $this->calc = new FitnessScoreCalculator();
    }

    public function testNoDataGivesNoScore(): void
    {
        $r = $this->calc->calculate(new FitnessInput());
        self::assertNull($r->score);
        self::assertNull($r->verdict);
    }

    public function testSleepUsesWatchScoreFirst(): void
    {
        $r = $this->calc->calculate(new FitnessInput(sleepScore: 80, sleepHours: 4));
        self::assertSame(80, $r->score);
    }

    public function testSleepFallsBackToHours(): void
    {
        // 6 h / 8 × 100 = 75
        $r = $this->calc->calculate(new FitnessInput(sleepHours: 6));
        self::assertSame(75, $r->score);
    }

    public function testSleepHoursAreCappedAt100(): void
    {
        $r = $this->calc->calculate(new FitnessInput(sleepHours: 10));
        self::assertSame(100, $r->score);
    }

    public function testHrvAtAverageGives50(): void
    {
        $r = $this->calc->calculate(new FitnessInput(hrvToday: 60, hrvAvg28: 60));
        self::assertSame(50, $r->score);
    }

    public function testHrvTenPercentAboveGives75(): void
    {
        // 50 + (1.1 - 1) × 250 = 75
        $r = $this->calc->calculate(new FitnessInput(hrvToday: 66, hrvAvg28: 60));
        self::assertSame(75, $r->score);
    }

    public function testHrvIsClamped(): void
    {
        self::assertSame(0, $this->calc->calculate(new FitnessInput(hrvToday: 10, hrvAvg28: 60))->score);
        self::assertSame(100, $this->calc->calculate(new FitnessInput(hrvToday: 120, hrvAvg28: 60))->score);
    }

    public function testRestingHr(): void
    {
        // moyenne 50, aujourd'hui 48 → 60 + 2 × 8 = 76
        $r = $this->calc->calculate(new FitnessInput(restingHrToday: 48, restingHrAvg28: 50));
        self::assertSame(76, $r->score);
    }

    /** La charge seule ne dit rien de la récupération : pas de score (revue de code #2). */
    public function testLoadAloneGivesNoScore(): void
    {
        $r = $this->calc->calculate(new FitnessInput(load7: 100, load28: 400));
        self::assertNull($r->score);
        self::assertNull($r->verdict);
    }

    #[DataProvider('loadCases')]
    public function testLoadRatio(float $load7, float $load28, int $expected): void
    {
        // Sommeil 80 (35 %) + charge (20 %) : score = (80 × 0,35 + charge × 0,20) / 0,55
        $r = $this->calc->calculate(new FitnessInput(sleepScore: 80, load7: $load7, load28: $load28));
        self::assertSame($expected, $r->score);
        self::assertArrayHasKey('load', $r->components);
    }

    public static function loadCases(): iterable
    {
        // semaine moyenne = load28 / 4 = 100
        yield 'ratio 0.5 (très léger) → charge 90' => [50, 400, 84];
        yield 'ratio 0.8 → charge 90' => [80, 400, 84];
        yield 'ratio 1.0 → charge 96' => [100, 400, 86];
        yield 'ratio 1.1 → charge 94' => [110, 400, 85];
        yield 'ratio 1.4 → charge 49' => [140, 400, 69];
        yield 'ratio 2.0 → charge 10 (plancher)' => [200, 400, 55];
    }

    public function testLoadIgnoredWhenNoHistory(): void
    {
        self::assertNull($this->calc->calculate(new FitnessInput(load7: 100, load28: 0))->score);
        $r = $this->calc->calculate(new FitnessInput(sleepScore: 80, load7: 100, load28: 0));
        self::assertSame(80, $r->score);
        self::assertArrayNotHasKey('load', $r->components);
    }

    public function testMissingComponentsAreReweighted(): void
    {
        // sommeil 80 (35 %) + FC repos 60 (15 %) → (80×0.35 + 60×0.15) / 0.50 = 74
        $r = $this->calc->calculate(new FitnessInput(sleepScore: 80, restingHrToday: 50, restingHrAvg28: 50));
        self::assertSame(74, $r->score);
        self::assertSame(['sleep', 'restingHr'], array_keys($r->components));
    }

    public function testFullScore(): void
    {
        // sommeil 80, VFC 75, FC 76, charge 96 → 28 + 22.5 + 11.4 + 19.2 = 81.1
        $r = $this->calc->calculate(new FitnessInput(80, null, 66, 60, 48, 50, 100, 400));
        self::assertSame(81, $r->score);
        self::assertSame(FitnessScore::VERDICT_GREEN, $r->verdict);
    }

    #[DataProvider('verdictCases')]
    public function testVerdictBoundaries(int $score, string $verdict): void
    {
        self::assertSame($verdict, FitnessScoreCalculator::verdictFor($score));
    }

    public static function verdictCases(): iterable
    {
        yield [100, FitnessScore::VERDICT_GREEN];
        yield [75, FitnessScore::VERDICT_GREEN];
        yield [74, FitnessScore::VERDICT_MODERATE];
        yield [55, FitnessScore::VERDICT_MODERATE];
        yield [54, FitnessScore::VERDICT_RECOVERY];
        yield [0, FitnessScore::VERDICT_RECOVERY];
    }
}
