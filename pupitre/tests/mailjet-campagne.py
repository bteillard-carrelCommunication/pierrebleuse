#!/usr/bin/env python3
"""mailjet-campagne.py : l'envoi d'une lettre par Mailjet depuis Pupitre, contre un FAUX Mailjet local.

    PHP_CLI=/chemin/php python3 pupitre/tests/mailjet-campagne.py

À lancer dans une COPIE de répétition (base « …repetition », APP_ENV=dev). Rien n'est envoyé nulle part : seul
tests/faux-mailjet.py répond (MAILJET_URL est forcée vers 127.0.0.1, avec des clés d'essai), jamais le vrai Mailjet.

Ce qu'il éprouve : l'envoi arrêté par défaut ; ouvert « test », la liste des abonnés refusée ; les manques d'une lettre
(mise en page, objet, lien de désinscription, marques non remplies) ; l'essai (sans lien de désinscription exigé, la lettre
ne part pas à la liste) ; le brouillon créé avec l'objet, l'expéditeur et la bonne liste, son contenu HTML et texte ; la
programmation à la date prévue ; l'annulation ; l'envoi immédiat ; une lettre partie ne repart pas ; le refus de Mailjet
dit tel quel ; la confirmation d'un envoi programmé ; l'adresse de l'API qui ne se laisse détourner que vers 127.0.0.1.
"""
import base64, json, os, re, socket, subprocess, sys, tempfile, time

RACINE = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PHP = os.environ.get('PHP_CLI') or 'php'
ETAT = os.path.join(tempfile.mkdtemp(prefix='mailjet-campagne-'), 'etat.json')
URL = ''
faux = None
echecs = []
sorties = []
TITRE = 'Lettre d essai Mailjet'


def verifier(condition, quoi, detail=''):
    print(('  ok     ' if condition else '  ÉCHEC  ') + quoi + ((' — ' + str(detail)[:420]) if (not condition and detail != '') else ''))
    if not condition:
        echecs.append(quoi)


def pj(valeur):
    return 'json_decode(base64_decode("%s"), true)' % base64.b64encode(json.dumps(valeur, ensure_ascii=False).encode()).decode()


def php(code, url=None):
    env = {k: v for k, v in os.environ.items() if not k.startswith('MAILJET_')}
    env.update({'MAILJET_URL': url or URL, 'MAILJET_CLE': 'cle-essai', 'MAILJET_SECRET': 'secret-essai', 'MAILJET_LISTE_ID': '900', 'MAIL_EXPEDITEUR_NOM': 'Essai'})
    r = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
    sorties.append(r.stdout + r.stderr)
    if r.returncode != 0 or re.search(r'(Warning|Notice|Deprecated|Fatal error|Parse error):', r.stdout + r.stderr):
        raise SystemExit('php : ' + (r.stderr + r.stdout).strip()[:900])
    return r.stdout.strip()


def phpj(code, url=None):
    return json.loads(php(code, url))


def brouillons():
    with open(ETAT, encoding='utf-8') as f:
        return json.load(f)


def consignes(**kw):
    with open(ETAT + '.consignes', 'w', encoding='utf-8') as f:
        json.dump(kw, f)


def lettre(html, dans='+3 days', titre=TITRE):
    return int(php("$m = bd_inserer('modeles_lettre', ['cle' => 'essai-mj-' . bin2hex(random_bytes(5)), 'nom' => %s, 'nature' => 'autre', 'html' => %s, 'actif' => 1]);"
                   "echo bd_inserer('communications', ['canal' => 'lettre', 'titre' => %s, 'texte' => 'Dear friends, an **essai**.', 'statut' => 'a_preparer', 'prevue_le' => %s, 'modele_lettre_id' => $m]);"
                   % (pj(TITRE), pj(html), pj(titre), ('date("Y-m-d 10:00:00", strtotime("%s"))' % dans) if dans else 'null')))


