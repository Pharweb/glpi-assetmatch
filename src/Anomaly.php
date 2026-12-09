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

use Glpi\DBAL\QueryExpression;
use Session;

/**
 * Anomalies found by the analysis, their states and the actions on them.
 *
 * States: watch (seen, waiting for the threshold of its rule), open,
 * ignored (with a reason; comes back if the situation changes), exception
 * (set aside for good for this item and this rule), fixed (corrected from
 * the plugin), resolved (no longer found).
 */
final class Anomaly
{
    public const TABLE      = 'glpi_plugin_assetmatch_anomalies';
    public const EXCEPTIONS = 'glpi_plugin_assetmatch_exceptions';
    public const ACTIONS    = 'glpi_plugin_assetmatch_actions';

    /** 0.9.1 - Rules whose correction may be applied to all at once from the sorting screen. */
    public const BULK_SAFE  = ['silent', 'no_status', 'inactive_seen'];

    public const ACTIVE = ['watch', 'open', 'ignored'];

    /** @return array<string, true> exceptions "rule|itemtype|id" */
    public static function exceptionKeys(): array
    {
        global $DB;

        $list = [];
        foreach ($DB->request(['SELECT' => ['rule', 'itemtype', 'items_id'], 'FROM' => self::EXCEPTIONS]) as $r) {
            $list[$r['rule'] . '|' . $r['itemtype'] . '|' . (int) $r['items_id']] = true;
        }

        return $list;
    }

    /** @return array<string, true> fingerprints of the ignored anomalies */
    public static function ignoredKeys(): array
    {
        global $DB;

        $list = [];
        foreach ($DB->request(['SELECT' => 'fingerprint', 'FROM' => self::TABLE, 'WHERE' => ['state' => 'ignored']]) as $r) {
            $list[(string) $r['fingerprint']] = true;
        }

        return $list;
    }

