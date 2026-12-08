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
 *  - last name of the person in the name of the asset (30);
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
            'mdm'      => __('User in the MDM', 'assetmatch'),
            'name'     => __('Last name in the name of the asset', 'assetmatch'),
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

    /**
     * Proposals of the active entities.
     *
     * @return list<array<string, mixed>>
     */
    public static function build(?Data $data = null): array
    {
        global $DB;

        $data ??= new Data(Person::entities());
        $users = $data->users();

        // Present people by normalised last name (only names held by one person).
        $byLast = [];
        foreach ($users as $id => $u) {
            if (!$data->userPresent((int) $id)) {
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

        // Assets to look at: in use, not shared, without a user or with a user who left.
        $todo = [];
        foreach ($assets as $type => $rows) {
            $pool = Integrations::reservable($type, array_keys($rows));
            foreach ($rows as $id => $a) {
                $s = Settings::get((int) $a['entities_id']);
                if (!\in_array($type, $s['itemtypes'], true)) {
                    continue;
                }
                $state = (int) $a['states_id'];
                if (($s['states_active'] !== [] && !\in_array($state, $s['states_active'], true)) || \in_array($state, $s['states_shared'], true) || isset($pool[$id])) {
                    continue;
                }
                $user = (int) $a['users_id'];
                if ($user > 0 && $data->userPresent($user)) {
                    continue;
                }
                $todo[$type][(int) $id] = $user > 0 ? 'departed' : 'nouser';
            }
        }
        if ($todo === []) {
            return [];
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
        if ($GLOBALS['DB']->tableExists(self::REJECTIONS)) {
            foreach ($DB->request(['SELECT' => ['itemtype', 'items_id', 'users_id'], 'FROM' => self::REJECTIONS]) as $r) {
                $rejected[$r['itemtype'] . ':' . (int) $r['items_id'] . ':' . (int) $r['users_id']] = true;
            }
        }

        $out = [];
        foreach ($todo as $type => $ids) {
            foreach ($ids as $id => $situation) {
                $a     = $assets[$type][$id];
                $cands = [];
                $clue  = static function (int $u, string $c, int $w, string $info = '') use (&$cands): void {
                    if ($u <= 0 || isset($cands[$u]['clues'][$c])) {
                        return;
                    }
                    $cands[$u]['score']      = ($cands[$u]['score'] ?? 0) + $w;
                    $cands[$u]['clues'][$c]  = $info;
                };
                // Session of the agent.
                $res = $data->resolve((string) $a['contact']);
                if ($res['id'] > 0) {
                    $clue($res['id'], $res['how'] === 'name' ? 'session_name' : 'session', $res['how'] === 'name' ? 45 : 60, (string) $a['contact']);
                }
                // MDM.
                if ($type === 'Phone' && isset($mdm[$id]) && (int) $mdm[$id]['users_id'] > 0) {
                    $clue((int) $mdm[$id]['users_id'], 'mdm', 55);
                }
                // Last name in the name of the asset.
                $name = Data::norm((string) $a['name']);
                if ($name !== '') {
                    $words = explode(' ', $name);
                    $found = [];
                    foreach ($byLast as $last => $uid) {
                        if ($uid > 0 && (str_contains(' ' . $name . ' ', ' ' . $last . ' ') || \in_array(str_replace(' ', '', $last), $words, true))) {
                            $found[] = $uid;
                        }
                    }
                    if (\count($found) === 1) {
                        $clue($found[0], 'name', 30, (string) $a['name']);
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
                    if (!$data->userPresent($uid) || isset($rejected[$type . ':' . $id . ':' . $uid])) {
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
                $best  = array_key_first($cands);
                $score = (int) $cands[$best]['score'];
                if ($score < self::MIN) {
                    continue;
                }
                $second = \array_slice($cands, 1, 1, true);
                $close  = $second !== [] && $score - (int) reset($second)['score'] < 10;
                $out[] = [
                    'itemtype'   => $type,
                    'items_id'   => (int) $id,
                    'entities_id' => (int) $a['entities_id'],
                    'name'       => trim((string) $a['name']) !== '' ? (string) $a['name'] : sprintf(__('%1$s #%2$d', 'assetmatch'), Data::typeName($type), (int) $id),
                    'url'        => Data::formUrl($type, (int) $id),
                    'type_name'  => Data::typeName($type),
                    'type_icon'  => Data::typeIcon($type),
                    'serial'     => (string) $a['serial'],
                    'location'   => $data->locationName((int) $a['locations_id']),
                    'situation'  => $situation,
                    'current'    => (int) $a['users_id'],
                    'current_name' => (int) $a['users_id'] > 0 ? $data->userName((int) $a['users_id']) : '',
                    'users_id'   => (int) $best,
                    'user_name'  => $data->userName((int) $best),
                    'user_url'   => Compat\Glpi::webDir() . '/front/person.php?id=' . (int) $best,
                    'user_location' => $data->locationName((int) ($data->user((int) $best)['locations_id'] ?? 0)),
                    'score'      => $score,
                    'level'      => self::level($score, $close),
                    'close'      => $close,
                    'other'      => $close ? $data->userName((int) array_key_first($second)) : '',
                    'clues'      => $cands[$best]['clues'],
                    'seen'       => (string) $a['seen'] !== '' ? \Html::convDate((string) $a['seen']) : '',
                ];
            }
        }
        $rank = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($out, static fn ($x, $y) => [$rank[$x['level']], -$x['score'], mb_strtolower($x['name'])] <=> [$rank[$y['level']], -$y['score'], mb_strtolower($y['name'])]);

        return $out;
    }

    /** Number of proposals of the active entities. */
    public static function count(): int
    {
        return \count(self::build());
    }

    /**
     * Accepts a proposal: the asset is assigned to the person; the anomalies
     * on its user are closed. '' when done, else the error.
     */
    public static function accept(string $itemtype, int $id, int $users_id, int $from, ?Data $data = null): string
    {
        global $DB;

        $data ??= new Data();
        if (!\in_array($itemtype, Settings::ASSET_TYPES, true)) {
            return __('Unknown action.', 'assetmatch');
        }
        $item = new $itemtype();
        if (!$item->getFromDB($id) || !Session::haveAccessToEntity((int) $item->fields['entities_id'])) {
            return __('The item no longer exists.', 'assetmatch');
        }
        if (!$item->can($id, UPDATE)) {
            return __('You cannot change this item in GLPI.', 'assetmatch');
        }
        if ((int) $item->fields['users_id'] !== $from) {
            return __('The user of the asset changed since the proposal: run the analysis again.', 'assetmatch');
        }
        if (!$data->userPresent($users_id)) {
            return __('The proposed person is no longer active.', 'assetmatch');
        }
        if (!$item->update(['id' => $id, 'users_id' => $users_id])) {
            return __('GLPI refused the change.', 'assetmatch');
        }
        $now = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $DB->update(Anomaly::TABLE, ['state' => 'fixed', 'date_end' => $now, 'users_id_editor' => (int) Session::getLoginUserID()], [
            'itemtype' => $itemtype, 'items_id' => $id, 'rule' => ['no_user', 'departed', 'user_mismatch'], 'state' => Anomaly::ACTIVE,
        ]);
        Anomaly::journal(['id' => 0, 'entities_id' => (int) $item->fields['entities_id'], 'rule' => 'proposal', 'itemtype' => $itemtype, 'items_id' => $id], 'proposal', ['users_id' => $from], ['users_id' => $users_id]);

        return '';
    }

    /** Turns a proposal down: this person is no longer proposed for the asset. */
    public static function reject(string $itemtype, int $id, int $users_id): string
    {
        global $DB;

        if (!\in_array($itemtype, Settings::ASSET_TYPES, true) || $users_id <= 0) {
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
        ], ['itemtype' => $itemtype, 'items_id' => $id, 'users_id' => $users_id]);
        Anomaly::journal(['id' => 0, 'entities_id' => (int) $item->fields['entities_id'], 'rule' => 'proposal', 'itemtype' => $itemtype, 'items_id' => $id], 'proposal_no', null, ['rejected' => $users_id]);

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
