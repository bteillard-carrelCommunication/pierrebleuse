<?php
/**
 * Migration 023 : profil « Agent », workflow de publication des concerts, périodes d'activité artistique (07/12/2026, version 1.7).
 *
 * 1. Le rôle « agent » (`comptes.role`, ENUM élargi) : il voit et complète les concerts, valide ou refuse leur publication, tient les
 *    espaces médias et l'annuaire ; rien d'autre (inclus/droits.php).
 * 2. Le statut de publication d'un concert (`concerts.publication` : a_valider, publie, embargo, non_publie) et sa date de publication
 *    programmée (`concerts.publier_le`). La colonne `publie` reste, tenue en miroir (1 ⇔ publie). Reprise de l'existant SANS changer
 *    ce qui sort sur le site : publié → « publie », dépublié → « non_publie ».
 * 3. Les périodes d'activité (`periodes`) et leurs concerts rattachés (`periodes_concerts`).
 * 4. Les libellés du site qu'elles emploient (types de période, « en cours », « concerts de cette période »), en anglais avec leur
 *    traduction française validée.
 *
 * Défaire : les tables et les colonnes sont retirées (les périodes saisies avec), les agents redeviennent éditeurs, les libellés sont effacés.
 */

defined('PUPITRE') or exit;

/** Les libellés du site : clé => [groupe, anglais, français]. */
function migration_023_libelles(): array
{
    return [
        'agenda.periode.production_lyrique' => ['agenda', 'Opera production', 'Production lyrique'],
        'agenda.periode.residence' => ['agenda', 'Artistic residency', 'Résidence artistique'],
        'agenda.periode.repetitions' => ['agenda', 'Rehearsals', 'Répétitions'],
        'agenda.periode.enregistrement' => ['agenda', 'Recording sessions', 'Enregistrement'],
        'agenda.periode.tournee' => ['agenda', 'Tour', 'Tournée'],
        'agenda.periode.autre' => ['agenda', 'Other activity', 'Autre activité'],
        'agenda.periode.encours' => ['agenda', 'Ongoing', 'En cours'],
        'agenda.periode.concerts' => ['agenda', 'Concerts in this period', 'Concerts de cette période'],
        'agenda.periode.periode' => ['agenda', 'Period', 'Période'],
    ];
}

/** Pose la traduction française validée d'un libellé, avec l'empreinte du texte de référence. */
function migration_023_traduction(string $cle, string $en, string $fr): void
{
    bd_requete("INSERT INTO traductions (objet, objet_id, champ, langue, texte, statut, origine, empreinte) VALUES ('libelles', ?, 'texte', 'fr', ?, 'validee', 'reprise', ?)
                ON DUPLICATE KEY UPDATE texte = VALUES(texte), statut = 'validee', origine = 'reprise', empreinte = VALUES(empreinte)", [$cle, $fr, md5($en)]);
}

return [
    'titre' => 'Rôle agent, publication des concerts, périodes d\'activité',

    'monter' => function () {
        $moteur = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // ---------- 1. le rôle « agent » ----------
        bd()->exec("ALTER TABLE comptes MODIFY role ENUM('pilote','editeur','agent','artiste') NOT NULL");

        // ---------- 2. publication d'un concert ----------
        if (bd_colonne_ajouter('concerts', 'publication', "ENUM('a_valider','publie','embargo','non_publie') NOT NULL DEFAULT 'a_valider' COMMENT 'statut de publication du concert : la commande d''ensemble, publie tenu en miroir' AFTER publie")) {
            // reprise : rien ne change sur le site
            bd_requete("UPDATE concerts SET publication = IF(publie = 1, 'publie', 'non_publie')");
        }
        bd_colonne_ajouter('concerts', 'publier_le', "DATETIME NULL COMMENT 'sous embargo : publié de lui-même à cette échéance' AFTER publication");
        if (!bd_index_existe('concerts', 'publication')) bd()->exec('ALTER TABLE concerts ADD INDEX publication (publication, publier_le)');

        // ---------- 3. périodes d'activité ----------
        if (!bd_table_existe('periodes')) {
            bd()->exec("CREATE TABLE periodes (
                id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
                cle             VARCHAR(80)  NOT NULL COMMENT 'identifiant dans les fichiers du site (periode-…)',
                titre_en        VARCHAR(255) NOT NULL,
                type            ENUM('production_lyrique','residence','repetitions','enregistrement','tournee','autre') NOT NULL DEFAULT 'autre',
                debut           DATE         NOT NULL,
                fin             DATE         NOT NULL,
                institution_en  VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'institution ou orchestre',
                salle_en        VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'lieu',
                ville_en        VARCHAR(120) NOT NULL DEFAULT '',
                pays_en         VARCHAR(120) NOT NULL DEFAULT '',
                description_en  TEXT         NULL,
                media_id        INT UNSIGNED NULL COMMENT 'visuel facultatif (médiathèque)',
                publication     ENUM('a_valider','publie','embargo','non_publie') NOT NULL DEFAULT 'a_valider',
                publier_le      DATETIME     NULL COMMENT 'sous embargo : publiée d''elle-même à cette échéance',
                notes_internes  TEXT         NULL,
                cree_le         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                modifie_le      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY cle (cle),
                KEY dates (debut, fin),
                KEY publication (publication, publier_le)
            ) $moteur COMMENT='périodes d''activité artistique : production, résidence, répétitions, enregistrement, tournée'");
        }
        if (!bd_table_existe('periodes_concerts')) {
            bd()->exec("CREATE TABLE periodes_concerts (
                periode_id  INT UNSIGNED NOT NULL,
                concert_id  INT UNSIGNED NOT NULL,
                PRIMARY KEY (periode_id, concert_id),
                KEY concert (concert_id)
            ) $moteur COMMENT='concerts rattachés à une période, sans duplication'");
        }

        // ---------- 4. libellés du site ----------
        if (bd_table_existe('libelles')) {
            $colonne = 'texte_' . langue_reference();
            $ordre = (int) bd_valeur('SELECT MAX(ordre) FROM libelles');
            foreach (migration_023_libelles() as $cle => [$groupe, $en, $fr]) {
                if (!bd_valeur('SELECT 1 FROM libelles WHERE cle = ?', [$cle])) {
                    bd_requete("INSERT INTO libelles (cle, $colonne, groupe, ordre) VALUES (?, ?, ?, ?)", [$cle, $en, $groupe, ++$ordre]);
                }
                migration_023_traduction($cle, $en, $fr);
            }
            $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = true;
        }
        $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        bd_table_retirer('periodes_concerts');
        bd_table_retirer('periodes');
        if (bd_index_existe('concerts', 'publication')) bd()->exec('ALTER TABLE concerts DROP INDEX publication');
        bd_colonne_retirer('concerts', 'publier_le');
        bd_colonne_retirer('concerts', 'publication');
        bd_requete("UPDATE comptes SET role = 'editeur' WHERE role = 'agent'");
        bd()->exec("ALTER TABLE comptes MODIFY role ENUM('pilote','editeur','artiste') NOT NULL");
        if (bd_table_existe('libelles')) {
            $cles = array_keys(migration_023_libelles());
            $marques = implode(',', array_fill(0, count($cles), '?'));
            bd_requete("DELETE FROM libelles WHERE cle IN ($marques)", $cles);
            bd_requete("DELETE FROM traductions WHERE objet = 'libelles' AND objet_id IN ($marques)", $cles);
            $GLOBALS['libelles_perimes'] = $GLOBALS['traductions_perimees'] = true;
        }
    },
];
