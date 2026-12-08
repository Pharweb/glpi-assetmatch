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

namespace GlpiPlugin\Assetmatch;

use CommonDBTM;
use CommonGLPI;

/**
 * Tab "Reconciliation" on the forms of the users, computers, phones and
 * lines: links seen by the plugin and anomalies of the item.
 */
class Tab extends CommonGLPI
{
    public const ITEMTYPES = [\User::class, \Computer::class, \Phone::class, \Line::class];

    public static function getTypeName($nb = 0)
    {
        return __('Reconciliation', 'assetmatch');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($withtemplate || !$item instanceof CommonDBTM || $item->isNewItem() || !Menu::canView()) {
            return '';
        }
        $n = self::countFor($item);

        return self::createTabEntry(__('Reconciliation', 'assetmatch'), $n, null, Menu::getIcon());
    }

    private static function countFor(CommonDBTM $item): int
    {
        $where = ['state' => 'open'] + getEntitiesRestrictCriteria(Anomaly::TABLE, '', '', false);
        if ($item instanceof \User) {
            $where['users_id'] = (int) $item->getID();
        } else {
            $where['itemtype'] = $item::class;
            $where['items_id'] = (int) $item->getID();
        }

        return countElementsInTable(Anomaly::TABLE, $where);
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof CommonDBTM || !Menu::canView()) {
            return false;
        }
        $web = Compat\Glpi::webDir();
        if ($item instanceof \User) {
            $p = Person::detail((int) $item->getID());
            if ($p === null) {
                echo '<div class="alert alert-info">' . htmlescape(__('This person has no equipment in the active entities.', 'assetmatch')) . '</div>';

                return true;
            }
            \Glpi\Application\View\TemplateRenderer::getInstance()->display('@assetmatch/person_body.html.twig', ['p' => $p, 'web' => $web, 'embedded' => true]);

            return true;
        }
        $rows = iterator_to_array($GLOBALS['DB']->request([
            'FROM'  => Anomaly::TABLE,
            'WHERE' => ['itemtype' => $item::class, 'items_id' => (int) $item->getID(), 'state' => Anomaly::ACTIVE] + getEntitiesRestrictCriteria(Anomaly::TABLE, '', '', false),
            'ORDER' => ['severity DESC', 'id DESC'],
        ]), false);
        $info = null;
        if (\in_array($item::class, Settings::ASSET_TYPES, true)) {
            $data = new Data();
            $user = (int) ($item->fields['users_id'] ?? 0);
            $det  = $data->resolveContact((string) ($item->fields['contact'] ?? ''));
            // 0.4.0: inventory agent of the asset.
            $agent = $data->assets($item::class, [getTableForItemType($item::class) . '.id' => (int) $item->getID()])[(int) $item->getID()] ?? [];
            $info = [
                'agent'        => (string) ($agent['agent_label'] ?? ''),
                'agent_family' => (string) ($agent['agent_family'] ?? ''),
                'agent_seen'   => !empty($agent['last_contact']) ? \Html::convDateTime((string) $agent['last_contact']) : '',
                'by_name'      => (string) ($agent['detected_how'] ?? '') === 'name',
                'user'     => $user > 0 ? $data->userName($user) : '',
                'user_url' => $user > 0 ? $web . '/front/person.php?id=' . $user : '',
                'detected' => $det > 0 ? $data->userName($det) : '',
                'det_url'  => $det > 0 ? $web . '/front/person.php?id=' . $det : '',
                'contact'  => (string) ($item->fields['contact'] ?? ''),
                'differs'  => $user > 0 && $det > 0 && $user !== $det,
                'plan_url' => Integrations::planLinks($item::class, [(int) $item->getID()])[(int) $item->getID()] ?? '',
                'reservable' => Integrations::reservable($item::class, [(int) $item->getID()]) !== [],
                'compliance' => $item instanceof \Computer ? (Integrations::compliance([(int) $item->getID()])[(int) $item->getID()] ?? null) : null,
            ];
        }
        \Glpi\Application\View\TemplateRenderer::getInstance()->display('@assetmatch/item_tab.html.twig', [
            'info'      => $info,
            'anomalies' => Anomaly::describe($rows),
            'can_edit'  => Menu::canEdit(),
            'action'    => $web . '/front/anomalies.php',
            'back'      => $item::getFormURLWithID((int) $item->getID()),
        ]);

        return true;
    }
}
