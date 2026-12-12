<?php
/**
 * Relève le cadre (la boîte du dessin) de chaque logo de assets/presse/logos_media/ et l'écrit dans cadres.json, à côté.
 *
 *     php pupitre/outils/logos-cadres.php            écrit le relevé
 *     php pupitre/outils/logos-cadres.php --voir     le montre sans rien écrire
 *
 * À relancer quand un logo est ajouté, remplacé ou retiré du dossier, puis à déposer avec lui. Ce relevé sert aux serveurs
 * dont PHP n'a pas l'extension GD : le site y cadre quand même les logos fournis (inclus/logos.php, logo_cadre_releve()).
 * Il lui faut GD ici ; aucune base n'est lue.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require __DIR__ . '/../inclus/config.php';
require RACINE . '/inclus/fonctions.php';
require RACINE . '/inclus/logos.php';

if (!logo_gd()) { fwrite(STDERR, "L'extension GD de PHP est absente : le relevé ne peut pas être fait ici.\n"); exit(1); }
$dossier = dirname(RACINE) . '/' . LOGOS_DOSSIER;
if (!is_dir($dossier)) { fwrite(STDERR, "Dossier absent : $dossier\n"); exit(1); }
$releve = [];
foreach (glob($dossier . '/*.{png,PNG,webp}', GLOB_BRACE) ?: [] as $f) {
    $c = logo_cadre_fichier($f);
    if ($c) $releve[basename($f)] = $c;
    else fwrite(STDERR, basename($f) . " : cadre incalculable (image illisible ou vide)\n");
}
ksort($releve);
$lignes = [];
foreach ($releve as $nom => $c) $lignes[] = '  ' . json_encode($nom, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ': [' . implode(', ', $c) . ']';
$json = "{\n" . implode(",\n", $lignes) . "\n}\n";
if (in_array('--voir', $argv, true)) { echo $json; exit; }
file_put_contents($dossier . '/cadres.json', $json);
echo count($releve), " cadre(s) relevé(s) dans ", LOGOS_DOSSIER, "/cadres.json\n";
