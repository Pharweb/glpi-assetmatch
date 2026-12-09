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
 * 0.6.0 - Life cycle of the computers: Windows version out of support, and
 * computers to renew (age, memory).
 *
 * End of support given by Microsoft (microsoft.com/windows/end-of-support):
 * Windows 7 on 2020-01-14, Windows 8.1 on 2023-01-10, Windows 10 on
 * 2025-10-14 (security updates continue for the computers enrolled in the
 * Extended Security Updates program, ESU). Windows XP, Vista and 8 ended
 * before Windows 7. Windows Server, macOS and Linux are not judged here.
 */
final class Lifecycle
{
    public const WINDOWS_10_END = '2025-10-14';

    /** Versions with no support left, whatever the date. */
    private const ENDED = ['xp', 'vista', '7', '8', '8.1'];

    /**
     * Windows version of a computer, from the name of its system, else its
     * version, else its kernel (10.0.22000 and later: Windows 11).
     * '' when unknown or not a Windows client.
     */
    public static function windows(string $name, string $version, string $kernel): string
    {
        $n = mb_strtolower(trim($name));
        if ($n === '' || !str_contains($n, 'windows') || str_contains($n, 'server')) {
            return '';
        }
        if (preg_match('/windows\s*(xp|vista|8\.1|11|10|8|7)\b/', $n, $m) === 1) {
            return $m[1];
        }
        $v = mb_strtolower(trim($version));
        if (preg_match('/^(xp|vista|8\.1|11|10|8|7)$/', $v, $m) === 1) {
            return $m[1];
        }
        if (preg_match('/^(\d+)\.(\d+)(?:\.(\d+))?/', trim($kernel), $m) === 1) {
            $k     = $m[1] . '.' . $m[2];
            $build = (int) ($m[3] ?? 0);

            return match ($k) {
                '10.0'        => $build >= 22000 ? '11' : ($build > 0 ? '10' : ''),
                '6.3'         => '8.1',
                '6.2'         => '8',
                '6.1'         => '7',
                '6.0'         => 'vista',
                '5.1', '5.2'  => 'xp',
                default       => '',
            };
        }

        return '';
    }

    public static function label(string $gen): string
    {
        return 'Windows ' . match ($gen) {
            'xp'    => 'XP',
            'vista' => 'Vista',
            default => $gen,
        };
    }

    /**
     * The version gets no security update any more.
     *
     * @param array<string, mixed> $s settings of the entity
     */
    public static function unsupported(string $gen, array $s, ?string $today = null): bool
    {
        $today ??= date('Y-m-d');
        if (\in_array($gen, self::ENDED, true)) {
            return true;
        }
        if ($gen === '10' && $today > self::WINDOWS_10_END) {
            $esu = (string) ($s['esu_until'] ?? '');

            return $esu === '' || $today > $esu;
        }

        return false;
    }

    /**
     * Reasons to renew a computer: age and memory against the thresholds.
     *
     * @param array<string, mixed> $s settings of the entity
     * @return list<string> 'cpu', 'age', 'memory'
     */
    public static function renewReasons(int $age, int $ramMb, array $s, string $win11 = ''): array
    {
        $out   = [];
        // 0.7.0: a processor that Windows 11 does not accept cannot get a supported Windows.
        if (!empty($s['renew_win11']) && $win11 === 'no') {
            $out[] = 'cpu';
        }
        $years = (int) ($s['renew_years'] ?? 0);
        $gb    = (int) ($s['renew_ram_gb'] ?? 0);
        if ($years > 0 && $age >= $years) {
            $out[] = 'age';
        }
        // A memory of 8 GiB is often read a little under 8192 MB: 5 % of margin.
        if ($gb > 0 && $ramMb > 0 && $ramMb < $gb * 1024 * 0.95) {
            $out[] = 'memory';
        }

        return $out;
    }

