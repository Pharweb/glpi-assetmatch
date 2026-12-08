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

use Plugin;

/**
 * Links with the other plugins of the range, read only, each used only
 * when the plugin is active (and its link is not turned off in the
 * configuration): accounts of a person (AccessLife), services (Annuaire),
 * place on a plan (PlaceMap), compliance of a computer (DeskPolicy).
 * The assets open to reservations (GLPI, ResaPlanner) are read from GLPI.
 */
final class Integrations
{
    public const CONTEXT = 'plugin:assetmatch';

    /** @var array<string, bool> */
    private static array $active = [];

    /**
     * Plugins the reconciliation can use.
     *
     * @return array<string, array{name: string, icon: string, brings: string, table: string}>
     */
    public static function all(): array
    {
        return [
            'accesslife' => ['name' => 'AccessLife', 'icon' => 'ti ti-key', 'table' => 'glpi_plugin_accesslife_accounts',
                'brings' => __('Accounts of each person (Microsoft 365, Google Workspace, servers, Keycloak, GLPI) on their page, and the rule “accounts closed, equipment still assigned”.', 'assetmatch')],
            'annuaire'   => ['name' => 'Annuaire', 'icon' => 'ti ti-address-book', 'table' => 'glpi_plugin_annuaire_users_services',
                'brings' => __('Services of each person on their page.', 'assetmatch')],
            'placemap'   => ['name' => 'PlaceMap', 'icon' => 'ti ti-map-2', 'table' => 'glpi_plugin_placemap_positions',
                'brings' => __('Link to the place of each asset on the plan of its location.', 'assetmatch')],
            'deskpolicy' => ['name' => 'DeskPolicy', 'icon' => 'ti ti-shield-check', 'table' => 'glpi_plugin_deskpolicy_states',
                'brings' => __('Compliance of each computer with the workstation policies.', 'assetmatch')],
            // 0.5.1
            'addressing' => ['name' => 'Addressing', 'icon' => 'ti ti-network', 'table' => 'glpi_plugin_addressing_addressings',
                'brings' => __('Address ranges of each location: the networks of the locations are read from it, in addition to those of the configuration.', 'assetmatch')],
            'resaplanner' => ['name' => 'ResaPlanner', 'icon' => 'ti ti-calendar-event', 'table' => 'glpi_reservationitems',
                'brings' => __('Assets open to reservations, shown as shared: they are not expected to have a user.', 'assetmatch')],
        ];
    }

    public static function installed(string $key): bool
    {
        global $DB;

        $p = self::all()[$key] ?? null;

        return $p !== null && Plugin::isPluginActive($key) && $DB->tableExists($p['table']);
    }

    /** The plugin is active and its link is on. */
    public static function on(string $key): bool
    {
        if (!isset(self::$active[$key])) {
            self::$active[$key] = self::installed($key) && !\in_array($key, self::disabled(), true);
        }

        return self::$active[$key];
    }

    /** @return string[] links turned off in the configuration */
    public static function disabled(): array
    {
        $v = json_decode((string) (\Config::getConfigurationValues(self::CONTEXT, ['integrations_off'])['integrations_off'] ?? '[]'), true);

        return \is_array($v) ? array_values(array_intersect(array_keys(self::all()), $v)) : [];
    }

    /** @param string[] $on links kept on */
    public static function save(array $on): void
    {
        // Only the links of installed plugins can be turned off here.
        $installed = array_values(array_filter(array_keys(self::all()), [self::class, 'installed']));
        $off       = array_values(array_diff($installed, $on));
        \Config::setConfigurationValues(self::CONTEXT, ['integrations_off' => json_encode($off)]);
        self::$active = [];
    }

    /** Assets open to reservations in GLPI (native reservations, also those of ResaPlanner). */
    public static function reservable(string $itemtype, array $ids): array
    {
        global $DB;

        $out = [];
        if ($ids === []) {
            return $out;
        }
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach ($DB->request(['SELECT' => 'items_id', 'FROM' => 'glpi_reservationitems', 'WHERE' => ['itemtype' => $itemtype, 'items_id' => $chunk, 'is_active' => 1]]) as $r) {
                $out[(int) $r['items_id']] = true;
            }
        }

