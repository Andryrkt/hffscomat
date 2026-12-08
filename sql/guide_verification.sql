-- ============================================================
-- Table : guide_verification (SQL Server)
-- Guide de vérification des prix : marge cible et remise autorisée
-- par constructeur(s) et famille. Gérée dans Admin > Guide de vérification.
--
-- constructeurs : codes IPS séparés par des virgules (ex. 'CAT' ou 'CAT,MFN,IVE')
-- marge_cible   : en % (ex. 38.20)
-- remise        : en %, NULL = « Aucune »
-- codes_famille : codes IPS abse_fams1 séparés par des virgules ('*' = toutes les familles, NULL = jamais appliquée)
--                 (colonne ajoutée sur une base existante par sql/autovalidation_verification_prix.sql)
-- Le seuil minimum n'est pas stocké, il est calculé par l'application :
--     seuil = 1 - (1 - marge_cible) / (1 - remise)
-- ============================================================

CREATE TABLE
    guide_verification (
        id INT IDENTITY (1, 1) NOT NULL,
        constructeurs VARCHAR(255) NOT NULL,
        famille NVARCHAR(100) NOT NULL,
        marge_cible DECIMAL(5, 2) NOT NULL,
        remise DECIMAL(5, 2) NULL,
        codes_famille VARCHAR(255) NULL,
        modifie_par VARCHAR(100) NULL,
        date_creation DATETIME2 NOT NULL CONSTRAINT DF_guide_verification_date_creation DEFAULT GETDATE(),
        date_modification DATETIME2 NOT NULL CONSTRAINT DF_guide_verification_date_modification DEFAULT GETDATE(),
        CONSTRAINT PK_guide_verification PRIMARY KEY (id),
        CONSTRAINT UQ_guide_verification_constructeurs_famille UNIQUE (constructeurs, famille),
        CONSTRAINT CK_guide_verification_marge_cible CHECK (marge_cible > 0 AND marge_cible < 100),
        CONSTRAINT CK_guide_verification_remise CHECK (remise IS NULL OR (remise > 0 AND remise < 100))
    );

-- Données de référence
INSERT INTO guide_verification (constructeurs, famille, marge_cible, remise, codes_famille) VALUES
    ('CAT', N'Filtres & Fluides', 38.20, 5, '7'),
    ('CAT', N'Batteries (liste définie)', 35.00, NULL, NULL),
    ('CAT', N'Kits de joints', 40.00, NULL, 'A11'),
    ('ENG', N'Huiles', 30.00, NULL, '*'),
    ('MFN', N'Filtres & Fluides', 40.00, 5, '7'),
    ('IVE', N'Filtres', 40.00, 5, '7'),
    ('KUB', N'Filtres & Fluides', 40.00, 5, '7'),
    ('PEK', N'Filtres & Fluides', 40.00, 5, '7'),
    ('SKF', N'Toutes', 40.10, 5, '*'),
    ('CAT,MFN,IVE,SKF,KUB,PEK', N'Autres familles', 50.00, 5, '*');
