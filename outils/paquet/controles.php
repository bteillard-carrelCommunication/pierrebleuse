<?php
/**
 * Contrôles de Pupitre avant la fabrication d'un paquet de déploiement (appelé par fabriquer-paquet.py).
 * LECTURE SEULE : la base de ce poste est lue, rien n'y est écrit ; aucun fichier du site n'est touché.
 *
 *     php outils/paquet/controles.php        écrit un JSON sur la sortie standard
 *
 * Rend : les écarts entre la base et les fichiers du site (ce que « Le site » affiche), l'état des migrations,
 * la version publiée, le nombre de tables et de comptes.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Ligne de commande seulement.'); }

require __DIR__ . '/../../pupitre/inclus/amorce.php';

$r = ['ecarts' => null, 'erreur' => '', 'medias_a_copier' => 0, 'migrations_en_attente' => [], 'migrations' => 0, 'derniere_migration' => '',
    'version_site' => '', 'tables' => 0, 'pilotes' => 0, 'comptes' => 0, 'presse' => [], 'alertes_contenu' => [], 'alertes_ouvertes' => [], 'version_pupitre' => VERSION_PUPITRE];
try {
    $e = publication_etat();
    $r['ecarts'] = [];
    foreach ($e['fichiers'] as $chemin => $f) if (in_array($f['etat'], ['modifie', 'nouveau'], true)) $r['ecarts'][] = $chemin;
    $r['medias_a_copier'] = count($e['medias']);
} catch (Throwable $x) {
    $r['erreur'] = $x->getMessage();
}
$passees = migrations_passees();
$r['migrations'] = count($passees);
$r['derniere_migration'] = (string) end($passees);
$r['migrations_en_attente'] = array_map(fn($m) => is_array($m) ? ($m['nom'] ?? json_encode($m)) : (string) $m, (array) migrations_en_attente());
$r['version_site'] = (string) (bd_valeur("SELECT version FROM publications WHERE nature = 'publication' AND annulee = 0 ORDER BY id DESC LIMIT 1") ?: '');
$r['tables'] = count(bd_tables());
$r['comptes'] = (int) bd_valeur('SELECT COUNT(*) FROM comptes');
// la presse : de quoi remplir l'accueil, et ce que Pupitre signale comme incomplet (alertes calculées par le dernier passage des travaux de nuit)
$pr = bd_ligne('SELECT COUNT(*) AS total, COALESCE(SUM(publie = 1), 0) AS publies, COALESCE(SUM(publie = 1 AND accueil = 1), 0) AS a_la_une FROM articles');
$r['presse'] = ['total' => (int) $pr['total'], 'publies' => (int) $pr['publies'], 'a_la_une' => (int) $pr['a_la_une']];
$r['alertes_contenu'] = array_map('strval', bd_colonne("SELECT message FROM alertes WHERE etat = 'ouverte' AND type = 'vide' ORDER BY id"));
$r['alertes_ouvertes'] = array_map('intval', bd_ligne("SELECT COALESCE(SUM(niveau = 'prioritaire'), 0) AS prioritaires, COUNT(*) AS total FROM alertes WHERE etat = 'ouverte'"));
$r['pilotes'] = (int) bd_valeur("SELECT COUNT(*) FROM comptes WHERE role = 'pilote' AND actif = 1");
echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
