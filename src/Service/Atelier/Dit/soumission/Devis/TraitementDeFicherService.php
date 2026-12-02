<?php

namespace App\Service\atelier\dit\soumission\Devis;

use App\Controller\Traits\PdfConversionTrait;
use App\Dto\Atelier\Dit\soumission\Devis\DitDevisSoumisAValidationDto;
use App\Mapper\Atelier\Dit\Soumission\Devis\DitDevisSoumisAValidationMapper;
use App\Model\Atelier\Dit\Soumission\Devis\DitDevisSoumisAValidationModel;
use App\Model\Atelier\Dit\Soumission\DitOrSoumisAValidationModel;
use App\Service\autres\MontantPdfService;
use App\Service\fichier\FileUploaderService;
use App\Service\genererPdf\dit\devis\GenererPdfDevisSoumisAValidation;
use App\Service\historiqueOperation\EtapeOperationException;
use App\Service\historiqueOperation\suivi\SuiviOperationService;
use App\Service\security\SecurityService;
use Symfony\Component\Form\FormInterface;

class TraitementDeFicherService
{
    use PdfConversionTrait;

    private DitDevisSoumisAValidationModel $ditDevisSoumisAValidationModel;
    private ?SecurityService $securityService = null;

    public function __construct(?SecurityService $securityService = null)
    {
        $this->securityService = $securityService;
        $this->ditDevisSoumisAValidationModel = new DitDevisSoumisAValidationModel();
    }

