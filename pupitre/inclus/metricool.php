<?php
/**
 * Metricool : la plateforme qui publie sur les réseaux de l'artiste et en mesure les résultats.
 *
 * Pupitre y lit ce qui a été publié (par lui ou autrement) et ce que chaque publication a donné :
 * portée, impressions, réactions, commentaires, partages, enregistrements, clics, vues. Tout est
 * rangé dans `posts_sociaux`, une ligne par publication et par marque ; rien n'est estimé.
 *
 * Deux marques se règlent (écran Réglages) : celle des vrais comptes de l'artiste, et une marque de
 * comptes de test. Un seul mode est actif à la fois (« reel » ou « test ») : toute lecture et, demain,
 * tout envoi passent par la marque du mode actif. Basculer ne touche à aucune donnée : les
 * publications relevées restent attachées à leur marque.
 *
 * Accès : METRICOOL_JETON (le jeton d'API du compte, en-tête X-Mc-Auth) et METRICOOL_UTILISATEUR
 * (l'identifiant du compte, paramètre userId) dans pupitre/.env. Le jeton ne sort jamais dans un
 * journal ni dans un message. API : https://app.metricool.com/api (swagger.json du même hôte).
 *
 * Une publication « vient de Pupitre » quand une action de communication de Pupitre lui correspond :
 * même adresse, même référence, ou même réseau, même jour et un texte qui ressemble.
 *
 * Le contrôle de la parution des publications programmées (publications_controler(), plus bas) vérifie tout seul, auprès
 * de Metricool (calendrier des posts programmés, puis publications parues des comptes), que la bonne publication a paru :
 * il remplit la date de publication, l'adresse, et alerte si c'est KO.
 */

defined('PUPITRE') or exit;

const METRICOOL_API = 'https://app.metricool.com/api';

/**
 * Ce que l'API sait rendre, réseau par réseau : [chemin, nature, canal de Pupitre].
 * Les mesures d'une publication changent pendant des semaines : chaque relevé relit toute la période.
 */
const METRICOOL_RELEVES = [
    ['/v2/analytics/posts/instagram', 'instagram', 'post'],
    ['/v2/analytics/reels/instagram', 'instagram', 'reel'],
    ['/v2/analytics/posts/facebook', 'facebook', 'post'],
    ['/v2/analytics/reels/facebook', 'facebook', 'reel'],
    ['/v2/analytics/posts/linkedin', 'linkedin', 'post'],
    ['/v2/analytics/posts/tiktok', 'tiktok', 'video'],
    ['/v2/analytics/posts/twitter', 'x', 'post'],
    ['/v2/analytics/posts/threads', 'threads', 'post'],
    ['/v2/analytics/posts/bluesky', 'bluesky', 'post'],
];
/** Champ de la marque (réponse de l'API) qui dit qu'un réseau y est connecté : réseau => champ. */
const METRICOOL_CONNEXIONS = ['instagram' => 'instagram', 'facebook' => 'facebook', 'linkedin' => 'linkedinCompany', 'tiktok' => 'tiktok', 'x' => 'twitter', 'threads' => 'threads', 'bluesky' => 'bluesky', 'youtube' => 'youtube'];
const RESEAUX_SOCIAUX = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'x' => 'X', 'threads' => 'Threads', 'bluesky' => 'Bluesky'];
const THEMES_POST = ['' => 'Non classé', 'annonce' => 'Annonce de concert', 'retour' => 'Retour de concert', 'presse' => 'Presse', 'album' => 'Album', 'coulisses' => 'Coulisses', 'personnel' => 'Personnel', 'autre' => 'Autre'];

function metricool_configure(): bool
{
    return env('METRICOOL_JETON') !== '' && env('METRICOOL_UTILISATEUR') !== '';
}

/** Le mode actif : « reel » (les comptes de l'artiste) ou « test » (les comptes de test). */
function metricool_mode(): string
{
    return reglage('metricool_mode') === 'test' ? 'test' : 'reel';
}

/** La marque d'un mode (par défaut : celle du mode actif) : ['id' => identifiant ou '', 'nom' => …, 'mode' => …]. */
function metricool_marque(?string $mode = null): array
{
    $mode = $mode ?? metricool_mode();
    $cle = $mode === 'test' ? 'metricool_marque_test' : 'metricool_marque_reelle';
    return ['id' => preg_replace('/\D/', '', reglage($cle)), 'nom' => reglage($cle . '_nom'), 'mode' => $mode];
}

/**
 * Appelle l'API. $marque : l'identifiant de la marque (blogId) ; null : aucune (liste des marques).
 * Rend [données, erreur] : les données décodées (le contenu de « data » quand la réponse en a un), ou
 * null et un message lisible. Ni le jeton, ni la réponse brute ne sont journalisés.
 */
function metricool_appeler(string $chemin, array $params = [], ?string $marque = null, string $methode = 'GET', ?array $corps = null): array
{
    if (!metricool_configure()) return [null, 'Metricool n\'est pas configuré : METRICOOL_JETON et METRICOOL_UTILISATEUR dans pupitre/.env.'];
    $params = ['userId' => env('METRICOOL_UTILISATEUR')] + ($marque !== null && $marque !== '' ? ['blogId' => $marque] : []) + $params;
    $ch = curl_init(rtrim(env('METRICOOL_URL', METRICOOL_API), '/') . $chemin . '?' . http_build_query($params));
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['X-Mc-Auth: ' . env('METRICOOL_JETON'), 'Accept: application/json', 'Content-Type: application/json'],
        CURLOPT_TIMEOUT => 40,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_CUSTOMREQUEST => $methode,
    ];
    if ($corps !== null) $options[CURLOPT_POSTFIELDS] = json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    curl_setopt_array($ch, $options);
    $reponse = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $souci = curl_errno($ch);
    curl_close($ch);
    if ($souci !== 0 || !is_string($reponse)) return [null, 'Metricool ne répond pas (réseau, cURL ' . $souci . ').'];
    if ($code === 401 || $code === 403) return [null, 'Metricool refuse l\'accès (' . $code . ') : vérifiez le jeton, l\'identifiant du compte et que la marque lui appartient.'];
    if ($code === 404) return [null, 'Metricool ne connaît pas cette ressource pour cette marque (404).'];
    if ($code === 429) return [null, 'Metricool limite le nombre d\'appels : réessayez dans quelques minutes.'];
    if ($code < 200 || $code >= 300) return [null, 'Metricool a répondu par une erreur (' . $code . ').'];
    $d = json_decode($reponse, true);
    if (!is_array($d)) return [null, 'Metricool a répondu dans un format que Pupitre ne lit pas ici.'];
    return [array_key_exists('data', $d) && (is_array($d['data']) || $d['data'] === null) ? ($d['data'] ?? []) : $d, ''];
}

/** Les marques du compte : [[id, nom, réseaux connectés], …]. Rend [marques, erreur]. */
function metricool_marques(): array
{
    [$d, $erreur] = metricool_appeler('/admin/simpleProfiles');
    if ($d === null) return [[], $erreur];
    $marques = [];
    foreach ($d as $m) {
        if (!is_array($m) || empty($m['id'])) continue;
        $reseaux = [];
        foreach (METRICOOL_CONNEXIONS as $reseau => $champ) if (!empty($m[$champ])) $reseaux[] = $reseau;
        $marques[] = ['id' => (string) $m['id'], 'nom' => trim((string) ($m['label'] ?? '')) ?: ('Marque ' . $m['id']), 'reseaux' => $reseaux];
    }
    usort($marques, fn($a, $b) => strcasecmp($a['nom'], $b['nom']));
    return [$marques, ''];
}

/**
 * Une date rendue par l'API ({dateTime, timezone}, une chaîne ISO, ou un horodatage) : « AAAA-MM-JJ HH:MM:SS », heure de l'installation.
 * Une heure locale accompagnée de son fuseau (« 2026-12-04T10:00:00 », « Asia/Singapore ») est convertie dans le fuseau de Pupitre ;
 * sans fuseau, ou avec une chaîne qui porte son propre décalage (« …Z », « …+01:00 »), c'est l'instant qui compte.
 */
function metricool_date($v): ?string
{
    $fuseau = null;
    if (is_array($v)) {
        $fuseau = isset($v['timezone']) && is_string($v['timezone']) && in_array($v['timezone'], timezone_identifiers_list(), true) ? $v['timezone'] : null;
        $v = $v['dateTime'] ?? null;
    }
    if ($v === null || $v === '') return null;
    if (is_numeric($v)) {
        $t = (int) ($v > 20000000000 ? $v / 1000 : $v);
    } else {
        try {
            $t = (new DateTimeImmutable((string) $v, new DateTimeZone($fuseau ?? date_default_timezone_get())))->getTimestamp();
        } catch (Throwable $e) {
            $t = strtotime((string) $v);
        }
    }
    return $t ? date('Y-m-d H:i:s', $t) : null;
}

/**
 * Ramène une publication, telle qu'un réseau la décrit, aux colonnes de `posts_sociaux`.
 * Un chiffre que le réseau ne donne pas reste NULL : il n'est jamais mis à zéro.
 */
