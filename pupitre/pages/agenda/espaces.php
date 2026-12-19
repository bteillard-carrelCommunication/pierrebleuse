<?php
/**
 * Espaces médias (07/12/2026) : tous les concerts et leur espace de dépôt médias (la zone de dépôt du concert,
 * inclus/depot.php), pour l'équipe et pour l'agent.
 *
 * Par concert : ses dates, son titre, l'orchestre ou l'institution, la salle et la ville, l'état de l'espace (ouvert
 * jusqu'au…, fermé, aucun), le lien externe à transmettre, les documents reçus (fichiers et, depuis la 1.14, liens laissés). Gestes : copier le lien, l'ouvrir,
 * préparer le mail de transmission (la messagerie de la personne s'ouvre avec le texte de l'invitation, dans la langue
 * du contact), voir les documents, générer l'espace d'un concert qui n'en a pas, un par un ou en masse. Un concert n'a
 * jamais qu'un espace : depot_de_concert() rend celui qui existe. Filtres : période, institution, lieu, avec ou sans
 * espace, titre. Un espace ne montre au contact que sa page de dépôt (sur le domaine du site, upload/?z=… depuis la 1.12) :
 * rien de Pupitre, rien des documents d'un autre concert. Un espace fermé se rouvre (un par un ou en masse) sous un nouveau
 * lien : l'ancien ne rouvre rien.
 */

defined('PUPITRE') or exit;

$titre = 'Espaces médias';
$jour = aujourdhui();
[$saison_debut, $saison_fin] = saison();
$periodes_choix = ['prochains' => 'À venir, puis les 3 derniers mois', 'avenir' => 'À venir seulement', 'passes' => 'Passés seulement', 'saison' => 'La saison', 'tout' => 'Tous les concerts', 'dates' => 'Entre deux dates'];
$periode = array_key_exists(recu('periode'), $periodes_choix) ? recu('periode') : 'prochains';
$filtres = [
    'institution' => recu('institution'),
    'lieu' => recu('lieu'),
    'espace' => in_array(recu('espace'), ['avec', 'sans'], true) ? recu('espace') : '',
    'q' => recu('q'),
];
$dates = $periode === 'dates' ? array_filter(['du' => date_valide(recu('du')) ? recu('du') : '', 'au' => date_valide(recu('au')) ? recu('au') : '']) : [];
$ici = url('espaces', array_filter(['periode' => $periode] + $filtres + $dates, fn($v) => $v !== ''));

if (est_post()) {
    $action = recu('action');
    $cid = recu_entier('concert') ?? 0;
    $c = $cid ? bd_ligne("SELECT id, titre_en FROM concerts WHERE id = ? AND type <> 'disque'", [$cid]) : null;
    if ($c && $action === 'generer') {
        $existait = (bool) depot_de_concert($cid);
        depot_de_concert($cid, true);
        message('ok', $existait ? '« ' . $c['titre_en'] . ' » avait déjà son espace : le voici.' : 'Espace de dépôt médias généré pour « ' . $c['titre_en'] . ' ». Copiez son lien, ou préparez le mail de transmission.');
        rediriger($ici . '#e-' . $cid);
    } elseif ($c && $action === 'rouvrir' && ($z = depot_de_concert($cid)) && !depot_ouvert($z)) {
        depot_rouvrir($z);
        journaliser('modification', 'depot', $cid, $c['titre_en'] . ' : zone de dépôt', ['etat' => 'fermée'], ['etat' => 'ouverte, nouveau lien']);
        message('ok', 'Espace de « ' . $c['titre_en'] . ' » rouvert, sous un nouveau lien : copiez-le, ou préparez le mail de transmission.');
        rediriger($ici . '#e-' . $cid);
    } elseif ($action === 'lot' && recu('quoi') === 'rouvrir') {
        // en masse : chaque espace coché qui est fermé (ou échu) rouvre, sous un nouveau lien
        $n = 0;
        foreach (array_slice(array_unique(array_map('intval', is_array($_POST['sel'] ?? null) ? $_POST['sel'] : [])), 0, 300) as $x) {
            $titre_x = $x ? bd_valeur("SELECT titre_en FROM concerts WHERE id = ? AND type <> 'disque'", [$x]) : null;
            if ($titre_x === null || !($z = depot_de_concert($x)) || depot_ouvert($z)) continue;
            depot_rouvrir($z);
            journaliser('modification', 'depot', $x, $titre_x . ' : zone de dépôt', ['etat' => 'fermée'], ['etat' => 'ouverte, nouveau lien']);
            $n++;
        }
        message($n ? 'ok' : 'alerte', $n ? pluriel($n, 'espace rouvert', 'espaces rouverts') . ', sous un nouveau lien : transmettez-les.' : 'Rien à rouvrir : les concerts cochés n\'ont pas d\'espace fermé, ou rien n\'était coché.');
    } elseif ($action === 'lot' && recu('quoi') === 'generer') {
        // en masse : un espace pour chaque concert coché qui n'en a pas encore
        $n = 0;
        foreach (array_slice(array_unique(array_map('intval', is_array($_POST['sel'] ?? null) ? $_POST['sel'] : [])), 0, 300) as $x) {
            if (!$x || !bd_valeur("SELECT id FROM concerts WHERE id = ? AND type <> 'disque'", [$x]) || depot_de_concert($x)) continue;
            depot_de_concert($x, true);
            $n++;
        }
        message($n ? 'ok' : 'alerte', $n ? pluriel($n, 'espace de dépôt médias généré', 'espaces de dépôt médias générés') . '.' : 'Rien à générer : les concerts cochés ont déjà leur espace, ou rien n\'était coché.');
    }
    rediriger($ici);
}

