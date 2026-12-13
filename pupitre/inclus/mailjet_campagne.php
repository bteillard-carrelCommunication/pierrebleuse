<?php
/**
 * Envoyer une lettre par Mailjet depuis Pupitre (03/12/2026). Jusqu'ici la lettre se composait dans Pupitre, se
 * téléchargeait, et se collait dans l'outil d'envoi. Elle peut désormais partir d'ici, vers une liste de contacts
 * de Mailjet, par l'API des brouillons de campagne :
 *
 *   POST /v3/REST/campaigndraft                         crée le brouillon (objet, expéditeur, liste de contacts) ;
 *   POST /v3/REST/campaigndraft/{id}/detailcontent      y pose la lettre (« Html-part », « Text-part ») ;
 *   POST /v3/REST/campaigndraft/{id}/test               envoie un essai à des adresses données ;
 *   POST /v3/REST/campaigndraft/{id}/schedule           programme l'envoi à une date (« Date », RFC 3339) ;
 *   POST /v3/REST/campaigndraft/{id}/send               envoie tout de suite ;
 *   DELETE /v3/REST/campaigndraft/{id}/schedule         annule un envoi programmé ;
 *   GET /v3/REST/campaigndraft/{id}/status              dit où il en est ;
 *   GET /v3/REST/contactslist                           les listes de contacts et leur nombre d'abonnés.
 *
 * Garde-fous (un envoi de masse ne se rattrape pas) :
 *   - l'envoi est ARRÊTÉ par défaut (réglage `mailjet_envoi` : '' arrêté, 'test' permis vers la liste de test seulement,
 *     'reel' permis aussi vers la liste des abonnés). Seul un pilote le règle (Réglages, carte « Mails et lettre : Mailjet ») ;
 *   - deux listes : celle des abonnés (MAILJET_LISTE_ID du .env, où entrent les inscrits du site) et une liste de test
 *     (réglage `mailjet_liste_test`). On choisit la liste à chaque envoi, parmi celles que le réglage permet ;
 *   - le mode des mails (mails_mode(), inclus/mail.php) : en mode test, SEULE la liste de test est permise, quel que soit
 *     le réglage de l'envoi ;
 *   - une lettre qui part à la liste de test porte « [test] » en tête de son objet (mail_objet()) ; jamais celle des abonnés ;
 *   - jamais d'envoi automatique : ni règle, ni tâche de fond. Toujours un bouton, avec le nombre de contacts à confirmer ;
 *   - une lettre sans lien de désinscription ([[UNSUB_LINK_…]] de Mailjet) n'est pas envoyée à une liste ;
 *   - une lettre déjà envoyée ne repart pas ; un envoi programmé s'annule tant qu'il n'est pas parti ;
 *   - le message de refus de Mailjet est montré tel quel.
 *
 * Ce qui part : la lettre telle qu'elle est ENREGISTRÉE (lettre_rendre() : la mise en page et ses zones), son objet (le
 * titre de l'action), une version texte tirée du HTML. L'expéditeur est MAIL_EXPEDITEUR (il doit être validé chez Mailjet).
 *
 * Rien de ceci n'a été joué contre le vrai Mailjet depuis ce poste : seulement contre un faux (tests/faux-mailjet.py,
 * tests/mailjet-campagne.py). À éprouver sur la liste de test avant tout envoi aux abonnés.
 */

defined('PUPITRE') or exit;

const MAILJET_ENVOIS = ['' => 'Arrêté : la lettre se télécharge et s\'envoie depuis Mailjet', 'test' => 'Permis vers la liste de test seulement', 'reel' => 'Permis, y compris vers la liste des abonnés'];
const MAILJET_ETATS = ['brouillon' => 'Brouillon chez Mailjet', 'programmee' => 'Envoi programmé', 'envoyee' => 'Envoyée'];

function mailjet_envoi(): string
{
    $e = reglage('mailjet_envoi');
    return isset(MAILJET_ENVOIS[$e]) ? $e : '';
}

/** L'adresse de l'API : celle de Mailjet ; MAILJET_URL n'est admise que vers une fausse API locale (essais). */
function mailjet_base(): string
{
    $u = (string) env('MAILJET_URL');
    return preg_match('#^http://127\.0\.0\.1:\d+(/|$)#', $u) ? rtrim($u, '/') : 'https://api.mailjet.com';
}

