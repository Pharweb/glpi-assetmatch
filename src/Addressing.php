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
 * 0.5.1 - Address ranges of the Addressing plugin (Tools > IP Addressing),
 * read and never written. Each range gives the location of the addresses
 * it holds: the location of the range in Addressing, or else the location
 * of GLPI that has the name of the range. A range applies to its entity and
 * to its sub-entities.
 */
final class Addressing
{
    public const TABLE = 'glpi_plugin_addressing_addressings';

    /** @var list<array<string, mixed>>|null */
    private static ?array $all = null;

    /**
     * Every range of the plugin, with its location (0 when none is found).
     *
     * @return list<array{id: int, entities_id: int, name: string, cidr: string, from: int, to: int, location: int, by: string}>
     */
    public static function all(): array
    {
        global $DB;

        if (self::$all !== null) {
            return self::$all;
        }
        self::$all = [];
        if (!Integrations::on('addressing')) {
            return self::$all;
        }
        $hasLoc = $DB->fieldExists(self::TABLE, 'locations_id');
        $data   = new Data();
        $locs   = $data->allLocations();
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['is_deleted' => 0], 'ORDER' => 'name']) as $r) {
            $from = ip2long(trim((string) $r['begin_ip']));
            $to   = ip2long(trim((string) $r['end_ip']));
            if ($from === false || $to === false || $to < $from) {
                continue;
            }
            $entity = (int) $r['entities_id'];
            $loc    = $hasLoc ? (int) $r['locations_id'] : 0;
            $by     = $loc > 0 ? 'addressing' : '';
            if ($loc <= 0 || !isset($locs[$loc])) {
                $loc = self::locationByName((string) $r['name'], $entity, $locs);
                $by  = $loc > 0 ? 'name' : '';
            }
            self::$all[] = [
                'id'          => (int) $r['id'],
                'entities_id' => $entity,
                'name'        => (string) $r['name'],
                'cidr'        => trim((string) $r['begin_ip']) . ' – ' . trim((string) $r['end_ip']),
                'from'        => $from,
                'to'          => $to,
                'location'    => $loc,
                'by'          => $by,
            ];
        }

        return self::$all;
    }

    /**
     * Ranges that apply to an entity (its own and those of its parents).
     *
     * @return list<array<string, mixed>>
     */
    public static function forEntity(int $entity): array
    {
        $all = self::all();
        if ($all === []) {
            return [];
        }
        $chain = array_map('intval', array_merge([$entity], array_values(getAncestorsOf('glpi_entities', $entity))));

        return array_values(array_filter($all, static fn ($r) => \in_array((int) $r['entities_id'], $chain, true)));
    }

    /**
     * Location of GLPI named like the range, seen from its entity (its own
     * locations, and the recursive ones of its parents). 0 when none, or
     * when several have this name.
     *
     * @param array<int, array{name: string, entities_id: int, is_recursive: bool}> $locs
     */
    public static function locationByName(string $name, int $entity, array $locs): int
    {
        $key = Data::locationKey($name);
        if ($key === '') {
            return 0;
        }
        $parents = array_map('intval', array_values(getAncestorsOf('glpi_entities', $entity)));
        $full    = [];
        $short   = [];
        foreach ($locs as $id => $l) {
            $seen = $l['entities_id'] === $entity || ($l['is_recursive'] && \in_array($l['entities_id'], $parents, true));
            if (!$seen) {
                continue;
            }
            if (Data::locationKey($l['name']) === $key) {
                $full[] = $id;
            } else {
                $pos = strrpos($l['name'], ' > ');
                if ($pos !== false && Data::locationKey(substr($l['name'], $pos + 3)) === $key) {
                    $short[] = $id;
                }
            }
        }
        if (\count($full) === 1) {
            return $full[0];
        }

        return $full === [] && \count($short) === 1 ? $short[0] : 0;
    }

    public static function clearCache(): void
    {
        self::$all = null;
    }
}
