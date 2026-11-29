<?php

namespace App\Tests\Chart;

use App\Chart\ChartBuilder;
use PHPUnit\Framework\TestCase;

final class ChartBuilderTest extends TestCase
{
    /**
     * Bug corrigé : sur 30 jours, les libellés « 28/11 » et « 29/11 » se chevauchaient à droite du graphique.
     * Analogie : on n'écrit pas deux étiquettes l'une sur l'autre sur une règle graduée.
     */
    public function testLastLabelsOfALineChartDoNotOverlap(): void
    {
        $values = array_map(static fn (int $i): float => 1000.0 + $i, range(0, 29));
        $labels = array_map(static fn (int $i): string => sprintf('%02d/11', $i + 1), range(0, 29));

        $chart = (new ChartBuilder())->line($values, $labels, null, ' kcal', 1100, 260);

        $xs = array_column($chart['xLabels'], 'x');
        self::assertNotEmpty($xs);
        self::assertSame('30/11', end($chart['xLabels'])['label'], 'Le dernier jour doit toujours être étiqueté.');
        for ($i = 1, $count = count($xs); $i < $count; ++$i) {
            self::assertGreaterThan(60, $xs[$i] - $xs[$i - 1], 'Deux libellés consécutifs ne doivent pas se toucher.');
        }
    }

    public function testLastLabelsOfABarChartDoNotOverlap(): void
    {
        $values = array_fill(0, 30, 7.5);
        $labels = array_map(static fn (int $i): string => sprintf('%02d/11', $i + 1), range(0, 29));

        $chart = (new ChartBuilder())->bars($values, $labels, 8.0, 6.5, ' h', 1100, 260);

        $xs = array_column($chart['xLabels'], 'x');
        for ($i = 1, $count = count($xs); $i < $count; ++$i) {
            self::assertGreaterThan(60, $xs[$i] - $xs[$i - 1]);
        }
    }
}