/** Appelle l'API de Mailjet. Rend [données (le contenu de « Data » quand il y en a un), erreur lisible ou '']. */
function mailjet_api(string $methode, string $chemin, ?array $corps = null, array $params = []): array
{
    if (env('MAILJET_CLE') === '' || env('MAILJET_SECRET') === '') return [null, 'Mailjet n\'est pas configuré : MAILJET_CLE et MAILJET_SECRET dans pupitre/.env.'];
    $ch = curl_init(mailjet_base() . $chemin . ($params ? '?' . http_build_query($params) : ''));
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => env('MAILJET_CLE') . ':' . env('MAILJET_SECRET'),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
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
    if ($souci !== 0 || !is_string($reponse)) return [null, 'Mailjet ne répond pas (réseau, cURL ' . $souci . '). Vérifiez dans Mailjet avant de recommencer.'];
    $d = json_decode($reponse, true);
    if ($code < 200 || $code >= 300) {
        $dit = '';
        if (is_array($d)) foreach (['ErrorMessage', 'ErrorInfo', 'message', 'error'] as $k) if (!empty($d[$k]) && is_string($d[$k])) { $dit = $d[$k]; break; }
        $quoi = [401 => 'refuse l\'accès (clés)', 403 => 'refuse l\'accès', 404 => 'ne connaît pas cette ressource', 429 => 'limite le nombre d\'appels'][$code] ?? 'a refusé la demande';
        return [null, 'Mailjet ' . $quoi . ' (' . $code . ')' . ($dit !== '' ? ' : ' . mb_substr($dit, 0, 300) : '.')];
    }
    return [is_array($d) ? (array_key_exists('Data', $d) && is_array($d['Data']) ? $d['Data'] : $d) : [], ''];
}

/** Les listes de contacts du compte : [[id, nom, abonnés], …]. Rend [listes, erreur]. */
function mailjet_listes(): array
{
    [$d, $erreur] = mailjet_api('GET', '/v3/REST/contactslist', null, ['Limit' => 200]);
    if ($d === null) return [[], $erreur];
    $l = [];
    foreach ($d as $x) {
        if (!is_array($x) || empty($x['ID']) || !empty($x['IsDeleted'])) continue;
        $l[] = ['id' => (string) $x['ID'], 'nom' => (string) ($x['Name'] ?? ('Liste ' . $x['ID'])), 'abonnes' => (int) ($x['SubscriberCount'] ?? 0)];
    }
    usort($l, fn($a, $b) => strcasecmp($a['nom'], $b['nom']));
    return [$l, ''];
}

/** Les listes vers lesquelles l'envoi est permis maintenant : ['test' => id, 'reel' => id] (seulement celles réglées et permises). */
function mailjet_listes_permises(): array
{
    $e = mailjet_envoi();
    $l = [];
    $test = preg_replace('/\D/', '', reglage('mailjet_liste_test'));
    $reel = preg_replace('/\D/', '', (string) env('MAILJET_LISTE_ID'));
    if ($e !== '' && $test !== '') $l['test'] = $test;
    // en mode test, rien ne part aux abonnés, même si l'envoi vers eux est ouvert
    if ($e === 'reel' && $reel !== '' && mails_mode() !== 'test') $l['reel'] = $reel;
    return $l;
}

/** Pourquoi Pupitre ne peut pas envoyer de lettre maintenant ; '' s'il le peut. */
function mailjet_envoi_actif(): string
{
    if (env('MAILJET_CLE') === '' || env('MAILJET_SECRET') === '' || env('MAIL_EXPEDITEUR') === '') return 'Mailjet n\'est pas configuré sur ce poste (clés et expéditeur dans pupitre/.env).';
    if (mailjet_envoi() === '') return 'L\'envoi par Mailjet est arrêté : un pilote l\'ouvre dans Administration › Réglages, carte « Mails et lettre : Mailjet ».';
    if (!mailjet_listes_permises()) return 'Aucune liste de contacts n\'est réglée : choisissez la liste de test dans Administration › Réglages.';
    return '';
}

/** Cette liste est-elle la liste de test ? Une lettre qui y part est un envoi de test : son objet porte « [test] ». */
function mailjet_liste_de_test(string $liste): bool
{
    $test = preg_replace('/\D/', '', reglage('mailjet_liste_test'));
    return $liste !== '' && $liste === $test;
}

/** Le HTML ramené à un texte lisible, pour la partie texte du message. */
function lettre_texte_brut(string $html): string
{
    $t = preg_replace('#<(style|script|head)\b[^>]*>.*?</\1>#is', '', $html);
    $t = preg_replace('#<a\b[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', '$2 ($1)', $t);
    $t = preg_replace('#<(br|/p|/div|/tr|/h[1-6]|/li)\b[^>]*>#i', "\n", $t);
    $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace('/[ \t\x{00a0}]+/u', ' ', $t);
    return trim(preg_replace('/\n\s*\n\s*\n+/', "\n\n", preg_replace('/^ +| +$/m', '', $t)));
}

