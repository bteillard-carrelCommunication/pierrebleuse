#!/usr/bin/env python3
"""frequentation.py : les statistiques du site lues dans Metricool (Pupitre 1.12), éprouvées sur un faux Metricool. Aucun appel réel.

    RACINE_ESSAI=<copie de répétition> SITE_URL=http://127.0.0.1:8799/ python3 <copie>/pupitre/tests/frequentation.py

Lance tests/faux-metricool.py (état « site ») et vérifie :
  - sans liaison : ce qui manque est nommé (jeton, puis marque des vrais comptes) ; l'écran le dit et « Ce poste » aussi ;
  - la lecture : trois séries jour par jour sur deux périodes (la période et la précédente), jours en AAAAMMJJ comme en
    millisecondes ; totaux et période précédente, jours sans visite à zéro ; pages regroupées par chemin (avec ou sans www,
    ?lang=, utm_…), pays en français, sources ; aujourd'hui et l'avertissement d'inactivité ; huit appels, gardés une heure ;
  - les erreurs (429, 500, 401) : un message lisible, et la lecture gardée reste montrée ;
  - une marque sans site (Metricool rend un seul point à zéro) : « aucune visite mesurée » ;
  - l'écran (servi par un second serveur PHP qui connaît le faux Metricool) : chiffres, graphique, pages, pays, sources,
    périodes, « Relire maintenant », lecture gardée après une erreur ; rien ne déborde ;
  - le réglage « code de suivi » (Réglages › Référencement) : le hash est tiré du code collé, une saisie illisible refusée.
Refuse de tourner hors d'une copie de répétition, ou si METRICOOL_* est réglé dans son .env : rien de réel n'est touché.
Les réglages touchés (marque des vrais comptes, code de suivi) sont remis comme avant.
"""
import datetime, json, os, shutil, socket, subprocess, sys, tempfile, time

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import recette as r  # noqa: E402  (ses aides : Chrome, connexion, comptes d'essai)

RACINE = r.RACINE
TRAVAIL = tempfile.mkdtemp(prefix='frequentation-essai-')
ETAT = os.path.join(TRAVAIL, 'etat.json')
CACHE = os.path.join(RACINE, 'pupitre', 'stockage', 'cache')
REGLAGES = ['metricool_marque_reelle', 'metricool_marque_reelle_nom', 'mesure_metricool']
HASH = 'a1b2c3d4e5f60718293a4b5c6d7e8f90'
echecs = []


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


PORT_MC = port_libre()
ENV_MC = {'METRICOOL_URL': 'http://127.0.0.1:%d/metricool' % PORT_MC, 'METRICOOL_JETON': 'jeton-essai', 'METRICOOL_UTILISATEUR': '42'}


def sans_mc():
    return {k: v for k, v in os.environ.items() if not k.startswith('METRICOOL_')}


