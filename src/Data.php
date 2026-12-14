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
 * Reading of the data of GLPI used by the reconciliation: people, computers,
 * phones, SIM cards, lines and locations. Read only.
 */
final class Data
{
    /** Serial numbers given by the makers when the real one is unknown. */
    private const GENERIC_SERIALS = [
        'TO BE FILLED BY O.E.M.', 'DEFAULT STRING', 'SYSTEM SERIAL NUMBER', 'NONE', 'N/A', 'NA', '0', '00000000',
        '0000000000', '123456789', '1234567890', 'CHASSIS SERIAL NUMBER', 'NOT SPECIFIED', 'NOT APPLICABLE', 'UNKNOWN', 'INVALID',
    ];

    /** @var array<int, array<string, mixed>>|null */
    private ?array $users = null;

    /** @var array<string, int>|null login (lower case) => id */
    private ?array $logins = null;

    /** @var array<string, int>|null e-mail (lower case) => id */
    private ?array $emails = null;

    /**
     * 0.4.0 - full names ("first last", "last first", "f last"), normalised
     * => id; 0 when several people share the name.
     *
     * @var array<string, int>|null
     */
    private ?array $names = null;

    /** @var array<int, int>|null location => parent */
    private ?array $locParents = null;

    /** @var array<int, string>|null */
    private ?array $locNames = null;

    /** @var array<int, array{0: int, 1: bool}>|null entity and recursive of each location (0.5.1) */
    private ?array $locEntities = null;

    /** @param int[]|null $entities entities to read (null: all) */
    public function __construct(private readonly ?array $entities = null)
    {
    }

    /** @return array<string, mixed> criteria on the entity of a table */
    private function entityWhere(string $table): array
    {
        return $this->entities === null ? [] : [$table . '.entities_id' => $this->entities ?: [-1]];
    }

    /** @return array<int, array<string, mixed>> users by id (all entities: a person may be in another one) */
    public function users(): array
    {
        global $DB;

        if ($this->users !== null) {
            return $this->users;
        }
        $this->users  = [];
        $this->logins = [];
        $this->emails = [];
        $this->names  = [];
        foreach ($DB->request([
            'SELECT' => ['id', 'name', 'firstname', 'realname', 'is_active', 'is_deleted', 'locations_id', 'entities_id'],
            'FROM'   => 'glpi_users',
        ]) as $u) {
            $id               = (int) $u['id'];
            $this->users[$id] = $u;
            $this->logins[mb_strtolower(trim((string) $u['name']))] ??= $id;
            // Names only for the people still there: a session of a homonym who left is not theirs.
            $first = self::norm((string) $u['firstname']);
            $last  = self::norm((string) $u['realname']);
            if ($first !== '' && $last !== '' && (int) $u['is_active'] === 1 && (int) $u['is_deleted'] === 0) {
                foreach (array_unique([$first . ' ' . $last, $last . ' ' . $first, mb_substr($first, 0, 1) . ' ' . $last, str_replace(' ', '', $first . $last)]) as $k) {
                    $this->names[$k] = isset($this->names[$k]) && $this->names[$k] !== $id ? 0 : $id;
                }
            }
        }
        foreach ($DB->request(['SELECT' => ['users_id', 'email'], 'FROM' => 'glpi_useremails']) as $e) {
            $mail = mb_strtolower(trim((string) $e['email']));
            if ($mail !== '' && isset($this->users[(int) $e['users_id']])) {
                $this->emails[$mail] ??= (int) $e['users_id'];
            }
        }

        return $this->users;
    }

    /** @return array<string, mixed>|null */
    public function user(int $id): ?array
    {
        return $this->users()[$id] ?? null;
    }

    public function userName(int $id): string
    {
        $u = $this->user($id);
        if ($u === null) {
            return $id > 0 ? sprintf(__('User #%d', 'assetmatch'), $id) : '';
        }

        return UserAccess::person((string) $u['firstname'], (string) $u['realname'], (string) $u['name']);
    }

    /** A user still there: active and not deleted. */
    public function userPresent(int $id): bool
    {
        $u = $this->user($id);

        return $u !== null && (int) $u['is_active'] === 1 && (int) $u['is_deleted'] === 0;
    }

