<?php
/**
 * Périodes d'activité (07/12/2026) : productions lyriques, résidences, répétitions, enregistrements, tournées… Une période
 * a un début et une fin, réunit des concerts de l'agenda sans les dupliquer, et suit le même statut de publication qu'un
 * concert (inclus/periodes.php, inclus/agenda.php : PUBLICATIONS). Sur le site, une période publiée prend place dans la
 * chronologie de l'agenda avec son propre dessin (une plage).
 *
 * La liste : en cours et à venir d'abord, puis les passées ; filtres par type, statut de publication, texte. En masse :
 * les quatre gestes de publication, comme pour les concerts.
 */

defined('PUPITRE') or exit;

$titre = 'Périodes d\'activité';
$jour = aujourdhui();
$filtres = [
    'type' => isset(TYPES_PERIODE[recu('type')]) ? recu('type') : '',
    'publication' => isset(PUBLICATIONS[recu('publication')]) ? recu('publication') : '',
    'q' => recu('q'),
];
$quand_choix = ['actives' => 'En cours et à venir, puis les passées', 'avenir' => 'En cours et à venir seulement', 'passees' => 'Passées seulement', 'tout' => 'Toutes'];
$quand = array_key_exists(recu('quand'), $quand_choix) ? recu('quand') : 'actives';
$ici = url('periodes', array_filter(['quand' => $quand] + $filtres, fn($v) => $v !== ''));

$gestes_publication = ['valider' => 'publie', 'embargo' => 'embargo', 'non_publier' => 'non_publie', 'a_valider' => 'a_valider'];
if (est_post() && recu('action') === 'lot' && isset($gestes_publication[recu('quoi')])) {
    $coches = array_values(array_unique(array_filter(array_map('intval', is_array($_POST['sel'] ?? null) ? $_POST['sel'] : []))));
    if (!$coches) { message('alerte', 'Cochez au moins une période.'); rediriger($ici); }
    $vers = $gestes_publication[recu('quoi')];
    $champs = $vers === 'embargo' ? ['publier_le' => recu('publier_le')] : [];
    $faits = 0;
    foreach (array_slice($coches, 0, 300) as $pid) {
        $avant = bd_valeur('SELECT publication FROM periodes WHERE id = ?', [$pid]);
        if ($avant === null) continue;
        $e = publication_changer('periodes', $pid, $vers, $champs);
        if ($e !== null) { message('erreur', $e); rediriger($ici); }
        if ($avant !== $vers || $vers === 'embargo') $faits++;
    }
    if ($faits) message('ok', pluriel($faits, 'période', 'périodes') . ' : ' . match ($vers) {
        'publie' => 'validée' . ($faits > 1 ? 's' : '') . ' et publiée' . ($faits > 1 ? 's' : '') . '. Elles sortiront sur le site à sa prochaine publication.',
        'embargo' => 'sous embargo' . (publier_le_lire(recu('publier_le')) ? ', publication programmée le ' . horodatage_fr((string) publier_le_lire(recu('publier_le'))) : ', sans échéance') . '.',
        'non_publie' => 'non publiée' . ($faits > 1 ? 's' : '') . '. Rien n\'est supprimé.',
        default => 'remise' . ($faits > 1 ? 's' : '') . ' « à valider ».',
    });
    else message('alerte', 'Rien à changer : les périodes cochées avaient déjà ce statut.');
    rediriger($ici);
}

$toutes = periodes_lister($filtres);
$actives = array_values(array_filter($toutes, fn($p) => $p['fin'] >= $jour));
$passees = array_reverse(array_values(array_filter($toutes, fn($p) => $p['fin'] < $jour)));
$montrees = match ($quand) { 'avenir' => $actives, 'passees' => $passees, 'tout' => $toutes, default => array_merge($actives, $passees) };
$decompte = [];
foreach ($toutes as $p) if ($p['publication'] !== 'publie') $decompte[$p['publication']] = ($decompte[$p['publication']] ?? 0) + 1;

