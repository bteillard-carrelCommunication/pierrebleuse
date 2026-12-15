<?php
/**
 * Référencement : ce que Pupitre écrit pour les moteurs de recherche et les moteurs à réponse, à chaque publication, en
 * même temps que les données et les zones des pages (inclus/publication.php).
 *
 *   1. L'EN-TÊTE DE CHAQUE PAGE DU SITE (zone DESCRIPTION-STATIQUE) : une description propre à la page (libellé
 *      meta.description.<page> de Pupitre, ou le texte « description » pour l'accueil), l'adresse canonique, les balises
 *      de partage (Open Graph, Twitter) avec l'image de partage du site (assets/img/partage.jpg), et, sur l'accueil, les
 *      données structurées de l'artiste et du site (schema.org Person, WebSite, ProfilePage : nom, fonction, image, liens
 *      vers ses comptes et Wikidata). Tout vient des données exportées et de la page elle-même : tests/repli.php le
 *      contrôle sans base.
 *   2. LES PAGES DÉTAILLÉES, si le réglage « pages_detaillees » est ouvert (Administration › Réglages) : une page statique
 *      par concert publié (concerts/<clé>.html) et par disque publié (albums/<clé>.html). Chaque page porte ses textes
 *      dans toutes les langues du site (un bloc [data-langue-bloc] par langue, comme les pages légales), un fil d'Ariane
 *      (Accueil › Concerts › le concert), son titre, sa description, son adresse canonique, ses balises de partage et ses
 *      données structurées (MusicEvent ou MusicAlbum, les critiques de presse en Review, le fil d'Ariane en
 *      BreadcrumbList). Elle est bâtie sur la page Crédits du moment (en-tête, pied, scripts) : un changement de l'en-tête
 *      ou du pied du site la suit d'elle-même. Rangée un dossier sous la racine, ses liens relatifs remontent d'un cran
 *      (fiche_relatifs). Les données du site disent quelle page existe (« page » dans data/agenda.js et data/disques.js) :
 *      la fiche dépliée d'un concert ou d'un disque y mène par un lien discret ; le clic sur un concert déplie toujours sa
 *      fiche sur place. Une page qui n'a plus de concert ou de disque (retiré du site, ou réglage refermé) n'est pas
 *      effacée : elle devient une page « plus disponible », hors des moteurs (noindex), qui renvoie à l'accueil.
 *   3. LE PLAN DU SITE : sitemap.xml est un index qui renvoie à une partie par genre (sitemap-pages.xml,
 *      sitemap-concerts.xml, sitemap-albums.xml). Chaque adresse porte la date de son dernier changement de contenu (la
 *      date du jour pour une page qui change à cette publication, sinon celle du plan précédent) et, en commentaire, le
 *      titre de la page, pour qui ouvre le plan dans un navigateur. L'adresse des pages est celle que robots.txt déclare
 *      pour le plan du site.
 *   4. INDEXNOW, si le réglage « indexnow » est ouvert : la clé (réglage indexnow_cle) est publiée à la racine du site
 *      (<clé>.txt) et, après chaque publication, les adresses dont le contenu a changé sont signalées à api.indexnow.org
 *      (Bing, et par lui les moteurs à réponse qui lisent son index). Rien ne part depuis un poste de développement.
 *
 * Rien d'autre ne change sur le site : les pages existantes gardent leur fonctionnement.
 */

defined('PUPITRE') or exit;

/** Dossiers des pages détaillées, par genre : concerts/<clé>.html, albums/<clé>.html. */
const FICHE_DOSSIERS = ['concert' => 'concerts', 'album' => 'albums'];

/** Chemin d'une page détaillée, relatif à la racine du site. */
const FICHE_MOTIF = '#^(concerts|albums)/[a-z0-9][a-z0-9-]*\.html$#';

/** L'image de partage du site (Open Graph), quand la page n'a pas d'image propre : un fichier déposé à la main. */
const PARTAGE_IMAGE = 'assets/img/partage.jpg';

/** Les parties du plan du site : fichier => ce qu'il liste. L'index sitemap.xml les énumère. */
const SITEMAP_PARTIES = ['sitemap-pages.xml' => 'pages', 'sitemap-concerts.xml' => 'concerts', 'sitemap-albums.xml' => 'albums'];

/** Textes propres aux pages détaillées : clé => [en, fr]. Un libellé du même nom dans data/libelles.js l'emporte. */
const FICHE_LIBELLES = [
    'fiche.concert' => ['Concert', 'Concert'],
    'fiche.opera' => ['Opera', 'Opéra'],
    'fiche.tournee' => ['Tour', 'Tournée'],
    'fiche.album' => ['Album', 'Album'],
    'fiche.date' => ['Date', 'Date'],
    'fiche.dates' => ['Dates', 'Dates'],
    'fiche.lieu' => ['Venue', 'Lieu'],
    'fiche.direction' => ['Conductor', 'Direction'],
    'fiche.label' => ['Label', 'Label'],
    'fiche.accueil' => ['Home', 'Accueil'],
    'fiche.fil' => ['You are here', 'Vous êtes ici'],
    'fiche.retiree' => ['This page is no longer available', 'Cette page n\'est plus disponible'],
    'fiche.retiree.texte' => ['The concert or the recording it presented is no longer listed on the website.', 'Le concert ou le disque qu\'elle présentait ne figure plus sur le site.'],
];

/**
 * Descriptions de départ des pages du site, par page : [en, fr], « {artiste} » pour le nom de l'artiste. Le libellé
 * meta.description.<page> de Pupitre (migration 028) l'emporte ; l'accueil garde son texte « description ».
 */
const META_DESCRIPTIONS = [
    'concerts.html' => ['All the concerts conducted by {artiste}: upcoming dates and past seasons, with venues, orchestras, programmes and press reviews.',
        'Tous les concerts dirigés par {artiste} : dates à venir et saisons passées, avec les salles, les orchestres, les programmes et les critiques.'],
    'presse.html' => ['Press reviews of conductor {artiste}: articles, quotes and interviews from the international press.',
        'Revue de presse du chef d\'orchestre {artiste} : articles, citations et entretiens de la presse internationale.'],
    'mentions-legales.html' => ['Legal notice of the official website of conductor {artiste}.', 'Mentions légales du site officiel du chef d\'orchestre {artiste}.'],
    'confidentialite.html' => ['Privacy policy of the official website of conductor {artiste}.', 'Politique de confidentialité du site officiel du chef d\'orchestre {artiste}.'],
    'credits.html' => ['Credits of the official website of conductor {artiste}: photographs, videos, design and development.',
        'Crédits du site officiel du chef d\'orchestre {artiste} : photographies, vidéos, conception et réalisation.'],
];

// ---------- Communs ----------

function fiche_est_page(string $nom): bool
{
    return (bool) preg_match(FICHE_MOTIF, $nom);
}

/** Le réglage : les pages détaillées sont-elles écrites à la publication ? */
function fiches_actives(): bool
{
    return reglage('pages_detaillees') === '1';
}

function fiche_cle(string $id): string
{
    $c = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(slug($id, 120))), '-');
    return $c !== '' ? $c : 'x';
}

function fiche_fichier(string $genre, string $id): string
{
    return FICHE_DOSSIERS[$genre] . '/' . fiche_cle($id) . '.html';
}

/** Un concert a-t-il sa page ? Tout ce qui se joue (concert, opéra, tournée) ; pas une sortie de disque de l'agenda. */
function fiche_concert_possible(array $ev): bool
{
    return ($ev['type'] ?? '') !== 'disque' && !empty($ev['representations']) && (string) ($ev['id'] ?? '') !== '';
}

