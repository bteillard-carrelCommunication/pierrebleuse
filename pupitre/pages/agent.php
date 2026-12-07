<?php
/**
 * Tableau de bord de l'AGENT (07/12/2026) : l'accueil du rôle « agent », tourné vers les concerts et leur publication.
 *
 *   quatre tuiles            à valider, sous embargo, prochain concert, espaces médias ;
 *   Prochains concerts       les repères du point de l'équipe (inclus/point_equipe.php : les dates des prochains mois) ;
 *   À valider                les concerts et les périodes « à valider », à valider ou à écarter un par un ou en masse ;
 *   Sous embargo             les concerts et les périodes retenus, avec leur publication programmée ;
 *   Espaces médias           les espaces qui ont reçu des fichiers, et l'accès à la vue complète.
 *
 * Tout chiffre est lu dans la base. L'agent ne voit ici rien de la communication, des réglages ni des contenus éditoriaux :
 * ses droits (inclus/droits.php) sont vérifiés par chaque page et chaque action.
 */

defined('PUPITRE') or exit;

$titre = 'Tableau de bord';
$jour = aujourdhui();
$gestes_publication = ['valider' => 'publie', 'embargo' => 'embargo', 'non_publier' => 'non_publie', 'a_valider' => 'a_valider'];

if (est_post()) {
    $action = recu('action');
    if ($action === 'lot' && isset($gestes_publication[recu('quoi')])) {
        // en masse : les cases portent « concert:id » ou « periode:id »
        $vers = $gestes_publication[recu('quoi')];
        $champs = $vers === 'embargo' ? ['publier_le' => recu('publier_le')] : [];
        $faits = ['concert' => 0, 'periode' => 0];
        $erreur = null;
        foreach (array_slice(array_unique(is_array($_POST['sel'] ?? null) ? $_POST['sel'] : []), 0, 300) as $x) {
            if (!is_string($x) || !preg_match('/^(concert|periode):(\d+)$/', $x, $m)) continue;
            $table = $m[1] === 'periode' ? 'periodes' : 'concerts';
            $avant = bd_valeur('SELECT publication FROM ' . $table . ' WHERE id = ?', [(int) $m[2]]);
            if ($avant === null) continue;
            $e = publication_changer($table, (int) $m[2], $vers, $champs);
            if ($e !== null) { $erreur = $e; break; }
            if ($avant !== $vers || $vers === 'embargo') $faits[$m[1]]++;
        }
        if ($erreur) message('erreur', $erreur);
        $dits = array_filter([$faits['concert'] ? pluriel($faits['concert'], 'concert', 'concerts') : '', $faits['periode'] ? pluriel($faits['periode'], 'période', 'périodes') : '']);
        if ($dits) message('ok', ucfirst(implode(' et ', $dits)) . ' : ' . mb_strtolower(PUBLICATIONS[$vers]) . ($vers === 'publie' ? '. Le site les montrera à sa prochaine publication.' : '.'));
        elseif (!$erreur) message('alerte', 'Cochez d\'abord ce qu\'il faut traiter.');
    } elseif ($action === 'publication' && in_array(recu('objet'), ['concert', 'periode'], true)) {
        $e = publication_changer(recu('objet') === 'periode' ? 'periodes' : 'concerts', recu_entier('id') ?? 0, recu('statut'), array_key_exists('publier_le', $_POST) ? ['publier_le' => recu('publier_le')] : []);
        message($e ? 'erreur' : 'ok', $e ?: 'Statut de publication enregistré.');
    }
    rediriger(url('agent'));
}

travaux_reguliers();         // sur un poste sans cron : publications programmées arrivées à échéance, invitations de la veille

// ---------- ce que l'écran montre ----------
$point = point_donnees();
$a_venir = agenda_representations(['sauf_annulees' => true, 'du' => $jour, 'type_sauf' => 'disque']);
$prochains = array_slice($a_venir, 0, 8);
$prochain = $a_venir[0] ?? null;
$nb_dates_point = array_sum(array_map('count', $point['dates']));

