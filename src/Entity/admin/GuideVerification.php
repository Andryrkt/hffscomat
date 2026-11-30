<?php

namespace App\Entity\admin;

use App\Entity\Traits\DateTrait;
use Doctrine\ORM\Mapping as ORM;

/**
 * Ligne du guide de vérification des prix (Admin > Guide de vérification).
 * Script de création : sql/guide_verification.sql
 *
 * @ORM\Entity
 * @ORM\Table(name="guide_verification")
 * @ORM\HasLifecycleCallbacks
 */
class GuideVerification
{
    use DateTrait;

    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * Codes IPS séparés par des virgules
     *
     * @ORM\Column(type="string", name="constructeurs", length=255)
     */
    private string $constructeurs = '';

    /**
     * @ORM\Column(type="string", name="famille", length=100)
     */
    private string $famille = '';

    /**
     * @ORM\Column(type="decimal", name="marge_cible", precision=5, scale=2)
     */
    private $margeCible;

    /**
     * @ORM\Column(type="decimal", name="remise", precision=5, scale=2, nullable=true)
     */
    private $remise;

    /**
     * Codes famille IPS (abse_fams1) séparés par des virgules.
     * '*' = toutes les familles du constructeur, null = ligne jamais appliquée.
     *
     * @ORM\Column(type="string", name="codes_famille", length=255, nullable=true)
     */
    private ?string $codesFamille = null;

    /**
     * @ORM\Column(type="string", name="modifie_par", length=100, nullable=true)
     */
    private ?string $modifiePar = null;

    public const TOUTES_FAMILLES = '*';

    public function getId(): ?int
    {
        return $this->id;
    }

    /** @return string[] */
    public function getConstructeurs(): array
    {
        return $this->constructeurs === '' ? [] : explode(',', $this->constructeurs);
    }

    /** @param string[] $constructeurs */
    public function setConstructeurs(array $constructeurs): self
    {
        $this->constructeurs = implode(',', $constructeurs);
        return $this;
    }

    public function getFamille(): string
    {
        return $this->famille;
    }

    public function setFamille(string $famille): self
    {
        $this->famille = $famille;
        return $this;
    }

    public function getMargeCible(): float
    {
        return (float) $this->margeCible;
    }

    public function setMargeCible(float $margeCible): self
    {
        $this->margeCible = number_format($margeCible, 2, '.', '');
        return $this;
    }

    public function getRemise(): ?float
    {
        return $this->remise === null ? null : (float) $this->remise;
    }

    public function setRemise(?float $remise): self
    {
        $this->remise = $remise === null ? null : number_format($remise, 2, '.', '');
        return $this;
    }

    /** @return string[] */
    public function getCodesFamille(): array
    {
        return ($this->codesFamille === null || $this->codesFamille === '') ? [] : explode(',', $this->codesFamille);
    }

    /** @param string[] $codes */
    public function setCodesFamille(array $codes): self
    {
        $this->codesFamille = empty($codes) ? null : implode(',', $codes);
        return $this;
    }

    public function concerneConstructeur(string $constructeur): bool
    {
        return in_array($constructeur, $this->getConstructeurs(), true);
    }

    /** La ligne vaut pour toutes les familles du constructeur (repli) */
    public function estToutesFamilles(): bool
    {
        return $this->getCodesFamille() === [self::TOUTES_FAMILLES];
    }

    /** La ligne cite explicitement ce code famille */
    public function citeFamille(?string $codeFamille): bool
    {
        return $codeFamille !== null && $codeFamille !== '' && in_array($codeFamille, $this->getCodesFamille(), true);
    }

    public function getModifiePar(): ?string
    {
        return $this->modifiePar;
    }

    public function setModifiePar(?string $modifiePar): self
    {
        $this->modifiePar = $modifiePar;
        return $this;
    }

    /**
     * Seuil minimum = marge restante après application de la remise maximale :
     *     1 - (1 - marge) / (1 - remise)
     */
    public function getSeuilMinimum(): float
    {
        $remise = $this->getRemise() ?? 0.0;
        return round((1 - (1 - $this->getMargeCible() / 100) / (1 - $remise / 100)) * 100, 2);
    }

    public function toArray(): array
    {
        return [
            'id'            => $this->getId(),
            'constructeurs' => $this->getConstructeurs(),
            'famille'       => $this->getFamille(),
            'margeCible'    => $this->getMargeCible(),
            'remise'        => $this->getRemise(),
            'codesFamille'  => $this->getCodesFamille(),
            'seuilMinimum'  => $this->getSeuilMinimum(),
        ];
    }
}
