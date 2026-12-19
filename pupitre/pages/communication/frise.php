<?php
/**
 * Agenda de la communication (1.13, 18/12/2026) : la saison en frise (niveau 1), et le parcours du concert choisi (niveau 2).
 * Le calcul et le rendu sont dans inclus/frise.php ; le défilement de la frise, dans ressources/js/frise.js.
 *
 * Adresse : page=frise[&saison=2026][&voir=tous|traiter|une][&concert=12]#parcours. En développement seulement, &jour=AAAA-MM-JJ
 * fait comme si l'on était ce jour-là (les essais).
 * Lisible par qui voit l'agenda (pilote, éditeur, agent). Les gestes de communication (déplacer une date, préparer une publication,
 * ouvrir une action) demandent le droit « communication » ; ceux de la zone de dépôt, le droit « depots ».
 * Le seul envoi traité ici : action=deplacer (la date d'une publication pas encore partie, frise_deplacer()).
 */

defined('PUPITRE') or exit;

$titre = 'Agenda de la communication';

if (est_post()) {
    $concert = recu_entier('concert');
    $vers = recu('retour') === 'concert' && $concert ? url('concert', ['id' => $concert]) . '#parcours' : url('frise', $concert ? ['concert' => $concert] : []) . '#parcours';
    if (recu('action') === 'deplacer') {
        if (!peut('communication')) { message('erreur', 'Déplacer une publication demande le droit « communication ».'); rediriger($vers); }
        $r = frise_deplacer((int) recu_entier('lot'), recu('date'));
        if (is_string($r)) message('erreur', $r);
        else {
            [$n, $laissees] = $r;
            message($n ? 'ok' : 'alerte', ($n ? 'Publication déplacée au ' . date_fr(recu('date')) . ' (' . pluriel($n, 'réseau', 'réseaux') . ').' : 'Rien n\'a été déplacé.')
                . ($laissees ? ' ' . pluriel($laissees, 'action déjà envoyée', 'actions déjà envoyées') . ' à Metricool : leur date se change depuis la publication.' : ''));
        }
    }
    rediriger($vers);
}

$jour = en_dev() && date_valide(recu('jour')) ? recu('jour') : aujourdhui();
$choisi = recu_entier('concert');
$saison = recu_entier('saison');
if ($saison === null && $choisi && ($premiere = bd_valeur("SELECT MIN(date) FROM representations WHERE concert_id = ? AND statut <> 'annulee'", [$choisi]))) $saison = saison_de($premiere);
$saison ??= saison_de($jour);
$voir = isset(FRISE_VOIR[recu('voir')]) ? recu('voir') : 'tous';

$tous = frise_concerts($saison, $jour);
$comptes = ['tous' => count($tous), 'traiter' => count(array_filter($tous, 'frise_a_traiter')), 'une' => count(array_filter($tous, fn($p) => $p['une']))];
$liste = array_values(match ($voir) { 'traiter' => array_filter($tous, 'frise_a_traiter'), 'une' => array_filter($tous, fn($p) => $p['une']), default => $tous });
[$debut, $fin] = saison_bornes($saison);
$lettres = frise_lettres($debut, $fin, $jour);

// le concert dont on montre le parcours : celui de l'adresse, sinon le prochain (ou celui du jour), sinon le dernier de la saison
$parcours = null;
foreach ($tous as $p) if ($p['id'] === $choisi) $parcours = $p;
if (!$parcours && $choisi) $parcours = frise_parcours($choisi, $jour);
if (!$parcours && $tous) {
    $suivants = array_values(array_filter($liste ?: $tous, fn($p) => $p['derniere'] >= $jour));
    $parcours = $suivants[0] ?? end($tous);
}
$choisi = $parcours['id'] ?? null;
$garder = array_filter(['saison' => $saison !== saison_de($jour) ? $saison : null, 'voir' => $voir !== 'tous' ? $voir : null, 'jour' => $jour !== aujourdhui() ? $jour : null]);
$lien = fn(int $id) => url('frise', $garder + ['concert' => $id]) . '#parcours';
$voisins = array_column($liste && in_array($choisi, array_column($liste, 'id'), true) ? $liste : $tous, 'id');
$rang = $choisi !== null ? array_search($choisi, $voisins, true) : false;

