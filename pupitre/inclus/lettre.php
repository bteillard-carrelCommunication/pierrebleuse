<?php
/**
 * Lettre d'information : les INSCRIPTIONS venues du site (30/11/2026), à double confirmation, et leur envoi à la
 * liste de contacts Mailjet quand elle est réglée.
 *
 * Parcours. Le formulaire du site envoie l'adresse à pupitre/inscription.php. Pupitre la note « à confirmer » avec
 * un jeton et envoie un e-mail de confirmation (module mail : Mailjet transactionnel, ou le journal des mails sans
 * clé). Le clic sur le lien la rend « confirmée » (date), puis l'ajoute à la liste Mailjet (MAILJET_LISTE_ID du .env ;
 * sans liste réglée, elle reste dans Pupitre et l'écran « Inscriptions » le dit, le rattrapage se fait d'un bouton).
 * Un lien de désinscription, dans le mail de confirmation, retire l'adresse (« désinscrite », retirée de la liste
 * Mailjet) ; chaque lettre envoyée par Mailjet porte le sien. Rien n'est inscrit sans le clic ; une adresse déjà
 * confirmée qui se réinscrit reçoit un mot le disant, sans que le site révèle qu'elle est connue.
 *
 * Garde-fous : un piège à robots (champ « site_web » du formulaire, à laisser vide), six demandes par heure et par
 * adresse IP (empreinte salée, jamais l'adresse elle-même : lettre_tentatives, purgée chaque nuit), les adresses
 * d'essai jamais écrites (mail.php), un jeton qui vaut trente jours. Les textes des mails et des pages sont ici, en
 * français et en anglais : la langue est celle du visiteur sur le site.
 */

defined('PUPITRE') or exit;

const INSCRIPTION_STATUTS = ['a_confirmer' => ['À confirmer', 'puce--alerte'], 'confirmee' => ['Confirmée', 'puce--ok'], 'desinscrite' => ['Désinscrite', '']];
const INSCRIPTION_PAR_HEURE = 6;
const INSCRIPTION_VALIDITE = 30;     // jours : au-delà, le lien de confirmation ne vaut plus

function inscriptions_pretes(): bool
{
    return bd_table_existe('lettre_inscrits') && bd_colonne_existe('lettre_inscrits', 'jeton');
}

/** Les textes, selon la langue du visiteur. */
function inscription_textes(string $langue): array
{
    $artiste = reglage_sur('artiste_nom') ?: 'Pierre Bleuse';
    if ($langue === 'fr') {
        return [
            'sujet' => 'Confirmez votre inscription à la lettre de ' . $artiste,
            'titre' => 'Une dernière étape',
            'texte' => "Vous avez demandé à recevoir la lettre d'information de $artiste : ses concerts et son actualité, une fois par mois.\n\nPour confirmer votre inscription, cliquez sur le bouton ci-dessous. Sans ce clic, rien n'est enregistré.\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez simplement ce message.",
            'bouton' => 'Je confirme mon inscription',
            'desinscrire' => 'Pour vous désinscrire à tout moment :',
            'deja_sujet' => 'Vous êtes déjà inscrit à la lettre de ' . $artiste,
            'deja_titre' => 'Déjà inscrit',
            'deja_texte' => "Cette adresse reçoit déjà la lettre d'information de $artiste : il n'y a rien à faire.\n\nSi vous ne souhaitez plus la recevoir :",
            'deja_bouton' => 'Me désinscrire',
            'page_confirmee' => 'Votre inscription est confirmée. À bientôt !',
            'page_deja' => 'Cette inscription était déjà confirmée.',
            'page_desinscrite' => 'Vous êtes désinscrit : vous ne recevrez plus la lettre.',
            'page_invalide' => 'Ce lien n\'est plus valable. Inscrivez-vous de nouveau depuis le site.',
            'page_merci' => 'Merci ! Un e-mail vient de vous être envoyé : cliquez sur son lien pour confirmer votre inscription.',
            'page_erreur' => 'L\'inscription n\'a pas pu être enregistrée. Réessayez dans un instant.',
            'page_invalide_email' => 'Vérifiez l\'adresse e-mail.',
            'retour' => 'Retour au site',
            'pied' => 'Lettre d\'information de ' . $artiste . '. Chaque lettre porte un lien de désinscription.',
        ];
    }
    return [
        'sujet' => 'Please confirm your subscription to ' . $artiste . '\'s newsletter',
        'titre' => 'One last step',
        'texte' => "You asked to receive $artiste's newsletter: concerts and news, once a month.\n\nTo confirm your subscription, click the button below. Without this click, nothing is recorded.\n\nIf you did not make this request, simply ignore this message.",
        'bouton' => 'Confirm my subscription',
        'desinscrire' => 'To unsubscribe at any time:',
        'deja_sujet' => 'You are already subscribed to ' . $artiste . '\'s newsletter',
        'deja_titre' => 'Already subscribed',
        'deja_texte' => "This address already receives $artiste's newsletter: there is nothing to do.\n\nIf you no longer wish to receive it:",
        'deja_bouton' => 'Unsubscribe',
        'page_confirmee' => 'Your subscription is confirmed. See you soon!',
        'page_deja' => 'This subscription was already confirmed.',
        'page_desinscrite' => 'You have been unsubscribed and will no longer receive the newsletter.',
        'page_invalide' => 'This link is no longer valid. Please subscribe again from the website.',
        'page_merci' => 'Thank you! An email is on its way: click its link to confirm your subscription.',
        'page_erreur' => 'The subscription could not be saved. Please try again in a moment.',
        'page_invalide_email' => 'Please check the email address.',
        'retour' => 'Back to the website',
        'pied' => $artiste . '\'s newsletter. Every issue carries an unsubscribe link.',
    ];
}

