<?php

namespace App\Chart;

/**
 * Calcule la géométrie de graphiques SVG (le dessin est fait dans Twig).
 * Pourquoi du SVG « maison » ? Pas de JavaScript, ça suit le thème clair/sombre
 * via les variables CSS, et c'est accessible (titres + résumé texte).
 *
 * Toutes les valeurs d'entrée peuvent être null (= donnée absente) : on ne dessine rien, jamais un zéro.
 */
final class ChartBuilder
{
    public const W = 360;
    public const H = 170;
    private const PAD_L = 40;
    private const PAD_R = 8;
    private const PAD_T = 14;
    private const PAD_B = 28;

    /**
     * Histogramme avec une ligne cible (ex. sommeil, cible 8 h).
     *
     * @param list<?float>  $values
     * @param list<string>  $labels   un libellé par valeur (affiché sous la barre, parcimonieusement)
     * @param float         $target   valeur de la ligne cible
     * @param float|null    $lowBelow en dessous : barre « alerte »
     *
     * @return array{w:int,h:int,bars:list<array<string,mixed>>,targetY:float,ticks:list<array{y:float,label:string}>,xLabels:list<array{x:float,label:string}>,left:int,right:float}
     */
    public function bars(array $values, array $labels, float $target, ?float $lowBelow = null, string $unit = ' h', int $w = 360, int $h = 170): array
    {
        $labelCount = $w >= 600 ? 8 : 4;
        $n = max(1, count($values));
        $max = max($target * 1.2, ...array_map(static fn ($v) => $v ?? 0, $values));
        $plotW = $w - self::PAD_L - self::PAD_R;
        $plotH = $h - self::PAD_T - self::PAD_B;
        $slot = $plotW / $n;
        $barW = max(2.0, $slot * 0.68);

        $bars = [];
        $xLabels = [];
        foreach ($values as $i => $v) {
            $x = self::PAD_L + $i * $slot + ($slot - $barW) / 2;
            if ($v !== null) {
                $barH = max(1.0, $v / $max * $plotH);
                $bars[] = [
                    'x' => round($x, 1), 'y' => round(self::PAD_T + $plotH - $barH, 1), 'w' => round($barW, 1), 'h' => round($barH, 1),
                    'low' => $lowBelow !== null && $v < $lowBelow,
                    'title' => ($labels[$i] ?? '').' : '.number_format($v, 1, ',', ' ').$unit,
                ];
            }
            // On saute un libellé s'il serait collé au dernier (sinon « 28/1129/11 »).
            $step = max(1, (int) round($n / $labelCount));
            if (($i % $step === 0 && ($n - 1 - $i) >= $step / 2) || $i === $n - 1) {
                $xLabels[] = ['x' => round($x + $barW / 2, 1), 'label' => $labels[$i] ?? '', 'anchor' => $i === $n - 1 ? 'end' : 'middle'];
            }
        }

        $y = static fn (float $v) => round(self::PAD_T + $plotH - $v / $max * $plotH, 1);

        return [
            'w' => $w, 'h' => $h, 'bars' => $bars,
            'targetY' => $y($target),
            'ticks' => [['y' => $y($target), 'label' => rtrim(rtrim(number_format($target, 1, ',', ''), '0'), ',').$unit], ['y' => $y(0), 'label' => '0']],
            'xLabels' => $xLabels, 'left' => self::PAD_L, 'right' => $w - self::PAD_R,
            'baseY' => $y(0),
        ];
    }

