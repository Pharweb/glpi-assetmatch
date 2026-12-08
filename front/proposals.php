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
use GlpiPlugin\Assetmatch\Data;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;
use GlpiPlugin\Assetmatch\Proposals;

// 0.4.0 - Reconciliation proposals: the person who most probably has an
// asset without a user, from the clues found in GLPI; to accept or turn down.

Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web = Compat\Glpi::webDir();

if (isset($_POST['act'])) {
    if (!Menu::canEdit()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $act    = (string) $_POST['act'];
    $done   = 0;
    $errors = [];
    $people = [];
    if ($act === 'reset') {
        $n = Proposals::resetRejections();
        Session::addMessageAfterRedirect(htmlescape(sprintf(_n('%d proposal turned down can be made again.', '%d proposals turned down can be made again.', $n, 'assetmatch'), $n)));
    } else {
        // Each line: "kind:itemtype:id:proposed value:current value".
        $lines = array_values(array_filter((array) ($_POST['ids'] ?? []), 'is_string'));
        $data  = new Data();
        $withLoc = !empty($_POST['with_location']);
        foreach ($lines as $line) {
            if (preg_match('/^(user|location|status):(Computer|Phone):(\d+):(\d+):(\d+)$/', $line, $m) !== 1) {
                continue;
            }
            [, $kind, $type, $id, $value, $current] = $m;
            $r = match (true) {
                $act === 'accept' && $kind === 'user'     => Proposals::accept($type, (int) $id, (int) $value, (int) $current, $data, $withLoc),
                $act === 'accept' && $kind === 'location' => Proposals::acceptLocation($type, (int) $id, (int) $value),
                $act === 'accept' && $kind === 'status'   => Proposals::acceptStatus($type, (int) $id, (int) $value, (int) $current),
                $act === 'reject'                         => Proposals::reject($type, (int) $id, (int) $value, $kind),
                default                                   => __('Unknown action.', 'assetmatch'),
            };
            if ($r === '') {
                $done++;
                if ($act === 'accept' && $kind === 'user') {
                    $people[(int) $value] = true;
                }
            } else {
                $errors[$r] = ($errors[$r] ?? 0) + 1;
            }
        }
        if ($done > 0) {
            Session::addMessageAfterRedirect(htmlescape($act === 'accept'
                ? sprintf(_n('%d proposal accepted: the asset is changed.', '%d proposals accepted: the assets are changed.', $done, 'assetmatch'), $done)
                : sprintf(_n('%d proposal turned down.', '%d proposals turned down.', $done, 'assetmatch'), $done)));
        }
        // 0.4.1: the handover form of the person, right after an assignment.
        if (count($people) === 1) {
            $uid = (int) array_key_first($people);
            Session::addMessageAfterRedirect(sprintf(
                htmlescape(__('Equipment handed over to %s: %s', 'assetmatch')),
                htmlescape((new Data())->userName($uid)),
                '<a href="' . htmlescape($web . '/front/form.php?id=' . $uid . '&kind=in') . '">' . htmlescape(__('print the handover form', 'assetmatch')) . '</a>'
            ));
        }
        foreach ($errors as $msg => $n) {
            Session::addMessageAfterRedirect(htmlescape($n > 1 ? sprintf(__('%1$s (%2$d times)', 'assetmatch'), $msg, $n) : $msg), false, ERROR);
        }
        if ($lines === []) {
            Session::addMessageAfterRedirect(htmlescape(__('Select at least one proposal.', 'assetmatch')), false, WARNING);
        }
    }
    // Back to the page that sent the action (a page of GLPI only).
    global $CFG_GLPI;

    $back = (string) ($_POST['back'] ?? '');
    $root = (string) ($CFG_GLPI['root_doc'] ?? '');
    if ($back === '' || !str_starts_with($back, $root . '/') || str_starts_with($back, '//') || preg_match('/[\r\n]/', $back) === 1) {
        $back = $web . '/front/proposals.php';
    }
    Html::redirect($back);
}

$kind = in_array($_GET['kind'] ?? '', ['location', 'status'], true) ? (string) $_GET['kind'] : 'user';
$f = [
    'kind'      => $kind !== 'user' ? $kind : '',
    'level'     => array_key_exists((string) ($_GET['level'] ?? ''), Proposals::levels()) ? (string) $_GET['level'] : '',
    'itemtype'  => in_array($_GET['itemtype'] ?? '', ['Computer', 'Phone'], true) ? (string) $_GET['itemtype'] : '',
    'situation' => in_array($_GET['situation'] ?? '', ['nouser', 'departed'], true) ? (string) $_GET['situation'] : '',
];
$built   = Proposals::build();
$all     = match ($kind) { 'location' => $built['locations'], 'status' => $built['statuses'], default => $built['users'] };
$byLevel = ['high' => 0, 'medium' => 0, 'low' => 0];
foreach ($built['users'] as $p) {
    $byLevel[$p['level']]++;
}
$rows = array_values(array_filter($all, static fn ($p) => ($kind !== 'user' || $f['level'] === '' || $p['level'] === $f['level'])
    && ($f['itemtype'] === '' || $p['itemtype'] === $f['itemtype'])
    && ($kind !== 'user' || $f['situation'] === '' || $p['situation'] === $f['situation'])));
$per   = 50;
$total = count($rows);
$pages = max(1, (int) ceil($total / $per));
$page  = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
$query = http_build_query(array_filter($f + ['page' => $page]));

Menu::header('proposals');
TemplateRenderer::getInstance()->display('@assetmatch/proposals.html.twig', [
    'f'          => $f,
    'kind'       => $kind,
    'rows'       => array_slice($rows, ($page - 1) * $per, $per),
    'total'      => $total,
    'n_users'    => count($built['users']),
    'n_locations' => count($built['locations']),
    'n_statuses' => count($built['statuses']),
    'by_level'   => $byLevel,
    'page'       => $page,
    'pages'      => $pages,
    'back'       => $web . '/front/proposals.php' . ($query !== '' ? '?' . $query : ''),
    'export'     => $web . '/front/export.php?' . http_build_query(['what' => 'proposals'] + array_filter($f)),
    'action'     => $web . '/front/proposals.php',
    'levels'     => Proposals::levels(),
    'clue_names' => Proposals::clueNames(),
    'rejections' => Proposals::rejectionsCount(),
    'can_edit'   => Menu::canEdit(),
]);
Menu::footer();
