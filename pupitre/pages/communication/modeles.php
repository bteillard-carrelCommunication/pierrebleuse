<?php
/**
 * Modèles de publication : « Annonce de concert », « Les concerts du mois », « Retour sur… » (inclus/modeles.php).
 *
 *   ?page=modeles               la liste des modèles, chacun avec son image de fond ;
 *   ?page=modeles&id=3          un modèle : son nom, ce qu'il présente, l'image de fond fournie, le voile, la couleur, la ligne
 *                               au-dessus du titre, ce qu'on demande à l'IA pour le texte, le texte de repli, les réseaux par défaut ;
 *   ?page=modeles&id=nouveau    un nouveau modèle.
 * L'aperçu à droite est le dessin même du visuel (ressources/js/pupitre.js), au format portrait, avec un texte d'exemple.
 */

defined('PUPITRE') or exit;

$titre = 'Modèles de publication';
$nouveau = recu('id') === 'nouveau';
$id = $nouveau ? null : recu_entier('id');
$m = $id ? modele_lire($id) : null;
if ($id && !$m) { http_response_code(404); message('erreur', 'Ce modèle n\'existe pas.'); rediriger(url('modeles')); }
$erreurs = [];
$sociaux = canaux_de('social');
unset($sociaux['autre']);

if (est_post() && $m && recu('action') === 'supprimer') {
    $emplois = (int) bd_valeur('SELECT COUNT(*) FROM communications WHERE modele_id = ?', [$id]);
    if ($emplois) message('erreur', 'Ce modèle sert à ' . pluriel($emplois, 'publication', 'publications') . ' : désactivez-le plutôt (case « En service »), il ne sera plus proposé.');
    else {
        objet_supprimer('modeles_publication', $id, 'modele', $m['nom']);
        message('ok', 'Modèle supprimé.');
        rediriger(url('modeles'));
    }
    rediriger(url('modeles', ['id' => $id]));
}
if (est_post() && recu('action') === 'enregistrer') {
    $d = [
        'nom' => mb_substr(recu('nom'), 0, 120),
        'disposition' => isset(DISPOSITIONS[recu('disposition')]) ? recu('disposition') : 'annonce',
        'kicker' => mb_substr(recu('kicker'), 0, 120),
        'consigne' => mb_substr(trim(str_replace("\r\n", "\n", (string) ($_POST['consigne'] ?? ''))), 0, 4000),
        'texte_modele' => mb_substr(trim(str_replace("\r\n", "\n", (string) ($_POST['texte_modele'] ?? ''))), 0, 2000),
        'voile' => max(0, min(100, (int) recu('voile'))),
        'couleur_texte' => couleur_lire(recu('couleur_texte')) ?: '#ffffff',
        'logo' => empty($_POST['logo']) ? 0 : 1,
        'cadrage_x' => max(0, min(100, (int) recu('cadrage_x'))), 'cadrage_y' => max(0, min(100, (int) recu('cadrage_y'))),
        'canaux' => implode(',', array_values(array_intersect(array_keys($sociaux), is_array($_POST['canaux'] ?? null) ? $_POST['canaux'] : []))),
        'actif' => empty($_POST['actif']) ? 0 : 1,
        'fond_media_id' => recu_entier('fond_media_id') ?: null,
        'fond_nuee' => empty($_POST['fond_nuee']) ? 0 : 1,
        'fond_nuee_t' => max(0, min(600, round((float) str_replace(',', '.', recu('fond_nuee_t') ?: '12'), 1))),
    ];
    if ($d['nom'] === '') $erreurs[] = 'Le modèle a besoin d\'un nom.';
    if ($d['fond_media_id'] && !isset(medias_choix(['image'])[$d['fond_media_id']])) $d['fond_media_id'] = null;
    if (!empty($_POST['fond_retirer'])) $d['fond_media_id'] = null;
    // l'image de fond fournie : un fichier à déposer (il rejoint la médiathèque) ; sinon l'image choisie dans la médiathèque
    if (!$erreurs && !empty($_FILES['fond_fichier']['name'])) {
        $media = media_deposer($_FILES['fond_fichier'], ['credit' => recu('fond_credit')], ['image']);
        if (is_string($media)) $erreurs[] = 'Image de fond : ' . $media;
        else $d['fond_media_id'] = $media;
    }
    if (!$erreurs) {
        if ($m === null) {
            $d['cle'] = cle_unique('modeles_publication', $d['nom']);
            $d['ordre'] = (int) bd_valeur('SELECT COALESCE(MAX(ordre), 0) + 1 FROM modeles_publication');
            $id = (int) objet_enregistrer('modeles_publication', null, $d, 'modele', $d['nom']);
        } else {
            objet_enregistrer('modeles_publication', $id, $d, 'modele', $d['nom']);
        }
        $GLOBALS['medias_perimes'] = true;
        message('ok', $nouveau ? 'Modèle créé.' : 'Modèle enregistré. Les prochaines publications qui l\'emploient le suivent ; celles qui existent déjà gardent leurs visuels.');
        rediriger(url('modeles', ['id' => $id]));
    }
    $m = $m ?: null;
}