function post_normaliser(string $reseau, string $nature, array $p): ?array
{
    $n = function (...$cles) use ($p) {
        foreach ($cles as $c) if (isset($p[$c]) && is_numeric($p[$c])) return (int) round((float) $p[$c]);
        return null;
    };
    $t = function (...$cles) use ($p) {
        foreach ($cles as $c) if (isset($p[$c]) && is_string($p[$c]) && trim($p[$c]) !== '') return trim($p[$c]);
        return '';
    };
    $id = $t('postId', 'reelId', 'videoId', 'tweetId', 'id');
    if ($id === '' && isset($p['id']) && is_numeric($p['id'])) $id = (string) $p['id'];
    if ($id === '') return null;
    $l = [
        'reseau' => $reseau,
        'identifiant' => mb_substr($id, 0, 190),
        'nature' => $nature,
        'publie_le' => metricool_date($p['publishedAt'] ?? $p['created'] ?? $p['createdAt'] ?? $p['publishedDate'] ?? $p['published'] ?? $p['createTime'] ?? $p['timestamp'] ?? null),
        'texte' => $t('content', 'text', 'comment', 'description', 'videoDescription', 'title'),
        'lien' => mb_substr($t('url', 'link', 'permalink', 'shareUrl'), 0, 1000),
        'visuel' => mb_substr($t('imageUrl', 'picture', 'thumbnailUrl', 'coverImageUrl', 'thumbnail', 'mediaUrl'), 0, 1000),
        'impressions' => $n('impressionsTotal', 'impressions', 'totalImpressions'),
        'portee' => $n('reach', 'impressionsUnique', 'uniqueImpressions'),
        'likes' => $n('likes', 'reactions', 'likeCount', 'totalLikes'),
        'commentaires' => $n('comments', 'commentCount', 'replies', 'totalReplies'),
        'partages' => $n('shares', 'shareCount', 'reposts', 'totalRetweets'),
        'enregistrements' => $n('saved', 'saves', 'totalBookmarks'),
        'clics' => $n('clicks', 'linkclicks', 'totalLinkClicks'),
        'vues' => $n('views', 'videoViews', 'videoViewsTotal', 'viewCount', 'totalVideoViews'),
        'interactions' => $n('interactions'),
        'engagement' => (isset($p['engagement']) && is_numeric($p['engagement'])) ? round((float) $p['engagement'], 3) : ((isset($p['totalEngagement']) && is_numeric($p['totalEngagement'])) ? round((float) $p['totalEngagement'], 3) : null),
    ];
    // interactions : ce que le réseau en dit, sinon la somme de ce qu'il donne
    if ($l['interactions'] === null) {
        $parts = array_filter([$l['likes'], $l['commentaires'], $l['partages'], $l['enregistrements']], fn($x) => $x !== null);
        $l['interactions'] = $parts ? array_sum($parts) : null;
    }
    return $l;
}

/**
 * Relève les publications de la marque active sur $jours jours, réseau par réseau, et leurs mesures.
 * Rend ['nouvelles' => n, 'mises_a_jour' => n, 'reseaux' => [réseau => nombre lu], 'erreurs' => [réseau => message], 'rapprochees' => n].
 */
function metricool_relever(int $jours = 90, ?int $tache_id = null): array
{
    $marque = metricool_marque();
    $bilan = ['nouvelles' => 0, 'mises_a_jour' => 0, 'reseaux' => [], 'erreurs' => [], 'rapprochees' => 0, 'marque' => $marque];
    if ($marque['id'] === '') { $bilan['erreurs']['réglage'] = 'Aucune marque n\'est choisie pour ce mode : réglez-la dans les réglages.'; return $bilan; }
    $de = date('Y-m-d\T00:00:00', time() - max(1, $jours) * 86400);
    $a = date('Y-m-d\T23:59:59');
    $fuseau = reglage('fuseau') ?: 'Europe/Paris';
    $refus = 0;
    foreach (METRICOOL_RELEVES as $i => [$chemin, $reseau, $nature]) {
        if ($tache_id) tache_avancer($tache_id, (int) (5 + 85 * $i / count(METRICOOL_RELEVES)), 'Lecture : ' . (RESEAUX_SOCIAUX[$reseau] ?? $reseau));
        $lu = metricool_lire_chemin($chemin, $reseau, $nature, $marque['id'], $de, $a, $fuseau);
        if ($lu['erreur'] !== '') {
            // un réseau qui n'est pas connecté à la marque répond par une erreur : ce n'en est une que si tous échouent
            $bilan['erreurs'][$reseau . ($nature === 'post' ? '' : ' (' . $nature . ')')] = $lu['erreur'];
            if (str_contains($lu['erreur'], 'refuse l\'accès') && ++$refus >= 2) break;
            continue;
        }
        $bilan['nouvelles'] += $lu['nouvelles'];
        $bilan['mises_a_jour'] += $lu['mises_a_jour'];
        $bilan['reseaux'][$reseau] = ($bilan['reseaux'][$reseau] ?? 0) + $lu['lus'];
    }
    $bilan['rapprochees'] = posts_rapprocher($marque['id']);
    reglage_ecrire('metricool_releve_le', date('Y-m-d H:i:s'));
    return $bilan;
}

/**
 * Lit auprès de Metricool les publications d'un réseau (un des chemins de METRICOOL_RELEVES) sur une période, et les range dans
 * `posts_sociaux` (une ligne par publication et par marque, mesures mises à jour). Sert au relevé complet comme au contrôle de parution.
 * $de, $a : « AAAA-MM-JJTHH:MM:SS », heure de Pupitre. Rend ['erreur' => '' ou le message, 'lus' => n, 'nouvelles' => n, 'mises_a_jour' => n,
 * 'posts' => les publications lues, telles que la base les range, chacune avec son « id » de base].
 */
function metricool_lire_chemin(string $chemin, string $reseau, string $nature, string $marque, string $de, string $a, string $fuseau): array
{
    $r = ['erreur' => '', 'lus' => 0, 'nouvelles' => 0, 'mises_a_jour' => 0, 'posts' => []];
    [$d, $erreur] = metricool_appeler($chemin, ['from' => $de, 'to' => $a, 'timezone' => $fuseau], $marque);
    if ($d === null) { $r['erreur'] = $erreur; return $r; }
    foreach ($d as $p) {
        if (!is_array($p) || !($l = post_normaliser($reseau, $nature, $p))) continue;
        $r['lus']++;
        $connu = bd_ligne('SELECT id FROM posts_sociaux WHERE marque = ? AND reseau = ? AND identifiant = ?', [$marque, $l['reseau'], $l['identifiant']]);
        $l['releve_le'] = date('Y-m-d H:i:s');
        if ($connu) { bd_modifier('posts_sociaux', $l, ['id' => $connu['id']]); $r['mises_a_jour']++; $l['id'] = (int) $connu['id']; }
        else { $l['id'] = bd_inserer('posts_sociaux', $l + ['marque' => $marque]); $r['nouvelles']++; }
        $r['posts'][] = $l;
    }
    return $r;
}

/** Tâche de fond : relevé des publications. Charge : jours. */
function metricool_tache(array $t): string
{
    $b = metricool_relever((int) ($t['charge']['jours'] ?? 90), (int) $t['id']);
    $lus = array_sum($b['reseaux']);
    // les mesures des comptes (abonnés, impressions…) sont relevées du même geste ; leur échec n'arrête pas le relevé des publications
    $comptes = ['reseaux' => []];
    try {
        if (function_exists('metricool_comptes_relever') && bd_valeur("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'comptes_sociaux_mesures'")) $comptes = metricool_comptes_relever(min(365, max(30, (int) ($t['charge']['jours'] ?? 90))));
    } catch (Throwable $e) {
        journal_fichier('erreurs', 'mesures des comptes : ' . get_class($e) . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    }
    if (!$lus && !array_sum($comptes['reseaux']) && $b['erreurs']) throw new ErreurLisible(reset($b['erreurs']));
    journaliser('creation', 'social', null, 'Relevé des publications · ' . ($b['marque']['nom'] ?: $b['marque']['id']), null, ['nouvelles' => $b['nouvelles'], 'mises_a_jour' => $b['mises_a_jour'], 'mode' => $b['marque']['mode']]);
    return pluriel($lus, 'publication lue', 'publications lues') . ' (' . ($b['nouvelles'] ? pluriel($b['nouvelles'], 'nouvelle', 'nouvelles') : 'aucune nouvelle') . ')'
        . ($b['rapprochees'] ? ', ' . pluriel($b['rapprochees'], 'rapprochée', 'rapprochées') . ' d\'une action de Pupitre' : '')
        . ($comptes['reseaux'] ? ' ; mesures des comptes relevées (' . implode(', ', array_map(fn($r) => RESEAUX_SOCIAUX[$r] ?? $r, array_keys($comptes['reseaux']))) . ')' : '') . '.';
}

/** Texte ramené à ce qui se compare : minuscules, sans ponctuation ni espaces répétés, 60 premiers caractères. */
function post_debut(?string $texte): string
{
    return mb_substr(trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string) $texte))), 0, 60);
}

