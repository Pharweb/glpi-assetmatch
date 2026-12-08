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
use GlpiPlugin\Assetmatch\Recovery;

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

// Checklist of the equipment to recover: one item, or everything of a person.
if (isset($_POST['recover'])) {
    if (!Menu::canEdit()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $list = [];
    if (preg_match('/^(Computer|Phone|Line|Item_DeviceSimcard):(\d+)$/', (string) $_POST['recover'], $m)) {
        $list[] = [$m[1], (int) $m[2]];
    } elseif (preg_match('/^user:(\d+)$/', (string) $_POST['recover'], $m)) {
        foreach (Recovery::people() as $p) {
            if ($p['id'] === (int) $m[1]) {
                foreach ($p['items'] as $i) {
                    $list[] = [$i['itemtype'], (int) $i['id']];
                }
            }
        }
    }
    $done   = 0;
    $errors = [];
    foreach ($list as [$type, $id]) {
        $err = Recovery::recover($type, $id, trim((string) ($_POST['comment'] ?? '')));
        if ($err === '') {
            $done++;
        } else {
            $errors[$err] = true;
        }
    }
    if ($done > 0) {
        Session::addMessageAfterRedirect(htmlescape(sprintf(_n('%d item marked as recovered.', '%d items marked as recovered.', $done, 'assetmatch'), $done)));
    }
    foreach (array_keys($errors) as $e) {
        Session::addMessageAfterRedirect(htmlescape($e), false, ERROR);
    }
    Html::redirect($web . '/front/followup.php?tab=recover');
}

$tab = in_array($_GET['tab'] ?? '', ['recover', 'actions', 'closed', 'exceptions'], true) ? (string) $_GET['tab'] : 'recover';

Menu::header('followup');
TemplateRenderer::getInstance()->display('@assetmatch/followup.html.twig', [
    'tab'        => $tab,
    'recover'    => $tab === 'recover' ? Recovery::people() : [],
    'actions'    => $tab === 'actions' ? Anomaly::actions(200) : [],
    'closed'     => $tab === 'closed' ? Anomaly::search(['state' => 'closed'], 200)['rows'] : [],
    'exceptions' => $tab === 'exceptions' ? Anomaly::exceptions() : [],
    'action'     => $web . '/front/followup.php',
    'web'        => $web,
    'can_edit'   => Menu::canEdit(),
]);
Menu::footer();
