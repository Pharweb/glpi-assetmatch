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
            'SELECT' => ['itemtype', 'items_id', 'rule', 'severity'],
            'FROM'   => Anomaly::TABLE,
            'WHERE'  => ['state' => 'open', 'itemtype' => $types] + getEntitiesRestrictCriteria(Anomaly::TABLE, '', '', false),
        ]) as $r) {
            $k = $r['itemtype'] . ':' . (int) $r['items_id'];
            $anoms[$k]['n']       = ($anoms[$k]['n'] ?? 0) + 1;
            $anoms[$k]['max']     = max($anoms[$k]['max'] ?? 0, (int) $r['severity']);
            $anoms[$k]['rules'][] = (string) $r['rule'];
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
                ];
            }
        }
        usort($rows, static fn ($a, $b) => [$b['anomalies'] > 0, $a['type_name'], mb_strtolower($a['name'])] <=> [$a['anomalies'] > 0, $b['type_name'], mb_strtolower($b['name'])]);

        return ['rows' => \array_slice($rows, max(0, $offset), $limit), 'total' => \count($rows)];
    }
}
