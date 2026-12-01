<?php

namespace App\Model\Atelier\Dit\Soumission;

use App\Constants\atelier\dit\soumission\ORs\ConstantStatutOr;
use App\Dto\atelier\dit\soumission\OrSoumissionDto;
use App\Mapper\Atelier\Dit\Soumission\OrSoumissionMapper;
use App\Model\Informix\InsertQueryBuilder;
use App\Model\Informix\UpdateQueryBuilder;
use App\Model\Model;
use App\Model\Traits\ConversionModel;
use App\Service\TableauEnStringService;

class DitOrSoumisAValidationModel extends Model
{
    use ConversionModel;

    public function recupOrSoumisValidation(string $numOr, string $codeSociete)
    {
        $statement = "SELECT
          slor_numor,
          sitv_datdeb,
          trim(seor_refdem) as NUMERo_DIT,
          sitv_interv as NUMERO_ITV,
          trim(sitv_comment) as LIBELLE_ITV,
          count(slor_constp) as NOMBRE_LIGNE,
          Sum(
              CASE
                  WHEN slor_typlig = 'P' 
                  THEN (slor_qterel + slor_qterea + slor_qteres + slor_qtewait - slor_qrec)
                  WHEN slor_typlig IN ('F', 'M', 'U', 'C') THEN slor_qterea
              END 
              * 
              CASE
                  WHEN slor_typlig = 'P' THEN slor_pxnreel
                  WHEN slor_typlig IN ('F', 'M', 'U', 'C') THEN slor_pxnreel
              END
          ) as MONTANT_ITV,

          Sum(
              CASE
                  WHEN slor_typlig = 'P'
                  AND slor_constp NOT like 'Z%'
                  AND slor_constp <> 'LUB' THEN (nvl (slor_qterel, 0) + nvl (slor_qterea, 0) + nvl (slor_qteres, 0) + nvl (slor_qtewait, 0) - nvl (slor_qrec, 0))
              END 
              * 
              CASE
                  WHEN slor_typlig = 'P' THEN slor_pxnreel
                  WHEN slor_typlig IN ('F', 'M', 'U', 'C') THEN slor_pxnreel
              END
          ) AS MONTANT_PIECE,

          Sum(
              CASE
                  WHEN slor_typlig = 'M' THEN slor_qterea
              END * CASE
                  WHEN slor_typlig = 'P' THEN slor_pxnreel
                  WHEN slor_typlig IN ('F', 'M', 'U', 'C') THEN slor_pxnreel
              END
          ) AS MONTANT_MO,

          Sum(
              CASE
                  WHEN slor_constp = 'ZST' THEN (
                      slor_qterel + slor_qterea + slor_qteres + slor_qtewait - slor_qrec
                  )
              END * CASE
                  WHEN slor_typlig = 'P' THEN slor_pxnreel
                  WHEN slor_typlig IN ('F', 'M', 'U', 'C') THEN slor_pxnreel
              END
          ) AS MONTANT_ACHATS_LOCAUX,

          Sum(
              CASE
                  WHEN slor_constp <> 'ZST'
                  AND slor_constp like 'Z%' THEN slor_qterea
              END * CASE
                  WHEN slor_typlig = 'P' THEN slor_pxnreel
                  WHEN slor_typlig IN ('F', 'M', 'U', 'C') THEN slor_pxnreel
              END
          ) AS MONTANT_DIVERS,

          Sum(
              CASE
                  WHEN 
                    slor_typlig = 'P'
                    AND slor_constp NOT like 'Z%'
                    AND slor_constp = 'LUB' 
                  THEN (nvl (slor_qterel, 0) + nvl (slor_qterea, 0) + nvl (slor_qteres, 0) + nvl (slor_qtewait, 0) - nvl (slor_qrec, 0))
              END 
              * 
              CASE
                  WHEN slor_typlig = 'P' THEN slor_pxnreel
                  WHEN slor_typlig IN ('F', 'M', 'U', 'C') THEN slor_pxnreel
              END
          ) AS MONTANT_LUBRIFIANTS

          from sav_eor, sav_lor, sav_itv
          WHERE
              seor_numor = slor_numor
              AND seor_serv <> 'DEV'
              AND sitv_numor = slor_numor
              AND sitv_interv = TRUNC(slor_nogrp / 100)
              AND seor_soc = '$codeSociete'
              AND slor_soc=seor_soc
              AND sitv_soc=seor_soc
          --AND sitv_pos NOT IN('FC', 'FE', 'CP', 'ST')
          --AND sitv_servcrt IN ('ATE','FOR','GAR','MAN','CSP','MAS','LR6','LST')
          AND seor_numor = '$numOr'
          --AND SEOR_SUCC = '01'
          group by 1, 2, 3, 4, 5
          order by slor_numor, sitv_interv
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }


