<?php
/**
 * Contrôle, sans base ni réseau : ce que Pupitre écrit pour les moteurs de recherche (inclus/site/referencement.php).
 *
 *     php pupitre/tests/referencement.php
 *
 * 1. L'en-tête d'une page (zone DESCRIPTION) : description propre à la page, adresse canonique, balises de partage,
 *    données structurées sur l'accueil seulement ; sans adresse publique, la description seule.
 * 2. Les chemins d'une page rangée un dossier sous la racine (concerts/….html) : ce qui remonte d'un cran, ce qui ne bouge pas.
 * 3. Le plan du site en parties : l'index ne liste que les parties garnies, une page inchangée garde sa date, une page
 *    modifiée prend celle du jour, le titre en commentaire sans « -- », les pages « noindex » hors du plan.
 * 4. IndexNow : rien ne part quand il est arrêté (le réglage par défaut).
 * 5. La mesure d'audience Google (zone MESURE) : rien sans réglage, chargée seulement après accord du visiteur.
 * 6. Le compteur Metricool (1.12) : le hash tiré du code de suivi collé, le traceur chargé sans attendre (sans cookie), seul ou
 *    avec la balise Google, dont la sortie reste celle de la 1.11 au caractère près.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/../inclus/config.php';
require RACINE . '/inclus/fonctions.php';
require RACINE . '/inclus/reglages.php';        // sans base : les valeurs par défaut (IndexNow arrêté, pages détaillées arrêtées)
require RACINE . '/inclus/site/export.php';
require RACINE . '/inclus/site/repli.php';
require RACINE . '/inclus/site/referencement.php';
require RACINE . '/inclus/site/mesure.php';          // la mesure d'audience (zone MESURE) : balise Google du réglage, ou rien
require RACINE . '/inclus/pages_site.php';

$ok = $ko = 0;
$verifier = function (bool $cond, string $titre, $detail = '') use (&$ok, &$ko) {
    if ($cond) { $ok++; echo "  ok    $titre\n"; }
    else { $ko++; echo "  ÉCHEC $titre", $detail !== '' ? ' — ' . mb_substr(is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 600) : '', "\n"; }
};

// un site minimal, dans un dossier de travail
$racine = sys_get_temp_dir() . '/pupitre-test-referencement-' . getmypid();
mkdir($racine);
register_shutdown_function(function () use ($racine) {
    $effacer = function (string $d) use (&$effacer): void {
        foreach (glob($d . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
            if (in_array(basename($f), ['.', '..'], true)) continue;
            is_dir($f) ? $effacer($f) : unlink($f);
        }
        rmdir($d);
    };
    $effacer($racine);
});
$page = fn(string $titre, string $corps = '', bool $noindex = false) => "<!doctype html>\n<html lang=\"en\">\n<head>\n<title>$titre</title>\n" . ($noindex ? "<meta name=\"robots\" content=\"noindex\">\n" : '') . "</head>\n<body>$corps</body>\n</html>\n";
file_put_contents($racine . '/index.html', $page('Pierre Bleuse, conductor'));
file_put_contents($racine . '/concerts.html', $page('All concerts -- Pierre Bleuse'));
file_put_contents($racine . '/presse.html', $page('All articles'));
file_put_contents($racine . '/diagnostic.html', $page('Diagnostic'));
file_put_contents($racine . '/brouillon.html', $page('Brouillon', '', true));
file_put_contents($racine . '/robots.txt', "User-agent: *\nAllow: /\nSitemap: https://exemple.test/sitemap.xml\n");

$exports = [
    'SITE' => ['langues' => ['liste' => [['code' => 'en', 'locale' => 'en-GB'], ['code' => 'fr', 'locale' => 'fr-FR']], 'defaut' => 'en', 'reference' => 'fr'], 'identite' => ['nom' => 'Artiste Test', 'wikidata' => 'Q1', 'liens' => ['https://fr.wikipedia.org/wiki/Test']]],
    'TEXTES' => ['description' => ['en' => 'Official website of <b>Artiste Test</b>.', 'fr' => 'Site officiel.']],
    'LIBELLES' => ['meta.description.concerts' => ['en' => 'All the concerts of Artiste Test.', 'fr' => 'Tous les concerts.']],
    'RESEAUX' => [['url' => 'https://www.instagram.com/test/'], ['url' => 'pas une adresse']],
];
repli_contexte($exports + ['@langue' => 'en']);

echo "1. L'en-tête des pages\n";
$base = referencement_base($racine);
$verifier($base === 'https://exemple.test/', 'l\'adresse publique est celle que robots.txt donne au plan du site', $base);
$tete = implode("\n", referencement_tete('index.html', file_get_contents($racine . '/index.html'), $exports, $base, $racine));
$verifier(str_contains($tete, '<meta name="description" content="Official website of Artiste Test.">'), 'accueil : la description générale, sans balises', $tete);
$verifier(str_contains($tete, '<link rel="canonical" href="https://exemple.test/">'), 'accueil : l\'adresse canonique est la racine', $tete);
$verifier(str_contains($tete, '<meta property="og:title" content="Pierre Bleuse, conductor">') && str_contains($tete, '<meta property="og:locale" content="en_GB">') && str_contains($tete, '<meta property="og:site_name" content="Artiste Test">'), 'accueil : le partage reprend le titre, la locale et le nom de l\'artiste', $tete);
$verifier(!str_contains($tete, 'og:image') && str_contains($tete, '<meta name="twitter:card" content="summary">'), 'sans image de partage déposée : pas d\'og:image, carte « summary »', $tete);
preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $tete, $m);
$ld = json_decode($m[1] ?? '', true);
$types = array_map(fn($x) => $x['@type'], $ld['@graph'] ?? []);
$verifier($ld && $types[0] === 'WebSite' && $types[1] === 'Person' && $types[2] === ['WebPage', 'ProfilePage'], 'accueil : données structurées WebSite + Person + ProfilePage', $types);
$personne = $ld['@graph'][1] ?? [];
$verifier(($personne['sameAs'] ?? []) === ['https://www.instagram.com/test/', 'https://www.wikidata.org/wiki/Q1', 'https://fr.wikipedia.org/wiki/Test'], 'accueil : sameAs = comptes valides + Wikidata + pages de référence', $personne['sameAs'] ?? null);
$verifier(($personne['jobTitle'] ?? '') === 'Conductor' && ($personne['name'] ?? '') === 'Artiste Test', 'accueil : l\'artiste est nommé d\'après les données exportées, chef d\'orchestre', $personne);
mkdir(dirname($racine . '/' . PARTAGE_IMAGE), 0777, true);           // l'image de partage, déposée pour la suite
file_put_contents($racine . '/' . PARTAGE_IMAGE, 'jpg');
$tete = implode("\n", referencement_tete('concerts.html', file_get_contents($racine . '/concerts.html'), $exports, $base, $racine));
$verifier(str_contains($tete, '<meta name="description" content="All the concerts of Artiste Test.">'), 'concerts.html : la description propre à la page (libellé meta.description.concerts)', $tete);
$verifier(str_contains($tete, '<link rel="canonical" href="https://exemple.test/concerts.html">') && str_contains($tete, '<meta property="og:url" content="https://exemple.test/concerts.html">'), 'concerts.html : canonique et og:url sur la page', $tete);
$verifier(str_contains($tete, '<meta property="og:image" content="https://exemple.test/' . PARTAGE_IMAGE . '">') && str_contains($tete, 'summary_large_image'), 'avec l\'image déposée : og:image en adresse complète, grande carte', $tete);
$verifier(!str_contains($tete, 'ld+json'), 'concerts.html : pas de données structurées d\'identité (accueil seulement)');
$tete = implode("\n", referencement_tete('presse.html', file_get_contents($racine . '/presse.html'), $exports, $base, $racine));
$verifier(str_contains($tete, '<meta name="description" content="Press reviews of conductor Artiste Test:'), 'presse.html sans libellé saisi : la description de départ, avec le nom de l\'artiste', $tete);
$seule = referencement_tete('presse.html', file_get_contents($racine . '/presse.html'), $exports, '', $racine);
$verifier(count($seule) === 1 && str_starts_with($seule[0], '<meta name="description"'), 'sans adresse publique : la description seule', $seule);
$verifier(referencement_description('index.html', ['TEXTES' => ['description' => ['fr' => 'Vive & <i>Paris</i>']]], 'fr', 'X') === 'Vive & Paris', 'la description est débarrassée de ses balises, les entités rendues lisibles');

echo "2. Les chemins d'une page en dossier\n";
$html = '<link href="css/site.css?v=1"><script src="./js/a.js"></script><a href="./#agenda">x</a><a href="concerts.html#c-1">y</a><img src="assets/i.jpg"><video poster="assets/p.jpg"></video>'
    . '<a href="https://x.test/">a</a><a href="//cdn.test/x">b</a><a href="#haut">c</a><a href="?lang=fr">d</a><a href="/racine">e</a><a href="../deja">f</a><a href="mailto:a@b.c">g</a><img src="data:image/png;base64,AA==">';
$r = fiche_relatifs($html);
$verifier(str_contains($r, 'href="../css/site.css?v=1"') && str_contains($r, 'src="../js/a.js"') && str_contains($r, 'href="../#agenda"') && str_contains($r, 'href="../concerts.html#c-1"') && str_contains($r, 'src="../assets/i.jpg"') && str_contains($r, 'poster="../assets/p.jpg"'), 'les chemins relatifs (y compris ./) remontent d\'un cran', $r);
$verifier(str_contains($r, 'href="https://x.test/"') && str_contains($r, 'href="//cdn.test/x"') && str_contains($r, 'href="#haut"') && str_contains($r, 'href="?lang=fr"') && str_contains($r, 'href="/racine"') && str_contains($r, 'href="../deja"') && str_contains($r, 'href="mailto:a@b.c"') && str_contains($r, 'src="data:image/png;base64,AA=="'), 'adresses absolues, ancres, paramètres, racine, données : inchangés', $r);
$verifier(fiche_est_page('concerts/2027-01-13-eic-50.html') && fiche_est_page('albums/ravel-abroad.html') && !fiche_est_page('concert-x.html') && !fiche_est_page('concerts/../index.html') && !fiche_est_page('concerts/Majuscule.html'), 'une page détaillée se reconnaît à son dossier et à sa clé');
$verifier(fiche_fichier('concert', '2027-01-13-eic-50') === 'concerts/2027-01-13-eic-50.html' && fiche_fichier('album', 'ravel-abroad') === 'albums/ravel-abroad.html', 'le fichier d\'une fiche : <dossier>/<clé>.html');

echo "3. Le plan du site en parties\n";
// les pages d'essai sont datées d'avant le « jour » passé au plan : sinon le contrôle dépendrait du jour où il tourne
foreach (['index.html', 'concerts.html', 'presse.html', 'brouillon.html'] as $f) if (is_file($racine . '/' . $f)) touch($racine . '/' . $f, strtotime('2026-12-01 12:00'));
file_put_contents($racine . '/sitemap-pages.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n  <url><loc>https://exemple.test/concerts.html</loc><lastmod>2026-11-02</lastmod></url>\n  <url><loc>https://exemple.test/</loc><lastmod>2026-11-30</lastmod></url>\n</urlset>\n");
$etat = [
    'index.html' => ['etat' => 'modifie', 'apres' => file_get_contents($racine . '/index.html')],
    'concerts.html' => ['etat' => 'identique', 'apres' => file_get_contents($racine . '/concerts.html')],
    'presse.html' => ['etat' => 'identique', 'apres' => file_get_contents($racine . '/presse.html')],
    'brouillon.html' => ['etat' => 'identique', 'apres' => file_get_contents($racine . '/brouillon.html')],
    'concerts/2027-01-13-eic-50.html' => ['etat' => 'nouveau', 'apres' => $page('EIC 50 · Paris, 13 January 2027 · Artiste Test')],
];
$plans = sitemaps_fichiers($etat, $racine, $base, ['concerts/2027-01-13-eic-50.html'], '2026-12-15');
$verifier(array_keys($plans) === ['sitemap.xml', 'sitemap-pages.xml', 'sitemap-concerts.xml'], 'trois fichiers : l\'index, les pages, les concerts ; pas de partie « albums » (aucun album, fichier absent)', array_keys($plans));
$verifier(str_contains($plans['sitemap.xml'], '<sitemapindex') && substr_count($plans['sitemap.xml'], '<sitemap>') === 2 && str_contains($plans['sitemap.xml'], '<loc>https://exemple.test/sitemap-pages.xml</loc><lastmod>2026-12-15</lastmod>') && str_contains($plans['sitemap.xml'], 'sitemap-concerts.xml'), 'l\'index liste les deux parties garnies, datées de leur page la plus récente', $plans['sitemap.xml']);
$pages = $plans['sitemap-pages.xml'];
$verifier(str_contains($pages, '<url><loc>https://exemple.test/</loc><lastmod>2026-12-15</lastmod></url> <!-- Pierre Bleuse, conductor -->'), 'une page modifiée prend la date du jour ; le titre suit en commentaire', $pages);
$verifier(str_contains($pages, '<url><loc>https://exemple.test/concerts.html</loc><lastmod>2026-11-02</lastmod></url> <!-- All concerts — Pierre Bleuse -->'), 'une page inchangée garde la date du plan en place ; « -- » devient « — »', $pages);
$verifier(str_contains($pages, 'presse.html</loc><lastmod>' . date('Y-m-d', filemtime($racine . '/presse.html')) . '<'), 'une page inchangée absente du plan en place est datée de son fichier', $pages);
$verifier(!str_contains($pages, 'brouillon') && !str_contains($pages, 'diagnostic'), 'les pages « noindex » et les outils restent hors du plan', $pages);
$verifier(strpos($pages, 'exemple.test/</loc>') < strpos($pages, 'concerts.html') && strpos($pages, 'concerts.html') < strpos($pages, 'presse.html'), 'l\'accueil d\'abord, puis les concerts, la presse, le reste');
$verifier(str_contains($plans['sitemap-concerts.xml'], '<url><loc>https://exemple.test/concerts/2027-01-13-eic-50.html</loc><lastmod>2026-12-15</lastmod></url> <!-- EIC 50 · Paris, 13 January 2027 · Artiste Test -->'), 'la partie des concerts : la page détaillée, datée du jour, titrée', $plans['sitemap-concerts.xml']);
foreach ($plans as $f => $xml) {
    $dom = new DOMDocument();
    $verifier(@$dom->loadXML($xml) !== false, "$f est du XML bien formé");
}
$plans2 = sitemaps_fichiers(['index.html' => ['etat' => 'identique', 'apres' => file_get_contents($racine . '/index.html')]], $racine, $base, [], '2026-12-15');
$verifier(array_keys($plans2) === ['sitemap.xml', 'sitemap-pages.xml'] && substr_count($plans2['sitemap.xml'], '<sitemap>') === 1, 'sans page détaillée : l\'index ne liste que les pages', array_keys($plans2));
file_put_contents($racine . '/sitemap-albums.xml', "<urlset></urlset>\n");
$plans3 = sitemaps_fichiers([], $racine, $base, [], '2026-12-15');
$verifier(isset($plans3['sitemap-albums.xml']) && !str_contains($plans3['sitemap-albums.xml'], '<url>') && !str_contains($plans3['sitemap.xml'], 'sitemap-albums'), 'une partie devenue vide est réécrite vide (jamais laissée périmée) mais sort de l\'index', array_keys($plans3));

echo "4. IndexNow\n";
$verifier(!indexnow_actif(), 'IndexNow est arrêté par défaut');
$r = indexnow_signaler(['https://exemple.test/', 'https://exemple.test/concerts.html', 'https://exemple.test/'], $base);
$verifier($r['envoye'] === false && $r['adresses'] === 2 && $r['detail'] === 'IndexNow arrêté', 'arrêté : rien ne part, les adresses sont comptées sans doublon', $r);
$verifier(preg_match('/^[0-9a-f]{32}\.txt$/', 'abcdef0123456789abcdef0123456789.txt') === 1, 'le fichier de la clé a la forme attendue (<32 hexadécimaux>.txt)');

echo "5. La mesure d'audience (zone MESURE)\n";
$verifier(mesure_tete($base) === [], 'réglage vide (le défaut) : la zone ne reçoit rien, le site ne charge aucune balise');
$verifier(mesure_id('gtm-phk5czqv') === 'GTM-PHK5CZQV' && mesure_id(' G-AB12CD34EF ') === 'G-AB12CD34EF', 'l\'identifiant est admis en majuscules, blancs retirés (GTM-… ou G-…)');
foreach (['GTM-', 'UA-12345-1', 'G-ABC', 'AW-123456789', 'GTM-PHK5CZQV<script>', 'gtm.js?id=GTM-PHK5CZQV', 'GTM-PHK5 CZQV'] as $faux) {
    $verifier(mesure_id($faux) === '' && mesure_tete($base, $faux) === [], 'un identifiant irrecevable est ignoré : ' . $faux);
}
$verifier(mesure_hote('https://www.exemple.test/') === 'exemple.test' && mesure_hote('https://exemple.test/site/') === 'exemple.test' && mesure_hote('') === '', 'l\'hôte public, sans www');
$gtm = implode("\n", mesure_tete($base, 'GTM-PHK5CZQV'));
$verifier(str_contains($gtm, "s.src = 'https://www.googletagmanager.com/gtm.js?id=GTM-PHK5CZQV'") && str_contains($gtm, 's.async = true') && str_contains($gtm, "gtag('js', new Date())") && !str_contains($gtm, "gtag('config'"), 'un conteneur Tag Manager : gtm.js, dataLayer et gtag(\'js\') ; pas de « config » (les balises se règlent dans Tag Manager)', $gtm);
$verifier(str_contains($gtm, '/(^|\\.)exemple\\.test$/i.test(location.hostname)') && str_contains($gtm, 'return;'), 'la balise ne vaut que depuis l\'hôte du site public, avec ou sans www : ailleurs, rien', $gtm);
$verifier(str_starts_with($gtm, '<script>') && str_ends_with($gtm, '</script>') && !str_contains($gtm, 'src="https://www.googletagmanager.com'), 'le script est en ligne dans la page, la balise ajoutée par lui (aucun <script src> direct)', $gtm);
$verifier(str_contains($gtm, "window.pbMesure = { id: 'GTM-PHK5CZQV', charger: function () {") && str_contains($gtm, 'if (charge) return; charge = true;'), 'le script ne charge rien de lui-même : il pose window.pbMesure, dont charger() ne charge la balise qu\'une fois, à l\'appel de js/consentement.js (après accord du visiteur)', $gtm);
$verifier(strpos($gtm, 'charger: function') < strpos($gtm, "s.src = 'https://www.googletagmanager.com") && strpos($gtm, "gtag('js'") > strpos($gtm, 'charger: function'), 'le chargement et gtag(\'js\') sont dans charger(), pas avant', $gtm);
$ga = implode("\n", mesure_tete($base, 'G-AB12CD34EF'));
$verifier(str_contains($ga, "gtag/js?id=G-AB12CD34EF") && str_contains($ga, "gtag('config', 'G-AB12CD34EF')") && strpos($ga, "gtag('config'") > strpos($ga, 'charger: function'), 'une propriété Analytics 4 : gtag/js et gtag(\'config\', G-…), dans charger()', $ga);
$verifier(mesure_tete('', 'GTM-PHK5CZQV') === [], 'sans adresse publique du site : rien n\'est écrit (on ne saurait pas où la balise a le droit de se charger)');
$avec = "<html>\n<head>\n  <!-- DESCRIPTION-STATIQUE:DEBUT -->\n  <meta name=\"description\" content=\"x\">\n  <!-- DESCRIPTION-STATIQUE:FIN -->\n  <!-- MESURE-STATIQUE:DEBUT (mesure d'audience) -->\n  <!-- MESURE-STATIQUE:FIN -->\n</head>\n<body></body>\n</html>\n";
$sans = "<html>\n<head>\n  <!-- DESCRIPTION-STATIQUE:DEBUT -->\n  <!-- DESCRIPTION-STATIQUE:FIN -->\n</head>\n<body></body>\n</html>\n";
$trouves = [];
$ecrit = repli_appliquer($avec, ['MESURE' => mesure_tete($base, 'GTM-PHK5CZQV')], $trouves);
$verifier($trouves === ['MESURE'] && substr_count($ecrit, 'googletagmanager.com/gtm.js') === 1 && preg_match('#MESURE-STATIQUE:DEBUT \(mesure d\'audience\) -->\n  <script>\n#', $ecrit) === 1 && str_contains($ecrit, "  </script>\n  <!-- MESURE-STATIQUE:FIN -->"), 'la zone MESURE d\'une page reçoit la balise, au retrait de la page, repères gardés', $ecrit);
$verifier(str_contains($ecrit, '<meta name="description" content="x">'), 'la zone DESCRIPTION voisine n\'est pas touchée');
$vide = repli_appliquer($ecrit, ['MESURE' => []]);
$verifier(!str_contains($vide, 'googletagmanager') && str_contains($vide, "<!-- MESURE-STATIQUE:DEBUT (mesure d'audience) -->\n  <!-- MESURE-STATIQUE:FIN -->"), 'réglage vidé : la publication suivante retire la balise, la zone redevient vide');
$verifier(repli_appliquer($sans, ['MESURE' => mesure_tete($base, 'GTM-PHK5CZQV')]) === $sans, 'une page sans zone MESURE (diagnostic.html, les outils) ne reçoit rien');

echo "6. Le compteur Metricool (zone MESURE, 1.12)\n";
$hash = 'a1b2c3d4e5f60718293a4b5c6d7e8f90';
$code = '<script>function loadScript(a){var b=document.getElementsByTagName("head")[0],c=document.createElement("script");c.type="text/javascript",c.src="https://tracker.metricool.com/resources/be.js",c.onreadystatechange=a,c.onload=a,b.appendChild(c)}loadScript(function(){beTracker.t({hash:"' . $hash . '"})});</script>';
$verifier(mesure_metricool_extraire($code) === $hash, 'le hash est tiré du code de suivi collé tel que Metricool le donne');
$verifier(mesure_metricool_extraire('  ' . $hash . "\n") === $hash && mesure_metricool_extraire("beTracker.t({ hash: '" . $hash . "' })") === $hash, 'le hash seul, ou entre apostrophes, est admis aussi');
$img = '<img src="https://tracker.metricool.com/c3po.jpg?hash=' . $hash . '"/>';
$verifier(mesure_metricool_extraire($img) === $hash && mesure_metricool_extraire(" \n" . $img . "\n") === $hash, 'la variante en image que Metricool propose aussi (c3po.jpg?hash=…) : son hash est admis');
$verifier(mesure_tete($base, '', mesure_metricool_extraire($img)) === mesure_tete($base, '', $hash), 'collée en image ou en script, le code de suivi donne la même zone : le script be.js');
foreach (['', 'abc', 'pas un code', 'hash:"' . $hash . '\"});alert(1)//"', $hash . '<script>', str_repeat('a', 65),
          '<img src="https://exemple.test/c3po.jpg?hash=' . $hash . '"/>', '<img src="https://tracker.metricool.com/c3po.jpg?hash=abc"/>'] as $faux) {
    $verifier(mesure_metricool_extraire($faux) === '', 'une saisie irrecevable ne donne rien (rien d\'injectable) : ' . ($faux === '' ? '(vide)' : mb_substr($faux, 0, 40)));
}
$verifier(mesure_metricool() === '' && mesure_tete($base) === [], 'réglages vides (le défaut) : ni Metricool ni Google, la zone reste vide');
$mc = implode("\n", mesure_tete($base, '', $hash));
$verifier(str_contains($mc, "m.src = 'https://tracker.metricool.com/resources/be.js'") && str_contains($mc, "window.beTracker.t({ hash: '" . $hash . "' })") && str_contains($mc, 'm.async = true'), 'Metricool seul : le traceur be.js, appelé avec le hash', $mc);
$verifier(str_contains($mc, '/(^|\\.)exemple\\.test$/i.test(location.hostname)') && strpos($mc, 'location.hostname') < strpos($mc, 'tracker.metricool.com'), 'il ne vaut que depuis l\'hôte du site public', $mc);
$verifier(!str_contains($mc, 'pbMesure') && !str_contains($mc, 'googletagmanager') && !str_contains($mc, 'charger'), 'Metricool seul : pas de window.pbMesure, donc pas de bandeau de consentement (js/consentement.js ne s\'affiche qu\'avec lui)', $mc);
$deux = implode("\n", mesure_tete($base, 'G-AB12CD34EF', $hash));
$verifier(substr_count($deux, '<script>') === 1 && str_contains($deux, 'tracker.metricool.com') && str_contains($deux, "window.pbMesure = { id: 'G-AB12CD34EF'"), 'les deux réglés : un seul script, Metricool et la balise Google', $deux);
$verifier(strpos($deux, 'tracker.metricool.com') < strpos($deux, 'charger: function') && strpos($deux, 'googletagmanager.com') > strpos($deux, 'charger: function'), 'Metricool se charge sans attendre ; Google reste dans charger(), après accord', $deux);
// empreintes de la sortie de la 1.11 (Google seul, sur https://www.exemple.test/) : la 1.12 ne doit rien y changer
$verifier(sha1(implode("\n", mesure_tete($base, 'GTM-PHK5CZQV', ''))) === '6d9f5ccb63e09c35fd857a9fdc3279518fc3a083' && sha1(implode("\n", mesure_tete($base, 'G-AB12CD34EF', ''))) === '54251e83f437a1c1f41b60a9da6dacabb211fbf3', 'Google seul : la zone est celle de la 1.11 au caractère près', $base);
$verifier(mesure_tete('', '', $hash) === [], 'sans adresse publique du site : rien, Metricool non plus');
$ecrit = repli_appliquer($avec, ['MESURE' => mesure_tete($base, '', $hash)]);
$verifier(substr_count($ecrit, 'tracker.metricool.com') === 1 && str_contains($ecrit, "  </script>\n  <!-- MESURE-STATIQUE:FIN -->"), 'la zone MESURE d\'une page reçoit le compteur, repères gardés', $ecrit);

echo "\n$ok contrôles passés, $ko échoués\n";
exit($ko ? 1 : 0);
