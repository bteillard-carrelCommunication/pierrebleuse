<?php
/**
 * Modèles de lettre : les mises en page HTML que l'on charge, avec leurs zones actives (inclus/modeles_lettre.php).
 *
 *   ?page=modeles_lettre               la liste ;
 *   ?page=modeles_lettre&id=2          un modèle : son HTML, les zones que Pupitre y a reconnues, ce qui mérite attention, un aperçu ;
 *   ?page=modeles_lettre&id=nouveau    un nouveau modèle : un fichier .html à charger, ou du code collé (&depart=1 : la mise en page de départ).
 */

defined('PUPITRE') or exit;

$titre = 'Modèles de lettre';
$nouveau = recu('id') === 'nouveau';
$id = $nouveau ? null : recu_entier('id');
$m = $id ? modele_lettre_lire($id) : null;
if ($id && !$m) { http_response_code(404); message('erreur', 'Ce modèle n\'existe pas.'); rediriger(url('modeles_lettre')); }
$erreurs = [];
const NATURES_LETTRE = ['mois' => 'La lettre du mois', 'trimestre' => 'L\'édition trimestrielle', 'autre' => 'Une autre lettre'];

if (est_post() && $m && recu('action') === 'supprimer') {
    $emplois = (int) bd_valeur('SELECT COUNT(*) FROM communications WHERE modele_lettre_id = ?', [$id]);
    if ($emplois) message('erreur', 'Ce modèle sert à ' . pluriel($emplois, 'lettre', 'lettres') . ' : désactivez-le plutôt (case « En service »).');
    else { objet_supprimer('modeles_lettre', $id, 'modele', $m['nom']); message('ok', 'Modèle supprimé.'); rediriger(url('modeles_lettre')); }
    rediriger(url('modeles_lettre', ['id' => $id]));
}
if (est_post() && recu('action') === 'enregistrer') {
    $html = '';
    $fichier = $m['fichier'] ?? '';
    if (!empty($_FILES['html_fichier']['name'])) {
        $f = $_FILES['html_fichier'];
        if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) $erreurs[] = 'Le fichier n\'a pas pu être reçu.';
        elseif (!preg_match('/\.html?$/i', (string) $f['name'])) $erreurs[] = 'Chargez un fichier .html : la mise en page de la lettre.';
        elseif ($f['size'] > 2000000) $erreurs[] = 'Ce fichier dépasse 2 Mo : une mise en page de lettre n\'en demande pas autant. Les images doivent être à une adresse web, pas dans le fichier.';
        else { $html = (string) file_get_contents($f['tmp_name']); $fichier = mb_substr(basename((string) $f['name']), 0, 190); }
    } else {
        $html = (string) ($_POST['html'] ?? '');
    }
    if (!mb_check_encoding($html, 'UTF-8')) $html = mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1');
    $html = lettre_nettoyer(str_replace("\r\n", "\n", $html));
    $d = ['nom' => mb_substr(recu('nom'), 0, 120), 'nature' => isset(NATURES_LETTRE[recu('nature')]) ? recu('nature') : 'mois', 'html' => $html, 'fichier' => $fichier, 'actif' => empty($_POST['actif']) ? 0 : 1];
    if ($d['nom'] === '') $erreurs[] = 'Le modèle a besoin d\'un nom.';
    if (trim($html) === '') $erreurs[] = 'Chargez un fichier HTML, ou collez le code de la mise en page.';
    if (!$erreurs) {
        if ($m === null) {
            $d['cle'] = cle_unique('modeles_lettre', $d['nom']);
            $d['ordre'] = (int) bd_valeur('SELECT COALESCE(MAX(ordre), 0) + 1 FROM modeles_lettre');
            $id = (int) objet_enregistrer('modeles_lettre', null, $d, 'modele', $d['nom']);
        } else {
            objet_enregistrer('modeles_lettre', $id, $d, 'modele', $d['nom']);
        }
        $a = lettre_analyser($html);
        message('ok', ($nouveau ? 'Modèle chargé' : 'Modèle enregistré') . ' : ' . pluriel(count($a['zones']), 'zone active reconnue', 'zones actives reconnues') . '.');
        rediriger(url('modeles_lettre', ['id' => $id]));
    }
}

$tous = modeles_lettre_lister(false);
$f = $m ?? ['nom' => '', 'nature' => recu('nature') ?: 'mois', 'html' => recu('depart') ? modele_lettre_de_depart()['html'] : '', 'fichier' => '', 'actif' => 1];
if (est_post() && $erreurs) $f = array_merge($f, ['nom' => recu('nom'), 'nature' => recu('nature'), 'html' => (string) ($_POST['html'] ?? '')]);
$analyse = ($m || trim($f['html']) !== '') ? lettre_analyser((string) $f['html']) : null;
?>
<div class="titre">
  <h1>Modèles de lettre</h1>
  <span class="titre__suite"><?= e(pluriel(count($tous), 'modèle', 'modèles')) ?></span>
  <?php if ($m || $nouveau): ?><div class="titre__actions"><a class="bouton" href="<?= e(url('modeles_lettre')) ?>">Tous les modèles</a></div>
  <?php else: ?><div class="titre__actions"><a class="bouton bouton--plein" href="<?= e(url('modeles_lettre', ['id' => 'nouveau'])) ?>"><?= icone('plus') ?>Charger un modèle</a></div><?php endif; ?>
