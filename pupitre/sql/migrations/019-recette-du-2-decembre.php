<?php
/**
 * Migration 019 : recette du 02/12/2026 (version 1.3).
 *
 * INSCRIPTIONS À LA LETTRE. La double confirmation est retirée : une adresse donnée sur le site est inscrite
 * aussitôt, et reçoit un mail de confirmation. `lettre_inscrits` note ce qu'est devenu ce mail (`mail_etat` : envoyé,
 * échec, non envoyé ; `mail_le`), pour qu'une inscription sans mail se voie sur l'écran « Inscriptions à la lettre ».
 * Les demandes d'avant, restées « à confirmer », ne sont pas touchées : leur lien vaut toujours.
 *
 * LIBELLÉS DU SITE. Six nouveaux textes (son et galerie des vidéos, lien du cartel d'une vidéo, citations de
 * l'ouverture, trop de demandes d'inscription), en anglais, avec leur traduction française validée. Deux textes
 * changent, s'ils n'ont pas été réécrits depuis leur création : « lettre.merci » (plus de lien à cliquer) et
 * « lettre.piege » (le libellé du champ caché ne doit rien évoquer à un remplissage automatique).
 *
 * RÉGLAGE. « citations_duree » : le nombre de secondes d'affichage d'une citation de l'ouverture du site (7 par
 * défaut, réglable dans Administration › Réglages).
 *
 * Défaire : colonnes retirées, libellés ajoutés retirés, les deux textes remis à leur ancienne rédaction.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Recette du 02/12 : inscriptions directes à la lettre, libellés des vidéos et des citations',

    'monter' => function () {
        bd_colonne_ajouter('lettre_inscrits', 'mail_etat', "VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'mail de confirmation : envoye, echec, non_envoye' AFTER erreur");
        bd_colonne_ajouter('lettre_inscrits', 'mail_le', "DATETIME NULL COMMENT 'quand le mail de confirmation est parti (ou a échoué)' AFTER mail_etat");

        $colonne = 'texte_' . langue_reference();
        $ordre = (int) bd_valeur('SELECT MAX(ordre) FROM libelles');
        foreach (migration_019_libelles() as $cle => [$groupe, $en, $fr]) {
            if (!bd_valeur('SELECT 1 FROM libelles WHERE cle = ?', [$cle])) {
                bd_requete("INSERT INTO libelles (cle, $colonne, groupe, ordre) VALUES (?, ?, ?, ?)", [$cle, $en, $groupe, ++$ordre]);
                migration_019_traduction($cle, $en, $fr);
            }
        }
        // deux textes réécrits : seulement s'ils sont encore ceux de leur création (une rédaction de l'équipe est gardée)
        foreach (migration_019_changes() as $cle => ['ancien' => [$en0, $fr0], 'neuf' => [$en1, $fr1]]) {
            if ((string) bd_valeur("SELECT $colonne FROM libelles WHERE cle = ?", [$cle]) !== $en0) continue;
            bd_requete("UPDATE libelles SET $colonne = ? WHERE cle = ?", [$en1, $cle]);
            $fr = (string) bd_valeur("SELECT texte FROM traductions WHERE objet = 'libelles' AND objet_id = ? AND champ = 'texte' AND langue = 'fr'", [$cle]);
            migration_019_traduction($cle, $en1, ($fr === '' || $fr === $fr0) ? $fr1 : $fr);
        }
        if (trim((string) reglage('citations_duree')) === '') reglage_ecrire('citations_duree', '7');
        $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        bd_colonne_retirer('lettre_inscrits', 'mail_le');
        bd_colonne_retirer('lettre_inscrits', 'mail_etat');
        $colonne = 'texte_' . langue_reference();
        $cles = array_keys(migration_019_libelles());
        $marques = implode(',', array_fill(0, count($cles), '?'));
        bd_requete("DELETE FROM libelles WHERE cle IN ($marques)", $cles);
        bd_requete("DELETE FROM traductions WHERE objet = 'libelles' AND objet_id IN ($marques)", $cles);
        foreach (migration_019_changes() as $cle => ['ancien' => [$en0, $fr0], 'neuf' => [$en1]]) {
            if ((string) bd_valeur("SELECT $colonne FROM libelles WHERE cle = ?", [$cle]) !== $en1) continue;
            bd_requete("UPDATE libelles SET $colonne = ? WHERE cle = ?", [$en0, $cle]);
            migration_019_traduction($cle, $en0, $fr0);
        }
        $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = true;
    },
];

/** Les libellés ajoutés : clé => [groupe, anglais, français]. Les mêmes textes que le dictionnaire de secours de js/contenu.js. */
function migration_019_libelles(): array
{
    return [
        'video.son' => ['video', 'Turn the video sound on', 'Activer le son de la vidéo'],
        'video.muet' => ['video', 'Mute the video', 'Couper le son de la vidéo'],
        'video.galerie' => ['video', 'Choose a video', 'Choisir une vidéo'],
        'video.lien' => ['video', 'Find out more', 'En savoir plus'],
        'ouverture.citations' => ['ouverture', 'Quotes', 'Citations'],
        'lettre.trop' => ['lettre', 'Too many requests from this connection. Please try again in an hour.', 'Trop de demandes depuis cette connexion. Réessayez dans une heure.'],
    ];
}

/** Les libellés réécrits : clé => ['ancien' => [anglais, français], 'neuf' => [anglais, français]]. */
function migration_019_changes(): array
{
    return [
        'lettre.merci' => [
            'ancien' => ['Thank you! An email is on its way: click its link to confirm your subscription.', 'Merci ! Un e-mail vient de vous être envoyé : cliquez sur son lien pour confirmer votre inscription.'],
            'neuf' => ['Thank you! Your subscription is recorded. A confirmation email is on its way.', 'Merci ! Votre inscription est enregistrée. Un e-mail de confirmation vient de vous être envoyé.'],
        ],
        'lettre.piege' => [
            'ancien' => ['Leave this field empty', 'Ne pas remplir ce champ'],
            'neuf' => ['Leave empty', 'Ne pas remplir'],
        ],
    ];
}

/** Pose la traduction française validée d'un libellé, avec l'empreinte du texte de référence. */
function migration_019_traduction(string $cle, string $en, string $fr): void
{
    bd_requete("INSERT INTO traductions (objet, objet_id, champ, langue, texte, statut, origine, empreinte) VALUES ('libelles', ?, 'texte', 'fr', ?, 'validee', 'reprise', ?)
                ON DUPLICATE KEY UPDATE texte = VALUES(texte), statut = 'validee', origine = 'reprise', empreinte = VALUES(empreinte)", [$cle, $fr, md5($en)]);
}
