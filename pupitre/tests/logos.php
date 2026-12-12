<?php
/**
 * Contrôle, sans base ni réseau : les logos des médias de la revue de presse (inclus/logos.php).
 *
 *     php pupitre/tests/logos.php
 *
 * 1. Le contrôle du fichier que l'IA rend (c'est elle qui produit le logo, pas Pupitre) : un PNG de 800 × 450, fond
 *    transparent, dessin blanc, dans la zone utile, centré ; ce qui est refusé ; la vue sur fond sombre montrée à l'IA ;
 *    le nom du fichier ; le relevé des fichiers produits dans la réponse de l'API.
 * 2. Le cadre d'un logo (la boîte où se trouve le dessin), tel que le site s'en sert.
 * 3. Les images qu'une page présente comme le logo de son éditeur ; les adresses de Wikimedia ; les SVG refusés.
 * 4. Les logos fournis dans assets/presse/logos_media/ ont le format attendu ; le relevé de leurs cadres (cadres.json) est à jour.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require __DIR__ . '/../inclus/config.php';
require RACINE . '/inclus/fonctions.php';
require RACINE . '/inclus/veille_sources.php';
require RACINE . '/inclus/ia.php';
require RACINE . '/inclus/ia_fichiers.php';
require RACINE . '/inclus/logos.php';

$ok = $ko = 0;
$verifier = function (bool $cond, string $titre, $detail = '') use (&$ok, &$ko) {
    if ($cond) { $ok++; echo "  ok    $titre\n"; }
    else { $ko++; echo "  ÉCHEC $titre", $detail !== '' ? ' — ' . mb_substr(is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 600) : '', "\n"; }
};
if (!logo_gd()) { echo "GD absent : rien à contrôler ici.\n"; exit(0); }

/**
 * Un fichier tel que l'IA en rend : une toile de $L × $H, transparente (ou de la couleur $fond), et dessus des barres de
 * la couleur $encre dans la boîte [$x, $y, $l, $h] (une barre sur deux est un creux ; $plein : un aplat sans creux).
 */
$rendre = function (array $boite = [20, 125, 760, 200], array $encre = [255, 255, 255], ?array $fond = null, int $L = 800, int $H = 450, bool $plein = false): string {
    $im = imagecreatetruecolor($L, $H);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, $fond ? imagecolorallocate($im, ...$fond) : imagecolorallocatealpha($im, 255, 255, 255, 127));
    [$x, $y, $l, $h] = $boite;
    $c = imagecolorallocate($im, ...$encre);
    if ($plein) imagefilledrectangle($im, $x, $y, $x + $l - 1, $y + $h - 1, $c);
    else for ($b = 0; $b * 40 < $l; $b += 2) imagefilledrectangle($im, $x + $b * 40, $y, min($x + $l, $x + $b * 40 + 40) - 1, $y + $h - 1, $c);
    ob_start();
    imagepng($im);
    imagedestroy($im);
    return (string) ob_get_clean();
};
$defaut = fn(string $octets, string $mot): bool => !($r = logo_controler($octets))['ok'] && (bool) array_filter($r['defauts'], fn($d) => str_contains($d, $mot));