/** Pose « page » sur les concerts et les disques qui ont la leur (site_exports()). */
function fiches_marquer(array &$exports): void
{
    if (!fiches_actives()) return;
    foreach ($exports['AGENDA_DONNEES']['evenements'] ?? [] as $i => $ev) {
        if (fiche_concert_possible($ev)) $exports['AGENDA_DONNEES']['evenements'][$i]['page'] = fiche_fichier('concert', (string) $ev['id']);
    }
    foreach ($exports['DISQUES'] ?? [] as $i => $d) {
        if ((string) ($d['id'] ?? '') !== '') $exports['DISQUES'][$i]['page'] = fiche_fichier('album', (string) $d['id']);
    }
}

function fiche_lib(string $cle, string $langue): string
{
    $t = site_libelle($cle, $langue);
    if ($t !== '') return $t;
    $l = FICHE_LIBELLES[$cle] ?? null;
    return $l ? ($langue === 'fr' ? $l[1] : $l[0]) : '';
}

/** Texte brut (titre, description, attribut) : sans astérisques ni balises, espaces resserrés. */
function fiche_brut(string $s): string
{
    return trim(preg_replace('/\s+/u', ' ', strip_tags(preg_replace('/\*([^*]+)\*/u', '$1', $s))));
}

/** Des phrases, tant qu'elles tiennent en $n caractères (la première toujours, coupée s'il le faut) : une description ne s'arrête pas au milieu d'une phrase. */
function fiche_phrases(array $phrases, int $n = 200): string
{
    $s = '';
    foreach (array_values(array_filter($phrases, 'strlen')) as $i => $p) {
        if ($i === 0) { $s = fiche_couper($p, $n); continue; }
        if (mb_strlen($s . ' ' . $p) > $n) break;
        $s .= ' ' . $p;
    }
    return $s;
}

/** Coupe un texte à $n caractères, au dernier mot entier. */
function fiche_couper(string $s, int $n = 170): string
{
    if (mb_strlen($s) <= $n) return $s;
    $c = mb_substr($s, 0, $n - 1);
    $i = mb_strrpos($c, ' ');
    return rtrim($i > 60 ? mb_substr($c, 0, $i) : $c, " ,;:.–-") . '…';
}

function fiche_e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Paragraphes d'un texte saisi (lignes vides entre eux). */
function fiche_paragraphes(string $t, string $classe = ''): string
{
    $s = '';
    foreach (preg_split('/\n\s*\n/u', trim($t)) as $p) {
        if (trim($p) !== '') $s .= '<p' . ($classe ? ' class="' . $classe . '"' : '') . '>' . nl2br(site_html(trim($p)), false) . '</p>';
    }
    return $s;
}

/** L'adresse publique d'où les moteurs lisent le site : celle que robots.txt donne au plan du site, sinon le réglage. */
function referencement_base(string $racine): string
{
    $robots = is_file($racine . '/robots.txt') ? (string) file_get_contents($racine . '/robots.txt') : '';
    if (preg_match('#^\s*Sitemap:\s*(https?://\S+?)/sitemap\.xml\s*$#mi', $robots, $m)) return $m[1] . '/';
    return site_adresse();
}

/** Une adresse d'image utilisable hors du site : absolue telle quelle, relative rapportée à la base. */
function fiche_adresse_image(string $src, string $base): string
{
    if ($src === '') return '';
    if (preg_match('#^https?://#i', $src)) return $src;
    return $base . ltrim($src, './');
}

/** L'image de partage du site, en adresse complète ; '' si le fichier n'est pas déposé. */
function referencement_image(string $racine, string $base): string
{
    return ($base !== '' && is_file($racine . '/' . PARTAGE_IMAGE)) ? $base . PARTAGE_IMAGE : '';
}

/** Les langues du site et celle par défaut, d'après les données exportées (data/site.js) : [codes, défaut]. */
function referencement_langues(array $site): array
{
    $langues = array_values(array_filter(array_map(fn($l) => (string) ($l['code'] ?? ''), $site['langues']['liste'] ?? []), 'strlen')) ?: ['en'];
    $defaut = (string) ($site['langues']['defaut'] ?? $langues[0]);
    if (!in_array($defaut, $langues, true)) $defaut = $langues[0];
    return [$langues, $defaut];
}

/** La locale Open Graph d'une langue (en_GB), d'après data/site.js. */
function referencement_locale(array $site, string $langue): string
{
    foreach ($site['langues']['liste'] ?? [] as $l) {
        if (($l['code'] ?? '') === $langue && !empty($l['locale'])) return str_replace('-', '_', (string) $l['locale']);
    }
    return $langue;
}

/** Le nom de l'artiste, d'après les données exportées (SITE.identite.nom), sinon celui donné. */
function referencement_artiste(array $d, string $defaut = ''): string
{
    $n = fiche_brut((string) ($d['SITE']['identite']['nom'] ?? ''));
    return $n !== '' ? $n : ($defaut !== '' ? $defaut : 'Pierre Bleuse');
}

/** Les balises de partage d'une page : Open Graph et Twitter. */
function referencement_partage(string $titre, string $description, string $url, string $type, string $image, array $site, string $artiste, string $langue): array
{
    $h = ['<meta property="og:type" content="' . fiche_e($type) . '">', '<meta property="og:site_name" content="' . fiche_e($artiste) . '">', '<meta property="og:title" content="' . fiche_e($titre) . '">'];
    if ($description !== '') $h[] = '<meta property="og:description" content="' . fiche_e($description) . '">';
    $h[] = '<meta property="og:url" content="' . fiche_e($url) . '">';
    if ($image !== '') $h[] = '<meta property="og:image" content="' . fiche_e($image) . '">';
    $h[] = '<meta property="og:locale" content="' . fiche_e(referencement_locale($site, $langue)) . '">';
    $h[] = '<meta name="twitter:card" content="' . ($image !== '' ? 'summary_large_image' : 'summary') . '">';
    return $h;
}

function referencement_jsonld(array $donnees): string
{
    return '<script type="application/ld+json">' . json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
}

// ---------- L'en-tête des pages du site ----------

/**
 * La description d'une page du site, dans une langue : l'accueil a son texte « description » ; les autres pages leur
 * libellé meta.description.<page>, sinon la description de départ (META_DESCRIPTIONS), sinon celle de l'accueil.
 */
function referencement_description(string $nom, array $d, string $langue, string $artiste): string
{
    $generale = fiche_brut(site_choisir($d['TEXTES']['description'] ?? '', $langue));
    if ($nom === 'index.html') return $generale;
    $t = fiche_brut(site_libelle('meta.description.' . preg_replace('/\.html$/', '', $nom), $langue));
    if ($t !== '') return $t;
    $depart = META_DESCRIPTIONS[$nom] ?? null;
    if ($depart) return str_replace('{artiste}', $artiste, $langue === 'fr' ? $depart[1] : $depart[0]);
    return $generale;
}

/** Les données structurées de l'accueil : le site, l'artiste (avec ses comptes et Wikidata), la page de profil. */
function referencement_identite_ld(array $d, string $base, string $image, string $artiste, string $titre, string $description, array $langues): array
{
    $identite = $d['SITE']['identite'] ?? [];
    $memes = [];
    foreach ($d['RESEAUX'] ?? [] as $r) if (preg_match('#^https?://#i', (string) ($r['url'] ?? ''))) $memes[] = (string) $r['url'];
    if (preg_match('/^Q\d+$/', (string) ($identite['wikidata'] ?? ''))) $memes[] = 'https://www.wikidata.org/wiki/' . $identite['wikidata'];
    foreach ((array) ($identite['liens'] ?? []) as $u) if (preg_match('#^https?://#i', (string) $u)) $memes[] = (string) $u;
    $personne = ['@type' => 'Person', '@id' => $base . '#artiste', 'name' => $artiste, 'jobTitle' => 'Conductor', 'url' => $base];
    if ($image !== '') $personne['image'] = $image;
    if ($description !== '') $personne['description'] = $description;
    if ($memes) $personne['sameAs'] = array_values(array_unique($memes));
    $site = ['@type' => 'WebSite', '@id' => $base . '#site', 'url' => $base, 'name' => $artiste, 'inLanguage' => $langues, 'publisher' => ['@id' => $base . '#artiste']];
    $page = ['@type' => ['WebPage', 'ProfilePage'], '@id' => $base . '#accueil', 'url' => $base, 'name' => $titre, 'isPartOf' => ['@id' => $base . '#site'], 'mainEntity' => ['@id' => $base . '#artiste']];
    return ['@context' => 'https://schema.org', '@graph' => [$site, $personne, $page]];
}

