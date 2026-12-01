<?php

namespace App\Model\admin\guideVerification;

use App\Model\Model;

/**
 * Listes IPS proposées dans le formulaire du guide de vérification (Admin > Guide de vérification)
 */
class GuideVerificationModel extends Model
{
    /**
     * Constructeurs présents dans les lignes de négoce de la société / succursale
     *
     * @return string[]
     */
    public function getConstructeurs(string $codeSociete, string $codeSuccursale = '1'): array
    {
        $statement = "SELECT DISTINCT TRIM(nlig_constp) AS constructeur
            FROM {$this->dbIps}.neg_lig
            WHERE nlig_soc = '$codeSociete'
                AND nlig_succ = '$codeSuccursale'
                AND nlig_constp <> 'Nmc'
            ORDER BY 1
        ";

        return array_values(array_filter(array_column($this->executer($statement), 'constructeur')));
    }

    /**
     * Familles IPS (abse_fams1 / nlig_fams1, libellé agr_tab STA) rencontrées pour un constructeur
     *
     * @return array<int, array{code: string, libelle: string}>
     */
    public function getFamilles(string $constructeur, string $codeSociete, string $codeSuccursale = '1'): array
    {
        $statement = "SELECT DISTINCT TRIM(nlig_fams1) AS code, TRIM(atab_lib) AS libelle
            FROM {$this->dbIps}.neg_lig
            INNER JOIN {$this->dbIps}.agr_tab
                ON atab_code = nlig_fams1
                AND atab_nom = 'STA'
            WHERE nlig_soc = '$codeSociete'
                AND nlig_succ = '$codeSuccursale'
                AND nlig_constp = '$constructeur'
            ORDER BY 1
        ";

        return $this->executer($statement);
    }

    /**
     * Libellés de toutes les familles IPS (agr_tab STA), indexés par code
     *
     * @return array<string, string> code => libellé
     */
    public function getLibellesFamilles(): array
    {
        $statement = "SELECT TRIM(atab_code) AS code, MAX(TRIM(atab_lib)) AS libelle
            FROM {$this->dbIps}.agr_tab
            WHERE atab_nom = 'STA'
            GROUP BY 1
        ";

        return array_column($this->executer($statement), 'libelle', 'code');
    }

    private function executer(string $statement): array
    {
        $this->connect->connect();
        try {
            $result = $this->connect->executeQuery($statement);
            return $this->convertirEnUtf8($this->connect->fetchResults($result));
        } finally {
            $this->connect->close();
        }
    }
}
