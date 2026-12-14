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
 * Names and links of the items listed on a page, read in one query per
 * type; texts that explain an anomaly or a change.
 */
final class Names
{
    /** @var array<string, array<int, string>> */
    private array $names = [];

    /** @var array<string, array<int, string>> */
    private array $urls = [];

    /**
     * @param list<array<string, mixed>> $rows rows with itemtype and items_id
     */
    public static function load(array $rows): self
    {
        global $DB;

        $self = new self();
        $ids  = [];
        foreach ($rows as $r) {
            $ids[(string) $r['itemtype']][(int) $r['items_id']] = true;
        }
        foreach ($ids as $type => $list) {
            $list = array_keys($list);
            switch ($type) {
                case 'Computer':
                case 'Phone':
                    foreach ($DB->request(['SELECT' => ['id', 'name', 'serial'], 'FROM' => getTableForItemType($type), 'WHERE' => ['id' => $list]]) as $r) {
                        $self->names[$type][(int) $r['id']] = trim((string) $r['name']) !== '' ? (string) $r['name'] : sprintf(__('%1$s #%2$d', 'assetmatch'), Data::typeName($type), (int) $r['id']);
                    }
                    break;
                case 'Line':
                    foreach ($DB->request(['SELECT' => ['id', 'name', 'caller_num'], 'FROM' => 'glpi_lines', 'WHERE' => ['id' => $list]]) as $r) {
                        $self->names[$type][(int) $r['id']] = trim((string) $r['name'] . ((string) $r['caller_num'] !== '' && (string) $r['caller_num'] !== (string) $r['name'] ? ' (' . $r['caller_num'] . ')' : ''));
                    }
                    break;
                case 'Item_DeviceSimcard':
                    foreach ($DB->request(['SELECT' => ['id', 'serial'], 'FROM' => 'glpi_items_devicesimcards', 'WHERE' => ['id' => $list]]) as $r) {
                        $self->names[$type][(int) $r['id']] = (string) $r['serial'] !== '' ? sprintf(__('SIM %s', 'assetmatch'), $r['serial']) : sprintf(__('SIM #%d', 'assetmatch'), (int) $r['id']);
                    }
                    break;
                case 'MdmDevice':
                    foreach ($DB->request(['SELECT' => ['id', 'model', 'imei', 'serial', 'plugin_assetmatch_mdmconnections_id'], 'FROM' => Mdm::DEVICES, 'WHERE' => ['id' => $list]]) as $r) {
                        $self->names[$type][(int) $r['id']] = Mdm::deviceName($r);
                        $self->urls[$type][(int) $r['id']]  = Compat\Glpi::webDir() . '/front/mdm.php?id=' . (int) $r['plugin_assetmatch_mdmconnections_id'] . '&device=' . (int) $r['id'];
                    }
                    break;
                case 'Location':
                    // 0.5.1: full name and entity of the location.
                    foreach ($DB->request(['SELECT' => ['id', 'completename', 'entities_id'], 'FROM' => 'glpi_locations', 'WHERE' => ['id' => $list]]) as $r) {
                        $self->names[$type][(int) $r['id']] = sprintf(__('%1$s (entity %2$s)', 'assetmatch'), (string) $r['completename'], \Dropdown::getDropdownName('glpi_entities', (int) $r['entities_id']));
                    }
                    break;
                case 'User':
                    $data = new Data();
                    foreach ($list as $id) {
                        $self->names[$type][$id] = $data->userName($id);
                    }
                    break;
            }
        }

        return $self;
    }

    public function name(string $itemtype, int $id): string
    {
        return $this->names[$itemtype][$id] ?? sprintf(__('%1$s #%2$d', 'assetmatch'), Data::typeName($itemtype), $id);
    }

    public function url(string $itemtype, int $id): string
    {
        if ($itemtype === 'User') {
            return Compat\Glpi::webDir() . '/front/person.php?id=' . $id;
        }
        if ($itemtype === 'MdmDevice') {
            return $this->urls[$itemtype][$id] ?? '';
        }

        return Data::formUrl($itemtype, $id);
    }