    /**
     * 0.7.0 - The processor is on the lists of Microsoft for Windows 11
     * (learn.microsoft.com, "Windows 11 supported Intel / AMD processors"):
     * 'yes', 'no', or '' when the name does not tell. Only the processor is
     * read: the TPM 2.0 and the secure boot are not in the inventory.
     *
     * Intel: Core of the 8th generation and later, Core Ultra; Pentium Gold
     * and Silver, Celeron N4000/J4005 and later. AMD: Ryzen 2000 desktop
     * (Zen+) and later, apart from the Ryzen 2000 with graphics (G, U, H:
     * Zen), Ryzen 1000 and older families (FX, A, Athlon) not listed.
     */
    public static function win11Cpu(string $cpu): string
    {
        $c = mb_strtolower(preg_replace('/\((r|tm)\)|\bcpu\b|@.*$/i', ' ', $cpu) ?? '');
        $c = trim(preg_replace('/\s+/', ' ', $c) ?? '');
        if ($c === '') {
            return '';
        }
        // AMD first: "Quad-Core" in the name of an AMD processor is not an Intel Core.
        $amd = str_contains($c, 'amd') || str_contains($c, 'ryzen') || str_contains($c, 'athlon');
        if (!$amd && (str_contains($c, 'intel') || preg_match('/\b(pentium|celeron|xeon|atom)\b|\bcore\s*(i[3579]|2|m|ultra)/', $c) === 1)) {
            if (str_contains($c, 'core ultra')) {
                return 'yes';
            }
            if (preg_match('/core\s*2|pentium\s*(4|d\b|dual)|\batom\b|celeron\s*(d|m)\b/', $c) === 1) {
                return 'no';
            }
            if (preg_match('/(\d+)(?:st|nd|rd|th) gen/', $c, $m) === 1) {
                return (int) $m[1] >= 8 ? 'yes' : 'no';
            }
            if (preg_match('/core\s*i[3579]-(\d{4,5})([a-z]*)/', $c, $m) === 1) {
                $d   = $m[1];
                $gen = \strlen($d) === 5 || ($d[0] === '1' && str_starts_with($m[2], 'g')) ? (int) substr($d, 0, 2) : (int) $d[0];

                return $gen >= 8 ? 'yes' : 'no';
            }
            if (preg_match('/core\s*m\d?-(\d)y/', $c, $m) === 1) {
                return (int) $m[1] >= 8 ? 'yes' : 'no';
            }
            if (preg_match('/pentium\s*(gold|silver)|celeron\s*([nj]4\d{2}[05]|[nj][56]\d{3}|n4[1-5]\d\d)|pentium\s*g[56]\d{3}|celeron\s*g[4-6]9\d\d/', $c) === 1) {
                return 'yes';
            }
            if (preg_match('/pentium\s*(g[1-4]\d{2,3}|g\d{3}\b|[jn][23]\d{3}|j4205|n4200|e\d{4})|celeron\s*([jn][123]\d{3}|g1\d{3}|n2\d{3})/', $c) === 1) {
                return 'no';
            }

            return '';
        }
        if ($amd) {
            if (str_contains($c, 'ryzen')) {
                if (str_contains($c, 'ryzen ai')) {
                    return 'yes';
                }
                if (preg_match('/ryzen\s*\d\s*(?:pro\s*)?(\d{3,4})([a-z]*)/', $c, $m) === 1) {
                    $model = $m[1];
                    if (\strlen($model) === 3) {
                        return 'yes';
                    }
                    $series = (int) $model[0];
                    if ($series >= 3) {
                        return 'yes';
                    }
                    if ($series === 2) {
                        return preg_match('/^(g|ge|u|h|hs)$/', $m[2]) === 1 ? 'no' : 'yes';
                    }

                    return 'no';
                }

                return '';
            }
            if (preg_match('/athlon\s*(silver|gold)/', $c) === 1) {
                return '';
            }
            if (preg_match('/\bfx\b|fx-|\ba\d{1,2}-|athlon|phenom|sempron|turion|\be-\d/', $c) === 1) {
                return 'no';
            }
        }

        return '';
    }

    /** Whole years between a date (Y-m-d...) and today; -1 when unknown. */
    public static function age(string $date, ?int $now = null): int
    {
        $t = $date !== '' ? strtotime(substr($date, 0, 10)) : false;
        if ($t === false || $t <= 0) {
            return -1;
        }

        return max(0, (int) floor((($now ?? time()) - $t) / (365.25 * DAY_TIMESTAMP)));
    }
}
