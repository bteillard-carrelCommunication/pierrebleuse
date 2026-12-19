<?php
/**
 * Fiche concert : un écran. Publication (statut d'ensemble : à valider, publié, sous embargo, non publié, avec une
 * échéance programmable ; carte « Publication », publication_carte), représentations et statuts, salle, ville, pays, ensemble et
 * orchestres associés, maison, programme, participants, description, informations complémentaires,
 * lien de billetterie, page de l'organisateur, notes internes, journal. Les textes se saisissent en
 * anglais ; chaque champ mène à sa ligne sur l'écran « Traductions ». Un concert est un concert :
 * il n'a pas de type à choisir ; plusieurs dates dans des lieux différents en font une tournée.
 * Indicateur de ce qui manque pour annoncer.
 * Si l'orchestre du concert n'est pas référencé, l'écran le dit et propose de l'ajouter.
 * Un AGENT (07/12/2026) voit la fiche, la publication, les représentations et l'espace de dépôt médias ; les cartes de
 * la communication, de l'IA et de la carte des orchestres demandent les droits « communication » et « contenus ».
 */

defined('PUPITRE') or exit;

$nouveau = recu('id') === 'nouveau';
$id = $nouveau ? null : recu_entier('id');
$c = $id ? concert_lire($id) : null;
if (!$nouveau && !$c) {
    http_response_code(404);
    $titre = 'Concert introuvable';
    echo '<div class="vide"><h1>Concert introuvable</h1><p><a class="bouton" href="' . e(url('agenda')) . '">Retour à l\'agenda</a></p></div>';
    return;
}
$erreurs = [];
$GLOBALS['concert_type'] = $c['type'] ?? '';          // pour le menu et le fil d'Ariane : la sortie d'un album se lit sous « Albums »
$ia_ici = peut('contenus');          // l'IA (recherche d'infos) : pas pour un agent
if ($c && $c['type'] !== 'disque' && $ia_ici) infos_traiter('concert', $id, url('concert', ['id' => $id]));        // la carte « Infos trouvées par l'IA »

