<?php
/**
 * Metricool, en écriture et pour les comptes (03/12/2026). Jusqu'ici Pupitre ne faisait que LIRE Metricool
 * (inclus/metricool.php). Ce fichier ajoute deux choses.
 *
 * 1. ENVOYER UNE ACTION À METRICOOL, depuis sa fiche : « Programmer dans Metricool » ou « Envoyer en brouillon ».
 *    POST /v2/scheduler/posts (date et fuseau, texte, réseau, médias). Garde-fous :
 *      - l'écriture est ARRÊTÉE par défaut (réglage `metricool_ecriture` : '' arrêtée, 'test' permise seulement quand
 *        Pupitre est en mode test, donc vers la marque des comptes de test, 'reel' permise aussi vers les vrais comptes) ;
 *        seul un pilote la règle (Administration › Réglages, carte Metricool) ;
 *      - jamais d'envoi automatique : toujours un bouton, sur une action à la fois ;
 *      - réseaux pris en charge : Instagram, Facebook, LinkedIn (METRICOOL_RESEAUX_ECRITS). YouTube demande une vidéo,
 *        un titre et un public : il reste à programmer dans Metricool ;
 *      - une action déjà envoyée ne repart pas : il faut d'abord la retirer de Metricool (DELETE) ;
 *      - Pupitre ne dit « programmée » que si Metricool a accepté ; le contrôle des parutions fait le reste.
 *    Les visuels d'une action ne sont pas publics (ils sont dans stockage/) : Metricool les lit par une adresse signée,
 *    valable sept jours (media-public.php, media_adresse_publique()), et les recopie chez lui (saveExternalMediaFiles).
 *    Il faut donc que Pupitre soit joignable depuis Internet : d'un poste de développement, un envoi part sans visuel
 *    lisible, et Instagram le refusera.
 *
 * 2. LES MESURES DES COMPTES (abonnés, impressions, interactions…), jour par jour : GET /v2/analytics/timelines,
 *    une lecture par réseau et par mesure (METRICOOL_COMPTES), rangées dans `comptes_sociaux_mesures`. Écran
 *    « Comptes sociaux » (pages/communication/comptes_sociaux.php). Relevées chaque nuit avec les publications, et à la
 *    demande. La forme exacte d'une valeur n'étant pas documentée, la lecture est tolérante (mesure_lire_valeur()).
 *
 * Source des formes d'appel : le guide d'intégration de l'API de Metricool et le serveur MCP officiel (relevé du
 * 03/12/2026). Rien de ceci n'a été joué contre le vrai Metricool depuis ce poste : seulement contre le faux
 * (tests/faux-metricool.py). À éprouver sur la marque de test avant tout envoi vers les vrais comptes.
 */

defined('PUPITRE') or exit;

const METRICOOL_RESEAUX_ECRITS = ['instagram', 'facebook', 'linkedin'];
const METRICOOL_ECRITURES = ['' => 'Arrêtée : Pupitre ne fait que lire Metricool', 'test' => 'Permise vers les comptes de test seulement (mode test)', 'reel' => 'Permise, y compris vers les vrais comptes'];
const MEDIA_PUBLIC_DUREE = 604800;      // sept jours : le temps laissé à Metricool pour lire un visuel

/**
 * Les mesures des comptes : réseau => [mesure de Pupitre => [sujet, mesure de Metricool, nature]].
 * nature : « niveau » (un état : on garde la dernière valeur, on compare au début de la période) ou « flux »
 * (une quantité par jour : on additionne sur la période).
 */
const METRICOOL_COMPTES = [
    'instagram' => [
        'abonnes' => ['account', 'followers', 'niveau'],
        'impressions' => ['posts', 'impressions', 'flux'],
        'portee' => ['posts', 'reach', 'flux'],
        'interactions' => ['account', 'postsInteractions', 'flux'],
        'likes' => ['posts', 'likes', 'flux'],
        'publications' => ['account', 'postsCount', 'flux'],
    ],
    'facebook' => [
        'abonnes' => ['account', 'pageFollows', 'niveau'],
        'impressions' => ['account', 'pageImpressions', 'flux'],
        'vues_page' => ['account', 'pageViews', 'flux'],
        'interactions' => ['account', 'postsInteractions', 'flux'],
        'likes' => ['account', 'likes', 'niveau'],
        'publications' => ['account', 'postsCount', 'flux'],
    ],
    'linkedin' => [
        'abonnes' => ['account', 'followers', 'niveau'],
        'impressions' => ['account', 'companyImpressions', 'flux'],
        'interactions' => ['posts', 'interactions', 'flux'],
        'likes' => ['posts', 'likes', 'flux'],
        'publications' => ['posts', 'posts', 'flux'],
    ],
];
const MESURES_COMPTE = [
    'abonnes' => 'Abonnés', 'impressions' => 'Impressions', 'portee' => 'Portée', 'vues_page' => 'Vues de la page',
    'interactions' => 'Interactions', 'likes' => 'Mentions J\'aime', 'publications' => 'Publications',
];

