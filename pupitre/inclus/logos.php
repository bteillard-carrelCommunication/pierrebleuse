<?php
/**
 * Logos des médias de la revue de presse (12/12/2026, version 1.8).
 *
 * Sur le site, le nom d'un média est remplacé par son logo quand sa fiche de l'annuaire en a un. Tous les logos ont la
 * même forme : un PNG de 800 × 450, le dessin en blanc sur fond transparent, centré, dans une zone utile de 760 × 340.
 *
 * Trois chemins mènent un logo à une fiche :
 *   1. un fichier déposé à la main dans la médiathèque, puis choisi sur la fiche (champ « Logo ») ;
 *   2. un fichier posé dans le site, dans assets/presse/logos_media/, qui porte le nom du média
 *      (« le-monde.png » pour « Le Monde ») : logos_dossier_rattacher() l'inscrit et le rattache ;
 *   3. la recherche automatique (tâche de fond « logo_media »), lancée quand un article fait entrer un NOUVEAU
 *      média dans l'annuaire, ou par le bouton « Chercher son logo » de la fiche : l'IA produit le fichier.
 *
 * La recherche automatique suit la commande de l'équipe : « retrouver le logo du média et le traiter pour le fournir au
 * format 800 × 450 px en monochrome blanc, PNG transparent ; le fichier porte le nom du média, en minuscules, sans accent
 * ni espace ». C'est l'IA qui produit le fichier, pas Pupitre :
 *   a. retrouver : Pupitre relève des images candidates (le logo que Wikidata connaît au média, propriété P154, quand le
 *      site officiel de l'entrée est bien celui de la fiche ; le logo que le média déclare dans les données structurées
 *      de son site et de son dernier article ; les images de son en-tête qui se disent « logo » ; son icône) ; s'il n'en
 *      télécharge aucune, l'IA cherche sur le web l'adresse d'une image du logo (consignes « logo-media ») ;
 *   b. traiter : les images sont déposées dans l'API de l'IA, qui choisit celle qui est bien le logo du média et produit
 *      elle-même le PNG, par du code qu'elle écrit et lance dans son bac à sable (inclus/ia_fichiers.php, consignes
 *      « logo-generation ») ; ou n'en produit aucun, si aucune image ne convient ;
 *   c. contrôler : Pupitre reprend le fichier, vérifie son format (logo_controler) sans le retoucher, puis le montre à
 *      l'IA sur fond sombre, comme sur le site : elle le confirme ou le corrige. Trois échanges au plus.
 * Le bac à sable de l'IA n'a pas d'accès à Internet : c'est pourquoi Pupitre télécharge les images et les lui dépose.
 * Sans clé d'IA, il n'y a pas de recherche automatique : les logos se déposent à la main.
 *
 * La règle de Pupitre vaut ici comme ailleurs : l'IA propose, une personne valide. Le logo produit entre dans la
 * médiathèque sous le nom du média (« le-monde.png »), avec ses droits « à confirmer » (droits_valides = 0, origine
 * « logo_ia ») : il est rattaché à la fiche, mais le site continue d'écrire le nom du média tant que quelqu'un n'a pas
 * validé le logo sur la fiche. Quand rien de convenable n'est produit, rien n'est rattaché : le site écrit le nom.
 *
 * Un logo vectoriel (SVG) est dessiné en PNG par Pupitre avant d'être confié à l'IA, si le serveur a de quoi (extension
 * Imagick, ou la commande rsvg-convert) ; sinon il part tel quel, et l'IA l'écarte si elle ne sait pas le dessiner.
 * L'extension GD de PHP n'est plus indispensable : elle sert au contrôle pixel par pixel du fichier rendu, à la vue sur
 * fond sombre et au calcul du cadre. Sans GD : le contrôle se limite à l'en-tête du PNG, l'IA regarde l'aperçu qu'elle a
 * produit elle-même, le cadre est celui qu'elle déclare ; les logos fournis gardent le leur grâce au relevé
 * assets/presse/logos_media/cadres.json, et un logo déposé à la main s'affiche sans cadrage.
 */

defined('PUPITRE') or exit;

const LOGO_TOILE = [800, 450];                  // le format de tous les logos de média
const LOGO_UTILE = [760, 340];                  // la zone où tient le dessin, centrée dans la toile
const LOGOS_DOSSIER = 'assets/presse/logos_media';
const LOGO_AGENT = 'Pupitre/1.8 (logos de la revue de presse)';
const LOGO_ORIGINE = 'logo_ia';                 // medias.origine d'un logo produit par l'IA

/** Le serveur sait-il traiter des images ? (GD, avec le PNG.) */
function logo_gd(): bool
{
    return function_exists('imagecreatetruecolor') && function_exists('imagecreatefromstring') && function_exists('imagepng');
}

// ---------- Le cadre d'un logo : la boîte où se trouve vraiment le dessin ----------

/**
 * La boîte du dessin dans une image à fond transparent : [x, y, largeur, hauteur, largeur de l'image, hauteur de l'image].
 * Une image sans transparence rend son cadre entier. null si l'image est illisible, vide ou vectorielle.
 * Le site s'en sert pour aligner le logo à gauche et lui donner un poids égal aux autres (css/site.css, .article__logo--cadre).
 */
function logo_cadre_fichier(string $fichier): ?array
{
    if (!logo_gd() || !is_file($fichier)) return null;
    $t = @getimagesize($fichier);
    if (!$t || $t[0] < 2 || $t[1] < 2 || $t[0] * $t[1] > 16000000) return null;
    $im = @imagecreatefromstring((string) file_get_contents($fichier));
    if (!$im) return null;
    if (!imageistruecolor($im)) imagepalettetotruecolor($im);
    $L = imagesx($im);
    $H = imagesy($im);
    $x0 = $L; $y0 = $H; $x1 = -1; $y1 = -1;
    for ($y = 0; $y < $H; $y++) {
        $g = -1; $d = -1;
        for ($x = 0; $x < $L; $x++) {
            if (((imagecolorat($im, $x, $y) >> 24) & 0x7F) < 118) { if ($g < 0) $g = $x; $d = $x; }
        }
        if ($g < 0) continue;
        if ($g < $x0) $x0 = $g;
        if ($d > $x1) $x1 = $d;
        if ($y < $y0) $y0 = $y;
        $y1 = $y;
    }
    imagedestroy($im);
    if ($x1 < 0) return null;
    return [$x0, $y0, $x1 - $x0 + 1, $y1 - $y0 + 1, $L, $H];
}

/**
 * Les cadres relevés d'avance pour les logos fournis : assets/presse/logos_media/cadres.json, [nom du fichier => [x, y, l, h, L, H]].
 * Ce relevé sert là où PHP n'a pas l'extension GD (le cadre ne peut pas y être calculé) : sans lui, le site montrerait le
 * logo avec ses marges, donc tout petit. Il se refait par « php pupitre/outils/logos-cadres.php » quand un logo est ajouté au dossier.
 */
function logos_cadres_releves(): array
{
    static $releves = null;
    if ($releves !== null) return $releves;
    $racine = function_exists('site_racine') ? site_racine() : dirname(RACINE);       // sans les réglages (contrôles hors base) : le dossier parent de pupitre/
    $f = $racine !== '' ? $racine . '/' . LOGOS_DOSSIER . '/cadres.json' : '';
    $d = $f !== '' && is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    $releves = [];
    foreach (is_array($d) ? $d : [] as $nom => $c) {
        if (is_array($c) && count($c) === 6 && $c[2] > 0 && $c[3] > 0) $releves[(string) $nom] = array_map('intval', array_values($c));
    }
    return $releves;
}

/** Le cadre relevé d'avance d'un fichier de assets/presse/logos_media/, ou null. */
function logo_cadre_releve(string $chemin_site): ?array
{
    if ($chemin_site === '' || dirname($chemin_site) !== LOGOS_DOSSIER) return null;
    return logos_cadres_releves()[basename($chemin_site)] ?? null;
}

