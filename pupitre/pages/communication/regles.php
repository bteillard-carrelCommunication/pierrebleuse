<?php
/**
 * Règles de préparation : ce que Pupitre prépare de lui-même dans le pilotage de la communication
 * (inclus/regles.php). Une règle crée des actions « à préparer » ; elle ne publie ni n'envoie rien, et
 * chaque action préparée se corrige ou se supprime à la main. Le réglage des règles revient au pilote.
 */

defined('PUPITRE') or exit;

$titre = 'Règles de préparation';
$r = regles();
$en_service = regles_en_service();

if (est_post()) {
    $action = recu('action');
    if ($action === 'regler' && peut('reglages')) {
        $nouvelles = [
            'lettre' => ['active' => empty($_POST['lettre_active']) ? 0 : 1, 'jour' => (int) recu('lettre_jour'), 'envoi' => (int) recu('lettre_envoi'),
                'trimestres' => array_map('intval', is_array($_POST['trimestres'] ?? null) ? $_POST['trimestres'] : [])],
            'annonce' => ['active' => empty($_POST['annonce_active']) ? 0 : 1, 'jours' => (int) recu('annonce_jours'), 'ia' => empty($_POST['annonce_ia']) ? 0 : 1,
                'canaux' => array_values(array_filter(is_array($_POST['canaux'] ?? null) ? $_POST['canaux'] : [], 'is_string'))],
            'depot' => ['jours' => (int) recu('depot_jours')],
            'retour' => ['jours' => (int) recu('retour_jours')],
        ];
        reglage_ecrire('regles_communication', json_encode($nouvelles));
        $apres = regles();
        journaliser('modification', 'reglages', null, 'Règles de préparation de la communication', $r, $apres);
        message('ok', $en_service ? 'Règles enregistrées. Elles s\'appliquent dès maintenant.' : 'Les règles sont en service.');
    }
    if ($action === 'appliquer' && !regles_en_service()) message('alerte', 'Les règles ne sont pas encore en service : relisez leurs réglages, puis enregistrez-les.');
    elseif (in_array($action, ['regler', 'appliquer'], true)) {
        $faites = regles_appliquer();
        if ($faites) {
            message('ok', pluriel(count($faites), 'action préparée', 'actions préparées') . ' : ' . implode(' ; ', array_slice(array_column($faites, 2), 0, 6)) . (count($faites) > 6 ? '…' : '') . '.');
            taches_lancer_en_fond();
        } elseif ($action === 'appliquer') {
            message('ok', 'Rien de nouveau à préparer : tout ce que les règles prévoient l\'est déjà.');
        }
    }
    rediriger(url('regles'));
}

$a_venir = regles_appliquer(null, true);          // à blanc : ce que les règles prépareraient maintenant
$preparees = bd_lignes("SELECT k.* FROM communications k WHERE k.regle <> '' ORDER BY k.statut = 'publiee', k.prevue_le IS NULL, k.prevue_le, k.id LIMIT 60");
$mois_suivant = date('Y-m', strtotime(date('Y-m-01') . ' +1 month'));
$prochaine = MOIS_EN_LETTRES[(int) substr($mois_suivant, 5, 2) - 1];
$canaux = canaux_de('social');
unset($canaux['autre']);
$mois_noms = array_map('ucfirst', MOIS_EN_LETTRES);
$verrou = peut('reglages') ? '' : ' disabled';
?>
<div class="titre">
  <h1>Règles de préparation</h1>
  <div class="titre__actions">
    <?php if ($en_service): ?><form method="post"><?= champ_csrf() ?><button type="submit" name="action" value="appliquer" class="bouton"><?= icone('actualiser') ?>Appliquer maintenant</button></form><?php endif; ?>
  </div>
</div>
<p class="intro">Ce que Pupitre prépare de lui-même. Une règle crée, à sa date, une action « à préparer », déjà rattachée à ses concerts : elle ne publie rien et n'envoie rien. Chaque action préparée se complète, se corrige, se déplace ou se supprime à la main ; une action supprimée ne revient pas.</p>

