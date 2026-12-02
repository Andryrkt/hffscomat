<?php

namespace App\Constants\admin;

/**
 * Listes de codes constructeurs IPS gérées depuis l'administration (page "Constructeurs").
 *
 * Pour ajouter une nouvelle liste : ajouter une entrée dans LISTES (clé = identifiant stocké dans le JSON),
 * puis l'exposer dans config/listeConstructeur.php via GlobalVariablesService.
 */
final class ConstructeurConstant
{
    public const PIECES_DEVIS = 'PIECES_DEVIS';

    /** Format autorisé d'un code constructeur IPS (lettres/chiffres, en majuscules) */
    public const FORMAT_CODE = '/^[A-Z0-9]{1,10}$/';

    /**
     * clé => [libellé, description, valeurs par défaut (si la liste n'existe pas encore dans le fichier)]
     */
    public const LISTES = [
        self::PIECES_DEVIS => [
            'libelle'     => 'PIECES DEVIS',
            'description' => 'Constructeurs des pièces prises en compte dans les devis',
            'defaut'      => ['CAT', 'MFN', 'IVE', 'SKF', 'KUB', 'PEK'],
        ],
    ];
}
