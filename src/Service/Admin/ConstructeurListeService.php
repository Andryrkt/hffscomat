<?php

namespace App\Service\Admin;

use App\Constants\admin\ConstructeurConstant;
use InvalidArgumentException;

/**
 * Lecture / écriture des listes de constructeurs propres à cette application.
 *
 * Fichier distinct de liste_constructeur.json (utilisé aussi par l'ancien intranet) :
 * <BASE_PATH_FICHIER>/variable_global/liste_constructeur_scomat.json
 */
class ConstructeurListeService
{
    private JsonFichierVerrouille $fichier;

    public function __construct(?string $chemin = null)
    {
        $this->fichier = new JsonFichierVerrouille($chemin ?? self::cheminParDefaut());
    }

    public static function cheminParDefaut(): string
    {
        return JsonFichierVerrouille::cheminVariableGlobale('liste_constructeur_scomat.json');
    }

    /**
     * Toutes les listes gérées, complétées par les valeurs par défaut si absentes du fichier.
     *
     * @return array<string, string[]>
     */
    public function getListes(): array
    {
        $data = $this->fichier->lire();
        $listes = [];
        foreach (array_keys(ConstructeurConstant::LISTES) as $cle) {
            $listes[$cle] = $this->extraireListe($data, $cle);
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
            throw new InvalidArgumentException("Code constructeur invalide « $code » : lettres et chiffres uniquement (10 caractères max).");
        }
        return $code;
    }

    private function verifierListe(string $cle): void
    {
        if (!array_key_exists($cle, ConstructeurConstant::LISTES)) {
            throw new InvalidArgumentException("Liste inconnue : $cle");
        }
    }

    private function extraireListe(array $data, string $cle): array
    {
        return isset($data[$cle]) && is_array($data[$cle])
            ? array_values($data[$cle])
            : ConstructeurConstant::LISTES[$cle]['defaut'];
    }

    private function modifier(string $cle, callable $transformation): array
    {
        $this->verifierListe($cle);

        $data = $this->fichier->modifier(function (array $data) use ($cle, $transformation) {
            $data[$cle] = array_values($transformation($this->extraireListe($data, $cle)));
            return $data;
        });

        return $data[$cle];
    }
}
