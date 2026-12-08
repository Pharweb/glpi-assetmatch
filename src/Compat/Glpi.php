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

namespace GlpiPlugin\Assetmatch\Compat;

/**
 * Differences between the versions of GLPI the plugin runs on (11, 12).
 */
final class Glpi
{
    private static ?bool $typed = null;

    /**
     * GLPI 12 gives native types to the properties of its base classes
     * (string $rightname, bool $dohistory...), GLPI 11 does not. PHP refuses
     * a redeclaration that differs from the parent, so each class of the
     * plugin declares them in a small base class written for both cases.
     */
    public static function typedProperties(): bool
    {
        return self::$typed ??= (new \ReflectionProperty(\CommonGLPI::class, 'rightname'))->hasType();
    }

    /**
     * Address of the plugin: "/plugins/assetmatch", after the root of GLPI
     * when $full (plugins are always served under /plugins/ since GLPI 11).
     */
    public static function webDir(bool $full = true): string
    {
        global $CFG_GLPI;

        return ($full ? (string) ($CFG_GLPI['root_doc'] ?? '') : '') . '/plugins/assetmatch';
    }

    /**
     * Folder of the files of the plugin (backups, reports), outside the
     * web root: GLPI_PLUGIN_DOC_DIR/assetmatch.
     */
    public static function filesDir(): string
    {
        return GLPI_PLUGIN_DOC_DIR . '/assetmatch';
    }
}
