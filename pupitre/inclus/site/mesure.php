<?php
/**
 * Mesure d'audience du site public, écrite par la publication dans la zone MESURE-STATIQUE de l'en-tête de chaque page
 * du site, d'après deux réglages (Administration › Réglages › Référencement). Réglages vides : la zone reste vide, le site
 * ne charge rien.
 *
 *  - « mesure_metricool » (1.12, 17/12/2026) : le code de suivi Metricool. Son traceur (tracker.metricool.com/resources/be.js)
 *    ne dépose aucun cookie et n'écrit rien dans le navigateur : il envoie, à chaque page vue, l'adresse de la page, la
 *    taille de la fenêtre et la page d'où vient le visiteur. Il se charge donc sans demander l'accord du visiteur. C'est
 *    lui que Pupitre lit (Site internet › Statistiques du site, inclus/frequentation.php).
 *  - « mesure_id » (15/12/2026) : la balise Google (conteneur Tag Manager « GTM-… », ou propriété Analytics 4 « G-… »).
 *    Google Analytics dépose des cookies : la balise ne se charge qu'avec l'accord du visiteur. La zone pose
 *    window.pbMesure = { id, charger() }, et c'est js/consentement.js (le petit bandeau en bas à droite du site) qui
 *    appelle charger() quand le visiteur a dit oui, à cette visite ou à une précédente (choix gardé six mois dans son
 *    navigateur, clé « pb-consentement »). Refus ou silence : rien ne part vers Google. Sans balise Google, pas de bandeau.
 *    Ses chiffres se lisent dans Google Analytics même, pas dans Pupitre.
 *
 * Seul le site public est mesuré. Rien ne se charge si la page n'est pas servie depuis l'hôte de l'adresse du site
 * (réglage « site_adresse », avec ou sans www) : ni depuis l'adresse technique du serveur, ni depuis un poste de
 * développement, ni dans les aperçus. Pupitre n'en porte aucune : ses pages ont leur propre en-tête (gabarits/entete.php)
 * et une politique de sécurité qui n'admet aucun script extérieur.
 */

defined('PUPITRE') or exit;

/** Un identifiant de balise Google recevable : conteneur Tag Manager (GTM-…) ou propriété Analytics 4 (G-…). */
function mesure_id_valide(string $id): bool
{
    return (bool) preg_match('/^(GTM-[A-Z0-9]{4,12}|G-[A-Z0-9]{6,14})$/', $id);
}

/** L'identifiant réglé, en majuscules, ou '' (réglage vide ou illisible). $id : une valeur à la place du réglage (essais). */
function mesure_id(?string $id = null): string
{
    $id = strtoupper(trim($id ?? reglage('mesure_id')));
    return mesure_id_valide($id) ? $id : '';
}

/**
 * Le « hash » d'un code de suivi Metricool, tiré de ce que l'on colle : le code entier que Metricool donne à installer
 * (« beTracker.t({hash:"…"}) »), sa variante en image (« <img src="https://tracker.metricool.com/c3po.jpg?hash=…"/> »)
 * ou le seul hash. '' si rien ne s'y lit. Lettres et chiffres seulement : rien d'autre ne passe dans le script écrit sur
 * le site. Quelle que soit la forme collée, le site reçoit le script (be.js) : il envoie à Metricool la même image, avec
 * en plus l'adresse de la page et la page d'où vient le visiteur (pages vues, provenances), que l'image seule ne dit pas.
 */
function mesure_metricool_extraire(string $saisie): string
{
    $s = trim($saisie);
    if (preg_match('/hash\s*:\s*["\']([0-9A-Za-z]{16,64})["\']/', $s, $m)) return $m[1];
    if (preg_match('~tracker\.metricool\.com/c3po\.jpg\?(?:[^"\'\s<>]*&(?:amp;)?)?hash=([0-9A-Za-z]{16,64})(?![0-9A-Za-z])~', $s, $m)) return $m[1];
    return preg_match('/^[0-9A-Za-z]{16,64}$/', $s) ? $s : '';
}

/** Le hash Metricool réglé, ou '' (réglage vide ou illisible). $hash : une valeur à la place du réglage (essais). */
function mesure_metricool(?string $hash = null): string
{
    return mesure_metricool_extraire($hash ?? reglage('mesure_metricool'));
}

/** L'hôte du site public (pierrebleuse.com), tiré de son adresse ($base, referencement_base()), sans www ; '' sans adresse. */
function mesure_hote(string $base): string
{
    $h = strtolower((string) parse_url($base, PHP_URL_HOST));
    return preg_replace('/^www\./', '', $h);
}

/**
 * Les lignes de la zone MESURE-STATIQUE d'une page : un script, ou rien (réglages vides, ou site sans adresse publique).
 * Le script ne fait rien hors de l'hôte public (avec ou sans www). Il charge aussitôt le traceur Metricool, s'il est
 * réglé ; et pose window.pbMesure pour la balise Google, s'il y en a une, sans la charger : charger() est appelée par
 * js/consentement.js, une fois le visiteur d'accord (et une seule fois).
 * $id, $metricool : des valeurs à la place des réglages (essais).
 */
function mesure_tete(string $base, ?string $id = null, ?string $metricool = null): array
{
    $id = mesure_id($id);
    $hash = mesure_metricool($metricool);
    $hote = mesure_hote($base);
    if (($id === '' && $hash === '') || $hote === '') return [];
    $motif = '/(^|\\.)' . str_replace('.', '\\.', $hote) . '$/i';
    $l = ['<script>', '  (function () {'];
    $l[] = '    if (!' . $motif . '.test(location.hostname)) return;   // la mesure ne vaut que pour le site public';
    if ($hash !== '') {
        $l[] = '    // Metricool : sans cookie ni stockage dans le navigateur, chargé sans attendre (Pupitre lit ses chiffres)';
        $l[] = '    var m = document.createElement(\'script\'); m.async = true; m.src = \'https://tracker.metricool.com/resources/be.js\';';
        $l[] = '    m.onload = function () { if (window.beTracker) window.beTracker.t({ hash: \'' . $hash . '\' }); };';
        $l[] = '    document.head.appendChild(m);';
    }
    if ($id !== '') {
        $gtm = str_starts_with($id, 'GTM-');
        $src = 'https://www.googletagmanager.com/' . ($gtm ? 'gtm.js' : 'gtag/js') . '?id=' . $id;
        $l[] = '    var charge = false;';
        $l[] = '    window.pbMesure = { id: \'' . $id . '\', charger: function () {   // appelée par js/consentement.js, après accord du visiteur';
        $l[] = '      if (charge) return; charge = true;';
        $l[] = '      window.dataLayer = window.dataLayer || [];';
        $l[] = '      window.gtag = function () { dataLayer.push(arguments); };';
        $l[] = '      gtag(\'js\', new Date());';
        if (!$gtm) $l[] = '      gtag(\'config\', \'' . $id . '\');';
        $l[] = '      var s = document.createElement(\'script\'); s.async = true; s.src = \'' . $src . '\'; document.head.appendChild(s);';
        $l[] = '    } };';
    }
    $l[] = '  })();';
    $l[] = '</script>';
    return $l;
}