// ------------------------------------------------------------------ écriture

function metricool_ecriture(): string
{
    $e = reglage('metricool_ecriture');
    return isset(METRICOOL_ECRITURES[$e]) ? $e : '';
}

/** Pourquoi Pupitre ne peut pas écrire dans Metricool maintenant ; '' s'il le peut. */
function metricool_ecriture_actif(): string
{
    if (!metricool_configure()) return 'Metricool n\'est pas configuré sur ce poste.';
    $e = metricool_ecriture();
    if ($e === '') return 'L\'écriture vers Metricool est arrêtée : un pilote l\'ouvre dans Administration › Réglages, carte « Metricool ».';
    if ($e === 'test' && metricool_mode() !== 'test') return 'L\'écriture n\'est permise que vers les comptes de test : passez en mode test (Réglages), ou ouvrez-la aussi vers les vrais comptes.';
    if (metricool_marque()['id'] === '') return 'Aucune marque n\'est choisie pour ce mode (Réglages, carte « Metricool »).';
    return '';
}

/** Signature d'une adresse de média : sans secret du serveur, pas d'adresse valable. */
function media_signature(int $id, int $expire): string
{
    $secret = env('CRON_CLE') . '|' . env('BD_MOT_DE_PASSE') . '|' . env('BD_NOM') . '|' . env('METRICOOL_JETON');
    return substr(hash_hmac('sha256', 'media:' . $id . ':' . $expire, $secret), 0, 40);
}

/** Adresse publique, signée et bornée dans le temps, du fichier d'un média ; '' si Pupitre n'a pas d'adresse publique. */
function media_adresse_publique(array $m, int $duree = MEDIA_PUBLIC_DUREE): string
{
    if (!empty($m['url_externe'])) return (string) $m['url_externe'];
    $base = adresse_pupitre();
    if ($base === '' || empty($m['id'])) return '';
    $e = time() + $duree;
    return $base . '/media-public.php?id=' . (int) $m['id'] . '&e=' . $e . '&s=' . media_signature((int) $m['id'], $e);
}

/**
 * Une adresse que seul ce poste peut joindre (localhost, 127.0.0.1, domaine .local ou .test) : Metricool ne la lirait pas.
 * En développement avec ESSAIS_RESEAU_LOCAL=1 (essais contre le faux Metricool), elle est tolérée.
 */
function adresse_du_poste(string $adresse): bool
{
    if (en_dev() && env('ESSAIS_RESEAU_LOCAL') === '1') return false;
    $h = mb_strtolower((string) parse_url($adresse, PHP_URL_HOST));
    return $h === '' || $h === 'localhost' || $h === '::1' || str_starts_with($h, '127.') || (bool) preg_match('/\.(local|localhost|test|lan|internal)$/', $h);
}

/** Les visuels d'une action que Metricool peut recevoir : images et vidéos jointes, dans l'ordre. */
function metricool_medias(array $a): array
{
    $l = [];
    foreach (visuels_de('communications', (int) $a['id']) as $u) {
        $m = $u['media'] ?? null;
        if (!$m || !in_array($m['type'] ?? '', ['image', 'video'], true)) continue;
        $l[] = $m;
    }
    return $l;
}

