<?php
/**
 * Migration 026 : un seul statut, celui du concert ; une date s'affiche ou se masque (13/12/2026, version 1.9).
 *
 * Décision de l'éditeur : on ne règle plus le statut de chaque date (connue, sous embargo, annoncée…). Le concert porte son
 * statut (à valider, publié, sous embargo, non publié), qui vaut pour toutes ses dates ; une date peut seulement être masquée.
 * La colonne `representations.statut` reste, comme rouage interne de la publication du site (voir inclus/agenda.php,
 * concert_dates_accorder()).
 *
 * La reprise de l'existant ne change RIEN à ce que le site montre :
 * 1. `representations.masquee` (0/1) : la date ne sort pas sur le site.
 * 2. Une date « sous embargo » (annonce prévue à une date fixe) n'était pas montrée : elle devient une date masquée.
 * 3. Un concert « publié » dont aucune date n'était annoncée ni publiée ne montrait rien : il redevient « à valider ».
 *    C'est le cas de tous les concerts d'avant le 7 décembre 2026 entrés par l'extrait de l'agence, que la migration 023 avait
 *    dits « publiés » : « Valider et publier » n'avait pas prise sur eux.
 * 4. Dans un concert « publié » qui montre déjà des dates, une date restée « connue » n'était pas montrée : elle est masquée.
 * 5. Dans un concert qui n'est pas « publié », les dates « annoncées » ou « publiées » ne sortaient pas : elles redeviennent
 *    « connues ». Elles paraîtront toutes, sauf les masquées, quand le concert sera publié.
 *
 * Défaire : les statuts des concerts et des dates d'avant sont remis (ils sont gardés dans le réglage `migration_026`), la
 * colonne est retirée.
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Un seul statut par concert ; une date s\'affiche ou se masque',

    'monter' => function () {
        $trace = ['concerts' => [], 'dates' => []];
        bd_colonne_ajouter('representations', 'masquee', "TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'la date ne sort pas sur le site' AFTER statut");

        // l'état d'avant, pour pouvoir défaire : seulement ce qui va changer
        $garder_date = function (array $r) use (&$trace) { $trace['dates'][(int) $r['id']] = [$r['statut'], $r['embargo_le']]; };

        // 2. l'embargo d'une seule date : la date est masquée
        foreach (bd_lignes("SELECT id, statut, embargo_le FROM representations WHERE statut = 'embargo'") as $r) {
            $garder_date($r);
            bd_requete("UPDATE representations SET masquee = 1, statut = 'connue', embargo_le = NULL WHERE id = ?", [$r['id']]);
        }

        // 3. « publié » sans aucune date qui sorte : à valider
        foreach (bd_lignes("SELECT c.id, c.publication, c.publie FROM concerts c WHERE c.publication = 'publie'
                            AND NOT EXISTS (SELECT 1 FROM representations r WHERE r.concert_id = c.id AND r.statut IN ('annoncee', 'publiee'))") as $c) {
            $trace['concerts'][(int) $c['id']] = [$c['publication'], (int) $c['publie']];
            bd_requete("UPDATE concerts SET publication = 'a_valider', publie = 0 WHERE id = ?", [$c['id']]);
        }

        // 4. « publié » qui montre des dates : celles qui ne sortaient pas sont masquées
        bd_requete("UPDATE representations r JOIN concerts c ON c.id = r.concert_id SET r.masquee = 1 WHERE c.publication = 'publie' AND r.statut = 'connue'");

        // 5. pas « publié » : aucune date n'est en instance de paraître
        foreach (bd_lignes("SELECT r.id, r.statut, r.embargo_le FROM representations r JOIN concerts c ON c.id = r.concert_id
                            WHERE c.publication <> 'publie' AND r.statut IN ('annoncee', 'publiee')") as $r) {
            $garder_date($r);
            bd_requete("UPDATE representations SET statut = 'connue' WHERE id = ?", [$r['id']]);
        }

        reglage_ecrire('migration_026', json_encode($trace, JSON_UNESCAPED_UNICODE));
        $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        $trace = json_decode((string) reglage('migration_026'), true) ?: [];
        foreach ((array) ($trace['concerts'] ?? []) as $id => [$publication, $publie]) {
            bd_requete('UPDATE concerts SET publication = ?, publie = ? WHERE id = ?', [(string) $publication, (int) $publie, (int) $id]);
        }
        foreach ((array) ($trace['dates'] ?? []) as $id => [$statut, $embargo_le]) {
            bd_requete('UPDATE representations SET statut = ?, embargo_le = ? WHERE id = ?', [(string) $statut, $embargo_le ?: null, (int) $id]);
        }
        bd_colonne_retirer('representations', 'masquee');
        bd_requete("DELETE FROM reglages WHERE cle = 'migration_026'");
        $GLOBALS['donnees_modifiees'] = true;
    },
];