    /**
     * GLPI user for the "Contact" sent by the inventory agent:
     * "login", "DOMAIN\login", "login@domain" or an e-mail address, and
     * from 0.4.0 the name of the person ("First Last@computer"). 0 when no
     * user matches.
     */
    public function resolveContact(string $contact): int
    {
        return $this->resolve($contact)['id'];
    }

    /**
     * Same, with how the user was found: login, email or name.
     *
     * @return array{id: int, how: string}
     */
    public function resolve(string $contact): array
    {
        $this->users();
        $c = mb_strtolower(trim($contact));
        if ($c === '') {
            return ['id' => 0, 'how' => ''];
        }
        // Several sessions may be listed: the first one is kept.
        $c = trim((string) preg_split('/[,;]/', $c)[0]);
        if (isset($this->logins[$c])) {
            return ['id' => $this->logins[$c], 'how' => 'login'];
        }
        if (isset($this->emails[$c])) {
            return ['id' => $this->emails[$c], 'how' => 'email'];
        }
        $account = mb_strtolower(self::contactAccount($c));
        if ($account !== '' && isset($this->logins[$account])) {
            return ['id' => $this->logins[$account], 'how' => 'login'];
        }
        // 0.5.0: an account of the person in AccessLife (Active Directory, Microsoft 365...).
        if ($account !== '') {
            $al = Integrations::accountIndex();
            foreach ([$c, $account] as $k) {
                if (!empty($al[$k]) && isset($this->users[$al[$k]])) {
                    return ['id' => $al[$k], 'how' => 'accesslife'];
                }
            }
        }
        $n = self::norm($account);
        if ($n !== '' && str_contains($n, ' ') && !empty($this->names[$n])) {
            return ['id' => $this->names[$n], 'how' => 'name'];
        }
        if ($n !== '' && !str_contains($n, ' ') && mb_strlen($n) >= 6 && !empty($this->names[$n])) {
            return ['id' => $this->names[$n], 'how' => 'name'];
        }

        return ['id' => 0, 'how' => ''];
    }

    /**
     * Account of the session, without the domain or the computer:
     * "DOMAIN\login" → login, "First Last@COMPUTER" → First Last.
     */
    public static function contactAccount(string $contact): string
    {
        $c = trim((string) preg_split('/[,;]/', trim($contact))[0]);
        if (str_contains($c, '\\')) {
            $c = substr($c, strrpos($c, '\\') + 1);
        }
        if (str_contains($c, '@')) {
            $c = substr($c, 0, strpos($c, '@'));
        }

        return trim($c);
    }

