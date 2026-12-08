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
 * 0.5.0 - Monthly report of an entity (and its sub-entities) in PDF:
 * quality of the data, evolution over six months, open anomalies, the
 * high ones, proposals waiting. Downloaded from the dashboard, or sent on
 * the first day of each month to the address set in the configuration.
 */
final class Report
{
    /**
     * Figures of the report.
     *
     * @param list<int> $entities
     * @return array<string, mixed>
     */
    public static function data(int $entity, array $entities): array
    {
        global $DB;

        $data  = new Data($entities);
        $now   = time();
        $q     = ['user' => 0, 'location' => 0, 'serial' => 0, 'status' => 0, 'fresh' => 0, 'agent' => 0];
        $base  = ['dynamic' => 0, 'with_agent' => 0];
        $count = ['Computer' => 0, 'Phone' => 0];
        foreach (Settings::ASSET_TYPES as $type) {
            foreach ($data->assets($type) as $a) {
                $s = Settings::get((int) $a['entities_id']);
                if (!\in_array($type, $s['itemtypes'], true)) {
                    continue;
                }
                $count[$type]++;
                $q['user']     += (int) $a['users_id'] > 0 ? 1 : 0;
                $q['location'] += (int) $a['locations_id'] > 0 ? 1 : 0;
                $q['serial']   += Data::serialKey((string) $a['serial']) !== '' ? 1 : 0;
                $q['status']   += (int) $a['states_id'] > 0 ? 1 : 0;
                if ((int) $a['is_dynamic'] === 1) {
                    $base['dynamic']++;
                    $q['fresh'] += (string) $a['seen'] !== '' && strtotime((string) $a['seen']) >= $now - (int) $s['silent_days'] * DAY_TIMESTAMP ? 1 : 0;
                }
                if ((string) $a['agent_family'] !== '') {
                    $base['with_agent']++;
                    $q['agent'] += Agent::outdated((string) $a['agent_family'], (string) $a['agent_version'], $s) ? 0 : 1;
                }
            }
        }

        // Open anomalies.
        $sev   = [Rules::LOW => 0, Rules::MEDIUM => 0, Rules::HIGH => 0];
        $rules = [];
        foreach ($DB->request([
            'SELECT' => ['rule', 'severity'],
            'FROM'   => Anomaly::TABLE,
            'WHERE'  => ['state' => 'open', 'entities_id' => $entities ?: [-1]],
        ]) as $r) {
            $sev[(int) $r['severity']] = ($sev[(int) $r['severity']] ?? 0) + 1;
            $rules[(string) $r['rule']] = ($rules[(string) $r['rule']] ?? 0) + 1;
        }
        arsort($rules);
        $ruleRows = [];
        foreach ($rules as $k => $n) {
            $ruleRows[] = ['label' => Rules::get($k)['label'] ?? $k, 'severity' => (int) (Rules::get($k)['severity'] ?? Rules::LOW), 'n' => $n];
        }
        $high = iterator_to_array($DB->request([
            'FROM'  => Anomaly::TABLE,
            'WHERE' => ['state' => 'open', 'severity' => Rules::HIGH, 'entities_id' => $entities ?: [-1]],
            'ORDER' => 'date_first DESC',
            'LIMIT' => 15,
        ]), false);

        // Evolution: the last snapshot of each month, summed over the entities.
        $last = [];
        foreach ($DB->request([
            'SELECT' => ['entities_id', 'date', 'counters'],
            'FROM'   => Analysis::SNAPSHOTS,
            'WHERE'  => ['entities_id' => $entities ?: [-1], 'date' => ['>=', date('Y-m-01', strtotime('first day of -5 months'))]],
            'ORDER'  => 'date',
        ]) as $r) {
            $last[substr((string) $r['date'], 0, 7)][(int) $r['entities_id']] = json_decode((string) $r['counters'], true) ?: [];
        }
        $months = [];
        foreach ($last as $month => $byEntity) {
            $m = ['month' => $month, 'assets' => 0, 'complete' => 0, 'open' => 0, 'high' => 0];
            foreach ($byEntity as $c) {
                $m['assets']   += (int) ($c['assets'] ?? 0);
                $m['complete'] += (int) ($c['complete'] ?? 0);
                $m['open']     += (int) ($c['open'] ?? 0);
                $m['high']     += (int) ($c['sev3'] ?? 0);
            }
            $m['pct'] = $m['assets'] > 0 ? (int) round(100 * $m['complete'] / $m['assets']) : 0;
            $months[] = $m;
        }

        $p = Proposals::build($data);

        return [
            'entity'    => \Dropdown::getDropdownName('glpi_entities', $entity),
            'date'      => date('Y-m-d', strtotime($_SESSION['glpi_currenttime'] ?? 'now')),
            'assets'    => $count,
            'total'     => array_sum($count),
            'quality'   => Dashboard::quality($q, $base, array_sum($count)),
            'sev'       => $sev,
            'open'      => array_sum($sev),
            'rules'     => $ruleRows,
            'high'      => $high === [] ? [] : Anomaly::describe($high, $data),
            'months'    => $months,
            'proposals' => ['users' => \count($p['users']), 'locations' => \count($p['locations']), 'statuses' => \count($p['statuses'])],
        ];
    }