$tous = modeles_lister(false);
$scripts = nuee_scripts();                   // le moteur de la nuée du site, pour l'aperçu d'un modèle à fond « vol d'étourneaux » (inclus/nuee.php)
$nuee_dispo = (bool) $scripts;
$images = [];
foreach (medias_choix(['image']) as $mid => $nom) {
    $x = medias_par_id()[$mid] ?? null;
    if ($x && ($x['url_externe'] ?? '') === '' && $x['mime'] !== 'image/svg+xml') $images[$mid] = [$nom, media_adresse($mid)];
}
?>
<div class="titre">
  <h1>Modèles de publication</h1>
  <span class="titre__suite"><?= e(pluriel(count($tous), 'modèle', 'modèles')) ?></span>
  <?php if ($m || $nouveau): ?><div class="titre__actions"><a class="bouton" href="<?= e(url('modeles')) ?>">Tous les modèles</a></div>
  <?php else: ?><div class="titre__actions"><a class="bouton bouton--plein" href="<?= e(url('modeles', ['id' => 'nouveau'])) ?>"><?= icone('plus') ?>Nouveau modèle</a></div><?php endif; ?>
</div>
<?php if ($erreurs): ?><ul class="erreurs" role="alert"><?php foreach ($erreurs as $e) : ?><li><?= e($e) ?></li><?php endforeach; ?></ul><?php endif; ?>

<?php if (!$m && !$nouveau): ?>
<p class="intro">Un modèle dit comment Pupitre prépare une publication : ce qu'on demande à l'IA pour le texte, et le visuel à générer, avec l'image de fond que vous fournissez pour lui. « Prévoir » depuis un concert choisit le modèle qui convient à sa date : <strong>Annonce de concert</strong> avant, <strong>Retour sur un concert</strong> après. <strong>Les concerts du mois</strong> présente d'un coup tous les concerts annoncés d'un mois.</p>
<div class="modeles">
  <?php foreach ($tous as $x): $nuee = (int) ($x['fond_nuee'] ?? 0) === 1; $fond = $nuee ? '' : modele_fond_adresse($x); ?>
    <a class="modele<?= $x['actif'] ? '' : ' modele--inactif' ?>" href="<?= e(url('modeles', ['id' => $x['id']])) ?>">
      <span class="modele__image<?= $nuee ? ' modele__image--nuee' : '' ?>"<?= $fond !== '' ? ' style="background-image:url(\'' . e($fond) . '\')"' : '' ?>><?php if ($fond === ''): ?><span class="modele__vide"><?= $nuee ? 'Fond : le vol d\'étourneaux du site' : 'Pas encore d\'image de fond' ?></span><?php endif; ?></span>
      <span class="modele__nom"><?= e($x['nom']) ?></span>
      <span class="discret"><?= e(DISPOSITIONS[$x['disposition']][0]) ?><?= $x['actif'] ? '' : ' · hors service' ?></span>
    </a>
  <?php endforeach; ?>
</div>
<?php else:
    $f = $m ?? ['nom' => '', 'disposition' => recu('disposition') ?: 'annonce', 'kicker' => '', 'consigne' => '', 'texte_modele' => '', 'voile' => 80, 'couleur_texte' => '#ffffff', 'logo' => 1, 'cadrage_x' => 50, 'cadrage_y' => 30, 'canaux' => '', 'actif' => 1, 'fond_media_id' => null, 'fond_nuee' => 0, 'fond_nuee_t' => 12];
    if (est_post() && $erreurs) $f = array_merge($f, $_POST);
    $v = fn(string $k) => (string) ($f[$k] ?? '');
    $canaux_choisis = array_filter(explode(',', (string) ($f['canaux'] ?? '')));
    if (est_post() && $erreurs) $canaux_choisis = is_array($_POST['canaux'] ?? null) ? $_POST['canaux'] : [];
