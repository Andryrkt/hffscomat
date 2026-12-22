-- 1. DIT modifiées depuis la popup "Info client" avant correction : 'I' / 'E' au lieu de 'INTERNE' / 'EXTERNE'
--    (vérifier d'abord : SELECT numero_demande_dit, internet_externe FROM demande_intervention WHERE internet_externe IN ('I', 'E');)
UPDATE demande_intervention SET internet_externe = 'INTERNE' WHERE internet_externe = 'I';
UPDATE demande_intervention SET internet_externe = 'EXTERNE' WHERE internet_externe = 'E';

-- 1b. DIT créées depuis un OR avec 'Externe' (minuscules) : harmonisation en 'EXTERNE'
--    (vérifier d'abord : SELECT numero_demande_dit, internet_externe FROM demande_intervention
--     WHERE internet_externe <> UPPER(internet_externe);)
UPDATE demande_intervention SET internet_externe = UPPER(internet_externe)
 WHERE internet_externe <> UPPER(internet_externe);

-- 2. DIT externes créées depuis un OR : l'agence / service débiteur avait été rempli avec l'émetteur
--    (vérifier d'abord : SELECT numero_demande_dit, agence_service_debiteur FROM demande_intervention
--     WHERE source_creation = 'OR' AND UPPER(internet_externe) = 'EXTERNE' AND agence_service_debiteur IS NOT NULL;)
UPDATE demande_intervention
   SET agence_debiteur_id = NULL, service_debiteur_id = NULL, agence_service_debiteur = NULL
 WHERE source_creation = 'OR'
   AND UPPER(internet_externe) = 'EXTERNE';
