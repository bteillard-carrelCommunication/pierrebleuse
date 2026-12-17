<?php
/**
 * Statistiques du site (13/12/2026 ; lues dans Metricool depuis la 1.12, 17/12/2026) : la fréquentation du site public,
 * mesurée par le traceur de Metricool et lue par Pupitre (inclus/frequentation.php). Lecture seule. Droit « site.voir »
 * (pilote, éditeur). Sans liaison, l'écran dit ce qui manque.
 */

defined('PUPITRE') or exit;

$titre = 'Statistiques du site';
$jours = (int) (recu_entier('jours') ?? 28);
if (!isset(FREQUENTATION_PERIODES[$jours])) $jours = 28;

if (est_post() && recu('action') === 'relire' && frequentation_manque() === '') {
    $s = frequentation_lire($jours, true);
    message($s['erreur'] === '' ? 'ok' : 'erreur', $s['erreur'] === '' ? 'Statistiques relues dans Metricool.' : $s['erreur']);
    rediriger(url('statistiques', ['jours' => $jours]));
}

$manque = frequentation_manque();
$s = $manque === '' ? frequentation_lire($jours) : null;
// une lecture qui échoue : on montre ce qui était gardé, s'il y en a, avec l'erreur
$echec = $s && $s['erreur'] !== '' ? $s['erreur'] : '';
if ($echec !== '' && !empty($s['garde'])) $s = $s['garde'];
$lisible = $s && ($s['erreur'] ?? '') === '';
$marque = metricool_marque('reel');

// le graphique : des visites par jour, par semaine au-delà de 28 jours, par mois sur un an
$barres = [];
if ($lisible) {
    foreach ($s['jours'] as [$date, , $visites]) {
        if ($jours <= 28) $cle = $date;
        elseif ($jours <= 90) $cle = date('Y-m-d', strtotime($s['du'] . ' +' . (intdiv((int) ((strtotime($date) - strtotime($s['du'])) / 86400), 7) * 7) . ' days'));
        else $cle = substr($date, 0, 7);
        $barres[$cle] = ($barres[$cle] ?? 0) + $visites;
    }
}
$pas = $jours <= 28 ? 'jour' : ($jours <= 90 ? 'semaine' : 'mois');
$libelle_barre = function (string $cle, bool $long = false) use ($pas, $s): string {
    if ($pas === 'mois') return $long ? mois_fr($cle) : ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'][(int) substr($cle, 5, 2) - 1];
    if ($pas === 'semaine') {
        $fin = min(date('Y-m-d', strtotime($cle . ' +6 days')), $s['au']);
        return $long ? 'du ' . date_fr($cle, false, false) . ' au ' . date_fr($fin, false, false) : date('d/m', strtotime($cle));
    }
    return $long ? date_fr($cle, true, false) : date('d/m', strtotime($cle));
};
$rien = $lisible && array_sum($s['totaux']) === 0 && !$s['pages'];
?>
<div class="titre">
  <h1>Statistiques du site</h1>
  <span class="titre__suite">
    <?php if ($manque !== ''): ?><span class="puce puce--alerte">Metricool non relié</span>
    <?php elseif (!$lisible): ?><span class="puce puce--erreur">lecture impossible</span>
    <?php else: ?><span class="puce puce--ok">Metricool</span> du <?= e(date_fr($s['du'])) ?> au <?= e(date_fr($s['au'])) ?><?php endif; ?>
  </span>
</div>
<p class="intro">La fréquentation du site public, telle que Metricool l'a mesurée. Son traceur ne dépose aucun cookie : il compte toutes les visites, sans rien demander aux visiteurs. Les visiteurs s'additionnent jour par jour, comme dans Metricool (une personne revenue deux jours compte deux fois).<?= mesure_id() !== '' ? ' Google Analytics, posé aussi sur le site pour les seuls visiteurs qui l\'acceptent, se consulte dans Google Analytics.' : '' ?></p>
<?php if (mesure_metricool() === ''): ?>
<p class="message message--alerte">Le site ne porte pas le code de suivi de Metricool : aucune visite n'est comptée tant qu'il n'est pas posé. Il se colle dans Administration › Réglages › Référencement (« Mesure d'audience sans cookie »), puis se publie avec le site.</p>
<?php endif; ?>

<?php if ($manque !== ''): ?>
<div class="carte" id="relier">
  <h2>Relier Metricool</h2>
  <p class="message message--alerte"><?= e($manque) ?></p>
  <p class="aide">Pupitre lit la fréquentation du site avec la liaison qui sert déjà aux réseaux sociaux. Dans Metricool, le site se relie à la marque de l'artiste (Connexions › Site web), et son code de suivi se colle dans Pupitre (Administration › Réglages › Référencement).</p>
