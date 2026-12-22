<?php

namespace App\Api\Atelier\Dit;

use App\Controller\Controller;
use App\Model\Atelier\Dit\DitModel;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

class MaterielApi extends Controller
{
    /**
     * @Route("/api/fetch-all-materiel", name="api_fetch_all_materiel", methods={"GET"})
     * cette fonctin permet d'envoyer les informations materiels en ajax
     */
    public function fetchMateriel()
    {
        $ditModel = new DitModel();
        // Récupérer les données depuis le modèle
        $data = $ditModel->findAll();

        // Vérifiez si les données existent
        if (!$data) {
            return new JsonResponse(['error' => 'No material found'], Response::HTTP_NOT_FOUND);
        }
        header("Content-type:application/json");

        $jsonData = json_encode($data);

        $this->testJson($jsonData);
    }

    /**
     * @Route("/api/autocomplete/all-client", name="api_autocomplete_all_client", methods={"GET"})
     */
    public function autocompleteAllClient()
    {
        $ditModel = new DitModel();
        $clients = $ditModel->getAllClients($this->getSecurityService()->getCodeSocieteUser());

        return new JsonResponse($clients);
    }
}