echo "Contrôle du fichier rendu par l'IA (Pupitre ne dessine plus rien : il accepte le fichier, ou dit ce qui ne va pas)\n";
$bon = $rendre();
$r = logo_controler($bon);
$verifier($r['ok'] && $r['pixels'] && $r['cadre'] === [20, 125, 760, 200, 800, 450], 'un logo au format est accepté, et son cadre relevé', $r);
$r = logo_controler($rendre([230, 55, 340, 340]));
$verifier($r['ok'] && $r['cadre'] === [230, 55, 340, 340, 800, 450], 'un logo haut, qui tient par la hauteur, aussi', $r);
$verifier($defaut($rendre([10, 75, 380, 150], [255, 255, 255], null, 400, 300), 'au lieu de 800 × 450'), 'refusé : un fichier qui n\'est pas en 800 × 450', logo_controler($rendre([10, 75, 380, 150], [255, 255, 255], null, 400, 300))['defauts']);
$verifier($defaut($rendre([20, 125, 760, 200], [255, 255, 255], [7, 10, 22]), 'fond n\'est pas transparent'), 'refusé : un fond qui n\'est pas transparent', logo_controler($rendre([20, 125, 760, 200], [255, 255, 255], [7, 10, 22]))['defauts']);
$verifier($defaut($rendre([20, 125, 760, 200], [200, 30, 40]), 'pas entièrement blanc'), 'refusé : un dessin qui n\'est pas blanc', logo_controler($rendre([20, 125, 760, 200], [200, 30, 40]))['defauts']);
$verifier($defaut($rendre([200, 175, 400, 100]), 'ne remplit pas'), 'refusé : un dessin qui ne remplit pas la zone utile', logo_controler($rendre([200, 175, 400, 100]))['defauts']);
$verifier($defaut($rendre([20, 25, 760, 400]), 'dépasse'), 'refusé : un dessin qui dépasse la zone utile', logo_controler($rendre([20, 25, 760, 400]))['defauts']);
$verifier($defaut($rendre([20, 40, 760, 200]), 'pas centré'), 'refusé : un dessin qui n\'est pas centré', logo_controler($rendre([20, 40, 760, 200]))['defauts']);
$verifier($defaut($rendre([20, 125, 760, 200], [255, 255, 255], null, 800, 450, true), 'aplat'), 'refusé : un aplat plein, sans rien de lisible', logo_controler($rendre([20, 125, 760, 200], [255, 255, 255], null, 800, 450, true))['defauts']);
$verifier($defaut($rendre([0, 0, 0, 0]), 'vide'), 'refusé : une toile vide', logo_controler($rendre([0, 0, 0, 0]))['defauts']);
$verifier($defaut('ceci n\'est pas une image', 'pas un fichier PNG') && $defaut(str_repeat('x', 60), 'pas un fichier PNG'), 'refusé : un fichier qui n\'est pas un PNG');
$im = imagecreatetruecolor(800, 450);
imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
ob_start(); imagepng($im); $opaque = (string) ob_get_clean();
$verifier($defaut($opaque, 'pas de transparence'), 'refusé : un PNG sans couche de transparence (lu dans son en-tête, sans GD)', logo_controler($opaque)['defauts']);
$e = logo_png_lire($bon);
$verifier($e === ['largeur' => 800, 'hauteur' => 450, 'alpha' => true] && logo_png_lire($opaque)['alpha'] === false && logo_png_lire('GIF89a' . str_repeat('x', 60)) === null, 'l\'en-tête d\'un PNG se lit sans GD : taille, transparence', $e);
$vue = logo_apercu($bon);
$im = $vue !== '' ? imagecreatefromstring($vue) : null;
$c = $im ? imagecolorat($im, 2, 2) : -1;
$verifier($im && imagesx($im) === 800 && imagesy($im) === 450 && (($c >> 16) & 0xFF) === 7 && (($c >> 8) & 0xFF) === 10 && ($c & 0xFF) === 22 && (imagecolorat($im, 30, 200) & 0xFFFFFF) === 0xFFFFFF,
    'la vue montrée à l\'IA : le fichier posé sur le fond sombre du site, dessin blanc');
$verifier(logo_nom_fichier('Le Monde') === 'le-monde.png' && logo_nom_fichier('El País') === 'el-pais.png' && logo_nom_fichier("Colin's Column") === 'colins-column.png' && logo_nom_fichier('concerti.de') === 'concerti-de.png'
    && logo_nom_fichier('Süddeutsche Zeitung') === 'suddeutsche-zeitung.png' && logo_nom_fichier('***') === 'media.png',
    'le fichier porte le nom du média, en minuscules, sans accent ni espace', [logo_nom_fichier('Le Monde'), logo_nom_fichier('El País'), logo_nom_fichier("Colin's Column"), logo_nom_fichier('concerti.de'), logo_nom_fichier('Süddeutsche Zeitung')]);
// les fichiers que le code de l'IA a écrits se lisent dans les résultats d'outil de sa réponse, et nulle part ailleurs
$blocs = [['type' => 'text', 'text' => 'file_id file_faux1'], ['type' => 'container_upload', 'file_id' => 'file_depose1'],
    ['type' => 'bash_code_execution_tool_result', 'tool_use_id' => 'x', 'content' => ['type' => 'bash_code_execution_result', 'stdout' => '', 'content' => [['type' => 'bash_code_execution_output', 'file_id' => 'file_a1'], ['file_id' => 'file_b2'], ['file_id' => 'pas un identifiant']]]],
    ['type' => 'code_execution_tool_result', 'content' => ['content' => [['file_id' => 'file_a1'], ['file_id' => 'file_c3']]]]];
$verifier(ia_fichiers_produits($blocs) === ['file_a1', 'file_b2', 'file_c3'], 'les fichiers produits par l\'IA se relèvent dans les résultats d\'outil, sans doublon, dans l\'ordre', ia_fichiers_produits($blocs));

