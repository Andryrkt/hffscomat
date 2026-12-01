<?php

namespace App\Model\magasin\devis\Soumission;

use App\Dto\Magasin\Devis\Soumission\SoumissionDto;
use App\Mapper\Magasin\Devis\Soumission\SoumissionMapper;
use App\Model\Informix\InsertQueryBuilder;
use App\Model\Model;
use App\Service\GlobalVariablesService;

class SoumissionModel extends Model
{
    /**
     * Compter le nombre de constructeur CAT
     * si 100% TOUT CAT sion TOUT N'EST PAS CAT
     *
     * @param string $numeroDevis
     */
    public function getConstructeur(string $numeroDevis)
    {
        $cstMagasin = GlobalVariablesService::get('pieces_magasin');
        $statement = " SELECT 
                CASE 
                    WHEN COUNT(*) = 0 THEN 'AUCUNE CONSTRUCTEUR'
                    WHEN COUNT(CASE WHEN nlig_constp = 'CAT' THEN 1 END) = COUNT(*) THEN 'TOUT CAT'
                    ELSE 'TOUS NEST PAS CAT'
                END as resultat
            FROM {$this->dbIps}.neg_lig 
            WHERE nlig_numcde = '$numeroDevis' 
            --AND nlig_constp NOT LIKE 'Nmc%'
            --AND nlig_constp IN ($cstMagasin)
            and nlig_codg = 'ST'
    ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return array_column($data, 'resultat')[0];
    }

    /**
     * Récupère le situation de pièce
     * 
     * cette méthode utilise la table neg_lig pour récupérer le constructeur de la pièce magasin
     * 
     * @param string $numeroDevis Le numéro de devis à vérifier
     * @return string Le constructeur de la pièce magasin
     */
    public function constructeurPieceMagasin(string $numeroDevis, string $codeSociete)
    {
        $constructeurMagasinSansCat = GlobalVariablesService::get('pieceMagasinSansCat');
        $constructeurPneumatique = GlobalVariablesService::get('pneumatique');
        $statement = "SELECT 
                    CASE
                    -- si CAT et autre constructeur magasin
                        WHEN COUNT(CASE WHEN nlig_constp = 'CAT' THEN 1 END) > 0
                        AND COUNT(CASE WHEN nlig_constp  IN ($constructeurMagasinSansCat) THEN 1 END) > 0
                        THEN TRIM('CP')
                    -- si  CAT
                        WHEN COUNT(CASE WHEN nlig_constp  = 'CAT' THEN 1 END) > 0
                        AND COUNT(CASE WHEN nlig_constp  IN ($constructeurMagasinSansCat) THEN 1 END) = 0
                        THEN TRIM('C')
                    -- si ni CAT ni autre constructeur magasin
                        WHEN COUNT(CASE WHEN nlig_constp  = 'CAT' THEN 1 END) = 0
                        AND COUNT(CASE WHEN nlig_constp  IN ($constructeurMagasinSansCat) THEN 1 END) = 0
                        THEN TRIM('N')
                    -- si autre constructeur magasin
                        WHEN COUNT(CASE WHEN nlig_constp  = 'CAT' THEN 1 END) = 0
                        AND COUNT(CASE WHEN nlig_constp IN ($constructeurMagasinSansCat) THEN 1 END) > 0
                        THEN TRIM('P')
                    -- si constructeur pneumatique
                        WHEN COUNT(CASE WHEN nlig_constp IN($constructeurPneumatique) THEN 1 END) > 0
                        THEN TRIM('O')
                    -- si CAT , autre constructeur magasin et constructeur pneumatique
                        WHEN COUNT(CASE WHEN nlig_constp = 'CAT' THEN 1 END) > 0
                        AND COUNT(CASE WHEN nlig_constp  IN ($constructeurMagasinSansCat) THEN 1 END) > 0
                        AND COUNT(CASE WHEN nlig_constp IN($constructeurPneumatique) THEN 1 END) > 0
                        THEN TRIM('CPO')
                    -- si CAT et constructeur pneumatique
                        WHEN COUNT(CASE WHEN nlig_constp  = 'CAT' THEN 1 END) > 0
                        AND COUNT(CASE WHEN nlig_constp  IN ($constructeurMagasinSansCat) THEN 1 END) = 0
                        AND COUNT(CASE WHEN nlig_constp IN($constructeurPneumatique) THEN 1 END) > 0
                        THEN TRIM('HF')
                    -- si autre constructeur magasin et constructeur pneumatique
                        WHEN COUNT(CASE WHEN nlig_constp  = 'CAT' THEN 1 END) = 0
                        AND COUNT(CASE WHEN nlig_constp IN ($constructeurMagasinSansCat) THEN 1 END) > 0
                        AND COUNT(CASE WHEN nlig_constp IN($constructeurPneumatique) THEN 1 END) > 0
                        THEN TRIM('PO')
                    -- si ni CAT ni autre constructeur magasin ni constructeur pneumatique
                        WHEN COUNT(CASE WHEN nlig_constp  = 'CAT' THEN 1 END) = 0
                        AND COUNT(CASE WHEN nlig_constp  IN ($constructeurMagasinSansCat) THEN 1 END) = 0
                        AND COUNT(CASE WHEN nlig_constp IN($constructeurPneumatique) THEN 1 END) = 0
                        THEN TRIM('NO')
                    -- sinon
                        ELSE 'N'
                    END AS retour

                    from {$this->dbIps}.neg_lig 
                    where nlig_soc='$codeSociete' 
                    and nlig_natop='DEV'
                    and nlig_constp <> 'Nmc' 
                    and nlig_numcde = '$numeroDevis'
            ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return array_column($this->convertirEnUtf8($data), 'retour')[0];
    }

