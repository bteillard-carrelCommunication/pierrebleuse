<?php
/**
 * Comptes sociaux : les mesures des comptes de l'artiste relevées sur Metricool (abonnés, impressions, interactions,
 * mentions J'aime…), par réseau, sur une période, avec les publications qui ont le mieux marché.
 * Lecture seule. Les mesures sont relevées chaque nuit avec les publications, ou d'ici (« Relever maintenant »).
 * Tout est dans inclus/metricool_ecriture.php (METRICOOL_COMPTES, metricool_comptes_relever(), comptes_synthese()).
 * Droit « communication ».
 */

defined('PUPITRE') or exit;

$titre = 'Comptes sociaux';
$jours = in_array(recu_entier('jours'), [30, 90, 180, 365], true) ? (int) recu('jours') : 30;
$marque = metricool_marque();

if (est_post() && recu('action') === 'relever') {
    if (!metricool_configure() || $marque['id'] === '') message('alerte', 'Metricool n\'est pas réglé : le jeton, l\'identifiant du compte, et une marque (Administration › Réglages).');
    else {
        tache_creer('metricool_releve', ['jours' => max(90, $jours)]);
        message('ok', taches_lancer_en_fond() ? 'Relevé demandé : les mesures arrivent dans une minute, rechargez la page.' : 'Relevé demandé : il se fera au prochain tour des tâches de fond.');
    }
    rediriger(url('comptes_sociaux', ['jours' => $jours]));
}

$pret = (bool) bd_valeur("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'comptes_sociaux_mesures'");
$reseaux = [];
if ($pret && $marque['id'] !== '') foreach (array_keys(METRICOOL_COMPTES) as $r) { $s = comptes_synthese($marque['id'], $r, $jours); if ($s) $reseaux[$r] = $s; }
$dernier = reglage('metricool_comptes_le');
$total_abonnes = array_sum(array_map(fn($s) => (float) ($s['abonnes']['valeur'] ?? 0), $reseaux));
$meilleures = $marque['id'] !== '' ? bd_lignes('SELECT * FROM posts_sociaux WHERE marque = ? AND publie_le >= ? AND interactions IS NOT NULL ORDER BY interactions DESC, id DESC LIMIT 6', [$marque['id'], date('Y-m-d 00:00:00', strtotime('-' . $jours . ' days'))]) : [];
$variation = function (?float $v): string {
    if ($v === null || abs($v) < 0.5) return '';
    return '<span class="mesures__variation mesures__variation--' . ($v > 0 ? 'plus' : 'moins') . '">' . ($v > 0 ? '+' : '−') . e(nombre_lisible(abs($v))) . '</span>';
};
?>
<div class="titre">
  <h1>Comptes sociaux</h1>
  <span class="titre__suite"><?= $marque['id'] !== '' ? 'marque « ' . e($marque['nom'] ?: $marque['id']) . ' »' . ($marque['mode'] === 'test' ? ' <span class="puce puce--alerte">comptes de test</span>' : '') : 'aucune marque choisie' ?><?= $dernier !== '' ? ' · relevé le ' . e(horodatage_fr($dernier)) : '' ?></span>
  <div class="titre__actions"><form method="post"><?= champ_csrf() ?><input type="hidden" name="jours" value="<?= $jours ?>"><button type="submit" name="action" value="relever" class="bouton"<?= metricool_configure() && $marque['id'] !== '' ? '' : ' disabled' ?>><?= icone('actualiser') ?>Relever maintenant</button></form></div>
</div>
<p class="intro">Ce que Metricool sait des comptes : le nombre d'abonnés et sa variation, la visibilité (impressions, portée), les interactions et les mentions J'aime, sur la période choisie. Les chiffres d'une publication donnée sont sur sa fiche (carte « Résultats ») et sur l'écran <a href="<?= e(url('resultats')) ?>">Résultats des publications</a>.</p>

<form method="get" class="filtres">
  <input type="hidden" name="page" value="comptes_sociaux">
  <?= champ_choix('jours', 'Période', [30 => '30 derniers jours', 90 => '90 derniers jours', 180 => '6 derniers mois', 365 => '12 derniers mois'], $jours) ?>
  <button type="submit" class="bouton">Afficher</button>
</form>

<?php if (!metricool_configure()): ?>
  <div class="carte vide"><p>Metricool n'est pas configuré sur ce poste : le jeton et l'identifiant du compte se règlent dans <code>pupitre/.env</code>.</p></div>