    /**
     * Courbe (avec trous si valeurs absentes) et ligne de moyenne.
     *
     * @param list<?float> $values
     * @param list<string> $labels
     *
     * @return array{w:int,h:int,paths:list<string>,points:list<array<string,mixed>>,avgY:?float,ticks:list<array{y:float,label:string}>,xLabels:list<array{x:float,label:string}>,left:int,right:float,hasData:bool}
     */
    public function line(array $values, array $labels, ?float $avg, string $unit = '', int $w = 360, int $h = 170): array
    {
        $labelCount = $w >= 600 ? 8 : 4;
        $present = array_filter($values, static fn ($v) => $v !== null);
        $n = max(2, count($values));
        $plotW = $w - self::PAD_L - self::PAD_R;
        $plotH = $h - self::PAD_T - self::PAD_B;

        if ($present === []) {
            return ['w' => $w, 'h' => $h, 'paths' => [], 'points' => [], 'avgY' => null, 'ticks' => [], 'xLabels' => [], 'left' => self::PAD_L, 'right' => $w - self::PAD_R, 'hasData' => false];
        }

        $all = $avg !== null ? [...$present, $avg] : $present;
        $min = min($all);
        $max = max($all);
        $margin = max(1.0, ($max - $min) * 0.15);
        $min -= $margin;
        $max += $margin;

        $x = static fn (int $i) => round(self::PAD_L + $i / ($n - 1) * $plotW, 1);
        $y = static fn (float $v) => round(self::PAD_T + $plotH - ($v - $min) / ($max - $min) * $plotH, 1);

        $paths = [];
        $current = '';
        $points = [];
        foreach ($values as $i => $v) {
            if ($v === null) {
                if ($current !== '') {
                    $paths[] = $current;
                    $current = '';
                }
                continue;
            }
            $current .= ($current === '' ? 'M' : 'L').$x($i).' '.$y($v).' ';
            $points[] = ['x' => $x($i), 'y' => $y($v), 'title' => ($labels[$i] ?? '').' : '.number_format($v, 0, ',', ' ').$unit];
        }
        if ($current !== '') {
            $paths[] = $current;
        }

        $xLabels = [];
        foreach ($values as $i => $_) {
            // On saute un libellé s'il serait collé au dernier (sinon « 28/1129/11 »).
            $step = max(1, (int) round($n / $labelCount));
            if (($i % $step === 0 && ($n - 1 - $i) >= $step / 2) || $i === $n - 1) {
                $xLabels[] = ['x' => $x($i), 'label' => $labels[$i] ?? '', 'anchor' => $i === count($values) - 1 ? 'end' : 'middle'];
            }
        }

        return [
            'w' => $w, 'h' => $h, 'paths' => $paths, 'points' => $points,
            'avgY' => $avg !== null ? $y($avg) : null,
            'ticks' => [
                ['y' => $y(max($present)), 'label' => number_format(max($present), 0, ',', '')],
                ['y' => $y(min($present)), 'label' => number_format(min($present), 0, ',', '')],
            ],
            'xLabels' => $xLabels, 'left' => self::PAD_L, 'right' => $w - self::PAD_R,
            'baseY' => self::PAD_T + $plotH, 'hasData' => true,
        ];
    }

    /**
     * Histogramme empilé (ex. heures par semaine et par type de sport).
     *
     * @param list<array{label:string, parts: array<string,float>}> $columns
     * @param list<string>                                            $order  ordre d'empilement (bas → haut)
     *
     * @return array{w:int,h:int,columns:list<array<string,mixed>>,ticks:list<array{y:float,label:string}>,left:int,right:float,baseY:float}
     */
    public function stacked(array $columns, array $order, string $unit = ' h', int $w = 360, int $h = 170): array
    {
        $totals = array_map(static fn ($c) => array_sum($c['parts']), $columns);
        $max = max(1.0, ...$totals) * 1.1;
        $n = max(1, count($columns));
        $plotW = $w - self::PAD_L - self::PAD_R;
        $plotH = $h - self::PAD_T - self::PAD_B;
        $slot = $plotW / $n;
        $barW = $slot * 0.62;

        $out = [];
        foreach ($columns as $i => $col) {
            $x = self::PAD_L + $i * $slot + ($slot - $barW) / 2;
            $yCursor = self::PAD_T + $plotH;
            $segments = [];
            foreach ($order as $cat) {
                $v = $col['parts'][$cat] ?? 0.0;
                if ($v <= 0) {
                    continue;
                }
                $segH = $v / $max * $plotH;
                $yCursor -= $segH;
                $segments[] = ['cat' => $cat, 'y' => round($yCursor, 1), 'h' => round($segH, 1), 'title' => $col['label'].' : '.$cat.' : '.number_format($v, 1, ',', ' ').$unit];
            }
            $out[] = ['x' => round($x, 1), 'w' => round($barW, 1), 'label' => $col['label'], 'labelX' => round($x + $barW / 2, 1), 'segments' => $segments, 'total' => round($totals[$i], 1)];
        }
        $yAt = static fn (float $v) => round(self::PAD_T + $plotH - $v / $max * $plotH, 1);
        $mid = round($max / 1.1 / 2, 1);

        return [
            'w' => $w, 'h' => $h, 'columns' => $out,
            'ticks' => [['y' => $yAt($mid), 'label' => rtrim(rtrim(number_format($mid, 1, ',', ''), '0'), ',').$unit], ['y' => $yAt(0), 'label' => '0']],
            'left' => self::PAD_L, 'right' => $w - self::PAD_R, 'baseY' => $yAt(0),
        ];
    }

    /**
     * Fabrique 3 versions d'un même graphique : « s » (mobile, 340 px), « m » (tablette, 680 px) et « l » (grand écran, largeur de
     * la carte). Le SVG s'affiche ainsi presque à l'échelle 1:1 partout : texte lisible, traits fins, hauteur raisonnable.
     *
     * @param callable(int, int): array<string, mixed> $make reçoit (largeur, hauteur) et renvoie la géométrie
     *
     * @return array{s: array<string, mixed>, m: array<string, mixed>, l: array<string, mixed>}
     */
    public function sized(callable $make, int $largeWidth = 1100, int $largeHeight = 260): array
    {
        return ['s' => $make(340, 210), 'm' => $make(680, 250), 'l' => $make($largeWidth, $largeHeight)];
    }
}