<?php if (!$en_service): ?>
<div class="encart encart--bord" style="margin-bottom:1.5rem"><?= icone('alerte') ?><span><strong>Les règles ne sont pas encore en service.</strong> Rien ne se prépare tant que le pilote n'a pas relu les réglages ci-dessous et ne les a pas enregistrés. À droite : ce qu'elles prépareraient dès aujourd'hui.</span></div>
<?php endif; ?>
<div class="deux">
<form method="post" class="carte">
  <?= champ_csrf() ?><input type="hidden" name="action" value="regler">
  <h2>La lettre du mois</h2>
  <?= champ_case('lettre_active', 'Préparer chaque mois la lettre du mois suivant', (bool) $r['lettre']['active']) ?>
  <div class="colonnes">
    <?= champ('lettre_jour', 'À partir du', (string) $r['lettre']['jour'], ['type' => 'number', 'classe' => 'champ--court', 'aide' => 'Jour du mois (1 à 28). Le ' . $r['lettre']['jour'] . ', la lettre de ' . $prochaine . ' est préparée et une alerte la signale.']) ?>
    <?= champ('lettre_envoi', 'Envoi prévu le', (string) $r['lettre']['envoi'], ['type' => 'number', 'classe' => 'champ--court', 'aide' => 'Jour du mois où la lettre doit partir. Un jour antérieur à celui de la préparation (le 1er, par exemple) s\'entend du mois de la lettre.']) ?>
  </div>
  <p class="aide">La lettre arrive avec les concerts annoncés du mois, dans l'ordre des dates. Reste à écrire son petit sujet éditorial, à la faire valider, puis à l'envoyer.</p>
  <fieldset class="champ" style="margin-top:1.1rem"><legend>Édition trimestrielle : la lettre de ces mois-là est plus riche</legend>
    <ul class="cases colonnes" style="gap:0 1rem">
      <?php foreach ($mois_noms as $i => $nom): ?><li><label><input type="checkbox" name="trimestres[]" value="<?= $i + 1 ?>"<?= in_array($i + 1, $r['lettre']['trimestres'], true) ? ' checked' : '' ?><?= $verrou ?>> <?= e($nom) ?></label></li><?php endforeach; ?>
    </ul>
    <p class="aide">S'y ajoutent les grandes dates des douze mois à venir : les concerts marqués « à la une » sur leur fiche. La liste se corrige sur la lettre, concert par concert.</p>
  </fieldset>

  <h2>L'annonce de chaque concert</h2>
  <?= champ_case('annonce_active', 'Préparer une publication d\'annonce pour chaque concert annoncé', (bool) $r['annonce']['active']) ?>
  <?= champ('annonce_jours', 'Combien de jours avant la première date', (string) $r['annonce']['jours'], ['type' => 'number', 'classe' => 'champ--court']) ?>
  <fieldset class="champ"><legend>Sur quels réseaux</legend>
    <ul class="cases en-ligne" style="gap:.25rem 1.25rem">
      <?php foreach ($canaux as $cle => $nom): ?><li><label><input type="checkbox" name="canaux[]" value="<?= e($cle) ?>"<?= in_array($cle, $r['annonce']['canaux'], true) ? ' checked' : '' ?><?= $verrou ?>> <?= e($nom) ?></label></li><?php endforeach; ?>
    </ul></fieldset>
  <?= champ_case('annonce_ia', 'Faire proposer le texte par l\'IA, en anglais, d\'après la fiche du concert', (bool) $r['annonce']['ia'], ['aide' => ia_configuree() ? 'Le texte est une proposition, à relire sur la publication. Le visuel s\'y ajoute par un fichier.' : 'L\'IA n\'est pas configurée sur ce poste : les publications seront préparées sans texte.']) ?>
  <p class="aide">Seuls les concerts annoncés par leur organisateur sont concernés. Une publication déjà prévue à la main pour le même concert sur le même réseau vaut l'annonce : rien n'est doublé.</p>

  <h2>Autour du concert</h2>
  <div class="colonnes">
    <?= champ('depot_jours', 'Zone de dépôt des images : combien de jours avant', (string) $r['depot']['jours'], ['type' => 'number', 'classe' => 'champ--court', 'aide' => 'La zone est générée et l\'invitation part d\'elle-même au contact « communication », à partir de 9 h, ce nombre de jours avant la première date (0 : le jour même).']) ?>
    <?= champ('retour_jours', 'In pictures : combien de jours après', (string) $r['retour']['jours'], ['type' => 'number', 'classe' => 'champ--court', 'aide' => 'La date proposée pour le retour en images, après la dernière date. Elle se déplace à la main, et l\'on en ajoute autant qu\'il faut, depuis l\'agenda de la communication.']) ?>
  </div>
  <p class="aide">Ces deux repères placent les étapes sur la frise de chaque concert. « In pictures » n'est pas préparé de lui-même : il attend les images de l'organisateur.</p>
  <?php if (peut('reglages')): ?><div class="actions"><button type="submit" class="bouton bouton--plein"><?= $en_service ? 'Enregistrer les règles' : 'Enregistrer et mettre en service' ?></button></div>
  <?php else: ?><p class="aide">Le réglage des règles revient au pilote.</p><?php endif; ?>
