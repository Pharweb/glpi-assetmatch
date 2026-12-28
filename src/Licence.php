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

/**
 * -------------------------------------------------------------------------
 * AssetMatch plugin for GLPI
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2026 PharWeb
 * @license   GPL-3.0-or-later https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://www.pharweb.fr/
 * -------------------------------------------------------------------------
 */

namespace GlpiPlugin\Assetmatch;

use CronTask;
use Html;
use Session;
use Toolbox;

/**
 * Licence key of the plugin, checked with the licence server of PharWeb (LicenceOps on www.pharweb.fr) with the
 * domain of this GLPI, so the key is tied to it.
 *
 *  - without a valid key the plugin does not work: only its configuration page opens, to type the key;
 *  - an expired licence keeps working (it only ends the updates and the support);
 *  - checked once a day by an automatic action, and at once when the key is saved;
 *  - when the licence server does not answer, a key already accepted keeps working 30 days;
 *  - every answer is signed by the licence server (RSA SHA-256) for this request (nonce), this product and this
 *    domain: an answer altered on the way, given by another server or replayed is refused, and the state kept in
 *    the database is checked against its signature each time, so it cannot be written by hand.
 *
 * Kept in the configuration of GLPI (context plugin:<key of the plugin>). This file is the same in every PharWeb
 * plugin: only the namespace and the constants change.
 */
final class Licence
{
    public const PLUGIN     = 'assetmatch';
    public const PRODUCT    = 'glpi-assetmatch';
    public const NAME       = 'AssetMatch';
    public const SERVER     = 'https://www.pharweb.fr/index.php?option=com_licenceops&task=licence.check&format=json';
    public const GRACE_DAYS = 30;

    /** First line of the signed text (format of LicenceOps). */
    private const SIGN_FORMAT = 'LOPS1';

    /** Public key of the licence server of PharWeb (fingerprint 99F80C8EA63E495E). */
    private const SERVER_KEY = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAz/LKIpwXlmWY2X3oqFLM
c583S0BNVMTKIXzcQFf6bqis/hn6oiPUo+eXKhMFxkebVgJcAWr0WkB5suLeNfpH
a80lScywBly2pxbvvnS5HTl9S4pIbkwuhyb8leKfRtmrfz1bqMk4vk9hnxZ5QzeB
kVE+1QPhP7gpo7lybRyHeLlrgvZ2kNzSpQFyknJtank0ktT08EYPxMhvUrZ0CrlX
1fOkV0avv5mTyjL1gcFebFfNFGlK79HRaK2Y6t9q/tVXTST8DYN9vZFaV4RXyEqV
eFK0yuSX6XgAu+PzKzgBhoUhWspnTBS9L+SJJKaBmyyi4x0aTPYZI1seO9pj664z
mQIDAQAB
-----END PUBLIC KEY-----
PEM;

    private const CONTEXT = 'plugin:' . self::PLUGIN;

    private static ?bool $valid = null;

    public static function key(): string
    {
        return trim((string) (self::values()['licence_key'] ?? ''));
    }