/** La lettre d'une action telle qu'elle partirait : ['objet', 'html', 'texte', 'modele'] ; null sans mise en page. */
function lettre_a_envoyer(array $a): ?array
{
    $m = modele_lettre_lire((int) ($a['modele_lettre_id'] ?? 0));
    if (!$m) return null;
    $html = lettre_rendre($m, $a);
    if (!preg_match('/<html\b/i', $html)) $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0">' . $html . '</body></html>';
    return ['objet' => trim((string) $a['titre']), 'html' => $html, 'texte' => lettre_texte_brut($html), 'modele' => $m['nom'] ?? ''];
}

/** Ce qui empêche d'envoyer CETTE lettre ; [] si rien. $essai : pour un essai, le lien de désinscription n'est pas exigé. */
function lettre_envoi_manques(array $a, bool $essai = false): array
{
    if (($a['canal'] ?? '') !== 'lettre') return ['Seule une lettre s\'envoie par Mailjet.'];
    $m = [];
    if (($a['mailjet_etat'] ?? '') === 'envoyee') return ['Cette lettre est déjà partie.'];
    if (($a['mailjet_etat'] ?? '') === 'programmee') return ['L\'envoi est déjà programmé : annulez-le d\'abord pour le changer.'];
    $l = lettre_a_envoyer($a);
    if (!$l) return ['Choisissez d\'abord une mise en page (carte « Mise en page et contenu »).'];
    if ($l['objet'] === '') $m[] = 'L\'objet manque : c\'est l\'intitulé de la lettre.';
    if (mb_strlen(trim(strip_tags($l['html']))) < 40) $m[] = 'La lettre est vide.';
    if (preg_match('/\{\{\s*(zone:)?[a-z_.]+\s*\}\}|<!--\s*(zone|si|si-item):/i', $l['html'])) $m[] = 'Des marques de Pupitre n\'ont pas été remplies dans la lettre : vérifiez la mise en page.';
    if (!$essai && !preg_match('/\[\[UNSUB_LINK[A-Z_]*\]\]/', $l['html'])) $m[] = 'La mise en page n\'a pas de lien de désinscription : ajoutez-y celui de Mailjet, par exemple <a href="[[UNSUB_LINK_EN]]">Unsubscribe</a>.';
    return $m;
}

/** Crée (ou reprend) le brouillon de campagne de cette lettre chez Mailjet, pour cette liste, et y pose son contenu. Rend [identifiant ou 0, erreur]. */
function lettre_brouillon_poser(array $a, string $liste): array
{
    $l = lettre_a_envoyer($a);
    if (!$l) return [0, 'Choisissez d\'abord une mise en page.'];
    $id = (int) ($a['mailjet_brouillon'] ?? 0);
    // vers la liste de test, l'objet porte « [test] » ; vers les abonnés, jamais
    $objet = mail_objet($l['objet'], mailjet_liste_de_test($liste));
    // un brouillon déjà créé pour la même liste, et encore à l'état de brouillon, est repris ; sinon on en crée un neuf
    if ($id && (string) ($a['mailjet_liste'] ?? '') === $liste) {
        [$d, $e] = mailjet_api('GET', '/v3/REST/campaigndraft/' . $id . '/status');
        $etat = is_array($d) ? (string) ($d[0]['Status'] ?? $d['Status'] ?? '') : '';
        if ($d === null || !in_array(mb_strtolower($etat), ['draft', '0'], true)) $id = 0;
    } else $id = 0;
    if (!$id) {
        $nom = env('MAIL_EXPEDITEUR_NOM') ?: (reglage('artiste_nom') ?: 'Pupitre');
        [$d, $e] = mailjet_api('POST', '/v3/REST/campaigndraft', ['Locale' => 'en_US', 'Sender' => $nom, 'SenderName' => $nom, 'SenderEmail' => env('MAIL_EXPEDITEUR'),
            'Subject' => mb_substr($objet, 0, 250), 'ContactsListID' => (int) $liste, 'Title' => mb_substr($objet . ' · Pupitre ' . date('Y-m-d H:i'), 0, 250), 'EditMode' => 'html2']);
        if ($d === null) return [0, $e];
        $id = (int) ($d[0]['ID'] ?? $d['ID'] ?? 0);
        if (!$id) return [0, 'Mailjet n\'a pas rendu l\'identifiant du brouillon : vérifiez dans Mailjet.'];
        bd_modifier('communications', ['mailjet_brouillon' => $id, 'mailjet_liste' => $liste, 'mailjet_etat' => 'brouillon', 'mailjet_le' => date('Y-m-d H:i:s')], ['id' => (int) $a['id']]);
    }
    [$d, $e] = mailjet_api('POST', '/v3/REST/campaigndraft/' . $id . '/detailcontent', ['Html-part' => $l['html'], 'Text-part' => $l['texte']]);
    if ($d === null) return [0, $e];
    return [$id, ''];
}

