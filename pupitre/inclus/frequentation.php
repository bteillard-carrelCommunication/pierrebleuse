<?php
/**
 * Fréquentation du site public, lue dans Metricool (Pupitre 1.12, 17/12/2026). Écran : Site internet › Statistiques du
 * site (pages/site/statistiques.php). Pupitre LIT, il n'écrit rien chez Metricool.
 *
 * La mesure : le traceur de Metricool, posé sur chaque page du site par la publication (réglage « mesure_metricool »,
 * inclus/site/mesure.php), sans cookie. La lecture : l'API de Metricool, avec la liaison qui sert déjà aux réseaux
 * sociaux (METRICOOL_JETON et METRICOOL_UTILISATEUR dans pupitre/.env, inclus/metricool.php), et toujours la marque des
 * VRAIS comptes de l'artiste (Réglages › Metricool), quel que soit le mode : le site se mesure là, et lire ne change rien.
 * Google Analytics, s'il est aussi posé sur le site (avec l'accord des visiteurs), se lit dans Google Analytics même.
 *
 * Ce que l'API rend pour un site (noms relevés le 17/12/2026 dans l'application de Metricool, qui les emploie) :
 *   /stats/timeline/PageViews, /SessionsCount, /Visitors    une valeur par jour : [[jour, "valeur"], …], le jour en
 *                                                          « AAAAMMJJ » ou en horodatage (millisecondes) ;
 *   /stats/distribution/referers, /sources, /country       la période répartie : { clé : nombre }, clés encodées (encode=true) ;
 *                                                          « referers » : les pages vues (l'adresse de chaque page) ;
 *   /stats/rt/values                                        aujourd'hui : Visitors, PageViews, SessionsCount, et
 *                                                          activeVisits (les visiteurs du moment) ;
 *   /v2/analytics/web/inactivity                            { warning, daysWithoutVisits, daysUntilDisconnection } :
 *                                                          Metricool prévient avant de détacher un site qui ne reçoit plus rien.
 * Les visiteurs s'additionnent jour par jour, comme dans Metricool : un visiteur revenu deux jours compte deux fois.
 *
 * Une lecture : huit appels, gardés une heure (FREQUENTATION_CACHE) : rouvrir l'écran ne rappelle pas Metricool. Une
 * lecture qui échoue ne remplace pas ce qui était gardé.
 */

defined('PUPITRE') or exit;

const FREQUENTATION_CACHE = 3600;
/** Les périodes proposées : nombre de jours => libellé. La période précédente, de même durée, sert de comparaison. */
const FREQUENTATION_PERIODES = [7 => '7 jours', 28 => '28 jours', 90 => '90 jours', 365 => '12 mois'];
/** Les mesures des totaux : clé de Pupitre => [libellé, série de l'API]. */
const FREQUENTATION_MESURES = [
    'visiteurs' => ['Visiteurs', 'Visitors'],
    'visites' => ['Visites', 'SessionsCount'],
    'pages' => ['Pages vues', 'PageViews'],
];
/** Les sources les plus courantes, en français ; les autres paraissent telles que Metricool les nomme. */
const FREQUENTATION_SOURCES = ['direct' => 'Accès direct', 'search' => 'Moteurs de recherche', 'social' => 'Réseaux sociaux', 'referral' => 'Liens depuis d\'autres sites',
    'email' => 'E-mail', 'other' => 'Autres', 'others' => 'Autres', 'unknown' => 'Inconnue'];

/** La marque lue : celle des vrais comptes de l'artiste (identifiant Metricool), ou ''. */
function frequentation_marque(): string
{
    return metricool_marque('reel')['id'];
}

/** Ce qui manque pour lire la fréquentation ; '' si tout y est. */
function frequentation_manque(): string
{
    if (!metricool_configure()) return 'Metricool n\'est pas relié à Pupitre : METRICOOL_JETON et METRICOOL_UTILISATEUR manquent dans pupitre/.env.';
    if (frequentation_marque() === '') return 'La marque Metricool des vrais comptes de l\'artiste n\'est pas choisie : Administration › Réglages, carte « Metricool ».';
    return '';
}

/** Un jour rendu par l'API (« 20261216 », ou un horodatage en millisecondes ou en secondes) : « 2026-12-16 », ou null. */
function frequentation_jour($k): ?string
{
    $k = trim((string) $k);
    if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $k, $m)) return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]-$m[2]-$m[3]" : null;
    if (preg_match('/^\d{12,14}$/', $k)) return date('Y-m-d', intdiv((int) $k, 1000));
    if (preg_match('/^\d{9,11}$/', $k)) return date('Y-m-d', (int) $k);
    return null;
}

