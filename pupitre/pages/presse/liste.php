<?php
/**
 * Revue de presse : la collection des articles. Recherche, filtres, publication, ordre de la
 * collection, composition de l'accueil, suppression des faux articles de maquette. La fiche d'un
 * article est sur son écran (pages/presse/article.php).
 *
 * La composition de l'accueil se fait sur la grille elle-même : on fait glisser un article pour
 * changer sa place (ou on emploie ses flèches), on choisit sa largeur ; le rang se déduit de la
 * place et la grille se redessine à chaque geste. Tout s'enregistre au fur et à mesure
 * (ajax/presse.php) ; sans script, « Ajouter » et « Retirer » restent de simples formulaires.
 *
 * La collection (02/12/2026) se trie et se filtre par les en-têtes de son tableau, dans la page : un clic sur
 * « Média », « Article », « Date » ou « Liens » trie ; l'entonnoir d'une colonne en filtre les valeurs ; « Chercher »
 * cherche dans toutes les colonnes (ressources/js/pupitre.js, data-tableau). Publier ou dépublier un article ne
 * recharge pas la page (data-vivant) : le tri et les filtres restent en place.
 *
 * En masse (03/12/2026) : les cases de la première colonne sont reliées au formulaire « lot-presse » (attribut form) ;
 * ses boutons publient, dépublient, mettent « à la une » ou retirent de la une, ajoutent à l'accueil (en dernières
 * places, dans l'ordre de la collection) ou en retirent tous les articles cochés. Une ligne masquée par un filtre est
 * décochée (pupitre.js) : on n'agit jamais sur ce qu'on ne voit pas.
 */

defined('PUPITRE') or exit;

$titre = 'Revue de presse';

