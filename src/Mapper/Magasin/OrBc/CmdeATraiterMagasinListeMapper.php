<?php

namespace App\Mapper\Magasin\OrBc;

use App\Dto\Magasin\OrBc\CmdeATraitrerMagasinDto;



class CmdeATraiterMagasinListeMapper
{
    public function map(array $data): array
    {
        return array_map(function ($item) {
            $dto = new CmdeATraitrerMagasinDto();
            $dto->type_doc      = $item['type_doc'] ?? null;
            $dto->numero_doc    = $item['numero_doc'] ?? null;
            if (!empty($item['date_doc'])) {
                try {
                    $dto->date_doc      = new \DateTime($item['date_doc']);
                } catch (\Exception $e) {
                    $dto->date_doc      = null;
                }
            }
            $dto->numero_ligne  = $item['numero_ligne'] ?? null;
            $dto->constructeur  = $item['constructeur'] ?? null;
            $dto->reference     = $item['reference'] ?? null;
            $dto->designation   = $item['designation'] ?? null;
            $dto->qte_demandee  = (float) ($item['qte_demandee'] ?? 0);
            $dto->qte_reliquat  = (float) ($item['qte_reliquat'] ?? 0);
            $dto->qte_reservee  = (float) ($item['qte_reservee'] ?? 0);
            $dto->type_cmde   = $item['type_cmde'] ?? null;


            if (!empty($item['date_alloc'])) {
                try {
                    $dto->date_alloc = new \DateTime($item['date_alloc']);
                } catch (\Exception $e) {
                    $dto->date_alloc = null;
                }
            }

            return $dto;
        }, $data);
    }
}