$a_venir = count(array_filter($tous, fn($p) => $p['moment'] !== 'passe'));
$scripts = [chemin_pupitre() . '/ressources/js/frise.js?v=' . VERSION_PUPITRE . '-' . (int) @filemtime(RACINE . '/ressources/js/frise.js')];
?>
<div class="titre">
  <h1>Agenda de la communication</h1>
  <p class="titre__suite">Saison <?= e(saison_nom($saison)) ?> · <?= e(pluriel(count($tous), 'concert', 'concerts')) ?><?= $a_venir && $a_venir < count($tous) ? ', dont ' . $a_venir . ' à venir' : '' ?><?= $comptes['traiter'] ? ' · ' . e(pluriel($comptes['traiter'], 'demande une action', 'demandent une action')) : '' ?></p>
  <div class="titre__actions">
    <a class="bouton bouton--petit" href="<?= e(url('frise', ['saison' => $saison - 1] + array_diff_key($garder, ['saison' => 1]))) ?>"><?= icone('chevron-gauche') ?>Saison <?= e(saison_nom($saison - 1)) ?></a>
    <a class="bouton bouton--petit" href="<?= e(url('frise', ['saison' => $saison + 1] + array_diff_key($garder, ['saison' => 1]))) ?>">Saison <?= e(saison_nom($saison + 1)) ?><?= icone('chevron-droite') ?></a>
  </div>
</div>
<p class="intro">Chaque concert de la saison, et où en est sa communication : sa mise en ligne, son annonce sur les réseaux, sa zone de dépôt des images, son « In pictures ». Les lettres, indépendantes des concerts, ont leurs deux lignes au-dessus. Choisissez un concert pour suivre son parcours, étape par étape.</p>

<section class="carte frise-carte" aria-labelledby="frise-titre">
  <div class="frise-tete">
    <h2 id="frise-titre" class="frise-tete__titre">Saison <?= e(saison_nom($saison)) ?></h2>
    <nav class="onglets frise-tete__filtres" aria-label="Montrer">
      <?php foreach (FRISE_VOIR as $cle => $nom): ?>
        <a href="<?= e(url('frise', ['voir' => $cle !== 'tous' ? $cle : null] + array_diff_key($garder, ['voir' => 1]) + ($choisi ? ['concert' => $choisi] : []))) ?>"<?= $voir === $cle ? ' aria-current="page"' : '' ?>><?= e($nom) ?> <span class="carte__compte<?= $cle === 'traiter' && $comptes[$cle] ? ' frise-tete__compte--alerte' : '' ?>"><?= $comptes[$cle] ?></span></a>
      <?php endforeach; ?>
    </nav>
    <div class="frise-tete__nav" data-frise-boutons hidden>
      <button type="button" class="bouton bouton--petit" data-frise-nav="prec"><?= icone('chevron-gauche') ?>Précédents</button>
      <button type="button" class="bouton bouton--petit" data-frise-nav="jour">Aujourd'hui</button>
      <button type="button" class="bouton bouton--petit" data-frise-nav="suiv">Suivants<?= icone('chevron-droite') ?></button>
    </div>
  </div>
  <?= frise_piste_html($liste, $lettres, $saison, $choisi, $lien, $jour) ?>
  <ul class="frise-legende" aria-label="Légende">
    <?php foreach (['fait' => 'Fait', 'programme' => 'Programmé', 'afaire' => 'À faire', 'bientot' => 'À faire bientôt, ou en attente', 'retard' => 'En retard', 'avenir' => 'Préparé plus tard (règle ou geste)', 'na' => 'Non applicable, non fait'] as $etat => $nom): ?>
      <li><i class="e-<?= $etat ?>"></i><?= e($nom) ?></li>
    <?php endforeach; ?>
  </ul>
  <ul class="frise-legende frise-legende--pastilles" aria-label="Légende des pastilles « Next concert » et « In pictures »">
    <li><strong>Next concert, In pictures</strong></li>
    <?php foreach (FRISE_COULEURS as $couleur => $nom): ?>
      <li><i class="frise-pastille frise-pastille--<?= $couleur ?> frise-legende__pastille"></i><?= e($nom) ?></li>
    <?php endforeach; ?>
  </ul>
