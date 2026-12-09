<?php

namespace App\Mapper\Atelier\Dit;

use App\Dto\Atelier\Dit\DitDto;


class DitListeMapper
{
    public function map(array $data): array
    {
        return array_map(function ($item) {
            $dto = new DitDto();
            $dto->id = $item['id'];
            $dto->id_statut_demande = $item['id_statut_demande'];
            $dto->statutDemande = $item['statut'];
            $dto->numeroDemandeIntervention = $item['numero_dit'];
            $dto->reparationRealise = $item['realise_par'];
            $dto->typeDocument = $item['type_document'];
            $dto->worNiveauUrgence = $item['niveau_urgence'];
            $dto->categorieDemande = $item['categorie'];
            $dto->numSerie = $item['numero_serie'];
            $dto->numParc = $item['numero_parc'];
            $dto->dateDemande = $item['date_demande'];
            $dto->internetExterne = $item['int_ext'];
            $dto->numeroClient = $item['numero_client'] ?? "";
            $dto->nomClient = $item['nom_client'] ?? "";
            $dto->agenceServiceEmetteur = $item['emetteur'];
            $dto->agenceServiceDebiteur = $item['debiteur'];
            $dto->objetDemande = $item['objet'];
            $dto->sectionAffectee = $item['section_affectee'];
            $dto->numeroDevisRattache = $item['numero_devis'];
            $dto->statutDevis = $item['statut_devis'];
            $dto->numeroOr = $item['numero_or'];
            $dto->statutOr = $item['statut_or'];
            $dto->montantOr = $item['montantitv'];
            $dto->dateSoumissionOr = $item['datesoumission'];
            $dto->etatFacturation = $item['statut_facture'];
            $dto->ri = $item['ri'];
            $dto->utilisateurDemandeur = $item['utilisateur'];
            $dto->nbrPj = $item['nbrpj'];
            $dto->estAnnulable = $item['est_annulable'] == 1 ? true : false;
            $dto->estOrASoumi = $item['est_a_soumis'] == 1 ? true : false;

            $dto->quantiteDemanderOr = $item['quantitedemanderor'] ?? 0;
            $dto->quantiteReserverOr = $item['quantitereserveror'] ?? 0;
            $dto->quantiteLivreeOr = $item['quantitelivreeor'] ?? 0;
            $dto->quantiteReliquatOr = $item['quantitereliquator'] ?? 0;
            $dto->qteLivOr = $item['qtelivor'] ?? 0;

            $dto->etatLivraison = $dto->getEtatLivraison();

            $dto->codeSociete = $item['code_societe'];

            $numOr = $item['numero_devis'] ?? '';
            if (!empty($numOr)) {
                $cheminFichier = ($_ENV['BASE_PATH_FICHIER'] ?? '') . '/dit/dev/fichiers/marge_ref_' . $numOr . '.xlsx';
                if (file_exists($cheminFichier)) {
                    $dto->lienMargeRef = ($_ENV['BASE_PATH_FICHIER_COURT'] ?? '') . '/dit/dev/fichiers/marge_ref_' . $numOr . '.xlsx';
                }
            }

            return $dto;
        }, $data);
    }
}