/** Une série jour par jour de l'API : [« AAAA-MM-JJ » => valeur]. Les points illisibles sont passés. */
function frequentation_serie($d): array
{
    $serie = [];
    foreach (is_array($d) ? $d : [] as $point) {
        if (!is_array($point)) continue;
        $point = array_values($point);
        $jour = frequentation_jour($point[0] ?? '');
        if ($jour === null || !is_numeric($point[1] ?? null)) continue;
        $serie[$jour] = ($serie[$jour] ?? 0) + (float) $point[1];
    }
    return $serie;
}

/**
 * Une répartition de l'API ({ clé encodée : nombre }) : [[clé en clair, nombre]], les plus grands d'abord, $n au plus.
 * $plus : un « + » y vaut une espace (les noms de sources, comme les décode l'application de Metricool ; pas les adresses).
 */
function frequentation_repartition($d, int $n = 10, bool $plus = false): array
{
    $l = [];
    foreach (is_array($d) ? $d : [] as $cle => $v) {
        if (!is_numeric($v) || (float) $v <= 0) continue;
        $cle = trim(rawurldecode($plus ? str_replace('+', ' ', (string) $cle) : (string) $cle));
        $l[$cle] = ($l[$cle] ?? 0) + (int) round((float) $v);
    }
    arsort($l);
    $r = [];
    foreach (array_slice($l, 0, $n, true) as $cle => $v) $r[] = [(string) $cle, $v];
    return $r;
}

/** Une page vue telle que Metricool la donne (son adresse entière) : le chemin seul, « / » pour l'accueil. */
function frequentation_page(string $adresse): string
{
    if (!preg_match('#^https?://#i', $adresse)) return $adresse === '' ? '/' : $adresse;
    $chemin = (string) parse_url($adresse, PHP_URL_PATH);
    $requete = (string) parse_url($adresse, PHP_URL_QUERY);
    $requete = preg_replace('/(^|&)(lang|utm_[a-z]+|fbclid|gclid)=[^&]*/', '', $requete);
    return ($chemin === '' ? '/' : $chemin) . (trim($requete, '&') !== '' ? '?' . trim($requete, '&') : '');
}

/** Le nom d'un pays en français (« FR » → « France ») quand le serveur sait le dire (extension intl) ; sinon tel quel. */
function frequentation_pays(string $pays): string
{
    $pays = trim($pays);
    if ($pays === '' || in_array(strtolower($pays), ['unknown', 'null', '(not set)', '--'], true)) return 'Pays inconnu';
    if (preg_match('/^[A-Za-z]{2}$/', $pays) && class_exists('Locale')) {
        $fr = \Locale::getDisplayRegion('-' . strtoupper($pays), 'fr');
        if (is_string($fr) && $fr !== '' && strcasecmp($fr, $pays) !== 0) return $fr;
    }
    return $pays;
}

/** Une source de visites en français, quand elle est connue. */
function frequentation_source(string $source): string
{
    $s = trim($source);
    return FREQUENTATION_SOURCES[strtolower($s)] ?? ($s === '' ? 'Inconnue' : $s);
}

/** Le dossier du cache (créé au besoin, fermé au web comme tout stockage/). */
function frequentation_cache(string $nom): string
{
    $d = RACINE . '/stockage/cache';
    if (!is_dir($d)) @mkdir($d, 0770, true);
    return $d . '/' . $nom;
}

/**
 * La fréquentation d'une période de $jours jours, jusqu'à hier (la journée en cours n'est pas finie). Rend :
 *   ['erreur' => '', 'lu_le', 'du', 'au', 'jours_periode', 'totaux' => [mesure => valeur], 'avant' => [mesure => valeur],
 *    'jours' => [[date, visiteurs, visites, pages vues]], 'pages' => [[chemin, vues]], 'pays' => [[pays, n]],
 *    'sources' => [[source, n]], 'aujourdhui' => ['visiteurs', 'visites', 'pages', 'en_ligne'],
 *    'inactivite' => ['alerte' => bool, 'jours_sans' => ?int, 'avant_detachement' => ?int]]
 * ou ['erreur' => pourquoi]. $frais : sans le cache.
 */
