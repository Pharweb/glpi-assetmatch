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
 * 0.4.1 - GLPI accounts that are not a person (ANIMATION, ATELIER, Accueil,
 * union, administrator...). A shared account keeps its assets, but is left
 * out of the rule "Several assets of the same type" and of the proposals.
 * The list is kept in the settings of the plugin (glpi_configs).
 */
final class Shared
{
    private const KEY = 'shared_users';

    /** @var array<int, true>|null */
    private static ?array $ids = null;

    /** @return array<int, true> ids of the shared accounts */
    public static function ids(): array
    {
        if (self::$ids !== null) {
            return self::$ids;
        }
        $v = json_decode((string) (\Config::getConfigurationValues(Integrations::CONTEXT, [self::KEY])[self::KEY] ?? '[]'), true);

        return self::$ids = array_fill_keys(array_values(array_filter(array_map('intval', \is_array($v) ? $v : []), static fn (int $i) => $i > 0)), true);
    }

    public static function is(int $users_id): bool
    {
        return isset(self::ids()[$users_id]);
    }

    public static function set(int $users_id, bool $shared): void
    {
        $ids = self::ids();
        if ($shared) {
            $ids[$users_id] = true;
        } else {
            unset($ids[$users_id]);
        }
        ksort($ids);
        \Config::setConfigurationValues(Integrations::CONTEXT, [self::KEY => json_encode(array_keys($ids))]);
        self::$ids = $ids;
    }

    /**
     * The account looks like a shared one: no first name, a last name that
     * is also the name of an entity, or a generic name (accueil, atelier...).
     *
     * @param array<string, mixed> $u row of glpi_users
     * @param array<string, true> $entityNames normalised names of the entities
     */
    public static function likely(array $u, array $entityNames): bool
    {
        $first = Data::norm((string) ($u['firstname'] ?? ''));
        $last  = Data::norm((string) ($u['realname'] ?? ''));
        $login = Data::norm((string) ($u['name'] ?? ''));
        if ($last !== '' && isset($entityNames[$last])) {
            return true;
        }
        if ($first === '' || $last === '' || $first === $last) {
            return true;
        }
        foreach (['accueil', 'atelier', 'ateliers', 'animation', 'administrateur', 'admin', 'secretariat', 'direction', 'reunion', 'formation', 'stagiaire', 'pret', 'teletravail', 'cfdt', 'cgt', 'cse', 'infirmerie', 'standard', 'service', 'bureau', 'salle'] as $w) {
            if ($first === $w || $last === $w || $login === $w || str_starts_with($first . ' ', $w . ' ')) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, true> normalised names of all the entities (last part of their name) */
    public static function entityNames(): array
    {
        global $DB;

        static $names = null;
        if ($names !== null) {
            return $names;
        }
        $names = [];
        foreach ($DB->request(['SELECT' => ['name'], 'FROM' => 'glpi_entities']) as $e) {
            $n = Data::norm((string) $e['name']);
            if (mb_strlen(str_replace(' ', '', $n)) >= 3) {
                $names[$n] = true;
            }
        }

        return $names;
    }

    /** A user purged from GLPI leaves the list. */
    public static function purgeUser(int $users_id): void
    {
        if (self::is($users_id)) {
            self::set($users_id, false);
        }
    }
}
