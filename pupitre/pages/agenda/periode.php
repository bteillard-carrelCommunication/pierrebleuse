<?php
/**
 * Fiche d'une période d'activité (07/12/2026) : titre, type, début et fin, institution ou orchestre, lieu, ville, pays,
 * description, visuel (une image de la médiathèque), notes internes ; les concerts rattachés (ceux de l'agenda, cités sans
 * être dupliqués : les concerts dont une date tombe dans la période sont proposés d'eux-mêmes) ; la carte « Publication »
 * (le même statut qu'un concert : publication_carte, publication_changer) ; le journal. Les textes se saisissent dans la
 * langue de rédaction et se traduisent sur l'écran « Traductions ».
 */

defined('PUPITRE') or exit;

$nouveau = in_array(recu('id'), ['nouvelle', 'nouveau'], true);
$id = $nouveau ? null : recu_entier('id');
$p = $id ? periode_lire($id) : null;
if (!$nouveau && !$p) {
    http_response_code(404);
    $titre = 'Période introuvable';
    echo '<div class="vide"><h1>Période introuvable</h1><p><a class="bouton" href="' . e(url('periodes')) . '">Retour aux périodes</a></p></div>';
    return;
}
$erreurs = [];

if (est_post()) {
    $action = recu('action');
    if ($action === 'enregistrer') {
        [$nouvel_id, $erreurs] = periode_enregistrer($id, $_POST + ['concerts' => $_POST['concerts'] ?? []]);
        if (!$erreurs) {
            message('ok', $nouveau ? 'Période créée, « à valider » : elle ne sort pas sur le site tant qu\'elle n\'est pas validée et publiée (carte « Publication », à droite).' : 'Période enregistrée.');
            rediriger(url('periode', ['id' => $nouvel_id]));
        }
    } elseif ($p && $action === 'publication') {
        $champs = array_key_exists('publier_le', $_POST) ? ['publier_le' => recu('publier_le')] : [];
        $e = publication_changer('periodes', $id, recu('statut'), $champs);
        if ($e !== null) message('erreur', $e);
        else {
            $apres = bd_ligne('SELECT publication, publier_le FROM periodes WHERE id = ?', [$id]);
            message('ok', match ($apres['publication']) {
                'publie' => 'Période validée et publiée : elle paraîtra dans l\'agenda du site à la prochaine publication du site.',
                'embargo' => $apres['publier_le'] ? 'Période sous embargo, publication programmée le ' . horodatage_fr($apres['publier_le']) . '.' : 'Période sous embargo, sans échéance.',
                'non_publie' => 'Période non publiée : elle quittera le site à la prochaine publication. Rien n\'est supprimé.',
                default => 'Période remise « à valider ».',
            });
        }
        rediriger(url('periode', ['id' => $id]) . '#publication');
    } elseif ($p && $action === 'supprimer') {
        periode_supprimer($id);
        message('ok', 'Période supprimée. Ses concerts restent dans l\'agenda. Si elle était sur le site, elle en sortira à la prochaine publication.');
        rediriger(url('periodes'));
    }
}

$f = $p ?? ['type' => 'autre', 'concerts' => []];
$saisie = est_post() && (bool) $erreurs;
if ($saisie) {
    foreach ($_POST as $k => $v) if (is_string($v)) $f[$k] = $v;
}
$v = fn(string $k) => (string) ($f[$k] ?? '');
$lg = fn(string $champ) => $id ? ['objet' => ['periodes', $id, $champ]] : [];
$titre = $nouveau ? 'Nouvelle période d\'activité' : $p['titre_en'];
$jour = aujourdhui();