    /** What the analysis saw, in one sentence. */
    public static function detail(string $rule, array $d, Data $data): string
    {
        $user = static fn ($id): string => $data->userName((int) $id);

        return match ($rule) {
            'user_mismatch'     => sprintf(__('Assigned to %1$s, used by %2$s (session %3$s).', 'assetmatch'), $user($d['user'] ?? 0), $user($d['detected'] ?? 0), (string) ($d['contact'] ?? '')),
            'no_user'           => (int) ($d['detected'] ?? 0) > 0
                ? sprintf(__('Detected user: %s.', 'assetmatch'), $user($d['detected']))
                : ((string) ($d['contact'] ?? '') !== '' ? sprintf(__('Session seen: %s (no matching GLPI user).', 'assetmatch'), (string) $d['contact']) : __('No session seen by the agent.', 'assetmatch')),
            'departed'          => sprintf(__('In the name of %s, disabled or deleted.', 'assetmatch'), $user($d['user'] ?? 0)),
            'location_mismatch' => sprintf(__('Asset: %1$s — user: %2$s.', 'assetmatch'), $data->locationName((int) ($d['asset_location'] ?? 0)), $data->locationName((int) ($d['user_location'] ?? 0))),
            'sim_line_user'     => sprintf(__('Line: %1$s — phone: %2$s.', 'assetmatch'), $user($d['line_user'] ?? 0), $user($d['phone_user'] ?? 0)),
            'silent'            => sprintf(__('Last inventory: %s.', 'assetmatch'), \Html::convDateTime((string) ($d['seen'] ?? ''))),
            'multiple'          => sprintf(_n('%1$d asset of type %2$s.', '%1$d assets of type %2$s.', \count($d['ids'] ?? []), 'assetmatch'), \count($d['ids'] ?? []), Data::typeName((string) ($d['type'] ?? ''))),
            'naming'            => !empty($d['missing'])
                ? sprintf(__('Name “%1$s”: the rule %2$s cannot be checked, a value is missing on the user or the location.', 'assetmatch'), (string) ($d['name'] ?? ''), (string) ($d['pattern'] ?? ''))
                : sprintf(__('Name “%1$s”, expected “%2$s” (rule %3$s).', 'assetmatch'), (string) ($d['name'] ?? ''), (string) ($d['expected'] ?? ''), (string) ($d['pattern'] ?? '')),
            'mdm_missing'       => trim(((int) ($d['user'] ?? 0) > 0 ? sprintf(__('User in the MDM: %s.', 'assetmatch'), $user($d['user'])) : '') . ' ' . ((string) ($d['imei'] ?? '') !== '' ? 'IMEI ' . $d['imei'] : '')),
            'mdm_absent'        => (string) ($d['serial'] ?? '') !== '' ? sprintf(__('Serial number in GLPI: %s.', 'assetmatch'), (string) $d['serial']) : __('No serial number in GLPI: the MDM cannot be matched.', 'assetmatch'),
            'accounts_closed'   => sprintf(_n('%d account disabled.', 'All %d accounts disabled.', (int) ($d['accounts'] ?? 0), 'assetmatch'), (int) ($d['accounts'] ?? 0)) . ' ' . self::items((array) ($d['items'] ?? [])),
            'duplicate_serial'  => sprintf(_n('Serial number %1$s on %2$d form.', 'Serial number %1$s on %2$d forms.', \count($d['ids'] ?? []), 'assetmatch'), (string) ($d['serial'] ?? ''), \count($d['ids'] ?? [])),
            'agent_outdated'    => sprintf(__('Agent: %s.', 'assetmatch'), (string) ($d['label'] ?? '') !== '' ? (string) $d['label'] : Agent::familyName((string) ($d['family'] ?? '')))
                . ((string) ($d['seen'] ?? '') !== '' ? ' ' . sprintf(__('Last inventory: %s.', 'assetmatch'), \Html::convDateTime((string) $d['seen'])) : ''),
            'generic_session'   => sprintf(__('Session seen: %s.', 'assetmatch'), (string) ($d['contact'] ?? '')),
            'network_location'  => sprintf(__('GLPI: %1$s — network %2$s (%3$s): %4$s.', 'assetmatch'), $data->locationName((int) ($d['asset_location'] ?? 0)), (string) ($d['cidr'] ?? ''), (string) ($d['ip'] ?? ''), $data->locationName((int) ($d['network_location'] ?? 0))),
            'duplicate_location' => sprintf(__('Same name as: %s.', 'assetmatch'), implode(', ', array_map(static fn ($id) => self::locationLabel((int) $id), (array) ($d['others'] ?? [])))),
            'no_status'         => !empty($d['dynamic']) ? __('Created or updated by the inventory, without a status.', 'assetmatch') : __('Form without a status.', 'assetmatch'),
            // 0.6.0
            'os_unsupported'    => self::osDetail($d),
            'renew'             => self::renewDetail($d),
            // 0.11.0
            'agent_double'      => sprintf(__('Installed: %1$s and %2$s.', 'assetmatch'), (string) ($d['fusion'] ?? ''), (string) ($d['glpi'] ?? ''))
                . ((string) ($d['label'] ?? '') !== '' ? ' ' . sprintf(__('Agent of the form now: %s.', 'assetmatch'), (string) $d['label']) : ''),
            'agent_no_deploy'   => sprintf(__('Agent: %s.', 'assetmatch'), trim((string) ($d['label'] ?? '') . ((string) ($d['name'] ?? '') !== '' ? ' (' . $d['name'] . ')' : '')))
                . ((string) ($d['seen'] ?? '') !== '' ? ' ' . sprintf(__('Last inventory: %s.', 'assetmatch'), \Html::convDateTime((string) $d['seen'])) : ''),
            'agent_name'        => sprintf(__('Agent %1$s, installed when the computer was named %2$s.', 'assetmatch'), (string) ($d['agent'] ?? ''), (string) ($d['from'] ?? '')),
            'inactive_seen'     => sprintf(__('Status: %1$s. Last inventory: %2$s.', 'assetmatch'), Data::stateName((int) ($d['state'] ?? 0)), \Html::convDateTime((string) ($d['seen'] ?? ''))),
            default             => '',
        };
    }

