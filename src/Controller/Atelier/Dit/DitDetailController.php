<?php

namespace App\Controller\Atelier\Dit;

use App\Controller\Controller;
use App\Entity\admin\Agence;
use App\Entity\admin\Service;
use App\Form\dit\DitDetailType;
use App\Mapper\Atelier\Dit\DitMapper;
use App\Model\admin\StatutDemande\StatutDemandeModel;
use App\Model\Atelier\Dit\CategorieAteAppModel;
use App\Model\Atelier\Dit\DitModel;
use App\Model\Atelier\Dit\WorNiveauUrgenceModel;
use App\Model\Atelier\Dit\WorTypeDocumentModel;
use App\Service\historiqueOperation\Atelier\Dit\HistoriqueOperationDITService;
use App\Service\historiqueOperation\EtapeOperationException;
use App\Service\historiqueOperation\suivi\SuiviOperationService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/atelier/demande-intervention")
 */
class DitDetailController extends Controller
{
    private const NUM_CLIENT_INTERNE = '1';
    private const NOM_CLIENT_INTERNE = 'SCOMAT LTEE';

    /**
     * @Route("/detail/{numDit<\w+>}", name="dit_detail")
     */
    public function detailDit(string $numDit, Request $request)
    {
        $autoriser = $this->estAdmin();


        $codeSociete = $this->getSecurityService()->getCodeSocieteUser();

        $ditModel = new DitModel();
        $ditInformations = $ditModel->recupInformationsDit($numDit, $codeSociete);
        $ditDto = DitMapper::transformToDto($ditInformations, $this->getEntityManager());

        $worNiveauUrgenceModel = new WorNiveauUrgenceModel();
        $descriptionNiveauUrgence = $worNiveauUrgenceModel->getDescriptionById($ditInformations["id_niveau_urgence"]);
        $ditDto->worNiveauUrgence = $descriptionNiveauUrgence;


        $worTypeDocumentModel = new WorTypeDocumentModel();
        $descriptionTypeDocument = $worTypeDocumentModel->getDescriptionById($ditInformations["type_document"]);
        $ditDto->typeDocument = $descriptionTypeDocument;

        $statutDemandeModel = new StatutDemandeModel();
        $descriptionStatutDemande = $statutDemandeModel->getDescriptionById($ditInformations["id_statut_demande"]);
        $ditDto->statutDemande = $descriptionStatutDemande;

        $categorieAteAppModel = new CategorieAteAppModel();
        $libelleCategorie = $categorieAteAppModel->getDescriptionById($ditInformations["categorie_demande"]);

        $ditDto->categorieDemande = $libelleCategorie;


        $data = $ditModel->findAll($ditDto->idMateriel, $ditDto->numParc, $ditDto->numSerie);
        $dataMapped = DitMapper::toArrayDitDetail($ditDto, $data);


        $commandes = $ditModel->RecupereCommandeOr($ditDto->numeroOr, $codeSociete);


        // agences et leurs services pour le choix du débiteur (client interne) dans la popup info client
        $agencesDebiteur = array_map(fn(Agence $agence) => [
            'id'       => $agence->getId(),
            'libelle'  => $agence->getCodeAgence() . ' ' . $agence->getLibelleAgence(),
            'services' => array_map(fn(Service $service) => [
                'id'      => $service->getId(),
                'libelle' => $service->getCodeService() . ' ' . $service->getLibelleService(),
            ], array_values($agence->getServices()->toArray())),
        ], $this->getEntityManager()->getRepository(Agence::class)->findBy([], ['codeAgence' => 'ASC']));

        return  $this->render('atelier/dit/validation.html.twig', [
            'dit' => $dataMapped,
            'autoriser' => $autoriser,
            'commandes' => $commandes,
            'agencesDebiteur' => $agencesDebiteur,
            'agenceDebiteurId' => $ditInformations['agence_debiteur_id'] ?? null,
            'serviceDebiteurId' => $ditInformations['service_debiteur_id'] ?? null,
        ]);
    }