function frequentation_lire(int $jours = 28, bool $frais = false): array
{
    if (!isset(FREQUENTATION_PERIODES[$jours])) $jours = 28;
    $manque = frequentation_manque();
    if ($manque !== '') return ['erreur' => $manque];
    $marque = frequentation_marque();
    $fichier = frequentation_cache('frequentation-' . substr(sha1($marque . '|' . env('METRICOOL_URL', METRICOOL_API)), 0, 12) . '-' . $jours . '.json');
    $au = date('Y-m-d', strtotime('-1 day'));
    $du = date('Y-m-d', strtotime('-' . $jours . ' days'));
    $garde = is_file($fichier) ? json_decode((string) file_get_contents($fichier), true) : null;
    $garde = is_array($garde) && ($garde['du'] ?? '') === $du ? $garde : null;
    if (!$frais && $garde && filemtime($fichier) > time() - FREQUENTATION_CACHE) return $garde;

    $fuseau = metricool_fuseau();
    $debut_avant = date('Y-m-d', strtotime('-' . (2 * $jours) . ' days'));
    $plage = ['start' => str_replace('-', '', $debut_avant), 'end' => str_replace('-', '', $au), 'timezone' => $fuseau];
    $periode = ['start' => str_replace('-', '', $du), 'end' => str_replace('-', '', $au), 'timezone' => $fuseau, 'encode' => 'true'];
    $series = [];
    foreach (FREQUENTATION_MESURES as $cle => [, $serie]) {
        [$d, $erreur] = metricool_appeler('/stats/timeline/' . $serie, $plage, $marque);
        if ($d === null) return ['erreur' => $erreur, 'garde' => $garde];
        $series[$cle] = frequentation_serie($d);
    }
    $rep = [];
    foreach (['pages' => 'referers', 'sources' => 'sources', 'pays' => 'country'] as $cle => $type) {
        [$d, $erreur] = metricool_appeler('/stats/distribution/' . $type, $periode, $marque);
        if ($d === null) return ['erreur' => $erreur, 'garde' => $garde];
        $rep[$cle] = frequentation_repartition($d, $cle === 'pages' ? 40 : 10, $cle === 'sources');
    }
    // aujourd'hui et l'avertissement d'inactivité : utiles, pas indispensables (leur échec ne fait pas échouer la lecture)
    [$rt] = metricool_appeler('/stats/rt/values', [], $marque);
    [$inactif] = metricool_appeler('/v2/analytics/web/inactivity', [], $marque);

    $s = ['erreur' => '', 'lu_le' => date('Y-m-d H:i:s'), 'du' => $du, 'au' => $au, 'jours_periode' => $jours,
        'totaux' => array_fill_keys(array_keys(FREQUENTATION_MESURES), 0), 'avant' => array_fill_keys(array_keys(FREQUENTATION_MESURES), 0),
        'jours' => [], 'pages' => [], 'pays' => [], 'sources' => [], 'aujourdhui' => null, 'inactivite' => null];
    foreach ($series as $cle => $serie) {
        foreach ($serie as $jour => $v) {
            if ($jour >= $du && $jour <= $au) $s['totaux'][$cle] += (int) round($v);
            elseif ($jour >= $debut_avant && $jour < $du) $s['avant'][$cle] += (int) round($v);
        }
    }
    // jour par jour : les jours sans valeur sont posés à zéro
    for ($j = $du; $j <= $au; $j = date('Y-m-d', strtotime($j . ' +1 day'))) {
        $s['jours'][] = [$j, (int) round($series['visiteurs'][$j] ?? 0), (int) round($series['visites'][$j] ?? 0), (int) round($series['pages'][$j] ?? 0)];
    }
    // les pages : regroupées par chemin (une même page vue sous plusieurs adresses : avec ou sans www, ?lang=…)
    $pages = [];
    foreach ($rep['pages'] as [$adresse, $n]) {
        $chemin = frequentation_page($adresse);
        $pages[$chemin] = ($pages[$chemin] ?? 0) + $n;
    }
    arsort($pages);
    foreach (array_slice($pages, 0, 10, true) as $chemin => $n) $s['pages'][] = [(string) $chemin, $n];
    $s['pays'] = array_map(fn($l) => [frequentation_pays($l[0]), $l[1]], $rep['pays']);
    $s['sources'] = array_map(fn($l) => [frequentation_source($l[0]), $l[1]], $rep['sources']);
    if (is_array($rt)) {
        $s['aujourdhui'] = ['visiteurs' => (int) ($rt['Visitors'] ?? 0), 'visites' => (int) ($rt['SessionsCount'] ?? 0), 'pages' => (int) ($rt['PageViews'] ?? 0), 'en_ligne' => (int) ($rt['activeVisits'] ?? 0)];
    }
    if (is_array($inactif) && array_key_exists('warning', $inactif)) {
        $s['inactivite'] = ['alerte' => (bool) $inactif['warning'],
            'jours_sans' => is_numeric($inactif['daysWithoutVisits'] ?? null) ? (int) $inactif['daysWithoutVisits'] : null,
            'avant_detachement' => is_numeric($inactif['daysUntilDisconnection'] ?? null) ? (int) $inactif['daysUntilDisconnection'] : null];
    }
    @file_put_contents($fichier, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    return $s;
}

/** Un nombre en clair : « 1 234 ». */
function frequentation_nombre(float $v): string
{
    return number_format($v, 0, ',', "\u{202F}");
}

/** L'écart avec la période précédente : « +12 % », « −8 % », « stable », ou '' s'il n'y avait rien à comparer. */
function frequentation_ecart(float $maintenant, float $avant): string
{
    if ($avant <= 0) return '';
    $e = (int) round(($maintenant - $avant) / $avant * 100);
    return $e === 0 ? 'stable' : ($e > 0 ? '+' : '−') . abs($e) . "\u{00A0}%";
}
