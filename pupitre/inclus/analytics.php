<?php
/**
 * Statistiques du site (13/12/2026) : Pupitre LIT Google Analytics 4, il n'y écrit rien. Écran : Site internet ›
 * Statistiques du site (pages/site/statistiques.php).
 *
 * Liaison : l'API « Google Analytics Data » (v1beta), au nom d'un COMPTE DE SERVICE Google (une identité de robot, avec
 * une clé en fichier JSON), ajouté comme « Lecteur » de la propriété GA4. Aucun mot de passe de personne, aucun écran
 * de consentement Google. Deux lignes dans pupitre/.env :
 *
 *     GA_PROPRIETE=123456789                    le numéro de la propriété GA4 (Administration › Détails de la propriété)
 *     GA_CLE=stockage/secrets/ga.json           le fichier de clé du compte de service (chemin absolu, ou depuis pupitre/)
 *
 * Le fichier de clé reste sur le serveur : il n'est ni versionné, ni dans un paquet de dépôt, ni affiché. stockage/ est
 * fermé au web (.htaccess). GA_URL remplace l'adresse de l'API pour les essais, et seulement vers ce poste (http://127.0.0.1:<port>).
 *
 * Échanges : un jeton d'accès d'une heure (JWT signé RS256, portée « analytics.readonly »), gardé dans
 * stockage/cache/ ; puis UN appel batchRunReports par lecture (cinq rapports : totaux de la période et de la précédente,
 * jour par jour, pages, pays, canaux). Le résultat est gardé une heure (GA_CACHE) : rouvrir l'écran ne rappelle pas Google.
 *
 * Ce module ne pose AUCUN traceur sur le site : il lit ce que Google Analytics a mesuré. La mesure elle-même (la balise
 * du site, et le consentement des visiteurs qu'elle demande) est une autre affaire, à décider avant.
 */

defined('PUPITRE') or exit;

const GA_API = 'https://analyticsdata.googleapis.com';
const GA_JETON = 'https://oauth2.googleapis.com/token';
const GA_PORTEE = 'https://www.googleapis.com/auth/analytics.readonly';
const GA_CACHE = 3600;
/** Les périodes proposées : nombre de jours => libellé. La période précédente, de même durée, sert de comparaison. */
const GA_PERIODES = [7 => '7 jours', 28 => '28 jours', 90 => '90 jours', 365 => '12 mois'];
/** Les mesures des totaux : nom dans l'API => [libellé, nature]. */
const GA_MESURES = [
    'activeUsers' => ['Visiteurs', 'nombre'],
    'sessions' => ['Visites', 'nombre'],
    'screenPageViews' => ['Pages vues', 'nombre'],
    'averageSessionDuration' => ['Durée moyenne d\'une visite', 'duree'],
];

/** Le fichier de clé du compte de service, lu : ['client_email', 'private_key', 'token_uri'] ; null s'il manque ou ne convient pas. */
function ga_cle(): ?array
{
    $chemin = env('GA_CLE');
    if ($chemin === '') return null;
    if ($chemin[0] !== '/' && !preg_match('/^[A-Za-z]:[\\\\\/]/', $chemin)) $chemin = RACINE . '/' . $chemin;
    if (!is_file($chemin) || !is_readable($chemin)) return null;
    $c = json_decode((string) file_get_contents($chemin), true);
    if (!is_array($c) || empty($c['client_email']) || empty($c['private_key'])) return null;
    // l'adresse du jeton est celle de Google ; une autre n'est suivie que sur ce poste (essais) : la clé ne signe rien pour un tiers
    $jeton = (string) ($c['token_uri'] ?? '');
    if (!ga_locale($jeton)) $jeton = GA_JETON;
    return ['client_email' => (string) $c['client_email'], 'private_key' => (string) $c['private_key'], 'token_uri' => $jeton];
}

/** Une adresse de ce poste (http://127.0.0.1:<port>) : la seule qui puisse remplacer celles de Google, pour les essais. */
function ga_locale(string $url): bool
{
    return (bool) preg_match('#^http://127\.0\.0\.1:\d+(/|$)#', $url);
}

/** L'adresse de l'API. GA_URL ne sert qu'aux essais, sur une fausse API de ce poste : toute autre adresse est ignorée. */
function ga_adresse(): string
{
    $u = env('GA_URL');
    return ga_locale($u) ? rtrim($u, '/') : GA_API;
}