/**
 * La zone DESCRIPTION-STATIQUE d'une page du site ($nom : index.html, concerts.html…), telle que la publication l'écrit :
 * description, adresse canonique, balises de partage, et sur l'accueil les données structurées. Rien n'est lu dans la
 * base : tout vient des données exportées ($exports), de la page ($html : son <title>) et de la racine (l'image de partage).
 * Sans adresse publique ($base vide), seule la description est écrite.
 */
function referencement_tete(string $nom, string $html, array $exports, string $base, string $racine): array
{
    $d = json_decode(json_encode($exports), true);
    $site = $d['SITE'] ?? [];
    [$langues, $defaut] = referencement_langues($site);
    if (!repli_contexte()['libelles'] && !empty($d['LIBELLES'])) repli_contexte($d + ['@langue' => $defaut]);
    $artiste = referencement_artiste($d);
    $description = referencement_description($nom, $d, $defaut, $artiste);
    $lignes = [];
    if ($description !== '') $lignes[] = '<meta name="description" content="' . site_attribut($description) . '">';
    if ($base === '') return $lignes;
    $titre = preg_match('#<title>(.*?)</title>#s', $html, $m) ? fiche_brut(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) : $artiste;
    $url = $base . ($nom === 'index.html' ? '' : $nom);
    $image = referencement_image($racine, $base);
    $lignes[] = '<link rel="canonical" href="' . fiche_e($url) . '">';
    $lignes = array_merge($lignes, referencement_partage($titre, $description, $url, 'website', $image, $site, $artiste, $defaut));
    if ($nom === 'index.html') $lignes[] = referencement_jsonld(referencement_identite_ld($d, $base, $image, $artiste, $titre, $description, $langues));
    return $lignes;
}

// ---------- Les pages détaillées ----------

/** Le modèle des pages détaillées : credits.html tel que la publication l'écrit (en-tête, pied, scripts du moment). */
function fiche_modele(array $fichiers, string $racine): string
{
    $modele = $fichiers['credits.html'] ?? (is_file($racine . '/credits.html') ? (string) file_get_contents($racine . '/credits.html') : '');
    if ($modele === '' || stripos($modele, '<main class="page">') === false || stripos($modele, '</main>') === false || !preg_match('#<title>.*?</title>#s', $modele)) {
        throw new ErreurPublication('Pages détaillées : la page credits.html, qui leur sert de modèle, n\'a pas la forme attendue (<title>, <main class="page">). Refermez « Pages détaillées » (Administration › Réglages) pour publier sans elles.');
    }
    return $modele;
}

/** Les pages détaillées déjà sur le disque : concerts/*.html, albums/*.html, en chemins relatifs à la racine. */
function fiches_existantes(string $racine): array
{
    $l = [];
    foreach (FICHE_DOSSIERS as $dossier) {
        foreach (glob($racine . '/' . $dossier . '/*.html') ?: [] as $f) {
            $chemin = $dossier . '/' . basename($f);
            if (fiche_est_page($chemin)) $l[] = $chemin;
        }
    }
    return $l;
}

/**
 * Les pages détaillées à écrire : ['fichiers' => [chemin => html], 'indexables' => [chemin, …]].
 * $fichiers : ce que la publication écrit déjà (pages à zones comprises), pour en tirer le gabarit (credits.html).
 */
function fiches_fichiers(array $exports, array $fichiers, string $racine, string $base, string $artiste): array
{
    $d = json_decode(json_encode($exports), true);
    $site = $d['SITE'] ?? [];
    [$langues, $defaut] = referencement_langues($site);
    $sortie = ['fichiers' => [], 'indexables' => []];

    $existants = fiches_existantes($racine);
    if (!fiches_actives() && !$existants) return $sortie;

    $modele = fiche_modele($fichiers, $racine);
    $ctx = ['langues' => $langues, 'defaut' => $defaut, 'base' => $base, 'artiste' => referencement_artiste($d, $artiste), 'image' => referencement_image($racine, $base), 'site' => $site];
    $presse = [];
    foreach ($d['PRESSE'] ?? [] as $a) $presse[(string) $a['id']] = $a;

    if (fiches_actives()) {
        foreach ($d['AGENDA_DONNEES']['evenements'] ?? [] as $ev) {
            if (!fiche_concert_possible($ev)) continue;
            $chemin = fiche_fichier('concert', (string) $ev['id']);
            $articles = array_values(array_filter($presse, fn($a) => in_array((string) $ev['id'], (array) ($a['concerts'] ?? []), true)));
            $sortie['fichiers'][$chemin] = fiche_concert_page($modele, $ev, $articles, $ctx);
            $sortie['indexables'][] = $chemin;
        }
        foreach ($d['DISQUES'] ?? [] as $disque) {
            if ((string) ($disque['id'] ?? '') === '') continue;
            $chemin = fiche_fichier('album', (string) $disque['id']);
            $articles = array_values(array_filter(array_map(fn($id) => $presse[(string) $id] ?? null, (array) ($disque['articles'] ?? []))));
            $sortie['fichiers'][$chemin] = fiche_album_page($modele, $disque, $articles, $ctx);
            $sortie['indexables'][] = $chemin;
        }
    }
    // les pages d'hier qui n'ont plus de concert ni de disque : « plus disponible », hors des moteurs
    foreach ($existants as $chemin) {
        if (!isset($sortie['fichiers'][$chemin])) $sortie['fichiers'][$chemin] = fiche_retiree_page($modele, $ctx, str_starts_with($chemin, 'albums/'));
    }
    ksort($sortie['fichiers']);
    sort($sortie['indexables']);
    return $sortie;
}

/**
 * Une page rangée un dossier sous la racine : ses liens relatifs (css/, js/, data/, assets/, ./, concerts.html…) remontent
 * d'un cran. Les adresses absolues, les ancres (#), les paramètres (?lang=) et les données (data:) ne bougent pas.
 */
