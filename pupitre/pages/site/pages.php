<?php
/**
 * Pages légales : mentions légales, confidentialité, crédits. Sans « cle » : la liste des trois pages ; avec : la
 * rédaction d'une page, un texte par langue du site, en texte simple (inclus/pages_site.php dit la mise en forme).
 * Rien ne change sur le site avant la publication.
 */

defined('PUPITRE') or exit;

$cle = recu('cle');
$langues = pages_site_langues();

if ($cle === '') {
    $titre = 'Pages légales';
    $textes = pages_site_lire();
    $site = site_adresse();
    ?>
<div class="titre"><h1>Pages légales</h1><span class="titre__suite">mentions légales, confidentialité, crédits</span></div>
<p class="intro">Les trois pages de texte du site, dont les liens sont au pied de chaque page. Chacune se rédige ici, une fois par langue. Rien ne change sur le site tant que vous n'avez pas publié.</p>

<div class="carte">
  <table class="tableau">
    <thead><tr><th scope="col">Page</th><th scope="col">Langues rédigées</th><th scope="col">À compléter</th><th scope="col">Dernière modification</th><th scope="col"><span class="sr">Actions</span></th></tr></thead>
    <tbody>
    <?php foreach (PAGES_SITE as $c => $p):
        $redigees = [];
        $manques = 0;
        $date = '';
        $par = '';
        foreach ($langues as $l) {
            $ligne = $textes[$c][$l] ?? null;
            if (!$ligne || trim((string) $ligne['texte']) === '') continue;
            $redigees[] = strtoupper($l);
            $manques += page_texte_a_completer((string) $ligne['texte']);
            if ((string) $ligne['modifie_le'] > $date) { $date = (string) $ligne['modifie_le']; $par = (string) $ligne['modifie_par']; }
        }
        ?>
      <tr>
        <th scope="row"><a href="<?= e(url('pages_site', ['cle' => $c])) ?>"><?= e($p['nom']) ?></a></th>
        <td><?= $redigees ? e(implode(', ', $redigees)) : '<span class="puce puce--alerte">aucune</span>' ?></td>
        <td><?= $manques ? '<span class="puce puce--alerte">' . $manques . ' passage' . ($manques > 1 ? 's' : '') . '</span>' : '<span class="puce puce--ok">rien</span>' ?></td>
        <td><?= $date !== '' ? e(horodatage_fr($date)) . ($par !== '' ? ' <span class="discret">' . e($par) . '</span>' : '') : '<span class="discret">texte de départ</span>' ?></td>
        <td class="tableau__actions">
          <a class="bouton bouton--petit" href="<?= e(url('pages_site', ['cle' => $c])) ?>">Modifier</a>
          <?php if ($site !== ''): ?><a class="bouton bouton--petit" href="<?= e($site . $p['fichier']) ?>" target="_blank" rel="noopener">Voir sur le site</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<p class="aide">« À compléter » compte les passages écrits entre deux signes égal (==comme ceci==) : ils s'affichent en couleur d'alerte sur le site, pour ne pas les oublier avant l'ouverture au public.</p>
    <?php
    return;
}

$page = PAGES_SITE[$cle] ?? null;
if (!$page) {
    http_response_code(404);
    $titre = 'Page introuvable';
    echo '<div class="vide"><h1>Page introuvable</h1><p><a class="bouton" href="' . e(url('pages_site')) . '">Les pages légales</a></p></div>';
    return;
}
$titre = $page['nom'];

if (est_post() && recu('action') === 'enregistrer') {
    $n = page_site_enregistrer($cle, is_array($_POST['texte'] ?? null) ? $_POST['texte'] : []);
    $n += (int) libelles_enregistrer(is_array($_POST['lib'] ?? null) ? $_POST['lib'] : [], ['legal.' . $cle]);
    message('ok', $n ? 'Enregistré. Le site suivra à la prochaine publication.' : 'Rien n\'a changé.');
    rediriger(url('pages_site', ['cle' => $cle]));
}

