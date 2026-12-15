<?php
/**
 * Migration 030 : le consentement à la mesure d'audience (15/12/2026, version 1.11).
 *
 * 1. Les libellés du petit bandeau de consentement du site (js/consentement.js), groupe « consentement », en anglais et en
 *    français : la question, « Oui », « Non », « En savoir plus ». Modifiables dans Site internet › Blocs › Pied de page.
 * 2. La page Confidentialité du site (pages_textes, en et fr) : elle disait que le site n'utilise aucun outil de mesure
 *    d'audience. Elle dit maintenant que Google Analytics ne fonctionne qu'après l'accord donné dans le bandeau, ce qui est
 *    mesuré et par qui, que la réponse est gardée six mois sur l'appareil, et comment la changer (lien « #consentement »).
 *    Chaque passage n'est remplacé que s'il est encore celui du départ (migration 020) : un texte réécrit en ligne n'est pas
 *    écrasé, et ce qui manque alors est à compléter à la main (le journal de la migration le dit). Durée de conservation des
 *    données de mesure : « de 2 à 14 mois » (décision de l'utilisateur, 16/12/2026 : la plage que Google Analytics propose).
 *
 * Défaire : les libellés ajoutés ici sont retirés (avec leurs traductions) ; les deux textes sont remis tels qu'ils étaient.
 */

defined('PUPITRE') or exit;

/** clé => [groupe, en, fr] */
function migration_030_libelles(): array
{
    return [
        'consentement.texte' => ['consentement', 'Allow audience measurement (Google Analytics)?', 'Autoriser la mesure d\'audience (Google Analytics) ?'],
        'consentement.accepter' => ['consentement', 'Yes', 'Oui'],
        'consentement.refuser' => ['consentement', 'No', 'Non'],
        'consentement.savoir' => ['consentement', 'Learn more', 'En savoir plus'],
    ];
}

/** Confidentialité : langue => [[passage du texte de départ, ce qui le remplace], …] (sauts de ligne \n). */
function migration_030_confidentialite(): array
{
    return [
        'en' => [
            ['- The website itself sets no cookies and uses no analytics or advertising tools.',
             '- The website itself sets no cookies and uses no advertising tools. Audience measurement (Google Analytics) runs only if you allow it, from the small banner at the bottom right of the page; nothing is sent to Google before that.'],
            ["\n## What the website stores on your device",
             "Audience measurement :: If you allow it, Google Analytics counts visits and pages viewed, with the browser, the device and the approximate location derived from the IP address, which is not stored. Google (Google Ireland Limited) sets cookies on your device for this purpose and processes the data on our behalf; it may transfer it outside the European Union. We use it only to understand how the website is read. Nothing is loaded or sent before you choose “Yes” in the small banner at the bottom right; you may change your mind at any time: [change my choice](#consentement). Your answer is kept for six months. Retention period of the measurement data: 2 to 14 months.\n\n## What the website stores on your device"],
            ['The website writes three preferences to your browser\'s storage.', 'The website writes four preferences to your browser\'s storage.'],
            ['- the fact that you paused the music, forgotten when you close the tab.',
             "- the fact that you paused the music, forgotten when you close the tab;\n- your answer to the audience-measurement question, yes or no, kept for six months and then asked again."],
            ["\n## Your rights",
             "Audience measurement :: Google Analytics is loaded, from googletagmanager.com, only after you have said yes (see above); Google may then set its own cookies.\n\n## Your rights"],
        ],
        'fr' => [
            ['- Il ne dépose lui-même aucun cookie et n\'utilise aucun outil de mesure d\'audience ni de publicité.',
             '- Il ne dépose lui-même aucun cookie et n\'utilise aucun outil publicitaire. La mesure d\'audience (Google Analytics) ne fonctionne que si vous l\'autorisez, depuis le petit bandeau en bas à droite de la page ; rien n\'est transmis à Google avant.'],
            ["\n## Ce que le site enregistre sur votre appareil",
             "Mesure d'audience :: Si vous l'autorisez, Google Analytics compte les visites et les pages vues, avec le navigateur, l'appareil et la localisation approximative déduite de l'adresse IP, qui n'est pas conservée. Google (Google Ireland Limited) dépose pour cela des cookies sur votre appareil et traite ces données pour notre compte ; il peut les transférer hors de l'Union européenne. Elles nous servent seulement à comprendre comment le site est lu. Rien n'est chargé ni transmis avant que vous ayez choisi « Oui » dans le petit bandeau en bas à droite ; vous pouvez changer d'avis à tout moment : [modifier mon choix](#consentement). Votre réponse est gardée six mois. Durée de conservation des données de mesure : de 2 à 14 mois.\n\n## Ce que le site enregistre sur votre appareil"],
            ['Le site écrit trois préférences dans le stockage de votre navigateur.', 'Le site écrit quatre préférences dans le stockage de votre navigateur.'],
            ['- le fait d\'avoir mis la musique en pause, oublié à la fermeture de l\'onglet.',
             "- le fait d'avoir mis la musique en pause, oublié à la fermeture de l'onglet ;\n- votre réponse à la question de la mesure d'audience, oui ou non, gardée six mois puis redemandée."],
            ["\n## Vos droits",
             "Mesure d'audience :: Google Analytics n'est chargé, depuis googletagmanager.com, qu'après votre accord (voir plus haut) ; Google peut alors déposer ses propres cookies.\n\n## Vos droits"],
        ],
    ];
}