$criteres = $filtres;
if ($periode === 'prochains') { $criteres['du'] = date('Y-m-d', strtotime($jour . ' -3 months')); $criteres['proches'] = true; }
elseif ($periode === 'avenir') $criteres['du'] = $jour;
elseif ($periode === 'passes') $criteres['au'] = ajouter_jours($jour, -1);
elseif ($periode === 'saison') { $criteres['du'] = $saison_debut; $criteres['au'] = $saison_fin; }
elseif ($periode === 'dates') $criteres += $dates;
elseif ($periode === 'tout') $criteres['proches'] = true;
$lignes = depots_espaces($criteres);
$avec = count(array_filter($lignes, fn($l) => $l['depot_id']));
$sans = count($lignes) - $avec;
$fermes = count(array_filter($lignes, fn($l) => $l['depot_id'] && !depot_ouvert(['ferme' => $l['ferme'], 'expire_le' => $l['expire_le']])));
$cochable = $sans || $fermes;
$nouveaux = array_sum(array_map(fn($l) => (int) $l['nouveaux'], $lignes));
$nouveaux_liens = array_sum(array_map(fn($l) => (int) $l['liens_nouveaux'], $lignes));       // 1.14 : les liens laissés dans les zones
$retour_fiche = fn(array $l) => url('concert', ['id' => $l['id']]);
?>
<div class="titre">
  <h1>Espaces médias</h1>
  <span class="titre__suite"><?= e(pluriel(count($lignes), 'concert', 'concerts')) ?> · <?= $avec ?> avec espace, <?= $sans ?> sans<?php if ($nouveaux): ?> · <span class="puce puce--accent"><?= e(pluriel($nouveaux, 'nouveau fichier', 'nouveaux fichiers')) ?></span><?php endif; ?><?php if ($nouveaux_liens): ?> · <span class="puce puce--accent"><?= e(pluriel($nouveaux_liens, 'nouveau lien', 'nouveaux liens')) ?></span><?php endif; ?></span>
  <div class="titre__actions">
    <?php if (peut('communication')): ?><a class="bouton" href="<?= e(url('depots')) ?>"><?= icone('medias') ?>Images des concerts</a><?php endif; ?>
    <a class="bouton" href="<?= e(url('agenda')) ?>"><?= icone('concerts') ?>Concerts</a>
  </div>
</div>
<p class="intro">Chaque concert peut avoir son espace de dépôt médias : une adresse externe, sans compte, où l'organisateur dépose photos et courtes vidéos. L'espace ne montre que sa page de dépôt : rien de Pupitre, rien d'un autre concert. Copiez le lien, ou « Préparer le mail » ouvre votre messagerie avec le texte de transmission prêt, dans la langue du contact : adressé au contact communication de l'orchestre ou, à défaut, aux agents.</p>

<form method="get" class="filtres">
  <input type="hidden" name="page" value="espaces">
  <?= champ_choix('periode', 'Période', $periodes_choix, $periode) ?>
  <?php if ($periode === 'dates'): ?>
    <?= champ('du', 'Du', recu('du'), ['type' => 'date']) ?>
    <?= champ('au', 'Au', recu('au'), ['type' => 'date']) ?>
  <?php endif; ?>
  <?= champ('institution', 'Institution, orchestre', $filtres['institution'], ['type' => 'search', 'indication' => 'orchestre, ensemble, maison']) ?>
  <?= champ('lieu', 'Lieu', $filtres['lieu'], ['type' => 'search', 'indication' => 'salle, ville']) ?>
  <?= champ_choix('espace', 'Espace', ['avec' => 'Avec espace', 'sans' => 'Sans espace'], $filtres['espace'], ['vide' => 'Tous']) ?>
  <?= champ('q', 'Titre', $filtres['q'], ['type' => 'search', 'indication' => 'titre du concert']) ?>
  <button type="submit" class="bouton">Filtrer</button>
