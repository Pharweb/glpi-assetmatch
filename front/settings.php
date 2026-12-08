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
use GlpiPlugin\Assetmatch\Addressing;
use GlpiPlugin\Assetmatch\Compat;
use GlpiPlugin\Assetmatch\Data;
use GlpiPlugin\Assetmatch\Integrations;
use GlpiPlugin\Assetmatch\Licence;
use GlpiPlugin\Assetmatch\Menu;
use GlpiPlugin\Assetmatch\Naming;
use GlpiPlugin\Assetmatch\Rules;
use GlpiPlugin\Assetmatch\Settings;

// Configuration > Rules and thresholds, for the active entity.
Session::checkLoginUser();
Licence::requireValid();
if (!Menu::canEdit()) {
    throw new \Glpi\Exception\Http\AccessDeniedHttpException();
}
$web    = Compat\Glpi::webDir();
$entity = (int) Session::getActiveEntity();

if (isset($_POST['save'])) {
    $errors = Settings::save($entity, $_POST);
    foreach ($errors as $e) {
        Session::addMessageAfterRedirect(htmlescape($e), false, ERROR);
    }
    if ($errors === []) {
        Session::addMessageAfterRedirect(htmlescape(__('Settings saved. They apply from the next analysis.', 'assetmatch')));
    }
    Html::redirect($web . '/front/settings.php');
}
if (isset($_POST['reset'])) {
    Settings::reset($entity);
    Session::addMessageAfterRedirect(htmlescape(__('This entity follows again the settings of its parent.', 'assetmatch')));
    Html::redirect($web . '/front/settings.php');
}

$source = Settings::source($entity);

Menu::header('settings', 'settings');
TemplateRenderer::getInstance()->display('@assetmatch/settings.html.twig', [
    's'           => Settings::get($entity),
    'own'         => $source === $entity,
    'entity_name' => Dropdown::getDropdownName('glpi_entities', $entity),
    'source_name' => $source >= 0 ? Dropdown::getDropdownName('glpi_entities', $source) : '',
    'rules'       => Rules::all(),
    'sevnames'    => Rules::severities(),
    'states'      => Data::states(),
    'locations'   => Data::locationList($entity),
    // 0.5.1: ranges read from the Addressing plugin.
    'addressing_on'  => Integrations::on('addressing'),
    'addressing'     => (static function () use ($entity): array {
        $data = new Data();
        return array_map(static fn ($r) => $r + ['location_name' => $r['location'] > 0 ? $data->locationName((int) $r['location']) : ''], Addressing::forEntity($entity));
    })(),
    'types'       => ['Computer' => __('Computers', 'assetmatch'), 'Phone' => __('Phones', 'assetmatch')],
    'action'      => $web . '/front/settings.php',
    'variables'   => Naming::variables(),
    'aliases'     => array_combine(array_keys(Naming::variables()), array_map([Naming::class, 'alias'], array_keys(Naming::variables()))),
    'integrations_on'   => array_merge(array_values(array_filter(array_keys(Integrations::all()), [Integrations::class, 'on'])), \GlpiPlugin\Assetmatch\Mdm::connections(true) !== [] ? ['mdm'] : []),
    'integration_names' => array_map(static fn ($i) => $i['name'], Integrations::all()) + ['mdm' => __('an MDM', 'assetmatch')],
]);
Menu::footer();
