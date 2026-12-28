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

namespace GlpiPlugin\Assetmatch\Compat;

use Toolbox;

/**
 * HTTP calls for GLPI 11 and GLPI 12.
 *
 * GLPI 12 removed Toolbox::callCurl(); its replacement is
 * Glpi\Toolbox\HttpClient, which GLPI 11 does not have. call() takes the
 * arguments of Toolbox::callCurl() and gives the same result: the body of
 * the answer whatever its HTTP code, '' with $msgerr filled when the server
 * cannot be reached, and the HTTP code in $curl_info['http_code']. The
 * proxy set in GLPI is used in both cases.
 */
final class Curl
{
    /**
     * @param array<int|string, mixed> $eopts cURL options: CURLOPT_POST,
     *        CURLOPT_CUSTOMREQUEST, CURLOPT_POSTFIELDS, CURLOPT_HTTPHEADER,
     *        CURLOPT_TIMEOUT are read under GLPI 12
     */
    public static function call(
        string $url,
        array $eopts = [],
        &$msgerr = null,
        &$curl_error = null,
        bool $check_url_safeness = false,
        ?array &$curl_info = null
    ): string {
        $msgerr     = '';
        $curl_error = '';
        $curl_info  = ['http_code' => 0];

        if (!class_exists(\Glpi\Toolbox\HttpClient::class)) {
            return (string) Toolbox::callCurl($url, $eopts, $msgerr, $curl_error, $check_url_safeness, $curl_info);
        }

        $method = isset($eopts[CURLOPT_CUSTOMREQUEST])
            ? strtoupper((string) $eopts[CURLOPT_CUSTOMREQUEST])
            : (!empty($eopts[CURLOPT_POST]) || isset($eopts[CURLOPT_POSTFIELDS]) ? 'POST' : 'GET');
        $options = ['timeout' => (float) ($eopts[CURLOPT_TIMEOUT] ?? 30)];
        $headers = [];
        foreach ((array) ($eopts[CURLOPT_HTTPHEADER] ?? []) as $line) {
            $pos = strpos((string) $line, ':');
            if ($pos !== false) {
                $headers[trim(substr((string) $line, 0, $pos))] = trim(substr((string) $line, $pos + 1));
            }
        }
        if ($headers !== []) {
            $options['headers'] = $headers;
        }
        if (isset($eopts[CURLOPT_POSTFIELDS])) {
            $options['body'] = $eopts[CURLOPT_POSTFIELDS];
        }

        try {
            $response  = (new \Glpi\Toolbox\HttpClient())->request($method, $url, $options);
            $body      = $response->getContent(false);
            $curl_info = ['http_code' => $response->getStatusCode()];
        } catch (\Throwable $e) {
            $curl_error = $e->getMessage();
            $msgerr     = sprintf(__('Connection failed. If you use a proxy, please configure it. (%s)'), $curl_error);

            return '';
        }
        if ($body === '') {
            $msgerr = __('No data available on the website');
        }

        return $body;
    }
}