    /**
     *
     * @throws EtapeOperationException si une étape échoue
     */
    public function traitementDeFicher(FormInterface $form, DitDevisSoumisAValidationDto $dto)
    {
        $generePdfDevis = new GenererPdfDevisSoumisAValidation();
        $chemin = $_ENV['BASE_PATH_FICHIER'] . '/dit/dev/';
        $fileUploader = new FileUploaderService($chemin);


        $suffix = SuiviOperationService::suivre('Récupération du constructeur', function () use ($dto) {
            return $this->ditDevisSoumisAValidationModel->constructeurPieceMagasin($dto->numeroDevis, $dto->codeSociete)[0]['retour'];
        });
        //recuperation du fichier ajouter par l'utilisateur
        $file =  $form->get('pieceJoint01')->getData();
        $mailUtilisateur = $this->securityService->getDataService()->getUserMail();

        if ($dto->type == 'VP') {
            //generer le nom du fichier
            $nomFichierGenerer = "sctverificationprix{$dto->langue}_{$dto->numeroDevisDeux}-{$dto->numeroVersion}#{$suffix}~{$dto->tacheValidateur}.pdf";
            $nomFichierGenererSansTache = "sctverificationprix{$dto->langue}_{$dto->numeroDevisDeux}-{$dto->numeroVersion}#{$suffix}.pdf";
            $nomFichierCtrl = "sctdevisctrlvp{$dto->langue}_{$dto->numeroDevisDeux}-{$dto->numeroVersion}#{$suffix}.pdf";

            // telecharger le fichier en copiant sur son repertoire
            SuiviOperationService::suivre('Enregistrement fichier joint', function () use ($fileUploader, $file, $nomFichierGenererSansTache) {
                $fileUploader->uploadFileSansName($file, $nomFichierGenererSansTache);
            });

            // creation du pdf de verification de prix
            SuiviOperationService::suivre('Génération PDF de contrôle', function () use ($generePdfDevis, $dto, $nomFichierCtrl, $mailUtilisateur) {
                $tableauMarge = $this->tableauMarge($dto->numeroDevis, $dto->codeSociete);
                $tableauMargeReference = $this->tableauMargeReference($dto->numeroDevis, $dto->codeSociete, $dto->numeroDevisDeux); // recupération des donnée et creation de ficher excel
                $generePdfDevis->genererPdfVerificationPrix(
                    $tableauMarge,
                    $tableauMargeReference,
                    $nomFichierCtrl,
                    $mailUtilisateur,
                    $dto->observation ?? "-",
                    $dto->autovalidation,
                    $dto->autovalidationDetail
                );
            });

            // fusion du pdf de verification de prix avec le fichier ajouter par l'utilisateur en le mettant à la dernière position
            $fichierConvertis = SuiviOperationService::suivre('Conversion PDF (Ghostscript)', function () use ($chemin, $nomFichierGenererSansTache, $nomFichierCtrl) {
                return $this->ConvertirLesPdf([$chemin . 'fichiers/' . $nomFichierGenererSansTache, $chemin . $nomFichierCtrl]);
            });
            SuiviOperationService::suivre('Fusion PDF', function () use ($chemin, $fichierConvertis, $nomFichierGenerer) {
                $fileUploaderService = new FileUploaderService($chemin);
                $fileUploaderService->getFusionPdf()->mergePdfs($fichierConvertis, $chemin . $nomFichierGenerer);
            });

            //envoye des fichier fusionner dans le DW pour les types "Vente" et "Forfait"
            SuiviOperationService::suivre('Copie DocuWare', function () use ($generePdfDevis, $nomFichierGenerer, $dto) {
                $generePdfDevis->exigerCopieReussie($generePdfDevis->copyToDWFichierDevisSoumisVp($nomFichierGenerer, $dto->langue)); // copier le fichier de devis dans docuware
            });
        } else {
            $nomFichierCtrl = "sctdevisctrl{$dto->langue}_{$dto->numeroDevisDeux}-{$dto->numeroVersion}#{$suffix}.pdf";
            //generer le nom du fichier
            $nomFichierGenerer = "sctdevisatelier{$dto->langue}_{$dto->numeroDevisDeux}-{$dto->numeroVersion}#{$suffix}.pdf";

            // telecharger le fichier en copiant sur son repertoire
            SuiviOperationService::suivre('Enregistrement fichier joint', function () use ($fileUploader, $file, $nomFichierGenerer) {
                $fileUploader->uploadFileSansName($file, $nomFichierGenerer);
            });

            // création du pdf pour devis forfait
            //$this->creationPdf($dto, $generePdfDevis, $nomFichierCtrl, $dto->codeSociete);

            SuiviOperationService::suivre('Génération PDF de contrôle', function () use ($generePdfDevis, $dto, $nomFichierCtrl, $mailUtilisateur) {
                // recupération des donnée et creation de ficher excel pour le tableau de marge (les données n'est pas nécessaire ici pour le devis atelier)
                $this->tableauMargeReference($dto->numeroDevis, $dto->codeSociete, null);

                // création pdf pour devis vente
                $generePdfDevis->genererPdfDevis($nomFichierCtrl, $mailUtilisateur);
            });

            // fusion du pdf de verification de prix avec le fichier ajouter par l'utilisateur en le mettant à la dernière position
            $fichierConvertis = SuiviOperationService::suivre('Conversion PDF (Ghostscript)', function () use ($chemin, $nomFichierGenerer, $nomFichierCtrl) {
                return $this->ConvertirLesPdf([$chemin . 'fichiers/' . $nomFichierGenerer, $chemin . 'fichiers/' . $nomFichierCtrl]);
            });
            SuiviOperationService::suivre('Fusion PDF', function () use ($chemin, $fichierConvertis, $nomFichierGenerer) {
                $fileUploaderService = new FileUploaderService($chemin . 'fichiers/');
                $fileUploaderService->getFusionPdf()->mergePdfs($fichierConvertis, $chemin . 'fichiers/' . $nomFichierGenerer);
            });

            // envoyer les fichiers dans DW pour les types "Vente" et "Forfait"
            //$generePdfDevis->copyToDWDevisSoumis($nomFichierCtrl); // copier le fichier de controlle dans docuware
            SuiviOperationService::suivre('Copie DocuWare', function () use ($generePdfDevis, $nomFichierGenerer, $dto) {
                $generePdfDevis->exigerCopieReussie($generePdfDevis->copyToDWFichierDevisSoumis($nomFichierGenerer, $dto->langue)); // copier le fichier de devis dans docuware
            });
        }
    }

    /**
     * Methode pour la création du pdf
     *
     * @param DitDevisSoumisAValidationDto $dto
     * @param GenererPdfDevisSoumisAValidation $generePdfDevis
     * @return void
     */
    private function creationPdf(
        DitDevisSoumisAValidationDto $dto,
        GenererPdfDevisSoumisAValidation $generePdfDevis,
        string $nomFichierCtrl,
        string $codeSociete
    ) {
        $numDevis = $dto->numeroDevis;

        $devisSoumisAvant = $this->donnerDevisSoumisAvant($numDevis, $codeSociete);

        $montantPdfService = new MontantPdfService();
        $montantPdf = $montantPdfService->montantpdf($devisSoumisAvant);

        $quelqueaffichage = $this->quelqueAffichage($numDevis, $codeSociete);

        $variationPrixRefPiece = $this->variationPrixRefPiece($numDevis, $codeSociete);

        $mailUtilisateur = $this->securityService->getDataService()->getUserMail();

        // dd($montantPdf, $quelqueaffichage);
        if ($dto->estCeVente) { // vente
            $generePdfDevis->GenererPdfDevisVente($dto, $montantPdf, $quelqueaffichage, $variationPrixRefPiece, $mailUtilisateur, $nomFichierCtrl);
        } else { // sinom forfait
            $generePdfDevis->GenererPdfDevisForfait($dto, $montantPdf, $quelqueaffichage, $variationPrixRefPiece, $mailUtilisateur, $nomFichierCtrl);
        }
    }

