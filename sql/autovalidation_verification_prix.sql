-- ============================================================
-- Autovalidation de la vérification de prix des devis négoce
-- ============================================================


-- ------------------------------------------------------------
-- 1) INFORMIX (ir_scomat:regix) : résultat de l'autovalidation enregistré à la soumission
--    'OUI' si toutes les lignes du devis passent le contrôle du guide de vérification, sinon 'NON'
-- ------------------------------------------------------------
ALTER TABLE devis_soumis_a_validation_neg ADD (autovalidation VARCHAR(3) DEFAULT 'NON');


-- ------------------------------------------------------------
-- 2) SQL SERVER (SCOMAT_INTRANET) : codes famille IPS de chaque ligne du guide
--    = codes abse_fams1 (table agr_tab, atab_nom = 'STA'), séparés par des virgules
--    '*'  = toutes les familles du constructeur (utilisée si aucune ligne plus précise ne correspond)
--    NULL = ligne jamais appliquée (ex. « Batteries (liste définie) » tant que ses codes ne sont pas définis)
-- ------------------------------------------------------------
ALTER TABLE guide_verification ADD codes_famille VARCHAR(255) NULL;
GO

UPDATE guide_verification SET codes_famille = '7'   WHERE famille = N'Filtres & Fluides';  -- 7 = FILTERS AND FLUIDS
UPDATE guide_verification SET codes_famille = '7'   WHERE famille = N'Filtres';            -- IVE
UPDATE guide_verification SET codes_famille = 'A11' WHERE famille = N'Kits de joints';     -- A11 = SEALS AND GASKETS
UPDATE guide_verification SET codes_famille = '*'   WHERE famille IN (N'Huiles', N'Toutes', N'Autres familles');
-- « Batteries (liste définie) » : laissé à NULL, codes à renseigner dans Admin > Guide de vérification


-- ============================================================
-- Autovalidation de la vérification de prix des devis atelier (DIT, type VP)
-- ============================================================

-- ------------------------------------------------------------
-- 3) INFORMIX (ir_scomat:regix) : résultat de l'autovalidation enregistré à la soumission du devis atelier
--    'OUI' / 'NON' pour une vérification de prix (VP), NULL pour une validation atelier (VA)
--    Un devis contenant une ligne exceptionnelle (slor_excep = 1) n'est jamais autovalidé.
--    À exécuter AVANT la mise en production (la soumission échoue si la colonne n'existe pas).
-- ------------------------------------------------------------
ALTER TABLE devis_soumis_a_validation ADD (autovalidation VARCHAR(3));
