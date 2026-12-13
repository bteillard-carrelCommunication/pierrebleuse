<?php
/**
 * Concerts : la collection, date par date, par mois ; filtres par statut, maison et période.
 * Les sorties d'album, qui sont des dates de l'agenda de l'agence, n'y figurent pas : elles se lisent sous « Albums ».
 *
 * (03/12/2026) À l'ouverture, les PROCHAINS concerts d'abord (de la date la plus proche à la plus lointaine) ; à leur suite,
 * « Les concerts passés » des trois derniers mois, du plus récent au plus ancien ; puis « Voir tous les concerts », qui
 * montre tout dans le même ordre : à venir, puis passés. Les autres périodes (saison, entre deux dates…) restent
 * chronologiques.
 *
 * En masse (05/12/2026) : chaque ligne a sa case, reliée au formulaire « lot-concerts » (attribut form). « Enrichir avec l'IA »
 * demande, pour chaque concert coché, la recherche d'informations de sa fiche (inclus/ia_objets.php : une tâche de fond
 * « objet_infos » par concert, la même que le bouton de la fiche). Rien n'entre dans une fiche : les trouvailles attendent, sur
 * chaque fiche, d'être reprises ou écartées ; la liste les signale par une puce. Sont laissés de côté : une fiche déjà complète,
 * une fiche dont des infos attendent déjà d'être relues (une nouvelle recherche les remplacerait), une recherche déjà demandée.
 * Au plus CONCERTS_INFOS_LOT concerts par envoi : chaque recherche lit le web (jusqu'à six recherches), ce qui a un coût, et
 * un passage des tâches de fond mène dix tâches. Si des recherches attendent encore sans que rien ne tourne (poste sans cron,
 * file chargée), l'ouverture de la liste relance les tâches de fond : recharger la page suffit à les faire repartir.
 *
 * Publication (07/12/2026). En masse : « Valider et publier », « Mettre sous embargo » (avec une échéance facultative), « Ne pas
 * publier », « Remettre à valider » (publication_changer, un concert coché à plusieurs dates n'est traité qu'une fois). Ces
 * gestes valent pour qui a le droit « agenda » (un agent compris) ; « Enrichir avec l'IA » demande le droit « contenus ».
 *
 * UN SEUL STATUT (13/12/2026) : la colonne « Statut » montre le statut du concert, le seul que l'on règle ; il vaut pour
 * toutes ses dates. Une date porte seulement, à sa suite, « date masquée » ou « date annulée » (etiquette_date). Un seul filtre
 * « Statut » (l'ancien « Statut des dates » a disparu avec le statut des dates). Un geste compte comme fait dès qu'il change
 * quelque chose au concert ou à ses dates (concert_empreinte).
 */

defined('PUPITRE') or exit;

$titre = 'Concerts';
[$saison_debut, $saison_fin] = saison();
$jour = aujourdhui();
const CONCERTS_PASSES_MOIS = 3;      // « Les concerts passés » de la vue d'ouverture : les trois derniers mois
const CONCERTS_INFOS_LOT = 8;        // « Enrichir avec l'IA » : au plus tant de concerts par envoi (un passage des tâches de fond en mène dix)

/** Les concerts dont une recherche d'infos par l'IA est demandée et pas finie : [concert_id => true]. */
$recherches_en_cours = function (): array {
    $l = [];
    foreach (bd_colonne("SELECT charge FROM taches WHERE type = 'objet_infos' AND statut IN ('en_attente', 'en_cours')") as $charge) {
        $c = json_decode((string) $charge, true);
        if (($c['objet'] ?? '') === 'concert' && !empty($c['id'])) $l[(int) $c['id']] = true;
    }
    return $l;
};
/** Les concerts dont des infos trouvées par l'IA attendent d'être relues : [concert_id => nombre]. */
$infos_a_relire = function (): array {
    $l = [];
    foreach (bd_lignes("SELECT objet_id, COUNT(*) AS n FROM propositions_ia WHERE objet = 'concert' AND etat = 'propose' GROUP BY objet_id") as $x) $l[(int) $x['objet_id']] = (int) $x['n'];
    return $l;
};

