<?php

namespace App\Controller\Atelier\Dit\Soummission\Devis;

use App\Constants\admin\ConstructeurConstant;
use App\Controller\Controller;
use App\Dto\Atelier\Dit\soumission\Devis\DitDevisSoumisAValidationDto;
use App\Service\Admin\ConstructeurListeService;
use App\Service\Admin\GuideVerificationService;
use App\Service\magasin\devis\Validation\AutovalidationVerificationPrixService;
use App\Factory\Atelier\Dit\soumission\Devis\DitDevisSoumisAValidationFactory;
use App\Form\Atelier\Dit\soumission\Devis\DitDevisSoumisAValidationType;
use App\Mapper\Atelier\Dit\Soumission\Devis\DitDevisSoumisAValidationMapper;
use App\Model\Atelier\Dit\Soumission\Devis\DitDevisSoumisAValidationModel;
use App\Service\atelier\dit\soumission\Devis\DevisValidationService;
use App\Service\atelier\dit\soumission\Devis\TraitementDeFicherService;
use App\Service\historiqueOperation\Atelier\Dit\Devis\HistoriqueOperationDEVService;
use App\Service\historiqueOperation\EtapeOperationException;
use App\Service\historiqueOperation\suivi\SuiviOperationService;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/atelier/demande-intervention")
 */
class DitDevisSoumisAVAlidataionController extends Controller
{
    /**
     * @Route("/insertion-devis/{numDit}/{type}", name="dit_insertion_devis")
     */
    public function insertionDevis(string $numDit, string $type, Request $request)
    {

        // initialisation DTO
        $ditDevisSoumisAValidationFactory = new DitDevisSoumisAValidationFactory($this->getSecurityService());
        $dto = $ditDevisSoumisAValidationFactory->initialisation($numDit, $type);

        // Validation des données
        $devisValidationService = new DevisValidationService();
        if ($devisValidationService->validateAvantAffichageForm($dto)) {
            if ($request->query->get('continueDevis') == 1) {
                $this->getSessionService()->set('devis_version_valide', 'KO');
            }
        }

        // Creation du formulaire
        $form = $this->getFormFactory()->createBuilder(DitDevisSoumisAValidationType::class, $dto)->getForm();

        // traitement du formulaire
        $this->traitementFormulaire($form, $request, $numDit);

        return $this->render('atelier/dit/soumission/devis/soumissionDevis.html.twig', [
            'form' => $form->createView(),
            'numDevis' => $dto->numeroDevis,
            'numDit' => $numDit,
            'type' => $type
        ]);
    }


