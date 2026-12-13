<?php
/**
 * Mails : une seule fonction, envoyer_mail(). Envoi par l'API de Mailjet (v3.1), en texte et en HTML.
 *
 * Sans clé (MAILJET_CLE, MAILJET_SECRET), le message est écrit dans stockage/journaux/mails.log :
 * c'est là qu'on lit, sur le poste local, le lien de connexion ou de choix du mot de passe.
 *
 * Un seul gabarit pour TOUS les mails (13/12/2026), à la charte du SITE et non plus à celle de Pupitre : en-tête à la
 * couleur de fond du site (Apparence) avec son logo, titres en Inria Serif et texte en Inter (les polices du site, pour
 * les messageries qui savent les charger ; Georgia et Helvetica sinon), bouton à la couleur du site, et un pied fixe :
 * « Mail powered by Pupitre for <artiste> » / « Pupitre is a solution developed by Carrel Communication ».
 * Tableaux de 600 px et styles en ligne : les messageries ne lisent rien d'autre. Le texte seul part toujours avec.
 * Les TEXTES des mails ne sont pas ici : ils se saisissent dans Pupitre (inclus/mails_textes.php).
 *
 * Deux garde-fous : une adresse d'essai (domaine réservé aux tests) ne reçoit jamais rien, et chaque
 * envoi est noté dans le courrier de Pupitre (inclus/courrier.php) pour pouvoir en suivre les retours.
 */

defined('PUPITRE') or exit;

/** Domaines réservés aux essais (RFC 2606 et 6761) : rien ne leur est jamais envoyé. */
const MAIL_DOMAINES_ESSAI = ['test', 'example', 'invalid', 'localhost', 'example.com', 'example.org', 'example.net'];

/** Vrai si l'adresse appartient à un domaine d'essai : « x@essai.pupitre.test », « y@example.com »… */
function mail_adresse_essai(string $adresse): bool
{
    $domaine = mb_strtolower((string) substr(strrchr($adresse, '@') ?: '', 1));
    if ($domaine === '') return true;
    foreach (MAIL_DOMAINES_ESSAI as $d) {
        if ($domaine === $d || str_ends_with($domaine, '.' . $d)) return true;
    }
    return false;
}

/** Ce qui marque un envoi de test : « [test] » en tête de l'objet d'un mail, « #test » à la fin d'une publication. */
const MAIL_MARQUE_TEST = '[test]';
const PUBLICATION_MARQUE_TEST = '#test';

/**
 * Le mode des mails : « reel », ou « test » (réglage `mails_mode`, Administration › Réglages, carte « Mails »), comme le
 * mode des comptes sociaux. En mode test : l'objet de chaque mail de Pupitre porte « [test] », la lettre ne part qu'à la
 * liste de test, et une inscription venue du site entre dans la liste de test, pas dans celle des abonnés.
 */
function mails_mode(): string
{
    try {
        return function_exists('reglage') && reglage('mails_mode') === 'test' ? 'test' : 'reel';
    } catch (Throwable $e) {
        return 'reel';
    }
}

/** L'objet d'un mail : précédé de « [test] » (une seule fois) pour un envoi de test. $test : null = selon le mode des mails. */
function mail_objet(string $sujet, ?bool $test = null): string
{
    if (!($test ?? (mails_mode() === 'test'))) return $sujet;
    return stripos(ltrim($sujet), MAIL_MARQUE_TEST) === 0 ? $sujet : MAIL_MARQUE_TEST . ' ' . $sujet;
}

/** Le pied de tous les mails : deux lignes, fixes. Le lien mène au site de Carrel Communication. */
const MAIL_PIED = ['Mail powered by Pupitre for %s', 'Pupitre is a solution developed by %s'];
const MAIL_CARREL = ['Carrel Communication', 'https://www.carrel-communication.com/'];
/** Dans le site : son logo en blanc (celui de sa barre du haut) et ses polices. */
const MAIL_LOGO_SITE = 'assets/img/logo-pierre-bleuse-blanc.png';
const MAIL_POLICES_SITE = [
    ['Inria Serif', 'normal', '400', 'assets/polices/inriaserif-latin-400-normal.woff2'],
    ['Inria Serif', 'italic', '400', 'assets/polices/inriaserif-latin-400-italic.woff2'],
    ['Inter', 'normal', '100 900', 'assets/polices/inter-latin-variable.woff2'],
];