if (est_post()) {
    $action = recu('action');
    if ($action === 'enregistrer') {
        [$nouvel_id, $erreurs] = concert_enregistrer($id, $_POST);
        if (!$erreurs) {
            message('ok', $nouveau ? 'Concert créé, « à valider » : il ne sort pas sur le site tant qu\'il n\'est pas validé et publié (carte « Publication », à droite).' : 'Fiche enregistrée.');
            // un concert qu'on vient de saisir : l'IA cherche ce qui lui manque, si on l'a demandé
            if ($nouveau && $ia_ici && !empty($_POST['ia_chercher']) && ia_configuree() && infos_a_chercher(infos_manques('concert', concert_lire((int) $nouvel_id)))) {
                $tache = tache_creer('objet_infos', ['objet' => 'concert', 'id' => (int) $nouvel_id]);
                taches_lancer_en_fond();
                rediriger(url('concert', ['id' => $nouvel_id, 'tache' => $tache]) . '#infos-ia');
            }
            rediriger(url('concert', ['id' => $nouvel_id]));
        }
    } elseif ($c && $action === 'date') {
        // le seul réglage propre à une date : l'afficher ou la masquer ; une date annulée par l'extrait de l'agence se rétablit
        $rep = bd_ligne('SELECT id, date FROM representations WHERE id = ? AND concert_id = ?', [recu_entier('rep') ?? 0, $id]);
        $quoi = recu('quoi');
        $e = !$rep ? 'Date introuvable.' : match ($quoi) {
            'masquer' => date_afficher((int) $rep['id'], false),
            'afficher' => date_afficher((int) $rep['id'], true),
            'retablir' => date_retablir((int) $rep['id']),
            default => 'Geste inconnu.',
        };
        message($e ? 'erreur' : 'ok', $e ?: match ($quoi) {
            'masquer' => 'Date du ' . date_fr($rep['date']) . ' masquée : elle ne sort pas sur le site. Elle reste dans l\'agenda de l\'équipe.',
            'afficher' => 'Date du ' . date_fr($rep['date']) . ' affichée : elle suit le statut du concert.',
            default => 'Date du ' . date_fr($rep['date']) . ' rétablie.',
        });
        rediriger(url('concert', ['id' => $id]) . '#dates');
    } elseif ($c && $action === 'dupliquer') {
        // une autre entrée avec les mêmes informations, « à valider » : plus qu'à modifier
        try {
            $copie = concert_dupliquer($id);
            message('ok', 'Copie créée : vous êtes sur la copie. Elle est « à valider » : changez ce qui diffère (dates, lieu, programme), puis validez-la.');
            rediriger(url('concert', ['id' => $copie]));
        } catch (ErreurLisible $e) {
            message('erreur', $e->getMessage());
            rediriger(url('concert', ['id' => $id]));
        }
    } elseif ($c && $action === 'publication') {
        // le statut de publication : à valider, publié, sous embargo (avec ou sans échéance), non publié
        $champs = array_key_exists('publier_le', $_POST) ? ['publier_le' => recu('publier_le')] : [];
        $e = publication_changer('concerts', $id, recu('statut'), $champs);
        if ($e !== null) message('erreur', $e);
        else {
            $apres = bd_ligne('SELECT publication, publier_le FROM concerts WHERE id = ?', [$id]);
            $masquees = count(array_filter(bd_lignes('SELECT * FROM representations WHERE concert_id = ?', [$id]), 'date_masquee'));
            message('ok', match ($apres['publication']) {
                'publie' => 'Concert validé et publié : il sortira sur le site, avec ses dates affichées, à la prochaine publication du site.'
                    . ($masquees ? ' ' . pluriel($masquees, 'date est masquée et ne sortira pas', 'dates sont masquées et ne sortiront pas') . ' (carte « Dates »).' : ''),
                'embargo' => $apres['publier_le'] ? 'Concert sous embargo, publication programmée le ' . horodatage_fr($apres['publier_le']) . ' : il deviendra « publié » de lui-même à cette échéance.' : 'Concert sous embargo : il ne sort pas sur le site tant qu\'il n\'est pas publié, à la main ou à une date programmée.',
                'non_publie' => 'Concert non publié : il quittera le site à la prochaine publication. Rien n\'est supprimé.',
                default => 'Concert remis « à valider ».',
            });
        }
        rediriger(url('concert', ['id' => $id]) . '#publication');
    } elseif ($c && in_array($action, ['publier', 'depublier'], true)) {
        // l'ancien geste (publié ⇄ non publié), gardé pour les liens qui l'emploient encore
        if (concert_publier($id, $action === 'publier')) {
            message('ok', $action === 'publier' ? 'Concert publié : il sortira sur le site, avec ses dates affichées, à la prochaine publication.' : 'Concert non publié : il quittera le site à la prochaine publication. Rien n\'est supprimé.');
        }
        rediriger(url('concert', ['id' => $id]) . '#publication');
    } elseif ($c && $action === 'associer' && ($fiche = fiche_lire(recu_entier('fiche') ?? 0)) && in_array($fiche['categorie'], CATEGORIES_ORCHESTRE, true)) {
        concert_orchestres_poser($id, array_merge(array_column($c['orchestres'], 'id'), [(int) $fiche['id']]), $c['titre_en']);
        if (!$c['ensemble_id']) bd_modifier('concerts', ['ensemble_id' => (int) $fiche['id']], ['id' => $id]);
        message('ok', '« ' . $fiche['nom'] . ' » est associé à ce concert.');
        rediriger(url('concert', ['id' => $id]));
    } elseif ($c && $action === 'orchestre') {
        // l'orchestre du concert n'est pas référencé : sa fiche est créée, préremplie, et l'on passe à la carte
        $fiche_id = orchestre_creer_depuis_concert($id);
        if ($fiche_id) {
            message('ok', 'Orchestre ajouté à la collection et associé au concert. Vérifiez sa ville, puis placez-le sur la carte : il n\'y paraîtra qu\'une fois affiché.');
            rediriger(url('carte', ['orchestre' => $fiche_id]) . '#placer');
        }
        rediriger(url('concert', ['id' => $id]));
    } elseif ($c && $action === 'fiche' && array_key_exists(recu('categorie'), CATEGORIES)) {
        fiche_assurer(recu('categorie'), recu('nom'), ['ville_en' => recu('ville_en'), 'pays_en' => recu('pays_en')]);
        concert_relier_tout($id);
        message('ok', 'Fiche créée dans l\'annuaire et reliée au concert.');
        rediriger(url('concert', ['id' => $id]));
    } elseif ($c && $action === 'note') {
        $note = bd_ligne('SELECT * FROM notes_artiste WHERE id = ? AND concert_id = ?', [recu_entier('note') ?? 0, $id]);
        if ($note) {
            bd_modifier('notes_artiste', ['statut' => 'traitee', 'traitee_par' => compte()['id'], 'traitee_le' => date('Y-m-d H:i:s')], ['id' => $note['id']]);
            journaliser('note', 'concert', $id, $c['titre_en'] . ', note de l\'artiste traitée', ['statut' => 'a_traiter'], ['statut' => 'traitee']);
            message('ok', 'Note marquée comme traitée.');
        }
        rediriger(url('concert', ['id' => $id]));
    } elseif ($c && str_starts_with($action, 'depot_') && peut('depots')) {
        // espace de dépôt médias : le générer (un seul par concert : le geste rend celui qui existe), inviter le contact, le fermer, le rouvrir
        if ($action === 'depot_ouvrir') { $existait = (bool) depot_de_concert($id); depot_de_concert($id, true); message('ok', $existait ? 'Ce concert a déjà son espace de dépôt médias : son adresse est à droite.' : 'Espace de dépôt médias généré : son adresse est à droite.'); }
        elseif ($action === 'depot_inviter') { $e = depot_inviter($id); message($e === '' ? 'ok' : 'alerte', $e === '' ? 'Invitation envoyée ' . depot_a_qui(depot_destinataires($c)) . '.' : $e); }
        elseif (($zone = depot_de_concert($id)) && in_array($action, ['depot_fermer', 'depot_rouvrir'], true)) {
            $ferme = $action === 'depot_fermer';
            // rouvrir donne un nouveau lien (1.12) : l'ancien ne rouvre rien
            if ($ferme) bd_modifier('depots', ['ferme' => 1], ['id' => $zone['id']]); else depot_rouvrir($zone);
            journaliser('modification', 'depot', $id, $c['titre_en'] . ' : zone de dépôt', ['etat' => $ferme ? 'ouverte' : 'fermée'], ['etat' => $ferme ? 'fermée' : 'ouverte, nouveau lien']);
            message('ok', $ferme ? 'Zone de dépôt fermée : son adresse ne reçoit plus rien.' : 'Zone de dépôt rouverte, sous un nouveau lien : transmettez-le (envoyez l\'invitation, ou copiez-le). L\'ancien lien ne mène plus qu\'à une zone fermée.');
        }
        rediriger(url('concert', ['id' => $id]) . '#depot');
    } elseif ($c && $action === 'supprimer') {
        concert_supprimer($id);
        message('ok', 'Concert supprimé. S\'il était sur le site, il en sortira à la prochaine publication.');
        rediriger(url('agenda'));
    }
}

// ce qu'on affiche : la fiche en base, ou ce qui vient d'être saisi si l'enregistrement a échoué
$f = $c ?? ['maison_id' => null, 'temps_fort' => 0, 'representations' => [[]], 'programme' => [], 'participants' => [], 'orchestres' => []];
$saisie = est_post() && (bool) $erreurs;         // on réaffiche ce qui vient d'être saisi
if ($saisie) {
    foreach ($_POST as $k => $v) if (is_string($v)) $f[$k] = $v;
    $f['temps_fort'] = empty($_POST['temps_fort']) ? 0 : 1;
    $f['representations'] = array_values(array_filter($_POST['reps'] ?? [], 'is_array'));
    $f['programme'] = array_values(array_filter($_POST['prog'] ?? [], 'is_array'));
    $f['participants'] = array_values(array_filter($_POST['avec'] ?? [], 'is_array'));
}
$v = fn(string $k) => (string) ($f[$k] ?? '');
// la ligne dont un champ montre l'état des traductions : rien tant qu'elle n'est pas enregistrée
$lg = fn(string $objet, $cle, string $champ) => ctype_digit((string) $cle) ? ['objet' => [$objet, (int) $cle, $champ]] : [];
$lgc = fn(string $champ) => $lg('concerts', $id, $champ);
$titre = $nouveau ? 'Nouveau concert' : $c['titre_en'];
$maisons = [];
foreach (bd_lignes('SELECT * FROM maisons ORDER BY ordre, id') as $m) $maisons[(int) $m['id']] = $m['nom_en'];
$manques = $c ? concert_incomplet($c) : [];
$pour_annoncer = $c ? concert_manques($c) : [];
// les dates masquées : elles ne sortent pas sur le site (la carte « Publication » et la carte « Dates » le disent)
$dates_masquees = $c ? count(array_filter($c['representations'], 'date_masquee')) : 0;
$jour = aujourdhui();

