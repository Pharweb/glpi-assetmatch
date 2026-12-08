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
use GlpiPlugin\Assetmatch\Mdm;
use GlpiPlugin\Assetmatch\Menu;

// Configuration > MDM: connections (Knox Manage, file), their devices.
Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canEdit()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web  = Compat\Glpi::webDir();
$page = $web . '/front/mdm.php';
$say  = static fn (string $m, int $level = INFO) => Session::addMessageAfterRedirect(htmlescape($m), false, $level);

if (isset($_POST['save'])) {
    $r = Mdm::save($_POST);
    if (is_string($r)) {
        $say($r, ERROR);
        Html::redirect($page . ((int) ($_POST['id'] ?? 0) > 0 ? '?id=' . (int) $_POST['id'] : '?new=' . rawurlencode((string) ($_POST['type'] ?? 'knox'))));
    }
    $say(__('Connection saved.', 'assetmatch'));
    Html::redirect($page . '?id=' . $r);
}
if (isset($_POST['delete'])) {
    Mdm::delete((int) $_POST['id']);
    $say(__('Connection deleted with its devices.', 'assetmatch'));
    Html::redirect($page);
}
if (isset($_POST['test']) || isset($_POST['sync']) || isset($_POST['import'])) {
    $c = Mdm::connection((int) ($_POST['id'] ?? 0));
    if ($c === null) {
        $say(__('Connection not found.', 'assetmatch'), ERROR);
        Html::redirect($page);
    }
    if (isset($_POST['test'])) {
        $t = Mdm::test($c);
        $say($t['message'], $t['ok'] ? INFO : ERROR);
        if ($t['ok'] && $t['fields'] !== []) {
            $s = $t['sample'];
            $say(sprintf(__('Fields of the first device: %s.', 'assetmatch'), implode(', ', array_slice($t['fields'], 0, 40))));
            $say(sprintf(__('Read: IMEI %1$s, serial number %2$s, model %3$s, user %4$s, last contact %5$s.', 'assetmatch'), $s['imei'] ?: '—', $s['serial'] ?: '—', $s['model'] ?: '—', $s['user'] ?: '—', $s['last_seen'] ?: '—'));
        }
    } elseif (isset($_POST['sync'])) {
        $r = Mdm::sync($c);
        $say($r['ok'] ? sprintf(_n('%d device read.', '%d devices read.', $r['count'], 'assetmatch'), $r['count']) . ' ' . __('Run the analysis to update the anomalies.', 'assetmatch') : $r['message'], $r['ok'] ? INFO : ERROR);
    } else {
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (int) $f['size'] > 20 * 1024 * 1024) {
            $say(__('Choose a CSV file of 20 MB at most.', 'assetmatch'), ERROR);
        } else {
            $r = Mdm::readCsv((string) $f['tmp_name']);
            if (!$r['ok']) {
                $say($r['message'], ERROR);
            } else {
                $n = Mdm::store($c, $r['devices']);
                $say(sprintf(_n('%d device imported.', '%d devices imported.', $n, 'assetmatch'), $n) . ' ' . __('Run the analysis to update the anomalies.', 'assetmatch'));
            }
        }
    }
    Html::redirect($page . '?id=' . (int) $c['id']);
}

$id      = (int) ($_GET['id'] ?? 0);
$new     = in_array($_GET['new'] ?? '', Mdm::TYPES, true) ? (string) $_GET['new'] : '';
$current = $id > 0 ? Mdm::connection($id) : null;
$devices = [];
if ($current !== null) {
    $phones  = (new Data())->assets('Phone');
    $devices = Mdm::devices($id, $phones);
}
$withDate = static fn (?array $c): ?array => $c === null ? null : $c + ['sync_txt' => $c['date_sync'] ? Html::convDateTime((string) $c['date_sync']) : ''];
$current  = $withDate($current);
$region = '';
if ($current !== null && $current['type'] === 'knox') {
    $region = preg_match('~^https://([a-z]{2}\d{2})\.manage\.samsungknox\.com$~', (string) $current['url'], $m) === 1 ? $m[1] : 'custom';
}

Menu::header('settings', 'mdm');
TemplateRenderer::getInstance()->display('@assetmatch/mdm.html.twig', [
    'connections' => array_map($withDate, Mdm::connections()),
    'current'     => $current,
    'new'         => $new,
    'devices'     => $devices,
    'regions'     => Mdm::KNOX_REGIONS,
    'region'      => $region,
    'page'        => $page,
    'focus'       => (int) ($_GET['device'] ?? 0),
    'entity_name' => Dropdown::getDropdownName('glpi_entities', (int) Session::getActiveEntity()),
    'accesslife_connections' => Mdm::accessLifeConnections(),
]);
Menu::footer();
