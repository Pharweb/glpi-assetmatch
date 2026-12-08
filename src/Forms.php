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
 * Handover and return forms (PDF): the equipment given to a person or
 * given back by them, with the texts, the logo and the signatures set for
 * the entity. The PDF can be kept in the documents of the user in GLPI.
 */
final class Forms
{
    public const KINDS = ['in', 'out'];

    /** @return array<string, string> texts of a form, the defaults in the language of the reader */
    public static function texts(array $s, string $kind): array
    {
        $in = $kind === 'in';

        return [
            'title'  => trim((string) $s[$in ? 'form_in_title' : 'form_out_title']) ?: ($in ? __('Equipment handover form', 'assetmatch') : __('Equipment return form', 'assetmatch')),
            'text'   => trim((string) $s[$in ? 'form_in_text' : 'form_out_text']) ?: ($in
                ? __('I, the undersigned {person}, acknowledge that on {date} I received the equipment listed below, in working order, made available by {organisation} for my work. I undertake to take care of it, not to give or lend it to anyone, to report at once any failure, loss or theft, and to give it back at the end of my assignment or on request.', 'assetmatch')
                : __('I, the undersigned {person}, give back on {date} to {organisation} the equipment listed below that had been entrusted to me. The condition of each item is noted jointly; any reservation is written in the column “Condition / remarks”.', 'assetmatch')),
            'person' => trim((string) $s['form_sign_person']) ?: __('The person', 'assetmatch'),
            'org'    => trim((string) $s['form_sign_org']) ?: __('For the organisation', 'assetmatch'),
        ];
    }

    /**
     * Equipment in the name of a person (active entities).
     *
     * @return list<array{key: string, itemtype: string, id: int, type_name: string, type_icon: string, name: string, model: string, serial: string, inventory: string, url: string}>
     */
    public static function items(int $users_id): array
    {
        global $DB;

        $out      = [];
        $entities = Person::entities();
        foreach (['Computer' => 'computermodels_id', 'Phone' => 'phonemodels_id'] as $type => $modelField) {
            $table = getTableForItemType($type);
            foreach ($DB->request([
                'SELECT' => ['id', 'name', 'serial', 'otherserial', 'manufacturers_id', $modelField],
                'FROM'   => $table,
                'WHERE'  => ['users_id' => $users_id, 'is_deleted' => 0, 'is_template' => 0, 'entities_id' => $entities ?: [-1]],
                'ORDER'  => 'name',
            ]) as $r) {
                $model = trim(self::dd('glpi_manufacturers', (int) $r['manufacturers_id']) . ' ' . self::dd(getTableForItemType($type . 'Model'), (int) $r[$modelField]));
                $out[] = [
                    'key' => $type . ':' . (int) $r['id'], 'itemtype' => $type, 'id' => (int) $r['id'],
                    'type_name' => Data::typeName($type), 'type_icon' => Data::typeIcon($type),
                    'name' => trim((string) $r['name']) !== '' ? (string) $r['name'] : sprintf(__('%1$s #%2$d', 'assetmatch'), Data::typeName($type), (int) $r['id']),
                    'model' => $model, 'serial' => (string) $r['serial'], 'inventory' => (string) $r['otherserial'],
                    'url' => Data::formUrl($type, (int) $r['id']),
                ];
            }
        }
        foreach ($DB->request([
            'SELECT' => ['id', 'serial', 'otherserial', 'itemtype', 'items_id'],
            'FROM'   => 'glpi_items_devicesimcards',
            'WHERE'  => ['users_id' => $users_id, 'is_deleted' => 0, 'entities_id' => $entities ?: [-1]],
        ]) as $r) {
            $out[] = [
                'key' => 'Item_DeviceSimcard:' . (int) $r['id'], 'itemtype' => 'Item_DeviceSimcard', 'id' => (int) $r['id'],
                'type_name' => Data::typeName('Item_DeviceSimcard'), 'type_icon' => Data::typeIcon('Item_DeviceSimcard'),
                'name' => __('SIM card', 'assetmatch'), 'model' => '', 'serial' => (string) $r['serial'], 'inventory' => (string) $r['otherserial'],
                'url' => \in_array($r['itemtype'], Settings::ASSET_TYPES, true) && (int) $r['items_id'] > 0 ? Data::formUrl((string) $r['itemtype'], (int) $r['items_id']) : '',
            ];
        }
        foreach ($DB->request([
            'SELECT' => ['id', 'name', 'caller_num', 'lineoperators_id'],
            'FROM'   => 'glpi_lines',
            'WHERE'  => ['users_id' => $users_id, 'is_deleted' => 0, 'entities_id' => $entities ?: [-1]],
        ]) as $r) {
            $out[] = [
                'key' => 'Line:' . (int) $r['id'], 'itemtype' => 'Line', 'id' => (int) $r['id'],
                'type_name' => Data::typeName('Line'), 'type_icon' => Data::typeIcon('Line'),
                'name' => trim((string) $r['name']) !== '' ? (string) $r['name'] : (string) $r['caller_num'],
                'model' => self::dd('glpi_lineoperators', (int) $r['lineoperators_id']),
                'serial' => (string) $r['caller_num'], 'inventory' => '',
                'url' => Data::formUrl('Line', (int) $r['id']),
            ];
        }

        return $out;
    }

