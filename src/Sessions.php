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
 * 0.5.0 - History of the sessions: GLPI keeps only the last session seen by
 * the inventory agent on an asset. Each analysis writes it down for the day
 * of the inventory, so that the person seen most often over 30 days becomes
 * a clue of the proposals. Kept 120 days.
 */
final class Sessions
{
    public const TABLE = 'glpi_plugin_assetmatch_sessions';

    /** Days of history kept, and looked at for the clue. */
    public const KEEP = 120;
    public const WINDOW = 30;

    /**
     * Writes the sessions of the assets (all entities).
     *
     * @param array<string, array<int, array<string, mixed>>> $assets itemtype => rows of Data::assets()
     */
    public static function record(array $assets): void
    {
        global $DB;

        if (!$DB->tableExists(self::TABLE)) {
            return;
        }
        $min = date('Y-m-d', strtotime('-' . self::WINDOW . ' days'));
        foreach ($assets as $type => $rows) {
            foreach ($rows as $id => $a) {
                $account = Data::contactAccount((string) $a['contact']);
                $seen    = (string) ($a['last_inventory_update'] ?? '');
                if ($account === '' || $seen === '') {
                    continue;
                }
                $day = substr($seen, 0, 10);
                if ($day < $min) {
                    continue;
                }
                $DB->updateOrInsert(self::TABLE, [
                    'entities_id' => (int) $a['entities_id'],
                    'users_id'    => (int) $a['detected'],
                ], ['itemtype' => $type, 'items_id' => (int) $id, 'account' => mb_substr(mb_strtolower($account), 0, 190), 'day' => $day]);
            }
        }
        $DB->delete(self::TABLE, ['day' => ['<', date('Y-m-d', strtotime('-' . self::KEEP . ' days'))]]);
    }

    /**
     * Person seen most often on each asset over the last 30 days.
     *
     * @param int[] $ids
     * @return array<int, array{users_id: int, days: int, total: int}>
     */
    public static function frequent(string $itemtype, array $ids): array
    {
        global $DB;

        $out = [];
        if ($ids === [] || !$DB->tableExists(self::TABLE)) {
            return $out;
        }
        $min   = date('Y-m-d', strtotime('-' . self::WINDOW . ' days'));
        $count = [];
        $total = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach ($DB->request([
                'SELECT' => ['items_id', 'users_id', 'day'],
                'FROM'   => self::TABLE,
                'WHERE'  => ['itemtype' => $itemtype, 'items_id' => $chunk, 'day' => ['>=', $min]],
            ]) as $r) {
                $i = (int) $r['items_id'];
                $total[$i][(string) $r['day']] = true;
                if ((int) $r['users_id'] > 0) {
                    $count[$i][(int) $r['users_id']][(string) $r['day']] = true;
                }
            }
        }
        foreach ($count as $i => $users) {
            $best = 0;
            $days = 0;
            foreach ($users as $u => $d) {
                if (\count($d) > $days) {
                    $best = $u;
                    $days = \count($d);
                }
            }
            $out[$i] = ['users_id' => $best, 'days' => $days, 'total' => \count($total[$i] ?? [])];
        }

        return $out;
    }

    public static function purgeItem(string $itemtype, int $id): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            $DB->delete(self::TABLE, $itemtype === 'User' ? ['users_id' => $id] : ['itemtype' => $itemtype, 'items_id' => $id]);
        }
    }
}
