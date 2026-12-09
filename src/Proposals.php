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

use Session;

/**
 * 0.4.0 - Reconciliation proposals: for an asset in use without a user, or
 * still in the name of a person who left, the person who most probably has
 * it, from the clues found in GLPI. Nothing is changed until a proposal is
 * accepted; a proposal turned down is not made again for the same person.
 *
 * Clues and their weight:
 *  - session seen by the inventory agent, by login or e-mail (60) or by the
 *    name of the person (45);
 *  - user of the phone in the MDM (55);
 *  - name of the asset equal to the last name of the person (40), or
 *    containing it (30);
 *  - former user of the asset in its history (20);
 *  - and, for a person already found by one of these: same location as the
 *    asset (10), no other asset of this type (10).
 */
final class Proposals
{
    public const REJECTIONS = 'glpi_plugin_assetmatch_rejections';

    /** Score from which a proposal is made, and the levels of confidence. */
    public const MIN    = 30;
    public const HIGH   = 70;
    public const MEDIUM = 45;

    /** @return array<string, string> clue => text */
    public static function clueNames(): array
    {
        return [
            'session'  => __('Session seen by the agent', 'assetmatch'),
            'session_name' => __('Session in the name of the person', 'assetmatch'),
            'session_al' => __('Session on an account of the person (AccessLife)', 'assetmatch'),
            'frequent' => __('Person seen most often over 30 days', 'assetmatch'),
            'mdm'      => __('User in the MDM (Knox, Intune...)', 'assetmatch'),
            'name'     => __('Last name in the name of the asset', 'assetmatch'),
            'name_exact' => __('Asset named after the last name', 'assetmatch'),
            'history'  => __('Former user in the history of the asset', 'assetmatch'),
            'location' => __('Same location as the asset', 'assetmatch'),
            'no_other' => __('No other asset of this type', 'assetmatch'),
        ];
    }

    /** @return array<string, string> level => text */
    public static function levels(): array
    {
        return [
            'high'   => __('High', 'assetmatch'),
            'medium' => __('Medium', 'assetmatch'),
            'low'    => __('Low', 'assetmatch'),
        ];
    }

    public static function level(int $score, bool $close): string
    {
        if ($close) {
            return 'low';
        }

        return $score >= self::HIGH ? 'high' : ($score >= self::MEDIUM ? 'medium' : 'low');
    }

    /** Clues that point to a person by themselves (not only supporting). */
    private const PRIMARY = ['session', 'session_al', 'session_name', 'frequent', 'mdm', 'name', 'history'];

    /** @var array<string, list<array<string, mixed>>>|null */
    private static ?array $cache = null;