echo "Cadre\n";
$f = tempnam(sys_get_temp_dir(), 'logo');
$im = imagecreatetruecolor(800, 450);
imagealphablending($im, false); imagesavealpha($im, true);
imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
imagefilledrectangle($im, 222, 55, 577, 394, imagecolorallocate($im, 255, 255, 255));
imagepng($im, $f);
$verifier(logo_cadre_fichier($f) === [222, 55, 356, 340, 800, 450], 'la boîte du dessin dans une image à fond transparent', logo_cadre_fichier($f));
imagefill($im, 0, 0, imagecolorallocate($im, 10, 10, 10));
imagepng($im, $f);
$verifier(logo_cadre_fichier($f) === [0, 0, 800, 450, 800, 450], 'une image sans transparence rend son cadre entier', logo_cadre_fichier($f));
$verifier(logo_cadre_fichier(__FILE__) === null, 'un fichier qui n\'est pas une image n\'a pas de cadre');
$verifier(logo_cadre(['id' => 1, 'type' => 'image', 'url_externe' => '', 'cadre' => '20,139,760,172,800,450']) === [20, 139, 760, 172, 800, 450] && logo_cadre(['id' => 1, 'type' => 'image', 'url_externe' => '', 'cadre' => '-']) === null
    && logo_cadre(['id' => 1, 'type' => 'image', 'url_externe' => '']) === null, 'le cadre noté dans la médiathèque se relit ; « - » ou une colonne absente : pas de cadre');
@unlink($f);

echo "Où chercher\n";
$html = '<html><head><link rel="apple-touch-icon" href="/icone-180.png"><script type="application/ld+json">{"@context":"https://schema.org","@type":"NewsArticle","publisher":{"@type":"Organization","name":"Le Quotidien","logo":{"@type":"ImageObject","url":"https://cdn.exemple.org/marque/logo-600.png"}}}</script></head>'
    . '<body><header class="site-header"><a href="/" class="brand"><img src="/img/quotidien.svg" alt="Le Quotidien"></a></header><main><img src="/photos/concert.jpg" alt="Un concert"><img class="logo-sponsor" src="/img/banque.png" alt="logo"></main>'
    . '<footer><img src="data:image/png;base64,AAAA" class="logo"></footer></body></html>';
$c = logo_candidats_page($html, 'https://www.exemple.org/culture/article-1', 'article');
$verifier(($c[0]['adresse'] ?? '') === 'https://cdn.exemple.org/marque/logo-600.png' && $c[0]['poids'] === 90, 'le logo déclaré dans les données structurées vient en tête', $c);
$verifier(($c[1]['adresse'] ?? '') === 'https://www.exemple.org/img/quotidien.svg' && $c[1]['poids'] === 75, 'puis l\'image de l\'en-tête, adresse relative résolue', $c);
$verifier(count($c) === 2, 'ni la photographie, ni le logo d\'un mécène, ni une image incrustée, ni l\'icône (page d\'article)', array_column($c, 'adresse'));
$c = logo_candidats_page($html, 'https://www.exemple.org/', 'site');
$verifier(($c[2]['adresse'] ?? '') === 'https://www.exemple.org/icone-180.png' && $c[2]['poids'] === 30, 'sur la page d\'accueil, l\'icône du site en dernier recours', $c);
$verifier(logo_candidats_page('', 'https://www.exemple.org/') === [], 'une page vide ne donne rien');
// une image « logo » n'est sûre que si elle porte le nom du média (ou de son site) ou mène à l'accueil ; celle qui mène ailleurs est le logo d'un autre
$html = '<body><div class="widget"><img src="/wp-content/uploads/mwi-logo3.png" alt=""></div><div><img class="logo" src="/img/le-quotidien-blanc.png" alt=""></div>'
    . '<a href="https://www.autre-media.com/"><img class="logo" src="/img/autre.png" alt="Autre média"></a><a href="/en/"><img class="site-logo" src="/img/enseigne.png"></a></body>';
$c = logo_candidats_page($html, 'https://www.exemple.org/', 'site', 'Le Quotidien');
$par = array_column($c, 'poids', 'adresse');
$verifier(($par['https://www.exemple.org/wp-content/uploads/mwi-logo3.png'] ?? 0) === 40 && ($par['https://www.exemple.org/img/le-quotidien-blanc.png'] ?? 0) === 60 && ($par['https://www.exemple.org/img/enseigne.png'] ?? 0) === 60
    && !isset($par['https://www.exemple.org/img/autre.png']),
    'image « logo » : sûre si elle porte le nom du média ou mène à l\'accueil, incertaine sinon, écartée si elle mène à un autre site', $par);
