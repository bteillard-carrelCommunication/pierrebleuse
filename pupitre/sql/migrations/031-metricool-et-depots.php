<?php
/**
 * Migration 031 : les statistiques de visite par Metricool, la nouvelle adresse des zones de dépôt (17/12/2026, version 1.12).
 *
 * 1. La page Confidentialité du site (pages_textes, en et fr) : le site compte désormais ses visites avec Metricool, sans
 *    cookie ni rien d'écrit sur l'appareil, donc sans bandeau ; Google Analytics reste derrière le bandeau. Trois passages :
 *    « En bref », une ligne « Statistiques de visite » dans « Données traitées » (le titre de la ligne Google Analytics
 *    devient « Mesure d'audience (Google Analytics) »), une ligne dans « Services tiers ». Ce que Metricool déclare et que
 *    l'on a vérifié (17/12/2026) : son traceur n'écrit ni cookie ni stockage, ses réponses ne posent pas de cookie. Ce qu'il
 *    ne dit pas publiquement : la durée de conservation, laissée « à compléter » (==…==) jusqu'à la réponse de Metricool.
 *    Chaque passage n'est remplacé que s'il est encore celui de la migration 030 : un texte réécrit en ligne n'est pas
 *    écrasé, et ce qui manque alors est à compléter à la main (le journal de la migration le dit).
 * 2. Les zones de dépôt : toutes celles qui sont ouvertes sont FERMÉES (décision de l'utilisateur, 17/12/2026). Leurs liens
 *    menaient à l'adresse technique de Pupitre (pupitre/depot.php, hors service depuis la 1.12) ; une zone se rouvre sous un
 *    nouveau lien, sur le domaine du site (upload/?z=…), depuis la fiche du concert ou l'écran Espaces médias. Les fichiers
 *    déjà déposés restent.
 * 3. Le compteur Metricool : le réglage « code de suivi Metricool » (Réglages › Référencement) reçoit le hash du site que
 *    Metricool a donné à l'utilisateur (Connexions › Site web, 17/12/2026), s'il n'est pas déjà réglé. Rien ne part sur le
 *    site avant la prochaine publication ; le hash se change ou s'efface dans Réglages.
 *
 * Défaire : les deux textes sont remis tels qu'ils étaient ; les zones fermées ici sont rouvertes (avec leur ancien lien) ;
 * le code de suivi posé ici est retiré, s'il n'a pas été changé depuis.
 */

defined('PUPITRE') or exit;

/** Confidentialité : langue => [[passage du texte de la migration 030, ce qui le remplace], …] (sauts de ligne \n). */
function migration_031_confidentialite(): array
{
    return [
        'en' => [
            ['- The website itself sets no cookies and uses no advertising tools. Audience measurement (Google Analytics) runs only if you allow it, from the small banner at the bottom right of the page; nothing is sent to Google before that.',
             '- The website itself sets no cookies and uses no advertising tools. It counts its visits with Metricool, without cookies. Audience measurement by Google Analytics runs only if you allow it, from the small banner at the bottom right of the page; nothing is sent to Google before that.'],
            ['Audience measurement :: If you allow it, Google Analytics counts visits',
             "Visit statistics :: The website counts its visits with Metricool (Metricool Software, S.L., Spain), which processes this data on our behalf: for each page viewed, the address of the page, the size of the browser window and the page you came from, along with the country derived from the IP address, which is not stored. No cookie is set, nothing is written to your device and no identifier is assigned to you: this counting does not require your consent. We use it only to know how many people read the website, and which pages. Retention period: ==to be completed, depending on Metricool==\nAudience measurement (Google Analytics) :: If you allow it, Google Analytics counts visits"],
            ['Audience measurement :: Google Analytics is loaded, from googletagmanager.com,',
             "Visit statistics :: Metricool's counter is loaded from tracker.metricool.com on every page; it sets no cookies and writes nothing to your device.\nAudience measurement :: Google Analytics is loaded, from googletagmanager.com,"],
        ],
        'fr' => [
            ['- Il ne dépose lui-même aucun cookie et n\'utilise aucun outil publicitaire. La mesure d\'audience (Google Analytics) ne fonctionne que si vous l\'autorisez, depuis le petit bandeau en bas à droite de la page ; rien n\'est transmis à Google avant.',
             '- Il ne dépose lui-même aucun cookie et n\'utilise aucun outil publicitaire. Il compte ses visites avec Metricool, sans cookie. La mesure d\'audience de Google Analytics ne fonctionne que si vous l\'autorisez, depuis le petit bandeau en bas à droite de la page ; rien n\'est transmis à Google avant.'],
            ['Mesure d\'audience :: Si vous l\'autorisez, Google Analytics compte les visites',
             "Statistiques de visite :: Le site compte ses visites avec Metricool (Metricool Software, S.L., Espagne), qui traite ces données pour notre compte : à chaque page vue, l'adresse de la page, la taille de la fenêtre du navigateur et la page d'où vous venez, ainsi que le pays déduit de l'adresse IP, qui n'est pas conservée. Aucun cookie n'est déposé, rien n'est écrit sur votre appareil et aucun identifiant ne vous est attribué : ce comptage ne demande pas votre accord. Il nous sert seulement à savoir combien de personnes lisent le site, et quelles pages. Durée de conservation : ==à compléter selon Metricool==\nMesure d'audience (Google Analytics) :: Si vous l'autorisez, Google Analytics compte les visites"],
            ['Mesure d\'audience :: Google Analytics n\'est chargé, depuis googletagmanager.com,',
             "Statistiques de visite :: Le compteur de Metricool est chargé depuis tracker.metricool.com à chaque page ; il ne dépose aucun cookie et n'écrit rien sur votre appareil.\nMesure d'audience :: Google Analytics n'est chargé, depuis googletagmanager.com,"],
        ],
    ];
}