$concerts_a_valider = bd_lignes("SELECT c.id, c.titre_en, c.ensemble_en, c.ville_en, c.publication, c.publier_le, c.cree_le,
        (SELECT MIN(r.date) FROM representations r WHERE r.concert_id = c.id) AS premiere
    FROM concerts c WHERE c.publication = 'a_valider' AND c.type <> 'disque' ORDER BY premiere IS NULL, premiere, c.id");
$periodes_a_valider = bd_lignes("SELECT * FROM periodes WHERE publication = 'a_valider' ORDER BY debut, id");
$n_a_valider = count($concerts_a_valider) + count($periodes_a_valider);

$concerts_embargo = bd_lignes("SELECT c.id, c.titre_en, c.ville_en, c.publication, c.publier_le,
        (SELECT MIN(r.date) FROM representations r WHERE r.concert_id = c.id) AS premiere
    FROM concerts c WHERE c.publication = 'embargo' AND c.type <> 'disque' ORDER BY c.publier_le IS NULL, c.publier_le, premiere, c.id");
$periodes_embargo = bd_lignes("SELECT * FROM periodes WHERE publication = 'embargo' ORDER BY publier_le IS NULL, publier_le, debut, id");
$n_embargo = count($concerts_embargo) + count($periodes_embargo);
$programmees = array_merge(
    array_map(fn($c) => ['quand' => $c['publier_le'], 'titre' => $c['titre_en'], 'objet' => 'concert', 'id' => (int) $c['id'], 'detail' => $c['premiere'] ? 'concert du ' . date_fr($c['premiere']) : 'concert'], array_filter($concerts_embargo, fn($c) => $c['publier_le'])),
    array_map(fn($p) => ['quand' => $p['publier_le'], 'titre' => $p['titre_en'], 'objet' => 'periode', 'id' => (int) $p['id'], 'detail' => (TYPES_PERIODE[$p['type']] ?? '') . ', ' . periode_plage($p['debut'], $p['fin'])], array_filter($periodes_embargo, fn($p) => $p['publier_le']))
);
usort($programmees, fn($x, $y) => $x['quand'] <=> $y['quand']);

$zones = depots_lister();
$zones_ouvertes = count(array_filter($zones, 'depot_ouvert'));
$zones_nouveaux = array_values(array_filter($zones, fn($z) => (int) $z['nouveaux'] > 0));
$nouveaux_fichiers = array_sum(array_map(fn($z) => (int) $z['nouveaux'], $zones));
$sans_espace = (int) bd_valeur("SELECT COUNT(*) FROM concerts c WHERE c.type <> 'disque' AND NOT EXISTS (SELECT 1 FROM depots d WHERE d.concert_id = c.id)
    AND EXISTS (SELECT 1 FROM representations r WHERE r.concert_id = c.id AND r.statut <> 'annulee' AND r.date >= ?)", [$jour]);

$prenom = preg_split('/\s+/u', trim((string) (compte()['nom'] ?? '')))[0] ?? '';
$dans = function (string $date) use ($jour): string {
    $n = (int) round((strtotime($date . ' 12:00') - strtotime($jour . ' 12:00')) / 86400);
    return $n <= 0 ? 'aujourd\'hui' : ($n === 1 ? 'demain' : 'dans ' . $n . ' jours');
};
/* Les gestes d'une ligne « à valider » ou « sous embargo » : valider et publier, ne pas publier, et la fiche. */
$gestes = function (string $objet, int $id, string $actuel) : string {
    $f = fn(string $statut, string $libelle, string $classe = '') => '<form method="post">' . champ_csrf() . '<input type="hidden" name="action" value="publication"><input type="hidden" name="objet" value="' . e($objet) . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="statut" value="' . e($statut) . '">'
        . '<button type="submit" class="bouton bouton--petit' . $classe . '">' . e($libelle) . '</button></form>';
    $s = '<a class="bouton bouton--petit" href="' . e(url($objet, ['id' => $id])) . '">Ouvrir la fiche</a>';
    if ($actuel !== 'publie') $s .= $f('publie', 'Valider et publier', ' bouton--doux');
    if ($actuel !== 'non_publie') $s .= $f('non_publie', 'Ne pas publier');
    return $s;
};
?>
<div class="accueil">
  <div>
    <h1><?= $prenom !== '' ? 'Bonjour ' . e($prenom) : 'Tableau de bord' ?></h1>
    <p><?= e(ucfirst(date_fr($jour, true))) ?><?= $prochain ? ' · prochain concert ' . e($dans($prochain['date'])) : '' ?></p>
  </div>
  <div class="titre__actions">
    <a class="bouton" href="<?= e(url('concert', ['id' => 'nouveau'])) ?>"><?= icone('plus') ?>Nouveau concert</a>
    <a class="bouton bouton--doux" href="<?= e(url('espaces')) ?>"><?= icone('depot') ?>Espaces médias</a>
  </div>
</div>

<div class="tuiles">
  <?= tuile('coche', 'À valider', $n_a_valider ? (count($concerts_a_valider) ? pluriel(count($concerts_a_valider), 'concert', 'concerts') : '') . ($periodes_a_valider ? (count($concerts_a_valider) ? ', ' : '') . pluriel(count($periodes_a_valider), 'période', 'périodes') : '') : 'rien n\'attend', ['lien' => '#b-valider', 'chiffre' => $n_a_valider, 'classe' => $n_a_valider ? 'tuile--actions' : 'tuile--calme']) ?>
  <?= tuile('embargo', 'Sous embargo', $n_embargo ? ($programmees ? pluriel(count($programmees), 'publication programmée', 'publications programmées') : 'sans échéance') : 'aucun', ['lien' => '#b-embargo', 'chiffre' => $n_embargo, 'classe' => 'tuile--calme']) ?>
  <?php if ($prochain): ?>
    <?= tuile('concerts', 'Prochain concert', ucfirst($dans($prochain['date'])) . ' · ' . $prochain['titre_en'], ['lien' => url('concert', ['id' => $prochain['concert_id']]), 'classe' => 'tuile--calme']) ?>
  <?php else: ?>
    <?= tuile('concerts', 'Prochain concert', 'aucune date à venir', ['lien' => url('agenda'), 'classe' => 'tuile--calme']) ?>
  <?php endif; ?>
  <?= tuile('depot', 'Espaces médias', ($zones_ouvertes ? pluriel($zones_ouvertes, 'espace ouvert', 'espaces ouverts') : 'aucun espace ouvert') . ($nouveaux_fichiers ? ' · ' . pluriel($nouveaux_fichiers, 'nouveau fichier', 'nouveaux fichiers') : ''), ['lien' => url('espaces'), 'chiffre' => $nouveaux_fichiers ?: null, 'classe' => $nouveaux_fichiers ? 'tuile--plein' : 'tuile--calme']) ?>
</div>

<div class="deux">
<div>
  <section class="carte" aria-labelledby="b-concerts">
    <div class="bloc__tete"><h2 id="b-concerts">Prochains concerts</h2><span class="bloc__compte"><?= count($a_venir) ?></span><a class="bloc__lien" href="<?= e(url('agenda')) ?>">Tous les concerts</a></div>
    <?php if (!$prochains): ?>
      <?= etat_vide('concerts', 'Aucune date à venir', 'Les prochaines dates apparaîtront ici dès qu\'elles seront dans l\'agenda.', '<a class="bouton bouton--petit" href="' . e(url('concert', ['id' => 'nouveau'])) . '">Nouveau concert</a>') ?>
    <?php else: ?>
    <ul class="liste-dates">
      <?php foreach ($prochains as $r): ?>
        <li>
          <?= pastille_date($r['date'], $r['date'] === $jour ? 'pastille-date--jour' : '') ?>
          <div class="liste-dates__corps">
            <a class="liste-dates__titre" href="<?= e(url('concert', ['id' => $r['concert_id']])) ?>"><?= e($r['titre_en']) ?></a>
            <span class="liste-dates__detail"><?= e(implode(', ', array_filter([$r['lieu_salle'], $r['lieu_ville'], $r['lieu_pays']], 'strlen'))) ?: 'lieu à renseigner' ?><?= $r['heure'] ? ' · ' . e(heure_fr($r['heure'])) : '' ?></span>
          </div>
          <div class="liste-dates__fin"><?= $r['publication'] !== 'publie' ? etiquette_publication($r['publication'], $r['publier_le']) : '' ?> <?= etiquette_statut($r['statut']) ?></div>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="aide">Repères du point de l'équipe : <?= e(pluriel($nb_dates_point, 'date', 'dates')) ?> dans les <?= (int) $point['mois'] ?> prochains mois<?php if ($point['dates']): ?> (<?= e(implode(', ', array_map(fn($m, $l) => mois_fr($m) . ' : ' . count($l), array_keys($point['dates']), $point['dates']))) ?>)<?php endif; ?>.</p>
    <?php endif; ?>
  </section>

  <section class="carte" aria-labelledby="b-valider" id="b-valider">
    <div class="bloc__tete"><h2>À valider</h2><span class="bloc__compte"><?= $n_a_valider ?></span><a class="bloc__lien" href="<?= e(url('agenda', ['periode' => 'tout', 'publication' => 'a_valider'])) ?>">Dans la liste des concerts</a></div>
    <?php if (!$n_a_valider): ?>
      <?= etat_vide('ok', 'Rien n\'attend de validation', 'Un concert importé ou créé arrive ici « à valider » : il ne sort pas sur le site tant qu\'il n\'est pas validé et publié.') ?>
    <?php else: ?>
    <form method="post" class="lot" id="lot-valider" data-lot="sel[]"><?= champ_csrf() ?><input type="hidden" name="action" value="lot">
      <button type="button" class="bouton bouton--petit" data-cocher="sel[]">Tout cocher</button>
      <span class="lot__compte" data-lot-compte role="status">rien de coché</span>
      <button type="submit" name="quoi" value="valider" class="bouton bouton--petit bouton--doux" title="<?= e(PUBLICATIONS_SENS['publie']) ?>"><?= icone('publier') ?>Valider et publier</button>
      <button type="submit" name="quoi" value="embargo" class="bouton bouton--petit" title="<?= e(PUBLICATIONS_SENS['embargo']) ?>"><?= icone('embargo') ?>Mettre sous embargo</button>
      <label class="sr" for="lot-publier-le">Publication programmée, pour l'embargo (facultatif)</label><input type="datetime-local" id="lot-publier-le" name="publier_le" value="" title="Pour « Mettre sous embargo » : la date et l'heure de la publication programmée (facultatif)">
      <button type="submit" name="quoi" value="non_publier" class="bouton bouton--petit" title="<?= e(PUBLICATIONS_SENS['non_publie']) ?>" data-confirmer="Ne pas publier ce qui est coché ? Rien n'est supprimé.">Ne pas publier</button>
    </form>
    <ul class="items">
      <?php foreach ($concerts_a_valider as $c): ?>
        <li class="item--case"><input type="checkbox" class="item__case" form="lot-valider" name="sel[]" value="concert:<?= (int) $c['id'] ?>" aria-label="Cocher <?= e($c['titre_en']) ?>">
          <span class="item__titre"><?= e($c['titre_en']) ?></span>
          <span class="discret"><?= $c['premiere'] ? e(date_fr($c['premiere'])) : 'sans date' ?><?= $c['ville_en'] !== '' ? ' · ' . e($c['ville_en']) : '' ?><?= $c['ensemble_en'] !== '' ? ' · ' . e($c['ensemble_en']) : '' ?> · créé <?= e(il_y_a($c['cree_le'])) ?></span>
          <div class="item__actions"><?= $gestes('concert', (int) $c['id'], $c['publication']) ?></div></li>
      <?php endforeach; ?>
      <?php foreach ($periodes_a_valider as $p): ?>
        <li class="item--case"><input type="checkbox" class="item__case" form="lot-valider" name="sel[]" value="periode:<?= (int) $p['id'] ?>" aria-label="Cocher la période <?= e($p['titre_en']) ?>">
          <span class="item__titre"><?= e($p['titre_en']) ?> <span class="puce"><?= e(TYPES_PERIODE[$p['type']] ?? 'période') ?></span></span>
          <span class="discret"><?= e(periode_plage($p['debut'], $p['fin'])) ?><?= periode_lieu($p) !== '' ? ' · ' . e(periode_lieu($p)) : '' ?></span>
          <div class="item__actions"><?= $gestes('periode', (int) $p['id'], $p['publication']) ?></div></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
</div>

<div>
  <section class="carte" aria-labelledby="b-embargo" id="b-embargo">
    <div class="bloc__tete"><h2>Sous embargo</h2><span class="bloc__compte"><?= $n_embargo ?></span><a class="bloc__lien" href="<?= e(url('agenda', ['periode' => 'tout', 'publication' => 'embargo'])) ?>">Dans la liste des concerts</a></div>
    <?php if (!$n_embargo): ?>
      <?= etat_vide('embargo', 'Aucun embargo', 'Un concert ou une période sous embargo apparaît ici, avec sa publication programmée s\'il en a une.') ?>
    <?php else: ?>
    <?php if ($programmees): ?>
    <h3>Prochaines publications programmées</h3>
    <ul class="liste-dates">
      <?php foreach (array_slice($programmees, 0, 8) as $x): ?>
        <li>
          <?= pastille_date(substr($x['quand'], 0, 10), substr($x['quand'], 0, 10) <= $jour ? 'pastille-date--jour' : '') ?>
          <div class="liste-dates__corps">
            <a class="liste-dates__titre" href="<?= e(url($x['objet'], ['id' => $x['id']])) ?>#publication"><?= e($x['titre']) ?></a>
            <span class="liste-dates__detail"><?= e($x['detail']) ?> · publication le <?= e(horodatage_fr($x['quand'])) ?></span>
          </div>
          <div class="liste-dates__fin"><?= icone('horloge') ?></div>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="aide">À l'échéance, le statut passe de lui-même à « publié » (travaux réguliers de Pupitre). Modifiez ou annulez la date sur la fiche, carte « Publication ».</p>
    <?php endif; ?>
    <?php $sans_echeance = array_merge(array_map(fn($c) => ['objet' => 'concert', 'id' => (int) $c['id'], 'titre' => $c['titre_en'], 'detail' => $c['premiere'] ? 'concert du ' . date_fr($c['premiere']) : 'concert'], array_filter($concerts_embargo, fn($c) => !$c['publier_le'])), array_map(fn($p) => ['objet' => 'periode', 'id' => (int) $p['id'], 'titre' => $p['titre_en'], 'detail' => (TYPES_PERIODE[$p['type']] ?? '') . ', ' . periode_plage($p['debut'], $p['fin'])], array_filter($periodes_embargo, fn($p) => !$p['publier_le']))); if ($sans_echeance): ?>
    <h3<?= $programmees ? ' style="margin-top:1.2rem"' : '' ?>>Sans échéance</h3>
    <ul class="items">
      <?php foreach ($sans_echeance as $x): ?>
        <li><a class="item__titre" href="<?= e(url($x['objet'], ['id' => $x['id']])) ?>#publication"><?= e($x['titre']) ?></a><span class="discret"><?= e($x['detail']) ?> · retenu jusqu'à un geste</span>
          <div class="item__actions"><?= $gestes($x['objet'], $x['id'], 'embargo') ?></div></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php endif; ?>
  </section>

  <section class="carte" aria-labelledby="b-espaces">
    <div class="bloc__tete"><h2 id="b-espaces">Espaces médias</h2><span class="bloc__compte"><?= count($zones) ?></span><a class="bloc__lien" href="<?= e(url('espaces')) ?>">Tous les espaces</a></div>
    <?php if (!$zones): ?>
      <?= etat_vide('depot', 'Aucun espace encore', 'Générez l\'espace de dépôt médias d\'un concert depuis sa fiche ou depuis la vue « Espaces médias », puis transmettez son lien à l\'organisateur.', '<a class="bouton bouton--petit" href="' . e(url('espaces', ['espace' => 'sans'])) . '">Concerts sans espace</a>') ?>
    <?php else: ?>
    <ul class="items">
      <?php foreach (array_slice($zones_nouveaux ?: $zones, 0, 6) as $z): ?>
        <li><span class="en-ligne"><a class="item__titre" href="<?= e((int) $z['fichiers'] ? url('depot', ['concert' => $z['concert_id']]) : url('concert', ['id' => $z['concert_id']]) . '#depot') ?>"><?= e($z['titre_en']) ?></a>
            <?php if ((int) $z['nouveaux']): ?><span class="puce puce--accent"><?= e(pluriel((int) $z['nouveaux'], 'nouveau fichier', 'nouveaux fichiers')) ?></span><?php endif; ?>
            <?= depot_ouvert($z) ? '' : '<span class="puce">fermé</span>' ?></span>
          <span class="discret"><?= $z['premiere'] ? e(date_fr($z['premiere'])) . ' · ' : '' ?><?= e(pluriel((int) $z['fichiers'], 'fichier', 'fichiers')) ?><?= $z['dernier'] ? ', le dernier ' . e(il_y_a($z['dernier'])) : '' ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php if ($sans_espace): ?><p class="aide"><?= e(pluriel($sans_espace, 'concert à venir n\'a pas encore d\'espace', 'concerts à venir n\'ont pas encore d\'espace')) ?> : <a href="<?= e(url('espaces', ['periode' => 'avenir', 'espace' => 'sans'])) ?>">les voir et générer les espaces</a>.</p><?php endif; ?>
  </section>
</div>
</div>
