-- ============================================================================
-- Portage — Patch des modes de livraison des clients
-- Fichier   : database/sql/2026_12_02_patch_clients_mode_livraison.sql
-- Cible     : MySQL 5.7+ / 8.x / 9.x (colonne clients.mode_livraison de type JSON)
--
-- RÈGLES APPLIQUÉES (ajout uniquement, aucun mode existant n'est retiré) :
--   1. telephone renseigné             => ajoute "Whatsapp" si absent
--   2. notifyto ET notifycc renseignés => ajoute "Email"    si absent
--
-- Idempotent : oui. JSON_CONTAINS évite les doublons ; relancer le script
--              ne modifie plus rien.
-- Les clients supprimés (soft delete) sont également traités (aucun filtre
-- sur deleted_at).
--
-- PRÉREQUIS : sauvegarde obligatoire avant exécution
--   mysqldump -u root -p portage > D:\backups-portage\portage_before_patch_modes.sql
--
-- EXÉCUTION :
--   mysql -u root -p portage < database/sql/2026_12_02_patch_clients_mode_livraison.sql
--   (ou coller le contenu dans phpMyAdmin / HeidiSQL)
--
-- APERÇU AVANT MODIFICATION (optionnel) :
--   SELECT id, nom, telephone, notifyto, notifycc, mode_livraison
--   FROM clients
--   WHERE (telephone IS NOT NULL AND TRIM(telephone) <> '')
--      OR (notifyto IS NOT NULL AND TRIM(notifyto) <> ''
--          AND notifycc IS NOT NULL AND TRIM(notifycc) <> '');
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1) WhatsApp : telephone renseigné
-- ----------------------------------------------------------------------------
UPDATE clients
SET mode_livraison = CASE
        WHEN mode_livraison IS NULL
            THEN JSON_ARRAY('Whatsapp')

        -- Valeur legacy non JSON (colonne VARCHAR d'origine) : "Papier"
        WHEN JSON_VALID(mode_livraison) = 0
            THEN CASE
                     WHEN TRIM(BOTH '"' FROM mode_livraison) = ''
                         THEN JSON_ARRAY('Whatsapp')
                     WHEN TRIM(BOTH '"' FROM mode_livraison) = 'Whatsapp'
                         THEN JSON_ARRAY('Whatsapp')
                     ELSE JSON_ARRAY(TRIM(BOTH '"' FROM mode_livraison), 'Whatsapp')
                 END

        WHEN JSON_TYPE(mode_livraison) = 'NULL'
            THEN JSON_ARRAY('Whatsapp')

        WHEN JSON_TYPE(mode_livraison) = 'ARRAY'
            THEN IF(
                     JSON_CONTAINS(mode_livraison, JSON_QUOTE('Whatsapp')),
                     mode_livraison,
                     JSON_ARRAY_APPEND(mode_livraison, '$', 'Whatsapp')
                 )

        -- Valeur legacy JSON scalaire : "Papier"
        WHEN JSON_TYPE(mode_livraison) = 'STRING'
            THEN CASE
                     WHEN TRIM(JSON_UNQUOTE(mode_livraison)) = ''
                         THEN JSON_ARRAY('Whatsapp')

                     WHEN JSON_VALID(JSON_UNQUOTE(mode_livraison)) = 0
                         THEN IF(
                                  JSON_UNQUOTE(mode_livraison) = 'Whatsapp',
                                  JSON_ARRAY('Whatsapp'),
                                  JSON_ARRAY(JSON_UNQUOTE(mode_livraison), 'Whatsapp')
                              )

                     -- Tableau double-encodé legacy : "[\"Papier\"]"
                     WHEN JSON_TYPE(JSON_UNQUOTE(mode_livraison)) = 'ARRAY'
                         THEN IF(
                                  JSON_CONTAINS(JSON_UNQUOTE(mode_livraison), JSON_QUOTE('Whatsapp')),
                                  JSON_UNQUOTE(mode_livraison),
                                  JSON_ARRAY_APPEND(JSON_UNQUOTE(mode_livraison), '$', 'Whatsapp')
                              )

                     ELSE JSON_ARRAY(JSON_UNQUOTE(mode_livraison), 'Whatsapp')
                 END

        ELSE JSON_ARRAY('Whatsapp')
    END,
    updated_at = NOW()
WHERE telephone IS NOT NULL
  AND TRIM(telephone) <> '';

-- ----------------------------------------------------------------------------
-- 2) Email : notifyto ET notifycc renseignés
-- ----------------------------------------------------------------------------
UPDATE clients
SET mode_livraison = CASE
        WHEN mode_livraison IS NULL
            THEN JSON_ARRAY('Email')

        WHEN JSON_VALID(mode_livraison) = 0
            THEN CASE
                     WHEN TRIM(BOTH '"' FROM mode_livraison) = ''
                         THEN JSON_ARRAY('Email')
                     WHEN TRIM(BOTH '"' FROM mode_livraison) = 'Email'
                         THEN JSON_ARRAY('Email')
                     ELSE JSON_ARRAY(TRIM(BOTH '"' FROM mode_livraison), 'Email')
                 END

        WHEN JSON_TYPE(mode_livraison) = 'NULL'
            THEN JSON_ARRAY('Email')

        WHEN JSON_TYPE(mode_livraison) = 'ARRAY'
            THEN IF(
                     JSON_CONTAINS(mode_livraison, JSON_QUOTE('Email')),
                     mode_livraison,
                     JSON_ARRAY_APPEND(mode_livraison, '$', 'Email')
                 )

        WHEN JSON_TYPE(mode_livraison) = 'STRING'
            THEN CASE
                     WHEN TRIM(JSON_UNQUOTE(mode_livraison)) = ''
                         THEN JSON_ARRAY('Email')

                     WHEN JSON_VALID(JSON_UNQUOTE(mode_livraison)) = 0
                         THEN IF(
                                  JSON_UNQUOTE(mode_livraison) = 'Email',
                                  JSON_ARRAY('Email'),
                                  JSON_ARRAY(JSON_UNQUOTE(mode_livraison), 'Email')
                              )

                     WHEN JSON_TYPE(JSON_UNQUOTE(mode_livraison)) = 'ARRAY'
                         THEN IF(
                                  JSON_CONTAINS(JSON_UNQUOTE(mode_livraison), JSON_QUOTE('Email')),
                                  JSON_UNQUOTE(mode_livraison),
                                  JSON_ARRAY_APPEND(JSON_UNQUOTE(mode_livraison), '$', 'Email')
                              )

                     ELSE JSON_ARRAY(JSON_UNQUOTE(mode_livraison), 'Email')
                 END

        ELSE JSON_ARRAY('Email')
    END,
    updated_at = NOW()
WHERE notifyto IS NOT NULL
  AND TRIM(notifyto) <> ''
  AND notifycc IS NOT NULL
  AND TRIM(notifycc) <> '';

-- ----------------------------------------------------------------------------
-- Vérification : comptage des clients par mode après patch
-- ----------------------------------------------------------------------------
SELECT
    SUM(JSON_CONTAINS(COALESCE(mode_livraison, JSON_ARRAY()), JSON_QUOTE('Papier')))   AS nb_papier,
    SUM(JSON_CONTAINS(COALESCE(mode_livraison, JSON_ARRAY()), JSON_QUOTE('Email')))    AS nb_email,
    SUM(JSON_CONTAINS(COALESCE(mode_livraison, JSON_ARRAY()), JSON_QUOTE('Whatsapp'))) AS nb_whatsapp,
    COUNT(*) AS nb_clients
FROM clients;