/** Un tableau de périodes. */
$tableau = function (array $lignes, string $id) use ($jour): void { ?>
  <div class="defile defile--pile-large"><table class="tableau tableau--periodes tableau--cochable" role="table" id="<?= e($id) ?>">
    <thead role="rowgroup"><tr role="row"><th role="columnheader" class="tableau__case"><span class="sr">Cocher</span></th><th role="columnheader">Dates</th><th role="columnheader">Période</th><th role="columnheader">Type</th><th role="columnheader">Institution, orchestre</th><th role="columnheader">Lieu</th><th role="columnheader">Concerts</th><th role="columnheader">Publication</th></tr></thead>
    <tbody role="rowgroup">
    <?php foreach ($lignes as $p): $en_cours = $p['debut'] <= $jour && $p['fin'] >= $jour; ?>
      <tr role="row"<?= $p['fin'] < $jour ? ' class="passee"' : '' ?>>
        <td role="cell" class="tableau__case"><input type="checkbox" form="lot-periodes" name="sel[]" value="<?= (int) $p['id'] ?>" aria-label="Cocher <?= e($p['titre_en']) ?>"></td>
        <td role="cell" class="date"><strong><?= e(periode_plage($p['debut'], $p['fin'])) ?></strong><span class="plage" aria-hidden="true"></span><?php if ($en_cours): ?><br><span class="puce puce--info">en cours</span><?php endif; ?></td>
        <th scope="row" role="rowheader"><a href="<?= e(url('periode', ['id' => $p['id']])) ?>"><?= e($p['titre_en']) ?></a><br><span class="discret"><?= e($p['cle']) ?></span></th>
        <td role="cell"><?= e(TYPES_PERIODE[$p['type']] ?? $p['type']) ?></td>
        <td role="cell"><?= e($p['institution_en']) ?: '<span class="discret">—</span>' ?></td>
        <td role="cell"><?= e(periode_lieu($p)) ?: '<span class="discret">—</span>' ?></td>
        <td role="cell" class="nombre"><?= (int) $p['nb_concerts'] ?: '<span class="discret">—</span>' ?></td>
        <td role="cell"><?= etiquette_publication($p['publication'], $p['publier_le']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
<?php };
?>
<p class="fil"><a href="<?= e(url('agenda')) ?>">Concerts</a></p>
<div class="titre">
  <h1>Périodes d'activité</h1>
  <span class="titre__suite"><?= e(pluriel(count($toutes), 'période', 'périodes')) ?><?php foreach ($decompte as $s => $n): ?> · <a href="<?= e(url('periodes', ['quand' => 'tout', 'publication' => $s])) ?>"><?= (int) $n ?> <?= e(mb_strtolower(PUBLICATIONS[$s])) ?></a><?php endforeach; ?></span>
  <div class="titre__actions"><a class="bouton bouton--plein" href="<?= e(url('periode', ['id' => 'nouvelle'])) ?>"><?= icone('plus') ?>Nouvelle période</a></div>
</div>
<p class="intro">Une période d'activité (production lyrique, résidence, répétitions, enregistrement, tournée…) s'étend du début à la fin, réunit des concerts de l'agenda sans les dupliquer, et paraît sur le site dans la chronologie de l'agenda, dessinée comme une plage. Elle se publie comme un concert : à valider, publiée, sous embargo (avec une date programmée si l'on veut), non publiée.</p>

<form method="get" class="filtres">
  <input type="hidden" name="page" value="periodes">
  <?= champ_choix('quand', 'Période', $quand_choix, $quand) ?>
  <?= champ_choix('type', 'Type', TYPES_PERIODE, $filtres['type'], ['vide' => 'Tous']) ?>
  <?= champ_choix('publication', 'Publication', PUBLICATIONS, $filtres['publication'], ['vide' => 'Toutes']) ?>
  <?= champ('q', 'Chercher', $filtres['q'], ['type' => 'search', 'indication' => 'titre, institution, ville']) ?>
  <button type="submit" class="bouton">Filtrer</button>
</form>

<?php if (!$montrees): ?>
  <div class="carte"><?= etat_vide('calendrier', $toutes ? 'Aucune période pour ces filtres' : 'Aucune période d\'activité encore', $toutes ? 'Élargissez la période, ou retirez un filtre.' : 'Une production, une résidence, une tournée : créez la première période, puis rattachez-lui ses concerts.', '<a class="bouton bouton--petit" href="' . e(url('periode', ['id' => 'nouvelle'])) . '">Nouvelle période</a>') ?></div>
<?php else: ?>
<form method="post" class="lot" id="lot-periodes" data-lot="sel[]"><?= champ_csrf() ?><input type="hidden" name="action" value="lot">
  <?php foreach (array_filter(['quand' => $quand] + $filtres, fn($v) => $v !== '') as $k => $val): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $val) ?>"><?php endforeach; ?>
  <button type="button" class="bouton bouton--petit" data-cocher="sel[]">Tout cocher</button>
  <span class="lot__compte" data-lot-compte role="status">rien de coché</span>
  <span class="lot__groupe">
    <button type="submit" name="quoi" value="valider" class="bouton bouton--petit bouton--doux" title="<?= e(PUBLICATIONS_SENS['publie']) ?>" data-plein><?= icone('publier') ?>Valider et publier</button>
    <button type="submit" name="quoi" value="embargo" class="bouton bouton--petit" title="<?= e(PUBLICATIONS_SENS['embargo']) ?>" data-plein><?= icone('embargo') ?>Mettre sous embargo</button>
    <label class="sr" for="lot-publier-le">Publication programmée, pour l'embargo (facultatif)</label><input type="datetime-local" id="lot-publier-le" name="publier_le" value="" title="Pour « Mettre sous embargo » : la date et l'heure de la publication programmée (facultatif)">
    <button type="submit" name="quoi" value="non_publier" class="bouton bouton--petit" title="<?= e(PUBLICATIONS_SENS['non_publie']) ?>" data-plein data-confirmer="Ne pas publier les périodes cochées ? Elles quitteront le site à sa prochaine publication ; rien n'est supprimé.">Ne pas publier</button>
    <button type="submit" name="quoi" value="a_valider" class="bouton bouton--petit" title="<?= e(PUBLICATIONS_SENS['a_valider']) ?>" data-plein>Remettre à valider</button>
  </span>
</form>
<?php if ($quand === 'actives'): ?>
  <?php if ($actives): ?><section class="mois"><h2>En cours et à venir</h2><?php $tableau($actives, 'periodes-actives'); ?></section><?php endif; ?>
  <?php if ($passees): ?><section class="mois"><h2>Passées</h2><?php $tableau($passees, 'periodes-passees'); ?></section><?php endif; ?>
<?php else: ?>
  <section class="mois"><?php $tableau($montrees, 'periodes-liste'); ?></section>
<?php endif; ?>
<?php endif; ?>