    /**
     * Proposals of the active entities: a person for the assets without a
     * user (or with a user who left), and from 0.4.1 a location for the
     * assets without a location whose user has one.
     *
     * @return array{users: list<array<string, mixed>>, locations: list<array<string, mixed>>, statuses: list<array<string, mixed>>}
     */
    public static function build(?Data $data = null): array
    {
        global $DB;

        if ($data === null && self::$cache !== null) {
            return self::$cache;
        }
        $keep = $data === null;
        $data ??= new Data(Person::entities());
        $users = $data->users();
        $entityNames = Shared::entityNames();

        // People who can be proposed: present, not a shared account, last name not the name of an entity.
        $can = static function (int $id) use ($data, $entityNames): bool {
            if (!$data->userPresent($id) || Shared::is($id)) {
                return false;
            }
            $last = Data::norm((string) ($data->user($id)['realname'] ?? ''));

            return !isset($entityNames[$last]);
        };

        // People by normalised last name (only names held by one person who can be proposed).
        $byLast = [];
        foreach ($users as $id => $u) {
            if (!$can((int) $id)) {
                continue;
            }
            $last = Data::norm((string) $u['realname']);
            if (mb_strlen(str_replace(' ', '', $last)) >= 4) {
                $byLast[$last] = isset($byLast[$last]) ? 0 : (int) $id;
            }
        }

        $assets = [];
        $held   = [];
        foreach (Settings::ASSET_TYPES as $type) {
            $assets[$type] = $data->assets($type);
            foreach ($assets[$type] as $a) {
                if ((int) $a['users_id'] > 0) {
                    $held[(int) $a['users_id']][$type] = ($held[(int) $a['users_id']][$type] ?? 0) + 1;
                }
            }
        }
        $mdm = Mdm::match($assets['Phone'])['byPhone'];
        // 0.5.0: computers of Intune, and their users.
        $mdmComputers = Mdm::matchComputers($assets['Computer']);

        // Assets to look at: in use, not shared.
        $todo   = [];
        $noLoc  = [];
        $status = [];
        $now    = time();
        foreach ($assets as $type => $rows) {
            $pool = Integrations::reservable($type, array_keys($rows));
            foreach ($rows as $id => $a) {
                $s = Settings::get((int) $a['entities_id']);
                if (!\in_array($type, $s['itemtypes'], true)) {
                    continue;
                }
                $state = (int) $a['states_id'];
                $seen  = (string) $a['seen'] !== '' ? strtotime((string) $a['seen']) : 0;
                // 0.5.0: statuses to set (recent inventory without a status; silent for a year).
                if ($state === 0 && (int) $a['is_dynamic'] === 1 && $seen >= $now - (int) $s['silent_days'] * DAY_TIMESTAMP && (int) $s['state_nostatus'] > 0) {
                    $status[$type][(int) $id] = ['state' => (int) $s['state_nostatus'], 'why' => 'recent'];
                } elseif ((int) $a['is_dynamic'] === 1 && $seen > 0 && $seen < $now - 365 * DAY_TIMESTAMP && (int) $s['state_silent'] > 0 && $state !== (int) $s['state_silent']
                    && ($state === 0 || $s['states_active'] === [] || \in_array($state, $s['states_active'], true))) {
                    $status[$type][(int) $id] = ['state' => (int) $s['state_silent'], 'why' => 'silent'];
                } elseif ((int) $s['state_retired'] > 0 && (int) $a['is_dynamic'] === 1 && $seen > 0 && $seen < $now - (int) $s['retire_years'] * 365 * DAY_TIMESTAMP
                    && $state > 0 && $state !== (int) $s['state_retired'] && $s['states_active'] !== [] && !\in_array($state, $s['states_active'], true)) {
                    // 0.10.0: out of service and no inventory for years: proposed for the scrap status.
                    $status[$type][(int) $id] = ['state' => (int) $s['state_retired'], 'why' => 'retired'];
                }
                // 0.10.2: a location is proposed for shared assets too; a loan asset (loan
                // status, or reservable) gets its lending location (a location named in
                // its name), never its network.
                $inUse = $s['states_active'] === [] || \in_array($state, $s['states_active'], true);
                if ($inUse && (int) $a['locations_id'] === 0) {
                    $noLoc[$type][(int) $id] = \in_array($state, $s['states_loan'], true) || isset($pool[$id]) ? 'loan' : 'any';
                }
                if (!$inUse || \in_array($state, $s['states_shared'], true) || isset($pool[$id])) {
                    continue;
                }
                $user = (int) $a['users_id'];
                if ($user > 0 && $data->userPresent($user)) {
                    continue;
                }
                $todo[$type][(int) $id] = $user > 0 ? 'departed' : 'nouser';
            }
        }
        // 0.5.0: the person seen most often over 30 days.
        $frequent = [];
        foreach ($todo as $type => $ids) {
            $frequent[$type] = Sessions::frequent($type, array_keys($ids));
        }

        // Former users, from the history of the assets (newest first).
        $former = [];
        foreach ($todo as $type => $ids) {
            foreach (array_chunk(array_keys($ids), 500) as $chunk) {
                foreach ($DB->request([
                    'SELECT' => ['items_id', 'old_value'],
                    'FROM'   => 'glpi_logs',
                    'WHERE'  => ['itemtype' => $type, 'items_id' => $chunk, 'id_search_option' => 70],
                    'ORDER'  => 'id DESC',
                ]) as $l) {
                    if (preg_match('/\((\d+)\)\s*$/', (string) $l['old_value'], $m) === 1) {
                        $former[$type][(int) $l['items_id']][] = (int) $m[1];
                    }
                }
            }
        }

        // Proposals turned down.
        $rejected = [];
        if ($DB->tableExists(self::REJECTIONS)) {
            $hasKind = $DB->fieldExists(self::REJECTIONS, 'kind');
            foreach ($DB->request(['FROM' => self::REJECTIONS]) as $r) {
                $kind = $hasKind ? (string) $r['kind'] : 'user';
                $rejected[$kind . ':' . $r['itemtype'] . ':' . (int) $r['items_id'] . ':' . (int) $r['users_id']] = true;
            }
        }

        $out = [];
        foreach ($todo as $type => $ids) {
            foreach ($ids as $id => $situation) {
                $a     = $assets[$type][$id];
                $cands = [];
                // 0.8.0: the technicians (logins set in the configuration) are never proposed.
                $ign   = Settings::ignoredAccounts(Settings::get((int) $a['entities_id']));
                $clue  = static function (int $u, string $c, int $w, string $info = '') use (&$cands, $ign, $data): void {
                    if ($u <= 0 || isset($cands[$u]['clues'][$c])) {
                        return;
                    }
                    if ($ign !== [] && \in_array(mb_strtolower((string) ($data->user($u)['name'] ?? '')), $ign, true)) {
                        return;
                    }
                    $cands[$u]['score']      = ($cands[$u]['score'] ?? 0) + $w;
                    $cands[$u]['clues'][$c]  = $info;
                };
                // Session of the agent.
                $res = $data->resolve((string) $a['contact']);
                if ($res['id'] > 0) {
                    $clue($res['id'], match ($res['how']) { 'name' => 'session_name', 'accesslife' => 'session_al', default => 'session' }, $res['how'] === 'name' ? 45 : 60, (string) $a['contact']);
                }
                // Person seen most often over 30 days (history of the sessions).
                $fq = $frequent[$type][$id] ?? null;
                if ($fq !== null && $fq['users_id'] > 0 && $fq['days'] >= 3) {
                    $clue($fq['users_id'], 'frequent', $fq['days'] >= 10 ? 50 : 30, sprintf(__('%1$d days of %2$d', 'assetmatch'), $fq['days'], $fq['total']));
                }
                // MDM (Knox, Intune...).
                if ($type === 'Phone' && isset($mdm[$id]) && (int) $mdm[$id]['users_id'] > 0) {
                    $clue((int) $mdm[$id]['users_id'], 'mdm', 55);
                }
                if ($type === 'Computer' && isset($mdmComputers[$id]) && (int) $mdmComputers[$id]['users_id'] > 0) {
                    $clue((int) $mdmComputers[$id]['users_id'], 'mdm', 55, (string) $mdmComputers[$id]['user_text']);
                }
                // Last name in the name of the asset: 40 when it is the whole name, else 30.
                $name = Data::norm((string) $a['name']);
                if ($name !== '') {
                    $words = explode(' ', $name);
                    $found = [];
                    foreach ($byLast as $last => $uid) {
                        if ($uid > 0 && (str_contains(' ' . $name . ' ', ' ' . $last . ' ') || \in_array(str_replace(' ', '', $last), $words, true))) {
                            $found[$uid] = $name === $last || str_replace(' ', '', $name) === str_replace(' ', '', $last);
                        }
                    }
                    if (\count($found) === 1) {
                        $uid = (int) array_key_first($found);
                        $clue($uid, $found[$uid] ? 'name_exact' : 'name', $found[$uid] ? 40 : 30, (string) $a['name']);
                    }
                }
                // Former user.
                foreach ($former[$type][$id] ?? [] as $uid) {
                    if ($uid !== (int) $a['users_id'] && $data->userPresent($uid)) {
                        $clue($uid, 'history', 20);
                        break;
                    }
                }
                // Supporting clues, and the people who cannot be proposed.
                foreach (array_keys($cands) as $uid) {
                    if (!$can($uid) || isset($rejected['user:' . $type . ':' . $id . ':' . $uid])) {
                        unset($cands[$uid]);
                        continue;
                    }
                    $u = $data->user($uid);
                    if ((int) $a['locations_id'] > 0 && (int) ($u['locations_id'] ?? 0) === (int) $a['locations_id']) {
                        $clue($uid, 'location', 10);
                    }
                    if (($held[$uid][$type] ?? 0) === 0) {
                        $clue($uid, 'no_other', 10);
                    }
                }
                if ($cands === []) {
                    continue;
                }
                uasort($cands, static fn ($x, $y) => $y['score'] <=> $x['score']);
                $best  = (int) array_key_first($cands);
                $score = (int) $cands[$best]['score'];
                if ($score < self::MIN) {
                    continue;
                }
                $second   = \array_slice($cands, 1, 1, true);
                $otherId  = $second !== [] ? (int) array_key_first($second) : 0;
                $primary  = static fn (array $c): bool => array_intersect(array_keys($c['clues']), array_merge(self::PRIMARY, ['name_exact'])) !== [];
                // Two people pointed by their own clues: contradiction; or a second guess close behind.
                $conflict = $otherId > 0 && $primary($cands[$otherId]);
                $close    = $otherId > 0 && ($conflict || $score - (int) $cands[$otherId]['score'] < 10);
                // A clue seen long ago (last inventory older than the threshold of silent assets).
                $s     = Settings::get((int) $a['entities_id']);
                $stale = (string) $a['seen'] !== '' && strtotime((string) $a['seen']) < $now - (int) $s['silent_days'] * DAY_TIMESTAMP;
                $level = self::level($score, $close);
                if ($stale && $level === 'high') {
                    $level = 'medium';
                }
                $bu = $data->user($best);
                $out[] = [
                    'kind'       => 'user',
                    'itemtype'   => $type,
                    'items_id'   => (int) $id,
                    'entities_id' => (int) $a['entities_id'],
                    'name'       => trim((string) $a['name']) !== '' ? (string) $a['name'] : sprintf(__('%1$s #%2$d', 'assetmatch'), Data::typeName($type), (int) $id),
                    'url'        => Data::formUrl($type, (int) $id),
                    'type_name'  => Data::typeName($type),
                    'type_icon'  => Data::typeIcon($type),
                    'serial'     => (string) $a['serial'],
                    'location'   => $data->locationName((int) $a['locations_id']),
                    'location_id' => (int) $a['locations_id'],
                    'situation'  => $situation,
                    'current'    => (int) $a['users_id'],
                    'current_name' => (int) $a['users_id'] > 0 ? $data->userName((int) $a['users_id']) : '',
                    'users_id'   => $best,
                    'user_name'  => $data->userName($best),
                    'user_url'   => Compat\Glpi::webDir() . '/front/person.php?id=' . $best,
                    'user_location' => $data->locationName((int) ($bu['locations_id'] ?? 0)),
                    'user_location_id' => (int) ($bu['locations_id'] ?? 0),
                    'score'      => $score,
                    'level'      => $level,
                    'close'      => $close,
                    'conflict'   => $conflict,
                    'stale'      => $stale,
                    'other'      => $close ? $data->userName($otherId) : '',
                    'other_clues' => $close ? array_values(array_intersect(array_keys($cands[$otherId]['clues']), array_merge(self::PRIMARY, ['name_exact']))) : [],
                    'clues'      => $cands[$best]['clues'],
                    'seen'       => (string) $a['seen'] !== '' ? \Html::convDate((string) $a['seen']) : '',
                ];
            }
        }
        $rank = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($out, static fn ($x, $y) => [$rank[$x['level']], -$x['score'], mb_strtolower($x['name'])] <=> [$rank[$y['level']], -$y['score'], mb_strtolower($y['name'])]);

        // Locations: assets without a location, from the network of their
        // address (0.5.0) or else from their user.
        $locs = [];
        foreach ($noLoc as $type => $ids) {
            $ips = $data->ips($type, array_keys($ids));
            foreach ($ids as $id => $how) {
                $a   = $assets[$type][$id];
                $s   = Settings::get((int) $a['entities_id']);
                if ($how === 'loan') {
                    $lid = self::locationInName((string) $a['name'], (int) $a['entities_id']);
                    if ($lid <= 0 || isset($rejected['location:' . $type . ':' . $id . ':' . $lid])) {
                        continue;
                    }
                    $locs[] = self::locationRow($data, $type, (int) $id, $a, $lid, 'name', ['location' => 0, 'ip' => '', 'cidr' => ''], 0);
                    continue;
                }
                $uid = (int) $a['users_id'];
                $ulid = $uid > 0 && $data->userPresent($uid) && !Shared::is($uid) ? (int) ($data->user($uid)['locations_id'] ?? 0) : 0;
                // 0.5.1: networks of the Addressing plugin too, and only for an asset inventoried recently.
                $net = Scan::fresh((string) $a['seen'], $s) ? Network::assetLocation($ips[$id] ?? [], Network::forEntity((int) $a['entities_id'], $s)) : ['location' => 0, 'ip' => '', 'cidr' => ''];
                // 0.8.0: option "the location of an assigned asset is the one of its user".
                $lid = !empty($s['loc_from_user']) && $ulid > 0 ? $ulid : ($net['location'] > 0 ? $net['location'] : $ulid);
                if ($lid <= 0 || isset($rejected['location:' . $type . ':' . $id . ':' . $lid])) {
                    continue;
                }
                $locs[] = self::locationRow($data, $type, (int) $id, $a, $lid, $lid === $net['location'] && $net['location'] > 0 ? 'network' : 'user', $net, $ulid);
            }
        }
        usort($locs, static fn ($x, $y) => [mb_strtolower($x['location_name']), mb_strtolower($x['name'])] <=> [mb_strtolower($y['location_name']), mb_strtolower($y['name'])]);

        // 0.5.0: statuses to set.
        $states = [];
        foreach ($status as $type => $ids) {
            foreach ($ids as $id => $st) {
                $a = $assets[$type][$id];
                if (isset($rejected['status:' . $type . ':' . $id . ':' . $st['state']])) {
                    continue;
                }
                $states[] = [
                    'kind'       => 'status',
                    'itemtype'   => $type,
                    'items_id'   => (int) $id,
                    'entities_id' => (int) $a['entities_id'],
                    'name'       => trim((string) $a['name']) !== '' ? (string) $a['name'] : sprintf(__('%1$s #%2$d', 'assetmatch'), Data::typeName($type), (int) $id),
                    'url'        => Data::formUrl($type, (int) $id),
                    'type_name'  => Data::typeName($type),
                    'type_icon'  => Data::typeIcon($type),
                    'serial'     => (string) $a['serial'],
                    'location'   => $data->locationName((int) $a['locations_id']),
                    'current_state' => (int) $a['states_id'],
                    'current_state_name' => Data::stateName((int) $a['states_id']),
                    'state_id'   => $st['state'],
                    'state_name' => Data::stateName($st['state']),
                    'why'        => $st['why'],
                    'retire_years' => (int) Settings::get((int) $a['entities_id'])['retire_years'],
                    'seen'       => (string) $a['seen'] !== '' ? \Html::convDate((string) $a['seen']) : '',
                ];
            }
        }
        usort($states, static fn ($x, $y) => [$x['why'], mb_strtolower($x['name'])] <=> [$y['why'], mb_strtolower($y['name'])]);

        $result = ['users' => $out, 'locations' => $locs, 'statuses' => $states];
        if ($keep) {
            self::$cache = $result;
        }

        return $result;
    }