$gestes_publication = ['valider' => 'publie', 'embargo' => 'embargo', 'non_publier' => 'non_publie', 'a_valider' => 'a_valider'];
if (est_post() && recu('action') === 'lot' && isset($gestes_publication[recu('quoi')])) {
    // en masse : le statut de publication des concerts cochés
    $ici = url('agenda', array_filter(['periode' => recu('periode'), 'publication' => recu('publication'), 'maison' => recu('maison'), 'q' => recu('q'), 'du' => recu('du'), 'au' => recu('au')], fn($v) => $v !== null && $v !== ''));
    $coches = array_values(array_unique(array_filter(array_map('intval', is_array($_POST['sel'] ?? null) ? $_POST['sel'] : []))));
    if (!$coches) { message('alerte', 'Cochez au moins un concert.'); rediriger($ici); }
    $vers = $gestes_publication[recu('quoi')];
    $champs = $vers === 'embargo' ? ['publier_le' => recu('publier_le')] : [];
    $faits = 0;
    $soucis = [];
    foreach (array_slice($coches, 0, 300) as $cid) {
        $avant = concert_empreinte($cid);
        if ($avant === null) continue;
        $e = publication_changer('concerts', $cid, $vers, $champs);
        if ($e !== null) { $soucis[$e] = true; break; }        // la même erreur (une date illisible) vaudrait pour tous : on s'arrête
        if (concert_empreinte($cid) !== $avant) $faits++;
    }
    foreach (array_keys($soucis) as $e) message('erreur', $e);
    if ($faits) message('ok', pluriel($faits, 'concert', 'concerts') . ' : ' . match ($vers) {
        'publie' => 'validé' . ($faits > 1 ? 's' : '') . ' et publié' . ($faits > 1 ? 's' : '') . '. ' . ($faits > 1 ? 'Ils sortiront' : 'Il sortira') . ' sur le site, avec ' . ($faits > 1 ? 'leurs' : 'ses') . ' dates affichées, à la prochaine publication du site.',
        'embargo' => 'sous embargo' . (publier_le_lire(recu('publier_le')) ? ', publication programmée le ' . horodatage_fr((string) publier_le_lire(recu('publier_le'))) : ', sans échéance') . '.',
        'non_publie' => 'non publié' . ($faits > 1 ? 's' : '') . '. Rien n\'est supprimé.',
        default => 'remis « à valider ».',
    });
    elseif (!$soucis) message('alerte', 'Rien à changer : les concerts cochés avaient déjà ce statut.');
    rediriger($ici);
}
if (est_post() && recu('action') === 'lot' && recu('quoi') === 'infos') {
    if (!peut('contenus')) afficher_refus();
    $ici = url('agenda', array_filter(['periode' => recu('periode'), 'publication' => recu('publication'), 'maison' => recu('maison'), 'q' => recu('q'), 'du' => recu('du'), 'au' => recu('au')], fn($v) => $v !== null && $v !== ''));
    $coches = array_values(array_unique(array_filter(array_map('intval', is_array($_POST['sel'] ?? null) ? $_POST['sel'] : []))));
    if (!$coches) { message('alerte', 'Cochez au moins un concert.'); rediriger($ici); }
    if (!ia_configuree()) { message('erreur', 'L\'IA n\'est pas configurée (ANTHROPIC_API_KEY dans pupitre/.env).'); rediriger($ici); }
    $en_cours = $recherches_en_cours();
    $a_relire = $infos_a_relire();
    $lancees = 0;
    $restent = 0;
    $cote = ['completes' => 0, 'a_relire' => 0, 'en_cours' => 0];
    foreach ($coches as $cid) {
        $f = infos_fiche('concert', $cid);
        if (!$f || ($f['type'] ?? '') === 'disque') continue;
        if (isset($en_cours[$cid])) { $cote['en_cours']++; continue; }
        if (isset($a_relire[$cid])) { $cote['a_relire']++; continue; }
        if (!infos_a_chercher(infos_manques('concert', $f))) { $cote['completes']++; continue; }
        if ($lancees >= CONCERTS_INFOS_LOT) { $restent++; continue; }
        tache_creer('objet_infos', ['objet' => 'concert', 'id' => $cid]);
        $lancees++;
    }
    if ($lancees) {
        $en_fond = taches_lancer_en_fond();
        journaliser('creation', 'concert', null, 'Recherche d\'infos par l\'IA demandée en masse : ' . pluriel($lancees, 'concert', 'concerts'));
        message('ok', 'Recherche de l\'IA demandée pour ' . pluriel($lancees, 'concert', 'concerts') . '. Rien n\'entre dans une fiche : ce que l\'IA trouve attendra sur chaque fiche (puce « infos de l\'IA à relire »), à reprendre ou à écarter. Comptez une à deux minutes par concert.');
        if (!$en_fond) message('alerte', 'Les recherches attendent le prochain passage des tâches de fond (cron).');
    }
    $dits = array_filter([
        $cote['completes'] ? pluriel($cote['completes'], 'fiche déjà complète', 'fiches déjà complètes') : '',
        $cote['a_relire'] ? pluriel($cote['a_relire'], 'fiche dont des infos attendent déjà d\'être relues', 'fiches dont des infos attendent déjà d\'être relues') : '',
        $cote['en_cours'] ? pluriel($cote['en_cours'], 'recherche déjà demandée', 'recherches déjà demandées') : '',
    ]);
    if ($dits) message('alerte', 'Laissé de côté : ' . implode(' ; ', $dits) . '.');
    if ($restent) message('alerte', pluriel($restent, 'concert n\'a pas été pris', 'concerts n\'ont pas été pris') . ' : au plus ' . CONCERTS_INFOS_LOT . ' par envoi. Recochez-les quand ces recherches seront finies.');
    if (!$lancees && !$dits && !$restent) message('alerte', 'Aucun des concerts cochés n\'a pu être pris.');
    rediriger($ici);
}
$periodes = ['prochains' => 'À venir, puis les ' . CONCERTS_PASSES_MOIS . ' derniers mois', 'avenir' => 'À venir seulement', 'passees' => 'Passés seulement', 'saison' => 'La saison', 'tout' => 'Tous les concerts', 'dates' => 'Entre deux dates'];
$periode = array_key_exists(recu('periode'), $periodes) ? recu('periode') : 'prochains';
$deux_temps = in_array($periode, ['prochains', 'tout'], true);      // à venir d'abord, puis les passés
$filtres = [
    'publication' => array_key_exists(recu('publication'), PUBLICATIONS) ? recu('publication') : '',
    'maison' => recu_entier('maison'),
    'q' => recu('q'),
];
if ($periode === 'prochains') $filtres['du'] = date('Y-m-d', strtotime($jour . ' -' . CONCERTS_PASSES_MOIS . ' months'));
elseif ($periode === 'saison') { $filtres['du'] = $saison_debut; $filtres['au'] = $saison_fin; }
elseif ($periode === 'avenir') $filtres['du'] = $jour;
elseif ($periode === 'passees') $filtres['au'] = ajouter_jours($jour, -1);
elseif ($periode === 'dates') {
    if (date_valide(recu('du'))) $filtres['du'] = recu('du');
    if (date_valide(recu('au'))) $filtres['au'] = recu('au');
}
$reps = agenda_representations($filtres + ['type_sauf' => 'disque']);
$sorties = (int) bd_valeur("SELECT COUNT(*) FROM representations r JOIN concerts c ON c.id = r.concert_id WHERE c.type = 'disque'");
$maisons = [];
foreach (bd_lignes('SELECT * FROM maisons ORDER BY ordre, id') as $m) $maisons[(int) $m['id']] = $m['nom_en'];
$grouper = function (array $lignes): array { $m = []; foreach ($lignes as $r) $m[substr($r['date'], 0, 7)][] = $r; return $m; };
$a_venir = array_values(array_filter($reps, fn($r) => $r['date'] >= $jour));
$passes = array_reverse(array_values(array_filter($reps, fn($r) => $r['date'] < $jour)));      // du plus récent au plus ancien
$par_mois = $deux_temps ? $grouper($a_venir) : $grouper($reps);
$passes_par_mois = $deux_temps ? $grouper($passes) : [];
$filtres_actifs = array_filter(['publication' => $filtres['publication'], 'maison' => $filtres['maison'], 'q' => $filtres['q']]);
// le décompte du titre : les dates par statut de leur concert, dans l'ordre des statuts ; chaque chiffre est un lien qui filtre
$compte_statuts = array_count_values(array_column($reps, 'publication'));
$decompte = [];
foreach (array_keys(PUBLICATIONS) as $s) if (!empty($compte_statuts[$s])) $decompte[$s] = $compte_statuts[$s];
$masquees = count(array_filter($reps, 'date_masquee'));
$a_valider_total = (int) bd_valeur("SELECT COUNT(*) FROM concerts WHERE publication = 'a_valider' AND type <> 'disque'");
$en_cours = $recherches_en_cours();
$a_relire = $infos_a_relire();
// des recherches attendent depuis plus d'une demi-minute et rien ne tourne : on relance les tâches de fond
if ($en_cours && !est_post() && !(int) bd_valeur("SELECT COUNT(*) FROM taches WHERE statut = 'en_cours'")
    && (int) bd_valeur("SELECT COUNT(*) FROM taches WHERE type = 'objet_infos' AND statut = 'en_attente' AND cree_le < ?", [date('Y-m-d H:i:s', time() - 30)])) taches_lancer_en_fond();