/**
 * Le cadre du logo d'un média de la médiathèque, calculé une fois puis gardé (medias.cadre : « x,y,l,h,L,H », ou « - »
 * quand il ne se calcule pas). null : pas de cadre (image vectorielle, adresse externe, fichier absent, pas de GD).
 */
function logo_cadre(?array $m): ?array
{
    if (!$m || ($m['type'] ?? '') !== 'image' || !empty($m['url_externe']) || !array_key_exists('cadre', $m)) return null;
    $note = (string) ($m['cadre'] ?? '');
    if ($note === '-') return null;
    if ($note !== '') {
        $c = array_map('intval', explode(',', $note));
        return count($c) === 6 && $c[2] > 0 && $c[3] > 0 ? $c : null;
    }
    $fichier = media_fichier($m);
    if ($fichier === '' || !logo_gd()) {
        // sans GD, le cadre ne se calcule pas : celui d'un logo fourni se lit dans le relevé fait d'avance
        $c = logo_cadre_releve((string) ($m['chemin_site'] ?? ''));
        if ($c) { bd_modifier('medias', ['cadre' => implode(',', $c)], ['id' => (int) $m['id']]); $GLOBALS['medias_perimes'] = true; }
        return $c;                                                       // sinon rien n'est noté : on réessaiera quand le fichier, ou GD, sera là
    }
    $c = strtolower(pathinfo($fichier, PATHINFO_EXTENSION)) === 'svg' ? null : logo_cadre_fichier($fichier);
    bd_modifier('medias', ['cadre' => $c ? implode(',', $c) : '-'], ['id' => (int) $m['id']]);
    $GLOBALS['medias_perimes'] = true;
    return $c;
}

// ---------- Contrôle : le fichier rendu par l'IA est-il bien un logo au format ? ----------

/** L'en-tête d'un PNG, lu sans GD : ['largeur', 'hauteur', 'alpha' (le fichier porte une transparence)] ; null si ce n'est pas un PNG. */
function logo_png_lire(string $octets): ?array
{
    if (strlen($octets) < 45 || substr($octets, 0, 8) !== "\x89PNG\r\n\x1a\n" || substr($octets, 12, 4) !== 'IHDR') return null;
    $e = unpack('Nlargeur/Nhauteur/Cprofondeur/Ccouleur', substr($octets, 16, 10));
    $avant_image = substr($octets, 0, (int) (strpos($octets, 'IDAT') ?: strlen($octets)));
    return ['largeur' => (int) $e['largeur'], 'hauteur' => (int) $e['hauteur'],
        'alpha' => in_array((int) $e['couleur'], [4, 6], true) || str_contains($avant_image, 'tRNS')];
}

/**
 * Contrôle le fichier que l'IA a produit. Pupitre ne le retouche pas : il le prend tel quel, ou dit ce qui ne va pas
 * (l'IA est alors priée de le corriger). Toujours, même sans GD : un PNG de 800 × 450 qui porte une transparence, d'un
 * poids raisonnable. Avec GD, pixel par pixel : le fond est transparent, le dessin existe, il est blanc, il tient dans
 * la zone utile de 760 × 340, la remplit en largeur ou en hauteur, il est centré, et ce n'est pas un aplat plein.
 *
 * Rend ['ok', 'defauts' => [phrases], 'cadre' => [x, y, l, h, 800, 450] ou null (sans GD), 'pixels' => le contrôle pixel par pixel a eu lieu].
 */
function logo_controler(string $octets): array
{
    $r = ['ok' => false, 'defauts' => [], 'cadre' => null, 'pixels' => false];
    $e = logo_png_lire($octets);
    if (!$e) { $r['defauts'][] = 'ce n\'est pas un fichier PNG'; return $r; }
    if ($e['largeur'] !== LOGO_TOILE[0] || $e['hauteur'] !== LOGO_TOILE[1]) $r['defauts'][] = 'le fichier mesure ' . $e['largeur'] . ' × ' . $e['hauteur'] . ' au lieu de ' . LOGO_TOILE[0] . ' × ' . LOGO_TOILE[1];
    if (!$e['alpha']) $r['defauts'][] = 'le fichier n\'a pas de transparence';
    if (strlen($octets) > 1572864) $r['defauts'][] = 'le fichier est trop lourd (' . round(strlen($octets) / 1048576, 1) . ' Mo)';
    if ($r['defauts'] || !logo_gd()) { $r['ok'] = !$r['defauts']; return $r; }

    $im = @imagecreatefromstring($octets);
    if (!$im) { $r['defauts'][] = 'le fichier PNG est illisible'; return $r; }
    if (!imageistruecolor($im)) imagepalettetotruecolor($im);
    [$L, $H] = LOGO_TOILE;
    $n = $L * $H;
    $vides = 0; $visibles = 0; $colores = 0;
    $x0 = $L; $y0 = $H; $x1 = -1; $y1 = -1;
    for ($y = 0; $y < $H; $y++) {
        for ($x = 0; $x < $L; $x++) {
            $c = imagecolorat($im, $x, $y);
            $a = ($c >> 24) & 0x7F;                      // 0 = opaque, 127 = transparent
            if ($a >= 118) { $vides++; continue; }
            $visibles++;
            if ($x < $x0) $x0 = $x;
            if ($x > $x1) $x1 = $x;
            if ($y < $y0) $y0 = $y;
            if ($y > $y1) $y1 = $y;
            if ($a < 64 && min(($c >> 16) & 0xFF, ($c >> 8) & 0xFF, $c & 0xFF) < 232) $colores++;
        }
    }
    imagedestroy($im);
    $r['pixels'] = true;
    if ($visibles < 0.003 * $n) { $r['defauts'][] = 'la toile est vide, ou presque : aucun dessin'; return $r; }
    $l = $x1 - $x0 + 1;
    $h = $y1 - $y0 + 1;
    $r['cadre'] = [$x0, $y0, $l, $h, $L, $H];
    if ($vides < 0.25 * $n) $r['defauts'][] = 'le fond n\'est pas transparent (' . round(100 * $vides / $n) . ' % de pixels transparents seulement)';
    if ($colores > 0.01 * $visibles) $r['defauts'][] = 'le dessin n\'est pas entièrement blanc (' . round(100 * $colores / $visibles) . ' % de ses pixels ont une autre couleur)';
    if ($l > LOGO_UTILE[0] + 4 || $h > LOGO_UTILE[1] + 4) $r['defauts'][] = 'le dessin (' . $l . ' × ' . $h . ') dépasse la zone utile de ' . LOGO_UTILE[0] . ' × ' . LOGO_UTILE[1];
    elseif ($l < 0.92 * LOGO_UTILE[0] && $h < 0.92 * LOGO_UTILE[1]) $r['defauts'][] = 'le dessin (' . $l . ' × ' . $h . ') ne remplit pas la zone utile de ' . LOGO_UTILE[0] . ' × ' . LOGO_UTILE[1] . ' : il doit en toucher la largeur ou la hauteur';
    if (abs($x0 + $l / 2 - $L / 2) > 8 || abs($y0 + $h / 2 - $H / 2) > 8) $r['defauts'][] = 'le dessin n\'est pas centré dans la toile (sa boîte : x ' . $x0 . ', y ' . $y0 . ', ' . $l . ' × ' . $h . ')';
    if ($visibles > 0.93 * $l * $h) $r['defauts'][] = 'le dessin est un aplat plein, sans rien de lisible dedans';
    $r['ok'] = !$r['defauts'];
    return $r;
}

/**
 * Le logo posé sur le fond sombre du site, pour que l'IA REGARDE le fichier qu'elle a rendu (un PNG blanc et transparent
 * ne se voit sur aucun fond clair). C'est une vue de contrôle, jamais publiée. '' sans GD : l'IA regarde alors l'aperçu
 * qu'elle a produit elle-même.
 */