/**
 * Envoie un mail. Options :
 *   titre       le titre du message dans le gabarit (par défaut : le sujet) ;
 *   bouton      ['Libellé', 'https://…'] : l'action attendue, en bouton ; son adresse reste écrite dans le texte ;
 *   corps_html  du HTML déjà composé, posé après le texte (les rubriques du point de l'équipe) ;
 *   fin         un texte posé après corps_html ;
 *   mention     ['Libellé', 'https://…'] : une ligne discrète et son lien, avant le pied (la désinscription de la lettre) ;
 *   langue      la langue du message (attribut lang), « fr » par défaut ;
 *   repondre_a  l'adresse qui recevra la réponse (par défaut : l'expéditeur, dont Pupitre peut lire la boîte) ;
 *   nature      ce qu'est ce message (connexion, apercu, depot…), pour le courrier ;
 *   objet       [table, id] : ce à quoi il se rapporte, pour le courrier ;
 *   secret      vrai : le texte porte un lien personnel, il n'est pas conservé dans le courrier ;
 *   html        un message HTML déjà composé, à la place du gabarit (plus utilisé par Pupitre : tous ses mails passent par le gabarit).
 * Renvoie vrai si Mailjet a accepté le message.
 */
function envoyer_mail(string $a, string $nom, string $sujet, string $texte, array $o = []): bool
{
    $cle = env('MAILJET_CLE');
    $secret = env('MAILJET_SECRET');
    $expediteur = env('MAIL_EXPEDITEUR');
    // en mode test, l'objet le dit ; le titre du message, lui, reste celui du mail
    if (!isset($o['titre'])) $o['titre'] = $sujet;
    $sujet = mail_objet($sujet);
    $noter = function (string $statut, string $identifiant = '') use ($a, $nom, $sujet, $texte, $o): void {
        if (!function_exists('courrier_noter_envoi')) return;
        try {
            courrier_noter_envoi($a, $nom, $sujet, !empty($o['secret']) ? '' : $texte, $statut, $identifiant, $o);
        } catch (Throwable $e) {
            journal_fichier('erreurs', 'courrier : ' . $e->getMessage());
        }
    };

    if (mail_adresse_essai($a)) {
        journal_fichier('mails', "non envoyé (adresse d'essai)\n  À : $nom <$a>\n  Sujet : $sujet\n  " . str_replace("\n", "\n  ", $texte));
        $noter('non_envoye');
        return false;
    }
    if ($cle === '' || $secret === '' || $expediteur === '') {
        journal_fichier('mails', "non envoyé (Mailjet non configuré)\n  À : $nom <$a>\n  Sujet : $sujet\n  " . str_replace("\n", "\n  ", $texte));
        $noter('non_envoye');
        return false;
    }
    $message = [
        'From' => ['Email' => $expediteur, 'Name' => env('MAIL_EXPEDITEUR_NOM', 'Pupitre')],
        'To' => [['Email' => $a, 'Name' => $nom ?: $a]],
        'Subject' => $sujet,
        'TextPart' => mail_texte_seul($texte, $o),
        'HTMLPart' => $o['html'] ?? mail_gabarit($o['titre'] ?? $sujet, $texte, $o),
    ];
    if (!empty($o['repondre_a']) && filter_var($o['repondre_a'], FILTER_VALIDATE_EMAIL)) $message['ReplyTo'] = ['Email' => $o['repondre_a']];
    $charge = json_encode(['Messages' => [$message]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ch = curl_init('https://api.mailjet.com/v3.1/send');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => $charge,
        CURLOPT_USERPWD => $cle . ':' . $secret,
        CURLOPT_TIMEOUT => 15,
    ]);
    $reponse = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erreur = curl_errno($ch);
    curl_close($ch);
    $ok = ($erreur === 0 && $code >= 200 && $code < 300);
    // l'identifiant que Mailjet donne au message : c'est par lui qu'on lira plus tard ce qu'il est devenu (remis, ouvert, rejeté)
    $identifiant = '';
    if ($ok && is_string($reponse)) {
        $r = json_decode($reponse, true);
        $identifiant = (string) ($r['Messages'][0]['To'][0]['MessageID'] ?? '');
    }
    // ni la clé, ni le corps du message : seulement l'issue
    journal_fichier('mails', ($ok ? 'envoyé' : 'échec (HTTP ' . $code . ', cURL ' . $erreur . ')') . ' · sujet : ' . $sujet);
    $noter($ok ? 'envoye' : 'echec', $identifiant);
    return $ok;
}