?>
<div class="titre">
  <h1>Concerts</h1>
  <span class="titre__suite"><?= e(pluriel(count($reps), 'représentation', 'représentations')) ?><?php foreach ($decompte as $s => $n): ?> · <a class="titre__filtre" href="<?= e(url('agenda', ['periode' => $periode, 'publication' => $s] + $filtres_actifs + ($periode === 'dates' ? array_filter(['du' => recu('du'), 'au' => recu('au')]) : []))) ?>" title="<?= e(PUBLICATIONS_SENS[$s]) ?>"><?= e(mb_strtolower(PUBLICATIONS[$s])) ?> : <?= (int) $n ?></a><?php endforeach; ?><?= $masquees ? ' · ' . e(pluriel($masquees, 'date masquée', 'dates masquées')) : '' ?></span>
  <div class="titre__actions">
    <?php if (peut('import')): ?><a class="bouton" href="<?= e(url('imports')) ?>"><?= icone('import') ?>Importer l'agenda de l'agence</a><?php endif; ?>
    <a class="bouton bouton--plein" href="<?= e(url('concert', ['id' => 'nouveau'])) ?>"><?= icone('plus') ?>Nouveau concert</a>
  </div>
</div>

<?php if ($sorties && peut('contenus')): ?><p class="aide">Les sorties d'album ne sont pas des concerts : elles se lisent, avec chaque album, sous <a href="<?= e(url('disques')) ?>">« Albums »</a>.</p><?php endif; ?>
<?php if ($a_valider_total && $filtres['publication'] !== 'a_valider'): ?><p class="encart"><?= icone('coche') ?><span><strong><?= e(pluriel($a_valider_total, 'concert attend', 'concerts attendent')) ?> une validation</strong> avant de pouvoir paraître sur le site. <a href="<?= e(url('agenda', ['periode' => 'tout', 'publication' => 'a_valider'])) ?>">Les voir</a>, puis cocher et « Valider et publier ».</span></p><?php endif; ?>