function logo_apercu(string $octets): string
{
    if (!logo_gd() || !($im = @imagecreatefromstring($octets))) return '';
    $fond = imagecreatetruecolor(imagesx($im), imagesy($im));
    imagefill($fond, 0, 0, imagecolorallocate($fond, 7, 10, 22));
    imagealphablending($fond, true);
    imagecopy($fond, $im, 0, 0, 0, 0, imagesx($im), imagesy($im));
    imagedestroy($im);
    ob_start();
    imagepng($fond, null, 9);
    imagedestroy($fond);
    return (string) ob_get_clean();
}

// ---------- Logos vectoriels : dessinés seulement si le serveur a de quoi ----------

/** Le moyen de dessiner un SVG sur ce serveur : 'imagick', 'rsvg', 'qlmanage' (poste de développement, macOS), ou ''. */
function logo_svg_moyen(): string
{
    static $moyen = null;
    if ($moyen !== null) return $moyen;
    if (extension_loaded('imagick') && class_exists('Imagick') && in_array('SVG', (array) @Imagick::queryFormats('SVG'), true)) return $moyen = 'imagick';
    $peut = function_exists('exec') && !in_array('exec', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true);
    if ($peut) {
        foreach (['/usr/bin/rsvg-convert', '/usr/local/bin/rsvg-convert', '/opt/homebrew/bin/rsvg-convert'] as $f) if (is_executable($f)) return $moyen = 'rsvg';
        if (en_dev() && PHP_OS_FAMILY === 'Darwin' && is_executable('/usr/bin/qlmanage')) return $moyen = 'qlmanage';
    }
    return $moyen = '';
}

/** Un SVG venu du web peut-il être dessiné sans risque ? Rien d'autre qu'un dessin : ni script, ni objet étranger, ni ressource à aller chercher. */
function logo_svg_sur(string $svg): bool
{
    if (stripos($svg, '<svg') === false || strlen($svg) > 1048576) return false;
    return !preg_match('/<script|<foreignObject|<!ENTITY|<!DOCTYPE[^>]*\[|\son\w+\s*=|javascript:|<image\b|<iframe|<use[^>]+href\s*=\s*["\'](?!#)|url\(\s*["\']?(?!#)/i', $svg);
}

/** Dessine un SVG en PNG (1600 px de large). Rend les octets du PNG, ou '' si ce serveur ne sait pas, ou si le SVG n'est pas sûr. */
function logo_svg_en_png(string $svg): string
{
    $moyen = logo_svg_moyen();
    if ($moyen === '' || !logo_svg_sur($svg)) return '';
    if ($moyen === 'imagick') {
        try {
            $i = new Imagick();
            $i->setBackgroundColor(new ImagickPixel('transparent'));
            $i->setResolution(288, 288);
            $i->readImageBlob($svg);
            $i->setImageFormat('png32');
            $png = (string) $i->getImageBlob();
            $i->clear();
            return $png;
        } catch (Throwable $e) {
            return '';
        }
    }
    $dossier = dossier(STOCKAGE . '/medias/.logos-' . bin2hex(random_bytes(4)));
    $entree = $dossier . '/logo.svg';
    file_put_contents($entree, $svg);
    $png = '';
    if ($moyen === 'rsvg') {
        $outil = current(array_filter(['/usr/bin/rsvg-convert', '/usr/local/bin/rsvg-convert', '/opt/homebrew/bin/rsvg-convert'], 'is_executable'));
        @exec(escapeshellarg($outil) . ' -w 1600 -f png -o ' . escapeshellarg($dossier . '/logo.png') . ' ' . escapeshellarg($entree) . ' 2>/dev/null');
        if (is_file($dossier . '/logo.png')) $png = (string) file_get_contents($dossier . '/logo.png');
    } else {
        @exec('/usr/bin/qlmanage -t -s 1600 -o ' . escapeshellarg($dossier) . ' ' . escapeshellarg($entree) . ' >/dev/null 2>&1');
        if (is_file($entree . '.png')) $png = (string) file_get_contents($entree . '.png');
    }
    foreach (glob($dossier . '/*') ?: [] as $f) @unlink($f);
    @rmdir($dossier);
    return $png;
}

// ---------- Où chercher : le site du média, son dernier article, Wikidata ----------

/** Récupère une image publique (6 Mo au plus). Rend [octets, type MIME réel, message d'erreur]. */
function logo_recuperer(string $url): array
{
    $r = page_recuperer($url, 6291456, ['agent' => LOGO_AGENT, 'tout' => true, 'entetes' => ['Accept: image/png,image/webp,image/jpeg,image/gif,image/svg+xml;q=0.8,*/*;q=0.3']]);
    if (!$r['ok']) return ['', '', $r['erreur'] ?: 'image inaccessible'];
    $octets = (string) $r['html'];
    if ($octets === '') return ['', '', 'image vide'];
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->buffer($octets);
    if (str_contains($mime, 'svg') || (in_array($mime, ['text/plain', 'text/xml', 'application/xml', 'text/html'], true) && stripos(substr($octets, 0, 2000), '<svg') !== false)) $mime = 'image/svg+xml';
    return [$octets, $mime, ''];
}

/**
 * Les images qu'une page présente comme le logo de son éditeur : [['adresse', 'origine' (où elle a été vue, en clair), 'poids'], …],
 * de la plus sûre à la moins sûre. $quoi : « site » (page d'accueil) ou « article ».
 */