// les concerts : rattachés (la base, ou ce qui vient d'être envoyé), proposés (une date dans la période), tous les autres
$rattaches = $saisie ? array_values(array_unique(array_filter(array_map('intval', is_array($_POST['concerts'] ?? null) ? $_POST['concerts'] : [])))) : array_map('intval', array_column($f['concerts'] ?? [], 'id'));
$concerts_tous = [];
foreach (bd_lignes("SELECT c.id, c.titre_en, c.ville_en, c.publication, (SELECT MIN(r.date) FROM representations r WHERE r.concert_id = c.id) AS premiere, (SELECT MAX(r.date) FROM representations r WHERE r.concert_id = c.id) AS derniere
    FROM concerts c WHERE c.type <> 'disque' ORDER BY premiere IS NULL, premiere DESC, c.id DESC") as $c) $concerts_tous[(int) $c['id']] = $c;
$debut = $v('debut'); $fin = $v('fin');
$proposes = [];
if (date_valide($debut) && date_valide($fin)) {
    foreach ($concerts_tous as $cid => $c) if (!in_array($cid, $rattaches, true) && $c['premiere'] !== null && $c['premiere'] <= $fin && $c['derniere'] >= $debut) $proposes[] = $cid;
}
$libelle_concert = fn(array $c) => $c['titre_en'] . ($c['premiere'] ? ' · ' . ($c['premiere'] === $c['derniere'] ? date_fr($c['premiere']) : periode_plage($c['premiere'], $c['derniere'])) : '') . ($c['ville_en'] !== '' ? ' · ' . $c['ville_en'] : '');
$images = medias_choix(['image']);
$visuel = $v('media_id') !== '' ? bd_ligne('SELECT * FROM medias WHERE id = ?', [(int) $v('media_id')]) : null;
?>
<p class="fil"><a href="<?= e(url('periodes')) ?>">Périodes d'activité</a></p>
<div class="titre">
  <h1><?= e($titre) ?></h1>
  <?php if ($p): ?>
    <span class="titre__suite"><?= e(TYPES_PERIODE[$p['type']] ?? $p['type']) ?> · <?= e($p['cle']) ?> <?= etiquette_publication($p['publication'], $p['publier_le']) ?></span>
    <div class="titre__actions"><a class="bouton<?= $p['publication'] === 'a_valider' ? ' bouton--doux' : '' ?>" href="#publication"><?= icone('publier') ?><?= $p['publication'] === 'a_valider' ? 'Valider la publication' : 'Publication' ?></a></div>
  <?php endif; ?>
</div>
<?php if ($p && $p['publication'] !== 'publie'): ?><p class="message message--alerte">Cette période est « <?= e(mb_strtolower(PUBLICATIONS[$p['publication']])) ?> » : elle ne sort pas sur le site. <?= $p['publication'] === 'embargo' && $p['publier_le'] ? 'Elle sera publiée de elle-même le ' . e(horodatage_fr($p['publier_le'])) . '.' : 'Elle paraîtra dans l\'agenda dès qu\'elle sera publiée (carte « Publication »).' ?></p><?php endif; ?>
<?php if ($erreurs): ?><ul class="erreurs" role="alert"><?php foreach ($erreurs as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?= liste_choix('liste-ensembles', annuaire_noms(['orchestre', 'ensemble', 'festival'])) ?>
<?= liste_choix('liste-salles', annuaire_noms(['salle', 'festival'])) ?>

<div class="deux">
<div>
  <form method="post" class="carte" id="fiche">
    <?= champ_csrf() ?><input type="hidden" name="action" value="enregistrer">
    <?= champ_tr('titre', 'Titre', $v('titre_en'), ['requis' => true, 'aide' => 'Tel qu\'il paraît sur le site : « Red Fox, Deutsche Oper », « Résidence à la Scala »…'] + $lg('titre')) ?>
    <div class="colonnes">
      <?= champ_choix('type', 'Type', TYPES_PERIODE, $v('type')) ?>
      <?= champ('debut', 'Début', $v('debut'), ['type' => 'date', 'requis' => true]) ?>
      <?= champ('fin', 'Fin', $v('fin'), ['type' => 'date', 'requis' => true]) ?>
    </div>
    <?= champ_tr('institution', 'Institution ou orchestre', $v('institution_en'), ['liste' => 'liste-ensembles'] + $lg('institution')) ?>
    <h2>Lieu</h2>
    <?= champ_tr('salle', 'Lieu', $v('salle_en'), ['liste' => 'liste-salles', 'aide' => 'La maison, la salle, le studio. Facultatif.'] + $lg('salle')) ?>
    <div class="colonnes">
      <?= champ_tr('ville', 'Ville', $v('ville_en'), $lg('ville')) ?>
      <?= champ_tr('pays', 'Pays', $v('pays_en'), $lg('pays')) ?>
    </div>
    <h2>Présentation</h2>
    <?= champ_tr('description', 'Description', $v('description_en'), ['texte' => true, 'aide' => 'Ce que l\'on fait pendant cette période : montré dans la fiche de la période sur le site. Facultative.'] + $lg('description')) ?>
    <?= champ_choix('media_id', 'Visuel', $images, $v('media_id'), ['vide' => '— aucun —', 'aide' => 'Une image de la médiathèque, montrée avec la période sur le site. Facultatif.']) ?>
    <?php if ($visuel): ?><?= media_apercu($visuel) ?><?php endif; ?>

    <h2>Concerts rattachés</h2>
    <p class="aide">Les concerts de l'agenda que cette période réunit : ils y sont cités, jamais dupliqués, et gardent leur fiche et leur propre statut de publication. Ceux dont une date tombe dans la période sont proposés ci-dessous.</p>
    <fieldset class="champ">
      <legend>Rattachés</legend>
      <?php if ($rattaches): ?>
        <ul class="cases">
          <?php foreach ($rattaches as $cid): if (!isset($concerts_tous[$cid])) continue; ?>
            <li><label><input type="checkbox" name="concerts[]" value="<?= (int) $cid ?>" checked> <?= e($libelle_concert($concerts_tous[$cid])) ?></label> <a class="discret" href="<?= e(url('concert', ['id' => $cid])) ?>">fiche</a></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><input type="hidden" name="concerts[]" value=""><p class="discret">Aucun concert rattaché pour l'instant.</p><?php endif; ?>
      <?php if ($proposes): ?>
        <p class="aide aide--haut">Dans ces dates, pas encore rattachés :</p>
        <ul class="cases">
          <?php foreach ($proposes as $cid): ?>
            <li><label><input type="checkbox" name="concerts[]" value="<?= (int) $cid ?>"> <?= e($libelle_concert($concerts_tous[$cid])) ?></label></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <label class="sr" for="p-concert-plus">Rattacher un autre concert</label>
      <select id="p-concert-plus" name="concerts[]">
        <option value="">— rattacher un autre concert de l'agenda —</option>
        <?php foreach ($concerts_tous as $cid => $c): if (in_array($cid, $rattaches, true) || in_array($cid, $proposes, true)) continue; ?><option value="<?= (int) $cid ?>"><?= e($libelle_concert($c)) ?></option><?php endforeach; ?>
      </select>
      <p class="aide">Décochez pour détacher un concert ; il reste dans l'agenda.</p>
    </fieldset>

    <?= champ_texte('notes_internes', 'Notes internes', $v('notes_internes'), ['aide' => 'Ne sortent jamais sur le site.']) ?>
    <div class="actions actions--bas">
      <button type="submit" class="bouton bouton--plein"><?= $nouveau ? 'Créer la période' : 'Enregistrer la période' ?></button>
      <a class="bouton" href="<?= e(url('periodes')) ?>">Retour aux périodes</a>
    </div>
  </form>
  <?php if ($p): ?>
  <form method="post" class="actions">
    <?= champ_csrf() ?><input type="hidden" name="action" value="supprimer">
    <button type="submit" class="bouton bouton--danger bouton--petit" data-confirmer="Supprimer cette période ? Ses concerts restent dans l'agenda.">Supprimer cette période</button>
  </form>
  <?php endif; ?>
</div>

<?php if ($p): ?>
<div>
  <?= publication_carte($p, $p['concerts'] ? 'Les concerts rattachés gardent chacun leur propre statut : publier la période ne publie pas ses concerts, et l\'inverse.' : '') ?>
  <div class="carte" id="concerts">
    <div class="carte__tete"><h2>Concerts de la période</h2><span class="carte__compte"><?= count($p['concerts']) ?></span></div>
    <?php if (!$p['concerts']): ?>
      <p class="rien">Aucun concert rattaché. Cochez-en dans la fiche, à gauche.</p>
    <?php else: ?>
      <ul class="items">
        <?php foreach ($p['concerts'] as $c): ?>
          <li><a class="item__titre" href="<?= e(url('concert', ['id' => $c['id']])) ?>"><?= e($c['titre_en']) ?></a>
            <span class="discret"><?= $c['premiere'] ? e(date_fr($c['premiere'])) : 'sans date' ?><?= $c['ville_en'] !== '' ? ' · ' . e($c['ville_en']) : '' ?></span>
            <span><?= etiquette_publication($c['publication']) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <p class="aide">Sur le site, la fiche de la période cite ceux de ces concerts qui sont eux-mêmes publiés.</p>
    <?php endif; ?>
  </div>
  <div class="carte">
    <h2>Journal</h2>
    <?= journal_afficher(journal_objet('periode', $id, 25)) ?>
  </div>
</div>
<?php endif; ?>
</div>