/* Une ligne de représentation, de programme ou de participant. $i : rang, ou __i__ pour le modèle. */
$ligne_rep = function (array $r, string $i) use ($lg): string {
    $p = 'reps[' . $i . ']';
    $t = fn(string $champ) => $lg('representations', $r['id'] ?? null, $champ);
    $propre = trim(($r['salle_en'] ?? '') . ($r['ville_en'] ?? '') . ($r['pays_en'] ?? '') . ($r['lien_billetterie'] ?? '')) !== '';
    return '<div class="ligne ligne--compacte" data-ligne><input type="hidden" name="' . $p . '[id]" value="' . e($r['id'] ?? '') . '">'
        . '<div class="rangee rangee--rep">'
        . champ('date', 'Date', $r['date'] ?? '', ['prefixe' => $p, 'type' => 'date', 'requis' => true])
        . champ('heure', 'Heure', isset($r['heure']) ? substr((string) $r['heure'], 0, 5) : '', ['prefixe' => $p, 'indication' => '19:30', 'max' => 5])
        . champ('lien_source', 'Lien source', $r['lien_source'] ?? '', ['prefixe' => $p, 'type' => 'url', 'indication' => 'page où l\'organisateur annonce la date'])
        . boutons_ligne('cette représentation') . '</div>'
        . '<details' . ($propre ? ' open' : '') . '><summary>Lieu propre à cette date, si elle se tient ailleurs (tournée)</summary><div class="colonnes">'
        . champ_tr('salle', 'Salle', $r['salle_en'] ?? '', ['prefixe' => $p, 'liste' => 'liste-salles'] + $t('salle'))
        . champ_tr('ville', 'Ville', $r['ville_en'] ?? '', ['prefixe' => $p] + $t('ville'))
        . champ_tr('pays', 'Pays', $r['pays_en'] ?? '', ['prefixe' => $p] + $t('pays'))
        . champ('lien_billetterie', 'Billetterie de cette date', $r['lien_billetterie'] ?? '', ['prefixe' => $p, 'type' => 'url', 'indication' => 'https://…'])
        . '</div></details></div>';
};
$ligne_prog = function (array $r, string $i) use ($lg): string {
    $p = 'prog[' . $i . ']';
    $t = fn(string $champ) => $lg('programme', $r['id'] ?? null, $champ);
    return '<div class="ligne ligne--compacte" data-ligne><input type="hidden" name="' . $p . '[id]" value="' . e($r['id'] ?? '') . '"><div class="rangee rangee--prog">'
        . champ_tr('compositeur', 'Compositeur', $r['compositeur_en'] ?? '', ['prefixe' => $p, 'liste' => 'liste-compositeurs'] + $t('compositeur'))
        . champ_tr('oeuvre', 'Œuvre', $r['oeuvre_en'] ?? '', ['prefixe' => $p] + $t('oeuvre'))
        . '</div><div class="rangee rangee--prog2">'
        . champ_tr('mention', 'Mention (création, commande…)', $r['mention_en'] ?? '', ['prefixe' => $p] + $t('mention'))
        . boutons_ligne('cette œuvre') . '</div></div>';
};
$ligne_avec = function (array $r, string $i) use ($lg): string {
    $p = 'avec[' . $i . ']';
    $t = fn(string $champ) => $lg('participants', $r['id'] ?? null, $champ);
    $s = '<div class="ligne ligne--compacte" data-ligne><input type="hidden" name="' . $p . '[id]" value="' . e($r['id'] ?? '') . '"><div class="rangee rangee--avec">'
        . champ('nom', 'Nom', $r['nom'] ?? '', ['prefixe' => $p, 'liste' => 'liste-participants'])
        . champ_tr('role', 'Rôle, instrument, voix', $r['role_en'] ?? '', ['prefixe' => $p] + $t('role'))
        . boutons_ligne('ce participant') . '</div>';
    if (!empty($r['id']) && ($r['nom'] ?? '') !== '') {
        $s .= '<p class="aide">' . (!empty($r['fiches'])
            ? 'Annuaire : ' . implode(', ', array_map(fn($x) => '<a href="' . e(url('fiche', ['id' => $x['id']])) . '">' . e($x['nom']) . '</a>', $r['fiches']))
            : 'Hors annuaire.') . '</p>';
    }
    return $s . '</div>';
};
$liste = function (string $nom, array $lignes, callable $rendre, string $ajout): string {
    $s = '<div data-liste data-suivant="0"><div class="lignes" data-lignes>';
    foreach (array_values($lignes) as $i => $l) $s .= $rendre($l, (string) $i);
    return $s . '</div><template data-modele>' . $rendre([], '__i__') . '</template>'
        . '<p><button type="button" class="bouton bouton--petit" data-ajouter>' . e($ajout) . '</button></p></div>';
};
/* Un nom saisi qui n'est pas dans l'annuaire : un bouton crée sa fiche. Le formulaire de ce bouton vit
   hors du formulaire de la fiche (un formulaire ne s'imbrique pas dans un autre) : il est rendu plus bas. */