    private function donnerDevisSoumisAvant(string $numDevis, string $codeSociete): array
    {
        $ditDevisSoumisAValidationModel = new DitDevisSoumisAValidationModel();
        return [
            'devisSoumisAvantForfait'    => DitDevisSoumisAValidationMapper::mapArrayToDto($ditDevisSoumisAValidationModel->findDevisSoumiAvantForfait($numDevis, $codeSociete)),
            'devisSoumisAvantMaxForfait' => DitDevisSoumisAValidationMapper::mapArrayToDto($ditDevisSoumisAValidationModel->findDevisSoumiAvantMaxForfait($numDevis, $codeSociete)),
            'devisSoumisAvantVte'        => DitDevisSoumisAValidationMapper::mapArrayToDto($ditDevisSoumisAValidationModel->findDevisSoumiAvant($numDevis, $codeSociete)),
            'devisSoumisAvantMaxVte'     => DitDevisSoumisAValidationMapper::mapArrayToDto($ditDevisSoumisAValidationModel->findDevisSoumiAvantMax($numDevis, $codeSociete)),
        ];
    }

    private function quelqueAffichage(string $numDevis, string $codeSociete): array
    {
        return [
            "numDevis" => $numDevis,
            "sortieMagasin" => $this->estCeSortieMagasin($numDevis, $codeSociete),
            "achatLocaux" => $this->estCeAchatLocaux($numDevis, $codeSociete)
        ];
    }

    private function estCeSortieMagasin(string $numDevis, string $codeSociete): string
    {
        $nbSotrieMagasin = $this->ditDevisSoumisAValidationModel->recupNbPieceMagasin2($numDevis, $codeSociete);
        if (!empty($nbSotrieMagasin) && $nbSotrieMagasin[0]['nbr_sortie_magasin'] !== "0") {
            $sortieMagasin = 'OUI';
        } else {
            $sortieMagasin = 'NON';
        }

        return $sortieMagasin;
    }

    private function estCeAchatLocaux(string $numDevis, string $codeSociete): string
    {
        $nbAchatLocaux = $this->ditDevisSoumisAValidationModel->recupNbAchatLocaux($numDevis, $codeSociete);
        if (!empty($nbAchatLocaux) && $nbAchatLocaux[0]['nbr_achat_locaux'] !== "0") {
            $achatLocaux = 'OUI';
        } else {
            $achatLocaux = 'NON';
        }

        return $achatLocaux;
    }

    private function variationPrixRefPiece(string $numDevis, string $codeSociete): array
    {
        $infoPieceClients = $this->ditDevisSoumisAValidationModel->recupInfoPieceClient($numDevis, $codeSociete);

        $infoPieces = array_map(function ($piece) use ($codeSociete) {
            return $this->ditDevisSoumisAValidationModel->recupInfoPourChaquePiece($piece, $codeSociete);
        }, $infoPieceClients);
        // $infoPieces = [];
        // foreach ($infoPieceClients as $value) {
        //     $infoPieces[] = $this->ditDevisSoumisAValidationModel->recupInfoPourChaquePiece($value);
        // }

        $infoPrix = [];
        if (!empty($infoPieces)) {
            foreach ($infoPieces as $infoPiece) {
                if (!empty($infoPiece)) {
                    $infoPrix[] = [
                        'lineType' => isset($infoPiece[0]) ? ($infoPiece[0]['type_ligne'] ?? '-') : '-',
                        'cst' => isset($infoPiece[0]) ? ($infoPiece[0]['cst'] ?? '-') : '-',
                        'refPieces' => isset($infoPiece[0]) ? ($infoPiece[0]['refpiece'] ?? '-') : '-',
                        'pu1' => isset($infoPiece[0]) ? ($infoPiece[0]['prixvente'] ?? '-') : '-',
                        'datePu1' => isset($infoPiece[0]) ? ($infoPiece[0]['dateligne'] ?? '-') : '-',
                        'pu2' => isset($infoPiece[1]) ? ($infoPiece[1]['prixvente'] ?? '-') : '-',
                        'datePu2' => isset($infoPiece[1]) ? ($infoPiece[1]['dateligne'] ?? '-') : '-',
                        'pu3' => isset($infoPiece[2]) ? ($infoPiece[2]['prixvente'] ?? '-') : '-',
                        'datePu3' => isset($infoPiece[2]) ? ($infoPiece[2]['dateligne'] ?? '-') : '-',
                    ];
                }
            }
        }

        return $infoPrix;
    }