    /**
     * @Route("/detail/{numDit<\w+>}/info-client", name="dit_update_info_client", methods={"POST"})
     */
    public function updateInfoClient(string $numDit, Request $request)
    {
        $codeSociete = $this->getSecurityService()->getCodeSocieteUser();
        $historique  = new HistoriqueOperationDITService($this->getEntityManager());
        $ditModel    = new DitModel();
        $ditInformations = $ditModel->recupInformationsDit($numDit, $codeSociete);
        if (empty($ditInformations)) {
            $historique->sendNotificationModificationDetail("DIT introuvable.", $numDit, false);
        }

        $champ = fn(string $nom) => trim((string) $request->request->get($nom, ''));
        $numClient  = $champ('numeroClient');
        $mailClient = $champ('mailClient');
        $numTel     = str_replace(' ', '', $champ('numeroTel')); // espaces d'affichage (034 20 685 10) non stockés
        $erreur     = null;
        $estInterne = $numClient === self::NUM_CLIENT_INTERNE;

        // le client doit exister dans IPS (sauf le client interne)
        $nomClient = $estInterne ? self::NOM_CLIENT_INTERNE
            : (ctype_digit($numClient) ? $ditModel->getNomClientSociete($numClient, $codeSociete) : null);

        $agence = $service = null;
        if ($nomClient === null) {
            $erreur = "Le client « $numClient » n'existe pas.";
        } elseif ($mailClient !== '' && !filter_var($mailClient, FILTER_VALIDATE_EMAIL)) {
            $erreur = "L'e-mail du client « $mailClient » n'est pas valide.";
        } elseif ($numTel !== '' && !preg_match('/^\d{1,16}$/', $numTel)) {
            $erreur = "Le n° de téléphone ne doit contenir que des chiffres (16 max).";
        } elseif ($estInterne) {
            // client interne : agence et service débiteur obligatoires
            $agence  = $this->getEntityManager()->getRepository(Agence::class)->find((int) $request->request->get('agenceDebiteur'));
            $service = $this->getEntityManager()->getRepository(Service::class)->find((int) $request->request->get('serviceDebiteur'));
            if ($agence === null || $service === null || !$agence->getServices()->contains($service)) {
                $erreur = "L'agence et le service débiteur sont obligatoires pour le client " . self::NUM_CLIENT_INTERNE . ".";
            }
        }

        if ($erreur !== null) {
            $historique->sendNotificationModificationDetail("Modification de l'info client impossible : $erreur", $numDit, false);
        }

        $suivi = SuiviOperationService::demarrer(SuiviOperationService::TYPE_DIT_MODIF_CLIENT, $numDit);
        try {
            $suivi->etape("Mise à jour de l'info client", function () use ($ditModel, $numDit, $codeSociete, $numClient, $nomClient, $numTel, $mailClient, $estInterne, $agence, $service, $request) {
                SuiviOperationService::noter("Client : $numClient - $nomClient");
                // un client autre que le client interne vide toujours l'agence/service débiteur
                $ditModel->updateInfoClient($numDit, $codeSociete, [
                    'numero_client'            => $numClient,
                    'nom_client'               => $nomClient,
                    'libelle_client'           => $nomClient,
                    'numero_telephone'         => $numTel === '' ? null : $numTel,
                    'mail_client'              => $mailClient === '' ? null : $mailClient,
                    'client_sous_contrat'      => $request->request->get('clientSousContrat') === 'OUI' ? 'OUI' : 'NON',
                    'internet_externe'         => $estInterne ? 'INTERNE' : 'EXTERNE',
                    'agence_debiteur_id'       => $agence ? $agence->getId() : null,
                    'service_debiteur_id'      => $service ? $service->getId() : null,
                    'agence_service_debiteur'  => $agence ? $agence->getCodeAgence() . '-' . $service->getCodeService() : null,
                    'utilisateur_modif_client' => $this->getSecurityService()->getDataService()->getUserName(),
                    'date_modif_client'        => new \DateTime(),
                ]);
            });
        } catch (EtapeOperationException $e) {
            $historique->sendNotificationModificationDetail("Echec de la modification de l'info client de la DIT $numDit. Veuillez contacter l'administrateur.", $numDit, false);
        }

        $historique->sendNotificationModificationDetail("L'info client de la DIT $numDit a été modifiée avec succès.", $numDit, true);
    }
}