/** Ce qui manque pour lire Google Analytics ; '' si tout y est. Ne cite jamais le contenu de la clé. */
function ga_manque(): string
{
    if (!preg_match('/^\d{4,}$/', env('GA_PROPRIETE'))) return 'GA_PROPRIETE (le numéro de la propriété GA4) n\'est pas renseigné dans pupitre/.env.';
    if (env('GA_CLE') === '') return 'GA_CLE (le fichier de clé du compte de service) n\'est pas renseigné dans pupitre/.env.';
    if (!ga_cle()) return 'Le fichier de clé désigné par GA_CLE est introuvable ou n\'est pas une clé de compte de service.';
    if (!function_exists('openssl_sign')) return 'L\'extension OpenSSL de PHP manque sur ce serveur.';
    return '';
}

function ga_configure(): bool
{
    return ga_manque() === '';
}

/** Le dossier du cache (créé au besoin, fermé au web comme tout stockage/). */
function ga_cache(string $nom): string
{
    $d = RACINE . '/stockage/cache';
    if (!is_dir($d)) @mkdir($d, 0770, true);
    return $d . '/' . $nom;
}

function ga_base64(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

/** Un appel HTTP en JSON ou en formulaire : [code, corps décodé ou null, erreur cURL]. */
function ga_http(string $url, $corps, array $entetes): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corps, CURLOPT_HTTPHEADER => $entetes, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10]);
    $r = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erreur = curl_errno($ch) ? curl_error($ch) : '';
    curl_close($ch);
    return [$code, is_string($r) ? json_decode($r, true) : null, $erreur];
}

/** Le jeton d'accès : [jeton, erreur]. Gardé jusqu'à cinq minutes avant sa fin. */
function ga_jeton(): array
{
    $cle = ga_cle();
    if (!$cle) return ['', ga_manque()];
    $fichier = ga_cache('ga-jeton-' . substr(sha1($cle['client_email'] . ga_adresse()), 0, 12) . '.json');
    $garde = is_file($fichier) ? json_decode((string) file_get_contents($fichier), true) : null;
    if (is_array($garde) && !empty($garde['jeton']) && (int) ($garde['fin'] ?? 0) > time() + 300) return [(string) $garde['jeton'], ''];
    $t = time();
    $a_signer = ga_base64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . ga_base64(json_encode(['iss' => $cle['client_email'], 'scope' => GA_PORTEE, 'aud' => $cle['token_uri'], 'iat' => $t, 'exp' => $t + 3600]));
    $signature = '';
    if (!@openssl_sign($a_signer, $signature, $cle['private_key'], OPENSSL_ALGO_SHA256)) return ['', 'La clé du compte de service est illisible : téléchargez-en une nouvelle (format JSON) depuis Google Cloud.'];
    [$code, $r, $erreur] = ga_http($cle['token_uri'], http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $a_signer . '.' . ga_base64($signature)]), ['Content-Type: application/x-www-form-urlencoded']);
    if ($erreur !== '' || $code !== 200 || empty($r['access_token'])) {
        journal_fichier('erreurs', 'analytics : jeton refusé (HTTP ' . $code . ($erreur !== '' ? ', ' . $erreur : '') . ')');
        return ['', $erreur !== '' ? 'Google ne répond pas (' . $erreur . ').' : 'Google refuse la clé du compte de service (HTTP ' . $code . ') : elle a peut-être été supprimée. Téléchargez-en une nouvelle.'];
    }
    @file_put_contents($fichier, json_encode(['jeton' => $r['access_token'], 'fin' => $t + (int) ($r['expires_in'] ?? 3600)]), LOCK_EX);
    @chmod($fichier, 0600);
    return [(string) $r['access_token'], ''];
}