<?php elseif ($marque['id'] === ''): ?>
  <div class="carte vide"><p>Aucune marque n'est choisie : Administration › Réglages, carte « Metricool ».</p></div>
<?php elseif (!$reseaux): ?>
  <div class="carte vide"><p>Aucune mesure relevée pour cette marque sur la période. Cliquez « Relever maintenant » : Pupitre lit alors Metricool, réseau par réseau.</p>
    <p class="aide">Un réseau qui n'est pas connecté à la marque dans Metricool ne rend rien. Instagram ne donne le nombre d'abonnés qu'aux comptes professionnels de plus de cent abonnés. YouTube n'est pas relevé par cette version.</p></div>
<?php else: ?>
  <?php if (count($reseaux) > 1 && $total_abonnes > 0): ?>
    <ul class="mesures"><li><span class="mesures__valeur"><?= e(nombre_lisible($total_abonnes)) ?></span><span class="mesures__libelle">Abonnés, tous réseaux</span></li>
      <?php foreach ($reseaux as $r => $s): if (!isset($s['abonnes'])) continue; ?><li><span class="mesures__valeur"><?= e(nombre_lisible((float) $s['abonnes']['valeur'])) ?></span><span class="mesures__libelle"><?= e(RESEAUX_SOCIAUX[$r] ?? $r) ?> <?= $variation($s['abonnes']['variation']) ?></span></li><?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <?php foreach ($reseaux as $r => $s): ?>
  <div class="carte" id="r-<?= e($r) ?>">
    <div class="carte__tete"><h2><?= e(RESEAUX_SOCIAUX[$r] ?? $r) ?></h2></div>
    <ul class="mesures">
      <?php foreach (METRICOOL_COMPTES[$r] as $cle => [$sujet, $metrique, $nature]): if (!isset($s[$cle])) continue; $m = $s[$cle]; ?>
        <li><span class="mesures__valeur"><?= e(nombre_lisible((float) $m['valeur'])) ?></span>
          <span class="mesures__libelle"><?= e(MESURES_COMPTE[$cle] ?? $cle) ?><?= $nature === 'niveau' ? '' : ' <span class="discret">sur la période</span>' ?> <?= $variation($m['variation']) ?></span>
          <?= courbe_svg($m['points']) ?></li>
      <?php endforeach; ?>
    </ul>
    <?php $manquent = array_diff(array_keys(METRICOOL_COMPTES[$r]), array_keys($s)); if ($manquent): ?>
      <p class="aide">Non fourni par Metricool pour ce compte : <?= e(mb_strtolower(implode(', ', array_map(fn($k) => MESURES_COMPTE[$k] ?? $k, $manquent)))) ?>.</p>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
<?php endif; ?>

<?php if ($meilleures): ?>
<div class="carte">
  <div class="carte__tete"><h2>Les publications qui ont le plus fait réagir <span class="discret">sur la période</span></h2></div>
  <div class="tableau-defile"><table class="tableau tableau--serre">
    <thead><tr><th>Date</th><th>Réseau</th><th>Publication</th><th>Impressions</th><th>Interactions</th><th>J'aime</th><th><span class="sr">Voir</span></th></tr></thead>
    <tbody><?php foreach ($meilleures as $p): ?>
      <tr><td class="nombre insecable"><?= e(date_fr(substr((string) $p['publie_le'], 0, 10))) ?></td><td><?= e(RESEAUX_SOCIAUX[$p['reseau']] ?? $p['reseau']) ?></td>
        <td><?= e(couper((string) $p['texte'], 90)) ?: '<span class="discret">(sans texte)</span>' ?><?= $p['communication_id'] ? ' <a class="discret" href="' . e(url('communication', ['id' => $p['communication_id']])) . '#resultats">action de Pupitre</a>' : '' ?></td>
        <td class="nombre"><?= $p['impressions'] !== null ? e(nombre_lisible((float) $p['impressions'])) : '<span class="discret">—</span>' ?></td>
        <td class="nombre"><?= e(nombre_lisible((float) $p['interactions'])) ?></td>
        <td class="nombre"><?= $p['likes'] !== null ? e(nombre_lisible((float) $p['likes'])) : '<span class="discret">—</span>' ?></td>
        <td><?= (string) $p['lien'] !== '' ? '<a href="' . e($p['lien']) . '" target="_blank" rel="noopener noreferrer">voir</a>' : '' ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</div>
<?php endif; ?>
