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

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Guide shown in GLPI, as in the other plugins: the documentation of the plugin
 * (docs/<language>/*.md), in the language of the person (French, English,
 * Spanish, German; English when the page is missing), rendered with the
 * Markdown library of GLPI. The HTML written in the files is not kept
 * (escaped), links are kept only when safe.
 */
final class Guide
{
    public const LANGS = ['fr' => 'Français', 'en' => 'English', 'es' => 'Español', 'de' => 'Deutsch'];

    /** Folder of the documentation in a language. */
    private static function dir(string $lang): string
    {
        return dirname(__DIR__) . '/docs/' . $lang;
    }

    /** Language of the guide: asked one, else the one of the session, else English. */
    public static function lang(?string $asked = null): string
    {
        foreach ([(string) $asked, substr((string) ($_SESSION['glpilanguage'] ?? ''), 0, 2), 'en'] as $lang) {
            if (isset(self::LANGS[$lang]) && is_dir(self::dir($lang))) {
                return $lang;
            }
        }
        return 'en';
    }

    /**
     * Pages of a language: [id => title], the main page (usage / utilisation
     * / uso / verwendung) first, then by title.
     *
     * @return array<string, string>
     */
    public static function pages(string $lang): array
    {
        $pages = [];
        foreach (glob(self::dir($lang) . '/*.md') ?: [] as $file) {
            $id = basename($file, '.md');
            if (preg_match('/^[a-z0-9-]{1,64}$/', $id) !== 1) {
                continue;
            }
            $title = $id;
            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                if (preg_match('/^#\s+(.+)$/', $line, $m) === 1) {
                    $title = trim($m[1]);
                    break;
                }
            }
            $pages[$id] = $title;
        }
        $main = ['usage', 'utilisation', 'uso', 'verwendung'];
        uksort($pages, static function ($a, $b) use ($pages, $main) {
            $ma = in_array($a, $main, true) ? 0 : 1;
            $mb = in_array($b, $main, true) ? 0 : 1;
            return $ma <=> $mb ?: strnatcasecmp($pages[$a], $pages[$b]);
        });
        return $pages;
    }

    /** Address of a page of the guide. */
    public static function url(string $lang = '', string $page = ''): string
    {
        $query = array_filter(['lang' => $lang, 'page' => $page], static fn($v) => $v !== '');
        return Compat\Glpi::webDir() . '/front/guide.php' . ($query ? '?' . http_build_query($query) : '');
    }

    /** HTML of a page (null when it does not exist). */
    public static function html(string $lang, string $page): ?string
    {
        $pages = self::pages($lang);
        if (!isset($pages[$page])) {
            return null;
        }
        $md = (string) file_get_contents(self::dir($lang) . '/' . $page . '.md');

        // A link written as the name of the file shows the title of the page.
        $md = preg_replace_callback(
            '/\[(?:\.\.\/([a-z]{2})\/)?([a-z0-9-]{1,64})\.md\]\(/',
            static function (array $m) use ($lang) {
                $to    = $m[1] !== '' ? $m[1] : $lang;
                $title = self::pages($to)[$m[2]] ?? $m[2];
                return '[' . str_replace(['[', ']'], '', $title) . '](';
            },
            $md
        );

        // Links to the other pages of the documentation stay in the guide.
        $md = preg_replace_callback(
            '/\]\((?:\.\.\/([a-z]{2})\/)?([a-z0-9-]{1,64})\.md(#[A-Za-z0-9_-]*)?\)/',
            static function (array $m) use ($lang) {
                $to = $m[1] !== '' ? $m[1] : $lang;
                return '](' . self::url($to, $m[2]) . ($m[3] ?? '') . ')';
            },
            $md
        );

        $environment = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        $html = (string) (new MarkdownConverter($environment))->convert($md);

        // External links in a new tab.
        return preg_replace('/<a href="(https?:\/\/[^"]+)"/', '<a href="$1" target="_blank" rel="noopener noreferrer"', $html);
    }

    /** The whole guide: languages, list of the pages, page. */
    public static function show(?string $asked_lang, ?string $asked_page): void
    {
        $lang  = self::lang($asked_lang);
        $pages = self::pages($lang);
        $page  = isset($pages[(string) $asked_page]) ? (string) $asked_page : (string) array_key_first($pages);
        $html  = $page !== '' ? self::html($lang, $page) : null;
        $h     = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        echo '<div class="card"><div class="card-body">';
        echo '<div class="d-flex flex-wrap align-items-center gap-2 mb-3">';
        echo '<i class="ti ti-book-2 fs-2 text-primary" aria-hidden="true"></i>';
        echo '<h2 class="m-0 me-auto">' . $h(__('Guide', 'assetmatch')) . '</h2>';
        echo '<div class="btn-group" role="group" aria-label="' . $h(__('Language of the guide', 'assetmatch')) . '">';
        foreach (self::LANGS as $code => $name) {
            if (!is_dir(self::dir($code))) {
                continue;
            }
            echo '<a class="btn btn-sm ' . ($code === $lang ? 'btn-primary' : 'btn-outline-secondary') . '" href="' . $h(self::url($code)) . '" lang="' . $code . '"'
                . ($code === $lang ? ' aria-current="true"' : '') . '>' . $h($name) . '</a>';
        }
        echo '</div></div>';
        echo '<div class="row g-4">';
        if (count($pages) > 1) {
            echo '<nav class="col-lg-3" aria-label="' . $h(__('Pages of the guide', 'assetmatch')) . '"><div class="list-group">';
            foreach ($pages as $id => $title) {
                echo '<a class="list-group-item list-group-item-action' . ($id === $page ? ' active' : '') . '" href="' . $h(self::url($lang, $id)) . '"'
                    . ($id === $page ? ' aria-current="page"' : '') . '>' . $h($title) . '</a>';
            }
            echo '</div></nav>';
        }
        echo '<article class="' . (count($pages) > 1 ? 'col-lg-9' : 'col-12') . ' markdown pw-guide" lang="' . $lang . '">';
        echo $html ?? '<p class="text-muted">' . $h(__('No documentation found.', 'assetmatch')) . '</p>';
        echo '</article></div></div></div>';
        echo '<style>.pw-guide{max-width:62rem;line-height:1.6}.pw-guide h1{font-size:1.6rem;margin-bottom:1rem}'
            . '.pw-guide h2{font-size:1.3rem;margin-top:1.8rem}.pw-guide h3{font-size:1.1rem;margin-top:1.4rem}'
            . '.pw-guide table{width:auto;max-width:100%;display:block;overflow-x:auto;margin:1rem 0;border-collapse:collapse}.pw-guide th,.pw-guide td{border:1px solid var(--tblr-border-color,#dce1e7);padding:.35rem .6rem;vertical-align:top}'
            . '.pw-guide code{font-size:.875em}.pw-guide pre{background:var(--tblr-bg-surface-secondary,#f6f8fb);padding:.8rem;border-radius:4px;overflow:auto}'
            . '.pw-guide blockquote{border-left:3px solid var(--tblr-primary,#206bc4);padding-left:1rem;color:var(--tblr-secondary,#667382)}</style>';
    }
}
