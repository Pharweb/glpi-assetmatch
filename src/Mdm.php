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

use GLPIKey;
use Session;
use Toolbox;

/**
 * Mobile device management (MDM): connections, devices read from them, and
 * their matching with the phones of GLPI.
 *
 * Two kinds of connection:
 *  - Samsung Knox Manage, read by its Open API (OAuth 2.0 client
 *    credentials, then the list of the devices);
 *  - a file exported from any MDM (CSV), imported by hand.
 * Read only: nothing is written in the MDM.
 */
final class Mdm
{
    public const CONNECTIONS = 'glpi_plugin_assetmatch_mdmconnections';
    public const DEVICES     = 'glpi_plugin_assetmatch_mdmdevices';

    public const TYPES = ['knox', 'csv', 'intune'];

    /** Servers of Knox Manage, by region (docs.samsungknox.com). */
    public const KNOX_REGIONS = ['eu01', 'eu02', 'eu03', 'eu04', 'eu05', 'eu06', 'eu07', 'us01', 'us02', 'ap01', 'ap02'];

    /** Names of the fields in the answers or the files, by meaning (case and separators ignored). */
    private const FIELDS = [
        'external_id' => ['deviceid', 'mobileid', 'id', 'deviceuid', 'udid'],
        'imei'        => ['imei', 'imeimeid', 'deviceimei', 'imei1', 'imeinumber'],
        'serial'      => ['serialnumber', 'serialno', 'serial', 'deviceserialnumber', 'numerodeserie', 'nserie', 'seriennummer', 'numerodeserie'],
        'model'       => ['modelname', 'model', 'devicemodel', 'modele', 'modell', 'modelo', 'devicename'],
        'os'          => ['operatingsystem', 'osversion', 'platform', 'os', 'osname', 'platformversion', 'androidversion', 'systeme'],
        'phone'       => ['phonenumber', 'mobilenumber', 'msisdn', 'numerodetelephone', 'telephone', 'phone', 'telefonnummer', 'numerodetelefono'],
        'user'        => ['userprincipalname', 'userid', 'useremail', 'email', 'emailaddress', 'username', 'loginid', 'user', 'utilisateur', 'benutzer', 'usuario', 'mail'],
        'last_seen'   => ['lastsyncdatetime', 'lastsyncdate', 'lastconnectiondate', 'lastcommunicationdate', 'lastseen', 'lastsync', 'lastcontact', 'dernieresynchronisation', 'derniereconnexion', 'lastupdated'],
    ];

    // ------------------------------------------------------------ connections

    /** @return list<array<string, mixed>> connections of the active entities */
    public static function connections(bool $activeOnly = false): array
    {
        global $DB;

        if (!$DB->tableExists(self::CONNECTIONS)) {
            return [];
        }
        $where = getEntitiesRestrictCriteria(self::CONNECTIONS, '', '', true);
        if ($activeOnly) {
            $where['is_active'] = 1;
        }

        return iterator_to_array($DB->request(['FROM' => self::CONNECTIONS, 'WHERE' => $where, 'ORDER' => 'name']), false);
    }

    /** @return list<array<string, mixed>> every active connection (analysis, all entities) */
    public static function allActive(): array
    {
        global $DB;

        if (!$DB->tableExists(self::CONNECTIONS)) {
            return [];
        }

        return iterator_to_array($DB->request(['FROM' => self::CONNECTIONS, 'WHERE' => ['is_active' => 1]]), false);
    }

    /** @return array<string, mixed>|null */
    public static function connection(int $id): ?array
    {
        global $DB;

        $r = $DB->request(['FROM' => self::CONNECTIONS, 'WHERE' => ['id' => $id], 'LIMIT' => 1])->current();

        return $r && Session::haveAccessToEntity((int) $r['entities_id']) ? $r : null;
    }

    /** Server address checked: https, or http on this machine only (tests). */
    public static function cleanUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        $p   = parse_url($url);
        if (!\is_array($p) || empty($p['host']) || !\in_array($p['scheme'] ?? '', ['https', 'http'], true)) {
            return '';
        }
        if (($p['scheme'] ?? '') === 'http' && !\in_array($p['host'], ['127.0.0.1', 'localhost'], true)) {
            return '';
        }

