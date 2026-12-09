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
 * Corrections offered by the rules. Each one changes the item through GLPI
 * (rights checked, history of the item kept), is written in the journal of
 * the plugin and closes the anomaly.
 */
final class Fix
{
    /** The correction can be offered for this anomaly. */
    public static function possible(string $rule, array $d, int $entities_id): bool
    {
        $s = Settings::get($entities_id);

        return match ($rule) {
            'user_mismatch'     => (int) ($d['detected'] ?? 0) > 0,
            'no_user'           => (int) ($d['detected'] ?? 0) > 0,
            'departed'          => true,
            'location_mismatch' => (int) ($d['user_location'] ?? 0) > 0,
            'network_location'  => (int) ($d['network_location'] ?? 0) > 0,
            'sim_line_user'     => (int) ($d['phone_user'] ?? 0) > 0,
            'silent'            => (int) $s['state_silent'] > 0,
            'naming'            => !empty($d['exact']),
            'mdm_missing'       => true,
            'no_status'         => (int) $s['state_nostatus'] > 0,
            'inactive_seen'     => self::serviceState($s) > 0,
            default             => false,
        };
    }

    /**
     * 0.8.0 - Status to put an asset back in service: the one chosen for the
     * assets without a status, else the first status in service that is not
     * a shared one.
     *
     * @param array<string, mixed> $s
     */
    public static function serviceState(array $s): int
    {
        if ((int) $s['state_nostatus'] > 0) {
            return (int) $s['state_nostatus'];
        }
        foreach ((array) $s['states_active'] as $st) {
            if ((int) $st > 0 && !\in_array((int) $st, (array) $s['states_shared'], true)) {
                return (int) $st;
            }
        }

        return 0;
    }

    /**
     * Changes to make on the item.
     *
     * @return array<string, int|string>|string fields, or an error
     */
    private static function changes(array $a, array $d, Data $data): array|string
    {
        $s = Settings::get((int) $a['entities_id']);

        switch ((string) $a['rule']) {
            case 'user_mismatch':
            case 'no_user':
                $u = (int) ($d['detected'] ?? 0);
                if (!$data->userPresent($u)) {
                    return __('The detected user is no longer active.', 'assetmatch');
                }

                return ['users_id' => $u];
            case 'departed':
                $c = ['users_id' => 0];
                if ((int) $s['state_recover'] > 0) {
                    $c['states_id'] = (int) $s['state_recover'];
                }

                return $c;
            case 'location_mismatch':
                $u = $data->user((int) $a['users_id']);
                $l = (int) ($u['locations_id'] ?? 0);
                if ($l <= 0) {
                    return __('The user no longer has a location.', 'assetmatch');
                }

                return ['locations_id' => $l];
            case 'network_location':
                $l = (int) ($d['network_location'] ?? 0);
                if ($l <= 0 || countElementsInTable('glpi_locations', ['id' => $l]) === 0) {
                    return __('The location of the network no longer exists.', 'assetmatch');
                }

                return ['locations_id' => $l];
            case 'sim_line_user':
                $u = (int) ($d['phone_user'] ?? 0);
                if (!$data->userPresent($u)) {
                    return __('The user of the phone is no longer active.', 'assetmatch');
                }

                return ['users_id' => $u];
            case 'naming':
                if (empty($d['exact']) || trim((string) ($d['expected'] ?? '')) === '') {
                    return __('The expected name is not a single one: rename the asset by hand.', 'assetmatch');
                }

                // A name already given to another asset of the same type is not used twice.
                if (countElementsInTable(getTableForItemType((string) $a['itemtype']), ['name' => (string) $d['expected'], 'is_deleted' => 0, 'is_template' => 0, 'id' => ['!=', (int) $a['items_id']]]) > 0) {
                    return sprintf(__('The name “%s” is already used by another asset of this type: add {N} to the rule, or rename by hand.', 'assetmatch'), (string) $d['expected']);
                }

                return ['name' => (string) $d['expected']];
            case 'silent':
                if ((int) $s['state_silent'] <= 0) {
                    return __('Choose first the status for silent assets in the configuration.', 'assetmatch');
                }

                return ['states_id' => (int) $s['state_silent']];
            case 'inactive_seen':
                $st = self::serviceState($s);
                if ($st <= 0) {
                    return __('Choose first the statuses in service in the configuration.', 'assetmatch');
                }

                return ['states_id' => $st];
            case 'no_status':
                if ((int) $s['state_nostatus'] <= 0) {
                    return __('Choose first the status for assets without a status in the configuration.', 'assetmatch');
                }

                return ['states_id' => (int) $s['state_nostatus']];
        }

        return __('No correction for this rule.', 'assetmatch');
    }

    /** Applies the correction of an anomaly; '' when done, else the error. */
    public static function apply(int $id, ?Data $data = null): string
    {
        global $DB;

        $data ??= new Data();
        $a = Anomaly::get($id);
        if ($a === null || !Anomaly::visible($a)) {
            return __('Anomaly not found.', 'assetmatch');
        }
        if (!\in_array((string) $a['state'], ['open', 'watch', 'ignored'], true)) {
            return __('This anomaly is already closed.', 'assetmatch');
        }
        $d = json_decode((string) $a['data'], true) ?: [];
        if ((string) $a['rule'] === 'mdm_missing') {
            $r = Mdm::createPhone((int) $a['items_id']);
            if (\is_string($r)) {
                return $r;
            }
            $DB->update(Anomaly::TABLE, ['state' => 'fixed', 'date_end' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'), 'users_id_editor' => (int) Session::getLoginUserID()], ['id' => $id]);
            Anomaly::journal($a, 'fix', null, ['phones_id' => $r]);

            return '';
        }
        $changes = self::changes($a, $d, $data);
        if (\is_string($changes)) {
            return $changes;
        }
        $type = (string) $a['itemtype'];
        if (!\in_array($type, ['Computer', 'Phone', 'Line', 'Item_DeviceSimcard'], true)) {
            return __('No correction for this rule.', 'assetmatch');
        }
        $item = new $type();
        if (!$item->getFromDB((int) $a['items_id'])) {
            return __('The item no longer exists.', 'assetmatch');
        }
        if (!$item->can((int) $a['items_id'], UPDATE)) {
            return __('You cannot change this item in GLPI.', 'assetmatch');
        }
        $before = [];
        foreach ($changes as $field => $value) {
            $before[$field] = \is_string($value) ? (string) ($item->fields[$field] ?? '') : (int) ($item->fields[$field] ?? 0);
        }
        if (!$item->update(['id' => (int) $a['items_id']] + $changes)) {
            return __('GLPI refused the change.', 'assetmatch');
        }
        $DB->update(Anomaly::TABLE, [
            'state'           => 'fixed',
            'date_end'        => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
            'users_id_editor' => (int) Session::getLoginUserID(),
        ], ['id' => $id]);
        Anomaly::journal($a, 'fix', $before, $changes);

        return '';
    }
}