    public function getNumeroVersion(string $numeroDevis)
    {
        $statement = "SELECT FIRST 1 MAX(numero_version) as version FROM {$this->dbIrium}.devis_soumis_a_validation_neg dneg WHERE dneg.numero_devis = '$numeroDevis'";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return array_column($this->convertirEnUtf8($data), 'version')[0];
    }

    /**
     * Récupère les informations du devis IPS
     * 
     * cette méthode utilise la table neg_lig et neg_ent pour récupérer les informations du devis IPS
     * 
     * @param string $numeroDevis Le numéro de devis
     * @param string $codeSociete Le code société de l'utilisateur
     * @return array Les informations du devis IPS
     */
    public function getInfoDevis(string $numeroDevis, string $codeSociete)
    {
        $this->connect->connect();

        try {
            $statement = "SELECT 
                        nent_devise as devise
                        ,nent_cdeht as montant_devis
                        ,SUM(nlig_nolign) as somme_numero_lignes 
                    from {$this->dbIps}.neg_lig 
                    left JOIN {$this->dbIps}.neg_ent on nent_numcde = nlig_numcde 
                    where nlig_soc='$codeSociete' 
                    and nlig_natop='DEV' 
                    and nlig_constp <> 'Nmc'
                    and nlig_numcde = '$numeroDevis'
                    group by nent_devise, nent_cdeht
            ";

            $result = $this->connect->executeQuery($statement);
            $rows = $this->connect->fetchScalarResults($result);

            return $rows;
        } finally {
            $this->connect->close();
        }
    }