function fiche_relatifs(string $html): string
{
    return preg_replace_callback('#\b(href|src|poster)="([^"]*)"#', function (array $m): string {
        $u = $m[2];
        if ($u === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|\#|\?|/|\.\./)#i', $u)) return $m[0];
        if (str_starts_with($u, './')) $u = substr($u, 2);
        return $m[1] . '="../' . $u . '"';
    }, $html);
}

/**
 * Une page bâtie sur le modèle (credits.html) : son <html>, son <title>, sa description et ses balises d'en-tête, son
 * <main>, puis ses liens relatifs remontés d'un cran. $tete : titres et descriptions par langue, canonique, image, type
 * de partage, données structurées, noindex.
 */
function fiche_gabarit(string $modele, array $tete, string $principal, array $ctx): string
{
    $defaut = $ctx['defaut'];
    $titres = $tete['titres'];
    $descriptions = $tete['descriptions'] ?? [];
    $attrs = ' lang="' . fiche_e($defaut) . '" data-page-propre';
    foreach ($titres as $l => $t) $attrs .= ' data-titre-' . fiche_e($l) . '="' . fiche_e($t) . '"';
    foreach ($descriptions as $l => $t) $attrs .= ' data-description-' . fiche_e($l) . '="' . fiche_e($t) . '"';
    $titre = $titres[$defaut] ?? reset($titres);
    $description = $descriptions[$defaut] ?? (reset($descriptions) ?: '');

    $h = [];
    if ($description !== '') $h[] = '<meta name="description" content="' . fiche_e($description) . '">';
    if (!empty($tete['noindex'])) $h[] = '<meta name="robots" content="noindex, follow">';
    if (!empty($tete['canonique'])) {
        $h[] = '<link rel="canonical" href="' . fiche_e($tete['canonique']) . '">';
        $h = array_merge($h, referencement_partage($titre, $description, $tete['canonique'], $tete['og_type'] ?? 'website', $tete['image'] ?: $ctx['image'], $ctx['site'], $ctx['artiste'], $defaut));
    }
    if (!empty($tete['jsonld'])) $h[] = referencement_jsonld($tete['jsonld']);
    $bloc = implode("\n  ", $h);

    $p = preg_replace_callback('/<html\b[^>]*>/i', fn() => '<html' . $attrs . '>', $modele, 1);
    $p = preg_replace_callback('#<title>.*?</title>#s', fn() => '<title>' . fiche_e($titre) . '</title>', $p, 1);
    $p = preg_replace_callback('#<!-- DESCRIPTION-STATIQUE:DEBUT.*?<!-- DESCRIPTION-STATIQUE:FIN -->#s', fn() => $bloc, $p, 1, $n);
    if (!$n) $p = preg_replace_callback('#</title>#', fn() => "</title>\n  " . $bloc, $p, 1);
    $p = preg_replace('#<meta name="robots"[^>]*>\s*#i', '', $p);          // le modèle n'en porte pas ; par sûreté
    if (!empty($tete['noindex'])) $p = preg_replace_callback('#</title>#', fn() => "</title>\n  " . '<meta name="robots" content="noindex, follow">', $p, 1);
    $p = preg_replace_callback('#(<body[^>]*>\s*)<!--.*?-->#s', fn($m) => $m[1] . '<!-- Page détaillée, écrite par Pupitre à chaque publication (inclus/site/referencement.php) : ne pas modifier à la main. -->', $p, 1);
    $p = str_replace(' aria-current="page"', '', $p);                  // le menu du modèle marque « Crédits » : pas ici (le fil d'Ariane, lui, garde le sien)
    $p = preg_replace_callback('#<main class="page">.*</main>#s', fn() => $principal, $p, 1);
    return fiche_relatifs($p);
}

/** Le bloc d'une langue : visible pour la langue par défaut, masqué pour les autres (js/contenu.js choisit). */
function fiche_bloc(string $langue, string $defaut, string $corps): string
{
    return '<div class="legal fiche-page" data-langue-bloc="' . fiche_e($langue) . '" lang="' . fiche_e($langue) . '"' . ($langue === $defaut ? '' : ' hidden') . '>' . "\n" . $corps . "\n        </div>";
}

/**
 * Le fil d'Ariane d'un bloc de langue : $etapes = [[texte, adresse], …, [texte]], la dernière est la page elle-même.
 * Les adresses sont celles d'une page à la racine : fiche_relatifs les remonte d'un cran.
 */
function fiche_fil(array $etapes, string $langue): string
{
    $s = '          <nav class="fil-ariane" aria-label="' . fiche_e(fiche_lib('fiche.fil', $langue)) . '"><ol>';
    foreach ($etapes as $i => $e) {
        $texte = site_html(fiche_brut((string) $e[0]));
        $s .= isset($e[1]) && $i < count($etapes) - 1 ? '<li><a href="' . fiche_e((string) $e[1]) . '">' . $texte . '</a></li>' : '<li aria-current="page">' . $texte . '</li>';
    }
    return $s . '</ol></nav>' . "\n";
}

/** Le même fil, en données structurées (BreadcrumbList) : $etapes = [[texte, adresse complète], …, [texte]]. */
function fiche_fil_ld(array $etapes): array
{
    $items = [];
    foreach ($etapes as $i => $e) {
        $item = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => fiche_brut((string) $e[0])];
        if (isset($e[1])) $item['item'] = $e[1];
        $items[] = $item;
    }
    return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
}

/**
 * Le corps de la page. « Back to home » ramène à la section de l'accueil d'où vient la page ($accueil : ./#agenda pour
 * un concert, ./#disques pour un disque), comme concerts.html (./#agenda) et presse.html (./#presse).
 */
function fiche_principal(string $blocs, string $accueil, string $defaut): string
{
    return '<main class="page page--fiche">' . "\n"
        . '    <div class="grille">' . "\n"
        . '      <div class="bloc-plein">' . "\n"
        . '        <p class="page__retour"><a href="' . fiche_e($accueil) . '" data-t="page.retour">' . site_html(fiche_lib('page.retour', $defaut) ?: 'Back to home') . '</a></p>' . "\n"
        . '        ' . $blocs . "\n"
        . '      </div>' . "\n"
        . '    </div>' . "\n"
        . '  </main>';
}

/** Les représentations d'un concert, dans l'ordre : chacune avec sa ville, son pays et sa salle (celles du concert par défaut). */
function fiche_dates(array $ev): array
{
    $reps = array_values($ev['representations'] ?? []);
    usort($reps, fn($a, $b) => [(string) $a['date'], (string) ($a['heure'] ?? '')] <=> [(string) $b['date'], (string) ($b['heure'] ?? '')]);
    foreach ($reps as $i => $r) {
        foreach (['ville', 'pays', 'salle'] as $k) $reps[$i][$k] = $r[$k] ?? ($ev[$k] ?? '');
    }
    return $reps;
}

/** « Malmö Live Konserthus, Malmö (Suède) ». */
function fiche_lieu(array $r, string $langue): string
{
    $salle = site_choisir($r['salle'] ?? '', $langue);
    $ville = site_choisir($r['ville'] ?? '', $langue);
    $pays = site_choisir($r['pays'] ?? '', $langue);
    $ou = $ville . ($pays !== '' && $ville !== '' ? ' (' . $pays . ')' : $pays);
    return implode(', ', array_filter([$salle, $ou], 'strlen'));
}

function fiche_villes(array $reps, string $langue): array
{
    $v = [];
    foreach ($reps as $r) {
        $x = site_choisir($r['ville'] ?? '', $langue);
        if ($x !== '' && !in_array($x, $v, true)) $v[] = $x;
    }
    return $v;
}

function fiche_liste(array $noms, string $langue): string
{
    $noms = array_values(array_filter($noms, 'strlen'));
    if (count($noms) < 2) return $noms[0] ?? '';
    $fin = array_pop($noms);
    return implode(', ', $noms) . ($langue === 'fr' ? ' et ' : ' and ') . $fin;
}

/** Les critiques d'un concert ou d'un disque : citation principale, signature, lien vers l'article. */
function fiche_critiques(array $articles, string $titre_cle, string $langue): string
{
    if (!$articles) return '';
    $s = '          <h2>' . site_html(fiche_lib($titre_cle, $langue)) . '</h2>' . "\n" . '          <ul class="fiche-page__critiques">';
    foreach ($articles as $a) {
        $c = article_citation($a);
        $signature = implode(' · ', array_filter([(string) ($a['media'] ?? ''), (string) ($a['auteur'] ?? ''), site_date_article((string) ($a['date'] ?? ''), $langue)], 'strlen'));
        $s .= "\n" . '            <li>';
        if ($c) {
            $s .= '<blockquote lang="' . fiche_e(($c['langue'] ?? '') ?: $langue) . '">' . site_html((string) $c['texte']) . '</blockquote>';
            $trad = (string) (($c['traduction'] ?? [])[$langue] ?? '');
            if ($trad !== '' && ($c['langue'] ?? '') !== $langue) $s .= '<p class="fiche-page__traduction">' . site_html($trad) . '</p>';
        } else {
            $s .= '<p>' . site_html(site_choisir($a['titre'] ?? '', $langue)) . '</p>';
        }
        $s .= '<p class="fiche-page__signature">' . site_html($signature);
        if (!empty($a['lien'])) $s .= ' · ' . site_lien((string) $a['lien'], site_html(fiche_lib('presse.lire', $langue)), 'lien');
        $s .= '</p></li>';
    }
    return $s . "\n" . '          </ul>';
}