/**
 * Rapproche les publications relevées des actions de communication de Pupitre : même adresse, même
 * référence, ou même réseau, à un jour près, et même début de texte. Rend le nombre de rapprochements faits.
 * Une action « programmée » dont la publication est retrouvée passe à « publiée », avec son adresse.
 */
function posts_rapprocher(string $marque): int
{
    $actions = bd_lignes("SELECT * FROM communications WHERE canal IN ('instagram', 'facebook', 'linkedin', 'youtube', 'tiktok', 'x', 'threads', 'bluesky')");
    if (!$actions) return 0;
    $n = 0;
    foreach (bd_lignes('SELECT * FROM posts_sociaux WHERE marque = ? AND communication_id IS NULL', [$marque]) as $p) {
        $trouvee = null;
        foreach ($actions as $a) {
            if ($a['canal'] !== $p['reseau']) continue;
            $meme_adresse = $a['lien'] !== '' && $p['lien'] !== '' && rtrim(preg_replace('/[?#].*$/', '', $a['lien']), '/') === rtrim(preg_replace('/[?#].*$/', '', $p['lien']), '/');
            $meme_reference = $a['reference_externe'] !== '' && $a['reference_externe'] === $p['identifiant'];
            $quand = $a['publiee_le'] ?: $a['prevue_le'];
            $proche = $quand && $p['publie_le'] && abs(strtotime($quand) - strtotime($p['publie_le'])) <= 36 * 3600;
            $meme_texte = mb_strlen(post_debut($a['texte'])) >= 20 && post_similarite($a['texte'], $p['texte']) >= SIMILARITE_MEME;
            if ($meme_adresse || $meme_reference || ($proche && $meme_texte)) { $trouvee = $a; break; }
        }
        if (!$trouvee) continue;
        $concert = bd_valeur('SELECT concert_id FROM communications_concerts WHERE communication_id = ? ORDER BY concert_id LIMIT 1', [$trouvee['id']]);
        bd_modifier('posts_sociaux', ['communication_id' => $trouvee['id'], 'concert_id' => $concert ?: null], ['id' => $p['id']]);
        if ($trouvee['statut'] !== 'publiee' && $p['publie_le']) {
            bd_modifier('communications', ['statut' => 'publiee', 'publiee_le' => $p['publie_le'], 'lien' => $trouvee['lien'] ?: $p['lien'], 'reference_externe' => $trouvee['reference_externe'] ?: $p['identifiant'], 'marque' => $marque], ['id' => $trouvee['id']]);
            $GLOBALS['donnees_modifiees'] = true;
        }
        // le contrôle de parution en prend note : la publication est retrouvée sur le compte
        if (bd_colonne_existe('communications', 'controle') && ($trouvee['controle'] ?? '') !== 'ok' && in_array($trouvee['canal'], controle_canaux(), true)) {
            bd_modifier('communications', ['controle' => 'ok', 'controle_code' => 'retrouvee', 'controle_le' => date('Y-m-d H:i:s'),
                'controle_message' => 'Retrouvée sur ' . (RESEAUX_SOCIAUX[$trouvee['canal']] ?? $trouvee['canal']) . ($p['publie_le'] ? ' ' . controle_quand($p['publie_le']) : '') . ' (relevé des publications).'], ['id' => $trouvee['id']]);
            $GLOBALS['donnees_modifiees'] = true;
        }
        $n++;
    }
    return $n;
}

/** Médiane d'une liste de nombres (les valeurs absentes sont ignorées). null si la liste est vide. */
function mediane(array $valeurs): ?float
{
    $v = array_values(array_filter($valeurs, fn($x) => $x !== null));
    if (!$v) return null;
    sort($v);
    $m = intdiv(count($v), 2);
    return count($v) % 2 ? (float) $v[$m] : ($v[$m - 1] + $v[$m]) / 2;
}

/**
 * Les publications relevées d'une marque, avec, pour chacune, son résultat rapporté à l'habitude du
 * réseau : « rapport » = ses interactions divisées par la médiane des interactions du même réseau sur
 * la période (1 = dans l'habitude ; 2 = deux fois plus). Filtres : reseau, origine (pupitre, autre), du, au, q.
 */
function posts_lister(string $marque, array $f = []): array
{
    $ou = ['marque = ?'];
    $p = [$marque];
    if (!empty($f['du'])) { $ou[] = 'publie_le >= ?'; $p[] = $f['du'] . ' 00:00:00'; }
    if (!empty($f['au'])) { $ou[] = 'publie_le <= ?'; $p[] = $f['au'] . ' 23:59:59'; }
    $tous = bd_lignes('SELECT * FROM posts_sociaux WHERE ' . implode(' AND ', $ou) . ' ORDER BY publie_le DESC, id DESC', $p);
    $medianes = [];
    foreach ($tous as $x) $medianes[$x['reseau']][] = $x['interactions'] === null ? null : (int) $x['interactions'];
    $medianes = array_map('mediane', $medianes);
    $l = [];
    foreach ($tous as $x) {
        $x['mediane'] = $medianes[$x['reseau']] ?? null;
        $x['rapport'] = ($x['interactions'] !== null && $x['mediane']) ? round((int) $x['interactions'] / $x['mediane'], 2) : null;
        $x['origine'] = $x['communication_id'] ? 'pupitre' : 'autre';
        if (!empty($f['reseau']) && $x['reseau'] !== $f['reseau']) continue;
        if (!empty($f['origine']) && $x['origine'] !== $f['origine']) continue;
        if (!empty($f['theme']) && $x['theme'] !== ($f['theme'] === 'aucun' ? '' : $f['theme'])) continue;
        if (!empty($f['q']) && mb_stripos((string) $x['texte'], $f['q']) === false) continue;
        $l[] = $x;
    }
    return $l;
}

/** Synthèse d'une liste de publications : nombres, sommes, médianes, et ce que donnent celles de Pupitre face aux autres. */
function posts_synthese(array $posts): array
{
    $somme = fn(string $c, array $l) => array_sum(array_map(fn($x) => (int) $x[$c], $l));
    $de = fn(string $origine) => array_values(array_filter($posts, fn($x) => $x['origine'] === $origine));
    $s = ['nombre' => count($posts), 'interactions' => $somme('interactions', $posts), 'impressions' => $somme('impressions', $posts), 'portee' => $somme('portee', $posts),
        'mediane' => mediane(array_map(fn($x) => $x['interactions'] === null ? null : (int) $x['interactions'], $posts)),
        'engagement' => mediane(array_map(fn($x) => $x['engagement'] === null ? null : (float) $x['engagement'], $posts))];
    foreach (['pupitre', 'autre'] as $origine) {
        $l = $de($origine);
        $s[$origine] = ['nombre' => count($l), 'mediane' => mediane(array_map(fn($x) => $x['interactions'] === null ? null : (int) $x['interactions'], $l))];
    }
    $par_reseau = [];
    foreach ($posts as $x) $par_reseau[$x['reseau']][] = $x;
    foreach ($par_reseau as $reseau => $l) {
        $s['reseaux'][$reseau] = ['nombre' => count($l), 'interactions' => $somme('interactions', $l), 'mediane' => mediane(array_map(fn($x) => $x['interactions'] === null ? null : (int) $x['interactions'], $l))];
    }
    $s['reseaux'] = $s['reseaux'] ?? [];
    return $s;
}

// =====================================================================================================================
// Contrôle de la parution des publications
//
// Une action « programmée » dit : cette publication doit paraître sur ce réseau à cette heure. Pupitre ne publie pas : c'est
// Metricool (ou la personne) qui le fait. Le contrôle vérifie, tout seul, que la BONNE publication a paru, sur le bon réseau, à
// peu près à l'heure, et le dit : « retrouvée » (la date de publication et l'adresse se remplissent d'elles-mêmes), « en attente »,
// ou « KO » (une alerte prioritaire). Il regarde, dans l'ordre :
//   1. le post programmé que l'action désigne (référence « mc:123 »), s'il y en a un ;
//   2. le calendrier de Metricool (GET /v2/scheduler/posts) : un post du même réseau, dans les six heures, au texte qui ressemble ;
//      son statut par réseau dit où il en est (PUBLISHED, PENDING, ERROR, DRAFT…) et, pour une erreur, pourquoi ;
//   3. les comptes eux-mêmes, par le relevé des publications déjà parues (les mêmes lectures que le relevé complet).
// Un échec de l'API (réseau, accès refusé, trop d'appels) n'est jamais un KO de la publication : l'état reste tel quel.
// Rien n'est appelé s'il n'y a aucune action à contrôler. L'état est rangé sur l'action : controle (attente, ok, ko), son
// code (le détail : retrouvee, erreur, manquante…), son message et la date du dernier contrôle.
// =====================================================================================================================

