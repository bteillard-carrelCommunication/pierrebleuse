<?php
/**
 * Lettre d'information : les INSCRIPTIONS venues du site, et leur envoi à la liste de contacts Mailjet quand elle
 * est réglée.
 *
 * Parcours (02/12/2026 : inscription directe, la double confirmation est retirée à la demande du client). Le
 * formulaire du site envoie l'adresse à pupitre/inscription.php. Pupitre l'inscrit aussitôt (« confirmée », datée),
 * l'ajoute à la liste Mailjet (MAILJET_LISTE_ID du .env ; sans liste réglée, elle reste dans Pupitre et l'écran
 * « Inscriptions » le dit, le rattrapage se fait d'un bouton), et lui envoie un e-mail de confirmation : l'inscription
 * est enregistrée, voici le lien pour se désinscrire (module mail : Mailjet transactionnel, ou le journal des mails
 * sans clé). L'issue de ce mail est notée sur l'inscription (mail_etat : envoyé, échec, non envoyé), pour qu'une
 * inscription sans mail se voie sur l'écran. Le lien de désinscription retire l'adresse (« désinscrite », retirée de
 * la liste Mailjet) ; chaque lettre envoyée par Mailjet porte le sien. Une adresse déjà inscrite qui se réinscrit
 * reçoit un mot le disant, sans que le site révèle qu'elle est connue ; une adresse désinscrite qui revient est
 * réinscrite (et remise dans la liste Mailjet). Les demandes d'avant, restées « à confirmer », gardent leur lien :
 * il confirme toujours (inscription_confirmer), et l'écran peut les confirmer à la main.
 *
 * Garde-fous : un piège à robots (champ caché du formulaire, à laisser vide ; il porte un nom qui ne dit rien au
 * remplissage automatique des navigateurs, qui remplissait l'ancien « site_web » et faisait écarter de vraies
 * demandes en silence : chaque demande écartée est désormais consignée dans le journal « lettre »), dix demandes par
 * heure et par adresse IP (empreinte salée, jamais l'adresse elle-même : lettre_tentatives, purgée chaque nuit ;
 * derrière le serveur frontal, l'adresse est celle qu'il transmet, inscription_ip()), les adresses d'essai jamais
 * écrites (mail.php). Les textes des mails et des pages sont ici, en français et en anglais : la langue est celle du
 * visiteur sur le site.
 */

defined('PUPITRE') or exit;

const INSCRIPTION_STATUTS = ['a_confirmer' => ['À confirmer', 'puce--alerte'], 'confirmee' => ['Confirmée', 'puce--ok'], 'desinscrite' => ['Désinscrite', '']];
const INSCRIPTION_PAR_HEURE = 10;
const INSCRIPTION_VALIDITE = 30;     // jours : au-delà, le lien de confirmation d'une ancienne demande ne vaut plus
/** Ce qu'est devenu le mail de confirmation d'une inscription : clé => [libellé, classe de la puce]. */
const INSCRIPTION_MAILS = ['envoye' => ['mail envoyé', 'puce--ok'], 'echec' => ['mail en échec', 'puce--erreur'], 'non_envoye' => ['mail non envoyé', 'puce--alerte']];

function inscriptions_pretes(): bool
{
    return bd_table_existe('lettre_inscrits') && bd_colonne_existe('lettre_inscrits', 'jeton');
}

