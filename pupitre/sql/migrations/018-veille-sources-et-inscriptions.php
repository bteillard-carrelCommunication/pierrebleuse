<?php
/**
 * Migration 018 : sources suivies de la veille, inscriptions à la lettre, libellés du site (30/11/2026).
 *
 * SOURCES SUIVIES (`veille_sources`). Au-delà des flux d'actualités et de la recherche de l'IA, la veille relève des
 * sources choisies une à une (inclus/veille_sources.php) : un flux RSS ou Atom, une page à surveiller (une rubrique,
 * une page d'auteur : ses liens nouveaux qui citent l'artiste), une adresse annoncée (un article à paraître : on
 * prévient quand il existe). Chaque source a sa fréquence, son dernier état, ses repères (etag, instantané des liens)
 * et peut prévenir quelqu'un par mail.
 *
 * INSCRIPTIONS À LA LETTRE (`lettre_inscrits`, table de la version 1 restée vide ; inclus/lettre.php). Le formulaire
 * du site devient actif : une adresse est « à confirmer » jusqu'au clic sur le lien reçu par mail (jeton), puis
 * « confirmée » et envoyée à la liste Mailjet réglée (MAILJET_LISTE_ID) ; « désinscrite » quand elle se retire.
 * `lettre_tentatives` compte les demandes par heure et par adresse IP (empreinte salée, jamais l'adresse), contre
 * les robots.
 *
 * LIBELLÉS : les nouveaux textes de l'interface du site (liens nommés dans la fiche d'un concert, invitation à la
 * musique, formulaire de la lettre, « Version allégée »), en anglais, avec leur traduction française validée ; et le
 * nouveau texte de « lettre.note » (le formulaire n'est plus « bientôt ouvert »).
 *
 * Défaire : tables et colonnes retirées, libellés ajoutés retirés, « lettre.note » remis à son ancien texte.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Sources suivies de la veille, inscriptions à la lettre, libellés du site',

    'monter' => function () {
        bd()->exec("CREATE TABLE IF NOT EXISTS veille_sources (
            id              INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
            type            ENUM('flux','page','adresse') NOT NULL DEFAULT 'flux' COMMENT 'un flux RSS ou Atom, une page à surveiller, une adresse annoncée',
            adresse         VARCHAR(1000) NOT NULL,
            libelle         VARCHAR(190)  NOT NULL DEFAULT '',
            mots_cles       TEXT          NULL COMMENT 'un par ligne ; vide : le nom de l''artiste pour une page, tout pour un flux',
            frequence       INT UNSIGNED  NOT NULL DEFAULT 180 COMMENT 'minutes entre deux relevés',
            actif           TINYINT(1)    NOT NULL DEFAULT 1,
            echeance        DATE          NULL COMMENT 'adresse annoncée : date de parution attendue',
            prevenir        INT UNSIGNED  NULL COMMENT 'compte à prévenir par mail quand une adresse annoncée paraît',
            dernier_releve  DATETIME      NULL,
            prochain_releve DATETIME      NULL,
            dernier_etat    VARCHAR(190)  NOT NULL DEFAULT '',
            echecs          INT UNSIGNED  NOT NULL DEFAULT 0 COMMENT 'échecs de suite : l''intervalle double jusqu''à 24 h',
            etag            VARCHAR(190)  NOT NULL DEFAULT '',
            modifie         VARCHAR(80)   NOT NULL DEFAULT '' COMMENT 'Last-Modified du dernier relevé',
            empreinte       CHAR(40)      NOT NULL DEFAULT '' COMMENT 'empreinte des liens de la page au dernier relevé',
            liens_vus       MEDIUMTEXT    NULL COMMENT 'page à surveiller : les adresses déjà vues (JSON)',
            parue_le        DATETIME      NULL COMMENT 'adresse annoncée : quand elle a paru',
            vue_le          DATETIME      NULL COMMENT 'parution vue par l''équipe : l''alerte se tait',
            signalements    INT UNSIGNED  NOT NULL DEFAULT 0,
            cree_par        INT UNSIGNED  NULL,
            cree_le         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY actif (actif, prochain_releve)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        if (!bd_table_existe('lettre_inscrits')) {
            bd()->exec("CREATE TABLE lettre_inscrits (
                id       INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                email    VARCHAR(190) NOT NULL,
                langue   CHAR(2)      NOT NULL DEFAULT 'fr',
                statut   VARCHAR(20)  NOT NULL DEFAULT 'a_confirmer',
                cree_le  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY email (email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        bd_colonne_ajouter('lettre_inscrits', 'jeton', "CHAR(64) NOT NULL DEFAULT '' COMMENT 'lien de confirmation et de désinscription' AFTER statut");
        bd_colonne_ajouter('lettre_inscrits', 'source', "VARCHAR(20) NOT NULL DEFAULT 'site' COMMENT 'site, pupitre, reprise' AFTER jeton");
        bd_colonne_ajouter('lettre_inscrits', 'demande_le', "DATETIME NULL COMMENT 'dernière demande d''inscription (le lien vaut 30 jours)' AFTER source");
        bd_colonne_ajouter('lettre_inscrits', 'confirme_le', "DATETIME NULL AFTER demande_le");
        bd_colonne_ajouter('lettre_inscrits', 'desinscrit_le', "DATETIME NULL AFTER confirme_le");
        bd_colonne_ajouter('lettre_inscrits', 'mailjet_id', "VARCHAR(40) NOT NULL DEFAULT '' COMMENT 'identifiant du contact dans la liste Mailjet' AFTER desinscrit_le");
        bd_colonne_ajouter('lettre_inscrits', 'mailjet_le', "DATETIME NULL COMMENT 'quand l''adresse a été ajoutée à la liste Mailjet' AFTER mailjet_id");
        bd_colonne_ajouter('lettre_inscrits', 'erreur', "VARCHAR(300) NOT NULL DEFAULT '' COMMENT 'dernier refus de Mailjet, à réessayer' AFTER mailjet_le");
        if (!bd_index_existe('lettre_inscrits', 'jeton')) bd()->exec('ALTER TABLE lettre_inscrits ADD KEY jeton (jeton)');
        if (!bd_index_existe('lettre_inscrits', 'statut')) bd()->exec('ALTER TABLE lettre_inscrits ADD KEY statut (statut)');

        bd()->exec("CREATE TABLE IF NOT EXISTS lettre_tentatives (
            id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            empreinte CHAR(40)     NOT NULL COMMENT 'empreinte salée de l''adresse IP : jamais l''adresse',
            cree_le   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY empreinte (empreinte, cree_le)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // ---- libellés du site : clé => [groupe, anglais (rédaction), français]
        $colonne = 'texte_' . langue_reference();
        $ordre = (int) bd_valeur('SELECT MAX(ordre) FROM libelles');
        foreach (migration_018_libelles() as $cle => [$groupe, $en, $fr]) {
            if (!bd_valeur('SELECT 1 FROM libelles WHERE cle = ?', [$cle])) {
                bd_requete("INSERT INTO libelles (cle, $colonne, groupe, ordre) VALUES (?, ?, ?, ?)", [$cle, $en, $groupe, ++$ordre]);
            }
            migration_018_traduction($cle, $en, $fr);
        }
        // le formulaire de la lettre n'est plus « bientôt ouvert »
        [$en, $fr] = migration_018_note()['neuf'];
        bd_requete("UPDATE libelles SET $colonne = ? WHERE cle = 'lettre.note'", [$en]);
        migration_018_traduction('lettre.note', $en, $fr);
        $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        bd_table_retirer('veille_sources');
        bd_table_retirer('lettre_tentatives');
        foreach (['jeton', 'source', 'demande_le', 'confirme_le', 'desinscrit_le', 'mailjet_id', 'mailjet_le', 'erreur'] as $c) bd_colonne_retirer('lettre_inscrits', $c);
        $cles = array_keys(migration_018_libelles());
        $marques = implode(',', array_fill(0, count($cles), '?'));
        bd_requete("DELETE FROM libelles WHERE cle IN ($marques)", $cles);
        bd_requete("DELETE FROM traductions WHERE objet = 'libelles' AND objet_id IN ($marques)", $cles);
        [$en, $fr] = migration_018_note()['ancien'];
        bd_requete('UPDATE libelles SET texte_' . langue_reference() . ' = ? WHERE cle = ?', [$en, 'lettre.note']);
        migration_018_traduction('lettre.note', $en, $fr);
        $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = true;
    },
];

/** Les libellés ajoutés : clé => [groupe, anglais, français]. Les mêmes textes que le dictionnaire de secours de js/contenu.js. */
function migration_018_libelles(): array
{
    return [
        'agenda.billetterie' => ['agenda', 'Tickets', 'Billetterie'],
        'agenda.organisateur' => ['agenda', 'Organiser\'s website', 'Site de l\'organisateur'],
        'agenda.page' => ['agenda', 'See on the concerts page', 'Voir sur la page des concerts'],
        'lecteur.invite' => ['lecteur', 'This site has music: click anywhere to hear it', 'Le site est en musique : un clic pour l\'entendre'],
        'lettre.piege' => ['lettre', 'Leave this field empty', 'Ne pas remplir ce champ'],
        'lettre.envoi' => ['lettre', 'Sending…', 'Envoi en cours…'],
        'lettre.merci' => ['lettre', 'Thank you! An email is on its way: click its link to confirm your subscription.', 'Merci ! Un e-mail vient de vous être envoyé : cliquez sur son lien pour confirmer votre inscription.'],
        'lettre.invalide' => ['lettre', 'Please check the email address.', 'Vérifiez l\'adresse e-mail.'],
        'lettre.echec' => ['lettre', 'The subscription could not be saved. Please try again in a moment.', 'L\'inscription n\'a pas pu être enregistrée. Réessayez dans un instant.'],
        'lettre.confirmee' => ['lettre', 'Your subscription is confirmed. See you soon!', 'Votre inscription est confirmée. À bientôt !'],
        'lettre.deja_confirmee' => ['lettre', 'This subscription was already confirmed.', 'Cette inscription était déjà confirmée.'],
        'lettre.desinscrite' => ['lettre', 'You have been unsubscribed and will no longer receive the newsletter.', 'Vous êtes désinscrit : vous ne recevrez plus la lettre.'],
        'lettre.lien_invalide' => ['lettre', 'This link is no longer valid. Please subscribe again below.', 'Ce lien n\'est plus valable. Inscrivez-vous de nouveau ci-dessous.'],
        'pied.allege' => ['pied', 'Lite version', 'Version allégée'],
        'pied.complete' => ['pied', 'Full version', 'Version complète'],
    ];
}

/** « lettre.note » : son nouveau texte, et l'ancien pour défaire. */
function migration_018_note(): array
{
    return [
        'neuf' => ['A confirmation email will be sent to you. Unsubscribe in one click, from any issue.', 'Un e-mail de confirmation vous sera envoyé. Désinscription en un clic, dans chaque lettre.'],
        'ancien' => ['Sign-up opening soon', 'Inscription bientôt ouverte'],
    ];
}

/** Pose la traduction française validée d'un libellé, avec l'empreinte du texte de référence. */
function migration_018_traduction(string $cle, string $en, string $fr): void
{
    bd_requete("INSERT INTO traductions (objet, objet_id, champ, langue, texte, statut, origine, empreinte) VALUES ('libelles', ?, 'texte', 'fr', ?, 'validee', 'reprise', ?)
                ON DUPLICATE KEY UPDATE texte = VALUES(texte), statut = 'validee', origine = 'reprise', empreinte = VALUES(empreinte)", [$cle, $fr, md5($en)]);
}