/** Le lien public d'une action sur une inscription (confirmer, desinscrire). */
function inscription_lien(string $action, string $jeton, string $langue): string
{
    return adresse_pupitre() . '/inscription.php?' . $action . '=' . rawurlencode($jeton) . '&lang=' . $langue;
}

/** L'adresse ramenée à sa forme de comparaison : sans espaces, en minuscules ; '' si elle n'est pas une adresse. */
function inscription_adresse(string $email): string
{
    $email = mb_strtolower(trim($email));
    if (mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return '';
    return $email;
}

/** Compte une demande venue de cette adresse IP ; faux si elle en a trop fait dans l'heure. L'adresse n'est jamais écrite. */
function inscription_tentative(string $ip): bool
{
    if ($ip === '' || !bd_table_existe('lettre_tentatives')) return true;
    $empreinte = sha1('inscription|' . $ip . '|' . env('CRON_CLE') . env('BD_NOM'));
    $n = (int) bd_valeur('SELECT COUNT(*) FROM lettre_tentatives WHERE empreinte = ? AND cree_le > ?', [$empreinte, date('Y-m-d H:i:s', time() - 3600)]);
    bd_inserer('lettre_tentatives', ['empreinte' => $empreinte]);
    return $n < INSCRIPTION_PAR_HEURE;
}

/** Le message HTML d'un mail aux inscrits : sobre, aux couleurs du site, sans la marque de Pupitre. */
function inscription_gabarit(string $titre, string $texte, array $bouton, string $lien_desinscription, string $libelle_desinscription, string $pied): string
{
    $police = 'font-family:Inter,Helvetica,Arial,sans-serif';
    $paragraphes = '';
    foreach (preg_split('/\n\s*\n/', trim($texte)) ?: [] as $p) {
        $paragraphes .= '<p style="margin:0 0 14px;' . $police . ';font-size:16px;line-height:1.55;color:#2b2f36">' . nl2br(e(trim($p)), false) . '</p>';
    }
    $action = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:10px 0 18px"><tr><td bgcolor="#060b16" style="background:#060b16;border-radius:999px">'
        . '<a href="' . e($bouton[1]) . '" style="display:inline-block;padding:13px 28px;' . $police . ';font-size:15px;font-weight:600;line-height:1.2;color:#ffffff;text-decoration:none">' . e($bouton[0]) . '</a></td></tr></table>';
    return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($titre) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f1ece4"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f1ece4"><tr><td align="center" style="padding:32px 12px">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" style="width:560px;max-width:100%;background:#ffffff;border:1px solid #e2dccf">'
        . '<tr><td style="padding:34px 36px 8px"><h1 style="margin:0 0 18px;font-family:Georgia,\'Times New Roman\',serif;font-weight:400;font-size:26px;line-height:1.2;color:#060b16">' . e($titre) . '</h1>' . $paragraphes . $action . '</td></tr>'
        . '<tr><td style="padding:16px 36px 24px;border-top:1px solid #e2dccf;' . $police . ';font-size:12px;line-height:1.5;color:#6b7280">' . e($pied)
        . ($lien_desinscription !== '' ? '<br>' . e($libelle_desinscription) . ' <a href="' . e($lien_desinscription) . '" style="color:#6b7280">' . e($lien_desinscription) . '</a>' : '') . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}

/** Envoie le mail de confirmation (ou le mot « déjà inscrit »). Rend vrai si le mail est parti ou consigné. */
function inscription_mail(array $i, bool $deja = false): bool
{
    $t = inscription_textes($i['langue']);
    $desinscrire = inscription_lien('desinscrire', $i['jeton'], $i['langue']);
    if ($deja) {
        $texte = $t['deja_texte'] . "\n" . $desinscrire;
        $html = inscription_gabarit($t['deja_titre'], $t['deja_texte'], [$t['deja_bouton'], $desinscrire], '', '', $t['pied']);
        return envoyer_mail($i['email'], '', $t['deja_sujet'], $texte, ['titre' => $t['deja_titre'], 'html' => $html, 'secret' => true, 'pied' => $t['pied']]);
    }
    $confirmer = inscription_lien('confirmer', $i['jeton'], $i['langue']);
    $texte = $t['texte'] . "\n\n" . $t['bouton'] . ' : ' . $confirmer . "\n\n" . $t['desinscrire'] . ' ' . $desinscrire;
    $html = inscription_gabarit($t['titre'], $t['texte'], [$t['bouton'], $confirmer], $desinscrire, $t['desinscrire'], $t['pied']);
    return envoyer_mail($i['email'], '', $t['sujet'], $texte, ['titre' => $t['titre'], 'html' => $html, 'secret' => true, 'pied' => $t['pied']]);
}

/**
 * Une demande d'inscription venue du site. Rend ['ok' => bool, 'code' => 'ok' | 'invalide' | 'trop' | 'erreur'].
 * Le site reçoit la même réponse qu'une adresse soit nouvelle, en attente ou déjà confirmée.
 */
function inscription_demander(string $email, string $langue, string $origine, string $ip): array
{
    if (!inscriptions_pretes()) return ['ok' => false, 'code' => 'erreur'];
    $email = inscription_adresse($email);
    if ($email === '') return ['ok' => false, 'code' => 'invalide'];
    if (!inscription_tentative($ip)) return ['ok' => false, 'code' => 'trop'];
    $langue = in_array($langue, ['fr', 'en'], true) ? $langue : (langue_defaut() === 'fr' ? 'fr' : 'en');
    $origine = preg_match('/^[a-z_]{1,20}$/', $origine) ? $origine : 'site';
    $i = bd_ligne('SELECT * FROM lettre_inscrits WHERE email = ?', [$email]);
    if ($i && $i['statut'] === 'confirmee') {
        if ($i['jeton'] === '') { $i['jeton'] = bin2hex(random_bytes(32)); bd_modifier('lettre_inscrits', ['jeton' => $i['jeton']], ['id' => $i['id']]); }
        inscription_mail(['langue' => $langue] + $i, true);          // dans la langue de la demande du jour
        return ['ok' => true, 'code' => 'ok'];
    }
    $jeton = bin2hex(random_bytes(32));
    $donnees = ['langue' => $langue, 'statut' => 'a_confirmer', 'jeton' => $jeton, 'source' => $origine, 'demande_le' => date('Y-m-d H:i:s')];
    if ($i) {
        bd_modifier('lettre_inscrits', $donnees + ['desinscrit_le' => null], ['id' => $i['id']]);
        $i = array_merge($i, $donnees);
    } else {
        $id = bd_inserer('lettre_inscrits', ['email' => $email] + $donnees);
        $i = ['id' => $id, 'email' => $email] + $donnees;
        journaliser('creation', 'lettre_inscrit', (int) $id, 'Demande d\'inscription à la lettre (' . $langue . ')', null, ['origine' => $origine]);
    }
    inscription_mail($i);
    return ['ok' => true, 'code' => 'ok'];
}

/** Le clic de confirmation. Rend 'confirmee', 'deja', 'expire' ou 'inconnu'. */
function inscription_confirmer(string $jeton): string
{
    if (!inscriptions_pretes() || !preg_match('/^[0-9a-f]{64}$/', $jeton)) return 'inconnu';
    $i = bd_ligne('SELECT * FROM lettre_inscrits WHERE jeton = ?', [$jeton]);
    if (!$i) return 'inconnu';
    if ($i['statut'] === 'confirmee') return 'deja';
    if ($i['demande_le'] && strtotime($i['demande_le']) < time() - INSCRIPTION_VALIDITE * 86400) return 'expire';
    bd_modifier('lettre_inscrits', ['statut' => 'confirmee', 'confirme_le' => date('Y-m-d H:i:s'), 'desinscrit_le' => null], ['id' => $i['id']]);
    journaliser('statut', 'lettre_inscrit', (int) $i['id'], 'Inscription à la lettre confirmée', ['statut' => $i['statut']], ['statut' => 'confirmee']);
    $GLOBALS['donnees_modifiees'] = true;
    $i['statut'] = 'confirmee';
    inscription_mailjet_pousser($i);
    return 'confirmee';
}

/** Le clic de désinscription (lien d'un mail), ou la demande depuis Pupitre. Rend vrai si une inscription a été retirée. */
function inscription_desinscrire(string $jeton): bool
{
    if (!inscriptions_pretes() || !preg_match('/^[0-9a-f]{64}$/', $jeton)) return false;
    $i = bd_ligne('SELECT * FROM lettre_inscrits WHERE jeton = ?', [$jeton]);
    if (!$i) return false;
    return inscription_retirer($i);
}

function inscription_retirer(array $i): bool
{
    if ($i['statut'] === 'desinscrite') return true;
    bd_modifier('lettre_inscrits', ['statut' => 'desinscrite', 'desinscrit_le' => date('Y-m-d H:i:s')], ['id' => $i['id']]);
    journaliser('statut', 'lettre_inscrit', (int) $i['id'], 'Désinscription de la lettre', ['statut' => $i['statut']], ['statut' => 'desinscrite']);
    $GLOBALS['donnees_modifiees'] = true;
    if ($i['mailjet_le']) inscription_mailjet_action($i['email'], 'unsub');
    return true;
}

/** Mailjet : la liste de contacts réglée, ou ''. */
function inscription_liste(): string
{
    return preg_match('/^\d+$/', env('MAILJET_LISTE_ID')) ? env('MAILJET_LISTE_ID') : '';
}

function inscription_mailjet_configure(): bool
{
    return inscription_liste() !== '' && env('MAILJET_CLE') !== '' && env('MAILJET_SECRET') !== '';
}

/**
 * Une action sur la liste Mailjet (addnoforce, addforce, unsub, remove), par l'API « managecontact » de la liste.
 * Rend [ok, identifiant du contact ou '', erreur]. Rien ne part pour une adresse d'essai ni sans liste réglée.
 */
function inscription_mailjet_action(string $email, string $action): array
{
    if (!inscription_mailjet_configure()) return [false, '', 'Liste Mailjet non réglée (MAILJET_LISTE_ID).'];
    if (mail_adresse_essai($email)) return [false, '', 'Adresse d\'essai : rien n\'est envoyé à Mailjet.'];
    $ch = curl_init('https://api.mailjet.com/v3/REST/contactslist/' . inscription_liste() . '/managecontact');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['Email' => $email, 'Action' => $action], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_USERPWD => env('MAILJET_CLE') . ':' . env('MAILJET_SECRET'),
    ]);
    $reponse = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erreur = curl_errno($ch);
    curl_close($ch);
    $ok = $erreur === 0 && $code >= 200 && $code < 300;
    $id = '';
    $detail = '';
    if (is_string($reponse) && ($r = json_decode($reponse, true))) {
        $id = (string) ($r['Data'][0]['ContactID'] ?? '');
        $detail = (string) ($r['ErrorMessage'] ?? $r['ErrorInfo'] ?? '');
    }
    journal_fichier('mails', 'liste Mailjet (' . $action . ') : ' . ($ok ? 'ok' : 'échec HTTP ' . $code . ($erreur ? ', cURL ' . $erreur : '')));
    return [$ok, $id, $ok ? '' : ('Mailjet : HTTP ' . $code . ($detail !== '' ? ' · ' . mb_substr($detail, 0, 200) : ($erreur ? ' · cURL ' . $erreur : '')))];
}