/** Envoie des rapports (batchRunReports, cinq au plus) : [rapports, erreur]. */
function ga_rapports(array $requetes): array
{
    [$jeton, $erreur] = ga_jeton();
    if ($erreur !== '') return [null, $erreur];
    $url = ga_adresse() . '/v1beta/properties/' . env('GA_PROPRIETE') . ':batchRunReports';
    [$code, $r, $erreur] = ga_http($url, json_encode(['requests' => $requetes]), ['Authorization: Bearer ' . $jeton, 'Content-Type: application/json']);
    if ($erreur !== '') return [null, 'Google Analytics ne répond pas (' . $erreur . ').'];
    if ($code !== 200 || !is_array($r['reports'] ?? null)) {
        $statut = (string) ($r['error']['status'] ?? '');
        $message = (string) ($r['error']['message'] ?? '');
        journal_fichier('erreurs', 'analytics : HTTP ' . $code . ' ' . $statut);
        $compte = ga_cle()['client_email'] ?? '';
        if ($code === 403 && (stripos($message, 'has not been used') !== false || stripos($message, 'disabled') !== false)) return [null, 'L\'API « Google Analytics Data » n\'est pas activée dans le projet Google Cloud du compte de service. Activez-la, puis réessayez dans quelques minutes.'];
        if ($code === 403) return [null, 'Le compte de service n\'a pas accès à la propriété ' . env('GA_PROPRIETE') . '. Dans Google Analytics › Administration › Gestion des accès à la propriété, ajoutez ' . $compte . ' avec le rôle « Lecteur ».'];
        if ($code === 404 || $code === 400) return [null, 'Google Analytics ne reconnaît pas la propriété ' . env('GA_PROPRIETE') . ' (HTTP ' . $code . ') : vérifiez GA_PROPRIETE. C\'est le numéro de la propriété GA4, pas l\'identifiant de mesure « G-… ».'];
        if ($code === 429) return [null, 'Google Analytics limite les lectures pour le moment : réessayez dans une heure.'];
        return [null, 'Google Analytics a répondu par une erreur (HTTP ' . $code . ').'];
    }
    return [$r['reports'], ''];
}

/** Les lignes d'un rapport : [[dimensions…], [mesures…]], les mesures en nombres. */
function ga_lignes(?array $rapport): array
{
    $lignes = [];
    foreach (is_array($rapport['rows'] ?? null) ? $rapport['rows'] : [] as $l) {
        $lignes[] = [array_map(fn($v) => (string) ($v['value'] ?? ''), $l['dimensionValues'] ?? []), array_map(fn($v) => (float) ($v['value'] ?? 0), $l['metricValues'] ?? [])];
    }
    return $lignes;
}

/**
 * Les statistiques d'une période de $jours jours, jusqu'à hier (la journée en cours n'est pas finie). Rend :
 *   ['erreur' => '', 'lu_le' => horodatage, 'du', 'au', 'totaux' => [mesure => valeur], 'avant' => [mesure => valeur],
 *    'jours' => [[date, visiteurs, visites, pages vues]], 'pages' => [[chemin, titre, vues, visiteurs]],
 *    'pays' => [[pays, visiteurs]], 'canaux' => [[canal, visites]]]
 * ou ['erreur' => pourquoi]. $frais : sans le cache.
 */
