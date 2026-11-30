<?php

namespace App\Dto\Magasin\Devis\Soumission;

class SoumissionDto
{
    // Soumission Devis
    public string $numeroDevis;
    public bool $validationPm = false;
    public array $tacheValidateur = ['AUTOVALIDATION'];
    /** Résultat du contrôle par le guide de vérification ('OUI' / 'NON'), calculé à la soumission */
    public string $autovalidation = 'NON';
    /** Détail du contrôle (lignes non conformes et motifs), affiché sur la page de garde */
    public array $autovalidationDetail = [];
    public ?string $observation = null;
    public ?string $typeSoumission = null;
    public $constructeur;
    public ?string $codeSociete = null;
    public $pieceJoint01;
    public $pieceJoint2;
    public ?string $pieceJointExcel = null;
    public $remoteUrlCourt = null;

    public string $suffix = 'N';
    public int $numeroVersion = 0;
    public ?string $userName = null;
    public ?string $userMail = null;
    public $dateCreation;
}