/** Les mêmes critiques en données structurées (Review) : média, auteur, date, citation, lien vers l'article. */
function fiche_critiques_ld(array $articles): array
{
    $l = [];
    foreach ($articles as $a) {
        $media = fiche_brut((string) ($a['media'] ?? ''));
        $auteur = fiche_brut((string) ($a['auteur'] ?? ''));
        $c = article_citation($a);
        $r = ['@type' => 'Review'];
        if ($auteur !== '') $r['author'] = ['@type' => 'Person', 'name' => $auteur];
        elseif ($media !== '') $r['author'] = ['@type' => 'Organization', 'name' => $media];
        if ($media !== '') $r['publisher'] = ['@type' => 'Organization', 'name' => $media];
        if (!empty($a['date'])) $r['datePublished'] = (string) $a['date'];
        $titre = fiche_brut(site_choisir($a['titre'] ?? '', 'en'));
        if ($titre !== '') $r['name'] = $titre;
        if ($c && (string) $c['texte'] !== '') {
            $r['reviewBody'] = fiche_brut((string) $c['texte']);
            if (!empty($c['langue'])) $r['inLanguage'] = (string) $c['langue'];
        }
        if (!empty($a['lien']) && preg_match('#^https?://#i', (string) $a['lien'])) $r['url'] = (string) $a['lien'];
        if (count($r) > 1) $l[] = $r;
    }
    return $l;
}

/** La personne de l'artiste, dans les données structurées : la même entité que sur l'accueil (@id). */
function fiche_artiste_ld(string $artiste, string $base): array
{
    return ['@type' => 'Person', '@id' => $base . '#artiste', 'name' => $artiste, 'url' => $base, 'jobTitle' => 'Conductor'];
}

/** Titre de la page d'un concert, dans une langue : « Malmö SymfoniOrkester · Malmö, 15 octobre 2026 · Pierre Bleuse ». */
function fiche_concert_titre(array $ev, array $reps, string $langue, string $artiste): string
{
    $titre = fiche_brut(site_choisir($ev['titre'] ?? '', $langue));
    $villes = fiche_villes($reps, $langue);
    $quand = site_plage($reps[0]['date'], end($reps)['date'], $langue);
    $ou = count($villes) > 2 ? $villes[0] . ', ' . $villes[1] . '…' : implode(', ', $villes);
    return implode(' · ', array_filter([$titre, trim($ou . ($ou !== '' ? ', ' : '') . $quand), $artiste], 'strlen'));
}

/**
 * Description d'un concert, sans temps de verbe : la page ne change pas le lendemain du concert (elle ne dépend que de ce
 * que Pupitre publie, jamais de la date du jour), et reste juste avant comme après.
 * « Malmö SymfoniOrkester, conducted by Pierre Bleuse, at Malmö Live Konserthus, Malmö (Sweden), 15 October 2026. … »
 */
function fiche_concert_description(array $ev, array $reps, string $langue, string $artiste): string
{
    $fr = ($langue === 'fr');
    $ensemble = fiche_brut(site_choisir($ev['ensemble'] ?? '', $langue));
    $qui = $ensemble !== '' ? $ensemble : fiche_brut(site_choisir($ev['titre'] ?? '', $langue));
    $quand = site_plage($reps[0]['date'], end($reps)['date'], $langue);
    $villes = fiche_villes($reps, $langue);
    $tournee = (($ev['type'] ?? '') === 'tournee' || count($villes) > 1);
    $ou = $tournee ? fiche_liste($villes, $langue) : fiche_lieu($reps[0], $langue);
    $phrases = [$qui . ($fr ? ' sous la direction de ' : ', conducted by ') . $artiste . ($ou !== '' ? ', ' . ($fr ? '' : ($tournee ? 'in ' : 'at ')) . $ou : '') . ', ' . $quand . '.'];
    $compositeurs = [];
    foreach ($ev['programme'] ?? [] as $p) {
        $c = fiche_brut(site_choisir($p['compositeur'] ?? '', $langue));
        if ($c !== '' && !in_array($c, $compositeurs, true)) $compositeurs[] = $c;
    }
    if ($compositeurs) $phrases[] = ($fr ? 'Au programme : ' : 'Programme: ') . fiche_liste(array_slice($compositeurs, 0, 5), $langue) . '.';
    $avec = array_values(array_filter(array_map(fn($a) => fiche_brut((string) ($a['nom'] ?? '')), $ev['avec'] ?? []), 'strlen'));
    if ($avec) $phrases[] = ($fr ? 'Avec ' : 'With ') . fiche_liste(array_slice($avec, 0, 3), $langue) . '.';
    return fiche_phrases($phrases, 200);
}

