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
 * Reconciliation by person: what each person has in GLPI (assigned) and
 * what they really use (seen by the inventory agent).
 */
final class Person
{
    /** @return int[] active entities of the session */
    public static function entities(): array
    {
        return array_map('intval', (array) ($_SESSION['glpiactiveentities'] ?? []));
    }

    /**
     * List of the people.
     *
     * @param array<string, mixed> $f filters: q, only (anomalies|departed|equipped), location
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public static function listing(array $f, int $limit = 50, int $offset = 0): array
    {
        global $DB;

        $data   = new Data(self::entities());
        $counts = [];
        foreach (Settings::ASSET_TYPES as $type) {
            foreach ($data->assets($type) as $a) {
                foreach (array_unique(array_filter([(int) $a['users_id'], (int) $a['detected']])) as $u) {
                    $counts[$u][$type] = ($counts[$u][$type] ?? 0) + 1;
                }
            }
        }
        foreach ($data->sims() as $s) {
            if ((int) $s['users_id'] > 0) {
                $counts[(int) $s['users_id']]['sims'] = ($counts[(int) $s['users_id']]['sims'] ?? 0) + 1;
            }
        }
        foreach ($data->lines() as $l) {
            if ((int) $l['users_id'] > 0) {
                $counts[(int) $l['users_id']]['lines'] = ($counts[(int) $l['users_id']]['lines'] ?? 0) + 1;
            }
        }
        $anoms = [];
        foreach ($DB->request([
            'SELECT' => ['users_id', 'severity'],
            'FROM'   => Anomaly::TABLE,
            'WHERE'  => ['state' => 'open', 'users_id' => ['>', 0]] + getEntitiesRestrictCriteria(Anomaly::TABLE, '', '', false),
        ]) as $r) {
            $u = (int) $r['users_id'];
            $anoms[$u]['n']   = ($anoms[$u]['n'] ?? 0) + 1;
            $anoms[$u]['max'] = max($anoms[$u]['max'] ?? 0, (int) $r['severity']);
        }
        $visible = [];
        foreach ($DB->request([
            'SELECT'   => 'users_id',
            'DISTINCT' => true,
            'FROM'     => 'glpi_profiles_users',
            'WHERE'    => getEntitiesRestrictCriteria('glpi_profiles_users', '', '', true),
        ]) as $r) {
            $visible[(int) $r['users_id']] = true;
        }
        $ids = array_keys($visible + array_fill_keys(array_keys($counts), true));

        $q    = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $only = (string) ($f['only'] ?? '');
        $ents = Shared::entityNames();
        $loc  = (int) ($f['location'] ?? 0);
        $rows = [];
        foreach ($ids as $id) {
            $u = $data->user((int) $id);
            if ($u === null || (int) $u['is_deleted'] === 1 && !isset($counts[$id])) {
                continue;
            }
            $name    = $data->userName((int) $id);
            $present = $data->userPresent((int) $id);
            $c       = $counts[$id] ?? [];
            $equip   = array_sum($c);
            if (!$present && $equip === 0) {
                continue;
            }
            if ($q !== '' && !str_contains(mb_strtolower($name . ' ' . $u['name']), $q)) {
                continue;
            }
            if ($only === 'anomalies' && empty($anoms[$id]['n'])) {
                continue;
            }
            if ($only === 'departed' && ($present || $equip === 0)) {
                continue;
            }
            if ($only === 'equipped' && $equip === 0) {
                continue;
            }
            if ($only === 'none' && $equip > 0) {
                continue;
            }
            if ($loc > 0 && (int) $u['locations_id'] !== $loc) {
                continue;
            }
            // 0.4.1: shared accounts, marked or likely.
            $shared = Shared::is((int) $id);
            $likely = !$shared && $present && Shared::likely($u, $ents);
            if ($only === 'shared' && !$shared) {
                continue;
            }
            if ($only === 'likely' && !$likely) {
                continue;
            }
            $rows[] = [
                'id'        => (int) $id,
                'name'      => $name,
                'login'     => (string) $u['name'],
                'present'   => $present,
                'location'  => $data->locationName((int) $u['locations_id']),
                'entity'    => Assets::entityName((int) $u['entities_id']),
                'shared'    => $shared,
                'likely'    => $likely,
                'computers' => $c['Computer'] ?? 0,
                'phones'    => $c['Phone'] ?? 0,
                'sims'      => $c['sims'] ?? 0,
                'lines'     => $c['lines'] ?? 0,
                'anomalies' => $anoms[$id]['n'] ?? 0,
                'sev_color' => isset($anoms[$id]['max']) ? Rules::severityColor($anoms[$id]['max']) : '',
                'url'       => Compat\Glpi::webDir() . '/front/person.php?id=' . (int) $id,
            ];
        }
        $sort = (string) ($f['sort'] ?? '');
        $key  = static fn (array $r): array => match ($sort) {
            'name'      => [mb_strtolower($r['name'])],
            'location'  => [$r['location'] === '', mb_strtolower($r['location']), mb_strtolower($r['name'])],
            'entity'    => [mb_strtolower($r['entity']), mb_strtolower($r['name'])],
            'computers' => [$r['computers'], mb_strtolower($r['name'])],
            'phones'    => [$r['phones'], mb_strtolower($r['name'])],
            'anomalies' => [$r['anomalies'], mb_strtolower($r['name'])],
            default     => [$r['anomalies'] === 0, mb_strtolower($r['name'])],
        };
        $desc = ($f['dir'] ?? '') === 'desc';
        usort($rows, static fn ($a, $b) => $desc ? $key($b) <=> $key($a) : $key($a) <=> $key($b));

        return ['rows' => \array_slice($rows, max(0, $offset), $limit), 'total' => \count($rows)];
    }

    /** The person can be shown: a user of the active entities, or one with equipment there. */
    public static function visible(int $id, Data $data): bool
    {
        if ($id <= 0 || $data->user($id) === null) {
            return false;
        }
        if (countElementsInTable('glpi_profiles_users', ['users_id' => $id] + getEntitiesRestrictCriteria('glpi_profiles_users', '', '', true)) > 0) {
            return true;
        }
        foreach (Settings::ASSET_TYPES as $type) {
            foreach ($data->assets($type) as $a) {
                if ((int) $a['users_id'] === $id || (int) $a['detected'] === $id) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Everything about one person.
     *
     * @return array<string, mixed>|null
     */
    public static function detail(int $id): ?array
    {
        global $DB;

        $data = new Data(self::entities());
        if (!self::visible($id, $data)) {
            return null;
        }
        $u      = $data->user($id);
        $assets = [];
        $mine   = [];
        foreach (Settings::ASSET_TYPES as $type) {
            foreach ($data->assets($type) as $aid => $a) {
                $assigned = (int) $a['users_id'] === $id;
                $used     = (int) $a['detected'] === $id;
                if (!$assigned && !$used) {
                    continue;
                }
                $mine[$type][] = (int) $aid;
                $assets[$type][] = [
                    'id'        => (int) $aid,
                    'name'      => trim((string) $a['name']) !== '' ? (string) $a['name'] : sprintf(__('%1$s #%2$d', 'assetmatch'), Data::typeName($type), (int) $aid),
                    'url'       => Data::formUrl($type, (int) $aid),
                    'serial'    => (string) $a['serial'],
                    'assigned'  => $assigned,
                    'used'      => $used,
                    'owner'     => !$assigned && (int) $a['users_id'] > 0 ? $data->userName((int) $a['users_id']) : '',
                    'detected'  => !$used && (int) $a['detected'] > 0 ? $data->userName((int) $a['detected']) : '',
                    'contact'   => (string) $a['contact'],
                    'location'  => $data->locationName((int) $a['locations_id']),
                    'loc_diff'  => (int) $a['locations_id'] > 0 && (int) $u['locations_id'] > 0 && !$data->locationsRelated((int) $a['locations_id'], (int) $u['locations_id']),
                    'state'     => Data::stateName((int) $a['states_id']),
                    'seen'      => (string) $a['seen'] !== '' ? \Html::convDateTime((string) $a['seen']) : '',
                    'agent'        => (string) $a['agent_label'],
                    'agent_family' => (string) $a['agent_family'],
                ];
            }
        }
        // Links with the other plugins: place on the plan, compliance, reservations.
        foreach ($assets as $type => &$list) {
            $ids   = array_column($list, 'id');
            $plans = Integrations::planLinks($type, $ids);
            $pool  = Integrations::reservable($type, $ids);
            $comp  = $type === 'Computer' ? Integrations::compliance($ids) : [];
            $mdm   = $type === 'Phone' ? Mdm::match($data->assets('Phone'))['byPhone'] : [];
            foreach ($list as &$a) {
                $a['plan_url']   = $plans[$a['id']] ?? '';
                $a['reservable'] = isset($pool[$a['id']]);
                $a['compliance'] = $comp[$a['id']] ?? null;
                $a['mdm']        = isset($mdm[$a['id']]) ? ($mdm[$a['id']]['last_seen'] ? \Html::convDate((string) $mdm[$a['id']]['last_seen']) : '—') : '';
            }
            unset($a);
        }
        unset($list);

        $phones = $mine['Phone'] ?? [];
        $sims   = [];
        $lineIds = [];
        foreach ($data->sims() as $sid => $s) {
            $inPhone = $s['itemtype'] === 'Phone' && \in_array((int) $s['items_id'], $phones, true);
            if ((int) $s['users_id'] !== $id && !$inPhone) {
                continue;
            }
            if ((int) $s['lines_id'] > 0) {
                $lineIds[(int) $s['lines_id']] = true;
            }
            $sims[] = ['id' => (int) $sid, 'serial' => (string) $s['serial'], 'line' => (int) $s['lines_id'], 'holder_type' => (string) $s['itemtype'], 'holder' => (int) $s['items_id'], 'user' => (int) $s['users_id']];
        }
        $allLines = $data->lines();
        $lines    = [];
        foreach ($allLines as $lid => $l) {
            if ((int) $l['users_id'] !== $id && !isset($lineIds[(int) $lid])) {
                continue;
            }
            $lines[] = [
                'id'     => (int) $lid,
                'name'   => trim((string) $l['name']) !== '' ? (string) $l['name'] : (string) $l['caller_num'],
                'number' => (string) $l['caller_num'],
                'url'    => Data::formUrl('Line', (int) $lid),
                'owner'  => (int) $l['users_id'] !== $id && (int) $l['users_id'] > 0 ? $data->userName((int) $l['users_id']) : '',
                'mine'   => (int) $l['users_id'] === $id,
            ];
        }
        $names = Names::load(array_merge(
            array_map(static fn ($s) => ['itemtype' => (string) $s['holder_type'], 'items_id' => $s['holder']], array_filter($sims, static fn ($s) => $s['holder'] > 0 && \in_array($s['holder_type'], Settings::ASSET_TYPES, true))),
            array_map(static fn ($s) => ['itemtype' => 'Line', 'items_id' => $s['line']], array_filter($sims, static fn ($s) => $s['line'] > 0))
        ));
        foreach ($sims as &$s) {
            $s['name']        = $s['serial'] !== '' ? $s['serial'] : sprintf(__('SIM #%d', 'assetmatch'), $s['id']);
            $s['url']         = $s['holder'] > 0 && \in_array($s['holder_type'], Settings::ASSET_TYPES, true) ? Data::formUrl($s['holder_type'], $s['holder']) : '';
            $s['holder_name'] = $s['holder'] > 0 && \in_array($s['holder_type'], Settings::ASSET_TYPES, true) ? $names->name($s['holder_type'], $s['holder']) : '';
            $s['line_name']   = $s['line'] > 0 ? $names->name('Line', $s['line']) : '';
            $s['line_url']    = $s['line'] > 0 ? Data::formUrl('Line', $s['line']) : '';
        }
        unset($s);

        // Anomalies of the person or of their items.
        $or = [['users_id' => $id]];
        foreach ($mine as $type => $ids) {
            $or[] = ['itemtype' => $type, 'items_id' => $ids];
        }
        if ($sims !== []) {
            $or[] = ['itemtype' => 'Item_DeviceSimcard', 'items_id' => array_column($sims, 'id')];
        }
        if ($lines !== []) {
            $or[] = ['itemtype' => 'Line', 'items_id' => array_column($lines, 'id')];
        }
        $rows = iterator_to_array($DB->request([
            'FROM'  => Anomaly::TABLE,
            'WHERE' => ['state' => Anomaly::ACTIVE, 'OR' => $or] + getEntitiesRestrictCriteria(Anomaly::TABLE, '', '', false),
            'ORDER' => ['severity DESC', 'id DESC'],
        ]), false);

        $groups = [];
        foreach ($DB->request([
            'SELECT' => ['glpi_groups.completename'],
            'FROM'   => 'glpi_groups_users',
            'INNER JOIN' => ['glpi_groups' => ['ON' => ['glpi_groups_users' => 'groups_id', 'glpi_groups' => 'id']]],
            'WHERE'  => ['glpi_groups_users.users_id' => $id],
        ]) as $g) {
            $groups[] = (string) $g['completename'];
        }

        return [
            'id'        => $id,
            'name'      => $data->userName($id),
            'login'     => (string) $u['name'],
            'present'   => $data->userPresent($id),
            'location'  => $data->locationName((int) $u['locations_id']),
            'groups'    => $groups,
            // 0.4.1: shared account, proposals for the person, inventory agents.
            'shared'    => Shared::is($id),
            'likely'    => !Shared::is($id) && Shared::likely($u, Shared::entityNames()),
            'proposals' => Menu::canView() ? Proposals::forUser($id) : [],
            'proposal_levels' => Proposals::levels(),
            'proposal_clues'  => Proposals::clueNames(),
            'services'  => Integrations::services($id),
            'accounts'  => Integrations::on('accesslife') ? (Integrations::accounts([$id])[$id] ?? []) : null,
            'user_url'  => Data::formUrl('User', $id),
            'computers' => $assets['Computer'] ?? [],
            'phones'    => $assets['Phone'] ?? [],
            'sims'      => $sims,
            'lines'     => $lines,
            'anomalies' => Anomaly::describe($rows, $data),
            'can_edit'  => Menu::canEdit(),
        ];
    }
}