function logo_candidats_page(string $html, string $url, string $quoi = 'site', string $nom = ''): array
{
    if (trim($html) === '') return [];
    // à quoi une image se reconnaît comme celle DU média : son nom, ou le nom de son site, lettres et chiffres seuls
    $reduire = fn(string $t): string => preg_replace('/[^a-z0-9]+/', '', strtolower(normaliser($t)));
    $hote = logo_hote($url);
    $cles = array_values(array_unique(array_filter([$reduire($nom), $reduire((string) strtok($hote, '.'))], fn($c) => strlen($c) >= 4)));
    $doc = new DOMDocument();
    $precedent = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($precedent);
    $x = new DOMXPath($doc);
    $l = [];
    $ajouter = function (string $adresse, string $origine, int $poids) use (&$l, $url) {
        $adresse = trim(html_entity_decode($adresse, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($adresse === '' || str_starts_with($adresse, 'data:')) return;
        $abs = adresse_absolue($adresse, $url);
        if ($abs === '' || !preg_match('#^https?://#i', $abs) || strlen($abs) > 500) return;
        if (!isset($l[$abs]) || $l[$abs]['poids'] < $poids) $l[$abs] = ['adresse' => $abs, 'origine' => $origine, 'poids' => $poids];
    };
    // données structurées : le « logo » d'une organisation, de l'éditeur d'un article
    $parcourir = function ($n, int $niveau = 0) use (&$parcourir, $ajouter, $quoi) {
        if (!is_array($n) || $niveau > 8) return;
        if (array_key_exists('logo', $n)) {
            $logo = $n['logo'];
            $adresse = is_string($logo) ? $logo : (is_array($logo) ? (string) ($logo['url'] ?? $logo['contentUrl'] ?? (is_string($logo[0] ?? null) ? $logo[0] : ($logo[0]['url'] ?? ''))) : '');
            $ajouter($adresse, 'logo déclaré par le média dans les données de ' . ($quoi === 'article' ? 'son article' : 'son site'), 90);
        }
        foreach ($n as $v) if (is_array($v)) $parcourir($v, $niveau + 1);
    };
    foreach ($x->query('//script[@type="application/ld+json"]') as $s) {
        $d = json_decode(trim((string) $s->textContent), true);
        if (is_array($d)) $parcourir($d);
    }
    // images qui se disent « logo », d'abord celles de l'en-tête
    $n_images = 0;
    foreach ($x->query('//img') as $img) {
        $src = (string) ($img->getAttribute('src') ?: $img->getAttribute('data-src') ?: $img->getAttribute('data-lazy-src'));
        if ($src === '' && ($jeu = (string) $img->getAttribute('srcset')) !== '') $src = (string) preg_split('/[\s,]+/', trim($jeu))[0];
        $dit = strtolower($src . ' ' . $img->getAttribute('alt') . ' ' . $img->getAttribute('class') . ' ' . $img->getAttribute('id'));
        $entete = false;
        $accueil = false;                                // l'image est un lien vers l'accueil du site : c'est son enseigne
        $ailleurs = false;                               // l'image est un lien vers un autre site : le logo d'un autre
        for ($p = $img->parentNode, $i = 0; $p && $i < 6; $p = $p->parentNode, $i++) {
            if (!($p instanceof DOMElement)) break;
            if ($p->nodeName === 'a' && ($cible = adresse_absolue(trim((string) $p->getAttribute('href')), $url)) !== '' && preg_match('#^https?://#i', $cible)) {
                if (logo_hote($cible) !== $hote) $ailleurs = true;
                elseif (preg_match('#^/?([a-z]{2}(-[a-z]{2})?/?)?$#i', (string) parse_url($cible, PHP_URL_PATH)) && !parse_url($cible, PHP_URL_QUERY)) $accueil = true;
            }
            $marque = strtolower($p->nodeName . ' ' . $p->getAttribute('class') . ' ' . $p->getAttribute('id'));
            if ($p->nodeName === 'header' || str_contains($marque, 'header') || str_contains($marque, 'masthead') || str_contains($marque, 'navbar')) $entete = true;
            if (str_contains($marque, 'logo') || str_contains($marque, 'brand')) $dit .= ' logo';
        }
        if (!str_contains($dit, 'logo')) continue;
        if ($ailleurs || preg_match('/sponsor|partner|partenaire|footer|payment|badge|award|app-?store|google-?play/', $dit)) continue;
        // est-ce bien le logo DU média ? Son nom (ou celui de son site) se lit dans l'image, ou elle mène à l'accueil
        $lu = $reduire($img->getAttribute('alt') . ' ' . $img->getAttribute('title') . ' ' . basename((string) parse_url($src, PHP_URL_PATH)));
        $sien = $accueil;
        foreach ($cles as $c) if (str_contains($lu, $c)) $sien = true;
        $ou = ($entete ? 'de l\'en-tête' : 'de la page') . ($quoi === 'article' ? ' de son article' : ' de son site');
        if ($sien) $ajouter($src, 'image « logo » ' . $ou, $entete ? 75 : 60);
        else $ajouter($src, 'image « logo » ' . $ou . ', sans lien certain avec le média', 40);
        if (++$n_images >= 8) break;
    }
    if ($quoi === 'site') {
        // l'icône du site : souvent un simple symbole, en dernier recours
        foreach ($x->query('//link[@rel]') as $lien) {
            $rel = strtolower((string) $lien->getAttribute('rel'));
            if (str_contains($rel, 'apple-touch-icon')) $ajouter((string) $lien->getAttribute('href'), 'icône de son site', 30);
        }
    }
    usort($l, fn($a, $b) => $b['poids'] <=> $a['poids']);
    return array_values($l);
}

/** L'hôte d'une adresse, sans « www. ». */
function logo_hote(string $url): string
{
    return preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
}

/** L'adresse d'un fichier de Wikimedia Commons, rendu en PNG de 1600 px de large (Commons dessine lui-même les SVG). */
function logo_commons(string $fichier): string
{
    $fichier = str_replace(' ', '_', trim(preg_replace('/^(File|Fichier|Image|Datei|Archivo):/i', '', $fichier)));
    return $fichier === '' ? '' : 'https://commons.wikimedia.org/wiki/Special:FilePath/' . rawurlencode($fichier) . '?width=1600';
}

/** Ramène une adresse de Wikimedia (page d'un fichier, fichier d'origine, vignette) à son rendu PNG ; les autres adresses reviennent telles quelles. */
function logo_adresse_propre(string $url): string
{
    $url = trim($url);
    $hote = logo_hote($url);
    $chemin = rawurldecode((string) parse_url($url, PHP_URL_PATH));
    if (preg_match('/(^|\.)wiki[mp]edia\.org$/', $hote)) {
        if (str_contains($chemin, 'Special:FilePath/')) return $url;
        if (preg_match('#/wiki/(?:File|Fichier|Image|Datei|Archivo):(.+)$#i', $chemin, $m)) return logo_commons($m[1]);
        if ($hote === 'upload.wikimedia.org' && preg_match('#/wikipedia/[a-z-]+/(?:thumb/)?[0-9a-f]/[0-9a-f]{2}/([^/]+)#', $chemin, $m)) return logo_commons($m[1]);
    }
    return $url;
}

/**
 * Le logo que Wikidata connaît au média (propriété P154), quand le site officiel de l'entrée (P856) est celui de la fiche.
 * Sans site connu, rien n'est retenu : un nom seul ne suffit pas (homonymes). Rend la liste des candidats (0 ou 1).
 */
function logo_wikidata(string $nom, string $site): array
{
    $hote = logo_hote($site);
    if ($hote === '' || trim($nom) === '' || $hote === 'localhost' || filter_var($hote, FILTER_VALIDATE_IP)) return [];     // une adresse de machine n'est le site officiel de personne
    $lire = function (array $params): ?array {
        $r = page_recuperer('https://www.wikidata.org/w/api.php?' . http_build_query($params + ['format' => 'json']), 4194304, ['agent' => LOGO_AGENT, 'tout' => true, 'entetes' => ['Accept: application/json']]);
        $d = $r['ok'] ? json_decode((string) $r['html'], true) : null;
        return is_array($d) ? $d : null;
    };
    $d = $lire(['action' => 'wbsearchentities', 'search' => $nom, 'language' => 'en', 'uselang' => 'en', 'type' => 'item', 'limit' => 7]);
    $ids = array_values(array_filter(array_map(fn($e) => (string) ($e['id'] ?? ''), (array) ($d['search'] ?? [])), fn($i) => (bool) preg_match('/^Q\d+$/', $i)));
    if (!$ids) return [];
    $d = $lire(['action' => 'wbgetentities', 'ids' => implode('|', $ids), 'props' => 'claims']);
    foreach ($ids as $id) {
        $claims = (array) ($d['entities'][$id]['claims'] ?? []);
        $sites = array_map(fn($c) => logo_hote((string) ($c['mainsnak']['datavalue']['value'] ?? '')), (array) ($claims['P856'] ?? []));
        $meme = false;
        foreach ($sites as $s) if ($s !== '' && ($s === $hote || str_ends_with($s, '.' . $hote) || str_ends_with($hote, '.' . $s))) $meme = true;
        if (!$meme) continue;
        foreach ((array) ($claims['P154'] ?? []) as $c) {
            $fichier = (string) ($c['mainsnak']['datavalue']['value'] ?? '');
            if ($fichier !== '') return [['adresse' => logo_commons($fichier), 'origine' => 'logo de l\'entrée Wikidata du média (' . $id . '), dont le site officiel est bien le sien', 'poids' => 95]];
        }
    }
    return [];
}

// ---------- L'IA : chercher une image quand Pupitre n'en a pas trouvé, puis PRODUIRE le logo ----------

/** Demande à l'IA, par une recherche sur le web, l'adresse d'images du logo. Rend [candidats, remarques, erreur]. */
function logo_ia_chercher(array $f, string $site, ?int $tache_id = null): array
{
    $demande = "Média dont il faut le logo :\n" . json_encode(array_filter(['nom' => $f['nom'], 'autres_noms' => lignes((string) ($f['autres_noms'] ?? '')), 'site' => $site, 'pays' => $f['pays_en'] ?? '', 'langue' => $f['langue'] ?? '']),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $r = ia_chercher('logo d\'un média (recherche)', ia_consignes('logo-media'), $demande, ['recherches' => 3, 'effort' => 'low'], $tache_id);
    if (!$r['ok']) return [[], '', $r['erreur']];
    $d = json_extraire($r['texte']);
    if ($d === null) return [[], '', 'La réponse de l\'IA n\'a pas pu être lue.'];
    $l = [];
    foreach (array_slice(is_array($d['logos'] ?? null) ? $d['logos'] : [], 0, 4) as $c) {
        $adresse = is_array($c) ? logo_adresse_propre((string) ($c['adresse'] ?? '')) : '';
        if ($adresse === '' || !adresse_valide($adresse) || !in_array($c['confiance'] ?? '', ['haute', 'moyenne'], true)) continue;
        $source = adresse_valide((string) ($c['source'] ?? '')) ? (string) $c['source'] : '';
        $l[] = ['adresse' => $adresse, 'origine' => 'image trouvée par l\'IA' . ($source !== '' ? ' sur ' . $source : ''), 'poids' => ($c['confiance'] ?? '') === 'haute' ? 55 : 45];
    }
    return [$l, trim((string) ($d['remarques'] ?? '')), ''];
}

/** Le nom du fichier d'un logo : celui du média, en minuscules, sans accent ni espace (« Le Monde » → « le-monde.png », « Colin's Column » → « colins-column.png »). */
function logo_nom_fichier(string $nom): string
{
    return (slug(str_replace(["'", '’', 'ʼ'], '', $nom), 60) ?: 'media') . '.png';
}

/**
 * Télécharge des images candidates, dans l'ordre, jusqu'à $max images utilisables. Pupitre ne les traite pas : il les
 * confie telles quelles à l'IA, dont le bac à sable n'a pas d'accès à Internet. Seule exception : un fichier vectoriel
 * (SVG) est dessiné en PNG quand ce serveur sait le faire, parce que le bac à sable n'a pas de quoi ; sinon il part tel quel.
 *
 * Rend [images (le candidat, plus 'octets', 'mime', 'largeur', 'hauteur', 'vectoriel'), écartées (adresse => raison)].
 */
function logo_sources_reunir(array $candidats, int $max, array &$vus): array
{
    $images = [];
    $ecartes = [];
    foreach ($candidats as $c) {
        if (count($images) >= $max) break;
        if (isset($vus[$c['adresse']])) continue;
        $vus[$c['adresse']] = true;
        [$octets, $mime, $erreur] = logo_recuperer($c['adresse']);
        if ($erreur !== '') { $ecartes[$c['adresse']] = $erreur; continue; }
        $vectoriel = false;
        if ($mime === 'image/svg+xml') {
            $png = logo_svg_en_png($octets);
            if ($png !== '') { $octets = $png; $mime = 'image/png'; $c['origine'] .= ' (fichier vectoriel, dessiné en PNG par Pupitre)'; }
            elseif (logo_svg_sur($octets) && strlen($octets) <= 400000) $vectoriel = true;
            else { $ecartes[$c['adresse']] = 'logo vectoriel (SVG) inutilisable'; continue; }
        } elseif (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
            $ecartes[$c['adresse']] = 'ce n\'est pas une image (' . $mime . ')';
            continue;
        }
        if (strlen($octets) > 3145728) { $ecartes[$c['adresse']] = 'image trop lourde (' . round(strlen($octets) / 1048576, 1) . ' Mo)'; continue; }
        $t = [0, 0];
        if (!$vectoriel) {
            $t = @getimagesizefromstring($octets);
            if (!$t) { $ecartes[$c['adresse']] = 'image illisible'; continue; }
            if ($t[0] < 48 || $t[1] < 12) { $ecartes[$c['adresse']] = 'image trop petite (' . $t[0] . ' × ' . $t[1] . ')'; continue; }
            if (max($t[0], $t[1]) > 7500) { $ecartes[$c['adresse']] = 'image trop grande (' . $t[0] . ' × ' . $t[1] . ')'; continue; }
        }
        $empreinte = md5($octets);
        if (isset($vus['#' . $empreinte])) continue;                     // la même image, vue à une autre adresse
        $vus['#' . $empreinte] = true;
        $images[] = $c + ['octets' => $octets, 'mime' => $mime, 'largeur' => (int) $t[0], 'hauteur' => (int) $t[1], 'vectoriel' => $vectoriel];
    }
    return [$images, $ecartes];
}

/** Les fichiers que le code de l'IA a écrits, par leur nom : [nom => identifiant du dernier fichier écrit sous ce nom]. */
function logo_ia_fichiers_nommes(array $ids): array
{
    $noms = [];
    foreach ($ids as $id) {
        $nom = (string) (ia_fichier_infos($id)['filename'] ?? '');
        if ($nom !== '') $noms[basename($nom)] = $id;
    }
    return $noms;
}

/**
 * Fait PRODUIRE le logo par l'IA : elle choisit, parmi les images déposées, celle qui est le logo du média, la traite
 * elle-même dans son bac à sable et rend le fichier fini (consignes « logo-generation »). Pupitre ne dessine rien : il
 * dépose les sources, reprend le fichier, le contrôle (logo_controler), puis le MONTRE à l'IA sur fond sombre : elle le
 * confirme ou le corrige, dans le même bac à sable. Trois échanges au plus. Tout ce qui a été déposé ou produit est
 * effacé de l'API à la fin, quoi qu'il arrive.
 *
 * Rend ['octets' (le PNG, '' si aucun), 'source' (l'image d'origine retenue, ou null), 'cadre', 'agrandissement',
 * 'raison' (le mot de l'IA), 'erreur' (une panne, à distinguer d'un refus motivé), 'remarques' => [phrases]].
 */
function logo_ia_generer(array $f, string $site, array $images, string $nom_fichier, ?int $tache_id = null): array
{
    $rendu = ['octets' => '', 'source' => null, 'cadre' => null, 'agrandissement' => 0.0, 'raison' => '', 'erreur' => '', 'remarques' => []];
    $a_effacer = [];
    try {
        // 1. les sources sont déposées dans l'API : l'IA les voit (bloc image) et les trouve dans son bac à sable (container_upload)
        $gardees = [];
        $lignes = [];
        $blocs = [];
        $panne = '';
        foreach ($images as $im) {
            $n = count($gardees) + 1;
            $nom = 'source-' . $n . '.' . ($im['vectoriel'] ? 'svg' : ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'][$im['mime']]);
            [$id, $erreur] = ia_fichier_deposer($im['octets'], $nom, $im['mime']);
            if ($id === '') { $panne = $erreur; continue; }
            $a_effacer[] = $id;
            $gardees[$n] = $im;
            $lignes[] = 'Source ' . $n . ' : fichier « ' . $nom . ' »' . ($im['vectoriel'] ? ', vectoriel (non montré)' : ', ' . $im['largeur'] . ' × ' . $im['hauteur'])
                . ' ; ' . $im['origine'] . ' ; adresse d\'origine : ' . $im['adresse'];
            $blocs[] = ia_bloc_texte('Source ' . $n . ' (« ' . $nom . ' ») :');
            if (!$im['vectoriel']) $blocs[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $im['mime'], 'data' => base64_encode($im['octets'])]];
            $blocs[] = ['type' => 'container_upload', 'file_id' => $id];
        }
        if (!$gardees) { $rendu['erreur'] = 'Les images n\'ont pas pu être confiées à l\'IA (' . $panne . ').'; return $rendu; }
        $demande = 'Média : ' . $f['nom'] . ($site !== '' ? "\nSite : " . $site : '') . "\nNom exact du fichier à produire : " . $nom_fichier
            . "\n\nImages trouvées pour son logo (" . count($gardees) . ") :\n" . implode("\n", $lignes);
        $contenu = array_merge([ia_bloc_texte($demande)], $blocs);
        $consignes = ia_consignes('logo-generation');

        // 2. production, puis regard de l'IA sur son fichier, puis une dernière correction s'il en faut une
        $suite = null;
        $bon = null;                                     // le dernier fichier qui a passé le contrôle
        $defauts = [];
        for ($tour = 1; $tour <= 3; $tour++) {
            $r = ia_executer('logo d\'un média (' . ($tour === 1 ? 'production' : 'vérification') . ')', $consignes, $contenu, ['effort' => 'medium'], $tache_id, $suite);
            $a_effacer = array_merge($a_effacer, $r['fichiers']);
            $d = $r['ok'] ? json_extraire($r['texte']) : null;
            if (!is_array($d)) {
                // une panne après un premier fichier bon : on garde ce fichier, que l'IA n'aura pas regardé
                if ($bon) { $rendu['remarques'][] = 'L\'IA n\'a pas pu regarder son fichier une seconde fois (' . ($r['erreur'] ?: 'réponse illisible') . ') : regardez-le de près.'; break; }
                $rendu['erreur'] = $r['erreur'] ?: 'La réponse de l\'IA n\'a pas pu être lue.';
                return $rendu;
            }
            if (empty($d['fichier'])) {                  // refus motivé : aucune source ne convient, ou l'IA renonce après avoir vu son fichier
                $rendu['raison'] = trim((string) ($d['raison'] ?? ''));
                return $rendu;
            }
            $neufs = logo_ia_fichiers_nommes($r['fichiers']);
            $defauts = [];
            $octets = '';
            if (isset($neufs[$nom_fichier])) {
                [$octets, $erreur] = ia_fichier_telecharger($neufs[$nom_fichier], 2097152);
                $c = $erreur === '' ? logo_controler($octets) : ['ok' => false, 'defauts' => ['le fichier n\'a pas pu être relu (' . $erreur . ')'], 'cadre' => null];
                if ($c['ok']) {
                    $boite = is_array($d['cadre'] ?? null) && count($d['cadre']) === 4 ? array_map('intval', array_values($d['cadre'])) : null;
                    if ($boite && !($boite[0] >= 0 && $boite[1] >= 0 && $boite[2] > 0 && $boite[3] > 0 && $boite[0] + $boite[2] <= LOGO_TOILE[0] && $boite[1] + $boite[3] <= LOGO_TOILE[1])) $boite = null;
                    $bon = ['octets' => $octets, 'd' => $d, 'cadre' => $c['cadre'] ?? ($boite ? array_merge($boite, LOGO_TOILE) : null)];
                } else {
                    $bon = null;
                    $defauts = $c['defauts'];
                }
            } elseif (!$bon) {
                $defauts[] = 'aucun fichier « ' . $nom_fichier . ' » n\'a été écrit à la racine de $OUTPUT_DIR';
            } else {
                $bon['d'] = $d + $bon['d'];              // l'IA confirme son fichier : sa dernière raison fait foi
            }
            if ($bon && !$defauts && $tour >= 2) break;  // contrôlé par Pupitre, et regardé (ou corrigé après regard) par l'IA
            if ($tour === 3) break;

            // l'échange suivant : l'IA regarde son fichier sur fond sombre, et lit ce que le contrôle a relevé
            $apercu = $octets !== '' ? logo_apercu($octets) : '';
            if ($apercu === '' && isset($neufs['apercu.png'])) {
                [$apercu] = ia_fichier_telecharger($neufs['apercu.png'], 2097152);
                if (!logo_png_lire($apercu)) $apercu = '';
            }
            if ($bon && $apercu === '') { $rendu['remarques'][] = 'L\'IA n\'a pas pu regarder son fichier (pas d\'aperçu) : regardez-le de près.'; break; }
            $contenu = [];
            if ($apercu !== '') $contenu[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => 'image/png', 'data' => base64_encode($apercu)]];
            $contenu[] = ia_bloc_texte(
                ($apercu !== '' ? 'Voici ton fichier « ' . $nom_fichier . ' » posé sur le fond sombre du site, tel que le visiteur le verra.' : 'Ton fichier n\'a pas pu être montré.')
                . ($defauts ? "\n\nLe contrôle du programme a relevé :\n- " . implode("\n- ", $defauts) : "\n\nLe contrôle du programme (format, transparence, blanc, cadrage) est passé.")
                . "\n\nRegarde-le : est-ce bien le logo de " . $f['nom'] . ', entier, net, lisible, sans reste de fond ni tache, sans creux bouché ni lettre mangée ?'
                . ($defauts ? '' : "\n- S'il est bon : ne réécris rien, et rends le même bloc JSON final.")
                . "\n- " . ($defauts ? 'Corrige ce que le contrôle a relevé, et tout autre défaut que tu vois' : 'S\'il a un défaut que tu peux corriger : corrige-le')
                . ', réécris les deux fichiers à la racine de $OUTPUT_DIR, sous les mêmes noms, et rends le bloc JSON final.'
                . "\n- Si aucune source ne permet un logo convenable : rends le bloc JSON avec « fichier » à null, et dis pourquoi."
            );
            $suite = ['messages' => $r['messages'], 'conteneur' => $r['conteneur']];
        }
        if (!$bon) {
            $rendu['erreur'] = 'Le fichier rendu par l\'IA n\'est pas au format attendu (' . implode(' ; ', $defauts ?: ['fichier absent']) . ').';
            return $rendu;
        }
        $rendu['octets'] = $bon['octets'];
        $rendu['cadre'] = $bon['cadre'];
        $rendu['source'] = $gardees[(int) ($bon['d']['source'] ?? 0)] ?? (count($gardees) === 1 ? $gardees[1] : null);
        $rendu['agrandissement'] = (float) ($bon['d']['agrandissement'] ?? 0);
        $rendu['raison'] = trim((string) ($bon['d']['raison'] ?? ''));
        return $rendu;
    } finally {
        foreach (array_unique($a_effacer) as $id) ia_fichier_supprimer($id);
    }
}

// ---------- La recherche complète, pour une fiche ----------

/**
 * Cherche le logo d'un média, le fait produire par l'IA et le rattache à sa fiche, à valider. Rien n'est fait si la
 * fiche a déjà un logo (sauf $remplacer : le logo proposé et pas encore validé est alors remplacé).
 * Rend ['ok' => un logo a été rattaché, 'message' => ce qui s'est passé, en clair, 'media_id'].
 */
function logo_media_chercher(int $fiche_id, ?int $tache_id = null, bool $remplacer = false): array
{
    $f = fiche_lire($fiche_id);
    if (!$f) return ['ok' => false, 'message' => 'Fiche introuvable.', 'media_id' => null];
    if (!ia_configuree()) return ['ok' => false, 'message' => 'Le logo d\'un média est produit par l\'IA, qui n\'est pas configurée (ANTHROPIC_API_KEY dans pupitre/.env) : déposez le logo à la main dans la médiathèque.', 'media_id' => null];
    $ancien = $f['logo_id'] ? bd_ligne('SELECT * FROM medias WHERE id = ?', [(int) $f['logo_id']]) : null;
    if ($ancien && !($remplacer && ($ancien['origine'] ?? '') === LOGO_ORIGINE && (int) $ancien['droits_valides'] !== 1)) {
        return ['ok' => false, 'message' => $f['nom'] . ' a déjà un logo.', 'media_id' => (int) $f['logo_id']];
    }
    $avancer = function (int $p, string $m) use ($tache_id) { if ($tache_id) tache_avancer($tache_id, $p, $m); };

    // le site du média : celui de la fiche, sinon celui de son dernier article
    $article = (string) bd_valeur("SELECT lien FROM articles WHERE media_id = ? AND lien <> '' ORDER BY date_article DESC, id DESC LIMIT 1", [$fiche_id]);
    $site = trim((string) $f['site']);
    if ($site === '' && $article !== '' && parse_url($article, PHP_URL_HOST)) $site = parse_url($article, PHP_URL_SCHEME) . '://' . parse_url($article, PHP_URL_HOST);

    // a. retrouver le logo : ce que Pupitre relève lui-même (Wikidata, le site du média, son dernier article)
    $avancer(10, $f['nom'] . ' : lecture de son site');
    $candidats = logo_wikidata($f['nom'], $site);
    if ($site !== '') {
        $p = page_recuperer($site, 3145728, ['agent' => LOGO_AGENT]);
        if ($p['ok']) $candidats = array_merge($candidats, logo_candidats_page($p['html'], $p['url'], 'site', (string) $f['nom']));
    }
    if ($article !== '') {
        $p = page_recuperer($article, 3145728, ['agent' => LOGO_AGENT]);
        if ($p['ok']) $candidats = array_merge($candidats, logo_candidats_page($p['html'], $p['url'], 'article', (string) $f['nom']));
    }
    usort($candidats, fn($a, $b) => $b['poids'] <=> $a['poids']);
    $remarques = [];
    $vus = [];
    [$images, $ecartes] = logo_sources_reunir($candidats, 4, $vus);

    // b. rien de téléchargeable : l'IA cherche une image sur le web
    $cherche = false;
    $chercher = function () use (&$ecartes, &$vus, &$remarques, &$cherche, $f, $site, $tache_id, $avancer): array {
        $cherche = true;
        $avancer(30, $f['nom'] . ' : recherche de son logo sur le web par l\'IA');
        [$trouves, $remarque, $erreur] = logo_ia_chercher($f, $site, $tache_id);
        if ($erreur !== '') $remarques[] = 'Recherche par l\'IA : ' . $erreur;
        if ($remarque !== '') $remarques[] = $remarque;
        [$neuves, $autres] = logo_sources_reunir($trouves, 3, $vus);
        $ecartes += $autres;
        return $neuves;
    };
    if (!$images) $images = $chercher();

    // c. traiter : l'IA choisit la bonne image et produit elle-même le fichier ; si aucune ne convient, une recherche sur le web, puis un second essai
    $nom_fichier = logo_nom_fichier((string) $f['nom']);
    $g = null;
    $raison = '';
    if ($images) {
        $avancer(50, $f['nom'] . ' : production du logo par l\'IA');
        $g = logo_ia_generer($f, $site, $images, $nom_fichier, $tache_id);
        if ($g['octets'] === '' && $g['erreur'] === '' && !$cherche) {
            $raison = $g['raison'];
            $neuves = $chercher();
            if ($neuves) {
                $avancer(70, $f['nom'] . ' : production du logo par l\'IA, second essai');
                $g = logo_ia_generer($f, $site, $neuves, $nom_fichier, $tache_id);
            }
        }
        if ($g['erreur'] !== '') $remarques[] = $g['erreur'];
        if ($g['raison'] !== '') $raison = $g['raison'];
        $remarques = array_merge($remarques, $g['remarques']);
    }

    $detail_ecartes = '';
    if ($ecartes) {
        $lignes = [];
        foreach (array_slice($ecartes, 0, 4, true) as $adresse => $pourquoi) $lignes[] = couper(preg_replace('#^https?://#', '', $adresse), 70) . ' : ' . $pourquoi;
        $detail_ecartes = ' Images écartées : ' . implode(' ; ', $lignes) . '.';
    }
    if (!$g || $g['octets'] === '') {
        $message = 'Aucun logo n\'a été produit pour ' . $f['nom'] . ' : le site continue d\'écrire son nom.'
            . ($raison !== '' ? ' ' . $raison : '') . (!$images ? ' Aucune image de son logo n\'a été trouvée.' : '')
            . ($site === '' ? ' Sa fiche n\'a pas de site : renseignez-le, puis relancez la recherche.' : '') . $detail_ecartes
            . ($remarques ? ' ' . implode(' ', $remarques) : '') . ' Vous pouvez déposer son logo à la main (médiathèque, puis champ « Logo » de la fiche).';
        journaliser('modification', 'fiche', $fiche_id, $f['nom'] . ' : recherche de son logo, sans résultat', null, ['detail' => couper($message, 900)]);
        return ['ok' => false, 'message' => $message, 'media_id' => null];
    }

    // d. le fichier rendu par l'IA entre tel quel dans la médiathèque, droits à confirmer, et se rattache à la fiche
    $avancer(90, $f['nom'] . ' : enregistrement du logo');
    if ($ancien) {                                       // le logo proposé qu'il remplace laisse sa place, et son nom de fichier
        objet_enregistrer('annuaire', $fiche_id, ['logo_id' => null], 'fiche', $f['nom']);
        if (!media_emplois((int) $ancien['id'])) media_supprimer((int) $ancien['id']);
    }
    $dossier = dossier(STOCKAGE . '/medias');
    $base = pathinfo($nom_fichier, PATHINFO_FILENAME);
    for ($i = 1; is_file($dossier . '/' . $nom_fichier) || bd_valeur('SELECT id FROM medias WHERE fichier = ? LIMIT 1', [$nom_fichier]); $i++) $nom_fichier = $base . '-' . ($i + 1) . '.png';
    if (file_put_contents($dossier . '/' . $nom_fichier, $g['octets']) === false) return ['ok' => false, 'message' => 'Le logo n\'a pas pu être rangé (droits du dossier stockage/medias).', 'media_id' => null];
    @chmod($dossier . '/' . $nom_fichier, 0644);
    $origine = $g['source'] ? $g['source']['origine'] . '. Image d\'origine : ' . $g['source']['adresse'] . ' .' : 'image choisie par l\'IA parmi : ' . implode(' , ', array_column($images, 'adresse')) . ' .';
    $media_id = (int) objet_enregistrer('medias', null, [
        'type' => 'image', 'fichier' => $nom_fichier, 'nom_origine' => $nom_fichier,
        'titre' => mb_substr('Logo de ' . $f['nom'], 0, 255), 'mime' => 'image/png', 'taille' => strlen($g['octets']),
        'largeur' => LOGO_TOILE[0], 'hauteur' => LOGO_TOILE[1], 'alt_en' => mb_substr((string) $f['nom'], 0, 500),
        'droits' => couper('Logo produit par l\'IA le ' . date('d/m/Y') . ', à partir de : ' . $origine . ' Fichier rendu par l\'IA (blanc sur fond transparent, 800 × 450), contrôlé mais non retouché par Pupitre. À valider sur la fiche du média.', 1000),
        'droits_valides' => 0, 'origine' => LOGO_ORIGINE, 'cadre' => $g['cadre'] ? implode(',', $g['cadre']) : null,
    ], 'media', 'Logo de ' . $f['nom']);
    $GLOBALS['medias_perimes'] = true;
    objet_enregistrer('annuaire', $fiche_id, ['logo_id' => $media_id], 'fiche', $f['nom']);
    $GLOBALS['notifications_perimees'] = true;
    $message = 'Logo produit par l\'IA pour ' . $f['nom'] . ($g['source'] ? ' (' . $g['source']['origine'] . ')' : '') . ', à valider sur sa fiche : tant qu\'il ne l\'est pas, le site écrit son nom.'
        . ($raison !== '' ? ' ' . $raison : '') . ($g['agrandissement'] > 3 ? ' L\'image d\'origine était petite : vérifiez sa netteté.' : '') . ($remarques ? ' ' . implode(' ', $remarques) : '');
    return ['ok' => true, 'message' => $message, 'media_id' => $media_id];
}

/** La recherche du logo d'une fiche est-elle possible et utile ? Un média, sans logo, et une IA configurée : c'est elle qui produit le fichier. */
function logo_media_cherchable(?array $f): bool
{
    return $f && $f['categorie'] === 'media' && empty($f['logo_id']) && ia_configuree() && bd_colonne_existe('medias', 'origine');
}

/**
 * Demande la recherche du logo d'un média qui vient d'entrer dans l'annuaire : une tâche de fond, sauf s'il y en a
 * déjà une en attente pour lui. Rend l'identifiant de la tâche, ou 0 si rien n'est à faire.
 */
function logo_media_demander(int $fiche_id): int
{
    if (!logo_media_cherchable(fiche_lire($fiche_id))) return 0;
    foreach (bd_lignes("SELECT charge FROM taches WHERE type = 'logo_media' AND statut IN ('en_attente', 'en_cours')") as $t) {
        if (in_array($fiche_id, array_map('intval', (array) (json_decode((string) $t['charge'], true)['fiches'] ?? [])), true)) return 0;
    }
    return tache_creer('logo_media', ['fiches' => [$fiche_id]]);
}

/** Tâche de fond : chercher le logo de fiches. Charge : fiches (identifiants), remplacer (le logo proposé, pas encore validé). */
function logo_media_tache(array $t): string
{
    $ids = array_values(array_filter(array_map('intval', (array) ($t['charge']['fiches'] ?? []))));
    if (!$ids) return 'Aucune fiche à traiter.';
    $messages = [];
    foreach ($ids as $i => $id) {
        tache_avancer((int) $t['id'], (int) (5 + 90 * $i / count($ids)), 'Recherche du logo (' . ($i + 1) . ' sur ' . count($ids) . ')');
        $r = logo_media_chercher($id, count($ids) === 1 ? (int) $t['id'] : null, !empty($t['charge']['remplacer']));
        $messages[] = $r['message'];
    }
    return couper(implode(' ', $messages), 480);
}

/** Valide le logo proposé d'une fiche : il peut paraître sur le site. */
function logo_valider(int $fiche_id): bool
{
    $f = fiche_lire($fiche_id);
    $m = $f && $f['logo_id'] ? bd_ligne('SELECT * FROM medias WHERE id = ?', [(int) $f['logo_id']]) : null;
    if (!$m || (int) $m['droits_valides'] === 1) return false;
    objet_enregistrer('medias', (int) $m['id'], ['droits_valides' => 1], 'media', media_nom($m));
    $GLOBALS['medias_perimes'] = $GLOBALS['notifications_perimees'] = $GLOBALS['donnees_modifiees'] = true;
    return true;
}

/** Refuse le logo proposé d'une fiche : il est détaché, et retiré de la médiathèque s'il ne sert nulle part ailleurs. */
function logo_refuser(int $fiche_id): bool
{
    $f = fiche_lire($fiche_id);
    $m = $f && $f['logo_id'] ? bd_ligne('SELECT * FROM medias WHERE id = ?', [(int) $f['logo_id']]) : null;
    if (!$m) return false;
    objet_enregistrer('annuaire', $fiche_id, ['logo_id' => null], 'fiche', $f['nom']);
    if (($m['origine'] ?? '') === LOGO_ORIGINE && !media_emplois((int) $m['id'])) media_supprimer((int) $m['id']);
    $GLOBALS['medias_perimes'] = $GLOBALS['notifications_perimees'] = true;
    return true;
}

/** Les logos proposés qui attendent une validation : [['id' (fiche), 'nom', 'media_id'], …]. */
function logos_a_valider(): array
{
    if (!bd_colonne_existe('medias', 'origine')) return [];
    return bd_lignes("SELECT a.id, a.nom, m.id AS media_id FROM annuaire a JOIN medias m ON m.id = a.logo_id WHERE m.origine = ? AND m.droits_valides = 0 ORDER BY m.id DESC", [LOGO_ORIGINE]);
}

// ---------- Les logos posés dans le site, dans assets/presse/logos_media/ ----------

/**
 * Inscrit dans la médiathèque les logos posés dans assets/presse/logos_media/ et rattache chacun au média dont il porte
 * le nom (« le-monde.png » → « Le Monde », « colins-column.png » → « Colin's Column » : par le nom ou un autre nom de la fiche, sans tenir compte de la ponctuation). Un média qui a déjà un logo le garde ;
 * un fichier qui ne correspond à aucun média reste où il est, sans rien. Ces logos sont fournis par l'équipe : ils sont
 * tenus pour validés. Rend ['medias' => [id inscrits], 'fiches' => [id fiche => id média rattaché], 'sans' => [fichiers sans média]].
 */
function logos_dossier_rattacher(): array
{
    $r = ['medias' => [], 'fiches' => [], 'sans' => []];
    $racine = site_racine();
    if ($racine === '' || !is_dir($racine . '/' . LOGOS_DOSSIER)) return $r;
    // un nom et un fichier se reconnaissent à leurs lettres et à leurs chiffres seuls : « Colin's Column » et « colins-column.png »,
    // « concerti.de » et « concerti-de.png »
    $cle_de = fn(string $nom): string => str_replace(' ', '', normaliser($nom));
    $fiches = [];                                        // nom réduit à ses lettres et chiffres => fiche
    foreach (bd_lignes("SELECT id, nom, autres_noms, logo_id FROM annuaire WHERE categorie = 'media' ORDER BY id") as $f) {
        foreach (array_merge([$f['nom']], lignes((string) ($f['autres_noms'] ?? ''))) as $nom) {
            $cle = $cle_de($nom);
            if ($cle !== '') $fiches[$cle] ??= $f;
        }
    }
    $avec_cadre = bd_colonne_existe('medias', 'cadre');
    foreach (glob($racine . '/' . LOGOS_DOSSIER . '/*.{png,PNG,webp,svg}', GLOB_BRACE) ?: [] as $fichier) {
        $chemin = LOGOS_DOSSIER . '/' . basename($fichier);
        $f = $fiches[$cle_de(pathinfo($fichier, PATHINFO_FILENAME))] ?? null;
        if (!$f) { $r['sans'][] = basename($fichier); continue; }
        $id = (int) bd_valeur('SELECT id FROM medias WHERE chemin_site = ? ORDER BY id LIMIT 1', [$chemin]);
        if (!$id) {
            $svg = strtolower(pathinfo($fichier, PATHINFO_EXTENSION)) === 'svg';
            $t = $svg ? null : @getimagesize($fichier);
            $cadre = $svg ? null : (logo_cadre_fichier($fichier) ?? logo_cadre_releve($chemin));
            $id = bd_inserer('medias', [
                'type' => 'image', 'chemin_site' => $chemin, 'nom_origine' => basename($fichier), 'titre' => mb_substr('Logo de ' . $f['nom'], 0, 255),
                'mime' => $svg ? 'image/svg+xml' : (string) ($t['mime'] ?? 'image/png'), 'taille' => (int) filesize($fichier),
                'largeur' => $t[0] ?? null, 'hauteur' => $t[1] ?? null, 'alt_en' => mb_substr((string) $f['nom'], 0, 500), 'droits_valides' => 1,
            ] + ($avec_cadre ? ['cadre' => $cadre ? implode(',', $cadre) : ($svg || logo_gd() ? '-' : null)] : []));   // sans GD ni relevé : à recalculer plus tard
            $r['medias'][] = $id;
        }
        if (empty($f['logo_id']) && !isset($r['fiches'][(int) $f['id']])) {
            bd_modifier('annuaire', ['logo_id' => $id], ['id' => (int) $f['id']]);
            $r['fiches'][(int) $f['id']] = $id;
        }
    }
    if ($r['medias'] || $r['fiches']) $GLOBALS['medias_perimes'] = $GLOBALS['donnees_modifiees'] = true;
    return $r;
}
