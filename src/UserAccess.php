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

use Glpi\DBAL\QuerySubQuery;
use Session;
use User;

/**
 * Accesses by person, as in the other plugins of the range: a level
 * given to one person replaces, for them, the one of their GLPI profile on
 * the right of the plugin (none, read, write), including to take an access
 * away. It is written into the rights of the session at each page.
 */
final class UserAccess
{
    public const TABLE = 'glpi_plugin_assetmatch_useraccesses';

    public const NONE  = 0;
    public const READ  = 1;
    public const WRITE = 2;

    /** Part of the plugin: one, the right of the plugin. */
    public const PART = 'assetmatch';

    /** Bits of the right of the plugin for a level. */
    public static function bits(int $level): int
    {
        return match (true) {
            $level >= self::WRITE => READ | UPDATE,
            $level >= self::READ  => READ,
            default               => 0,
        };
    }

    public static function levelOfBits(int $bits): int
    {
        if (($bits & UPDATE) !== 0) {
            return self::WRITE;
        }

        return ($bits & READ) !== 0 ? self::READ : self::NONE;
    }

    /** Level of the current user, after the accesses by person. */
    public static function level(): int
    {
        return self::levelOfBits((int) ($_SESSION['glpiactiveprofile'][Menu::RIGHT] ?? 0));
    }

    /** Level of the current user through their profile alone. */
    public static function profileLevel(): int
    {
        return self::levelOfBits(self::profileBits((int) ($_SESSION['glpiactiveprofile']['id'] ?? 0)));
    }

    public static function isProfileAdmin(): bool
    {
        return Session::haveRight(\Profile::$rightname, UPDATE);
    }

    /** May give or change the accesses by person. */
    public static function canManage(): bool
    {
        return self::level() >= self::WRITE || self::isProfileAdmin() || Session::haveRight('config', UPDATE);
    }

    private static function profileBits(int $profiles_id): int
    {
        global $DB;

        $row = $DB->request(['SELECT' => 'rights', 'FROM' => 'glpi_profilerights', 'WHERE' => ['profiles_id' => $profiles_id, 'name' => Menu::RIGHT], 'LIMIT' => 1])->current();

        return $row ? (int) $row['rights'] : 0;
    }

    /** Level given to a person, or null when their profile decides. */
    public static function levelOf(int $users_id): ?int
    {
        global $DB;

        if ($users_id <= 0 || !$DB->tableExists(self::TABLE)) {
            return null;
        }
        $row = $DB->request(['SELECT' => 'level', 'FROM' => self::TABLE, 'WHERE' => ['users_id' => $users_id, 'part' => self::PART], 'LIMIT' => 1])->current();

        return $row ? (int) $row['level'] : null;
    }

    /** Writes the right of the plugin into the active profile of the session. */
    public static function applyToSession(): void
    {
        $users_id = (int) Session::getLoginUserID();
        if ($users_id <= 0 || !isset($_SESSION['glpiactiveprofile']['id'])) {
            return;
        }
        $base  = self::profileBits((int) $_SESSION['glpiactiveprofile']['id']);
        $level = self::levelOf($users_id);
        $value = $level === null ? $base : (($base & ~(READ | UPDATE)) | self::bits($level));
        if ((int) ($_SESSION['glpiactiveprofile'][Menu::RIGHT] ?? -1) !== $value) {
            $_SESSION['glpiactiveprofile'][Menu::RIGHT] = $value;
            // The menu is kept in the session: built again with the new right.
            unset($_SESSION['glpimenu']);
        }
    }

    public static function onChangeProfile(): void
    {
        self::applyToSession();
    }

    /**
     * Rules: nobody gives more than they have (except those who change the
     * GLPI profiles), and the person who manages the accesses cannot take
     * away their own right to do it.
     *
     * @return string[]
     */
    public static function check(int $users_id, ?int $level): array
    {
        if ($level !== null && !in_array($level, [self::NONE, self::READ, self::WRITE], true)) {
            return [__('Unknown level.', 'assetmatch')];
        }
        $admin = self::isProfileAdmin() || Session::haveRight('config', UPDATE);
        if (!$admin && $level !== null && $level > self::level()) {
            return [__('You cannot give more than your own access.', 'assetmatch')];
        }
        if (!$admin && $users_id === (int) Session::getLoginUserID() && ($level ?? self::profileLevel()) < self::WRITE) {
            return [__('You cannot remove your own write access: you could no longer manage the accesses.', 'assetmatch')];
        }

        return [];
    }

    /**
     * Sets the level of a person (null: their profile decides again).
     *
     * @return string[] errors (nothing saved when there are some)
     */
    public static function save(int $users_id, ?int $level): array
    {
        global $DB;

        $user = new User();
        if ($users_id <= 0 || !$user->getFromDB($users_id)) {
            return [__('Choose a person.', 'assetmatch')];
        }
        if (!self::isVisible($users_id)) {
            return [__('This person is not a user of the active entities.', 'assetmatch')];
        }
        $errors = self::check($users_id, $level);
        if ($errors !== []) {
            return $errors;
        }
        if ($level === null) {
            $DB->delete(self::TABLE, ['users_id' => $users_id, 'part' => self::PART]);

            return [];
        }
        $DB->updateOrInsert(self::TABLE, [
            'level'           => $level,
            'users_id_editor' => (int) Session::getLoginUserID(),
            'date_mod'        => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ], ['users_id' => $users_id, 'part' => self::PART]);

        return [];
    }