        return $out;
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'microsoft365'    => 'Microsoft 365',
            'googleworkspace' => 'Google Workspace',
            'activedirectory' => 'Active Directory',
            'windowslocal'    => __('Server (local accounts)', 'assetmatch'),
            'keycloak'        => 'Keycloak',
            'glpi'            => 'GLPI',
            default           => $type,
        };
    }

    /**
     * Accounts of people (AccessLife): present accounts, by user.
     *
     * @param int[] $users
     * @return array<int, list<array{id: int, type: string, type_name: string, connection: string, login: string, enabled: bool, url: string}>>
     */
    public static function accounts(array $users): array
    {
        global $DB;

        $out = [];
        if ($users === [] || !self::on('accesslife')) {
            return $out;
        }
        $a = 'glpi_plugin_accesslife_accounts';
        $c = 'glpi_plugin_accesslife_connections';
        foreach (array_chunk($users, 1000) as $chunk) {
            foreach ($DB->request([
                'SELECT'    => ["$a.id", "$a.users_id", "$a.login", "$a.email", "$a.name", "$a.is_enabled", "$c.type", "$c.name AS cname"],
                'FROM'      => $a,
                'LEFT JOIN' => [$c => ['ON' => [$a => 'plugin_accesslife_connections_id', $c => 'id']]],
                'WHERE'     => ["$a.users_id" => $chunk, "$a.is_present" => 1],
                'ORDER'     => ["$c.type", "$a.login"],
            ]) as $r) {
                $out[(int) $r['users_id']][] = [
                    'id'         => (int) $r['id'],
                    'type'       => (string) $r['type'],
                    'type_name'  => self::typeLabel((string) $r['type']),
                    'connection' => (string) $r['cname'],
                    'login'      => (string) ($r['login'] ?: ($r['email'] ?: $r['name'])),
                    'enabled'    => (int) $r['is_enabled'] === 1,
                    'url'        => class_exists('GlpiPlugin\\Accesslife\\Account') ? \GlpiPlugin\Accesslife\Account::getFormURLWithID((int) $r['id']) : '',
                ];
            }
        }

        return $out;
    }

    /**
     * 0.5.0 - Accounts of AccessLife linked to a person (Active Directory,
     * Microsoft 365, Google, Keycloak, local accounts...): login and local
     * part of the e-mail address (lower case) => GLPI user. A name shared
     * by two people is left out (0). Used to recognise the session seen by
     * the inventory agent when its account is not the GLPI login.
     *
     * @return array<string, int>
     */
    public static function accountIndex(): array
    {
        global $DB;

        static $index = null;
        if ($index !== null) {
            return $index;
        }
        $index = [];
        if (!self::on('accesslife')) {
            return $index;
        }
        $a = 'glpi_plugin_accesslife_accounts';
        foreach ($DB->request([
            'SELECT' => ['users_id', 'login', 'email'],
            'FROM'   => $a,
            'WHERE'  => ['users_id' => ['>', 0], 'is_present' => 1],
        ]) as $r) {
            $keys = [];
            foreach ([(string) $r['login'], (string) $r['email']] as $v) {
                $v = mb_strtolower(trim($v));
                if ($v === '') {
                    continue;
                }
                if (str_contains($v, '\\')) {
                    $v = substr($v, strrpos($v, '\\') + 1);
                }
                $keys[] = $v;
                if (str_contains($v, '@')) {
                    $keys[] = substr($v, 0, strpos($v, '@'));
                }
            }
            foreach (array_unique($keys) as $k) {
                if (mb_strlen($k) >= 3) {
                    $index[$k] = isset($index[$k]) && $index[$k] !== (int) $r['users_id'] ? 0 : (int) $r['users_id'];
                }
            }
        }

        return $index;
    }

    /** @return string[] services of a person (Annuaire) */
    public static function services(int $users_id): array
    {
        global $DB;

        if (!self::on('annuaire') || !$DB->tableExists('glpi_plugin_annuaire_services')) {
            return [];
        }
        $out = [];
        foreach ($DB->request([
            'SELECT'     => ['s.name'],
            'FROM'       => 'glpi_plugin_annuaire_users_services AS us',
            'INNER JOIN' => ['glpi_plugin_annuaire_services AS s' => ['ON' => ['us' => 'services_id', 's' => 'id']]],
            'WHERE'      => ['us.users_id' => $users_id],
            'ORDER'      => 's.name',
        ]) as $r) {
            $out[] = (string) $r['name'];
        }

        return $out;
    }

    /**
     * Place of assets on the plans (PlaceMap): address of the plan centred on the asset.
     *
     * @param int[] $ids
     * @return array<int, string>
     */
    public static function planLinks(string $itemtype, array $ids): array
    {
        global $DB, $CFG_GLPI;

        $out = [];
        if ($ids === [] || !self::on('placemap')) {
            return $out;
        }
        $web = (string) ($CFG_GLPI['root_doc'] ?? '') . '/plugins/placemap/front/plan.php';
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach ($DB->request(['SELECT' => ['items_id', 'plans_id'], 'FROM' => 'glpi_plugin_placemap_positions', 'WHERE' => ['itemtype' => $itemtype, 'items_id' => $chunk]]) as $r) {
                $out[(int) $r['items_id']] = $web . '?id=' . (int) $r['plans_id'] . '&focus=' . rawurlencode($itemtype . ':' . (int) $r['items_id']);
            }
        }

        return $out;
    }

    /**
     * Compliance of computers (DeskPolicy): counts of the rules by state.
     *
     * @param int[] $ids
     * @return array<int, array{ok: int, ko: int, pending: int, state: string, url: string}>
     */
    public static function compliance(array $ids): array
    {
        global $DB;

        $out = [];
        if ($ids === [] || !self::on('deskpolicy')) {
            return $out;
        }
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach ($DB->request(['SELECT' => ['computers_id', 'state'], 'FROM' => 'glpi_plugin_deskpolicy_states', 'WHERE' => ['computers_id' => $chunk, 'state' => ['!=', 'removed']]]) as $r) {
                $id = (int) $r['computers_id'];
                $out[$id] ??= ['ok' => 0, 'ko' => 0, 'pending' => 0, 'state' => '', 'url' => ''];
                match ((string) $r['state']) {
                    'compliant'           => $out[$id]['ok']++,
                    'noncompliant', 'failed' => $out[$id]['ko']++,
                    default               => $out[$id]['pending']++,
                };
            }
        }
        foreach ($out as $id => &$c) {
            $c['state'] = $c['ko'] > 0 ? 'ko' : ($c['pending'] > 0 ? 'pending' : 'ok');
            $c['url']   = \Computer::getFormURLWithID($id) . '&forcetab=' . rawurlencode('GlpiPlugin\\Deskpolicy\\State$1');
        }
        unset($c);

        return $out;
    }
}
