<?php
/**
 * Veille : les SOURCES SUIVIES (30/11/2026). Au-delà des flux d'actualités et de la recherche de l'IA
 * (inclus/veille.php), l'équipe suit des sources choisies une à une, relevées par les tâches de fond à la
 * fréquence voulue :
 *   flux      un flux RSS ou Atom (un média, une salle, un orchestre) : chaque entrée nouvelle est signalée,
 *             filtrée par des mots-clés si l'on en donne ;
 *   page      une page à surveiller (une rubrique, une page d'auteur, l'agenda d'une salle) : au premier relevé
 *             Pupitre prend ses repères ; ensuite, tout lien nouveau dont le texte ou l'adresse porte un mot-clé
 *             (par défaut le nom de l'artiste) est lu et signalé ;
 *   adresse   une adresse annoncée (un article à paraître) : interrogée jusqu'à ce qu'elle existe vraiment ;
 *             alors un signalement, une alerte « action », un mail si on l'a demandé, et la source se ferme.
 *
 * Garde-fous : les règles de la lecture d'un article (adresse_sure : rien vers le réseau interne, 3 Mo, délais,
 * agent déclaré « Pupitre »), des requêtes conditionnelles (If-None-Match / If-Modified-Since), un repli en cas
 * d'échecs répétés (l'intervalle double à chaque échec, jusqu'à 24 h), au plus SOURCES_PAR_TOUR sources et
 * SOURCE_BUDGET secondes par tour, SOURCE_LECTURES_MAX pages liées lues par relevé. Aucun script n'est exécuté :
 * une page qui ne se dessine que par JavaScript reste illisible, et son état le dit.
 */

defined('PUPITRE') or exit;

const TYPES_SOURCE_VEILLE = ['flux' => 'Flux RSS ou Atom', 'page' => 'Page à surveiller', 'adresse' => 'Adresse annoncée'];
const FREQUENCES_SOURCE_VEILLE = [60 => 'Toutes les heures', 180 => 'Toutes les trois heures', 1440 => 'Une fois par jour'];
const SOURCES_VEILLE_MAX = 30;
const SOURCES_PAR_TOUR = 12;
const SOURCE_BUDGET = 50;            // secondes par tour de relevé
const SOURCE_LIENS_MAX = 400;        // adresses d'une page gardées dans l'instantané
const SOURCE_LECTURES_MAX = 5;       // pages liées lues par relevé d'une page suivie
const SOURCE_AGENT = 'Pupitre/1.0 (veille)';

function veille_sources_pretes(): bool
{
    return bd_table_existe('veille_sources');
}

function veille_sources_lister(): array
{
    if (!veille_sources_pretes()) return [];
    return bd_lignes('SELECT s.*, c.nom AS prevenir_nom FROM veille_sources s LEFT JOIN comptes c ON c.id = s.prevenir ORDER BY s.actif DESC, s.type, s.libelle, s.id');
}

function veille_source_lire(int $id): ?array
{
    return $id && veille_sources_pretes() ? bd_ligne('SELECT * FROM veille_sources WHERE id = ?', [$id]) : null;
}

/** Les mots-clés d'une source : les siens ; à défaut le nom de l'artiste pour une page ; rien pour un flux (tout est signalé). */
function veille_source_mots(array $s): array
{
    $l = array_values(array_filter(array_map('trim', preg_split('/[\n,;]+/', (string) $s['mots_cles']) ?: [])));
    if (!$l && $s['type'] !== 'flux') $l = array_values(array_filter([trim((string) reglage('artiste_nom'))]));
    return $l;
}

/** Un des mots est-il dans le texte (sans accents ni majuscules) ? Sans mot : oui. */
function veille_mot_present(array $mots, string $texte): bool
{
    if (!$mots) return true;
    $t = normaliser($texte);
    foreach ($mots as $m) if ($m !== '' && str_contains($t, normaliser($m))) return true;
    return false;
}

