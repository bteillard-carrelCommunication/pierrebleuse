<?php
/**
 * Ordre des éléments d'un bloc visuel, au fil des gestes : l'écran « Blocs visuels » envoie l'ordre de la liste
 * à chaque déplacement (glisser-déposer, flèches). L'ordre décide de ce que le site montre : le premier élément
 * publié donne la nature du bloc, et une galerie de vidéos suit l'ordre de la liste.
 *
 *     POST, JSON : { "cle": "visuel-3", "ordre": [41, 38, 44] }
 */

require __DIR__ . '/../inclus/amorce.php';

if (!est_post()) repondre_json(['erreur' => 'Méthode refusée.'], 405);
verifier_csrf();
if (!peut('contenus')) repondre_json(['erreur' => 'Accès refusé.'], 403);

$d = json_decode((string) file_get_contents('php://input'), true);
$bloc = is_array($d) ? (string) ($d['cle'] ?? '') : '';
if (!is_array($d) || !is_array($d['ordre'] ?? null) || !isset(BLOCS_A_MEDIAS[$bloc])) repondre_json(['erreur' => 'Demande illisible.'], 400);

$n = elements_ordonner($bloc, $d['ordre']);
// ce que chaque élément devient avec ce nouvel ordre : l'écran met ses puces à jour sans se recharger (une saisie en cours n'est pas perdue)
$affiches = array_map('intval', array_column(elements_affiches($bloc), 'id'));
$etats = [];
foreach (elements_lire($bloc) as $e) $etats[(int) $e['id']] = element_etat($e, $affiches);
repondre_json(['ok' => true, 'modifies' => $n, 'resume' => 'montre ' . bloc_visuel_resume($bloc), 'etats' => $etats,
    'message' => $n ? 'Ordre enregistré : le bloc montre ' . bloc_visuel_resume($bloc) . '. Le site suivra à la prochaine publication.' : 'Rien n\'a changé.']);
