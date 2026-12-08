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
use GlpiPlugin\Assetmatch\Person;

Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web = Compat\Glpi::webDir();

// 0.4.1: an account marked as shared, or no longer.
if (isset($_POST['shared'])) {
    if (!Menu::canEdit()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $uid  = (int) ($_POST['users_id'] ?? 0);
    $data = new \GlpiPlugin\Assetmatch\Data(Person::entities());
    if (Person::visible($uid, $data)) {
        \GlpiPlugin\Assetmatch\Shared::set($uid, $_POST['shared'] === '1');
        Session::addMessageAfterRedirect(htmlescape(sprintf($_POST['shared'] === '1'
            ? __('%s is marked as a shared account: no longer proposed, several assets allowed (from the next analysis).', 'assetmatch')
            : __('%s is no longer a shared account.', 'assetmatch'), $data->userName($uid))));
    }
    global $CFG_GLPI;

    $back = (string) ($_POST['back'] ?? '');
    $root = (string) ($CFG_GLPI['root_doc'] ?? '');
    if ($back === '' || !str_starts_with($back, $root . '/') || str_starts_with($back, '//') || preg_match('/[\r\n]/', $back) === 1) {
        $back = $web . '/front/people.php';
    }
    Html::redirect($back);
}

$f = [
    'q'        => is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '',
    'only'     => in_array($_GET['only'] ?? '', ['anomalies', 'departed', 'equipped', 'none', 'shared', 'likely'], true) ? $_GET['only'] : '',
    'location' => (int) ($_GET['location'] ?? 0),
    'sort'     => in_array($_GET['sort'] ?? '', ['name', 'location', 'entity', 'computers', 'phones', 'anomalies'], true) ? (string) $_GET['sort'] : '',
    'dir'      => ($_GET['dir'] ?? '') === 'desc' ? 'desc' : '',
];
$query = http_build_query(array_filter($f + ['page' => max(1, (int) ($_GET['page'] ?? 1))]));
$per  = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$list = Person::listing($f, $per, ($page - 1) * $per);

Menu::header('people');
TemplateRenderer::getInstance()->display('@assetmatch/people.html.twig', [
    'f'        => $f,
    'rows'     => $list['rows'],
    'total'    => $list['total'],
    'page'     => $page,
    'pages'    => max(1, (int) ceil($list['total'] / $per)),
    'action'   => $web . '/front/people.php',
    'back'     => $web . '/front/people.php' . ($query !== '' ? '?' . $query : ''),
    'can_edit' => Menu::canEdit(),
    'many_entities' => count(Person::entities()) > 1,
    'location' => Location::dropdown(['name' => 'location', 'value' => $f['location'], 'display' => false, 'width' => '100%', 'rand' => 'amloc', 'addicon' => false]),
]);
Menu::footer();