/** Minutes après l'heure prévue, avant lesquelles une publication introuvable reste « en attente » ; passé ce délai, elle est tenue pour manquante (KO). */
const DELAI_PARUTION = 90;
/** Minutes après l'heure prévue au-delà desquelles un post resté « en attente » dans Metricool est tenu pour bloqué (KO). */
const DELAI_BLOQUEE = 120;
/** Minutes après l'heure prévue au-delà desquelles un post « publié » sans adresse publique (à confirmer sur le téléphone) est tenu pour jamais confirmé (KO). */
const DELAI_CONFIRMATION = 360;
/** Minutes après l'heure prévue avant le premier contrôle : le temps que Metricool publie. */
const DELAI_PREMIER_CONTROLE = 10;
/** Heures après l'heure prévue pendant lesquelles Pupitre contrôle encore (au-delà, l'état reste tel quel et plus rien n'est appelé). */
const DUREE_CONTROLE = 48;
/** Écart toléré, en heures, entre l'heure prévue et l'heure d'un post pour que ce puisse être « le bon ». */
const FENETRE_PARUTION = 6;
/** Minutes : une publication parue dans cet écart de l'heure prévue, mais au texte différent, est « une autre publication à l'heure prévue ». */
const FENETRE_DIFFERENTE = 45;
/** Secondes entre deux contrôles d'une même action : tant qu'elle est « en attente » ; quand elle est KO ou sans verdict. */
const CADENCE_CONTROLE_ATTENTE = 600;
const CADENCE_CONTROLE_KO = 1800;
/** Ressemblance (0 à 100) de deux textes : à partir de SIMILARITE_MEME, c'est le même ; à partir de SIMILARITE_MODIFIEE, c'est le même modifié dans Metricool. */
const SIMILARITE_MEME = 75;
const SIMILARITE_MODIFIEE = 50;

/** Les canaux d'une action de Pupitre que le contrôle sait suivre : les réseaux de Metricool qui sont aussi des canaux de réseau social. */
function controle_canaux(): array
{
    return array_values(array_filter(array_keys(canaux_de('social')), fn($c) => isset(RESEAUX_SOCIAUX[$c])));
}

/** Le contrôle peut-il tourner ? '' si oui ; sinon, pourquoi pas (la phrase se montre telle quelle). */
function controle_actif(): string
{
    if (!bd_colonne_existe('communications', 'controle')) return 'La base n\'est pas à niveau (migration « contrôle des publications »).';
    if (!bd_table_existe('posts_sociaux')) return 'La base n\'est pas à niveau (publications des réseaux).';
    if (!metricool_configure()) return 'Metricool n\'est pas relié (METRICOOL_JETON et METRICOOL_UTILISATEUR dans pupitre/.env).';
    if (metricool_marque()['id'] === '') return 'Aucune marque Metricool n\'est choisie pour ce mode : réglez-la dans les réglages.';
    return '';
}

/** L'heure à laquelle une action doit avoir paru (horodatage) : la date prévue ; pour une publication déjà « publiée », sa date de publication. null si aucune. */
function controle_heure(array $a): ?int
{
    $dt = ($a['statut'] ?? '') === 'publiee' ? (($a['publiee_le'] ?? '') ?: ($a['prevue_le'] ?? '')) : ($a['prevue_le'] ?? '');
    $t = $dt ? strtotime((string) $dt) : false;
    return $t ?: null;
}

/** « le 4 décembre à 10 h 02 », « aujourd'hui à 10 h 02 » : pour dire quand une publication a paru. */
function controle_quand(?string $dt): string
{
    if (!$dt) return '';
    $jour = substr($dt, 0, 10);
    return ($jour === date('Y-m-d') ? 'aujourd\'hui' : 'le ' . date_fr($jour, false, false)) . ' à ' . heure_fr(substr($dt, 11, 5));
}

/** Pupitre sait-il lire les publications déjà parues de ce réseau (chemin de METRICOOL_RELEVES) ? Sinon, seul le calendrier de Metricool renseigne. */
function controle_reseau_lisible(string $reseau): bool
{
    foreach (METRICOOL_RELEVES as [, $r]) if ($r === $reseau) return true;
    return false;
}

// ---------- Ressemblance de deux textes de publication ----------

/** Texte ramené à ce qui se compare (minuscules, sans ponctuation, espaces simples), coupé à $n caractères. */
function post_texte_comparable(?string $texte, int $n = 160): string
{
    // « #test », ajouté aux publications envoyées vers les comptes de test, n'est pas une différence de texte
    $texte = preg_replace('/(^|\s)#test(?=\s|$)/iu', ' ', (string) $texte);
    return mb_substr(trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower((string) $texte))), 0, $n);
}

/**
 * Ressemblance du début de deux textes de publication, de 0 à 100 (0 quand l'un des deux est vide : on ne sait pas). Sans casse ni
 * ponctuation ni mots-dièse collés au bout : une légende que Metricool a complétée, ou que l'on a raccourcie, reste « la même » ;
 * quand le plus court est le début du plus long, c'est 100.
 */
function post_similarite(?string $a, ?string $b): float
{
    $x = post_texte_comparable($a);
    $y = post_texte_comparable($b);
    if ($x === '' || $y === '') return 0.0;
    [$court, $long] = mb_strlen($x) <= mb_strlen($y) ? [$x, $y] : [$y, $x];
    if (mb_strlen($court) >= 20 && str_starts_with($long, $court)) return 100.0;
    similar_text($x, $y, $pourcent);
    return round((float) $pourcent, 1);
}

/** La classe d'une ressemblance : meme, modifiee, autre ; « inconnue » quand l'un des deux textes manque ; (« reference » : un post désigné par l'action, quel que soit son texte). */
function controle_classe(?float $sim): string
{
    if ($sim === null) return 'inconnue';
    return $sim >= SIMILARITE_MEME ? 'meme' : ($sim >= SIMILARITE_MODIFIEE ? 'modifiee' : 'autre');
}

// ---------- Les publications programmées de Metricool ----------

/** Le fuseau de Pupitre, tel que Metricool le demande (identifiant IANA). */
function metricool_fuseau(): string
{
    $f = reglage('fuseau');
    return ($f !== '' && in_array($f, timezone_identifiers_list(), true)) ? $f : date_default_timezone_get();
}

/** Le réseau de Pupitre (clé de RESEAUX_SOCIAUX) qu'une chaîne de Metricool désigne (« FacebookPage », « linkedin », « twitter »…) ; null si inconnu. */
function metricool_reseau(string $network): ?string
{
    $n = preg_replace('/[^a-z]/', '', strtolower($network));
    return match (true) {
        str_starts_with($n, 'facebook') => 'facebook',
        str_starts_with($n, 'instagram') => 'instagram',
        str_starts_with($n, 'linkedin') => 'linkedin',
        str_starts_with($n, 'youtube') => 'youtube',
        $n === 'twitter' || $n === 'x' => 'x',
        str_starts_with($n, 'tiktok') => 'tiktok',
        str_starts_with($n, 'threads') => 'threads',
        str_starts_with($n, 'bluesky') => 'bluesky',
        default => null,
    };
}

/**
 * Un post programmé de Metricool (ScheduledPost), ramené à ce que le contrôle compare : ['id', 'quand' (heure de Pupitre), 'texte',
 * 'reseaux' => [réseau de Pupitre => ['statut' (PUBLISHED, PUBLISHING, PENDING, AWAITING_CONFIRMATION, ERROR, DRAFT), 'adresse', 'detail', 'id']]].
 * null si le post est illisible (sans date, sans réseau connu).
 */
function post_programme_normaliser(array $p): ?array
{
    $quand = metricool_date($p['publicationDate'] ?? $p['publication_date'] ?? null);
    if (!$quand) return null;
    $reseaux = [];
    foreach ((array) ($p['providers'] ?? []) as $x) {
        if (!is_array($x) || !($reseau = metricool_reseau((string) ($x['network'] ?? '')))) continue;
        $statut = strtoupper(trim((string) ($x['status'] ?? '')));
        if (!empty($p['draft']) && $statut === '') $statut = 'DRAFT';
        $reseaux[$reseau] = ['statut' => $statut, 'adresse' => trim((string) ($x['publicUrl'] ?? '')), 'detail' => trim((string) ($x['detailedStatus'] ?? '')), 'id' => (string) ($x['id'] ?? '')];
    }
    if (!$reseaux) return null;
    return ['id' => isset($p['id']) ? (string) $p['id'] : '', 'quand' => $quand, 'texte' => (string) ($p['text'] ?? ''), 'reseaux' => $reseaux];
}

/** Les posts programmés d'une marque entre deux dates (heure de Pupitre, « AAAA-MM-JJ HH:MM:SS »). Rend [posts normalisés, erreur ou '']. */
function metricool_programmes(string $marque, string $de, string $a): array
{
    [$d, $erreur] = metricool_appeler('/v2/scheduler/posts', ['start' => date('Y-m-d\TH:i:s', strtotime($de)), 'end' => date('Y-m-d\TH:i:s', strtotime($a)), 'timezone' => metricool_fuseau()], $marque);
    if ($d === null) return [[], $erreur];
    // la forme exacte de la réponse n'est pas typée dans la description de l'API : une liste, ou une liste rangée sous une clé
    $liste = array_is_list($d) ? $d : ($d['posts'] ?? $d['data'] ?? $d['items'] ?? $d['scheduledPosts'] ?? []);
    $posts = [];
    foreach (is_array($liste) ? $liste : [] as $p) if (is_array($p) && ($x = post_programme_normaliser($p))) $posts[] = $x;
    return [$posts, ''];
}

