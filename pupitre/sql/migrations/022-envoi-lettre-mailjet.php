<?php
/**
 * Migration 022 : envoi d'une lettre par Mailjet depuis Pupitre (03/12/2026, version 1.5).
 *
 * Quatre colonnes sur `communications`, pour les actions du canal « lettre » : le brouillon de campagne créé chez
 * Mailjet (`mailjet_brouillon`), la liste de contacts visée (`mailjet_liste`), où en est l'envoi (`mailjet_etat` :
 * brouillon, programmee, envoyee) et quand Pupitre l'a demandé (`mailjet_le`). Voir inclus/mailjet_campagne.php.
 *
 * Défaire : les colonnes sont retirées. Rien n'est changé chez Mailjet.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Envoi d\'une lettre par Mailjet depuis Pupitre',

    'monter' => function () {
        bd_colonne_ajouter('communications', 'mailjet_brouillon', "BIGINT UNSIGNED NULL COMMENT 'identifiant du brouillon de campagne chez Mailjet'");
        bd_colonne_ajouter('communications', 'mailjet_liste', "VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'identifiant de la liste de contacts visée'");
        bd_colonne_ajouter('communications', 'mailjet_etat', "VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'brouillon, programmee, envoyee'");
        bd_colonne_ajouter('communications', 'mailjet_le', "DATETIME NULL COMMENT 'dernier geste d''envoi demandé à Mailjet'");
    },

    'descendre' => function () {
        foreach (['mailjet_brouillon', 'mailjet_liste', 'mailjet_etat', 'mailjet_le'] as $c) bd_colonne_retirer('communications', $c);
    },
];
