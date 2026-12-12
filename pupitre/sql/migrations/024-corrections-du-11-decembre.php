<?php
/**
 * Migration 024 : corrections du 11/12/2026 (version 1.8).
 *
 * 1. Un libellé du site : « Play another track » (lecteur.autre), écrit à droite du pictogramme de la liste des titres, avec sa
 *    traduction française validée. Il se traduit comme les autres (Site internet › Langues, et le bloc « Ouverture »).
 * 2. Trois fichiers du site entrent dans la médiathèque, là où ils sont (rien n'est copié) : le logo de média provisoire
 *    (assets/presse/logo-provisoire.svg, à rattacher à un média de l'annuaire en attendant son vrai logo), la biographie
 *    en anglais et les photographies (assets/downloads/). Un fichier absent du site n'entre pas.
 * 3. Téléchargements : « Biography, in English » et « Photographs » reçoivent ces deux fichiers, s'ils n'avaient ni fichier ni
 *    adresse. Une ligne déjà servie n'est pas touchée.
 * 4. Mentions légales (les deux langues) : le nom du directeur de la publication, la marque « à confirmer avec l'éditeur » retirée,
 *    la mention du capital, restée à compléter, retirée (décision du 12/12/2026 : ni capital ni siège ne sont écrits ; une base où
 *    cette migration les avait écrits le 11/12 les perd par la migration 025), et la date de dernière mise à jour confiée à Pupitre
 *    ({{date}} : la date de la dernière publication). Chaque passage n'est remplacé que s'il est
 *    encore écrit comme dans le texte de départ : un texte déjà retouché à la main reste tel quel.
 *
 * Défaire : les textes des mentions légales reviennent à ce qu'ils étaient, les deux téléchargements perdent leur fichier, les
 * fichiers entrés dans la médiathèque en sortent (s'ils ne servent nulle part ailleurs), le libellé est effacé.
 */

defined('PUPITRE') or exit;

/** Le libellé ajouté : clé => [groupe, anglais, français]. Le même texte que le dictionnaire de secours de js/contenu.js. */
function migration_024_libelles(): array
{
    return [
        'lecteur.autre' => ['lecteur', 'Play another track', 'Écouter un autre titre'],
    ];
}

