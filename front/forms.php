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
use GlpiPlugin\Assetmatch\Settings;

// Configuration > Handover forms: texts, logo and signatures, for the active entity.
Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canEdit()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web    = Compat\Glpi::webDir();
$entity = (int) Session::getActiveEntity();

if (isset($_POST['save']) || isset($_POST['preview'])) {
    // Logo: PNG or JPEG of 1 MB at most, kept in the files of the plugin.
    $logo   = '';
    $errors = [];
    if (!empty($_POST['logo_remove'])) {
        $logo = '-';
    }
    $f = $_FILES['logo'] ?? null;
    if (is_array($f) && (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $info = @getimagesize((string) $f['tmp_name']);
        $ext  = match ($info[2] ?? 0) { IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', default => '' };
        if ($ext === '' || (int) $f['size'] > 1048576) {
            $errors[] = __('The logo must be a PNG or JPEG image of 1 MB at most.', 'assetmatch');
        } else {
            $dir = Compat\Glpi::filesDir();
            if (!is_dir($dir)) {
                @mkdir($dir, 0770, true);
            }
            $name = 'logo-' . $entity . '-' . time() . '.' . $ext;
            if (@move_uploaded_file((string) $f['tmp_name'], $dir . '/' . $name)) {
                $logo = $name;
            } else {
                $errors[] = __('The logo could not be saved.', 'assetmatch');
            }
        }
    }
    if (isset($_POST['preview'])) {
        // Preview with the values typed, nothing saved.
        $s = array_merge(Settings::get($entity), array_intersect_key($_POST, Settings::defaults()));
        $s['form_attach'] = false;
        if (preg_match('/^#[0-9a-fA-F]{6}$/', (string) $s['form_color']) !== 1) {
            $s['form_color'] = '#1C50AE';
        }
        if ($logo !== '') {
            $s['form_logo'] = $logo === '-' ? '' : $logo;
        }
        $kind  = in_array($_POST['preview'], Forms::KINDS, true) ? (string) $_POST['preview'] : 'in';
        $items = [
            ['type_name' => __('Computer', 'assetmatch'), 'name' => 'PC-DUPONT', 'model' => 'Lenovo ThinkPad T14', 'serial' => 'PF3XK2LM', 'inventory' => 'INV-0421'],
            ['type_name' => __('Phone', 'assetmatch'), 'name' => 'Galaxy A55', 'model' => 'Samsung SM-A556B', 'serial' => 'R58W31ABCDE', 'inventory' => 'INV-0577'],
            ['type_name' => __('SIM card', 'assetmatch'), 'name' => __('SIM card', 'assetmatch'), 'model' => '', 'serial' => '8933 0123 4567 8901 234', 'inventory' => ''],
            ['type_name' => __('Line', 'assetmatch'), 'name' => '06 12 34 56 78', 'model' => '', 'serial' => '0612345678', 'inventory' => ''],
        ];
        $pdf = Forms::pdf($s, $kind, ['id' => 0, 'name' => 'Marie DUPONT', 'login' => 'm.dupont', 'location' => __('Head office', 'assetmatch'), 'groups' => __('Accounting', 'assetmatch')], $items, date('Y-m-d'), '', Dropdown::getDropdownName('glpi_entities', $entity));
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="preview.pdf"');
        header('X-Content-Type-Options: nosniff');
        echo $pdf;
        exit;
    }
    $errors = array_merge($errors, Settings::saveForms($entity, $_POST, $logo));
    foreach ($errors as $e) {
        Session::addMessageAfterRedirect(htmlescape($e), false, ERROR);
    }
    if ($errors === []) {
        Session::addMessageAfterRedirect(htmlescape(__('Settings of the forms saved.', 'assetmatch')));
    }
    Html::redirect($web . '/front/forms.php');
}

// Logo shown in the page.
if (isset($_GET['logo'])) {
    $path = Forms::logoPath((string) Settings::get($entity)['form_logo']);
    if ($path === '' || !is_file($path)) {
        throw new \Glpi\Exception\Http\NotFoundHttpException();
    }
    header('Content-Type: ' . (str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg'));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

$s = Settings::get($entity);
Menu::header('settings', 'forms');
TemplateRenderer::getInstance()->display('@assetmatch/forms.html.twig', [
    's'           => $s,
    'in'          => Forms::texts(array_merge($s, ['form_in_title' => '', 'form_in_text' => '', 'form_sign_person' => '', 'form_sign_org' => '']), 'in'),
    'out'         => Forms::texts(array_merge($s, ['form_out_title' => '', 'form_out_text' => '']), 'out'),
    'entity_name' => Dropdown::getDropdownName('glpi_entities', $entity),
    'has_logo'    => Forms::logoPath((string) $s['form_logo']) !== '' && is_file(Forms::logoPath((string) $s['form_logo'])),
    'action'      => $web . '/front/forms.php',
]);
Menu::footer();
