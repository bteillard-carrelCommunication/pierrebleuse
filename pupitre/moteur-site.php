<?php
/**
 * Sert à Pupitre les deux scripts de la nuée du site, lus dans le dossier du site (réglage « Dossier du site ») : js/parametres.js
 * et js/nuee.js. Pupitre les charge ainsi depuis sa propre adresse (sa politique de sécurité n'admet que ses scripts), et c'est
 * toujours le moteur en place dans le site qui dessine : rien n'est recopié dans Pupitre. Il faut être connecté.
 *
 *     moteur-site.php?f=nuee.js
 */

require __DIR__ . '/inclus/amorce.php';

exiger_connexion();
$f = (string) ($_GET['f'] ?? '');
if (!in_array($f, NUEE_SCRIPTS_SITE, true)) { http_response_code(404); exit; }
$racine = site_racine();
$chemin = $racine !== '' ? $racine . '/js/' . $f : '';
if ($chemin === '' || !is_file($chemin)) { http_response_code(404); header('Content-Type: application/javascript; charset=utf-8'); exit('// le moteur de la nuée est introuvable dans le dossier du site'); }
header_remove('Cache-Control');
header('Cache-Control: private, max-age=3600');
header('Content-Type: application/javascript; charset=utf-8');
header('Content-Length: ' . filesize($chemin));
readfile($chemin);