    /** Number of proposals of the active entities (people and locations). */
    public static function count(): int
    {
        $b = self::build();

        return \count($b['users']) + \count($b['locations']) + \count($b['statuses']);
    }

    /**
     * Proposals of people for one person.
     *
     * @return list<array<string, mixed>>
     */
    public static function forUser(int $users_id): array
    {
        return array_values(array_filter(self::build()['users'], static fn ($p) => (int) $p['users_id'] === $users_id));
    }

    /**
     * Accepts a proposal of a person: the asset is assigned to them (and
     * given their location when asked); the anomalies on its user are
     * closed. '' when done, else the error.
     */
    public static function accept(string $itemtype, int $id, int $users_id, int $from, ?Data $data = null, bool $withLocation = false, bool $auto = false): string
    {
        global $DB;

        $data ??= new Data();
        $item = self::item($itemtype, $id, $auto);
        if (\is_string($item)) {
            return $item;
        }
        if ((int) $item->fields['users_id'] !== $from) {
            return __('The user of the asset changed since the proposal: run the analysis again.', 'assetmatch');
        }
        if (!$data->userPresent($users_id)) {
            return __('The proposed person is no longer active.', 'assetmatch');
        }
        $changes = ['users_id' => $users_id];
        $loc     = (int) ($data->user($users_id)['locations_id'] ?? 0);
        if ($withLocation && $loc > 0 && $loc !== (int) $item->fields['locations_id']) {
            $changes['locations_id'] = $loc;
        }
        $before = array_map(static fn ($f) => (int) ($item->fields[$f] ?? 0), array_combine(array_keys($changes), array_keys($changes)));
        if (!$item->update(['id' => $id] + $changes)) {
            return __('GLPI refused the change.', 'assetmatch');
        }
        $now   = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $rules = ['no_user', 'departed', 'user_mismatch'];
        if (isset($changes['locations_id'])) {
            $rules[] = 'location_mismatch';
        }
        $DB->update(Anomaly::TABLE, ['state' => 'fixed', 'date_end' => $now, 'users_id_editor' => (int) Session::getLoginUserID()], [
            'itemtype' => $itemtype, 'items_id' => $id, 'rule' => $rules, 'state' => Anomaly::ACTIVE,
        ]);
        Anomaly::journal(['id' => 0, 'entities_id' => (int) $item->fields['entities_id'], 'rule' => 'proposal', 'itemtype' => $itemtype, 'items_id' => $id], $auto ? 'proposal_auto' : 'proposal', $before, $changes);

        return '';
    }

