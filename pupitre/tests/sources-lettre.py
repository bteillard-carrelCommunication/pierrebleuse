#!/usr/bin/env python3
"""sources-lettre.py : essai des sources suivies de la veille et des inscriptions à la lettre (30/11/2026).

    RACINE_ESSAI=/chemin/vers/une/copie python3 pupitre/tests/sources-lettre.py [adresse du site servi]

À lancer sur une COPIE de répétition (dossier + base), jamais sur le vrai dossier : l'essai écrit des sources, des
signalements, des inscriptions d'essai (adresses en .test : aucun mail ne part) dans la base du .env de la copie, dont
APP_ENV=dev et ESSAIS_RESEAU_LOCAL=1 (les faux services locaux doivent être admis par adresse_sure).

Ce qui est vérifié, sur tests/faux-services.py lancé ici même :
  - découverte d'une adresse : un flux Atom reconnu, une page qui annonce son flux, une adresse qui n'existe pas encore ;
  - flux : deux entrées signalées, puis « inchangé (304) » à la relecture conditionnelle ;
  - page surveillée : repères pris au premier relevé (rien signalé), un lien nouveau qui cite l'artiste signalé au second,
    la page liée lue (titre, média) ;
  - adresse annoncée : « pas encore en ligne » sans compter d'échec, puis la parution : signalement, source fermée,
    alerte « Source suivie » de niveau action ;
  - la tâche de fond, le tour du cron ;
  - inscriptions (directes depuis le 02/12/2026, sans double confirmation) : demande inscrite aussitôt (jeton, mail de
    confirmation consigné, issue du mail notée), « déjà inscrite », ancienne demande en attente confirmée par son lien,
    désinscription puis réinscription, adresse invalide, limite par adresse IP ; le point d'entrée HTTP (JSON, piège à
    robots sous ses deux noms et consigné, liens de désinscription et d'ancienne confirmation qui renvoient vers le
    site) si l'adresse du site servi est donnée ;
  - l'export du site : lienNature sur les concerts qui ont un lien, l'adresse d'inscription dans data/site.js.
"""
import json, os, subprocess, sys, time, urllib.error, urllib.request

RACINE = os.environ.get('RACINE_ESSAI') or os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))), 'outils'))
from cdp import php_cli  # noqa: E402

PHP = php_cli()
PORT = 8798
FAUX = 'http://127.0.0.1:%d' % PORT
SITE = (sys.argv[1].rstrip('/') + '/') if len(sys.argv) > 1 else ''
echecs = []
n_ok = 0


def verifier(nom, cond, detail=''):
    global n_ok
    if cond: n_ok += 1; print('  ok   ', nom)
    else: echecs.append(nom); print('  KO   ', nom, ('— ' + str(detail)[:400]) if detail else '')


