-- ============================================================
-- Guide de vérification : une ligne = un seul constructeur (SQL Server)
-- Découpe la ligne « Autres familles » (CAT,MFN,IVE,SKF,KUB,PEK) en une ligne par constructeur.
--
-- SKF n'est pas recréé : sa ligne « Toutes » (codes '*') s'applique déjà à toutes ses familles
-- et l'emportait déjà sur « Autres familles ». Le résultat de l'autovalidation est inchangé.
-- ============================================================

BEGIN TRANSACTION;

INSERT INTO guide_verification (constructeurs, famille, marge_cible, remise, codes_famille, modifie_par)
SELECT c.code, g.famille, g.marge_cible, g.remise, g.codes_famille, 'script un constructeur'
FROM guide_verification g
CROSS JOIN (VALUES ('CAT'), ('MFN'), ('IVE'), ('KUB'), ('PEK')) AS c (code)
WHERE g.constructeurs = 'CAT,MFN,IVE,SKF,KUB,PEK';

DELETE FROM guide_verification WHERE constructeurs = 'CAT,MFN,IVE,SKF,KUB,PEK';

COMMIT;

-- contrôle : plus aucune ligne à plusieurs constructeurs
SELECT id, constructeurs, famille, codes_famille FROM guide_verification ORDER BY constructeurs, famille;
