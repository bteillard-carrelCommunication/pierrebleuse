#!/usr/bin/env python3
"""analytics.py : les statistiques du site (Google Analytics 4), éprouvées sur un faux Google. Aucun appel réel.

    RACINE_ESSAI=<copie de répétition> SITE_URL=http://127.0.0.1:8799/ python3 pupitre/tests/analytics.py

Lance tests/faux-analytics.py, fabrique une clé de compte de service d'essai (RSA, jetable), puis vérifie :
  - sans réglage : l'écran explique comment relier Google Analytics, et « Ce poste » le dit « non relié » ;
  - la liaison : jeton demandé par un JWT signé par la clé (signature vérifiée), gardé ; UN appel pour cinq rapports ;
  - la lecture : totaux et période précédente, jours sans visite posés à zéro, pages, pays, canaux ; cache d'une heure ;
  - les erreurs : accès refusé (l'adresse du compte de service à ajouter est dite), API éteinte, propriété inconnue ;
    la clé privée n'apparaît jamais, ni à l'écran ni dans les journaux ;
  - l'écran avec des chiffres (servi par un second serveur PHP qui connaît le faux Google) : chiffres, graphique, tableau.
Refuse de tourner si GA_* est réglé dans le .env de la copie : il ne doit toucher à rien de réel.
"""
import datetime, json, os, re, shutil, socket, subprocess, sys, tempfile, time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import recette as r  # noqa: E402  (ses aides : Chrome, connexion, comptes d'essai)

RACINE = r.RACINE
TRAVAIL = tempfile.mkdtemp(prefix='analytics-essai-')
ETAT = os.path.join(TRAVAIL, 'etat.json')
CLE = os.path.join(TRAVAIL, 'cle-essai.json')
CACHE = os.path.join(RACINE, 'pupitre', 'stockage', 'cache')
echecs = []
sorties = []


def verifier(quoi, condition, detail=''):
    print(('  ok     ' if condition else '  ÉCHEC  ') + quoi + (' — ' + str(detail)[:400] if (not condition and detail != '') else ''))
    if not condition:
        echecs.append(quoi)


def port_libre():
    s = socket.socket()
    s.bind(('127.0.0.1', 0))
    p = s.getsockname()[1]
    s.close()
    return p


PORT_GA = port_libre()
ENV_GA = {'GA_URL': 'http://127.0.0.1:%d' % PORT_GA, 'GA_PROPRIETE': '424242', 'GA_CLE': CLE}