    /** Accepts a proposal of a location: the asset gets the location of its network or of its user. */
    public static function acceptLocation(string $itemtype, int $id, int $locations_id, bool $auto = false): string
    {
        $item = self::item($itemtype, $id, $auto);
        if (\is_string($item)) {
            return $item;
        }
        if ((int) $item->fields['locations_id'] !== 0) {
            return __('The asset has a location since the proposal: run the analysis again.', 'assetmatch');
        }
        if ($locations_id <= 0 || countElementsInTable('glpi_locations', ['id' => $locations_id]) === 0) {
            return __('The proposed location no longer exists.', 'assetmatch');
        }
        if (!$item->update(['id' => $id, 'locations_id' => $locations_id])) {
            return __('GLPI refused the change.', 'assetmatch');
        }
        Anomaly::journal(['id' => 0, 'entities_id' => (int) $item->fields['entities_id'], 'rule' => 'proposal', 'itemtype' => $itemtype, 'items_id' => $id], $auto ? 'proposal_auto' : 'proposal', ['locations_id' => 0], ['locations_id' => $locations_id]);

        return '';
    }

    /**
     * 0.10.2 - A row of the proposals of a location.
     *
     * @param array<string, mixed> $a
     * @param array{location: int, ip: string, cidr: string} $net
     *
     * @return array<string, mixed>
     */
    private static function locationRow(Data $data, string $type, int $id, array $a, int $lid, string $source, array $net, int $ulid): array
    {
        $uid = (int) $a['users_id'];

        return [
            'source'     => $source,
            'ip'         => $net['ip'],
            'cidr'       => $net['cidr'],
            'other_location' => $net['location'] > 0 && $ulid > 0 && !$data->sameLocation($ulid, $net['location']) ? $data->locationName($ulid) : '',
            'agree'      => $net['location'] > 0 && $ulid > 0 && $data->sameLocation($ulid, $net['location']),
            'kind'       => 'location',
            'itemtype'   => $type,
            'items_id'   => $id,
            'entities_id' => (int) $a['entities_id'],
            'name'       => trim((string) $a['name']) !== '' ? (string) $a['name'] : sprintf(__('%1$s #%2$d', 'assetmatch'), Data::typeName($type), $id),
            'url'        => Data::formUrl($type, $id),
            'type_name'  => Data::typeName($type),
            'type_icon'  => Data::typeIcon($type),
            'serial'     => (string) $a['serial'],
            'users_id'   => $uid,
            'user_name'  => $uid > 0 ? $data->userName($uid) : '',
            'user_url'   => $uid > 0 ? Compat\Glpi::webDir() . '/front/person.php?id=' . $uid : '',
            // 0.8.0: the user has left: shown, the location is then to check.
            'user_gone'  => $uid > 0 && !$data->userPresent($uid),
            'location_id' => $lid,
            'location_name' => $data->locationName($lid),
            'seen'       => (string) $a['seen'] !== '' ? \Html::convDate((string) $a['seen']) : '',
        ];
    }