</div>
<?php if ($erreurs): ?><ul class="erreurs" role="alert"><?php foreach ($erreurs as $x) : ?><li><?= e($x) ?></li><?php endforeach; ?></ul><?php endif; ?>

<?php if (!$m && !$nouveau): ?>
<p class="intro">Une lettre se compose dans une mise en page que vous apportez : le HTML de votre outil d'envoi, ou le vôtre. Vous y marquez des <strong>zones actives</strong>, là où va le contenu qui change d'une lettre à l'autre (les concerts du mois, les dates à venir, l'édito…). Pupitre remplit ces zones d'après ses données et ce que vous écrivez ; la lettre obtenue se relit, se télécharge, et se colle dans l'outil d'envoi.</p>
<?php if (!$tous): ?><div class="carte"><?= etat_vide('newsletter', 'Aucun modèle', 'Chargez votre mise en page, ou partez de celle de départ.', '<a class="bouton bouton--petit" href="' . e(url('modeles_lettre', ['id' => 'nouveau', 'depart' => 1])) . '">Partir de la mise en page de départ</a>') ?></div>
<?php else: ?>
<div class="carte"><div class="defile"><table class="tableau">
  <thead><tr><th>Modèle</th><th>Pour</th><th>Zones actives</th><th>État</th></tr></thead>
  <tbody>
  <?php foreach ($tous as $x): $a = lettre_analyser((string) $x['html']); $emplois = (int) bd_valeur('SELECT COUNT(*) FROM communications WHERE modele_lettre_id = ?', [$x['id']]); ?>
    <tr<?= $x['actif'] ? '' : ' class="passee"' ?>>
      <th scope="row"><a href="<?= e(url('modeles_lettre', ['id' => $x['id']])) ?>"><?= e($x['nom']) ?></a><?php if ($x['fichier'] !== ''): ?><br><span class="discret"><?= e($x['fichier']) ?></span><?php endif; ?></th>
      <td><?= e(NATURES_LETTRE[$x['nature']] ?? $x['nature']) ?></td>
      <td class="discret"><?= e(implode(', ', array_map(fn($z) => $z['libelle'], $a['zones']))) ?: '—' ?></td>
      <td><?= $x['actif'] ? '<span class="puce puce--ok">en service</span>' : '<span class="puce puce--alerte">hors service</span>' ?><?= $emplois ? ' <span class="discret">' . e(pluriel($emplois, 'lettre', 'lettres')) . '</span>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div></div>
<?php endif; ?>
<?php else: ?>
<div class="deux">
<div>
<form method="post" enctype="multipart/form-data" class="carte" id="modele-lettre">
  <?= champ_csrf() ?><input type="hidden" name="action" value="enregistrer">
  <h2><?= $nouveau ? 'Charger un modèle' : e($m['nom']) ?></h2>
  <?= champ('nom', 'Nom du modèle', (string) $f['nom'], ['requis' => true, 'max' => 120]) ?>
  <?= champ_choix('nature', 'Pour', NATURES_LETTRE, (string) $f['nature'], ['aide' => 'Les lettres préparées par les règles prennent le modèle « lettre du mois » ou « édition trimestrielle ».']) ?>
  <div class="champ"><label for="html_fichier">Fichier HTML</label><input type="file" id="html_fichier" name="html_fichier" accept=".html,.htm,text/html">
    <p class="aide">Le fichier de votre mise en page. Il remplace le code ci-dessous. Les images doivent avoir une adresse https:// publique : une image du fichier lui-même n'arriverait pas chez le destinataire.</p></div>
  <div class="champ"><label for="html">ou le code HTML</label>
    <textarea id="html" name="html" rows="16" class="code" spellcheck="false"><?= e((string) $f['html']) ?></textarea>
    <p class="aide">Les scripts et les gestionnaires d'événements sont retirés à l'enregistrement : une lettre n'en porte pas. Un export MJML doit d'abord être converti en HTML.</p></div>
  <?= champ_case('actif', 'En service : le modèle est proposé', !empty($f['actif'])) ?>
  <?php if ($nouveau && trim((string) $f['html']) === ''): ?><p class="aide"><a href="<?= e(url('modeles_lettre', ['id' => 'nouveau', 'depart' => 1])) ?>">Partir de la mise en page de départ</a> : une lettre simple, à compléter ou à remplacer par la vôtre.</p><?php endif; ?>
  <div class="actions actions--bas">
    <button type="submit" class="bouton bouton--plein"><?= $nouveau ? 'Charger le modèle' : 'Enregistrer le modèle' ?></button>
    <a class="bouton" href="<?= e(url('modeles_lettre')) ?>">Retour aux modèles</a>
  </div>
