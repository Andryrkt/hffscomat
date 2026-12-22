<?php
// src/Service/atelier/dit/DitCreationService.php

namespace App\Service\Atelier\Dit;

use App\Constants\atelier\dit\soumission\ORs\ConstantStatutOr;
use App\Constants\atelier\dit\StatutDitConstant;
use App\Dto\Atelier\Dit\DitDto;
use App\Factory\Atelier\Dit\DitFactory;
use App\Mapper\Atelier\Dit\DitMapper;
use App\Model\Atelier\Dit\DitModel;
use App\Model\Atelier\Dit\WorNiveauUrgenceModel;
use App\Service\atelier\dit\TraitementFichierService;
use App\Service\genererPdf\dit\GenererPdfDit;
use App\Service\historiqueOperation\EtapeOperationException;
use App\Service\historiqueOperation\suivi\SuiviOperationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormInterface;

class DitCreationService
{

    private $reparationMap = [
        "100" => 'WS UPS',
        "400" => 'WS MACHINE',
        "410" => 'WS MACHINE',
        "420" => 'WS SCOMAT',
        "430" => 'WS SCOMAT',
        "435" => 'WS AGRI TRUCK',
        "460" => 'WS UPS',
        "470" => 'WS SCOMAT',
        "480" => 'WS AGRI TRUCK',
    ];

    /** @var EntityManagerInterface */
    private $em;

    /** @var DitFactory */
    private $ditFactory;

    /** @var DitModel */
    private $ditModel;

    public function __construct(
        EntityManagerInterface $em,
        DitFactory $ditFactory,
        DitModel $ditModel
    ) {
        $this->em         = $em;
        $this->ditFactory = $ditFactory;
        $this->ditModel   = $ditModel;
    }

    /**
     * Cas 1 : création depuis le formulaire (avec fichiers + avecMateriel)
     */
    public function creerDepuisFormulaire(FormInterface $form, DitDto $dto, bool $avecMateriel): array
    {
        $dto = $this->ditFactory->apresSoumission($dto, $avecMateriel);

        $fichiers = (new TraitementFichierService())->traitementDeFichier($form, $dto);
        [$nomFichierEnregistrer, $nomFichier] = $fichiers;

        return $this->executerCreation($dto, $nomFichierEnregistrer, $nomFichier);
    }

    /**
     * Cas 2 : création depuis un OR
     */
    public function creerDepuisOr(array $orData, string $codeSociete, array $agenceService, string $numeroDit): array
    {
        $now = new \DateTime();

        /** @var DitDto $dto */
        $dto = $this->ditFactory->initialisation($agenceService, $codeSociete);
        // ↑ initialisation() remplit déjà agenceEmetteur, serviceEmetteur,
        //   agence, service, worNiveauUrgence, codeSociete.

        // important
        $dto->sourceCreation = 'OR';

        // ---------- 1. Mapping direct ----------
        $dto->numeroOr     = $orData['numero_or']     ?? null;
        $dto->statutOr     = 'Validé';
        $dto->numeroClient = $orData['numero_client'] ?? null;
        $dto->nomClient    = $orData['nom_client']    ?? null;

        $dto->idMateriel = isset($orData['id_materiel'])  ? (string) $orData['id_materiel']  : null;
        $dto->numParc  = isset($orData['numero_parc'])  && trim((string) $orData['numero_parc'])  !== ''
            ? trim((string) $orData['numero_parc'])
            : null;

        $dto->numSerie = isset($orData['numero_serie']) && trim((string) $orData['numero_serie']) !== ''
            ? trim((string) $orData['numero_serie'])
            : null;

        $dto->dateSoumissionOr  = $this->toDateString($orData['date_or']             ?? null);
        $dto->datePrevueTravaux = $this->toDateTime($orData['date_prevue_travaux'] ?? null);

        // ---------- 3. Valeurs fixes ----------
        $dto->internetExterne   = 'EXTERNE';
        // DIT externe : pas d'agence / service débiteur (initialisation() les a remplis avec l'émetteur)
        $dto->agence  = null;
        $dto->service = null;
        $dto->avisRecouvrement  = 'NON';
        $dto->clientSousContrat = 'OUI';
        $dto->livraisonPartiel  = 'NON';
        $dto->statutOr  = ConstantStatutOr::STATUT_VALIDE;
        $dto->id_statut_demande = StatutDitConstant::STATUT_CLOTUREE_VALIDER_ID;
        $dto->statutDemande = StatutDitConstant::STATUT_CLOTUREE_VALIDER;

        // ---------- 4. Champs calculés ----------
        $leadTime = $this->toDateSlashString($orData['date_prevue_travaux'] ?? null) ?? '';
        $numeroMateriel = $dto->idMateriel ?? '';
        $dto->objetDemande  = trim(sprintf('CVI %s %s ', $numeroMateriel, $leadTime));
        $dto->detailDemande  = '...';

        // ---------- 5. Date / heure du jour ----------
        $dto->dateDemande      = $now->format('Y-m-d');
        $dto->heureDemande     = $now->format('H:i:s');
        $dto->dateValidationOr = $now->format('Y-m-d');

        // ---------- 6. À arbitrer ----------
        $dto->typeDocument      = 'Maintenance préventive';
        $dto->typeReparation    = 'A REALISER';
        $dto->reparationRealise =  $this->reparationMap[$agenceService['serviceIps']->getCodeService()] ?? "WS SCOMAT";
        $dto->categorieDemande  = 'ENTRETIEN';
        $dto->sectionAffectee   = null;
        $dto->mailDemandeur     = null;

        // ---------- 7. DocuWare ----------
        $dto->pdfDeposerDw   = 0;
        $dto->dateDepotPdfDw = null;

        // ---------- 8. Finalisation ----------
        $avecMateriel = !empty($dto->idMateriel);
        $dto = $this->ditFactory->apresSoumission($dto, $avecMateriel, $numeroDit);
        [$nomFichierEnregistrer, $nomFichier] = (new TraitementFichierService())
            ->genererPdfSansFichier($dto);
        return $this->executerCreation($dto, $nomFichierEnregistrer, $nomFichier);
    }