    public function recupererNumdevis($numOr)
    {
        $statement = "SELECT  seor_numdev  
                from sav_eor
                where seor_numor = '" . $numOr . "'";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function recupNumeroOr(string $numDit, string $codeSociete): ?string
    {
        $statement = " SELECT FIRST 1 
        seor_numor as numOr
        from {$this->dbIps}.sav_eor
        where seor_refdem = '$numDit'
        AND seor_serv = 'SAV'
        AND seor_soc = '$codeSociete'
    ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));
        return $data[0]['numor'] ?? null;
    }

    public function recupNumeroMatricule(string $numDit, string $numOr, string $codeSociete): int
    {
        $statement = " SELECT 
            seor_nummat as numMatricule
            from {$this->dbIps}.sav_eor
            where seor_refdem = '$numDit'
            AND seor_numor = '$numOr'
            AND seor_serv = 'SAV'
            AND seor_soc = '$codeSociete'
        ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return (int) ($data[0]['nummatricule'] ?? 0);;
    }

    public function recupNbDatePlanningVide(string $numOr, string $codeSociete)
    {
        $statement = "SELECT count(*) as nbPlanning
        from sav_itv 
        where sitv_numor = '$numOr'
        AND sitv_soc = '$codeSociete'
        and sitv_datepla is null";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function recupPositonOr(string $numor, string $codeSociete)
    {
        $statement = " SELECT seor_pos as position 
                    from {$this->dbIps}.sav_eor 
                    where seor_numor = '$numor' 
                    and seor_soc = '$codeSociete'
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return  $data[0]['position'] ?? null;
    }

    public function recupTypeOr(?string $numor): int
    {
        if ($numor === null) return 0;

        $statement = " SELECT seor_typeor as type_or from informix.sav_eor where seor_numor = '$numor'";

        $result = $this->connect->executeQuery($statement);

        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return  $data[0]['type_or'] ?? 0;
    }

    public function recupIdMatDansOr(?string $numor): int
    {
        if ($numor === null) return 0;

        $statement = " SELECT seor_nummat as num_mat from informix.sav_eor where seor_numor = '$numor'";

        $result = $this->connect->executeQuery($statement);

        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return  (int) ($data[0]['num_mat'] ?? 0);
    }

    public function recupNbPieceMagasin(string $numOr, string $codeSociete)
    {
        $statement = " SELECT
            count(slor_constp) as nbr_sortie_magasin 
            from sav_lor 
            where (slor_refp not like '%-L' and slor_refp not like '%-CTRL')
            and slor_typlig = 'P' 
            and slor_numor = '$numOr'
            and slor_soc = '$codeSociete'
            AND slor_constp in (select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST')
            ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function recupNbAchatLocaux($numOr, string $codeSociete, bool $estCreerDepuisOR = false)
    {
        $sousRequete = $estCreerDepuisOR
            ? "('ZST')"
            : "(select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST')";

        $statement = " SELECT
            count(slor_constp) as nbr_achat_locaux 
            from sav_lor 
            where slor_numor = '$numOr'
            and slor_soc = '$codeSociete'
            and slor_constp in $sousRequete
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function recupNbPol($numOr, string $codeSociete)
    {
        $statement = " SELECT
            count(slor_constp) as nbr_pol 
            from sav_lor 
            where slor_numor = '$numOr'
            and slor_soc = '$codeSociete'
            and slor_constp in (select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST')  
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function recupRefClient(string $numOr, string $codeSociete)
    {
        $statement = " SELECT seor_lib  
                    from {$this->dbIps}.sav_eor 
                    where seor_numor='$numOr' AND seor_soc='$codeSociete'
                    ";
        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }
    public function recupDatePlanning1($numOr, string $codeSociete)
    {
        $statement = " SELECT  
                            min(ska_d_start) as datePlanning1
                        from skw 
                        inner join ska on ska.skw_id = skw.skw_id 
                        where ofh_id ='$numOr'
                        AND skw_soc ='$codeSociete'
                        group by ofh_id 
                    ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function constructeurPieceMagasin(string $numOr)
    {
        $statement = " SELECT
            CASE
                WHEN COUNT(CASE WHEN slor_constp = 'CAT' THEN 1 END) > 0
                AND COUNT(CASE WHEN slor_constp IN (select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST') THEN 1 END) > 0
                THEN TRIM('CP')
            
                WHEN COUNT(CASE WHEN slor_constp = 'CAT' THEN 1 END) > 0
                AND COUNT(CASE WHEN slor_constp IN (select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST') THEN 1 END) = 0
                THEN TRIM('C')

                WHEN COUNT(CASE WHEN slor_constp = 'CAT' THEN 1 END) = 0
                AND COUNT(CASE WHEN slor_constp IN (select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST') THEN 1 END) = 0
                THEN TRIM('N')

                WHEN COUNT(CASE WHEN slor_constp = 'CAT' THEN 1 END) = 0
                AND COUNT(CASE WHEN slor_constp IN (select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST') THEN 1 END) > 0
                THEN TRIM('P')
            END AS retour
        FROM sav_lor
        WHERE slor_numor = '" . $numOr . "'
            ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function countAgServDebit($numOr, $codeSociete)
    {
        $statement = " SELECT count(distinct sitv_servdeb) as retour
                    from sav_itv
                    where sitv_numor = '$numOr' AND sitv_soc = '$codeSociete'
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return (int) ($data[0]['retour'] ?? 0);
    }

    /**
     * Compte les lignes de l'OR correspondant à un article de stock (abse_codg = 'ST')
     * Sert à determiner si l'option DEVIS-VP (vérification de prix) doit être proposée
     */
    public function countArticleVerificationPrix(string $numOr, string $codeSociete): int
    {
        $statement = " SELECT count(slor_refp) as nombre
                    from sav_lor
                    inner join art_bse on abse_constp = slor_constp and abse_refp = slor_refp
                    where abse_codg = 'ST'
                    and slor_numor = '$numOr'
                    and slor_soc = '$codeSociete'
        ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);

        return (int) ($data[0]['nombre'] ?? 0);
    }

    public function getNumcli(string $numOr, string $codeSociete): ?string
    {
        $statement = " SELECT seor_numcli as numcli
                    FROM {$this->dbIps}.sav_eor
                    WHERE seor_numor = '$numOr'
                    AND seor_soc = '$codeSociete'
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return array_column($data, 'numcli')[0] ?? null;
    }

    public function numcliExiste(string $numcli, string $codeSociete): string
    {
        $statement = " SELECT  
        case
            when count(*) = 1 then 'existe_bdd' else ''
        end as numcli
        from cli_bse
        INNER JOIN cli_soc on csoc_numcli = cbse_numcli and csoc_soc = '$codeSociete' where cbse_numcli ='$numcli' and cbse_numcli > 0
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return array_column($data, 'numcli')[0] ?? '';
    }

    public function validationArticleZstDa($numOr, string $codeSociete)
    {
        $statement = " SELECT 
                    --TRIM(isl.slor_constp) as contructeur, 
                    ROUND(isl.slor_qterel) as quantite, 
                    TRIM(isl.slor_refp) as reference, 
                    isl.slor_pxnreel as montant,
                    TRIM(isl.slor_desi) as designation
                    from  {$this->dbIps}.sav_lor isl 
                    where slor_constp ='ZST' 
                    and slor_soc ='$codeSociete' 
                    --and isl.slor_refp != 'ST'
                    and isl.slor_numor ='$numOr'
                    order by isl.slor_refp DESC
                    -- and isl.slor_numor ='" . $numOr . "'
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function getTypeLigne($numOr)
    {
        $statement = "SELECT 
            TRIM(CASE 
                WHEN slor_constp IN (select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST') 
                THEN 'bloquer' 
                ELSE 'pas bloquer' 
            END) AS est_bloquer
        FROM sav_lor 
        WHERE slor_numor = $numOr
    
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return array_column($this->convertirEnUtf8($data), 'est_bloquer');
    }

    public function getNumItv($numOr, string $codeSociete)
    {
        $statement = " SELECT sitv_interv  as num_itv
                    from sav_itv
                    where sitv_numor='$numOr' and sitv_soc='$codeSociete'
        ";
        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return array_column($this->convertirEnUtf8($data), 'num_itv');
    }

    public function getNumeroLigne(string $ref, string $designation, string $numOr)
    {
        $designation = str_replace("'", "''", mb_convert_encoding($designation, 'ISO-8859-1', 'UTF-8'));

        $statement = "  SELECT 
                MAX(slor_nolign) as numero_ligne
                from  {$this->dbIps}.sav_lor
                WHERE slor_constp = 'ZST' 
                and slor_typlig = 'P'
                and slor_refp not like ('PREST%')
                and REPLACE(slor_refp, '	','') = '$ref'
                and REPLACE(slor_desi, '	','') = '$designation'
                and slor_numor ='$numOr'
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function getListeArticlesSavLorString(string $numOr, string $codeSociete): string
    {
        $statement = " SELECT TRIM(slor_refp) || REPLACE(TRIM(slor_desi), \"'\", \"''\") as refp_desi
            from sav_lor where slor_constp = 'ZST' and slor_numor = '$numOr' and slor_soc = '$codeSociete'
            ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return TableauEnStringService::TableauEnString(',', array_column($data, 'refp_desi'));
    }

    public function getNbrComparaisonArticleDaValiderEtSavLor(string $listeArticlesSavLorString, string $numOr): int
    {
        $sql = "SELECT count(*) 
            from da_valider dav  
            where dav.numero_or = '$numOr' 
            and numero_version = (select max(numero_version) from da_valider where numero_or = dav.numero_or)
            and concat(trim(art_refp),trim(art_desi)) in ($listeArticlesSavLorString)
        ";
        $data = $this->retournerResult28($sql);
        return (int) ($data[0]['count'] ?? 0);
    }

    public function getPieceFaibleActiviteAchat(string $constructeur, ?string $reference, string $numOr, string $codeSociete): array
    {

        $statement = "SELECT
                TRIM(case when 
                    A.nombre_jour >= 365 then 'a afficher'
                    else 'ne pas afficher'
                end) as retour
                , A.ffac_datef as date_derniere_cde
                , (select distinct slor_pmp from sav_lor where slor_numor = '$numOr' and slor_constp = '$constructeur' and slor_refp = '$reference') as pmp
                FROM
                (select first 1  
                ffac_datef
                , TODAY - ffac_datef as nombre_jour
                , fllf_numfac,*
                from {$this->dbIps}.frn_llf 
                inner join {$this->dbIps}.frn_fac on ffac_soc = fllf_soc and ffac_succ = fllf_succ and ffac_numfac = fllf_numfac
                inner join {$this->dbIps}.frn_cde on fcde_soc = fllf_soc and fcde_succ = fllf_succ and fcde_numcde = fllf_numcde
                --inner join art_hpm on ahpm_soc = fllf_soc and ahpm_succfac = fllf_succ and ahpm_numfac = fllf_numfac and ahpm_constp = fllf_constp and ahpm_refp = fllf_refp
                where fllf_constp = '$constructeur'
                and fllf_refp = '$reference'
                and fllf_succ = '01'
                and ffac_serv = 'NEG'
                and fllf_soc = '$codeSociete'
                and fcde_numfou not in (select asuc_num from informix.agr_succ where asuc_numsoc = '$codeSociete')
                and fllf_qtefac > 0
                and fllf_constp in (select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST')
                order by ffac_numfac desc) as A
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function getInformationOr(string $numOr, string $codeSociete): array
    {
        $statement = " SELECT DISTINCT
        slor_numor as numero_or,
        trim(seor_refdem) as numero_dit,
        sitv_interv as numero_itv,
        trim(sitv_comment) as libelle_itv,
        slor_constp as constructeur,
        trim(slor_refp) as reference,
        trim(slor_desi) as designation,
        slor_succ as code_agence, 
        slor_servcrt as code_service
        from {$this->dbIps}.sav_eor, {$this->dbIps}.sav_lor, {$this->dbIps}.sav_itv
        WHERE seor_numor = slor_numor
            AND seor_serv <> 'DEV'
            AND sitv_numor = slor_numor
            AND sitv_interv = TRUNC(slor_nogrp / 100)
            AND seor_soc = '$codeSociete'
            AND seor_numor = '$numOr'
            AND slor_constp in (select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST')
        order by slor_numor, sitv_interv
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function getInformationDevis(string $numOr, string $codeSociete): array
    {
        $statement = " SELECT DISTINCT
        slor_numor as numero_or,
        trim(seor_refdem) as numero_dit,
        sitv_interv as numero_itv,
        trim(sitv_comment) as libelle_itv,
        slor_constp as constructeur,
        trim(slor_refp) as reference,
        trim(slor_desi) as designation,
        slor_succ as code_agence, 
        slor_servcrt as code_service
        from {$this->dbIps}.sav_eor, {$this->dbIps}.sav_lor, {$this->dbIps}.sav_itv
        WHERE seor_numor = slor_numor
            AND sitv_numor = slor_numor
            AND sitv_interv = TRUNC(slor_nogrp / 100)
            AND seor_soc = '$codeSociete'
            AND seor_numor = '$numOr'
            AND slor_constp in (select distinct abse_constp from art_bse abse where abse.abse_codg = 'ST')
        order by slor_numor, sitv_interv
        ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }


    public function findByNumeroDitAndSociete(string $numDit, string $codeSociete): array
    {
        $statement = "
        SELECT FIRST 1 *
        FROM {$this->dbIrium}.demande_intervention
        WHERE numero_demande_dit = '$numDit' AND code_societe = '$codeSociete'
    ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $data[0] ?? [];
    }

    public function findNumeroVersionMax(string $numOr, string $codeSociete): int
    {
        $statement = "
        SELECT MAX(numeroVersion) AS numero_version_max
        FROM {$this->dbIrium}.ors_soumis_a_validation
        WHERE numeroor = '$numOr'
          AND code_societe = '$codeSociete'
    ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return (int)($data[0]['numero_version_max'] ?? 0);
    }

    public function findByStatut(string $numOr, string $codeSociete, int $maxVersion)
    {
        $statement = "
        SELECT COUNT(o.id) AS total
        FROM {$this->dbIrium}.ors_soumis_a_validation o
        WHERE o.numeroor = '$numOr'
        AND o.numeroVersion = '$maxVersion'
        AND o.code_societe = '$codeSociete'
        AND (
            o.statut LIKE '%valide%'
            OR o.statut LIKE '%refuse%'
            OR o.statut LIKE '%livre_part%'
            OR o.statut LIKE '%modif_client%'
            OR o.statut LIKE '%modif_ca%'
            OR o.statut LIKE '%modif_dt%'
        )
    ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);

        $count = (int) ($data[0]['total'] ?? 0);

        return ($count > 0) ? 'bloquer' : 'ne pas bloquer';
    }

    public function getNbrOrSoumis(string $numOr, string $codeSociete): int
    {
        $statement = "
        SELECT COUNT(o.id) AS total
        FROM {$this->dbIrium}.ors_soumis_a_validation o
        WHERE o.numeroor = '$numOr'
        AND o.code_societe = '$codeSociete'
    ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->connect->fetchResults($result);

        return (int) ($data[0]['total'] ?? 0);
    }

    /**
     * Recupération des Ors enregistrer dans la base de donnée au moment de soumission 
     *
     * @param string $numOr
     * @param string $codeSociete
     * @return array
     */
    public function findOrSoumiAvant(string $numOr, string $codeSociete): array
    {
        $statement = " SELECT *
        FROM {$this->dbIrium}.ors_soumis_a_validation o
        WHERE o.numeroor = '$numOr'
        AND o.code_societe = '$codeSociete'
        AND o.numeroVersion = (
            SELECT MAX(o1.numeroVersion)
            FROM {$this->dbIrium}.ors_soumis_a_validation o1
            WHERE o1.numeroor = '$numOr'
            AND o1.code_societe = '$codeSociete'
        )
    ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return $data;
    }

    /**
     * Recupération des Ors Ancien enregistrer
     *
     * @param string $numOr
     * @param string $codeSociete
     * @return array
     */
    public function findOrSoumiAvantMax(string $numOr, string $codeSociete): array
    {
        $statement = "SELECT *
        FROM {$this->dbIrium}.ors_soumis_a_validation o
        WHERE o.numeroor = '$numOr'
        AND o.code_societe = '$codeSociete'
        AND o.numeroVersion = (
            select MAX(o1.numeroversion)-1 
            from {$this->dbIrium}.ors_soumis_a_validation o1 
            WHERE o1.numeroor = '$numOr'
            AND o1.code_societe = '$codeSociete'
            )
    ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return $data;
    }

    public function recupDatePlanningOR1($numOr, $numItv, $codeSociete)
    {
        $statement = " SELECT  
                            min(ska_d_start) as datePlanning1
                        from skw 
                        inner join ska on ska.skw_id = skw.skw_id 
                        where ofh_id ='$numOr'
                        and ofs_id = '$numItv'
                        and skw_soc ='$codeSociete'
                        group by ofh_id 
                    ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    public function recupDatePlanningOR2($numOr, $numItv, $codeSociete)
    {
        $statement = " SELECT
                            min(sitv_datepla) as datePlanning2 
                        from sav_itv 
                        where sitv_numor = '$numOr'
                        and sitv_interv = '$numItv'
                        and sitv_soc = '$codeSociete'
                        group by sitv_numor
                    ";

        $result = $this->connect->executeQuery($statement);

        $data = $this->connect->fetchResults($result);

        return $this->convertirEnUtf8($data);
    }

    /**
     * MOdification du statut demande d'intervention , numero OR et statut OR  dans la 
     * table demande_intervention
     *
     * @paramOrSoummissionDto $dto
     * @return void
     */
    public function updateDit(OrSoumissionDto $dto)
    {
        $donnees = OrSoumissionMapper::toArrayUpdateDit($dto);

        $updateBuilder = new UpdateQueryBuilder("{$this->dbIrium}.demande_intervention");

        // Définir les données à mettre à jour
        $updateBuilder->setData($donnees);

        // Ajouter les conditions WHERE
        $updateBuilder->where('numero_demande_dit', $dto->numeroDit);
        $updateBuilder->where('code_societe',  $dto->codeSociete);

        // Changer l'opérateur des conditions (optionnel)
        // $updateBuilder->setConditionOperator('AND');
        // Construire et exécuter la requête
        try {
            $result = $updateBuilder->build();
            $this->connect->connect();
            try {
                $this->connect->executeQuery($result['sql'], $result['params']);
            } finally {
                $this->connect->close();
            }
        } catch (\Exception $e) {
            // Vous pouvez logger l'erreur ici
            throw $e;
        }
    }

    /**
     * Methode pour enregistrer les données du formulaire soumission OR
     *  dans la base de donnée ors_soumis_a_validation
     *
     * @param OrSoumissionDto $dto
     * @return void
     */
    public function enregistrementOr(OrSoumissionDto $dto, array $ors): void
    {
        // toArrayDit() retourne un tableau de lignes (une par ITV)
        $lignes = OrSoumissionMapper::DtotoArrayOr($dto, $ors);

        if (empty($lignes)) {
            return;
        }

        $this->connect->connect();
        try {
            foreach ($lignes as $donnees) {
                $builder = new InsertQueryBuilder("{$this->dbIrium}.ors_soumis_a_validation");
                $builder->setData($donnees);
                $result = $builder->build();
                $this->connect->executeQuery($result['sql'], $result['params']);
            }
        } finally {
            $this->connect->close();
        }
    }


    public function tableauDeMarge(
        string $codeSociete,
        string $numeroOr
    ) {
        $statement = "SELECT
                numero_or                                               As numero_or,
                TRIM(categorie_constp)                                  As constructeur,
                TRIM(disponibilite)                                     As disponibilite,
                SUM(stock_dispo)                                        AS nb_ref,
                SUM(slor_pmp)                                           AS somme_pmp,
                SUM(slor_pxvteht)                                       AS somme_pxvteht,
                SUM(slor_pxvteht * (slor_remise/100))                   AS somme_remise,
                SUM(slor_pxvteht * (1 - slor_remise/100))               AS somme_pxvte_remise,
                SUM((slor_pxvteht * (1 - slor_remise/100)) - slor_pmp)  AS somme_marge_brute,
                ROUND(CASE
                    WHEN SUM(slor_pxvteht * (1 - slor_remise/100)) = 0 THEN NULL
                    ELSE SUM((slor_pxvteht * (1 - slor_remise/100)) - slor_pmp)
                        / SUM(slor_pxvteht * (1 - slor_remise/100)) * 100
                END)                                                      AS pct_marge_brute,
                ROUND(MAX(CASE
                    WHEN (slor_pxvteht * (1 - slor_remise/100)) <> 0
                    THEN ((slor_pxvteht * (1 - slor_remise/100)) - slor_pmp) / (slor_pxvteht * (1 - slor_remise/100)) * 100
                END))                                                     AS pct_mb_max,
                ROUND(MIN(CASE
                    WHEN (slor_pxvteht * (1 - slor_remise/100)) <> 0
                    THEN ((slor_pxvteht * (1 - slor_remise/100)) - slor_pmp) / (slor_pxvteht * (1 - slor_remise/100)) * 100
                END))                                                      AS pct_mb_min
            FROM (
                SELECT
                    l.slor_numor AS numero_or,
                    CASE
                        WHEN l.slor_constp = 'MFN' THEN 'MFN'
                        WHEN l.slor_constp = 'CAT' THEN 'CAT'
                        ELSE 'AUTRE'
                    END AS categorie_constp,
                    CASE WHEN s.astp_stock > 0 THEN 'DISPONIBLE' ELSE 'NON_DISPONIBLE' END AS disponibilite,
                    l.slor_pmp,
                    -- conversion du prix en devise étrangère vers la devise MU (dernier cours connu)
                    CASE WHEN tx.atxc_cours IS NULL THEN 1 ELSE tx.atxc_cours END * l.slor_pxvteht AS slor_pxvteht,
                    l.slor_remise,
                    (s.astp_stock - s.astp_reserv) AS stock_dispo
                FROM sav_lor l
                LEFT JOIN {$this->dbIps}.sav_eor e
                    ON e.seor_numor = l.slor_numor
                    AND e.seor_soc = l.slor_soc
                LEFT JOIN {$this->dbIps}.agr_txc tx
                    ON tx.atxc_deviseidbase = (SELECT asoc_devise FROM {$this->dbIps}.agr_soc WHERE asoc_num = e.seor_soc)
                    AND tx.atxc_deviseid = e.seor_devise
                    AND tx.atxc_id = (
                        SELECT MAX(att.atxc_id)
                        FROM {$this->dbIps}.agr_txc att
                        WHERE att.atxc_deviseidbase = (SELECT asoc_devise FROM {$this->dbIps}.agr_soc WHERE asoc_num = e.seor_soc)
                            AND att.atxc_deviseid = e.seor_devise
                    )
                INNER JOIN art_stp s
                    ON s.astp_constp = l.slor_constp
                    AND s.astp_refp = l.slor_refp
                    AND s.astp_soc = '$codeSociete'
                INNER JOIN art_bse b
                    ON b.abse_constp = l.slor_constp
                    AND b.abse_refp = l.slor_refp
                    AND b.abse_codg = 'ST'
                WHERE l.slor_numor = $numeroOr
                AND l.slor_soc = '$codeSociete'
            ) t
            GROUP BY numero_or, categorie_constp, disponibilite
            ORDER BY categorie_constp, disponibilite DESC
        ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return $data;
    }

    public function tableauDeMargeAvecReference(
        string $codeSociete,
        string $numeroOr,
        string $ref,
        string $codeSuccursale = '1',
        string $constructeur = 'CAT'
    ) {
        $statement = "WITH 
            lignes AS (
                SELECT
                    slor_constp                                   AS constructeur,
                    TRIM(slor_refp)                               AS reference,
                    TRIM(slor_desi)                               AS designation,
                    CASE WHEN astp_stock IS NULL THEN 0 
                         ELSE astp_stock - astp_reserv END        AS stock_dispo,
                    COALESCE(astp_stock, 0)                       AS qte_stock,
                    COALESCE(astp_reserv, 0)                      AS qte_reserv,
                    (slor_qterel + slor_qterea + slor_qteres 
                     + slor_qtewait - slor_qrec)                  AS qte,
                    ROUND(slor_pmp, 2)                            AS pmp,
                    -- conversion des prix en devise étrangère vers la devise MU (dernier cours connu)
                    CASE WHEN atxc_cours IS NULL THEN 1 ELSE atxc_cours END * slor_pxvteht AS pv_brut,
                    CASE WHEN atxc_cours IS NULL THEN 1 ELSE atxc_cours END * slor_pxnreel AS pv_net,
                    abse_fams1 || '-' || fam.atab_lib             AS famille
                FROM Informix.sav_lor
                LEFT JOIN {$this->dbIps}.sav_eor
                    ON seor_numor = slor_numor
                    AND seor_soc = slor_soc
                LEFT JOIN {$this->dbIps}.agr_txc
                    ON atxc_deviseidbase = (SELECT asoc_devise FROM {$this->dbIps}.agr_soc WHERE asoc_num = seor_soc)
                    AND atxc_deviseid = seor_devise
                    AND atxc_id = (
                        SELECT MAX(att.atxc_id)
                        FROM {$this->dbIps}.agr_txc att
                        WHERE att.atxc_deviseidbase = (SELECT asoc_devise FROM {$this->dbIps}.agr_soc WHERE asoc_num = seor_soc)
                            AND att.atxc_deviseid = seor_devise
                    )
                INNER JOIN Informix.art_stp
                    ON astp_refp = slor_refp 
                    AND astp_soc = slor_soc 
                    AND astp_succ = slor_succ
                    AND astp_constp = slor_constp
                INNER JOIN Informix.art_bse 
                    ON abse_refp = slor_refp 
                    AND abse_constp = slor_constp
                INNER JOIN (
                    SELECT atab_code, MAX(atab_lib) AS atab_lib
                    FROM Informix.agr_tab
                    WHERE atab_nom = 'STA'
                    GROUP BY atab_code
                ) fam ON fam.atab_code = abse_fams1
                WHERE slor_numor = '$numeroOr' 
                    AND slor_succ = '$codeSuccursale'
                    AND slor_soc = '$codeSociete'
                    AND slor_refp = '$ref'
                    AND slor_constp = '$constructeur'
            )
            SELECT
                l.constructeur                                        AS constructeur,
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


    public function getLangueIps(?string $numcli, string $codeSociete): ?string
    {
        if ($numcli === null) {
            return null;
        }
        $statement = " SELECT cbse_langue as langue
                        FROM Informix.cli_bse 
                        INNER JOIN Informix.cli_soc 
                            ON cbse_numcli = csoc_numcli 
                            AND csoc_soc = '$codeSociete'
                        WHERE cbse_numcli='$numcli'
                    ";

        $result = $this->connect->executeQuery($statement);
        $data = $this->convertirEnUtf8($this->connect->fetchResults($result));

        return $data[0]['langue'] ?? null;
    }


    /**
     * Insère l'OR dans ors_soumis_a_validation dès la création de la DIT (scénario B).
     * Réutilise recupOrSoumisValidation() pour les données ITV (IPS).
     *
     * @return bool true = inséré, false = déjà présent (idempotent)
     */
    public function enregistrerOrInitial(
        string $numeroOr,
        string $numeroDit,
        string $codeSociete,
        int    $numeroVersion = 1,
        string $statut = ConstantStatutOr::STATUT_VALIDE
    ): bool {
        $versionMax = $this->findNumeroVersionMax($numeroOr, $codeSociete);
        if ((int) ($versionMax ?? 0) > 0) {
            return false;   // une version >= 1 existe déjà → skip
        }
        // Données IPS
        $ors = $this->recupOrSoumisValidation($numeroOr, $codeSociete);
        $dateJour  = date('Y-m-d');
        $heureJour = date('H:i:s');
        if (empty($ors)) {
            // Ligne coquille : pas d'ITV côté IPS
            $rows = [[
                'numerodit'                   => $numeroDit,
                'numeroor'                    => $numeroOr,
                'numeroitv'                   => null,      // pas d'ITV
                'datesoumission'              => $dateJour,
                'heuresoumission'             => $heureJour,
                'nombreligneitv'              => 0,
                'montantitv'                  => 0,
                'numeroversion'               => $numeroVersion,
                'montantpiece'                => 0,
                'montantmo'                   => 0,
                'montantachatlocaux'          => 0,
                'montantfraisdivers'          => 0,
                'montantlubrifiants'          => 0,
                'libellelitv'                 => '',
                'observation'                 => null,
                'statut'                      => $statut,
                'code_societe'                => $codeSociete,
                'piece_faible_activite_achat' => 0,
                'date_validation_or'          => $dateJour,
            ]];
        } else {
            $rows = [];
            foreach ($ors as $item) {
                $rows[] = [
                    'numerodit'                   => $numeroDit,
                    'numeroor'                    => $numeroOr,
                    'numeroitv'                   => $item['numero_itv'],
                    'datesoumission'              => $dateJour,
                    'heuresoumission'             => $heureJour,
                    'nombreligneitv'              => $item['nombre_ligne'],
                    'montantitv'                  => $item['montant_itv'],
                    'numeroversion'               => $numeroVersion,
                    'montantpiece'                => $item['montant_piece'],
                    'montantmo'                   => $item['montant_mo'],
                    'montantachatlocaux'          => $item['montant_achats_locaux'],
                    'montantfraisdivers'          => $item['montant_divers'],
                    'montantlubrifiants'          => $item['montant_lubrifiants'],
                    'libellelitv'                 => $item['libelle_itv'],
                    'observation'                 => null,
                    'statut'                      => $statut,
                    'code_societe'                => $codeSociete,
                    'piece_faible_activite_achat' => 0,
                    'date_validation_or'          => $dateJour,
                ];
            }
        }

        $this->connect->connect();
        try {
            foreach ($rows as $donnees) {
                $builder = new InsertQueryBuilder("{$this->dbIrium}.ors_soumis_a_validation");
                $builder->setData($donnees);
                $result = $builder->build();
                $this->connect->executeQuery($result['sql'], $result['params']);
            }
        } finally {
            $this->connect->close();
        }
        return true;
    }
}
