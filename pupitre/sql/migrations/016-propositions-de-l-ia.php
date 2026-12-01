<?php
/**
 * Migration 016 : ce que l'IA propose pour la fiche d'un concert ou d'un album.
 *
 * L'IA cherche sur le web les informations qui manquent à une fiche (inclus/ia_objets.php) ; ce qu'elle trouve n'entre
 * jamais dans la fiche d'elle-même : chaque information attend ici, avec la page où elle a été lue, qu'une personne la
 * reprenne ou l'écarte. Une proposition décidée reste (« reprise », « écartée ») : une nouvelle recherche ne la repropose pas.
 *
 * Défaire : la table est retirée ; les fiches ne changent pas.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Propositions de l\'IA pour les fiches de concerts et d\'albums',

    'monter' => function () {
        bd()->exec("CREATE TABLE IF NOT EXISTS propositions_ia (
            id          INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
            objet       VARCHAR(20)   NOT NULL COMMENT 'concert ou disque',
            objet_id    INT UNSIGNED  NOT NULL,
            champ       VARCHAR(40)   NOT NULL COMMENT 'un champ de la fiche, ou programme, participants, heure, liens',
            cle         VARCHAR(500)  NOT NULL DEFAULT '' COMMENT 'ce qui précise la ligne : la date d''une heure, l''adresse d''un lien',
            valeur      MEDIUMTEXT    NOT NULL COMMENT 'le texte proposé ; une liste est en JSON',
            source      VARCHAR(500)  NOT NULL DEFAULT '' COMMENT 'la page où l''IA l''a lue',
            confiance   VARCHAR(10)   NOT NULL DEFAULT '',
            etat        ENUM('propose','reprise','ecartee') NOT NULL DEFAULT 'propose',
            cree_le     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
            decide_le   DATETIME      NULL,
            KEY objet (objet, objet_id, etat)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    },

    'descendre' => function () {
        bd_table_retirer('propositions_ia');
    },
];
