<?php
/**
 * Migration 020 : retour de préproduction du 02/12/2026 (version 1.4).
 *
 * PAGES LÉGALES (`pages_textes`). Les mentions légales, la politique de confidentialité et les crédits se rédigent
 * désormais dans Pupitre (Site internet › Pages légales, inclus/pages_site.php), en texte simple, une fois par langue.
 * La table reçoit les textes que portaient les trois pages du site (français et anglais), convertis tels quels, avec
 * deux ajouts : dans les crédits, la direction artistique de l'identité visuelle ; dans la confidentialité, le volume
 * choisi, que le site garde désormais dans le navigateur. Une page déjà rédigée dans Pupitre n'est pas touchée.
 *
 * LIBELLÉS DU SITE. Les textes des deux réglettes de volume (musique, vidéos), en anglais, avec leur traduction
 * française validée.
 *
 * Défaire : la table est retirée (les pages du site gardent le dernier texte publié), les libellés ajoutés aussi.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Retour de préproduction du 02/12 : pages légales rédigées dans Pupitre, réglettes de volume',

    'monter' => function () {
        bd()->exec("CREATE TABLE IF NOT EXISTS pages_textes (
            page        VARCHAR(40)  NOT NULL COMMENT 'mentions, confidentialite, credits (inclus/pages_site.php)',
            langue      VARCHAR(3)   NOT NULL,
            texte       MEDIUMTEXT   NOT NULL COMMENT 'texte simple : ## titre, - liste, intitulé :: texte, [lien](adresse), ==à compléter==',
            modifie_le  DATETIME     NULL,
            modifie_par VARCHAR(190) NOT NULL DEFAULT '',
            PRIMARY KEY (page, langue)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        foreach (['mentions', 'confidentialite', 'credits'] as $page) {
            foreach (['fr', 'en'] as $langue) {
                if (bd_valeur('SELECT 1 FROM pages_textes WHERE page = ? AND langue = ?', [$page, $langue])) continue;
                $texte = trim((string) file_get_contents(__DIR__ . "/donnees/020-pages/$page.$langue.txt"));
                if ($texte === '') throw new RuntimeException("Texte de départ introuvable : donnees/020-pages/$page.$langue.txt");
                bd_requete("INSERT INTO pages_textes (page, langue, texte, modifie_le, modifie_par) VALUES (?, ?, ?, NULL, 'reprise des pages du site')", [$page, $langue, $texte]);
            }
        }

        $colonne = 'texte_' . langue_reference();
        $ordre = (int) bd_valeur('SELECT MAX(ordre) FROM libelles');
        foreach (migration_020_libelles() as $cle => [$groupe, $en, $fr]) {
            if (bd_valeur('SELECT 1 FROM libelles WHERE cle = ?', [$cle])) continue;
            bd_requete("INSERT INTO libelles (cle, $colonne, groupe, ordre) VALUES (?, ?, ?, ?)", [$cle, $en, $groupe, ++$ordre]);
            bd_requete("INSERT INTO traductions (objet, objet_id, champ, langue, texte, statut, origine, empreinte) VALUES ('libelles', ?, 'texte', 'fr', ?, 'validee', 'reprise', ?)
                        ON DUPLICATE KEY UPDATE texte = VALUES(texte), statut = 'validee', origine = 'reprise', empreinte = VALUES(empreinte)", [$cle, $fr, md5($en)]);
        }
        $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        bd()->exec('DROP TABLE IF EXISTS pages_textes');
        $cles = array_keys(migration_020_libelles());
        if ($cles) {
            $marques = implode(',', array_fill(0, count($cles), '?'));
            bd_requete("DELETE FROM libelles WHERE cle IN ($marques)", $cles);
            bd_requete("DELETE FROM traductions WHERE objet = 'libelles' AND objet_id IN ($marques)", $cles);
        }
        $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = true;
    },
];

/** Les libellés ajoutés : clé => [groupe, anglais, français]. Les mêmes textes que le dictionnaire de secours de js/contenu.js. */
function migration_020_libelles(): array
{
    return [
        'lecteur.volume' => ['lecteur', 'Music volume', 'Volume de la musique'],
        'video.volume' => ['video', 'Video volume', 'Volume de la vidéo'],
    ];
}
