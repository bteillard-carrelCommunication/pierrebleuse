<?php
/**
 * Migration 015 : contrôle automatique de la parution des publications (Metricool).
 *
 * Une action de communication « programmée » est contrôlée toute seule (inclus/metricool.php : publications_controler()) : Pupitre
 * vérifie, auprès de Metricool, que la bonne publication a paru sur le bon réseau, et le range sur l'action :
 *   controle          ''  pas encore contrôlée ; attente (en attente de parution, ou à confirmer sur le téléphone) ; ok (retrouvée) ; ko (alerte) ;
 *   controle_code     le détail du verdict (retrouvee, retrouvee_modifiee, erreur, manquante, differente, bloquee, brouillon, confirmer…) : l'écran en tire son libellé ;
 *   controle_message  la phrase qui dit pourquoi, en français ;
 *   controle_le       le dernier contrôle (sert à la cadence : dix minutes tant qu'elle est en attente, trente sinon).
 * Quand la publication est retrouvée, le contrôle remplit lui-même le statut « publiée », la date de publication, l'adresse et la
 * référence (colonnes qui existaient déjà).
 *
 * Défaire : les quatre colonnes sont retirées ; les actions restent, avec ce que le contrôle y avait rempli.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Contrôle automatique de la parution des publications (Metricool)',

    'monter' => function () {
        bd_colonne_ajouter('communications', 'controle', "ENUM('', 'attente', 'ok', 'ko') NOT NULL DEFAULT '' COMMENT 'contrôle de parution : vide (pas encore contrôlée), attente, ok (retrouvée), ko (alerte)' AFTER marque");
        bd_colonne_ajouter('communications', 'controle_code', "VARCHAR(30) NOT NULL DEFAULT '' COMMENT 'le détail du verdict : retrouvee, erreur, manquante, differente…' AFTER controle");
        bd_colonne_ajouter('communications', 'controle_message', "VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'ce que le contrôle a constaté, en français' AFTER controle_code");
        bd_colonne_ajouter('communications', 'controle_le', "DATETIME NULL COMMENT 'dernier contrôle de la parution' AFTER controle_message");
    },

    'descendre' => function () {
        foreach (['controle_le', 'controle_message', 'controle_code', 'controle'] as $c) bd_colonne_retirer('communications', $c);
        bd_requete("DELETE FROM reglages WHERE cle IN ('controle_erreur', 'controle_erreur_le')");
        bd_requete("DELETE FROM alertes WHERE type = 'parution'");
    },
];