/** Un post programmé par son identifiant (GET /v2/scheduler/posts/{id}). Rend [post normalisé ou null, erreur ou ''] ; un post introuvable (404) rend [null, '… (404).']. */
function metricool_programme(string $marque, int $id): array
{
    [$d, $erreur] = metricool_appeler('/v2/scheduler/posts/' . $id, [], $marque);
    if ($d === null) return [null, $erreur];
    $p = isset($d['providers']) ? $d : (is_array($d['data'] ?? null) ? $d['data'] : (is_array($d[0] ?? null) ? $d[0] : $d));
    return [is_array($p) ? post_programme_normaliser($p) : null, ''];
}

// ---------- Candidats : les publications qui pourraient être la bonne ----------

/** Les posts programmés qui pourraient être celui de l'action. $par_reference : le post est désigné par l'action (il n'a pas à tomber dans la fenêtre d'heure). */
function controle_candidats_programmes(array $a, array $posts, bool $par_reference = false): array
{
    $t = controle_heure($a);
    $reseau = (string) $a['canal'];
    $c = [];
    foreach ($posts as $p) {
        if (!isset($p['reseaux'][$reseau])) continue;
        $ecart = abs(strtotime($p['quand']) - $t);
        if (!$par_reference && $ecart > FENETRE_PARUTION * 3600) continue;
        $sim = (post_texte_comparable($a['texte']) === '' || post_texte_comparable($p['texte']) === '') ? null : post_similarite($a['texte'], $p['texte']);
        $f = $p['reseaux'][$reseau];
        $classe = controle_classe($sim);
        if ($par_reference && $classe === 'autre') $classe = 'reference';                // le post est désigné par l'action : son texte a changé depuis, c'est toujours lui
        $c[] = ['source' => 'metricool', 'quand' => $p['quand'], 'ecart' => $ecart, 'sim' => $sim, 'classe' => $classe, 'statut' => $f['statut'], 'adresse' => $f['adresse'],
            'detail' => $f['detail'], 'reference' => $p['id'] !== '' ? 'mc:' . $p['id'] : '', 'fournisseur_id' => $f['id'], 'post_id' => null, 'texte' => $p['texte'], 'cle' => 'mc:' . $p['id']];
    }
    return $c;
}

/** Les publications déjà parues sur le compte (lignes de `posts_sociaux`) qui pourraient être celle de l'action. Une publication déjà rattachée à une autre action ne l'est pas. */
function controle_candidats_comptes(array $a, array $posts): array
{
    $t = controle_heure($a);
    $c = [];
    foreach ($posts as $p) {
        if (($p['reseau'] ?? '') !== $a['canal'] || empty($p['publie_le'])) continue;
        if (!empty($p['communication_id']) && (int) $p['communication_id'] !== (int) $a['id']) continue;
        $ecart = abs(strtotime($p['publie_le']) - $t);
        if ($ecart > FENETRE_PARUTION * 3600) continue;
        $sim = (post_texte_comparable($a['texte']) === '' || post_texte_comparable((string) ($p['texte'] ?? '')) === '') ? null : post_similarite($a['texte'], (string) $p['texte']);
        $c[] = ['source' => 'compte', 'quand' => $p['publie_le'], 'ecart' => $ecart, 'sim' => $sim, 'classe' => controle_classe($sim), 'statut' => 'PUBLISHED', 'adresse' => (string) ($p['lien'] ?? ''),
            'detail' => '', 'reference' => (string) $p['identifiant'], 'fournisseur_id' => (string) $p['identifiant'], 'post_id' => (int) $p['id'], 'texte' => (string) ($p['texte'] ?? ''), 'cle' => 'compte:' . $p['identifiant']];
    }
    return $c;
}

/** Ce candidat est-il bel et bien paru ? Une publication relevée sur le compte, ou un post programmé que Metricool dit « PUBLISHED » avec son adresse publique (sans adresse, il est encore à confirmer sur le téléphone). */
function controle_publie(array $c): bool
{
    return $c['source'] === 'compte' || ($c['statut'] === 'PUBLISHED' && $c['adresse'] !== '');
}

/** Où en est ce candidat, du plus abouti au moins abouti : paru (0), « publié » sans adresse (1), en attente (2), en erreur (3), en brouillon (4). */
function controle_avancement(array $c): int
{
    if (controle_publie($c)) return 0;
    return match ($c['statut']) { 'PUBLISHED' => 1, 'ERROR' => 3, 'DRAFT' => 4, default => 2 };
}

/**
 * Le meilleur candidat, parmi ceux qui peuvent être « le bon » : le même texte d'abord, puis modifié, puis sans texte à comparer (de près) ;
 * à égalité, le plus abouti (un post reprogrammé après une erreur l'emporte sur l'ancien en erreur), puis le plus proche de l'heure prévue.
 */
function controle_choisir(array $candidats): ?array
{
    $rang = ['meme' => 0, 'modifiee' => 1, 'reference' => 1, 'inconnue' => 2];
    $acceptes = array_values(array_filter($candidats, fn($c) => isset($rang[$c['classe']]) && ($c['classe'] !== 'inconnue' || $c['ecart'] <= 90 * 60)));
    if (!$acceptes) return null;
    usort($acceptes, fn($x, $y) => [$rang[$x['classe']], controle_avancement($x), $x['ecart']] <=> [$rang[$y['classe']], controle_avancement($y), $y['ecart']]);
    return $acceptes[0];
}

// ---------- Verdict ----------

/** Le verdict d'une action dont on a retrouvé la publication (ou le post programmé) : [etat, code, message, trouve]. $maintenant : horodatage. */
function controle_evaluer(array $a, array $c, int $maintenant): array
{
    $reseau = RESEAUX_SOCIAUX[$a['canal']] ?? $a['canal'];
    $t = controle_heure($a);
    $retard = $t ? intdiv($maintenant - $t, 60) : 0;                      // minutes écoulées depuis l'heure prévue (négatif avant)
    $modifiee = in_array($c['classe'], ['modifiee', 'reference'], true);
    $suite = $modifiee ? ' Son texte a été modifié depuis Pupitre.' : ($c['classe'] === 'inconnue' ? ' Son texte n\'a pas pu être comparé (l\'action ou la publication n\'en a pas).' : '');
    $trouve = ['quand' => $c['quand'], 'lien' => $c['adresse'], 'reference' => $c['reference'], 'post_id' => $c['post_id'], 'fournisseur_id' => $c['fournisseur_id'], 'cle' => $c['cle']];
    $ok = fn(string $message) => ['etat' => 'ok', 'code' => $modifiee ? 'retrouvee_modifiee' : 'retrouvee', 'message' => $message . $suite, 'trouve' => $trouve, 'pointe' => $c['reference']];
    if ($c['source'] === 'compte') return $ok('Retrouvée sur ' . $reseau . ' ' . controle_quand($c['quand']) . '.');
    switch ($c['statut']) {
        case 'PUBLISHED':
            if ($c['adresse'] !== '') return $ok('Publiée sur ' . $reseau . ' ' . controle_quand($c['quand']) . ' (Metricool).');
            // « publié » sans adresse publique : le post est arrivé sur le téléphone, qui doit encore le publier
            if ($retard >= DELAI_CONFIRMATION) return ['etat' => 'ko', 'code' => 'jamais_confirmee', 'pointe' => $c['reference'], 'message' => 'Metricool a transmis la publication à l\'application de ' . $reseau . ', mais elle n\'a jamais été confirmée : ouvrez l\'application pour la publier.'];
            return ['etat' => 'attente', 'code' => 'confirmer', 'pointe' => $c['reference'], 'message' => 'À confirmer sur le téléphone : Metricool a transmis la publication à l\'application de ' . $reseau . ', qui doit encore la publier.'];
        case 'ERROR':
            return ['etat' => 'ko', 'code' => 'erreur', 'pointe' => $c['reference'], 'message' => 'Metricool signale une erreur de publication sur ' . $reseau . ($c['detail'] !== '' ? ' : ' . $c['detail'] : '') . '.'];
        case 'DRAFT':
            return ['etat' => 'ko', 'code' => 'brouillon', 'pointe' => $c['reference'], 'message' => 'Le post est resté en brouillon dans Metricool : il n\'a pas été programmé.'];
        case 'AWAITING_CONFIRMATION':
            return ['etat' => 'attente', 'code' => 'confirmer', 'pointe' => $c['reference'], 'message' => 'À confirmer sur le téléphone : Metricool attend la confirmation de la publication sur ' . $reseau . '.'];
        default:                                                          // PENDING, PUBLISHING, statut inattendu
            if ($retard >= DELAI_BLOQUEE) return ['etat' => 'ko', 'code' => 'bloquee', 'pointe' => $c['reference'], 'message' => 'Le post est resté « en attente » dans Metricool, ' . pluriel(max(1, (int) round(DELAI_BLOQUEE / 60)), 'heure', 'heures') . ' après l\'heure prévue : il n\'est pas parti.'];
            return ['etat' => 'attente', 'code' => $retard < 0 ? 'programmee_metricool' : 'attente_metricool', 'pointe' => $c['reference'], 'message' => $retard < 0
                ? 'Programmée dans Metricool pour ' . heure_fr(date('H:i', $t)) . ' : en attente de parution.' : 'Toujours en attente dans Metricool : la parution sur ' . $reseau . ' n\'a pas encore eu lieu.'];
    }
}