</div>
<?php elseif (!$lisible): ?>
<div class="carte">
  <h2>La lecture a échoué</h2>
  <p class="message message--erreur" role="alert"><?= e($echec) ?></p>
  <p class="aide">Marque « <?= e($marque['nom'] !== '' ? $marque['nom'] : $marque['id']) ?> ». Rien n'est gardé de cette lecture : rouvrez l'écran pour réessayer.</p>
</div>
<?php else: ?>

<?php if ($echec !== ''): ?><p class="message message--alerte" role="status">Metricool n'a pas pu être relu (<?= e($echec) ?>) : voici la dernière lecture gardée.</p><?php endif; ?>
<?php if (!empty($s['inactivite']['alerte'])): $ia = $s['inactivite']; ?>
<p class="message message--alerte">Metricool ne reçoit plus de visite du site<?= $ia['jours_sans'] !== null ? ' depuis ' . e(pluriel($ia['jours_sans'], 'jour', 'jours')) : '' ?><?= $ia['avant_detachement'] !== null ? ' : il détachera le site de la marque dans ' . e(pluriel($ia['avant_detachement'], 'jour', 'jours')) : '' ?>. Vérifiez que le code de suivi est bien sur le site (Réglages › Référencement, puis publier).</p>
<?php endif; ?>

<div class="carte stats-barre">
  <nav class="onglets" aria-label="Période">
    <?php foreach (FREQUENTATION_PERIODES as $n => $libelle): ?><a href="<?= e(url('statistiques', ['jours' => $n])) ?>"<?= $n === $jours ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a><?php endforeach; ?>
  </nav>
  <form method="post" class="en-ligne"><?= champ_csrf() ?><input type="hidden" name="action" value="relire"><input type="hidden" name="jours" value="<?= (int) $jours ?>">
    <span class="aide">Lu le <?= e(horodatage_fr($s['lu_le'])) ?>. La période s'arrête hier ; elle est comparée aux <?= e(FREQUENTATION_PERIODES[$jours]) ?> d'avant.</span>
    <button type="submit" class="bouton bouton--petit">Relire maintenant</button></form>
</div>

<div class="stats">
  <?php foreach (FREQUENTATION_MESURES as $nom => [$libelle]): $ecart = frequentation_ecart($s['totaux'][$nom], $s['avant'][$nom]); ?>
  <div class="stat" data-mesure="<?= e($nom) ?>">
    <span class="stat__libelle"><?= e($libelle) ?></span>
    <strong class="stat__valeur"><?= e(frequentation_nombre($s['totaux'][$nom])) ?></strong>
    <span class="stat__ecart"><?= $ecart !== '' ? e($ecart) . ' <span class="discret">(' . e(frequentation_nombre($s['avant'][$nom])) . ' avant)</span>' : '<span class="discret">pas de période précédente à comparer</span>' ?></span>
  </div>
  <?php endforeach; ?>
  <?php if (is_array($s['aujourdhui'])): $a = $s['aujourdhui']; ?>
  <div class="stat" data-mesure="aujourdhui">
    <span class="stat__libelle">Aujourd'hui</span>
    <strong class="stat__valeur"><?= e(frequentation_nombre($a['visites'])) ?></strong>
    <span class="stat__ecart"><span class="discret"><?= e(pluriel($a['visites'], 'visite', 'visites')) ?>, <?= e(pluriel($a['pages'], 'page vue', 'pages vues')) ?> à <?= e(date('H:i', strtotime($s['lu_le']))) ?><?= $a['en_ligne'] > 0 ? ' · ' . e(pluriel($a['en_ligne'], 'visiteur', 'visiteurs')) . ' en ce moment' : '' ?></span></span>
  </div>
  <?php endif; ?>
</div>

<?php if ($rien): ?>
<div class="carte">
  <p class="aide">Aucune visite mesurée sur la période. Si le site vient d'être relié à Metricool, les premiers chiffres arrivent dans la journée ; sinon, vérifiez que le code de suivi est réglé (Administration › Réglages › Référencement) et que le site a été publié depuis.</p>
