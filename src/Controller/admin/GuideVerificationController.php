<?php

namespace App\Controller\admin;

use App\Controller\Controller;
use App\Entity\admin\GuideVerification;
use App\Model\admin\guideVerification\GuideVerificationModel;
use App\Service\Admin\GuideVerificationService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Throwable;

class GuideVerificationController extends Controller
{
    /**
     * @Route("/admin/guide-verification", name="guide_verification_index")
     */
    public function index()
    {
        $lignes = (new GuideVerificationService($this->getEntityManager()))->getLignes();

        return $this->render('admin/guide-verification/index.html.twig', [
            'lignes' => array_map(fn(GuideVerification $l) => $l->toArray(), $lignes),
        ]);
    }

    /**
     * Constructeurs proposés dans le select du formulaire
     *
     * @Route("/api/admin/guide-verification/constructeurs", name="api_guide_verification_constructeurs", methods={"GET"})
     */
    public function constructeurs()
    {
        return $this->lire(fn() => [
            'constructeurs' => (new GuideVerificationModel())->getConstructeurs($this->getCodeSociete()),
        ]);
    }

    /**
     * Familles IPS (code - libellé) d'un constructeur, pour l'autocomplétion du champ Famille
     *
     * @Route("/api/admin/guide-verification/familles/{constructeur}", name="api_guide_verification_familles", methods={"GET"}, requirements={"constructeur"="[A-Za-z0-9]{1,10}"})
     */
    public function familles(string $constructeur)
    {
        return $this->lire(fn() => [
            'familles' => (new GuideVerificationModel())->getFamilles(strtoupper($constructeur), $this->getCodeSociete()),
        ]);
    }

    /**
     * @Route("/api/admin/guide-verification/ajouter", name="api_guide_verification_ajouter", methods={"POST"})
     */
    public function ajouter(Request $request)
    {
        return $this->executer(function (GuideVerificationService $service) use ($request) {
            $ligne = $service->ajouter($this->lireJson($request), $this->getUserName())->toArray();
            $this->journaliser('ajout', $ligne);
            return ['ligne' => $ligne];
        });
    }

    /**
     * @Route("/api/admin/guide-verification/{id}/modifier", name="api_guide_verification_modifier", methods={"POST"}, requirements={"id"="\d+"})
     */
    public function modifier(Request $request, int $id)
    {
        return $this->executer(function (GuideVerificationService $service) use ($request, $id) {
            $ligne = $service->modifier($id, $this->lireJson($request), $this->getUserName())->toArray();
            $this->journaliser('modification', $ligne);
            return ['ligne' => $ligne];
        });
    }

    /**
     * @Route("/api/admin/guide-verification/{id}/supprimer", name="api_guide_verification_supprimer", methods={"POST"}, requirements={"id"="\d+"})
     */
    public function supprimer(int $id)
    {
        return $this->executer(function (GuideVerificationService $service) use ($id) {
            $ligne = $service->supprimer($id)->toArray();
            $this->journaliser('suppression', ['id' => $id] + $ligne);
            return ['ok' => true];
        });
    }

    private function executer(callable $action): JsonResponse
    {
        if (!$this->peutGererGuide()) {
            return new JsonResponse(['message' => 'Accès refusé'], 403);
        }

        try {
            return new JsonResponse($action(new GuideVerificationService($this->getEntityManager())));
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['message' => $e->getMessage()], 400);
        } catch (UniqueConstraintViolationException $e) {
            // deux admins ont enregistré la même ligne au même moment
            return new JsonResponse(['message' => 'Une ligne existe déjà pour ces constructeurs et cette famille.'], 400);
        } catch (Throwable $e) {
            error_log('[Guide de vérification] ' . $e->getMessage());
            return new JsonResponse(['message' => "Erreur lors de l'enregistrement."], 500);
        }
    }

    /** Lecture IPS pour le formulaire (admins seulement) */
    private function lire(callable $action): JsonResponse
    {
        if (!$this->peutGererGuide()) {
            return new JsonResponse(['message' => 'Accès refusé'], 403);
        }

        try {
            return new JsonResponse($action());
        } catch (Throwable $e) {
            error_log('[Guide de vérification] lecture IPS : ' . $e->getMessage());
            return new JsonResponse(['message' => 'Impossible de lire les données IPS.'], 500);
        }
    }

    /** Même droit que la page : celui qui peut voir le guide peut le modifier */
    private function peutGererGuide(): bool
    {
        return $this->getSecurityService()->hasAccesRoute('guide_verification_index');
    }

    private function getCodeSociete(): string
    {
        return $this->getSecurityService()->getCodeSocieteUser() ?? 'HF';
    }

    private function lireJson(Request $request): array
    {
        $data = json_decode($request->getContent(), true);
        return is_array($data) ? $data : [];
    }

    private function journaliser(string $action, array $ligne): void
    {
        error_log(sprintf('[Guide de vérification] %s par %s : %s', $action, $this->getUserName(), json_encode($ligne, JSON_UNESCAPED_UNICODE)));
    }
}