</section>

<?php if ($parcours): ?>
<section class="carte frise-n2-carte" id="parcours" aria-label="Parcours du concert <?= e($parcours['titre']) ?>">
  <?= frise_parcours_html($parcours, [
      'entete' => true, 'retour' => 'frise',
      'precedent' => $rang !== false && $rang > 0 ? $lien($voisins[$rang - 1]) : null,
      'suivant' => $rang !== false && $rang < count($voisins) - 1 ? $lien($voisins[$rang + 1]) : null,
  ]) ?>
</section>
<?php endif; ?>

<details class="carte frise-notes">
  <summary>D'où viennent ces informations</summary>
  <p class="aide">Rien ne se saisit ici : la frise lit ce que Pupitre tient déjà. Les repères se règlent sur l'écran <?= peut('communication') ? '<a href="' . e(url('regles')) . '">Règles de préparation</a>' : '« Règles de préparation »' ?>.</p>
  <dl class="memo">
    <dt>Mise en ligne</dt><dd>Le statut de publication du concert (fiche du concert, carte « Publication ») : publié, sous embargo avec ou sans échéance, à valider.</dd>
    <dt>Annonce « Next concert »</dt><dd>Les publications du concert au modèle « Annonce de concert », une par réseau, réunies en une seule étape. Sans elles, l'échéance de la règle « annonce » (J-<?= frise_regles()['annonce'] ?>) : la règle les prépare d'elle-même trente jours avant, pour un concert publié. Il n'y a qu'une annonce par concert : deux publications sur le même réseau sont signalées « en double », et « Préparer » n'en crée jamais une seconde.</dd>
    <dt>Pastilles des fiches</dt><dd>Sur chaque fiche, « Next concert » et « In pictures » ont une pastille Instagram et une pastille Facebook : rouge en retard, orange quand l'échéance est demain ou aujourd'hui (J-1, J), verte quand c'est publié ou programmé (pleine) ou que l'échéance est encore à deux jours ou plus (cerclée). Un clic ouvre la publication.</dd>
    <dt>Concerts passés</dt><dd>Ils restent sur la frise, grisés : on y revient en faisant défiler la frise vers la gauche (« Précédents ») ; ils reprennent leurs couleurs au survol.</dd>
    <dt>Zone de dépôt</dt><dd>Générée et partagée d'elle-même avec le contact « communication » du concert, J-<?= frise_regles()['zone'] ?>, à partir de <?= DEPOT_HEURE_ENVOI ?> h ; puis les images reçues, retenues ou à trier.</dd>
    <dt>In pictures</dt><dd>Les publications au modèle « Retour sur un concert ». Sans elles, l'échéance J+<?= frise_regles()['retour'] ?> après la dernière date ; elle attend les images de la zone. Leur date se déplace, et l'on en ajoute autant qu'il faut.</dd>
    <dt>Lettres</dt><dd>Les lettres envoyées ou prévues, sur deux lignes : mensuelles et trimestrielles. Celles que la règle « lettre » préparera sont en pointillés.</dd>
    <dt>Non fait</dt><dd>Ce qui n'a pas été fait sur un concert terminé depuis plus de <?= FRISE_CLOS ?> jours : la frise ne le compte plus en retard.</dd>
  </dl>
</details>