    /** Lower case, without accents, separators turned into single spaces. */
    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        if ($s === '') {
            return '';
        }
        if (\function_exists('transliterator_transliterate')) {
            $s = (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $s);
        } else {
            $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'ñ' => 'n', 'œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss']);
        }

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($s)));
    }

    /**
     * The account is a generic one of the settings (Utilisateur, Admin...):
     * nobody can be identified from it.
     *
     * @param array<string, mixed> $s settings of the entity
     */
    public static function isGeneric(string $account, array $s): bool
    {
        $n = self::norm($account);
        if ($n === '') {
            return false;
        }
        foreach (Settings::genericAccounts($s) as $g) {
            if ($n === self::norm($g)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Computers or phones not deleted, with their last contact with the agent.
     *
     * @return array<int, array<string, mixed>>
     */
    public function assets(string $itemtype, array $extra = []): array
    {
        global $DB;

        if (!\in_array($itemtype, Settings::ASSET_TYPES, true)) {
            return [];
        }
        $table = getTableForItemType($itemtype);
        $rows  = [];
        foreach ($DB->request([
            'SELECT' => [$table . '.id', $table . '.name', $table . '.entities_id', $table . '.serial', $table . '.otherserial',
                $table . '.users_id', $table . '.contact', $table . '.locations_id', $table . '.states_id', $table . '.is_dynamic',
                $table . '.last_inventory_update', $table . '.date_creation'],
            'FROM'   => $table,
            'WHERE'  => [$table . '.is_deleted' => 0, $table . '.is_template' => 0] + $this->entityWhere($table) + $extra,
        ]) as $r) {
            $r['itemtype']        = $itemtype;
            $r['last_contact']    = null;
            $r['agent_family']    = '';
            $r['agent_version']   = '';
            $r['agent_label']     = '';
            // 0.11.0: name of the agent and its deployment module.
            $r['agent_name']      = '';
            $r['agent_deploy']    = null;
            $rows[(int) $r['id']] = $r;
        }
        if ($rows !== [] && $DB->tableExists('glpi_agents')) {
            foreach (array_chunk(array_keys($rows), 1000) as $chunk) {
                foreach ($DB->request(['SELECT' => ['items_id', 'last_contact', 'useragent', 'version', 'name', 'use_module_package_deployment'], 'FROM' => 'glpi_agents', 'WHERE' => ['itemtype' => $itemtype, 'items_id' => $chunk]]) as $a) {
                    $id = (int) $a['items_id'];
                    // Several agents on one asset: the one heard last.
                    if (isset($rows[$id]) && ($rows[$id]['agent_family'] === '' || (string) $a['last_contact'] > (string) $rows[$id]['last_contact'])) {
                        if ((string) $a['last_contact'] > (string) $rows[$id]['last_contact']) {
                            $rows[$id]['last_contact'] = $a['last_contact'];
                        }
                        $info = Agent::info((string) $a['useragent'], (string) $a['version']);
                        $rows[$id]['agent_family']  = $info['family'] !== '' ? $info['family'] : Agent::OTHER;
                        $rows[$id]['agent_version'] = $info['version'];
                        $rows[$id]['agent_label']   = $info['label'] !== '' ? $info['label'] : Agent::familyName(Agent::OTHER);
                        $rows[$id]['agent_name']    = (string) $a['name'];
                        $rows[$id]['agent_deploy']  = (int) $a['use_module_package_deployment'];
                    }
                }
            }
        }
        foreach ($rows as &$r) {
            $res             = $this->resolve((string) $r['contact']);
            $r['detected']   = $res['id'];
            $r['detected_how'] = $res['how'];
            $r['seen']       = max((string) $r['last_inventory_update'], (string) $r['last_contact']);
        }
        unset($r);

        return $rows;
    }

    /**
     * 0.6.0 - Hardware of the assets: system (name, version, kernel), memory in
     * MB, and the date that gives their age (purchase, else use, else the
     * creation of the form) with the end of their warranty.
     *
     * @param array<int, array<string, mixed>> $rows assets of the type (from assets())
     * @return array<int, array{os_name: string, os_version: string, os_kernel: string, ram_mb: int, cpu: string, date: string, warranty_end: string}>
     */
    /**
     * 0.11.0 - Inventory agents installed on the computers, from their list
     * of the programs: FusionInventory Agent and GLPI Agent, with their name
     * and version.
     *
     * @param list<int> $ids
     * @return array<int, array{fusion: string, glpi: string}>
     */
    public function agentPrograms(array $ids): array
    {
        global $DB;

        $out = [];
        if ($ids === [] || !$DB->tableExists('glpi_items_softwareversions')) {
            return $out;
        }
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach ($DB->request([
                'SELECT'     => ['iv.items_id', 's.name AS software', 'v.name AS version'],
                'FROM'       => 'glpi_items_softwareversions AS iv',
                'INNER JOIN' => [
                    'glpi_softwareversions AS v' => ['ON' => ['iv' => 'softwareversions_id', 'v' => 'id']],
                    'glpi_softwares AS s'        => ['ON' => ['v' => 'softwares_id', 's' => 'id']],
                ],
                'WHERE'      => [
                    'iv.itemtype'   => 'Computer',
                    'iv.items_id'   => $chunk,
                    'iv.is_deleted' => 0,
                    'OR'            => [
                        ['s.name' => ['LIKE', 'FusionInventory%Agent%']],
                        ['s.name' => ['LIKE', 'GLPI Agent%']],
                        ['s.name' => ['LIKE', 'GLPI-Agent%']],
                    ],
                ],
            ]) as $r) {
                $id   = (int) $r['items_id'];
                $kind = stripos((string) $r['software'], 'fusion') === 0 ? 'fusion' : 'glpi';
                $out[$id] ??= ['fusion' => '', 'glpi' => ''];
                $out[$id][$kind] = trim((string) $r['software'] . ((string) $r['version'] !== '' && stripos((string) $r['software'], (string) $r['version']) === false ? ' ' . $r['version'] : ''));
            }
        }

        return $out;
    }

    public function hardware(string $itemtype, array $rows): array
    {
        global $DB;

        $out = [];
        foreach ($rows as $id => $r) {
            $out[(int) $id] = ['os_name' => '', 'os_version' => '', 'os_kernel' => '', 'ram_mb' => 0, 'cpu' => '', 'date' => (string) ($r['date_creation'] ?? ''), 'warranty_end' => ''];
        }
        foreach (array_chunk(array_keys($out), 1000) as $chunk) {
            if ($DB->tableExists('glpi_items_operatingsystems')) {
                foreach ($DB->request([
                    'SELECT'    => ['ios.items_id', 'os.name AS os_name', 'osv.name AS os_version', 'osk.name AS os_kernel'],
                    'FROM'      => 'glpi_items_operatingsystems AS ios',
                    'LEFT JOIN' => [
                        'glpi_operatingsystems AS os'                => ['ON' => ['ios' => 'operatingsystems_id', 'os' => 'id']],
                        'glpi_operatingsystemversions AS osv'        => ['ON' => ['ios' => 'operatingsystemversions_id', 'osv' => 'id']],
                        'glpi_operatingsystemkernelversions AS osk'  => ['ON' => ['ios' => 'operatingsystemkernelversions_id', 'osk' => 'id']],
                    ],
                    'WHERE'     => ['ios.itemtype' => $itemtype, 'ios.items_id' => $chunk, 'ios.is_deleted' => 0],
                ]) as $r) {
                    $id = (int) $r['items_id'];
                    // Several systems on one asset: the first one named.
                    if ($out[$id]['os_name'] === '') {
                        $out[$id]['os_name']    = (string) $r['os_name'];
                        $out[$id]['os_version'] = (string) $r['os_version'];
                        $out[$id]['os_kernel']  = (string) $r['os_kernel'];
                    }
                }
            }
            if ($DB->tableExists('glpi_items_devicememories')) {
                foreach ($DB->request([
                    'SELECT' => ['items_id', 'SUM' => 'size AS total'],
                    'FROM'   => 'glpi_items_devicememories',
                    'WHERE'  => ['itemtype' => $itemtype, 'items_id' => $chunk, 'is_deleted' => 0],
                    'GROUPBY' => 'items_id',
                ]) as $r) {
                    $out[(int) $r['items_id']]['ram_mb'] = (int) $r['total'];
                }
            }
            // 0.7.0: processor (the first one), for Windows 11.
            if ($DB->tableExists('glpi_items_deviceprocessors')) {
                foreach ($DB->request([
                    'SELECT'    => ['idp.items_id', 'dp.designation'],
                    'FROM'      => 'glpi_items_deviceprocessors AS idp',
                    'LEFT JOIN' => ['glpi_deviceprocessors AS dp' => ['ON' => ['idp' => 'deviceprocessors_id', 'dp' => 'id']]],
                    'WHERE'     => ['idp.itemtype' => $itemtype, 'idp.items_id' => $chunk, 'idp.is_deleted' => 0],
                    'ORDER'     => 'idp.id',
                ]) as $r) {
                    $id = (int) $r['items_id'];
                    if ($out[$id]['cpu'] === '') {
                        $out[$id]['cpu'] = (string) $r['designation'];
                    }
                }
            }
            foreach ($DB->request(['SELECT' => ['items_id', 'buy_date', 'use_date', 'warranty_date', 'warranty_duration'], 'FROM' => 'glpi_infocoms', 'WHERE' => ['itemtype' => $itemtype, 'items_id' => $chunk]]) as $r) {
                $id   = (int) $r['items_id'];
                $date = (string) ($r['buy_date'] ?? '') ?: (string) ($r['use_date'] ?? '');
                if ($date !== '') {
                    $out[$id]['date'] = $date;
                }
                if (!empty($r['warranty_date']) && (int) $r['warranty_duration'] > 0) {
                    $out[$id]['warranty_end'] = date('Y-m-d', strtotime((string) $r['warranty_date'] . ' +' . (int) $r['warranty_duration'] . ' months'));
                }
            }
        }

        return $out;
    }

    /**
     * 0.5.0 - IPv4 addresses of assets: those of their network ports (from
     * the inventory) and the one the server sees for their agent.
     *
     * @param int[] $ids
     * @return array<int, list<string>>
     */
    public function ips(string $itemtype, array $ids): array
    {
        global $DB;

        $out = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach ($DB->request([
                'SELECT' => ['mainitems_id', 'name'],
                'FROM'   => 'glpi_ipaddresses',
                'WHERE'  => ['mainitemtype' => $itemtype, 'mainitems_id' => $chunk, 'version' => 4, 'is_deleted' => 0],
            ]) as $r) {
                $ip = (string) $r['name'];
                if ($ip !== '' && !str_starts_with($ip, '127.') && !str_starts_with($ip, '169.254.')) {
                    $out[(int) $r['mainitems_id']][] = $ip;
                }
            }
            if ($DB->tableExists('glpi_agents')) {
                foreach ($DB->request(['SELECT' => ['items_id', 'remote_addr'], 'FROM' => 'glpi_agents', 'WHERE' => ['itemtype' => $itemtype, 'items_id' => $chunk]]) as $r) {
                    $ip = trim((string) $r['remote_addr']);
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                        $out[(int) $r['items_id']][] = $ip;
                    }
                }
            }
        }
        foreach ($out as &$l) {
            $l = array_values(array_unique($l));
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> SIM cards (components) not deleted */
    public function sims(array $extra = []): array
    {
        global $DB;

        $t    = 'glpi_items_devicesimcards';
        $rows = [];
        foreach ($DB->request([
            'SELECT' => ['id', 'itemtype', 'items_id', 'lines_id', 'users_id', 'entities_id', 'serial', 'states_id', 'locations_id'],
            'FROM'   => $t,
            'WHERE'  => [$t . '.is_deleted' => 0] + $this->entityWhere($t) + $extra,
        ]) as $r) {
            $rows[(int) $r['id']] = $r;
        }

        return $rows;
    }

    /** @return array<int, array<string, mixed>> lines not deleted */
    public function lines(array $extra = []): array
    {
        global $DB;

        $t    = 'glpi_lines';
        $rows = [];
        foreach ($DB->request([
            'SELECT' => ['id', 'name', 'caller_num', 'users_id', 'entities_id', 'states_id', 'locations_id', 'lineoperators_id'],
            'FROM'   => $t,
            'WHERE'  => [$t . '.is_deleted' => 0] + $this->entityWhere($t) + $extra,
        ]) as $r) {
            $rows[(int) $r['id']] = $r;
        }

        return $rows;
    }

    private function loadLocations(): void
    {
        global $DB;

        if ($this->locParents !== null) {
            return;
        }
        $this->locParents  = [];
        $this->locNames    = [];
        $this->locEntities = [];
        foreach ($DB->request(['SELECT' => ['id', 'locations_id', 'completename', 'entities_id', 'is_recursive'], 'FROM' => 'glpi_locations']) as $l) {
            $this->locParents[(int) $l['id']]  = (int) $l['locations_id'];
            $this->locNames[(int) $l['id']]    = (string) $l['completename'];
            $this->locEntities[(int) $l['id']] = [(int) $l['entities_id'], (int) $l['is_recursive'] === 1];
        }
    }

    /** 0.5.1 - Name of a location to compare: no case, no accents, single spaces. */
    public static function locationKey(string $name): string
    {
        return self::norm(preg_replace('/\s+/u', ' ', trim($name)) ?? '');
    }

    /**
     * 0.5.1 - Two locations are the same place: the same location, one
     * inside the other, or two locations of GLPI with the same full name
     * (a location created twice, often in two entities).
     */
    public function sameLocation(int $a, int $b): bool
    {
        if ($a <= 0 || $b <= 0) {
            return false;
        }
        if ($a === $b || $this->locationsRelated($a, $b)) {
            return true;
        }
        $na = self::locationKey($this->locationName($a));

        return $na !== '' && $na === self::locationKey($this->locationName($b));
    }

    /** 0.5.1 - Two different locations of GLPI with the same full name. */
    public function sameLocationName(int $a, int $b): bool
    {
        if ($a <= 0 || $b <= 0 || $a === $b) {
            return false;
        }
        $na = self::locationKey($this->locationName($a));

        return $na !== '' && $na === self::locationKey($this->locationName($b));
    }

    /**
     * 0.5.1 - Locations of GLPI by id: full name, entity, recursive.
     *
     * @return array<int, array{name: string, entities_id: int, is_recursive: bool}>
     */
    public function allLocations(): array
    {
        $this->loadLocations();
        $out = [];
        foreach ($this->locNames as $id => $name) {
            $out[$id] = ['name' => $name, 'entities_id' => $this->locEntities[$id][0] ?? 0, 'is_recursive' => $this->locEntities[$id][1] ?? false];
        }

        return $out;
    }

    public function locationName(int $id): string
    {
        $this->loadLocations();

        return $this->locNames[$id] ?? '';
    }

    /** Name of the location alone, without its parents. */
    public function locationShort(int $id): string
    {
        $full = $this->locationName($id);
        $pos  = strrpos($full, ' > ');

        return $pos === false ? $full : substr($full, $pos + 3);
    }

    /** One location is the other, or contains it. */
    public function locationsRelated(int $a, int $b): bool
    {
        $this->loadLocations();

        return $this->isUnder($a, $b) || $this->isUnder($b, $a);
    }

    private function isUnder(int $child, int $parent): bool
    {
        $seen = 0;
        while ($child > 0 && $seen++ < 50) {
            if ($child === $parent) {
                return true;
            }
            $child = $this->locParents[$child] ?? 0;
        }

        return false;
    }

    /** Serial number kept for the comparisons ('' when unusable). */
    public static function serialKey(?string $serial): string
    {
        $s = mb_strtoupper(trim((string) $serial));
        if (mb_strlen($s) < 4 || \in_array($s, self::GENERIC_SERIALS, true) || preg_match('/^(.)\1+$/u', $s) === 1) {
            return '';
        }

        return $s;
    }

    /** @var array<int, string>|null */
    private static ?array $states = null;

    /** @return array<int, string> statuses of GLPI */
    public static function states(): array
    {
        global $DB;

        if (self::$states !== null) {
            return self::$states;
        }
        $list = [];
        foreach ($DB->request(['SELECT' => ['id', 'completename'], 'FROM' => 'glpi_states', 'ORDER' => 'completename']) as $s) {
            $list[(int) $s['id']] = (string) $s['completename'];
        }

        return self::$states = $list;
    }

    /**
     * 0.5.0 - Locations visible from an entity (its own, and those of its
     * parents shared with the sub-entities).
     *
     * @return array<int, string>
     */
    public static function locationList(int $entity): array
    {
        global $DB;

        $list = [];
        foreach ($DB->request([
            'SELECT' => ['id', 'completename'],
            'FROM'   => 'glpi_locations',
            'WHERE'  => getEntitiesRestrictCriteria('glpi_locations', '', $entity, true),
            'ORDER'  => 'completename',
        ]) as $l) {
            $list[(int) $l['id']] = (string) $l['completename'];
        }

        return $list;
    }

    public static function stateName(int $id): string
    {
        return $id > 0 ? (self::states()[$id] ?? '') : '';
    }

    /** Address of the form of an item. */
    public static function formUrl(string $itemtype, int $id): string
    {
        if ($id <= 0 || !class_exists($itemtype) || !is_a($itemtype, \CommonDBTM::class, true)) {
            return '';
        }

        return $itemtype::getFormURLWithID($id);
    }

    public static function typeName(string $itemtype): string
    {
        return match ($itemtype) {
            'Computer'           => __('Computer', 'assetmatch'),
            'Phone'              => __('Phone', 'assetmatch'),
            'Line'               => __('Line', 'assetmatch'),
            'Item_DeviceSimcard' => __('SIM card', 'assetmatch'),
            'User'               => __('Person', 'assetmatch'),
            'MdmDevice'          => __('MDM device', 'assetmatch'),
            'Location'           => __('Location', 'assetmatch'),
            default              => $itemtype,
        };
    }

    public static function typeIcon(string $itemtype): string
    {
        return match ($itemtype) {
            'Computer'           => 'ti ti-device-laptop',
            'Phone'              => 'ti ti-device-mobile',
            'Line'               => 'ti ti-phone',
            'Item_DeviceSimcard' => 'ti ti-device-sim',
            'User'               => 'ti ti-user',
            'MdmDevice'          => 'ti ti-device-mobile-cog',
            'Location'           => 'ti ti-map-pin',
            default              => 'ti ti-box',
        };
    }
}
