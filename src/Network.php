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
 * 0.5.0 - Networks of the locations: an IPv4 network ("10.1.2.0/24", or one
 * address) set for a location in the configuration. The addresses of an
 * asset (network ports of the inventory, address seen by the server for its
 * agent) tell where it is.
 */
final class Network
{
    /** @return array{0: int, 1: int}|null network and mask, as integers */
    public static function parse(string $cidr): ?array
    {
        $cidr = trim($cidr);
        if (preg_match('~^(\d{1,3}(?:\.\d{1,3}){3})(?:/(\d{1,2}))?$~', $cidr, $m) !== 1) {
            return null;
        }
        $ip = ip2long($m[1]);
        $bits = isset($m[2]) && $m[2] !== '' ? (int) $m[2] : 32;
        if ($ip === false || $bits < 8 || $bits > 32) {
            return null;
        }
        $mask = $bits === 32 ? 0xFFFFFFFF : (~((1 << (32 - $bits)) - 1)) & 0xFFFFFFFF;

        return [$ip & $mask, $mask];
    }

    /**
     * Location of an address for the networks of the settings: the most
     * precise network that contains it, 0 when none.
     *
     * @param list<array{cidr: string, location: int}> $networks
     * @return array{location: int, cidr: string}
     */
    public static function locate(string $ip, array $networks): array
    {
        $n = ip2long(trim($ip));
        $best = ['location' => 0, 'cidr' => '', 'size' => PHP_INT_MAX];
        if ($n === false) {
            return ['location' => 0, 'cidr' => ''];
        }
        foreach ($networks as $net) {
            $r = self::range($net);
            if ($r === null || $n < $r[0] || $n > $r[1]) {
                continue;
            }
            // The most precise network (the smallest range) wins; on a tie, the first one.
            if ($r[1] - $r[0] < $best['size']) {
                $best = ['location' => (int) $net['location'], 'cidr' => (string) $net['cidr'], 'size' => $r[1] - $r[0]];
            }
        }

        return ['location' => $best['location'], 'cidr' => $best['cidr']];
    }

    /**
     * 0.5.1 - First and last address of a network: a CIDR of the settings,
     * or a range read from the Addressing plugin ("from" and "to").
     *
     * @param array<string, mixed> $net
     * @return array{0: int, 1: int}|null
     */
    public static function range(array $net): ?array
    {
        if (isset($net['from'], $net['to'])) {
            return $net['to'] >= $net['from'] ? [(int) $net['from'], (int) $net['to']] : null;
        }
        $p = self::parse((string) ($net['cidr'] ?? ''));

        return $p === null ? null : [$p[0], $p[0] | (~$p[1] & 0xFFFFFFFF)];
    }

    /**
     * 0.5.1 - Networks that apply to an entity: those of its settings, then
     * those of the Addressing plugin (when its link is on).
     *
     * @param array<string, mixed> $s settings of the entity
     * @return list<array<string, mixed>>
     */
    public static function forEntity(int $entity, array $s): array
    {
        static $cache = [];
        $key = $entity . ':' . md5((string) json_encode($s['networks'] ?? []));
        if (!isset($cache[$key])) {
            $own = array_values(array_filter((array) ($s['networks'] ?? []), 'is_array'));
            $cache[$key] = array_merge($own, array_values(array_filter(Addressing::forEntity($entity), static fn ($r) => $r['location'] > 0)));
        }

        return $cache[$key];
    }

    /**
     * Location of an asset from its addresses: the one most of its addresses
     * point to.
     *
     * @param list<string> $ips
     * @param list<array{cidr: string, location: int}> $networks
     * @return array{location: int, ip: string, cidr: string}
     */
    public static function assetLocation(array $ips, array $networks): array
    {
        if ($networks === []) {
            return ['location' => 0, 'ip' => '', 'cidr' => ''];
        }
        $votes = [];
        $first = [];
        foreach ($ips as $ip) {
            $l = self::locate($ip, $networks);
            if ($l['location'] > 0) {
                $votes[$l['location']] = ($votes[$l['location']] ?? 0) + 1;
                $first[$l['location']] ??= ['ip' => $ip, 'cidr' => $l['cidr']];
            }
        }
        if ($votes === []) {
            return ['location' => 0, 'ip' => '', 'cidr' => ''];
        }
        arsort($votes);
        $loc = (int) array_key_first($votes);

        return ['location' => $loc, 'ip' => $first[$loc]['ip'], 'cidr' => $first[$loc]['cidr']];
    }
}
