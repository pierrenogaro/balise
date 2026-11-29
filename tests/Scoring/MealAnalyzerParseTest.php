<?php

namespace App\Tests\Scoring;

use App\Coach\AiException;
use App\Coach\MealAnalyzer;
use PHPUnit\Framework\TestCase;

final class MealAnalyzerParseTest extends TestCase
{
    public function testParsesCleanJson(): void
    {
        $m = MealAnalyzer::parse('{"nom":"Pâtes bolognaise","kcal":720,"proteines":32,"glucides":88,"lipides":24,"conseil":"Ajoute des légumes."}');
        self::assertSame('Pâtes bolognaise', $m->name);
        self::assertSame(720, $m->kcal);
        self::assertSame(32.0, $m->protein);
    }

    public function testParsesJsonWrappedInText(): void
    {
        $m = MealAnalyzer::parse("Voici :\n```json\n{\"nom\":\"Salade\",\"kcal\":300,\"proteines\":10,\"glucides\":20,\"lipides\":18}\n```");
        self::assertSame('Salade', $m->name);
        self::assertNull($m->advice);
    }

    public function testRejectsNonJson(): void
    {
        $this->expectException(AiException::class);
        MealAnalyzer::parse('Je ne sais pas.');
    }

    public function testRejectsMissingField(): void
    {
        $this->expectException(AiException::class);
        MealAnalyzer::parse('{"nom":"X","kcal":100,"proteines":1,"glucides":1}');
    }

    public function testRejectsAbsurdValues(): void
    {
        $this->expectException(AiException::class);
        MealAnalyzer::parse('{"nom":"X","kcal":90000,"proteines":1,"glucides":1,"lipides":1}');
    }

    public function testRejectsNegativeValues(): void
    {
        $this->expectException(AiException::class);
        MealAnalyzer::parse('{"nom":"X","kcal":-5,"proteines":1,"glucides":1,"lipides":1}');
    }

    public function testNoFoodDetected(): void
    {
        $this->expectException(AiException::class);
        MealAnalyzer::parse('{"erreur":"aucun aliment détecté"}');
    }
}