/** Ajoute une inscription confirmée à la liste Mailjet (addnoforce : une adresse qui s'y est désinscrite n'est pas forcée). */
function inscription_mailjet_pousser(array $i): bool
{
    if ($i['statut'] !== 'confirmee') return false;
    if (!inscription_mailjet_configure()) { bd_modifier('lettre_inscrits', ['erreur' => ''], ['id' => $i['id']]); return false; }
    [$ok, $id, $erreur] = inscription_mailjet_action($i['email'], 'addnoforce');
    bd_modifier('lettre_inscrits', $ok ? ['mailjet_id' => mb_substr($id, 0, 40), 'mailjet_le' => date('Y-m-d H:i:s'), 'erreur' => ''] : ['erreur' => mb_substr($erreur, 0, 300)], ['id' => $i['id']]);
    return $ok;
}

/** Rattrape ce qui manque à la liste Mailjet : les confirmées pas encore poussées, ou refusées. Rend le nombre d'adresses poussées. */
function inscriptions_synchroniser(): int
{
    if (!inscriptions_pretes() || !inscription_mailjet_configure()) return 0;
    $n = 0;
    foreach (bd_lignes("SELECT * FROM lettre_inscrits WHERE statut = 'confirmee' AND mailjet_le IS NULL ORDER BY confirme_le LIMIT 100") as $i) {
        if (inscription_mailjet_pousser($i)) $n++;
    }
    return $n;
}

