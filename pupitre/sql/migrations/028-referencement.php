<?php
/**
 * Migration 028 : le référencement (15/12/2026, version 1.10).
 *
 * 1. Une description par page du site, dans les libellés (groupe « meta »), que Pupitre écrit dans la zone DESCRIPTION de
 *    chaque page à la publication (inclus/site/referencement.php) et que js/contenu.js pose dans l'autre langue :
 *    meta.description.concerts, .presse, .mentions-legales, .confidentialite, .credits. L'accueil garde son texte
 *    « description » (Site internet › Blocs › Titre du site, description et menu). Les textes de départ nomment l'artiste.
 * 2. L'entrée Wikidata de l'artiste (réglage identite_wikidata), citée dans les données structurées de l'accueil : celle
 *    relevée dans l'étude du 15/12/2026, posée seulement si le réglage est vide.
 *
 * Les réglages « pages_detaillees », « indexnow », « identite_liens » n'ont rien à migrer : ils naissent vides ou arrêtés.
 *
 * Défaire : les libellés ajoutés ici sont retirés (avec leurs traductions) ; le réglage Wikidata est effacé s'il vient d'ici.
 */

defined('PUPITRE') or exit;

/** L'entrée Wikidata de l'artiste, relevée le 15/12/2026 (docs/site/ETUDE-SEO-GEO-2026-12-15.md). */
const MIGRATION_028_WIKIDATA = 'Q24936302';

/** clé => [groupe, en, fr] ; « {artiste} » : le nom de l'artiste (réglage). */
function migration_028_libelles(): array
{
    return [
        'meta.description.concerts' => ['meta', 'All the concerts conducted by {artiste}: upcoming dates and past seasons, with venues, orchestras, programmes and press reviews.',
            'Tous les concerts dirigés par {artiste} : dates à venir et saisons passées, avec les salles, les orchestres, les programmes et les critiques.'],
        'meta.description.presse' => ['meta', 'Press reviews of conductor {artiste}: articles, quotes and interviews from the international press.',
            'Revue de presse du chef d\'orchestre {artiste} : articles, citations et entretiens de la presse internationale.'],
        'meta.description.mentions-legales' => ['meta', 'Legal notice of the official website of conductor {artiste}.', 'Mentions légales du site officiel du chef d\'orchestre {artiste}.'],
        'meta.description.confidentialite' => ['meta', 'Privacy policy of the official website of conductor {artiste}.', 'Politique de confidentialité du site officiel du chef d\'orchestre {artiste}.'],
        'meta.description.credits' => ['meta', 'Credits of the official website of conductor {artiste}: photographs, videos, design and development.',
            'Crédits du site officiel du chef d\'orchestre {artiste} : photographies, vidéos, conception et réalisation.'],
    ];
}

return [
    'titre' => 'Référencement : une description par page, entrée Wikidata de l\'artiste',

    'monter' => function () {
        $trace = ['libelles' => [], 'wikidata' => false];
        $artiste = reglage('artiste_nom') ?: 'Pierre Bleuse';
        if (bd_table_existe('libelles')) {
            $colonne = 'texte_' . langue_reference();
            $ordre = (int) bd_valeur('SELECT MAX(ordre) FROM libelles');
            foreach (migration_028_libelles() as $cle => [$groupe, $en, $fr]) {
                [$en, $fr] = [str_replace('{artiste}', $artiste, $en), str_replace('{artiste}', $artiste, $fr)];
                if (!bd_valeur('SELECT 1 FROM libelles WHERE cle = ?', [$cle])) {
                    bd_requete("INSERT INTO libelles (cle, $colonne, groupe, ordre) VALUES (?, ?, ?, ?)", [$cle, $en, $groupe, ++$ordre]);
                    $trace['libelles'][] = $cle;
                }
                bd_requete("INSERT INTO traductions (objet, objet_id, champ, langue, texte, statut, origine, empreinte) VALUES ('libelles', ?, 'texte', 'fr', ?, 'validee', 'reprise', ?)
                            ON DUPLICATE KEY UPDATE texte = VALUES(texte), statut = 'validee', origine = 'reprise', empreinte = VALUES(empreinte)", [$cle, $fr, md5($en)]);
            }
            $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = $GLOBALS['donnees_modifiees'] = true;
        }
        if (trim(reglage('identite_wikidata')) === '') {
            reglage_ecrire('identite_wikidata', MIGRATION_028_WIKIDATA);
            $trace['wikidata'] = true;
        }
        reglage_ecrire('migration_028', json_encode($trace));
    },

    'descendre' => function () {
        $trace = json_decode(reglage('migration_028'), true) ?: [];
        foreach ($trace['libelles'] ?? [] as $cle) {
            bd_requete('DELETE FROM libelles WHERE cle = ?', [$cle]);
            bd_requete("DELETE FROM traductions WHERE objet = 'libelles' AND objet_id = ?", [$cle]);
        }
        if (!empty($trace['wikidata']) && reglage('identite_wikidata') === MIGRATION_028_WIKIDATA) reglage_ecrire('identite_wikidata', '');
        bd_requete("DELETE FROM reglages WHERE cle IN ('migration_028')");
        $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = true;
    },
];
