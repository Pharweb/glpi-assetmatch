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
use GlpiPlugin\Assetmatch\Assets;
use GlpiPlugin\Assetmatch\Compat;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;

Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web = Compat\Glpi::webDir();

$f    = Assets::filters($_GET);
$per  = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$list = Assets::listing($f, $per, ($page - 1) * $per);

Menu::header('assets');
TemplateRenderer::getInstance()->display('@assetmatch/assets.html.twig', [
    'f'      => $f,
    'rows'   => $list['rows'],
    'total'  => $list['total'],
    'page'   => $page,
    'pages'  => max(1, (int) ceil($list['total'] / $per)),
    'action' => $web . '/front/assets.php',
    'web'    => $web,
    'export' => $web . '/front/export.php?' . http_build_query(['what' => 'assets'] + array_filter($f, static fn ($v) => $v !== '')),
    'choices' => Assets::choices(),
]);
Menu::footer();