/** La version texte d'un message : le texte, le lien du bouton s'il n'y est pas déjà, le texte de fin, la mention, le pied. */
function mail_texte_seul(string $texte, array $o = []): string
{
    $s = trim($texte);
    if (!empty($o['bouton'][1]) && !str_contains($s, $o['bouton'][1])) $s .= "\n\n" . (($o['bouton'][0] ?? '') !== '' ? $o['bouton'][0] . ' : ' : '') . $o['bouton'][1];
    if (trim((string) ($o['fin'] ?? '')) !== '' && !str_contains($s, trim((string) $o['fin']))) $s .= "\n\n" . trim((string) $o['fin']);
    if (!empty($o['mention'][1]) && !str_contains($s, $o['mention'][1])) $s .= "\n\n" . trim(($o['mention'][0] ?? '') . ' ' . $o['mention'][1]);
    $c = mail_charte();
    return $s . "\n\n-- \n" . sprintf(MAIL_PIED[0], $c['artiste']) . "\n" . sprintf(MAIL_PIED[1], MAIL_CARREL[0]) . ' (' . MAIL_CARREL[1] . ')';
}

/**
 * La charte des mails, lue sur le site : sa couleur de fond (celle qu'il affiche ; à défaut celle d'« Apparence »), son
 * adresse (pour le logo et les polices), le nom de l'artiste. Une couleur de fond claire ne porterait pas le logo blanc :
 * le bleu nuit du site la remplace alors.
 */
function mail_charte(): array
{
    $fond = '';
    $site = '';
    try {
        $fond = function_exists('couleur_fond_publiee') ? couleur_fond_publiee() : '';
        if ($fond === '' && function_exists('couleur_fond')) $fond = couleur_fond();
        $site = function_exists('site_adresse') ? site_adresse() : '';
    } catch (Throwable $e) {
        // base injoignable : la charte par défaut
    }
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $fond)) $fond = '#060b16';
    [$r, $v, $b] = array_map('hexdec', str_split(substr($fond, 1), 2));
    if ((0.2126 * $r + 0.7152 * $v + 0.0722 * $b) / 255 > 0.4) $fond = '#060b16';
    return [
        'fond' => strtolower($fond), 'encre' => '#f1ece4',                 // l'en-tête : la nuit du site, son ivoire
        'page' => '#f1ece4', 'papier' => '#ffffff', 'trait' => '#e2dccf',   // autour du message, le message, ses filets
        'texte' => '#2b2f36', 'doux' => '#6b7280',
        'serif' => "'Inria Serif',Georgia,'Times New Roman',serif",
        'sans' => "Inter,Helvetica,Arial,sans-serif",
        'site' => preg_match('#^https?://#', $site) ? rtrim($site, '/') . '/' : '',
        'artiste' => reglage_sur('artiste_nom') ?: 'Pierre Bleuse',
    ];
}

/** Les paragraphes d'un texte, en HTML : texte échappé, lignes vides entre paragraphes, adresses en liens. $sauf : une adresse que le bouton porte déjà. */
function mail_paragraphes(string $texte, array $c, string $sauf = ''): string
{
    $s = '';
    foreach (preg_split('/\n\s*\n/', trim($texte)) ?: [] as $p) {
        $p = trim($p);
        if ($p === '' || ($sauf !== '' && $p === $sauf)) continue;       // l'adresse seule sur sa ligne : le bouton la porte
        $html = nl2br(e($p), false);
        $html = preg_replace_callback('#https?://[^\s<]+#u', function ($m) use ($c) {
            $url = rtrim($m[0], '.,;:!?)');
            return '<a href="' . $url . '" style="color:' . $c['fond'] . ';text-decoration:underline;word-break:break-all">' . $url . '</a>' . substr($m[0], strlen($url));
        }, $html);
        $s .= '<p style="margin:0 0 16px;font-family:' . $c['sans'] . ';font-size:16px;line-height:1.6;color:' . $c['texte'] . '">' . $html . '</p>';
    }
    return $s;
}

/**
 * Le message en HTML, à la charte du site : le même gabarit pour tous les mails. Options : bouton, corps_html, fin,
 * mention, langue (voir envoyer_mail).
 */
