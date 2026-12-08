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
use GlpiPlugin\Assetmatch\Integrations;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;

// Configuration > Integrations: the other plugins the reconciliation reads.
Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canEdit()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web = Compat\Glpi::webDir();

if (isset($_POST['save'])) {
    Integrations::save(array_keys(array_filter((array) ($_POST['on'] ?? []))));
    Session::addMessageAfterRedirect(htmlescape(__('Integrations saved. They apply from the next analysis.', 'assetmatch')));
    Html::redirect($web . '/front/integrations.php');
}

$rows = [];
$off  = Integrations::disabled();
foreach (Integrations::all() as $key => $i) {
    $rows[$key] = $i + ['installed' => Integrations::installed($key), 'enabled' => !in_array($key, $off, true)];
}

Menu::header('settings', 'integrations');
TemplateRenderer::getInstance()->display('@assetmatch/integrations.html.twig', [
    'rows'   => $rows,
    'action' => $web . '/front/integrations.php',
]);
Menu::footer();