</form>
<?php if ($m): ?>
<form method="post" class="actions"><?= champ_csrf() ?><input type="hidden" name="action" value="supprimer">
  <button type="submit" class="bouton bouton--danger bouton--petit" data-confirmer="Supprimer ce modèle de lettre ?"><?= icone('corbeille') ?>Supprimer le modèle</button></form>
<?php endif; ?>
</div>

<div>
  <?php if ($analyse): ?>
  <div class="carte" id="zones">
    <div class="carte__tete"><h2>Zones actives</h2><span class="carte__compte"><?= count($analyse['zones']) ?></span></div>
    <?php if (!$analyse['zones']): ?><p class="rien">Aucune zone marquée dans cette mise en page.</p><?php else: ?>
    <ul class="items">
      <?php foreach ($analyse['zones'] as $nom => $z): ?>
        <li><span class="item__titre"><code><?= e($nom) ?></code> <span class="discret"><?= e($z['libelle']) ?></span></span>
          <span class="discret"><?= e(isset(ZONES_CONNUES[$nom]) ? ZONES_CONNUES[$nom][2] : 'Un texte que l\'on saisit sur la lettre.') ?> <?= $z['nature'] === 'liste' && in_array('bloc', $z['formes'], true) ? '· rendu écrit dans la mise en page' : ($z['nature'] === 'liste' ? '· rendu par défaut de Pupitre' : '') ?></span></li>
      <?php endforeach; ?>
    </ul><?php endif; ?>
    <?php foreach ($analyse['avertissements'] as $x): ?><p class="message message--alerte"><?= e($x) ?></p><?php endforeach; ?>
    <?php foreach ($analyse['infos'] as $x): ?><p class="aide"><?= icone('info') ?> <?= e($x) ?></p><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if ($m): ?>
  <div class="carte" id="apercu-lettre">
    <h2>Aperçu</h2>
    <iframe class="lettre-apercu" title="Aperçu du modèle de lettre" src="<?= e(chemin_pupitre() . '/lettre-apercu.php?modele=' . (int) $id) ?>" sandbox></iframe>
    <p class="aide">Avec les concerts du mois prochain et un texte d'exemple. <a href="<?= e(chemin_pupitre() . '/lettre-apercu.php?modele=' . (int) $id . '&telecharger=1') ?>">Télécharger le HTML rempli</a>.</p>
  </div>
  <?php endif; ?>
  <div class="carte">
    <h2>Écrire les zones</h2>
    <details open><summary>Les marques à poser dans la mise en page</summary>
    <ul class="items">
      <li><span class="item__titre"><code>{{objet}}</code> <code>{{mois}}</code> <code>{{annee}}</code> <code>{{artiste}}</code> <code>{{lien_site}}</code></span><span class="discret">Des valeurs simples, remplacées par celles de la lettre.</span></li>
      <li><span class="item__titre"><code>{{zone:edito}}</code></span><span class="discret">Une zone : Pupitre y pose son rendu par défaut. <code>edito</code> est le texte de la lettre ; <code>concerts</code>, <code>grandes_dates</code>, <code>a_venir</code>, <code>presse</code>, <code>publications</code> sont des listes. Toute autre zone est un texte libre à saisir sur la lettre.</span></li>
      <li><span class="item__titre"><code>&lt;!-- zone:concerts --&gt;</code> … <code>{{item.titre}}</code> … <code>&lt;!-- /zone --&gt;</code></span><span class="discret">Une liste dont <em>vous</em> écrivez le rendu d'un élément : il est répété pour chacun. Champs d'un concert : <?= e(implode(', ', array_keys(ZONES_CHAMPS['concerts']))) ?>. De la presse : <?= e(implode(', ', array_keys(ZONES_CHAMPS['presse']))) ?>. D'une publication : <?= e(implode(', ', array_keys(ZONES_CHAMPS['publications']))) ?>.</span></li>
      <li><span class="item__titre"><code>&lt;!-- si:concerts --&gt;</code> … <code>&lt;!-- /si --&gt;</code></span><span class="discret">Un passage (un titre de rubrique) qui n'existe que si la zone a du contenu.</span></li>
      <li><span class="item__titre"><code>&lt;!-- si-item:billetterie --&gt;</code> … <code>&lt;!-- /si-item --&gt;</code></span><span class="discret">Dans un élément, un passage qui n'existe que si ce champ a une valeur (un bouton « Tickets »).</span></li>
    </ul></details>
  </div>
</div>
</div>
<?php endif; ?>
