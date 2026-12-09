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

use Session;

/**
 * Checklist of the equipment to recover: the people who left (disabled or
 * deleted in GLPI) or whose accounts are all closed (AccessLife), with what
 * is still in their name. Ticking an item as recovered removes its user
 * and, when chosen, sets the status of the equipment to recover.
 */
final class Recovery
{
    /**
     * People and their equipment still assigned.
     *
     * @return list<array<string, mixed>>
     */
    public static function people(): array
    {
        global $DB;

        $data   = new Data(Person::entities());
        $people = [];
        // Accounts closed (open anomalies of the rule).
        foreach ($DB->request([
            'SELECT' => ['users_id'],
            'FROM'   => Anomaly::TABLE,
            'WHERE'  => ['rule' => 'accounts_closed', 'state' => ['open', 'ignored']] + getEntitiesRestrictCriteria(Anomaly::TABLE, '', '', false),
        ]) as $r) {
            $people[(int) $r['users_id']] = 'accounts';
        }
        $items = [];
        $add   = static function (int $user, string $type, int $id, string $name, string $url, string $extra, array $more = []) use (&$items): void {
            $items[$user][] = $more + ['itemtype' => $type, 'id' => $id, 'name' => $name, 'url' => $url, 'extra' => $extra, 'type_name' => Data::typeName($type), 'type_icon' => Data::typeIcon($type), 'seen' => '', 'used_by' => ''];
        };
        foreach (Settings::ASSET_TYPES as $type) {
            foreach ($data->assets($type) as $id => $a) {
                $u = (int) $a['users_id'];
                if ($u > 0) {
                    // 0.8.0: last inventory, and another person who is there seen on it: then it is not
                    // to get back but to give to that person.
                    $det = (int) $a['detected'];
                    // 0.8.1: a technician (accounts of the configuration) is not the one who uses it.
                    $ign = Settings::ignoredAccounts(Settings::get((int) $a['entities_id']));
                    if ($det > 0 && $ign !== [] && \in_array(mb_strtolower((string) ($data->user($det)['name'] ?? '')), $ign, true)) {
                        $det = 0;
                    }
                    $add($u, $type, (int) $id, trim((string) $a['name']) !== '' ? (string) $a['name'] : sprintf(__('%1$s #%2$d', 'assetmatch'), Data::typeName($type), (int) $id), Data::formUrl($type, (int) $id), (string) $a['serial'], [
                        'seen'    => (string) $a['seen'] !== '' ? \Html::convDate((string) $a['seen']) : '',
                        'used_by' => $det > 0 && $det !== $u && $data->userPresent($det) ? $data->userName($det) : '',
                    ]);
                }
            }
        }
        foreach ($data->sims() as $id => $s) {
            if ((int) $s['users_id'] > 0) {
                $add((int) $s['users_id'], 'Item_DeviceSimcard', (int) $id, (string) $s['serial'] !== '' ? sprintf(__('SIM %s', 'assetmatch'), $s['serial']) : sprintf(__('SIM #%d', 'assetmatch'), (int) $id), \in_array($s['itemtype'], Settings::ASSET_TYPES, true) && (int) $s['items_id'] > 0 ? Data::formUrl((string) $s['itemtype'], (int) $s['items_id']) : '', '');
            }
        }
        foreach ($data->lines() as $id => $l) {
            if ((int) $l['users_id'] > 0) {
                $add((int) $l['users_id'], 'Line', (int) $id, trim((string) $l['name']) !== '' ? (string) $l['name'] : (string) $l['caller_num'], Data::formUrl('Line', (int) $id), (string) $l['caller_num'] !== (string) $l['name'] ? (string) $l['caller_num'] : '');
            }
        }
        foreach (array_keys($items) as $u) {
            if (!$data->userPresent($u)) {
                $people[$u] = 'left';
            }
        }
        $out = [];
        foreach ($people as $u => $why) {
            if (empty($items[$u])) {
                continue;
            }
            $usr   = $data->user($u);
            $out[] = [
                'id'       => $u,
                'name'     => $data->userName($u),
                'login'    => (string) ($usr['name'] ?? ''),
                'why'      => $why,
                'url'      => Compat\Glpi::webDir() . '/front/person.php?id=' . $u,
                'location' => $data->locationName((int) ($usr['locations_id'] ?? 0)),
                'items'    => $items[$u],
            ];
        }
        usort($out, static fn ($a, $b) => mb_strtolower($a['name']) <=> mb_strtolower($b['name']));

        return $out;
    }

    /** Marks one item as recovered; '' when done, else the error. */
    public static function recover(string $itemtype, int $id, string $comment = ''): string
    {
        global $DB;

        if (!\in_array($itemtype, ['Computer', 'Phone', 'Line', 'Item_DeviceSimcard'], true)) {
            return __('Unknown action.', 'assetmatch');
        }
        $item = new $itemtype();
        if (!$item->getFromDB($id) || !Session::haveAccessToEntity((int) ($item->fields['entities_id'] ?? 0))) {
            return __('The item no longer exists.', 'assetmatch');
        }
        if (!$item->can($id, UPDATE)) {
            return __('You cannot change this item in GLPI.', 'assetmatch');
        }
        $user = (int) ($item->fields['users_id'] ?? 0);
        if ($user <= 0) {
            return '';
        }
        $s       = Settings::get((int) $item->fields['entities_id']);
        $changes = ['users_id' => 0];
        if ((int) $s['state_recover'] > 0 && array_key_exists('states_id', $item->fields)) {
            $changes['states_id'] = (int) $s['state_recover'];
        }
        $before = [];
        foreach ($changes as $f => $v) {
            $before[$f] = (int) ($item->fields[$f] ?? 0);
        }
        if (!$item->update(['id' => $id] + $changes)) {
            return __('GLPI refused the change.', 'assetmatch');
        }
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        // The anomalies tied to the person on this item are closed.
        $rows = iterator_to_array($DB->request(['FROM' => Anomaly::TABLE, 'WHERE' => ['itemtype' => $itemtype, 'items_id' => $id, 'state' => Anomaly::ACTIVE, 'rule' => ['departed', 'user_mismatch', 'location_mismatch', 'sim_line_user']]]), false);
        foreach ($rows as $r) {
            $DB->update(Anomaly::TABLE, ['state' => 'fixed', 'date_end' => $now, 'users_id_editor' => (int) Session::getLoginUserID()], ['id' => (int) $r['id']]);
        }
        Anomaly::journal([
            'id' => (int) ($rows[0]['id'] ?? 0), 'entities_id' => (int) $item->fields['entities_id'], 'rule' => (string) ($rows[0]['rule'] ?? 'departed'),
            'itemtype' => $itemtype, 'items_id' => $id,
        ], 'recover', $before, $changes, $comment);

        return '';
    }
}
