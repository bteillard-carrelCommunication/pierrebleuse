<?php
/**
 * Importe une revue de presse préparée par une autre IA (format du modèle docs/pupitre/MODELE-IMPORT-REVUE-DE-PRESSE.md).
 *
 *     php pupitre/sql/importer-presse.php fichier.json            à blanc : dit ce qui serait créé, fusionné, rattaché ; n'écrit rien
 *     php pupitre/sql/importer-presse.php fichier.json --ecrire   importe (sauvegarde de la base d'abord)
 *     php pupitre/sql/importer-presse.php fichier.json --ecrire --sans-exemples   supprime d'abord les faux articles de maquette
 *
 * Les articles entrent non publiés ; ceux qui existent déjà (même adresse, ou même média et même titre) sont complétés, jamais écrasés.
 * Un article sans titre dans la langue de rédaction est refusé : le fichier doit donner « titre_en ».
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Ligne de commande seulement.'); }
require __DIR__ . '/../inclus/amorce.php';

$fichier = $argv[1] ?? '';
if (!is_readable($fichier)) exit("Fichier illisible : « $fichier ».\n");
$d = json_decode((string) file_get_contents($fichier), true);
if (!is_array($d)) exit('Ce fichier n\'est pas un JSON valide : ' . json_last_error_msg() . ".\n");
$ecrire = in_array('--ecrire', $argv, true);
if ($ecrire) {
    echo 'Sauvegarde de la base : ' . basename(base_sauvegarder('avant-import-presse')) . "\n";
    if (in_array('--sans-exemples', $argv, true)) echo 'Faux articles de maquette supprimés : ' . articles_exemples_supprimer() . "\n";
}
$r = presse_importer($d, ['ecrire' => $ecrire]);
foreach ($r['erreurs'] as $e) echo "ERREUR : $e\n";
foreach ($r['articles'] as $l) {
    printf("%-9s %-5s %-20s %-60s albums:%s concerts:%s citations:%d%s\n", $l['action'], $l['id'] ? '#' . $l['id'] : '', mb_substr($l['media'], 0, 20), mb_substr($l['titre'], 0, 60),
        implode(',', $l['albums']) ?: '-', implode(',', $l['concerts']) ?: '-', $l['citations'], $l['notes'] ? '  [' . implode(' ; ', $l['notes']) . ']' : '');
}
echo ($ecrire ? 'Importé' : 'À blanc (rien n\'est écrit)') . ' : ' . count($r['articles']) . " articles.\n";
if (!empty($r['logos_demandes'])) {
    // les nouveaux médias : leur logo est cherché en tâche de fond, puis proposé sur leur fiche de l'annuaire, à valider
    $parti = function_exists('taches_lancer_en_fond') && taches_lancer_en_fond();
    echo 'Logos : ' . $r['logos_demandes'] . ' recherche(s) déposée(s) pour les nouveaux médias' . ($parti ? ', lancée(s).' : ' ; elles passeront avec les prochaines tâches de fond.') . " À valider ensuite sur les fiches (tableau de bord, « à valider »).\n";
}
