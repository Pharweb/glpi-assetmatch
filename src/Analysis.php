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

use CronTask;
use GLPIMailer;
use Symfony\Component\Mime\Address;

/**
 * Analysis of the assets: run by the automatic action every night, or from
 * the dashboard. Keeps a snapshot of the counters per entity and per day
 * (graphs), and sends by e-mail the new high anomalies to the address set
 * in the configuration of the entity.
 */
final class Analysis
{
    public const SNAPSHOTS = 'glpi_plugin_assetmatch_snapshots';

    /**
     * Runs the analysis on the whole GLPI.
     *
     * @return array{found: int, opened: int, seconds: float}
     */
    public static function run(bool $alerts = true): array
    {
        $t0 = microtime(true);
        Settings::clearCache();
        $data   = new Data();
        // 0.5.0: the sessions of the day, written down before the analysis.
        $assets = [];
        foreach (Settings::ASSET_TYPES as $type) {
            $assets[$type] = $data->assets($type);
        }
        Sessions::record($assets);
        $scan   = (new Scan($data))->setAside(Anomaly::exceptionKeys(), Anomaly::ignoredKeys())->run();
        $opened = Anomaly::store($scan);
        self::snapshot($scan->counters());
        if ($alerts && $opened !== []) {
            self::alert($opened);
        }
        \Config::setConfigurationValues('plugin:assetmatch', ['last_run' => $_SESSION['glpi_currenttime'] ?? date('Y-m-d H:i:s')]);

        return ['found' => \count($scan->found()), 'opened' => \count($opened), 'seconds' => round(microtime(true) - $t0, 2)];
    }

    public static function lastRun(): string
    {
        return (string) (\Config::getConfigurationValues('plugin:assetmatch', ['last_run'])['last_run'] ?? '');
    }

    /** @param array<int, array<string, int>> $counters */
    private static function snapshot(array $counters): void
    {
        global $DB;

        $today = date('Y-m-d', strtotime($_SESSION['glpi_currenttime'] ?? 'now'));
        $anom  = Anomaly::countsByEntity();
        foreach (array_unique(array_merge(array_keys($counters), array_keys($anom))) as $entity) {
            $c = ($counters[$entity] ?? []) + ($anom[$entity] ?? []);
            $DB->updateOrInsert(self::SNAPSHOTS, ['counters' => json_encode($c)], ['entities_id' => (int) $entity, 'date' => $today]);
        }
        // Snapshots kept 400 days.
        $DB->delete(self::SNAPSHOTS, ['date' => ['<', date('Y-m-d', strtotime('-400 days'))]]);
    }

    /**
     * Snapshots summed over the active entities.
     *
     * @return array<string, array<string, int>> date => counters
     */
    public static function history(int $days): array
    {
        global $DB;

        $out = [];
        foreach ($DB->request([
            'FROM'  => self::SNAPSHOTS,
            'WHERE' => ['date' => ['>=', date('Y-m-d', strtotime('-' . $days . ' days'))]] + getEntitiesRestrictCriteria(self::SNAPSHOTS, '', '', false),
            'ORDER' => 'date',
        ]) as $r) {
            $c = json_decode((string) $r['counters'], true) ?: [];
            foreach ($c as $k => $v) {
                $out[(string) $r['date']][$k] = ($out[(string) $r['date']][$k] ?? 0) + (int) $v;
            }
        }

        return $out;
    }