/** Travaux de nuit : les tentatives d'inscription de plus d'un jour sont effacées, et la liste Mailjet rattrapée. */
function inscriptions_nuit(): void
{
    if (bd_table_existe('lettre_tentatives')) bd_requete('DELETE FROM lettre_tentatives WHERE cree_le < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    inscriptions_synchroniser();
}

function inscriptions_lister(string $statut = ''): array
{
    if (!inscriptions_pretes()) return [];
    return $statut !== '' && isset(INSCRIPTION_STATUTS[$statut])
        ? bd_lignes('SELECT * FROM lettre_inscrits WHERE statut = ? ORDER BY id DESC', [$statut])
        : bd_lignes('SELECT * FROM lettre_inscrits ORDER BY id DESC');
}

function inscriptions_decompte(): array
{
    $d = array_fill_keys(array_keys(INSCRIPTION_STATUTS), 0) + ['mailjet' => 0, 'attente_mailjet' => 0];
    if (!inscriptions_pretes()) return $d;
    foreach (bd_lignes('SELECT statut, COUNT(*) AS n FROM lettre_inscrits GROUP BY statut') as $l) if (isset($d[$l['statut']])) $d[$l['statut']] = (int) $l['n'];
    $d['mailjet'] = (int) bd_valeur("SELECT COUNT(*) FROM lettre_inscrits WHERE statut = 'confirmee' AND mailjet_le IS NOT NULL");
    $d['attente_mailjet'] = $d['confirmee'] - $d['mailjet'];
    return $d;
}