$textes = pages_site_lire()[$cle] ?? [];
$site = site_adresse();
$reference = langue_reference();
$libelle_titre = libelles_tous()['legal.' . $cle] ?? null;
?>
<p class="fil"><a href="<?= e(url('pages_site')) ?>">Pages légales</a></p>
<div class="titre">
  <h1><?= e($page['nom']) ?></h1>
  <span class="titre__suite"><?= e($page['fichier']) ?></span>
  <div class="titre__actions">
    <?php if ($site !== ''): ?><a class="bouton" href="<?= e($site . $page['fichier']) ?>" target="_blank" rel="noopener">Voir sur le site</a><?php endif; ?>
  </div>
</div>
<p class="intro">Un texte par langue du site. Le visiteur lit celui de sa langue ; si la page n'est pas rédigée dans sa langue, il lit celui de la langue par défaut du site.</p>

<div class="deux">
  <form method="post" class="carte" data-page-texte>
    <?= champ_csrf() ?><input type="hidden" name="action" value="enregistrer">
    <?php if ($libelle_titre): ?>
      <?= champ_tr('texte', 'Titre de la page', $libelle_titre['texte_' . $reference], ['prefixe' => 'lib[legal.' . $cle . ']', 'objet' => ['libelles', 'legal.' . $cle, 'texte'], 'aide' => 'Le grand titre, en tête de la page, et le nom de l\'onglet du navigateur.']) ?>
    <?php endif; ?>
    <?php foreach ($langues as $l):
        $texte = (string) ($textes[$l]['texte'] ?? '');
        $manques = page_texte_a_completer($texte);
        ?>
      <?= champ_texte($l, 'Texte en ' . mb_strtolower(langue_nom($l)) . ($manques ? ' · ' . $manques . ' passage' . ($manques > 1 ? 's' : '') . ' à compléter' : ''), $texte, ['prefixe' => 'texte', 'lignes' => 22, 'classe' => 'champ--page']) ?>
      <?php if (trim($texte) !== ''): ?>
      <details class="rendu">
        <summary>Aperçu du rendu en <?= e(mb_strtolower(langue_nom($l))) ?> (texte enregistré)</summary>
        <div class="rendu__page" lang="<?= e($l) ?>">
          <?= implode("\n", page_texte_html($texte, (string) $l, site_jour_publie())) ?>
        </div>
      </details>
      <?php endif; ?>
    <?php endforeach; ?>
    <div class="actions actions--bas"><button type="submit" class="bouton bouton--plein">Enregistrer</button></div>
  </form>

  <aside class="carte">
    <h2>Mise en forme</h2>
    <p class="aide aide--haut">Écrivez le texte tel quel. Quelques signes suffisent pour le composer :</p>
    <dl class="memo">
      <dt><code>## Titre</code></dt><dd>Un intertitre.</dd>
      <dt>Une ligne vide</dt><dd>Sépare deux paragraphes. Un simple retour à la ligne reste un retour à la ligne.</dd>
      <dt><code>- élément</code></dt><dd>Une liste à puces : un tiret par ligne.</dd>
      <dt><code>Intitulé :: texte</code></dt><dd>Une ligne en deux colonnes : l'intitulé à gauche, le texte à droite. Les lignes suivantes, sans « :: », continuent le texte.</dd>
      <dt><code>[texte](adresse)</code></dt><dd>Un lien. L'adresse : <code>https://…</code>, <code>mailto:…</code>, <code>tel:+33…</code>, ou une page du site (<code>credits.html</code>, <code>./#contact</code>).</dd>
      <dt>Adresse seule</dt><dd>Une adresse <code>https://…</code> ou une adresse e-mail écrite seule devient un lien d'elle-même.</dd>
      <dt><code>*italique*</code> <code>**gras**</code></dt><dd>Pour un titre d'œuvre, un mot à souligner.</dd>
      <dt><code>==à compléter==</code></dt><dd>Un passage qui attend une information : affiché en couleur d'alerte sur le site, et compté sur l'écran des pages légales.</dd>
      <dt><code>{{date}}</code></dt><dd>La date de la dernière mise en ligne du site, dans la langue du texte : « Dernière mise à jour : {{date}} ». Pupitre l'écrit à chaque publication, il n'y a rien à tenir à la main.</dd>
    </dl>
    <p class="aide">Un paragraphe qui commence par « Dernière mise à jour » est composé en petit, comme une mention. Les espaces insécables de la typographie sont posées par le site : n'en saisissez pas.</p>
  </aside>
</div>