?>
<div class="deux">
<form method="post" enctype="multipart/form-data" class="carte" id="modele">
  <?= champ_csrf() ?><input type="hidden" name="action" value="enregistrer">
  <h2><?= $nouveau ? 'Nouveau modèle' : e($m['nom']) ?></h2>
  <?= champ('nom', 'Nom du modèle', $v('nom'), ['requis' => true, 'max' => 120]) ?>
  <div class="champ"><label for="disposition">Ce que le modèle présente</label>
    <select id="disposition" name="disposition"><?php foreach (DISPOSITIONS as $cle => [$libelle, $aide]): ?><option value="<?= e($cle) ?>"<?= $v('disposition') === $cle ? ' selected' : '' ?>><?= e($libelle) ?></option><?php endforeach; ?></select>
    <p class="aide">Elle décide du visuel et des données qui s'y rangent : <?= e(implode(' ', array_map(fn($d) => $d[0] . ' : ' . mb_strtolower($d[1]), DISPOSITIONS))) ?></p></div>

  <h2>Le visuel</h2>
  <div class="champ"><label for="fond_fichier">Image de fond</label>
    <input type="file" id="fond_fichier" name="fond_fichier" accept="image/jpeg,image/png,image/webp">
    <p class="aide">L'image que vous fournissez : elle sert de fond à toutes les publications faites avec ce modèle. Format portrait de préférence, 1080 × 1350 au moins. Elle rejoint la médiathèque.</p></div>
  <div class="champ"><label for="fond_media_id">ou une image de la médiathèque</label>
    <select id="fond_media_id" name="fond_media_id"><option value="">— aucune image : fond uni, de la couleur du site —</option>
      <?php foreach ($images as $mid => [$nom, $adresse]): ?><option value="<?= (int) $mid ?>" data-adresse="<?= e($adresse) ?>"<?= (int) $v('fond_media_id') === $mid ? ' selected' : '' ?>><?= e(couper($nom, 70)) ?></option><?php endforeach; ?>
    </select></div>
  <?php if ($nuee_dispo): ?>
  <?= champ_case('fond_nuee', 'ou le vol d\'étourneaux du site, dessiné sur la couleur du site', (int) $v('fond_nuee') === 1, ['aide' => 'Le vol de l\'accueil, tel que le site le dessine, arrêté à l\'instant choisi ci-dessous ; les deux curseurs de cadrage le cadrent, le voile s\'y applique. L\'image de fond n\'est alors pas employée.']) ?>
  <div class="champ" data-si-nuee<?= (int) $v('fond_nuee') === 1 ? '' : ' hidden' ?>><label for="fond_nuee_t">Instant du vol (secondes)</label>
    <input type="range" id="fond_nuee_t" name="fond_nuee_t" min="0" max="120" step="0.5" value="<?= e($v('fond_nuee_t') !== '' ? $v('fond_nuee_t') : '12') ?>" aria-describedby="fond_nuee_t-aide">
    <p class="aide" id="fond_nuee_t-aide">Le vol se déroule comme sur le site : chaque instant donne une figure différente, que l'aperçu montre. L'écran « Visuels de la nuée » (Médiathèque) permet de choisir l'instant en voyant le vol se dérouler.</p></div>
  <?php endif; ?>
  <?= champ('fond_credit', 'Crédit de l\'image déposée', '', ['max' => 255]) ?>
  <?php if ($m && $m['fond_media_id']): ?><?= champ_case('fond_retirer', 'Retirer l\'image de fond de ce modèle', false, ['aide' => 'Le fichier reste dans la médiathèque.']) ?><?php endif; ?>
  <div class="colonnes">
    <div class="champ"><label for="cadrage_x">Cadrage horizontal</label><input type="range" id="cadrage_x" name="cadrage_x" min="0" max="100" value="<?= (int) $v('cadrage_x') ?>"></div>
    <div class="champ"><label for="cadrage_y">Cadrage vertical</label><input type="range" id="cadrage_y" name="cadrage_y" min="0" max="100" value="<?= (int) $v('cadrage_y') ?>"></div>
  </div>
  <div class="champ"><label for="voile">Voile sous le texte</label><input type="range" id="voile" name="voile" min="0" max="100" value="<?= (int) $v('voile') ?>">
    <p class="aide">Assombrit l'image, vers le bas, pour que le texte se lise. 0 : aucune ombre, pour un fond déjà dessiné.</p></div>
  <div class="colonnes">
    <div class="champ"><label for="couleur_texte">Couleur du texte</label><input type="color" id="couleur_texte" name="couleur_texte" value="<?= e($v('couleur_texte') ?: '#ffffff') ?>"></div>
    <div class="champ champ--case"><input type="checkbox" id="logo" name="logo" value="1"<?= (int) $v('logo') ? ' checked' : '' ?>> <label for="logo">Le logo du site, en haut du visuel</label></div>
  </div>
  <?= champ('kicker', 'Ligne au-dessus du titre', $v('kicker'), ['max' => 120, 'aide' => 'Par exemple « Looking back at » ou « Concerts ». Vide : rien. En anglais, comme le site.']) ?>

  <h2>Le texte</h2>
  <?= champ_texte('consigne', 'Ce qu\'on demande à l\'IA', $v('consigne'), ['lignes' => 7, 'aide' => 'S\'ajoute aux consignes communes à toutes les publications (sobriété, faits de la fiche seulement, pas d\'invention). Décrivez la forme voulue : accroche, faits, appel à l\'action…']) ?>
  <?= champ_texte('texte_modele', 'Texte de repli', $v('texte_modele'), ['lignes' => 5, 'aide' => 'Posé quand l\'IA n\'est pas configurée ou ne répond pas, en anglais. Avec {{titre}}, {{ensemble}}, {{date}}, {{lieu}}, {{programme}}, {{solistes}}, {{billetterie}}, {{mois}}, {{liste}}, {{citation}}, {{artiste}} ; une ligne dont la valeur manque disparaît.']) ?>

  <h2>Les réseaux</h2>
  <fieldset class="champ"><legend>Réseaux proposés d'emblée</legend>
    <ul class="cases en-ligne reseaux-choix"><?php foreach ($sociaux as $cle => $nom): ?><li><label><input type="checkbox" name="canaux[]" value="<?= e($cle) ?>"<?= in_array($cle, $canaux_choisis, true) ? ' checked' : '' ?>> <?= canal_afficher($cle) ?></label></li><?php endforeach; ?></ul>
    <p class="aide">Aucun coché : ceux des <a href="<?= e(url('regles')) ?>">règles de préparation</a>.</p></fieldset>
  <?= champ_case('actif', 'En service : le modèle est proposé', !empty($f['actif'])) ?>
  <div class="actions actions--bas">
    <button type="submit" class="bouton bouton--plein"><?= $nouveau ? 'Créer le modèle' : 'Enregistrer le modèle' ?></button>
    <a class="bouton" href="<?= e(url('modeles')) ?>">Retour aux modèles</a>
  </div>