/** Ce qui empêche d'envoyer CETTE action ; [] si rien. */
function publication_envoi_manques(array $a): array
{
    $m = [];
    if (!in_array($a['canal'], METRICOOL_RESEAUX_ECRITS, true)) return [(CANAUX[$a['canal']][0] ?? $a['canal']) . ' ne s\'envoie pas depuis Pupitre : programmez-le dans Metricool.'];
    if ($a['statut'] === 'publiee') $m[] = 'L\'action est déjà publiée.';
    if (preg_match('/^mc:\d+$/', (string) $a['reference_externe']) && !empty($a['metricool_le'])) $m[] = 'L\'action a déjà été envoyée à Metricool : retirez-la d\'abord pour la renvoyer.';
    $medias = metricool_medias($a);
    if (trim((string) $a['texte']) === '' && !($a['canal'] === 'instagram' && $medias)) $m[] = 'Le texte est vide.';
    if ($a['canal'] === 'instagram' && !$medias) $m[] = 'Instagram demande au moins une image ou une vidéo : joignez un visuel.';
    if (empty($a['prevue_le'])) $m[] = 'La date prévue manque.';
    elseif (strtotime((string) $a['prevue_le']) < time() + 300) $m[] = 'La date prévue est passée, ou trop proche (cinq minutes au moins).';
    foreach ($medias as $x) {
        $adresse = media_adresse_publique($x);
        if ($adresse === '') { $m[] = 'Pupitre n\'a pas d\'adresse publique (APP_URL) : Metricool ne pourrait pas lire les visuels.'; break; }
        if (adresse_du_poste($adresse)) { $m[] = 'Ce Pupitre n\'est pas joignable depuis Internet (adresse locale) : Metricool ne pourrait pas lire les visuels. Envoyez depuis le Pupitre en ligne, ou retirez les visuels.'; break; }
    }
    return $m;
}

/** Le texte d'une publication tel qu'il part : en mode test (comptes de test), il finit par « #test » ; vers les vrais comptes, jamais. */
function publication_texte_envoye(string $texte, ?string $mode = null): string
{
    if (($mode ?? metricool_mode()) !== 'test') return $texte;
    if (preg_match('/(^|\s)' . preg_quote(PUBLICATION_MARQUE_TEST, '/') . '(\s|$)/iu', $texte)) return $texte;
    return rtrim($texte) . (trim($texte) === '' ? '' : "\n\n") . PUBLICATION_MARQUE_TEST;
}

/** Le corps de la demande à Metricool pour une action. */
function metricool_corps(array $a, bool $brouillon = false): array
{
    $medias = metricool_medias($a);
    $video = (bool) array_filter($medias, fn($m) => ($m['type'] ?? '') === 'video');
    $corps = [
        'publicationDate' => ['dateTime' => date('Y-m-d\TH:i:s', strtotime((string) $a['prevue_le'])), 'timezone' => metricool_fuseau()],
        'text' => publication_texte_envoye((string) $a['texte']),
        'providers' => [['network' => $a['canal']]],
        'autoPublish' => true,
        'draft' => $brouillon,
        'shortener' => false,
        'saveExternalMediaFiles' => true,
        'media' => array_values(array_filter(array_map('media_adresse_publique', $medias))),
    ];
    // une vidéo seule part en Reel sur Instagram et Facebook ; sinon une publication ordinaire
    $reel = $video && count($medias) === 1;
    if ($a['canal'] === 'instagram') $corps['instagramData'] = ['type' => $reel ? 'REEL' : 'POST'];
    if ($a['canal'] === 'facebook') $corps['facebookData'] = ['type' => $reel ? 'REEL' : 'POST'];
    if ($a['canal'] === 'linkedin') $corps['linkedinData'] = ['type' => 'post'];
    return $corps;
}

/**
 * Écrit dans Metricool (POST, DELETE). Rend [données, erreur]. Sur un refus, le message de Metricool est rendu
 * (300 caractères au plus) : c'est lui qui dit quoi corriger. Ni le jeton ni le corps ne sont journalisés.
 */
