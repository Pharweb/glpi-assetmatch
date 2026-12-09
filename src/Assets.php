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
 * List of the assets with what GLPI says (assigned user, location) and what
 * the agent saw (user logged on, last inventory).
 */
final class Assets
{
    /**
     * @param array<string, mixed> $f filters: itemtype, only (nouser|mismatch|anomalies|silent), q
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public static function listing(array $f, int $limit = 50, int $offset = 0): array
    {
        global $DB;

        $data  = new Data(Person::entities());
        $types = \in_array($f['itemtype'] ?? '', Settings::ASSET_TYPES, true) ? [(string) $f['itemtype']] : Settings::ASSET_TYPES;
        $anoms = [];
        foreach ($DB->request([
            'SELECT' => ['itemtype', 'items_id', 'rule', 'severity', 'data'],
            'FROM'   => Anomaly::TABLE,
            'WHERE'  => ['state' => 'open', 'itemtype' => $types] + getEntitiesRestrictCriteria(Anomaly::TABLE, '', '', false),
        ]) as $r) {
            $k = $r['itemtype'] . ':' . (int) $r['items_id'];
            $anoms[$k]['n']       = ($anoms[$k]['n'] ?? 0) + 1;
            $anoms[$k]['max']     = max($anoms[$k]['max'] ?? 0, (int) $r['severity']);
            $anoms[$k]['rules'][] = (string) $r['rule'];
            // 0.7.0: Windows out of support, can it go to Windows 11?
            if ($r['rule'] === 'os_unsupported') {
                $anoms[$k]['win11'] = (string) ((json_decode((string) $r['data'], true) ?: [])['win11'] ?? '');
            }
        }
        $ruleLabels = [];
        foreach (Rules::all() as $rk => $rr) {
            $ruleLabels[$rk] = $rr['label'];
        }
        $q    = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $only = (string) ($f['only'] ?? '');
        $rows = [];
        foreach ($types as $type) {
            $rowsOfType = $data->assets($type);
            $plans      = Integrations::planLinks($type, array_keys($rowsOfType));
            $pool       = Integrations::reservable($type, array_keys($rowsOfType));
            $comp       = $type === 'Computer' ? Integrations::compliance(array_keys($rowsOfType)) : [];
            $mdm        = $type === 'Phone' ? Mdm::match($rowsOfType)['byPhone'] : [];
            foreach ($rowsOfType as $id => $a) {
                $k   = $type . ':' . (int) $id;
                $an  = $anoms[$k] ?? null;
                $usr = (int) $a['users_id'];
                $det = (int) $a['detected'];
                if ($only === 'nouser' && $usr > 0) {
                    continue;
                }
                if ($only === 'mismatch' && !($usr > 0 && $det > 0 && $usr !== $det)) {
                    continue;
                }
                if ($only === 'anomalies' && $an === null) {
                    continue;
                }
                if ($only === 'silent' && !\in_array('silent', $an['rules'] ?? [], true)) {
                    continue;
                }
                // 0.4.0
                if ($only === 'fusion' && (string) $a['agent_family'] !== Agent::FUSION) {
                    continue;
                }
                if ($only === 'generic' && !\in_array('generic_session', $an['rules'] ?? [], true)) {
                    continue;
                }
                if ($only === 'nostatus' && (int) $a['states_id'] !== 0) {
                    continue;
                }
                // 0.4.1: data quality, entity, location, status.
                if ($only === 'nolocation' && (int) $a['locations_id'] !== 0) {
                    continue;
                }
                if ($only === 'noserial' && Data::serialKey((string) $a['serial']) !== '') {
                    continue;
                }
                if ($only === 'outdated' && !\in_array('agent_outdated', $an['rules'] ?? [], true)) {
                    continue;
                }
                // 0.6.0: life cycle.
                if ($only === 'os' && !\in_array('os_unsupported', $an['rules'] ?? [], true)) {
                    continue;
                }
                if ($only === 'renew' && !\in_array('renew', $an['rules'] ?? [], true)) {
                    continue;
                }
                // 0.7.0: Windows out of support, by what its processor allows.
                if ($only === 'win11yes' && ($an['win11'] ?? null) !== 'yes') {
                    continue;
                }
                if ($only === 'win11no' && ($an['win11'] ?? null) !== 'no') {
                    continue;
                }
                if ($only === 'complete' && ($an !== null || $usr === 0 || (int) $a['locations_id'] === 0 || Data::serialKey((string) $a['serial']) === '')) {
                    continue;
                }
                if (($f['entity'] ?? '') !== '' && (int) $a['entities_id'] !== (int) $f['entity']) {
                    continue;
                }
                if (($f['location'] ?? '') !== '' && (int) $a['locations_id'] !== (int) $f['location']) {
                    continue;
                }
                if (($f['state'] ?? '') !== '' && (int) $a['states_id'] !== (int) $f['state']) {
                    continue;
                }
                $name = trim((string) $a['name']) !== '' ? (string) $a['name'] : sprintf(__('%1$s #%2$d', 'assetmatch'), Data::typeName($type), (int) $id);
                $user = $usr > 0 ? $data->userName($usr) : '';
                if ($q !== '' && !str_contains(mb_strtolower($name . ' ' . $a['serial'] . ' ' . $a['otherserial'] . ' ' . $user . ' ' . $a['contact']), $q)) {
                    continue;
                }
                $rows[] = [
                    'itemtype'  => $type,
                    'id'        => (int) $id,
                    'type_name' => Data::typeName($type),
                    'type_icon' => Data::typeIcon($type),
                    'name'      => $name,
                    'url'       => Data::formUrl($type, (int) $id),
                    'serial'    => (string) $a['serial'],
                    'user'      => $user,
                    'user_url'  => $usr > 0 ? Compat\Glpi::webDir() . '/front/person.php?id=' . $usr : '',
                    'user_gone' => $usr > 0 && !$data->userPresent($usr),
                    'detected'  => $det > 0 ? $data->userName($det) : '',
                    'det_url'   => $det > 0 ? Compat\Glpi::webDir() . '/front/person.php?id=' . $det : '',
                    'contact'   => $det === 0 ? (string) $a['contact'] : '',
                    'generic'   => $det === 0 && (string) $a['contact'] !== '' && Data::isGeneric(Data::contactAccount((string) $a['contact']), Settings::get((int) $a['entities_id'])),
                    'by_name'   => (string) ($a['detected_how'] ?? '') === 'name',
                    'agent'        => (string) $a['agent_label'],
                    'agent_family' => (string) $a['agent_family'],
                    'differs'   => $usr > 0 && $det > 0 && $usr !== $det,
                    'location'  => $data->locationName((int) $a['locations_id']),
                    'entity'    => self::entityName((int) $a['entities_id']),
                    'state'     => Data::stateName((int) $a['states_id']),
                    'no_status' => (int) $a['states_id'] === 0,
                    'seen'      => (string) $a['seen'] !== '' ? \Html::convDate((string) $a['seen']) : '',
                    'seen_raw'  => (string) $a['seen'],
                    'dynamic'   => (int) $a['is_dynamic'] === 1,
                    'plan_url'   => $plans[$id] ?? '',
                    'reservable' => isset($pool[$id]),
                    'compliance' => $comp[$id] ?? null,
                    'mdm'        => isset($mdm[$id]) ? ($mdm[$id]['last_seen'] ? \Html::convDate((string) $mdm[$id]['last_seen']) : '—') : '',
                    'anomalies' => $an['n'] ?? 0,
                    'sev_color' => $an ? Rules::severityColor($an['max']) : '',
                    // 0.7.0: what is wrong with the asset, in one line.
                    'sev_max'   => (int) ($an['max'] ?? 0),
                    'rule_list' => array_map(static fn ($rk) => ['rule' => $rk, 'label' => $ruleLabels[$rk] ?? $rk], array_values(array_unique($an['rules'] ?? []))),
                ];
            }
        }
        $sort = (string) ($f['sort'] ?? '');
        $key  = static fn (array $r): array => match ($sort) {
            'name'      => [mb_strtolower($r['name'])],
            'user'      => [$r['user'] === '', mb_strtolower($r['user']), mb_strtolower($r['name'])],
            'detected'  => [$r['detected'] === '' && $r['contact'] === '', mb_strtolower($r['detected'] ?: $r['contact']), mb_strtolower($r['name'])],
            'location'  => [$r['location'] === '', mb_strtolower($r['location']), mb_strtolower($r['name'])],
            'state'     => [$r['no_status'], mb_strtolower($r['state']), mb_strtolower($r['name'])],
            'seen'      => [$r['seen_raw'] === '', $r['seen_raw'], mb_strtolower($r['name'])],
            'anomalies' => [$r['anomalies'], mb_strtolower($r['name'])],
            'entity'    => [mb_strtolower($r['entity']), mb_strtolower($r['name'])],
            // 0.7.0: the assets to process first: highest severity, then most anomalies.
            'priority'  => [-$r['sev_max'], -$r['anomalies'], mb_strtolower($r['name'])],
            default     => [$r['anomalies'] === 0, $r['type_name'], mb_strtolower($r['name'])],
        };
        $desc = ($f['dir'] ?? '') === 'desc';
        usort($rows, static fn ($a, $b) => $desc ? $key($b) <=> $key($a) : $key($a) <=> $key($b));

        return ['rows' => \array_slice($rows, max(0, $offset), $limit), 'total' => \count($rows)];
    }

    /**
     * 0.7.0 - Renewal plan: the computers to renew or with a Windows out of
     * support (open anomalies), with what is needed to prepare a budget.
     *
     * @return list<array<string, mixed>>
     */
    public static function renewalPlan(): array
    {
        global $DB;

        $items = [];
        foreach ($DB->request([
            'SELECT' => ['items_id', 'rule', 'data'],
            'FROM'   => Anomaly::TABLE,
            'WHERE'  => ['state' => 'open', 'itemtype' => 'Computer', 'rule' => Scan::LIFECYCLE] + getEntitiesRestrictCriteria(Anomaly::TABLE, '', '', false),
        ]) as $r) {
            $d = json_decode((string) $r['data'], true) ?: [];
            $items[(int) $r['items_id']][(string) $r['rule']] = $d;
        }
        if ($items === []) {
            return [];
        }
        $data = new Data(Person::entities());
        $rows = array_intersect_key($data->assets('Computer'), $items);
        $hw   = $data->hardware('Computer', $rows);
        $why  = [
            'cpu'    => __('Processor not accepted by Windows 11', 'assetmatch'),
            'age'    => __('Age', 'assetmatch'),
            'memory' => __('Memory', 'assetmatch'),
        ];
        $out = [];
        foreach ($rows as $id => $a) {
            $h       = $hw[$id];
            $gen     = Lifecycle::windows($h['os_name'], $h['os_version'], $h['os_kernel']);
            $win11   = $gen !== '' && $gen !== '11' ? Lifecycle::win11Cpu($h['cpu']) : '';
            $reasons = array_map(static fn ($k) => $why[$k] ?? $k, (array) ($items[$id]['renew']['reasons'] ?? []));
            if (isset($items[$id]['os_unsupported'])) {
                array_unshift($reasons, __('Windows out of support', 'assetmatch'));
            }
            $age = Lifecycle::age($h['date']);
            $usr = (int) $a['users_id'];
            $out[] = [
                'name'     => (string) $a['name'],
                'serial'   => (string) $a['serial'],
                'entity'   => self::entityName((int) $a['entities_id']),
                'location' => $data->locationName((int) $a['locations_id']),
                'user'     => $usr > 0 ? $data->userName($usr) : '',
                'age'      => $age >= 0 ? (string) $age : '',
                'ram'      => $h['ram_mb'] > 0 ? (string) round($h['ram_mb'] / 1024, 1) : '',
                'os'       => trim($h['os_name'] . ' ' . $h['os_version']),
                'cpu'      => $h['cpu'],
                'win11'    => $gen === '11' ? '' : Names::win11Label($win11),
                'reasons'  => implode(', ', $reasons),
                'seen'     => (string) $a['seen'] !== '' ? \Html::convDate((string) $a['seen']) : '',
            ];
        }
        usort($out, static fn ($x, $y) => [mb_strtolower($x['entity']), mb_strtolower($x['location']), mb_strtolower($x['name'])] <=> [mb_strtolower($y['entity']), mb_strtolower($y['location']), mb_strtolower($y['name'])]);

        return $out;
    }

