<?php

namespace App\Service\Admin;

use RuntimeException;

/**
 * Fichier JSON de paramétrage lu librement et modifié sous verrou exclusif
 * (évite que deux administrateurs s'écrasent mutuellement).
 */
class JsonFichierVerrouille
{
    private string $chemin;

    public function __construct(string $chemin)
    {
        $this->chemin = $chemin;
    }

    /**
     * Chemin d'un fichier dans <BASE_PATH_FICHIER>/variable_global/
     */
    public static function cheminVariableGlobale(string $nomFichier): string
    {
        $base = rtrim($_ENV['BASE_PATH_FICHIER'] ?? 'C:/wamp64/www/Upload', '/\\');
        return $base . '/variable_global/' . $nomFichier;
    }

    public function lire(): array
    {
        if (!is_file($this->chemin)) {
            return [];
        }
        return $this->decoder((string) file_get_contents($this->chemin));
    }

    /**
     * Lecture-modification-écriture sous verrou exclusif.
     *
     * @param callable(array): array $transformation reçoit le contenu actuel, renvoie le nouveau contenu
     * @return array le nouveau contenu enregistré
     */
    public function modifier(callable $transformation): array
    {
        $dossier = dirname($this->chemin);
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            throw new RuntimeException("Impossible de créer le dossier $dossier");
        }

        $fp = fopen($this->chemin, 'c+');
        if ($fp === false) {
            throw new RuntimeException("Impossible d'ouvrir le fichier {$this->chemin}");
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException("Impossible de verrouiller le fichier {$this->chemin}");
            }

            $contenu = stream_get_contents($fp);
            $data = $transformation($this->decoder($contenu === false ? '' : $contenu));

            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                throw new RuntimeException("Impossible d'encoder les données en JSON.");
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, $json);
            fflush($fp);
            flock($fp, LOCK_UN);

            return $data;
        } finally {
            fclose($fp);
        }
    }

    private function decoder(string $contenu): array
    {
        if (trim($contenu) === '') {
            return [];
        }
        $data = json_decode($contenu, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException("Fichier {$this->chemin} illisible : " . json_last_error_msg());
        }
        return is_array($data) ? $data : [];
    }
}