</div>
<?php else: ?>
<div class="carte" id="visites">
  <h2>Visites par <?= e($pas) ?></h2>
  <?php
  $max = max(1, max($barres ?: [0]));
  // une graduation ronde au-dessus du maximum : 1, 2 ou 5 fois une puissance de dix
  $p = 10 ** floor(log10($max));
  $haut = (int) (ceil($max / $p) <= 2 ? ceil($max / ($p / 2)) * ($p / 2) : ceil($max / $p) * $p);
  $haut = max(4, $haut);
  $L = 1000; $H = 240; $g = 44; $b = 26; $t = 10;                 // largeur, hauteur, marge gauche (graduations), bas (dates), haut
  $n = count($barres);
  $col = ($L - $g) / max(1, $n);
  $larg = max(2, min(34, $col - 2));
  $pas_x = max(1, (int) ceil($n / 12));
  ?>
  <?php if (array_sum($barres) === 0): ?><p class="aide">Aucune visite comptée jour par jour sur la période.</p><?php else: ?>
  <svg class="graphe" viewBox="0 0 <?= $L ?> <?= $H ?>" role="img" aria-label="Visites par <?= e($pas) ?>, du <?= e(date_fr($s['du'])) ?> au <?= e(date_fr($s['au'])) ?> : <?= e(frequentation_nombre($s['totaux']['visites'])) ?> au total. Les chiffres sont dans le tableau qui suit.">
    <?php foreach ([0, 0.5, 1] as $f): $y = $H - $b - $f * ($H - $b - $t); ?>
      <line class="graphe__grille<?= $f === 0 ? ' graphe__grille--base' : '' ?>" x1="<?= $g ?>" x2="<?= $L ?>" y1="<?= round($y, 1) ?>" y2="<?= round($y, 1) ?>"/>
      <text class="graphe__texte" x="<?= $g - 8 ?>" y="<?= round($y + 4, 1) ?>" text-anchor="end"><?= e(frequentation_nombre($f * $haut)) ?></text>
    <?php endforeach; ?>
    <?php $i = 0; foreach ($barres as $cle => $v): $x = $g + $i * $col + ($col - $larg) / 2; $h = $v / $haut * ($H - $b - $t); $y = $H - $b - $h; $r = min(4, $larg / 2, $h); ?>
      <g class="graphe__col">
        <title><?= e(ucfirst($libelle_barre($cle, true))) ?> : <?= e(pluriel($v, 'visite', 'visites')) ?></title>
        <rect class="graphe__cible" x="<?= round($g + $i * $col, 1) ?>" y="<?= $t ?>" width="<?= round($col, 1) ?>" height="<?= $H - $b - $t ?>"/>
        <?php if ($v > 0): ?><path class="graphe__barre" d="M<?= round($x, 1) ?> <?= $H - $b ?>V<?= round($y + $r, 1) ?>q0 -<?= round($r, 1) ?> <?= round($r, 1) ?> -<?= round($r, 1) ?>h<?= round($larg - 2 * $r, 1) ?>q<?= round($r, 1) ?> 0 <?= round($r, 1) ?> <?= round($r, 1) ?>V<?= $H - $b ?>z"/><?php endif; ?>
        <?php if ($i % $pas_x === 0): ?><text class="graphe__texte" x="<?= round($g + $i * $col + $col / 2, 1) ?>" y="<?= $H - 8 ?>" text-anchor="middle"><?= e($libelle_barre($cle)) ?></text><?php endif; ?>
      </g>
    <?php $i++; endforeach; ?>
  </svg>
  <details class="graphe__tableau"><summary>Voir les chiffres</summary>
    <div class="defile"><table class="tableau"><thead><tr><th><?= e(ucfirst($pas)) ?></th><th class="nombre">Visites</th></tr></thead><tbody>
      <?php foreach ($barres as $cle => $v): ?><tr><th scope="row"><?= e(ucfirst($libelle_barre($cle, true))) ?></th><td class="nombre"><?= e(frequentation_nombre($v)) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </details>
  <?php endif; ?>
</div>

<div class="carte" id="pages">
  <h2>Pages les plus vues</h2>
  <?php if (!$s['pages']): ?><p class="aide">Aucune page vue sur la période.</p><?php else: ?>
  <div class="defile"><table class="tableau">
    <thead><tr><th>Page</th><th class="nombre">Pages vues</th></tr></thead>
    <tbody><?php foreach ($s['pages'] as [$chemin, $vues]): ?>
      <tr><th scope="row"><?= e($chemin) ?></th><td class="nombre"><?= e(frequentation_nombre($vues)) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="stats-deux">
  <?php foreach ([['pays', 'D\'où viennent les visiteurs', 'visiteur', 'visiteurs', $s['pays']], ['sources', 'Comment ils arrivent', 'visite', 'visites', $s['sources']]] as [$id, $h2, $un, $des, $lignes]): $maxl = max(1, max(array_column($lignes, 1) ?: [0])); ?>
  <div class="carte" id="<?= $id ?>">
    <h2><?= e($h2) ?></h2>
    <?php if (!$lignes): ?><p class="aide">Rien de mesuré sur la période.</p><?php endif; ?>
    <?php foreach ($lignes as [$nom, $v]): ?>
      <div class="jauge" style="margin-bottom:.7rem"><div class="jauge__tete"><span><?= e($nom) ?></span><span><?= e(pluriel($v, $un, $des)) ?></span></div><div class="jauge__piste"><span style="width:<?= round($v / $maxl * 100, 1) ?>%"></span></div></div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php endif; ?>