    /**
     * Methode pour récupération des informations du devis 
     * déjà enregistrer dans devis_soumis_a_validation_neg
     *
     * @param string $numeroDevis
     * @param string $codeSociete
     * @return array
     */
    public function getInfoDevisForValidate(string $numeroDevis, string $codeSociete): array
    {
        $this->connect->connect();

        try {
            $statement = "SELECT 
                        dneg.numero_devis as numero_devis
                        ,dneg.statut_dw as statut
                        ,dneg.montant_devis as montant_devis
                        ,dneg.somme_numero_lignes as somme_numero_lignes

                    from {$this->dbIrium}.devis_soumis_a_validation_neg dneg
                    where dneg.code_societe = '$codeSociete'
                    and dneg.numero_devis = '$numeroDevis'
                    order by dneg.numero_version desc
                    limit 1
            ";

            $result = $this->connect->executeQuery($statement);
            $rows = $this->connect->fetchScalarResults($result);

            return $rows;
        } finally {
            $this->connect->close();
        }
    }
    /**
     * Methode pour enregistrer les données du formulaire Verification prix
     *  dans la base de donnée
     *
     * @param SoumissionDto $dto
     * @param string $nomFichier
     * @param string $nomFichierExcel
     * @return void
     */
    public function enregistrerSoumission(SoumissionDto $dto, string $nomFichier, string $nomFichierExcel): void
    {
        // Convertir le DTO en tableau associatif pour l'insertion
        $donnees = SoumissionMapper::toArrayVerificationPrix($dto, $nomFichier, $nomFichierExcel);

        // Construire la requête d'insertion et l'exécuter
        $builder = new InsertQueryBuilder("{$this->dbIrium}.devis_soumis_a_validation_neg");
        $builder->setData($donnees);
        $result = $builder->build();

        // Exécuter la requête d'insertion
        // S'assurer que la connexion est ouverte
        $this->connect->connect();
        try {
            $this->connect->executeQuery($result['sql'], $result['params']);
        } finally {
            // ne fermez ici que si vous êtes sûr que c'est la dernière opération
            $this->connect->close();
        }
    }
    /**
     * Methode pour enregistrer les données du formulaire Validation de devis
     *  dans la base de donnée
     *
     * @param SoumissionDto $dto
     * @param string $nomFichier
     * @param string $nomFichierExcel
     * @return void
     */
    public function enregistrerSoumissionValidationDevis(SoumissionDto $dto, string $nomFichier): void
    {
        // Convertir le DTO en tableau associatif pour l'insertion
        $donnees = SoumissionMapper::toArrayValidationDevis($dto, $nomFichier);

        // Construire la requête d'insertion et l'exécuter
        $builder = new InsertQueryBuilder("{$this->dbIrium}.devis_soumis_a_validation_neg");
        $builder->setData($donnees);
        $result = $builder->build();

        // Exécuter la requête d'insertion
        // S'assurer que la connexion est ouverte
        $this->connect->connect();
        try {
            $this->connect->executeQuery($result['sql'], $result['params']);
        } finally {
            // ne fermez ici que si vous êtes sûr que c'est la dernière opération
            $this->connect->close();
        }
    }

