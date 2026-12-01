-- ============================================================================
-- Portage — Index de performance : menu Clients + pages détail/statistiques
-- Fichier   : database/sql/2026_12_01_add_clients_and_show_page_indexes.sql
-- Cible     : MySQL 5.7+ / MariaDB 10.x (testé MySQL 9.x, InnoDB)
-- Effet     : AJOUTE uniquement des index (aucune donnée modifiée/supprimée)
-- Idempotent: oui (chaque index n'est créé que s'il n'existe pas déjà)
--
-- PRÉREQUIS : sauvegarde préalable de la base (obligatoire)
--   mysqldump -u root -p portage > D:\backups-portage\portage_before_indexes.sql
--
-- EXÉCUTION :
--   mysql -u root -p portage < database/sql/2026_12_01_add_clients_and_show_page_indexes.sql
--   (ou coller le contenu dans phpMyAdmin / HeidiSQL)
--
-- ATTENTION : la création d'index verrouille brièvement les tables concernées.
--             À exécuter hors heures de pointe sur un volume important.
--
-- NOTE : ce script est complémentaire de
--        database/sql/2026_11_24_add_performance_indexes_to_factures.sql
--        Les index factures communs réutilisent volontairement les mêmes noms,
--        la procédure évite donc tout doublon si l'autre script a déjà tourné.
-- ============================================================================

-- Procédure utilitaire : ajoute un index seulement s'il n'existe pas déjà.
DROP PROCEDURE IF EXISTS add_index_if_not_exists;

DELIMITER $$

CREATE PROCEDURE add_index_if_not_exists(
    IN p_table   VARCHAR(64),
    IN p_index   VARCHAR(64),
    IN p_columns VARCHAR(255)
)
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME   = p_table
          AND INDEX_NAME   = p_index
    ) THEN
        SET @ddl = CONCAT(
            'ALTER TABLE `', p_table, '` ADD INDEX `', p_index, '` (', p_columns, ')'
        );
        PREPARE stmt FROM @ddl;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

DELIMITER ;

-- ============================================================================
-- 1) CLIENTS — liste, filtres, tri et autocomplétion
--    Le scope SoftDeletes ajoute systématiquement `deleted_at IS NULL` : il est
--    placé en tête des index composites pour rester utilisable.
-- ============================================================================

-- Tri par défaut de la liste (created_at DESC) avec le filtre SoftDeletes.
CALL add_index_if_not_exists(
    'clients', 'clients_deleted_at_created_at_index', '`deleted_at`, `created_at`'
);

-- Filtre statut (actif/inactif) + tri par défaut.
CALL add_index_if_not_exists(
    'clients', 'clients_deleted_at_statut_created_at_index', '`deleted_at`, `statut`, `created_at`'
);

-- Filtre devise + tri par défaut.
CALL add_index_if_not_exists(
    'clients', 'clients_deleted_at_devise_created_at_index', '`deleted_at`, `devise`, `created_at`'
);

-- Tri par nom (colonne triable de la liste).
CALL add_index_if_not_exists(
    'clients', 'clients_deleted_at_nom_index', '`deleted_at`, `nom`'
);

-- Autocomplétion /api/clients/search : statut actif + ORDER BY nom.
CALL add_index_if_not_exists(
    'clients', 'clients_deleted_at_statut_nom_index', '`deleted_at`, `statut`, `nom`'
);

-- ============================================================================
-- 2) MISSIONS — page détail client/fournisseur et évolution annuelle
-- ============================================================================

-- Liste des missions d'un client + GROUP BY YEAR(date_debut).
CALL add_index_if_not_exists(
    'missions', 'missions_client_id_date_debut_index', '`client_id`, `date_debut`'
);

-- Comptage en cours / terminées d'un client (date_fin NULL / NOT NULL).
CALL add_index_if_not_exists(
    'missions', 'missions_client_id_date_fin_index', '`client_id`, `date_fin`'
);

-- Page détail fournisseur.
CALL add_index_if_not_exists(
    'missions', 'missions_fournisseur_id_date_debut_index', '`fournisseur_id`, `date_debut`'
);

-- ============================================================================
-- 3) FACTURES — page détail client/fournisseur et filtres globaux
-- ============================================================================

