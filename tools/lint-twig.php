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
 * Syntax check of the Twig templates of the plugin (used by the "Checks"
 * workflow). The templates are only parsed, not rendered: the functions and
 * filters of GLPI are accepted without being known.
 *
 * Usage: php tools/lint-twig.php <vendor/autoload.php of twig/twig> <templates dir>
 */

require $argv[1];

$twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader());
$twig->registerUndefinedFunctionCallback(static fn (string $name) => new \Twig\TwigFunction($name, static fn (...$args) => null, ['is_variadic' => true]));
$twig->registerUndefinedFilterCallback(static fn (string $name) => new \Twig\TwigFilter($name, static fn ($value, ...$args) => $value, ['is_variadic' => true]));

$errors = 0;
$files  = glob(rtrim($argv[2], '/') . '/*.twig') ?: [];
foreach ($files as $file) {
    try {
        $twig->parse($twig->tokenize(new \Twig\Source((string) file_get_contents($file), basename($file), $file)));
        echo 'OK     ' . basename($file) . "\n";
    } catch (\Twig\Error\SyntaxError $e) {
        $errors++;
        echo 'ERROR  ' . basename($file) . ': ' . $e->getMessage() . "\n";
    }
}

echo sprintf("%d template(s), %d error(s)\n", count($files), $errors);
exit($errors > 0 || $files === [] ? 1 : 0);
