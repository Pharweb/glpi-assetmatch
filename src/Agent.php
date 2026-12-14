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

/**
 * 0.4.0 - Inventory agent of an asset, read from glpi_agents: family
 * (GLPI Agent, FusionInventory, other) and version, from its user agent
 * ("GLPI-Agent_v1.7.3", "FusionInventory-Agent_v2.6") or its version field.
 */
final class Agent
{
    public const GLPI   = 'glpi';
    public const FUSION = 'fusion';
    public const OTHER  = 'other';

    /**
     * @return array{family: string, version: string, label: string}
     */
    public static function info(string $useragent, string $version = ''): array
    {
        $ua = trim($useragent);
        $family = self::OTHER;
        $v      = '';
        if (preg_match('/^(GLPI|FusionInventory)[-_ ]?Agent[-_\/ ]*v?(\d+(?:\.\d+){0,3}(?:-\d+)?)?/i', $ua, $m) === 1) {
            $family = strcasecmp($m[1], 'GLPI') === 0 ? self::GLPI : self::FUSION;
            $v      = (string) ($m[2] ?? '');
        } elseif ($ua === '') {
            $family = '';
        }
        if ($v === '' && preg_match('/v?(\d+(?:\.\d+){0,3}(?:-\d+)?)/', $version, $m) === 1) {
            $v = $m[1];
        }

        return ['family' => $family, 'version' => $v, 'label' => self::label($family, $v, $ua)];
    }

    public static function familyName(string $family): string
    {
        return match ($family) {
            self::GLPI   => 'GLPI Agent',
            self::FUSION => 'FusionInventory',
            self::OTHER  => __('Other agent', 'assetmatch'),
            default      => __('No agent', 'assetmatch'),
        };
    }

    private static function label(string $family, string $version, string $ua): string
    {
        if ($family === '') {
            return '';
        }
        if ($family === self::OTHER) {
            return mb_substr($ua, 0, 60);
        }

        return trim(self::familyName($family) . ' ' . $version);
    }

    /**
     * Out of date for the settings: FusionInventory (no longer maintained)
     * when asked, GLPI Agent older than the minimum version.
     *
     * @param array<string, mixed> $s settings of the entity
     */
    public static function outdated(string $family, string $version, array $s): bool
    {
        if ($family === self::FUSION) {
            return !empty($s['agent_fusion']);
        }
        $min = (string) ($s['agent_min'] ?? '');
        if ($family === self::GLPI && $min !== '' && $version !== '') {
            return version_compare(self::numeric($version), self::numeric($min), '<');
        }

        return false;
    }

    /** "2.2.5-1" → "2.2.5.1", for version_compare(). */
    private static function numeric(string $v): string
    {
        return str_replace('-', '.', $v);
    }

    /**
     * 0.11.0 - Name of the computer when the agent was installed: what comes
     * before the date in the name of the agent (NAME-2024-12-20-09-50-10).
     * "" when the name of the agent has no date.
     */
    public static function nameOf(string $agent): string
    {
        return preg_match('/^(.+)-\d{4}-\d{2}-\d{2}-\d{2}-\d{2}-\d{2}$/', trim($agent), $m) ? $m[1] : '';
    }
}
