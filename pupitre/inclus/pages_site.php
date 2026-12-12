<?php
/**
 * Pages de texte du site : mentions légales, confidentialité, crédits.
 *
 * Chaque page se rédige dans Pupitre (Site internet › Pages légales), une fois par langue du site, en texte
 * simple : pas de HTML à écrire. À la publication, Pupitre convertit ce texte et l'écrit dans la page, entre les
 * repères « PAGE-…-STATIQUE » (inclus/site/repli.php), un bloc [data-langue-bloc] par langue rédigée ;
 * js/contenu.js n'affiche que celui de la langue du visiteur.
 *
 * LA MISE EN FORME, ligne à ligne :
 *   ## Titre                    un intertitre ;
 *   une ligne vide              sépare deux paragraphes ; un simple retour à la ligne reste un retour à la ligne ;
 *   - élément                   une liste à puces ;
 *   Intitulé :: texte           une ligne « intitulé / texte » (les lignes qui suivent, sans « :: », continuent le texte) ;
 *   [texte](adresse)            un lien : https://…, mailto:…, tel:…, ou une page du site (credits.html, ./#contact) ;
 *   une adresse https://… ou une adresse e-mail écrite seule devient un lien d'elle-même ;
 *   *italique*, **gras** ;
 *   ==passage==                 un passage « à compléter », affiché en couleur d'alerte sur le site ;
 *   {{date}}                    la date de la dernière mise en ligne du site, écrite dans la langue du texte (11/12/2026) :
 *                               celle de la dernière publication, que « Publier » pose d'elle-même à chaque fois
 *                               (inclus/publication.php). Rien à tenir à la main.
 * Un paragraphe qui commence par « Dernière mise à jour » (ou « Last updated ») est composé en petit, comme une mention.
 *
 * Rien d'autre ne passe : le texte est échappé, une balise saisie s'affiche telle quelle, une adresse d'une autre
 * forme (javascript:…) ne devient pas un lien.
 */

defined('PUPITRE') or exit;

/** Les pages de texte : clé => nom, fichier du site, repère de sa zone, clé du libellé de son titre. */
const PAGES_SITE = [
    'mentions' => ['nom' => 'Mentions légales', 'fichier' => 'mentions-legales.html', 'zone' => 'PAGE-MENTIONS'],
    'confidentialite' => ['nom' => 'Confidentialité', 'fichier' => 'confidentialite.html', 'zone' => 'PAGE-CONFIDENTIALITE'],
    'credits' => ['nom' => 'Crédits', 'fichier' => 'credits.html', 'zone' => 'PAGE-CREDITS'],
];

/** La table existe-t-elle ? (Avant la migration 020, la publication doit rester possible : les pages restent telles quelles.) */
function pages_site_pretes(): bool
{
    static $ok = null;
    if ($ok !== true) $ok = bd_table_existe('pages_textes');
    return $ok;
}

/** Les textes enregistrés : [page][langue] => ligne (texte, modifie_le, modifie_par). */
function pages_site_lire(): array
{
    $t = [];
    if (!pages_site_pretes()) return $t;
    foreach (bd_lignes('SELECT * FROM pages_textes') as $l) $t[$l['page']][$l['langue']] = $l;
    return $t;
}

/** Langues dans lesquelles une page se rédige : celles que le site propose, le français d'abord s'il en est. */
function pages_site_langues(): array
{
    $codes = [];
    foreach (langues_toutes() as $code => $l) {
        if ($l['active'] || $l['reference']) $codes[] = (string) $code;
    }
    usort($codes, fn($a, $b) => ($a !== 'fr') <=> ($b !== 'fr'));
    return $codes;
}

/** Pour la publication : page => [langue => texte], sans les textes vides. */
function export_pages(): array
{
    $e = [];
    foreach (pages_site_lire() as $page => $langues) {
        if (!isset(PAGES_SITE[$page])) continue;
        foreach ($langues as $langue => $l) {
            if (trim((string) $l['texte']) !== '') $e[$page][$langue] = (string) $l['texte'];
        }
    }
    return $e;
}

/**
 * Enregistre les textes reçus d'une page : [langue => texte]. Rend le nombre de langues dont le texte change.
 * Un texte vidé retire la page de cette langue (le site montre alors une autre langue).
 */
