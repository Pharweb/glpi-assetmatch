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
use GlpiPlugin\Assetmatch\Analysis;
use GlpiPlugin\Assetmatch\Compat;
use GlpiPlugin\Assetmatch\Dashboard;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;
use GlpiPlugin\Assetmatch\Rules;

Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web = Compat\Glpi::webDir();

if (isset($_POST['run'])) {
    if (!Menu::canEdit()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $r = Analysis::run();
    Session::addMessageAfterRedirect(htmlescape(sprintf(
        __('Analysis done in %1$s s: %2$d anomalies found, %3$d new.', 'assetmatch'),
        Html::formatNumber($r['seconds'], false, 2),
        $r['found'],
        $r['opened']
    )));
    Html::redirect($web . '/front/dashboard.php');
}

$days = (int) ($_GET['days'] ?? 30);
$days = in_array($days, [30, 182, 365], true) ? $days : 30;

Menu::header('dashboard');
TemplateRenderer::getInstance()->display('@assetmatch/dashboard.html.twig', [
    'd'        => Dashboard::build($days),
    'days'     => $days,
    'web'      => $web,
    'can_edit' => Menu::canEdit(),
    'sevnames' => Rules::severities(),
]);
Menu::footer();
