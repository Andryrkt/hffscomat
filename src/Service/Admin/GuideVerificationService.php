<?php

namespace App\Service\Admin;

use App\Entity\admin\GuideVerification;
use App\Model\admin\guideVerification\GuideVerificationModel;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

/**
 * Guide de vérification des prix : marges cibles par constructeur / famille,
 * gérées dans Admin > Guide de vérification. Table SQL Server : guide_verification.
 */
class GuideVerificationService
{
    public const LIBELLE_TOUTES_FAMILLES = 'Toutes les familles';

    private EntityManagerInterface $em;
    private ConstructeurListeService $constructeurService;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
        $this->constructeurService = new ConstructeurListeService();
    }

    /** @return GuideVerification[] */
    public function getLignes(): array
    {
        return $this->em->getRepository(GuideVerification::class)->findBy([], ['id' => 'ASC']);
    }

    public function ajouter(array $saisie, ?string $utilisateur = null): GuideVerification
    {
        $ligne = new GuideVerification();
        $this->hydrater($ligne, $saisie, $utilisateur);

        $this->em->persist($ligne);
        $this->em->flush();

        return $ligne;
    }

    public function modifier(int $id, array $saisie, ?string $utilisateur = null): GuideVerification
    {
        $ligne = $this->trouver($id);
        $this->hydrater($ligne, $saisie, $utilisateur);

        $this->em->flush();

        return $ligne;
    }

    public function supprimer(int $id): GuideVerification
    {
        $ligne = $this->trouver($id);

        $this->em->remove($ligne);
        $this->em->flush();

        return $ligne;
    }

    // ─────────────────────────────────────────────────────────────────────

    private function trouver(int $id): GuideVerification
    {
        $ligne = $this->em->getRepository(GuideVerification::class)->find($id);
        if ($ligne === null) {
            throw new InvalidArgumentException('Ligne introuvable (elle a peut-être été supprimée entre-temps). Rechargez la page.');
        }
        return $ligne;
    }

    private function hydrater(GuideVerification $ligne, array $saisie, ?string $utilisateur): void
    {
        $valeurs = $this->valider($saisie);
        $this->verifierDoublon($ligne, $valeurs['constructeurs'], $valeurs['codesFamille']);

        $ligne->setConstructeurs($valeurs['constructeurs'])
            ->setFamille($valeurs['famille'])
            ->setMargeCible($valeurs['margeCible'])
            ->setRemise($valeurs['remise'])
            ->setCodesFamille($valeurs['codesFamille'])
            ->setModifiePar($utilisateur);
    }

    /**
     * Ligne du guide applicable à une ligne de devis (constructeur + code famille IPS abse_fams1) :
     *   1. une ligne du constructeur qui cite ce code famille ;
     *   2. sinon une ligne du constructeur valable pour toutes les familles ('*') ;
     *   3. sinon aucune (« Ref absente de la grille »).
     * À égalité, la ligne la plus spécifique (le moins de constructeurs) l'emporte.
     *
     * @param GuideVerification[] $grille
     */
    public static function trouverLigneApplicable(array $grille, string $constructeur, ?string $codeFamille): ?GuideVerification
    {
        $duConstructeur = array_filter($grille, fn(GuideVerification $l) => $l->concerneConstructeur($constructeur));

        $plusSpecifique = function (array $candidates): ?GuideVerification {
            usort($candidates, fn(GuideVerification $a, GuideVerification $b) => count($a->getConstructeurs()) <=> count($b->getConstructeurs()));
            return $candidates[0] ?? null;
        };

        return $plusSpecifique(array_values(array_filter($duConstructeur, fn(GuideVerification $l) => $l->citeFamille($codeFamille))))
            ?? $plusSpecifique(array_values(array_filter($duConstructeur, fn(GuideVerification $l) => $l->estToutesFamilles())));
    }

    /**
     * Aligne la grille sur IPS :
     *   - code famille connu d'IPS  → libellé remplacé par celui d'IPS (agr_tab STA) ;
     *   - '*' (toutes les familles) → conservée telle quelle ;
     *   - sans code ou code inconnu d'IPS → ligne supprimée.
     *
     * @param bool $executer false = simulation (rien n'est modifié)
     * @return array<int, array{id: int, constructeurs: string, codes: string, avant: string, apres: ?string, action: string}>
     */
    public function synchroniserAvecIps(bool $executer): array
    {
        $libelles = $this->getLibellesIps();
        $rapport = [];

        foreach ($this->getLignes() as $ligne) {
            $codes = $ligne->getCodesFamille();
            $ligneRapport = [
                'id'            => $ligne->getId(),
                'constructeurs' => implode(',', $ligne->getConstructeurs()),
                'codes'         => implode(',', $codes),
                'avant'         => $ligne->getFamille(),
                'apres'         => $ligne->getFamille(),
                'action'        => 'inchangée',
            ];

            if ($ligne->estToutesFamilles()) {
                // pas de famille IPS : on garde la ligne et son libellé
            } elseif (count($codes) !== 1 || !array_key_exists($codes[0], $libelles)) {
                $ligneRapport['apres'] = null;
                $ligneRapport['action'] = empty($codes) ? 'supprimée (aucun code famille)' : 'supprimée (code inconnu d\'IPS)';
                if ($executer) {
                    $this->em->remove($ligne);
                }
            } elseif (($nouveau = self::libelleIps($codes[0], $libelles)) !== $ligne->getFamille()) {
                $ligneRapport['apres'] = $nouveau;
                $ligneRapport['action'] = 'libellé IPS';
                if ($executer) {
                    $ligne->setFamille($nouveau)->setModifiePar('synchronisation IPS');
                }
            }

            $rapport[] = $ligneRapport;
        }

        if ($executer) {
            $this->em->flush();
        }

        return $rapport;
    }

    /** @var array<string, string>|null libellés IPS (agr_tab STA) par code, lus une fois */
    private ?array $libellesIps = null;

    private function getLibellesIps(): array
    {
        return $this->libellesIps ??= (new GuideVerificationModel())->getLibellesFamilles();
    }

    /** Libellé IPS d'un code (le code lui-même si IPS n'a pas de libellé) */
    private static function libelleIps(string $code, array $libelles): string
    {
        return mb_substr(trim((string) ($libelles[$code] ?? '')) ?: $code, 0, 100);
    }

    private function verifierDoublon(GuideVerification $ligne, array $constructeurs, array $codesFamille): void
    {
        foreach ($this->getLignes() as $existante) {
            if (
                $existante->getId() !== $ligne->getId()
                && $existante->getConstructeurs() === $constructeurs
                && $existante->getCodesFamille() === $codesFamille
            ) {
                throw new InvalidArgumentException(sprintf(
                    'Une ligne existe déjà pour %s et la famille %s (« %s »).',
                    implode(', ', $constructeurs),
                    $codesFamille[0],
                    $existante->getFamille()
                ));
            }
        }
    }

    private function valider(array $saisie): array
    {
        // Un seul constructeur par ligne (select du formulaire)
        $constructeur = trim((string) ($saisie['constructeur'] ?? ''));
        if ($constructeur === '') {
            throw new InvalidArgumentException('Choisissez un constructeur.');
        }
        $constructeurs = [$this->constructeurService->normaliserCode($constructeur)];

        // Famille saisie « code - libellé » (autocomplétion IPS), ou « * » pour toutes les familles
        $saisieFamille = trim((string) ($saisie['famille'] ?? ''));
        if (!preg_match('/^([A-Za-z0-9]{1,5}|\*)\s*(?:-\s*(.*))?$/u', $saisieFamille, $m)) {
            throw new InvalidArgumentException('Choisissez une famille dans la liste proposée (« code - libellé », ex. 7 - FILTERS AND FLUIDS, ou * pour toutes les familles).');
        }
        $codeFamille = strtoupper($m[1]);
        if ($codeFamille === GuideVerification::TOUTES_FAMILLES) {
            $famille = trim($m[2] ?? '') ?: self::LIBELLE_TOUTES_FAMILLES;
        } else {
            // le libellé enregistré est toujours celui d'IPS
            $libelles = $this->getLibellesIps();
            if (!array_key_exists($codeFamille, $libelles)) {
                throw new InvalidArgumentException("La famille « $codeFamille » n'existe pas dans IPS. Choisissez une famille dans la liste proposée.");
            }
            $famille = self::libelleIps($codeFamille, $libelles);
        }
        if (mb_strlen($famille) > 100) {
            throw new InvalidArgumentException('Le libellé de la famille est trop long (100 caractères max).');
        }
        $codesFamille = [$codeFamille];

        $margeCible = $this->pourcentage($saisie['margeCible'] ?? null, 'La marge cible');
        if ($margeCible === null || $margeCible <= 0) {
            throw new InvalidArgumentException('La marge cible est obligatoire et doit être supérieure à 0.');
        }

        $remise = $this->pourcentage($saisie['remise'] ?? null, 'La remise autorisée');
        if ($remise !== null && $remise <= 0) {
            $remise = null; // 0 % = « Aucune »
        }

        return [
            'constructeurs' => $constructeurs,
            'famille'       => $famille,
            'margeCible'    => $margeCible,
            'remise'        => $remise,
            'codesFamille'  => $codesFamille,
        ];
    }

    private function pourcentage($valeur, string $libelle): ?float
    {
        if ($valeur === null || trim((string) $valeur) === '') {
            return null;
        }
        $texte = str_replace([',', '%', ' '], ['.', '', ''], (string) $valeur);
        if (!is_numeric($texte)) {
            throw new InvalidArgumentException("$libelle doit être un nombre.");
        }
        $nombre = round((float) $texte, 2);
        if ($nombre < 0 || $nombre >= 100) {
            throw new InvalidArgumentException("$libelle doit être comprise entre 0 et 100 %.");
        }
        return $nombre;
    }
}
