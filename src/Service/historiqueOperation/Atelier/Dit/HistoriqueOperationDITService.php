<?php

namespace App\Service\historiqueOperation\Atelier\Dit;


use App\Entity\admin\historisation\documentOperation\TypeDocument;
use App\Service\historiqueOperation\HistoriqueOperationService;
use Doctrine\ORM\EntityManagerInterface;

class HistoriqueOperationDITService extends HistoriqueOperationService
{
    public function __construct(EntityManagerInterface $em)
    {
        parent::__construct($em, TypeDocument::TYPE_DOCUMENT_DIT_ID);
    }

    /**
     * Historise une MODIFICATION de la DIT et redirige vers sa fiche détail
     */
    public function sendNotificationModificationDetail(string $message, string $numDit, bool $success = false)
    {
        $this->sendNotification($message, $numDit, 'dit_detail', 3, $success, null, '', ['numDit' => $numDit], []);
    }
}
