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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Assetmatch\Compat;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;
use GlpiPlugin\Assetmatch\UserAccess;

// Configuration > Accesses by person: a level given to one person,
// that replaces the one of their GLPI profile.
Session::checkLoginUser();
Licence::requireValid();
if (!UserAccess::canManage()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web = Compat\Glpi::webDir();

if (isset($_POST['save']) || isset($_POST['remove'])) {
    $users_id = (int) ($_POST['users_id'] ?? 0);
    $value    = (string) ($_POST['level'] ?? '');
    $level    = isset($_POST['remove']) || $value === '' ? null : (int) $value;
    $errors   = UserAccess::save($users_id, $level);
    foreach ($errors as $error) {
        Session::addMessageAfterRedirect(htmlescape($error), false, ERROR);
    }
    if ($errors === []) {
        Session::addMessageAfterRedirect(htmlescape($level === null
            ? __('Access removed: the person follows their GLPI profile again.', 'assetmatch')
            : __('Access saved. It applies to the next page the person opens.', 'assetmatch')));
    }
    Html::redirect($web . '/front/access.php');
}

Menu::header('settings', 'access');
TemplateRenderer::getInstance()->display('@assetmatch/access.html.twig', [
    'rows'          => UserAccess::all(),
    'profiles'      => UserAccess::profiles(),
    'admin'         => UserAccess::isProfileAdmin() || Session::haveRight('config', UPDATE),
    'have'          => UserAccess::level(),
    'action'        => $web . '/front/access.php',
    'user_dropdown' => User::dropdown([
        'name'    => 'users_id',
        'right'   => 'all',
        'entity'  => $_SESSION['glpiactiveentities'] ?? -1,
        'display' => false,
        'width'   => '100%',
        'rand'    => 'amaccess',
    ]),
]);
Menu::footer();