function ga_statistiques(int $jours = 28, bool $frais = false): array
{
    if (!isset(GA_PERIODES[$jours])) $jours = 28;
    if (!ga_configure()) return ['erreur' => ga_manque()];
    $fichier = ga_cache('ga-stats-' . substr(sha1(env('GA_PROPRIETE') . ga_adresse()), 0, 12) . '-' . $jours . '.json');
    if (!$frais && is_file($fichier) && filemtime($fichier) > time() - GA_CACHE) {
        $garde = json_decode((string) file_get_contents($fichier), true);
        if (is_array($garde) && ($garde['du'] ?? '') === date('Y-m-d', strtotime('-' . $jours . ' days'))) return $garde;
    }
    $au = date('Y-m-d', strtotime('-1 day'));
    $du = date('Y-m-d', strtotime('-' . $jours . ' days'));
    $periode = ['startDate' => $du, 'endDate' => $au];
    $avant = ['startDate' => date('Y-m-d', strtotime('-' . (2 * $jours) . ' days')), 'endDate' => date('Y-m-d', strtotime('-' . ($jours + 1) . ' days'))];
    $mesures = fn(array $noms) => array_map(fn($n) => ['name' => $n], $noms);
    $tri = fn(string $mesure) => [['metric' => ['metricName' => $mesure], 'desc' => true]];
    [$rapports, $erreur] = ga_rapports([
        ['dateRanges' => [$periode + ['name' => 'periode'], $avant + ['name' => 'avant']], 'metrics' => $mesures(array_keys(GA_MESURES))],
        ['dateRanges' => [$periode], 'dimensions' => [['name' => 'date']], 'metrics' => $mesures(['activeUsers', 'sessions', 'screenPageViews']), 'orderBys' => [['dimension' => ['dimensionName' => 'date']]], 'limit' => 400],
        ['dateRanges' => [$periode], 'dimensions' => [['name' => 'pagePath'], ['name' => 'pageTitle']], 'metrics' => $mesures(['screenPageViews', 'activeUsers']), 'orderBys' => $tri('screenPageViews'), 'limit' => 10],
        ['dateRanges' => [$periode], 'dimensions' => [['name' => 'country'], ['name' => 'countryId']], 'metrics' => $mesures(['activeUsers']), 'orderBys' => $tri('activeUsers'), 'limit' => 10],
        ['dateRanges' => [$periode], 'dimensions' => [['name' => 'sessionDefaultChannelGroup']], 'metrics' => $mesures(['sessions']), 'orderBys' => $tri('sessions'), 'limit' => 8],
    ]);
    if ($erreur !== '') return ['erreur' => $erreur];
    $s = ['erreur' => '', 'lu_le' => date('Y-m-d H:i:s'), 'du' => $du, 'au' => $au, 'jours_periode' => $jours,
        'totaux' => array_fill_keys(array_keys(GA_MESURES), 0.0), 'avant' => array_fill_keys(array_keys(GA_MESURES), 0.0), 'jours' => [], 'pages' => [], 'pays' => [], 'canaux' => []];
    // deux périodes demandées : chaque ligne dit la sienne (« periode », « avant ») dans sa dernière dimension
    foreach (ga_lignes($rapports[0] ?? null) as [$d, $m]) {
        $ou = (end($d) ?: 'periode') === 'avant' ? 'avant' : 'totaux';
        foreach (array_keys(GA_MESURES) as $i => $nom) $s[$ou][$nom] = (float) ($m[$i] ?? 0);
    }
    // jour par jour : les jours sans visite ne sont pas rendus par Google, on les pose à zéro
    $par_jour = [];
    foreach (ga_lignes($rapports[1] ?? null) as [$d, $m]) {
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $d[0] ?? '', $x)) $par_jour["$x[1]-$x[2]-$x[3]"] = [(int) ($m[0] ?? 0), (int) ($m[1] ?? 0), (int) ($m[2] ?? 0)];
    }
    for ($j = $du; $j <= $au; $j = date('Y-m-d', strtotime($j . ' +1 day'))) $s['jours'][] = array_merge([$j], $par_jour[$j] ?? [0, 0, 0]);
    foreach (ga_lignes($rapports[2] ?? null) as [$d, $m]) $s['pages'][] = [$d[0] ?? '', $d[1] ?? '', (int) ($m[0] ?? 0), (int) ($m[1] ?? 0)];
    foreach (ga_lignes($rapports[3] ?? null) as [$d, $m]) $s['pays'][] = [ga_pays((string) ($d[0] ?? ''), (string) ($d[1] ?? '')), (int) ($m[0] ?? 0)];
    foreach (ga_lignes($rapports[4] ?? null) as [$d, $m]) $s['canaux'][] = [$d[0] ?? '', (int) ($m[0] ?? 0)];
    @file_put_contents($fichier, json_encode($s, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $s;
}

/**
 * Le nom d'un pays en français, d'après son code (« DE » → « Allemagne ») quand le serveur sait le dire
 * (extension intl) ; sinon le nom tel que Google Analytics le donne, en anglais.
 */
function ga_pays(string $nom, string $code): string
{
    if ($nom === '' || $nom === '(not set)') return 'Pays inconnu';
    if (preg_match('/^[A-Z]{2}$/', $code) && class_exists('Locale')) {
        $fr = \Locale::getDisplayRegion('-' . $code, 'fr');
        if (is_string($fr) && $fr !== '' && $fr !== $code) return $fr;
    }
    return $nom;
}

/** Une mesure en clair : « 1 234 », « 2 min 05 s ». */
function ga_valeur(string $mesure, float $v): string
{
    if ((GA_MESURES[$mesure][1] ?? '') === 'duree') {
        $s = (int) round($v);
        return $s >= 60 ? intdiv($s, 60) . ' min ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . ' s' : $s . ' s';
    }
    return number_format($v, 0, ',', "\u{202F}");
}

/** L'écart avec la période précédente : « +12 % », « −8 % », « stable », ou '' s'il n'y avait rien à comparer. */
function ga_ecart(float $maintenant, float $avant): string
{
    if ($avant <= 0) return '';
    $e = (int) round(($maintenant - $avant) / $avant * 100);
    return $e === 0 ? 'stable' : ($e > 0 ? '+' : '−') . abs($e) . "\u{00A0}%";
}

/** Les canaux de Google Analytics, en français. */
const GA_CANAUX = ['Direct' => 'Accès direct', 'Organic Search' => 'Moteurs de recherche', 'Organic Social' => 'Réseaux sociaux', 'Referral' => 'Liens depuis d\'autres sites', 'Email' => 'E-mail',
    'Paid Search' => 'Recherche payante', 'Paid Social' => 'Réseaux sociaux payants', 'Organic Video' => 'Vidéo', 'Display' => 'Bannières', 'Unassigned' => 'Non classé', '(other)' => 'Autres'];
