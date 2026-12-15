<?php
/**
 * Mesure d'audience du site public (15/12/2026) : la balise Google (conteneur Tag Manager « GTM-… », ou propriété
 * Analytics 4 « G-… »), écrite par la publication dans la zone MESURE-STATIQUE de l'en-tête de chaque page du site,
 * d'après le réglage « mesure_id » (Administration › Réglages › Référencement). Réglage vide : la zone reste vide, le
 * site ne charge rien.
 *
 * Seul le site public est mesuré. La balise ne se charge que si la page est servie depuis l'hôte de l'adresse du site
 * (réglage « site_adresse », avec ou sans www) : ni depuis l'adresse technique du serveur, ni depuis un poste de
 * développement, ni dans les aperçus. Pupitre n'en porte aucune : ses pages ont leur propre en-tête (gabarits/entete.php)
 * et une politique de sécurité qui n'admet aucun script extérieur.
 *
 * Consentement (RGPD, CNIL : Google Analytics dépose des cookies). La zone ne charge rien d'elle-même : elle pose
 * window.pbMesure = { id, charger() }, et c'est js/consentement.js (le petit bandeau en bas à droite du site) qui appelle
 * charger() quand le visiteur a dit oui, à cette visite ou à une précédente (choix gardé six mois dans son navigateur,
 * clé « pb-consentement »). Refus ou silence : rien ne part vers Google. Le choix se refait depuis la page
 * Confidentialité (lien « #consentement »). Sans bandeau (script absent), la balise ne se charge jamais.
 *
 * La lecture des chiffres dans Pupitre (Site internet › Statistiques, inclus/analytics.php) est une autre liaison, par
 * GA_PROPRIETE dans pupitre/.env.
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

/** L'hôte du site public (pierrebleuse.com), tiré de son adresse ($base, referencement_base()), sans www ; '' sans adresse. */
function mesure_hote(string $base): string
{
    $h = strtolower((string) parse_url($base, PHP_URL_HOST));
    return preg_replace('/^www\./', '', $h);
}

/**
 * Les lignes de la zone MESURE-STATIQUE d'une page : la balise, ou rien (réglage vide, ou site sans adresse publique).
 * Le script ne pose window.pbMesure que si la page est servie depuis l'hôte public, avec ou sans www ; il ne charge
 * rien : charger() est appelée par js/consentement.js, une fois le visiteur d'accord (et une seule fois).
 */
function mesure_tete(string $base, ?string $id = null): array
{
    $id = mesure_id($id);
    $hote = mesure_hote($base);
    if ($id === '' || $hote === '') return [];
    $gtm = str_starts_with($id, 'GTM-');
    $src = 'https://www.googletagmanager.com/' . ($gtm ? 'gtm.js' : 'gtag/js') . '?id=' . $id;
    $motif = '/(^|\\.)' . str_replace('.', '\\.', $hote) . '$/i';
    $l = ['<script>', '  (function () {'];
    $l[] = '    if (!' . $motif . '.test(location.hostname)) return;   // la mesure ne vaut que pour le site public';
    $l[] = '    var charge = false;';
    $l[] = '    window.pbMesure = { id: \'' . $id . '\', charger: function () {   // appelée par js/consentement.js, après accord du visiteur';
    $l[] = '      if (charge) return; charge = true;';
    $l[] = '      window.dataLayer = window.dataLayer || [];';
    $l[] = '      window.gtag = function () { dataLayer.push(arguments); };';
    $l[] = '      gtag(\'js\', new Date());';
    if (!$gtm) $l[] = '      gtag(\'config\', \'' . $id . '\');';
    $l[] = '      var s = document.createElement(\'script\'); s.async = true; s.src = \'' . $src . '\'; document.head.appendChild(s);';
    $l[] = '    } };';
    $l[] = '  })();';
    $l[] = '</script>';
    return $l;
}
