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

/*
 * Every text of the plugin (__('...', 'assetmatch') in the PHP files and
 * the templates) must be in each translation file with a translation (used
 * by the "Checks" workflow).
 *
 * Usage: php tools/check-locales.php <plugin dir>
 */

$root  = rtrim($argv[1] ?? '.', '/');
$files = array_merge(
    glob($root . '/*.php') ?: [],
    glob($root . '/{src,src/*,front,public}/*.php', GLOB_BRACE) ?: [],
    glob($root . '/templates/*.twig') ?: []
);

$texts   = [];
$pattern = '/__\(\s*([\'"])((?:\\\\.|(?!\1).)*)\1\s*,\s*[\'"]assetmatch[\'"]\s*\)/s';
foreach ($files as $file) {
    preg_match_all($pattern, (string) file_get_contents($file), $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
        $texts[stripcslashes($match[2])] = basename($file);
    }
}

$errors = 0;
foreach (glob($root . '/locales/*.po') ?: [] as $po) {
    $content      = (string) file_get_contents($po);
    $translations = [];
    preg_match_all('/^msgid "((?:\\\\.|[^"])*)"\nmsgstr "((?:\\\\.|[^"])*)"/m', $content, $pairs, PREG_SET_ORDER);
    foreach ($pairs as $pair) {
        $translations[stripcslashes($pair[1])] = stripcslashes($pair[2]);
    }
    foreach ($texts as $text => $file) {
        if (($translations[$text] ?? '') === '') {
            $errors++;
            echo sprintf("MISSING  %s (%s) in %s\n", $text, $file, basename($po));
        }
    }
}

echo sprintf("%d text(s), %d missing translation(s)\n", count($texts), $errors);
exit($errors > 0 || $texts === [] ? 1 : 0);