    public static function isWellFormed(string $key): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{2,8}(-[A-Z0-9]{4}){4}$/', $key);
    }

    /** @return array{state:string, expires:string, domain:string, checked:int, ok_at:int, offline?:int, message?:string} */
    public static function status(): array
    {
        $s = json_decode((string) (self::values()['licence_status'] ?? ''), true);
        $s = \is_array($s) ? $s : [];

        if (self::key() === '') {
            return ['state' => 'none', 'expires' => '', 'domain' => '', 'checked' => 0, 'ok_at' => 0];
        }

        return $s + ['state' => 'unchecked', 'expires' => '', 'domain' => '', 'checked' => 0, 'ok_at' => 0];
    }

    /**
     * The plugin may work: key accepted by the licence server (active or expired) less than 30 days ago, proven by
     * the answer signed by the server for this product and this domain.
     */
    public static function isValid(): bool
    {
        if (self::$valid !== null) {
            return self::$valid;
        }

        try {
            if (!self::isWellFormed(self::key())) {
                return self::$valid = false;
            }

            $s = self::status();

            // State kept by a former version, without the signed answer: checked again (once an hour at most).
            if (empty($s['proof']) && \in_array($s['state'], ['active', 'expired'], true) && (int) ($s['proof_try'] ?? 0) < time() - 3600) {
                self::save(['proof_try' => time()] + $s);
                $s = self::check();
            }

            self::$valid = \in_array($s['state'], ['active', 'expired'], true) && self::proven($s);
        } catch (\Throwable $e) {
            self::$valid = false;
        }

        return self::$valid;
    }

    /** The state kept is the one signed by the licence server for this key's product and this domain, not too old. */
    private static function proven(array $s): bool
    {
        $p = $s['proof'] ?? null;

        if (!\is_array($p) || ($p['state'] ?? '') !== $s['state']) {
            return false;
        }

        $time = (int) ($p['time'] ?? 0);

        if ($time < time() - self::GRACE_DAYS * 86400 || $time > time() + 86400) {
            return false;
        }

        return self::verify((string) ($p['state'] ?? ''), (string) ($p['expires'] ?? ''), self::domain(), (string) ($p['nonce'] ?? ''), $time, (string) ($p['sig'] ?? ''));
    }

    /** Signature of the licence server (RSA SHA-256) of: LOPS1, state, expires, product, domain, machine (none), nonce, time. */
    private static function verify(string $state, string $expires, string $domain, string $nonce, int $time, string $sig): bool
    {
        if ($nonce === '' || $sig === '' || !\function_exists('openssl_verify')) {
            return false;
        }

        $raw = base64_decode($sig, true);

        if ($raw === false) {
            return false;
        }

        $text = implode("\n", [self::SIGN_FORMAT, $state, $expires, self::PRODUCT, $domain, '', $nonce, (string) $time]);

        return openssl_verify($text, $raw, self::SERVER_KEY, OPENSSL_ALGO_SHA256) === 1;
    }

    /** Pages and calls of the plugin other than its configuration: refused without a valid key. */
    public static function requireValid(): void
    {
        if (self::isValid()) {
            return;
        }

        $url = (($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/' . self::PLUGIN) . '/front/config.form.php';
        Html::header(self::NAME);
        echo '<div class="container-fluid my-3"><div class="alert alert-warning d-flex align-items-center gap-3">'
            . '<i class="ti ti-key fs-1"></i><div><strong>' . __s('A licence key is needed to use this plugin.', 'assetmatch') . '</strong><br>'
            . __s('Type the key received with your order in the configuration of the plugin.', 'assetmatch')
            . ' <a href="' . htmlspecialchars($url, ENT_QUOTES) . '">' . __s('Open the configuration', 'assetmatch') . '</a></div></div></div>';
        Html::footer();
        exit;
    }

    /** Ajax calls of the plugin: a plain refusal without a valid key. */
    public static function requireValidAjax(): void
    {
        if (!self::isValid()) {
            http_response_code(403);
            echo json_encode(['error' => __('A licence key is needed to use this plugin.', 'assetmatch')]);
            exit;
        }
    }

    public static function saveKey(string $key): void
    {
        $key = strtoupper(trim($key));
        $old = self::key();
        \Config::setConfigurationValues(self::CONTEXT, ['licence_key' => $key]);

        if ($key !== $old) {
            \Config::setConfigurationValues(self::CONTEXT, ['licence_status' => '']);
        }

        self::$valid = null;
        self::check();

        // GLPI keeps the menu in the session: emptied so that the entry of
        // the plugin, shown only with a valid key, appears on the next page.
        if (self::isValid()) {
            unset($_SESSION['glpimenu']);
        }
    }

    /** Checks the key with the licence server now. */
    public static function check(): array
    {
        $key    = self::key();
        $before = self::status();

        if ($key === '' || !self::isWellFormed($key)) {
            self::save(['state' => $key === '' ? 'none' : 'unknown', 'checked' => time(), 'ok_at' => 0]);

            return self::status();
        }

        $msg    = '';
        $info   = null;
        $domain = self::domain();
        $nonce  = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $body   = \GlpiPlugin\Assetmatch\Compat\Curl::call(self::SERVER, [
            CURLOPT_POST       => true,
            CURLOPT_POSTFIELDS => http_build_query(['key' => $key, 'product' => self::PRODUCT, 'domain' => $domain, 'version' => self::version(), 'nonce' => $nonce]),
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_TIMEOUT    => 15,
        ], $msg, $curlError, false, $info);
        $j    = json_decode((string) $body, true);
        $code = (int) ($info['http_code'] ?? 0);

        if (!\is_array($j) || !isset($j['state']) || $j['state'] === 'busy' || ($code !== 0 && $code !== 200)) {
            // No answer: the last known state is kept (30 days of grace counted from the last accepted check).
            self::save(['offline' => 1, 'unsigned' => 0, 'message' => mb_substr($msg !== '' ? $msg : ('HTTP ' . $code), 0, 255), 'checked' => time()] + $before);

            return self::status();
        }

        // Only an answer signed by the licence server for this request is taken.
        $state   = (string) $j['state'];
        $expires = (string) ($j['expires'] ?? '');
        $time    = (int) ($j['time'] ?? 0);
        $sig     = (string) ($j['sig'] ?? '');

        if (!hash_equals($nonce, (string) ($j['nonce'] ?? '')) || !self::verify($state, $expires, $domain, $nonce, $time, $sig)) {
            self::save(['unsigned' => 1, 'offline' => 0, 'checked' => time()] + $before);

            return self::status();
        }

        $state = \in_array($state, ['active', 'expired', 'other_site', 'unknown', 'revoked'], true) ? $state : 'unknown';
        $ok    = \in_array($state, ['active', 'expired'], true);
        self::save([
            'state'   => $state,
            'expires' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires) ? $expires : '',
            'domain'  => mb_substr((string) ($j['domain'] ?? ''), 0, 255),
            'checked' => time(),
            'ok_at'   => $ok ? $time : 0,
            'proof'   => $ok ? ['state' => $state, 'expires' => $expires, 'nonce' => $nonce, 'time' => $time, 'sig' => $sig] : null,
        ]);

        return self::status();
    }

    public static function domain(): string
    {
        global $CFG_GLPI;

        // The address of GLPI as set in Setup > General, read from the database: a plugin may change the address of
        // the request in $CFG_GLPI (another plugin, for example one of access domains), which must not move the key to another domain.
        $url  = (string) (\Config::getConfigurationValues('core', ['url_base'])['url_base'] ?? '');
        $url  = $url !== '' ? $url : (string) ($CFG_GLPI['url_base'] ?? '');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return (string) preg_replace('/^www\./', '', $host);
    }

    // ------------------------------------------------------------------ automatic action (once a day)

    public static function registerCron(): void
    {
        CronTask::register(self::class, 'licence', DAY_TIMESTAMP, [
            'mode'    => CronTask::MODE_INTERNAL,
            'state'   => CronTask::STATE_WAITING,
            'comment' => '',
        ]);
    }

    /** @return array{description:string} */
    public static function cronInfo(string $name): array
    {
        return ['description' => __('Check of the licence key', 'assetmatch')];
    }

    public static function cronLicence(CronTask $task): int
    {
        $s = self::check();
        $task->log(sprintf('%s: %s', self::domain(), $s['state']) . (!empty($s['offline']) ? ' (' . ($s['message'] ?? '') . ')' : ''));

        return 1;
    }

    // ------------------------------------------------------------------ configuration page

    /** Card of the licence at the top of the configuration page (key field and state). */
    public static function showForm(bool $canEdit): void
    {
        $s     = self::status();
        $state = (string) $s['state'];
        $e     = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $valid = self::isValid();
        $tone  = $valid ? 'success' : (\in_array($state, ['none', 'unchecked'], true) ? 'info' : 'warning');
        $texts = [
            'none'       => __('No key typed: the plugin does not work until a key is typed.', 'assetmatch'),
            'unchecked'  => __('Key not checked yet.', 'assetmatch'),
            'active'     => __('Licence active for this GLPI.', 'assetmatch'),
            'expired'    => __('Licence expired: the plugin keeps working; updates and support need a renewal.', 'assetmatch'),
            'other_site' => __('This key is already used by another GLPI.', 'assetmatch'),
            'unknown'    => __('Unknown key: check what was typed.', 'assetmatch'),
            'revoked'    => __('Key revoked.', 'assetmatch'),
        ];

        echo '<div class="card mb-3"><div class="card-header"><h3 class="card-title"><i class="ti ti-key me-2"></i>' . __s('Licence', 'assetmatch') . '</h3></div><div class="card-body">';
        $text  = $texts[$state] ?? $texts['unknown'];

        if (!$valid && \in_array($state, ['active', 'expired'], true)) {
            $text = (int) ($s['proof']['time'] ?? 0) >= time() - self::GRACE_DAYS * 86400
                // A recent state that its signature does not prove (changed by hand, or GLPI moved to another address).
                ? __('This licence is not confirmed by the licence server for this GLPI: check it again with "Save and check".', 'assetmatch')
                : sprintf(__('The licence server has not answered for more than %d days: the plugin is stopped until the next successful check.', 'assetmatch'), self::GRACE_DAYS);
        }

        echo '<div class="alert alert-' . $tone . ' mb-3"><strong>' . $e($text) . '</strong>';

        if (\in_array($state, ['active', 'expired'], true) && $s['expires'] !== '') {
            echo ' ' . $e(sprintf(__('Updates and support until %s.', 'assetmatch'), Html::convDate($s['expires'])));
        }

        if ($state === 'other_site' && $s['domain'] !== '') {
            echo ' ' . $e(sprintf(__('GLPI: %s. Free the key from your account on the shop to move it.', 'assetmatch'), $s['domain']));
        }

        if (!empty($s['unsigned'])) {
            // Answer refused: not signed by the licence server of PharWeb, or not for this request.
            echo '<br>' . $e(__('The answer of the licence server is not signed or not valid.', 'assetmatch'));
        } elseif (!empty($s['offline']) && $valid) {
            $until = (int) $s['ok_at'] + self::GRACE_DAYS * 86400;
            echo '<br>' . $e(sprintf(__('The licence server did not answer: the plugin keeps working until %s.', 'assetmatch'), Html::convDateTime(date('Y-m-d H:i:s', $until))));
        } elseif (!empty($s['offline'])) {
            echo '<br>' . $e(__('The licence server did not answer.', 'assetmatch')) . ' ' . $e((string) ($s['message'] ?? ''));
        }

        if (!empty($s['checked'])) {
            echo '<br><small>' . $e(sprintf(__('Last check: %s.', 'assetmatch'), Html::convDateTime(date('Y-m-d H:i:s', (int) $s['checked'])))) . '</small>';
        }

        echo '</div>';

        if ($canEdit) {
            echo '<form method="post" action="' . $e((($GLOBALS['CFG_GLPI']['root_doc'] ?? '') . '/plugins/' . self::PLUGIN) . '/front/config.form.php') . '" class="d-flex flex-wrap gap-2 align-items-end">';
            echo '<input type="hidden" name="action" value="licence">';
            echo '<div class="flex-grow-1" style="max-width:32rem"><label class="form-label" for="plugin-licence-key">' . __s('Licence key', 'assetmatch') . '</label>'
                . '<input class="form-control font-monospace" id="plugin-licence-key" name="licence_key" value="' . $e(self::key()) . '" placeholder="XXX-XXXX-XXXX-XXXX-XXXX" autocomplete="off" spellcheck="false"></div>';
            echo '<button class="btn btn-primary" type="submit"><i class="ti ti-check me-1"></i>' . __s('Save and check', 'assetmatch') . '</button>';
            echo Html::closeForm(false);
        }

        // The address in a <code> element: left as it is by the plugins that turn addresses into links.
        echo '<p class="text-muted small mt-2 mb-0">' . str_replace('{domain}', '<code>' . $e(self::domain()) . '</code>', $e(sprintf(__('The key is checked with the licence server of PharWeb, with the address of this GLPI (%s), once a day and when it is saved.', 'assetmatch'), '{domain}'))) . '</p>';
        echo '</div></div>';
    }

    // ------------------------------------------------------------------ helpers

    /** @return array<string, mixed> */
    private static function values(): array
    {
        return \Config::getConfigurationValues(self::CONTEXT, ['licence_key', 'licence_status']);
    }

    private static function save(array $status): void
    {
        unset($status['key']);
        \Config::setConfigurationValues(self::CONTEXT, ['licence_status' => json_encode($status)]);
        self::$valid = null;
    }

    private static function version(): string
    {
        $info = \Plugin::getInfo(self::PLUGIN);

        return (string) ($info['version'] ?? '');
    }
}
