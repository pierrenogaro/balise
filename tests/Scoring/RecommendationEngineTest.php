<?php

namespace App\Tests\Scoring;

use App\Scoring\FitnessScore;
use App\Scoring\RecommendationEngine;
use PHPUnit\Framework\TestCase;

final class RecommendationEngineTest extends TestCase
{
    private RecommendationEngine $engine;

    protected function setUp(): void
    {
        $this->engine = new RecommendationEngine();
    }

    public function testRecoveryDayAlwaysRecovers(): void
    {
        self::assertSame('recovery', $this->engine->recommend(FitnessScore::VERDICT_RECOVERY, 30, 30)->kind);
    }

    public function testGreenLightWithOldLongOutingSuggestsLong(): void
    {
        self::assertSame('long', $this->engine->recommend(FitnessScore::VERDICT_GREEN, 8, 1)->kind);
    }

    public function testNeverDoneLongCountsAsOverdue(): void
    {
        self::assertSame('long', $this->engine->recommend(FitnessScore::VERDICT_GREEN, null, 1)->kind);
    }

    public function testGreenLightWithRecentLongButOldStrengthSuggestsStrength(): void
    {
        self::assertSame('strength', $this->engine->recommend(FitnessScore::VERDICT_GREEN, 2, 4)->kind);
    }

    public function testGreenLightEverythingRecentSuggestsQuality(): void
    {
        self::assertSame('quality', $this->engine->recommend(FitnessScore::VERDICT_GREEN, 2, 1)->kind);
    }

    public function testModerateSuggestsEasyOrLightStrength(): void
    {
        self::assertSame('easy', $this->engine->recommend(FitnessScore::VERDICT_MODERATE, 10, 1)->kind);
        self::assertSame('strength', $this->engine->recommend(FitnessScore::VERDICT_MODERATE, 10, 5)->kind);
    }

    public function testUnknownVerdict(): void
    {
        self::assertSame('unknown', $this->engine->recommend(null, null, null)->kind);
    }
}
