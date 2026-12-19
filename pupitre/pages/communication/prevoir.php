<?php
/**
 * Prévoir une publication d'un geste, à partir d'un modèle (inclus/modeles.php, communications_prevoir) :
 *   concert=12                  « Prévoir une action » depuis un concert : le modèle qui convient à sa date (annonce, ou retour s'il est passé) ;
 *   concert=12&modele=retour    un modèle précis ;
 *   modele=mois&mois=2026-12    « Les concerts du mois » ;
 *   …&date=2027-03-31           à cette date plutôt qu'à celle du modèle (1.13 : « In pictures » depuis l'agenda de la communication).
 * L'annonce « Next concert » ne se prépare qu'une fois par concert (1.14) : une seconde demande ouvre celle qui existe.
 * Une publication par réseau, reliées, avec le modèle, la date et les concerts ; le texte de chacune est demandé à l'IA (tâche de fond) : on
 * arrive sur la première, où il apparaît dès qu'il est prêt. Réservé à un envoi (POST) : rien ne se crée par un simple lien.
 */

defined('PUPITRE') or exit;

$concert = recu_entier('concert');
$retour = $concert ? url('concert', ['id' => $concert]) . '#communication' : url('social');
if (!est_post()) rediriger($concert ? url('communication', ['id' => 'nouvelle', 'concert' => $concert]) : url('communication', ['id' => 'nouvelle']));

[$ids, $taches, $erreur, $deja] = communications_prevoir(['concert' => $concert, 'modele' => recu('modele'), 'mois' => recu('mois'), 'date' => recu('date')]) + [3 => false];
if ($erreur !== '') { message('erreur', $erreur); rediriger($retour); }
if ($deja) {
    // 1.14 : l'annonce « Next concert » de ce concert existe déjà ; en créer une seconde la ferait partir deux fois
    message('alerte', 'L\'annonce « Next concert » de ce concert est déjà prévue : la voici. Il n\'y en a qu\'une par concert, sur chaque réseau.');
    rediriger(url('communication', ['id' => $ids[0]]));
}
$reseaux = implode(', ', array_map(fn($i) => CANAUX[bd_valeur('SELECT canal FROM communications WHERE id = ?', [$i])][0] ?? '?', $ids));
if ($taches) {
    if (!taches_lancer_en_fond()) message('alerte', 'La rédaction attend le prochain passage des tâches de fond (cron).');
    message('ok', 'Publication prévue sur ' . $reseaux . ' : l\'IA rédige le texte de chaque réseau. Il apparaît ici dès qu\'il est prêt ; relisez-le, corrigez-le, puis programmez la publication.');
} else {
    message('ok', 'Publication prévue sur ' . $reseaux . '. ' . (ia_configuree() ? '' : 'L\'IA n\'est pas configurée : c\'est le texte du modèle, à compléter.'));
}
rediriger(url('communication', ['id' => $ids[0]] + ($taches ? ['tache' => reset($taches)] : [])) . ($taches ? '#texte' : ''));