/** Résout une adresse relative par rapport à la page qui la porte. Rend '' pour ce qui n'est pas une page (ancre, mail…). */
function adresse_absolue(string $href, string $base): string
{
    $href = trim($href);
    if ($href === '' || $href[0] === '#' || preg_match('/^(javascript|mailto|tel|data|sms):/i', $href)) return '';
    if (preg_match('#^https?://#i', $href)) return $href;
    $b = parse_url($base);
    if (!$b || empty($b['scheme']) || empty($b['host'])) return '';
    $racine = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
    if (str_starts_with($href, '//')) return $b['scheme'] . ':' . $href;
    if ($href[0] === '/') return $racine . $href;
    $chemin = $b['path'] ?? '/';
    if ($href[0] === '?') return $racine . $chemin . $href;
    $dossier = substr($chemin, 0, (int) strrpos($chemin, '/') + 1);
    $parties = [];
    foreach (explode('/', $dossier . $href) as $x) {
        if ($x === '..') array_pop($parties);
        elseif ($x !== '.' && $x !== '') $parties[] = $x;
    }
    return $racine . '/' . implode('/', $parties) . (str_ends_with($href, '/') ? '/' : '');
}

/** Les liens d'une page : [[adresse absolue, texte], …], dédoublonnés sur leur forme canonique, au plus SOURCE_LIENS_MAX. */
function veille_page_liens(string $html, string $base): array
{
    if (trim($html) === '') return [];
    $doc = new DOMDocument();
    $precedent = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($precedent);
    $vus = [];
    $l = [];
    foreach ($doc->getElementsByTagName('a') as $a) {
        $u = adresse_absolue((string) $a->getAttribute('href'), $base);
        if ($u === '') continue;
        $u = preg_replace('/#.*$/', '', $u);
        $cle = adresse_canon($u);
        if ($cle === '' || isset($vus[$cle])) continue;
        $vus[$cle] = true;
        $texte = trim(preg_replace('/\s+/u', ' ', $a->textContent));
        if ($texte === '') $texte = trim((string) $a->getAttribute('title')) ?: trim((string) $a->getAttribute('aria-label'));
        $l[] = [$u, mb_substr($texte, 0, 300)];
        if (count($l) >= SOURCE_LIENS_MAX) break;
    }
    return $l;
}

/**
 * Lit un flux RSS 2.0, RSS 1.0 (RDF) ou Atom : [[titre, lien, paru_le, site, extrait, identifiant, auteur], …].
 * Un flux illisible rend une liste vide. (veille_flux_lire, dans veille.php, ne lit que le RSS 2.0 de l'agrégateur.)
 */
function veille_flux_lire_tous(string $xml): array
{
    if (trim($xml) === '') return [];
    $precedent = libxml_use_internal_errors(true);
    $doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
    libxml_clear_errors();
    libxml_use_internal_errors($precedent);
    if (!$doc) return [];
    $texte = fn($x) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $x), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $date = fn($x) => ($t = strtotime(trim((string) $x))) ? date('Y-m-d', $t) : '';
    $l = [];
    $nom = $doc->getName();
    if ($nom === 'rss' && isset($doc->channel)) {
        $site = $texte($doc->channel->title);
        foreach ($doc->channel->item as $i) {
            $dc = $i->children('http://purl.org/dc/elements/1.1/');
            $contenu = $i->children('http://purl.org/rss/1.0/modules/content/');
            $l[] = ['titre' => $texte($i->title), 'lien' => trim((string) $i->link), 'paru_le' => $date($i->pubDate) ?: $date($dc->date ?? ''), 'site' => $site,
                'extrait' => mb_substr($texte((string) $i->description !== '' ? $i->description : ($contenu->encoded ?? '')), 0, 600), 'identifiant' => trim((string) $i->guid),
                'auteur' => $texte((string) $i->author !== '' ? $i->author : ($dc->creator ?? ''))];
        }
    } elseif ($nom === 'feed') {                                    // Atom
        $site = $texte($doc->title);
        foreach ($doc->entry as $e) {
            $lien = '';
            foreach ($e->link as $lk) {
                $rel = (string) $lk['rel'];
                if ($rel === '' || $rel === 'alternate') { $lien = (string) $lk['href']; break; }
            }
            if ($lien === '' && isset($e->link[0])) $lien = (string) $e->link[0]['href'];
            $l[] = ['titre' => $texte($e->title), 'lien' => trim($lien), 'paru_le' => $date($e->published) ?: $date($e->updated), 'site' => $site,
                'extrait' => mb_substr($texte((string) $e->summary !== '' ? $e->summary : $e->content), 0, 600), 'identifiant' => trim((string) $e->id),
                'auteur' => $texte($e->author->name ?? '')];
        }
    } elseif ($nom === 'RDF') {                                     // RSS 1.0
        $rss = $doc->children('http://purl.org/rss/1.0/');
        $site = $texte($rss->channel->title ?? '');
        foreach ($rss->item as $i) {
            $dc = $i->children('http://purl.org/dc/elements/1.1/');
            $l[] = ['titre' => $texte($i->title), 'lien' => trim((string) $i->link), 'paru_le' => $date($dc->date ?? ''), 'site' => $site,
                'extrait' => mb_substr($texte($i->description), 0, 600), 'identifiant' => trim((string) ($i->attributes('http://www.w3.org/1999/02/22-rdf-syntax-ns#')->about ?? '')), 'auteur' => $texte($dc->creator ?? '')];
        }
    }
    return array_values(array_filter($l, fn($x) => $x['lien'] !== '' && $x['titre'] !== ''));
}

