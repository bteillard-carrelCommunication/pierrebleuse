<?php
/**
 * Migration 029 : le vol d'étourneaux comme fond d'un modèle de publication (15/12/2026, version 1.11).
 *
 * Deux colonnes dans modeles_publication : fond_nuee (0 ou 1 : le visuel prend pour fond le vol d'étourneaux du site, dessiné sur la
 * couleur du site, plutôt qu'une image) et fond_nuee_t (l'instant du vol, en secondes). Rien ne change pour les modèles en place :
 * fond_nuee vaut 0. Défaire : les deux colonnes sont retirées.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Modèles de publication : le vol d\'étourneaux comme fond du visuel',

    'monter' => function () {
        bd_colonne_ajouter('modeles_publication', 'fond_nuee', "TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 : le fond du visuel est le vol d''étourneaux du site' AFTER fond_media_id");
        bd_colonne_ajouter('modeles_publication', 'fond_nuee_t', "DECIMAL(6,2) NOT NULL DEFAULT 12 COMMENT 'instant du vol, en secondes' AFTER fond_nuee");
    },

    'descendre' => function () {
        bd_colonne_retirer('modeles_publication', 'fond_nuee_t');
        bd_colonne_retirer('modeles_publication', 'fond_nuee');
    },
];