    /**
     * Pipeline commun (DB → DocuWare → mise à jour DW)
     */
    private function executerCreation(DitDto $dto, array $nomFichierEnregistrer, string $nomFichier): array
    {
        $numero  = $dto->numeroDemandeIntervention;
        $suivi   = SuiviOperationService::demarrer(SuiviOperationService::TYPE_DIT, (string) $numero);
        $message = 'Votre demande a été enregistrée';
        $copieOk = false;
        try {
            $self = $this;
            $suivi->etape('Enregistrement base de données', function () use ($self, $dto, $nomFichierEnregistrer) {
                $data = DitMapper::DtoToArray($dto, $self->getEntityManager(), $nomFichierEnregistrer);
                $self->getDitModel()->enregistrementDit($data);
            });
            $genererPdfDit = new GenererPdfDit();
            try {
                $copieOk = $suivi->etape('Copie DocuWare', function () use ($genererPdfDit, $nomFichier, $numero) {
                    $genererPdfDit->exigerCopieReussie(
                        $genererPdfDit->copyToDOCUWARE($nomFichier, $numero)
                    );
                    return true;
                });
            } catch (EtapeOperationException $e) {
                $copieOk  = false;
                $message .= ", mais la copie dans DocuWare a échoué";
            }

            $suivi->etape('Mise à jour dépôt DocuWare', function () use ($self, $copieOk, $dto) {
                $donnees = DitMapper::updateDit($copieOk);
                $self->getDitModel()->updateDitDW($donnees, $dto);
            });

            return ['success' => true, 'message' => $message, 'numero' => $numero, 'fichier' => $nomFichier];
        } catch (EtapeOperationException $e) {
            return [
                'success' => false,
                'message' => sprintf(
                    "Echec de l'enregistrement de la DIT %s à l'étape « %s ». Veuillez contacter l'administrateur.",
                    $numero,
                    $e->getEtape()
                ),
                'numero' => $numero,
                'fichier' => $nomFichier,
            ];
        }
    }

    public function getEntityManager(): EntityManagerInterface
    {
        return $this->em;
    }

    public function getDitModel(): DitModel
    {
        return $this->ditModel;
    }

