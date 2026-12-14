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
 * Detection of the anomalies: reads GLPI (Data), applies the rules active
 * in the entity of each item, and gives the list of what it found. Nothing
 * is written here (see Anomaly::store()).
 */
final class Scan
{
    /** 0.7.0 - Rules of the life cycle: they do not make an asset incomplete. */
    public const LIFECYCLE = ['os_unsupported', 'renew'];

    /** 0.11.0 - Rules that say nothing of the data of the asset either. */
    public const COSMETIC = ['agent_name'];

    /** @var list<array{rule: string, itemtype: string, items_id: int, users_id: int, entities_id: int, key: string, data: array<string, mixed>}> */
    private array $found = [];

    /** @var array<int, array<string, int>> counters by entity */
    private array $counters = [];

    /** @var array<string, array<int, true>> incomplete assets: itemtype => ids */
    private array $incomplete = [];

    /** @var array<string, true> exceptions: "rule|itemtype|id" */
    private array $exceptions = [];

    /** @var array<string, true> fingerprints of the anomalies set aside as ignored */
    private array $ignored = [];

    public function __construct(private readonly Data $data = new Data())
    {
    }

    /**
     * Anomalies set aside: an exception hides the anomaly whatever the
     * situation; an ignored one is still found, but no longer makes the asset
     * incomplete.
     *
     * @param array<string, true> $exceptions
     * @param array<string, true> $ignored
     */
    public function setAside(array $exceptions, array $ignored): self
    {
        $this->exceptions = $exceptions;
        $this->ignored    = $ignored;

        return $this;
    }

    /**
     * 0.5.1 - The asset was inventoried recently (within the delay of the
     * silent assets): its addresses still say where it is.
     *
     * @param array<string, mixed> $s settings of the entity
     */
    public static function fresh(string $seen, array $s): bool
    {
        return $seen !== '' && strtotime($seen) >= time() - max(1, (int) $s['silent_days']) * DAY_TIMESTAMP;
    }

    public static function fingerprint(string $rule, string $itemtype, int $id, string $key): string
    {
        return sha1($rule . '|' . $itemtype . '|' . $id . '|' . $key);
    }

    /** @return list<array{rule: string, itemtype: string, items_id: int, users_id: int, entities_id: int, key: string, data: array<string, mixed>}> */
    public function found(): array
    {
        return $this->found;
    }

    /** @return array<int, array<string, int>> */
    public function counters(): array
    {
        return $this->counters;
    }

    public function data(): Data
    {
        return $this->data;
    }

    /** @param array<string, mixed> $data */
    private function add(string $rule, string $itemtype, int $id, int $users_id, int $entity, string $key, array $data = []): void
    {
        if (!Settings::ruleOn($entity, $rule) || isset($this->exceptions[$rule . '|' . $itemtype . '|' . $id])) {
            return;
        }
        $this->found[] = ['rule' => $rule, 'itemtype' => $itemtype, 'items_id' => $id, 'users_id' => $users_id, 'entities_id' => $entity, 'key' => $key, 'data' => $data];
        // 0.7.0: the life cycle (old Windows, computer to renew) says nothing about the data
        // of the asset: it does not keep it from being complete.
        if (\in_array($itemtype, Settings::ASSET_TYPES, true) && !\in_array($rule, self::LIFECYCLE, true) && !\in_array($rule, self::COSMETIC, true) && !isset($this->ignored[self::fingerprint($rule, $itemtype, $id, $key)])) {
            $this->incomplete[$itemtype][$id] = true;
        }
    }

    private function count(int $entity, string $name, int $n = 1): void
    {
        $this->counters[$entity][$name] = ($this->counters[$entity][$name] ?? 0) + $n;
    }