    /** @return list<int> the entity and its sub-entities */
    public static function scope(int $entity): array
    {
        return array_values(array_unique(array_map('intval', array_merge([$entity], array_values(getSonsOf('glpi_entities', $entity))))));
    }

    /** @return array{0:int,1:int,2:int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (preg_match('/^[0-9a-f]{6}$/i', $hex) !== 1) {
            return [28, 80, 174];
        }

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /**
     * Builds the PDF.
     *
     * @param array<string, mixed> $d figures (data())
     * @param array<string, mixed> $s settings of the entity (logo, colour, organisation)
     */
    public static function pdf(array $d, array $s): string
    {
        $e      = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $org    = trim((string) ($s['form_company'] ?? '')) ?: (string) $d['entity'];
        $accent = self::rgb((string) ($s['form_color'] ?? ''));
        $hex    = sprintf('#%02X%02X%02X', ...$accent);
        $title  = __('Monthly report of the assets', 'assetmatch');
        $date   = \Html::convDate((string) $d['date']);
        $colors = ['green' => '#2FB344', 'yellow' => '#F59F00', 'red' => '#D63939'];
        $sevHex = [Rules::LOW => '#6B7280', Rules::MEDIUM => '#F59F00', Rules::HIGH => '#D63939'];
        $sevTxt = Rules::severities();

        $pdf = new FormPdf('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->accent     = $accent;
        $pdf->footerText = $org . ' — ' . $title . ' — ' . $date;
        $pdf->SetCreator('AssetMatch');
        $pdf->SetAuthor($org);
        $pdf->SetTitle($title . ' — ' . $d['entity']);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->setPrintHeader(false);
        $pdf->AddPage();

        // Header.
        $logo = Forms::logoPath((string) ($s['form_logo'] ?? ''));
        if ($logo !== '' && is_file($logo)) {
            $pdf->Image($logo, 15, 15, 0, 16, '', '', '', true, 300, '', false, false, 0, 'LT', false, true);
        }
        $pdf->SetXY(95, 15);
        $pdf->SetFont('dejavusans', 'B', 11);
        $pdf->SetTextColor(30, 30, 30);
        $pdf->MultiCell(100, 6, $org, 0, 'R', false, 1, 95);
        $y = max($pdf->GetY(), 33) + 2;
        $pdf->SetDrawColor(...$accent);
        $pdf->SetLineWidth(0.6);
        $pdf->Line(15, $y, 195, $y);
        $pdf->SetLineWidth(0.2);
        $pdf->SetXY(15, $y + 5);
        $pdf->SetFont('dejavusans', 'B', 17);
        $pdf->SetTextColor(...$accent);
        $pdf->Cell(0, 9, $title, 0, 1, 'L');
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->Cell(0, 5, sprintf(__('%1$s — situation on %2$s', 'assetmatch'), $d['entity'], $date), 0, 1, 'L');
        $pdf->Ln(4);

        // Key figures.
        $tile = static fn (string $label, string $value, string $color = '#1F2937'): string => '<td width="25%" style="background-color:#F3F5F8;" align="center">'
            . '<span style="font-size:16pt;font-weight:bold;color:' . $color . ';">' . $e($value) . '</span><br><span style="font-size:8pt;color:#6B7280;">' . $e($label) . '</span></td>';
        $props = $d['proposals']['users'] + $d['proposals']['locations'] + $d['proposals']['statuses'];
        $pdf->SetTextColor(30, 30, 30);
        $pdf->writeHTML('<table cellpadding="6" cellspacing="3"><tr>'
            . $tile(__('Assets', 'assetmatch'), (string) $d['total'])
            . $tile(__('Open anomalies', 'assetmatch'), (string) $d['open'])
            . $tile(__('High', 'assetmatch'), (string) $d['sev'][Rules::HIGH], $d['sev'][Rules::HIGH] > 0 ? '#D63939' : '#2FB344')
            . $tile(__('Proposals to check', 'assetmatch'), (string) $props)
            . '</tr></table>', true, false, true, false, '');
        $pdf->Ln(3);

        $h2 = static function (string $text) use ($pdf, $accent): void {
            if ($pdf->GetY() > 250) {
                $pdf->AddPage();
            }
            $pdf->SetFont('dejavusans', 'B', 11.5);
            $pdf->SetTextColor(...$accent);
            $pdf->Cell(0, 8, $text, 0, 1, 'L');
            $pdf->SetTextColor(30, 30, 30);
            $pdf->SetFont('dejavusans', '', 8.5);
        };
        $table = static function (array $heads, array $widths, string $body) use ($pdf, $hex, $e): void {
            $head = '<tr style="background-color:' . $hex . ';color:#FFFFFF;font-weight:bold;">';
            foreach ($heads as $i => $h) {
                $head .= '<td width="' . $widths[$i] . '%"' . ($i > 0 ? ' align="right"' : '') . '>' . $e($h) . '</td>';
            }
            $pdf->writeHTML('<table border="0.3" cellpadding="4" style="border-color:#D1D5DB;">' . $head . '</tr>' . $body . '</table>', true, false, true, false, '');
            $pdf->Ln(3);
        };

        // Quality of the data.
        $h2(__('Quality of the data', 'assetmatch'));
        $body = '';
        foreach ($d['quality'] as $i => $r) {
            $bg    = $i % 2 === 1 ? ' style="background-color:#F7F8FA;"' : '';
            $body .= '<tr' . $bg . '><td width="52%">' . $e($r['label']) . '</td><td width="16%" align="right">' . $r['n'] . ' / ' . $r['of']
                . '</td><td width="16%" align="right" style="color:' . $colors[$r['color']] . ';font-weight:bold;">' . $r['pct'] . ' %</td><td width="16%" align="right">' . $r['miss'] . '</td></tr>';
        }
        $table([__('Criterion', 'assetmatch'), __('Assets', 'assetmatch'), __('Share', 'assetmatch'), __('Missing', 'assetmatch')], [52, 16, 16, 16], $body);

        // Evolution.
        if ($d['months'] !== []) {
            $h2(__('Evolution over six months', 'assetmatch'));
            $body = '';
            foreach ($d['months'] as $i => $m) {
                $bg    = $i % 2 === 1 ? ' style="background-color:#F7F8FA;"' : '';
                $body .= '<tr' . $bg . '><td width="28%">' . $e($m['month']) . '</td><td width="18%" align="right">' . $m['assets'] . '</td><td width="18%" align="right">'
                    . $m['pct'] . ' %</td><td width="18%" align="right">' . $m['open'] . '</td><td width="18%" align="right">' . $m['high'] . '</td></tr>';
            }
            $table([__('Month', 'assetmatch'), __('Assets', 'assetmatch'), __('Complete', 'assetmatch'), __('Open anomalies', 'assetmatch'), __('High', 'assetmatch')], [28, 18, 18, 18, 18], $body);
            $pdf->SetFont('dejavusans', '', 7.5);
            $pdf->SetTextColor(110, 110, 110);
            $pdf->MultiCell(0, 4, __('Last analysis of each month. Complete: assets without any open anomaly.', 'assetmatch'), 0, 'L', false, 1);
            $pdf->Ln(2);
        }

        // Anomalies by rule.
        $h2(__('Open anomalies by check', 'assetmatch'));
        $body = '';
        foreach ($d['rules'] as $i => $r) {
            $bg    = $i % 2 === 1 ? ' style="background-color:#F7F8FA;"' : '';
            $body .= '<tr' . $bg . '><td width="64%">' . $e($r['label']) . '</td><td width="18%" align="right" style="color:' . $sevHex[$r['severity']] . ';">'
                . $e($sevTxt[$r['severity']] ?? '') . '</td><td width="18%" align="right">' . $r['n'] . '</td></tr>';
        }
        if ($d['rules'] === []) {
            $body = '<tr><td colspan="3" style="color:#6B7280;">' . $e(__('No open anomaly.', 'assetmatch')) . '</td></tr>';
        }
        $table([__('Check', 'assetmatch'), __('Severity', 'assetmatch'), __('Open', 'assetmatch')], [64, 18, 18], $body);

        // High anomalies.
        if ($d['high'] !== []) {
            $h2(__('High anomalies to handle first', 'assetmatch'));
            $body = '';
            foreach ($d['high'] as $i => $a) {
                $bg    = $i % 2 === 1 ? ' style="background-color:#F7F8FA;"' : '';
                $body .= '<tr' . $bg . '><td width="36%">' . $e((string) $a['label']) . '</td><td width="34%">' . $e((string) $a['type_name'] . ' : ' . (string) $a['item_name'])
                    . '</td><td width="30%">' . $e((string) $a['user_name']) . '</td></tr>';
            }
            $pdf->writeHTML('<table border="0.3" cellpadding="4" style="border-color:#D1D5DB;"><tr style="background-color:' . $hex . ';color:#FFFFFF;font-weight:bold;"><td width="36%">'
                . $e(__('Check', 'assetmatch')) . '</td><td width="34%">' . $e(__('Item', 'assetmatch')) . '</td><td width="30%">' . $e(__('User', 'assetmatch')) . '</td></tr>' . $body . '</table>', true, false, true, false, '');
            if ($d['sev'][Rules::HIGH] > \count($d['high'])) {
                $pdf->SetFont('dejavusans', '', 7.5);
                $pdf->SetTextColor(110, 110, 110);
                $pdf->Cell(0, 5, sprintf(__('The %1$d most recent of %2$d.', 'assetmatch'), \count($d['high']), $d['sev'][Rules::HIGH]), 0, 1, 'R');
            }
            $pdf->Ln(3);
        }

        // Proposals.
        $h2(__('Proposals to check', 'assetmatch'));
        $pdf->writeHTML('<table cellpadding="3">'
            . '<tr><td width="70%">' . $e(__('Users to assign', 'assetmatch')) . '</td><td width="30%" align="right"><b>' . $d['proposals']['users'] . '</b></td></tr>'
            . '<tr><td width="70%">' . $e(__('Locations to set', 'assetmatch')) . '</td><td width="30%" align="right"><b>' . $d['proposals']['locations'] . '</b></td></tr>'
            . '<tr><td width="70%">' . $e(__('Statuses to set', 'assetmatch')) . '</td><td width="30%" align="right"><b>' . $d['proposals']['statuses'] . '</b></td></tr>'
            . '</table>', true, false, true, false, '');

        return (string) $pdf->Output('', 'S');
    }

    public static function filename(string $entity, string $date): string
    {
        return Naming::plain(__('assets-report', 'assetmatch') . '-' . $entity . '-' . substr($date, 0, 7), true) . '.pdf';
    }

    public static function registerCron(): void
    {
        CronTask::register(self::class, 'report', DAY_TIMESTAMP, [
            'mode'    => CronTask::MODE_EXTERNAL,
            'state'   => CronTask::STATE_WAITING,
            'hourmin' => 7,
            'hourmax' => 9,
            'comment' => '',
        ]);
    }

    /** @return array{description:string} */
    public static function cronInfo(string $name): array
    {
        return ['description' => __('Monthly report of the assets (PDF by e-mail)', 'assetmatch')];
    }

    /** Sent on the first day of the month, once, to each entity that set an address. */
    public static function cronReport(CronTask $task): int
    {
        global $DB, $CFG_GLPI;

        if (!Licence::isValid()) {
            $task->log('licence');

            return 0;
        }
        $month = date('Y-m');
        $done  = (string) (\Config::getConfigurationValues('plugin:assetmatch', ['report_month'])['report_month'] ?? '');
        if ((int) date('j') !== 1 || $done === $month) {
            return 0;
        }
        $from = (string) ($CFG_GLPI['admin_email'] ?? '');
        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            $task->log('no sender address (admin_email)');

            return 0;
        }
        $sent  = 0;
        $plans = [];
        foreach ($DB->request(['SELECT' => 'entities_id', 'FROM' => Settings::TABLE]) as $row) {
            $own = Settings::own((int) $row['entities_id']) ?? [];
            $to  = array_values(array_filter(array_map('trim', explode(',', (string) ($own['report_email'] ?? ''))), static fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL) !== false));
            if ($to !== []) {
                sort($to);
                $plans[(int) $row['entities_id']] = $to;
            }
        }
        foreach ($plans as $entity => $to) {
            // A sub-entity that kept the addresses of a parent (its settings
            // start from those of the parent) is already in the report of the parent.
            foreach (getAncestorsOf('glpi_entities', $entity) as $parent) {
                // GLPI gives the root entity as its own ancestor.
                if ((int) $parent !== $entity && ($plans[(int) $parent] ?? null) === $to) {
                    continue 2;
                }
            }
            try {
                $d   = self::data($entity, self::scope($entity));
                $pdf = self::pdf($d, Settings::get($entity));
                $mailer = new GLPIMailer();
                $mail   = $mailer->getEmail();
                $mail->from(new Address($from, (string) ($CFG_GLPI['admin_email_name'] ?: 'GLPI')));
                foreach ($to as $a) {
                    $mail->addTo($a);
                }
                $subject = sprintf(__('Monthly report of the assets — %s', 'assetmatch'), $d['entity']);
                $mail->subject('[AssetMatch] ' . $subject);
                $mail->text($subject . "\n\n"
                    . sprintf(__('%1$d assets, %2$d open anomalies (%3$d high), %4$d proposals to check.', 'assetmatch'), $d['total'], $d['open'], $d['sev'][Rules::HIGH], array_sum($d['proposals']))
                    . "\n\n" . (string) ($CFG_GLPI['url_base'] ?? '') . Compat\Glpi::webDir(false) . '/front/dashboard.php');
                $mail->attach($pdf, self::filename((string) $d['entity'], (string) $d['date']), 'application/pdf');
                if ($mailer->send()) {
                    $sent++;
                }
            } catch (\Throwable $ex) {
                $task->log(sprintf('entity %d: %s', $entity, $ex->getMessage()));
            }
        }
        \Config::setConfigurationValues('plugin:assetmatch', ['report_month' => $month]);
        $task->log(sprintf('%d report(s) sent', $sent));
        $task->setVolume($sent);

        return 1;
    }
}