function page_site_enregistrer(string $cle, array $recus): int
{
    if (!isset(PAGES_SITE[$cle])) throw new InvalidArgumentException('Page inconnue.');
    $avant = pages_site_lire()[$cle] ?? [];
    $c = compte();
    $n = 0;
    foreach (pages_site_langues() as $langue) {
        if (!array_key_exists($langue, $recus)) continue;
        $neuf = mb_substr(trim(str_replace(["\r\n", "\r"], "\n", (string) $recus[$langue])), 0, 60000);
        $ancien = (string) ($avant[$langue]['texte'] ?? '');
        if ($ancien === $neuf) continue;
        bd_requete('INSERT INTO pages_textes (page, langue, texte, modifie_le, modifie_par) VALUES (?, ?, ?, NOW(), ?)
                    ON DUPLICATE KEY UPDATE texte = VALUES(texte), modifie_le = VALUES(modifie_le), modifie_par = VALUES(modifie_par)',
            [$cle, $langue, $neuf, $c['nom'] ?? 'ligne de commande']);
        journaliser('modification', 'page', null, PAGES_SITE[$cle]['nom'] . ' (' . strtoupper($langue) . ')', ['texte' => $ancien], ['texte' => $neuf]);
        $n++;
    }
    if ($n) $GLOBALS['donnees_modifiees'] = true;
    return $n;
}

/** Nombre de passages « à compléter » (==…==) d'un texte. */
function page_texte_a_completer(string $texte): int
{
    return (int) preg_match_all('/==(?=\S)(.+?)==/u', $texte);
}

// ---------- Du texte simple au HTML ----------

/** Le signe qui, dans un texte, appelle la date de la dernière mise en ligne du site. */
const PAGE_DATE = '{{date}}';

/**
 * La date de la dernière mise en ligne, telle qu'elle s'écrit dans la page : « 11 December 2026 », « 11 décembre 2026 ».
 * $jour : AAAA-MM-JJ (à défaut : aujourd'hui). La balise porte la langue et le jour : la publication la retrouve et la
 * remet à sa propre date (publication_dater()).
 */
function page_date_html(string $langue, string $jour = ''): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $jour, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        $jour = date('Y-m-d');
        $m = [$jour, date('Y'), date('m'), date('d')];
    }
    $langue = $langue !== '' ? $langue : 'en';
    return '<time data-maj="' . site_attribut($langue) . '" datetime="' . $jour . '">'
        . site_jour((int) $m[3], $langue) . ' ' . site_mois((int) $m[2], $langue) . ' ' . $m[1] . '</time>';
}

/** Une adresse de lien acceptée : https, mailto, tel, ou une page du site (avec ou sans ancre). */
function page_texte_adresse(string $u): bool
{
    if ($u === '') return false;
    return (bool) preg_match('#^(https?://[^\s<>"\']+|mailto:[^\s<>"\'@]+@[^\s<>"\'@]+|tel:\+?[0-9().-]+|(\./)?[a-z0-9-]*(\.html)?(\#[a-z0-9-]+)?)$#i', $u);
}

/** Le texte d'une ligne, prêt pour le HTML : échappé, typographié, liens, italique, gras, passages à compléter. */
function page_texte_ligne(string $s): string
{
    $s = site_typo(str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], trim($s)));
    $s = str_replace(["\x02", "\x03"], '', $s);
    // un lien produit est mis de côté en entier : les passes suivantes ne le relisent pas (pas de lien dans un lien)
    $gardes = [];
    $garder = function (string $html) use (&$gardes): string {
        $gardes[] = $html;
        return "\x02" . (count($gardes) - 1) . "\x03";
    };
    $styles = fn(string $t): string => preg_replace(
        ['/==(?=\S)(.+?)==/u', '/\*\*(?=\S)([^*]+)\*\*/u', '/\*(?=\S)([^*]+)\*/u'],
        ['<mark class="a-completer">$1</mark>', '<strong>$1</strong>', '<i>$1</i>'],
        $t
    );
    $lien = fn(string $adresse, string $texte): string => $garder('<a href="' . str_replace('"', '&quot;', $adresse) . '">' . $texte . '</a>');
    // [texte](adresse)
    $s = preg_replace_callback('/\[([^\]\n]+)\]\(([^)\s]+)\)/u', function (array $m) use ($lien, $styles) {
        return page_texte_adresse(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')) ? $lien($m[2], $styles($m[1])) : $m[1];
    }, $s);
    // une adresse écrite seule (le point ou la virgule qui la suit n'en fait pas partie)
    $s = preg_replace_callback('#(?<![\w/])https?://[^\s<>"\x02\x03]+#u', function (array $m) use ($lien) {
        $adresse = rtrim($m[0], '.,;:!?)»');
        return $lien($adresse, preg_replace('#^https?://(www\.)?|/$#', '', $adresse)) . substr($m[0], strlen($adresse));
    }, $s);
    $s = preg_replace_callback('/(?<![\w.+:-])[\w.+-]+@[\w-]+(?:\.[\w-]+)+/u', function (array $m) use ($lien) {
        return $lien('mailto:' . $m[0], $m[0]);
    }, $s);
    $s = $styles($s);
    $s = preg_replace_callback('/\x02(\d+)\x03/', fn(array $m) => $gardes[(int) $m[1]] ?? '', $s);
    return str_replace(INSECABLE, '&nbsp;', $s);
}

/**
 * Le HTML d'un texte : une liste de lignes (titres, paragraphes, listes, lignes « intitulé / texte »).
 * $langue, $jour : pour {{date}}, la langue du texte et le jour de la dernière mise en ligne (AAAA-MM-JJ).
 */
