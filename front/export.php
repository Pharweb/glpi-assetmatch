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

use GlpiPlugin\Assetmatch\Anomaly;
use GlpiPlugin\Assetmatch\Assets;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;
use GlpiPlugin\Assetmatch\Proposals;
use GlpiPlugin\Assetmatch\Rules;

// 0.4.1 - CSV export of the assets, the anomalies or the proposals, with the
// filters of the page (UTF-8 with BOM, ";" for the spreadsheets).

Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

$what = (string) ($_GET['what'] ?? '');
$rows = [];
switch ($what) {
    case 'assets':
        $head = [__('Type', 'assetmatch'), __('Asset', 'assetmatch'), __('Serial number', 'assetmatch'), __('Entity', 'assetmatch'), __('Assigned user', 'assetmatch'),
            __('Seen by the agent', 'assetmatch'), __('Session', 'assetmatch'), __('Location', 'assetmatch'), __('Status', 'assetmatch'), __('Last inventory', 'assetmatch'),
            __('Inventory agent', 'assetmatch'), __('Anomalies', 'assetmatch')];
        foreach (Assets::listing(Assets::filters($_GET), PHP_INT_MAX)['rows'] as $r) {
            $rows[] = [$r['type_name'], $r['name'], $r['serial'], $r['entity'], $r['user'] . ($r['user_gone'] ? ' (' . __('left', 'assetmatch') . ')' : ''),
                $r['detected'], $r['contact'], $r['location'], $r['no_status'] ? __('No status', 'assetmatch') : $r['state'], $r['seen'], $r['agent'], $r['anomalies']];
        }
        break;
    // 0.7.0: renewal plan (computers to renew or with a Windows out of support).
    case 'renew':
        $head = [__('Asset', 'assetmatch'), __('Serial number', 'assetmatch'), __('Entity', 'assetmatch'), __('Location', 'assetmatch'), __('Assigned user', 'assetmatch'),
            __('Age (years)', 'assetmatch'), __('Memory (GB)', 'assetmatch'), __('System', 'assetmatch'), __('Processor', 'assetmatch'),
            __('Processor accepted by Windows 11', 'assetmatch'), __('Why', 'assetmatch'), __('Last inventory', 'assetmatch')];
        foreach (Assets::renewalPlan() as $r) {
            $rows[] = [$r['name'], $r['serial'], $r['entity'], $r['location'], $r['user'], $r['age'], $r['ram'], $r['os'], $r['cpu'], $r['win11'], $r['reasons'], $r['seen']];
        }
        break;
    case 'anomalies':
        $f = [
            'state'    => array_key_exists((string) ($_GET['state'] ?? ''), Anomaly::states()) ? (string) $_GET['state'] : 'open',
            'rule'     => Rules::get((string) ($_GET['rule'] ?? '')) !== null ? (string) $_GET['rule'] : '',
            'severity' => in_array((int) ($_GET['severity'] ?? 0), [1, 2, 3], true) ? (int) $_GET['severity'] : 0,
            'itemtype' => in_array($_GET['itemtype'] ?? '', ['Computer', 'Phone', 'Line', 'Item_DeviceSimcard', 'User', 'Location'], true) ? (string) $_GET['itemtype'] : '',
        ];
        $head = [__('Anomaly', 'assetmatch'), __('Severity', 'assetmatch'), __('State', 'assetmatch'), __('Type', 'assetmatch'), __('Item', 'assetmatch'),
            __('Person', 'assetmatch'), __('Detail', 'assetmatch'), __('Solution', 'assetmatch'), __('Since', 'assetmatch'), __('Closed', 'assetmatch')];
        foreach (Anomaly::search($f, 100000)['rows'] as $r) {
            $rows[] = [$r['label'], $r['sev_name'], $r['state_name'], $r['type_name'], $r['item_name'], $r['user_name'], $r['detail'], $r['solution'], $r['first'], $r['end']];
        }
        break;
    case 'proposals':
        $kind  = in_array($_GET['kind'] ?? '', ['location', 'status'], true) ? (string) $_GET['kind'] : 'user';
        $level = array_key_exists((string) ($_GET['level'] ?? ''), Proposals::levels()) ? (string) $_GET['level'] : '';
        $type  = in_array($_GET['itemtype'] ?? '', ['Computer', 'Phone'], true) ? (string) $_GET['itemtype'] : '';
        $sit   = in_array($_GET['situation'] ?? '', ['nouser', 'departed'], true) ? (string) $_GET['situation'] : '';
        $clues = Proposals::clueNames();
        $levels = Proposals::levels();
        if ($kind === 'location') {
            $head = [__('Type', 'assetmatch'), __('Asset', 'assetmatch'), __('Serial number', 'assetmatch'), __('User', 'assetmatch'), __('Proposed location', 'assetmatch'),
                __('From', 'assetmatch'), __('Address', 'assetmatch'), __('Location of the user', 'assetmatch'), __('Last inventory', 'assetmatch')];
            foreach (Proposals::build()['locations'] as $p) {
                if ($type === '' || $p['itemtype'] === $type) {
                    $rows[] = [$p['type_name'], $p['name'], $p['serial'], $p['user_name'], $p['location_name'],
                        match ($p['source']) {
                            'network' => sprintf(__('Network %1$s (%2$s)', 'assetmatch'), $p['cidr'], $p['ip']),
                            'name'    => __('Lending location (name of the asset)', 'assetmatch'),
                            default   => __('Location of the user', 'assetmatch'),
                        },
                        $p['ip'], $p['other_location'], $p['seen']];
                }
            }
        } elseif ($kind === 'status') {
            $head = [__('Type', 'assetmatch'), __('Asset', 'assetmatch'), __('Serial number', 'assetmatch'), __('Location', 'assetmatch'), __('Today', 'assetmatch'),
                __('Proposed status', 'assetmatch'), __('Why', 'assetmatch'), __('Last inventory', 'assetmatch')];
            foreach (Proposals::build()['statuses'] as $p) {
                if ($type === '' || $p['itemtype'] === $type) {
                    $rows[] = [$p['type_name'], $p['name'], $p['serial'], $p['location'], $p['current_state_name'] ?: __('No status', 'assetmatch'), $p['state_name'],
                        match ($p['why']) {
                            'recent'  => __('Inventoried recently, without a status', 'assetmatch'),
                            // 0.10.1: out of service, no inventory for years.
                            'retired' => sprintf(__('Out of service, no inventory for %d years', 'assetmatch'), (int) $p['retire_years']),
                            default   => __('No inventory for more than a year', 'assetmatch'),
                        }, $p['seen']];
                }
            }
        } else {
            $head = [__('Type', 'assetmatch'), __('Asset', 'assetmatch'), __('Serial number', 'assetmatch'), __('Location', 'assetmatch'), __('Today', 'assetmatch'),
                __('Proposed person', 'assetmatch'), __('Confidence', 'assetmatch'), __('Score', 'assetmatch'), __('Clues', 'assetmatch'), __('Other guess', 'assetmatch'), __('Last inventory', 'assetmatch')];
            foreach (Proposals::build()['users'] as $p) {
                if (($level !== '' && $p['level'] !== $level) || ($type !== '' && $p['itemtype'] !== $type) || ($sit !== '' && $p['situation'] !== $sit)) {
                    continue;
                }
                $rows[] = [$p['type_name'], $p['name'], $p['serial'], $p['location'],
                    $p['situation'] === 'departed' ? $p['current_name'] . ' (' . __('left', 'assetmatch') . ')' : __('No user', 'assetmatch'),
                    $p['user_name'], $levels[$p['level']], $p['score'],
                    implode(', ', array_map(static fn ($c) => $clues[$c] ?? $c, array_keys($p['clues']))), $p['other'], $p['seen']];
            }
        }
        break;
    default:
        throw new \Glpi\Exception\Http\BadRequestHttpException();
}

// A cell starting with = + - @ is not read as a formula by the spreadsheets.
$cell = static function ($v): string {
    $v = str_replace(["\r\n", "\r", "\n"], ' ', (string) $v);
    if ($v !== '' && strpbrk($v[0], "=+-@\t") !== false) {
        $v = "'" . $v;
    }

    return '"' . str_replace('"', '""', $v) . '"';
};
$out = "\xEF\xBB\xBF" . implode(';', array_map($cell, $head)) . "\r\n";
foreach ($rows as $r) {
    $out .= implode(';', array_map($cell, $r)) . "\r\n";
}
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="assetmatch-' . $what . '-' . date('Y-m-d') . '.csv"');
header('Content-Length: ' . strlen($out));
header('X-Content-Type-Options: nosniff');
echo $out;
exit;
