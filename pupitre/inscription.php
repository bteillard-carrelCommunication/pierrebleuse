<?php
/**
 * Inscription à la lettre d'information : le point d'entrée public du formulaire du site (inclus/lettre.php).
 *
 *     POST inscription.php            email, langue (fr|en), origine, b7q (piège : vide ; l'ancien nom, site_web, vaut encore)
 *                                     → JSON { ok, code } si le client demande du JSON (le script du site), sinon une
 *                                       page qui dit la même chose et renvoie vers le site
 *     GET  inscription.php?confirmer=<jeton>&lang=fr     le lien d'une demande d'avant le 02/12/2026 (double confirmation,
 *                                                        retirée depuis) : il confirme toujours, puis retour au site
 *     GET  inscription.php?desinscrire=<jeton>&lang=en   le clic de désinscription
 *
 * Rien ici ne demande de session ni de compte. Le site peut être servi d'une autre origine que Pupitre (poste de
 * développement) : seules l'adresse du site réglée dans Pupitre et, en développement, localhost sont admises par CORS.
 * Les retours vers le site passent par ?lettre=<etat>#suivre, que js/sections.js affiche dans le formulaire.
 */

const PUPITRE_SANS_SESSION = true;
require __DIR__ . '/inclus/amorce.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$origine = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origine !== '') {
    $site = parse_url(site_adresse());
    $site_origine = $site && !empty($site['scheme']) && !empty($site['host']) ? $site['scheme'] . '://' . $site['host'] . (isset($site['port']) ? ':' . $site['port'] : '') : '';
    $admise = ($site_origine !== '' && strcasecmp(rtrim($origine, '/'), $site_origine) === 0) || (en_dev() && preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', $origine));
    if ($admise) { header('Access-Control-Allow-Origin: ' . $origine); header('Vary: Origin'); }
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { header('Access-Control-Allow-Methods: POST, GET'); header('Access-Control-Allow-Headers: Accept'); exit; }

$lang = in_array(recu('lang') ?: recu('langue'), ['fr', 'en'], true) ? (recu('lang') ?: recu('langue')) : (function_exists('langue_defaut') && langue_defaut() === 'fr' ? 'fr' : 'en');
$T = inscription_textes($lang);
$veut_json = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

/** Retour vers le site (le formulaire y affiche l'état), ou une page si l'adresse du site n'est pas réglée. */
function inscription_repondre(string $etat, string $lang, array $T, bool $json): void
{
    $codes = ['ok' => 'merci', 'confirmee' => 'confirmee', 'deja' => 'deja_confirmee', 'desinscrite' => 'desinscrite', 'invalide' => 'invalide', 'inconnu' => 'lien_invalide', 'expire' => 'lien_invalide', 'trop' => 'echec', 'erreur' => 'echec'];
    $code = $codes[$etat] ?? 'echec';
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => in_array($etat, ['ok', 'confirmee', 'deja', 'desinscrite'], true), 'code' => $etat, 'etat' => $code], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $site = site_adresse();
    if ($site !== '' && $etat !== 'erreur') {
        header('Location: ' . rtrim($site, '/') . '/?lettre=' . $code . '&lang=' . $lang . '#suivre');
        exit;
    }
    $textes = ['ok' => $T['page_merci'], 'confirmee' => $T['page_confirmee'], 'deja' => $T['page_deja'], 'desinscrite' => $T['page_desinscrite'], 'invalide' => $T['page_invalide_email'], 'inconnu' => $T['page_invalide'], 'expire' => $T['page_invalide'], 'trop' => $T['page_erreur'], 'erreur' => $T['page_erreur']];
    http_response_code(in_array($etat, ['ok', 'confirmee', 'deja', 'desinscrite'], true) ? 200 : 400);
    echo page_publique_tete($lang === 'fr' ? 'Lettre d\'information' : 'Newsletter', false, $lang);
    echo '<h1 class="porte__titre">' . e($lang === 'fr' ? 'Lettre d\'information' : 'Newsletter') . '</h1>';
    echo '<p class="message ' . (in_array($etat, ['ok', 'confirmee', 'deja', 'desinscrite'], true) ? 'message--ok' : 'message--erreur') . '" role="status">' . e($textes[$etat] ?? $T['page_erreur']) . '</p>';
    if ($site !== '') echo '<p><a class="bouton" href="' . e($site) . '">' . e($T['retour']) . '</a></p>';
    echo page_publique_pied();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // le piège à robots : un formulaire rempli par un automate a rempli ce champ ; on lui répond oui, et rien ne se passe.
    // Chaque demande ainsi écartée est consignée (journal « lettre », sans l'adresse) : un piège qui se déclencherait à tort se verrait.
    if (trim(recu('b7q')) !== '' || trim(recu('site_web')) !== '') {
        journal_fichier('lettre', 'demande écartée : le champ piège était rempli (' . (trim(recu('b7q')) !== '' ? 'b7q' : 'site_web') . ')');
        inscription_repondre('ok', $lang, $T, $veut_json);
    }
    if (!inscriptions_pretes()) inscription_repondre('erreur', $lang, $T, $veut_json);
    $r = inscription_demander(recu('email'), $lang, recu('origine') ?: 'site', inscription_ip());
    inscription_repondre($r['ok'] ? 'ok' : $r['code'], $lang, $T, $veut_json);
}

if (recu('confirmer') !== '') inscription_repondre(inscription_confirmer(recu('confirmer')), $lang, $T, false);
if (recu('desinscrire') !== '') inscription_repondre(inscription_desinscrire(recu('desinscrire')) ? 'desinscrite' : 'inconnu', $lang, $T, false);

// rien à faire ici sans formulaire ni jeton : le site
$site = site_adresse();
if ($site !== '') { header('Location: ' . $site); exit; }
http_response_code(404);
echo page_publique_tete('Pupitre', false, $lang);
echo '<p class="message message--alerte">' . e($lang === 'fr' ? 'Rien à voir ici.' : 'Nothing to see here.') . '</p>';
echo page_publique_pied();
