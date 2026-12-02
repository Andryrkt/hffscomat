<?php

namespace App\Service\genererPdf\dit\ors\Tables;

use TCPDF;

/**
 * Bloc « Autovalidation : OUI / NON » des PDF de vérification de prix (devis négoce et atelier),
 * suivi des lignes non conformes et de leur motif.
 */
trait AutovalidationTableTrait
{
    /**
     * @param string $resultat 'OUI' ou 'NON'
     * @param array  $detail   résultat de AutovalidationVerificationPrixService::evaluer() (motif + lignes)
     */
    private function renderAutovalidation(TCPDF $pdf, string $font, string $resultat, array $detail): void
    {
        $pdf->SetFont($font, 'B', 12);
        $pdf->Cell(37, 10, 'Autovalidation : ', 0, 0, 'L');
        $pdf->SetFont($font, 'B', 10);
        $estOui = $resultat === 'OUI';
        $pdf->SetTextColor($estOui ? 0 : 192, $estOui ? 128 : 0, 0);
        $pdf->Cell(0, 10, $resultat, 0, 1, 'L');
        $pdf->SetTextColor(0, 0, 0);

        $refusees = array_values(array_filter($detail['lignes'] ?? [], fn(array $l) => ($l['autovalidation'] ?? '') !== 'OUI'));

        if (empty($refusees)) {
            // pas de ligne en cause : motif global éventuel (aucune ligne, contrôle impossible, ligne exceptionnelle hors pièces…)
            if (!$estOui && !empty($detail['motif'])) {
                $pdf->SetFont($font, 'I', 9);
                $pdf->MultiCell(0, 6, $detail['motif'], 0, 'L');
            }
            return;
        }

        $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $nombre = fn(float $v) => number_format($v, 2, ',', ' ') . ' %';

        $html = '<table border="1" cellpadding="2" style="font-size: 8px;">'
            . '<tr style="background-color: #D3D3D3; font-weight: bold;">'
            . '<th width="10%">Const.</th><th width="20%">Référence</th><th width="8%">Famille</th>'
            . '<th width="12%" align="right">MB %</th><th width="12%" align="right">Remise</th>'
            . '<th width="38%">Motif</th></tr>';
        foreach ($refusees as $l) {
            $html .= '<tr>'
                . '<td>' . $e($l['constructeur']) . '</td>'
                . '<td>' . $e($l['reference']) . '</td>'
                . '<td>' . $e($l['code_famille'] ?? '') . '</td>'
                . '<td align="right">' . $nombre((float) $l['mb_p']) . '</td>'
                . '<td align="right">' . $nombre((float) $l['remise']) . '</td>'
                . '<td>' . $e($l['motif']) . ($l['ligne_guide'] ? ' (' . $e($l['ligne_guide']) . ')' : '') . '</td>'
                . '</tr>';
        }
        $html .= '</table>';

        $pdf->SetFont($font, '', 8);
        $pdf->writeHTML($html, true, false, true, false, '');
    }
}