def php(code, relie=True, **plus):
    env = sans_mc()
    if relie:
        env.update(ENV_MC)
    env.update(plus)
    p = subprocess.run([r.PHP, '-d', 'display_errors=stderr', '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
    if p.returncode != 0 or p.stderr.strip():
        raise SystemExit('php : ' + (p.stderr + p.stdout).strip()[:700])
    return p.stdout.strip()


def phpj(code, **k):
    return json.loads(php(code, **k))


def ecrire_etat(site, marque_site='111'):
    with open(ETAT, 'w', encoding='utf-8') as f:
        json.dump({'marque': '111', 'marque_site': marque_site, 'site': site}, f)


def requetes():
    try:
        with open(ETAT + '.requetes', encoding='utf-8') as f:
            return [l for l in f.read().splitlines() if l.strip()]
    except FileNotFoundError:
        return []


def appels_site():
    return [l for l in requetes() if '/stats/' in l or '/web/inactivity' in l]


def vider_cache():
    if os.path.isdir(CACHE):
        for f in os.listdir(CACHE):
            if f.startswith('frequentation-'):
                os.remove(os.path.join(CACHE, f))


def jour(n):
    """Le jour n jours avant hier (n = 0 : hier), en AAAA-MM-JJ."""
    return (datetime.date.today() - datetime.timedelta(days=1 + n)).isoformat()


def site_essai(forme='ymd'):
    """Une fréquentation d'essai sur 28 jours : trois jours visités dans la période, un dans la précédente."""
    return {
        'jour': forme,
        'series': {
            'Visitors': {jour(0): 30, jour(1): 20, jour(27): 5, jour(30): 40},
            'SessionsCount': {jour(0): 35, jour(1): 22, jour(27): 6, jour(30): 50},
            'PageViews': {jour(0): 90, jour(1): 40, jour(27): 10, jour(30): 120},
        },
        'repartitions': {
            'referers': {'https://pierrebleuse.com/': 40, 'https://www.pierrebleuse.com/?lang=fr': 10, 'https://pierrebleuse.com/concerts.html': 25,
                         'https://pierrebleuse.com/concerts.html?lang=en&utm_source=insta': 5, 'https://pierrebleuse.com/concerts/2027-01-13-eic-50.html': 7},
            'sources': {'direct': 30, 'search': 20, 'social': 10, 'Google Ads': 3},
            'country': {'FR': 50, 'DE': 10, 'unknown': 2},
        },
        'rt': {'Visitors': 3, 'PageViews': 5, 'SessionsCount': 4, 'activeVisits': 1, 'reading': 0},
        'inactivite': {'warning': False, 'daysWithoutVisits': None, 'daysUntilDisconnection': None},
    }


def main():
    env = subprocess.run([r.PHP, '-r', 'require "%s/pupitre/inclus/config.php"; echo env("APP_ENV"), "|", env("BD_NOM"), "|", env("METRICOOL_JETON"), env("METRICOOL_UTILISATEUR"), env("METRICOOL_URL");' % RACINE],
                         capture_output=True, text=True, env=sans_mc()).stdout.strip().split('|')
    if env[0] != 'dev' or 'repetition' not in env[1]:
        raise SystemExit('Refus : cet essai veut une copie de répétition (APP_ENV=dev, base …repetition).')
    if env[2] != '':
        raise SystemExit('METRICOOL_* est réglé dans pupitre/.env de la copie : cet essai ne tourne que sur un faux Metricool, il est passé pour ne toucher à rien de réel.')
    avant = phpj('$r = []; foreach (%s as $c) $r[$c] = reglage($c); echo json_encode($r);' % json.dumps(REGLAGES), relie=False)
    ecrire_etat(site_essai())
    faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-metricool.py'), str(PORT_MC), ETAT], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    port_php = port_libre()
    serveur = subprocess.Popen([r.PHP, '-S', '127.0.0.1:%d' % port_php, '-t', RACINE], env={**sans_mc(), **ENV_MC, 'PHP_CLI_SERVER_WORKERS': '4'}, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    time.sleep(1.2)
    vider_cache()
    r.comptes('creer', env={'ESSAI_MDP': r.MDP})
    try:
        print('Sans liaison')
        php('reglage_ecrire("metricool_marque_reelle", ""); reglage_ecrire("mesure_metricool", "");', relie=False)
        verifier('sans METRICOOL_JETON : la liaison manque, elle est nommée', 'METRICOOL_JETON' in php('echo frequentation_manque();', relie=False))
        verifier('relié, sans marque des vrais comptes : la marque à choisir est nommée', 'marque Metricool des vrais comptes' in php('echo frequentation_manque();'))
        verifier('rien n\'est demandé à Metricool tant qu\'il manque quelque chose', phpj('echo json_encode(frequentation_lire(28));') == {'erreur': php('echo frequentation_manque();')} and not appels_site())
        php('reglage_ecrire("metricool_marque_reelle", "111"); reglage_ecrire("metricool_marque_reelle_nom", "Artiste d\'essai");', relie=False)

        print('Lecture (jours en AAAAMMJJ)')
        s = phpj('echo json_encode(frequentation_lire(28));')
        verifier('la lecture aboutit : totaux de la période et de la précédente', s['erreur'] == '' and s['totaux'] == {'visiteurs': 55, 'visites': 63, 'pages': 140} and s['avant'] == {'visiteurs': 40, 'visites': 50, 'pages': 120}, (s.get('erreur'), s.get('totaux'), s.get('avant')))
        verifier('la période : 28 jours jusqu\'à hier', s['du'] == jour(27) and s['au'] == jour(0) and s['jours_periode'] == 28, (s['du'], s['au']))
        verifier('28 jours rendus, dans l\'ordre, les jours sans visite à zéro', len(s['jours']) == 28 and s['jours'][0] == [jour(27), 5, 6, 10] and s['jours'][1][1:] == [0, 0, 0] and s['jours'][-1] == [jour(0), 30, 35, 90], s['jours'][:2])
        verifier('les pages regroupées par chemin (www, ?lang=, utm_ retirés), les plus vues d\'abord', s['pages'] == [['/', 50], ['/concerts.html', 30], ['/concerts/2027-01-13-eic-50.html', 7]], s['pages'])
        intl = phpj('echo json_encode(class_exists("Locale"));', relie=False)
        verifier('les pays en français%s, l\'inconnu nommé' % ('' if intl else ' (sans l\'extension intl : leur code)'), s['pays'] == ([['France', 50], ['Allemagne', 10], ['Pays inconnu', 2]] if intl else [['FR', 50], ['DE', 10], ['Pays inconnu', 2]]), s['pays'])
        verifier('les sources en français ; une source au nom composé (l\'espace codée « + » par Metricool) lue en clair', s['sources'] == [['Accès direct', 30], ['Moteurs de recherche', 20], ['Réseaux sociaux', 10], ['Google Ads', 3]], s['sources'])
        verifier('aujourd\'hui : visites, pages vues, visiteurs du moment ; pas d\'alerte d\'inactivité', s['aujourdhui'] == {'visiteurs': 3, 'visites': 4, 'pages': 5, 'en_ligne': 1} and s['inactivite'] == {'alerte': False, 'jours_sans': None, 'avant_detachement': None}, (s['aujourdhui'], s['inactivite']))
        a = appels_site()
        verifier('huit appels : trois séries, trois répartitions, aujourd\'hui, inactivité', len(a) == 8, a)
        tl = [l for l in a if '/stats/timeline/' in l]
        dist = [l for l in a if '/stats/distribution/' in l]
        debut = (datetime.date.today() - datetime.timedelta(days=56)).strftime('%Y%m%d')
        fin = (datetime.date.today() - datetime.timedelta(days=1)).strftime('%Y%m%d')
        verifier('les séries couvrent les deux périodes (56 jours jusqu\'à hier), pour la marque 111, avec le fuseau',
                 len(tl) == 3 and all('start=' + debut in l and 'end=' + fin in l and 'blogId=111' in l and 'timezone=Europe/Paris' in l for l in tl), tl[:1])
        verifier('les répartitions couvrent la période seule, clés encodées demandées', len(dist) == 3 and all('start=' + jour(27).replace('-', '') in l and 'encode=true' in l for l in dist), dist[:1])
        phpj('echo json_encode(frequentation_lire(28)["totaux"]);')
        verifier('rouvrir l\'écran dans l\'heure ne rappelle pas Metricool (lecture gardée)', len(appels_site()) == 8, len(appels_site()))
        phpj('echo json_encode(frequentation_lire(28, true)["totaux"]);')
        verifier('« Relire maintenant » rappelle Metricool', len(appels_site()) == 16, len(appels_site()))
        f = phpj('echo json_encode([frequentation_nombre(12345), frequentation_ecart(63, 50), frequentation_ecart(45, 50), frequentation_ecart(50, 50), frequentation_ecart(5, 0)]);')
        verifier('les chiffres en clair : milliers, écart avec la période précédente', f == ['12 345', '+26 %', '−10 %', 'stable', ''], f)

        print('Lecture (jours en millisecondes), inactivité')
        site = site_essai('ms')
        site['inactivite'] = {'warning': True, 'daysWithoutVisits': 12, 'daysUntilDisconnection': 18}
        ecrire_etat(site)
        s2 = phpj('echo json_encode(frequentation_lire(28, true));')
        verifier('des jours en millisecondes donnent les mêmes chiffres', s2['erreur'] == '' and s2['totaux'] == s['totaux'] and s2['avant'] == s['avant'] and s2['jours'] == s['jours'], (s2.get('erreur'), s2.get('totaux')))
        verifier('l\'avertissement d\'inactivité de Metricool est lu', s2['inactivite'] == {'alerte': True, 'jours_sans': 12, 'avant_detachement': 18}, s2['inactivite'])

        print('Erreurs')
        for quoi, code, attendu in (('timeline', 429, 'limite le nombre d\'appels'), ('distribution', 500, 'erreur (500)'), ('timeline', 401, 'refuse l\'accès')):
            site_ko = site_essai()
            site_ko['codes'] = {quoi: code}
            ecrire_etat(site_ko)
            e = phpj('echo json_encode(frequentation_lire(28, true));')
            verifier('HTTP %d (%s) : un message qui dit quoi faire, la lecture gardée rendue avec' % (code, quoi), attendu in e['erreur'] and isinstance(e.get('garde'), dict) and e['garde']['totaux'] == s['totaux'], (e.get('erreur'), bool(e.get('garde'))))
        verifier('une erreur ne remplace pas ce qui était gardé : les 28 jours restent lisibles', phpj('echo json_encode(frequentation_lire(28)["totaux"]);') == s['totaux'])

        print('Une marque sans site')
        ecrire_etat(site_essai(), marque_site='999')
        v = phpj('echo json_encode(frequentation_lire(28, true));')
        verifier('Metricool rend un point à zéro : tout est à zéro, sans erreur', v['erreur'] == '' and v['totaux'] == {'visiteurs': 0, 'visites': 0, 'pages': 0} and len(v['jours']) == 28 and not v['pages'], (v.get('erreur'), v.get('totaux')))

        print('Écran')
        ecrire_etat(site_essai())
        vider_cache()
        with r.Chrome(taille=(1440, 1000)) as c:
            r.connecter(c)
            r.aller(c, 'statistiques')
            r.saine(c, 'statistiques, Metricool non relié')
            t = c.js('({ puce: (document.querySelector(".titre .puce") || {}).textContent, relier: !!document.getElementById("relier"), code: /code de suivi de Metricool/.test(document.querySelector("main").textContent), menu: !!document.querySelector(\'.menu a[href*="page=statistiques"]\') })')
            verifier('sans liaison : l\'écran est au menu, dit « Metricool non relié », ce qui manque, et que le code de suivi n\'est pas posé', t == {'puce': 'Metricool non relié', 'relier': True, 'code': True, 'menu': True}, t)
            r.aller(c, 'reglages')
            r.saine(c, 'réglages (carte « Ce poste »)')
            verifier('« Ce poste » dit les statistiques « non lues »', c.js('Array.prototype.some.call(document.querySelectorAll(".items li"), function (l) { return l.textContent.indexOf("Statistiques du site") >= 0 && l.textContent.indexOf("non lues") >= 0; })'))
            # le réglage du code de suivi, par l'écran : le code tel que Metricool le donne
            code = '<script>function loadScript(a){var b=document.getElementsByTagName("head")[0],c=document.createElement("script");c.type="text/javascript",c.src="https://tracker.metricool.com/resources/be.js",c.onreadystatechange=a,c.onload=a,b.appendChild(c)}loadScript(function(){beTracker.t({hash:"%s"})});</script>' % HASH
            c.js('(function(v){var e=document.querySelector(\'[name="mesure_metricool"]\'); e.value=v; e.closest("form").querySelector(\'button[type="submit"]\').click();})(%s)' % json.dumps(code))
            r.attendre_page(c)
            r.saine(c, 'réglages, code de suivi enregistré')
            verifier('le code collé est réduit à son hash, enregistré ; on est invité à publier', php('echo reglage("mesure_metricool");', relie=False) == HASH and 'Publiez le site' in (c.js('document.body.innerText') or ''), php('echo reglage("mesure_metricool");', relie=False))
            verifier('le champ montre le hash retenu', c.js('document.querySelector(\'[name="mesure_metricool"]\').value') == HASH)
            # la variante en image que Metricool propose aussi (« <img src=…c3po.jpg?hash=…> ») : le même hash est retenu
            php('reglage_ecrire("mesure_metricool", "");', relie=False)
            c.js('(function(v){var e=document.querySelector(\'[name="mesure_metricool"]\'); e.value=v; e.closest("form").querySelector(\'button[type="submit"]\').click();})(%s)' % json.dumps('<img src="https://tracker.metricool.com/c3po.jpg?hash=%s"/>' % HASH))
            r.attendre_page(c)
            r.saine(c, 'réglages, code de suivi collé en image')
            verifier('collé en image (c3po.jpg?hash=…), le code de suivi est reçu aussi : le même hash', php('echo reglage("mesure_metricool");', relie=False) == HASH, php('echo reglage("mesure_metricool");', relie=False))
            c.js('(function(){var e=document.querySelector(\'[name="mesure_metricool"]\'); e.value="pas un code de suivi"; e.closest("form").querySelector(\'button[type="submit"]\').click();})()')
            r.attendre_page(c)
            refus = c.js('(document.querySelector(".erreurs") || {}).textContent || ""') or ''
            verifier('une saisie illisible est refusée, dite, le réglage gardé', php('echo reglage("mesure_metricool");', relie=False) == HASH and 'code de suivi Metricool est illisible' in refus, refus)
            # le même Pupitre, servi par un PHP qui connaît le faux Metricool : même base
            r.P = 'http://127.0.0.1:%d/pupitre/' % port_php
            r.connecter(c)
            r.aller(c, 'statistiques')
            r.saine(c, 'statistiques, avec des chiffres')
            t = c.js('''({ puce: (document.querySelector(".titre .puce") || {}).textContent, alerteCode: /ne porte pas le code de suivi/.test(document.querySelector("main").textContent),
              stats: Array.prototype.map.call(document.querySelectorAll(".stat"), function (x) { return [x.querySelector(".stat__libelle").textContent.trim(), x.querySelector(".stat__valeur").textContent.trim(), x.querySelector(".stat__ecart").textContent.replace(/\\s+/g, " ").trim()]; }),
              barres: document.querySelectorAll("#visites .graphe__barre").length, colonnes: document.querySelectorAll("#visites .graphe__col").length, infobulle: (document.querySelector("#visites .graphe__col:last-of-type title") || {}).textContent,
              tableau: document.querySelectorAll("#visites details tbody tr").length, pages: Array.prototype.map.call(document.querySelectorAll("#pages tbody th"), function (x) { return x.textContent.trim(); }),
              pays: document.querySelector("#pays").textContent.replace(/\\s+/g, " "), sources: document.querySelector("#sources").textContent.replace(/\\s+/g, " "),
              periode: (document.querySelector('.onglets a[aria-current="page"]') || {}).textContent, deborde: document.documentElement.scrollWidth > window.innerWidth + 1 })''')
            verifier('« Metricool », le code de suivi est posé (pas d\'alerte)', t['puce'] == 'Metricool' and not t['alerteCode'], t['puce'])
            verifier('trois chiffres avec leur écart, et aujourd\'hui', [x[0] for x in t['stats']] == ['Visiteurs', 'Visites', 'Pages vues', 'Aujourd\'hui'] and t['stats'][1][1] == '63' and t['stats'][1][2].startswith('+26') and t['stats'][3][1] == '4' and 'visiteur en ce moment' in t['stats'][3][2], t['stats'])
            verifier('le graphique : une colonne par jour, une barre par jour visité, une infobulle, le tableau des chiffres', t['colonnes'] == 28 and t['barres'] == 3 and '35 visites' in (t['infobulle'] or '') and t['tableau'] == 28, (t['colonnes'], t['barres'], t['infobulle'], t['tableau']))
            verifier('pages, pays et sources ; « 28 jours » par défaut ; rien ne déborde', t['pages'] == ['/', '/concerts.html', '/concerts/2027-01-13-eic-50.html'] and 'Pays inconnu' in t['pays'] and 'Accès direct' in t['sources'] and '30 visites' in t['sources'] and t['periode'] == '28 jours' and not t['deborde'], (t['pages'], t['pays'], t['periode'], t['deborde']))
            c.capture(os.path.join(os.environ.get('CAPTURES', TRAVAIL), 'statistiques-metricool.png'), True)
            r.aller(c, 'statistiques', jours=90)
            r.saine(c, 'statistiques sur 90 jours')
            t = c.js('({ titre: document.querySelector("#visites h2").textContent.trim(), colonnes: document.querySelectorAll("#visites .graphe__col").length })')
            verifier('sur 90 jours, les visites se lisent par semaine', t['titre'] == 'Visites par semaine' and t['colonnes'] == 13, t)
            r.aller(c, 'statistiques')
            n = len(appels_site())
            c.js('document.querySelector(\'form.en-ligne button[type="submit"]\').click()')
            r.attendre_page(c)
            verifier('« Relire maintenant » relit Metricool et le dit', len(appels_site()) == n + 8 and 'Statistiques relues dans Metricool.' in (c.js('document.body.innerText') or ''), (len(appels_site()) - n))
            site_ko = site_essai()
            site_ko['codes'] = {'timeline': 429}
            site_ko['inactivite'] = {'warning': True, 'daysWithoutVisits': 12, 'daysUntilDisconnection': 18}
            ecrire_etat(site_ko)
            c.js('document.querySelector(\'form.en-ligne button[type="submit"]\').click()')
            r.attendre_page(c)
            corps = c.js('document.body.textContent.replace(/\\s+/g, " ")') or ''
            verifier('une relecture refusée (429) : l\'erreur est dite, la lecture gardée reste montrée', 'limite le nombre d\'appels' in corps and c.js('document.querySelectorAll("#visites .graphe__col").length') == 28, corps[:300])
            # la lecture gardée a plus d'une heure : l'écran essaie de relire, échoue, et montre la dernière lecture avec la raison
            for f in os.listdir(CACHE):
                if f.startswith('frequentation-'):
                    os.utime(os.path.join(CACHE, f), (time.time() - 7200, time.time() - 7200))
            r.aller(c, 'statistiques')
            corps = c.js('document.querySelector("main").textContent.replace(/\\s+/g, " ")') or ''
            verifier('une lecture de plus d\'une heure, Metricool refuse : « voici la dernière lecture gardée », chiffres compris', 'voici la dernière lecture gardée' in corps and 'limite le nombre d\'appels' in corps and c.js('document.querySelectorAll("#visites .graphe__col").length') == 28, corps[:300])
            ecrire_etat(site_ko)
            vider_cache()
            r.aller(c, 'statistiques')
            r.saine(c, 'statistiques, rien de gardé et Metricool refuse')
            verifier('rien de gardé et Metricool refuse : « lecture impossible », avec la raison', c.js('(document.querySelector(".titre .puce") || {}).textContent') == 'lecture impossible' and 'limite le nombre d\'appels' in (c.js('document.querySelector("main").textContent') or ''))
            site = site_essai()
            site['inactivite'] = {'warning': True, 'daysWithoutVisits': 12, 'daysUntilDisconnection': 18}
            ecrire_etat(site)
            r.aller(c, 'statistiques')
            verifier('l\'avertissement d\'inactivité de Metricool est montré', 'depuis 12 jours' in (c.js('document.querySelector("main").textContent') or '') and 'dans 18 jours' in (c.js('document.querySelector("main").textContent') or ''))
            ecrire_etat(site_essai(), marque_site='999')
            vider_cache()
            r.aller(c, 'statistiques')
            r.saine(c, 'statistiques, aucune visite')
            verifier('une marque sans site : « Aucune visite mesurée », ni graphique ni tableau', 'Aucune visite mesurée' in (c.js('document.querySelector("main").textContent') or '') and not c.js('!!document.getElementById("visites")'))
            r.aller(c, 'reglages')
            verifier('« Ce poste » dit les statistiques « lues dans Metricool »', c.js('Array.prototype.some.call(document.querySelectorAll(".items li"), function (l) { return l.textContent.indexOf("Statistiques du site") >= 0 && l.textContent.indexOf("lues dans Metricool") >= 0; })'))
    finally:
        r.P = r.SITE + 'pupitre/'
        faux.terminate()
        serveur.terminate()
        vider_cache()
        try:
            php('foreach (%s as $c => $v) reglage_ecrire($c, $v);' % ('[' + ', '.join('%s => %s' % (json.dumps(k), json.dumps(v)) for k, v in avant.items()) + ']'), relie=False)
            r.comptes('retirer')
        finally:
            shutil.rmtree(TRAVAIL, ignore_errors=True)
    print('\nstatistiques du site (Metricool) : ' + ('tout est conforme' if not echecs else '%d échec(s)' % len(echecs)))
    for e in echecs:
        print('  ✗', e)
    sys.exit(1 if echecs else 0)


if __name__ == '__main__':
    main()