function fiche_concert_page(string $modele, array $ev, array $articles, array $ctx): string
{
    [$langues, $defaut, $base, $artiste] = [$ctx['langues'], $ctx['defaut'], $ctx['base'], $ctx['artiste']];
    $reps = fiche_dates($ev);
    $chemin = fiche_fichier('concert', (string) $ev['id']);
    $ligne = 'concerts.html#c-' . rawurlencode((string) $ev['id']);
    $titres = $descriptions = [];
    $blocs = [];
    foreach ($langues as $l) {
        $titres[$l] = fiche_concert_titre($ev, $reps, $l, $artiste);
        $descriptions[$l] = fiche_concert_description($ev, $reps, $l, $artiste);
        $genre = fiche_lib('fiche.' . (in_array($ev['type'] ?? '', ['opera', 'tournee'], true) ? $ev['type'] : 'concert'), $l);
        $s = fiche_fil([[fiche_lib('fiche.accueil', $l), './'], [fiche_lib('nav.agenda', $l) ?: 'Concerts', $ligne], [site_choisir($ev['titre'] ?? '', $l)]], $l);
        $s .= '          <header class="section__tete"><p class="fiche-page__genre">' . site_html($genre) . '</p>'
            . '<h1 class="section__titre">' . site_html(site_choisir($ev['titre'] ?? '', $l)) . '</h1></header>' . "\n";
        $s .= '          <dl>';
        $s .= "\n" . '            <dt>' . site_html(fiche_lib(count($reps) > 1 ? 'fiche.dates' : 'fiche.date', $l)) . '</dt><dd><ul class="fiche-page__dates">';
        $plusieurs_lieux = count(array_unique(array_map(fn($r) => fiche_lieu($r, $l), $reps))) > 1;
        foreach ($reps as $r) {
            $s .= '<li><time datetime="' . fiche_e($r['date'] . (!empty($r['heure']) ? 'T' . $r['heure'] : '')) . '">' . site_html(site_plage($r['date'], $r['date'], $l)) . '</time>'
                . (!empty($r['heure']) ? ', ' . fiche_e((string) $r['heure']) : '')
                . ($plusieurs_lieux ? ' · ' . site_html(fiche_lieu($r, $l)) : '')
                . (!empty($r['lien']) && $r['lien'] !== ($ev['lien'] ?? '') ? ' · ' . site_lien((string) $r['lien'], site_html(fiche_lib('agenda.billetterie', $l)), 'lien') : '')
                . '</li>';
        }
        $s .= '</ul></dd>';
        if (!$plusieurs_lieux && fiche_lieu($reps[0], $l) !== '') $s .= "\n" . '            <dt>' . site_html(fiche_lib('fiche.lieu', $l)) . '</dt><dd>' . site_html(fiche_lieu($reps[0], $l)) . '</dd>';
        $ensemble = site_choisir($ev['ensemble'] ?? '', $l);
        if ($ensemble !== '') $s .= "\n" . '            <dt>' . site_html(fiche_lib('concerts.orchestre', $l)) . '</dt><dd>' . site_html($ensemble) . '</dd>';
        $s .= "\n" . '            <dt>' . site_html(fiche_lib('fiche.direction', $l)) . '</dt><dd>' . site_html($artiste) . '</dd>';
        if (!empty($ev['avec'])) {
            $avec = array_map(fn($a) => site_html((string) ($a['nom'] ?? '')) . (site_choisir($a['role'] ?? '', $l) !== '' ? ', ' . site_html(site_choisir($a['role'], $l)) : ''), $ev['avec']);
            $s .= "\n" . '            <dt>' . site_html(fiche_lib('agenda.avec', $l)) . '</dt><dd>' . implode('<br>', $avec) . '</dd>';
        }
        $s .= "\n" . '          </dl>';
        if (!empty($ev['programme'])) {
            $s .= "\n" . '          <h2>' . site_html(fiche_lib('agenda.programme', $l)) . '</h2>' . "\n" . '          <ul class="fiche-page__programme">';
            foreach ($ev['programme'] as $p) {
                $c = site_choisir($p['compositeur'] ?? '', $l);
                $o = site_choisir($p['oeuvre'] ?? '', $l);
                $m = site_choisir($p['mention'] ?? '', $l);
                $s .= '<li>' . implode(', ', array_filter([site_html($c), site_html($o)], 'strlen')) . ($m !== '' ? ' (' . site_html($m) . ')' : '') . '</li>';
            }
            $s .= '</ul>';
        }
        $texte = site_choisir($ev['description'] ?? '', $l);
        if (trim($texte) !== '') $s .= "\n" . '          <h2>' . site_html(fiche_lib('concerts.description', $l)) . '</h2>' . "\n" . '          ' . fiche_paragraphes($texte);
        $mentions = site_choisir($ev['mentions'] ?? '', $l);
        if (trim($mentions) !== '') $s .= "\n" . '          ' . fiche_paragraphes($mentions, 'fiche-page__mentions');
        if (!empty($ev['lien'])) {
            $s .= "\n" . '          <p class="fiche-page__lien">' . site_lien((string) $ev['lien'], site_html(fiche_lib(($ev['lienNature'] ?? '') === 'billetterie' ? 'agenda.billetterie' : 'agenda.organisateur', $l)), 'lien') . '</p>';
        }
        $critiques = fiche_critiques($articles, 'concerts.presse', $l);
        if ($critiques !== '') $s .= "\n" . $critiques;
        $blocs[] = fiche_bloc($l, $defaut, $s);
    }

    // les données structurées : un MusicEvent par représentation, les critiques, le fil d'Ariane
    $url = $base . $chemin;
    $interpretes = [fiche_artiste_ld($artiste, $base)];
    $ens = fiche_brut(site_choisir($ev['ensemble'] ?? '', 'en'));
    if ($ens !== '') $interpretes[] = ['@type' => 'MusicGroup', 'name' => $ens];
    foreach ($ev['avec'] ?? [] as $a) {
        if ((string) ($a['nom'] ?? '') !== '') $interpretes[] = ['@type' => 'Person', 'name' => fiche_brut((string) $a['nom'])] + (site_choisir($a['role'] ?? '', 'en') !== '' ? ['description' => fiche_brut(site_choisir($a['role'], 'en'))] : []);
    }
    $oeuvres = [];
    foreach ($ev['programme'] ?? [] as $p) {
        $o = fiche_brut(site_choisir($p['oeuvre'] ?? '', 'en'));
        $c = fiche_brut(site_choisir($p['compositeur'] ?? '', 'en'));
        if ($o === '' && $c === '') continue;
        $oeuvres[] = ['@type' => 'MusicComposition', 'name' => $o !== '' ? $o : $c] + ($c !== '' ? ['composer' => ['@type' => 'Person', 'name' => $c]] : []);
    }
    $critiques_ld = fiche_critiques_ld($articles);
    $graphe = [];
    foreach ($reps as $r) {
        $lieu = ['@type' => 'Place', 'name' => fiche_brut(site_choisir($r['salle'] ?? '', 'en')) ?: fiche_brut(site_choisir($r['ville'] ?? '', 'en'))];
        $adresse = array_filter(['@type' => 'PostalAddress', 'addressLocality' => fiche_brut(site_choisir($r['ville'] ?? '', 'en')), 'addressCountry' => fiche_brut(site_choisir($r['pays'] ?? '', 'en'))]);
        if (count($adresse) > 1) $lieu['address'] = $adresse;
        $e = [
            '@type' => 'MusicEvent',
            'name' => fiche_brut(site_choisir($ev['titre'] ?? '', 'en')),
            'startDate' => $r['date'] . (!empty($r['heure']) ? 'T' . $r['heure'] : ''),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location' => $lieu,
            'performer' => $interpretes,
            'url' => $url,
            'description' => $descriptions['en'] ?? reset($descriptions),
        ];
        if ($ctx['image'] !== '') $e['image'] = $ctx['image'];
        if ($oeuvres) $e['workPerformed'] = $oeuvres;
        $billet = (string) (($r['lien'] ?? '') ?: ($ev['lien'] ?? ''));
        if ($billet !== '' && preg_match('#^https?://#i', $billet)) $e['offers'] = ['@type' => 'Offer', 'url' => $billet];
        if ($critiques_ld) $e['review'] = $critiques_ld;
        $graphe[] = $e;
    }
    $graphe[] = fiche_fil_ld([[fiche_lib('fiche.accueil', 'en'), $base], [fiche_lib('nav.agenda', 'en') ?: 'Concerts', $base . 'concerts.html'], [site_choisir($ev['titre'] ?? '', 'en')]]);
    $jsonld = ['@context' => 'https://schema.org', '@graph' => $graphe];
    $principal = fiche_principal(implode("\n        ", $blocs), './#agenda', $defaut);
    return fiche_gabarit($modele, ['titres' => $titres, 'descriptions' => $descriptions, 'canonique' => $url, 'og_type' => 'website', 'image' => '', 'jsonld' => $jsonld], $principal, $ctx);
}

