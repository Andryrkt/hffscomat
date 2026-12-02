<?php

namespace App\Service\magasin\devis\Validation;

use App\Entity\admin\GuideVerification;
use App\Service\Admin\GuideVerificationService;

/**
 * Autovalidation de la vérification de prix d'un devis négoce, d'après le guide de vérification
 * (Admin > Guide de vérification). Pour chaque ligne du devis :
 *
 *   ligne exceptionnelle (excep = 1) ?              oui → NON « Ligne exceptionnelle »
 *   constructeur dans la liste PIECES_DEVIS ?
 *     non → en stock ?  non → NON « Prix catalogue à mettre à jour »
 *   ligne du guide pour constructeur + famille ?   non → NON « Ref absente de la grille »
 *   mb_p ≥ seuil minimum ?                          non → NON « Marge sous le seuil »
 *   mb_p ≥ marge cible ?                            oui → OUI
 *   remise (nlig_rem1) ≤ remise autorisée ?         non → NON « Remise trop élevée »
 *                                                   oui → OUI
 *
 * Le devis est autovalidé (OUI) seulement si toutes ses lignes sont OUI.
 */
class AutovalidationVerificationPrixService
{
    public const OUI = 'OUI';
    public const NON = 'NON';

    public const MOTIF_EXCEPTIONNEL   = 'Ligne exceptionnelle';
    public const MOTIF_PRIX_CATALOGUE ='Prix catalogue à mettre à jour';
    public const MOTIF_REF_ABSENTE    = 'Ref absente de la grille';
    public const MOTIF_SOUS_SEUIL     = 'Marge sous le seuil';
    public const MOTIF_REMISE         = 'Remise trop élevée';
    public const MOTIF_OK             = 'Contrôle grille OK';
    public const MOTIF_AUCUNE_LIGNE   = 'Aucune ligne de devis à contrôler';

    /** @var GuideVerification[] */
    private array $grille;
    /** @var string[] */
    private array $constructeursListe;

    /**
     * @param GuideVerification[] $grille             lignes du guide de vérification
     * @param string[]            $constructeursListe liste PIECES_DEVIS (CAT, MFN, IVE, SKF, KUB, PEK…)
     */
    public function __construct(array $grille, array $constructeursListe)
    {
        $this->grille = $grille;
        $this->constructeursListe = $constructeursListe;
    }

    /**
     * @param array $lignesDevis lignes de SoumissionModel::getLignesAutovalidation()
     * @return array{resultat: string, lignes: array}
     */
    public function evaluer(array $lignesDevis): array
    {
        if (empty($lignesDevis)) {
            return ['resultat' => self::NON, 'motif' => self::MOTIF_AUCUNE_LIGNE, 'lignes' => []];
        }

        $lignes = array_map([$this, 'evaluerLigne'], $lignesDevis);
        $refusees = array_filter($lignes, fn(array $l) => $l['autovalidation'] === self::NON);

        return [
            'resultat' => empty($refusees) ? self::OUI : self::NON,
            'motif'    => empty($refusees) ? self::MOTIF_OK : count($refusees) . ' ligne(s) non conforme(s)',
            'lignes'   => $lignes,
        ];
    }

    public function evaluerLigne(array $ligne): array
    {
        $constructeur = strtoupper(trim((string) ($ligne['constructeur'] ?? '')));
        $codeFamille  = isset($ligne['code_famille']) ? strtoupper(trim((string) $ligne['code_famille'])) : null;
        $mbP          = (float) ($ligne['mb_p'] ?? 0);
        $remise       = (float) ($ligne['remise'] ?? 0);
        $stockDispo   = (float) ($ligne['stock_dispo'] ?? 0);

        $resultat = [
            'constructeur'   => $constructeur,
            'reference'      => trim((string) ($ligne['reference'] ?? '')),
            'code_famille'   => $codeFamille,
            'libelle_famille' => trim((string) ($ligne['libelle_famille'] ?? '')),
            'mb_p'           => $mbP,
            'remise'         => $remise,
            'ligne_guide'    => null,
            'autovalidation' => self::NON,
            'motif'          => '',
        ];

        // Ligne exceptionnelle : jamais autovalidée
        if ((int) ($ligne['exceptionnel'] ?? 0) === 1) {
            return ['motif' => self::MOTIF_EXCEPTIONNEL] + $resultat;
        }

        // Constructeur hors liste (ex. ENG) : seulement si l'article est en stock
        if (!in_array($constructeur, $this->constructeursListe, true) && $stockDispo <= 0) {
            return ['motif' => self::MOTIF_PRIX_CATALOGUE] + $resultat;
        }

        $guide = GuideVerificationService::trouverLigneApplicable($this->grille, $constructeur, $codeFamille);
        if ($guide === null) {
            return ['motif' => self::MOTIF_REF_ABSENTE] + $resultat;
        }
        $resultat['ligne_guide'] = $guide->getFamille();

        if ($mbP < $guide->getSeuilMinimum()) {
            return ['motif' => self::MOTIF_SOUS_SEUIL] + $resultat;
        }

        if ($mbP < $guide->getMargeCible() && $remise > ($guide->getRemise() ?? 0.0)) {
            return ['motif' => self::MOTIF_REMISE] + $resultat;
        }

        return ['autovalidation' => self::OUI, 'motif' => self::MOTIF_OK] + $resultat;
    }
}