    private function toDateString($value): ?string
    {
        if (empty($value)) {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        try {
            return (new \DateTime((string) $value))->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function toDateTime($value): ?\DateTime
    {
        if (empty($value)) {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return new \DateTime($value->format('Y-m-d'));
        }
        try {
            return new \DateTime((string) $value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function toDateSlashString($value): ?string
    {
        $dt = $this->toDateTime($value);
        return $dt ? $dt->format('Y/m/d') : null;
    }

    /**
     * Recupératin du niveau d'urence P2
     *
     * @return string|null
     */
    private function getP2NiveauUrgence(): ?string
    {
        $worNiveauUrgenceModel = new WorNiveauUrgenceModel();
        return $worNiveauUrgenceModel->getP2Description();
    }

    /**
     * Construit le chemin absolu d'un fichier DOCUWARE.
     * Retourne null si la config est absente.
     */
    private function getCheminDOCUWARE(string $fileName): ?string
    {
        if ($fileName === '') {
            return null;
        }

        $base = rtrim($_ENV['BASE_PATH_DOCUWARE'] ?? '', '/\\');
        if ($base === '') {
            return null;
        }

        return $base . '/DIT/' . ltrim($fileName, '/\\');
    }
    /**
     * Construit le chemin absolu du dossier UPLOAD d'une DIT.
     * Structure : BASE_PATH_FICHIER/dit/<numeroDit>
     */
    private function getCheminDossierUploadDit(string $numeroDit): ?string
    {
        if ($numeroDit === '') {
            return null;
        }

        $base = rtrim(
            $_ENV['BASE_PATH_FICHIER']
                ?? $_SERVER['BASE_PATH_FICHIER']
                ?? getenv('BASE_PATH_FICHIER')
                ?: '',
            '/\\'
        );

        if ($base === '') {
            return null;
        }

        return $base . '/dit/' . ltrim($numeroDit, '/\\');
    }

    /**
     * Vérifie si un fichier DOCUWARE existe encore.
     * clearstatcache() est indispensable : sans ça, PHP peut retourner
     * un résultat en cache pendant toute la durée de la requête.
     */
    public function existeFichierDOCUWARE(string $fileName): bool
    {
        if ($fileName === '') {
            return false;
        }

        $chemin = $this->getCheminDOCUWARE($fileName);
        if ($chemin === null) {
            return false;
        }

        clearstatcache(true, $chemin);
        return is_file($chemin);
    }

    /**
     * Supprime un fichier DOCUWARE s'il existe encore.
     * Ne lève pas d'exception : retourne true si le fichier n'existe plus
     * (supprimé ou déjà absent), false en cas d'échec de suppression.
     */
    public function supprimerFichierDOCUWARE(string $fileName): bool
    {
        $chemin = $this->getCheminDOCUWARE($fileName);
        if ($chemin === null) {
            return true;   // rien à supprimer
        }

        clearstatcache(true, $chemin);

        if (!is_file($chemin)) {
            return true;   // déjà supprimé → OK
        }

        if (!@unlink($chemin)) {
            $err = error_get_last();
            error_log(sprintf(
                '[DitCreationService::supprimerFichierDOCUWARE] Échec suppression "%s" : %s',
                $chemin,
                $err['message'] ?? 'raison inconnue'
            ));
            return false;
        }

        clearstatcache(true, $chemin);
        return !is_file($chemin);
    }

    /**
     * Supprime le dossier UPLOAD d'une DIT (récursif).
     * Structure : BASE_PATH_FICHIER/dit/<numeroDit>
     *
     * Retourne true si le dossier n'existe plus (supprimé ou déjà absent).
     */
    public function supprimerDossierUploadDit(string $numeroDit): bool
    {
        if ($numeroDit === '') {
            return true;
        }

        // Sécurité : éviter les traversées de chemin (../)
        if (!preg_match('/^[A-Za-z0-9_-]+$/', $numeroDit)) {
            error_log(sprintf(
                '[supprimerDossierUploadDit] numeroDit invalide : "%s"',
                $numeroDit
            ));
            return false;
        }

        $dossier = $this->getCheminDossierUploadDit($numeroDit);
        if ($dossier === null) {
            return true;   // config absente → rien à faire
        }

        return $this->supprimerDossierRecursif($dossier);
    }

    /**
     * Supprime un dossier et tout son contenu (récursif).
     * Retourne true si le dossier n'existe plus.
     */
    private function supprimerDossierRecursif(string $dossier): bool
    {
        clearstatcache(true, $dossier);

        if (!is_dir($dossier)) {
            return true;   // déjà absent → OK
        }

        $items = @scandir($dossier);
        if ($items === false) {
            error_log(sprintf(
                '[supprimerDossierRecursif] Impossible de lister "%s"',
                $dossier
            ));
            return false;
        }

        $tousSupprimes = true;

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $chemin = $dossier . DIRECTORY_SEPARATOR . $item;

            if (is_dir($chemin)) {
                if (!$this->supprimerDossierRecursif($chemin)) {
                    $tousSupprimes = false;
                }
            } else {
                if (!@unlink($chemin)) {
                    clearstatcache(true, $chemin);
                    if (is_file($chemin)) {
                        $err = error_get_last();
                        error_log(sprintf(
                            '[supprimerDossierRecursif] Échec suppression fichier "%s" : %s',
                            $chemin,
                            $err['message'] ?? 'raison inconnue'
                        ));
                        $tousSupprimes = false;
                    }
                }
            }
        }

        if (!@rmdir($dossier)) {
            clearstatcache(true, $dossier);
            if (is_dir($dossier)) {
                $err = error_get_last();
                error_log(sprintf(
                    '[supprimerDossierRecursif] Échec suppression dossier "%s" : %s',
                    $dossier,
                    $err['message'] ?? 'raison inconnue'
                ));
                return false;
            }
        }

        return $tousSupprimes;
    }
}