$verifier(logo_adresse_propre('https://commons.wikimedia.org/wiki/File:Le_Monde.svg') === 'https://commons.wikimedia.org/wiki/Special:FilePath/Le_Monde.svg?width=1600', 'la page d\'un fichier de Wikimedia Commons devient son rendu PNG', logo_adresse_propre('https://commons.wikimedia.org/wiki/File:Le_Monde.svg'));
$verifier(logo_adresse_propre('https://upload.wikimedia.org/wikipedia/commons/thumb/4/43/Le_Monde.svg/320px-Le_Monde.svg.png') === 'https://commons.wikimedia.org/wiki/Special:FilePath/Le_Monde.svg?width=1600', '… une vignette de Wikimedia aussi', logo_adresse_propre('https://upload.wikimedia.org/wikipedia/commons/thumb/4/43/Le_Monde.svg/320px-Le_Monde.svg.png'));
$verifier(logo_adresse_propre('https://www.exemple.org/logo.png') === 'https://www.exemple.org/logo.png', 'une autre adresse reste telle quelle');
$verifier(logo_hote('https://www.TheGuardian.com/music') === 'theguardian.com', 'l\'hôte d\'une adresse, sans « www. »');
$verifier(logo_svg_sur('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><path d="M0 0h10v10z"/><use href="#a"/></svg>'), 'un SVG qui n\'est qu\'un dessin est accepté');
foreach (['<svg><script>alert(1)</script></svg>', '<svg onload="x()"></svg>', '<svg><image href="https://ailleurs.example/x.png"/></svg>', '<svg><use href="https://ailleurs.example/x.svg#a"/></svg>',
    '<!DOCTYPE svg [<!ENTITY x SYSTEM "file:///etc/passwd">]><svg>&x;</svg>', '<svg><rect fill="url(https://ailleurs.example/p.svg#g)"/></svg>', '<p>pas un svg</p>'] as $i => $svg) {
    $verifier(!logo_svg_sur($svg), 'SVG refusé (' . ($i + 1) . ') : ' . mb_substr(strip_tags($svg) ?: $svg, 0, 20) . '…');
}

echo "Logos fournis (assets/presse/logos_media/)\n";
$dossier = dirname(RACINE) . '/' . LOGOS_DOSSIER;
$fichiers = glob($dossier . '/*.png') ?: [];
if (!$fichiers) echo "  (dossier absent ou vide : rien à contrôler)\n";
$mauvais = [];
foreach ($fichiers as $fichier) {
    $c = logo_cadre_fichier($fichier);
    if (!$c || $c[4] !== 800 || $c[5] !== 450 || $c[2] > 770 || $c[3] > 350) $mauvais[] = basename($fichier) . ' ' . json_encode($c);
    if (slug(pathinfo($fichier, PATHINFO_FILENAME), 120) !== pathinfo($fichier, PATHINFO_FILENAME)) $mauvais[] = basename($fichier) . ' : nom qui n\'est pas celui d\'un média ramené en minuscules et tirets';
}
if ($fichiers) $verifier(!$mauvais, count($fichiers) . ' logos : 800 × 450, fond transparent, dessin dans la zone utile, nom de fichier régulier', $mauvais);
// le relevé des cadres (cadres.json), dont se servent les serveurs sans GD : à jour pour chaque logo du dossier, et rien de plus
if ($fichiers) {
    $releves = logos_cadres_releves();
    $ecarts = [];
    foreach ($fichiers as $fichier) {
        if ((logo_cadre_releve(LOGOS_DOSSIER . '/' . basename($fichier)) ?? []) !== logo_cadre_fichier($fichier)) $ecarts[] = basename($fichier);
    }
    foreach (array_keys($releves) as $nom) if (!is_file($dossier . '/' . $nom)) $ecarts[] = $nom . ' (relevé sans fichier)';
    $verifier(!$ecarts && count($releves) === count($fichiers), 'cadres.json est à jour pour les ' . count($fichiers) . ' logos (sinon : php pupitre/outils/logos-cadres.php)', $ecarts ?: count($releves));
    $verifier(logo_cadre_releve('assets/ailleurs/le-monde.png') === null && logo_cadre_releve('') === null, 'le relevé ne vaut que pour les fichiers de ce dossier');
}

echo "\n$ok contrôles passés, $ko échoués\n";
exit($ko ? 1 : 0);