<form method="get" class="filtres">
  <input type="hidden" name="page" value="agenda">
  <?= champ_choix('periode', 'Période', $periodes, $periode) ?>
  <?php if ($periode === 'dates'): ?>
    <?= champ('du', 'Du', recu('du'), ['type' => 'date']) ?>
    <?= champ('au', 'Au', recu('au'), ['type' => 'date']) ?>
  <?php endif; ?>
  <?= champ_choix('publication', 'Statut', PUBLICATIONS, $filtres['publication'], ['vide' => 'Tous']) ?>
  <?= champ_choix('maison', 'Maison', $maisons, $filtres['maison'], ['vide' => 'Toutes']) ?>
  <?= champ('q', 'Chercher', $filtres['q'], ['type' => 'search', 'indication' => 'titre, ensemble, ville']) ?>
  <button type="submit" class="bouton">Filtrer</button>
</form>

<?php if (!$reps): ?>
  <div class="carte"><?= etat_vide('concerts', 'Aucune représentation pour ces filtres', 'Élargissez la période, ou retirez un filtre.') ?></div>
<?php endif; ?>

<?php if ($reps): ?>
<?php /* en masse : les cases des lignes sont reliées à ce formulaire par leur attribut form */ ?>
<form method="post" class="lot" id="lot-concerts" data-lot="sel[]"><?= champ_csrf() ?><input type="hidden" name="action" value="lot">
  <?php foreach (['periode' => $periode] + $filtres_actifs + ($periode === 'dates' ? array_filter(['du' => recu('du'), 'au' => recu('au')]) : []) as $k => $val): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $val) ?>"><?php endforeach; ?>
  <button type="button" class="bouton bouton--petit" data-cocher="sel[]">Tout cocher</button>
  <span class="lot__compte" data-lot-compte role="status">rien de coché</span>
  <span class="lot__groupe">
    <button type="submit" name="quoi" value="valider" class="bouton bouton--petit bouton--doux" title="<?= e(PUBLICATIONS_SENS['publie']) ?>" data-plein><?= icone('publier') ?>Valider et publier</button>
    <button type="submit" name="quoi" value="embargo" class="bouton bouton--petit" title="<?= e(PUBLICATIONS_SENS['embargo']) ?>" data-plein><?= icone('embargo') ?>Mettre sous embargo</button>
    <label class="sr" for="lot-publier-le">Publication programmée, pour l'embargo (facultatif)</label><input type="datetime-local" id="lot-publier-le" name="publier_le" value="" title="Pour « Mettre sous embargo » : la date et l'heure de la publication programmée (facultatif)">
    <button type="submit" name="quoi" value="non_publier" class="bouton bouton--petit" title="<?= e(PUBLICATIONS_SENS['non_publie']) ?>" data-plein data-confirmer="Ne pas publier les concerts cochés ? Ils quitteront le site à sa prochaine publication ; rien n'est supprimé.">Ne pas publier</button>
    <button type="submit" name="quoi" value="a_valider" class="bouton bouton--petit" title="<?= e(PUBLICATIONS_SENS['a_valider']) ?>" data-plein>Remettre à valider</button>
  </span>
  <?php if (peut('contenus')): ?><span class="lot__groupe"><button type="submit" name="quoi" value="infos" class="bouton bouton--petit"<?= ia_configuree() ? '' : ' disabled title="L\'IA n\'est pas configurée"' ?> data-plein data-confirmer="Lancer la recherche de l'IA pour les concerts cochés ? Chaque recherche lit le web : au plus <?= CONCERTS_INFOS_LOT ?> concerts par envoi."><?= icone('ia') ?>Enrichir avec l'IA</button></span><?php endif; ?>