-- Page détail client + GROUP BY YEAR(date_facture).
-- (nom réutilisé tel quel par le script factures existant)
CALL add_index_if_not_exists(
    'factures', 'factures_client_id_date_facture_index', '`client_id`, `date_facture`'
);

-- Statistiques client réglé / impayé (COUNT/SUM conditionnels).
CALL add_index_if_not_exists(
    'factures', 'factures_client_id_date_reglement_index', '`client_id`, `date_reglement`'
);

-- Page détail fournisseur.
CALL add_index_if_not_exists(
    'factures', 'factures_fournisseur_id_date_facture_index', '`fournisseur_id`, `date_facture`'
);

-- Listes globales : réglée / non réglée.
-- (nom réutilisé tel quel par le script factures existant)
CALL add_index_if_not_exists(
    'factures', 'factures_date_reglement_index', '`date_reglement`'
);

-- Filtre « en retard » : statut actif + échéance dépassée.
CALL add_index_if_not_exists(
    'factures', 'factures_statut_date_echeance_index', '`statut`, `date_echeance`'
);

-- Filtre par période (colonne DATE, premier jour du mois).
-- (nom réutilisé tel quel par le script factures existant)
CALL add_index_if_not_exists(
    'factures', 'factures_periode_index', '`periode`'
);

-- ============================================================================
-- 4) PAIEMENTS — liste filtrée par client + date
-- ============================================================================

CALL add_index_if_not_exists(
    'paiements', 'paiements_client_id_date_paiement_index', '`client_id`, `date_paiement`'
);

-- ============================================================================
-- 5) ANNUAIRES — tri par nom des listes filtrées par statut
-- ============================================================================

CALL add_index_if_not_exists(
    'consultants', 'consultants_deleted_at_statut_nom_index', '`deleted_at`, `statut`, `nom`'
);

CALL add_index_if_not_exists(
    'fournisseurs', 'fournisseurs_deleted_at_statut_nom_index', '`deleted_at`, `statut`, `nom`'
);

DROP PROCEDURE IF EXISTS add_index_if_not_exists;

-- Rafraîchit les statistiques de l'optimiseur après création des index.
ANALYZE TABLE
    `clients`, `missions`, `factures`, `paiements`, `consultants`, `fournisseurs`;

-- ============================================================================
-- ROLLBACK (à exécuter manuellement si nécessaire — supprime uniquement les
-- index ci-dessus, aucune donnée) :
--
-- ALTER TABLE `clients` DROP INDEX `clients_deleted_at_created_at_index`;
-- ALTER TABLE `clients` DROP INDEX `clients_deleted_at_statut_created_at_index`;
-- ALTER TABLE `clients` DROP INDEX `clients_deleted_at_devise_created_at_index`;
-- ALTER TABLE `clients` DROP INDEX `clients_deleted_at_nom_index`;
-- ALTER TABLE `clients` DROP INDEX `clients_deleted_at_statut_nom_index`;
-- ALTER TABLE `missions` DROP INDEX `missions_client_id_date_debut_index`;
-- ALTER TABLE `missions` DROP INDEX `missions_client_id_date_fin_index`;
-- ALTER TABLE `missions` DROP INDEX `missions_fournisseur_id_date_debut_index`;
-- ALTER TABLE `factures` DROP INDEX `factures_client_id_date_facture_index`;
-- ALTER TABLE `factures` DROP INDEX `factures_client_id_date_reglement_index`;
-- ALTER TABLE `factures` DROP INDEX `factures_fournisseur_id_date_facture_index`;
-- ALTER TABLE `factures` DROP INDEX `factures_date_reglement_index`;
-- ALTER TABLE `factures` DROP INDEX `factures_statut_date_echeance_index`;
-- ALTER TABLE `factures` DROP INDEX `factures_periode_index`;
-- ALTER TABLE `paiements` DROP INDEX `paiements_client_id_date_paiement_index`;
-- ALTER TABLE `consultants` DROP INDEX `consultants_deleted_at_statut_nom_index`;
-- ALTER TABLE `fournisseurs` DROP INDEX `fournisseurs_deleted_at_statut_nom_index`;
-- ============================================================================

-- Vérification :
-- SHOW INDEX FROM `clients`;
-- SHOW INDEX FROM `missions`;
-- SHOW INDEX FROM `factures`;
-- SHOW INDEX FROM `paiements`;