function metricool_ecrire(string $methode, string $chemin, ?array $corps, string $marque): array
{
    if (!metricool_configure()) return [null, 'Metricool n\'est pas configuré.'];
    $params = ['userId' => env('METRICOOL_UTILISATEUR'), 'blogId' => $marque];
    $ch = curl_init(rtrim(env('METRICOOL_URL', METRICOOL_API), '/') . $chemin . '?' . http_build_query($params));
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['X-Mc-Auth: ' . env('METRICOOL_JETON'), 'Accept: application/json', 'Content-Type: application/json'],
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_CUSTOMREQUEST => $methode,
    ];
    if ($corps !== null) $options[CURLOPT_POSTFIELDS] = json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    curl_setopt_array($ch, $options);
    $reponse = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $souci = curl_errno($ch);
    curl_close($ch);
    if ($souci !== 0 || !is_string($reponse)) return [null, 'Metricool ne répond pas (réseau, cURL ' . $souci . '). Rien n\'a été envoyé de sûr : vérifiez dans Metricool avant de recommencer.'];
    $d = json_decode($reponse, true);
    if ($code < 200 || $code >= 300) {
        $dit = '';
        if (is_array($d)) foreach (['message', 'error', 'detail', 'errorMessage'] as $k) if (!empty($d[$k]) && is_string($d[$k])) { $dit = $d[$k]; break; }
        $dit = trim(mb_substr($dit !== '' ? $dit : strip_tags($reponse), 0, 300));
        $quoi = [401 => 'refuse l\'accès', 403 => 'refuse l\'accès', 404 => 'ne connaît pas cette ressource', 429 => 'limite le nombre d\'appels'][$code] ?? 'a refusé la demande';
        return [null, 'Metricool ' . $quoi . ' (' . $code . ')' . ($dit !== '' ? ' : ' . $dit : '.')];
    }
    return [is_array($d) ? (array_key_exists('data', $d) && is_array($d['data']) ? $d['data'] : $d) : [], ''];
}

/** L'identifiant du post que Metricool vient de créer, où qu'il soit dans la réponse ; 0 s'il n'y est pas. */
function metricool_id_cree($d): int
{
    if (!is_array($d)) return 0;
    foreach ([$d['id'] ?? null, $d['postId'] ?? null, $d['data']['id'] ?? null, $d[0]['id'] ?? null] as $x) if (is_numeric($x) && (int) $x > 0) return (int) $x;
    return 0;
}

/**
 * Envoie une action à Metricool. Rend ['ok' => bool, 'message' => …].
 * $brouillon : le post arrive en brouillon dans Metricool (rien ne paraîtra sans un geste là-bas) et l'action reste « à préparer ».
 */
function publication_envoyer_metricool(int $id, bool $brouillon = false): array
{
    $a = communication_lire($id);
    if (!$a) return ['ok' => false, 'message' => 'Action introuvable.'];
    if (($souci = metricool_ecriture_actif()) !== '') return ['ok' => false, 'message' => $souci];
    if ($manques = publication_envoi_manques($a)) return ['ok' => false, 'message' => implode(' ', $manques)];
    $marque = metricool_marque();
    [$d, $erreur] = metricool_ecrire('POST', '/v2/scheduler/posts', metricool_corps($a, $brouillon), $marque['id']);
    if ($d === null) {
        journaliser('envoi', 'communication', $id, ($a['titre'] ?: 'Action ' . $id) . ' : envoi à Metricool refusé', null, ['reseau' => $a['canal'], 'marque' => $marque['nom'] ?: $marque['id'], 'erreur' => mb_substr($erreur, 0, 300)]);
        return ['ok' => false, 'message' => $erreur];
    }
    $post = metricool_id_cree($d);
    $maj = ['metricool_le' => date('Y-m-d H:i:s'), 'metricool_etat' => $brouillon ? 'brouillon' : 'programmee', 'marque' => $marque['id']];
    if ($post) $maj['reference_externe'] = 'mc:' . $post;
    if (!$brouillon) $maj['statut'] = 'programmee';
    bd_modifier('communications', $maj, ['id' => $id]);
    journaliser('envoi', 'communication', $id, ($a['titre'] ?: 'Action ' . $id) . ' : ' . ($brouillon ? 'envoyée en brouillon à Metricool' : 'programmée dans Metricool'), null,
        ['reseau' => $a['canal'], 'marque' => $marque['nom'] ?: $marque['id'], 'mode' => $marque['mode'], 'prevue_le' => $a['prevue_le'], 'reference' => $post ? 'mc:' . $post : '(non rendue)']);
    $ou = ' (marque « ' . ($marque['nom'] ?: $marque['id']) . ' »' . ($marque['mode'] === 'test' ? ', comptes de test' : '') . ')';
    return ['ok' => true, 'message' => ($brouillon ? 'Envoyée en brouillon à Metricool' . $ou . ' : rien ne paraîtra sans un geste dans Metricool.'
        : 'Programmée dans Metricool' . $ou . ' pour le ' . date_fr(substr((string) $a['prevue_le'], 0, 10)) . ' à ' . substr((string) $a['prevue_le'], 11, 5) . '. Pupitre contrôlera la parution.')
        . ($post ? '' : ' Metricool n\'a pas rendu de référence : vérifiez dans son planning.')];
}

