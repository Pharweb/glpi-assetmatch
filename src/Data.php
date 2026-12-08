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

    /** @var array<int, int>|null location => parent */
    private ?array $locParents = null;

    /** @var array<int, string>|null */
    private ?array $locNames = null;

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
        foreach ($DB->request([
            'SELECT' => ['id', 'name', 'firstname', 'realname', 'is_active', 'is_deleted', 'locations_id', 'entities_id'],
            'FROM'   => 'glpi_users',
        ]) as $u) {
            $id               = (int) $u['id'];
            $this->users[$id] = $u;
            $this->logins[mb_strtolower(trim((string) $u['name']))] ??= $id;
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
     * "login", "DOMAIN\login", "login@domain" or an e-mail address. 0 when
     * no user matches.
     */
    public function resolveContact(string $contact): int
    {
        $this->users();
        $c = mb_strtolower(trim($contact));
        if ($c === '') {
            return 0;
        }
        // Several sessions may be listed: the first one is kept.
        $c = trim((string) preg_split('/[,;]/', $c)[0]);
        if (isset($this->logins[$c])) {
            return $this->logins[$c];
        }
        if (isset($this->emails[$c])) {
            return $this->emails[$c];
        }
        if (str_contains($c, '\\')) {
            $c = substr($c, strrpos($c, '\\') + 1);
            if (isset($this->logins[$c])) {
                return $this->logins[$c];
            }
        }
        if (str_contains($c, '@')) {
            $local = substr($c, 0, strpos($c, '@'));
            if (isset($this->logins[$local])) {
                return $this->logins[$local];
            }
        }

        return 0;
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
            $rows[(int) $r['id']] = $r;
        }
        if ($rows !== [] && $DB->tableExists('glpi_agents')) {
            foreach ($DB->request(['SELECT' => ['items_id', 'last_contact'], 'FROM' => 'glpi_agents', 'WHERE' => ['itemtype' => $itemtype, 'items_id' => array_keys($rows)]]) as $a) {
                $id = (int) $a['items_id'];
                if (isset($rows[$id]) && (string) $a['last_contact'] > (string) $rows[$id]['last_contact']) {
                    $rows[$id]['last_contact'] = $a['last_contact'];
                }
            }
        }
        foreach ($rows as &$r) {
            $r['detected'] = $this->resolveContact((string) $r['contact']);
            $r['seen']     = max((string) $r['last_inventory_update'], (string) $r['last_contact']);
        }
        unset($r);

        return $rows;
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
        $this->locParents = [];
        $this->locNames   = [];
        foreach ($DB->request(['SELECT' => ['id', 'locations_id', 'completename'], 'FROM' => 'glpi_locations']) as $l) {
            $this->locParents[(int) $l['id']] = (int) $l['locations_id'];
            $this->locNames[(int) $l['id']]   = (string) $l['completename'];
        }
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
            default              => 'ti ti-box',
        };
    }
}
