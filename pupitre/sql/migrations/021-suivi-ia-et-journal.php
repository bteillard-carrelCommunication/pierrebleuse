<?php
/**
 * Migration 021 : suivi de la consommation de l'IA, nettoyage du journal (03/12/2026).
 *
 * APPELS À L'IA (`appels_ia`). Une colonne `recherches` : le nombre de recherches sur le web qu'un appel a faites
 * (elles sont facturées à part des jetons). Un index sur la date, pour les totaux par mois de l'écran
 * Administration › Consommation de l'IA (inclus/ia_conso.php), réservé aux pilotes.
 *
 * JOURNAL. Avant le 03/12/2026, passer un compte au rôle « artiste » écrivait l'ancienne empreinte de son mot de
 * passe dans le journal (colonne `avant`). Le journal ne garde plus ces valeurs (journal_masquer(), inclus/journal.php) ;
 * cette migration retire celles qui s'y trouvent déjà : la valeur devient « (masqué) », la ligne reste.
 *
 * METRICOOL. Deux colonnes sur `communications` : quand et comment l'action a été envoyée à Metricool
 * (`metricool_le`, `metricool_etat` : « programmee » ou « brouillon »), pour l'envoi depuis Pupitre
 * (inclus/metricool_ecriture.php). Une table `comptes_sociaux_mesures` : les mesures des comptes (abonnés,
 * impressions, interactions…), jour par jour, par marque et par réseau, pour l'écran « Comptes sociaux ».
 *
 * TON D'UN ARTICLE. Cinq colonnes, les mêmes sur `veille` et sur `articles` : `ton` (positif, neutre, negatif, ou vide),
 * `ton_origine` (main, ia), `ton_confiance`, `ton_raison`, `ton_le` (inclus/ton.php). Classement interne : rien ne sort sur le site.
 *
 * LIBELLÉ DU SITE. « Click to start » : l'invitation qui tient le milieu de l'écran quand le navigateur refuse de
 * lancer la musique sans geste (retour de qualification du 03/12/2026). Réglable sur l'écran du bloc « Ouverture ».
 *
 * Défaire : les colonnes, l'index, la table des mesures et le libellé sont retirés. Les valeurs masquées du journal ne reviennent pas, c'est voulu.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Suivi de l\'IA, journal sans empreinte, Metricool (envoi, mesures des comptes), ton des articles, « Click to start »',

    'monter' => function () {
        bd_colonne_ajouter('appels_ia', 'recherches', "SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'recherches sur le web faites par cet appel' AFTER jetons_sortie");
        if (!bd_index_existe('appels_ia', 'appels_ia_cree_le')) bd()->exec('ALTER TABLE appels_ia ADD INDEX appels_ia_cree_le (cree_le)');

        // le journal : toute valeur d'un champ sensible devient « (masqué) » ; une valeur déjà entre parenthèses reste
        $champs = ['mot_de_passe', 'jeton', 'jeton_hache', 'cle_api', 'secret'];
        $ou = implode(' OR ', array_map(fn($c) => "avant LIKE '%\"$c\"%' OR apres LIKE '%\"$c\"%'", $champs));
        foreach (bd_lignes("SELECT id, avant, apres FROM journal WHERE $ou") as $l) {
            $maj = [];
            foreach (['avant', 'apres'] as $col) {
                $v = $l[$col] === null ? null : json_decode((string) $l[$col], true);
                if (!is_array($v)) continue;
                $change = false;
                foreach ($champs as $c) {
                    if (!array_key_exists($c, $v)) continue;
                    $x = $v[$c];
                    if (is_string($x) && preg_match('/^\(.*\)$/su', $x)) continue;
                    $v[$c] = ($x === null || $x === '') ? '(vide)' : '(masqué)';
                    $change = true;
                }
                if ($change) $maj[$col] = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            if ($maj) {
                $pose = implode(', ', array_map(fn($k) => "$k = ?", array_keys($maj)));
                bd_requete("UPDATE journal SET $pose WHERE id = ?", [...array_values($maj), (int) $l['id']]);
            }
        }

        bd_colonne_ajouter('communications', 'metricool_le', "DATETIME NULL COMMENT 'envoi de l''action à Metricool depuis Pupitre'");
        bd_colonne_ajouter('communications', 'metricool_etat', "VARCHAR(20) NOT NULL DEFAULT '' COMMENT 'programmee ou brouillon : ce que Pupitre a demandé à Metricool'");
        bd()->exec("CREATE TABLE IF NOT EXISTS comptes_sociaux_mesures (
            marque     VARCHAR(40)  NOT NULL COMMENT 'identifiant de la marque sur Metricool (blogId)',
            reseau     VARCHAR(30)  NOT NULL,
            metrique   VARCHAR(40)  NOT NULL COMMENT 'abonnes, impressions, interactions… (METRICOOL_COMPTES, inclus/metricool_ecriture.php)',
            jour       DATE         NOT NULL,
            valeur     DOUBLE       NOT NULL DEFAULT 0,
            releve_le  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (marque, reseau, metrique, jour)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        foreach (['veille', 'articles'] as $table) {
            bd_colonne_ajouter($table, 'ton', "VARCHAR(10) NOT NULL DEFAULT '' COMMENT 'positif, neutre, negatif ; vide : non évalué'");
            bd_colonne_ajouter($table, 'ton_origine', "VARCHAR(10) NOT NULL DEFAULT '' COMMENT 'main ou ia'");
            bd_colonne_ajouter($table, 'ton_confiance', "VARCHAR(10) NOT NULL DEFAULT '' COMMENT 'haute, moyenne, faible : ce que dit l''IA'");
            bd_colonne_ajouter($table, 'ton_raison', "VARCHAR(300) NOT NULL DEFAULT '' COMMENT 'la phrase de l''IA'");
            bd_colonne_ajouter($table, 'ton_le', 'DATETIME NULL');
        }

        // le libellé de l'invitation, en anglais, avec sa traduction française validée (les mêmes textes que js/contenu.js)
        $colonne = 'texte_' . langue_reference();
        if (!bd_valeur("SELECT 1 FROM libelles WHERE cle = 'ouverture.demarrer'")) {
            $ordre = (int) bd_valeur('SELECT MAX(ordre) FROM libelles') + 1;
            bd_requete("INSERT INTO libelles (cle, $colonne, groupe, ordre) VALUES ('ouverture.demarrer', 'Click to start', 'ouverture', ?)", [$ordre]);
            bd_requete("INSERT INTO traductions (objet, objet_id, champ, langue, texte, statut, origine, empreinte) VALUES ('libelles', 'ouverture.demarrer', 'texte', 'fr', 'Cliquez pour commencer', 'validee', 'reprise', ?)
                        ON DUPLICATE KEY UPDATE texte = VALUES(texte), statut = 'validee', origine = 'reprise', empreinte = VALUES(empreinte)", [md5('Click to start')]);
        }
        $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        foreach (['veille', 'articles'] as $table) foreach (['ton', 'ton_origine', 'ton_confiance', 'ton_raison', 'ton_le'] as $c) bd_colonne_retirer($table, $c);
        bd()->exec('DROP TABLE IF EXISTS comptes_sociaux_mesures');
        bd_colonne_retirer('communications', 'metricool_le');
        bd_colonne_retirer('communications', 'metricool_etat');
        bd_requete("DELETE FROM libelles WHERE cle = 'ouverture.demarrer'");
        bd_requete("DELETE FROM traductions WHERE objet = 'libelles' AND objet_id = 'ouverture.demarrer'");
        $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = true;
        if (bd_index_existe('appels_ia', 'appels_ia_cree_le')) bd()->exec('ALTER TABLE appels_ia DROP INDEX appels_ia_cree_le');
        bd_colonne_retirer('appels_ia', 'recherches');
    },
];