    public function tableauDeMarge(string $codeSociete, string $numeroCde)
    {
        $statement = "SELECT
                numero_cde                                              As numero_cde,
                TRIM(categorie_constp)                                  As constructeur,
                TRIM(disponibilite)                                     As disponibilite,
                SUM(stock_dispo)                                        AS nb_ref,
                SUM(nlig_pmp)                                           AS somme_pmp,
                SUM(nlig_pxvteht)                                       AS somme_pxvteht,
                SUM(nlig_pxvteht - nlig_pxnreel)                        AS somme_remise,
                SUM(nlig_pxnreel)                                       AS somme_pxvte_remise,
                SUM(nlig_pxnreel - nlig_pmp)                            AS somme_marge_brute,
                ROUND(CASE
                    WHEN SUM(nlig_pxnreel) = 0 THEN NULL
                    ELSE SUM(nlig_pxnreel - nlig_pmp)
                        / SUM(nlig_pxnreel) * 100
                END)                                                      AS pct_marge_brute,
                ROUND(MAX(CASE
                    WHEN nlig_pxnreel <> 0
                    THEN (nlig_pxnreel - nlig_pmp) / (nlig_pxnreel) * 100
                END))                                                     AS pct_mb_max,
                ROUND(MIN(CASE
                    WHEN nlig_pxnreel <> 0
                    THEN (nlig_pxnreel - nlig_pmp) / (nlig_pxnreel) * 100
                END))                                                      AS pct_mb_min
            FROM (
                SELECT
                    l.nlig_numcde AS numero_cde,
                    CASE
                        WHEN l.nlig_constp = 'MFN' THEN 'MFN'
                        WHEN l.nlig_constp = 'CAT' THEN 'CAT'
                        ELSE 'AUTRE'
                    END AS categorie_constp,
                    CASE WHEN s.astp_stock > 0 THEN 'DISPONIBLE' ELSE 'NON_DISPONIBLE' END AS disponibilite,
                    l.nlig_pmp,
                    -- conversion des prix en devise étrangère vers la devise MU (dernier cours connu)
                    CASE WHEN tx.atxc_cours IS NULL THEN 1 ELSE tx.atxc_cours END * l.nlig_pxvteht AS nlig_pxvteht,
                    CASE WHEN tx.atxc_cours IS NULL THEN 1 ELSE tx.atxc_cours END * l.nlig_pxnreel AS nlig_pxnreel,
                    (s.astp_stock - s.astp_reserv) AS stock_dispo
                FROM neg_lig l
                LEFT JOIN {$this->dbIps}.neg_ent e
                    ON e.nent_numcde = l.nlig_numcde
                    AND e.nent_soc = l.nlig_soc
                LEFT JOIN {$this->dbIps}.agr_txc tx
                    ON tx.atxc_deviseidbase = (SELECT asoc_devise FROM {$this->dbIps}.agr_soc WHERE asoc_num = e.nent_soc)
                    AND tx.atxc_deviseid = e.nent_devise
                    AND tx.atxc_id = (
                        SELECT MAX(att.atxc_id)
                        FROM {$this->dbIps}.agr_txc att
                        WHERE att.atxc_deviseidbase = (SELECT asoc_devise FROM {$this->dbIps}.agr_soc WHERE asoc_num = e.nent_soc)
                            AND att.atxc_deviseid = e.nent_devise
                    )
                INNER JOIN art_stp s
                    ON s.astp_constp = l.nlig_constp
                    AND s.astp_refp = l.nlig_refp
                    AND s.astp_soc = l.nlig_soc
                INNER JOIN art_bse b
                    ON b.abse_constp = l.nlig_constp
                    AND b.abse_refp = l.nlig_refp
                    AND b.abse_codg = 'ST'
                WHERE l.nlig_numcde = '$numeroCde'
                AND l.nlig_soc = '$codeSociete'
            ) t
            GROUP BY numero_cde, categorie_constp, disponibilite
            ORDER BY categorie_constp, disponibilite DESC
       ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return $data;
    }

