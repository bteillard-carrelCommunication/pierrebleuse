<?php
/**
 * Écrit le script d'INSTALLATION d'un serveur, tiré de la base de ce poste (la référence) :
 *
 *     php pupitre/sql/installer-serveur.php [fichier.sql]     écrit le script (par défaut dans stockage/sauvegardes/)
 *     php pupitre/sql/installer-serveur.php --voir            dit ce qu'il écrirait, table par table, sans rien écrire
 *
 * C'est le pendant de sql/mise-a-jour.php pour un serveur qui n'a encore AUCUNE base de Pupitre. Il en
 * diffère sur ce qui touche aux personnes et aux secrets, parce que ce fichier voyage jusqu'à l'hébergeur :
 *
 *   comptes      les comptes arrivent SANS mot de passe et sans date de dernière connexion : chacun choisit le
 *                sien par le lien de connexion (écran « Connexion », « Recevoir un lien »). Aucun mot de passe,
 *                aucune empreinte de mot de passe ne quitte ce poste ;
 *   vidées       ce qui tient à un poste, à un jeton ou à des personnes (MAJ_VIDEES) : liens de connexion et
 *                tentatives, file des tâches, aperçus et leurs validations, zones de dépôt, courrier, inscrits à
 *                la lettre, journal et appels à l'IA. La structure arrive, pas le contenu ;
 *   remplacées   tout le reste, structure et contenu. La table des migrations en fait partie : le serveur sait
 *                ainsi où en est sa base, et « php pupitre/sql/migrer.php » n'a rien à refaire.
 *
 * Les réglages qui ne disent que « quand ce poste a fait ceci pour la dernière fois » ne voyagent pas.
 *
 * ATTENTION : le script supprime puis recrée chacune de ses tables (DROP TABLE IF EXISTS). À jouer sur une base
 * VIDE, une seule fois. Sur un serveur déjà en service, ce serait effacer ses données.
 *
 * Pour l'installer, sur le serveur : importer le fichier avec phpMyAdmin (MySQL 8), ou
 *     php pupitre/sql/restaurer.php <fichier.sql> --oui
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Ligne de commande seulement.'); }

require __DIR__ . '/../inclus/amorce.php';

const INSTALL_VIDEES = ['liens_connexion', 'tentatives_connexion', 'taches', 'apercus', 'apercus_validations', 'depots', 'depots_fichiers', 'courriers', 'lettre_inscrits', 'journal', 'appels_ia'];
const INSTALL_COMPTES = 'comptes';
const INSTALL_REGLAGES_DU_POSTE = ['nuit_le', 'travaux_le', 'veille_le', 'courrier_le', 'courrier_uid', 'metricool_releve_le'];

if (migrations_en_attente()) { fwrite(STDERR, "Des migrations attendent sur ce poste : passez-les d'abord (php pupitre/sql/migrer.php).\n"); exit(1); }

$pdo = bd();
$tables = bd_tables();
$voir = in_array('--voir', $argv, true);
$passees = migrations_passees();
$version_site = (string) (bd_valeur("SELECT version FROM publications WHERE nature = 'publication' AND annulee = 0 ORDER BY id DESC LIMIT 1") ?: '');

if ($voir) {
    foreach ($tables as $t) {
        $sort = $t === INSTALL_COMPTES ? 'comptes sans mot de passe' : (in_array($t, INSTALL_VIDEES, true) ? 'vidée' : 'remplacée');
        $n = (int) bd_valeur('SELECT COUNT(*) FROM ' . bd_nom($t));
        printf("  %-26s %-28s %s\n", $sort, $t, ($sort === 'vidée' ? '(' . pluriel($n, 'ligne laissée', 'lignes laissées') . ')' : pluriel($n, 'ligne', 'lignes')));
    }
    exit(0);
}

$sortie = '';
foreach (array_slice($argv, 1) as $a) if ($a !== '--voir' && $a !== '') $sortie = $a;
if ($sortie === '') $sortie = dossier(STOCKAGE . '/sauvegardes') . '/pupitre-installation-serveur-' . date('Ymd-His') . '.sql';
dossier(dirname($sortie));
$f = fopen($sortie, 'wb');
if (!$f) { fwrite(STDERR, "Écriture impossible : $sortie\n"); exit(1); }

$ligne = fn(string $s) => fwrite($f, $s . "\n");
$remplacees = array_values(array_diff($tables, INSTALL_VIDEES, [INSTALL_COMPTES]));
$videes = array_values(array_intersect($tables, INSTALL_VIDEES));
$ligne('-- Pupitre : installation d\'un serveur, écrite le ' . date('d/m/Y à H:i') . ' depuis la base de référence (Pupitre ' . VERSION_PUPITRE . ').');
$ligne('-- État : migrations passées jusqu\'à « ' . end($passees) . ' »' . ($version_site !== '' ? ' ; site publié en version ' . $version_site : '') . '.');
$ligne('--');
$ligne('-- CE QUE FAIT CE SCRIPT');
$ligne('--   Il crée ' . count($tables) . ' tables dans la base visée, dont ' . (count($remplacees) + 1) . ' avec leur contenu, et SUPPRIME d\'abord chacune de ces tables si elle existe.');
$ligne('--   À JOUER SUR UNE BASE VIDE, UNE SEULE FOIS : sur un serveur en service, il effacerait ses données.');
$ligne('--   Les comptes (' . INSTALL_COMPTES . ') arrivent sans mot de passe : chacun le choisit par le lien de connexion.');
$ligne('--   ' . count($videes) . ' tables arrivent vides (liens de connexion, tâches, aperçus, dépôts, courrier, inscrits à la lettre) :');
$ligne('--   ' . implode(', ', $videes) . '.');
$ligne('--');
$ligne('-- POUR L\'INSTALLER : importer ce fichier dans la base de Pupitre avec phpMyAdmin (MySQL 8 est requis),');
$ligne('--   ou : php pupitre/sql/restaurer.php <ce fichier> --oui     puis : php pupitre/sql/migrer.php --etat');
$ligne('SET NAMES utf8mb4;');
$ligne('SET FOREIGN_KEY_CHECKS = 0;');

$lignes = 0;
foreach ($tables as $table) {
    $t = bd_nom($table);
    $creation = preg_replace('/ AUTO_INCREMENT=\d+/', '', $pdo->query('SHOW CREATE TABLE ' . $t)->fetch(PDO::FETCH_NUM)[1]);
    $ligne('DROP TABLE IF EXISTS ' . $t . ';');
    $ligne($creation . ';');
    if (in_array($table, INSTALL_VIDEES, true)) continue;

    $colonnes = array_column($pdo->query('SHOW COLUMNS FROM ' . $t)->fetchAll(PDO::FETCH_ASSOC), 'Field');
    $requete = $pdo->query('SELECT * FROM ' . $t . ($table === 'reglages' ? ' WHERE cle NOT IN (' . implode(',', array_map([$pdo, 'quote'], INSTALL_REGLAGES_DU_POSTE)) . ')' : ''), PDO::FETCH_ASSOC);
    $lot = [];
    $ecrire = function () use (&$lot, $ligne, $t) {
        if ($lot) $ligne('INSERT INTO ' . $t . ' VALUES ' . implode(',', $lot) . ';');
        $lot = [];
    };
    while ($l = $requete->fetch()) {
        if ($table === INSTALL_COMPTES) { $l['mot_de_passe'] = null; $l['derniere_connexion'] = null; }
        $valeurs = [];
        foreach ($colonnes as $c) {
            $v = $l[$c] ?? null;
            $valeurs[] = $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v));
        }
        $lot[] = '(' . implode(',', $valeurs) . ')';
        $lignes++;
        if (count($lot) >= 200) $ecrire();
    }
    $ecrire();
}
// les tables de la version 1 (sql/schema.sql) que les migrations ont depuis supprimées : sur une base d'avant les
// migrations (un serveur installé avant le 27/11/2026), elles resteraient sinon en place, orphelines
$v1 = [];
if (is_readable(__DIR__ . '/schema.sql') && preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)`?/', (string) file_get_contents(__DIR__ . '/schema.sql'), $m)) $v1 = $m[1];
foreach (array_diff($v1, $tables) as $ancienne) $ligne('DROP TABLE IF EXISTS ' . bd_nom($ancienne) . ';');
$ligne('SET FOREIGN_KEY_CHECKS = 1;');
fclose($f);

echo 'Script écrit : ' . $sortie . ' (' . taille_lisible((int) filesize($sortie)) . ', ' . count($tables) . ' tables, ' . $lignes . " lignes).\n";
echo 'Comptes sans mot de passe : ' . pluriel((int) bd_valeur('SELECT COUNT(*) FROM ' . bd_nom(INSTALL_COMPTES)), 'compte', 'comptes') . ".\n";
echo 'Arrivent vides : ' . implode(', ', $videes) . ".\n";