return [
    'titre' => 'Statistiques de visite par Metricool (page Confidentialité, code de suivi du site) ; zones de dépôt fermées, à rouvrir sous leur nouvelle adresse',

    'monter' => function () {
        $trace = ['pages' => [], 'manques' => [], 'zones' => [], 'metricool' => ''];

        // ---------- 1. la page Confidentialité ----------
        if (bd_table_existe('pages_textes')) {
            foreach (migration_031_confidentialite() as $langue => $passages) {
                $avant = bd_valeur("SELECT texte FROM pages_textes WHERE page = 'confidentialite' AND langue = ?", [$langue]);
                if (!is_string($avant) || $avant === '') continue;
                $apres = str_replace("\r\n", "\n", $avant);
                foreach ($passages as $i => [$ancien, $neuf]) {
                    if (substr_count($apres, $ancien) === 1) $apres = str_replace($ancien, $neuf, $apres);
                    else $trace['manques'][] = "$langue : passage " . ($i + 1);      // réécrit en ligne : à compléter à la main
                }
                if ($apres === $avant) continue;
                bd_requete("UPDATE pages_textes SET texte = ?, modifie_le = NOW(), modifie_par = 'statistiques Metricool (migration 031)' WHERE page = 'confidentialite' AND langue = ?", [$apres, $langue]);
                $trace['pages'][$langue] = $avant;
            }
        }

        // ---------- 2. les zones de dépôt ouvertes : fermées ----------
        if (bd_table_existe('depots')) {
            $trace['zones'] = array_map('intval', bd_colonne('SELECT id FROM depots WHERE ferme = 0'));
            if ($trace['zones']) bd_requete('UPDATE depots SET ferme = 1 WHERE ferme = 0');
        }

        // ---------- 3. le code de suivi Metricool du site, s'il n'est pas déjà réglé ----------
        $hash = '14f53e72c363110b5caffae206c85ce2';      // Metricool › Connexions › Site web (pierrebleuse.com), 17/12/2026
        if (trim((string) reglage('mesure_metricool')) === '') {
            reglage_ecrire('mesure_metricool', $hash);
            $trace['metricool'] = $hash;
        }

        reglage_ecrire('migration_031', json_encode($trace, JSON_UNESCAPED_UNICODE));
        $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        $trace = json_decode((string) reglage('migration_031'), true) ?: [];
        foreach ((array) ($trace['pages'] ?? []) as $langue => $texte) {
            bd_requete("UPDATE pages_textes SET texte = ? WHERE page = 'confidentialite' AND langue = ?", [(string) $texte, (string) $langue]);
        }
        $zones = array_values(array_filter(array_map('intval', (array) ($trace['zones'] ?? []))));
        if ($zones) bd_requete('UPDATE depots SET ferme = 0 WHERE id IN (' . implode(',', array_fill(0, count($zones), '?')) . ')', $zones);
        $hash = (string) ($trace['metricool'] ?? '');
        if ($hash !== '') bd_requete("DELETE FROM reglages WHERE cle = 'mesure_metricool' AND valeur = ?", [$hash]);
        bd_requete("DELETE FROM reglages WHERE cle = 'migration_031'");
        $GLOBALS['donnees_modifiees'] = true;
    },
];