function mail_gabarit(string $titre, string $texte, array $o = []): string
{
    $c = mail_charte();
    $bouton = (!empty($o['bouton'][0]) && !empty($o['bouton'][1])) ? $o['bouton'] : null;
    $action = '';
    if ($bouton) {
        $action = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:10px 0 18px"><tr>'
            . '<td bgcolor="' . $c['fond'] . '" style="background:' . $c['fond'] . ';border-radius:999px">'
            . '<a href="' . e($bouton[1]) . '" style="display:inline-block;padding:13px 28px;font-family:' . $c['sans'] . ';font-size:15px;font-weight:600;line-height:1.2;color:' . $c['encre'] . ';text-decoration:none">' . e($bouton[0]) . '</a>'
            . '</td></tr></table>';
    }
    $polices = '';
    if ($c['site'] !== '') {
        foreach (MAIL_POLICES_SITE as [$famille, $style, $graisse, $fichier]) {
            $polices .= "@font-face{font-family:'$famille';font-style:$style;font-weight:$graisse;font-display:swap;src:url('" . e($c['site'] . $fichier) . "') format('woff2')}";
        }
    }
    // l'en-tête : le logo du site, en blanc sur sa couleur de fond ; images refusées ou site inconnu : le nom de l'artiste, dans la police des titres
    $nom = '<span style="font-family:' . $c['serif'] . ';font-size:26px;line-height:1.2;font-weight:400;color:' . $c['encre'] . '">' . e($c['artiste']) . '</span>';
    $logo = $c['site'] === '' ? $nom
        : '<img src="' . e($c['site'] . MAIL_LOGO_SITE) . '" width="190" alt="' . e($c['artiste']) . '" style="display:block;border:0;width:190px;max-width:60%;height:auto;font-family:' . $c['serif'] . ';font-size:26px;line-height:1.2;color:' . $c['encre'] . '">';
    $entete = $c['site'] === '' ? $logo : '<a href="' . e($c['site']) . '" style="text-decoration:none;color:' . $c['encre'] . '">' . $logo . '</a>';
    $mention = '';
    if (!empty($o['mention'][1])) {
        $mention = '<p style="margin:22px 0 0;padding-top:16px;border-top:1px solid ' . $c['trait'] . ';font-family:' . $c['sans'] . ';font-size:12px;line-height:1.5;color:' . $c['doux'] . '">'
            . e((string) ($o['mention'][0] ?? '')) . ' <a href="' . e($o['mention'][1]) . '" style="color:' . $c['doux'] . ';text-decoration:underline;word-break:break-all">' . e($o['mention'][1]) . '</a></p>';
    }
    $pied = e(sprintf(MAIL_PIED[0], $c['artiste'])) . '<br>'
        . sprintf(e(MAIL_PIED[1]), '<a href="' . e(MAIL_CARREL[1]) . '" style="color:' . $c['doux'] . ';text-decoration:underline">' . e(MAIL_CARREL[0]) . '</a>');
    return '<!doctype html><html lang="' . e((string) ($o['langue'] ?? 'fr') ?: 'fr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light">'
        . '<title>' . e($titre) . '</title>' . ($polices !== '' ? '<style>' . $polices . '</style>' : '') . '</head>'
        . '<body style="margin:0;padding:0;background:' . $c['page'] . '">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $c['page'] . '" style="background:' . $c['page'] . '"><tr><td align="center" style="padding:32px 12px">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:100%;background:' . $c['papier'] . ';border:1px solid ' . $c['trait'] . '">'
        . '<tr><td bgcolor="' . $c['fond'] . '" style="background:' . $c['fond'] . ';padding:30px 36px">' . $entete . '</td></tr>'
        . '<tr><td style="padding:36px 36px 30px">'
        . ($titre !== '' ? '<h1 style="margin:0 0 18px;font-family:' . $c['serif'] . ';font-size:28px;line-height:1.2;font-weight:400;color:' . $c['fond'] . '">' . e($titre) . '</h1>' : '')
        . mail_paragraphes($texte, $c, $bouton[1] ?? '') . ($o['corps_html'] ?? '')
        . (trim((string) ($o['fin'] ?? '')) !== '' ? '<div style="margin-top:22px">' . mail_paragraphes((string) $o['fin'], $c) . '</div>' : '')
        . $action . $mention
        . '</td></tr>'
        . '<tr><td align="center" bgcolor="#f7f4ee" style="background:#f7f4ee;padding:18px 36px 20px;border-top:1px solid ' . $c['trait'] . ';font-family:' . $c['sans'] . ';font-size:12px;line-height:1.6;color:' . $c['doux'] . '">' . $pied . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/** Un réglage, sans jamais faire échouer l'envoi d'un mail si la base n'est pas joignable. */
function reglage_sur(string $cle): string
{
    try {
        return (string) reglage($cle);
    } catch (Throwable $e) {
        return '';
    }
}
