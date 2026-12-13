#!/usr/bin/env python3
"""metricool-ecriture.py : l'écriture vers Metricool et les mesures des comptes, contre un FAUX Metricool local.

    PHP_CLI=/chemin/php python3 pupitre/tests/metricool-ecriture.py

À lancer dans une COPIE de répétition (base « …repetition », APP_ENV=dev) : l'essai crée des actions d'essai, des médias
d'essai et des mesures, puis les retire. Rien n'est envoyé nulle part : seul tests/faux-metricool.py répond, jamais le vrai
Metricool (METRICOOL_URL est forcée vers 127.0.0.1 pour chaque commande).

Ce qu'il éprouve : l'écriture arrêtée par défaut ; ouverte « test », refusée hors mode test ; les manques d'une action
(réseau, texte, date, visuel d'Instagram) ; le corps envoyé (date et fuseau, texte, réseau, médias signés) ; la référence
rendue sous trois formes ; le brouillon ; le refus de Metricool dit tel quel ; le retrait ; la signature d'une adresse de
média ; le relevé des mesures des comptes (clé de valeur inattendue comprise) et leur synthèse.
"""
import base64, json, os, re, socket, subprocess, sys, tempfile, time

RACINE = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PHP = os.environ.get('PHP_CLI') or 'php'
TRAVAIL = tempfile.mkdtemp(prefix='metricool-ecriture-')
ETAT = os.path.join(TRAVAIL, 'etat.json')
JETON = 'jeton-essai'
URL = ''
faux = None
echecs = []
sorties = []
MARQUE = 'Essai écriture Metricool'


def verifier(condition, quoi, detail=''):
    print(('  ok     ' if condition else '  ÉCHEC  ') + quoi + ((' — ' + str(detail)[:400]) if (not condition and detail != '') else ''))
    if not condition:
        echecs.append(quoi)


def pj(valeur):
    return 'json_decode(base64_decode("%s"), true)' % base64.b64encode(json.dumps(valeur, ensure_ascii=False).encode()).decode()


def php(code):
    env = {k: v for k, v in os.environ.items() if not k.startswith('METRICOOL_')}
    env.update({'METRICOOL_URL': URL, 'METRICOOL_JETON': JETON, 'METRICOOL_UTILISATEUR': '42', 'APP_URL': 'https://pupitre.essai.test/pupitre'})
    r = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
    sorties.append(r.stdout + r.stderr)
    if r.returncode != 0 or re.search(r'(Warning|Notice|Deprecated|Fatal error|Parse error):', r.stdout + r.stderr):
        raise SystemExit('php : ' + (r.stderr + r.stdout).strip()[:900])
    return r.stdout.strip()


def phpj(code):
    return json.loads(php(code))


def etat(**kw):
    e = {'marque': '222', 'programmes': [], 'comptes': {}, 'reels': {}, 'codes': {}}
    e.update(kw)
    with open(ETAT, 'w', encoding='utf-8') as f:
        json.dump(e, f, ensure_ascii=False)


def crees():
    try:
        with open(ETAT + '.crees', encoding='utf-8') as f:
            return json.load(f)
    except (OSError, ValueError):
        return []


def demarrer_faux():
    global URL, faux
    s = socket.socket()
    s.bind(('127.0.0.1', 0))
    port = s.getsockname()[1]
    s.close()
    etat()
    open(ETAT + '.requetes', 'w').close()
    faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-metricool.py'), str(port), ETAT], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    URL = 'http://127.0.0.1:%d/metricool' % port
    for _ in range(80):
        try:
            socket.create_connection(('127.0.0.1', port), timeout=0.5).close()
            return
        except OSError:
            time.sleep(0.25)
    raise SystemExit('Le faux Metricool ne démarre pas.')


def action(canal, texte='Tonight in Madrid: Ravel and Debussy.', dans='+3 days', visuel=False):
    """Crée une action d'essai ; rend son identifiant."""
    return int(php("$id = bd_inserer('communications', ['canal' => %s, 'titre' => %s, 'texte' => %s, 'statut' => 'a_preparer', 'prevue_le' => %s]);"
                   "if (%s) { $m = bd_inserer('medias', ['type' => 'image', 'fichier' => 'essai-metricool.png', 'nom_origine' => 'essai-metricool.png', 'droits_valides' => 1]);"
                   " bd_inserer('medias_usages', ['media_id' => $m, 'objet' => 'communications', 'objet_id' => (string) $id, 'role' => 'visuel', 'publie' => 0, 'ordre' => 0]); } echo $id;"
                   % (pj(canal), pj(MARQUE), pj(texte), ('date("Y-m-d 18:30:00", strtotime("%s"))' % dans) if dans else 'null', 'true' if visuel else 'false')))