/** Retire de Metricool le post d'une action envoyée par Pupitre. L'action redevient « à préparer ». */
function publication_retirer_metricool(int $id): array
{
    $a = communication_lire($id);
    if (!$a) return ['ok' => false, 'message' => 'Action introuvable.'];
    if (($souci = metricool_ecriture_actif()) !== '') return ['ok' => false, 'message' => $souci];
    if (!preg_match('/^mc:(\d+)$/', (string) $a['reference_externe'], $m) || empty($a['metricool_le'])) return ['ok' => false, 'message' => 'Cette action n\'a pas été envoyée à Metricool par Pupitre.'];
    if ($a['statut'] === 'publiee') return ['ok' => false, 'message' => 'La publication a paru : elle ne se retire plus d\'ici.'];
    $marque = metricool_marque();
    if ((string) $a['marque'] !== '' && (string) $a['marque'] !== $marque['id']) return ['ok' => false, 'message' => 'Cette action a été envoyée à une autre marque que celle du mode actif : changez de mode, ou retirez-la dans Metricool.'];
    [$d, $erreur] = metricool_ecrire('DELETE', '/v2/scheduler/posts/' . (int) $m[1], null, $marque['id']);
    if ($d === null) return ['ok' => false, 'message' => $erreur];
    bd_modifier('communications', ['metricool_le' => null, 'metricool_etat' => '', 'reference_externe' => '', 'statut' => 'a_preparer', 'controle' => '', 'controle_code' => '', 'controle_message' => ''], ['id' => $id]);
    journaliser('envoi', 'communication', $id, ($a['titre'] ?: 'Action ' . $id) . ' : retirée de Metricool', null, ['reference' => 'mc:' . $m[1]]);
    return ['ok' => true, 'message' => 'Retirée de Metricool. L\'action est de nouveau « à préparer ».'];
}

// ------------------------------------------------------------------ mesures des comptes

/** La valeur d'un point de mesure, quelle que soit la clé qui la porte ; null si rien de numérique. */
function mesure_lire_valeur($v): ?float
{
    if (is_numeric($v)) return (float) $v;
    if (!is_array($v)) return null;
    foreach (['value', 'count', 'total', 'amount', 'y'] as $k) if (isset($v[$k]) && is_numeric($v[$k])) return (float) $v[$k];
    foreach ($v as $k => $x) if (!in_array($k, ['dateTime', 'date', 'timezone', 'x'], true) && is_numeric($x)) return (float) $x;
    return null;
}

/** Les points [jour => valeur] d'une réponse de l'API des séries. */
function mesure_lire_serie($d): array
{
    $points = [];
    $series = (is_array($d) && isset($d['values'])) ? [$d] : (is_array($d) ? $d : []);
    foreach ($series as $serie) {
        foreach (is_array($serie['values'] ?? null) ? $serie['values'] : [] as $v) {
            $quand = is_array($v) ? ($v['dateTime'] ?? $v['date'] ?? null) : null;
            $jour = $quand !== null ? metricool_date($quand) : null;
            $x = mesure_lire_valeur($v);
            if ($jour === null || $x === null) continue;
            $points[substr($jour, 0, 10)] = $x;
        }
    }
    ksort($points);
    return $points;
}

/**
 * Relève les mesures des comptes de la marque active sur $jours jours. Rend ['marque', 'reseaux' => [réseau => points
 * lus], 'erreurs' => []]. Un réseau non connecté ou une mesure refusée sont ignorés ; deux refus d'accès arrêtent tout.
 */