    /** Removes the accesses of a user deleted from GLPI. */
    public static function purgeUser(int $users_id): void
    {
        global $DB;

        if ($DB->tableExists(self::TABLE)) {
            $DB->delete(self::TABLE, ['users_id' => $users_id]);
        }
    }

    /** Name of a person: "First-name LAST-NAME", or the login. */
    public static function person(string $firstname, string $realname, string $login): string
    {
        $first = trim($firstname);
        $last  = trim($realname);
        if ($first === '' && $last === '') {
            return $login;
        }

        return trim(mb_convert_case(mb_strtolower($first, 'UTF-8'), MB_CASE_TITLE, 'UTF-8') . ' ' . mb_strtoupper($last, 'UTF-8'));
    }

    /**
     * People with an access, sorted by name (users of the active entities).
     *
     * @return list<array{users_id: int, name: string, login: string, is_active: bool, level: int, profile: int, editor: string, date: string}>
     */
    public static function all(): array
    {
        global $DB;

        $rows = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['part' => self::PART, 'users_id' => self::visibleSubQuery()]]) as $row) {
            $rows[(int) $row['users_id']] = $row;
        }
        if ($rows === []) {
            return [];
        }
        $ids   = array_values(array_unique(array_merge(array_keys($rows), array_filter(array_map(static fn ($r): int => (int) $r['users_id_editor'], $rows)))));
        $users = [];
        foreach ($DB->request(['SELECT' => ['id', 'name', 'realname', 'firstname', 'is_active'], 'FROM' => 'glpi_users', 'WHERE' => ['id' => $ids]]) as $u) {
            $users[(int) $u['id']] = $u;
        }
        $list = [];
        foreach ($rows as $id => $row) {
            $u = $users[$id] ?? null;
            $e = $users[(int) $row['users_id_editor']] ?? null;
            $list[] = [
                'users_id'  => $id,
                'name'      => $u ? self::person((string) $u['firstname'], (string) $u['realname'], (string) $u['name']) : sprintf(__('User #%d', 'assetmatch'), $id),
                'login'     => $u ? (string) $u['name'] : '',
                'is_active' => $u ? (bool) $u['is_active'] : false,
                'level'     => (int) $row['level'],
                'editor'    => $e ? self::person((string) $e['firstname'], (string) $e['realname'], (string) $e['name']) : '',
                'date'      => (string) \Html::convDateTime((string) $row['date_mod']),
            ];
        }
        usort($list, static fn (array $a, array $b): int => mb_strtolower($a['name']) <=> mb_strtolower($b['name']));

        return $list;
    }

    /**
     * GLPI profiles that open the plugin, with their level.
     *
     * @return list<array{id: int, name: string, users: int, level: int, url: string}>
     */
    public static function profiles(): array
    {
        global $DB;

        $levels = [];
        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => Menu::RIGHT]]) as $row) {
            $levels[(int) $row['profiles_id']] = self::levelOfBits((int) $row['rights']);
        }
        $counts = [];
        foreach ($DB->request(['SELECT' => ['profiles_id', 'users_id'], 'FROM' => 'glpi_profiles_users']) as $row) {
            $counts[(int) $row['profiles_id']][(int) $row['users_id']] = true;
        }
        $list = [];
        foreach ($DB->request(['SELECT' => ['id', 'name'], 'FROM' => 'glpi_profiles', 'ORDER' => 'name']) as $row) {
            $level = $levels[(int) $row['id']] ?? self::NONE;
            if ($level === self::NONE) {
                continue;
            }
            $list[] = [
                'id'    => (int) $row['id'],
                'name'  => (string) $row['name'],
                'users' => count($counts[(int) $row['id']] ?? []),
                'level' => $level,
                'url'   => \Profile::getFormURLWithID((int) $row['id']) . '&forcetab=' . rawurlencode(Profile::class . '$1'),
            ];
        }

        return $list;
    }

    /** Users holding a profile in the active entities. */
    private static function visibleSubQuery(): QuerySubQuery
    {
        return new QuerySubQuery([
            'SELECT'   => 'users_id',
            'DISTINCT' => true,
            'FROM'     => 'glpi_profiles_users',
            'WHERE'    => getEntitiesRestrictCriteria('glpi_profiles_users', '', '', true),
        ]);
    }

    public static function isVisible(int $users_id): bool
    {
        return $users_id > 0 && countElementsInTable('glpi_profiles_users', ['users_id' => $users_id] + getEntitiesRestrictCriteria('glpi_profiles_users', '', '', true)) > 0;
    }
}