function fiche_album_page(string $modele, array $disque, array $articles, array $ctx): string
{
    [$langues, $defaut, $base, $artiste] = [$ctx['langues'], $ctx['defaut'], $ctx['base'], $ctx['artiste']];
    $chemin = fiche_fichier('album', (string) $disque['id']);
    $visuel = '';
    foreach ($disque['visuels'] ?? [] as $v) {
        $src = is_array($v) ? (string) ($v['src'] ?? '') : (string) $v;
        if ($src !== '') { $visuel = $src; break; }
    }
    $titres = $descriptions = [];
    $blocs = [];
    foreach ($langues as $l) {
        $fr = ($l === 'fr');
        $titre = site_choisir($disque['titre'] ?? '', $l);
        $maison = site_choisir($disque['maison'] ?? '', $l);
        $annee = (string) ($disque['annee'] ?? '');
        $descriptif = $disque['descriptif'] ?? '';
        $lignes = array_values(array_filter(array_map(fn($x) => site_choisir($x, $l), (is_array($descriptif) && array_is_list($descriptif)) ? $descriptif : [$descriptif]), 'strlen'));
        $titres[$l] = implode(' · ', array_filter([fiche_brut($titre) . ($maison !== '' || $annee !== '' ? ' (' . implode(', ', array_filter([$maison, $annee], 'strlen')) . ')' : ''), $artiste], 'strlen'));
        $quoi = [];
        foreach ($disque['oeuvres'] ?? [] as $o) $quoi[] = fiche_brut(site_choisir($o, $l));
        $phrases = [($fr ? 'L\'album ' : 'The album ') . fiche_brut($titre) . ($fr ? ' de ' : ' by ') . $artiste
            . ($lignes ? ', ' . fiche_brut($lignes[0]) : '') . ($maison !== '' ? ' (' . $maison . ($annee !== '' ? ', ' . $annee : '') . ')' : '') . '.'];
        $prix = array_values(array_filter(array_map(fn($x) => fiche_brut(site_choisir($x['intitule'] ?? '', $l)), $disque['distinctions'] ?? []), 'strlen'));
        if ($prix) $phrases[] = fiche_liste($prix, $l) . '.';
        if ($quoi) $phrases[] = fiche_liste(array_slice($quoi, 0, 4), $l) . '.';
        $descriptions[$l] = fiche_phrases($phrases, 200);

        $s = fiche_fil([[fiche_lib('fiche.accueil', $l), './'], [fiche_lib('nav.disques', $l) ?: 'Discography', './#disques'], [$titre]], $l);
        $s .= '          <header class="section__tete"><p class="fiche-page__genre">' . site_html(implode(' · ', array_filter([fiche_lib('fiche.album', $l), $annee, $maison], 'strlen'))) . '</p>'
            . '<h1 class="section__titre">' . site_html($titre) . '</h1></header>' . "\n";
        $sous = site_choisir($disque['sousTitre'] ?? '', $l);
        if ($sous !== '') $s .= '          <p class="fiche-page__sous-titre">' . site_html($sous) . '</p>' . "\n";
        if ($visuel !== '') $s .= '          <p class="fiche-page__pochette"><img src="' . fiche_e($visuel) . '" alt="' . fiche_e(fiche_brut($titre)) . '" loading="lazy" decoding="async"></p>' . "\n";
        foreach ($lignes as $x) $s .= '          <p>' . site_html($x) . '</p>' . "\n";
        $s .= '          <dl>';
        if ($maison !== '') $s .= "\n" . '            <dt>' . site_html(fiche_lib('fiche.label', $l)) . '</dt><dd>' . (!empty($disque['lien']) ? site_lien((string) $disque['lien'], site_html($maison), 'lien') : site_html($maison)) . '</dd>';
        if (!empty($disque['sortie'])) $s .= "\n" . '            <dt>' . site_html(fiche_lib('disques.sortie', $l)) . '</dt><dd>' . site_html(site_date_article((string) $disque['sortie'], $l)) . '</dd>';
        if (!empty($disque['interpretes'])) $s .= "\n" . '            <dt>' . site_html(fiche_lib('disques.interpretes', $l)) . '</dt><dd>' . implode('<br>', array_map(fn($x) => site_html(site_choisir($x, $l)), $disque['interpretes'])) . '</dd>';
        if (!empty($disque['compositeurs'])) $s .= "\n" . '            <dt>' . site_html(fiche_lib('disques.compositeurs', $l)) . '</dt><dd>' . site_html(implode(', ', array_map(fn($x) => site_choisir($x, $l), $disque['compositeurs']))) . '</dd>';
        $s .= "\n" . '          </dl>';
        if (!empty($disque['oeuvres'])) {
            $s .= "\n" . '          <h2>' . site_html(fiche_lib('disques.oeuvres', $l)) . '</h2>' . "\n" . '          <ul class="fiche-page__programme">'
                . implode('', array_map(fn($x) => '<li>' . site_html(site_choisir($x, $l)) . '</li>', $disque['oeuvres'])) . '</ul>';
        }
        foreach (['presentation' => 'disques.presentation', 'mot' => 'disques.mot'] as $k => $cle) {
            $t = site_choisir($disque[$k] ?? '', $l);
            if (trim($t) !== '') $s .= "\n" . '          <h2>' . site_html(fiche_lib($cle, $l)) . '</h2>' . "\n" . '          ' . fiche_paragraphes($t);
        }
        if (!empty($disque['distinctions'])) {
            $s .= "\n" . '          <h2>' . site_html(fiche_lib('disques.distinctions', $l)) . '</h2>' . "\n" . '          <ul>';
            foreach ($disque['distinctions'] as $x) {
                $s .= '<li>' . site_html(implode(', ', array_filter([site_choisir($x['intitule'] ?? '', $l), (string) ($x['organisme'] ?? ''), (string) ($x['annee'] ?? '')], 'strlen'))) . '</li>';
            }
            $s .= '</ul>';
        }
        $critiques = fiche_critiques($articles, 'disques.critiques', $l);
        if ($critiques !== '') $s .= "\n" . $critiques;
        foreach (['ecouter' => 'disques.streaming', 'commander' => 'disques.commander'] as $k => $cle) {
            if (empty($disque[$k])) continue;
            $s .= "\n" . '          <h2>' . site_html(fiche_lib($cle, $l)) . '</h2>' . "\n" . '          <p class="fiche-page__plateformes">'
                . implode(' · ', array_map(fn($x) => site_lien((string) $x['url'], site_html((string) ($x['nom'] ?? $x['plateforme'] ?? '')), 'lien'), $disque[$k])) . '</p>';
        }
        $blocs[] = fiche_bloc($l, $defaut, $s);
    }

    $url = $base . $chemin;
    $album = [
        '@type' => 'MusicAlbum',
        'name' => fiche_brut(site_choisir($disque['titre'] ?? '', 'en')),
        'url' => $url,
        'byArtist' => fiche_artiste_ld($artiste, $base),
        'description' => $descriptions['en'] ?? reset($descriptions),
    ];
    if ((string) ($disque['maison'] ?? '') !== '') $album['recordLabel'] = ['@type' => 'Organization', 'name' => fiche_brut(site_choisir($disque['maison'], 'en'))];
    if (!empty($disque['sortie'])) $album['datePublished'] = (string) $disque['sortie'];
    elseif (!empty($disque['annee'])) $album['datePublished'] = (string) $disque['annee'];
    if ($visuel !== '') $album['image'] = fiche_adresse_image($visuel, $base);
    $memes = array_values(array_filter(array_map(fn($x) => (string) ($x['url'] ?? ''), $disque['ecouter'] ?? []), fn($u) => preg_match('#^https?://#i', $u)));
    if ($memes) $album['sameAs'] = $memes;
    $prix = array_values(array_filter(array_map(fn($x) => fiche_brut(site_choisir($x['intitule'] ?? '', 'en')), $disque['distinctions'] ?? []), 'strlen'));
    if ($prix) $album['award'] = $prix;
    $critiques_ld = fiche_critiques_ld($articles);
    if ($critiques_ld) $album['review'] = $critiques_ld;
    $fil = fiche_fil_ld([[fiche_lib('fiche.accueil', 'en'), $base], [fiche_lib('nav.disques', 'en') ?: 'Discography', $base . '#disques'], [site_choisir($disque['titre'] ?? '', 'en')]]);
    $jsonld = ['@context' => 'https://schema.org', '@graph' => [$album, $fil]];
    $principal = fiche_principal(implode("\n        ", $blocs), './#disques', $defaut);
    return fiche_gabarit($modele, ['titres' => $titres, 'descriptions' => $descriptions, 'canonique' => $url, 'og_type' => 'music.album', 'image' => $album['image'] ?? '', 'jsonld' => $jsonld], $principal, $ctx);
}

/** Une page qui n'a plus de concert ni de disque : elle reste, hors des moteurs, et renvoie à la section de l'accueil. */
function fiche_retiree_page(string $modele, array $ctx, bool $album = false): string
{
    $titres = $blocs = [];
    foreach ($ctx['langues'] as $l) {
        $titres[$l] = fiche_lib('fiche.retiree', $l);
        $blocs[] = fiche_bloc($l, $ctx['defaut'], fiche_fil([[fiche_lib('fiche.accueil', $l), './'], [$album ? (fiche_lib('nav.disques', $l) ?: 'Discography') : (fiche_lib('nav.agenda', $l) ?: 'Concerts'), $album ? './#disques' : 'concerts.html'], [fiche_lib('fiche.retiree', $l)]], $l)
            . '          <header class="section__tete"><h1 class="section__titre">' . site_html(fiche_lib('fiche.retiree', $l)) . '</h1></header>' . "\n"
            . '          <p>' . site_html(fiche_lib('fiche.retiree.texte', $l)) . '</p>');
    }
    return fiche_gabarit($modele, ['titres' => $titres, 'noindex' => true], fiche_principal(implode("\n        ", $blocs), $album ? './#disques' : './#agenda', $ctx['defaut']), $ctx);
}

// ---------- Le plan du site ----------