        return $url;
    }

    /**
     * Saves a connection from the form.
     *
     * @param array<string, mixed> $post
     * @return int|string id, or the error
     */
    public static function save(array $post): int|string
    {
        global $DB;

        $id   = (int) ($post['id'] ?? 0);
        $old  = $id > 0 ? self::connection($id) : null;
        if ($id > 0 && $old === null) {
            return __('Connection not found.', 'assetmatch');
        }
        $type = \in_array($post['type'] ?? '', self::TYPES, true) ? (string) $post['type'] : 'knox';
        $name = trim((string) ($post['name'] ?? ''));
        if ($name === '') {
            return __('Give a name to the connection.', 'assetmatch');
        }
        $fields = [
            'name'         => mb_substr($name, 0, 150),
            'type'         => $type,
            'entities_id'  => $old !== null ? (int) $old['entities_id'] : (int) Session::getActiveEntity(),
            'is_recursive' => !empty($post['is_recursive']) ? 1 : 0,
            'is_active'    => !empty($post['is_active']) ? 1 : 0,
            'date_mod'     => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ];
        if ($type === 'knox') {
            $region = (string) ($post['region'] ?? '');
            $url    = $region === 'custom' ? self::cleanUrl((string) ($post['url'] ?? '')) : (\in_array($region, self::KNOX_REGIONS, true) ? 'https://' . $region . '.manage.samsungknox.com' : '');
            if ($url === '') {
                return __('Choose the server of Knox Manage (region), or type an https address.', 'assetmatch');
            }
            $login = trim((string) ($post['login'] ?? ''));
            if ($login === '') {
                return __('Type the client ID of the API client (with @ and the name of the tenant).', 'assetmatch');
            }
            $fields['url']   = $url;
            $fields['login'] = mb_substr($login, 0, 255);
            $secret          = (string) ($post['secret'] ?? '');
            if ($secret !== '') {
                $fields['secret'] = (new GLPIKey())->encrypt($secret);
            } elseif ($old === null || (string) $old['secret'] === '') {
                return __('Type the password of the API client.', 'assetmatch');
            }
        }
        if ($type === 'intune') {
            // 0.5.0: Intune read with the Microsoft 365 connection of AccessLife (nothing stored here).
            $al = (int) ($post['accesslife'] ?? 0);
            if (!isset(self::accessLifeConnections()[$al])) {
                return __('Choose the Microsoft 365 connection of AccessLife.', 'assetmatch');
            }
            $fields['url']   = '';
            $fields['login'] = (string) $al;
        }
        if ($id > 0) {
            $DB->update(self::CONNECTIONS, $fields, ['id' => $id]);

            return $id;
        }
        $DB->insert(self::CONNECTIONS, $fields + ['date_creation' => $fields['date_mod']]);

        return (int) $DB->insertId();
    }

    public static function delete(int $id): void
    {
        global $DB;

        if (self::connection($id) === null) {
            return;
        }
        $DB->delete(self::DEVICES, ['plugin_assetmatch_mdmconnections_id' => $id]);
        $DB->delete(self::CONNECTIONS, ['id' => $id]);
    }

    // ------------------------------------------------------------ reading

    private static function key(string $k): string
    {
        $k = mb_strtolower(trim($k));
        $t = \Transliterator::create('Any-Latin; Latin-ASCII');
        $k = $t ? (string) $t->transliterate($k) : $k;

        return (string) preg_replace('/[^a-z0-9]/', '', $k);
    }

    /**
     * A device as read (any field names) turned into the fields of the plugin.
     *
     * @param array<string, mixed> $raw
     * @return array<string, string>
     */
    public static function normalize(array $raw): array
    {
        $flat = [];
        foreach ($raw as $k => $v) {
            if (\is_scalar($v) || $v === null) {
                $flat[self::key((string) $k)] ??= trim((string) $v);
            } elseif (\is_array($v)) {
                // One level down (user: {email...}, device: {...}).
                foreach ($v as $k2 => $v2) {
                    if (\is_scalar($v2)) {
                        $flat[self::key((string) $k) . self::key((string) $k2)] ??= trim((string) $v2);
                        $flat[self::key((string) $k2)] ??= trim((string) $v2);
                    }
                }
            }
        }
        $out = [];
        foreach (self::FIELDS as $field => $names) {
            $out[$field] = '';
            foreach ($names as $n) {
                if (($flat[$n] ?? '') !== '') {
                    $out[$field] = mb_substr($flat[$n], 0, 255);
                    break;
                }
            }
        }
        $out['imei'] = preg_replace('/\D/', '', $out['imei']) ?? '';
        if ($out['external_id'] === '') {
            $out['external_id'] = $out['imei'] !== '' ? 'imei:' . $out['imei'] : ($out['serial'] !== '' ? 'sn:' . mb_strtoupper($out['serial']) : '');
        }
        $ls = $out['last_seen'];
        if (preg_match('~^(\d{1,2})[/.](\d{1,2})[/.](\d{4})(.*)$~', $ls, $m) === 1) {
            // Day first (dd/mm/yyyy), as the exports written in Europe.
            $ls = sprintf('%04d-%02d-%02d%s', $m[3], $m[2], $m[1], $m[4]);
        }
        $ts = $ls !== '' ? (ctype_digit($ls) ? (int) (\strlen($ls) > 10 ? intdiv((int) $ls, 1000) : (int) $ls) : strtotime($ls)) : false;
        $out['last_seen'] = $ts ? date('Y-m-d H:i:s', $ts) : '';

        return $out;
    }

    /**
     * The list of devices in an answer: the first list of objects found,
     * whatever the wrapper (resultValue, data, devices...).
     *
     * @return list<array<string, mixed>>|null
     */
    public static function findList(mixed $data, int $depth = 0): ?array
    {
        if (!\is_array($data) || $depth > 4) {
            return null;
        }
        if (array_is_list($data) && $data !== [] && \is_array($data[0])) {
            return $data;
        }
        foreach ($data as $v) {
            $l = self::findList($v, $depth + 1);
            if ($l !== null) {
                return $l;
            }
        }

        return null;
    }

    /**
     * Calls a Knox Manage server.
     *
     * @param array<string, string> $form
     * @return array{code: int, body: string, error: string}
     */
    private static function http(string $url, array $form, string $token = ''): array
    {
        $headers = ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        $msg  = '';
        $err  = '';
        $info = [];
        $body = \GlpiPlugin\Assetmatch\Compat\Curl::call($url, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($form),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_SSL_VERIFYPEER => true,
        ], $msg, $err, false, $info);

        return ['code' => (int) ($info['http_code'] ?? 0), 'body' => (string) $body, 'error' => $msg !== '' ? $msg : $err];
    }

    /**
     * Reads the devices of a Knox Manage connection.
     *
     * @return array{ok: bool, devices: list<array<string, mixed>>, message: string}
     */
    public static function readKnox(array $c): array
    {
        $secret = (new GLPIKey())->decrypt((string) $c['secret']);
        $base   = rtrim((string) $c['url'], '/');
        $t      = self::http($base . '/emm/oauth/token', ['grant_type' => 'client_credentials', 'client_id' => (string) $c['login'], 'client_secret' => (string) $secret]);
        $json   = json_decode($t['body'], true);
        $token  = \is_array($json) ? (string) ($json['access_token'] ?? ($json['accessToken'] ?? '')) : '';
        if ($token === '') {
            return ['ok' => false, 'devices' => [], 'message' => sprintf(__('No token from Knox Manage (HTTP %1$d). %2$s', 'assetmatch'), $t['code'], $t['error'] !== '' ? $t['error'] : __('Check the client ID (with @ and the tenant), the password and the region.', 'assetmatch'))];
        }
        $devices = [];
        $page    = 1;
        do {
            $r    = self::http($base . '/emm/oapi/device/selectDeviceList', ['pageNum' => (string) $page, 'pageSize' => '500'], $token);
            $json = json_decode($r['body'], true);
            if (!\is_array($json)) {
                return ['ok' => false, 'devices' => [], 'message' => sprintf(__('Unexpected answer of Knox Manage (HTTP %1$d). %2$s', 'assetmatch'), $r['code'], $r['error'])];
            }
            $list    = self::findList($json) ?? [];
            $before  = \count($devices);
            foreach ($list as $d) {
                if (\is_array($d)) {
                    $devices[self::normalize($d)['external_id'] ?: \count($devices)] = $d;
                }
            }
            $page++;
            // Next page only while full pages bring new devices (the server may ignore the paging).
        } while (\count($list) >= 500 && \count($devices) > $before && $page <= 40);

        return ['ok' => true, 'devices' => array_values($devices), 'message' => ''];
    }

    /** Reads a connection read over the network (Knox, Intune). */
    public static function read(array $c): array
    {
        return $c['type'] === 'intune' ? self::readIntune($c) : self::readKnox($c);
    }

    /**
     * 0.5.0 - Microsoft 365 connections of AccessLife, that can read Intune.
     *
     * @return array<int, string> id => name
     */
    public static function accessLifeConnections(): array
    {
        global $DB;

        $out = [];
        if (!Integrations::installed('accesslife') || !$DB->tableExists('glpi_plugin_accesslife_connections')) {
            return $out;
        }
        foreach ($DB->request(['SELECT' => ['id', 'name'], 'FROM' => 'glpi_plugin_accesslife_connections', 'WHERE' => ['type' => 'microsoft365'], 'ORDER' => 'name']) as $r) {
            $out[(int) $r['id']] = (string) $r['name'];
        }

        return $out;
    }

    /**
     * 0.5.0 - Reads the devices managed by Intune (Microsoft Graph,
     * deviceManagement/managedDevices), with the application of a Microsoft
     * 365 connection of AccessLife. The application needs the permission
     * DeviceManagementManagedDevices.Read.All.
     *
     * @return array{ok: bool, devices: list<array<string, mixed>>, message: string}
     */
    public static function readIntune(array $c): array
    {
        $cls    = 'GlpiPlugin\\Accesslife\\Connection';
        $reader = 'GlpiPlugin\\Accesslife\\Connector\\Microsoft365\\Microsoft365Reader';
        if (!Integrations::installed('accesslife') || !class_exists($cls) || !class_exists($reader) || !method_exists($reader, 'graphFor')) {
            return ['ok' => false, 'devices' => [], 'message' => __('AccessLife is not active, or its version cannot read Intune.', 'assetmatch')];
        }
        $conn = new $cls();
        if (!$conn->getFromDB((int) $c['login']) || (string) $conn->fields['type'] !== 'microsoft365') {
            return ['ok' => false, 'devices' => [], 'message' => __('The Microsoft 365 connection of AccessLife no longer exists.', 'assetmatch')];
        }
        try {
            $list = $reader::graphFor($conn)->getAll('/deviceManagement/managedDevices', [
                '$select' => 'id,deviceName,serialNumber,imei,userPrincipalName,emailAddress,lastSyncDateTime,operatingSystem,osVersion,model,manufacturer,phoneNumber',
            ]);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            if (stripos($msg, '403') !== false || stripos($msg, 'forbidden') !== false || stripos($msg, 'authoriz') !== false) {
                $msg .= ' ' . __('The application of the connection needs the permission DeviceManagementManagedDevices.Read.All (Microsoft Graph, application, with the consent of an administrator).', 'assetmatch');
            }

            return ['ok' => false, 'devices' => [], 'message' => sprintf(__('Intune could not be read: %s', 'assetmatch'), mb_substr($msg, 0, 400))];
        }

        return ['ok' => true, 'devices' => array_values(array_filter($list, 'is_array')), 'message' => ''];
    }

    /** 0.5.0 - The device of the MDM is a computer (Windows, macOS, Linux, ChromeOS), not a phone. */
    public static function isComputer(array $d): bool
    {
        return preg_match('/windows|mac ?os|os ?x|linux|chrome/i', (string) ($d['os'] ?? '')) === 1;
    }

    /**
     * 0.5.0 - Computers of the MDM (Intune) matched with the computers of
     * GLPI by serial number.
     *
     * @param array<int, array<string, mixed>> $computers computers of GLPI by id
     * @return array<int, array<string, mixed>> computer id => device
     */
    public static function matchComputers(array $computers, ?array $connections = null): array
    {
        global $DB;

        $connections ??= self::allActive();
        $synced = array_map(static fn ($c) => (int) $c['id'], array_filter($connections, static fn ($c) => $c['date_sync'] !== null));
        if ($synced === [] || $computers === []) {
            return [];
        }
        $index = [];
        foreach ($computers as $id => $p) {
            $v = mb_strtoupper(trim((string) ($p['serial'] ?? '')));
            if (Data::serialKey($v) !== '') {
                $index[$v][] = (int) $id;
            }
        }
        $out = [];
        foreach ($DB->request(['FROM' => self::DEVICES, 'WHERE' => ['plugin_assetmatch_mdmconnections_id' => $synced]]) as $d) {
            $k = mb_strtoupper(trim((string) $d['serial']));
            if ($k !== '' && self::isComputer($d) && \count($index[$k] ?? []) === 1) {
                $out[$index[$k][0]] = $d;
            }
        }

        return $out;
    }

    /**
     * Reads a CSV file exported from an MDM (separator ; , or tab).
     *
     * @return array{ok: bool, devices: list<array<string, mixed>>, message: string}
     */
    public static function readCsv(string $path): array
    {
        $text = (string) @file_get_contents($path, false, null, 0, 20 * 1024 * 1024);
        if ($text === '') {
            return ['ok' => false, 'devices' => [], 'message' => __('Empty or unreadable file.', 'assetmatch')];
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $text  = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $first = strtok($text, "\n") ?: '';
        $sep   = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
        $h     = fopen('php://temp', 'r+');
        fwrite($h, $text);
        rewind($h);
        $head = fgetcsv($h, 0, $sep, '"', '');
        if (!\is_array($head) || \count($head) < 2) {
            return ['ok' => false, 'devices' => [], 'message' => __('No columns found in the first line.', 'assetmatch')];
        }
        $devices = [];
        while (($row = fgetcsv($h, 0, $sep, '"', '')) !== false) {
            if ($row === [null] || \count(array_filter($row, static fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $devices[] = array_combine(array_map('strval', $head), array_pad(\array_slice($row, 0, \count($head)), \count($head), ''));
        }
        fclose($h);
        $n = $devices !== [] ? self::normalize($devices[0]) : [];
        if ($devices !== [] && $n['imei'] === '' && $n['serial'] === '') {
            return ['ok' => false, 'devices' => [], 'message' => __('No IMEI or serial number column found: the file needs one of them.', 'assetmatch')];
        }

        return ['ok' => true, 'devices' => $devices, 'message' => ''];
    }

    /**
     * Writes the devices read for a connection (replaces the former list).
     *
     * @param list<array<string, mixed>> $raw
     * @return int number of devices
     */
    public static function store(array $c, array $raw): int
    {
        global $DB;

        $now  = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $cid  = (int) $c['id'];
        $data = new Data();
        $seen = [];
        foreach ($raw as $r) {
            $n = self::normalize($r);
            if ($n['external_id'] === '' || isset($seen[$n['external_id']])) {
                continue;
            }
            $seen[$n['external_id']] = true;
            $DB->updateOrInsert(self::DEVICES, [
                'entities_id' => (int) $c['entities_id'],
                'imei'        => $n['imei'],
                'serial'      => $n['serial'],
                'model'       => $n['model'],
                'os'          => $n['os'],
                'phone'       => $n['phone'],
                'user_text'   => $n['user'],
                'users_id'    => $data->resolveContact($n['user']),
                'last_seen'   => $n['last_seen'] !== '' ? $n['last_seen'] : null,
                'data'        => json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                'date_sync'   => $now,
            ], ['plugin_assetmatch_mdmconnections_id' => $cid, 'external_id' => $n['external_id']]);
        }
        // Devices no longer in the MDM.
        $DB->delete(self::DEVICES, ['plugin_assetmatch_mdmconnections_id' => $cid, 'date_sync' => ['<', $now]]);
        $DB->update(self::CONNECTIONS, ['date_sync' => $now, 'last_count' => \count($seen), 'last_error' => ''], ['id' => $cid]);

        return \count($seen);
    }

    /**
     * Reads a Knox connection now and keeps its devices.
     *
     * @return array{ok: bool, count: int, message: string}
     */
    public static function sync(array $c): array
    {
        global $DB;

        if ($c['type'] === 'csv') {
            return ['ok' => false, 'count' => 0, 'message' => __('A file connection is updated by importing a new file.', 'assetmatch')];
        }
        $r = self::read($c);
        if (!$r['ok']) {
            $DB->update(self::CONNECTIONS, ['last_error' => mb_substr($r['message'], 0, 500), 'date_error' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')], ['id' => (int) $c['id']]);

            return ['ok' => false, 'count' => 0, 'message' => $r['message']];
        }

        return ['ok' => true, 'count' => self::store($c, $r['devices']), 'message' => ''];
    }

    /** Reads every active Knox connection (before the nightly analysis). */
    public static function syncAll(): void
    {
        foreach (self::allActive() as $c) {
            if ($c['type'] !== 'csv') {
                self::sync($c);
            }
        }
    }

    /**
     * Test of a connection: token, number of devices, names of the fields of the first one.
     *
     * @return array{ok: bool, message: string, fields: string[], sample: array<string, string>}
     */
    public static function test(array $c): array
    {
        $r = self::read($c);
        if (!$r['ok']) {
            return ['ok' => false, 'message' => $r['message'], 'fields' => [], 'sample' => []];
        }
        $first = $r['devices'][0] ?? [];

        return [
            'ok'      => true,
            'message' => sprintf(_n('Connection working: %d device.', 'Connection working: %d devices.', \count($r['devices']), 'assetmatch'), \count($r['devices'])),
            'fields'  => array_map('strval', array_keys($first)),
            'sample'  => $first !== [] ? self::normalize($first) : [],
        ];
    }

    // ------------------------------------------------------------ matching

    /** Entities covered by a connection. */
    public static function entitiesOf(array $c): array
    {
        $e = (int) $c['entities_id'];

        return (int) $c['is_recursive'] === 1 ? array_map('intval', array_values(getSonsOf('glpi_entities', $e))) : [$e];
    }

    /**
     * Devices of the active connections, with the GLPI phone each one matches
     * (IMEI or serial number in the serial or inventory number of the phone).
     *
     * @param array<int, array<string, mixed>> $phones phones of GLPI by id
     * @return array{devices: list<array<string, mixed>>, byPhone: array<int, array<string, mixed>>, covered: array<int, bool>}
     */
    public static function match(array $phones, ?array $connections = null): array
    {
        global $DB;

        $connections ??= self::allActive();
        $covered = [];
        $synced  = [];
        foreach ($connections as $c) {
            if ($c['date_sync'] === null) {
                continue;
            }
            $synced[] = (int) $c['id'];
            foreach (self::entitiesOf($c) as $e) {
                $covered[$e] = true;
            }
        }
        $index = [];
        foreach ($phones as $id => $p) {
            foreach (['serial', 'otherserial'] as $f) {
                $v = mb_strtoupper(trim((string) ($p[$f] ?? '')));
                if ($v !== '') {
                    $index[$v][] = (int) $id;
                    $digits = preg_replace('/\D/', '', $v) ?? '';
                    if (\strlen($digits) >= 14) {
                        $index[$digits][] = (int) $id;
                    }
                }
            }
        }
        $devices = [];
        $byPhone = [];
        if ($synced !== []) {
            foreach ($DB->request(['FROM' => self::DEVICES, 'WHERE' => ['plugin_assetmatch_mdmconnections_id' => $synced]]) as $d) {
                $match = 0;
                foreach ([(string) $d['imei'], mb_strtoupper(trim((string) $d['serial']))] as $k) {
                    if ($k !== '' && !empty($index[$k])) {
                        $match = $index[$k][0];
                        break;
                    }
                }
                $d['phones_id'] = $match;
                $devices[]      = $d;
                if ($match > 0) {
                    $byPhone[$match] = $d;
                }
            }
        }

        return ['devices' => $devices, 'byPhone' => $byPhone, 'covered' => $covered];
    }

    /** @return list<array<string, mixed>> devices of a connection, for its page */
    public static function devices(int $cid, array $phones): array
    {
        $c = self::connection($cid);
        if ($c === null) {
            return [];
        }
        $m    = self::match($phones, [$c]);
        $data = new Data();
        // 0.5.0: computers of Intune, matched by serial number.
        $computers = $c['type'] === 'intune' ? $data->assets('Computer') : [];
        $byDevice  = [];
        foreach (self::matchComputers($computers, [$c]) as $cid => $d) {
            $byDevice[(int) $d['id']] = (int) $cid;
        }

        return array_map(static function ($d) use ($data, $phones, $computers, $byDevice) {
            $cid = $byDevice[(int) $d['id']] ?? 0;

            return $d + [
                'user_name'  => (int) $d['users_id'] > 0 ? $data->userName((int) $d['users_id']) : '',
                'phone_url'  => (int) $d['phones_id'] > 0 ? Data::formUrl('Phone', (int) $d['phones_id']) : ($cid > 0 ? Data::formUrl('Computer', $cid) : ''),
                'phone_name' => (int) $d['phones_id'] > 0 ? (string) ($phones[(int) $d['phones_id']]['name'] ?? '') : ($cid > 0 ? (string) ($computers[$cid]['name'] ?? '') : ''),
                'seen'       => $d['last_seen'] ? \Html::convDateTime((string) $d['last_seen']) : '',
            ];
        }, $m['devices']);
    }

    /** @return array<string, mixed>|null */
    public static function device(int $id): ?array
    {
        global $DB;

        $r = $DB->request(['FROM' => self::DEVICES, 'WHERE' => ['id' => $id], 'LIMIT' => 1])->current();

        return $r && Session::haveAccessToEntity((int) $r['entities_id']) ? $r : null;
    }

    public static function deviceName(array $d): string
    {
        $model = trim((string) $d['model']);
        $id    = (string) $d['imei'] !== '' ? 'IMEI ' . $d['imei'] : (string) $d['serial'];

        return trim(($model !== '' ? $model . ' ' : '') . ($id !== '' ? '(' . $id . ')' : ''));
    }

    /**
     * Creates the GLPI phone of a device seen only in the MDM.
     *
     * @return int|string id of the phone, or the error
     */
    public static function createPhone(int $devices_id): int|string
    {
        $d = self::device($devices_id);
        if ($d === null) {
            return __('Device not found.', 'assetmatch');
        }
        if (!\Phone::canCreate()) {
            return __('You cannot create phones in GLPI.', 'assetmatch');
        }
        $phone = new \Phone();
        $id    = $phone->add([
            'name'        => trim((string) $d['model']) !== '' ? (string) $d['model'] : __('Phone', 'assetmatch'),
            'entities_id' => (int) $d['entities_id'],
            'serial'      => (string) $d['serial'] !== '' ? (string) $d['serial'] : (string) $d['imei'],
            'otherserial' => (string) $d['serial'] !== '' && (string) $d['imei'] !== '' ? (string) $d['imei'] : '',
            'users_id'    => (int) $d['users_id'],
            'comment'     => trim(implode("\n", array_filter([
                (string) $d['imei'] !== '' ? 'IMEI: ' . $d['imei'] : '',
                (string) $d['phone'] !== '' ? __('Number', 'assetmatch') . ': ' . $d['phone'] : '',
                (string) $d['os'] !== '' ? 'OS: ' . $d['os'] : '',
                __('Created from the MDM by AssetMatch.', 'assetmatch'),
            ]))),
        ]);

        return $id ? (int) $id : __('GLPI refused the change.', 'assetmatch');
    }
}