</form>

<?php if (!$lignes): ?>
  <div class="carte"><?= etat_vide('depot', 'Aucun concert pour ces filtres', 'Élargissez la période, ou retirez un filtre.') ?></div>
<?php else: ?>
<?php if ($cochable): ?>
<form method="post" class="lot" id="lot-espaces" data-lot="sel[]"><?= champ_csrf() ?><input type="hidden" name="action" value="lot">
  <button type="button" class="bouton bouton--petit" data-cocher="sel[]">Tout cocher</button>
  <span class="lot__compte" data-lot-compte role="status">rien de coché</span>
  <span class="lot__groupe"><?php if ($sans): ?><button type="submit" name="quoi" value="generer" class="bouton bouton--petit bouton--doux" data-plein><?= icone('depot') ?>Générer les espaces manquants</button><?php endif; ?>
    <?php if ($fermes): ?><button type="submit" name="quoi" value="rouvrir" class="bouton bouton--petit" data-plein data-confirmer="Rouvrir les espaces fermés cochés ? Chacun reçoit un nouveau lien, à transmettre : l'ancien ne rouvre rien.">Rouvrir les espaces fermés</button><?php endif; ?></span>
</form>
<p class="aide aide--haut">Cochez des concerts sans espace, puis « Générer les espaces manquants » : un concert qui a déjà son espace n'en reçoit jamais un second.<?= $fermes ? ' Cochez des espaces fermés, puis « Rouvrir les espaces fermés » : chacun rouvre sous un nouveau lien.' : '' ?></p>
<?php endif; ?>
<div class="defile defile--pile-large"><table class="tableau tableau--espaces<?= $cochable ? ' tableau--cochable' : '' ?>" role="table">
  <thead role="rowgroup"><tr role="row">
    <?php if ($cochable): ?><th role="columnheader" class="tableau__case"><span class="sr">Cocher</span></th><?php endif; ?>
    <th role="columnheader" class="tableau__col-dates">Dates</th><th role="columnheader">Concert, orchestre, lieu</th><th role="columnheader" class="tableau__col-espace">Espace</th><th role="columnheader" class="tableau__col-lien">Lien externe et documents</th>
  </tr></thead>
  <tbody role="rowgroup">
  <?php foreach ($lignes as $l): $z = $l['depot_id'] ? ['id' => $l['depot_id'], 'jeton' => $l['jeton'], 'expire_le' => $l['expire_le'], 'ferme' => $l['ferme']] : null; $ouvert = $z && depot_ouvert($z); $destinataires = depot_destinataires($l); $contact = (bool) $destinataires; ?>
    <tr role="row" id="e-<?= (int) $l['id'] ?>"<?= $l['premiere'] && $l['premiere'] < $jour ? ' class="passee"' : '' ?>>
      <?php if ($cochable): ?><td role="cell" class="tableau__case"><?php if (!$z || !$ouvert): ?><input type="checkbox" form="lot-espaces" name="sel[]" value="<?= (int) $l['id'] ?>" aria-label="Cocher <?= e($l['titre_en']) ?>"><?php endif; ?></td><?php endif; ?>
      <td role="cell" class="date"><?php if ($l['premiere']): ?><strong><?= e(date_fr($l['premiere'], false, false)) ?></strong><?php if ($l['derniere'] && $l['derniere'] !== $l['premiere']): ?><br><span class="discret">au <?= e(date_fr($l['derniere'], false, false)) ?></span><?php endif; ?><br><span class="discret"><?= e(substr($l['premiere'], 0, 4)) ?></span><?php else: ?><span class="discret">sans date</span><?php endif; ?></td>
      <th scope="row" role="rowheader"><a href="<?= e($retour_fiche($l)) ?>"><?= e($l['titre_en']) ?></a>
        <?php if ($l['publication'] !== 'publie'): ?> <?= etiquette_publication($l['publication']) ?><?php endif; ?>
        <?php /* l'orchestre, puis la salle et la ville, sous le titre : une colonne de moins, le tableau tient à 1440 px */ ?>
        <?php if ($l['ensemble_en'] !== ''): ?><br><span class="discret"><?= e($l['ensemble_en']) ?></span><?php endif; ?>
        <?php $lieu = implode(', ', array_filter([$l['salle_en'], $l['ville_en']], 'strlen')); if ($lieu !== ''): ?><br><span class="discret"><?= e($lieu) ?></span><?php endif; ?></th>
      <td role="cell" class="tableau__espace">
        <?php if (!$z): ?><span class="puce">aucun espace</span>
          <form method="post" class="item__actions"><?= champ_csrf() ?><input type="hidden" name="action" value="generer"><input type="hidden" name="concert" value="<?= (int) $l['id'] ?>"><button type="submit" class="bouton bouton--petit bouton--doux"><?= icone('depot') ?>Générer</button></form>
        <?php else: ?>
          <?= $ouvert ? '<span class="puce puce--ok">ouvert jusqu\'au ' . e(date_fr(substr((string) $l['expire_le'], 0, 10), false, false)) . '</span>' : '<span class="puce puce--alerte">fermé</span>' ?>
          <?php if (!$ouvert): ?><form method="post" class="item__actions"><?= champ_csrf() ?><input type="hidden" name="action" value="rouvrir"><input type="hidden" name="concert" value="<?= (int) $l['id'] ?>"><button type="submit" class="bouton bouton--petit" title="L'espace rouvre sous un nouveau lien, à transmettre">Rouvrir</button></form><?php endif; ?>
          <?php if ((int) $l['nouveaux']): ?> <span class="puce puce--accent"><?= e(pluriel((int) $l['nouveaux'], 'nouveau fichier', 'nouveaux fichiers')) ?></span><?php endif; ?>
          <?php if ((int) $l['liens_nouveaux']): ?> <span class="puce puce--accent"><?= e(pluriel((int) $l['liens_nouveaux'], 'nouveau lien', 'nouveaux liens')) ?></span><?php endif; ?>
          <br><span class="discret"><?= $l['invite_le'] ? 'invité le ' . e(date_fr(substr($l['invite_le'], 0, 10), false, false)) : ($contact ? 'pas encore invité' . (depot_aux_agents($destinataires) ? ' (agents)' : '') : 'sans contact com.') ?><?= $l['ouvert_le'] ? ' · visité' : '' ?></span>
        <?php endif; ?>
      </td>
      <td role="cell">
        <?php if ($z): $adresse = depot_adresse($z); ?>
          <label class="sr" for="lien-<?= (int) $l['id'] ?>">Lien externe de l'espace</label><input type="text" id="lien-<?= (int) $l['id'] ?>" class="champ--lien" value="<?= e($adresse) ?>" readonly>
          <div class="actions actions--serrees">
            <button type="button" class="bouton bouton--petit" data-copier="#lien-<?= (int) $l['id'] ?>" data-copie="Lien copié"><?= icone('copier') ?>Copier</button>
            <a class="bouton bouton--petit" href="<?= e($adresse) ?>" target="_blank" rel="noopener"><?= icone('externe') ?>Ouvrir</a>
            <?php if ($contact): ?>
              <a class="bouton bouton--petit" href="<?= e(depot_mailto($l, $z)) ?>" title="Votre messagerie s'ouvre avec le mail de transmission, <?= e(depot_a_qui($destinataires)) ?>"><?= icone('envoyer') ?>Préparer le mail</a>
            <?php else: ?>
              <a class="bouton bouton--petit" href="<?= e($retour_fiche($l)) ?>#contact-com" title="Pas de contact communication sur la fiche, ni d'agent pour le remplacer : à renseigner pour préparer le mail"><?= icone('envoyer') ?>Contact à saisir</a>
            <?php endif; ?>
            <?php if ((int) $l['fichiers'] || (int) $l['liens']): ?><a class="bouton bouton--petit<?= (int) $l['nouveaux'] || (int) $l['liens_nouveaux'] ? ' bouton--doux' : '' ?>" href="<?= e(url('depot', ['concert' => $l['id']])) ?>"><?= icone('medias') ?><?= e(implode(' · ', array_filter([(int) $l['fichiers'] ? pluriel((int) $l['fichiers'], 'document', 'documents') : '', (int) $l['liens'] ? pluriel((int) $l['liens'], 'lien', 'liens') : '']))) ?></a><?php else: ?><span class="discret">aucun document</span><?php endif; ?>
          </div>
        <?php else: ?><span class="discret">—</span><?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
