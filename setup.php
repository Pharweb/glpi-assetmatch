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

use Glpi\Plugin\Hooks;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;
use GlpiPlugin\Assetmatch\Profile;
use GlpiPlugin\Assetmatch\Tab;
use GlpiPlugin\Assetmatch\UserAccess;

define('PLUGIN_ASSETMATCH_VERSION', '0.10.2');

// Minimal GLPI version, inclusive
define('PLUGIN_ASSETMATCH_MIN_GLPI_VERSION', '11.0.0');

// Maximum GLPI version, exclusive
define('PLUGIN_ASSETMATCH_MAX_GLPI_VERSION', '12.0.99');

/**
 * Init hooks of the plugin.
 */
function plugin_init_assetmatch(): void
{
    global $PLUGIN_HOOKS;

    // Buttons that save a long form stay visible at the bottom of the window (pages of the plugin).
    $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['assetmatch'][] = 'js/pw-sticky.js';
    // 0.6.0: filters applied while typing, lists with a search box (pages of the plugin).
    $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['assetmatch'][] = 'js/assetmatch.js';

    if (!Plugin::isPluginActive('assetmatch')) {
        return;
    }

    // Rights of the plugin, on the profiles.
    Plugin::registerClass(Profile::class, ['addtabon' => [\Profile::class]]);

    // Accesses by person: the level given to the person replaces the one of
    // their profile in the rights of the session.
    $PLUGIN_HOOKS[Hooks::CHANGE_PROFILE]['assetmatch'] = [UserAccess::class, 'onChangeProfile'];
    if (Session::getLoginUserID()) {
        UserAccess::applyToSession();
    }

    // Without a valid licence key the plugin does not work: only the page of
    // the licence opens.
    if (!Licence::isValid()) {
        if (Session::getLoginUserID() && (Menu::canView() || Session::haveRight('config', UPDATE))) {
            $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['assetmatch'] = 'front/config.form.php';
        }

        return;
    }

    // Tab "Reconciliation" on the users, computers, phones and lines.
    Plugin::registerClass(Tab::class, ['addtabon' => Tab::ITEMTYPES]);

    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['assetmatch'] = [
        \User::class     => 'plugin_assetmatch_item_purge',
        \Computer::class => 'plugin_assetmatch_item_purge',
        \Phone::class    => 'plugin_assetmatch_item_purge',
        \Line::class     => 'plugin_assetmatch_item_purge',
        \Item_DeviceSimcard::class => 'plugin_assetmatch_item_purge',
    ];

    if (Menu::canView()) {
        $PLUGIN_HOOKS[Hooks::MENU_TOADD]['assetmatch'] = ['assets' => Menu::class];
    }
    if (Menu::canView() || Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['assetmatch'] = 'front/config.form.php';
    }

    $PLUGIN_HOOKS[Hooks::ADD_CSS]['assetmatch'] = 'css/assetmatch.css';
}

/**
 * Get the name and the version of the plugin.
 *
 * @return array<string, mixed>
 */
function plugin_version_assetmatch(): array
{
    return [
        'name'         => 'AssetMatch',
        'version'      => PLUGIN_ASSETMATCH_VERSION,
        'author'       => 'PharWeb',
        'license'      => 'GPL-3.0-or-later',
        'homepage'     => 'https://www.pharweb.fr/',
        'requirements' => [
            'glpi' => [
                'min' => PLUGIN_ASSETMATCH_MIN_GLPI_VERSION,
                'max' => PLUGIN_ASSETMATCH_MAX_GLPI_VERSION,
            ],
            'php' => [
                'min' => '8.2',
            ],
        ],
    ];
}

/**
 * Check pre-requisites before install.
 */
function plugin_assetmatch_check_prerequisites(): bool
{
    return true;
}

/**
 * Check configuration process.
 */
function plugin_assetmatch_check_config(bool $verbose = false): bool
{
    return true;
}
