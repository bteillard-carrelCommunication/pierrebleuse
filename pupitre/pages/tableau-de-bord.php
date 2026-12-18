<?php
/**
 * Tableau de bord : l'accueil de Pupitre. Ce qui arrive, ce qui attend, ce qui cloche, et de quoi
 * y aller vite.
 *
 *   quatre tuiles            points de vigilance, actions à réaliser, prochain concert, état du site ;
 *   Prochains concerts       les dates à venir, heure de la salle et heure de l'artiste ;
 *   Actions à réaliser       ce qui attend une validation, puis les alertes de niveau « action » ;
 *   Dernières actualisations du site : publications, contenus modifiés ;
 *   Points de vigilance      les alertes prioritaires, puis les informations ;
 *   Prochaines échéances     embargos, actions de communication datées ;
 *   Dernières publications   ce qui a été publié sur les réseaux ou envoyé par lettre ;
 *   Raccourcis               en haut, par défaut.
 *
 * Chaque bloc a sa clé. Le bouton « Mise en page » les rend déplaçables : on les fait glisser par leur
 * poignée (ou l'on emploie leurs flèches) entre trois zones, « haut » (toute la largeur), « gauche » et
 * « droite ». La disposition est enregistrée pour le compte (ajax/preferences.php, comptes.preferences) ;
 * un bloc ajouté plus tard à Pupitre prend sa place d'origine chez tout le monde.
 *
 * Tout chiffre est lu dans la base : rien n'est estimé, rien n'est inventé. Un bloc sans donnée le dit.
 */

defined('PUPITRE') or exit;

$titre = 'Tableau de bord';
$jour = aujourdhui();

/* Les trois gestes du bloc « Actions à réaliser », un par un ou en masse. Chacun rend vrai s'il a fait quelque chose. */
$decider_compte = function (int $id, string $etat): bool {
    $c = bd_ligne("SELECT x.*, a.nom FROM annuaire_comptes x JOIN annuaire a ON a.id = x.fiche_id WHERE x.id = ? AND x.etat = 'propose'", [$id]);
    if (!$c || !in_array($etat, ['verifie', 'a_revoir'], true)) return false;
    bd_modifier('annuaire_comptes', ['etat' => $etat], ['id' => $c['id']]);
    if ($c['reseau'] === 'site' && $etat === 'verifie' && trim((string) bd_valeur('SELECT site FROM annuaire WHERE id = ?', [$c['fiche_id']])) === '') {
        objet_enregistrer('annuaire', (int) $c['fiche_id'], ['site' => $c['adresse']], 'fiche', $c['nom']);       // le site officiel proposé par l'IA devient celui de la fiche
    }
    journaliser('validation', 'fiche', (int) $c['fiche_id'], $c['nom'] . ', compte ' . $c['reseau'], ['etat' => $c['etat']], ['etat' => $etat]);
    $GLOBALS['donnees_modifiees'] = true;
    return true;
};
$traiter_note = function (int $id): bool {
    $n = bd_ligne("SELECT n.*, c.titre_en FROM notes_artiste n JOIN concerts c ON c.id = n.concert_id WHERE n.id = ? AND n.statut = 'a_traiter'", [$id]);
    if (!$n) return false;
    bd_modifier('notes_artiste', ['statut' => 'traitee', 'traitee_par' => compte()['id'], 'traitee_le' => date('Y-m-d H:i:s')], ['id' => $n['id']]);
    journaliser('note', 'concert', (int) $n['concert_id'], $n['titre_en'] . ', note de l\'artiste traitée', ['statut' => 'a_traiter'], ['statut' => 'traitee']);
    return true;
};
$decider_alerte = function (int $id, string $quoi): bool {
    if (!bd_valeur("SELECT COUNT(*) FROM alertes WHERE id = ? AND etat = 'ouverte'", [$id])) return false;
    if ($quoi === 'reporter') alerte_reporter($id); else alerte_ignorer($id);
    return true;
};