/**
 * Contrôle une action : rend ['etat' => ok|ko|attente|inconnu, 'code', 'message', 'trouve' (ce qui a été retrouvé, pour un « ok »), 'echec' (le message
 * d'un échec de l'API), 'passage' (vrai : un passage sans verdict, à noter pour la cadence)]. Ne range rien (voir controle_ecrire()).
 * $ctx : ce que l'on a déjà lu pour tout le lot (le calendrier de Metricool, les comptes), pour ne pas relire à chaque action.
 */
function controle_action(array $a, array &$ctx, int $maintenant): array
{
    $reseau = (string) $a['canal'];
    $nom = RESEAUX_SOCIAUX[$reseau] ?? $reseau;
    $t = (int) controle_heure($a);
    $programmee = ($a['statut'] ?? '') === 'programmee';
    $candidats = [];
    $echecs = [];

    // 1. le post programmé que l'action désigne
    if (preg_match('/^mc:(\d+)$/', (string) $a['reference_externe'], $m)) {
        [$p, $erreur] = metricool_programme($ctx['marque'], (int) $m[1]);
        if ($p) $candidats = array_merge($candidats, controle_candidats_programmes($a, [$p], true));
        elseif ($erreur !== '' && !str_contains($erreur, '(404)')) $echecs[] = $erreur;
    }
    // 2. le calendrier de Metricool
    if ($ctx['programmes'] !== null) $candidats = array_merge($candidats, controle_candidats_programmes($a, $ctx['programmes']));
    elseif (isset($ctx['echecs']['programmes'])) $echecs[] = $ctx['echecs']['programmes'];
    $vus = [];
    $candidats = array_values(array_filter($candidats, function ($c) use (&$vus, $ctx) {
        if (isset($ctx['pris'][$c['cle']]) || ($c['cle'] !== 'mc:' && isset($vus[$c['cle']]))) return false;        // déjà celle d'une autre action du lot, ou déjà vue
        $vus[$c['cle']] = true;
        return true;
    }));

    // 3. les comptes eux-mêmes : tant qu'aucune publication convaincante n'y est vue, une fois l'heure prévue venue
    $comptes_lus = false;
    $choisi = controle_choisir($candidats);
    $lisible = controle_reseau_lisible($reseau);
    if ((!$choisi || !controle_publie($choisi)) && $lisible && $maintenant >= $t) {
        $posts = controle_comptes($ctx, $reseau);
        if ($posts === null) $echecs[] = $ctx['echecs']['comptes:' . $reseau] ?? 'Lecture des publications de ' . $nom . ' impossible.';
        else {
            $comptes_lus = true;
            foreach (controle_candidats_comptes($a, $posts) as $c) if (!isset($ctx['pris'][$c['cle']]) && !isset($vus[$c['cle']])) { $candidats[] = $c; $vus[$c['cle']] = true; }
        }
    }
    $choisi = controle_choisir($candidats);
    if ($choisi) {
        $r = controle_evaluer($a, $choisi, $maintenant);
        // seule une parution retrouvée compte pour une action qui n'est pas « programmée » : aucun autre verdict ne lui est posé
        if (!$programmee && $r['etat'] !== 'ok') return ['etat' => 'inconnu', 'code' => 'non_retrouvee', 'message' => 'Pas encore retrouvée sur ' . $nom . '.', 'passage' => true];
        return $r;
    }

    // rien de convaincant
    if (!$programmee) return ['etat' => 'inconnu', 'code' => 'non_retrouvee', 'message' => 'Pas retrouvée sur ' . $nom . '.', 'passage' => true];
    $sources_lues = $ctx['programmes'] !== null || $comptes_lus;
    if (!$sources_lues) {
        $echec = $echecs[0] ?? 'Aucune lecture possible.';
        return ['etat' => 'inconnu', 'code' => 'injoignable', 'message' => 'Le contrôle n\'a pas pu se faire : ' . $echec, 'echec' => $echec];
    }
    if ($maintenant < $t) return ['etat' => 'inconnu', 'code' => 'trop_tot', 'message' => 'Pas encore l\'heure : la parution est prévue ' . controle_quand(date('Y-m-d H:i:s', $t)) . '. Pupitre la contrôlera ensuite.'];
    if ($maintenant < $t + DELAI_PARUTION * 60) return ['etat' => 'attente', 'code' => 'attente', 'message' => 'Pas encore retrouvée sur ' . $nom . ' : Pupitre revérifie dans quelques minutes.'];
    // le délai est passé. Conclure « manquante » demande d'avoir pu voir les comptes
    if (!$lisible) return ['etat' => 'inconnu', 'code' => 'illisible', 'message' => 'Pupitre ne voit pas les publications parues sur ' . $nom . ' : à confirmer à la main.', 'passage' => true];
    if (!$comptes_lus) {
        $echec = $echecs[0] ?? 'Lecture des publications de ' . $nom . ' impossible.';
        return ['etat' => 'inconnu', 'code' => 'injoignable', 'message' => 'Le contrôle n\'a pas pu se faire : ' . $echec, 'echec' => $echec];
    }
    $autres = array_values(array_filter($candidats, fn($c) => $c['classe'] === 'autre' && controle_publie($c) && $c['ecart'] <= FENETRE_DIFFERENTE * 60));
    if ($autres) {
        usort($autres, fn($x, $y) => $x['ecart'] <=> $y['ecart']);
        $x = $autres[0];
        return ['etat' => 'ko', 'code' => 'differente', 'message' => 'Une publication est parue sur ' . $nom . ' ' . controle_quand($x['quand']) . ', mais son texte ne correspond pas à celui prévu : vérifiez que c\'est la bonne'
            . ($x['adresse'] !== '' ? ' (' . $x['adresse'] . ')' : '') . '.'];
    }
    return ['etat' => 'ko', 'code' => 'manquante', 'message' => 'Aucune publication correspondante n\'a été retrouvée sur ' . $nom . ', ' . pluriel(DELAI_PARUTION, 'minute', 'minutes') . ' après l\'heure prévue.'];
}

/** Les publications parues d'un réseau, lues une fois par lot (null : lecture impossible, l'erreur est dans $ctx['echecs']). Elles sont rangées dans `posts_sociaux`, comme au relevé. */
function controle_comptes(array &$ctx, string $reseau): ?array
{
    if (array_key_exists($reseau, $ctx['comptes'])) return $ctx['comptes'][$reseau];
    $posts = [];
    $lu_posts = false;
    $erreur = '';
    foreach (METRICOOL_RELEVES as [$chemin, $r, $nature]) {
        if ($r !== $reseau) continue;
        $lu = metricool_lire_chemin($chemin, $r, $nature, $ctx['marque'], date('Y-m-d\TH:i:s', $ctx['depuis']), date('Y-m-d\TH:i:s', time() + 3600), metricool_fuseau());
        if ($lu['erreur'] === '') { $posts = array_merge($posts, $lu['posts']); if ($nature === 'post') $lu_posts = true; }
        elseif ($nature === 'post') $erreur = $lu['erreur'];
    }
    if (!$lu_posts) {
        $ctx['echecs']['comptes:' . $reseau] = $erreur !== '' ? $erreur : 'Lecture des publications de ' . (RESEAUX_SOCIAUX[$reseau] ?? $reseau) . ' impossible.';
        return $ctx['comptes'][$reseau] = null;
    }
    // quelle publication appartient déjà à une autre action de Pupitre ?
    if ($posts) {
        $liens = [];
        foreach (bd_lignes('SELECT id, communication_id FROM posts_sociaux WHERE id IN (' . implode(',', array_map(fn($p) => (int) $p['id'], $posts)) . ')') as $x) $liens[(int) $x['id']] = $x['communication_id'];
        foreach ($posts as &$p) $p['communication_id'] = $liens[(int) $p['id']] ?? null;
        unset($p);
    }
    return $ctx['comptes'][$reseau] = $posts;
}

// ---------- Ranger le verdict ----------

/** Le dernier verdict de l'action, rappelé tel quel (aucun appel n'a été fait). */
function controle_rappel(array $a, ?string $message = null, string $code = ''): array
{
    $etat = (string) ($a['controle'] ?? '');
    return ['etat' => $etat !== '' ? $etat : 'inconnu', 'code' => $code !== '' ? $code : (string) ($a['controle_code'] ?? ''), 'message' => $message ?? (string) ($a['controle_message'] ?? ''), 'ignore' => true];
}