if (est_post()) {
    $action = recu('action');
    $a = bd_ligne('SELECT * FROM articles WHERE id = ?', [recu_entier('id') ?? 0]);
    if ($action === 'exemples' && peut('site.publier')) {
        $n = articles_exemples_supprimer();
        message('ok', $n ? pluriel($n, 'faux article supprimé', 'faux articles supprimés') . ', avec leurs médias inventés. Le site suivra à la prochaine publication.' : 'Il n\'y avait plus de faux article.');
        rediriger(url('presse'));
    }
    if ($action === 'lot' && recu('quoi') === 'ton') {
        // en masse : le ton des articles cochés est demandé à l'IA (ceux posés à la main sont laissés)
        [$type, $texte] = ton_demander('articles', is_array($_POST['sel'] ?? null) ? $_POST['sel'] : []);
        message($type, $texte);
        rediriger(url('presse'));
    }
    if ($action === 'lot' && in_array(recu('quoi'), ['publier', 'depublier', 'une', 'plus_une', 'accueil_ajouter', 'accueil_retirer'], true)) {
        // en masse : le même geste pour tous les articles cochés
        $quoi = recu('quoi');
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', is_array($_POST['sel'] ?? null) ? $_POST['sel'] : [])))), 0, 300);
        $choisis = [];
        foreach ($ids as $x) { $l = bd_ligne('SELECT * FROM articles WHERE id = ?', [$x]); if ($l) $choisis[(int) $l['id']] = $l; }
        $n = 0;
        if (in_array($quoi, ['accueil_ajouter', 'accueil_retirer'], true)) {
            $ordre = array_map(fn($x) => (int) $x['id'], accueil_articles(articles_lister()));
            if ($quoi === 'accueil_ajouter') {
                // dans l'ordre de la collection, pas dans celui des cases : le rang reste prévisible
                foreach (array_map(fn($x) => (int) $x['id'], articles_lister()) as $x) if (isset($choisis[$x]) && !in_array($x, $ordre, true)) { $ordre[] = $x; $n++; }
            } else {
                $reste = array_values(array_diff($ordre, array_keys($choisis)));
                $n = count($ordre) - count($reste);
                $ordre = $reste;
            }
            if ($n) accueil_composer($ordre);
        } else {
            $colonne = in_array($quoi, ['publier', 'depublier'], true) ? 'publie' : 'une';
            $valeur = in_array($quoi, ['publier', 'une'], true) ? 1 : 0;
            foreach ($choisis as $l) {
                if ((int) $l['une'] === $valeur && $colonne === 'une' || (int) $l['publie'] === $valeur && $colonne === 'publie') continue;
                objet_enregistrer('articles', (int) $l['id'], [$colonne => $valeur], 'article', preg_replace('/\*/', '', $l['titre_en']) ?: $l['cle']);
                $n++;
            }
        }
        $dit = ['publier' => ['article publié', 'articles publiés'], 'depublier' => ['article dépublié', 'articles dépubliés'], 'une' => ['article mis à la une', 'articles mis à la une'],
            'plus_une' => ['article retiré de la une', 'articles retirés de la une'], 'accueil_ajouter' => ['article ajouté à l\'accueil', 'articles ajoutés à l\'accueil'], 'accueil_retirer' => ['article retiré de l\'accueil', 'articles retirés de l\'accueil']][$quoi];
        if (!$choisis) message('alerte', 'Cochez d\'abord les articles à traiter.');
        elseif (!$n) message('alerte', 'Rien à changer : les articles cochés étaient déjà dans cet état.');
        else message('ok', ucfirst(pluriel($n, $dit[0], $dit[1])) . '. Le site suivra à la prochaine publication.');
        rediriger(url('presse'));
    }
    if ($a && in_array($action, ['publier', 'depublier'], true)) {
        objet_enregistrer('articles', (int) $a['id'], ['publie' => $action === 'publier' ? 1 : 0], 'article', preg_replace('/\*/', '', $a['titre_en']) ?: $a['cle']);
    } elseif ($a && in_array($action, ['monter', 'descendre'], true)) {
        $ordre = array_map('intval', bd_colonne('SELECT id FROM articles ORDER BY ordre, id'));
        $i = array_search((int) $a['id'], $ordre, true);
        $j = $i + ($action === 'monter' ? -1 : 1);
        if ($i !== false && $j >= 0 && $j < count($ordre)) {
            [$ordre[$i], $ordre[$j]] = [$ordre[$j], $ordre[$i]];
            foreach ($ordre as $rang => $x) bd_modifier('articles', ['ordre' => $rang], ['id' => $x]);
        }
    } elseif ($a && in_array($action, ['accueil_ajouter', 'accueil_retirer'], true)) {
        // l'accueil : un article y entre en dernière place, ou le quitte ; les rangs se resserrent d'eux-mêmes
        $ordre = array_map(fn($x) => (int) $x['id'], accueil_articles(articles_lister()));
        $ordre = array_values(array_diff($ordre, [(int) $a['id']]));
        if ($action === 'accueil_ajouter') $ordre[] = (int) $a['id'];
        accueil_composer($ordre);
        message('ok', ($action === 'accueil_ajouter' ? 'Article ajouté à l\'accueil, en dernière place.' : 'Article retiré de l\'accueil.') . ' Le site suivra à la prochaine publication.');
        rediriger(url('presse') . '#accueil');
    }
    rediriger(url('presse') . ($a ? '#a-' . $a['id'] : ''));
}

// la collection entière : le tri et les filtres se font dans la page, par les en-têtes du tableau (une adresse d'avant, ?q=, préremplit « Chercher »)
$tous = articles_lister();
$articles = $tous;
$accueil = accueil_articles($tous);
$hors_accueil = array_values(array_filter($tous, fn($a) => !$a['accueil']));
$exemples = count(array_filter($tous, fn($a) => $a['exemple']));
$titre_article = fn(array $a) => preg_replace('/\*/', '', $a['titre_en']) ?: ('(sans titre) ' . $a['cle']);
$colonnes = 0;
?>
<div class="titre">
  <h1>Revue de presse</h1><span class="titre__suite" id="presse-suite">data/presse.js · <?= e(pluriel(count($tous), 'article', 'articles')) ?>, <?= count(array_filter($tous, fn($a) => $a['publie'])) ?> publiés, <?= count($accueil) ?> sur l'accueil</span>
  <div class="titre__actions">
    <a class="bouton" href="<?= e(url('article', ['id' => 'nouveau', 'import' => '1'])) ?>">Importer depuis une adresse</a>
    <a class="bouton bouton--plein" href="<?= e(url('article', ['id' => 'nouveau'])) ?>">Nouvel article</a>
  </div>
</div>
<p class="intro">Chaque article est une fiche unique : l'accueil, la page Presse, les fiches de concerts et les panneaux d'albums montrent tous le même. Publier, mettre sur l'accueil et « à la une » sont trois réglages indépendants : un article dépublié ne paraît nulle part, même sélectionné.</p>

