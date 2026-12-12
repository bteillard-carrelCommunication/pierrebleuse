<?php
/**
 * Migration 025 : logos des médias de la revue de presse, et retrait du capital et du siège des mentions légales
 * (12/12/2026, version 1.8).
 *
 * 1. Médiathèque : deux colonnes. `medias.cadre` garde la boîte où se trouve le dessin d'un logo (« x,y,l,h,L,H », ou « - »
 *    quand elle ne se calcule pas) : le site s'en sert pour aligner le logo à gauche et lui donner le même poids qu'aux autres.
 *    `medias.origine` dit d'où vient un média quand ce n'est pas un dépôt ordinaire (« logo_ia » : un logo trouvé par la
 *    recherche automatique, à valider).
 * 2. Les logos posés dans le site, dans assets/presse/logos_media/ (PNG de 800 × 450, dessin blanc sur fond transparent,
 *    nommés d'après le média : « le-monde.png »), entrent dans la médiathèque là où ils sont, et chacun est rattaché au
 *    média de l'annuaire dont il porte le nom. Un média qui a déjà un logo le garde. Un fichier absent du site n'entre pas :
 *    sur un serveur, déposer le dossier AVANT de passer la migration.
 * 3. Mentions légales (les deux langues) : le capital et le siège d'Ortus Creatio, écrits le 11/12 par la migration 024 dans
 *    sa première forme, sont retirés (décision du 12/12/2026). Le passage n'est retiré que s'il est encore écrit tel quel.
 *
 * Défaire : les mentions légales retrouvent leur texte, les logos rattachés sont détachés et sortent de la médiathèque
 * (les fichiers du site ne sont pas touchés), les deux colonnes sont retirées. Les logos trouvés depuis par la recherche
 * automatique restent des médias ordinaires, droits à confirmer.
 */

defined('PUPITRE') or exit;

/** Mentions légales : langue => [[passage écrit par la migration 024 du 11/12, ce qui le remplace], …]. */
function migration_025_mentions(): array
{
    return [
        'en' => [
            ["Ortus Creatio, French limited liability company (SARL) with a share capital of €1,000\nRegistered office: 5 impasse Samson, 92320 Châtillon, France",
             'Ortus Creatio, French limited liability company (SARL)'],
        ],
        'fr' => [
            ["Ortus Creatio, société à responsabilité limitée (SARL) au capital de 1 000 €\nSiège social : 5 impasse Samson, 92320 Châtillon",
             'Ortus Creatio, société à responsabilité limitée (SARL)'],
        ],
    ];
}

return [
    'titre' => 'Logos des médias (médiathèque, rattachement des logos fournis) ; mentions légales sans capital ni siège',

    'monter' => function () {
        $trace = ['medias' => [], 'fiches' => [], 'pages' => [], 'sans' => []];

        // ---------- 1. les deux colonnes de la médiathèque ----------
        if (!bd_colonne_existe('medias', 'cadre')) bd()->exec("ALTER TABLE medias ADD COLUMN cadre VARCHAR(40) NOT NULL DEFAULT '' AFTER hauteur");
        if (!bd_colonne_existe('medias', 'origine')) bd()->exec("ALTER TABLE medias ADD COLUMN origine VARCHAR(20) NOT NULL DEFAULT '' AFTER cadre");
        $GLOBALS['medias_perimes'] = true;

        // ---------- 2. les logos fournis, rattachés à leur média ----------
        $r = logos_dossier_rattacher();
        $trace['medias'] = $r['medias'];
        $trace['fiches'] = $r['fiches'];
        $trace['sans'] = $r['sans'];

        // ---------- 3. les mentions légales ----------
        if (bd_table_existe('pages_textes')) {
            foreach (migration_025_mentions() as $langue => $passages) {
                $avant = bd_valeur("SELECT texte FROM pages_textes WHERE page = 'mentions' AND langue = ?", [$langue]);
                if (!is_string($avant) || $avant === '') continue;
                $apres = str_replace("\r\n", "\n", $avant);
                foreach ($passages as [$ancien, $neuf]) $apres = str_replace($ancien, $neuf, $apres);
                if ($apres === $avant) continue;
                bd_requete("UPDATE pages_textes SET texte = ?, modifie_le = NOW(), modifie_par = 'corrections du 12/12/2026' WHERE page = 'mentions' AND langue = ?", [$apres, $langue]);
                $trace['pages'][$langue] = $avant;
            }
        }

        reglage_ecrire('migration_025', json_encode($trace, JSON_UNESCAPED_UNICODE));
        $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        $trace = json_decode((string) reglage('migration_025'), true) ?: [];
        foreach ((array) ($trace['pages'] ?? []) as $langue => $texte) {
            bd_requete("UPDATE pages_textes SET texte = ? WHERE page = 'mentions' AND langue = ?", [(string) $texte, (string) $langue]);
        }
        foreach ((array) ($trace['fiches'] ?? []) as $fiche => $media) {
            bd_requete('UPDATE annuaire SET logo_id = NULL WHERE id = ? AND logo_id = ?', [(int) $fiche, (int) $media]);
        }
        foreach ((array) ($trace['medias'] ?? []) as $id) {
            $id = (int) $id;
            // un logo rattaché ailleurs depuis (à la main, sur une autre fiche ou une distinction) reste dans la médiathèque
            $sert = bd_valeur('SELECT 1 FROM annuaire WHERE logo_id = ?', [$id]) || bd_valeur('SELECT 1 FROM distinctions WHERE logo_id = ?', [$id])
                || bd_valeur('SELECT 1 FROM medias_usages WHERE media_id = ? OR affiche_id = ?', [$id, $id]);
            if (!$sert) bd_requete('DELETE FROM medias WHERE id = ?', [$id]);
        }
        if (bd_colonne_existe('medias', 'origine')) bd()->exec('ALTER TABLE medias DROP COLUMN origine');
        if (bd_colonne_existe('medias', 'cadre')) bd()->exec('ALTER TABLE medias DROP COLUMN cadre');
        $GLOBALS['medias_perimes'] = true;
        bd_requete("DELETE FROM reglages WHERE cle = 'migration_025'");
        $GLOBALS['donnees_modifiees'] = true;
    },
];