    public function tableauDeMargeAvecReference(
        string $codeSociete,
        string $numeroCde,
        string $references,
        string $codeSuccursale = '1',
        string $constructeur = 'CAT'
    ) {
        $statement = "WITH lignes AS (
                SELECT
                    nlig_constp                                   AS constructeur,
                    TRIM(nlig_refp)                               AS reference,
                    TRIM(nlig_desi)                               AS designation,
                    CASE WHEN astp_stock IS NULL THEN 0
                         ELSE astp_stock - astp_reserv END        AS stock_dispo,
                    COALESCE(astp_stock, 0)                       AS qte_stock,
                    COALESCE(astp_reserv, 0)                      AS qte_reserv,
                    nlig_qtecde                                   AS qte,
                    ROUND(nlig_pmp, 2)                            AS pmp,
                    -- conversion des prix en devise étrangère vers la devise MU (dernier cours connu)
                    CASE WHEN atxc_cours IS NULL THEN 1 ELSE atxc_cours END * nlig_pxvteht AS pv_brut,
                    CASE WHEN atxc_cours IS NULL THEN 1 ELSE atxc_cours END * nlig_pxnreel AS pv_net,
                    abse_fams1 || '-' || fam.atab_lib             AS famille
                FROM Informix.neg_lig
                LEFT JOIN {$this->dbIps}.neg_ent
                    ON nent_numcde = nlig_numcde
                    AND nent_soc = nlig_soc
                LEFT JOIN {$this->dbIps}.agr_txc
                    ON atxc_deviseidbase = (SELECT asoc_devise FROM {$this->dbIps}.agr_soc WHERE asoc_num = nent_soc)
                    AND atxc_deviseid = nent_devise
                    AND atxc_id = (
                        SELECT MAX(att.atxc_id)
                        FROM {$this->dbIps}.agr_txc att
                        WHERE att.atxc_deviseidbase = (SELECT asoc_devise FROM {$this->dbIps}.agr_soc WHERE asoc_num = nent_soc)
                            AND att.atxc_deviseid = nent_devise
                    )
                INNER JOIN Informix.art_stp
                    ON astp_refp = nlig_refp
                    AND astp_soc = nlig_soc
                    AND astp_succ = nlig_succ
                    AND astp_constp = nlig_constp
                INNER JOIN Informix.art_bse
                    ON abse_refp = nlig_refp
                    AND abse_constp = nlig_constp
                INNER JOIN (
                    SELECT atab_code, MAX(atab_lib) AS atab_lib
                    FROM Informix.agr_tab
                    WHERE atab_nom = 'STA'
                    GROUP BY atab_code
                ) fam ON fam.atab_code = abse_fams1
                WHERE nlig_numcde = '$numeroCde'
                    AND nlig_succ = '$codeSuccursale'
                    AND nlig_soc = '$codeSociete'
                    AND nlig_refp = '$references'
                    AND nlig_constp = '$constructeur'
            )
            SELECT
                l.constructeur                                  AS constructeur,
                ROUND(MAX(l.stock_dispo))                             AS nb_ref, -- Qte dispo
                l.reference                                           AS reference,
                MAX(l.designation)                                    AS designation,
                ROUND(SUM(l.qte))                                     AS quantite_demander, -- Qte dem
                ROUND(MAX(l.qte_stock))                               AS qte_stock, -- Qte Stock
                ROUND(MAX(l.qte_reserv))                              AS qte_reserv, -- Qte res

                -- Prix pondérés par la quantité demandée
                COALESCE(ROUND(SUM(l.pmp     * l.qte) / NULLIF(SUM(l.qte), 0), 2), 0) AS pmp,
                COALESCE(ROUND(SUM(l.pv_brut * l.qte) / NULLIF(SUM(l.qte), 0), 2), 0) AS pv_brut,
                COALESCE(ROUND(SUM((l.pv_brut - l.pv_net) * l.qte)
                               / NULLIF(SUM(l.qte), 0), 2), 0)                        AS mt_remise,
                COALESCE(ROUND(SUM(l.pv_net  * l.qte) / NULLIF(SUM(l.qte), 0), 2), 0) AS pv_net_remise,

                -- Marge brute pondérée
                COALESCE(ROUND(SUM((l.pv_net - l.pmp) * l.qte)
                               / NULLIF(SUM(l.qte), 0), 2), 0)                        AS mb,

                -- Marge brute % = marge totale / CA net total
                COALESCE(ROUND(SUM((l.pv_net - l.pmp) * l.qte)
                               / NULLIF(SUM(l.pv_net * l.qte), 0) * 100, 2), 0)       AS mb_p,

                MAX(l.famille)                        AS famille