    /**
     * 0.6.0 - "Windows 10 (inventory: Windows 2009)."
     *
     * @param array<string, mixed> $d
     */
    public static function osDetail(array $d): string
    {
        $os  = (string) ($d['os'] ?? '');
        $raw = trim((string) ($d['name'] ?? '') . ' ' . (string) ($d['version'] ?? ''));
        $out = $raw === '' || mb_stripos($raw, $os) !== false
            ? sprintf(__('System: %s.', 'assetmatch'), $raw !== '' ? $raw : $os)
            : sprintf(__('System: %1$s (inventory: %2$s).', 'assetmatch'), $os, $raw);
        // 0.7.0: can it go to Windows 11, from its processor?
        $cpu = (string) ($d['cpu'] ?? '');
        if ($cpu !== '') {
            $out .= ' ' . sprintf(match ((string) ($d['win11'] ?? '')) {
                'yes'   => __('Processor accepted by Windows 11 (%s): it can be upgraded if it has a TPM 2.0.', 'assetmatch'),
                'no'    => __('Processor not accepted by Windows 11 (%s): to replace.', 'assetmatch'),
                default => __('Processor %s: not found on the lists of Windows 11, to check.', 'assetmatch'),
            }, $cpu);
        }

        return $out;
    }

    /** 0.7.0 - Label of the answer "processor accepted by Windows 11". */
    public static function win11Label(string $v): string
    {
        return match ($v) {
            'yes'   => __('Yes', 'assetmatch'),
            'no'    => __('No', 'assetmatch'),
            default => __('To check', 'assetmatch'),
        };
    }