/** Les textes des PAGES publiques de l'inscription, selon la langue du visiteur. Ceux des mails se saisissent dans Pupitre (inclus/mails_textes.php). */
function inscription_textes(string $langue): array
{
    if ($langue === 'fr') {
        return [
            'page_confirmee' => 'Votre inscription est confirmée. À bientôt !',
            'page_deja' => 'Cette inscription était déjà confirmée.',
            'page_desinscrite' => 'Vous êtes désinscrit : vous ne recevrez plus la lettre.',
            'page_invalide' => 'Ce lien n\'est plus valable. Inscrivez-vous de nouveau depuis le site.',
            'page_merci' => 'Merci ! Votre inscription est enregistrée. Un e-mail de confirmation vient de vous être envoyé.',
            'page_erreur' => 'L\'inscription n\'a pas pu être enregistrée. Réessayez dans un instant.',
            'page_invalide_email' => 'Vérifiez l\'adresse e-mail.',
            'retour' => 'Retour au site',
        ];
    }
    return [
        'page_confirmee' => 'Your subscription is confirmed. See you soon!',
        'page_deja' => 'This subscription was already confirmed.',
        'page_desinscrite' => 'You have been unsubscribed and will no longer receive the newsletter.',
        'page_invalide' => 'This link is no longer valid. Please subscribe again from the website.',
        'page_merci' => 'Thank you! Your subscription is recorded. A confirmation email is on its way.',
        'page_erreur' => 'The subscription could not be saved. Please try again in a moment.',
        'page_invalide_email' => 'Please check the email address.',
        'retour' => 'Back to the website',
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

/**
 * L'adresse IP du visiteur, pour le seul garde-fou des demandes. Derrière un serveur frontal (nginx devant Apache : la
 * préproduction), REMOTE_ADDR est l'adresse du frontal, la même pour tout le monde : la limite par heure valait alors
 * pour tous les visiteurs réunis. On lit dans ce cas l'adresse que le frontal transmet : X-Real-IP, sinon la DERNIÈRE
 * de X-Forwarded-For (celle qu'il ajoute lui-même ; les précédentes viennent du client et ne prouvent rien).
 */
function inscription_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $privee = $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if (!$privee) return $ip;
    $transmises = array_filter(array_map('trim', [(string) ($_SERVER['HTTP_X_REAL_IP'] ?? ''), (string) (array_slice(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')), -1)[0] ?? '')]), 'strlen');
    foreach ($transmises as $x) if (filter_var($x, FILTER_VALIDATE_IP)) return $x;
    return $ip;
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

/**
 * Envoie un mail à un inscrit. $quoi : « bienvenue » (l'inscription est enregistrée : c'est le mail de confirmation
 * d'aujourd'hui), « deja » (cette adresse est déjà inscrite), « confirmer » (l'ancien mail à lien de confirmation, pour
 * une demande d'avant le 02/12/2026 restée en attente). Note l'issue sur l'inscription (mail_etat, mail_le) et rend
 * vrai si Mailjet a accepté le message.
 */
function inscription_mail(array $i, string $quoi = 'bienvenue'): bool
{
    // (13/12/2026) les textes se saisissent dans Pupitre (Administration › Mails), le gabarit est celui de tous les mails
    $langue = $i['langue'] === 'fr' ? 'fr' : 'en';
    $desinscrire = inscription_lien('desinscrire', $i['jeton'], $i['langue']);
    $artiste = reglage_sur('artiste_nom') ?: 'Pierre Bleuse';
    $o = ['secret' => true, 'nature' => 'lettre', 'langue' => $langue];
    if ($quoi === 'deja') {
        $t = mail_textes('inscription_deja', ['artiste' => $artiste, 'lien' => $desinscrire], $langue);
        $ok = envoyer_mail($i['email'], '', $t['sujet'], $t['texte'], $o + ['titre' => $t['titre'], 'bouton' => [$t['bouton'], $desinscrire]]);
    } elseif ($quoi === 'confirmer') {
        $confirmer = inscription_lien('confirmer', $i['jeton'], $i['langue']);
        $t = mail_textes('inscription_confirmer', ['artiste' => $artiste, 'lien' => $confirmer], $langue);
        $ok = envoyer_mail($i['email'], '', $t['sujet'], $t['texte'], $o + ['titre' => $t['titre'], 'bouton' => [$t['bouton'], $confirmer], 'mention' => [$t['mention'] ?? '', $desinscrire]]);
    } else {
        $site = site_adresse();
        $t = mail_textes('inscription_bienvenue', ['artiste' => $artiste, 'lien' => $site], $langue);
        $ok = envoyer_mail($i['email'], '', $t['sujet'], $t['texte'], $o + ['titre' => $t['titre'], 'bouton' => [$t['bouton'], $site], 'mention' => [$t['mention'] ?? '', $desinscrire]]);
    }
    // l'issue, sur l'inscription : une inscription sans mail doit se voir
    if (!empty($i['id']) && bd_colonne_existe('lettre_inscrits', 'mail_etat')) {
        $envoyable = !mail_adresse_essai($i['email']) && env('MAILJET_CLE') !== '' && env('MAILJET_SECRET') !== '' && env('MAIL_EXPEDITEUR') !== '';
        bd_modifier('lettre_inscrits', ['mail_etat' => $ok ? 'envoye' : ($envoyable ? 'echec' : 'non_envoye'), 'mail_le' => date('Y-m-d H:i:s')], ['id' => $i['id']]);
    }
    return $ok;
}

/**
 * Une demande d'inscription venue du site : l'adresse est inscrite aussitôt (02/12/2026 : plus de double
 * confirmation), envoyée à la liste Mailjet, et reçoit son mail de confirmation.
 * Rend ['ok' => bool, 'code' => 'ok' | 'invalide' | 'trop' | 'erreur']. Le site reçoit la même réponse qu'une
 * adresse soit nouvelle ou déjà inscrite.
 */
function inscription_demander(string $email, string $langue, string $origine, string $ip): array
{
    if (!inscriptions_pretes()) return ['ok' => false, 'code' => 'erreur'];
    $email = inscription_adresse($email);
    if ($email === '') return ['ok' => false, 'code' => 'invalide'];
    if (!inscription_tentative($ip)) {
        journal_fichier('lettre', 'demande refusée : plus de ' . INSCRIPTION_PAR_HEURE . ' demandes dans l\'heure depuis la même connexion');
        return ['ok' => false, 'code' => 'trop'];
    }
    $langue = in_array($langue, ['fr', 'en'], true) ? $langue : (langue_defaut() === 'fr' ? 'fr' : 'en');
    $origine = preg_match('/^[a-z_]{1,20}$/', $origine) ? $origine : 'site';
    $i = bd_ligne('SELECT * FROM lettre_inscrits WHERE email = ?', [$email]);
    if ($i && $i['statut'] === 'confirmee') {
        if ($i['jeton'] === '') { $i['jeton'] = bin2hex(random_bytes(32)); bd_modifier('lettre_inscrits', ['jeton' => $i['jeton']], ['id' => $i['id']]); }
        inscription_mail(['langue' => $langue] + $i, 'deja');          // dans la langue de la demande du jour
        return ['ok' => true, 'code' => 'ok'];
    }
    $maintenant = date('Y-m-d H:i:s');
    $revient = $i && $i['statut'] === 'desinscrite';                    // elle s'était désinscrite : la liste Mailjet doit la reprendre
    $donnees = ['langue' => $langue, 'statut' => 'confirmee', 'jeton' => ($i && $i['jeton'] !== '') ? $i['jeton'] : bin2hex(random_bytes(32)), 'source' => $origine,
        'demande_le' => $maintenant, 'confirme_le' => $maintenant, 'desinscrit_le' => null];
    try {
        if ($i) {
            bd_modifier('lettre_inscrits', $donnees + ($revient ? ['mailjet_le' => null, 'erreur' => ''] : []), ['id' => $i['id']]);
            journaliser('statut', 'lettre_inscrit', (int) $i['id'], $revient ? 'Réinscription à la lettre (' . $langue . ')' : 'Inscription à la lettre (' . $langue . ')', ['statut' => $i['statut']], ['statut' => 'confirmee']);
            $i = array_merge($i, $donnees, $revient ? ['mailjet_le' => null, 'erreur' => ''] : []);
        } else {
            $id = bd_inserer('lettre_inscrits', ['email' => $email] + $donnees);
            $i = (bd_ligne('SELECT * FROM lettre_inscrits WHERE id = ?', [$id]) ?: []) + ['id' => $id, 'email' => $email] + $donnees;
            journaliser('creation', 'lettre_inscrit', (int) $id, 'Inscription à la lettre (' . $langue . ')', null, ['origine' => $origine]);
        }
    } catch (Throwable $e) {
        journal_fichier('lettre', 'inscription impossible : ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine());
        return ['ok' => false, 'code' => 'erreur'];
    }
    $GLOBALS['donnees_modifiees'] = true;
    // la liste et le mail viennent après l'enregistrement : aucun des deux ne peut faire perdre l'inscription
    try { inscription_mailjet_pousser($i, $revient); } catch (Throwable $e) { journal_fichier('lettre', 'liste Mailjet : ' . get_class($e)); }
    try { inscription_mail($i, 'bienvenue'); } catch (Throwable $e) { journal_fichier('lettre', 'mail de confirmation : ' . get_class($e)); }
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
    // elle est retirée de la liste où elle était entrée (celle des abonnés, ou la liste de test)
    if ($i['mailjet_le']) inscription_mailjet_action($i['email'], 'unsub', (string) ($i['mailjet_liste'] ?? ''));
    return true;
}

/** Les deux listes de contacts de Mailjet : ['reel' => celle des abonnés (MAILJET_LISTE_ID du .env), 'test' => la liste de test (Réglages)] ; '' quand elle n'est pas réglée. */
function mailjet_listes_reglees(): array
{
    $reel = (string) env('MAILJET_LISTE_ID');
    $test = function_exists('reglage') ? preg_replace('/\D/', '', reglage('mailjet_liste_test')) : '';
    return ['reel' => preg_match('/^\d+$/', $reel) ? $reel : '', 'test' => $test];
}

/** Mailjet : la liste où entrent les inscriptions, selon le mode des mails (abonnés, ou liste de test) ; '' si elle n'est pas réglée. */
function inscription_liste(): string
{
    return mailjet_listes_reglees()[mails_mode() === 'test' ? 'test' : 'reel'];
}

/** Ce qu'il faut régler pour que les inscriptions entrent dans une liste, dit en clair selon le mode. */
function inscription_liste_manque(): string
{
    return mails_mode() === 'test' ? 'La liste de test n\'est pas réglée (Administration › Réglages, carte « Mails »).' : 'La liste Mailjet n\'est pas réglée (MAILJET_LISTE_ID dans pupitre/.env).';
}

/** La colonne `lettre_inscrits.mailjet_liste` (migration 027) : la liste où l'adresse est entrée. Absente tant que la migration n'est pas passée. */
function inscription_liste_notee(): bool
{
    static $oui = null;
    return $oui ??= bd_colonne_existe('lettre_inscrits', 'mailjet_liste');
}

/**
 * Où est cette inscription, au regard du mode : '' (dans aucune liste), 'ici' (dans la liste du mode actif),
 * 'test' (dans la liste de test alors qu'on est revenu aux abonnés), 'reel' (dans la liste des abonnés, en mode test).
 * Une adresse entrée avant la migration 027 est dans la liste des abonnés : il n'y en avait pas d'autre.
 */
function inscription_ou(array $i): string
{
    if (empty($i['mailjet_le'])) return '';
    $l = mailjet_listes_reglees();
    $sa = (string) ($i['mailjet_liste'] ?? '');
    $genre = ($sa !== '' && $sa === $l['test']) ? 'test' : 'reel';
    return $genre === mails_mode() ? 'ici' : $genre;
}

function inscription_mailjet_configure(): bool
{
    return inscription_liste() !== '' && env('MAILJET_CLE') !== '' && env('MAILJET_SECRET') !== '';
}

/**
 * Une action sur la liste Mailjet (addnoforce, addforce, unsub, remove), par l'API « managecontact » de la liste.
 * Rend [ok, identifiant du contact ou '', erreur]. Rien ne part pour une adresse d'essai ni sans liste réglée.
 */
function inscription_mailjet_action(string $email, string $action, string $liste = ''): array
{
    // $liste : une liste précise (celle où l'adresse était entrée) ; sinon celle du mode actif
    if (!preg_match('/^\d+$/', $liste)) $liste = inscription_liste();
    if ($liste === '' || env('MAILJET_CLE') === '' || env('MAILJET_SECRET') === '') return [false, '', inscription_liste_manque()];
    if (mail_adresse_essai($email)) return [false, '', 'Adresse d\'essai : rien n\'est envoyé à Mailjet.'];
    $ch = curl_init((function_exists('mailjet_base') ? mailjet_base() : 'https://api.mailjet.com') . '/v3/REST/contactslist/' . $liste . '/managecontact');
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
    journal_fichier('mails', 'liste Mailjet n° ' . $liste . ' (' . $action . ') : ' . ($ok ? 'ok' : 'échec HTTP ' . $code . ($erreur ? ', cURL ' . $erreur : '')));
    return [$ok, $id, $ok ? '' : ('Mailjet : HTTP ' . $code . ($detail !== '' ? ' · ' . mb_substr($detail, 0, 200) : ($erreur ? ' · cURL ' . $erreur : '')))];
}

/**
 * Ajoute une inscription confirmée à la liste Mailjet. « addnoforce » : une adresse qui s'est désinscrite dans Mailjet
 * n'y est pas remise de force ; $forcer (« addforce ») : elle s'était désinscrite et vient de se réinscrire elle-même
 * sur le site, la liste doit la reprendre.
 */
function inscription_mailjet_pousser(array $i, bool $forcer = false): bool
{
    if ($i['statut'] !== 'confirmee') return false;
    if (!inscription_mailjet_configure()) { bd_modifier('lettre_inscrits', ['erreur' => ''], ['id' => $i['id']]); return false; }
    $liste = inscription_liste();
    [$ok, $id, $erreur] = inscription_mailjet_action($i['email'], $forcer ? 'addforce' : 'addnoforce', $liste);
    $note = $ok ? ['mailjet_id' => mb_substr($id, 0, 40), 'mailjet_le' => date('Y-m-d H:i:s'), 'erreur' => ''] : ['erreur' => mb_substr($erreur, 0, 300)];
    if ($ok && inscription_liste_notee()) $note['mailjet_liste'] = $liste;
    bd_modifier('lettre_inscrits', $note, ['id' => $i['id']]);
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