def php(code):
    """Exécute du PHP dans Pupitre (copie) et rend ce qu'il écrit (JSON attendu)."""
    r = subprocess.run([PHP, '-d', 'display_errors=stderr', '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True)
    if r.returncode != 0 or r.stderr.strip():
        raise RuntimeError('PHP : ' + (r.stderr.strip() or r.stdout.strip())[:600])
    return r.stdout.strip()


def phpj(code):
    s = php(code)
    try: return json.loads(s)
    except json.JSONDecodeError: raise RuntimeError('JSON attendu, reçu : ' + s[:400])


def main():
    env = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/config.php"; echo env("APP_ENV"), "|", env("ESSAIS_RESEAU_LOCAL"), "|", env("BD_NOM");' % RACINE], capture_output=True, text=True).stdout.strip()
    print('Pupitre :', RACINE, '·', env)
    if not env.startswith('dev|1|') or 'repetition' not in env:
        raise SystemExit('Refus : cet essai veut une copie de répétition (APP_ENV=dev, ESSAIS_RESEAU_LOCAL=1, base …repetition).')
    faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-services.py'), str(PORT)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    time.sleep(0.8)
    try:
        php("bd_requete('DELETE FROM veille_sources'); bd_requete(\"DELETE FROM veille WHERE source IN ('flux','page') OR lien LIKE 'http://127.0.0.1:%d%%'\"); bd_requete(\"DELETE FROM lettre_inscrits WHERE email LIKE '%%@essai.pupitre.test'\"); bd_requete('DELETE FROM lettre_tentatives'); echo 'ok';" % PORT)

        print('\n== découverte')
        d = phpj("echo json_encode(veille_source_decouvrir('%s/flux/atom.xml'));" % FAUX)
        verifier('un flux Atom est reconnu', d['type'] == 'flux' and d['titre'] == "Salle d'essai", d)
        d = phpj("echo json_encode(veille_source_decouvrir('%s/pages/attendu.html'));" % FAUX)
        verifier('une adresse qui ne répond pas encore devient « adresse annoncée »', d['type'] == 'adresse', d)
        d = phpj("echo json_encode(veille_source_decouvrir('%s/pages/autre.html'));" % FAUX)
        verifier('une page sans flux devient « page à surveiller »', d['type'] == 'page' and 'Journal' in d['titre'], d)

        print('\n== flux')
        r = phpj("echo json_encode(veille_source_ajouter(['adresse' => '%s/flux/atom.xml', 'frequence' => 60]));" % FAUX)
        verifier('ajout du flux Atom', bool(r[0]), r)
        atom = r[0]
        r = phpj("echo json_encode(veille_source_relever(veille_source_lire(%d)));" % atom)
        verifier('relevé du flux Atom : deux entrées signalées', r[0] == 2, r)
        r = phpj("echo json_encode(veille_source_ajouter(['adresse' => '%s/flux/rss.xml', 'type' => 'flux', 'frequence' => 180, 'libelle' => 'RSS d\\'essai']));" % FAUX)
        rss = r[0]
        verifier('ajout du flux RSS', bool(rss), r)
        r1 = phpj("echo json_encode(veille_source_relever(veille_source_lire(%d)));" % rss)
        r2 = phpj("echo json_encode(veille_source_relever(veille_source_lire(%d)));" % rss)
        verifier('flux RSS : des entrées, puis « inchangé (304) » à la relecture', r1[0] >= 1 and '304' in r2[1], (r1, r2))
        s = phpj("echo json_encode(veille_source_lire(%d));" % rss)
        verifier('le flux garde son ETag et son prochain relevé', s['etag'] == '"essai-rss-1"' and s['prochain_releve'] > s['dernier_releve'] and s['echecs'] == 0, {k: s[k] for k in ('etag', 'prochain_releve', 'dernier_releve', 'echecs')})

        print('\n== page surveillée')
        r = phpj("echo json_encode(veille_source_ajouter(['adresse' => '%s/pages/rubrique.html', 'type' => 'page', 'frequence' => 60, 'libelle' => 'Rubrique d\\'essai']));" % FAUX)
        page = r[0]
        verifier('ajout de la page surveillée', bool(page), r)
        r1 = phpj("echo json_encode(veille_source_relever(veille_source_lire(%d)));" % page)
        verifier('premier relevé : repères pris, rien signalé', r1[0] == 0 and 'repères' in r1[1], r1)
        s = phpj("echo json_encode(veille_source_lire(%d));" % page)
        vus = json.loads(s['liens_vus'])
        verifier('les liens vus ne gardent ni ancre ni mailto', len(vus) == 2 and all('mailto' not in v and '#' not in v for v in vus), vus)
        r2 = phpj("echo json_encode(veille_source_relever(veille_source_lire(%d)));" % page)
        verifier('second relevé : le lien nouveau qui cite l\'artiste est signalé', r2[0] == 1, r2)
        v = phpj("echo json_encode(bd_ligne(\"SELECT * FROM veille WHERE source = 'page' ORDER BY id DESC LIMIT 1\"));")
        verifier('le signalement vient de la page liée (titre, média)', v and 'Göteborg' in v['titre'] and v['site'] == "Journal d'essai" and v['statut'] == 'a_lire', v and {k: v[k] for k in ('titre', 'site', 'statut', 'lien')})

        print('\n== adresse annoncée')
        r = phpj("echo json_encode(veille_source_ajouter(['adresse' => '%s/pages/attendu.html', 'type' => 'adresse', 'frequence' => 60, 'libelle' => 'Portrait attendu', 'echeance' => '2030-01-01']));" % FAUX)
        att = r[0]
        verifier('ajout de l\'adresse annoncée', bool(att), r)
        r1 = phpj("echo json_encode(veille_source_relever(veille_source_lire(%d)));" % att)
        r2 = phpj("echo json_encode(veille_source_relever(veille_source_lire(%d)));" % att)
        verifier('deux fois « pas encore en ligne », sans compter d\'échec', 'Pas encore' in r1[1] and 'Pas encore' in r2[1] and phpj("echo json_encode(veille_source_lire(%d)['echecs']);" % att) == 0, (r1, r2))
        r3 = phpj("echo json_encode(veille_source_relever(veille_source_lire(%d)));" % att)
        s = phpj("echo json_encode(veille_source_lire(%d));" % att)
        verifier('la parution : signalée, source fermée, date de parution', r3[0] == 1 and 'Parue' in r3[1] and s['actif'] == 0 and s['parue_le'], (r3, s['actif'], s['parue_le']))
        a = phpj("alertes_recalculer(); echo json_encode(bd_ligne(\"SELECT * FROM alertes WHERE type = 'veille_source' AND cle = 'veille_source:parue-%d'\"));" % att)
        verifier('alerte « Source suivie » de niveau action', a and a['niveau'] == 'action' and 'paru' in a['message'], a)
        phpj("bd_modifier('veille_sources', ['vue_le' => date('Y-m-d H:i:s')], ['id' => %d]); alertes_recalculer(); echo json_encode(bd_valeur(\"SELECT etat FROM alertes WHERE cle = 'veille_source:parue-%d'\"));" % (att, att))

        print('\n== tâche et tour')
        phpj("bd_modifier('veille_sources', ['prochain_releve' => '2000-01-01 00:00:00'], ['id' => %d]); echo json_encode(count(veille_sources_dues()));" % atom)
        t = php("echo veille_sources_tache(['id' => null, 'charge' => []]);")
        verifier('la tâche relève les sources dues', 'source' in t and 'relevée' in t, t)
        n = phpj("echo json_encode(veille_sources_lancer());")
        verifier('rien de dû après la tâche', n == 0, n)
        tour = phpj("echo json_encode(cron_tour());")
        verifier('un tour du cron passe', isinstance(tour, list) and tour, tour)

        print('\n== inscriptions')
        r = phpj("echo json_encode(inscription_demander('pas une adresse', 'fr', 'essai', '10.9.9.9'));")
        verifier('adresse invalide refusée', r['code'] == 'invalide', r)
        r = phpj("echo json_encode(inscription_demander('Essai-1@Essai.Pupitre.test', 'fr', 'essai', '10.9.9.9'));")
        verifier('demande acceptée', r['ok'], r)
        i = phpj("echo json_encode(bd_ligne(\"SELECT * FROM lettre_inscrits WHERE email = 'essai-1@essai.pupitre.test'\"));")
        verifier('adresse en minuscules, inscrite aussitôt (« confirmée »), jeton, langue', i and i['statut'] == 'confirmee' and i['confirme_le'] and len(i['jeton']) == 64 and i['langue'] == 'fr' and i['source'] == 'essai', i)
        verifier('l\'issue du mail est notée sur l\'inscription (adresse d\'essai : « non envoyé »)', i and i.get('mail_etat') == 'non_envoye' and i.get('mail_le'), i and (i.get('mail_etat'), i.get('mail_le')))
        lire_mails = lambda: open(os.path.join(RACINE, 'pupitre', 'stockage', 'journaux', 'mails.log'), encoding='utf-8', errors='replace').read()
        journal = lire_mails()
        verifier('le mail de confirmation est consigné, non envoyé (adresse d\'essai), avec le lien de désinscription et sans lien à confirmer',
                 'Votre inscription à la lettre' in journal and ('desinscrire=' + i['jeton']) in journal and ('confirmer=' + i['jeton']) not in journal, journal[-500:])
        r = phpj("echo json_encode(inscription_confirmer('%s'));" % i['jeton'])
        verifier('un ancien lien de confirmation sur une adresse inscrite : « déjà »', r == 'deja', r)
        r = phpj("echo json_encode(inscription_demander('essai-1@essai.pupitre.test', 'en', 'essai', '10.9.9.9'));")
        verifier('redemande d\'une adresse inscrite : même réponse, un mot « déjà inscrit »', r['ok'] and 'already subscribed' in lire_mails(), r)
        d = phpj("echo json_encode(inscriptions_decompte());")
        verifier('décompte : une confirmée, en attente de Mailjet (liste non réglée)', d['confirmee'] == 1 and d['mailjet'] == 0, d)
        r = phpj("echo json_encode(inscription_desinscrire('%s'));" % i['jeton'])
        s = phpj("echo json_encode(bd_valeur(\"SELECT statut FROM lettre_inscrits WHERE email = 'essai-1@essai.pupitre.test'\"));")
        verifier('désinscription', r is True and s == 'desinscrite', (r, s))
        r = phpj("echo json_encode(inscription_demander('essai-1@essai.pupitre.test', 'fr', 'essai', '10.9.9.9'));")
        l = phpj("echo json_encode(bd_ligne(\"SELECT statut, jeton, desinscrit_le FROM lettre_inscrits WHERE email = 'essai-1@essai.pupitre.test'\"));")
        verifier('réinscription d\'une adresse désinscrite : inscrite de nouveau, même jeton', r['ok'] and l['statut'] == 'confirmee' and l['jeton'] == i['jeton'] and l['desinscrit_le'] is None, (r, l))
        # une demande d'avant le 02/12 restée en attente : son lien confirme toujours
        ancien = 'a' * 64
        php("bd_inserer('lettre_inscrits', ['email' => 'essai-ancien@essai.pupitre.test', 'langue' => 'fr', 'statut' => 'a_confirmer', 'jeton' => '%s', 'source' => 'essai', 'demande_le' => date('Y-m-d H:i:s')]);" % ancien)
        r = phpj("echo json_encode(inscription_confirmer('%s'));" % ancien)
        verifier('ancienne demande en attente : son lien la confirme', r == 'confirmee', r)
        r = phpj("echo json_encode(inscription_confirmer('0000000000000000000000000000000000000000000000000000000000000000'));")
        verifier('jeton inconnu', r == 'inconnu', r)
        codes = [phpj("echo json_encode(inscription_demander('essai-%d@essai.pupitre.test', 'fr', 'essai', '10.9.9.8')['code']);" % k) for k in range(2, 14)]
        verifier('limite : la onzième demande d\'une même adresse IP dans l\'heure est refusée', codes[:10] == ['ok'] * 10 and codes[10] == 'trop', codes)
        lettre_log = os.path.join(RACINE, 'pupitre', 'stockage', 'journaux', 'lettre.log')
        verifier('… et le refus est consigné dans le journal « lettre », sans l\'adresse', os.path.isfile(lettre_log) and 'demande refusée' in open(lettre_log, encoding='utf-8', errors='replace').read() and 'essai-1' not in open(lettre_log, encoding='utf-8', errors='replace').read())
        ips = phpj("$t = function (array $s) { $_SERVER = $s + $_SERVER; return inscription_ip(); };"
                   "echo json_encode([$t(['REMOTE_ADDR' => '203.0.113.7', 'HTTP_X_FORWARDED_FOR' => '198.51.100.1']), $t(['REMOTE_ADDR' => '172.18.0.3', 'HTTP_X_REAL_IP' => '', 'HTTP_X_FORWARDED_FOR' => '10.0.0.1, 198.51.100.9']), $t(['REMOTE_ADDR' => '172.18.0.3', 'HTTP_X_REAL_IP' => '198.51.100.4', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4'])]);")
        verifier('adresse du visiteur : la vraie quand elle est publique ; derrière un serveur frontal, celle qu\'il transmet', ips == ['203.0.113.7', '198.51.100.9', '198.51.100.4'], ips)

        if SITE:
            print('\n== point d\'entrée HTTP (' + SITE + ')')
            def poster(donnees, json_=True):
                req = urllib.request.Request(SITE + 'pupitre/inscription.php', data=urllib.parse.urlencode(donnees).encode(), headers={'Accept': 'application/json'} if json_ else {})
                try:
                    with urllib.request.urlopen(req, timeout=15) as rep: return rep.status, rep.read().decode('utf-8', 'replace'), dict(rep.headers)
                except urllib.error.HTTPError as e: return e.code, e.read().decode('utf-8', 'replace'), dict(e.headers)
            import urllib.parse
            code, corps, _ = poster({'email': 'essai-http@essai.pupitre.test', 'langue': 'en', 'origine': 'site', 'b7q': ''})
            verifier('POST JSON : ok', code == 200 and json.loads(corps).get('ok') is True, (code, corps[:200]))
            l = phpj("echo json_encode(bd_ligne(\"SELECT statut, jeton, langue FROM lettre_inscrits WHERE email = 'essai-http@essai.pupitre.test'\"));")
            verifier('… l\'adresse est inscrite aussitôt, en anglais', l and l['statut'] == 'confirmee' and l['langue'] == 'en', l)
            verifier('… et son mail de confirmation est consigné, en anglais', 'Your subscription to' in lire_mails(), lire_mails()[-300:])
            for nom in ('b7q', 'site_web'):
                code, corps, _ = poster({'email': 'robot-%s@essai.pupitre.test' % nom.replace('_', ''), 'langue': 'en', nom: 'x'})
                n_robot = phpj("echo json_encode(bd_valeur(\"SELECT COUNT(*) FROM lettre_inscrits WHERE email LIKE 'robot-%@essai.pupitre.test'\"));")
                verifier('piège à robots (champ %s) : « ok » et rien d\'écrit' % nom, code == 200 and json.loads(corps).get('ok') is True and n_robot == 0, (code, corps[:100], n_robot))
            trace = open(lettre_log, encoding='utf-8', errors='replace').read() if os.path.isfile(lettre_log) else ''
            verifier('… chaque demande écartée par le piège est consignée (journal « lettre »), sans l\'adresse', '(b7q)' in trace and '(site_web)' in trace and 'robot-' not in trace, trace[-300:])
            jeton = l['jeton']
            class SansRedirection(urllib.request.HTTPRedirectHandler):
                def redirect_request(self, *a, **k): return None
            ouvreur = urllib.request.build_opener(SansRedirection)
            def suivre(q):
                try:
                    rep = ouvreur.open(SITE + 'pupitre/inscription.php?' + q, timeout=15)
                    return rep.status, rep.headers.get('Location', '')
                except urllib.error.HTTPError as e:
                    return e.code, e.headers.get('Location', '')
            code, ou = suivre('confirmer=' + jeton + '&lang=en')
            verifier('un ancien lien de confirmation renvoie vers le site (?lettre=deja_confirmee)', code in (301, 302, 303) and 'lettre=deja_confirmee' in ou, (code, ou))
            code, ou = suivre('desinscrire=' + jeton + '&lang=en')
            s = phpj("echo json_encode(bd_valeur(\"SELECT statut FROM lettre_inscrits WHERE email = 'essai-http@essai.pupitre.test'\"));")
            verifier('le lien de désinscription renvoie vers le site (?lettre=desinscrite), l\'adresse est désinscrite', code in (301, 302, 303) and 'lettre=desinscrite' in ou and s == 'desinscrite', (code, ou, s))

        print('\n== export du site')
        ex = phpj("$a = export_agenda(); $avec = array_values(array_filter($a['evenements'], fn($e) => $e['lien'] !== '')); echo json_encode(['n' => count($avec), 'natures' => array_values(array_unique(array_map(fn($e) => $e['lienNature'] ?? '', $avec))), 'sans' => count(array_filter($a['evenements'], fn($e) => $e['lien'] === '' && isset($e['lienNature'])))]);")
        verifier('lienNature posé sur les concerts qui ont un lien, et seulement eux', ex['sans'] == 0 and all(n in ('billetterie', 'organisateur') for n in ex['natures']), ex)
        s = phpj("echo json_encode(export_site()['lettre'] ?? null);")
        verifier('data/site.js portera l\'adresse d\'inscription', s and s['inscription'].endswith('/pupitre/inscription.php'), s)
    finally:
        faux.terminate()
    print('\n%d contrôles passés, %d échoués' % (n_ok, len(echecs)))
    for x in echecs: print('  KO  ', x)
    return 1 if echecs else 0


if __name__ == '__main__':
    sys.exit(main())