    public function tableauMarge(string $numOr, string $codeSociete): array
    {
        $ditOrsoumisAValidationModel = new DitOrSoumisAValidationModel();

        $tableauMargeCat = [];
        $tableauMargeMfn = [];
        $tableauMargeAutres = [];

        $tableauMarges = $ditOrsoumisAValidationModel->tableauDeMarge($codeSociete, $numOr);

        foreach ($tableauMarges as $value) {
            if ($value['constructeur'] == 'CAT') {
                $tableauMargeCat[] = $value;
            } elseif ($value['constructeur'] == 'MFN') {
                $tableauMargeMfn[] = $value;
            } else {
                $tableauMargeAutres[] = $value;
            }
        }

        return [
            'tableauMargeCat' => $tableauMargeCat,
            'tableauMargeMfn' => $tableauMargeMfn,
            'tableauMargeAutres' => $tableauMargeAutres
        ];
    }

    public function tableauMargeReference(string $numOr, string $codeSociete, ?string $numeroDevisDeux = null): array
    {
        $ditOrsoumisAValidationModel = new DitOrSoumisAValidationModel();

        $infoOrs = $ditOrsoumisAValidationModel->getInformationDevis($numOr, $codeSociete);

        $tableauMargeCat = [];
        $tableauMargeMfn = [];
        $tableauMargeAutres = [];

        if (!empty($infoOrs)) {
            // la requête par référence ramène déjà toutes les lignes de cette référence : on ne l'appelle qu'une fois par référence
            $referencesTraitees = [];
            foreach ($infoOrs as $infoOr) {
                $cle = $infoOr['reference'] . '|' . $infoOr['code_agence'];
                if (isset($referencesTraitees[$cle])) {
                    continue;
                }
                $referencesTraitees[$cle] = true;

                $afficher = $ditOrsoumisAValidationModel->tableauDeMargeAvecReference($codeSociete, $numOr, $infoOr['reference'], $infoOr['code_agence'], $infoOr['constructeur']);

                foreach ($afficher as $value) {
                    if ($value['constructeur'] == 'CAT') {
                        $tableauMargeCat[] = $value;
                    } elseif ($value['constructeur'] == 'MFN') {
                        $tableauMargeMfn[] = $value;
                    } else {
                        $tableauMargeAutres[] = $value;
                    }
                }
            }
        }
        // dd($tableauMargeCat, $tableauMargeMfn, $tableauMargeAutres);


        $tableauMargeReference = [
            'tableauMargeCat'    => $tableauMargeCat,
            'tableauMargeMfn'    => $tableauMargeMfn,
            'tableauMargeAutres' => $tableauMargeAutres
        ];

        // 1. Définir le chemin où enregistrer le fichier Excel
        $numDevis = $numeroDevisDeux === null ? $numOr : $numeroDevisDeux;
        $cheminFichier = $_ENV['BASE_PATH_FICHIER'] . '/dit/dev/fichiers/marge_ref_' . $numDevis . '.xlsx';
        // 2. Appel de la fonction de génération Excel
        $this->genererExcelTableauMargeReference($tableauMargeReference, $cheminFichier);

        return $tableauMargeReference;
    }

    /**
     * Génère un fichier Excel contenant les trois tableaux de marge par référence (CAT, MFN, AUTRES).
     *
     * @param array $tableauMargeReference Tableau de marge de référence
     * @param string|null $filePath Chemin où enregistrer le fichier
     * @param string $filename Nom du fichier pour téléchargement
     * @return string|void
     */
    public function genererExcelTableauMargeReference(array $tableauMargeReference, ?string $filePath = null, string $filename = "tableau_marge_reference")
    {
        $excelService = new \App\Service\ExcelService();
        return $excelService->genererExcelTableauMargeReference($tableauMargeReference, $filePath, $filename);
    }
}