</form>
<p class="aide aide--haut">Le statut est celui du concert : il vaut pour toutes ses dates. Cochez des concerts, puis un geste : « Valider et publier » les fait paraître sur le site, avec leurs dates affichées, à la prochaine publication du site ; « Mettre sous embargo » les retient, jusqu'à la date programmée si vous en donnez une ; « Ne pas publier » les masque sans rien supprimer. Une date se masque ou s'affiche sur la fiche du concert.<?php if (peut('contenus')): ?> « Enrichir avec l'IA » cherche sur le web ce qui manque à chaque fiche cochée (salle, ville, heures, programme, solistes, billetterie, description), sans rien modifier : ce qu'elle trouve attend sur la fiche du concert.<?php endif; ?><?php if ($en_cours): ?> <strong role="status"><?= e(pluriel(count($en_cours), 'recherche est en cours', 'recherches sont en cours')) ?></strong> : rechargez la page pour voir où elles en sont.<?php endif; ?></p>
<?php endif; ?>

<?php
/** Un mois de la liste : son titre et le tableau de ses dates. */
$mois_afficher = function (string $mois, array $lignes) use ($jour, $maisons, $en_cours, $a_relire): void { ?>
<section class="mois">
  <h2><?= e(mois_fr($mois)) ?></h2>
  <div class="defile defile--pile-large"><table class="tableau tableau--agenda tableau--cochable" role="table">
    <thead role="rowgroup"><tr role="row"><th role="columnheader" class="tableau__case"><span class="sr">Cocher</span></th><th role="columnheader">Date</th><th role="columnheader">Heure</th><th role="columnheader">Concert</th><th role="columnheader">Lieu</th><th role="columnheader">Maison</th><th role="columnheader">Statut</th></tr></thead>
    <tbody role="rowgroup">
    <?php foreach ($lignes as $r): ?>
      <tr role="row" data-date="<?= e($r['date']) ?>"<?= $r['date'] < $jour ? ' class="passee"' : '' ?>>
        <td role="cell" class="tableau__case"><input type="checkbox" form="lot-concerts" name="sel[]" value="<?= (int) $r['concert_id'] ?>" aria-label="Cocher <?= e($r['titre_en']) ?>, <?= e(date_fr($r['date'], false, false)) ?>"></td>
        <td role="cell" class="date"><strong><?= e(date_fr($r['date'], false, false)) ?></strong><br><span class="discret"><?= e(JOURS_FR[(int) date('w', strtotime($r['date'] . ' 12:00'))]) ?></span></td>
        <td role="cell" class="nombre"><?= e(heure_fr($r['heure'])) ?: '<span class="discret">—</span>' ?></td>
        <th scope="row" role="rowheader">
          <a href="<?= e(url('concert', ['id' => $r['concert_id']])) ?>"><?= e($r['titre_en']) ?></a>
          <?php if ($r['type'] !== 'concert'): ?> <span class="puce"<?= $r['type'] === 'tournee' ? ' title="Plusieurs dates dans des villes différentes : Pupitre y voit une tournée."' : '' ?>><?= e(TYPES_CONCERT[$r['type']] ?? $r['type']) ?></span><?php endif; ?>
          <?php if ($r['temps_fort']): ?> <span class="puce puce--accent">à la une</span><?php endif; ?>
          <?php if (isset($a_relire[(int) $r['concert_id']])): ?> <a class="puce puce--accent" href="<?= e(url('concert', ['id' => $r['concert_id']])) ?>#infos-ia" title="<?= e(pluriel($a_relire[(int) $r['concert_id']], 'information trouvée', 'informations trouvées')) ?> par l'IA : à reprendre ou à écarter sur la fiche">infos de l'IA à relire</a><?php endif; ?>
          <?php if (isset($en_cours[(int) $r['concert_id']])): ?> <span class="puce">recherche de l'IA en cours</span><?php endif; ?>
          <?php if ($r['ensemble_en'] !== '' && stripos($r['titre_en'], $r['ensemble_en']) === false): ?><br><span class="discret"><?= e($r['ensemble_en']) ?></span><?php endif; ?>
        </th>
        <td role="cell"><?= e(implode(', ', array_filter([$r['lieu_ville'], $r['lieu_pays']], 'strlen'))) ?><?php if ($r['lieu_salle'] !== ''): ?><br><span class="discret"><?= e($r['lieu_salle']) ?></span><?php endif; ?></td>
        <td role="cell" class="discret"><?= e($maisons[(int) $r['maison_id']] ?? '') ?></td>
        <td role="cell" data-statut="<?= e($r['publication']) ?>"><?= etiquette_publication((string) $r['publication'], $r['publier_le']) ?><?php if (($marque = etiquette_date($r)) !== ''): ?><br><?= $marque ?><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php };

