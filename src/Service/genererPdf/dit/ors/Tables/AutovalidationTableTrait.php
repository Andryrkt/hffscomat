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

        // même présentation que les tableaux de marge (TableauMargeTableTrait) : helvetica 9px, en-tête gras
        // encadré d'un filet noir, lignes séparées par un filet gris clair, largeur totale 555px
        $colonnes = [
            ['Const.',    45,  'left'],
            ['Référence', 100, 'left'],
            ['Famille',   120, 'left'],
            ['MB %',      55,  'right'],
            ['Remise',    50,  'right'],
            ['Motif',     185, 'left'],
        ];
        $bordEntete = 'border-top: 0.5px solid #000000; border-bottom: 0.5px solid #000000;';
        $bordLigne  = 'border-bottom: 0.5px solid #D3D3D3;';
        $bordFin    = 'border-bottom: 0.5px solid #000000;';

        $html = '<table border="0" cellpadding="3" cellspacing="0" align="center" style="font-size: 9px; font-family:helvetica;">'
            . '<thead><tr style="background-color: #ffffff;">';
        foreach ($colonnes as [$libelle, $largeur, $alignement]) {
            $html .= '<th style="width: ' . $largeur . 'px; font-weight: bold; text-align: ' . $alignement . '; ' . $bordEntete . '">' . $libelle . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        $derniere = count($refusees) - 1;
        foreach ($refusees as $i => $l) {
            $valeurs = [
                $e($l['constructeur']),
                $e($l['reference']),
                // libellé de la famille IPS, repli sur le code s'il n'a pas de libellé
                $e(($l['libelle_famille'] ?? '') !== '' ? $l['libelle_famille'] : ($l['code_famille'] ?? '')),
                $nombre((float) $l['mb_p']),
                $nombre((float) $l['remise']),
                $e($l['motif']) . ($l['ligne_guide'] ? ' (' . $e($l['ligne_guide']) . ')' : ''),
            ];
            $bord = $i === $derniere ? $bordFin : $bordLigne;
            $html .= '<tr>';
            foreach ($colonnes as $c => [, $largeur, $alignement]) {
                $html .= '<td style="width: ' . $largeur . 'px; font-weight: normal; text-align: ' . $alignement . '; ' . $bord . '">' . $valeurs[$c] . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';

        $pdf->SetFont($font, '', 8);
        $pdf->writeHTML($html, true, false, true, false, '');
    }
}
