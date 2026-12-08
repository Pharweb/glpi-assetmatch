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
 * Figures of the dashboard: tiles, evolution over time, distributions.
 */
final class Dashboard
{
    /** @return array<string, mixed> */
    public static function build(int $days): array
    {
        global $DB;

        $entities = Person::entities();
        $data     = new Data($entities);

        // Live figures.
        $assets = ['Computer' => 0, 'Phone' => 0];
        $byLoc  = [];
        $ages   = [];
        $ids    = [];
        foreach (Settings::ASSET_TYPES as $type) {
            foreach ($data->assets($type) as $id => $a) {
                if (!\in_array($type, Settings::get((int) $a['entities_id'])['itemtypes'], true)) {
                    continue;
                }
                $assets[$type]++;
                $ids[$type][] = (int) $id;
                $loc = (int) $a['locations_id'];
                $byLoc[$loc] = ($byLoc[$loc] ?? 0) + 1;
            }
        }
        $total = array_sum($assets);

        // Age: year of purchase, else of the form.
        $warranty = 0;
        $limit    = date('Y-m-d', strtotime('+90 days'));
        $today    = date('Y-m-d');
        foreach ($ids as $type => $list) {
            $info = [];
            foreach (array_chunk($list, 1000) as $chunk) {
                foreach ($DB->request(['SELECT' => ['items_id', 'buy_date', 'use_date', 'warranty_date', 'warranty_duration'], 'FROM' => 'glpi_infocoms', 'WHERE' => ['itemtype' => $type, 'items_id' => $chunk]]) as $r) {
                    $info[(int) $r['items_id']] = $r;
                    if (!empty($r['warranty_date']) && (int) $r['warranty_duration'] > 0) {
                        $end = date('Y-m-d', strtotime((string) $r['warranty_date'] . ' +' . (int) $r['warranty_duration'] . ' months'));
                        if ($end >= $today && $end <= $limit) {
                            $warranty++;
                        }
                    }
                }
            }
            $rows = $data->assets($type);
            foreach ($list as $id) {
                $date = (string) ($info[$id]['buy_date'] ?? '') ?: (string) ($info[$id]['use_date'] ?? '') ?: (string) ($rows[$id]['date_creation'] ?? '');
                $y    = $date !== '' ? (int) substr($date, 0, 4) : 0;
                $age  = $y > 0 ? max(0, (int) date('Y') - $y) : -1;
                $band = match (true) {
                    $age < 0  => __('Unknown', 'assetmatch'),
                    $age <= 1 => __('Under 2 years', 'assetmatch'),
                    $age <= 3 => __('2 to 4 years', 'assetmatch'),
                    $age <= 5 => __('4 to 6 years', 'assetmatch'),
                    default   => __('6 years and more', 'assetmatch'),
                };
                $ages[$band] = ($ages[$band] ?? 0) + 1;
            }
        }
        $order = [__('Under 2 years', 'assetmatch'), __('2 to 4 years', 'assetmatch'), __('4 to 6 years', 'assetmatch'), __('6 years and more', 'assetmatch'), __('Unknown', 'assetmatch')];
        $agesSorted = [];
        foreach ($order as $o) {
            if (isset($ages[$o])) {
                $agesSorted[] = ['label' => $o, 'n' => $ages[$o]];
            }
        }

        arsort($byLoc);
        $locs = [];
        foreach (\array_slice($byLoc, 0, 8, true) as $loc => $n) {
            $locs[] = ['label' => $loc > 0 ? $data->locationName($loc) : __('Without location', 'assetmatch'), 'n' => $n];
        }

        // Open anomalies.
        $sev   = [Rules::LOW => 0, Rules::MEDIUM => 0, Rules::HIGH => 0];
        $rules = [];
        $watch = 0;
        foreach ($DB->request([
            'SELECT' => ['rule', 'severity', 'state'],
            'FROM'   => Anomaly::TABLE,
            'WHERE'  => ['state' => ['open', 'watch']] + getEntitiesRestrictCriteria(Anomaly::TABLE, '', '', false),
        ]) as $r) {
            if ($r['state'] === 'watch') {
                $watch++;
                continue;
            }
            $sev[(int) $r['severity']]++;
            $rules[(string) $r['rule']] = ($rules[(string) $r['rule']] ?? 0) + 1;
        }
        arsort($rules);
        $ruleRows = [];
        foreach ($rules as $k => $n) {
            $ruleRows[] = ['rule' => $k, 'label' => Rules::get($k)['label'] ?? $k, 'n' => $n];
        }

        // Last snapshot (complete assets) and evolution.
        $history  = Analysis::history($days);
        $last     = $history !== [] ? end($history) : [];
        $complete = (int) ($last['complete'] ?? 0);
        $done     = (int) ($last['assets'] ?? 0);
        $series   = [];
        foreach ($history as $date => $c) {
            $series[] = [
                'date'     => $date,
                'open'     => (int) ($c['open'] ?? 0),
                'high'     => (int) ($c['sev3'] ?? 0),
                'complete' => (int) ($c['assets'] ?? 0) > 0 ? round(100 * (int) ($c['complete'] ?? 0) / (int) $c['assets'], 1) : 0.0,
            ];
        }

        // Comparison of the entities (several active).
        $byEntity = [];
        if (\count($entities) > 1) {
            $snap = [];
            foreach ($DB->request([
                'SELECT' => ['entities_id', 'date', 'counters'],
                'FROM'   => Analysis::SNAPSHOTS,
                'WHERE'  => ['date' => ['>=', date('Y-m-d', strtotime('-3 days'))]] + getEntitiesRestrictCriteria(Analysis::SNAPSHOTS, '', '', false),
                'ORDER'  => 'date',
            ]) as $r) {
                $snap[(int) $r['entities_id']] = json_decode((string) $r['counters'], true) ?: [];
            }
            foreach ($snap as $e => $c) {
                if ((int) ($c['assets'] ?? 0) === 0 && (int) ($c['open'] ?? 0) === 0) {
                    continue;
                }
                // 0.4.0: the anomalies on people count in the entity of the person,
                // apart from those on the assets of the entity.
                $people = 0;
                foreach (Rules::all() as $k => $r) {
                    if (\in_array($k, Rules::PEOPLE, true)) {
                        $people += (int) ($c['rule_' . $k] ?? 0);
                    }
                }
                $byEntity[] = [
                    'name'     => \Dropdown::getDropdownName('glpi_entities', $e),
                    'assets'   => (int) ($c['assets'] ?? 0),
                    'complete' => (int) ($c['assets'] ?? 0) > 0 ? (int) round(100 * (int) ($c['complete'] ?? 0) / (int) $c['assets']) : 0,
                    'open'     => (int) ($c['open'] ?? 0),
                    'open_assets' => max(0, (int) ($c['open'] ?? 0) - $people),
                    'open_people' => $people,
                    'high'     => (int) ($c['sev3'] ?? 0),
                ];
            }
            usort($byEntity, static fn ($a, $b) => $b['high'] <=> $a['high'] ?: $b['open'] <=> $a['open']);
        }

        return [
            'total'     => $total,
            'assets'    => $assets,
            'sims'      => \count($data->sims()),
            'lines'     => \count($data->lines()),
            'complete'  => $done > 0 ? (int) round(100 * $complete / $done) : null,
            'open'      => array_sum($sev),
            'sev'       => $sev,
            'watch'     => $watch,
            'silent'    => $rules['silent'] ?? 0,
            'recover'   => ($rules['departed'] ?? 0) + ($rules['accounts_closed'] ?? 0),
            'rules'     => $ruleRows,
            'series'    => $series,
            'chart_open'     => Chart::line(array_column($series, 'open', 'date'), ''),
            'chart_complete' => Chart::line(array_column($series, 'complete', 'date'), '%', 100),
            'locations' => $locs,
            'ages'      => $agesSorted,
            'warranty'  => $warranty,
            'entities'  => $byEntity,
            'last_run'  => Analysis::lastRun() !== '' ? \Html::convDateTime(Analysis::lastRun()) : '',
            // 0.4.0: statuses in use not chosen yet for the active entity; proposals to check.
            'states_unset' => Settings::get((int) ($_SESSION['glpiactive_entity'] ?? 0))['states_active'] === [],
            'proposals'    => Proposals::count(),
        ];
    }
}
