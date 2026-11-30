<?php

namespace App\Service\admin;

use App\Constants\admin\ConstructeurConstant;
use InvalidArgumentException;
use RuntimeException;

/**
 * Lecture / écriture des listes de constructeurs propres à cette application.
 *
 * Fichier distinct de liste_constructeur.json (utilisé aussi par l'ancien intranet) :
 * <BASE_PATH_FICHIER>/variable_global/liste_constructeur_scomat.json
 */
class ConstructeurListeService
{
    private string $chemin;

    public function __construct(?string $chemin = null)
    {
        $this->chemin = $chemin ?? self::cheminParDefaut();
    }

    public static function cheminParDefaut(): string
    {
        $base = rtrim($_ENV['BASE_PATH_FICHIER'] ?? 'C:/wamp64/www/Upload', '/\\');
        return $base . '/variable_global/liste_constructeur_scomat.json';
    }

    /**
     * Toutes les listes gérées, complétées par les valeurs par défaut si absentes du fichier.
     *
     * @return array<string, string[]>
     */
    public function getListes(): array
    {
        $data = $this->lire();
        $listes = [];
        foreach (ConstructeurConstant::LISTES as $cle => $def) {
            $listes[$cle] = isset($data[$cle]) && is_array($data[$cle])
                ? array_values($data[$cle])
                : $def['defaut'];
        }
        return $listes;
    }

    /** @return string[] */
    public function getListe(string $cle): array
    {
        $this->verifierListe($cle);
        return $this->getListes()[$cle];
    }

    /** @return string[] la liste mise à jour */
    public function ajouter(string $cle, string $code): array
    {
        $code = $this->normaliserCode($code);

        return $this->modifier($cle, function (array $liste) use ($code) {
            if (in_array($code, $liste, true)) {
                throw new InvalidArgumentException("Le code « $code » est déjà dans la liste.");
            }
            $liste[] = $code;
            return $liste;
        });
    }

    /** @return string[] la liste mise à jour */
    public function supprimer(string $cle, string $code): array
    {
        $code = $this->normaliserCode($code);

        return $this->modifier($cle, function (array $liste) use ($code) {
            if (!in_array($code, $liste, true)) {
                throw new InvalidArgumentException("Le code « $code » n'est pas dans la liste.");
            }
            return array_values(array_filter($liste, fn($c) => $c !== $code));
        });
    }

    public function normaliserCode(string $code): string
    {
        $code = strtoupper(trim($code));
        if (!preg_match(ConstructeurConstant::FORMAT_CODE, $code)) {
            throw new InvalidArgumentException('Code constructeur invalide : lettres et chiffres uniquement (10 caractères max).');
        }
        return $code;
    }

    private function verifierListe(string $cle): void
    {
        if (!array_key_exists($cle, ConstructeurConstant::LISTES)) {
            throw new InvalidArgumentException("Liste inconnue : $cle");
        }
    }

    /**
     * Lecture-modification-écriture sous verrou exclusif, pour éviter que deux admins s'écrasent.
     */
    private function modifier(string $cle, callable $transformation): array
    {
        $this->verifierListe($cle);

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
                throw new RuntimeException('Impossible de verrouiller le fichier des constructeurs.');
            }

            $contenu = stream_get_contents($fp);
            $data = $this->decoder($contenu === false ? '' : $contenu);

            $liste = isset($data[$cle]) && is_array($data[$cle])
                ? array_values($data[$cle])
                : ConstructeurConstant::LISTES[$cle]['defaut'];

            $data[$cle] = array_values($transformation($liste));

            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, $json);
            fflush($fp);
            flock($fp, LOCK_UN);

            return $data[$cle];
        } finally {
            fclose($fp);
        }
    }

    private function lire(): array
    {
        if (!is_file($this->chemin)) {
            return [];
        }
        return $this->decoder((string) file_get_contents($this->chemin));
    }

    private function decoder(string $contenu): array
    {
        if (trim($contenu) === '') {
            return [];
        }
        $data = json_decode($contenu, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Fichier des constructeurs illisible : ' . json_last_error_msg());
        }
        return is_array($data) ? $data : [];
    }
}