<?php if ($exemples): ?>
<div class="carte carte--alerte">
  <h2>Faux articles de maquette</h2>
  <p><?= e(pluriel($exemples, 'article est un exemple inventé', 'articles sont des exemples inventés')) ?> (médias, auteurs, citations), gardés pour juger la mise en page. Ils portent la marque <span class="puce puce--erreur">exemple</span> et doivent disparaître avant la mise en production.</p>
  <?php if (peut('site.publier')): ?>
  <form method="post" class="actions"><?= champ_csrf() ?><input type="hidden" name="action" value="exemples">
    <button type="submit" class="bouton bouton--danger" data-confirmer="Supprimer définitivement les <?= (int) $exemples ?> faux articles de maquette et leurs médias inventés ?">Supprimer tous les faux articles</button></form>
  <?php else: ?><p class="aide">Leur suppression revient au pilote.</p><?php endif; ?>
</div>
<?php endif; ?>

<section class="carte" id="accueil" aria-labelledby="t-accueil" data-composition>
  <div class="carte__tete"><h2 id="t-accueil">Composition de l'accueil</h2><span class="carte__compte" data-composition-compte><?= count($accueil) ?></span>
    <span class="carte__suite discret" data-composition-etat role="status" aria-live="polite"></span></div>
  <p class="aide aide--haut">La grille ci-dessous est celle de l'accueil du site : quatre colonnes, un article en occupe une, deux ou les quatre. Faites glisser un article pour changer sa place (ou employez ses flèches), choisissez sa largeur : le numéro d'ordre suit, la grille se redessine, et tout s'enregistre aussitôt.</p>
  <div class="grille-presse" data-glisser="accueil" data-composition-grille role="list" aria-label="Articles de l'accueil, dans l'ordre">
    <?php foreach ($accueil as $i => $a): $nom_a = ($a['media'] ?? '—') . ' · ' . couper($titre_article($a), 40); ?>
      <div class="grille-presse__case grille-presse__case--<?= (int) $a['largeur'] ?><?= $a['exemple'] ? ' grille-presse__case--exemple' : '' ?><?= $a['publie'] ? '' : ' grille-presse__case--depublie' ?>" role="listitem" data-glisser-element data-id="<?= (int) $a['id'] ?>">
        <div>
          <span class="grille-presse__media"><?= e($a['media'] ?? '—') ?></span>
          <?php if (!$a['publie']): ?> <span class="puce puce--alerte">dépublié : ne paraîtra pas</span><?php endif; ?><?php if ($a['exemple']): ?> <span class="puce puce--erreur">exemple</span><?php endif; ?>
          <span class="grille-presse__texte"><?= e(couper(preg_replace('/[«»“”"]/u', '', (string) ($a['citation'] ?: $titre_article($a))), 120)) ?></span>
        </div>
        <div class="grille-presse__pied">
          <span class="grille-presse__rang" data-rang title="Numéro d'ordre : il suit la place de l'article"><?= $i + 1 ?></span>
          <label class="sr" for="larg-<?= (int) $a['id'] ?>">Largeur de « <?= e($nom_a) ?> »</label>
          <select id="larg-<?= (int) $a['id'] ?>" data-largeur><?php foreach ([1 => '1 col.', 2 => '2 col.', 4 => '4 col.'] as $n => $l): ?><option value="<?= $n ?>"<?= (int) $a['largeur'] === $n ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
          <button type="button" class="outil" data-glisser-avant title="Avancer d'une place" aria-label="Avancer « <?= e($nom_a) ?> » d'une place"><?= icone('chevron-gauche') ?></button>
          <button type="button" class="outil" data-glisser-apres title="Reculer d'une place" aria-label="Reculer « <?= e($nom_a) ?> » d'une place"><?= icone('chevron-droite') ?></button>
          <form method="post" class="en-ligne"><?= champ_csrf() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button type="submit" name="action" value="accueil_retirer" class="outil outil--retirer" title="Retirer de l'accueil" aria-label="Retirer « <?= e($nom_a) ?> » de l'accueil"><?= icone('fermer') ?></button></form>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$accueil): ?><p class="grille-presse__vide">Aucun article sur l'accueil : ajoutez-en ci-dessous.</p><?php endif; ?>
  </div>
  <details<?= $accueil ? '' : ' open' ?>>
    <summary>Ajouter un article à l'accueil (<?= count($hors_accueil) ?> disponibles)</summary>
    <?php if (!$hors_accueil): ?><p class="rien">Tous les articles sont sur l'accueil.</p><?php else: ?>
    <ul class="items">
      <?php foreach ($hors_accueil as $a): ?>
        <li><span><a class="item__titre" href="<?= e(url('article', ['id' => $a['id']])) ?>"><?= e($a['media'] ?? '—') ?></a> <span class="discret"><?= e(couper($titre_article($a), 70)) ?></span><?= $a['publie'] ? '' : ' <span class="puce puce--alerte">dépublié</span>' ?><?= $a['exemple'] ? ' <span class="puce puce--erreur">exemple</span>' : '' ?></span>
          <form method="post"><?= champ_csrf() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button type="submit" name="action" value="accueil_ajouter" class="bouton bouton--petit"><?= icone('plus') ?>Ajouter</button></form></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </details>