    /** Name of an entity (cached). */
    public static function entityName(int $id): string
    {
        static $names = [];

        return $names[$id] ??= (string) \Dropdown::getDropdownName('glpi_entities', $id);
    }

    /**
     * Filters of the page, read from the request.
     *
     * @param array<string, mixed> $get
     * @return array<string, string>
     */
    public static function filters(array $get): array
    {
        $num = static fn ($v): string => is_numeric($v) && (int) $v >= 0 ? (string) (int) $v : '';

        return [
            'itemtype' => \in_array($get['itemtype'] ?? '', Settings::ASSET_TYPES, true) ? (string) $get['itemtype'] : '',
            'only'     => \in_array($get['only'] ?? '', ['nouser', 'mismatch', 'anomalies', 'silent', 'fusion', 'generic', 'nostatus', 'nolocation', 'noserial', 'outdated', 'complete', 'os', 'renew', 'win11yes', 'win11no'], true) ? (string) $get['only'] : '',
            'q'        => \is_string($get['q'] ?? null) ? trim($get['q']) : '',
            'entity'   => $num($get['entity'] ?? ''),
            'location' => $num($get['location'] ?? ''),
            'state'    => $num($get['state'] ?? ''),
            'sort'     => \in_array($get['sort'] ?? '', ['name', 'user', 'detected', 'location', 'state', 'seen', 'anomalies', 'entity', 'priority'], true) ? (string) $get['sort'] : '',
            'dir'      => ($get['dir'] ?? '') === 'desc' ? 'desc' : '',
        ];
    }