/** Les fichiers du site qui entrent dans la médiathèque : chemin => [type, nom dans Pupitre, type MIME]. */
function migration_024_fichiers(): array
{
    return [
        'assets/presse/logo-provisoire.svg' => ['image', 'Logo de média provisoire (revue de presse)', 'image/svg+xml'],
        'assets/downloads/2026-27 Pierre Bleuse Biography.docx' => ['document', 'Biographie 2026-27, en anglais (Word)', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'assets/downloads/2026-12-10-Photos_Pierre_bleuse.zip' => ['document', 'Photographies de presse (archive ZIP)', 'application/zip'],
    ];
}

/** Les téléchargements servis : clé de la ligne => chemin du fichier. */
function migration_024_telechargements(): array
{
    return [
        'bio-en' => 'assets/downloads/2026-27 Pierre Bleuse Biography.docx',
        'photos' => 'assets/downloads/2026-12-10-Photos_Pierre_bleuse.zip',
    ];
}

/** Mentions légales : langue => [[passage du texte de départ, ce qui le remplace], …]. */
function migration_024_mentions(): array
{
    return [
        'en' => [
            ['Ortus Creatio, French limited liability company (SARL) ==with a share capital of € … (to be completed)==', 'Ortus Creatio, French limited liability company (SARL)'],
            ['Publication director :: The managing director (gérant) of Ortus Creatio', 'Publication director :: Pierre Bleuse, managing director (gérant) of Ortus Creatio'],
            ['This website is governed by French law. ==To be confirmed with the publisher==', 'This website is governed by French law.'],
            ['Last updated: ==to be completed at launch==', 'Last updated: {{date}}'],
        ],
        'fr' => [
            ['Ortus Creatio, société à responsabilité limitée (SARL) ==au capital de … € (à compléter)==', 'Ortus Creatio, société à responsabilité limitée (SARL)'],
            ['Directeur de la publication :: Le gérant de la société Ortus Creatio', 'Directeur de la publication :: Pierre Bleuse, gérant de la société Ortus Creatio'],
            ['Ce site est soumis au droit français. ==À confirmer avec l\'éditeur==', 'Ce site est soumis au droit français.'],
            ['Dernière mise à jour : ==à compléter à la mise en ligne==', 'Dernière mise à jour : {{date}}'],
        ],
    ];
}

return [
    'titre' => 'Corrections du 11 décembre : libellé du lecteur, téléchargements, mentions légales, logo provisoire',

    'monter' => function () {
        $trace = ['medias' => [], 'telechargements' => [], 'pages' => []];

        // ---------- 1. le libellé du lecteur ----------
        if (bd_table_existe('libelles')) {
            $colonne = 'texte_' . langue_reference();
            $ordre = (int) bd_valeur('SELECT MAX(ordre) FROM libelles');
            foreach (migration_024_libelles() as $cle => [$groupe, $en, $fr]) {
                if (!bd_valeur('SELECT 1 FROM libelles WHERE cle = ?', [$cle])) {
                    bd_requete("INSERT INTO libelles (cle, $colonne, groupe, ordre) VALUES (?, ?, ?, ?)", [$cle, $en, $groupe, ++$ordre]);
                }
                bd_requete("INSERT INTO traductions (objet, objet_id, champ, langue, texte, statut, origine, empreinte) VALUES ('libelles', ?, 'texte', 'fr', ?, 'validee', 'reprise', ?)
                            ON DUPLICATE KEY UPDATE texte = VALUES(texte), statut = 'validee', origine = 'reprise', empreinte = VALUES(empreinte)", [$cle, $fr, md5($en)]);
            }
            $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = true;
        }

        // ---------- 2. les fichiers du site, dans la médiathèque ----------
        $racine = site_racine();
        $medias = [];                                        // chemin => id du média
        foreach (migration_024_fichiers() as $chemin => [$type, $titre, $mime]) {
            $id = (int) bd_valeur('SELECT id FROM medias WHERE chemin_site = ? ORDER BY id LIMIT 1', [$chemin]);
            if (!$id) {
                $fichier = $racine !== '' ? $racine . '/' . $chemin : '';
                if ($fichier === '' || !is_file($fichier)) continue;                    // pas encore déposé sur ce serveur : rien à inscrire
                $id = bd_inserer('medias', [
                    'type' => $type, 'chemin_site' => $chemin, 'nom_origine' => basename($chemin), 'titre' => $titre,
                    'mime' => $mime, 'taille' => (int) filesize($fichier), 'droits_valides' => 1,
                ]);
                $trace['medias'][] = $id;
            }
            $medias[$chemin] = $id;
        }
        $GLOBALS['medias_perimes'] = true;

        // ---------- 3. les deux téléchargements ----------
        foreach (migration_024_telechargements() as $cle => $chemin) {
            if (empty($medias[$chemin])) continue;
            $t = bd_ligne('SELECT id, url, media_id FROM telechargements WHERE cle = ?', [$cle]);
            if (!$t || $t['url'] !== '' || $t['media_id'] !== null) continue;          // déjà servie, ou retirée : on n'y touche pas
            bd_modifier('telechargements', ['media_id' => $medias[$chemin]], ['id' => $t['id']]);
            $trace['telechargements'][] = (int) $t['id'];
        }

        // ---------- 4. les mentions légales ----------
        if (bd_table_existe('pages_textes')) {
            foreach (migration_024_mentions() as $langue => $passages) {
                $avant = bd_valeur("SELECT texte FROM pages_textes WHERE page = 'mentions' AND langue = ?", [$langue]);
                if (!is_string($avant) || $avant === '') continue;
                $apres = str_replace("\r\n", "\n", $avant);
                foreach ($passages as [$ancien, $neuf]) $apres = str_replace($ancien, $neuf, $apres);
                if ($apres === $avant) continue;
                bd_requete("UPDATE pages_textes SET texte = ?, modifie_le = NOW(), modifie_par = 'corrections du 11/12/2026' WHERE page = 'mentions' AND langue = ?", [$apres, $langue]);
                $trace['pages'][$langue] = $avant;
            }
        }

        reglage_ecrire('migration_024', json_encode($trace, JSON_UNESCAPED_UNICODE));
        $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        $trace = json_decode((string) reglage('migration_024'), true) ?: [];
        foreach ((array) ($trace['pages'] ?? []) as $langue => $texte) {
            bd_requete("UPDATE pages_textes SET texte = ? WHERE page = 'mentions' AND langue = ?", [(string) $texte, (string) $langue]);
        }
        foreach ((array) ($trace['telechargements'] ?? []) as $id) {
            bd_modifier('telechargements', ['media_id' => null], ['id' => (int) $id]);
        }
        foreach ((array) ($trace['medias'] ?? []) as $id) {
            $id = (int) $id;
            // un média rattaché depuis (logo d'une fiche de l'annuaire, téléchargement, bloc…) reste dans la médiathèque
            $sert = bd_valeur('SELECT 1 FROM annuaire WHERE logo_id = ?', [$id]) || bd_valeur('SELECT 1 FROM telechargements WHERE media_id = ?', [$id])
                || bd_valeur('SELECT 1 FROM medias_usages WHERE media_id = ?', [$id]);
            if (!$sert) bd_requete('DELETE FROM medias WHERE id = ?', [$id]);
        }
        $GLOBALS['medias_perimes'] = true;
        if (bd_table_existe('libelles')) {
            $cles = array_keys(migration_024_libelles());
            $marques = implode(',', array_fill(0, count($cles), '?'));
            bd_requete("DELETE FROM libelles WHERE cle IN ($marques)", $cles);
            bd_requete("DELETE FROM traductions WHERE objet = 'libelles' AND objet_id IN ($marques)", $cles);
            $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = true;
        }
        bd_requete("DELETE FROM reglages WHERE cle = 'migration_024'");
        $GLOBALS['donnees_modifiees'] = true;
    },
];