return [
    'titre' => 'Mesure d\'audience : les libellés du bandeau de consentement, la page Confidentialité',

    'monter' => function () {
        $trace = ['libelles' => [], 'pages' => [], 'manques' => []];

        // ---------- 1. les libellés du bandeau ----------
        if (bd_table_existe('libelles')) {
            $colonne = 'texte_' . langue_reference();
            $ordre = (int) bd_valeur('SELECT MAX(ordre) FROM libelles');
            foreach (migration_030_libelles() as $cle => [$groupe, $en, $fr]) {
                if (!bd_valeur('SELECT 1 FROM libelles WHERE cle = ?', [$cle])) {
                    bd_requete("INSERT INTO libelles (cle, $colonne, groupe, ordre) VALUES (?, ?, ?, ?)", [$cle, $en, $groupe, ++$ordre]);
                    $trace['libelles'][] = $cle;
                }
                bd_requete("INSERT INTO traductions (objet, objet_id, champ, langue, texte, statut, origine, empreinte) VALUES ('libelles', ?, 'texte', 'fr', ?, 'validee', 'reprise', ?)
                            ON DUPLICATE KEY UPDATE texte = VALUES(texte), statut = 'validee', origine = 'reprise', empreinte = VALUES(empreinte)", [$cle, $fr, md5($en)]);
            }
            $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = true;
        }

        // ---------- 2. la page Confidentialité ----------
        if (bd_table_existe('pages_textes')) {
            foreach (migration_030_confidentialite() as $langue => $passages) {
                $avant = bd_valeur("SELECT texte FROM pages_textes WHERE page = 'confidentialite' AND langue = ?", [$langue]);
                if (!is_string($avant) || $avant === '') continue;
                $apres = str_replace("\r\n", "\n", $avant);
                foreach ($passages as $i => [$ancien, $neuf]) {
                    if (substr_count($apres, $ancien) === 1) $apres = str_replace($ancien, $neuf, $apres);
                    else $trace['manques'][] = "$langue : passage " . ($i + 1);      // réécrit en ligne : à compléter à la main
                }
                if ($apres === $avant) continue;
                bd_requete("UPDATE pages_textes SET texte = ?, modifie_le = NOW(), modifie_par = 'mesure d\\'audience (migration 030)' WHERE page = 'confidentialite' AND langue = ?", [$apres, $langue]);
                $trace['pages'][$langue] = $avant;
            }
        }

        reglage_ecrire('migration_030', json_encode($trace, JSON_UNESCAPED_UNICODE));
        $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        $trace = json_decode((string) reglage('migration_030'), true) ?: [];
        foreach ((array) ($trace['pages'] ?? []) as $langue => $texte) {
            bd_requete("UPDATE pages_textes SET texte = ? WHERE page = 'confidentialite' AND langue = ?", [(string) $texte, (string) $langue]);
        }
        foreach ((array) ($trace['libelles'] ?? []) as $cle) {
            bd_requete('DELETE FROM libelles WHERE cle = ?', [$cle]);
            bd_requete("DELETE FROM traductions WHERE objet = 'libelles' AND objet_id = ?", [$cle]);
        }
        bd_requete("DELETE FROM reglages WHERE cle = 'migration_030'");
        $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = $GLOBALS['donnees_modifiees'] = true;
    },
];