</section>

<?php if (!$articles): ?><div class="carte vide"><p>Aucun article dans la collection.</p></div><?php else: ?>
<?php /* data-vivant : publier, dépublier, monter, descendre se font sans recharger la page ; le tableau garde son tri et ses filtres */ ?>
<div class="carte" id="collection" data-vivant="#presse-suite, #collection">
  <div class="carte__tete"><h2>La collection <span class="discret">dans l'ordre de la page Presse</span></h2></div>
  <div class="tableau-outils">
    <div class="champ"><label for="chercher-articles">Chercher</label>
      <input type="search" id="chercher-articles" data-tableau-chercher="#t-articles" value="<?= e(recu('q')) ?>" placeholder="média, titre, auteur, citation" autocomplete="off"></div>
    <p class="aide" data-tableau-bilan="#t-articles" role="status" aria-live="polite"></p>
  </div>
  <?php /* en masse : les cases des lignes sont reliées à ce formulaire par leur attribut form (une ligne a déjà ses propres formulaires) */ ?>
  <form method="post" class="lot" id="lot-presse" data-lot="sel[]"><?= champ_csrf() ?><input type="hidden" name="action" value="lot">
    <button type="button" class="bouton bouton--petit" data-cocher="sel[]">Tout cocher</button>
    <span class="lot__compte" data-lot-compte role="status">rien de coché</span>
    <span class="lot__groupe"><button type="submit" name="quoi" value="publier" class="bouton bouton--petit bouton--doux">Publier</button>
      <button type="submit" name="quoi" value="depublier" class="bouton bouton--petit">Dépublier</button></span>
    <span class="lot__groupe"><button type="submit" name="quoi" value="une" class="bouton bouton--petit bouton--doux">Mettre à la une</button>
      <button type="submit" name="quoi" value="plus_une" class="bouton bouton--petit">Retirer de la une</button></span>
    <span class="lot__groupe"><button type="submit" name="quoi" value="accueil_ajouter" class="bouton bouton--petit bouton--doux">Ajouter à l'accueil</button>
      <button type="submit" name="quoi" value="accueil_retirer" class="bouton bouton--petit">Retirer de l'accueil</button></span>
    <?php if (ton_pret()): ?><span class="lot__groupe"><button type="submit" name="quoi" value="ton" class="bouton bouton--petit"<?= ia_configuree() ? '' : ' disabled title="L\'IA n\'est pas configurée"' ?> data-plein>Analyser le ton (IA)</button></span><?php endif; ?>
  </form>
  <p class="aide aide--haut">Cochez des articles (la case de chaque ligne, ou « Tout cocher » pour ceux qu'un filtre laisse voir), puis choisissez un geste : il vaut pour tous. Cliquez sur un en-tête pour trier (croissant, décroissant, puis l'ordre de la page Presse) ; l'entonnoir d'une colonne filtre ses valeurs. Les flèches ↑ ↓, qui règlent l'ordre de la page Presse, ne paraissent que sans tri ni filtre.</p>
  <div class="tableau-defile"><table class="tableau tableau--large" id="t-articles" data-tableau="articles">
    <thead><tr><th class="tableau__case"><span class="sr">Cocher</span></th><th data-tri="texte" data-filtre="liste">Média</th><th data-tri="texte" data-filtre="texte">Article</th><th data-filtre="liste">Type</th><th data-tri="date" data-filtre="liste">Date</th><th data-tri="nombre">Liens</th><th data-filtre="liste">État</th><th><span class="sr">Agir</span></th></tr></thead>
    <tbody>
    <?php foreach ($articles as $i => $a): $nc = (int) bd_valeur('SELECT COUNT(*) FROM articles_concerts WHERE article_id = ?', [$a['id']]); $nd = (int) bd_valeur('SELECT COUNT(*) FROM articles_disques WHERE article_id = ?', [$a['id']]);
        $etats = array_filter([$a['publie'] ? 'publié' : 'dépublié', $a['accueil'] ? 'accueil' : '', $a['une'] ? 'à la une' : '', $a['exemple'] ? 'exemple' : '',
            isset(TONS[$a['ton'] ?? '']) ? 'ton ' . mb_strtolower(TONS[$a['ton']][0]) : (ton_pret() ? 'ton non évalué' : '')]);
        $annee = preg_match('/^\d{4}/', (string) $a['date_article'], $an) ? $an[0] : ''; ?>
      <tr id="a-<?= (int) $a['id'] ?>"<?= $a['publie'] ? '' : ' class="passee"' ?>>
        <td class="tableau__case"><input type="checkbox" form="lot-presse" name="sel[]" value="<?= (int) $a['id'] ?>" aria-label="Cocher « <?= e($titre_article($a)) ?> »"></td>
        <td data-v="<?= e($a['media'] ?? '') ?>"><?= e($a['media'] ?? '—') ?></td>
        <th scope="row" class="tableau__principal" data-v="<?= e($titre_article($a)) ?>"><a href="<?= e(url('article', ['id' => $a['id']])) ?>"><?= e($titre_article($a)) ?></a>
          <?php if (trim((string) $a['citation']) !== ''): ?><br><span class="discret"><?= e(couper((string) $a['citation'], 110)) ?></span><?php endif; ?>
          <?php if ($a['auteur'] !== ''): ?><br><span class="discret"><?= e($a['auteur']) ?></span><?php endif; ?></th>
        <td data-f="<?= e($a['type'] !== '' ? (TYPES_ARTICLE[$a['type']] ?? $a['type']) : '') ?>"><?= $a['type'] !== '' ? '<span class="puce">' . e(TYPES_ARTICLE[$a['type']] ?? $a['type']) . '</span>' : '<span class="discret">—</span>' ?></td>
        <td class="date" data-v="<?= e((string) $a['date_article']) ?>" data-f="<?= e($annee) ?>"><?= e($a['date_article']) ?: '<span class="discret">—</span>' ?></td>
        <td class="discret" data-v="<?= $nc + $nd ?>"><?= $nc ? e(pluriel($nc, 'concert', 'concerts')) : '' ?><?= $nc && $nd ? ', ' : '' ?><?= $nd ? e(pluriel($nd, 'album', 'albums')) : '' ?><?= $a['lien'] !== '' ? '' : (($nc || $nd) ? '<br>' : '') . 'sans adresse' ?></td>
        <td class="tableau__etats" data-f="<?= e(implode('|', $etats)) ?>"><?= $a['publie'] ? '<span class="puce puce--ok">publié</span>' : '<span class="puce puce--alerte">dépublié</span>' ?>
          <?= $a['accueil'] ? '<span class="puce puce--accent">accueil</span>' : '' ?><?= $a['une'] ? ' <span class="puce puce--accent">à la une</span>' : '' ?><?= $a['exemple'] ? ' <span class="puce puce--erreur">exemple</span>' : '' ?> <?= ton_puce($a) ?></td>
        <td class="tableau__actions">
          <form method="post" class="en-ligne"><?= champ_csrf() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
            <button type="submit" name="action" value="monter" class="outil outil--ordre" title="Monter dans la page Presse" aria-label="Monter cet article"<?= $i === 0 ? ' disabled' : '' ?>>↑</button>
            <button type="submit" name="action" value="descendre" class="outil outil--ordre" title="Descendre dans la page Presse" aria-label="Descendre cet article"<?= $i === count($articles) - 1 ? ' disabled' : '' ?>>↓</button>
            <button type="submit" name="action" value="<?= $a['publie'] ? 'depublier' : 'publier' ?>" class="bouton bouton--petit"><?= $a['publie'] ? 'Dépublier' : 'Publier' ?></button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php endif; ?>
<p class="aide">Les médias de presse (nom, logo, site, pays, langue) sont des fiches de l'<a href="<?= e(url('annuaire', ['categorie' => 'media'])) ?>">annuaire</a> : un média ne se saisit qu'une fois.</p>

<?= apercu_zones(['PRESSE' => 'Accueil']) ?>