            FROM lignes l
            GROUP BY l.reference, l.constructeur
        ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return $data;
    }

    /**
     * Lignes du devis (une par constructeur + référence) pour l'autovalidation de la vérification de prix.
     *
     * - stock_dispo  : stock disponible (stock - réservé) dans la succursale de la ligne, 0 si l'article n'y est pas stocké
     * - code_famille : abse_fams1 (famille IPS, libellé dans agr_tab atab_nom = 'STA')
     * - mb_p         : marge brute % = marge totale / CA net total (pondérée par la quantité)
     * - remise       : plus forte remise 1 (nlig_rem1) des lignes de cette référence
     *
     * @param string $numeroCde numéro utilisé pour les tableaux de marge (commande liée au devis, sinon le devis)
     */
    public function getLignesAutovalidation(string $numeroCde, string $codeSociete): array
    {
        $statement = "SELECT
                TRIM(nlig_constp)                                                   AS constructeur,
                TRIM(nlig_refp)                                                     AS reference,
                MAX(TRIM(nlig_desi))                                                AS designation,
                MAX(TRIM(abse_fams1))                                               AS code_famille,
                MAX(CASE WHEN astp_stock IS NULL THEN 0
                         ELSE astp_stock - astp_reserv END)                         AS stock_dispo,
                -- nlig_pxnreel converti en devise MU (dernier cours connu, 1 si pas de cours)
                COALESCE(ROUND(SUM((CASE WHEN atxc_cours IS NULL THEN 1 ELSE atxc_cours END * nlig_pxnreel - nlig_pmp) * nlig_qtecde)
                               / NULLIF(SUM(CASE WHEN atxc_cours IS NULL THEN 1 ELSE atxc_cours END * nlig_pxnreel * nlig_qtecde), 0) * 100, 2), 0) AS mb_p,
                COALESCE(MAX(nlig_rem1), 0)                                         AS remise
            FROM {$this->dbIps}.neg_lig
            LEFT JOIN {$this->dbIps}.neg_ent
                ON nent_numcde = nlig_numcde
                AND nent_soc = nlig_soc
            LEFT JOIN {$this->dbIps}.agr_txc
                ON atxc_deviseidbase = (SELECT asoc_devise FROM {$this->dbIps}.agr_soc WHERE asoc_num = nent_soc)
                AND atxc_deviseid = nent_devise
                AND atxc_id = (
                    SELECT MAX(att.atxc_id)
                    FROM {$this->dbIps}.agr_txc att
                    WHERE att.atxc_deviseidbase = (SELECT asoc_devise FROM {$this->dbIps}.agr_soc WHERE asoc_num = nent_soc)
                        AND att.atxc_deviseid = nent_devise
                )
            LEFT JOIN {$this->dbIps}.art_stp
                ON astp_refp = nlig_refp
                AND astp_soc = nlig_soc
                AND astp_succ = nlig_succ
                AND astp_constp = nlig_constp
            LEFT JOIN {$this->dbIps}.art_bse
                ON abse_refp = nlig_refp
                AND abse_constp = nlig_constp
            WHERE nlig_numcde = '$numeroCde'
                AND nlig_soc = '$codeSociete'
                AND nlig_constp <> 'Nmc'
            GROUP BY 1, 2
            ORDER BY 1, 2
        ";

        $this->connect->connect();
        try {
            $result = $this->connect->executeQuery($statement);
            return $this->convertirEnUtf8($this->connect->fetchResults($result));
        } finally {
            $this->connect->close();
        }
    }

    public function getInfoDeviSansJointure(string $numeroDevis, string $codeSociete)
    {
        $statement = "SELECT distinct nlig_refp as ref, 
                            nlig_succ as code_agence,
                            nlig_soc as code_societe,
                            nlig_numcde as numero_devis,
                            nlig_constp as constructeur
            FROM informix.neg_lig
            WHERE nlig_numcde = '$numeroDevis'
                and nlig_soc = '$codeSociete'
                and nlig_codg = 'ST'
                and nlig_natop = 'DEV'
                and nlig_constp <> 'Nmc'
        ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return $data;
    }

    /**
     * Récupère le dernier numéro de commande lié au devis (neg_ent.nent_numcde_lie)
     *
     * @param string $numeroDevis Le numéro de devis
     * @return string|null Le numéro de commande lié, ou null s'il n'existe pas
     */
    public function getNumeroCommandeLie(string $numeroDevis): ?string
    {
        $statement = "SELECT MAX(nent_numcde) as numero_commande
            FROM {$this->dbIps}.neg_ent
            WHERE nent_numcde_lie = '$numeroDevis'
        ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        $numeroCommande = $data[0]['numero_commande'] ?? null;

        return ($numeroCommande !== null && trim((string) $numeroCommande) !== '') ? trim((string) $numeroCommande) : null;
    }
}