def lire(i):
    return phpj("echo json_encode(bd_ligne('SELECT statut, reference_externe, mailjet_brouillon, mailjet_liste, mailjet_etat, mailjet_le, publiee_le FROM communications WHERE id = ?', [%d]));" % i)


def nettoyer():
    php("bd_requete('DELETE FROM communications WHERE modele_lettre_id IN (SELECT id FROM modeles_lettre WHERE nom = ?)', [%s]); bd_requete('DELETE FROM modeles_lettre WHERE nom = ?', [%s]);"
        "bd_requete(\"DELETE FROM journal WHERE objet_type = 'communication' AND objet_libelle LIKE ?\", [%s]);" % (pj(TITRE), pj(TITRE), pj(TITRE + '%')))


def main():
    global URL, faux
    env = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/config.php"; echo env("APP_ENV"), "|", env("BD_NOM"), "|", strlen(env("MAILJET_CLE"));' % RACINE], capture_output=True, text=True).stdout.strip()
    print('Pupitre :', RACINE, '·', env)
    if not env.startswith('dev|') or 'repetition' not in env:
        raise SystemExit('Refus : cet essai veut une copie de répétition (APP_ENV=dev, base …repetition).')
    if not env.endswith('|0'):
        raise SystemExit('Refus : le .env de cette copie porte une clé Mailjet. L\'essai ne tourne que sans vraie clé.')
    s = socket.socket(); s.bind(('127.0.0.1', 0)); port = s.getsockname()[1]; s.close()
    faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-mailjet.py'), str(port), ETAT], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    URL = 'http://127.0.0.1:%d' % port
    for _ in range(80):
        try:
            socket.create_connection(('127.0.0.1', port), timeout=0.5).close(); break
        except OSError:
            time.sleep(0.25)
    r0 = phpj("echo json_encode(['e' => reglage('mailjet_envoi'), 't' => reglage('mailjet_liste_test'), 'm' => reglage('mails_mode')]);")
    BON = '<html><body><h1>{{objet}}</h1><div>{{zone:edito}}</div><p><a href="https://exemple.org/x">Site</a></p><p><a href="[[UNSUB_LINK_EN]]">Unsubscribe</a></p></body></html>'
    try:
        nettoyer()
        consignes()
        php("reglage_ecrire('mailjet_envoi', ''); reglage_ecrire('mailjet_liste_test', '501'); reglage_ecrire('mails_mode', 'reel');")

        print('\n== garde-fous')
        a = lettre(BON)
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'envoyer', 'test'));" % a)
        verifier(not r['ok'] and 'arrêté' in r['message'] and not brouillons(), 'envoi arrêté par défaut : rien n\'est créé chez Mailjet', r)
        php("reglage_ecrire('mailjet_envoi', 'test');")
        verifier(phpj("echo json_encode(mailjet_listes_permises());") == {'test': '501'}, 'ouvert « test » : seule la liste de test est permise')
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'envoyer', 'reel'));" % a)
        verifier(not r['ok'] and 'abonnés' in r['message'] and not brouillons(), '… un envoi vers la liste des abonnés est refusé', r)
        l = phpj("echo json_encode(mailjet_listes());")
        verifier(l[1] == '' and [x['id'] for x in l[0]] == ['900', '501'] and l[0][0]['abonnes'] == 1240, 'les listes de contacts sont lues, sans la liste supprimée', l)
        m = phpj("echo json_encode(['sans' => lettre_envoi_manques(communication_lire(%d)), 'essai' => lettre_envoi_manques(communication_lire(%d), true), 'objet' => lettre_envoi_manques(communication_lire(%d)), 'marque' => lettre_envoi_manques(communication_lire(%d)), 'reseau' => lettre_envoi_manques(['canal' => 'facebook'])]);"
                 % ((lettre('<html><body><p>{{zone:edito}}</p><p>Une lettre sans lien de désinscription, assez longue pour ne pas être vide.</p></body></html>'),) * 2
                    + (lettre(BON, titre=''), lettre(BON.replace('{{objet}}', '{{objet}} {{inconnue}}')))))
        verifier(any('désinscription' in x for x in m['sans']) and not any('désinscription' in x for x in m['essai']), 'sans lien de désinscription : pas d\'envoi à une liste, mais l\'essai reste possible', m['sans'])
        verifier(any('objet manque' in x for x in m['objet']) and any('marques de Pupitre' in x for x in m['marque']) and m['reseau'] == ['Seule une lettre s\'envoie par Mailjet.'], 'objet vide, marque non remplie, action qui n\'est pas une lettre : refusés', m)

        print('\n== essai, brouillon, programmation, annulation, envoi')
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'essai', 'test', ['Un@Essai.Pupitre.Test', 'pas une adresse', 'deux@essai.pupitre.test']));" % a)
        b = brouillons()
        cle = next(iter(b)) if b else ''
        d = b.get(cle, {})
        verifier(r['ok'] and len(b) == 1 and d['essais'] == [[{'Email': 'un@essai.pupitre.test'}, {'Email': 'deux@essai.pupitre.test'}]] and d['etat'] == 'Draft', 'essai : un brouillon, deux adresses valides, la lettre ne part pas à la liste', (r, d.get('essais'), d.get('etat')))
        q = d.get('demande', {})
        verifier(q.get('Subject') == '[test] ' + TITRE and q.get('Title', '').startswith('[test] ' + TITRE) and q.get('ContactsListID') == 501 and q.get('SenderEmail') and q.get('Locale') == 'en_US' and q.get('EditMode') == 'html2', '… créé avec l\'objet précédé de « [test] », l\'expéditeur et la liste de test', q)
        c = d.get('contenu') or {}
        verifier('<h1>' + TITRE + '</h1>' in c.get('Html-part', '') and '[[UNSUB_LINK_EN]]' in c.get('Html-part', '') and '{{' not in c.get('Html-part', '') and 'essai' in c.get('Text-part', '') and 'Site (https://exemple.org/x)' in c.get('Text-part', '') and '<' not in c.get('Text-part', ''),
                 '… son contenu : la lettre remplie en HTML (lien de Mailjet intact) et une version texte', c.get('Text-part', '')[:200])
        l = lire(a)
        verifier(l['mailjet_etat'] == 'brouillon' and str(l['mailjet_brouillon']) == cle and l['statut'] == 'a_preparer', 'l\'action garde le brouillon et reste « à préparer »', l)
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'programmer', 'test'));" % a)
        b = brouillons(); d = b[cle]; l = lire(a)
        verifier(r['ok'] and len(b) == 1 and d['etat'] == 'Programmed' and re.match(r'^\d{4}-\d\d-\d\dT10:00:00[+-]\d\d:\d\d$', d['date'] or '') and l['mailjet_etat'] == 'programmee' and l['statut'] == 'programmee' and l['reference_externe'] == 'mj:' + cle,
                 'programmation : le même brouillon est repris, daté à la date prévue (avec son décalage horaire), l\'action devient « programmée »', (r, d['date'], l))
        r2 = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'envoyer', 'test'));" % a)
        verifier(not r2['ok'] and 'déjà programmé' in r2['message'], 'un envoi programmé ne se double pas', r2)
        verifier(phpj("echo json_encode(lettre_envoi_verifier(%d));" % a) == 'programmee', 'tant que Mailjet ne l\'a pas envoyée, elle reste « programmée »')
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'annuler'));" % a)
        l = lire(a)
        verifier(r['ok'] and brouillons()[cle]['etat'] == 'Draft' and l['mailjet_etat'] == 'brouillon' and l['statut'] == 'a_preparer', 'annulation : l\'envoi est retiré chez Mailjet, l\'action redevient « à préparer »', (r, l))
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'envoyer', 'test'));" % a)
        l = lire(a)
        verifier(r['ok'] and brouillons()[cle]['etat'] == 'Sent' and l['mailjet_etat'] == 'envoyee' and l['statut'] == 'publiee' and l['publiee_le'], 'envoi immédiat : la lettre part, l\'action devient « envoyée »', (r, l))
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'envoyer', 'test'));" % a)
        verifier(not r['ok'] and 'déjà partie' in r['message'] and len(brouillons()) == 1, 'une lettre partie ne repart pas', r)

        print('\n== liste des abonnés, refus, confirmation, adresse de l\'API')
        php("reglage_ecrire('mailjet_envoi', 'reel');")
        x = lettre(BON)
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'programmer', 'reel'));" % x)
        b = brouillons(); cx = str(lire(x)['mailjet_brouillon'])
        verifier(r['ok'] and b[cx]['demande']['ContactsListID'] == 900 and lire(x)['mailjet_liste'] == '900', 'ouvert « réel » : la lettre est programmée vers la liste des abonnés', r)
        verifier(b[cx]['demande']['Subject'] == TITRE and '[test]' not in b[cx]['demande']['Title'], '… sans « [test] » : la marque ne va qu\'aux envois de test', b[cx]['demande'])
        b[cx]['etat'] = 'Sent'
        verifier(phpj("echo json_encode(lettres_envois_verifier());") == 0, 'un envoi programmé dont l\'heure n\'est pas venue n\'est pas relu')
        consignes(refus={'creer': 400}, message='Sender address is not validated')
        y = lettre(BON)
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'envoyer', 'test'));" % y)
        verifier(not r['ok'] and 'Sender address is not validated' in r['message'] and '400' in r['message'] and lire(y)['mailjet_etat'] == '' and lire(y)['statut'] == 'a_preparer', 'un refus de Mailjet est dit tel quel, la lettre ne change pas', r)
        consignes()
        verifier(phpj("echo json_encode(mailjet_base());", url='https://attaquant.exemple.org') == 'https://api.mailjet.com' and phpj("echo json_encode(mailjet_base());") == URL, 'l\'adresse de l\'API ne se détourne que vers 127.0.0.1 (essais)')
        t = phpj("echo json_encode(lettre_texte_brut('<html><head><style>p{color:red}</style></head><body><p>Bonjour&nbsp;<b>à tous</b></p><p><a href=\"https://a.b/c\">Lire</a></p></body></html>'));")
        verifier(t == 'Bonjour à tous\nLire (https://a.b/c)', 'la version texte : sans balise ni style, les liens gardent leur adresse', t)
        print('\n== mode test des mails')
        php("reglage_ecrire('mails_mode', 'test');")
        verifier(phpj("echo json_encode([mails_mode(), mailjet_listes_permises(), inscription_liste()]);") == ['test', {'test': '501'}, '501'], 'mode test : seule la liste de test est permise, même l\'envoi ouvert vers les abonnés ; les inscriptions y entrent')
        z = lettre(BON)
        avant = len(brouillons())
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'envoyer', 'reel'));" % z)
        verifier(not r['ok'] and 'mode test' in r['message'] and len(brouillons()) == avant, '… un envoi aux abonnés est refusé, et le message dit pourquoi', r)
        r = phpj("echo json_encode(lettre_envoyer_mailjet(%d, 'envoyer', 'test'));" % z)
        dz = brouillons()[str(lire(z)['mailjet_brouillon'])]
        verifier(r['ok'] and dz['demande']['ContactsListID'] == 501 and dz['demande']['Subject'] == '[test] ' + TITRE and dz['etat'] == 'Sent', '… la lettre part à la liste de test, « [test] » en tête de son objet', (r, dz['demande']))
        verifier(phpj("echo json_encode([mail_objet('Bonjour'), mail_objet('[test] Bonjour'), mail_objet('Bonjour', false), mail_objet('Bonjour', true)]);") == ['[test] Bonjour', '[test] Bonjour', 'Bonjour', '[test] Bonjour'], '« [test] » se pose une seule fois, en tête')
        # une inscription : elle entre dans la liste du mode, et sort de celle où elle était entrée
        ADRESSE = 'liste-essai@pupitre-essai.org'      # rien ne lui est envoyé : seule la fausse API est appelée
        php("bd_requete('DELETE FROM lettre_inscrits WHERE email = ?', [%s]);" % pj(ADRESSE))
        i = int(php("echo bd_inserer('lettre_inscrits', ['email' => %s, 'langue' => 'fr', 'statut' => 'confirmee', 'jeton' => bin2hex(random_bytes(32)), 'source' => 'pupitre', 'demande_le' => date('Y-m-d H:i:s'), 'confirme_le' => date('Y-m-d H:i:s')]);" % pj(ADRESSE)))
        gestes = lambda: json.load(open(ETAT + '.contacts', encoding='utf-8')) if os.path.exists(ETAT + '.contacts') else []
        ligne = "bd_ligne('SELECT * FROM lettre_inscrits WHERE id = %d')" % i
        try:
            ok = phpj("echo json_encode(inscription_mailjet_pousser(%s));" % ligne)
            l = phpj("$i = %s; echo json_encode([$i['mailjet_liste'], inscription_ou($i)]);" % ligne)
            verifier(ok and gestes()[-1] == {'liste': '501', 'email': ADRESSE, 'action': 'addnoforce'} and l == ['501', 'ici'], 'mode test : une inscription entre dans la liste de test, et Pupitre note laquelle', (gestes()[-1:], l))
            php("reglage_ecrire('mails_mode', 'reel');")
            l = phpj("$i = %s; echo json_encode([inscription_liste(), inscription_ou($i), inscriptions_synchroniser()]);" % ligne)
            verifier(l == ['900', 'test', 0] and len(gestes()) == 1, 'retour au mode réel : l\'adresse est dite « dans la liste de test », et le rattrapage ne la verse pas d\'office aux abonnés', l)
            ok = phpj("echo json_encode(inscription_mailjet_pousser(%s));" % ligne)
            l = phpj("$i = %s; echo json_encode([$i['mailjet_liste'], inscription_ou($i)]);" % ligne)
            verifier(ok and gestes()[-1]['liste'] == '900' and l == ['900', 'ici'], '… « Envoyer aux abonnés » l\'y ajoute, sur un geste', (gestes()[-1:], l))
            php("reglage_ecrire('mails_mode', 'test');")
            phpj("echo json_encode(inscription_retirer(%s));" % ligne)
            verifier(gestes()[-1] == {'liste': '900', 'email': ADRESSE, 'action': 'unsub'}, 'une désinscription retire l\'adresse de la liste où elle était entrée, quel que soit le mode', gestes()[-1:])
        finally:
            php("bd_requete('DELETE FROM lettre_inscrits WHERE id = %d'); bd_requete(\"DELETE FROM journal WHERE objet_type = 'lettre_inscrit' AND objet_id = %d\"); reglage_ecrire('mails_mode', 'reel');" % (i, i))
        verifier(phpj("echo json_encode([mails_mode(), mail_objet('Bonjour'), isset(mailjet_listes_permises()['reel'])]);") == ['reel', 'Bonjour', True], 'mode réel : plus de « [test] », la liste des abonnés est de nouveau permise')

        j = phpj("echo json_encode(bd_colonne(\"SELECT apres FROM journal WHERE objet_type = 'communication' AND objet_id = ? ORDER BY id\", [%d]));" % a)
        verifier(len(j) >= 4 and 'secret-essai' not in ''.join(j) and 'cle-essai' not in ''.join(j), 'chaque geste est au journal, sans les clés', len(j))
        verifier('secret-essai' not in ''.join(sorties), 'le secret n\'apparaît dans aucune sortie')
    finally:
        try:
            nettoyer()
            php("reglage_ecrire('mailjet_envoi', %s); reglage_ecrire('mailjet_liste_test', %s); reglage_ecrire('mails_mode', %s);" % (pj(r0['e'] or ''), pj(r0['t'] or ''), pj(r0['m'] or '')))
        finally:
            if faux:
                faux.terminate()
    print('\n%d échec(s)' % len(echecs))
    sys.exit(1 if echecs else 0)


if __name__ == '__main__':
    main()
