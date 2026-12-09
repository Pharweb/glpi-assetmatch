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
use GlpiPlugin\Assetmatch\Data;
use GlpiPlugin\Assetmatch\Fix;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;
use GlpiPlugin\Assetmatch\Rules;

Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canView()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web = Compat\Glpi::webDir();

/**
 * Filters of the list, read from the request (GET for the page; 0.6.0: POST
 * too, for an action on every anomaly of the filter).
 *
 * @param array<string, mixed> $src
 * @return array{state: string, rule: string, severity: int, itemtype: string}
 */
$filters = static fn (array $src): array => [
    'state'    => array_key_exists((string) ($src['state'] ?? ''), Anomaly::states()) ? (string) $src['state'] : 'open',
    'rule'     => Rules::get((string) ($src['rule'] ?? '')) !== null ? (string) $src['rule'] : '',
    'severity' => in_array((int) ($src['severity'] ?? 0), [1, 2, 3], true) ? (int) $src['severity'] : 0,
    'itemtype' => in_array($src['itemtype'] ?? '', ['Computer', 'Phone', 'Line', 'Item_DeviceSimcard', 'User', 'Location'], true) ? (string) $src['itemtype'] : '',
    // 0.9.0: only the anomalies found in the last 7 days.
    'new'      => !empty($src['new']) ? 1 : 0,
];

// Actions on one anomaly or on a selection.
if (isset($_POST['act'])) {
    if (!Menu::canEdit()) {
        throw new \Glpi\Exception\Http\AccessDeniedHttpException();
    }
    $act     = (string) $_POST['act'];
    $ids     = array_values(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])), static fn (int $i) => $i > 0));
    // 0.6.0: every anomaly of the filter, not only those of the page (2,000 at most at once).
    if (!empty($_POST['all']) && in_array((string) $_POST['act'], ['fix', 'ignore', 'exception'], true)) {
        $ids = array_map(static fn (array $r): int => (int) $r['id'], Anomaly::search($filters((array) ($_POST['filter'] ?? [])), 2000, 0)['rows']);
    }
    $comment = trim((string) ($_POST['comment'] ?? ''));
    $done    = 0;
    $errors  = [];
    $data    = new Data();
    foreach ($ids as $id) {
        $r = match ($act) {
            'fix'       => Fix::apply($id, $data),
            'ignore'    => Anomaly::ignore($id, $comment),
            'exception' => Anomaly::except($id, $comment),
            'reopen'    => Anomaly::reopen($id),
            'ticket'    => Anomaly::ticket($id),
            default     => __('Unknown action.', 'assetmatch'),
        };
        if (is_int($r) || $r === '') {
            $done++;
            if (is_int($r) && count($ids) === 1) {
                Session::addMessageAfterRedirect(sprintf(
                    htmlescape(__('Ticket %s created.', 'assetmatch')),
                    '<a href="' . htmlescape(Ticket::getFormURLWithID($r)) . '">#' . $r . '</a>'
                ));
            }
        } else {
            $errors[$r] = ($errors[$r] ?? 0) + 1;
        }
    }
    if ($done > 0 && !($act === 'ticket' && count($ids) === 1)) {
        // 0.9.0: say where to check what was done.
        Session::addMessageAfterRedirect(htmlescape(sprintf(_n('%d anomaly processed.', '%d anomalies processed.', $done, 'assetmatch'), $done) . ' ' . __('The detail is in Follow-up > Actions.', 'assetmatch')));
    }
    foreach ($errors as $msg => $n) {
        Session::addMessageAfterRedirect(htmlescape($n > 1 ? sprintf(__('%1$s (%2$d times)', 'assetmatch'), $msg, $n) : $msg), false, ERROR);
    }
    if ($ids === []) {
        Session::addMessageAfterRedirect(htmlescape(__('Select at least one anomaly.', 'assetmatch')), false, WARNING);
    }
    // Back to the page that sent the action (a page of GLPI only).
    global $CFG_GLPI;

    $back = (string) ($_POST['back'] ?? '');
    $root = (string) ($CFG_GLPI['root_doc'] ?? '');
    if ($back === '' || !str_starts_with($back, $root . '/') || str_starts_with($back, '//') || preg_match('/[\r\n]/', $back) === 1) {
        $back = $web . '/front/anomalies.php';
    }
    Html::redirect($back);
}

$f = $filters($_GET);
$per  = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));
$list = Anomaly::search($f, $per, ($page - 1) * $per);
$query = http_build_query(array_filter($f + ['page' => $page]));

Menu::header('anomalies');
TemplateRenderer::getInstance()->display('@assetmatch/anomalies.html.twig', [
    'f'        => $f,
    'rows'     => $list['rows'],
    'total'    => $list['total'],
    'page'     => $page,
    'pages'    => max(1, (int) ceil($list['total'] / $per)),
    'action'   => $web . '/front/anomalies.php',
    'web'      => $web,
    'export'   => $web . '/front/export.php?' . http_build_query(['what' => 'anomalies'] + array_filter($f)),
    'back'     => $web . '/front/anomalies.php' . ($query !== '' ? '?' . $query : ''),
    'states'   => Anomaly::states(),
    'rules'    => Rules::all(),
    'sevnames' => Rules::severities(),
    'types'    => ['Computer' => Data::typeName('Computer'), 'Phone' => Data::typeName('Phone'), 'Item_DeviceSimcard' => Data::typeName('Item_DeviceSimcard'), 'Line' => Data::typeName('Line'), 'User' => Data::typeName('User'), 'Location' => Data::typeName('Location')],
    'can_edit' => Menu::canEdit(),
    // 0.9.0: sorting screen (no rule chosen, open anomalies) and the week.
    'triage'   => $f['rule'] === '' && $f['state'] === 'open' && $f['severity'] === 0 && $f['itemtype'] === '' && !$f['new'] ? Anomaly::triage() : [],
    'week'     => Anomaly::week(),
]);
Menu::footer();
