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

use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;

// Licence key of the plugin (Configuration > Licence, or Setup > Plugins).
// Without a valid key it is the only page of the plugin that opens.
Session::checkLoginUser();
if (!Menu::canEdit() && !Session::haveRight('config', UPDATE)) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}

if (($_POST['action'] ?? '') === 'licence') {
    Licence::saveKey((string) ($_POST['licence_key'] ?? ''));
    Html::back();
}

if (Licence::isValid() && Menu::canView()) {
    Menu::header('settings', 'licence');
} else {
    Html::header('AssetMatch', '', 'config', 'plugin');
}
echo '<div class="container-fluid px-0">';
Licence::showForm(true);
echo '</div>';
Menu::footer();
