<?php
/**
 * Migration 014 : une publication prévue sur plusieurs réseaux en une fois.
 *
 * Une action de communication reste une publication sur UN réseau (son texte, son statut, sa date, ses
 * visuels lui sont propres). Quand on prévoit la même publication sur plusieurs réseaux d'un coup, Pupitre
 * crée une action par réseau et les relie par `communications.lot` (l'identifiant de la première) : la
 * fiche de l'une donne accès aux autres, la date et les concerts se reportent de l'une aux autres, un
 * visuel se joint à celles dont il a le format. Les annonces qu'une règle prépare pour un même concert
 * sont reliées de la même façon.
 *
 * Défaire : la colonne est retirée ; les actions restent, chacune pour elle-même.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Publication prévue sur plusieurs réseaux en une fois',

    'monter' => function () {
        bd_colonne_ajouter('communications', 'lot', "INT UNSIGNED NULL COMMENT 'publication prévue sur plusieurs réseaux en une fois : identifiant de sa première action ; vide : action seule' AFTER regle");
        if (!bd_valeur("SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'communications' AND index_name = 'lot' LIMIT 1")) {
            bd()->exec('ALTER TABLE communications ADD INDEX lot (lot)');
        }
    },

    'descendre' => function () {
        bd_colonne_retirer('communications', 'lot');
    },
];