if (est_post()) {
    $action = recu('action');
    if ($action === 'alerte' && ($a = bd_ligne('SELECT * FROM alertes WHERE id = ?', [recu_entier('id') ?? 0]))) {
        if (recu('quoi') === 'reporter') { alerte_reporter((int) $a['id']); message('ok', 'Alerte reportée d\'une semaine.'); }
        elseif (recu('quoi') === 'ignorer') { alerte_ignorer((int) $a['id']); message('ok', 'Alerte ignorée : elle reviendra si son sujet change.'); }
        elseif (recu('quoi') === 'rouvrir') { alerte_rouvrir((int) $a['id']); message('ok', 'Alerte rouverte.'); }
    } elseif ($action === 'compte_social' && in_array(recu('etat'), ['verifie', 'a_revoir'], true)) {
        if ($decider_compte(recu_entier('id') ?? 0, recu('etat'))) message('ok', recu('etat') === 'verifie' ? 'Compte vérifié.' : 'Compte marqué « à revoir ».');
    } elseif ($action === 'note') {
        if ($traiter_note(recu_entier('id') ?? 0)) message('ok', 'Note marquée comme traitée.');
    } elseif ($action === 'lot') {
        // en masse : les cases cochées portent « nature:identifiant » (compte, note, alerte) ; un geste qui ne vaut pas pour une nature la laisse en place
        $quoi = recu('quoi');
        $faits = ['compte' => 0, 'note' => 0, 'alerte' => 0];
        $laisses = 0;
        foreach (array_slice(array_unique(is_array($_POST['sel'] ?? null) ? $_POST['sel'] : []), 0, 300) as $x) {
            if (!is_string($x) || !preg_match('/^(compte|note|alerte):(\d+)$/', $x, $m)) continue;
            $id = (int) $m[2];
            $fait = match (true) {
                $m[1] === 'compte' && in_array($quoi, ['valider', 'refuser'], true) => $decider_compte($id, $quoi === 'valider' ? 'verifie' : 'a_revoir'),
                $m[1] === 'note' && $quoi === 'valider' => $traiter_note($id),
                $m[1] === 'alerte' && in_array($quoi, ['reporter', 'ignorer'], true) => $decider_alerte($id, $quoi),
                default => false,
            };
            if ($fait) $faits[$m[1]]++; else $laisses++;
        }
        $dits = [];
        if ($faits['compte']) $dits[] = pluriel($faits['compte'], $quoi === 'valider' ? 'compte validé' : 'compte refusé', $quoi === 'valider' ? 'comptes validés' : 'comptes refusés');
        if ($faits['note']) $dits[] = pluriel($faits['note'], 'note traitée', 'notes traitées');
        if ($faits['alerte']) $dits[] = pluriel($faits['alerte'], $quoi === 'reporter' ? 'alerte reportée d\'une semaine' : 'alerte ignorée', $quoi === 'reporter' ? 'alertes reportées d\'une semaine' : 'alertes ignorées');
        if ($dits) message('ok', ucfirst(implode(', ', $dits)) . '.' . ($laisses ? ' ' . pluriel($laisses, 'ligne laissée', 'lignes laissées') . ' en place : ce geste ne s\'y applique pas.' : ''));
        else message('alerte', $laisses ? 'Rien de fait : ce geste ne s\'applique pas à ce qui est coché.' : 'Cochez d\'abord les lignes à traiter.');
    } elseif ($action === 'lancer') {
        $ok = taches_lancer_en_fond();
        message($ok ? 'ok' : 'alerte', $ok ? 'Les tâches de fond sont lancées.' : 'Ce poste ne permet pas de lancer les tâches d\'ici : elles attendront le cron.');
    } elseif ($action === 'bord_defaut') {
        preference_ecrire('bord', null);
        message('ok', 'Le tableau de bord a retrouvé sa disposition d\'origine.');
    } elseif ($action === 'recalculer') {
        message('ok', 'Alertes recalculées : ' . pluriel(alertes_recalculer(), 'ouverte', 'ouvertes') . '.');
    }
    // retour au centre de notifications : avec le niveau, le type et le classement que l'on y avait choisis
    $filtres_retour = [];
    if (recu('retour') === 'notifications') {
        parse_str(recu('retour_filtres'), $recus);
        foreach (['niveau', 'type', 'tri'] as $k) if (isset($recus[$k]) && is_string($recus[$k]) && $recus[$k] !== '') $filtres_retour[$k] = mb_substr($recus[$k], 0, 120);
    }
    rediriger(recu('retour') === 'notifications' ? url('notifications', $filtres_retour) : url('bord'));
}

travaux_reguliers();         // sur un poste sans cron : aperçus expirés, invitations à déposer des images (J-2)

// ---------- ce que l'écran montre ----------
$fuseau_artiste = reglage('fuseau');
$a_venir = agenda_representations(['sauf_annulees' => true, 'du' => $jour]);
$prochains = array_slice($a_venir, 0, 6);
$prochain = $a_venir[0] ?? null;