$annexes = [];
$hors_annuaire = function (string $cle, string $nom, ?int $fiche_id, string $categorie, array $plus = []) use ($id, $nouveau, &$annexes): string {
    if ($nouveau || $nom === '') return '';
    if ($fiche_id) return '<p class="aide">Annuaire : <a href="' . e(url('fiche', ['id' => $fiche_id])) . '">' . e($nom) . '</a></p>';
    $f = '<form method="post" id="creer-' . e($cle) . '" action="' . e(url('concert', ['id' => $id])) . '" hidden>' . champ_csrf()
        . '<input type="hidden" name="action" value="fiche"><input type="hidden" name="categorie" value="' . e($categorie) . '"><input type="hidden" name="nom" value="' . e($nom) . '">';
    foreach ($plus as $k => $val) $f .= '<input type="hidden" name="' . e($k) . '" value="' . e($val) . '">';
    $annexes[] = $f . '</form>';
    return '<p class="aide en-ligne">Hors annuaire. <button type="submit" form="creer-' . e($cle) . '" class="bouton bouton--petit">Créer la fiche « ' . e(couper($nom, 40)) . ' »</button></p>';
};
?>
<?php if (($c['type'] ?? '') === 'disque'): ?><p class="fil"><a href="<?= e(url('disques')) ?>">Albums</a></p><?php else: ?><p class="fil"><a href="<?= e(url('agenda')) ?>">Concerts</a></p><?php endif; ?>
<div class="titre">
  <h1><?= e($titre) ?></h1>
  <?php if ($c): ?>
    <span class="titre__suite"><?= $c['type'] !== 'concert' ? e(TYPES_CONCERT[$c['type']]) . ' · ' : '' ?><?= e($c['cle']) ?>
      <?= etiquette_publication($c['publication'], $c['publier_le']) ?>
      <?= $c['temps_fort'] ? '<span class="puce puce--accent">à la une</span>' : '' ?></span>
    <div class="titre__actions">
      <form method="post"><?= champ_csrf() ?><button type="submit" name="action" value="dupliquer" class="bouton" title="Crée un autre concert avec les mêmes informations : il ne reste qu'à le modifier" data-confirmer="Dupliquer ce concert ? La copie sera « à valider », avec les mêmes dates passées à « connue ».">Dupliquer</button></form>
      <a class="bouton<?= $c['publication'] === 'a_valider' ? ' bouton--doux' : '' ?>" href="#publication"><?= icone('publier') ?><?= $c['publication'] === 'a_valider' ? 'Valider la publication' : 'Publication' ?></a>
    </div>
  <?php endif; ?>