/**
 * Range le verdict sur l'action. Un « ok » remplit ce que l'on ignorait : statut « publiée », date réelle de publication, adresse, référence ;
 * une action déjà « publiée » à la main garde sa date et son adresse. Le journal ne note que les changements d'état, jamais chaque passage.
 */
function controle_ecrire(array $a, array $r): void
{
    $id = (int) $a['id'];
    $maintenant = date('Y-m-d H:i:s');
    if ($r['etat'] === 'inconnu') {
        // pas de verdict : l'état reste ; un passage sans résultat est noté pour la cadence, jamais un échec de l'API
        if (!empty($r['passage'])) bd_modifier('communications', ['controle_le' => $maintenant], ['id' => $id]);
        return;
    }
    $libelle = (CANAUX[$a['canal']][0] ?? $a['canal']) . ' · ' . communication_libelle($a);
    $maj = ['controle' => $r['etat'], 'controle_code' => mb_substr((string) $r['code'], 0, 30), 'controle_message' => mb_substr((string) $r['message'], 0, 500), 'controle_le' => $maintenant];
    $note = ' : contrôle de la parution';
    if ($r['etat'] === 'ok' && !empty($r['trouve'])) {
        $t = $r['trouve'];
        if ($a['statut'] !== 'publiee') { $maj['statut'] = 'publiee'; $maj['publiee_le'] = $t['quand']; $note = ' : retrouvée par le contrôle automatique'; }
        elseif (empty($a['publiee_le'])) $maj['publiee_le'] = $t['quand'];
        if (trim((string) $a['lien']) === '' && $t['lien'] !== '') $maj['lien'] = mb_substr($t['lien'], 0, 500);
        if (trim((string) $a['reference_externe']) === '' && $t['reference'] !== '') $maj['reference_externe'] = mb_substr($t['reference'], 0, 190);
        if (trim((string) $a['marque']) === '') $maj['marque'] = metricool_marque()['id'];
    }
    // le post programmé repéré est retenu par sa référence : les contrôles suivants le relisent par son identifiant, même si son texte change
    // (un post disparu de Metricool et reprogrammé sous un autre identifiant remplace l'ancienne référence « mc: »)
    $ancienne = trim((string) ($maj['reference_externe'] ?? $a['reference_externe']));
    if (!empty($r['pointe']) && str_starts_with((string) $r['pointe'], 'mc:') && ($ancienne === '' || str_starts_with($ancienne, 'mc:'))) $maj['reference_externe'] = mb_substr($r['pointe'], 0, 190);
    $change = ($a['controle'] ?? '') !== $maj['controle'] || ($a['controle_code'] ?? '') !== $maj['controle_code'] || ($a['controle_message'] ?? '') !== $maj['controle_message'] || isset($maj['statut']);
    if ($change) {
        objet_enregistrer('communications', $id, $maj, 'communication', $libelle . $note . ' (' . $r['etat'] . ')');
        $GLOBALS['donnees_modifiees'] = true;
    } else {
        bd_modifier('communications', ['controle_le' => $maintenant], ['id' => $id]);
    }
    // la publication retrouvée sur le compte est « de Pupitre » : elle se rattache à l'action, avec son concert
    if ($r['etat'] === 'ok' && !empty($r['trouve'])) {
        $post = (int) ($r['trouve']['post_id'] ?? 0);
        if (!$post && ($r['trouve']['fournisseur_id'] ?? '') !== '') $post = (int) bd_valeur('SELECT id FROM posts_sociaux WHERE marque = ? AND reseau = ? AND identifiant = ?', [metricool_marque()['id'], $a['canal'], $r['trouve']['fournisseur_id']]);
        if ($post) {
            $concert = bd_valeur('SELECT concert_id FROM communications_concerts WHERE communication_id = ? ORDER BY concert_id LIMIT 1', [$id]);
            bd_requete('UPDATE posts_sociaux SET communication_id = ?, concert_id = ? WHERE id = ? AND communication_id IS NULL', [$id, $concert ?: null, $post]);
        }
    }
}

// ---------- L'échec de l'API : noté, jamais confondu avec un KO ----------

/** Metricool n'a pas répondu au dernier contrôle, il y a moins de dix minutes ? Le lot suivant attend. */
function controle_echec_recent(): bool
{
    $le = reglage('controle_erreur_le');
    return $le !== '' && strtotime($le) > time() - 600;
}

function controle_echec_noter(string $message): void
{
    reglage_ecrire('controle_erreur', mb_substr($message, 0, 300));
    reglage_ecrire('controle_erreur_le', date('Y-m-d H:i:s'));
    $GLOBALS['donnees_modifiees'] = true;
}

function controle_echec_effacer(): void
{
    if (reglage('controle_erreur') === '' && reglage('controle_erreur_le') === '') return;
    reglage_ecrire('controle_erreur', '');
    reglage_ecrire('controle_erreur_le', '');
    $GLOBALS['donnees_modifiees'] = true;
}

// ---------- Ce qu'il y a à contrôler, et quand ----------

/**
 * Cette action est-elle à contrôler maintenant ? Oui dans les DUREE_CONTROLE heures qui suivent son heure prévue, dix minutes après elle ; pas si elle est
 * déjà « ok » ; pas avant la cadence (dix minutes tant qu'elle est en attente, trente sinon). Une action déjà « publiée » à la main n'est contrôlée que
 * si elle ne l'a pas encore été. $forcer : sans cadence ni délai.
 */
function publication_controle_du(array $a, ?int $maintenant = null, bool $forcer = false): bool
{
    $maintenant ??= time();
    if (!in_array($a['canal'] ?? '', controle_canaux(), true) || !in_array($a['statut'] ?? '', ['programmee', 'a_preparer', 'publiee'], true)) return false;
    $t = controle_heure($a);
    if (!$t) return false;
    if ($forcer) return true;
    $etat = (string) ($a['controle'] ?? '');
    if ($etat === 'ok') return false;
    if (($a['statut'] ?? '') === 'publiee' && $etat !== '') return false;
    if ($maintenant < $t + DELAI_PREMIER_CONTROLE * 60 || $maintenant > $t + DUREE_CONTROLE * 3600) return false;
    $dernier = !empty($a['controle_le']) ? strtotime($a['controle_le']) : 0;
    return !$dernier || $maintenant - $dernier >= ($etat === 'attente' ? CADENCE_CONTROLE_ATTENTE : CADENCE_CONTROLE_KO);
}

/** Les actions à contrôler maintenant (sans rien appeler) : celles dont l'heure est venue et que la cadence autorise. */
function publications_a_controler(bool $forcer = false): array
{
    if (!bd_colonne_existe('communications', 'controle')) return [];
    $canaux = controle_canaux();
    if (!$canaux) return [];
    $maintenant = time();
    $de = date('Y-m-d H:i:s', $maintenant - DUREE_CONTROLE * 3600);
    $a = date('Y-m-d H:i:s', $maintenant - DELAI_PREMIER_CONTROLE * 60);
    $lignes = bd_lignes('SELECT * FROM communications WHERE canal IN (' . implode(',', array_fill(0, count($canaux), '?')) . ") AND controle <> 'ok' AND (
            (statut IN ('programmee', 'a_preparer') AND prevue_le BETWEEN ? AND ?) OR (statut = 'publiee' AND controle = '' AND COALESCE(publiee_le, prevue_le) BETWEEN ? AND ?)
        ) ORDER BY prevue_le, id", array_merge($canaux, [$de, $a, $de, $a]));
    return array_values(array_filter($lignes, fn($x) => publication_controle_du($x, $maintenant, $forcer)));
}

// ---------- Les points d'entrée ----------

/**
 * Contrôle un lot d'actions. Rend ['bilan' => [controlees, ok, ko, attente, inconnu], 'resultats' => [identifiant => verdict], 'inactif' => la raison ou null].
 * Un seul calendrier de Metricool est lu pour tout le lot, et chaque réseau n'est relu qu'au besoin.
 */
function controler_actions(array $actions, bool $forcer = false): array
{
    $sortie = ['bilan' => ['controlees' => 0, 'ok' => 0, 'ko' => 0, 'attente' => 0, 'inconnu' => 0], 'resultats' => [], 'inactif' => null];
    $raison = controle_actif();
    if ($raison !== '') {
        $sortie['inactif'] = $raison;
        foreach ($actions as $a) $sortie['resultats'][(int) $a['id']] = ['etat' => 'inconnu', 'code' => 'inactif', 'message' => $raison, 'ignore' => true];
        return $sortie;
    }
    $verrou = fopen(dossier(STOCKAGE . '/journaux') . '/controle.verrou', 'c');
    if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB)) {
        // un autre contrôle tourne (le cron, ou la page web qui l'a lancé) : il fait le travail
        foreach ($actions as $a) $sortie['resultats'][(int) $a['id']] = controle_rappel($a, 'Un contrôle est déjà en cours : réessayez dans un instant.', 'occupe');
        $sortie['occupe'] = true;
        if ($verrou) fclose($verrou);
        return $sortie;
    }
    try {
        return controler_actions_verrouille($actions, $forcer, $sortie);
    } finally {
        flock($verrou, LOCK_UN);
        fclose($verrou);
    }
}

