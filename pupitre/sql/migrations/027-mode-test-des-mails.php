<?php
/**
 * Migration 027 : le mode test des mails (13/12/2026, version 1.9).
 *
 * Comme les comptes sociaux ont leur marque de test, les mails ont leur liste de test. Le réglage `mails_mode` (« reel » par
 * défaut, « test ») se choisit dans Administration › Réglages, carte « Mails et lettre : Mailjet ». En mode test : l'objet de
 * chaque mail porte « [test] », la lettre ne part qu'à la liste de test, une inscription venue du site entre dans la liste
 * de test. Voir inclus/mail.php (mails_mode(), mail_objet()) et inclus/lettre.php (inscription_liste(), inscription_ou()).
 *
 * 1. `lettre_inscrits.mailjet_liste` : la liste de Mailjet où l'adresse est entrée. Vide pour les adresses entrées avant
 *    cette migration : il n'y avait qu'une liste, celle des abonnés.
 * 2. La liste de test (réglage `mailjet_liste_test`) reçoit le numéro donné par l'éditeur le 13/12/2026, seulement si
 *    aucune liste de test n'était réglée. Celle des abonnés reste dans pupitre/.env (MAILJET_LISTE_ID).
 *
 * Le mode ne change pas : il reste « réel » tant qu'un pilote ne le bascule pas.
 *
 * Défaire : la colonne est retirée ; la liste de test est vidée si c'est cette migration qui l'avait réglée.
 */

defined('PUPITRE') or exit;

/** La liste de contacts « test Pierre Bleuse » de Mailjet, donnée par l'éditeur. */
const MIGRATION_027_LISTE_TEST = '10644768';

return [
    'titre' => 'Mode test des mails : liste de test, liste où entre chaque inscription',

    'monter' => function () {
        if (bd_table_existe('lettre_inscrits')) {
            bd_colonne_ajouter('lettre_inscrits', 'mailjet_liste', "VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'liste Mailjet où l''adresse est entrée (vide : celle des abonnés)' AFTER mailjet_le");
        }
        $posee = false;
        if (preg_replace('/\D/', '', reglage('mailjet_liste_test')) === '' && (string) env('MAILJET_LISTE_ID') !== MIGRATION_027_LISTE_TEST) {
            reglage_ecrire('mailjet_liste_test', MIGRATION_027_LISTE_TEST);
            if (reglage('mailjet_liste_test_nom') === '') reglage_ecrire('mailjet_liste_test_nom', 'test Pierre Bleuse');
            $posee = true;
        }
        reglage_ecrire('migration_027', json_encode(['liste_test_posee' => $posee]));
    },

    'descendre' => function () {
        $trace = json_decode(reglage('migration_027'), true);
        if (!empty($trace['liste_test_posee']) && reglage('mailjet_liste_test') === MIGRATION_027_LISTE_TEST) {
            reglage_ecrire('mailjet_liste_test', '');
            reglage_ecrire('mailjet_liste_test_nom', '');
        }
        if (bd_table_existe('lettre_inscrits')) bd_colonne_retirer('lettre_inscrits', 'mailjet_liste');
        bd_requete("DELETE FROM reglages WHERE cle IN ('migration_027', 'mails_mode')");
    },
];