function metricool_comptes_relever(int $jours = 60): array
{
    $marque = metricool_marque();
    $b = ['marque' => $marque, 'reseaux' => [], 'erreurs' => []];
    if (!metricool_configure()) { $b['erreurs'][] = 'Metricool n\'est pas configuré.'; return $b; }
    if ($marque['id'] === '') { $b['erreurs'][] = 'Aucune marque n\'est choisie.'; return $b; }
    $jours = max(7, min(365, $jours));
    $fuseau = metricool_fuseau();
    $tz = new DateTimeZone($fuseau);
    $de = (new DateTime('today', $tz))->modify('-' . $jours . ' days')->format('Y-m-d\T00:00:00P');
    $a = (new DateTime('today', $tz))->format('Y-m-d\T23:59:59P');
    $refus = 0;
    foreach (METRICOOL_COMPTES as $reseau => $mesures) {
        foreach ($mesures as $cle => [$sujet, $metrique, $nature]) {
            // LinkedIn nomme le sujet « metricType » ; les autres réseaux, « subject »
            $params = ['from' => $de, 'to' => $a, 'timezone' => $fuseau, 'network' => $reseau, 'metric' => $metrique] + ($reseau === 'linkedin' ? ['metricType' => $sujet] : ['subject' => $sujet]);
            [$d, $erreur] = metricool_appeler('/v2/analytics/timelines', $params, $marque['id']);
            if ($d === null) {
                if (str_contains($erreur, 'refuse l\'accès') && ++$refus >= 2) { $b['erreurs'][] = $erreur; return $b; }
                $b['erreurs'][$reseau] = $erreur;
                continue;
            }
            $points = mesure_lire_serie($d);
            foreach ($points as $jour => $valeur) {
                bd_requete('INSERT INTO comptes_sociaux_mesures (marque, reseau, metrique, jour, valeur, releve_le) VALUES (?, ?, ?, ?, ?, NOW())
                    ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), releve_le = VALUES(releve_le)', [$marque['id'], $reseau, $cle, $jour, $valeur]);
            }
            $b['reseaux'][$reseau] = ($b['reseaux'][$reseau] ?? 0) + count($points);
        }
    }
    reglage_ecrire('metricool_comptes_le', date('Y-m-d H:i:s'));
    return $b;
}

/**
 * La synthèse d'un réseau sur une période : pour chaque mesure, sa valeur (dernier niveau, ou somme du flux), sa
 * variation (niveau : fin moins début), ses points [jour => valeur]. [] si rien n'a été relevé.
 */
function comptes_synthese(string $marque, string $reseau, int $jours): array
{
    $depuis = date('Y-m-d', strtotime('-' . $jours . ' days'));
    $s = [];
    foreach (bd_lignes('SELECT metrique, jour, valeur FROM comptes_sociaux_mesures WHERE marque = ? AND reseau = ? AND jour >= ? ORDER BY jour', [$marque, $reseau, $depuis]) as $l) {
        $s[$l['metrique']]['points'][(string) $l['jour']] = (float) $l['valeur'];
    }
    foreach ($s as $cle => &$m) {
        $nature = METRICOOL_COMPTES[$reseau][$cle][2] ?? 'flux';
        $v = array_values($m['points']);
        $m['nature'] = $nature;
        $m['valeur'] = $nature === 'niveau' ? end($v) : array_sum($v);
        $m['variation'] = $nature === 'niveau' && count($v) > 1 ? end($v) - reset($v) : null;
    }
    unset($m);
    return $s;
}

/** Une petite courbe en SVG (sans script) pour une série [jour => valeur]. */
function courbe_svg(array $points, int $l = 220, int $h = 44): string
{
    $v = array_values($points);
    if (count($v) < 2) return '';
    $min = min($v); $max = max($v);
    $etendue = ($max - $min) ?: 1;
    $pas = $l / (count($v) - 1);
    $xy = [];
    foreach ($v as $i => $x) $xy[] = round($i * $pas, 1) . ',' . round($h - 3 - ($x - $min) / $etendue * ($h - 6), 1);
    return '<svg class="courbe" viewBox="0 0 ' . $l . ' ' . $h . '" width="' . $l . '" height="' . $h . '" preserveAspectRatio="none" aria-hidden="true"><polyline fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round" points="' . implode(' ', $xy) . '"/></svg>';
}

/** Un nombre en clair : 1 234 ; 12,3 k ; 1,25 M. */
function nombre_lisible(float $n): string
{
    $a = abs($n);
    if ($a >= 1000000) return str_replace('.', ',', (string) round($n / 1e6, 2)) . "\u{00a0}M";
    if ($a >= 10000) return str_replace('.', ',', (string) round($n / 1e3, 1)) . "\u{00a0}k";
    return number_format($n, 0, ',', "\u{202f}");
}

/** Les mesures de la publication parue que Pupitre a rapprochée d'une action ; null s'il n'y en a pas. */
function publication_resultats(int $communication_id): ?array
{
    return bd_ligne('SELECT * FROM posts_sociaux WHERE communication_id = ? ORDER BY releve_le DESC, id DESC LIMIT 1', [$communication_id]);
}