</div>
<?php if ($c && $c['publication'] !== 'publie'): ?><p class="message message--alerte">Ce concert est « <?= e(mb_strtolower(PUBLICATIONS[$c['publication']])) ?> » : aucune de ses dates ne sort sur le site. <?= $c['publication'] === 'embargo' && $c['publier_le'] ? 'Il sera publié de lui-même le ' . e(horodatage_fr($c['publier_le'])) . '.' : 'Il n\'est pas supprimé, et paraîtra dès qu\'il sera publié (carte « Publication »).' ?></p><?php endif; ?>
<?php if ($erreurs): ?><ul class="erreurs" role="alert"><?php foreach ($erreurs as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php /* le parcours de communication du concert (1.13 : inclus/frise.php) : sa mise en ligne, son annonce, sa zone de dépôt, son « In pictures » */
if ($c && ($c['type'] ?? '') !== 'disque' && ($parcours_com = frise_parcours((int) $c['id']))): ?>
<section class="carte parcours-carte" id="parcours" aria-labelledby="parcours-titre">
  <div class="carte__tete"><h2 id="parcours-titre">Parcours de communication</h2>
    <span class="puce"><?= e($parcours_com['bilan']['faites'] . '/' . $parcours_com['bilan']['total'] . ' étapes faites') ?></span>
    <?= $parcours_com['bilan']['retard'] ? '<span class="puce puce--erreur">' . e($parcours_com['bilan']['retard'] . ' en retard') . '</span>' : '' ?>
    <a class="carte__suite" href="<?= e(url('frise', ['concert' => (int) $c['id']])) ?>#parcours"><?= icone('frise') ?>Voir dans l'agenda de la communication</a></div>
  <?= frise_parcours_html($parcours_com, ['retour' => 'concert']) ?>
</section>
<?php endif; ?>

<?= liste_choix('liste-ensembles', annuaire_noms(['orchestre', 'ensemble'])) ?>
<?= liste_choix('liste-salles', annuaire_noms(['salle', 'festival'])) ?>
<?= liste_choix('liste-compositeurs', annuaire_noms(['compositeur'])) ?>
<?= liste_choix('liste-participants', annuaire_noms(['soliste', 'ensemble', 'orchestre'])) ?>

<div class="deux">
<div>
  <form method="post" class="carte" id="fiche">
    <?= champ_csrf() ?><input type="hidden" name="action" value="enregistrer">
    <div class="colonnes">
      <?= champ_choix('maison_id', 'Maison', $maisons, $v('maison_id'), ['vide' => '— aucune —']) ?>
      <div class="champ"><span class="sr">Mise en avant</span><?= champ_case('temps_fort', 'À la une', !empty($f['temps_fort'])) ?>
        <p class="aide">Marque éditoriale, indépendante de la publication : un concert « à la une » entre dans les « Grandes dates à venir » des lettres (les douze mois qui suivent) et porte sa puce dans la liste des concerts. Sur le site, rien ne le distingue aujourd'hui : c'est le statut « publié » du concert qui le fait paraître.</p></div>
    </div>
    <?= champ_tr('titre', 'Titre', $v('titre_en'), ['requis' => true] + $lgc('titre')) ?>
    <?= champ_tr('ensemble', 'Orchestre ou ensemble', $v('ensemble_en'), ['liste' => 'liste-ensembles', 'aide' => 'Tel qu\'il s\'affiche sur le site. Choisi dans la collection Orchestres, il est associé au concert de lui-même.'] + $lgc('ensemble')) ?>
    <?php
      // orchestres associés : ceux de la base, ou ceux qui viennent d'être envoyés
      $associes = $saisie ? array_map('intval', is_array($_POST['orchestres'] ?? null) ? $_POST['orchestres'] : []) : array_map('intval', array_column($f['orchestres'] ?? [], 'id'));
      $tous_orchestres = [];
      foreach (bd_lignes("SELECT id, nom FROM annuaire WHERE categorie IN ('orchestre', 'ensemble') ORDER BY nom") as $o) $tous_orchestres[(int) $o['id']] = $o['nom'];
    ?>
    <fieldset class="champ">
      <legend>Orchestres associés</legend>
      <?php if ($associes): ?>
        <ul class="cases">
          <?php foreach ($associes as $oid): if (!isset($tous_orchestres[$oid])) continue; ?>
            <li><label><input type="checkbox" name="orchestres[]" value="<?= (int) $oid ?>" checked> <?= e($tous_orchestres[$oid]) ?></label> <a class="discret" href="<?= e(url('fiche', ['id' => $oid])) ?>">fiche</a></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><input type="hidden" name="orchestres[]" value=""><p class="discret">Aucun orchestre associé pour l'instant.</p><?php endif; ?>
      <label class="sr" for="c-orchestre-plus">Associer un autre orchestre</label>
      <select id="c-orchestre-plus" name="orchestres[]">
        <option value="">— associer un autre orchestre de la collection —</option>
        <?php foreach ($tous_orchestres as $oid => $nom): if (in_array($oid, $associes, true)) continue; ?><option value="<?= (int) $oid ?>"><?= e($nom) ?></option><?php endforeach; ?>
      </select>
      <p class="aide">Un concert peut réunir plusieurs orchestres. Décochez pour retirer une association ; l'orchestre reste dans la collection.</p>
    </fieldset>

    <h2>Lieu</h2>
    <?= champ_tr('salle', 'Salle', $v('salle_en'), ['liste' => 'liste-salles', 'aide' => 'Pour une tournée, laissez vide : chaque date porte son lieu.'] + $lgc('salle')) ?>
    <?= $c ? $hors_annuaire('salle', $c['salle_en'], $c['salle_id'] ? (int) $c['salle_id'] : null, 'salle', ['ville_en' => $c['ville_en'], 'pays_en' => $c['pays_en']]) : '' ?>
    <div class="colonnes">
      <?= champ_tr('ville', 'Ville', $v('ville_en'), $lgc('ville')) ?>
      <?= champ_tr('pays', 'Pays', $v('pays_en'), $lgc('pays')) ?>
    </div>
    <?= champ_choix('fuseau', 'Fuseau de la salle', array_combine(timezone_identifiers_list(), timezone_identifiers_list()), $v('fuseau'), ['vide' => '— à déduire du pays et de la ville —', 'aide' => 'Ne sert qu\'à calculer l\'heure de l\'artiste sur le tableau de bord. Les heures saisies restent celles de la salle.']) ?>

    <h2>Représentations</h2>
    <p class="aide">Date et heure locales de la salle. Un concert est un concert : il n'y a pas de type à choisir. Si ses dates se tiennent dans des lieux différents (une autre ville, une autre salle), Pupitre y voit de lui-même une tournée, et le site donne son lieu à chaque date. Le statut se règle à droite, date par date, une fois la fiche enregistrée.</p>
    <div class="fiche-concert__reps"><?= $liste('reps', $f['representations'], $ligne_rep, 'Ajouter une représentation') ?></div>

    <h2>Programme</h2>
    <?= $liste('prog', $f['programme'], $ligne_prog, 'Ajouter une œuvre') ?>

    <h2>Participants</h2>
    <p class="aide">Choisis dans l'annuaire. Plusieurs personnes peuvent partager une ligne, séparées par des virgules.</p>
    <?= $liste('avec', $f['participants'], $ligne_avec, 'Ajouter un participant') ?>

    <h2>Présentation et liens</h2>
    <?= champ_tr('description', 'Description', $v('description_en'), ['texte' => true, 'aide' => 'Présentation du concert, montrée dans sa fiche sur la page des concerts. Facultative.'] + $lgc('description')) ?>
    <?= champ_tr('mentions', 'Informations complémentaires', $v('mentions_en'), ['texte' => true, 'aide' => 'Débuts avec l\'orchestre, enregistrement, partenaire… Une ligne discrète sous la fiche.'] + $lgc('mentions')) ?>
    <div class="colonnes">
      <?= champ('lien_billetterie', 'Adresse externe : billetterie', $v('lien_billetterie'), ['type' => 'url', 'indication' => 'https://…']) ?>
      <?= champ('page_organisateur', 'Adresse externe : page de l\'organisateur', $v('page_organisateur'), ['type' => 'url', 'indication' => 'https://…']) ?>
    </div>
    <p class="aide">Sur le site, « En savoir plus » mène à la billetterie, sinon à la page de l'organisateur. Sans aucune de ces adresses, il mène à la fiche du concert sur la page des concerts : jamais de lien mort.</p>
    <?= champ_texte('notes_internes', 'Notes internes', $v('notes_internes'), ['aide' => 'Ne sortent jamais sur le site.']) ?>

    <h2 id="contact-com">Contact communication</h2>
    <?php $agents = depot_agents(); ?>
    <p class="aide aide--haut">La personne qui, chez l'organisateur, partagera les photos et les vidéos du concert. <?= e(depot_quand_texte()) ?>, Pupitre lui envoie de lui-même l'adresse de la zone de dépôt du concert. <?= $agents ? 'Sans contact à l\'orchestre, l\'invitation part ' . (count($agents) > 1 ? 'aux agents' : 'à l\'agent') . ', par défaut : ' . e(depot_noms(array_column($agents, 'nom'))) . (count($agents) > 1 ? ' (chacun à son nom' : ' (à son nom') . ', dans la langue choisie ici).' : 'Sans contact, aucune invitation ne part : aucun compte agent actif ne le remplace.' ?></p>
    <div class="colonnes">
      <?= champ('contact_com_nom', 'Nom', $v('contact_com_nom'), ['max' => 190]) ?>
      <?= champ('contact_com_email', 'Adresse e-mail', $v('contact_com_email'), ['type' => 'email', 'max' => 190, 'indication' => 'communication@…']) ?>
      <?= champ_choix('contact_com_langue', 'Langue du mail', ['en' => 'Anglais', 'fr' => 'Français'], $v('contact_com_langue') ?: 'en') ?>
    </div>
    <?php if ($nouveau && $ia_ici && ia_configuree()): ?><?= champ_case('ia_chercher', 'Chercher avec l\'IA les infos qui manquent, après la création', true, ['aide' => 'Salle, heures, programme, solistes, billetterie, description : l\'IA les cherche sur le web et les propose sur la fiche, avec la page où elle les a lues. Rien n\'est repris sans votre accord.']) ?><?php endif; ?>
    <div class="actions actions--bas">
      <button type="submit" class="bouton bouton--plein"><?= $nouveau ? 'Créer le concert' : 'Enregistrer la fiche' ?></button>
      <a class="bouton" href="<?= e(url(($c['type'] ?? '') === 'disque' ? 'disques' : 'agenda')) ?>"><?= ($c['type'] ?? '') === 'disque' ? 'Retour aux albums' : 'Retour aux concerts' ?></a>
    </div>
  </form>
  <?= implode('', $annexes) ?>
  <?php if ($c): ?>
  <form method="post" class="actions">
    <?= champ_csrf() ?><input type="hidden" name="action" value="supprimer">
    <button type="submit" class="bouton bouton--danger bouton--petit" data-confirmer="Supprimer ce concert, ses représentations, son programme, ses notes et les images déposées dans sa zone de dépôt ?">Supprimer ce concert</button>
  </form>
  <?php endif; ?>
</div>

<?php if ($c): ?>
<div>
  <?php
  $note_publication = '';
  if ($c['publication'] !== 'publie' && $c['type'] !== 'disque' && $pour_annoncer) $note_publication = 'À compléter sur la fiche : <strong>' . e(implode(', ', $pour_annoncer)) . '</strong>.';
  if ($dates_masquees) $note_publication .= ($note_publication !== '' ? ' ' : '') . e(pluriel($dates_masquees, 'date est masquée : elle ne sort', 'dates sont masquées : elles ne sortent')) . ' pas sur le site, quel que soit le statut (carte « Dates »).';
  echo publication_carte($c, $note_publication);
  ?>
  <?php $periodes_du_concert = periodes_de_concert($id); if ($periodes_du_concert): ?>
  <div class="carte" id="periodes">
    <div class="carte__tete"><h2>Périodes d'activité</h2><span class="carte__compte"><?= count($periodes_du_concert) ?></span></div>
    <ul class="items">
      <?php foreach ($periodes_du_concert as $pa): ?>
        <li><a class="item__titre" href="<?= e(url('periode', ['id' => $pa['id']])) ?>"><?= e($pa['titre_en']) ?></a>
          <span class="discret"><?= e(TYPES_PERIODE[$pa['type']] ?? $pa['type']) ?> · <?= e(periode_plage($pa['debut'], $pa['fin'])) ?></span>
          <span><?= etiquette_publication($pa['publication'], $pa['publier_le']) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <p class="aide">Ce concert est rattaché à ces périodes (production, résidence, tournée…) : il n'y est pas dupliqué, il y est cité.</p>
  </div>
  <?php endif; ?>
  <?php if ($c['type'] !== 'disque' && $ia_ici): ?><?= infos_carte('concert', $id) ?><?php endif; ?>
  <?php if (peut('communication')): $actions_com = communications_de_concert($id); $annonce = (bool) array_filter($c['representations'], fn($r) => in_array($r['statut'], ['annoncee', 'publiee'], true)); ?>
  <div class="carte" id="communication">
    <div class="carte__tete"><h2>Communication</h2><span class="carte__compte"><?= count($actions_com) ?></span></div>
    <?php if (!$actions_com): ?>
      <p class="rien"><?= $annonce ? 'Aucune action de communication enregistrée pour ce concert.' : 'Ce concert n\'est pas encore publié : on ne communique pas avant.' ?></p>
    <?php else: ?>
      <ul class="items">
      <?php foreach ($actions_com as $k): $quand = communication_date($k); ?>
        <li><span class="en-ligne"><?= canal_afficher($k['canal']) ?> <?= communication_puce($k) ?></span>
          <a class="item__titre" href="<?= e(url('communication', ['id' => $k['id']])) ?>"><?= e(communication_libelle($k)) ?></a>
          <span class="discret"><?= $quand ? e(date_fr(substr($quand, 0, 10))) : 'pas de date' ?></span></li>
      <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <form method="post" action="<?= e(url('prevoir')) ?>" class="actions"><?= champ_csrf() ?><input type="hidden" name="concert" value="<?= $id ?>">
      <button type="submit" class="bouton bouton--petit<?= (!$actions_com && $annonce) ? ' bouton--doux' : '' ?>"><?= icone('ia') ?>Prévoir une action</button>
      <span class="aide">Le texte est rédigé par l'IA d'après cette fiche, avec le modèle qui convient à la date du concert (<?= max(array_column($c['representations'], 'date') ?: ['9999']) < aujourdhui() ? '« Retour sur un concert »' : '« Annonce de concert »' ?>).</span></form>
    <p class="actions"><a class="bouton bouton--petit" href="<?= e(url('communication', ['id' => 'nouvelle', 'concert' => $id])) ?>"><?= icone('plus') ?>Publication libre</a>
      <a class="bouton bouton--petit" href="<?= e(url('editorial')) ?>#concerts">Tableau de bord éditorial</a></p>
  </div>
  <?php endif; ?>
  <?php if (peut('depots') && $c['type'] !== 'disque'):
      $zone = depot_de_concert($id);
      $recus = $zone ? array_merge(depot_fichiers((int) $zone['id']), depot_liens((int) $zone['id'])) : [];        // fichiers et liens (1.14)
      $nouveaux = count(array_filter($recus, fn($x) => $x['statut'] === 'recu'));
      [$premiere_date] = depot_dates($id);
      $destinataires = depot_destinataires($c);
      $contact = (bool) $destinataires;
  ?>
  <div class="carte" id="depot">
    <div class="carte__tete"><h2>Espace de dépôt médias</h2><span class="carte__compte"><?= count($recus) ?></span><?php if ($nouveaux): ?><span class="puce puce--accent"><?= e(pluriel($nouveaux, 'nouveau', 'nouveaux')) ?></span><?php endif; ?></div>
    <?php if (!$contact): ?>
      <p class="rien">Pas de contact communication, et aucun compte agent actif pour le remplacer : renseignez-le <a href="#contact-com">dans la fiche</a> pour que l'adresse de la zone de dépôt lui soit envoyée avant le concert (<?= e(frise_j(-regles()['depot']['jours'])) ?>).</p>
    <?php elseif (depot_aux_agents($destinataires)): ?>
      <p><span class="item__titre"><?= count($destinataires) > 1 ? 'Les agents, par défaut' : 'L\'agent, par défaut' ?></span><br><span class="discret"><?= e(depot_noms(array_map(fn($p) => $p['nom'] ?: $p['email'], $destinataires))) ?> · mail en <?= $c['contact_com_langue'] === 'fr' ? 'français' : 'anglais' ?></span></p>
      <p class="discret">Pas de contact communication à l'orchestre : <a href="#contact-com">le saisir dans la fiche</a> pour que l'invitation aille directement chez l'organisateur.</p>
    <?php else: ?>
      <p><span class="item__titre"><?= e($c['contact_com_nom'] ?: $c['contact_com_email']) ?></span><br><span class="discret"><?= e($c['contact_com_email']) ?> · mail en <?= $c['contact_com_langue'] === 'fr' ? 'français' : 'anglais' ?></span></p>
    <?php endif; ?>
    <?php if ($contact): ?>
      <p class="discret">
        <?php if ($zone && $zone['invite_le']): ?>Invitation envoyée le <?= e(horodatage_fr($zone['invite_le'])) ?><?= $zone['invite_a'] !== depot_adresses($destinataires) ? ' à ' . e($zone['invite_a']) : '' ?>.
        <?php elseif ($premiere_date && $premiere_date > aujourdhui()): ?><?php $invitation_le = max(aujourdhui(), ajouter_jours($premiere_date, -regles()['depot']['jours'])); ?>L'invitation partira d'elle-même <?= $invitation_le === aujourdhui() ? 'aujourd\'hui, à partir de ' . DEPOT_HEURE_ENVOI . ' h' : 'le ' . e(date_fr($invitation_le)) ?> (<?= e(frise_j(-regles()['depot']['jours'])) ?> : <?= e(lcfirst(depot_quand_texte())) ?>).
        <?php elseif ($premiere_date): ?>La première date est passée ou a lieu aujourd'hui : envoyez l'invitation à la main.
        <?php else: ?>Aucune date : l'invitation ne partira pas d'elle-même.<?php endif; ?>
      </p>
    <?php endif; ?>
    <?php if ($zone): ?>
      <div class="champ"><label for="lien-depot">Adresse de l'espace de dépôt (lien externe)</label><input type="text" id="lien-depot" value="<?= e(depot_adresse($zone)) ?>" readonly></div>
      <p><?= depot_ouvert($zone) ? '<span class="puce puce--ok">ouvert jusqu\'au ' . e(date_fr(substr((string) $zone['expire_le'], 0, 10))) . '</span>' : '<span class="puce puce--alerte">fermé</span>' ?></p>
      <div class="actions">
        <button type="button" class="bouton bouton--petit" data-copier="#lien-depot" data-copie="Adresse copiée"><?= icone('copier') ?>Copier le lien</button>
        <a class="bouton bouton--petit" href="<?= e(depot_adresse($zone)) ?>" target="_blank" rel="noopener"><?= icone('externe') ?>Ouvrir</a>
        <?php if ($contact): ?><a class="bouton bouton--petit" href="<?= e(depot_mailto($c, $zone)) ?>" title="Ouvre votre messagerie avec le mail de transmission prêt à envoyer, <?= e(depot_a_qui($destinataires)) ?>"><?= icone('envoyer') ?>Préparer le mail</a><?php endif; ?>
        <?php if ($recus): ?><a class="bouton bouton--petit bouton--doux" href="<?= e(url('depot', ['concert' => $id])) ?>"><?= icone('medias') ?>Voir ce qui a été déposé</a><?php endif; ?>
      </div>
    <?php endif; ?>
    <form method="post" class="actions"><?= champ_csrf() ?>
      <?php if (!$zone): ?><button type="submit" name="action" value="depot_ouvrir" class="bouton bouton--petit bouton--doux"><?= icone('depot') ?>Générer un espace de dépôt médias</button><?php endif; ?>
      <?php if ($contact && (!$zone || depot_ouvert($zone))): ?><button type="submit" name="action" value="depot_inviter" class="bouton bouton--petit" data-confirmer="Envoyer maintenant <?= e(depot_a_qui($destinataires)) ?> l'adresse de la zone de dépôt ?"><?= icone('envoyer') ?><?= $zone && $zone['invite_le'] ? 'Renvoyer l\'invitation' : 'Envoyer l\'invitation maintenant' ?></button><?php endif; ?>
      <?php if ($zone && depot_ouvert($zone)): ?><button type="submit" name="action" value="depot_fermer" class="bouton bouton--petit" data-confirmer="Fermer la zone de dépôt ? Son adresse ne recevra plus rien ; les fichiers déjà déposés restent.">Fermer la zone</button>
      <?php elseif ($zone): ?><button type="submit" name="action" value="depot_rouvrir" class="bouton bouton--petit" title="La zone rouvre sous un nouveau lien, à transmettre">Rouvrir la zone (nouveau lien)</button><?php endif; ?>
    </form>
  </div>
  <?php endif; ?>
  <?php if ($c['type'] !== 'disque' && peut('contenus') && trim($c['ensemble_en']) !== ''): $trouve = $c['orchestres'] ? null : orchestre_chercher($c['ensemble_en'], (string) (traductions_noms('concerts', $id, 'ensemble')[0] ?? '')); ?>
  <div class="carte<?= $c['orchestres'] ? '' : ' carte--alerte' ?>" id="orchestre">
    <h2>Orchestre</h2>
    <?php if ($c['orchestres']): ?>
      <ul class="items">
      <?php foreach ($c['orchestres'] as $o): $sur_carte = (int) bd_valeur('SELECT COUNT(*) FROM parcours_orchestres WHERE fiche_id = ? AND affiche = 1', [$o['id']]); ?>
        <li><span class="item__titre"><?= e($o['nom']) ?></span>
          <span><?= $sur_carte ? '<span class="puce puce--ok">sur la carte du monde</span>' : '<span class="puce">pas sur la carte</span>' ?>
            <a href="<?= e(url('carte', ['orchestre' => $o['id']])) ?>#placer">carte</a> · <a href="<?= e(url('fiche', ['id' => $o['id']])) ?>">fiche</a></span></li>
      <?php endforeach; ?>
      </ul>
    <?php elseif ($trouve && $trouve['candidats']): ?>
      <p>« <?= e($c['ensemble_en']) ?> » ne correspond exactement à aucun orchestre de la collection. Est-ce l'un de ceux-ci ?</p>
      <ul class="items">
      <?php foreach (array_slice($trouve['candidats'], 0, 4) as $cand): ?>
        <li><span class="item__titre"><?= e($cand['nom']) ?></span>
          <form method="post" class="item__actions"><?= champ_csrf() ?><input type="hidden" name="action" value="associer"><input type="hidden" name="fiche" value="<?= (int) $cand['id'] ?>"><button type="submit" class="bouton bouton--petit">Oui, l'associer</button></form></li>
      <?php endforeach; ?>
      </ul>
      <form method="post" class="actions"><?= champ_csrf() ?><input type="hidden" name="action" value="orchestre"><button type="submit" class="bouton bouton--petit">Non : l'ajouter comme nouvel orchestre</button></form>
    <?php else: ?>
      <p><strong>Cet orchestre n'est pas encore référencé. Souhaitez-vous l'ajouter à la carte mondiale ?</strong></p>
      <p class="aide">« <?= e($c['ensemble_en']) ?> » entrera dans la collection Orchestres, avec la ville et le pays de ce concert comme proposition à confirmer. Il ne paraîtra sur la carte qu'une fois sa position vérifiée et son affichage décidé.</p>
      <form method="post" class="actions"><?= champ_csrf() ?><input type="hidden" name="action" value="orchestre"><button type="submit" class="bouton bouton--plein">Ajouter cet orchestre</button></form>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="carte">
    <h2>Pour annoncer</h2>
    <?php if (!$pour_annoncer): ?>
      <p><span class="puce puce--ok">rien ne manque</span></p>
    <?php else: ?>
      <p class="manques"><?php foreach ($pour_annoncer as $m): ?><span class="puce puce--alerte"><?= e($m) ?></span><?php endforeach; ?></p>
    <?php endif; ?>
    <?php $en_plus = array_diff($manques, $pour_annoncer); if ($en_plus): ?>
      <p class="aide">Pour une fiche complète, il manque aussi : <?= e(implode(', ', $en_plus)) ?>.</p>
    <?php endif; ?>
  </div>

  <div class="carte" id="dates">
    <div class="carte__tete"><h2>Dates</h2><span class="carte__compte"><?= count($c['representations']) ?></span></div>
    <p class="aide">Les dates suivent le statut du concert. Une date que le site ne doit pas montrer se masque ici ; elle reste dans l'agenda de l'équipe et de l'artiste.</p>
    <ul class="items">
    <?php foreach ($c['representations'] as $r): $annulee = $r['statut'] === 'annulee'; $masquee = date_masquee($r); ?>
      <li<?= $r['date'] < $jour ? ' class="passee"' : '' ?> data-rep="<?= (int) $r['id'] ?>" data-affichage="<?= $annulee ? 'annulee' : ($masquee ? 'masquee' : 'affichee') ?>">
        <span class="item__titre"><?= $annulee ? '<s>' : '' ?><?= e(date_fr($r['date'], true)) ?><?= $r['heure'] ? ', ' . e(heure_fr($r['heure'])) : '' ?><?= $annulee ? '</s>' : '' ?></span>
        <span><?= $annulee || $masquee ? etiquette_date($r) : '<span class="puce puce--ok" title="Cette date suit le statut du concert.">affichée</span>' ?>
          <?php if ($annulee && $r['raison'] !== ''): ?> <span class="discret"><?= e($r['raison']) ?></span><?php endif; ?>
        </span>
        <?php if (lieu($r, $c, 'ville') !== '' && $r['ville_en'] !== ''): ?><span class="discret"><?= e(implode(', ', array_filter([lieu($r, $c, 'ville'), lieu($r, $c, 'salle')], 'strlen'))) ?></span><?php endif; ?>
        <?php if ($r['lien_source'] !== ''): ?><span class="discret">Source : <a href="<?= e($r['lien_source']) ?>" target="_blank" rel="noopener"><?= e(couper(preg_replace('#^https?://#', '', $r['lien_source']), 44)) ?></a></span><?php endif; ?>
        <?php if (($h = heure_artiste($r['date'], $r['heure'], $c['fuseau'])) !== '' && $c['fuseau'] !== reglage('fuseau')): ?><span class="discret">Heure de l'artiste : <?= e($h) ?></span><?php endif; ?>
        <form method="post" action="<?= e(url('concert', ['id' => $id])) ?>" class="item__actions"><?= champ_csrf() ?><input type="hidden" name="action" value="date"><input type="hidden" name="rep" value="<?= (int) $r['id'] ?>">
          <?php if ($annulee): ?><button type="submit" name="quoi" value="retablir" class="bouton bouton--petit">Rétablir cette date</button>
          <?php elseif ($masquee): ?><button type="submit" name="quoi" value="afficher" class="bouton bouton--petit bouton--doux">Afficher cette date</button>
          <?php else: ?><button type="submit" name="quoi" value="masquer" class="bouton bouton--petit">Masquer cette date</button><?php endif; ?>
        </form>
      </li>
    <?php endforeach; ?>
    </ul>
  </div>

  <?php $notes = bd_lignes('SELECT n.*, c.nom FROM notes_artiste n JOIN comptes c ON c.id = n.compte_id WHERE n.concert_id = ? ORDER BY n.id DESC', [$id]); if ($notes): ?>
  <div class="carte">
    <h2>Notes de l'artiste</h2>
    <ul class="items">
    <?php foreach ($notes as $n): ?>
      <li>
        <span><?= nl2br(e($n['texte'])) ?></span>
        <span class="discret"><?= e($n['nom']) ?>, <?= e(horodatage_fr($n['cree_le'])) ?> · <?= $n['statut'] === 'traitee' ? 'traitée' : 'à traiter' ?></span>
        <?php if ($n['statut'] === 'a_traiter'): ?>
        <form method="post" class="item__actions"><?= champ_csrf() ?><input type="hidden" name="action" value="note"><input type="hidden" name="note" value="<?= (int) $n['id'] ?>"><button type="submit" class="bouton bouton--petit">Marquer comme traitée</button></form>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <div class="carte">
    <h2>Journal</h2>
    <?= journal_afficher(journal_objet('concert', $id, 25)) ?>
  </div>
</div>
<?php endif; ?>
</div>
