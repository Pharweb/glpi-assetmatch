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
use GlpiPlugin\Assetmatch\Forms;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;
use GlpiPlugin\Assetmatch\Person;
use GlpiPlugin\Assetmatch\Recovery;
use GlpiPlugin\Assetmatch\Settings;

// Handover or return form of the equipment of a person (PDF).
Session::checkLoginUser();
Licence::requireValid();
if (!Forms::canGenerate()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web  = Compat\Glpi::webDir();
$id   = (int) ($_REQUEST['id'] ?? 0);
$kind = in_array($_REQUEST['kind'] ?? '', Forms::KINDS, true) ? (string) $_REQUEST['kind'] : 'in';
$p    = Person::detail($id);
if ($p === null) {
    Session::addMessageAfterRedirect(htmlescape(__('Person not found in the active entities.', 'assetmatch')), false, ERROR);
    Html::redirect($web . '/front/people.php');
}
$user = new User();
$user->getFromDB($id);
$entity = (int) Session::getActiveEntity();
$s      = Settings::get($entity);
$items  = Forms::items($id);

if (isset($_POST['generate'])) {
    $keys   = array_flip(array_map('strval', (array) ($_POST['items'] ?? [])));
    $chosen = array_values(array_filter($items, static fn ($i) => isset($keys[$i['key']])));
    $date   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['date'] ?? '')) === 1 ? (string) $_POST['date'] : date('Y-m-d');
    $note   = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 2000);
    $person = [
        'id'       => $id,
        'name'     => $p['name'],
        'login'    => $p['login'],
        'location' => $p['location'],
        'groups'   => implode(', ', array_merge($p['groups'], $p['services'])),
    ];
    $entityName = Dropdown::getDropdownName('glpi_entities', $entity);
    $pdf        = Forms::pdf($s, $kind, $person, $chosen, $date, $note, $entityName);
    $filename   = Forms::filename($kind, $p['name'], $date);
    $title      = Forms::texts($s, $kind)['title'] . ' — ' . $p['name'] . ' — ' . Html::convDate($date);
    $doc        = 0;
    if (!empty($_POST['attach']) && Menu::canEdit()) {
        $doc = Forms::attach($pdf, $filename, $id, (int) ($user->fields['entities_id'] ?? $entity), $title);
        if ($doc === 0) {
            Session::addMessageAfterRedirect(htmlescape(__('The PDF could not be kept in the documents of GLPI (right to create documents?).', 'assetmatch')), false, WARNING);
        }
    }
    if ($kind === 'out' && !empty($_POST['unassign']) && Menu::canEdit()) {
        foreach ($chosen as $i) {
            Recovery::recover($i['itemtype'], $i['id'], $title);
        }
    }
    Forms::journal($kind, $id, $entity, count($chosen), $doc);
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}

Menu::header('people');
TemplateRenderer::getInstance()->display('@assetmatch/form.html.twig', [
    'p'        => $p,
    'kind'     => $kind,
    'items'    => $items,
    'title'    => Forms::texts($s, $kind)['title'],
    'attach'   => (bool) $s['form_attach'],
    'can_edit' => Menu::canEdit(),
    'today'    => date('Y-m-d'),
    'action'   => $web . '/front/form.php',
    'web'      => $web,
]);
Menu::footer();
