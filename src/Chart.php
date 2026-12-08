<?php

/**
 * -------------------------------------------------------------------------
 * AssetMatch plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of AssetMatch.
 *
 * AssetMatch is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * AssetMatch is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with AssetMatch. If not, see <https://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2026 AssetMatch contributors
 * @license   GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Assetmatch;

/**
 * Geometry of a line chart drawn in SVG by the templates (no library, no
 * outside service).
 */
final class Chart
{
    public const W = 640;
    public const H = 200;
    private const PAD_L = 44;
    private const PAD_R = 12;
    private const PAD_T = 12;
    private const PAD_B = 28;

    /**
     * @param array<string, int|float> $points date (Y-m-d) => value, in order
     * @return array<string, mixed>
     */
    public static function line(array $points, string $unit = '', ?float $max = null): array
    {
        $n = \count($points);
        if ($n === 0) {
            return ['empty' => true, 'w' => self::W, 'h' => self::H];
        }
        $values = array_map('floatval', array_values($points));
        $dates  = array_keys($points);
        $top    = $max ?? self::niceMax(max($values));
        $top    = $top > 0 ? $top : 1;
        $iw     = self::W - self::PAD_L - self::PAD_R;
        $ih     = self::H - self::PAD_T - self::PAD_B;
        $x      = static fn (int $i): float => self::PAD_L + ($n === 1 ? $iw / 2 : $iw * $i / ($n - 1));
        $y      = static fn (float $v): float => self::PAD_T + $ih * (1 - min($v, $top) / $top);

        $path = '';
        $dots = [];
        foreach ($values as $i => $v) {
            $px    = round($x($i), 1);
            $py    = round($y($v), 1);
            $path .= ($i === 0 ? 'M' : 'L') . $px . ' ' . $py . ' ';
            $dots[] = ['x' => $px, 'y' => $py, 'v' => self::fmt($v) . $unit, 'd' => \Html::convDate((string) $dates[$i])];
        }
        $base = self::PAD_T + $ih;
        $area = $path . 'L' . round($x($n - 1), 1) . ' ' . $base . ' L' . round($x(0), 1) . ' ' . $base . ' Z';

        $yticks = [];
        for ($k = 0; $k <= 4; $k++) {
            $v        = $top * $k / 4;
            $yticks[] = ['y' => round($y($v), 1), 'label' => self::fmt($v) . $unit];
        }
        $xticks = [];
        $step   = max(1, (int) ceil($n / 6));
        for ($i = 0; $i < $n; $i += $step) {
            $xticks[] = ['x' => round($x($i), 1), 'label' => \Html::convDate((string) $dates[$i])];
        }

        return [
            'empty'  => false,
            'w'      => self::W,
            'h'      => self::H,
            'left'   => self::PAD_L,
            'right'  => self::W - self::PAD_R,
            'base'   => $base,
            'path'   => trim($path),
            'area'   => $area,
            'dots'   => $n <= 62 ? $dots : [end($dots)],
            'last'   => end($dots),
            'yticks' => $yticks,
            'xticks' => $xticks,
        ];
    }

    private static function niceMax(float $v): float
    {
        if ($v <= 4) {
            return 4;
        }
        $p = 10 ** floor(log10($v));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($v <= $m * $p) {
                return $m * $p;
            }
        }

        return 10 * $p;
    }

    private static function fmt(float $v): string
    {
        return abs($v - round($v)) < 0.05 ? (string) (int) round($v) : \Html::formatNumber($v, false, 1);
    }
}
