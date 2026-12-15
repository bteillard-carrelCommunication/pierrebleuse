<?php
/**
 * Statistiques du site (13/12/2026) : ce que Google Analytics 4 a mesuré, lu par Pupitre (inclus/analytics.php).
 * Lecture seule. Droit « site.voir » (pilote, éditeur). Sans liaison, l'écran dit comment la faire.
 */

defined('PUPITRE') or exit;

$titre = 'Statistiques du site';
$jours = (int) (recu_entier('jours') ?? 28);
if (!isset(GA_PERIODES[$jours])) $jours = 28;

if (est_post() && recu('action') === 'relire' && ga_configure()) {
    $s = ga_statistiques($jours, true);
    message($s['erreur'] === '' ? 'ok' : 'erreur', $s['erreur'] === '' ? 'Statistiques relues dans Google Analytics.' : $s['erreur']);
    rediriger(url('statistiques', ['jours' => $jours]));
}

$manque = ga_manque();
$s = $manque === '' ? ga_statistiques($jours) : null;
$compte = ga_cle()['client_email'] ?? '';

// le graphique : des visites (elles s'additionnent, pas les visiteurs) par jour, par semaine au-delà de 28 jours, par mois sur un an
$barres = [];
if ($s && $s['erreur'] === '') {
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
?>
<div class="titre">
  <h1>Statistiques du site</h1>
  <span class="titre__suite">
    <?php if ($manque !== ''): ?><span class="puce puce--alerte">Google Analytics non relié</span>
    <?php elseif ($s['erreur'] !== ''): ?><span class="puce puce--erreur">lecture impossible</span>
    <?php else: ?><span class="puce puce--ok">Google Analytics relié</span> du <?= e(date_fr($s['du'])) ?> au <?= e(date_fr($s['au'])) ?><?php endif; ?>
  </span>
</div>
<p class="intro">La fréquentation du site, telle que Google Analytics l'a mesurée. Pupitre lit ces chiffres, il ne mesure rien lui-même et ne dépose aucun traceur : ce qui n'est pas mesuré par Google Analytics n'apparaît pas ici.</p>
<?php if (mesure_id() === ''): ?>
<p class="message message--alerte">Le site ne porte pas de balise de mesure : Google Analytics ne compte aucune visite tant qu'elle n'est pas posée. Elle se règle dans Administration › Réglages › Référencement (« Mesure d'audience »), puis se publie avec le site.</p>
<?php endif; ?>

<?php if ($manque !== ''): ?>
<div class="carte" id="relier">
  <h2>Relier Google Analytics</h2>
  <p class="message message--alerte"><?= e($manque) ?></p>
  <p>Pupitre lit Google Analytics 4 au nom d'un « compte de service » : une identité de robot, à qui l'on donne le seul droit de lire. Aucun mot de passe de personne n'est confié à Pupitre.</p>
  <ol class="aide-etapes">
    <li>Dans Google Cloud (console.cloud.google.com), créez un projet, ou prenez-en un existant, et activez-y l'API « Google Analytics Data API ».</li>
    <li>Toujours dans Google Cloud, « IAM et administration » › « Comptes de service » : créez un compte de service, puis, dans son onglet « Clés », « Ajouter une clé » au format JSON. Un fichier se télécharge.</li>
    <li>Dans Google Analytics, « Administration » › « Gestion des accès à la propriété » : ajoutez l'adresse du compte de service (elle finit par <code>.iam.gserviceaccount.com</code>) avec le rôle « Lecteur ».</li>
    <li>Déposez le fichier de clé sur le serveur, de préférence hors du dossier servi par le web ; à défaut dans <code>pupitre/stockage/secrets/</code>, fermé au web par son fichier <code>.htaccess</code> (sous nginx, vérifiez que ce dossier ne se lit pas depuis un navigateur).</li>
    <li>Dans <code>pupitre/.env</code>, renseignez <code>GA_PROPRIETE</code> (le numéro de la propriété : « Administration » › « Détails de la propriété », pas l'identifiant « G-… ») et <code>GA_CLE</code> (le chemin du fichier : absolu, ou depuis <code>pupitre/</code>, par exemple <code>stockage/secrets/ga.json</code>).</li>
  </ol>
  <p class="aide">La clé ne se saisit pas dans Pupitre et n'y est jamais affichée. Ces étapes relient la lecture des chiffres ; la mesure elle-même suppose que le site porte la balise de Google Analytics : Administration › Réglages › Référencement, « Mesure d'audience ».</p>
</div>
<?php elseif ($s['erreur'] !== ''): ?>
<div class="carte">
  <h2>La lecture a échoué</h2>
  <p class="message message--erreur" role="alert"><?= e($s['erreur']) ?></p>
  <p class="aide">Propriété <?= e(env('GA_PROPRIETE')) ?><?= $compte !== '' ? ' · compte de service ' . e($compte) : '' ?>. Rien n'est gardé de cette lecture : rouvrez l'écran pour réessayer.</p>
</div>
<?php else: ?>

<div class="carte stats-barre">
  <nav class="onglets" aria-label="Période">
    <?php foreach (GA_PERIODES as $n => $libelle): ?><a href="<?= e(url('statistiques', ['jours' => $n])) ?>"<?= $n === $jours ? ' aria-current="page"' : '' ?>><?= e($libelle) ?></a><?php endforeach; ?>
  </nav>
  <form method="post" class="en-ligne"><?= champ_csrf() ?><input type="hidden" name="action" value="relire"><input type="hidden" name="jours" value="<?= (int) $jours ?>">
    <span class="aide">Lu le <?= e(horodatage_fr($s['lu_le'])) ?>. La période s'arrête hier ; elle est comparée aux <?= e(GA_PERIODES[$jours]) ?> d'avant.</span>
    <button type="submit" class="bouton bouton--petit">Relire maintenant</button></form>
</div>

<div class="stats">
  <?php foreach (GA_MESURES as $nom => [$libelle]): $ecart = ga_ecart($s['totaux'][$nom], $s['avant'][$nom]); ?>
  <div class="stat" data-mesure="<?= e($nom) ?>">
    <span class="stat__libelle"><?= e($libelle) ?></span>
    <strong class="stat__valeur"><?= e(ga_valeur($nom, $s['totaux'][$nom])) ?></strong>
    <span class="stat__ecart"><?= $ecart !== '' ? e($ecart) . ' <span class="discret">(' . e(ga_valeur($nom, $s['avant'][$nom])) . ' avant)</span>' : '<span class="discret">pas de période précédente à comparer</span>' ?></span>
  </div>
  <?php endforeach; ?>
</div>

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
  <?php if (array_sum($barres) === 0): ?><p class="aide">Aucune visite mesurée sur la période. Si le site vient d'être relié, les premiers chiffres arrivent sous un à deux jours.</p><?php else: ?>
  <svg class="graphe" viewBox="0 0 <?= $L ?> <?= $H ?>" role="img" aria-label="Visites par <?= e($pas) ?>, du <?= e(date_fr($s['du'])) ?> au <?= e(date_fr($s['au'])) ?> : <?= e(ga_valeur('sessions', $s['totaux']['sessions'])) ?> au total. Les chiffres sont dans le tableau qui suit.">
    <?php foreach ([0, 0.5, 1] as $f): $y = $H - $b - $f * ($H - $b - $t); ?>
      <line class="graphe__grille<?= $f === 0 ? ' graphe__grille--base' : '' ?>" x1="<?= $g ?>" x2="<?= $L ?>" y1="<?= round($y, 1) ?>" y2="<?= round($y, 1) ?>"/>
      <text class="graphe__texte" x="<?= $g - 8 ?>" y="<?= round($y + 4, 1) ?>" text-anchor="end"><?= e(ga_valeur('sessions', $f * $haut)) ?></text>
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
      <?php foreach ($barres as $cle => $v): ?><tr><th scope="row"><?= e(ucfirst($libelle_barre($cle, true))) ?></th><td class="nombre"><?= e(ga_valeur('sessions', $v)) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  </details>
  <?php endif; ?>
</div>

<div class="carte" id="pages">
  <h2>Pages les plus vues</h2>
  <?php if (!$s['pages']): ?><p class="aide">Aucune page vue sur la période.</p><?php else: ?>
  <div class="defile"><table class="tableau">
    <thead><tr><th>Page</th><th class="nombre">Pages vues</th><th class="nombre">Visiteurs</th></tr></thead>
    <tbody><?php foreach ($s['pages'] as [$chemin, $titre_page, $vues, $visiteurs]): ?>
      <tr><th scope="row"><?= e($titre_page !== '' && $titre_page !== '(not set)' ? $titre_page : $chemin) ?><br><span class="discret"><?= e($chemin) ?></span></th><td class="nombre"><?= e(ga_valeur('screenPageViews', $vues)) ?></td><td class="nombre"><?= e(ga_valeur('activeUsers', $visiteurs)) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="stats-deux">
  <?php foreach ([['pays', 'D\'où viennent les visiteurs', 'visiteur', 'visiteurs', $s['pays']], ['canaux', 'Comment ils arrivent', 'visite', 'visites', $s['canaux']]] as [$id, $h2, $un, $des, $lignes]): $maxl = max(1, max(array_column($lignes, 1) ?: [0])); ?>
  <div class="carte" id="<?= $id ?>">
    <h2><?= e($h2) ?></h2>
    <?php if (!$lignes): ?><p class="aide">Rien de mesuré sur la période.</p><?php endif; ?>
    <?php foreach ($lignes as [$nom, $v]): $nom = $id === 'canaux' ? (GA_CANAUX[$nom] ?? $nom) : $nom; ?>
      <div class="jauge" style="margin-bottom:.7rem"><div class="jauge__tete"><span><?= e($nom) ?></span><span><?= e(pluriel($v, $un, $des)) ?></span></div><div class="jauge__piste"><span style="width:<?= round($v / $maxl * 100, 1) ?>%"></span></div></div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
