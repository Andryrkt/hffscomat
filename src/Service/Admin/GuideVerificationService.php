<?php

namespace App\Service\Admin;

use App\Entity\admin\GuideVerification;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

/**
 * Guide de vérification des prix : marges cibles par constructeur / famille,
 * gérées dans Admin > Guide de vérification. Table SQL Server : guide_verification.
 */
class GuideVerificationService
{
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
        $this->verifierDoublon($ligne, $valeurs['constructeurs'], $valeurs['famille']);

        $ligne->setConstructeurs($valeurs['constructeurs'])
            ->setFamille($valeurs['famille'])
            ->setMargeCible($valeurs['margeCible'])
            ->setRemise($valeurs['remise'])
            ->setModifiePar($utilisateur);
    }

    private function verifierDoublon(GuideVerification $ligne, array $constructeurs, string $famille): void
    {
        $existante = $this->em->getRepository(GuideVerification::class)->findOneBy([
            'constructeurs' => implode(',', $constructeurs),
            'famille'       => $famille,
        ]);
        if ($existante !== null && $existante->getId() !== $ligne->getId()) {
            throw new InvalidArgumentException('Une ligne existe déjà pour ces constructeurs et cette famille.');
        }
    }

    private function valider(array $saisie): array
    {
        // Constructeurs : tableau ou texte séparé par des virgules / espaces
        $brut = $saisie['constructeurs'] ?? [];
        if (is_string($brut)) {
            $brut = preg_split('/[\s,;]+/', $brut, -1, PREG_SPLIT_NO_EMPTY);
        }
        if (!is_array($brut)) {
            $brut = [];
        }
        $constructeurs = array_values(array_unique(array_map(
            fn($c) => $this->constructeurService->normaliserCode((string) $c),
            array_filter($brut, fn($c) => trim((string) $c) !== '')
        )));
        if (empty($constructeurs)) {
            throw new InvalidArgumentException('Indiquez au moins un constructeur.');
        }
        if (strlen(implode(',', $constructeurs)) > 255) {
            throw new InvalidArgumentException('Trop de constructeurs sur une même ligne (255 caractères max).');
        }

        $famille = trim((string) ($saisie['famille'] ?? ''));
        if ($famille === '' || mb_strlen($famille) > 100) {
            throw new InvalidArgumentException('La famille est obligatoire (100 caractères max).');
        }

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
