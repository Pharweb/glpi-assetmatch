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
 * Naming rules: the name an asset should have, written as a pattern with
 * variables taken from its user or its location, for example {LASTNAME}
 * or PC-{LASTNAME}-{N}.
 */
final class Naming
{
    /**
     * Variables of the patterns: name => [description, kind]. Each one has a
     * French alias ({NOM}, {PRENOM}...), the language of the first users.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function variables(): array
    {
        return [
            '{LASTNAME}'  => [__('Last name in capitals', 'assetmatch'), 'person'],
            '{Lastname}'  => [__('Last name, first letter in capital', 'assetmatch'), 'person'],
            '{lastname}'  => [__('Last name in small letters', 'assetmatch'), 'person'],
            '{FIRSTNAME}' => [__('First name in capitals', 'assetmatch'), 'person'],
            '{Firstname}' => [__('First name, first letter in capital', 'assetmatch'), 'person'],
            '{firstname}' => [__('First name in small letters', 'assetmatch'), 'person'],
            '{F}'         => [__('Initial of the first name, in capital', 'assetmatch'), 'person'],
            '{f}'         => [__('Initial of the first name, in small letter', 'assetmatch'), 'person'],
            '{LOGIN}'     => [__('Login in capitals', 'assetmatch'), 'person'],
            '{login}'     => [__('Login in small letters', 'assetmatch'), 'person'],
            '{LOCATION}'  => [__('Name of the location of the asset, in capitals', 'assetmatch'), 'location'],
            '{N}'         => [__('A number (one digit or more)', 'assetmatch'), 'free'],
            '{*}'         => [__('Anything (any text, also empty)', 'assetmatch'), 'free'],
        ];
    }

    /** French alias of a variable ('' when none). */
    public static function alias(string $variable): string
    {
        return (string) (array_flip(self::aliases())[$variable] ?? '');
    }

    /** @return array<string, string> French aliases */
    private static function aliases(): array
    {
        return [
            '{NOM}' => '{LASTNAME}', '{Nom}' => '{Lastname}', '{nom}' => '{lastname}',
            '{PRENOM}' => '{FIRSTNAME}', '{Prenom}' => '{Firstname}', '{prenom}' => '{firstname}',
            '{P}' => '{F}', '{p}' => '{f}', '{IDENTIFIANT}' => '{LOGIN}', '{identifiant}' => '{login}', '{LIEU}' => '{LOCATION}',
        ];
    }

    public static function normalize(string $pattern): string
    {
        return strtr($pattern, self::aliases());
    }

    /** The pattern needs a user (a person variable). */
    public static function needsPerson(string $pattern): bool
    {
        $p = self::normalize($pattern);
        foreach (self::variables() as $v => [, $kind]) {
            if ($kind === 'person' && str_contains($p, $v)) {
                return true;
            }
        }

        return false;
    }

    /** Text without accents, spaces turned into hyphens (when "plain" is on). */
    public static function plain(string $s, bool $plain): string
    {
        $s = trim($s);
        if (!$plain) {
            return $s;
        }
        $t = \Transliterator::create('Any-Latin; Latin-ASCII');
        $s = $t ? (string) $t->transliterate($s) : $s;
        $s = (string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $s);

        return trim((string) preg_replace('/-+/', '-', $s), '-');
    }

    private static function cap(string $s): string
    {
        return mb_strtoupper(mb_substr($s, 0, 1)) . mb_strtolower(mb_substr($s, 1));
    }

    /**
     * Values of the variables for a user and a location.
     *
     * @param array<string, mixed>|null $user
     * @return array<string, string>
     */
    public static function values(?array $user, string $location, bool $plain): array
    {
        $last  = self::plain((string) ($user['realname'] ?? ''), $plain);
        $first = self::plain((string) ($user['firstname'] ?? ''), $plain);
        $login = self::plain((string) ($user['name'] ?? ''), $plain);
        $loc   = self::plain($location, $plain);

        return [
            '{LASTNAME}' => mb_strtoupper($last), '{Lastname}' => self::cap($last), '{lastname}' => mb_strtolower($last),
            '{FIRSTNAME}' => mb_strtoupper($first), '{Firstname}' => self::cap($first), '{firstname}' => mb_strtolower($first),
            '{F}' => mb_strtoupper(mb_substr($first, 0, 1)), '{f}' => mb_strtolower(mb_substr($first, 0, 1)),
            '{LOGIN}' => mb_strtoupper($login), '{login}' => mb_strtolower($login),
            '{LOCATION}' => mb_strtoupper($loc),
        ];
    }

    /**
     * Checks a name against a pattern.
     *
     * @param array<string, string> $values
     * @return array{ok: bool, expected: string, exact: bool, missing: bool}
     *   expected: the name awaited (the pattern itself when it has free parts);
     *   exact: the expected name is a single one; missing: a variable has no value
     */
    public static function check(string $name, string $pattern, array $values): array
    {
        $pattern = self::normalize($pattern);
        $missing = false;
        $regex   = '';
        $exact   = true;
        $parts   = preg_split('/(\{[A-Za-z*]+\})/', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $expected = '';
        foreach ($parts as $part) {
            if ($part === '{N}') {
                $regex .= '[0-9]+';
                $expected .= '{N}';
                $exact = false;
            } elseif ($part === '{*}') {
                $regex .= '.*';
                $expected .= '*';
                $exact = false;
            } elseif (isset($values[$part])) {
                if ($values[$part] === '') {
                    $missing = true;
                }
                $regex    .= preg_quote($values[$part], '/');
                $expected .= $values[$part];
            } else {
                $regex    .= preg_quote($part, '/');
                $expected .= $part;
            }
        }

        return [
            'ok'       => !$missing && preg_match('/^' . $regex . '$/u', trim($name)) === 1,
            'expected' => $expected,
            'exact'    => $exact,
            'missing'  => $missing,
        ];
    }
}