/** La liste choisie, si elle est permise : son identifiant, ou ''. */
function mailjet_liste_choisie(string $choix): string
{
    return mailjet_listes_permises()[$choix] ?? '';
}

/**
 * Le geste d'envoi d'une lettre. $geste : essai (vers $adresses), programmer (à la date prévue), envoyer (tout de suite),
 * annuler (un envoi programmé). $choix : 'test' ou 'reel'. Rend ['ok' => bool, 'message' => …].
 */
function lettre_envoyer_mailjet(int $id, string $geste, string $choix = 'test', array $adresses = []): array
{
    $a = communication_lire($id);
    if (!$a) return ['ok' => false, 'message' => 'Lettre introuvable.'];
    if (($souci = mailjet_envoi_actif()) !== '') return ['ok' => false, 'message' => $souci];
    $titre = ($a['titre'] ?: 'Lettre ' . $id);

    if ($geste === 'annuler') {
        if (($a['mailjet_etat'] ?? '') !== 'programmee' || empty($a['mailjet_brouillon'])) return ['ok' => false, 'message' => 'Aucun envoi programmé à annuler.'];
        [$d, $e] = mailjet_api('DELETE', '/v3/REST/campaigndraft/' . (int) $a['mailjet_brouillon'] . '/schedule');
        if ($d === null) return ['ok' => false, 'message' => $e];
        bd_modifier('communications', ['mailjet_etat' => 'brouillon', 'mailjet_le' => date('Y-m-d H:i:s'), 'statut' => 'a_preparer'], ['id' => $id]);
        journaliser('envoi', 'communication', $id, $titre . ' : envoi programmé annulé chez Mailjet', null, ['brouillon' => (int) $a['mailjet_brouillon']]);
        return ['ok' => true, 'message' => 'Envoi programmé annulé. La lettre est de nouveau « à préparer ».'];
    }

    $liste = mailjet_liste_choisie($choix);
    if ($liste === '') return ['ok' => false, 'message' => $choix === 'reel'
        ? (mails_mode() === 'test' ? 'Les mails sont en mode test : la lettre ne part qu\'à la liste de test. Revenez au mode réel (Réglages) pour l\'envoyer aux abonnés.' : 'L\'envoi vers la liste des abonnés n\'est pas ouvert (Réglages).')
        : 'La liste de test n\'est pas réglée (Réglages).'];
    if ($manques = lettre_envoi_manques($a, $geste === 'essai')) return ['ok' => false, 'message' => implode(' ', $manques)];

    if ($geste === 'essai') {
        $dest = [];
        foreach ($adresses as $x) { $x = mb_strtolower(trim((string) $x)); if ($x !== '' && filter_var($x, FILTER_VALIDATE_EMAIL) && !in_array($x, $dest, true)) $dest[] = $x; }
        if (!$dest) return ['ok' => false, 'message' => 'Donnez au moins une adresse pour l\'essai.'];
        if (count($dest) > 5) return ['ok' => false, 'message' => 'Cinq adresses au plus pour un essai.'];
        [$b, $e] = lettre_brouillon_poser($a, $liste);
        if (!$b) return ['ok' => false, 'message' => $e];
        [$d, $e] = mailjet_api('POST', '/v3/REST/campaigndraft/' . $b . '/test', ['Recipients' => array_map(fn($x) => ['Email' => $x], $dest)]);
        if ($d === null) return ['ok' => false, 'message' => $e];
        journaliser('envoi', 'communication', $id, $titre . ' : essai envoyé par Mailjet', null, ['destinataires' => count($dest), 'brouillon' => $b]);
        return ['ok' => true, 'message' => 'Essai demandé à Mailjet pour ' . pluriel(count($dest), 'adresse', 'adresses') . '. La lettre n\'est pas partie à la liste.'];
    }

    if ($geste === 'programmer') {
        if (empty($a['prevue_le'])) return ['ok' => false, 'message' => 'La date prévue manque : enregistrez-la sur la lettre.'];
        if (strtotime((string) $a['prevue_le']) < time() + 600) return ['ok' => false, 'message' => 'La date prévue est passée, ou trop proche (dix minutes au moins).'];
    } elseif ($geste !== 'envoyer') return ['ok' => false, 'message' => 'Geste inconnu.'];

    [$b, $e] = lettre_brouillon_poser($a, $liste);
    if (!$b) return ['ok' => false, 'message' => $e];
    if ($geste === 'programmer') {
        $quand = new DateTime((string) $a['prevue_le'], new DateTimeZone(metricool_fuseau()));
        [$d, $e] = mailjet_api('POST', '/v3/REST/campaigndraft/' . $b . '/schedule', ['Date' => $quand->format(DATE_RFC3339)]);
    } else {
        [$d, $e] = mailjet_api('POST', '/v3/REST/campaigndraft/' . $b . '/send');
    }
    if ($d === null) {
        journaliser('envoi', 'communication', $id, $titre . ' : envoi refusé par Mailjet', null, ['geste' => $geste, 'liste' => $choix, 'erreur' => mb_substr($e, 0, 300)]);
        return ['ok' => false, 'message' => $e];
    }
    $maj = ['mailjet_etat' => $geste === 'programmer' ? 'programmee' : 'envoyee', 'mailjet_le' => date('Y-m-d H:i:s'), 'mailjet_liste' => $liste, 'reference_externe' => 'mj:' . $b,
        'statut' => $geste === 'programmer' ? 'programmee' : 'publiee'];
    if ($geste === 'envoyer') $maj['publiee_le'] = date('Y-m-d H:i:s');
    bd_modifier('communications', $maj, ['id' => $id]);
    journaliser('envoi', 'communication', $id, $titre . ' : ' . ($geste === 'programmer' ? 'envoi programmé chez Mailjet' : 'envoyée par Mailjet'), null,
        ['liste' => $choix === 'reel' ? 'abonnés' : 'test', 'liste_id' => $liste, 'brouillon' => $b, 'prevue_le' => $geste === 'programmer' ? $a['prevue_le'] : null]);
    $ou = $choix === 'reel' ? 'la liste des abonnés' : 'la liste de test';
    return ['ok' => true, 'message' => $geste === 'programmer'
        ? 'Envoi programmé chez Mailjet vers ' . $ou . ', le ' . date_fr(substr((string) $a['prevue_le'], 0, 10)) . ' à ' . substr((string) $a['prevue_le'], 11, 5) . '. Il s\'annule d\'ici tant qu\'il n\'est pas parti.'
        : 'La lettre part vers ' . $ou . '. Mailjet l\'envoie : le suivi (ouvertures, clics) se lit dans Mailjet.'];
}