    /**
     * 0.6.0 - "6 years old, 4 GB of memory, Windows 10."
     *
     * @param array<string, mixed> $d
     */
    public static function renewDetail(array $d): string
    {
        $parts = [];
        if ((int) ($d['age'] ?? -1) >= 0) {
            $parts[] = sprintf(_n('%d year old', '%d years old', (int) $d['age'], 'assetmatch'), (int) $d['age']);
        }
        if ((float) ($d['ram_gb'] ?? 0) > 0) {
            $parts[] = sprintf(__('%s GB of memory', 'assetmatch'), rtrim(rtrim(number_format((float) $d['ram_gb'], 1, ',', ''), '0'), ','));
        }
        if ((string) ($d['os'] ?? '') !== '') {
            $parts[] = (string) $d['os'];
        }
        if (\in_array('cpu', (array) ($d['reasons'] ?? []), true)) {
            $parts[] = sprintf(__('processor not accepted by Windows 11 (%s)', 'assetmatch'), (string) ($d['cpu'] ?? ''));
        }

        return $parts !== [] ? implode(', ', $parts) . '.' : '';
    }

    /** 0.5.1 - "Full name (entity, no. id)" of a location. */
    private static function locationLabel(int $id): string
    {
        global $DB;

        $r = $DB->request(['SELECT' => ['completename', 'entities_id'], 'FROM' => 'glpi_locations', 'WHERE' => ['id' => $id], 'LIMIT' => 1])->current();

        return $r ? sprintf(__('%1$s (entity %2$s, no. %3$d)', 'assetmatch'), (string) $r['completename'], \Dropdown::getDropdownName('glpi_entities', (int) $r['entities_id']), $id) : sprintf(__('location no. %d', 'assetmatch'), $id);
    }

    /** @param array<string, int> $items counts by type */
    public static function items(array $items): string
    {
        $parts = [];
        foreach ($items as $type => $n) {
            $parts[] = match ((string) $type) {
                'Computer'           => sprintf(_n('%d computer', '%d computers', (int) $n, 'assetmatch'), (int) $n),
                'Phone'              => sprintf(_n('%d phone', '%d phones', (int) $n, 'assetmatch'), (int) $n),
                'Item_DeviceSimcard' => sprintf(_n('%d SIM card', '%d SIM cards', (int) $n, 'assetmatch'), (int) $n),
                'Line'               => sprintf(_n('%d line', '%d lines', (int) $n, 'assetmatch'), (int) $n),
                default              => (string) $type,
            };
        }

        return $parts === [] ? '' : sprintf(__('Still assigned: %s.', 'assetmatch'), implode(', ', $parts));
    }

    /** Change made by a correction, in words. */
    public static function change(string $before, string $after, Data $data): string
    {
        $b = json_decode($before, true) ?: [];
        $a = json_decode($after, true) ?: [];
        $parts = [];
        foreach ($a as $field => $value) {
            $old = $b[$field] ?? null;
            $parts[] = match ($field) {
                'users_id'     => sprintf(__('User: %1$s → %2$s', 'assetmatch'), $old ? $data->userName((int) $old) : '—', $value ? $data->userName((int) $value) : '—'),
                'locations_id' => sprintf(__('Location: %1$s → %2$s', 'assetmatch'), $old ? $data->locationName((int) $old) : '—', $value ? $data->locationName((int) $value) : '—'),
                'states_id'    => sprintf(__('Status: %1$s → %2$s', 'assetmatch'), $old ? Data::stateName((int) $old) : '—', $value ? Data::stateName((int) $value) : '—'),
                'tickets_id'   => sprintf(__('Ticket #%d', 'assetmatch'), (int) $value),
                'name'         => sprintf(__('Name: %1$s → %2$s', 'assetmatch'), (string) $old, (string) $value),
                'phones_id'    => sprintf(__('Phone created (#%d)', 'assetmatch'), (int) $value),
                'documents_id' => sprintf(__('Kept in the documents (#%d)', 'assetmatch'), (int) $value),
                'rejected'     => sprintf(__('Person not proposed again: %s', 'assetmatch'), $data->userName((int) $value)),
                'rejected_status' => sprintf(__('Status not proposed again: %s', 'assetmatch'), Data::stateName((int) $value)),
                'rejected_location' => sprintf(__('Location not proposed again: %s', 'assetmatch'), $data->locationName((int) $value)),
                default        => $field,
            };
        }

        return implode(' · ', $parts);
    }
}