    /** Runs every rule. */
    public function run(): self
    {
        $this->found      = [];
        $this->counters   = [];
        $this->incomplete = [];
        $assets           = [];
        foreach (Settings::ASSET_TYPES as $type) {
            $assets[$type] = $this->data->assets($type);
        }
        $sims  = $this->data->sims();
        $lines = $this->data->lines();

        // MDM: devices matched with the phones; the user of the MDM counts as the
        // user seen when the agent sees nobody.
        $mdm = Mdm::match($assets['Phone']);
        foreach ($mdm['byPhone'] as $pid => $d) {
            if (isset($assets['Phone'][$pid]) && (int) $assets['Phone'][$pid]['detected'] === 0 && (int) $d['users_id'] > 0) {
                $assets['Phone'][$pid]['detected'] = (int) $d['users_id'];
            }
        }

        $now   = time();
        $owned = [];
        $held  = [];
        foreach ($assets as $type => $rows) {
            // Open to reservations (GLPI, ResaPlanner): a pool, not expected to have a user.
            $pool = Integrations::reservable($type, array_keys($rows));
            // 0.5.0: addresses of the assets, for the networks of the locations.
            $ips  = $this->data->ips($type, array_keys($rows));
            // 0.6.0: system, memory and age of the computers.
            $hw   = $type === 'Computer' ? $this->data->hardware($type, $rows) : [];
            // 0.11.0: inventory agents installed on the computers.
            $agents = $type === 'Computer' ? $this->data->agentPrograms(array_keys($rows)) : [];
            foreach ($rows as $id => $a) {
                $entity = (int) $a['entities_id'];
                $s      = Settings::get($entity);
                if (!\in_array($type, $s['itemtypes'], true)) {
                    continue;
                }
                $state  = (int) $a['states_id'];
                $active = $s['states_active'] === [] || \in_array($state, $s['states_active'], true);
                $shared = \in_array($state, $s['states_shared'], true) || isset($pool[$id]);
                $user   = (int) $a['users_id'];
                $seen   = (string) $a['seen'];
                if ($user > 0) {
                    $held[$user][] = $type;
                }
                $this->count($entity, 'assets');
                $this->count($entity, 'assets_' . $type);

                if ($user > 0 && !$this->data->userPresent($user)) {
                    $this->add('departed', $type, $id, $user, $entity, (string) $user, ['user' => $user]);
                } elseif ($active && !$shared) {
                    $detected = (int) $a['detected'];
                    if ($user === 0) {
                        $this->add('no_user', $type, $id, 0, $entity, '', ['detected' => $detected, 'contact' => (string) $a['contact']]);
                    } elseif ($detected > 0 && $detected !== $user) {
                        $this->add('user_mismatch', $type, $id, $user, $entity, (string) $detected, ['user' => $user, 'detected' => $detected, 'contact' => (string) $a['contact']]);
                    }
                    if ($user > 0) {
                        $owned[$user][$type][] = $id;
                        $u    = $this->data->user($user);
                        $uloc = (int) ($u['locations_id'] ?? 0);
                        $aloc = (int) $a['locations_id'];
                        if ($uloc > 0 && $aloc > 0 && $uloc !== $aloc && !($s['loc_tolerance'] && $this->data->locationsRelated($aloc, $uloc))
                            && !$this->data->sameLocationName($aloc, $uloc)) {
                            $this->add('location_mismatch', $type, $id, $user, $entity, $aloc . '>' . $uloc, ['asset_location' => $aloc, 'user_location' => $uloc]);
                        }
                    }
                }
                // Naming rules of the type.
                if ($active) {
                    foreach ($s['naming'] as $nr) {
                        if (empty($nr['on']) || ($nr['itemtype'] ?? '') !== $type || (string) ($nr['pattern'] ?? '') === '') {
                            continue;
                        }
                        $pattern = (string) $nr['pattern'];
                        if (Naming::needsPerson($pattern) && ($user === 0 || !$this->data->userPresent($user))) {
                            continue;
                        }
                        $values = Naming::values($user > 0 ? $this->data->user($user) : null, $this->data->locationShort((int) $a['locations_id']), (bool) $s['naming_plain']);
                        $c      = Naming::check((string) $a['name'], $pattern, $values);
                        if (!$c['ok']) {
                            $this->add('naming', $type, $id, $user, $entity, $c['expected'] . '|' . (string) $a['name'], [
                                'name' => (string) $a['name'], 'expected' => $c['expected'], 'exact' => $c['exact'] && !$c['missing'], 'missing' => $c['missing'], 'pattern' => $pattern,
                            ]);
                            break;
                        }
                    }
                }
                if ((int) $a['is_dynamic'] === 1 && $active && $seen !== '' && strtotime($seen) < $now - $s['silent_days'] * DAY_TIMESTAMP) {
                    $this->add('silent', $type, $id, $user, $entity, '', ['seen' => $seen]);
                    $this->count($entity, 'silent');
                }
                // 0.5.0: location different from the one of its network.
                // 0.5.1: networks of the Addressing plugin too; only the addresses of an
                // asset inventoried recently; two locations with the same name are one.
                // 0.8.0: an asset of a person who is there has her location (option): the network does not count.
                $ownLoc = !empty($s['loc_from_user']) && $user > 0 && !$shared && $this->data->userPresent($user);
                // 0.10.2: a loan asset (loan status, or reservable) moves: its network says nothing of its location.
                $nets = $active && !$ownLoc && !\in_array($state, $s['states_loan'], true) && !isset($pool[$id]) && (int) $a['locations_id'] > 0 && !empty($ips[$id]) && self::fresh($seen, $s) ? Network::forEntity($entity, $s) : [];
                if ($nets !== []) {
                    $net = Network::assetLocation($ips[$id], $nets);
                    if ($net['location'] > 0 && !$this->data->sameLocation($net['location'], (int) $a['locations_id'])) {
                        $this->add('network_location', $type, $id, $user, $entity, (string) $net['location'], ['asset_location' => (int) $a['locations_id'], 'network_location' => $net['location'], 'ip' => $net['ip'], 'cidr' => $net['cidr']]);
                    }
                }
                // 0.8.0: out of service but inventoried recently.
                if (!$active && $state !== Settings::NO_STATUS && (int) $a['is_dynamic'] === 1 && self::fresh($seen, $s)) {
                    $this->add('inactive_seen', $type, $id, $user, $entity, (string) $state, ['state' => $state, 'seen' => $seen]);
                }
                // 0.4.0: status, inventory agent, generic session.
                if ($state === Settings::NO_STATUS) {
                    $this->add('no_status', $type, $id, $user, $entity, '', ['dynamic' => (int) $a['is_dynamic'] === 1]);
                }
                $family = (string) ($a['agent_family'] ?? '');
                if ($active && $family !== '' && Agent::outdated($family, (string) $a['agent_version'], $s)) {
                    $this->add('agent_outdated', $type, $id, $user, $entity, $family . ':' . (string) $a['agent_version'], [
                        'family' => $family, 'version' => (string) $a['agent_version'], 'label' => (string) $a['agent_label'], 'seen' => $seen,
                    ]);
                }
                // 0.11.0: two agents, agent without deployment, agent named after another computer.
                if ($active && $type === 'Computer') {
                    $prog = $agents[$id] ?? null;
                    if ($prog !== null && $prog['fusion'] !== '' && $prog['glpi'] !== '') {
                        $this->add('agent_double', $type, $id, $user, $entity, '', ['fusion' => $prog['fusion'], 'glpi' => $prog['glpi'], 'label' => (string) $a['agent_label']]);
                    }
                    if ($family === Agent::GLPI && $a['agent_deploy'] === 0 && self::fresh($seen, $s)) {
                        $this->add('agent_no_deploy', $type, $id, $user, $entity, (string) $a['agent_version'], ['label' => (string) $a['agent_label'], 'name' => (string) $a['agent_name'], 'seen' => $seen]);
                    }
                    $from = Agent::nameOf((string) $a['agent_name']);
                    if ($from !== '' && mb_strtolower($from) !== mb_strtolower(trim((string) $a['name']))) {
                        $this->add('agent_name', $type, $id, $user, $entity, mb_strtolower($from), ['agent' => (string) $a['agent_name'], 'from' => $from, 'name' => (string) $a['name']]);
                    }
                }
                if ($active && !$shared && (int) $a['detected'] === 0 && (string) $a['contact'] !== '') {
                    $account = Data::contactAccount((string) $a['contact']);
                    if (Data::isGeneric($account, $s)) {
                        $this->add('generic_session', $type, $id, $user, $entity, mb_strtolower($account), ['account' => $account, 'contact' => (string) $a['contact']]);
                    }
                }
                // 0.6.0: Windows out of support, computer to renew.
                if ($active && isset($hw[$id])) {
                    $h   = $hw[$id];
                    $gen   = Lifecycle::windows($h['os_name'], $h['os_version'], $h['os_kernel']);
                    // 0.7.0: processor accepted by Windows 11 (only for a Windows computer).
                    $win11 = $gen !== '' && $gen !== '11' ? Lifecycle::win11Cpu($h['cpu']) : '';
                    if ($gen !== '' && Lifecycle::unsupported($gen, $s)) {
                        $this->add('os_unsupported', $type, $id, $user, $entity, $gen, ['os' => Lifecycle::label($gen), 'name' => $h['os_name'], 'version' => $h['os_version'], 'cpu' => $h['cpu'], 'win11' => $win11]);
                    }
                    $age     = Lifecycle::age($h['date']);
                    $reasons = Lifecycle::renewReasons($age, $h['ram_mb'], $s, $win11);
                    if ($reasons !== []) {
                        $this->add('renew', $type, $id, $user, $entity, implode(',', $reasons), [
                            'reasons' => $reasons, 'age' => $age, 'ram_gb' => $h['ram_mb'] > 0 ? round($h['ram_mb'] / 1024, 1) : 0,
                            'os' => $gen !== '' ? Lifecycle::label($gen) : '', 'location' => (int) $a['locations_id'], 'cpu' => $h['cpu'], 'win11' => $win11,
                        ]);
                    }
                }
                if (($user === 0 && !$shared) || (int) $a['locations_id'] === 0 || Data::serialKey((string) $a['serial']) === '') {
                    $this->incomplete[$type][$id] = true;
                }
            }
        }

        // MDM: devices outside GLPI, phones outside the MDM.
        foreach ($mdm['devices'] as $d) {
            // 0.5.0: a computer of the MDM (Intune) is matched with the computers, not created as a phone.
            if ((int) $d['phones_id'] === 0 && !Mdm::isComputer($d)) {
                $this->add('mdm_missing', 'MdmDevice', (int) $d['id'], (int) $d['users_id'], (int) $d['entities_id'], '', ['user' => (int) $d['users_id'], 'imei' => (string) $d['imei'], 'serial' => (string) $d['serial'], 'model' => (string) $d['model']]);
            }
        }
        foreach ($assets['Phone'] as $pid => $a) {
            $entity = (int) $a['entities_id'];
            if (empty($mdm['covered'][$entity]) || isset($mdm['byPhone'][$pid])) {
                continue;
            }
            $s      = Settings::get($entity);
            $state  = (int) $a['states_id'];
            if (($s['states_active'] === [] || \in_array($state, $s['states_active'], true)) && !\in_array($state, $s['states_shared'], true)) {
                $this->add('mdm_absent', 'Phone', (int) $pid, (int) $a['users_id'], $entity, '', ['serial' => (string) $a['serial']]);
            }
        }

        // Several assets of the same type for one person.
        foreach ($owned as $user => $types) {
            // 0.4.1: a shared account (ANIMATION, ATELIER...) may hold several assets.
            if (Shared::is((int) $user)) {
                continue;
            }
            $u      = $this->data->user($user);
            $entity = (int) ($u['entities_id'] ?? 0);
            $s      = Settings::get($entity);
            foreach ($types as $type => $ids) {
                $max = $type === 'Computer' ? $s['max_computers'] : $s['max_phones'];
                if (\count($ids) > $max) {
                    sort($ids);
                    $this->add('multiple', 'User', $user, $user, $entity, $type . ':' . implode(',', $ids), ['type' => $type, 'ids' => $ids]);
                }
            }
        }

        // Same serial number on several forms of a type.
        foreach ($assets as $type => $rows) {
            $by = [];
            foreach ($rows as $id => $a) {
                $k = Data::serialKey((string) $a['serial']);
                if ($k !== '') {
                    $by[$k][] = $id;
                }
            }
            foreach ($by as $serial => $ids) {
                if (\count($ids) < 2) {
                    continue;
                }
                sort($ids);
                $first = $rows[$ids[0]];
                $this->add('duplicate_serial', $type, $ids[0], (int) $first['users_id'], (int) $first['entities_id'], (string) $serial, ['serial' => (string) $first['serial'], 'ids' => $ids]);
                if (!isset($this->ignored[self::fingerprint('duplicate_serial', $type, $ids[0], (string) $serial)]) && !isset($this->exceptions['duplicate_serial|' . $type . '|' . $ids[0]])) {
                    foreach ($ids as $id) {
                        $this->incomplete[$type][$id] = true;
                    }
                }
            }
        }

        // SIM cards and lines.
        $linesWithSim = [];
        foreach ($sims as $id => $sim) {
            $entity = (int) $sim['entities_id'];
            $line   = (int) $sim['lines_id'];
            $holder = (int) $sim['items_id'];
            $user   = (int) $sim['users_id'];
            if ($line > 0) {
                $linesWithSim[$line] = true;
            }
            $this->count($entity, 'sims');
            if ($user > 0) {
                $held[$user][] = 'Item_DeviceSimcard';
            }
            if ($user > 0 && !$this->data->userPresent($user)) {
                $this->add('departed', 'Item_DeviceSimcard', $id, $user, $entity, (string) $user, ['user' => $user]);
            }
            if ($holder > 0 && $line === 0) {
                $this->add('sim_no_line', 'Item_DeviceSimcard', $id, $user, $entity, '', ['holder_type' => (string) $sim['itemtype'], 'holder' => $holder]);
            }
            if ($holder === 0 && $line > 0) {
                $this->add('sim_no_device', 'Item_DeviceSimcard', $id, $user, $entity, (string) $line, ['line' => $line]);
            }
            if ($line > 0 && $holder > 0 && $sim['itemtype'] === 'Phone' && isset($lines[$line], $assets['Phone'][$holder])) {
                $lu = (int) $lines[$line]['users_id'];
                $pu = (int) $assets['Phone'][$holder]['users_id'];
                if ($lu > 0 && $pu > 0 && $lu !== $pu) {
                    $this->add('sim_line_user', 'Line', $line, $lu, (int) $lines[$line]['entities_id'], $lu . '>' . $pu, ['line_user' => $lu, 'phone_user' => $pu, 'phone' => $holder, 'sim' => $id]);
                }
            }
        }
        foreach ($lines as $id => $line) {
            $entity = (int) $line['entities_id'];
            $user   = (int) $line['users_id'];
            $this->count($entity, 'lines');
            if ($user > 0) {
                $held[$user][] = 'Line';
            }
            if ($user > 0 && !$this->data->userPresent($user)) {
                $this->add('departed', 'Line', $id, $user, $entity, (string) $user, ['user' => $user]);
            }
            if (!isset($linesWithSim[$id])) {
                $this->add('line_no_sim', 'Line', $id, $user, $entity, '', []);
            }
        }

        // Accounts all closed in AccessLife, equipment still assigned in GLPI.
        if ($held !== [] && Integrations::on('accesslife')) {
            foreach (Integrations::accounts(array_keys($held)) as $user => $accounts) {
                if (!$this->data->userPresent($user) || array_filter($accounts, static fn ($a) => $a['enabled']) !== []) {
                    continue;
                }
                $u      = $this->data->user($user);
                $counts = array_count_values($held[$user]);
                ksort($counts);
                $this->add('accounts_closed', 'User', $user, $user, (int) ($u['entities_id'] ?? 0), (string) \count($accounts), ['accounts' => \count($accounts), 'items' => $counts]);
            }
        }

        // 0.5.1: locations of GLPI with the same full name (a location created twice).
        $byName = [];
        foreach ($this->data->allLocations() as $lid => $l) {
            $k = Data::locationKey($l['name']);
            if ($k !== '') {
                $byName[$k][] = (int) $lid;
            }
        }
        foreach ($byName as $ids) {
            if (\count($ids) < 2) {
                continue;
            }
            sort($ids);
            foreach ($ids as $lid) {
                $others = array_values(array_diff($ids, [$lid]));
                $entity = $this->data->allLocations()[$lid]['entities_id'];
                $this->add('duplicate_location', 'Location', $lid, 0, $entity, implode(',', $others), ['others' => $others]);
            }
        }

        // Complete assets: a user (or a shared status), a location, a usable serial number, no anomaly.
        foreach ($assets as $type => $rows) {
            foreach ($rows as $id => $a) {
                if (\in_array($type, Settings::get((int) $a['entities_id'])['itemtypes'], true) && !isset($this->incomplete[$type][$id])) {
                    $this->count((int) $a['entities_id'], 'complete');
                }
            }
        }

        return $this;
    }
}