    /**
     * Writes the result of an analysis.
     *
     * @return list<int> anomalies opened by this analysis
     */
    public static function store(Scan $scan): array
    {
        global $DB;

        $now    = $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s');
        $nowTs  = strtotime($now);
        $rows   = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['state' => self::ACTIVE]]) as $r) {
            $rows[(string) $r['fingerprint']] = $r;
        }
        $found = [];
        foreach ($scan->found() as $f) {
            $found[Scan::fingerprint($f['rule'], $f['itemtype'], $f['items_id'], $f['key'])] = $f;
        }
        // Former anomalies found again (fixed, resolved, exception removed).
        $missing = array_diff(array_keys($found), array_keys($rows));
        foreach (array_chunk($missing, 500) as $chunk) {
            foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['fingerprint' => $chunk]]) as $r) {
                $rows[(string) $r['fingerprint']] = $r;
            }
        }

        $opened = [];
        foreach ($found as $fp => $f) {
            $entity = $f['entities_id'];
            $rule   = Rules::get($f['rule']);
            $delay  = !empty($rule['delay']) ? (int) Settings::get($entity)['user_days'] : 0;
            $fields = [
                'entities_id' => $entity,
                'users_id'    => $f['users_id'],
                'severity'    => Settings::severity($entity, $f['rule']),
                'data'        => json_encode($f['data'], JSON_UNESCAPED_UNICODE),
                'date_last'   => $now,
            ];
            $r = $rows[$fp] ?? null;
            if ($r === null) {
                $state = $delay > 0 ? 'watch' : 'open';
                $DB->insert(self::TABLE, $fields + [
                    'rule'        => $f['rule'],
                    'itemtype'    => $f['itemtype'],
                    'items_id'    => $f['items_id'],
                    'fingerprint' => $fp,
                    'state'       => $state,
                    'date_first'  => $now,
                ]);
                if ($state === 'open') {
                    $opened[] = (int) $DB->insertId();
                }
                continue;
            }
            $id    = (int) $r['id'];
            $state = (string) $r['state'];
            if (\in_array($state, ['fixed', 'resolved', 'exception'], true)) {
                $state = $delay > 0 ? 'watch' : 'open';
                $fields += ['date_first' => $now, 'date_end' => null, 'comment' => '', 'users_id_editor' => 0, 'tickets_id' => 0];
                if ($state === 'open') {
                    $opened[] = $id;
                }
            } elseif ($state === 'watch' && $nowTs - strtotime((string) $r['date_first']) >= $delay * DAY_TIMESTAMP) {
                $state    = 'open';
                $opened[] = $id;
            }
            $DB->update(self::TABLE, $fields + ['state' => $state], ['id' => $id]);
        }

        // No longer found: resolved.
        $gone = [];
        foreach ($rows as $fp => $r) {
            if (!isset($found[$fp]) && \in_array((string) $r['state'], self::ACTIVE, true)) {
                $gone[] = (int) $r['id'];
            }
        }
        foreach (array_chunk($gone, 500) as $chunk) {
            $DB->update(self::TABLE, ['state' => 'resolved', 'date_end' => $now], ['id' => $chunk]);
        }

        return $opened;
    }

    /**
     * Counts of the open anomalies by entity: severity and rule.
     *
     * @return array<int, array<string, int>>
     */
    public static function countsByEntity(): array
    {
        global $DB;

        $out = [];
        foreach ($DB->request([
            'SELECT' => ['entities_id', 'rule', 'severity', new QueryExpression('COUNT(*) AS ' . $DB->quoteName('n'))],
            'FROM'   => self::TABLE,
            'WHERE'  => ['state' => 'open'],
            'GROUPBY' => ['entities_id', 'rule', 'severity'],
        ]) as $r) {
            $e = (int) $r['entities_id'];
            $n = (int) $r['n'];
            $out[$e]['open']                     = ($out[$e]['open'] ?? 0) + $n;
            $out[$e]['sev' . (int) $r['severity']] = ($out[$e]['sev' . (int) $r['severity']] ?? 0) + $n;
            $out[$e]['rule_' . $r['rule']]       = ($out[$e]['rule_' . $r['rule']] ?? 0) + $n;
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public static function get(int $id): ?array
    {
        global $DB;

        $r = $DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $id], 'LIMIT' => 1])->current();

        return $r ?: null;
    }

    /** The anomaly is in the active entities of the session. */
    public static function visible(array $a): bool
    {
        return Session::haveAccessToEntity((int) $a['entities_id']);
    }

    /**
     * Criteria of a list of anomalies.
     *
     * @param array<string, mixed> $f filters: state, rule, severity, itemtype, items_id, users_id, q
     * @return array<string, mixed>
     */
    public static function where(array $f): array
    {
        $w = getEntitiesRestrictCriteria(self::TABLE, '', '', false);
        $state = (string) ($f['state'] ?? 'open');
        if ($state !== '' && $state !== 'all') {
            $w[self::TABLE . '.state'] = $state === 'closed' ? ['fixed', 'resolved'] : $state;
        }
        if (!empty($f['rule']) && Rules::get((string) $f['rule']) !== null) {
            $w[self::TABLE . '.rule'] = (string) $f['rule'];
        }
        if (!empty($f['severity'])) {
            $w[self::TABLE . '.severity'] = (int) $f['severity'];
        }
        if (!empty($f['itemtype'])) {
            $w[self::TABLE . '.itemtype'] = (string) $f['itemtype'];
        }
        if (!empty($f['items_id'])) {
            $w[self::TABLE . '.items_id'] = (int) $f['items_id'];
        }
        if (!empty($f['users_id'])) {
            $w[self::TABLE . '.users_id'] = (int) $f['users_id'];
        }
        if (!empty($f['ids'])) {
            $w[self::TABLE . '.id'] = array_map('intval', (array) $f['ids']);
        }
        // 0.9.0: found in the last 7 days.
        if (!empty($f['new'])) {
            $w[self::TABLE . '.date_first'] = ['>=', date('Y-m-d H:i:s', strtotime('-7 days'))];
        }

        return $w;
    }

    /**
     * 0.9.0 - Sorting screen of the anomalies: one card per rule with open
     * anomalies (count, how many the correction can fix, new ones of the week),
     * the most severe first, then the most numerous.
     *
     * @return list<array<string, mixed>>
     */
    public static function triage(): array
    {
        global $DB;

        $since = date('Y-m-d H:i:s', strtotime('-7 days'));
        $by    = [];
        foreach ($DB->request([
            'SELECT' => ['rule', 'severity', 'entities_id', 'data', 'date_first'],
            'FROM'   => self::TABLE,
            'WHERE'  => ['state' => 'open'] + getEntitiesRestrictCriteria(self::TABLE, '', '', false),
        ]) as $r) {
            $k = (string) $r['rule'];
            $by[$k] ??= ['rule' => $k, 'n' => 0, 'fixable' => 0, 'new' => 0, 'severity' => 0];
            $by[$k]['n']++;
            $by[$k]['severity'] = max($by[$k]['severity'], (int) $r['severity']);
            if ((string) $r['date_first'] >= $since) {
                $by[$k]['new']++;
            }
            $rule = Rules::get($k);
            if ($rule !== null && $rule['fix'] !== '' && Fix::possible($k, json_decode((string) $r['data'], true) ?: [], (int) $r['entities_id'])) {
                $by[$k]['fixable']++;
            }
        }
        $out = [];
        foreach ($by as $k => $c) {
            $rule  = Rules::get($k) ?? ['label' => $k, 'reason' => '', 'fix' => ''];
            $out[] = $c + [
                'label'     => $rule['label'],
                'reason'    => $rule['reason'],
                'fix_label' => $rule['fix'],
                'color'     => Rules::severityColor($c['severity']),
                // A correction for all of them: one click; for some: one by one.
                // 0.9.1: one click for all only where the correction is a status (no person, no location).
                'mode'      => $c['fixable'] > 0 && $c['fixable'] === $c['n'] && \in_array($k, self::BULK_SAFE, true) ? 'fix' : ($c['fixable'] > 0 ? 'treat' : 'view'),
            ];
        }
        usort($out, static fn ($a, $b) => [$b['severity'], $b['n']] <=> [$a['severity'], $a['n']]);

        return $out;
    }

    /**
     * 0.9.0 - The week: anomalies processed (corrected, set aside), resolved by
     * themselves, and new ones.
     *
     * @return array{processed: int, resolved: int, new: int}
     */
    public static function week(): array
    {
        global $DB;

        $since = date('Y-m-d H:i:s', strtotime('-7 days'));
        $count = static fn (string $table, array $where): int => (int) $DB->request(['COUNT' => 'n', 'FROM' => $table, 'WHERE' => $where + getEntitiesRestrictCriteria($table, '', '', false)])->current()['n'];

        return [
            'processed' => $count(self::ACTIONS, ['action' => ['fix', 'ignore', 'exception', 'proposal', 'proposal_auto'], 'date' => ['>=', $since]]),
            'resolved'  => $count(self::TABLE, ['state' => 'resolved', 'date_end' => ['>=', $since]]),
            'new'       => $count(self::TABLE, ['date_first' => ['>=', $since]]),
        ];
    }

    /**
     * @param array<string, mixed> $f
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public static function search(array $f, int $limit = 50, int $offset = 0): array
    {
        global $DB;

        $where = self::where($f);
        $total = (int) $DB->request(['COUNT' => 'n', 'FROM' => self::TABLE, 'WHERE' => $where])->current()['n'];
        $rows  = iterator_to_array($DB->request([
            'FROM'   => self::TABLE,
            'WHERE'  => $where,
            'ORDER'  => ['severity DESC', 'date_first DESC', 'id DESC'],
            'START'  => max(0, $offset),
            'LIMIT'  => max(1, $limit),
        ]), false);

        return ['rows' => self::describe($rows), 'total' => $total];
    }

    /**
     * Rows ready to show: names and links of the items and people, text of the rule.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function describe(array $rows, ?Data $data = null): array
    {
        $data ??= new Data();
        $names = Names::load($rows);
        $sev   = Rules::severities();
        $out   = [];
        foreach ($rows as $r) {
            $rule = Rules::get((string) $r['rule']) ?? ['label' => (string) $r['rule'], 'reason' => '', 'solution' => '', 'fix' => ''];
            $d    = json_decode((string) $r['data'], true) ?: [];
            $type = (string) $r['itemtype'];
            $id   = (int) $r['items_id'];
            $out[] = $r + [
                'label'     => $rule['label'],
                'reason'    => $rule['reason'],
                'solution'  => $rule['solution'],
                'fix_label' => $rule['fix'],
                'can_fix'   => $rule['fix'] !== '' && Fix::possible((string) $r['rule'], $d, (int) $r['entities_id']) && \in_array((string) $r['state'], ['open', 'watch', 'ignored'], true),
                'type_name' => Data::typeName($type),
                'type_icon' => Data::typeIcon($type),
                'item_name' => $names->name($type, $id),
                'item_url'  => $names->url($type, $id),
                'user_name' => (int) $r['users_id'] > 0 ? $data->userName((int) $r['users_id']) : '',
                'user_url'  => Data::formUrl('User', (int) $r['users_id']),
                'detail'    => Names::detail((string) $r['rule'], $d, $data),
                'sev_name'  => $sev[(int) $r['severity']] ?? '',
                'sev_color' => Rules::severityColor((int) $r['severity']),
                'state_name' => self::stateName((string) $r['state']),
                'first'     => \Html::convDateTime((string) $r['date_first']),
                'end'       => $r['date_end'] ? \Html::convDateTime((string) $r['date_end']) : '',
                'ticket_url' => (int) $r['tickets_id'] > 0 ? \Ticket::getFormURLWithID((int) $r['tickets_id']) : '',
            ];
        }

        return $out;
    }

    public static function stateName(string $state): string
    {
        return match ($state) {
            'watch'     => __('Under watch', 'assetmatch'),
            'open'      => __('Open', 'assetmatch'),
            'ignored'   => __('Ignored', 'assetmatch'),
            'exception' => __('Exception', 'assetmatch'),
            'fixed'     => __('Corrected', 'assetmatch'),
            'resolved'  => __('Resolved', 'assetmatch'),
            default     => $state,
        };
    }

    /** @return array<string, string> */
    public static function states(): array
    {
        return [
            'open'      => __('Open', 'assetmatch'),
            'watch'     => __('Under watch', 'assetmatch'),
            'ignored'   => __('Ignored', 'assetmatch'),
            'exception' => __('Exception', 'assetmatch'),
            'closed'    => __('Corrected or resolved', 'assetmatch'),
            'all'       => __('All', 'assetmatch'),
        ];
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public static function journal(array $a, string $action, ?array $before = null, ?array $after = null, string $comment = ''): void
    {
        global $DB;

        $DB->insert(self::ACTIONS, [
            'entities_id'  => (int) $a['entities_id'],
            'anomalies_id' => (int) $a['id'],
            'rule'         => (string) $a['rule'],
            'itemtype'     => (string) $a['itemtype'],
            'items_id'     => (int) $a['items_id'],
            'action'       => $action,
            'before'       => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE),
            'after'        => $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE),
            'comment'      => mb_substr($comment, 0, 1000),
            'users_id'     => (int) Session::getLoginUserID(),
            'date'         => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ]);
    }

    /** Sets an anomaly aside as ignored (reason required). */
    public static function ignore(int $id, string $comment): string
    {
        global $DB;

        $a = self::get($id);
        if ($a === null || !self::visible($a)) {
            return __('Anomaly not found.', 'assetmatch');
        }
        if (trim($comment) === '') {
            return __('Give the reason.', 'assetmatch');
        }
        if (!\in_array((string) $a['state'], ['open', 'watch'], true)) {
            return __('Only an open anomaly can be ignored.', 'assetmatch');
        }
        $DB->update(self::TABLE, ['state' => 'ignored', 'comment' => trim($comment), 'users_id_editor' => (int) Session::getLoginUserID()], ['id' => $id]);
        self::journal($a, 'ignore', null, null, trim($comment));

        return '';
    }

    /** Exception for good: this rule no longer applies to this item. */
    public static function except(int $id, string $comment): string
    {
        global $DB;

        $a = self::get($id);
        if ($a === null || !self::visible($a)) {
            return __('Anomaly not found.', 'assetmatch');
        }
        if (trim($comment) === '') {
            return __('Give the reason.', 'assetmatch');
        }
        if (!\in_array((string) $a['state'], self::ACTIVE, true)) {
            return __('This anomaly is already closed.', 'assetmatch');
        }
        $DB->updateOrInsert(self::EXCEPTIONS, [
            'entities_id'   => (int) $a['entities_id'],
            'comment'       => trim($comment),
            'users_id'      => (int) Session::getLoginUserID(),
            'date_creation' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s'),
        ], ['rule' => (string) $a['rule'], 'itemtype' => (string) $a['itemtype'], 'items_id' => (int) $a['items_id']]);
        $DB->update(self::TABLE, ['state' => 'exception', 'comment' => trim($comment), 'users_id_editor' => (int) Session::getLoginUserID(), 'date_end' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')], ['id' => $id]);
        self::journal($a, 'exception', null, null, trim($comment));

        return '';
    }

    /** Back to open: an ignored anomaly, or an exception removed. */
    public static function reopen(int $id): string
    {
        global $DB;

        $a = self::get($id);
        if ($a === null || !self::visible($a)) {
            return __('Anomaly not found.', 'assetmatch');
        }
        if (!\in_array((string) $a['state'], ['ignored', 'exception'], true)) {
            return __('Only an ignored anomaly or an exception can be opened again.', 'assetmatch');
        }
        if ($a['state'] === 'exception') {
            $DB->delete(self::EXCEPTIONS, ['rule' => (string) $a['rule'], 'itemtype' => (string) $a['itemtype'], 'items_id' => (int) $a['items_id']]);
        }
        $DB->update(self::TABLE, ['state' => 'open', 'comment' => '', 'date_end' => null, 'users_id_editor' => (int) Session::getLoginUserID()], ['id' => $id]);
        self::journal($a, 'reopen');

        return '';
    }

    /** Creates a GLPI ticket for an anomaly; returns its id, or an error. */
    public static function ticket(int $id): int|string
    {
        global $DB;

        $a = self::get($id);
        if ($a === null || !self::visible($a)) {
            return __('Anomaly not found.', 'assetmatch');
        }
        if ((int) $a['tickets_id'] > 0) {
            return __('A ticket already exists for this anomaly.', 'assetmatch');
        }
        if (!\Ticket::canCreate()) {
            return __('You cannot create tickets.', 'assetmatch');
        }
        $row  = self::describe([$a])[0];
        $type = (string) $a['itemtype'];
        $link = [];
        $d    = json_decode((string) $a['data'], true) ?: [];
        if (\in_array($type, ['Computer', 'Phone', 'Line'], true)) {
            $link = [$type => [(int) $a['items_id']]];
        } elseif ($type === 'Item_DeviceSimcard' && !empty($d['holder_type']) && \in_array($d['holder_type'], ['Computer', 'Phone'], true)) {
            $link = [(string) $d['holder_type'] => [(int) $d['holder']]];
        }
        $content = '<p><strong>' . htmlescape($row['label']) . '</strong></p>'
            . '<p>' . htmlescape($row['type_name'] . ' : ' . $row['item_name']) . ($row['user_name'] !== '' ? '<br>' . htmlescape(__('Person', 'assetmatch') . ' : ' . $row['user_name']) : '') . '</p>'
            . ($row['detail'] !== '' ? '<p>' . htmlescape($row['detail']) . '</p>' : '')
            . '<p>' . htmlescape(__('Why', 'assetmatch') . ' : ' . $row['reason']) . '</p>'
            . '<p>' . htmlescape(__('Solution', 'assetmatch') . ' : ' . $row['solution']) . '</p>';
        $ticket = new \Ticket();
        $tid    = $ticket->add([
            'name'        => mb_substr($row['label'] . ' — ' . $row['item_name'], 0, 250),
            'content'     => $content,
            'entities_id' => (int) $a['entities_id'],
            'items_id'    => $link,
        ]);
        if (!$tid) {
            return __('The ticket could not be created.', 'assetmatch');
        }
        $DB->update(self::TABLE, ['tickets_id' => (int) $tid], ['id' => $id]);
        self::journal($a, 'ticket', null, ['tickets_id' => (int) $tid]);

        return (int) $tid;
    }

    /**
     * Last actions (follow-up).
     *
     * @return list<array<string, mixed>>
     */
    public static function actions(int $limit = 100): array
    {
        global $DB;

        $rows  = iterator_to_array($DB->request([
            'FROM'  => self::ACTIONS,
            'WHERE' => getEntitiesRestrictCriteria(self::ACTIONS, '', '', false),
            'ORDER' => 'id DESC',
            'LIMIT' => $limit,
        ]), false);
        $data  = new Data();
        $names = Names::load($rows);
        $out   = [];
        foreach ($rows as $r) {
            $rule  = Rules::get((string) $r['rule']);
            $out[] = $r + [
                'label'     => $rule['label'] ?? ((string) $r['rule'] === 'proposal' ? __('Reconciliation proposal', 'assetmatch') : (string) $r['rule']),
                'type_name' => Data::typeName((string) $r['itemtype']),
                'type_icon' => Data::typeIcon((string) $r['itemtype']),
                'item_name' => $names->name((string) $r['itemtype'], (int) $r['items_id']),
                'item_url'  => $names->url((string) $r['itemtype'], (int) $r['items_id']),
                'by'        => $data->userName((int) $r['users_id']),
                'when'      => \Html::convDateTime((string) $r['date']),
                'what'      => self::actionName((string) $r['action']),
                'change'    => Names::change((string) $r['before'], (string) $r['after'], $data),
            ];
        }

        return $out;
    }

    public static function actionName(string $action): string
    {
        return match ($action) {
            'fix'       => __('Corrected', 'assetmatch'),
            'ignore'    => __('Ignored', 'assetmatch'),
            'exception' => __('Exception', 'assetmatch'),
            'reopen'    => __('Opened again', 'assetmatch'),
            'ticket'    => __('Ticket created', 'assetmatch'),
            'recover'   => __('Recovered', 'assetmatch'),
            'form_in'   => __('Handover form', 'assetmatch'),
            'form_out'  => __('Return form', 'assetmatch'),
            'proposal'    => __('Proposal accepted', 'assetmatch'),
            'proposal_no' => __('Proposal turned down', 'assetmatch'),
            'proposal_auto' => __('Proposal accepted automatically', 'assetmatch'),
            default     => $action,
        };
    }

    /** @return list<array<string, mixed>> exceptions of the active entities */
    public static function exceptions(): array
    {
        global $DB;

        $rows  = iterator_to_array($DB->request([
            'FROM'  => self::EXCEPTIONS,
            'WHERE' => getEntitiesRestrictCriteria(self::EXCEPTIONS, '', '', false),
            'ORDER' => 'date_creation DESC',
        ]), false);
        $data  = new Data();
        $names = Names::load($rows);
        $out   = [];
        foreach ($rows as $r) {
            $rule  = Rules::get((string) $r['rule']);
            $out[] = $r + [
                'label'     => $rule['label'] ?? ((string) $r['rule'] === 'proposal' ? __('Reconciliation proposal', 'assetmatch') : (string) $r['rule']),
                'type_name' => Data::typeName((string) $r['itemtype']),
                'type_icon' => Data::typeIcon((string) $r['itemtype']),
                'item_name' => $names->name((string) $r['itemtype'], (int) $r['items_id']),
                'item_url'  => $names->url((string) $r['itemtype'], (int) $r['items_id']),
                'by'        => $data->userName((int) $r['users_id']),
                'when'      => \Html::convDateTime((string) $r['date_creation']),
            ];
        }

        return $out;
    }

    /** Removes an exception (the anomaly comes back at the next analysis). */
    public static function removeException(int $id): string
    {
        global $DB;

        $r = $DB->request(['FROM' => self::EXCEPTIONS, 'WHERE' => ['id' => $id], 'LIMIT' => 1])->current();
        if (!$r || !Session::haveAccessToEntity((int) $r['entities_id'])) {
            return __('Exception not found.', 'assetmatch');
        }
        $DB->delete(self::EXCEPTIONS, ['id' => $id]);
        self::journal(['id' => 0] + $r, 'reopen');

        return '';
    }

    /** An item purged from GLPI: its anomalies and exceptions go. */
    public static function purgeItem(string $itemtype, int $id): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['itemtype' => $itemtype, 'items_id' => $id]);
        $DB->delete(self::EXCEPTIONS, ['itemtype' => $itemtype, 'items_id' => $id]);
    }
}