/**
 * Découvre ce qu'est une adresse : un flux (la page elle-même, ou le flux qu'elle annonce dans ses balises
 * <link rel="alternate">), une page à surveiller, ou une adresse qui ne répond pas encore (à annoncer).
 * Rend ['type', 'adresse' (celle à suivre), 'titre', 'note', 'erreur'] ; type '' si rien n'est possible.
 */
function veille_source_decouvrir(string $url): array
{
    $r = page_recuperer($url, 3145728, ['agent' => SOURCE_AGENT, 'entetes' => ['Accept: text/html,application/xhtml+xml;q=0.9,application/rss+xml;q=0.9,application/atom+xml;q=0.9,application/xml;q=0.8,*/*;q=0.5']]);
    if (!$r['ok']) {
        if (in_array($r['http'], [404, 410], true) || $r['http'] >= 500) {
            return ['type' => 'adresse', 'adresse' => $url, 'titre' => '', 'erreur' => '', 'note' => 'Cette adresse ne répond pas encore (' . $r['http'] . ') : elle sera surveillée jusqu\'à ce qu\'elle paraisse.'];
        }
        return ['type' => '', 'adresse' => $url, 'titre' => '', 'erreur' => $r['erreur'], 'note' => ''];
    }
    $corps = ltrim($r['html']);
    if (preg_match('/^(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*<(rss|feed|rdf:RDF)\b/s', $corps)) {
        $items = veille_flux_lire_tous($corps);
        return ['type' => 'flux', 'adresse' => $r['url'], 'titre' => $items[0]['site'] ?? '', 'erreur' => '', 'note' => pluriel(count($items), 'entrée lue', 'entrées lues') . ' dans le flux.'];
    }
    $meta = page_analyser($corps, $r['url']);
    $titre = $meta['media'] !== '' ? $meta['media'] : $meta['titre'];
    if (preg_match_all('/<link\b[^>]*>/i', $corps, $m)) {
        foreach ($m[0] as $balise) {
            if (!preg_match('/rel=["\']?alternate["\']?/i', $balise) || !preg_match('/type=["\']?application\/(rss|atom)\+xml["\']?/i', $balise) || !preg_match('/href=["\']([^"\']+)["\']/i', $balise, $h)) continue;
            $flux = adresse_absolue(html_entity_decode($h[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $r['url']);
            if ($flux !== '' && !is_string(adresse_sure($flux))) return ['type' => 'flux', 'adresse' => $flux, 'titre' => $titre, 'erreur' => '', 'note' => 'Cette page annonce un flux : c\'est lui qui sera suivi.'];
        }
    }
    return ['type' => 'page', 'adresse' => $r['url'], 'titre' => $titre, 'erreur' => '', 'note' => 'Pas de flux annoncé : la page est surveillée, ses nouveaux liens seront signalés.'];
}

/**
 * Ajoute une source. $d : adresse, type (vide : découvert), libelle, mots_cles, frequence, echeance, prevenir (vrai : le
 * compte connecté). Rend [identifiant, note] ou [null, erreur].
 */
function veille_source_ajouter(array $d): array
{
    if (!veille_sources_pretes()) return [null, 'La base n\'est pas à niveau.'];
    if ((int) bd_valeur('SELECT COUNT(*) FROM veille_sources') >= SOURCES_VEILLE_MAX) return [null, SOURCES_VEILLE_MAX . ' sources au plus : retirez-en une avant d\'en ajouter.'];
    $adresse = trim((string) ($d['adresse'] ?? ''));
    if (!preg_match('#^https?://[^\s<>"]+$#i', $adresse)) return [null, 'L\'adresse doit être complète : https://…'];
    $sure = adresse_sure($adresse);
    if (is_string($sure)) return [null, $sure];
    $type = (string) ($d['type'] ?? '');
    $note = '';
    if (!isset(TYPES_SOURCE_VEILLE[$type])) {
        $dec = veille_source_decouvrir($adresse);
        if ($dec['type'] === '') return [null, $dec['erreur'] !== '' ? $dec['erreur'] : 'Cette adresse ne se laisse pas lire.'];
        $type = $dec['type'];
        $adresse = $dec['adresse'];
        $note = $dec['note'];
        if (trim((string) ($d['libelle'] ?? '')) === '' && $dec['titre'] !== '') $d['libelle'] = $dec['titre'];
    }
    if (bd_valeur('SELECT id FROM veille_sources WHERE adresse = ?', [$adresse])) return [null, 'Cette source est déjà suivie.'];
    $frequence = (int) ($d['frequence'] ?? 180);
    if (!isset(FREQUENCES_SOURCE_VEILLE[$frequence])) $frequence = 180;
    $echeance = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($d['echeance'] ?? '')) ? $d['echeance'] : null;
    $c = compte();
    $libelle = trim((string) ($d['libelle'] ?? ''));
    if ($libelle === '') $libelle = preg_replace('/^www\./', '', (string) parse_url($adresse, PHP_URL_HOST));
    $id = bd_inserer('veille_sources', [
        'type' => $type,
        'adresse' => mb_substr($adresse, 0, 1000),
        'libelle' => mb_substr($libelle, 0, 190),
        'mots_cles' => trim((string) ($d['mots_cles'] ?? '')) !== '' ? mb_substr(trim((string) $d['mots_cles']), 0, 2000) : null,
        'frequence' => $frequence,
        'actif' => 1,
        'echeance' => $type === 'adresse' ? $echeance : null,
        'prevenir' => !empty($d['prevenir']) && $c ? (int) $c['id'] : null,
        'prochain_releve' => date('Y-m-d H:i:s'),
        'cree_par' => $c['id'] ?? null,
    ]);
    journaliser('creation', 'veille_source', $id, 'Source suivie : ' . couper($libelle, 80) . ' · ' . couper($adresse, 120), null, ['type' => $type, 'frequence' => $frequence]);
    return [$id, $note];
}

/** Suspend ou reprend une source. Une adresse annoncée qui a paru, reprise, est surveillée de nouveau. */
function veille_source_basculer(array $s): void
{
    $actif = $s['actif'] ? 0 : 1;
    $maj = ['actif' => $actif];
    if ($actif) { $maj['echecs'] = 0; $maj['prochain_releve'] = date('Y-m-d H:i:s'); if ($s['type'] === 'adresse') { $maj['parue_le'] = null; $maj['vue_le'] = null; } }
    bd_modifier('veille_sources', $maj, ['id' => $s['id']]);
    journaliser('statut', 'veille_source', (int) $s['id'], couper($s['libelle'] ?: $s['adresse'], 100), ['actif' => (int) $s['actif']], ['actif' => $actif]);
    $GLOBALS['donnees_modifiees'] = true;
}

function veille_source_supprimer(array $s): void
{
    bd_requete('DELETE FROM veille_sources WHERE id = ?', [$s['id']]);
    journaliser('suppression', 'veille_source', (int) $s['id'], couper($s['libelle'] ?: $s['adresse'], 100), ['adresse' => $s['adresse'], 'type' => $s['type']], null);
    $GLOBALS['donnees_modifiees'] = true;
}

/** Relève une source, quel que soit son échéancier. Rend [nouveaux signalements, état]. La source est mise à jour. */
function veille_source_relever(array $s): array
{
    $maj = ['dernier_releve' => date('Y-m-d H:i:s')];
    $nouveaux = 0;
    try {
        if ($s['type'] === 'flux') [$nouveaux, $etat, $maj] = veille_relever_flux($s, $maj);
        elseif ($s['type'] === 'page') [$nouveaux, $etat, $maj] = veille_relever_page($s, $maj);
        else [$nouveaux, $etat, $maj] = veille_relever_adresse($s, $maj);
    } catch (Throwable $e) {
        $etat = 'Erreur : ' . $e->getMessage();
        $maj['echecs'] = (int) $s['echecs'] + 1;
        journal_fichier('erreurs', 'veille, source ' . $s['id'] . ' : ' . $e->getMessage());
    }
    $maj['dernier_etat'] = mb_substr($etat, 0, 190);
    $echecs = (int) ($maj['echecs'] ?? $s['echecs']);
    // repli : l'intervalle double à chaque échec de suite, jusqu'à 24 h
    $intervalle = min(1440, (int) $s['frequence'] * (2 ** min(4, $echecs)));
    if (!array_key_exists('actif', $maj) || $maj['actif']) $maj['prochain_releve'] = date('Y-m-d H:i:s', time() + $intervalle * 60);
    if ($nouveaux) $maj['signalements'] = (int) $s['signalements'] + $nouveaux;
    bd_modifier('veille_sources', $maj, ['id' => $s['id']]);
    if ($nouveaux) $GLOBALS['donnees_modifiees'] = true;
    return [$nouveaux, $etat];
}

/** Les en-têtes d'une requête conditionnelle, d'après le dernier relevé. */
function veille_source_conditions(array $s, array $entetes = []): array
{
    if ($s['etag'] !== '') $entetes[] = 'If-None-Match: ' . $s['etag'];
    if ($s['modifie'] !== '') $entetes[] = 'If-Modified-Since: ' . $s['modifie'];
    return $entetes;
}

function veille_relever_flux(array $s, array $maj): array
{
    $r = page_recuperer($s['adresse'], 3145728, ['agent' => SOURCE_AGENT, 'entetes' => veille_source_conditions($s, ['Accept: application/rss+xml, application/atom+xml, application/xml;q=0.9, text/html;q=0.7, */*;q=0.5'])]);
    if (!empty($r['inchangee'])) { $maj['echecs'] = 0; return [0, 'Inchangé depuis le dernier relevé (304)', $maj]; }
    if (!$r['ok']) { $maj['echecs'] = (int) $s['echecs'] + 1; return [0, $r['erreur'] . ($r['http'] ? ' (' . $r['http'] . ')' : ''), $maj]; }
    $maj['echecs'] = 0;
    $maj['etag'] = mb_substr((string) ($r['etag'] ?? ''), 0, 190);
    $maj['modifie'] = mb_substr((string) ($r['modifie'] ?? ''), 0, 80);
    $items = veille_flux_lire_tous($r['html']);
    if (!$items) return [0, 'Flux lu, aucune entrée (ou format inconnu)', $maj];
    $mots = veille_source_mots($s);
    $n = 0;
    foreach ($items as $x) {
        if (!veille_mot_present($mots, $x['titre'] . ' ' . $x['extrait'])) continue;
        if (veille_noter(['source' => 'flux', 'nature' => 'presse', 'requete' => $s['libelle'], 'site' => $x['site'] !== '' ? $x['site'] : $s['libelle']] + $x)) $n++;
    }
    return [$n, pluriel(count($items), 'entrée lue', 'entrées lues') . ($n ? ', ' . pluriel($n, 'nouveau signalement', 'nouveaux signalements') : ', rien de nouveau'), $maj];
}

function veille_relever_page(array $s, array $maj): array
{
    $r = page_recuperer($s['adresse'], 3145728, ['agent' => SOURCE_AGENT, 'entetes' => veille_source_conditions($s)]);
    if (!empty($r['inchangee'])) { $maj['echecs'] = 0; return [0, 'Inchangée depuis le dernier relevé (304)', $maj]; }
    if (!$r['ok']) { $maj['echecs'] = (int) $s['echecs'] + 1; return [0, $r['erreur'] . ($r['http'] ? ' (' . $r['http'] . ')' : ''), $maj]; }
    $maj['echecs'] = 0;
    $maj['etag'] = mb_substr((string) ($r['etag'] ?? ''), 0, 190);
    $maj['modifie'] = mb_substr((string) ($r['modifie'] ?? ''), 0, 80);
    $liens = veille_page_liens($r['html'], $r['url']);
    $canons = array_map(fn($x) => adresse_canon($x[0]), $liens);
    $maj['empreinte'] = sha1(implode("\n", $canons));
    $anciens = json_decode((string) $s['liens_vus'], true);
    $premier = !is_array($anciens);
    $vus = $premier ? [] : array_fill_keys($anciens, true);
    $mots = veille_source_mots($s);
    $nouveaux = 0;
    $n = 0;
    $lus = 0;
    foreach ($liens as $k => [$u, $texte]) {
        if (isset($vus[$canons[$k]])) continue;
        $nouveaux++;
        if ($premier) continue;                                                   // premier relevé : on prend ses repères, rien n'est signalé
        if (!veille_mot_present($mots, $texte . ' ' . $u)) continue;
        if (bd_valeur('SELECT id FROM veille WHERE empreinte = ?', [veille_empreinte($u)])) continue;
        $meta = ['titre' => $texte, 'media' => $s['libelle'], 'auteur' => '', 'date' => '', 'langue' => '', 'description' => ''];
        if ($lus < SOURCE_LECTURES_MAX) {
            $lus++;
            $p = page_recuperer($u, 2097152, ['agent' => SOURCE_AGENT]);
            if ($p['ok']) $meta = array_merge($meta, array_filter(page_analyser($p['html'], $p['url']), fn($v) => is_string($v) && $v !== ''));
        }
        if (veille_noter(['source' => 'page', 'nature' => 'web', 'lien' => $u, 'titre' => $meta['titre'] !== '' ? $meta['titre'] : ($texte !== '' ? $texte : $u), 'site' => $meta['media'] !== '' ? $meta['media'] : $s['libelle'],
            'auteur' => $meta['auteur'], 'paru_le' => substr((string) $meta['date'], 0, 10), 'langue' => $meta['langue'], 'extrait' => $meta['description'], 'requete' => $s['libelle']])) $n++;
    }
    // l'instantané : les adresses de la page, puis celles déjà connues, dans la limite
    $maj['liens_vus'] = json_encode(array_slice(array_values(array_unique(array_merge($canons, $premier ? [] : $anciens))), 0, SOURCE_LIENS_MAX * 2), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($premier) return [0, pluriel(count($liens), 'lien repéré', 'liens repérés') . ' : repères pris, les nouveautés seront signalées désormais', $maj];
    return [$n, pluriel($nouveaux, 'lien nouveau', 'liens nouveaux') . ($n ? ', ' . pluriel($n, 'signalement', 'signalements') : ($nouveaux ? ', aucun ne cite ' . implode(', ', $mots ?: ['les mots-clés']) : '')), $maj];
}

function veille_relever_adresse(array $s, array $maj): array
{
    $r = page_recuperer($s['adresse'], 3145728, ['agent' => SOURCE_AGENT]);
    if (!$r['ok']) {
        $attendu = in_array($r['http'], [0, 404, 410], true) || $r['http'] >= 500;      // « pas encore là » n'est pas une panne
        $maj['echecs'] = $attendu ? 0 : (int) $s['echecs'] + 1;
        return [0, $attendu ? 'Pas encore en ligne (' . ($r['http'] ?: 'pas de réponse') . ')' : $r['erreur'] . ' (' . $r['http'] . ')', $maj];
    }
    $meta = page_analyser($r['html'], $r['url']);
    if ($meta['titre'] === '' || (mb_strlen((string) $meta['texte']) < 400 && $meta['description'] === '')) {
        $maj['echecs'] = 0;
        return [0, 'Une page répond, mais presque vide : on attend encore', $maj];
    }
    $maj['echecs'] = 0;
    $artiste = array_values(array_filter([trim((string) reglage('artiste_nom'))]));
    $id = veille_noter(['source' => 'page', 'nature' => 'presse', 'lien' => $r['url'], 'titre' => $meta['titre'], 'site' => $meta['media'] !== '' ? $meta['media'] : $s['libelle'], 'auteur' => $meta['auteur'],
        'paru_le' => substr((string) $meta['date'], 0, 10) ?: date('Y-m-d'), 'langue' => $meta['langue'], 'extrait' => $meta['description'], 'requete' => $s['libelle'],
        'mention' => veille_mot_present($artiste, $meta['titre'] . ' ' . $meta['texte']) ? 'cite' : 'a_verifier']);
    $maj['parue_le'] = date('Y-m-d H:i:s');
    $maj['actif'] = 0;
    journaliser('creation', 'veille_source', (int) $s['id'], 'Adresse annoncée parue : ' . couper($meta['titre'], 120), null, ['adresse' => $r['url']]);
    veille_source_prevenir($s, $meta['titre'], $r['url']);
    return [$id ? 1 : 0, 'Parue le ' . date_fr(date('Y-m-d')) . ($id ? ', signalée' : ' (déjà dans la veille)'), $maj];
}

/** Le mail promis quand une adresse annoncée paraît. */
function veille_source_prevenir(array $s, string $titre, string $url): void
{
    if (empty($s['prevenir'])) return;
    $c = bd_ligne('SELECT * FROM comptes WHERE id = ?', [(int) $s['prevenir']]);
    if (!$c || empty($c['email']) || empty($c['actif'])) return;
    $texte = "L'adresse annoncée que vous suiviez dans la veille vient de paraître.\n\n" . ($titre !== '' ? $titre . "\n" : '') . $url . "\n\nLe signalement est dans la veille de Pupitre, à lire.";
    envoyer_mail((string) $c['email'], (string) ($c['nom'] ?? ''), 'Veille : l\'article attendu est paru', $texte, ['titre' => 'Un article attendu est paru', 'bouton' => ['Ouvrir la veille', adresse_pupitre() . '/index.php?page=veille#sources']]);
}

/** Les sources dont le relevé est dû, les plus anciennes d'abord. */
function veille_sources_dues(int $max = SOURCES_PAR_TOUR): array
{
    if (!veille_sources_pretes()) return [];
    return bd_lignes('SELECT * FROM veille_sources WHERE actif = 1 AND (prochain_releve IS NULL OR prochain_releve <= ?) ORDER BY prochain_releve, id LIMIT ' . (int) $max, [date('Y-m-d H:i:s')]);
}

/** Travaux réguliers : une tâche de relevé est déposée quand des sources sont dues et qu'aucune n'attend déjà. Rend le nombre de sources dues. */
function veille_sources_lancer(): int
{
    $dues = veille_sources_dues();
    if (!$dues) return 0;
    if (!bd_valeur("SELECT id FROM taches WHERE type = 'veille_sources' AND statut IN ('en_attente', 'en_cours')")) tache_creer('veille_sources', ['sources' => count($dues)]);
    return count($dues);
}

/** Tâche de fond : relève les sources dues (ou la seule source de la charge, tout de suite). */
function veille_sources_tache(array $t): string
{
    $une = (int) ($t['charge']['source'] ?? 0);
    $sources = $une ? array_filter([veille_source_lire($une)]) : veille_sources_dues();
    if (!$sources) return $une ? 'Source introuvable.' : 'Aucune source à relever.';
    $debut = time();
    $faites = $total = 0;
    $lignes = [];
    foreach ($sources as $i => $s) {
        if (time() - $debut > SOURCE_BUDGET) break;
        if (!empty($t['id'])) tache_avancer((int) $t['id'], (int) (10 + 80 * $i / max(1, count($sources))), couper($s['libelle'] ?: $s['adresse'], 60));
        [$n, $etat] = veille_source_relever($s);
        $faites++;
        $total += $n;
        $lignes[] = ($s['libelle'] ?: couper($s['adresse'], 40)) . ' : ' . $etat;
    }
    if ($total) journaliser('creation', 'veille', null, 'Sources suivies : ' . pluriel($total, 'nouveau signalement', 'nouveaux signalements'), null, ['sources' => $faites]);
    return pluriel($faites, 'source relevée', 'sources relevées') . ($total ? ', ' . pluriel($total, 'nouveau signalement', 'nouveaux signalements') : ', rien de nouveau') . '. ' . implode(' · ', array_slice($lignes, 0, 6));
}
