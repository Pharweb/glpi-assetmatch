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
 * PDF of the handover and return forms: header with the logo and the
 * name of the organisation, footer with the free text and the page number.
 */
class FormPdf extends \TCPDF
{
    public string $footerText = '';

    /** @var array{0: int, 1: int, 2: int} */
    public array $accent = [28, 80, 174];

    public function Header()
    {
    }

    public function Footer()
    {
        $this->SetY(-14);
        $this->SetDrawColor(...$this->accent);
        $this->Line(15, $this->GetY(), $this->getPageWidth() - 15, $this->GetY());
        $this->SetFont('dejavusans', '', 7);
        $this->SetTextColor(110, 110, 110);
        $this->Cell(0, 7, $this->footerText, 0, 0, 'L');
        $this->Cell(0, 7, $this->getAliasNumPage() . ' / ' . $this->getAliasNbPages(), 0, 0, 'R');
    }
}
