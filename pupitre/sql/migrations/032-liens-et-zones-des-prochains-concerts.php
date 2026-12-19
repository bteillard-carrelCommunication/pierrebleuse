<?php
/**
 * Migration 032 : les liens laissés dans une zone de dépôt ; les zones des prochains concerts remises à zéro
 * (19/12/2026, version 1.14).
 *
 * 1. `depots_liens` : sur la page de dépôt, le contact peut laisser de zéro à plusieurs liens (WeTransfer, Google Drive,
 *    Dropbox, une galerie en ligne…), avec ou sans fichiers. Pupitre les montre avec les fichiers du concert (Images des
 *    concerts, Espaces médias). Seulement des adresses http ou https ; rien n'y est jamais ouvert par Pupitre lui-même.
 * 2. Les zones de dépôt déjà générées des concerts À VENIR (première date non annulée aujourd'hui ou plus tard ; décision de
 *    l'utilisateur, 19/12/2026 : « pour les prochains concerts, pas pour les concerts passés ») : elles avaient été générées
 *    sous l'ancienne adresse (pupitre/depot.php), puis fermées par la migration 031 ; fermées, elles bloquaient l'invitation
 *    automatique J-2. Une zone qui n'a rien reçu est SUPPRIMÉE : Pupitre la régénère d'elle-même, sous la bonne adresse
 *    (pierrebleuse.com/upload/?z=…), et l'envoie J-2 au contact (à défaut, aux agents). Une zone qui a déjà reçu des fichiers
 *    les garde : elle est seulement rouverte sous un nouveau lien, invitation à refaire (J-2, ou à la main). Les zones des
 *    concerts passés ne bougent pas.
 *
 * Défaire : les zones supprimées sont recréées telles qu'elles étaient (même identifiant, même ancien lien) ; les zones
 * remises reprennent leur lien et leur état d'avant ; la table des liens est retirée (avec les liens reçus depuis).
 */

defined('PUPITRE') or exit;

return [
    'titre' => 'Liens laissés dans les zones de dépôt ; zones de dépôt des prochains concerts remises à zéro (nouvelle adresse, invitation J-2)',

    'monter' => function () {
        $trace = ['supprimees' => [], 'remises' => [], 'jour' => aujourdhui()];

        // ---------- 1. les liens ----------
        bd()->exec("CREATE TABLE IF NOT EXISTS depots_liens (
            id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            depot_id   INT UNSIGNED NOT NULL,
            url        VARCHAR(2000) NOT NULL DEFAULT '' COMMENT 'adresse laissée par le déposant (http ou https seulement)',
            deposant   VARCHAR(190) NOT NULL DEFAULT '',
            credit     VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'crédit à mentionner, donné par le déposant',
            legende    VARCHAR(500) NOT NULL DEFAULT '',
            ip         VARCHAR(45)  NOT NULL DEFAULT '',
            statut     ENUM('recu', 'ecarte') NOT NULL DEFAULT 'recu',
            depose_le  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY depot_id (depot_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // ---------- 2. les zones des concerts à venir ----------
        if (bd_table_existe('depots')) {
            $zones = bd_lignes("SELECT d.* FROM depots d WHERE d.concert_id IN (
                    SELECT r.concert_id FROM representations r WHERE r.statut <> 'annulee' GROUP BY r.concert_id HAVING MIN(r.date) >= ?) ORDER BY d.id", [$trace['jour']]);
            foreach ($zones as $z) {
                $recus = (int) bd_valeur('SELECT COUNT(*) FROM depots_fichiers WHERE depot_id = ?', [$z['id']]);
                if ($recus === 0) {
                    bd_supprimer('depots', ['id' => $z['id']]);
                    @rmdir(STOCKAGE . '/depots/' . (int) $z['id']);         // vide : rien n'y a été déposé
                    $trace['supprimees'][] = $z;
                    continue;
                }
                $trace['remises'][] = array_intersect_key($z, array_flip(['id', 'jeton', 'expire_le', 'ferme', 'invite_le', 'invite_a', 'ouvert_le']));
                [, $derniere] = depot_dates((int) $z['concert_id']);
                bd_modifier('depots', ['ferme' => 0, 'expire_le' => depot_expiration($derniere), 'jeton' => bin2hex(random_bytes(20)),
                    'invite_le' => null, 'invite_a' => '', 'ouvert_le' => null], ['id' => $z['id']]);
            }
        }

        reglage_ecrire('migration_032', json_encode($trace, JSON_UNESCAPED_UNICODE));
        $GLOBALS['donnees_modifiees'] = true;
    },

    'descendre' => function () {
        $trace = json_decode((string) reglage('migration_032'), true) ?: [];
        foreach ((array) ($trace['supprimees'] ?? []) as $z) {
            if (is_array($z) && !bd_valeur('SELECT id FROM depots WHERE id = ?', [(int) $z['id']])) bd_inserer('depots', $z);
        }
        foreach ((array) ($trace['remises'] ?? []) as $z) {
            if (!is_array($z) || empty($z['id'])) continue;
            $id = (int) $z['id'];
            unset($z['id']);
            bd_modifier('depots', $z, ['id' => $id]);
        }
        bd_table_retirer('depots_liens');
        bd_requete("DELETE FROM reglages WHERE cle = 'migration_032'");
        $GLOBALS['donnees_modifiees'] = true;
    },
];