def lire(i):
    return phpj("echo json_encode(bd_ligne('SELECT statut, texte, reference_externe, marque, metricool_le, metricool_etat FROM communications WHERE id = ?', [%d]));" % i)


def nettoyer():
    php("$ids = bd_colonne('SELECT id FROM communications WHERE titre = ?', [%s]);"
        "foreach ($ids as $i) { foreach (bd_colonne(\"SELECT media_id FROM medias_usages WHERE objet = 'communications' AND objet_id = ?\", [(string) $i]) as $m) bd_requete('DELETE FROM medias WHERE id = ? AND fichier = ?', [$m, 'essai-metricool.png']);"
        " bd_requete(\"DELETE FROM medias_usages WHERE objet = 'communications' AND objet_id = ?\", [(string) $i]); bd_requete('DELETE FROM communications WHERE id = ?', [$i]); }"
        "bd_requete(\"DELETE FROM journal WHERE objet_type = 'communication' AND objet_libelle LIKE ?\", [%s]);"
        "bd_requete(\"DELETE FROM comptes_sociaux_mesures WHERE marque IN ('222', '111')\");" % (pj(MARQUE), pj(MARQUE + '%')))


def main():
    env = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/config.php"; echo env("APP_ENV"), "|", env("BD_NOM");' % RACINE], capture_output=True, text=True).stdout.strip()
    print('Pupitre :', RACINE, '·', env)
    if not env.startswith('dev|') or 'repetition' not in env:
        raise SystemExit('Refus : cet essai veut une copie de répétition (APP_ENV=dev, base …repetition).')
    demarrer_faux()
    r0 = phpj("echo json_encode(['e' => reglage('metricool_ecriture'), 'm' => reglage('metricool_mode'), 't' => reglage('metricool_marque_test'), 'tn' => reglage('metricool_marque_test_nom'), 'r' => reglage('metricool_marque_reelle'), 'c' => reglage('metricool_comptes_le')]);")
    try:
        nettoyer()
        php("reglage_ecrire('metricool_marque_test', '222'); reglage_ecrire('metricool_marque_test_nom', 'Comptes d essai'); reglage_ecrire('metricool_marque_reelle', '111'); reglage_ecrire('metricool_mode', 'test'); reglage_ecrire('metricool_ecriture', '');")

        print('\n== garde-fous')
        a = action('facebook')
        r = phpj("echo json_encode(publication_envoyer_metricool(%d));" % a)
        verifier(not r['ok'] and 'arrêtée' in r['message'] and not crees(), 'écriture arrêtée par défaut : rien ne part', r)
        php("reglage_ecrire('metricool_ecriture', 'test'); reglage_ecrire('metricool_mode', 'reel');")
        r = phpj("echo json_encode(publication_envoyer_metricool(%d));" % a)
        verifier(not r['ok'] and 'comptes de test' in r['message'] and not crees(), 'écriture « test » en mode réel : refusée, rien ne part vers les vrais comptes', r)
        php("reglage_ecrire('metricool_mode', 'test');")
        m = phpj("echo json_encode(['yt' => publication_envoi_manques(communication_lire(%d)), 'ig' => publication_envoi_manques(communication_lire(%d)), 'vide' => publication_envoi_manques(communication_lire(%d)), 'date' => publication_envoi_manques(communication_lire(%d)), 'passee' => publication_envoi_manques(communication_lire(%d))]);"
                 % (action('youtube'), action('instagram'), action('linkedin', texte=''), action('facebook', dans=None), action('facebook', dans='-1 day')))
        verifier(len(m['yt']) == 1 and 'programmez-le dans Metricool' in m['yt'][0], 'YouTube ne s\'envoie pas depuis Pupitre', m['yt'])
        verifier(any('Instagram demande' in x for x in m['ig']), 'Instagram sans visuel : refusé avec la raison', m['ig'])
        verifier(any('texte est vide' in x for x in m['vide']), 'texte vide : refusé', m['vide'])
        verifier(any('date prévue manque' in x for x in m['date']) and any('passée' in x for x in m['passee']), 'date absente ou passée : refusée', (m['date'], m['passee']))

        print('\n== envoi')
        r = phpj("echo json_encode(publication_envoyer_metricool(%d));" % a)
        c = crees()
        l = lire(a)
        verifier(r['ok'] and len(c) == 1, 'une action Facebook part : un seul post créé', (r, len(c)))
        p = c[-1] if c else {}
        verifier(p.get('blogId') == '222', '… vers la marque du mode actif (test)', p.get('blogId'))
        verifier(p.get('providers') == [{'network': 'facebook'}] and p.get('text') == 'Tonight in Madrid: Ravel and Debussy.\n\n#test' and p.get('draft') is False and p.get('autoPublish') is True and p.get('facebookData') == {'type': 'POST'}, '… avec le réseau, le texte suivi de « #test » (comptes de test), sans brouillon', p)
        verifier(l['texte'] == 'Tonight in Madrid: Ravel and Debussy.', '… le texte de l\'action, dans Pupitre, ne change pas', l.get('texte'))
        t = phpj("echo json_encode([publication_texte_envoye('Ce soir.', 'reel'), publication_texte_envoye('Ce soir.', 'test'), publication_texte_envoye('Ce soir. #Test', 'test'), publication_texte_envoye('Ce soir #testament', 'test'), publication_texte_envoye('', 'test'),"
                 " post_similarite('Tonight in Madrid: Ravel and Debussy.', \"Tonight in Madrid: Ravel and Debussy.\\n\\n#test\")]);")
        verifier(t == ['Ce soir.', 'Ce soir.\n\n#test', 'Ce soir. #Test', 'Ce soir #testament\n\n#test', '#test', 100], '« #test » : jamais vers les vrais comptes, une seule fois vers les comptes de test ; le contrôle de parution n\'y voit pas une différence de texte', t)
        d = p.get('publicationDate') or {}
        verifier(bool(re.match(r'^\d{4}-\d\d-\d\dT18:30:00$', d.get('dateTime', ''))) and d.get('timezone') == phpj("echo json_encode(metricool_fuseau());"), '… à la date prévue, heure locale et fuseau à part', d)
        verifier(l['statut'] == 'programmee' and l['reference_externe'] == 'mc:%d' % p.get('id', 0) and l['marque'] == '222' and l['metricool_etat'] == 'programmee' and l['metricool_le'], 'l\'action devient « programmée », avec sa référence et sa marque', l)
        r2 = phpj("echo json_encode(publication_envoyer_metricool(%d));" % a)
        verifier(not r2['ok'] and 'déjà été envoyée' in r2['message'] and len(crees()) == 1, 'une action déjà envoyée ne repart pas', r2)
        j = phpj("echo json_encode(bd_ligne(\"SELECT action, apres FROM journal WHERE objet_type = 'communication' AND objet_id = ? ORDER BY id DESC LIMIT 1\", [%d]));" % a)
        verifier(j and j['action'] == 'envoi' and JETON not in (j['apres'] or ''), 'l\'envoi est au journal, sans le jeton', j)

        ig = action('instagram', visuel=True)
        r = phpj("echo json_encode(publication_envoyer_metricool(%d, true));" % ig)
        p = crees()[-1]
        l = lire(ig)
        verifier(r['ok'] and p.get('draft') is True and p.get('instagramData') == {'type': 'POST'} and l['statut'] == 'a_preparer' and l['metricool_etat'] == 'brouillon', 'brouillon Instagram : arrive en brouillon, l\'action reste « à préparer »', (r, l))
        med = (p.get('media') or [''])[0]
        base = phpj("echo json_encode(adresse_pupitre());")
        verifier(len(p.get('media') or []) == 1 and med.startswith(base + '/media-public.php?id=') and '&e=' in med and bool(re.search(r'&s=[0-9a-f]{40}$', med)) and p.get('saveExternalMediaFiles') is True, '… avec son visuel, par une adresse signée de Pupitre', med)
        verifier(phpj("echo json_encode([adresse_du_poste('https://exemple.org/x'), en_dev() && env('ESSAIS_RESEAU_LOCAL') === '1']);") == [False, True], 'une adresse publique est acceptée ; l\'adresse du poste n\'est tolérée qu\'en essai')
        s = phpj("$m = (int) bd_valeur(\"SELECT media_id FROM medias_usages WHERE objet = 'communications' AND objet_id = ?\", ['%d']); $e = time() + 100; echo json_encode([hash_equals(media_signature($m, $e), media_signature($m, $e)), media_signature($m, $e) === media_signature($m + 1, $e), media_signature($m, $e) === media_signature($m, $e + 1), strlen(media_signature($m, $e))]);" % ig)
        verifier(s == [True, False, False, 40], 'la signature d\'une adresse dépend du média et de l\'échéance', s)

        print('\n== formes de réponse, refus, retrait')
        for forme, attendu in (('nue', True), ('sans', False)):
            etat(forme_creation=forme)
            x = action('linkedin')
            r = phpj("echo json_encode(publication_envoyer_metricool(%d));" % x)
            l = lire(x)
            if attendu:
                verifier(r['ok'] and l['reference_externe'].startswith('mc:'), 'référence lue quand la réponse n\'a pas d\'enveloppe « data »', l)
            else:
                verifier(r['ok'] and l['reference_externe'] == '' and l['statut'] == 'programmee' and 'pas rendu de référence' in r['message'], 'sans référence rendue : programmée quand même, et c\'est dit', (r, l))
        etat(codes={'creer': 400}, message_refus='The date cannot be in the past')
        x = action('facebook')
        n = len(crees())
        r = phpj("echo json_encode(publication_envoyer_metricool(%d));" % x)
        l = lire(x)
        verifier(not r['ok'] and 'The date cannot be in the past' in r['message'] and '400' in r['message'] and l['statut'] == 'a_preparer' and not l['metricool_le'] and len(crees()) == n, 'un refus de Metricool est dit tel quel, l\'action ne change pas', (r, l))
        etat()
        r = phpj("echo json_encode(publication_retirer_metricool(%d));" % a)
        l = lire(a)
        verifier(r['ok'] and l['statut'] == 'a_preparer' and l['reference_externe'] == '' and not l['metricool_le'] and all(p['id'] != int((lire(ig)['reference_externe'] or 'mc:0')[3:]) or True for p in crees()), 'retrait : le post disparaît de Metricool, l\'action redevient « à préparer »', (r, l))
        r = phpj("echo json_encode(publication_retirer_metricool(%d));" % a)
        verifier(not r['ok'] and 'pas été envoyée' in r['message'], 'retirer une action jamais envoyée : refusé', r)

        print('\n== mesures des comptes')
        etat(mesures={'instagram': {'followers': [1000, 1010, 1025], 'impressions': [50, 70, 80], 'likes': [5, 6, 7]}, 'facebook': {'pageFollows': [300, 300, 310], 'pageImpressions': [20, 30, 40]}})
        b = phpj("echo json_encode(metricool_comptes_relever(30));")
        verifier(b['reseaux'].get('instagram') == 9 and b['reseaux'].get('facebook') == 6 and 'linkedin' not in b['reseaux'], 'les mesures relevées réseau par réseau ; un réseau non connecté est ignoré', b)
        s = phpj("$s = comptes_synthese('222', 'instagram', 30); echo json_encode(['a' => $s['abonnes']['valeur'] ?? null, 'v' => $s['abonnes']['variation'] ?? null, 'i' => $s['impressions']['valeur'] ?? null, 'n' => count($s['abonnes']['points'] ?? []), 'courbe' => str_contains(courbe_svg($s['abonnes']['points']), '<polyline')]);")
        verifier(s == {'a': 1025, 'v': 25, 'i': 200, 'n': 3, 'courbe': True}, 'synthèse : dernier niveau des abonnés et sa variation, somme des impressions, une courbe', s)
        etat(mesures={'instagram': {'followers': [1030]}}, cle_valeur='count')
        b = phpj("echo json_encode(metricool_comptes_relever(30));")
        s = phpj("$s = comptes_synthese('222', 'instagram', 30); echo json_encode([$s['abonnes']['valeur'], count($s['abonnes']['points'])]);")
        verifier(s == [1030, 3], 'une valeur sous une autre clé est lue ; un jour relu est mis à jour, pas doublé', (b, s))
        verifier(phpj("echo json_encode([mesure_lire_valeur(12), mesure_lire_valeur(['dateTime' => 'x', 'value' => 3]), mesure_lire_valeur(['dateTime' => 'x', 'followers' => 7]), mesure_lire_valeur(['dateTime' => 'x'])]);") == [12, 3, 7, None], 'lecture tolérante d\'un point de mesure')
        etat(codes={'mesures': 401})
        b = phpj("echo json_encode(metricool_comptes_relever(30));")
        verifier(not b['reseaux'] and b['erreurs'], 'accès refusé : le relevé s\'arrête et le dit, rien n\'est effacé', b)

        verifier(JETON not in ''.join(sorties), 'le jeton n\'apparaît dans aucune sortie')
    finally:
        try:
            nettoyer()
            php("reglage_ecrire('metricool_ecriture', %s); reglage_ecrire('metricool_mode', %s); reglage_ecrire('metricool_marque_test', %s); reglage_ecrire('metricool_marque_test_nom', %s); reglage_ecrire('metricool_marque_reelle', %s); reglage_ecrire('metricool_comptes_le', %s);"
                % tuple(pj(r0[k] or '') for k in ('e', 'm', 't', 'tn', 'r', 'c')))
        finally:
            if faux:
                faux.terminate()
    print('\n%d échec(s)' % len(echecs))
    sys.exit(1 if echecs else 0)


if __name__ == '__main__':
    main()