/** L'envoi programmé d'une lettre est-il parti ? Relu chez Mailjet ; met l'action à « envoyée » quand c'est fait. Rend l'état. */
function lettre_envoi_verifier(int $id): string
{
    $a = communication_lire($id);
    if (!$a || ($a['mailjet_etat'] ?? '') !== 'programmee' || empty($a['mailjet_brouillon'])) return (string) ($a['mailjet_etat'] ?? '');
    [$d, $e] = mailjet_api('GET', '/v3/REST/campaigndraft/' . (int) $a['mailjet_brouillon'] . '/status');
    $etat = is_array($d) ? mb_strtolower((string) ($d[0]['Status'] ?? $d['Status'] ?? '')) : '';
    if (in_array($etat, ['sent', '2'], true)) {
        bd_modifier('communications', ['mailjet_etat' => 'envoyee', 'statut' => 'publiee', 'publiee_le' => $a['prevue_le'] ?: date('Y-m-d H:i:s')], ['id' => $id]);
        journaliser('envoi', 'communication', $id, ($a['titre'] ?: 'Lettre ' . $id) . ' : envoi confirmé par Mailjet', null, ['brouillon' => (int) $a['mailjet_brouillon']]);
        return 'envoyee';
    }
    return 'programmee';
}

/** Travaux réguliers : les lettres programmées dont l'heure est passée sont relues chez Mailjet (cinq au plus par tour). Rend le nombre d'envois confirmés. */
function lettres_envois_verifier(): int
{
    try {
        if (mailjet_envoi() === '' || !bd_colonne_existe('communications', 'mailjet_etat')) return 0;
        $n = 0;
        foreach (bd_colonne("SELECT id FROM communications WHERE canal = 'lettre' AND mailjet_etat = 'programmee' AND prevue_le IS NOT NULL AND prevue_le <= NOW() ORDER BY prevue_le LIMIT 5") as $id) {
            if (lettre_envoi_verifier((int) $id) === 'envoyee') $n++;
        }
        return $n;
    } catch (Throwable $e) {
        journal_fichier('erreurs', 'lettres programmées : ' . get_class($e));
        return 0;
    }
}
