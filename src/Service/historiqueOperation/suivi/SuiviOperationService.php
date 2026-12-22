<?php

namespace App\Service\historiqueOperation\suivi;

use App\Service\historiqueOperation\EtapeOperationException;

/**
 * Suivi étape par étape d'une opération (OR, RI, facture, devis, BC négoce, commande fournisseur...).
 *
 * Chaque étape (fichiers joints, page de garde, conversion, fusion, DocuWare, base de données...) est
 * enregistrée dans la table historique_operation_etape avec son statut, sa durée et, en cas d'erreur,
 * le message et la trace. Toutes les étapes d'une même opération partagent le même id_suivi.
 *
 * Utilisation dans un contrôleur :
 *   $suivi = SuiviOperationService::demarrer(SuiviOperationService::TYPE_OR, $numOr);
 *   $suivi->etape('Conversion', function () use (...) { return $this->ConvertirLesPdf(...); });
 *
 * Une étape est enregistrée "EN_COURS" dès son début : si le script s'arrête brutalement (erreur fatale,
 * dépassement de temps, exit), la ligne indique l'étape où le traitement s'est arrêté.
 * L'écriture passe par la connexion DBAL (comme le faisait le journal des copies DocuWare) pour ne pas dépendre de
 * l'unité de travail Doctrine de l'appelant. Une erreur de suivi ne doit jamais bloquer l'opération.
 */
class SuiviOperationService
{
    // Atelier
    public const TYPE_DIT                 = 'DIT';
    public const TYPE_DIT_DUPLICATION     = 'DIT_DUPLICATION';
    public const TYPE_DIT_CLOTURE         = 'DIT_CLOTURE';
    public const TYPE_DIT_MODIF_CLIENT    = 'DIT_MODIF_CLIENT';
    public const TYPE_DEVIS_ATELIER       = 'DEVIS_ATELIER';
    public const TYPE_OR                  = 'OR';
    public const TYPE_RI                  = 'RI';
    public const TYPE_FACTURE             = 'FACTURE';
    public const TYPE_AC_BC               = 'AC_BC';
    // Magasin
    public const TYPE_CDE_FOURNISSEUR               = 'CDE_FOURNISSEUR';
    public const TYPE_DEVIS_NEG_VERIFICATION_PRIX   = 'DEVIS_NEG_VP';
    public const TYPE_DEVIS_NEG_ENVOI_CLIENT        = 'DEVIS_NEG_ENVOI_CLIENT';
    public const TYPE_DEVIS_NEG_POINTAGE_RELANCE    = 'DEVIS_NEG_POINTAGE_RELANCE';
    public const TYPE_DEVIS_NEG_STOP_RELANCE        = 'DEVIS_NEG_STOP_RELANCE';
    public const TYPE_BC_NEGOCE                     = 'BC_NEGOCE';
    // copie vers DocuWare faite hors d'une opération suivie
    public const TYPE_COPIE_DOCUWARE              = 'COPIE_DOCUWARE';

    public const LIBELLES_TYPE = [
        self::TYPE_DIT                         => 'DIT',
        self::TYPE_DIT_DUPLICATION             => 'DIT (duplication)',
        self::TYPE_DIT_CLOTURE                 => 'DIT (clôture)',
        self::TYPE_DIT_MODIF_CLIENT            => 'DIT (modification info client)',
        self::TYPE_DEVIS_ATELIER               => 'Devis atelier',
        self::TYPE_OR                          => 'OR',
        self::TYPE_RI                          => 'RI',
        self::TYPE_FACTURE                     => 'Facture',
        self::TYPE_AC_BC                       => 'BC / accusé de réception',
        self::TYPE_CDE_FOURNISSEUR             => 'Commande fournisseur',
        self::TYPE_DEVIS_NEG_VERIFICATION_PRIX => 'Devis négoce - vérification prix',
        self::TYPE_DEVIS_NEG_ENVOI_CLIENT      => 'Devis négoce - envoi client',
        self::TYPE_DEVIS_NEG_POINTAGE_RELANCE  => 'Devis négoce - pointage relance',
        self::TYPE_DEVIS_NEG_STOP_RELANCE      => 'Devis négoce - arrêt / reprise relance',
        self::TYPE_BC_NEGOCE                   => 'BC négoce',
        self::TYPE_COPIE_DOCUWARE              => 'Copie DocuWare (hors opération suivie)',
    ];

