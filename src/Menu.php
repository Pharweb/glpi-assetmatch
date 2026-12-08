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
use Glpi\Application\View\TemplateRenderer;
use Html;
use Session;

/**
 * Entry of the plugin in the "Assets" menu, and the navigation of its pages
 * (same component as in the other plugins).
 */
class Menu extends CommonGLPI
{
    /** Right of the plugin: READ to see, UPDATE to correct the anomalies, run the analysis and configure. */
    public const RIGHT = 'plugin_assetmatch';

    public static function getTypeName($nb = 0)
    {
        return __('Asset reconciliation', 'assetmatch');
    }

    public static function getMenuName()
    {
        return __('Asset reconciliation', 'assetmatch');
    }

    public static function getIcon()
    {
        return 'ti ti-arrows-exchange';
    }

    public static function canView(): bool
    {
        return Session::haveRight(self::RIGHT, READ);
    }

    public static function canEdit(): bool
    {
        return Session::haveRight(self::RIGHT, UPDATE);
    }

    /**
     * Pages of the plugin, in menu order.
     *
     * @return array<string, array{title: string, page: string, icon: string, color: string, right?: bool}>
     */
    public static function getPages(): array
    {
        $web = Compat\Glpi::webDir(false);

        return [
            'dashboard' => ['title' => __('Dashboard', 'assetmatch'), 'page' => $web . '/front/dashboard.php', 'icon' => 'ti ti-layout-dashboard', 'color' => 'primary'],
            'people'    => ['title' => __('People', 'assetmatch'), 'page' => $web . '/front/people.php', 'icon' => 'ti ti-users', 'color' => 'azure'],
            'assets'    => ['title' => __('Assets', 'assetmatch'), 'page' => $web . '/front/assets.php', 'icon' => 'ti ti-devices', 'color' => 'teal'],
            'anomalies' => ['title' => __('Anomalies', 'assetmatch'), 'page' => $web . '/front/anomalies.php', 'icon' => 'ti ti-alert-triangle', 'color' => 'orange'],
            'proposals' => ['title' => __('Proposals', 'assetmatch'), 'page' => $web . '/front/proposals.php', 'icon' => 'ti ti-wand', 'color' => 'pink'],
            'followup'  => ['title' => __('Follow-up', 'assetmatch'), 'page' => $web . '/front/followup.php', 'icon' => 'ti ti-history', 'color' => 'purple'],
            // Read only: the configuration opens on the guide.
            'settings'  => ['title' => __('Configuration', 'assetmatch'), 'page' => $web . (self::canEdit() ? '/front/settings.php' : '/front/guide.php'), 'icon' => 'ti ti-settings', 'color' => 'secondary', 'right' => true],
        ];
    }

    /** @return array<string, array{title: string, icon: string, url: string, separator?: bool}> */
    public static function getSettingsTabs(): array
    {
        $web = Compat\Glpi::webDir();
        if (!self::canEdit()) {
            return ['guide' => ['title' => __('Guide', 'assetmatch'), 'icon' => 'ti ti-book', 'url' => $web . '/front/guide.php']];
        }

        return [
            'settings' => ['title' => __('Rules and thresholds', 'assetmatch'), 'icon' => 'ti ti-adjustments', 'url' => $web . '/front/settings.php'],
            'forms'    => ['title' => __('Handover forms', 'assetmatch'), 'icon' => 'ti ti-file-certificate', 'url' => $web . '/front/forms.php'],
            'mdm'      => ['title' => __('MDM', 'assetmatch'), 'icon' => 'ti ti-device-mobile-cog', 'url' => $web . '/front/mdm.php'],
            'integrations' => ['title' => __('Integrations', 'assetmatch'), 'icon' => 'ti ti-plug-connected', 'url' => $web . '/front/integrations.php'],
            'access'   => ['title' => __('Accesses by person', 'assetmatch'), 'icon' => 'ti ti-user-shield', 'url' => $web . '/front/access.php'],
            'guide'    => ['title' => __('Guide', 'assetmatch'), 'icon' => 'ti ti-book', 'url' => $web . '/front/guide.php', 'separator' => true],
            'licence'  => ['title' => __('Licence', 'assetmatch'), 'icon' => 'ti ti-key', 'url' => $web . '/front/config.form.php'],
        ];
    }

    /** End of a page of the plugin. */
    public static function footer(): void
    {
        Html::footer();
    }

    public static function getMenuContent()
    {
        if (!static::canView()) {
            return false;
        }
        $pages = self::getPages();

        return [
            'title' => static::getMenuName(),
            'page'  => $pages['dashboard']['page'],
            'icon'  => static::getIcon(),
        ];
    }

    /**
     * Header of a page with the navigation of the plugin; on the
     * configuration, its tabs on the tinted band.
     */
    public static function header(string $current, string $sub = ''): void
    {
        $pages = self::getPages();
        Html::header($pages[$current]['title'] ?? self::getMenuName(), '', 'assets', self::class, $current);
        $sections = [];
        foreach ($pages as $key => $p) {
            $sections[$key] = [
                'title' => $p['title'],
                'icon'  => $p['icon'],
                'color' => $p['color'],
                'url'   => (string) ($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . $p['page'],
                'right' => $p['right'] ?? false,
            ];
        }
        TemplateRenderer::getInstance()->display('@assetmatch/nav.html.twig', [
            'sections' => $sections,
            'current'  => $current,
            'subs'     => $current === 'settings' ? self::getSettingsTabs() : [],
            'sub'      => $sub,
        ]);
    }
}