    private function traitementFormulaire(FormInterface $form, Request $request, string $numDit)
    {
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $dto = $form->getData();

            $file = $form->get('pieceJoint01')->getData();
            $fileName = $file->getClientOriginalName();
            $numDevisFile = explode("_", $fileName)[1] ?? null;

            $historiqueOperationDEVService = new HistoriqueOperationDEVService($this->getEntityManager());
            if($numDevisFile === null) {
                $message = 'Le nom du fichier n\'est pas correct, veuillez vérifier le nom du fichier';
                $historiqueOperationDEVService->sendNotificationCreation($message, $fileName, 'dit_liste', false);
                return;
            }

            // 
            $ditDevisSoumisAValidationFactory = new DitDevisSoumisAValidationFactory($this->getSecurityService());
            $dto = $ditDevisSoumisAValidationFactory->apresSoumission($dto, $numDit, $numDevisFile);

            // Validation des données
            $devisValidationService = new DevisValidationService();
            if ($devisValidationService->validateApresSoumission($form, $dto)) return;

            $ditDevisSoumisAValidationModel = new DitDevisSoumisAValidationModel();

            // suivi de chaque étape (durée, succès / échec) enregistré avec l'historique de l'opération
            $suivi = SuiviOperationService::demarrer(SuiviOperationService::TYPE_DEVIS_ATELIER, (string) $dto->numeroDevis);

            try {
                // vérification de prix : contrôle des lignes par le guide de vérification ('NON' en cas d'erreur, sans bloquer la soumission)
                if ($dto->type === 'VP') {
                    $suivi->etape('Autovalidation (guide de vérification)', function () use ($ditDevisSoumisAValidationModel, $dto, $suivi) {
                        try {
                            $this->calculerAutovalidation($ditDevisSoumisAValidationModel, $dto);
                        } catch (\Throwable $e) {
                            $dto->autovalidation = AutovalidationVerificationPrixService::NON;
                            $dto->autovalidationDetail = ['motif' => 'Contrôle impossible : ' . $e->getMessage(), 'lignes' => []];
                            $suivi->signalerProbleme('Autovalidation non calculée (NON par défaut) : ' . $e->getMessage());
                        }
                    });
                }

                // enregistrement dans la base de donnée
                $suivi->etape('Enregistrement base de données', function () use ($ditDevisSoumisAValidationModel, $dto) {
                    $datas = DitDevisSoumisAValidationMapper::enregistreDevis($dto);
                    $ditDevisSoumisAValidationModel->enregistrerDevis($datas);
                });
                // edit du table demande_itervention en modifiant les colonnes, numero_devis_rattache et statut_devis
                $suivi->etape('Mise à jour de la DIT', function () use ($ditDevisSoumisAValidationModel, $dto) {
                    $donnees = DitDevisSoumisAValidationMapper::updateDit($dto);
                    $ditDevisSoumisAValidationModel->updateNumeroEtStatuDevis($dto->numeroDit, $dto->codeSociete, $donnees);
                });

                // traitement de fichier et copie dans DOCUWARE
                $traitementDuFichier = new TraitementDeFicherService($this->getSecurityService());
                $traitementDuFichier->traitementDeFicher($form, $dto);
            } catch (EtapeOperationException $e) {
                // historisation de l'échec
                $message = "Echec de la soumission du devis " . $dto->numeroDevis . " à l'étape « " . $e->getEtape() . " ». Veuillez contacter l'administrateur.";
                $historiqueOperationDEVService->sendNotificationCreation($message, $dto->numeroDevis, 'dit_liste', false);
            }

            // historisation
            $message = 'Le devis a été soumis avec succès';
            $historiqueOperationDEVService->sendNotificationCreation($message, $dto->numeroDevis, 'dit_liste', true);
        }
    }

    /**
     * Autovalidation de la vérification de prix du devis atelier d'après le guide de vérification
     * (Admin > Guide de vérification) et la liste des constructeurs PIECES_DEVIS (Admin > Constructeurs).
     * Un devis contenant une ligne exceptionnelle (slor_excep = 1) n'est jamais autovalidé.
     */
    private function calculerAutovalidation(DitDevisSoumisAValidationModel $model, DitDevisSoumisAValidationDto $dto): void
    {
        $service = new AutovalidationVerificationPrixService(
            (new GuideVerificationService($this->getEntityManager()))->getLignes(),
            (new ConstructeurListeService())->getListe(ConstructeurConstant::PIECES_DEVIS)
        );

        $evaluation = $service->evaluer($model->getLignesAutovalidation($dto->numeroDevis, $dto->codeSociete));

        // ligne exceptionnelle hors pièces (main d'œuvre, divers…) : non couverte par le contrôle ligne à ligne
        if ($evaluation['resultat'] === AutovalidationVerificationPrixService::OUI && $model->aLigneExceptionnelle($dto->numeroDevis, $dto->codeSociete)) {
            $evaluation['resultat'] = AutovalidationVerificationPrixService::NON;
            $evaluation['motif'] = 'Devis avec ligne(s) exceptionnelle(s)';
        }

        $dto->autovalidation = $evaluation['resultat'];
        $dto->autovalidationDetail = $evaluation;
    }
}