/** Les dates d'un plan : adresse => AAAA-MM-JJ (les <url> d'une partie, ou de l'ancien plan d'un seul tenant). */
function sitemap_dates(?string $plan): array
{
    $dates = [];
    if ($plan && preg_match_all('#<url>\s*<loc>([^<]+)</loc>\s*<lastmod>(\d{4}-\d{2}-\d{2})#', $plan, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) $dates[html_entity_decode($x[1], ENT_QUOTES | ENT_XML1, 'UTF-8')] = $x[2];
    }
    return $dates;
}

/** Les dates lues dans les plans en place (sitemap.xml et ses parties, tels qu'ils sont avant la publication). */
function sitemap_dates_en_place(array $etat, string $racine): array
{
    $dates = [];
    foreach (array_merge(['sitemap.xml'], array_keys(SITEMAP_PARTIES)) as $f) {
        $plan = array_key_exists($f, $etat) ? ($etat[$f]['avant'] ?? null) : (is_file($racine . '/' . $f) ? (string) file_get_contents($racine . '/' . $f) : null);
        $dates += sitemap_dates($plan);
    }
    return $dates;
}

/** Le titre d'une page, pour le commentaire du plan : sans « -- » (interdit dans un commentaire XML). */
function sitemap_titre(string $html): string
{
    if (!preg_match('#<title>(.*?)</title>#s', $html, $m)) return '';
    return str_replace('--', '—', fiche_brut(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/**
 * Le plan du site en parties : ['sitemap.xml' => l'index, 'sitemap-pages.xml' => …, 'sitemap-concerts.xml' => …,
 * 'sitemap-albums.xml' => …]. Une partie vide n'est pas listée dans l'index ; elle n'est écrite (vide) que si elle existait.
 * $etat : l'état de la publication (inclus/publication.php), fichier par fichier ; $indexables : les pages détaillées.
 */
function sitemaps_fichiers(array $etat, string $racine, string $base, array $indexables, string $jour): array
{
    $dates = sitemap_dates_en_place($etat, $racine);
    $groupes = ['pages' => [], 'concerts' => [], 'albums' => []];
    foreach (site_pages($racine) as $p) {
        $html = (string) ($etat[$p]['apres'] ?? '');
        if ($html === '' || preg_match('/<meta name="robots" content="[^"]*noindex/i', $html)) continue;
        $groupes['pages'][] = $p;
    }
    // l'accueil, les concerts, la presse, puis les autres pages
    $rang = fn($p) => [array_search($p, ['index.html', 'concerts.html', 'presse.html'], true) === false ? 9 : array_search($p, ['index.html', 'concerts.html', 'presse.html'], true), $p];
    usort($groupes['pages'], fn($a, $b) => $rang($a) <=> $rang($b));
    foreach ($indexables as $p) $groupes[str_starts_with($p, 'albums/') ? 'albums' : 'concerts'][] = $p;

    $entete = ['<?xml version="1.0" encoding="UTF-8"?>', '<!-- Plan du site, écrit par Pupitre à chaque publication (inclus/site/referencement.php) : ne pas modifier à la main. -->'];
    $parties = [];
    $index = [];
    foreach (SITEMAP_PARTIES as $fichier => $groupe) {
        if (!$groupes[$groupe] && !is_file($racine . '/' . $fichier) && !array_key_exists($fichier, $etat)) continue;
        $lignes = array_merge($entete, ['<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">']);
        $max = '';
        foreach ($groupes[$groupe] as $p) {
            $loc = $base . ($p === 'index.html' ? '' : $p);
            $e = $etat[$p]['etat'] ?? 'identique';
            if (in_array($e, ['modifie', 'nouveau'], true) || !isset($dates[$loc])) {
                $date = in_array($e, ['modifie', 'nouveau'], true) || !is_file($racine . '/' . $p) ? $jour : date('Y-m-d', (int) filemtime($racine . '/' . $p));
            } else {
                $date = $dates[$loc];
            }
            $titre = sitemap_titre((string) ($etat[$p]['apres'] ?? ''));
            $lignes[] = '  <url><loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc><lastmod>' . $date . '</lastmod></url>' . ($titre !== '' ? ' <!-- ' . $titre . ' -->' : '');
            $max = max($max, $date);
        }
        $lignes[] = '</urlset>';
        $parties[$fichier] = implode("\n", $lignes) . "\n";
        if ($groupes[$groupe]) $index[] = [$fichier, $max];
    }
    $lignes = array_merge($entete, ['<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">']);
    foreach ($index as [$f, $date]) {
        $lignes[] = '  <sitemap><loc>' . htmlspecialchars($base . $f, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc><lastmod>' . $date . '</lastmod></sitemap>';
    }
    $lignes[] = '</sitemapindex>';
    return ['sitemap.xml' => implode("\n", $lignes) . "\n"] + $parties;
}

// ---------- IndexNow ----------

/** IndexNow est-il ouvert (réglage « indexnow ») ? */
function indexnow_actif(): bool
{
    return reglage('indexnow') === '1';
}

/** La clé IndexNow (réglage indexnow_cle) : 32 caractères hexadécimaux, tirés à la première demande. */
function indexnow_cle(): string
{
    $cle = reglage('indexnow_cle');
    if (!preg_match('/^[0-9a-f]{32}$/', $cle)) {
        $cle = bin2hex(random_bytes(16));
        reglage_ecrire('indexnow_cle', $cle);
    }
    return $cle;
}

/** Le fichier de la clé, à la racine du site : <clé>.txt, qui contient la clé. */
function indexnow_fichier(): string
{
    return indexnow_cle() . '.txt';
}

/**
 * Prévient IndexNow (api.indexnow.org) des adresses dont le contenu a changé. Rien ne part depuis un poste de
 * développement (APP_ENV=dev), ni vers une adresse qui n'est pas publique en https. Ne lève jamais d'exception : l'issue
 * est notée dans stockage/journaux/indexnow.log et rendue : ['envoye' => bool, 'adresses' => n, 'detail' => texte].
 */
function indexnow_signaler(array $adresses, string $base): array
{
    $adresses = array_values(array_unique(array_filter(array_map('strval', $adresses), 'strlen')));
    $hote = (string) parse_url($base, PHP_URL_HOST);
    if (!indexnow_actif()) return ['envoye' => false, 'adresses' => count($adresses), 'detail' => 'IndexNow arrêté'];
    if (!$adresses) return ['envoye' => false, 'adresses' => 0, 'detail' => 'aucune adresse à signaler'];
    if (en_dev() || !str_starts_with($base, 'https://') || $hote === '' || preg_match('/^(localhost|127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $hote) || str_ends_with($hote, '.test') || str_ends_with($hote, '.local')) {
        journal_fichier('indexnow', 'rien envoyé (poste de développement ou adresse non publique) : ' . count($adresses) . ' adresse(s)');
        return ['envoye' => false, 'adresses' => count($adresses), 'detail' => 'rien n\'est envoyé depuis un poste de développement'];
    }
    $corps = json_encode(['host' => $hote, 'key' => indexnow_cle(), 'keyLocation' => $base . indexnow_fichier(), 'urlList' => array_slice($adresses, 0, 10000)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $ch = curl_init('https://api.indexnow.org/indexnow');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5]);
    $reponse = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $erreur = curl_error($ch);
    curl_close($ch);
    $ok = in_array($code, [200, 202], true);
    journal_fichier('indexnow', ($ok ? 'OK' : 'ÉCHEC') . ' ' . $code . ($erreur !== '' ? ' ' . $erreur : '') . ' · ' . count($adresses) . ' adresse(s) : ' . implode(' ', array_slice($adresses, 0, 20)) . (count($adresses) > 20 ? ' …' : '') . ($ok || $reponse === false ? '' : ' · ' . mb_substr(trim((string) $reponse), 0, 200)));
    return ['envoye' => $ok, 'adresses' => count($adresses), 'detail' => $ok ? 'IndexNow prévenu (' . $code . ')' : 'IndexNow a répondu ' . ($code ?: 'rien') . ($erreur !== '' ? ' (' . $erreur . ')' : '')];
}