</form>

<div>
  <div class="carte" data-modele-apercu="#modele" data-fond="<?= e(couleur_fond()) ?>" data-logo="<?= e(gabarit_logo()) ?>" data-signature="<?= e(reglage('artiste_nom')) ?>">
    <h2>Aperçu</h2>
    <canvas class="modele-apercu" width="1080" height="1350" role="img" aria-label="Aperçu du visuel de ce modèle, avec un texte d'exemple"></canvas>
    <p class="aide">Le visuel tel qu'il sortirait au format portrait d'Instagram (1080 × 1350), avec un texte d'exemple. Il suit vos réglages au fil de la saisie ; chaque réseau reçoit le même dessin à son format.</p>
  </div>
  <?php if ($m): $emplois = (int) bd_valeur('SELECT COUNT(*) FROM communications WHERE modele_id = ?', [$id]); ?>
  <div class="carte"><h2>Emploi</h2>
    <p><?= $emplois ? e(pluriel($emplois, 'publication emploie', 'publications emploient')) . ' ce modèle.' : 'Aucune publication n\'emploie encore ce modèle.' ?></p>
    <form method="post" class="actions"><?= champ_csrf() ?><input type="hidden" name="action" value="supprimer">
      <button type="submit" class="bouton bouton--danger bouton--petit" data-confirmer="Supprimer ce modèle ?"<?= $emplois ? ' disabled title="Ce modèle sert : désactivez-le plutôt"' : '' ?>><?= icone('corbeille') ?>Supprimer le modèle</button></form>
  </div>
  <div class="carte"><h2>Journal</h2><?= journal_afficher(journal_objet('modele', $id, 10)) ?></div>
  <?php endif; ?>
</div>
</div>
<?php endif; ?>
