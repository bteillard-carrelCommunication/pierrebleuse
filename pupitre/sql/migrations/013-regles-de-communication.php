<?php
/**
 * Migration 013 : règles de préparation de la communication.
 *
 * Des règles préparent d'elles-mêmes les actions de communication (inclus/regles.php) : la lettre du
 * mois, la lettre trimestrielle, les publications d'annonce de chaque concert. Une action préparée par
 * une règle porte la clé de son occurrence (`communications.regle` : « lettre-mois:2026-12 »,
 * « annonce:c12:instagram ») ; elle reste une action comme les autres, qui se corrige, se complète ou se
 * supprime à la main. `regles_occurrences` retient chaque occurrence déjà préparée : une action
 * supprimée à la main n'est pas recréée par la règle.
 *
 * `communications.proposition` reçoit le texte que l'IA propose pour une publication (rédigé d'après la
 * fiche du concert) : il ne devient le texte de la publication que lorsqu'une personne le reprend.
 *
 * Défaire : les colonnes et la table sont retirées ; les actions préparées restent, sans leur clé.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Règles de préparation de la communication ; texte proposé par l\'IA pour une publication',

    'monter' => function () {
        bd_colonne_ajouter('communications', 'regle', "VARCHAR(80) NOT NULL DEFAULT '' COMMENT 'occurrence de la règle qui a préparé cette action ; vide : action créée à la main' AFTER origine");
        bd_colonne_ajouter('communications', 'proposition', "TEXT NULL COMMENT 'texte proposé par l''IA, tant qu''il n''a pas été repris ou écarté'");
        bd_colonne_ajouter('communications', 'proposition_le', "DATETIME NULL");
        bd()->exec("CREATE TABLE IF NOT EXISTS regles_occurrences (
            cle               VARCHAR(80)  NOT NULL PRIMARY KEY COMMENT 'lettre-mois:AAAA-MM, lettre-trimestre:AAAA-MM, annonce:c<concert>:<canal>',
            communication_id  INT UNSIGNED NULL COMMENT 'l''action préparée ; elle peut avoir été supprimée depuis',
            cree_le           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },

    'descendre' => function () {
        bd_table_retirer('regles_occurrences');
        foreach (['proposition_le', 'proposition', 'regle'] as $c) bd_colonne_retirer('communications', $c);
        bd_requete("DELETE FROM reglages WHERE cle IN ('regles_communication', 'regles_le')");
        bd_requete("DELETE FROM alertes WHERE type = 'lettre'");
    },
];