// ce qui attend une validation
$imports = bd_lignes("SELECT i.*, (SELECT COUNT(*) FROM import_lignes l WHERE l.import_id = i.id AND l.decision = 'en_attente') AS attente
    FROM imports i WHERE i.statut IN ('a_valider', 'depose', 'lecture') ORDER BY i.id DESC");
// les comptes proposés : la liste en montre trente à la fois, le compte les dit tous (sinon le chiffre ne bouge pas tant qu'il en reste plus de trente)
$comptes_proposes = bd_lignes("SELECT x.*, a.nom FROM annuaire_comptes x JOIN annuaire a ON a.id = x.fiche_id WHERE x.etat = 'propose' ORDER BY x.id DESC LIMIT 30");
$n_comptes = (int) bd_valeur("SELECT COUNT(*) FROM annuaire_comptes x JOIN annuaire a ON a.id = x.fiche_id WHERE x.etat = 'propose'");
$notes = bd_lignes("SELECT n.*, c.titre_en, k.nom FROM notes_artiste n JOIN concerts c ON c.id = n.concert_id JOIN comptes k ON k.id = n.compte_id WHERE n.statut = 'a_traiter' ORDER BY n.id DESC");
$logos_proposes = logos_a_valider();          // logos de médias trouvés par la recherche automatique (inclus/logos.php)
$a_valider = count($imports) + $n_comptes + count($notes) + count($logos_proposes);

// alertes, par niveau
$alertes = alertes_lire();
$par_niveau = ['prioritaire' => [], 'action' => [], 'info' => []];
foreach ($alertes as $a) $par_niveau[isset($par_niveau[$a['niveau'] ?? '']) ? $a['niveau'] : 'action'][] = $a;
$cachees = (int) bd_valeur("SELECT COUNT(*) FROM alertes WHERE etat <> 'ouverte'");
$n_actions = $a_valider + count($par_niveau['action']);

// le site
$derniere = publication_derniere();
try { $ecarts = publication_etat()['ecarts']; } catch (Throwable $e) { $ecarts = null; }
$publications_site = bd_lignes("SELECT * FROM publications WHERE annulee = 0 AND nature = 'publication' ORDER BY id DESC LIMIT 3");
$actualisations = bd_lignes("SELECT * FROM journal WHERE objet_type NOT IN ('site', 'communication', 'import', 'compte', 'sauvegarde', 'base', 'reprise') AND action IN ('creation', 'modification', 'suppression', 'statut', 'validation')
    ORDER BY id DESC LIMIT 6");

// échéances des trente prochains jours (et celles qui sont passées sans avoir été tenues)
$horizon = ajouter_jours($jour, 30);
$echeances = [];
foreach (bd_lignes("SELECT r.id, r.date, r.embargo_le, r.concert_id, c.titre_en FROM representations r JOIN concerts c ON c.id = r.concert_id
                    WHERE r.statut = 'embargo' AND r.embargo_le IS NOT NULL AND r.embargo_le <= ? ORDER BY r.embargo_le", [$horizon]) as $r) {
    $echeances[] = ['date' => $r['embargo_le'], 'titre' => 'Fin d\'embargo · ' . $r['titre_en'], 'detail' => 'concert du ' . date_fr($r['date']) . ($r['embargo_le'] <= $jour ? ' : l\'annonce peut être faite' : ''),
        'lien' => url('concert', ['id' => $r['concert_id']]), 'retard' => $r['embargo_le'] <= $jour, 'icone' => 'embargo'];
}
foreach (communications_lister(['au' => $horizon]) as $k) {
    if ($k['statut'] === 'publiee' || !$k['prevue_le']) continue;
    $echeances[] = ['date' => substr($k['prevue_le'], 0, 10), 'titre' => (CANAUX[$k['canal']][0] ?? '') . ' · ' . communication_libelle($k), 'detail' => mb_strtolower(communication_statut($k)) . ($k['concerts'] ? ' · ' . implode(', ', $k['concerts']) : ''),
        'lien' => url('communication', ['id' => $k['id']]), 'retard' => $k['prevue_le'] < date('Y-m-d H:i:s'), 'icone' => CANAUX[$k['canal']][1] ?? 'social'];
}
usort($echeances, fn($x, $y) => $x['date'] <=> $y['date']);

// communication : ce qui a été publié
$publiees = communications_lister(['statut' => 'publiee', 'recentes' => true, 'limite' => 5]);

$prenom = preg_split('/\s+/u', trim((string) (compte()['nom'] ?? '')))[0] ?? '';
$dans = function (string $date) use ($jour): string {
    $n = (int) round((strtotime($date . ' 12:00') - strtotime($jour . ' 12:00')) / 86400);
    return $n <= 0 ? 'aujourd\'hui' : ($n === 1 ? 'demain' : 'dans ' . $n . ' jours');
};
$libelles_action = ['creation' => 'Création', 'modification' => 'Modification', 'suppression' => 'Suppression', 'statut' => 'Changement de statut', 'validation' => 'Validation'];
$boutons_alerte = function (array $a): string {
    $f = fn(string $quoi, string $libelle) => '<form method="post">' . champ_csrf() . '<input type="hidden" name="action" value="alerte"><input type="hidden" name="id" value="' . (int) $a['id'] . '"><input type="hidden" name="quoi" value="' . $quoi . '">'
        . '<button type="submit" class="bouton bouton--petit">' . $libelle . '</button></form>';
    return '<a class="bouton bouton--petit bouton--doux" href="' . e(chemin_pupitre() . '/index.php?' . $a['lien']) . '">Traiter</a>' . $f('reporter', 'Reporter d\'une semaine') . $f('ignorer', 'Ignorer');
};

// ---------- mise en page : les blocs, leurs zones, la disposition du compte ----------
const BORD_DEFAUT = ['haut' => ['raccourcis', 'synthese'], 'gauche' => ['concerts', 'actions', 'site'], 'droite' => ['vigilance', 'echeances', 'publications']];
$blocs = [];
/* Ce qui permet de déplacer un bloc : deux flèches et un changement de zone pour le clavier, une poignée pour la souris et le doigt. */
$outils = fn(string $nom) => '<span class="bord__outils">'
    . '<button type="button" class="outil" data-glisser-avant title="Monter" aria-label="Monter le bloc « ' . e($nom) . ' »">' . icone('monter') . '</button>'
    . '<button type="button" class="outil" data-glisser-apres title="Descendre" aria-label="Descendre le bloc « ' . e($nom) . ' »">' . icone('descendre') . '</button>'
    . '<button type="button" class="outil" data-bord-zone title="Changer de zone : en haut, à gauche, à droite" aria-label="Changer de zone le bloc « ' . e($nom) . ' »">' . icone('deplacer') . '</button>'
    . '<span class="poignee" data-poignee title="Faire glisser ce bloc">' . icone('poignee') . '</span></span>';
?>
<div class="accueil">
  <div>
    <h1><?= $prenom !== '' ? 'Bonjour ' . e($prenom) : 'Tableau de bord' ?></h1>
    <p><?= e(ucfirst(date_fr($jour, true))) ?><?= $prochain ? ' · prochain concert ' . e($dans($prochain['date'])) : '' ?></p>
  </div>
  <div class="titre__actions">
    <?php if (peut('agenda')): ?><a class="bouton" href="<?= e(url('concert', ['id' => 'nouveau'])) ?>"><?= icone('plus') ?>Nouveau concert</a><?php endif; ?>
    <?php if (peut('communication')): ?><a class="bouton bouton--doux" href="<?= e(url('communication', ['id' => 'nouvelle'])) ?>"><?= icone('communication') ?>Prévoir une communication</a><?php endif; ?>
    <button type="button" class="bouton" data-bord-edition aria-pressed="false" title="Déplacer les blocs du tableau de bord"><?= icone('deplacer') ?><span data-bord-libelle>Mise en page</span></button>
  </div>
</div>
<div class="encart encart--bord" data-bord-aide hidden>
  <?= icone('deplacer') ?>
  <span><strong>Mise en page.</strong> Faites glisser un bloc par sa poignée, ou employez ses flèches, pour le déplacer : en haut sur toute la largeur, à gauche ou à droite. La disposition vaut pour votre compte. <span data-bord-etat role="status" aria-live="polite"></span></span>
  <form method="post"><?= champ_csrf() ?><button type="submit" name="action" value="bord_defaut" class="bouton bouton--petit bouton--sombre">Rétablir la disposition d'origine</button></form>
</div>

<?php ob_start(); ?>
<section class="bloc-nu" data-bloc="synthese" data-glisser-element aria-label="Synthèse">
  <div class="bloc__tete bloc__tete--edition"><h2 class="libelle">Synthèse</h2><?= $outils('Synthèse') ?></div>
<div class="tuiles">
  <?= tuile('alerte', 'Points de vigilance', count($par_niveau['prioritaire']) ? 'à traiter sans attendre' : 'aucune alerte prioritaire', ['lien' => '#b-vigilance', 'chiffre' => count($par_niveau['prioritaire']), 'classe' => 'tuile--vigilance']) ?>
  <?= tuile('actions', 'Actions à réaliser', $n_actions ? ($a_valider ? pluriel($a_valider, 'validation en attente', 'validations en attente') : 'à traiter') : 'rien n\'attend', ['lien' => '#b-actions', 'chiffre' => $n_actions, 'classe' => 'tuile--actions']) ?>
  <?php if ($prochain): ?>
    <?= tuile('concerts', 'Prochain concert', ucfirst($dans($prochain['date'])) . ' · ' . $prochain['titre_en'], ['lien' => url('concert', ['id' => $prochain['concert_id']]), 'classe' => 'tuile--calme']) ?>
  <?php else: ?>
    <?= tuile('concerts', 'Prochain concert', 'aucune date à venir', ['lien' => url('agenda'), 'classe' => 'tuile--calme']) ?>
  <?php endif; ?>
  <?php if ($ecarts === null): ?>
    <?= tuile('alerte', 'Site introuvable', 'vérifier sa racine dans les réglages', ['lien' => url('reglages'), 'classe' => 'tuile--plein']) ?>
  <?php elseif ($ecarts): ?>
    <?= tuile('publier', 'Publier le site', pluriel($ecarts, 'modification attend', 'modifications attendent'), ['lien' => url('site'), 'classe' => 'tuile--plein']) ?>
  <?php else: ?>
    <?= tuile('ok', 'Site à jour', $derniere ? 'publié ' . il_y_a($derniere['cree_le']) : 'aucune publication encore', ['lien' => url('site'), 'classe' => 'tuile--plein']) ?>
  <?php endif; ?>
</div>
</section>
<?php $blocs['synthese'] = ob_get_clean(); ?>

<?php /* les blocs sont d'abord composés un à un, puis posés dans leurs zones */ ?>
    <?php ob_start(); ?>
    <section class="carte" data-bloc="concerts" data-glisser-element aria-labelledby="b-concerts">
      <div class="bloc__tete"><h2 id="b-concerts">Prochains concerts</h2><span class="bloc__compte"><?= count($a_venir) ?></span><a class="bloc__lien" href="<?= e(url('agenda')) ?>">Tous les concerts</a><?= $outils('Prochains concerts') ?></div>
      <?php if (!$prochains): ?>
        <?= etat_vide('concerts', 'Aucune date à venir', 'Les prochaines dates apparaîtront ici dès qu\'elles seront dans l\'agenda.', peut('agenda') ? '<a class="bouton bouton--petit" href="' . e(url('concert', ['id' => 'nouveau'])) . '">Nouveau concert</a>' : '') ?>
      <?php else: ?>
      <ul class="liste-dates">
        <?php foreach ($prochains as $r): $ici = heure_artiste($r['date'], $r['heure'], $r['fuseau']); ?>
          <li>
            <?= pastille_date($r['date'], $r['date'] === $jour ? 'pastille-date--jour' : '') ?>
            <div class="liste-dates__corps">
              <a class="liste-dates__titre" href="<?= e(url('concert', ['id' => $r['concert_id']])) ?>"><?= e($r['titre_en']) ?></a>
              <span class="liste-dates__detail"><?= e(implode(', ', array_filter([$r['lieu_salle'], $r['lieu_ville'], $r['lieu_pays']], 'strlen'))) ?: 'lieu à renseigner' ?></span>
              <span class="liste-dates__detail">
                <?php if ($r['type'] === 'disque'): ?>Parution
                <?php elseif ($r['heure']): ?><?= e(heure_fr($r['heure'])) ?> heure de la salle<?= $ici !== '' ? ' · ' . e($ici) . ' heure de l\'artiste' : ($r['fuseau'] === '' ? ' · fuseau de la salle à préciser' : '') ?>
                <?php else: ?><span class="puce puce--alerte">heure à renseigner</span><?php endif; ?>
              </span>
            </div>
            <div class="liste-dates__fin"><?= etiquette_publication((string) $r['publication'], $r['publier_le']) ?> <?= etiquette_date($r) ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <?php $blocs['concerts'] = ob_get_clean(); ?>

    <?php ob_start(); ?>
    <section class="carte" data-bloc="actions" data-glisser-element aria-labelledby="b-actions">
      <div class="bloc__tete"><h2 id="b-actions">Actions à réaliser</h2><span class="bloc__compte"><?= $n_actions ?></span><a class="bloc__lien" href="<?= e(url('notifications')) ?>">Centre de notifications</a><?= $outils('Actions à réaliser') ?></div>
      <?php if (!$n_actions): ?><?= etat_vide('ok', 'Rien n\'attend', 'Aucune validation en attente, aucune action à traiter.') ?><?php endif; ?>
      <div id="b-valider">
      <?php if ($a_valider): ?>
        <h3>À valider</h3>
        <?php if ($comptes_proposes || $notes): ?>
        <?php /* en masse : les cases des lignes sont reliées à ce formulaire par leur attribut form (une ligne a déjà ses propres formulaires) */ ?>
        <form method="post" class="lot" id="lot-valider" data-lot="sel[]"><?= champ_csrf() ?><input type="hidden" name="action" value="lot">
          <button type="button" class="bouton bouton--petit" data-cocher="sel[]">Tout cocher</button>
          <span class="lot__compte" data-lot-compte role="status">rien de coché</span>
          <button type="submit" name="quoi" value="valider" class="bouton bouton--petit bouton--doux" title="Comptes cochés : vérifiés ; notes cochées : traitées">Valider</button>
          <button type="submit" name="quoi" value="refuser" class="bouton bouton--petit" title="Comptes cochés : marqués « à revoir »" data-confirmer="Refuser les comptes cochés ? Ils seront marqués « à revoir » dans l'annuaire.">Refuser</button>
        </form>
        <?php endif; ?>
        <?php if ($n_comptes > count($comptes_proposes)): ?><p class="aide"><?= count($comptes_proposes) ?> comptes proposés sur <?= $n_comptes ?> sont listés ici : les suivants arrivent à mesure que vous traitez ceux-ci.</p><?php endif; ?>
        <ul class="items">
        <?php foreach ($imports as $i): ?>
          <li><span class="item__titre">Extrait de l'agence<?= $i['date_extrait'] ? ' du ' . e(date_fr($i['date_extrait'])) : '' ?></span>
            <span><?= $i['statut'] === 'a_valider' ? e(pluriel((int) $i['attente'], 'changement en attente', 'changements en attente')) : 'lecture en cours' ?></span>
            <div class="item__actions"><a class="bouton bouton--petit bouton--doux" href="<?= e(url('import', ['id' => $i['id']])) ?>"><?= $i['statut'] === 'a_valider' ? 'Valider, corriger, refuser' : 'Suivre' ?></a></div></li>
        <?php endforeach; ?>
        <?php foreach ($comptes_proposes as $c): ?>
          <li class="item--case"><input type="checkbox" class="item__case" form="lot-valider" name="sel[]" value="compte:<?= (int) $c['id'] ?>" aria-label="Cocher le compte de <?= e($c['nom']) ?>">
            <span class="item__titre"><?= e($c['nom']) ?> · <?= e(RESEAUX_CONNUS[$c['reseau']] ?? $c['reseau']) ?></span>
            <span><?= $c['reseau'] === 'site' ? 'Site proposé' : 'Compte proposé' ?> : <a href="<?= e($c['adresse']) ?>" target="_blank" rel="noopener"><?= e($c['adresse']) ?></a></span>
            <?php if (($c['source'] ?? '') !== ''): ?><span class="discret"><?= ($c['origine'] ?? '') === 'ia' ? 'Trouvé par l\'IA sur ' : 'Source : ' ?><a href="<?= e($c['source']) ?>" target="_blank" rel="noopener"><?= e(couper(preg_replace('#^https?://#', '', $c['source']), 60)) ?></a></span><?php endif; ?>
            <div class="item__actions">
              <form method="post"><?= champ_csrf() ?><input type="hidden" name="action" value="compte_social"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="etat" value="verifie"><button type="submit" class="bouton bouton--petit bouton--doux">Valider</button></form>
              <a class="bouton bouton--petit" href="<?= e(url('fiche', ['id' => $c['fiche_id']])) ?>">Corriger</a>
              <form method="post"><?= champ_csrf() ?><input type="hidden" name="action" value="compte_social"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="etat" value="a_revoir"><button type="submit" class="bouton bouton--petit">Refuser</button></form>
            </div></li>
        <?php endforeach; ?>
        <?php foreach ($logos_proposes as $l): ?>
          <li><span class="item__titre"><?= e($l['nom']) ?> · logo</span>
            <span>Logo proposé par Pupitre : tant qu'il n'est pas validé, le site écrit le nom du média.</span>
            <div class="item__actions"><a class="bouton bouton--petit bouton--doux" href="<?= e(url('fiche', ['id' => $l['id']])) ?>#logo">Voir et valider</a></div></li>
        <?php endforeach; ?>
        <?php foreach ($notes as $n): ?>
          <li class="item--case"><input type="checkbox" class="item__case" form="lot-valider" name="sel[]" value="note:<?= (int) $n['id'] ?>" aria-label="Cocher la note de <?= e($n['nom']) ?>">
            <span class="item__titre">Note de <?= e($n['nom']) ?> · <?= e($n['titre_en']) ?></span>
            <span><?= nl2br(e($n['texte'])) ?></span><span class="discret"><?= e(horodatage_fr($n['cree_le'])) ?></span>
            <div class="item__actions">
              <a class="bouton bouton--petit" href="<?= e(url('concert', ['id' => $n['concert_id']])) ?>">Ouvrir la fiche</a>
              <form method="post"><?= champ_csrf() ?><input type="hidden" name="action" value="note"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>"><button type="submit" class="bouton bouton--petit bouton--doux">Traitée</button></form>
            </div></li>
        <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      </div>
      <?php if ($par_niveau['action']): ?>
        <?php if ($a_valider): ?><h3 style="margin-top:1.2rem">À traiter</h3><?php endif; ?>
        <form method="post" class="lot" id="lot-traiter" data-lot="sel[]"><?= champ_csrf() ?><input type="hidden" name="action" value="lot">
          <button type="button" class="bouton bouton--petit" data-cocher="sel[]">Tout cocher</button>
          <span class="lot__compte" data-lot-compte role="status">rien de coché</span>
          <button type="submit" name="quoi" value="reporter" class="bouton bouton--petit">Reporter d'une semaine</button>
          <button type="submit" name="quoi" value="ignorer" class="bouton bouton--petit" data-confirmer="Ignorer les alertes cochées ? Chacune reviendra si son sujet change.">Ignorer</button>
        </form>
        <ul class="items">
        <?php foreach ($par_niveau['action'] as $a): ?>
          <li class="item--case"><input type="checkbox" class="item__case" form="lot-traiter" name="sel[]" value="alerte:<?= (int) $a['id'] ?>" aria-label="Cocher : <?= e(couper($a['message'], 80)) ?>">
            <span class="item__titre"><?= e(TYPES_ALERTE[$a['type']] ?? $a['type']) ?></span>
            <span><?= e($a['message']) ?></span>
            <div class="item__actions"><?= $boutons_alerte($a) ?></div></li>
        <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
    <?php $blocs['actions'] = ob_get_clean(); ?>

    <?php ob_start(); ?>
    <section class="carte" data-bloc="site" data-glisser-element aria-labelledby="b-site">
      <div class="bloc__tete"><h2 id="b-site">Dernières actualisations du site</h2><a class="bloc__lien" href="<?= e(url('site')) ?>">Publication</a><?= $outils('Dernières actualisations du site') ?></div>
      <?php if ($ecarts): ?><p class="encart"><?= icone('publier') ?><span><strong><?= e(pluriel($ecarts, 'modification attend', 'modifications attendent')) ?> d'être publiée<?= $ecarts > 1 ? 's' : '' ?>.</strong> Le site ne change pas tant que vous n'avez pas publié.</span></p><?php endif; ?>
      <?php if (!$publications_site && !$actualisations): ?>
        <?= etat_vide('site', 'Rien encore', 'Les publications du site et les contenus modifiés apparaîtront ici.') ?>
      <?php endif; ?>
      <?php if ($publications_site): ?>
        <h3<?= $ecarts ? ' style="margin-top:1.2rem"' : '' ?>>Publications</h3>
        <ul class="fil-activite fil-activite--publication">
          <?php foreach ($publications_site as $p): $f = json_decode((string) $p['fichiers'], true) ?: []; $nf = count($f['remplaces'] ?? []) + count($f['crees'] ?? []); ?>
            <li><span class="fil-activite__quoi">Site publié · version <?= e($p['version']) ?></span>
              <span class="fil-activite__qui"><?= e(horodatage_fr($p['cree_le'])) ?> · <?= e($p['compte_nom']) ?><?= $nf ? ' · ' . e(pluriel($nf, 'fichier', 'fichiers')) : '' ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if ($actualisations): ?>
        <h3 style="margin-top:1.2rem">Contenus modifiés</h3>
        <ul class="fil-activite">
          <?php foreach ($actualisations as $l): ?>
            <li><span class="fil-activite__quoi"><?= e($libelles_action[$l['action']] ?? $l['action']) ?> · <?= e(couper($l['objet_libelle'], 90)) ?></span>
              <span class="fil-activite__qui"><?= e(il_y_a($l['cree_le'])) ?> · <?= e($l['compte_nom'] ?: '—') ?></span></li>
          <?php endforeach; ?>
        </ul>
        <?php if (peut('journal')): ?><p class="actions"><a class="bouton bouton--petit" href="<?= e(url('journal')) ?>">Tout le journal</a></p><?php endif; ?>
      <?php endif; ?>
    </section>
    <?php $blocs['site'] = ob_get_clean(); ?>
    <?php ob_start(); ?>
    <section class="carte" data-bloc="vigilance" data-glisser-element aria-labelledby="b-vigilance">
      <div class="bloc__tete"><h2 id="b-vigilance">Points de vigilance</h2><span class="bloc__compte"><?= count($par_niveau['prioritaire']) ?></span><?= $outils('Points de vigilance') ?></div>
      <?php if (!$par_niveau['prioritaire']): ?><?= etat_vide('bouclier', 'Aucune alerte prioritaire', 'Pas d\'échéance dépassée, rien qui cloche.') ?><?php else: ?>
      <div>
        <?php foreach ($par_niveau['prioritaire'] as $a): ?>
          <?= notification_afficher(['niveau' => 'prioritaire', 'icone' => 'alerte', 'type' => TYPES_ALERTE[$a['type']] ?? $a['type'], 'message' => $a['message'], 'quand' => null], $boutons_alerte($a)) ?>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ($par_niveau['info']): ?>
        <details style="margin-top:1rem"><summary>Informations (<?= count($par_niveau['info']) ?>) : à savoir, rien ne presse</summary>
          <ul class="items">
          <?php foreach ($par_niveau['info'] as $a): ?>
            <li><span class="item__titre"><?= e(TYPES_ALERTE[$a['type']] ?? $a['type']) ?></span><span><?= e($a['message']) ?></span>
              <div class="item__actions"><?= $boutons_alerte($a) ?></div></li>
          <?php endforeach; ?>
          </ul>
        </details>
      <?php endif; ?>
      <?php if ($cachees): ?>
        <details style="margin-top:.8rem"><summary>Alertes reportées ou ignorées (<?= $cachees ?>)</summary>
          <ul class="items"><?php foreach (alertes_lire(true) as $a): if ($a['etat'] === 'ouverte') continue; ?>
            <li><span><?= e($a['message']) ?></span><span class="discret"><?= $a['etat'] === 'reportee' ? 'reportée au ' . e(date_fr($a['reportee_au'])) : 'ignorée' ?></span>
              <form method="post" class="item__actions"><?= champ_csrf() ?><input type="hidden" name="action" value="alerte"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="quoi" value="rouvrir"><button type="submit" class="bouton bouton--petit">Rouvrir</button></form></li>
          <?php endforeach; ?></ul>
        </details>
      <?php endif; ?>
    </section>
    <?php $blocs['vigilance'] = ob_get_clean(); ?>

    <?php ob_start(); ?>
    <section class="carte" data-bloc="echeances" data-glisser-element aria-labelledby="b-echeances">
      <div class="bloc__tete"><h2 id="b-echeances">Prochaines échéances</h2><span class="bloc__compte"><?= count($echeances) ?></span><?php if (peut('communication')): ?><a class="bloc__lien" href="<?= e(url('editorial')) ?>">Calendrier éditorial</a><?php endif; ?><?= $outils('Prochaines échéances') ?></div>
      <?php if (!$echeances): ?>
        <?= etat_vide('horloge', 'Aucune échéance dans les trente jours', 'Fins d\'embargo et actions de communication datées apparaîtront ici.') ?>
      <?php else: ?>
      <ul class="liste-dates">
        <?php foreach (array_slice($echeances, 0, 6) as $x): ?>
          <li>
            <?= pastille_date($x['date'], $x['retard'] ? 'pastille-date--alerte' : '') ?>
            <div class="liste-dates__corps"><a class="liste-dates__titre" href="<?= e($x['lien']) ?>"><?= e($x['titre']) ?></a><span class="liste-dates__detail"><?= e($x['detail']) ?></span></div>
            <div class="liste-dates__fin"><?= $x['retard'] ? '<span class="puce puce--erreur">' . icone('alerte') . 'date passée</span>' : '<span class="discret">' . e($dans($x['date'])) . '</span>' ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <?php $blocs['echeances'] = ob_get_clean(); ?>

    <?php if (peut('communication')): ?>
    <?php ob_start(); ?>
    <section class="carte" data-bloc="publications" data-glisser-element aria-labelledby="b-publications">
      <div class="bloc__tete"><h2 id="b-publications">Dernières publications</h2><a class="bloc__lien" href="<?= e(url('social')) ?>">Social Media</a><?= $outils('Dernières publications') ?></div>
      <?php if (!$publiees): ?>
        <?= etat_vide('social', 'Aucune publication enregistrée', 'Les publications des réseaux et les lettres envoyées apparaîtront ici une fois notées dans Pupitre.', '<a class="bouton bouton--petit" href="' . e(url('communication', ['id' => 'nouvelle'])) . '">Enregistrer une publication</a>') ?>
      <?php else: ?>
      <ul class="items">
        <?php foreach ($publiees as $k): ?>
          <li><span class="en-ligne"><?= canal_afficher($k['canal']) ?> <span class="discret"><?= e(il_y_a($k['publiee_le'])) ?></span></span>
            <a class="item__titre" href="<?= e(url('communication', ['id' => $k['id']])) ?>"><?= e(communication_libelle($k)) ?></a>
            <?php if ($k['concerts']): ?><span class="discret"><?= e(implode(' · ', $k['concerts'])) ?></span><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <?php $blocs['publications'] = ob_get_clean(); ?>
    <?php endif; ?>

    <?php ob_start(); ?>
    <section class="carte" data-bloc="raccourcis" data-glisser-element aria-labelledby="b-raccourcis">
      <div class="bloc__tete"><h2 id="b-raccourcis">Raccourcis</h2><?= $outils('Raccourcis') ?></div>
      <div class="raccourcis">
        <?php if (peut('agenda')): ?><a class="raccourci" href="<?= e(url('concert', ['id' => 'nouveau'])) ?>"><?= icone('concerts') ?>Nouveau concert</a><?php endif; ?>
        <?php if (peut('import')): ?><a class="raccourci" href="<?= e(url('imports')) ?>"><?= icone('import') ?>Importer l'agenda de l'agence</a><?php endif; ?>
        <?php if (peut('contenus')): ?><a class="raccourci" href="<?= e(url('article', ['id' => 'nouveau'])) ?>"><?= icone('presse') ?>Nouvel article de presse</a><?php endif; ?>
        <?php if (peut('communication')): ?><a class="raccourci" href="<?= e(url('communication', ['id' => 'nouvelle'])) ?>"><?= icone('communication') ?>Prévoir une communication</a><?php endif; ?>
        <?php if (peut('contenus')): ?><a class="raccourci" href="<?= e(url('blocs')) ?>"><?= icone('textes') ?>Textes du site</a><?php endif; ?>
        <?php if (peut('medias')): ?><a class="raccourci" href="<?= e(url('medias')) ?>"><?= icone('medias') ?>Médiathèque</a><?php endif; ?>
        <?php if (peut('site.voir')): ?><a class="raccourci" href="<?= e(url('site')) ?>"><?= icone('publier') ?>Publier le site</a><?php endif; ?>
        <a class="raccourci" href="<?= e(url('artiste')) ?>"><?= icone('artiste') ?>Vue de l'artiste</a>
      </div>
    </section>
    <?php $blocs['raccourcis'] = ob_get_clean(); ?>
<?php
// la disposition du compte, ramenée à ce qui existe : un bloc inconnu est écarté, un bloc absent reprend sa zone d'origine
$voulue = preference('bord');
$disposition = ['haut' => [], 'gauche' => [], 'droite' => []];
$places = [];
foreach (array_keys($disposition) as $zone) {
    foreach (is_array($voulue[$zone] ?? null) ? $voulue[$zone] : [] as $cle) {
        if (is_string($cle) && isset($blocs[$cle]) && !isset($places[$cle])) { $disposition[$zone][] = $cle; $places[$cle] = true; }
    }
}
foreach (BORD_DEFAUT as $zone => $cles) {
    foreach ($cles as $cle) if (isset($blocs[$cle]) && !isset($places[$cle])) { $disposition[$zone][] = $cle; $places[$cle] = true; }
}
?>
<?php /* data-vivant : une action faite dans un bloc (valider, refuser, reporter, ignorer, un par un ou en masse) rafraîchit la synthèse, les actions et les points de vigilance, sans recharger la page : les chiffres suivent au fil des gestes */ ?>
<div class="bord" data-bord data-vivant='[data-bloc="synthese"], [data-bloc="actions"], [data-bloc="vigilance"]'>
<?php foreach (['haut' => 'bord__colonne bord__large', 'gauche' => 'bord__colonne', 'droite' => 'bord__colonne'] as $zone => $classe): ?>
  <div class="<?= $classe ?>" data-zone="<?= $zone ?>" data-glisser="bord" data-glisser-fige><?php foreach ($disposition[$zone] as $cle) echo $blocs[$cle]; ?></div>
<?php endforeach; ?>
</div>

<form method="post" class="actions"><?= champ_csrf() ?>
  <button type="submit" name="action" value="recalculer" class="bouton bouton--petit"><?= icone('actualiser') ?>Recalculer les alertes</button>
  <?php if (taches_en_cours()): ?><button type="submit" name="action" value="lancer" class="bouton bouton--petit">Lancer les tâches de fond</button><?php endif; ?>
  <span class="aide">Les alertes sont recalculées après chaque modification, et chaque nuit.<?= taches_en_cours() ? ' ' . e(pluriel(taches_en_cours(), 'tâche de fond attend', 'tâches de fond attendent')) . '.' : '' ?></span>
</form>