    public const STATUT_EN_COURS   = 'EN_COURS';
    public const STATUT_SUCCES     = 'SUCCES';
    public const STATUT_ECHEC      = 'ECHEC';
    public const STATUT_INTERROMPU = 'INTERROMPU';
    // l'opération a réussi mais un contrôle signale une anomalie à vérifier
    public const STATUT_ALERTE     = 'ALERTE';

    private const TABLE = 'historique_operation_etape';
    private const ERREURS_FATALES = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];

    private static ?self $courant = null;
    private static ?CollecteurRequetesSql $collecteurSql = null;

    private string $idSuivi;
    private string $typeOperation;
    private ?string $numeroDocument;
    private int $ordre = 0;

    // une seule tâche par opération : celle de la première étape non OK (la plus précise, les étapes internes se ferment d'abord)
    private bool $tacheEnregistree = false;
    private ?int $idTache = null;

    /**
     * Pile des étapes ouvertes (une étape peut en contenir d'autres)
     * @var array<int, array{id: ?int, libelle: string, debut: float, problemes: string[]}>
     */
    private array $etapesOuvertes = [];

    private function __construct(string $typeOperation, ?string $numeroDocument)
    {
        $this->idSuivi        = self::genererId();
        $this->typeOperation = $typeOperation;
        $this->numeroDocument = $numeroDocument;

        register_shutdown_function([$this, 'surArretScript']);
    }

    /**
     * Démarre le suivi d'une nouvelle opération et le rend accessible via courant()
     *
     * @param string      $typeOperation une des constantes TYPE_*
     * @param string|null $numeroDocument numéro du document s'il est déjà connu (sinon setNumeroDocument())
     */
    public static function demarrer(string $typeOperation, ?string $numeroDocument = null): self
    {
        self::$courant = new self($typeOperation, $numeroDocument);
        self::installerCollecteurSql();

        return self::$courant;
    }

    /**
     * Enregistre une requête exécutée hors de Doctrine (IPS / Informix) dans le suivi en cours.
     * Ne fait rien si aucune opération n'est suivie.
     *
     * @return int|null position de la requête (pour ajouterDureeRequete), null si non enregistrée
     */
    public static function requeteExterne(string $source, string $sql, float $dureeMs): ?int
    {
        if (self::$courant === null || self::$collecteurSql === null) {
            return null;
        }

        return self::$collecteurSql->enregistrerExterne($source, $sql, $dureeMs);
    }

    /**
     * Ajoute le temps de lecture des résultats à une requête enregistrée par requeteExterne()
     */
    public static function ajouterDureeRequete(?int $position, float $dureeMs): void
    {
        if ($position !== null && self::$collecteurSql !== null) {
            self::$collecteurSql->ajouterDuree($position, $dureeMs);
        }
    }

    /**
     * Installe (une fois par requête) le collecteur des requêtes SQL sur la connexion Doctrine,
     * pour afficher dans chaque étape les requêtes exécutées, leur durée et les tables / colonnes écrites
     */
    private static function installerCollecteurSql(): void
    {
        if (self::$collecteurSql !== null) {
            return;
        }

        try {
            global $container;
            if (!$container || !$container->has('doctrine.orm.default_entity_manager')) {
                return;
            }
            $configuration = $container->get('doctrine.orm.default_entity_manager')->getConnection()->getConfiguration();
            self::$collecteurSql = new CollecteurRequetesSql($configuration->getSQLLogger());
            $configuration->setSQLLogger(self::$collecteurSql);
        } catch (\Throwable $e) {
            error_log('[SuiviOperation] Collecte des requêtes SQL impossible : ' . $e->getMessage());
        }
    }

    /**
     * Suivi de l'opération en cours dans cette requête, null si aucune opération n'est suivie
     */
    public static function courant(): ?self
    {
        return self::$courant;
    }

    /**
     * Exécute le traitement comme une étape du suivi en cours, ou simplement l'exécute si aucune opération n'est suivie.
     * Pratique dans les méthodes partagées (traits, services) appelées depuis plusieurs flux.
     *
     * @return mixed le retour du traitement
     */
    public static function suivre(string $libelle, callable $traitement)
    {
        return self::$courant !== null ? self::$courant->etape($libelle, $traitement) : $traitement();
    }

    /**
     * Enregistre le résultat d'un contrôle fait après coup (sans traitement à exécuter) :
     * SUCCES, ou ALERTE quand l'opération a réussi mais qu'une anomalie est à vérifier.
     * Ne fait rien si aucune opération n'est suivie.
     */
    public static function controle(string $libelle, bool $estAnomalie, string $message, ?string $detail = null): void
    {
        if (self::$courant !== null) {
            self::$courant->ajouterEtapeTerminee($libelle, $estAnomalie ? self::STATUT_ALERTE : self::STATUT_SUCCES, $message, $detail);
        }
    }

    /**
     * Enregistre une copie de fichier vers DocuWare comme une ligne "Copie DocuWare : <fichier>" du suivi en cours
     * (dossier, taille, tentatives, chemins et raison de l'échec). Une copie échouée fait aussi passer l'étape
     * englobante (ex. "DocuWare") en échec.
     * Une copie faite hors d'une opération suivie démarre son propre suivi de type TYPE_COPIE_DOCUWARE.
     * Appelée par GeneratePdf (copyFile / copierEtJournaliser). Ne lève jamais d'exception.
     */
    public static function copieDocuware(string $source, string $destination, bool $succes, int $nbTentatives = 1, ?string $messageErreur = null): void
    {
        try {
            $nomFichier = basename($destination);
            $suivi      = self::$courant ?? self::demarrer(self::TYPE_COPIE_DOCUWARE, $nomFichier);

            $dossier    = basename(dirname($destination));
            $taille     = is_file($source) ? number_format(filesize($source) / 1024, 0, ',', ' ') . ' Ko' : 'introuvable';
            $tentatives = $nbTentatives > 1 ? " ($nbTentatives tentatives)" : '';

            if ($succes) {
                $message = "Copié dans le dossier DocuWare « $dossier » ($taille)$tentatives";
            } else {
                $message = "Échec de la copie dans le dossier DocuWare « $dossier »$tentatives : " . ($messageErreur ?: 'raison inconnue');
                $suivi->signalerProbleme("Copie DocuWare échouée pour $nomFichier" . ($messageErreur ? " : $messageErreur" : ''));
            }

            $suivi->ajouterEtapeTerminee(
                'Copie DocuWare : ' . $nomFichier,
                $succes ? self::STATUT_SUCCES : self::STATUT_ECHEC,
                $message,
                "Fichier à copier : $source ($taille)\nDestination : $destination"
            );
        } catch (\Throwable $e) {
            error_log("[SuiviOperation] Echec de l'enregistrement de la copie DocuWare $source -> $destination : " . $e->getMessage());
        }
    }

    public function getIdSuivi(): string
    {
        return $this->idSuivi;
    }

    /**
     * Renseigne (ou corrige) le numéro du document, y compris sur les étapes déjà enregistrées
     */
    public function setNumeroDocument(string $numeroDocument): self
    {
        $this->numeroDocument = $numeroDocument;
        $this->executer(function ($connexion) use ($numeroDocument) {
            $connexion->update(self::TABLE, ['numero_document' => mb_substr($numeroDocument, 0, 50)], ['id_suivi' => $this->idSuivi]);
        });
        if ($this->tacheEnregistree) {
            $this->executer(function ($connexion) use ($numeroDocument) {
                $connexion->update('suivi_operation_tache', ['dernier_numero_document' => mb_substr($numeroDocument, 0, 50)], ['dernier_id_suivi' => $this->idSuivi]);
            });
        }

        return $this;
    }

    /**
     * Exécute une étape et enregistre son résultat.
     * Une exception est enregistrée (message, fichier, ligne, trace) puis relancée dans une EtapeOperationException (nom de l'étape).
     *
     * @return mixed le retour du traitement
     */
    public function etape(string $libelle, callable $traitement)
    {
        $this->ouvrirEtape($libelle);

        try {
            $resultat = $traitement();
        } catch (\Throwable $e) {
            $this->fermerEtape(self::STATUT_ECHEC, $e->getMessage(), self::detailException($e));
            // scomat : l'appelant affiche l'étape en échec (une étape englobante relaie l'exception de l'étape interne)
            throw $e instanceof EtapeOperationException ? $e : new EtapeOperationException($libelle, $e);
        }

        $this->fermerEtape(self::STATUT_SUCCES);

        return $resultat;
    }

    /**
     * Signale un problème non bloquant sur l'étape en cours (ex : copie DocuWare échouée sans exception).
     * L'étape sera enregistrée en ECHEC avec ce message à sa fermeture.
     */
    /**
     * Ajoute une information à l'étape en cours du suivi courant, affichée dans "Message / erreur"
     * (ex. extrait de l'observation, objet et destinataires d'un mail). Ne fait rien hors d'une étape suivie.
     */
    public static function noter(string $information): void
    {
        if (self::$courant === null || empty(self::$courant->etapesOuvertes)) {
            return;
        }
        self::$courant->etapesOuvertes[count(self::$courant->etapesOuvertes) - 1]['infos'][] = $information;
    }

    /**
     * Raccourcit un texte saisi (HTML, sauts de ligne) pour l'afficher dans le suivi, suivi de "..." s'il est coupé
     */
    public static function extrait(?string $texte, int $longueur = 80): string
    {
        $texte = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], ' ', (string) $texte)))));

        return mb_strlen($texte) > $longueur ? rtrim(mb_substr($texte, 0, $longueur)) . '...' : $texte;
    }

    public function signalerProbleme(string $message): void
    {
        if (empty($this->etapesOuvertes)) {
            return;
        }
        $this->etapesOuvertes[count($this->etapesOuvertes) - 1]['problemes'][] = $message;
    }

    /**
     * Appelé lorsque l'opération est enregistrée en échec dans l'historique des opérations
     * (message de blocage, erreur gérée...). Les étapes ouvertes sont fermées en ECHEC avec ce message ;
     * si aucune étape n'est ouverte, le blocage est enregistré comme une étape de contrôle.
     */
    public function echecOperation(string $message): void
    {
        if (empty($this->etapesOuvertes)) {
            $this->ouvrirEtape('Contrôles');
        }

        while (!empty($this->etapesOuvertes)) {
            $this->fermerEtape(self::STATUT_ECHEC, $message);
        }
    }

    /**
     * Rattache les étapes de ce suivi à la ligne de historique_operation_document créée en fin d'opération
     */
    public function lierHistorique(int $idHistorique): void
    {
        $this->executer(function ($connexion) use ($idHistorique) {
            $connexion->update(self::TABLE, ['id_historique_operation' => $idHistorique], ['id_suivi' => $this->idSuivi]);
        });
    }

    /**
     * Fonction d'arrêt : ferme les étapes restées ouvertes (erreur fatale, dépassement de temps, exit pendant une étape)
     */
    public function surArretScript(): void
    {
        if (empty($this->etapesOuvertes)) {
            return;
        }

        $erreur = error_get_last();
        if ($erreur !== null && in_array($erreur['type'], self::ERREURS_FATALES, true)) {
            $message = 'Erreur fatale : ' . $erreur['message'];
            $detail  = $erreur['file'] . ':' . $erreur['line'];
            while (!empty($this->etapesOuvertes)) {
                $this->fermerEtape(self::STATUT_ECHEC, $message, $detail);
            }
            return;
        }

        while (!empty($this->etapesOuvertes)) {
            $this->fermerEtape(self::STATUT_INTERROMPU, "Le traitement s'est arrêté pendant cette étape (redirection ou arrêt du script)");
        }
    }

    /**
     * Enregistre directement une étape déjà terminée (sans traitement à exécuter)
     */
    private function ajouterEtapeTerminee(string $libelle, string $statut, ?string $message, ?string $detail): void
    {
        $this->ordre++;
        $maintenant = self::formaterDate(microtime(true));
        $this->enregistrerTache($libelle, $statut, $message, $maintenant);

        $this->executer(function ($connexion) use ($libelle, $statut, $message, $detail, $maintenant) {
            $connexion->insert(self::TABLE, [
                'id_suivi'        => $this->idSuivi,
                'type_operation'  => $this->typeOperation,
                'numero_document' => $this->numeroDocument !== null ? mb_substr($this->numeroDocument, 0, 50) : null,
                'ordre'           => $this->ordre,
                'etape'           => mb_substr($libelle, 0, 100),
                'statut'          => $statut,
                'message'         => $message !== null ? mb_substr(self::texteUtf8($message), 0, 1000) : null,
                'detail_erreur'   => $detail !== null ? mb_substr(self::texteUtf8($detail), 0, 8000) : null,
                'date_debut'      => $maintenant,
                'date_fin'        => $maintenant,
                'utilisateur'     => self::getUtilisateur(),
                'url'             => mb_substr($_SERVER['REQUEST_URI'] ?? 'cli', 0, 500),
            ] + $this->colonneTache());
        });
    }

    private function ouvrirEtape(string $libelle): void
    {
        $this->ordre++;
        $debut = microtime(true);
        $id    = null;

        $this->executer(function ($connexion) use ($libelle, $debut, &$id) {
            $connexion->insert(self::TABLE, [
                'id_suivi'        => $this->idSuivi,
                'type_operation' => $this->typeOperation,
                'numero_document' => $this->numeroDocument !== null ? mb_substr($this->numeroDocument, 0, 50) : null,
                'ordre'           => $this->ordre,
                'etape'           => mb_substr($libelle, 0, 100),
                'statut'          => self::STATUT_EN_COURS,
                'date_debut'      => self::formaterDate($debut),
                'utilisateur'     => self::getUtilisateur(),
                'url'             => mb_substr($_SERVER['REQUEST_URI'] ?? 'cli', 0, 500),
            ] + $this->colonneTache());
            $id = (int) $connexion->lastInsertId();
        });

        $this->etapesOuvertes[] = [
            'id'        => $id,
            'libelle'   => $libelle,
            'debut'     => $debut,
            'problemes' => [],
            'infos'     => [],
            'sql'       => self::$collecteurSql !== null ? self::$collecteurSql->position() : null,
        ];
    }

    private function fermerEtape(string $statut, ?string $message = null, ?string $detailErreur = null): void
    {
        $etape = array_pop($this->etapesOuvertes);
        if ($etape === null) {
            return;
        }

        // un problème signalé sans exception fait passer l'étape en échec
        if (!empty($etape['problemes'])) {
            if ($statut === self::STATUT_SUCCES) {
                $statut = self::STATUT_ECHEC;
            }
            $message = implode(' | ', array_filter(array_merge($etape['problemes'], [$message])));
        }

        // la tâche se regroupe sur le message d'erreur seul (sans les informations ni le résumé SQL ajoutés ensuite)
        $this->enregistrerTache($etape['libelle'], $statut, $message !== null ? strip_tags($message) : null, self::formaterDate(microtime(true)));

        // informations notées pendant l'étape (extrait d'observation, objet et destinataires d'un mail...)
        if (!empty($etape['infos'])) {
            $message = implode(' | ', array_filter(array_merge([$message], $etape['infos'])));
        }

        // requêtes SQL exécutées pendant l'étape : résumé dans le message, liste dans le détail technique
        if ($etape['sql'] !== null && self::$collecteurSql !== null) {
            $requetes = self::$collecteurSql->requetesDepuis($etape['sql']);
            $message = implode(' | ', array_filter([$message, CollecteurRequetesSql::resume($requetes)]));
            $detailErreur = implode("\n\n", array_filter([$detailErreur, CollecteurRequetesSql::detail($requetes)])) ?: null;
        }

        if ($etape['id'] === null) {
            return; // l'insertion de début d'étape a échoué
        }

        $fin = microtime(true);
        $fermeture = [
            'statut'   => $statut,
            'date_fin' => self::formaterDate($fin),
            'duree_ms' => (int) round(($fin - $etape['debut']) * 1000),
        ];
        $ecrit = $this->executer(function ($connexion) use ($etape, $fermeture, $message, $detailErreur) {
            $connexion->update(self::TABLE, $fermeture + [
                'message'       => $message !== null ? mb_substr(self::texteUtf8(strip_tags($message)), 0, 1000) : null,
                'detail_erreur' => $detailErreur !== null ? mb_substr(self::texteUtf8($detailErreur), 0, 8000) : null,
            ], ['id' => $etape['id']]);
        });

        // si le message ou le détail empêche l'écriture, on enregistre au moins le statut et la durée :
        // une étape terminée ne doit jamais rester "EN_COURS" (non terminée) dans le suivi
        if (!$ecrit) {
            $this->executer(function ($connexion) use ($etape, $fermeture) {
                $connexion->update(self::TABLE, $fermeture + [
                    'message' => "Résultat de l'étape enregistré sans son détail (voir le log PHP)",
                ], ['id' => $etape['id']]);
            });
        }
    }

    /**
     * Colonne id_tache à insérer avec une étape, seulement si une tâche existe :
     * les insertions restent valides sur une base où la colonne n'a pas encore été créée
     */
    private function colonneTache(): array
    {
        return $this->idTache !== null ? ['id_tache' => $this->idTache] : [];
    }

    /**
     * Crée ou met à jour la tâche de correction (table suivi_operation_tache) pour la première étape non OK de l'opération
     */
    private function enregistrerTache(string $libelle, string $statut, ?string $message, string $date): void
    {
        if ($this->tacheEnregistree || in_array($statut, [self::STATUT_SUCCES, self::STATUT_EN_COURS], true)) {
            return;
        }
        $this->tacheEnregistree = true;

        $this->executer(function ($connexion) use ($libelle, $statut, $message, $date) {
            $this->idTache = TacheSuiviOperation::enregistrer(
                $connexion,
                $this->typeOperation,
                $libelle,
                $statut,
                $message !== null ? self::texteUtf8($message) : null,
                $this->idSuivi,
                $this->numeroDocument,
                $date
            );
        });

        // les étapes déjà enregistrées sont rattachées ici, les suivantes à leur insertion
        if ($this->idTache !== null) {
            $this->executer(function ($connexion) {
                $connexion->update(self::TABLE, ['id_tache' => $this->idTache], ['id_suivi' => $this->idSuivi]);
            });
        }
    }

    /**
     * Garantit un texte UTF-8 valide (SQL Server refuse l'enregistrement d'un texte mal encodé, ex. ISO-8859-1)
     */
    private static function texteUtf8(string $texte): string
    {
        return mb_check_encoding($texte, 'UTF-8') ? $texte : mb_convert_encoding($texte, 'UTF-8', 'ISO-8859-1');
    }

    /**
     * Exécute une écriture dans la table de suivi sans jamais propager d'erreur
     *
     * @return bool false si l'écriture a échoué
     */
    private function executer(callable $ecriture): bool
    {
        try {
            global $container;
            if (!$container || !$container->has('doctrine.orm.default_entity_manager')) {
                return false;
            }
            $ecriture($container->get('doctrine.orm.default_entity_manager')->getConnection());

            return true;
        } catch (\Throwable $e) {
            error_log("[SuiviOperation] Echec de l'enregistrement du suivi {$this->idSuivi} : " . $e->getMessage());

            return false;
        }
    }

    private static function detailException(\Throwable $e): string
    {
        $detail = '';
        do {
            $detail .= get_class($e) . ' : ' . $e->getMessage() . "\n"
                . $e->getFile() . ':' . $e->getLine() . "\n"
                . $e->getTraceAsString() . "\n\n";
            $e = $e->getPrevious();
        } while ($e !== null);

        return rtrim($detail);
    }

    private static function formaterDate(float $microtime): string
    {
        $date = \DateTime::createFromFormat('U.u', sprintf('%.6F', $microtime));
        $date->setTimezone(new \DateTimeZone('Indian/Antananarivo'));

        return $date->format('Y-m-d H:i:s.v');
    }

    private static function genererId(): string
    {
        $octets = random_bytes(16);
        $octets[6] = chr(ord($octets[6]) & 0x0f | 0x40);
        $octets[8] = chr(ord($octets[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($octets), 4));
    }

    /**
     * Nom de l'utilisateur connecté, lu dans la session sans la démarrer
     */
    /**
     * Nom de l'utilisateur suivi de son code agence / service entre parenthèses, ex. "finaritra (80INF)" :
     * l'agence / service avec lequel il travaille (choisi à la connexion selon la société)
     */
    private static function getUtilisateur(): ?string
    {
        // gardé en mémoire : la session peut être fermée avant la fin du suivi (mails envoyés après la réponse)
        static $utilisateur = null;

        if ($utilisateur === null && session_status() === PHP_SESSION_ACTIVE) {
            $info = $_SESSION['_sf2_attributes']['user_info'] ?? [];
            $nom  = $info['username'] ?? null;
            if ($nom !== null) {
                $agenceService = ($info['default_agence_code'] ?? '') . ($info['default_service_code'] ?? '');
                $utilisateur = mb_substr($nom . ($agenceService !== '' ? " ($agenceService)" : ''), 0, 100);
            }
        }

        return $utilisateur;
    }
}
