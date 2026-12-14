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
 * Settings of the reconciliation, by entity (each customer): an entity
 * without its own settings follows the nearest parent that has some, then
 * the default values.
 */
final class Settings
{
    public const TABLE = 'glpi_plugin_assetmatch_settings';

    /** Types of assets the plugin can check. */
    public const ASSET_TYPES = ['Computer', 'Phone'];

    /** @var array<int, array<string, mixed>> */
    private static array $cache = [];

    /** 0.4.0 - Windows accounts that name nobody (one per line in the settings). */
    public const GENERIC_ACCOUNTS = "Utilisateur\nUser\nAdmin\nAdministrateur\nAdministrator\nInvité\nGuest\nDefaultuser0\nPublic\nUsuario\nBenutzer";

    /** Status 0 in the lists of statuses: the assets without a status. */
    public const NO_STATUS = 0;

    /**
     * @param array<string, mixed> $s settings of an entity
     * @return list<string>
     */
    /**
     * 0.8.0 - Logins (GLPI) of the technicians: their sessions are never a clue.
     *
     * @param array<string, mixed> $s
     * @return list<string>
     */
    public static function ignoredAccounts(array $s): array
    {
        return array_values(array_filter(array_map(static fn ($x) => mb_strtolower(trim($x)), preg_split('/[\r\n,;]+/', (string) ($s['ignore_accounts'] ?? '')) ?: []), static fn ($x) => $x !== ''));
    }