/** controler_actions(), le verrou pris. */
function controler_actions_verrouille(array $actions, bool $forcer, array $sortie): array
{
    $marque = metricool_marque()['id'];
    $maintenant = time();
    $a_faire = [];
    foreach ($actions as $a) {
        $id = (int) $a['id'];
        if (!in_array($a['canal'], controle_canaux(), true)) { $sortie['resultats'][$id] = controle_rappel($a, 'Ce réseau ne se contrôle pas.', 'reseau'); continue; }
        if (!controle_heure($a)) { $sortie['resultats'][$id] = controle_rappel($a, 'Aucune date prévue : rien à contrôler.', 'sans_date'); continue; }
        if (!$forcer && !publication_controle_du($a, $maintenant)) { $sortie['resultats'][$id] = controle_rappel($a); continue; }
        $a_faire[] = $a;
    }
    if (!$a_faire) return $sortie;
    if (!$forcer && controle_echec_recent()) {
        foreach ($a_faire as $a) $sortie['resultats'][(int) $a['id']] = controle_rappel($a, 'Le contrôle attend : Metricool n\'a pas répondu à la dernière tentative.', 'injoignable');
        return $sortie;
    }

    $heures = array_map('controle_heure', $a_faire);
    $ctx = ['marque' => $marque, 'programmes' => null, 'comptes' => [], 'echecs' => [], 'depuis' => min($heures) - 86400, 'pris' => []];
    [$programmes, $erreur] = metricool_programmes($marque, date('Y-m-d H:i:s', min($heures) - 86400), date('Y-m-d H:i:s', max($heures) + 86400));
    if ($erreur !== '') $ctx['echecs']['programmes'] = $erreur; else $ctx['programmes'] = $programmes;

    $echec = '';
    foreach ($a_faire as $a) {
        $r = controle_action($a, $ctx, $maintenant);
        controle_ecrire($a, $r);
        $sortie['resultats'][(int) $a['id']] = $r;
        if ($r['etat'] === 'ok' && !empty($r['trouve']['cle'])) $ctx['pris'][$r['trouve']['cle']] = true;
        $sortie['bilan']['controlees']++;
        $sortie['bilan'][$r['etat']]++;
        if (!empty($r['echec']) && $echec === '') $echec = (string) $r['echec'];
    }
    if ($echec !== '') controle_echec_noter($echec); else controle_echec_effacer();
    return $sortie;
}

/** Contrôle UNE action (le bouton « Contrôler maintenant » passe $forcer). Rend ['etat' => ok|ko|attente|inconnu, 'code', 'message', …]. */
function publication_controler(int $id, bool $forcer = false): array
{
    $a = bd_ligne('SELECT * FROM communications WHERE id = ?', [$id]);
    if (!$a) return ['etat' => 'inconnu', 'code' => 'introuvable', 'message' => 'Action introuvable.'];
    $r = controler_actions([$a], $forcer);
    return $r['resultats'][$id] ?? ['etat' => 'inconnu', 'code' => '', 'message' => 'Rien à contrôler.'];
}

/**
 * Le lot du cron : contrôle les actions dont l'heure est venue (aucun appel à Metricool s'il n'y en a aucune). Rend le bilan
 * ['controlees', 'ok', 'ko', 'attente', 'inconnu'] ; si le contrôle ne peut pas tourner (Metricool non relié, base pas à niveau) : + 'inactif' => la raison, et rien n'est marqué ;
 * si un autre contrôle tourne déjà (verrou) : + 'occupe' => true, et rien n'est fait.
 */
function publications_controler(bool $forcer = false): array
{
    $bilan = ['controlees' => 0, 'ok' => 0, 'ko' => 0, 'attente' => 0, 'inconnu' => 0];
    $raison = controle_actif();
    if ($raison !== '') return $bilan + ['inactif' => $raison];
    $actions = publications_a_controler($forcer);
    if (!$actions) return $bilan;
    $r = controler_actions($actions, $forcer);
    return $r['bilan'] + ($r['inactif'] !== null ? ['inactif' => $r['inactif']] : []) + (!empty($r['occupe']) ? ['occupe' => true] : []);
}

/**
 * Pour travaux_reguliers() : au cron, contrôle ; sur le web (tableau de bord), ne bloque jamais la page sur un appel réseau : s'il y a des actions à
 * contrôler, démarre le script du cron en arrière-plan. Rend le nombre d'actions contrôlées (0 sur le web).
 */
function publications_controle_lancer(): int
{
    if (controle_actif() !== '') return 0;
    if (en_cli() || cron_en_tour()) return (int) (publications_controler()['controlees'] ?? 0);
    if (publications_a_controler()) taches_lancer_en_fond();
    return 0;
}

// ---------- Ce que l'écran montre ----------

/** Libellé et puce de chaque code de verdict (le « %s » est le réseau). */
const CONTROLE_CODES = [
    'retrouvee' => ['Retrouvée sur %s', 'puce--ok'], 'retrouvee_modifiee' => ['Retrouvée sur %s (texte modifié)', 'puce--ok'],
    'attente' => ['En attente de parution', 'puce--alerte'], 'programmee_metricool' => ['Programmée dans Metricool', 'puce--alerte'], 'attente_metricool' => ['En attente dans Metricool', 'puce--alerte'],
    'confirmer' => ['À confirmer sur le téléphone', 'puce--alerte'],
    'erreur' => ['Erreur signalée par Metricool', 'puce--erreur'], 'bloquee' => ['Bloquée dans Metricool', 'puce--erreur'], 'brouillon' => ['Restée en brouillon dans Metricool', 'puce--erreur'],
    'jamais_confirmee' => ['Jamais confirmée sur le téléphone', 'puce--erreur'], 'differente' => ['Publication différente de celle prévue', 'puce--erreur'], 'manquante' => ['Non retrouvée sur %s', 'puce--erreur'],
];

/**
 * Le contrôle d'une action, prêt à s'afficher : ['etat' => '' | attente | ok | ko, 'applicable' => bool (faux : rien à montrer, une lettre par exemple),
 * 'puce' => classe de la puce, 'libelle' => « Retrouvée sur Instagram », 'detail' => la phrase, 'le' => date du dernier contrôle ou null, 'code' => …].
 * Un « KO » rendu avant l'heure prévue actuelle (l'action a été reportée depuis) est périmé : l'action redevient « non contrôlée ».
 */
function publication_controle_resume(array $a): array
{
    $r = ['etat' => '', 'applicable' => false, 'puce' => 'puce', 'libelle' => '', 'detail' => '', 'le' => null, 'code' => ''];
    if (!in_array($a['canal'] ?? '', controle_canaux(), true)) return $r;
    $etat = (string) ($a['controle'] ?? '');
    $le = !empty($a['controle_le']) ? (string) $a['controle_le'] : null;
    $t = controle_heure($a);
    $nom = RESEAUX_SOCIAUX[$a['canal']] ?? $a['canal'];
    if ($etat === 'ko' && $t && $le && strtotime($le) < $t) $etat = '';
    if (($a['statut'] ?? '') === 'publiee' && $etat !== 'ok') $etat = '';                      // confirmée à la main : un ancien « KO » ou « en attente » ne vaut plus
    if ($etat === '' && ($a['statut'] ?? '') === 'a_preparer') return $r;                     // le contrôle commence quand l'action est programmée
    $r['applicable'] = true;
    if ($etat !== '') {
        $code = (string) ($a['controle_code'] ?? '');
        [$libelle, $puce] = CONTROLE_CODES[$code] ?? [['ok' => 'Retrouvée sur %s', 'ko' => 'Publication KO', 'attente' => 'En attente de parution'][$etat], ['ok' => 'puce--ok', 'ko' => 'puce--erreur', 'attente' => 'puce--alerte'][$etat]];
        return ['etat' => $etat, 'applicable' => true, 'puce' => $puce, 'libelle' => sprintf($libelle, $nom), 'detail' => (string) ($a['controle_message'] ?? ''), 'le' => $le, 'code' => $code];
    }
    if (($a['statut'] ?? '') === 'publiee') { $r['libelle'] = 'Parution confirmée à la main'; $r['detail'] = 'Aucun contrôle n\'a retrouvé cette publication sur ' . $nom . '.'; return $r; }
    $raison = controle_actif();
    if ($raison !== '') { $r['libelle'] = 'Non contrôlée'; $r['detail'] = $raison . ' La parution se confirme à la main : statut « Publiée » et date de publication.'; return $r; }
    if ($t && $t > time()) { $r['libelle'] = 'Contrôle à l\'heure prévue'; $r['detail'] = 'Pupitre vérifiera la parution sur Metricool ' . controle_quand(date('Y-m-d H:i:s', $t)) . ', et remplira lui-même la date de publication.'; return $r; }
    $r['libelle'] = 'Contrôle en attente';
    $r['detail'] = 'Prochain passage des tâches de fond (cron), ou « Contrôler maintenant ».';
    return $r;
}