function page_texte_html(string $texte, string $langue = '', string $jour = ''): array
{
    if (str_contains($texte, PAGE_DATE)) {
        // le signe est mis de côté le temps de la conversion (un caractère que rien ne touche), puis la date prend sa place
        $date = page_date_html($langue, $jour);
        return array_map(fn(string $l): string => str_replace("\x04", $date, $l), page_texte_html(str_replace(["\x04", PAGE_DATE], ['', "\x04"], $texte)));
    }
    $html = [];
    $segments = [];
    $vider = function () use (&$segments, &$html) {
        foreach ($segments as $s) {
            if ($s['type'] === 'p') {
                $mention = preg_match('/^(Dernière mise à jour|Last updated?)\b/iu', $s['lignes'][0]) ? ' class="legal__maj"' : '';
                $html[] = '<p' . $mention . '>' . implode('<br>', array_map('page_texte_ligne', $s['lignes'])) . '</p>';
            } elseif ($s['type'] === 'ul') {
                $html[] = '<ul>';
                foreach ($s['elements'] as $e) $html[] = '  <li>' . implode('<br>', array_map('page_texte_ligne', $e)) . '</li>';
                $html[] = '</ul>';
            } else {
                $html[] = '<dl>';
                foreach ($s['elements'] as [$intitule, $lignes]) {
                    $html[] = '  <dt>' . page_texte_ligne($intitule) . '</dt>';
                    $html[] = '  <dd>' . implode('<br>', array_map('page_texte_ligne', $lignes)) . '</dd>';
                }
                $html[] = '</dl>';
            }
        }
        $segments = [];
    };
    foreach (preg_split('/\R/u', str_replace("\t", ' ', $texte)) as $l) {
        $l = trim($l);
        $n = count($segments) - 1;
        if ($l === '') { $vider(); continue; }
        if (preg_match('/^#{1,3}\s+(\S.*)$/u', $l, $m)) {
            $vider();
            $html[] = '<h2>' . page_texte_ligne($m[1]) . '</h2>';
        } elseif (preg_match('/^[-–•]\s+(\S.*)$/u', $l, $m)) {
            if ($n >= 0 && $segments[$n]['type'] === 'ul') $segments[$n]['elements'][] = [$m[1]];
            else $segments[] = ['type' => 'ul', 'elements' => [[$m[1]]]];
        } elseif (preg_match('/^(\S.*?)\s+::(?:\s+(.*))?$/u', $l, $m)) {
            $entree = [$m[1], isset($m[2]) && trim($m[2]) !== '' ? [trim($m[2])] : []];
            if ($n >= 0 && $segments[$n]['type'] === 'dl') $segments[$n]['elements'][] = $entree;
            else $segments[] = ['type' => 'dl', 'elements' => [$entree]];
        } elseif ($n >= 0 && $segments[$n]['type'] === 'ul') {
            $segments[$n]['elements'][count($segments[$n]['elements']) - 1][] = $l;
        } elseif ($n >= 0 && $segments[$n]['type'] === 'dl') {
            $segments[$n]['elements'][count($segments[$n]['elements']) - 1][1][] = $l;
        } elseif ($n >= 0 && $segments[$n]['type'] === 'p') {
            $segments[$n]['lignes'][] = $l;
        } else {
            $segments[] = ['type' => 'p', 'lignes' => [$l]];
        }
    }
    $vider();
    return $html;
}

/**
 * Les zones des pages de texte : repère => lignes de HTML, un bloc par langue rédigée, dans l'ordre des langues du
 * site ; seul celui de $langue est affiché (à défaut : le premier). Une page sans aucun texte n'a pas de zone :
 * elle reste telle qu'elle est dans le site. $jour : le jour de la dernière mise en ligne (AAAA-MM-JJ), pour {{date}}.
 */
function repli_pages(array $pages, array $site, string $langue, string $jour = ''): array
{
    $codes = array_map(fn($l) => (string) $l['code'], (array) ($site['langues']['liste'] ?? []));
    $z = [];
    foreach (PAGES_SITE as $cle => $p) {
        $textes = [];
        foreach ($codes as $code) {
            if (trim((string) ($pages[$cle][$code] ?? '')) !== '') $textes[$code] = (string) $pages[$cle][$code];
        }
        if (!$textes) continue;
        $affichee = isset($textes[$langue]) ? $langue : array_key_first($textes);
        $lignes = [];
        foreach ($textes as $code => $texte) {
            $code = site_attribut($code);
            $lignes[] = '<div class="legal" data-langue-bloc="' . $code . '" lang="' . $code . '"' . ($code === $affichee ? '' : ' hidden') . '>';
            foreach (page_texte_html($texte, (string) $code, $jour) as $l) $lignes[] = '  ' . $l;
            $lignes[] = '</div>';
        }
        $z[$p['zone']] = $lignes;
    }
    return $z;
}