    /** @param list<int> $opened */
    private static function alert(array $opened): void
    {
        global $DB, $CFG_GLPI;

        $from = (string) ($CFG_GLPI['admin_email'] ?? '');
        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $rows = iterator_to_array($DB->request(['FROM' => Anomaly::TABLE, 'WHERE' => ['id' => $opened, 'severity' => Rules::HIGH]]), false);
        $by   = [];
        foreach ($rows as $r) {
            $to = (string) Settings::get((int) $r['entities_id'])['alert_email'];
            if ($to !== '') {
                $by[$to][] = $r;
            }
        }
        foreach ($by as $to => $list) {
            $lines = [];
            foreach (Anomaly::describe($list) as $a) {
                $lines[] = '- ' . $a['label'] . ' — ' . $a['type_name'] . ' : ' . $a['item_name'] . ($a['user_name'] !== '' ? ' (' . $a['user_name'] . ')' : '');
            }
            $subject = sprintf(_n('%d new high anomaly', '%d new high anomalies', \count($list), 'assetmatch'), \count($list));
            $site    = (string) ($CFG_GLPI['url_base'] ?? '') . Compat\Glpi::webDir(false) . '/front/anomalies.php';
            try {
                $mailer = new GLPIMailer();
                $mail   = $mailer->getEmail();
                $mail->from(new Address($from, (string) ($CFG_GLPI['admin_email_name'] ?: 'GLPI')));
                $mail->addTo($to);
                $mail->subject('[AssetMatch] ' . $subject);
                $mail->text($subject . "\n\n" . implode("\n", $lines) . "\n\n" . $site);
                $mailer->send();
            } catch (\Throwable $e) {
                // An alert that cannot be sent does not stop the analysis.
            }
        }
    }

    /**
     * 0.5.0 - Summary of the automatic acceptance, to the address of the
     * alerts of each entity.
     *
     * @param array<int, list<string>> $auto
     */
    private static function autoMail(array $auto): void
    {
        global $CFG_GLPI;

        $from = (string) ($CFG_GLPI['admin_email'] ?? '');
        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $by = [];
        foreach ($auto as $entity => $lines) {
            $to = (string) Settings::get((int) $entity)['alert_email'];
            if ($to !== '') {
                $by[$to] = array_merge($by[$to] ?? [], $lines);
            }
        }
        foreach ($by as $to => $lines) {
            $subject = sprintf(_n('%d proposal accepted automatically', '%d proposals accepted automatically', \count($lines), 'assetmatch'), \count($lines));
            try {
                $mailer = new GLPIMailer();
                $mail   = $mailer->getEmail();
                $mail->from(new Address($from, (string) ($CFG_GLPI['admin_email_name'] ?: 'GLPI')));
                $mail->addTo($to);
                $mail->subject('[AssetMatch] ' . $subject);
                $mail->text($subject . "\n\n- " . implode("\n- ", $lines) . "\n\n" . (string) ($CFG_GLPI['url_base'] ?? '') . Compat\Glpi::webDir(false) . '/front/followup.php?tab=actions');
                $mailer->send();
            } catch (\Throwable $e) {
                // A summary that cannot be sent does not stop the analysis.
            }
        }
    }

    public static function registerCron(): void
    {
        CronTask::register(self::class, 'analysis', DAY_TIMESTAMP, [
            'mode'    => CronTask::MODE_EXTERNAL,
            'state'   => CronTask::STATE_WAITING,
            'hourmin' => 1,
            'hourmax' => 6,
            'comment' => '',
        ]);
    }

    /** @return array{description:string} */
    public static function cronInfo(string $name): array
    {
        return ['description' => __('Analysis of the assets (reconciliation)', 'assetmatch')];
    }

    public static function cronAnalysis(CronTask $task): int
    {
        if (!Licence::isValid()) {
            $task->log('licence');

            return 0;
        }
        // The MDM first (Knox Manage, Intune), then the analysis.
        Mdm::syncAll();
        $r = self::run();
        $task->log(sprintf('%d anomalies, %d new, %.2f s', $r['found'], $r['opened'], $r['seconds']));
        // 0.5.0: automatic acceptance where asked, then the analysis again to close what it fixed.
        $auto = Proposals::autoAccept();
        if ($auto !== []) {
            $n = array_sum(array_map('count', $auto));
            $task->log(sprintf('%d proposals accepted automatically', $n));
            self::autoMail($auto);
            self::run(false);
        }
        $task->setVolume($r['found']);

        return 1;
    }
}