    /**
     * 0.10.2 - Lending location of a loan asset: a location of its entity whose
     * own name (at least 4 characters) starts a word of the name of the asset
     * ("PC-Loan-Lyon2" -> "Lyon"). The longest name wins; 0 when none or
     * when two different places match.
     */
    public static function locationInName(string $name, int $entity): int
    {
        $words = preg_split('/[^a-z0-9]+/', Data::norm($name)) ?: [];
        $best  = 0;
        $len   = 0;
        $key   = '';
        foreach (Data::locationList($entity) as $id => $full) {
            $pos   = strrpos($full, ' > ');
            $short = Data::locationKey($pos === false ? $full : substr($full, $pos + 3));
            $flat  = preg_replace('/[^a-z0-9]+/', '', $short) ?? '';
            if (strlen($flat) < 4) {
                continue;
            }
            $hit = false;
            foreach ($words as $w) {
                if ($w !== '' && str_starts_with($w, $flat)) {
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                continue;
            }
            if (strlen($flat) > $len) {
                [$best, $len, $key] = [(int) $id, strlen($flat), $flat];
            } elseif (strlen($flat) === $len && $flat !== $key) {
                $best = 0;
            }
        }

        return $best;
    }

    /** 0.5.0 - Accepts a proposal of a status. */
    public static function acceptStatus(string $itemtype, int $id, int $states_id, int $from): string
    {
        global $DB;

        $item = self::item($itemtype, $id);
        if (\is_string($item)) {
            return $item;
        }
        if ((int) $item->fields['states_id'] !== $from) {
            return __('The status of the asset changed since the proposal: run the analysis again.', 'assetmatch');
        }
        if ($states_id <= 0 || countElementsInTable('glpi_states', ['id' => $states_id]) === 0) {
            return __('The proposed status no longer exists.', 'assetmatch');
        }
        if (!$item->update(['id' => $id, 'states_id' => $states_id])) {
            return __('GLPI refused the change.', 'assetmatch');
        }
        $DB->update(Anomaly::TABLE, ['state' => 'fixed', 'date_end' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'), 'users_id_editor' => (int) Session::getLoginUserID()], [
            'itemtype' => $itemtype, 'items_id' => $id, 'rule' => $from === 0 ? ['no_status'] : ['silent'], 'state' => Anomaly::ACTIVE,
        ]);
        Anomaly::journal(['id' => 0, 'entities_id' => (int) $item->fields['entities_id'], 'rule' => 'proposal', 'itemtype' => $itemtype, 'items_id' => $id], 'proposal', ['states_id' => $from], ['states_id' => $states_id]);

        return '';
    }

    /**
     * 0.5.0 - Automatic acceptance, after the nightly analysis, in the
     * entities that ask for it: the proposals of a person with a high
     * confidence (no old nor contradicting clue) and the proposals of a
     * location without contradiction. Written in the journal as automatic.
     *
     * @return array<int, list<string>> entity => lines of the summary
     */
    public static function autoAccept(): array
    {
        $data  = new Data();
        self::$cache = null;
        $built = self::build($data);
        $done  = [];
        foreach ($built['users'] as $p) {
            $s = Settings::get((int) $p['entities_id']);
            if (empty($s['auto_users']) || $p['level'] !== 'high' || $p['stale'] || $p['close']) {
                continue;
            }
            // The location of the person only for an asset without a location:
            // a location already written is never changed automatically.
            $withLoc = !empty($s['auto_locations']) && (int) ($data->assets($p['itemtype'])[(int) $p['items_id']]['locations_id'] ?? 0) === 0;
            if (self::accept($p['itemtype'], (int) $p['items_id'], (int) $p['users_id'], (int) $p['current'], $data, $withLoc, true) === '') {
                $done[(int) $p['entities_id']][] = sprintf(__('%1$s assigned to %2$s', 'assetmatch'), $p['name'], $p['user_name']);
            }
        }
        foreach ($built['locations'] as $p) {
            $s = Settings::get((int) $p['entities_id']);
            if (empty($s['auto_locations']) || $p['other_location'] !== '') {
                continue;
            }
            if (self::acceptLocation($p['itemtype'], (int) $p['items_id'], (int) $p['location_id'], true) === '') {
                $done[(int) $p['entities_id']][] = sprintf(__('%1$s placed in %2$s', 'assetmatch'), $p['name'], $p['location_name']);
            }
        }
        self::$cache = null;

        return $done;
    }

    /** @return \CommonDBTM|string the asset, or the error */
    private static function item(string $itemtype, int $id, bool $auto = false): \CommonDBTM|string
    {
        if (!\in_array($itemtype, Settings::ASSET_TYPES, true)) {
            return __('Unknown action.', 'assetmatch');
        }
        $item = new $itemtype();
        if (!$item->getFromDB($id) || (!$auto && !Session::haveAccessToEntity((int) $item->fields['entities_id']))) {
            return __('The item no longer exists.', 'assetmatch');
        }
        // The automatic acceptance (automatic action) runs without a session.
        if (!$auto && !$item->can($id, UPDATE)) {
            return __('You cannot change this item in GLPI.', 'assetmatch');
        }

        return $item;
    }

    /** Turns a proposal down: this person is no longer proposed for the asset. */
    public static function reject(string $itemtype, int $id, int $users_id, string $kind = 'user'): string
    {
        global $DB;

        if (!\in_array($itemtype, Settings::ASSET_TYPES, true) || $users_id <= 0 || !\in_array($kind, ['user', 'location', 'status'], true)) {
            return __('Unknown action.', 'assetmatch');
        }
        $item = new $itemtype();
        if (!$item->getFromDB($id) || !Session::haveAccessToEntity((int) $item->fields['entities_id'])) {
            return __('The item no longer exists.', 'assetmatch');
        }
        $DB->updateOrInsert(self::REJECTIONS, [
            'entities_id'     => (int) $item->fields['entities_id'],
            'users_id_editor' => (int) Session::getLoginUserID(),
            'date_creation'   => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ], ['itemtype' => $itemtype, 'items_id' => $id, 'kind' => $kind, 'users_id' => $users_id]);
        Anomaly::journal(['id' => 0, 'entities_id' => (int) $item->fields['entities_id'], 'rule' => 'proposal', 'itemtype' => $itemtype, 'items_id' => $id], 'proposal_no', null, [match ($kind) { 'location' => 'rejected_location', 'status' => 'rejected_status', default => 'rejected' } => $users_id]);

        return '';
    }

    /** Proposals turned down, made again possible. */
    public static function resetRejections(): int
    {
        global $DB;

        $where = getEntitiesRestrictCriteria(self::REJECTIONS, '', '', false) ?: ['id' => ['>', 0]];
        $n     = countElementsInTable(self::REJECTIONS, $where);
        $DB->delete(self::REJECTIONS, $where);

        return $n;
    }

    public static function rejectionsCount(): int
    {
        return countElementsInTable(self::REJECTIONS, getEntitiesRestrictCriteria(self::REJECTIONS, '', '', false));
    }

    public static function purgeItem(string $itemtype, int $id): void
    {
        global $DB;

        if (!$DB->tableExists(self::REJECTIONS)) {
            return;
        }
        if ($itemtype === 'User') {
            $DB->delete(self::REJECTIONS, ['users_id' => $id]);

            return;
        }
        $DB->delete(self::REJECTIONS, ['itemtype' => $itemtype, 'items_id' => $id]);
    }
}