def php(code, relie=True, **plus):
    env = {k: v for k, v in os.environ.items() if not k.startswith('GA_')}
    if relie:
        env.update(ENV_GA)
    env.update(plus)
    p = subprocess.run([r.PHP, '-d', 'display_errors=stderr', '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
    sorties.append(p.stdout + p.stderr)
    if p.returncode != 0 or p.stderr.strip():
        raise SystemExit('php : ' + (p.stderr + p.stdout).strip()[:700])
    return p.stdout.strip()


def phpj(code, **k):
    return json.loads(php(code, **k))


def ecrire_etat(**e):
    with open(ETAT, 'w', encoding='utf-8') as f:
        json.dump(e, f)


def appels(quoi):
    try:
        with open(ETAT + '.requetes', encoding='utf-8') as f:
            return f.read().split().count(quoi)
    except FileNotFoundError:
        return 0


def vider_cache():
    if os.path.isdir(CACHE):
        for f in os.listdir(CACHE):
            if f.startswith('ga-'):
                os.remove(os.path.join(CACHE, f))


def lignes(*ls):
    return {'rows': [{'dimensionValues': [{'value': d} for d in dims], 'metricValues': [{'value': str(m)} for m in mesures]} for dims, mesures in ls]}


def rapports_essai():
    hier = datetime.date.today() - datetime.timedelta(days=1)
    j = lambda n: (hier - datetime.timedelta(days=n)).strftime('%Y%m%d')
    return [
        lignes((['periode'], [1234, 1600, 4321, 125.4]), (['avant'], [1000, 1500, 4000, 100])),
        lignes(([j(27)], [10, 12, 30]), ([j(1)], [40, 50, 120]), ([j(0)], [55, 61, 140])),      # les autres jours manquent : zéro
        lignes((['/', 'Pierre Bleuse, conductor'], [2500, 900]), (['/concerts.html', 'Concerts'], [1100, 500]), (['/x', '(not set)'], [5, 4])),
        lignes((['France', 'FR'], [700]), (['Germany', 'DE'], [210]), (['(not set)', '(not set)'], [12])),
        lignes((['Organic Search'], [800]), (['Direct'], [500]), (['Organic Social'], [300])),
    ]


def main():
    env = subprocess.run([r.PHP, '-r', 'require "%s/pupitre/inclus/config.php"; echo env("APP_ENV"), "|", env("BD_NOM"), "|", env("GA_PROPRIETE"), env("GA_CLE"), env("GA_URL");' % RACINE],
                         capture_output=True, text=True, env={k: v for k, v in os.environ.items() if not k.startswith('GA_')}).stdout.strip().split('|')
    if env[0] != 'dev' or 'repetition' not in env[1]:
        raise SystemExit('Refus : cet essai veut une copie de répétition (APP_ENV=dev, base …repetition).')
    if env[2] != '':
        raise SystemExit('GA_* est réglé dans pupitre/.env : cet essai ne tourne que sur un faux Google, il est passé pour ne toucher à rien de réel.')
    # une clé de compte de service d'essai, jetable
    pub = php("$k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]); openssl_pkey_export($k, $prive);"
              " file_put_contents(%s, json_encode(['type' => 'service_account', 'client_email' => 'lecteur-essai@projet-essai.iam.gserviceaccount.com', 'private_key' => $prive, 'token_uri' => %s]));"
              " echo openssl_pkey_get_details($k)['key'];" % (json.dumps(CLE), json.dumps(ENV_GA['GA_URL'] + '/token')), relie=False)
    with open(os.path.join(TRAVAIL, 'pub.pem'), 'w') as f:
        f.write(pub + '\n')
    prive = json.load(open(CLE))['private_key']
    faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-analytics.py'), str(PORT_GA), ETAT])
    port_php = port_libre()
    serveur = subprocess.Popen([r.PHP, '-S', '127.0.0.1:%d' % port_php, '-t', RACINE], env={**{k: v for k, v in os.environ.items() if not k.startswith('GA_')}, **ENV_GA}, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    time.sleep(1.2)
    vider_cache()
    r.comptes('creer', env={'ESSAI_MDP': r.MDP})
    try:
        print('Sans réglage')
        verifier('sans GA_PROPRIETE ni GA_CLE : « non relié », et ce qui manque est nommé', phpj("echo json_encode([ga_configure(), ga_manque(), ga_statistiques(28)['erreur']]);", relie=False)[:2] == [False, "GA_PROPRIETE (le numéro de la propriété GA4) n'est pas renseigné dans pupitre/.env."])
        verifier('un fichier de clé absent ou qui n\'en est pas un est refusé, sans être cité', 'introuvable' in php("echo ga_manque();", GA_CLE=ETAT + '.absent'))

        print('Liaison et lecture')
        ecrire_etat(rapports=rapports_essai())
        s = phpj("echo json_encode(ga_statistiques(28));")
        verifier('la lecture aboutit : totaux de la période et de la précédente', s['erreur'] == '' and s['totaux'] == {'activeUsers': 1234, 'sessions': 1600, 'screenPageViews': 4321, 'averageSessionDuration': 125.4} and s['avant']['sessions'] == 1500, s.get('erreur') or s.get('totaux'))
        verifier('un jeton demandé, UN appel pour les cinq rapports', appels('jeton') == 1 and appels('rapports') == 1, (appels('jeton'), appels('rapports')))
        assertion = open(ETAT + '.assertion').read()
        signe = php("$p = explode('.', %s); $b = fn($x) => base64_decode(strtr($x, '-_', '+/')); echo openssl_verify($p[0] . '.' . $p[1], $b($p[2]), file_get_contents(%s), OPENSSL_ALGO_SHA256);" % (json.dumps(assertion), json.dumps(os.path.join(TRAVAIL, 'pub.pem'))), relie=False)
        verifier('le jeton est demandé par un JWT signé de la clé du compte de service (signature RS256 vérifiée)', signe == '1', signe)
        demande = json.load(open(ETAT + '.demande'))
        verifier('la demande : deux périodes nommées pour les totaux, puis jours, pages, pays, canaux ; la période s\'arrête hier',
                 len(demande) == 5 and [d['name'] for d in demande[0]['dateRanges']] == ['periode', 'avant'] and demande[0]['dateRanges'][0]['endDate'] == str(datetime.date.today() - datetime.timedelta(days=1))
                 and [d.get('dimensions', [{}])[0].get('name') for d in demande[1:]] == ['date', 'pagePath', 'country', 'sessionDefaultChannelGroup'], demande[0]['dateRanges'])
        verifier('28 jours rendus, les jours sans visite posés à zéro, dans l\'ordre', len(s['jours']) == 28 and s['jours'][0][1:] == [10, 12, 30] and s['jours'][1][1:] == [0, 0, 0] and s['jours'][-1][1:] == [55, 61, 140] and s['jours'][0][0] < s['jours'][-1][0], s['jours'][:2])
        verifier('pages, pays et canaux, les plus fréquentés d\'abord', s['pages'][0] == ['/', 'Pierre Bleuse, conductor', 2500, 900] and s['pays'][0] == ['France', 700] and s['canaux'][0] == ['Organic Search', 800])
        phpj("echo json_encode(ga_statistiques(28)['totaux']);")
        verifier('rouvrir l\'écran dans l\'heure ne rappelle pas Google (résultat gardé)', appels('rapports') == 1 and appels('jeton') == 1, (appels('jeton'), appels('rapports')))
        phpj("echo json_encode(ga_statistiques(28, true)['totaux']);")
        verifier('« Relire maintenant » rappelle Google, avec le jeton gardé', appels('rapports') == 2 and appels('jeton') == 1, (appels('jeton'), appels('rapports')))
        f = phpj("echo json_encode([ga_valeur('sessions', 12345), ga_valeur('averageSessionDuration', 125.4), ga_valeur('averageSessionDuration', 42), ga_ecart(1600, 1500), ga_ecart(90, 100), ga_ecart(100, 100), ga_ecart(5, 0)]);")
        verifier('les chiffres en clair : milliers, durée, écart avec la période précédente', f == ['12 345', '2 min 05 s', '42 s', '+7 %', '−10 %', 'stable', ''], f)

        print('Erreurs')
        for code, message, attendu in ((403, 'User does not have sufficient permissions for this property.', 'lecteur-essai@projet-essai.iam.gserviceaccount.com'),
                                       (403, 'Google Analytics Data API has not been used in project 1 before or it is disabled.', 'n\'est pas activée'),
                                       (404, '', 'ne reconnaît pas la propriété'), (429, '', 'limite les lectures'), (500, '', 'HTTP 500')):
            ecrire_etat(code=code, message=message)
            e = phpj("echo json_encode(ga_statistiques(7, true)['erreur']);")
            verifier('HTTP %d : un message qui dit quoi faire (« %s »)' % (code, attendu[:40]), attendu in e, e)
        ecrire_etat(rapports=rapports_essai())
        verifier('une erreur ne remplace pas ce qui était gardé : les 28 jours restent lisibles', phpj("echo json_encode(ga_statistiques(28)['totaux']['sessions']);") == 1600)

        print('Écran')
        with r.Chrome(taille=(1440, 1000)) as c:
            r.connecter(c)
            r.aller(c, 'statistiques')
            r.saine(c, 'statistiques, Google Analytics non relié')
            t = c.js('({ puce: (document.querySelector(".titre .puce") || {}).textContent, relier: !!document.getElementById("relier"), etapes: document.querySelectorAll("#relier ol li").length, menu: !!document.querySelector(\'.menu a[href*="page=statistiques"]\') })')
            verifier('sans liaison : l\'écran est au menu, dit « non relié » et donne la marche à suivre', t == {'puce': 'Google Analytics non relié', 'relier': True, 'etapes': 5, 'menu': True}, t)
            r.aller(c, 'reglages')
            verifier('« Ce poste » dit Google Analytics « non relié »', 'Google Analytics' in (c.js('document.body.textContent') or '') and c.js('Array.prototype.some.call(document.querySelectorAll(".items li"), function (l) { return l.textContent.indexOf("Google Analytics") >= 0 && l.textContent.indexOf("non relié") >= 0; })'))
            # le même Pupitre, servi par un PHP qui connaît le faux Google : même base, même session
            r.P = 'http://127.0.0.1:%d/pupitre/' % port_php
            r.connecter(c)
            r.aller(c, 'statistiques')
            r.saine(c, 'statistiques, avec des chiffres')
            t = c.js('''({ puce: (document.querySelector(".titre .puce") || {}).textContent,
              stats: Array.prototype.map.call(document.querySelectorAll(".stat"), function (x) { return [x.querySelector(".stat__libelle").textContent.trim(), x.querySelector(".stat__valeur").textContent.trim(), x.querySelector(".stat__ecart").textContent.replace(/\\s+/g, " ").trim()]; }),
              barres: document.querySelectorAll("#visites .graphe__barre").length, colonnes: document.querySelectorAll("#visites .graphe__col").length, infobulle: (document.querySelector("#visites .graphe__col:last-of-type title") || {}).textContent,
              tableau: document.querySelectorAll("#visites details tbody tr").length, pages: document.querySelectorAll("#pages tbody tr").length, pays: document.querySelector("#pays").textContent.replace(/\\s+/g, " "), canaux: document.querySelector("#canaux").textContent.replace(/\\s+/g, " "),
              periode: (document.querySelector('.onglets a[aria-current="page"]') || {}).textContent, deborde: document.documentElement.scrollWidth > window.innerWidth + 1 })''')
            verifier('quatre chiffres, chacun avec son écart : visiteurs, visites, pages vues, durée', t['puce'] == 'Google Analytics relié' and [x[0] for x in t['stats']] == ['Visiteurs', 'Visites', 'Pages vues', 'Durée moyenne d\'une visite']
                     and t['stats'][1][1] == '1 600' and t['stats'][1][2].startswith('+7') and t['stats'][3][1] == '2 min 05 s', t['stats'])
            verifier('le graphique : une colonne par jour, une barre par jour visité, une infobulle par colonne, et le tableau des chiffres', t['colonnes'] == 28 and t['barres'] == 3 and '61 visites' in (t['infobulle'] or '') and t['tableau'] == 28, (t['colonnes'], t['barres'], t['infobulle'], t['tableau']))
            verifier('pages, pays et canaux (en français) ; « 28 jours » est la période par défaut ; rien ne déborde', t['pages'] == 3 and 'France' in t['pays'] and 'Allemagne' in t['pays'] and 'Pays inconnu' in t['pays'] and 'Moteurs de recherche' in t['canaux'] and 'Réseaux sociaux' in t['canaux'] and t['periode'] == '28 jours' and not t['deborde'], (t['pages'], t['periode'], t['deborde']))
            c.capture(os.path.join(os.environ.get('CAPTURES', TRAVAIL), 'statistiques.png'), True)
            r.aller(c, 'statistiques', jours=90)
            r.saine(c, 'statistiques sur 90 jours')
            t = c.js('({ titre: document.querySelector("#visites h2").textContent.trim(), colonnes: document.querySelectorAll("#visites .graphe__col").length })')
            verifier('sur 90 jours, les visites se lisent par semaine', t['titre'] == 'Visites par semaine' and t['colonnes'] == 13, t)
            ecrire_etat(code=403, message='User does not have sufficient permissions for this property.')
            vider_cache()
            r.aller(c, 'statistiques')
            r.saine(c, 'statistiques, accès refusé')
            corps = c.js('document.querySelector("main") ? document.querySelector("main").textContent : document.body.textContent') or ''
            verifier('accès refusé : l\'écran dit quelle adresse ajouter comme lecteur, sans rien montrer de la clé', 'lecteur-essai@projet-essai.iam.gserviceaccount.com' in corps and 'Lecteur' in corps and 'PRIVATE KEY' not in corps, corps[:300])

        print('Confidentialité')
        ailleurs = phpj("echo json_encode([ga_adresse(), ga_locale('http://127.0.0.1:9/x'), ga_locale('http://127.0.0.1.exemple.test:80/'), ga_locale('https://exemple.test/')]);", GA_URL='https://exemple.test/')
        verifier('une adresse d\'essai hors de ce poste est ignorée : la clé ne signe et ne part que vers Google', ailleurs == ['https://analyticsdata.googleapis.com', True, False, False], ailleurs)
        journaux = ''
        for nom in os.listdir(os.path.join(RACINE, 'pupitre', 'stockage', 'journaux')):
            if nom.endswith('.log'):
                journaux += open(os.path.join(RACINE, 'pupitre', 'stockage', 'journaux', nom), encoding='utf-8', errors='replace').read()[-200000:]
        secret = prive.split('\n')[2][:40]
        verifier('la clé privée n\'est écrite ni dans les sorties, ni dans les journaux, ni dans le cache', secret not in ''.join(sorties) and secret not in journaux
                 and all(secret not in open(os.path.join(CACHE, f), errors='replace').read() for f in (os.listdir(CACHE) if os.path.isdir(CACHE) else [])))
    finally:
        r.P = r.SITE + 'pupitre/'
        faux.terminate()
        serveur.terminate()
        vider_cache()
        try:
            r.comptes('retirer')
        finally:
            shutil.rmtree(TRAVAIL, ignore_errors=True)
    print('\nstatistiques du site : ' + ('tout est conforme' if not echecs else '%d échec(s)' % len(echecs)))
    for e in echecs:
        print('  ✗', e)
    sys.exit(1 if echecs else 0)


if __name__ == '__main__':
    main()
