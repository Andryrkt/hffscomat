<?php

namespace App\Controller\admin;

use App\Controller\Controller;
use App\Constants\admin\ConstructeurConstant;
use App\Service\Admin\ConstructeurListeService;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Throwable;

class ConstructeurController extends Controller
{
    /**
     * @Route("/admin/constructeur", name="constructeur_index")
     */
    public function index()
    {
        return $this->render('admin/constructeur/index.html.twig', [
            'definitions' => ConstructeurConstant::LISTES,
            'listes'      => (new ConstructeurListeService())->getListes(),
        ]);
    }

    /**
     * @Route("/api/admin/constructeur/{liste}/ajouter", name="api_constructeur_ajouter", methods={"POST"})
     */
    public function ajouter(Request $request, string $liste)
    {
        return $this->modifier($request, $liste, 'ajouter');
    }

    /**
     * @Route("/api/admin/constructeur/{liste}/supprimer", name="api_constructeur_supprimer", methods={"POST"})
     */
    public function supprimer(Request $request, string $liste)
    {
        return $this->modifier($request, $liste, 'supprimer');
    }

    private function modifier(Request $request, string $liste, string $action): JsonResponse
    {
        // même droit que la page Constructeurs
        if (!$this->getSecurityService()->hasAccesRoute('constructeur_index')) {
            return new JsonResponse(['message' => 'Accès refusé'], 403);
        }

        $payload = json_decode($request->getContent(), true);
        $code = is_array($payload) ? (string) ($payload['code'] ?? '') : '';

        try {
            $codes = (new ConstructeurListeService())->{$action}($liste, $code);
        } catch (InvalidArgumentException $e) {
            return new JsonResponse(['message' => $e->getMessage()], 400);
        } catch (Throwable $e) {
            error_log('[Constructeurs] ' . $e->getMessage());
            return new JsonResponse(['message' => "Erreur lors de l'enregistrement de la liste."], 500);
        }

        error_log(sprintf('[Constructeurs] %s : %s « %s » par %s', $liste, $action, strtoupper(trim($code)), $this->getUserName()));

        return new JsonResponse(['codes' => $codes]);
    }
}
