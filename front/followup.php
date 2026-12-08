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
use GlpiPlugin\Assetmatch\Anomaly;
use GlpiPlugin\Assetmatch\Compat;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;

Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web = Compat\Glpi::webDir();

if (isset($_POST['remove_exception'])) {
    if (!Menu::canEdit()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $err = Anomaly::removeException((int) $_POST['remove_exception']);
    Session::addMessageAfterRedirect(htmlescape($err !== '' ? $err : __('Exception removed: the rule applies again at the next analysis.', 'assetmatch')), false, $err !== '' ? ERROR : INFO);
    Html::redirect($web . '/front/followup.php?tab=exceptions');
}

$tab = in_array($_GET['tab'] ?? '', ['actions', 'closed', 'exceptions'], true) ? (string) $_GET['tab'] : 'actions';

Menu::header('followup');
TemplateRenderer::getInstance()->display('@assetmatch/followup.html.twig', [
    'tab'        => $tab,
    'actions'    => $tab === 'actions' ? Anomaly::actions(200) : [],
    'closed'     => $tab === 'closed' ? Anomaly::search(['state' => 'closed'], 200)['rows'] : [],
    'exceptions' => $tab === 'exceptions' ? Anomaly::exceptions() : [],
    'action'     => $web . '/front/followup.php',
    'can_edit'   => Menu::canEdit(),
]);
Menu::footer();
