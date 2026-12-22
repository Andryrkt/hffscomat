-- Traçabilité de la modification de l'info client depuis la fiche détail DIT
ALTER TABLE demande_intervention ADD utilisateur_modif_client VARCHAR(100);
ALTER TABLE demande_intervention ADD date_modif_client DATETIME YEAR TO SECOND;
