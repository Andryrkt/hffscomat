<?php

namespace App\Service\genererPdf\magasin\devis;

use App\Dto\Magasin\Devis\Soumission\SoumissionDto;
use App\Service\genererPdf\dit\ors\Tables\TableauMargeReferenceTableTrait;
use App\Service\genererPdf\dit\ors\Tables\TableauMargeTableTrait;
use App\Service\genererPdf\GeneratePdf;
use App\Service\genererPdf\HeaderPdf;
use App\Service\genererPdf\PdfTableGeneratorFlexible;
use App\Service\TableauEnStringService;

class GeneratePdfDeviMagasinVp extends GeneratePdf
{
    use TableauMargeTableTrait;
    use TableauMargeReferenceTableTrait;

    /**
     * copie la page de garde fusionner du devis magasin dans docuware
     * pour verification prix
     * @param string $fileName
     * @param string $numeroDevis
     * @return bool true si le fichier est bien copié dans DocuWare
     */
    public function copyToDWDevisVpMagasin(string $fileName, string $numeroDevis): bool
    {
        $cheminFichierDistant = $this->baseCheminDocuware . 'VERIFICATION_PRIX_MAGASIN/' . $fileName;
        $cheminDestinationLocal = $this->baseCheminDuFichier . 'magasin/devis/' . $numeroDevis . '/' . $fileName;
        return $this->copyFile($cheminDestinationLocal, $cheminFichierDistant);
    }

    public function genererPdf(
        SoumissionDto $dto,
        string $filePath,
        array $tableauMarges,
        array $tableauMargeReference
    ) {
        $pdf = new HeaderPdf(null);
        // $font1 = "pdfatimesbi";
        $font2 = "helvetica";

        $tableGenerator = new PdfTableGeneratorFlexible();

        $tableGenerator->setOptions([
            'table_attributes' => 'border="0" cellpadding="0" cellspacing="0" align="center" style="font-size: 8px;"',
            'header_row_style' => 'background-color: #D3D3D3;',
            'footer_row_style' => 'background-color: #D3D3D3;'
        ]);

        $pdf->AddPage();
        $pdf->SetFont($font2, 'B', 12);
        $pdf->Cell(30, 10, 'Vendor : ', 0, 0, 'L');
        $pdf->SetFont($font2, '', 10);
        $pdf->Cell(0, 10, $dto->userName . ' - ' . $dto->userMail, 0, 1, 'L');

        $pdf->SetFont($font2, 'B', 10);
        $pdf->Cell(0, 6, "Numéro version : {$dto->numeroVersion}", 0, 1, 'R');

        $pdf->SetFont($font2, 'B', 12);
        $pdf->Cell(63, 10, 'Opération à faire sur le devis : ', 0, 0, 'L');
        $pdf->SetFont($font2, '', 10);
        $y = $pdf->GetY();
        $pdf->setAbsY($y + 3);
        $pdf->MultiCell(0, 10, TableauEnStringService::orEnString($dto->tacheValidateur), 0, 'L');

        //==========================================================================================================
        // Autovalidation (contrôle par le guide de vérification)
        $this->renderAutovalidation($pdf, $font2, $dto);

        $pdf->Ln(5, true);
        //==========================================================================================================
        //Titre: Tableaux de marge (CAT, MFN, Autres)
        $this->renderTableauxMarge($pdf, $tableGenerator, $tableauMarges, false);

        //==========================================================================================================
        //Titre: Tableaux de marge avec reference (CAT, MFN, Autres)
        $this->renderTableauxMargeReference($pdf, $tableGenerator, $tableauMargeReference);
        //==========================================================================================================
        //Titre: Observation
        $pdf->setFont($font2, 'B', 10);
        $pdf->Cell(30, 6, 'Observation', 0, 0, 'L', false, '', 0, false, 'T', 'M');
        $pdf->setFont($font2, '', 10);
        $pdf->MultiCell(164, 100, ': ' . $dto->observation, 0, '', 0, 0, '', '', true);

        $pdf->Output($filePath, 'F');
    }

    /**
     * « Autovalidation : OUI / NON », suivi des lignes non conformes et de leur motif
     */
    private function renderAutovalidation(HeaderPdf $pdf, string $font, SoumissionDto $dto): void
    {
        $pdf->SetFont($font, 'B', 12);
        $pdf->Cell(37, 10, 'Autovalidation : ', 0, 0, 'L');
        $pdf->SetFont($font, 'B', 10);
        $estOui = $dto->autovalidation === 'OUI';
        $pdf->SetTextColor($estOui ? 0 : 192, $estOui ? 128 : 0, 0);
        $pdf->Cell(0, 10, $dto->autovalidation, 0, 1, 'L');
        $pdf->SetTextColor(0, 0, 0);

        $detail = $dto->autovalidationDetail;
        $refusees = array_values(array_filter($detail['lignes'] ?? [], fn(array $l) => ($l['autovalidation'] ?? '') !== 'OUI'));

        if (empty($refusees)) {
            // pas de ligne en cause : motif global éventuel (aucune ligne, contrôle impossible…)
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