</form>

<div>
  <?php if ($a_venir): ?>
  <div class="carte">
    <div class="carte__tete"><h2><?= $en_service ? 'À préparer au prochain passage' : 'Ce que les règles prépareraient aujourd\'hui' ?></h2><span class="carte__compte"><?= count($a_venir) ?></span></div>
    <ul class="items">
      <?php foreach ($a_venir as [$cle, , $nom, $quand]): ?>
        <li><span class="item__titre"><?= e($nom) ?></span><span class="discret">prévue le <?= e(date_fr($quand)) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <p class="aide">D'après les réglages <?= $en_service ? 'enregistrés' : 'proposés à gauche' ?>.<?= $r['annonce']['ia'] && ia_configuree() && $r['annonce']['active'] ? ' Pour chaque publication d\'annonce, un texte sera demandé à l\'IA.' : '' ?></p>
  </div>
  <?php endif; ?>
  <div class="carte">
    <div class="carte__tete"><h2>Préparé par les règles</h2><span class="carte__compte"><?= count($preparees) ?></span></div>
    <?php if (!$preparees): ?><?= etat_vide('editorial', 'Rien encore', 'Les actions préparées par les règles apparaîtront ici. « Appliquer maintenant » les prépare sans attendre.') ?><?php else: ?>
    <ul class="items">
      <?php foreach ($preparees as $k): ?>
        <li><span class="en-ligne"><?= canal_afficher($k['canal'], false) ?> <a class="item__titre" href="<?= e(url('communication', ['id' => $k['id']])) ?>"><?= e(communication_libelle($k)) ?></a> <?= communication_puce($k) ?></span>
          <span class="discret"><?= $k['prevue_le'] ? 'prévue le ' . e(date_fr(substr($k['prevue_le'], 0, 10))) : 'sans date' ?><?= trim((string) $k['proposition']) !== '' ? ' · texte proposé par l\'IA, à relire' : '' ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php if (reglage('regles_le') !== ''): ?><p class="aide">Dernière préparation : <?= e(il_y_a(reglage('regles_le'))) ?>. Les règles tournent à chaque passage du cron et à l'ouverture du tableau de bord.</p><?php endif; ?>
  </div>
  <div class="carte">
    <h2>Ce qu'une règle ne fait pas</h2>
    <ul class="items">
      <li><span class="item__titre">Elle ne publie pas, elle n'envoie pas</span><span class="discret">Une action préparée attend d'être relue, puis programmée par une personne.</span></li>
      <li><span class="item__titre">Elle ne revient pas sur vos corrections</span><span class="discret">Une fois préparée, l'action est à vous : son texte, sa date, ses concerts ne sont plus touchés.</span></li>
      <li><span class="item__titre">Elle ne recrée pas ce que vous supprimez</span><span class="discret">Chaque occurrence n'est préparée qu'une fois.</span></li>
    </ul>
  </div>
</div>
</div>
