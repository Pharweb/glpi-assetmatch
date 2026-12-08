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

use CommonGLPI;
use Html;
use Session;

/**
 * Adds an "Asset reconciliation" tab on the GLPI profiles for the right
 * of the plugin: Read (see the reconciliation), Update (correct the
 * anomalies, run the analysis, configure).
 */
class Profile extends \Profile
{
    /**
     * @return array<int, array{itemtype: class-string, label: string, field: string, rights: array<int, string>, default: int}>
     */
    public static function getAllRights(): array
    {
        return [
            [
                'itemtype' => Menu::class,
                'label'    => __('Asset reconciliation', 'assetmatch'),
                'field'    => Menu::RIGHT,
                'rights'   => [READ => __('Read'), UPDATE => __('Update')],
                'default'  => READ | UPDATE,
            ],
        ];
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item instanceof \Profile && $item->getField('id')) {
            return self::createTabEntry(Menu::getTypeName(), 0, null, Menu::getIcon());
        }

        return '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if ($item instanceof \Profile && $item->getField('id')) {
            (new self())->showRightsForm((int) $item->getID());
        }

        return true;
    }

    public function showRightsForm(int $profiles_id): void
    {
        $profile = new \Profile();
        if (!$profile->can($profiles_id, READ)) {
            return;
        }
        $can_edit = Session::haveRight(\Profile::$rightname, UPDATE);

        echo "<div class='spaced'>";
        if ($can_edit) {
            echo "<form method='post' action='" . htmlescape(\Profile::getFormURL()) . "'>";
        }
        $profile->displayRightsChoiceMatrix(self::getAllRights(), [
            'canedit' => $can_edit,
            'title'   => Menu::getTypeName(),
        ]);
        if ($can_edit) {
            echo "<div class='text-center'>";
            echo Html::hidden('id', ['value' => $profiles_id]);
            echo Html::submit(_sx('button', 'Save'), ['name' => 'update']);
            echo '</div>';
            Html::closeForm();
        }
        echo '</div>';
    }
}