    /**
     * Choices of the filters: entities, locations and statuses of the assets.
     *
     * @return array{entities: array<int, string>, locations: array<int, string>, states: array<int, string>}
     */
    public static function choices(): array
    {
        $data = new Data(Person::entities());
        $ents = [];
        $locs = [];
        foreach (Settings::ASSET_TYPES as $type) {
            foreach ($data->assets($type) as $a) {
                $ents[(int) $a['entities_id']] = true;
                if ((int) $a['locations_id'] > 0) {
                    $locs[(int) $a['locations_id']] = $data->locationName((int) $a['locations_id']);
                }
            }
        }
        $entities = [];
        foreach (array_keys($ents) as $e) {
            $entities[$e] = self::entityName($e);
        }
        asort($entities, SORT_NATURAL | SORT_FLAG_CASE);
        // 0.6.0: two locations with the same name (two entities) are told apart by their entity.
        $count = array_count_values($locs);
        $all   = $data->allLocations();
        foreach ($locs as $id => $name) {
            if ($count[$name] > 1) {
                $locs[$id] = $name . ' (' . self::entityName((int) ($all[$id]['entities_id'] ?? 0)) . ')';
            }
        }
        asort($locs, SORT_NATURAL | SORT_FLAG_CASE);

        return ['entities' => $entities, 'locations' => $locs, 'states' => Data::states()];
    }
}