    public static function genericAccounts(array $s): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', (string) ($s['generic_accounts'] ?? '')) ?: []), static fn ($x) => $x !== ''));
    }

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        $rules = [];
        foreach (Rules::all() as $key => $r) {
            // 0.11.0: some rules are off until switched on.
            $rules[$key] = ['on' => $r['default_on'] ?? true, 'severity' => $r['severity']];
        }

        return [
            'rules'          => $rules,
            'itemtypes'      => self::ASSET_TYPES,
            'user_days'      => 30,
            'silent_days'    => 30,
            'max_computers'  => 1,
            'max_phones'     => 1,
            'states_active'  => [],
            'states_shared'  => [],
            // 0.10.2: loan assets: they move, their location is their lending location.
            'states_loan'    => [],
            'state_recover'  => 0,
            'state_silent'   => 0,
            'loc_tolerance'  => true,
            'alert_email'    => '',
            // 0.4.0: inventory agents, generic sessions, assets without a status.
            'agent_fusion'     => true,
            'agent_min'        => '',
            'generic_accounts' => self::GENERIC_ACCOUNTS,
            'state_nostatus'   => 0,
            // 0.10.0: out of service and no inventory for years: status proposed (scrap).
            'state_retired'    => 0,
            'retire_years'     => 3,
            // 0.5.0: networks of the locations, report by e-mail, automatic acceptance.
            'networks'       => [],
            'report_email'   => '',
            'auto_users'     => false,
            'auto_locations' => false,
            // 0.6.0: life cycle of the computers.
            'esu_until'      => '',
            'renew_years'    => 6,
            'renew_ram_gb'   => 8,
            'renew_win11'    => true,
            // 0.8.0: logins never used as a clue (technicians), the location of an
            // assigned asset is the one of its user.
            'ignore_accounts' => '',
            'loc_from_user'   => false,
            // Naming rules: [itemtype, pattern, on].
            'naming'         => [],
            'naming_plain'   => true,
            // Handover and return forms (empty texts: the default ones, in the language of the reader).
            'form_company'     => '',
            'form_address'     => '',
            'form_color'       => '#1C50AE',
            'form_logo'        => '',
            'form_in_title'    => '',
            'form_out_title'   => '',
            'form_in_text'     => '',
            'form_out_text'    => '',
            'form_sign_person' => '',
            'form_sign_org'    => '',
            'form_footer'      => '',
            'form_attach'      => true,
        ];
    }

    /**
     * Settings written for an entity (null: none, it follows its parent).
     *
     * @return array<string, mixed>|null
     */
    public static function own(int $entities_id): ?array
    {
        global $DB;

        $row = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['entities_id' => $entities_id], 'LIMIT' => 1])->current();
        if (!$row) {
            return null;
        }
        $v = json_decode((string) $row['value'], true);

        return \is_array($v) ? $v : null;
    }

    /** Entity whose settings apply to this one (itself, a parent, or -1 for the defaults). */
    public static function source(int $entities_id): int
    {
        global $DB;

        $chain = array_merge([$entities_id], array_reverse(array_values(getAncestorsOf('glpi_entities', $entities_id))));
        $have  = [];
        foreach ($DB->request(['SELECT' => 'entities_id', 'FROM' => self::TABLE, 'WHERE' => ['entities_id' => $chain]]) as $row) {
            $have[(int) $row['entities_id']] = true;
        }
        foreach ($chain as $id) {
            if (isset($have[(int) $id])) {
                return (int) $id;
            }
        }

        return -1;
    }

    /** @return array<string, mixed> settings that apply to an entity */
    public static function get(int $entities_id): array
    {
        if (isset(self::$cache[$entities_id])) {
            return self::$cache[$entities_id];
        }
        $src  = self::source($entities_id);
        $own  = $src >= 0 ? (self::own($src) ?? []) : [];

        return self::$cache[$entities_id] = self::merge(self::defaults(), $own);
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $over
     * @return array<string, mixed>
     */
    private static function merge(array $base, array $over): array
    {
        foreach ($base as $k => $v) {
            if (!array_key_exists($k, $over)) {
                continue;
            }
            if ($k === 'rules' && \is_array($over[$k])) {
                foreach ($v as $rule => $conf) {
                    $o = $over[$k][$rule] ?? null;
                    if (\is_array($o)) {
                        $base[$k][$rule] = [
                            'on'       => (bool) ($o['on'] ?? $conf['on']),
                            'severity' => max(1, min(3, (int) ($o['severity'] ?? $conf['severity']))),
                        ];
                    }
                }
                continue;
            }
            $base[$k] = match (true) {
                \is_bool($v)  => (bool) $over[$k],
                \is_int($v)   => (int) $over[$k],
                \is_array($v) => array_values(array_filter((array) $over[$k], static fn ($x) => $x !== '' && $x !== null)),
                default       => (string) $over[$k],
            };
        }
        $base['itemtypes'] = array_values(array_intersect(self::ASSET_TYPES, (array) $base['itemtypes']));
        $base['states_active'] = array_map('intval', (array) $base['states_active']);
        $base['states_shared'] = array_map('intval', (array) $base['states_shared']);
        $base['states_loan']   = array_map('intval', (array) $base['states_loan']);
        $base['user_days']     = max(0, min(365, (int) $base['user_days']));
        $base['silent_days']   = max(1, min(730, (int) $base['silent_days']));
        $base['max_computers'] = max(1, min(20, (int) $base['max_computers']));
        $base['max_phones']    = max(1, min(20, (int) $base['max_phones']));
        $base['renew_years']   = max(0, min(20, (int) $base['renew_years']));
        $base['renew_ram_gb']  = max(0, min(128, (int) $base['renew_ram_gb']));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $base['esu_until']) !== 1) {
            $base['esu_until'] = '';
        }

        return $base;
    }

    public static function ruleOn(int $entities_id, string $rule): bool
    {
        return (bool) (self::get($entities_id)['rules'][$rule]['on'] ?? false);
    }

    public static function severity(int $entities_id, string $rule): int
    {
        return (int) (self::get($entities_id)['rules'][$rule]['severity'] ?? 2);
    }

    /**
     * Writes settings of an entity: the values given replace those that
     * apply today (own or inherited); the others are kept.
     *
     * @param array<string, mixed> $patch
     */
    private static function write(int $entities_id, array $patch): void
    {
        global $DB;

        $value = array_merge(self::get($entities_id), $patch);
        $DB->updateOrInsert(self::TABLE, [
            'value'    => json_encode($value, JSON_UNESCAPED_UNICODE),
            'users_id' => (int) Session::getLoginUserID(),
            'date_mod' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ], ['entities_id' => $entities_id]);
        self::$cache = [];
    }

    /**
     * Saves the rules and thresholds from the form.
     *
     * @param array<string, mixed> $post
     * @return string[] errors
     */
    public static function save(int $entities_id, array $post): array
    {
        $email = trim((string) ($post['alert_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [__('The address of the alerts is not valid.', 'assetmatch')];
        }
        $rules = [];
        foreach (Rules::all() as $key => $r) {
            $rules[$key] = [
                'on'       => !empty($post['rule_on'][$key]),
                'severity' => max(1, min(3, (int) ($post['rule_severity'][$key] ?? $r['severity']))),
            ];
        }
        $naming = [];
        foreach ((array) ($post['naming_pattern'] ?? []) as $i => $pattern) {
            $pattern = trim((string) $pattern);
            $type    = (string) ($post['naming_type'][$i] ?? '');
            if ($pattern === '' || !\in_array($type, self::ASSET_TYPES, true)) {
                continue;
            }
            if (mb_strlen($pattern) > 120) {
                return [__('A naming pattern is limited to 120 characters.', 'assetmatch')];
            }
            $naming[] = ['itemtype' => $type, 'pattern' => $pattern, 'on' => !empty($post['naming_on'][$i])];
        }
        // The lists of statuses accept 0: the assets without a status.
        $states = static fn ($v): array => array_values(array_unique(array_filter(array_map('intval', array_filter((array) $v, static fn ($x) => is_numeric($x))), static fn (int $i) => $i >= 0)));
        $min = trim((string) ($post['agent_min'] ?? ''));
        if ($min !== '' && preg_match('/^\d+(\.\d+){0,3}$/', $min) !== 1) {
            return [__('The minimum version of GLPI Agent is written like 1.7 or 1.11.2.', 'assetmatch')];
        }
        // 0.5.0: networks of the locations ("10.1.2.0/24" => location).
        $networks = [];
        foreach ((array) ($post['net_cidr'] ?? []) as $i => $cidr) {
            $cidr = trim((string) $cidr);
            $loc  = (int) ($post['net_location'][$i] ?? 0);
            if ($cidr === '' && $loc === 0) {
                continue;
            }
            if (Network::parse($cidr) === null) {
                return [sprintf(__('The network “%s” is not valid: write it like 192.168.10.0/24 or 192.168.10.25.', 'assetmatch'), $cidr)];
            }
            if ($loc <= 0) {
                return [sprintf(__('Choose the location of the network %s.', 'assetmatch'), $cidr)];
            }
            $networks[] = ['cidr' => $cidr, 'location' => $loc];
        }
        $report = [];
        foreach (preg_split('/[\s,;]+/', trim((string) ($post['report_email'] ?? ''))) ?: [] as $m) {
            if ($m === '') {
                continue;
            }
            if (!filter_var($m, FILTER_VALIDATE_EMAIL)) {
                return [sprintf(__('The address %s of the monthly report is not valid.', 'assetmatch'), $m)];
            }
            $report[] = $m;
        }
        $esu = trim((string) ($post['esu_until'] ?? ''));
        if ($esu !== '' && (preg_match('/^\d{4}-\d{2}-\d{2}$/', $esu) !== 1 || strtotime($esu) === false)) {
            return [__('The end date of the Extended Security Updates is not valid.', 'assetmatch')];
        }
        $generic = implode("\n", array_slice(array_values(array_unique(array_filter(array_map(static fn ($x) => mb_substr(trim($x), 0, 64), preg_split('/[\r\n,;]+/', (string) ($post['generic_accounts'] ?? '')) ?: []), static fn ($x) => $x !== ''))), 0, 50));
        self::write($entities_id, [
            'rules'         => $rules,
            'itemtypes'     => array_values(array_intersect(self::ASSET_TYPES, (array) ($post['itemtypes'] ?? []))),
            'user_days'     => max(0, min(365, (int) ($post['user_days'] ?? 30))),
            'silent_days'   => max(1, min(730, (int) ($post['silent_days'] ?? 30))),
            'max_computers' => max(1, min(20, (int) ($post['max_computers'] ?? 1))),
            'max_phones'    => max(1, min(20, (int) ($post['max_phones'] ?? 1))),
            'states_active' => $states($post['states_active'] ?? []),
            'states_shared' => $states($post['states_shared'] ?? []),
            'states_loan'   => $states($post['states_loan'] ?? []),
            'state_recover' => (int) ($post['state_recover'] ?? 0),
            'state_silent'  => (int) ($post['state_silent'] ?? 0),
            'state_nostatus' => max(0, (int) ($post['state_nostatus'] ?? 0)),
            'state_retired' => max(0, (int) ($post['state_retired'] ?? 0)),
            'retire_years'  => max(1, min(20, (int) ($post['retire_years'] ?? 3))),
            'agent_fusion'  => !empty($post['agent_fusion']),
            'agent_min'     => $min,
            'generic_accounts' => $generic,
            'networks'      => $networks,
            'report_email'  => implode(', ', array_unique($report)),
            'auto_users'    => !empty($post['auto_users']),
            'auto_locations' => !empty($post['auto_locations']),
            'esu_until'     => $esu,
            'renew_years'   => max(0, min(20, (int) ($post['renew_years'] ?? 6))),
            'renew_ram_gb'  => max(0, min(128, (int) ($post['renew_ram_gb'] ?? 8))),
            'renew_win11'   => !empty($post['renew_win11']),
            'ignore_accounts' => implode("\n", array_slice(array_values(array_unique(array_filter(array_map(static fn ($x) => mb_strtolower(mb_substr(trim($x), 0, 100)), preg_split('/[\r\n,;]+/', (string) ($post['ignore_accounts'] ?? '')) ?: []), static fn ($x) => $x !== ''))), 0, 50)),
            'loc_from_user' => !empty($post['loc_from_user']),
            'loc_tolerance' => !empty($post['loc_tolerance']),
            'alert_email'   => $email,
            'naming'        => $naming,
            'naming_plain'  => !empty($post['naming_plain']),
        ]);

        return [];
    }

    /**
     * Saves the settings of the handover and return forms.
     *
     * @param array<string, mixed> $post
     * @return string[] errors
     */
    public static function saveForms(int $entities_id, array $post, string $logo = ''): array
    {
        $color = trim((string) ($post['form_color'] ?? '#1C50AE'));
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $color) !== 1) {
            return [__('The colour must be written #RRGGBB.', 'assetmatch')];
        }
        $text = static fn (string $k, int $max): string => mb_substr(trim(str_replace("\r", '', (string) ($post[$k] ?? ''))), 0, $max);
        $patch = [
            'form_company'     => $text('form_company', 150),
            'form_address'     => $text('form_address', 400),
            'form_color'       => strtoupper($color),
            'form_in_title'    => $text('form_in_title', 120),
            'form_out_title'   => $text('form_out_title', 120),
            'form_in_text'     => $text('form_in_text', 4000),
            'form_out_text'    => $text('form_out_text', 4000),
            'form_sign_person' => $text('form_sign_person', 80),
            'form_sign_org'    => $text('form_sign_org', 80),
            'form_footer'      => $text('form_footer', 200),
            'form_attach'      => !empty($post['form_attach']),
        ];
        if ($logo !== '') {
            $patch['form_logo'] = $logo === '-' ? '' : $logo;
        }
        self::write($entities_id, $patch);

        return [];
    }

    /** The entity follows its parent again. */
    public static function reset(int $entities_id): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['entities_id' => $entities_id]);
        self::$cache = [];
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