if ($deux_temps && $reps && !$a_venir): ?>
  <div class="carte"><?= etat_vide('concerts', 'Aucun concert à venir' . ($filtres_actifs ? ' pour ces filtres' : ''), 'Les concerts passés sont ci-dessous.') ?></div>
<?php endif;
foreach ($par_mois as $mois => $lignes) $mois_afficher($mois, $lignes);

if ($deux_temps): ?>
  <?php if ($passes_par_mois): ?>
  <div class="titre titre--section" id="passes">
    <h2>Les concerts passés</h2>
    <span class="titre__suite"><?= $periode === 'prochains' ? 'les ' . CONCERTS_PASSES_MOIS . ' derniers mois' : 'tous' ?> · <?= e(pluriel(count($passes), 'représentation', 'représentations')) ?>, du plus récent au plus ancien</span>
  </div>
  <?php foreach ($passes_par_mois as $mois => $lignes) $mois_afficher($mois, $lignes); ?>
  <?php elseif ($periode === 'prochains' && $reps): ?>
  <p class="aide" id="passes">Aucun concert passé dans les <?= CONCERTS_PASSES_MOIS ?> derniers mois<?= $filtres_actifs ? ' pour ces filtres' : '' ?>.</p>
  <?php endif; ?>
  <?php if ($periode === 'prochains'): ?>
  <p class="actions actions--bas actions--hors-carte"><a class="bouton" href="<?= e(url('agenda', ['periode' => 'tout'] + $filtres_actifs)) ?>#passes">Voir tous les concerts</a>
    <span class="aide">Les concerts passés plus anciens, et toute la collection.</span></p>
  <?php endif; ?>
<?php endif; ?>