    private static function dd(string $table, int $id): string
    {
        return $id > 0 ? trim((string) \Dropdown::getDropdownName($table, $id, false, true, false, '')) : '';
    }

    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    public static function logoPath(string $file): string
    {
        $file = basename($file);

        return $file !== '' && preg_match('/^logo-\d+-\d+\.(png|jpg)$/', $file) === 1 ? Compat\Glpi::filesDir() . '/' . $file : '';
    }

    /**
     * Builds the PDF.
     *
     * @param array<string, mixed> $s settings of the entity
     * @param array<string, mixed> $person name, login, location, groups
     * @param list<array<string, mixed>> $items
     */
    public static function pdf(array $s, string $kind, array $person, array $items, string $date, string $note, string $entityName): string
    {
        $t       = self::texts($s, $kind);
        $org     = trim((string) $s['form_company']) ?: $entityName;
        $accent  = self::rgb((string) $s['form_color']);
        $hex     = (string) $s['form_color'];
        $dateTxt = \Html::convDate($date);
        $vars    = ['{person}' => $person['name'], '{personne}' => $person['name'], '{date}' => $dateTxt, '{organisation}' => $org, '{entity}' => $entityName, '{entite}' => $entityName];
        $e       = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        $pdf = new FormPdf('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->accent     = $accent;
        $pdf->footerText = trim((string) $s['form_footer']) !== '' ? trim((string) $s['form_footer']) : $org . ' — ' . $t['title'];
        $pdf->SetCreator('AssetMatch');
        $pdf->SetAuthor($org);
        $pdf->SetTitle($t['title'] . ' — ' . $person['name']);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->setPrintHeader(false);
        $pdf->AddPage();

        // Header: logo on the left, organisation on the right.
        $logo = self::logoPath((string) $s['form_logo']);
        $top  = 15;
        if ($logo !== '' && is_file($logo)) {
            $pdf->Image($logo, 15, $top, 0, 18, '', '', '', true, 300, '', false, false, 0, 'LT', false, true);
        }
        $pdf->SetXY(95, $top);
        $pdf->SetFont('dejavusans', 'B', 11);
        $pdf->SetTextColor(30, 30, 30);
        $pdf->MultiCell(100, 6, $org, 0, 'R', false, 1, 95);
        if (trim((string) $s['form_address']) !== '') {
            $pdf->SetFont('dejavusans', '', 8);
            $pdf->SetTextColor(90, 90, 90);
            $pdf->MultiCell(100, 4, trim((string) $s['form_address']), 0, 'R', false, 1, 95);
        }
        $y = max($pdf->GetY(), $top + 20) + 3;
        $pdf->SetDrawColor(...$accent);
        $pdf->SetLineWidth(0.6);
        $pdf->Line(15, $y, 195, $y);
        $pdf->SetLineWidth(0.2);

        // Title.
        $pdf->SetXY(15, $y + 5);
        $pdf->SetFont('dejavusans', 'B', 17);
        $pdf->SetTextColor(...$accent);
        $pdf->Cell(0, 9, $t['title'], 0, 1, 'L');
        $pdf->SetFont('dejavusans', '', 8.5);
        $pdf->SetTextColor(110, 110, 110);
        $ref = sprintf('%s-%s-%d', $kind === 'in' ? 'R' : 'S', str_replace('-', '', substr($date, 0, 10)), (int) $person['id']);
        $pdf->Cell(0, 5, sprintf(__('Reference %1$s — %2$s', 'assetmatch'), $ref, $dateTxt), 0, 1, 'L');
        $pdf->Ln(3);

        // Person.
        $info = '<table cellpadding="4" style="font-size:9pt;"><tr>'
            . '<td width="50%" style="background-color:#F3F5F8;"><span style="color:#6B7280;">' . $e(__('Person', 'assetmatch')) . '</span><br><b>' . $e($person['name']) . '</b>'
            . ($person['login'] !== '' ? '<br><span style="color:#6B7280;">' . $e($person['login']) . '</span>' : '') . '</td>'
            . '<td width="50%" style="background-color:#F3F5F8;"><span style="color:#6B7280;">' . $e(__('Location', 'assetmatch')) . '</span><br><b>' . $e($person['location'] !== '' ? $person['location'] : '—') . '</b>'
            . ($person['groups'] !== '' ? '<br><span style="color:#6B7280;">' . $e($person['groups']) . '</span>' : '') . '</td>'
            . '</tr></table>';
        $pdf->SetTextColor(30, 30, 30);
        $pdf->writeHTML($info, true, false, true, false, '');
        $pdf->Ln(2);

        // Text.
        $pdf->SetFont('dejavusans', '', 9.5);
        $pdf->writeHTML('<div style="line-height:1.45;">' . nl2br($e(strtr($t['text'], $vars))) . '</div>', true, false, true, false, '');
        $pdf->Ln(3);

        // Equipment.
        $head = '<tr style="background-color:' . $hex . ';color:#FFFFFF;font-weight:bold;">'
            . '<td width="15%">' . $e(__('Type', 'assetmatch')) . '</td>'
            . '<td width="22%">' . $e(__('Item', 'assetmatch')) . '</td>'
            . '<td width="19%">' . $e(__('Make and model', 'assetmatch')) . '</td>'
            . '<td width="17%">' . $e(__('Serial number', 'assetmatch')) . '</td>'
            . '<td width="12%">' . $e(__('Inventory no.', 'assetmatch')) . '</td>'
            . '<td width="15%">' . $e(__('Condition / remarks', 'assetmatch')) . '</td></tr>';
        $body = '';
        foreach ($items as $i => $it) {
            $bg    = $i % 2 === 1 ? ' style="background-color:#F7F8FA;"' : '';
            $body .= '<tr' . $bg . '><td>' . $e($it['type_name']) . '</td><td>' . $e($it['name']) . '</td><td>' . $e($it['model'])
                . '</td><td>' . $e($it['serial']) . '</td><td>' . $e($it['inventory']) . '</td><td></td></tr>';
        }
        if ($items === []) {
            $body = '<tr><td colspan="6" style="color:#6B7280;">' . $e(__('No equipment.', 'assetmatch')) . '</td></tr>';
        }
        $pdf->SetFont('dejavusans', '', 8.5);
        $pdf->writeHTML('<table border="0.3" cellpadding="4" style="border-color:#D1D5DB;">' . $head . $body . '</table>', true, false, true, false, '');
        $pdf->SetFont('dejavusans', '', 8);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->Cell(0, 5, sprintf(_n('%d item', '%d items', \count($items), 'assetmatch'), \count($items)), 0, 1, 'R');

        if (trim($note) !== '') {
            $pdf->Ln(2);
            $pdf->SetTextColor(30, 30, 30);
            $pdf->SetFont('dejavusans', '', 9);
            $pdf->writeHTML('<b>' . $e(__('Remarks', 'assetmatch')) . '</b><br>' . nl2br($e($note)), true, false, true, false, '');
        }

        // Signatures, kept together on one page.
        if ($pdf->GetY() > 230) {
            $pdf->AddPage();
        }
        $pdf->Ln(6);
        $sign = static fn (string $label, string $name): string => '<td width="48%" style="border:0.3px solid #D1D5DB;">'
            . '<b>' . $e($label) . '</b><br><span style="color:#6B7280;">' . $e(__('Name', 'assetmatch')) . ' : </span>' . $e($name)
            . '<br><span style="color:#6B7280;">' . $e(__('Date', 'assetmatch')) . ' : </span>' . $e($dateTxt)
            . '<br><span style="color:#6B7280;">' . $e(__('Signature', 'assetmatch')) . ' :</span><br><br><br><br><br></td>';
        $pdf->SetTextColor(30, 30, 30);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->writeHTML('<table cellpadding="6"><tr>' . $sign($t['person'], $person['name']) . '<td width="4%"></td>' . $sign($t['org'], '') . '</tr></table>', true, false, true, false, '');

        return (string) $pdf->Output('', 'S');
    }

    /** Name of the PDF file. */
    public static function filename(string $kind, string $person, string $date): string
    {
        $base = $kind === 'in' ? __('handover', 'assetmatch') : __('return', 'assetmatch');

        return Naming::plain($base . '-' . $person . '-' . substr($date, 0, 10), true) . '.pdf';
    }

    /**
     * Keeps the PDF in the documents of GLPI, tied to the user.
     *
     * @return int id of the document, 0 when not kept
     */
    public static function attach(string $pdf, string $filename, int $users_id, int $entities_id, string $title): int
    {
        if (!\Document::canCreate()) {
            return 0;
        }
        $tmp = uniqid('assetmatch', true) . '_' . $filename;
        if (@file_put_contents(GLPI_TMP_DIR . '/' . $tmp, $pdf) === false) {
            return 0;
        }
        $doc = new \Document();
        $id  = $doc->add([
            'name'             => $title,
            'entities_id'      => $entities_id,
            'is_recursive'     => 0,
            '_filename'        => [$tmp],
            '_prefix_filename' => [substr($tmp, 0, strlen($tmp) - strlen($filename))],
            'itemtype'         => 'User',
            'items_id'         => $users_id,
        ]);

        return $id ? (int) $id : 0;
    }

    /** Writes the form in the journal of the plugin. */
    public static function journal(string $kind, int $users_id, int $entities_id, int $count, int $documents_id): void
    {
        Anomaly::journal(
            ['id' => 0, 'entities_id' => $entities_id, 'rule' => '', 'itemtype' => 'User', 'items_id' => $users_id],
            $kind === 'in' ? 'form_in' : 'form_out',
            null,
            $documents_id > 0 ? ['documents_id' => $documents_id] : null,
            sprintf(_n('%d item', '%d items', $count, 'assetmatch'), $count)
        );
    }

    public static function canGenerate(): bool
    {
        return Menu::canView() && Session::getLoginUserID() > 0;
    }
}
