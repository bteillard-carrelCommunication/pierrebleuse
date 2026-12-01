<?php
/**
 * Migration 017 : modèles de publication et modèles de lettre.
 *
 * Un MODÈLE DE PUBLICATION (« Annonce de concert », « Les concerts du mois », « Retour sur… ») dit à Pupitre comment préparer une
 * publication : la consigne donnée à l'IA pour son texte, un texte de repli, et le visuel à générer (disposition, image de fond fournie,
 * texte au-dessus du titre, voile, couleur). Une publication garde le modèle dont elle vient (`communications.modele_id`) ; pour « Les
 * concerts du mois », le mois qu'elle présente (`periode`). `visuels_le` retient que les visuels du modèle ont été générés : ils ne le
 * sont qu'une fois.
 *
 * Un MODÈLE DE LETTRE est une mise en page HTML chargée par l'utilisateur, avec ses zones actives : l'endroit où se range le contenu
 * dynamique (les concerts du mois, les dates à venir, le mot du mois…). Une lettre garde son modèle (`modele_lettre_id`) et ce qu'on a
 * saisi dans ses zones (`zones`, JSON).
 *
 * Défaire : les tables et les colonnes sont retirées ; les actions restent, sans leur modèle.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Modèles de publication et modèles de lettre',

    'monter' => function () {
        bd()->exec("CREATE TABLE IF NOT EXISTS modeles_publication (
            id            INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
            cle           VARCHAR(40)   NOT NULL,
            nom           VARCHAR(120)  NOT NULL,
            disposition   ENUM('annonce','mois','retour') NOT NULL DEFAULT 'annonce' COMMENT 'ce que le modèle présente : un concert à venir, les concerts d''un mois, un concert passé',
            consigne      TEXT          NULL COMMENT 'ce qu''on demande à l''IA pour le texte, en plus des consignes communes',
            texte_modele  TEXT          NULL COMMENT 'texte de repli, avec {{titre}}, {{date}}…, quand l''IA n''est pas là',
            fond_media_id INT UNSIGNED  NULL COMMENT 'médiathèque : l''image de fond du visuel',
            cadrage_x     TINYINT UNSIGNED NOT NULL DEFAULT 50,
            cadrage_y     TINYINT UNSIGNED NOT NULL DEFAULT 30,
            voile         TINYINT UNSIGNED NOT NULL DEFAULT 80 COMMENT 'pourcentage d''assombrissement de l''image sous le texte ; 0 pour un fond déjà dessiné',
            couleur_texte VARCHAR(7)    NOT NULL DEFAULT '#ffffff',
            logo          TINYINT(1)    NOT NULL DEFAULT 1 COMMENT 'le logo du site en haut du visuel',
            kicker        VARCHAR(120)  NOT NULL DEFAULT '' COMMENT 'la ligne au-dessus du titre sur le visuel',
            canaux        VARCHAR(200)  NOT NULL DEFAULT '' COMMENT 'réseaux par défaut, séparés par des virgules ; vide : ceux des règles',
            actif         TINYINT(1)    NOT NULL DEFAULT 1,
            ordre         INT           NOT NULL DEFAULT 0,
            cree_le       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY cle (cle)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        bd()->exec("CREATE TABLE IF NOT EXISTS modeles_lettre (
            id          INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
            cle         VARCHAR(40)   NOT NULL,
            nom         VARCHAR(120)  NOT NULL,
            nature      ENUM('mois','trimestre','autre') NOT NULL DEFAULT 'mois' COMMENT 'la lettre du mois, l''édition trimestrielle, ou une autre',
            html        MEDIUMTEXT    NOT NULL COMMENT 'la mise en page, avec ses zones actives',
            fichier     VARCHAR(190)  NOT NULL DEFAULT '' COMMENT 'nom du fichier chargé',
            actif       TINYINT(1)    NOT NULL DEFAULT 1,
            ordre       INT           NOT NULL DEFAULT 0,
            cree_le     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
            modifie_le  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY cle (cle)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        bd_colonne_ajouter('communications', 'modele_id', "INT UNSIGNED NULL COMMENT 'modèle de publication dont vient cette action' AFTER lot");
        bd_colonne_ajouter('communications', 'periode', "CHAR(7) NULL COMMENT 'AAAA-MM : le mois que présente une publication « Les concerts du mois »' AFTER modele_id");
        bd_colonne_ajouter('communications', 'visuels_le', "DATETIME NULL COMMENT 'quand les visuels du modèle ont été générés : une seule fois' AFTER periode");
        bd_colonne_ajouter('communications', 'modele_lettre_id', "INT UNSIGNED NULL COMMENT 'modèle de lettre dont vient cette lettre' AFTER visuels_le");
        bd_colonne_ajouter('communications', 'zones', "MEDIUMTEXT NULL COMMENT 'ce qui a été saisi ou choisi dans les zones de la lettre (JSON)' AFTER modele_lettre_id");

        // les modèles de départ : à compléter par l'image de fond de chacun
        foreach (modeles_publication_de_depart() as $i => $m) {
            if (!bd_valeur('SELECT 1 FROM modeles_publication WHERE cle = ?', [$m['cle']])) bd_inserer('modeles_publication', $m + ['ordre' => $i]);
        }
        $l = modele_lettre_de_depart();
        if (!bd_valeur('SELECT 1 FROM modeles_lettre WHERE cle = ?', [$l['cle']])) bd_inserer('modeles_lettre', $l + ['ordre' => 0]);
    },

    'descendre' => function () {
        foreach (['modele_id', 'periode', 'visuels_le', 'modele_lettre_id', 'zones'] as $c) bd_colonne_retirer('communications', $c);
        bd_table_retirer('modeles_lettre');
        bd_table_retirer('modeles_publication');
    },
];
