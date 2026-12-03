#!/usr/bin/env python3
"""faux-metricool.py : une fausse API de Metricool, pilotable, pour essayer le contrôle de parution des publications (tests/controle.py).

    python3 pupitre/tests/faux-metricool.py <port> <fichier d'état .json>

Sert, sur 127.0.0.1, sous /metricool/ (l'en-tête X-Mc-Auth doit valoir « jeton-essai », le paramètre userId « 42 », sinon 401) :
  /admin/simpleProfiles           les marques (111 « Artiste d'essai », 222 « Comptes d'essai ») ;
  /v2/scheduler/posts             le calendrier : les posts programmés dont la date tombe entre start et end (lues dans le fuseau « timezone ») ;
  /v2/scheduler/posts/<id>        un post programmé, ou 404 ;
  /v2/analytics/posts/<réseau>    les publications déjà parues d'un réseau (instagram, facebook, linkedin), et /v2/analytics/reels/<réseau> ;
et journalise chaque requête reçue, une par ligne, dans « <fichier d'état>.requetes » (l'essai y compte les appels).

Le fichier d'état est relu à chaque requête : l'essai le réécrit pour changer de scénario sans redémarrer le serveur.
    {
      "marque": "111",
      "programmes": [ {ScheduledPost}, … ],          # id, publicationDate {dateTime, timezone}, text, providers [{network, id, status, publicUrl, detailedStatus}]
      "comptes":    { "instagram": [ {post analytics}, … ], "facebook": […], "linkedin": […] },
      "reels":      { "instagram": […] },
      "codes":      { "programmes": 429, "programme": 500, "comptes": 401, "comptes:linkedin": 404 },   # codes HTTP forcés
      "forme":      "enveloppe" | "liste",           # le calendrier rendu dans {data: […]}, ou en liste nue
      "latence":    3                                # secondes d'attente avant chaque réponse (sauf la liste des marques)
    }
Rien ici n'est une donnée réelle.
"""
import datetime, json, re, sys, threading, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlparse, parse_qs
from zoneinfo import ZoneInfo

ETAT = sys.argv[2] if len(sys.argv) > 2 else 'etat.json'
JETON = 'jeton-essai'
CREES = []          # les posts créés par POST /v2/scheduler/posts (aussi écrits dans <état>.crees, pour l'essai)
MARQUES = [
    {'id': 111, 'userId': 42, 'label': "Artiste d'essai", 'instagram': 'artiste.essai', 'facebook': 'Artiste Essai', 'linkedinCompany': 'artiste-essai'},
    {'id': 222, 'userId': 42, 'label': "Comptes d'essai", 'instagram': 'compte.test'},
]
VERROU = threading.Lock()


def etat():
    try:
        with open(ETAT, encoding='utf-8') as f:
            return json.load(f)
    except (OSError, ValueError):
        return {}


def instant(valeur, fuseau):
    """Un « 2026-12-04T10:00:00 » lu dans un fuseau : un instant (datetime avec fuseau)."""
    d = datetime.datetime.fromisoformat(valeur)
    return d if d.tzinfo else d.replace(tzinfo=ZoneInfo(fuseau))


def dans(post_date, debut, fin, fuseau):
    """La date d'un post ({dateTime, timezone}, ou une chaîne) tombe-t-elle entre debut et fin (lues dans le fuseau demandé) ?"""
    if isinstance(post_date, dict):
        quand = instant(post_date.get('dateTime'), post_date.get('timezone') or fuseau)
    else:
        quand = instant(str(post_date), fuseau)
    return instant(debut, fuseau) <= quand <= instant(fin, fuseau)


class Web(BaseHTTPRequestHandler):
    def log_message(self, *a):
        pass

    def rendre(self, code, corps):
        octets = json.dumps(corps, ensure_ascii=False).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json; charset=utf-8')
        self.send_header('Content-Length', str(len(octets)))
        self.end_headers()
        self.wfile.write(octets)

    def noter(self, u, q):
        with VERROU:
            with open(ETAT + '.requetes', 'a', encoding='utf-8') as f:
                f.write(u.path + ' ' + '&'.join('%s=%s' % (k, v) for k, v in sorted(q.items()) if k not in ('userId',)) + '\n')

    def do_GET(self):
        u = urlparse(self.path)
        q = {k: v[0] for k, v in parse_qs(u.query).items()}
        self.noter(u, q)
        e = etat()
        if self.headers.get('X-Mc-Auth') != JETON or q.get('userId') != '42':
            return self.rendre(401, {'error': 'unauthorized'})
        if not u.path.startswith('/metricool/'):
            return self.rendre(404, {'error': 'not found'})
        chemin = u.path[len('/metricool'):]
        codes = e.get('codes', {})
        fuseau = q.get('timezone') or 'Europe/Paris'
        if chemin == '/admin/simpleProfiles':
            return self.rendre(200, MARQUES)
        if e.get('latence'):
            time.sleep(float(e['latence']))
        if chemin == '/v2/scheduler/posts':
            if codes.get('programmes', 200) != 200:
                return self.rendre(codes['programmes'], {'error': 'forcé'})
            liste = [p for p in e.get('programmes', []) if dans(p.get('publicationDate'), q['start'], q['end'], fuseau)] if 'start' in q and 'end' in q else []
            return self.rendre(200, liste if e.get('forme') == 'liste' else {'metadata': {}, 'page': {}, 'data': liste})
        if chemin.startswith('/v2/scheduler/posts/'):
            if codes.get('programme', 200) != 200:
                return self.rendre(codes['programme'], {'error': 'forcé'})
            for p in e.get('programmes', []):
                if str(p.get('id')) == chemin.rsplit('/', 1)[1]:
                    return self.rendre(200, {'data': p})
            return self.rendre(404, {'error': 'post introuvable'})
        for genre, cle in (('/v2/analytics/posts/', 'comptes'), ('/v2/analytics/reels/', 'reels')):
            if chemin.startswith(genre):
                reseau = chemin[len(genre):]
                code = codes.get('comptes:' + reseau) or codes.get('comptes') or 200
                if code != 200:
                    return self.rendre(code, {'error': 'forcé'})
                if reseau not in e.get(cle, {}) and cle == 'comptes':
                    return self.rendre(404, {'error': 'réseau non connecté'})
                posts = [p for p in e.get(cle, {}).get(reseau, []) if dans(p.get('publishedAt') or p.get('created'), q.get('from', '1970-01-01T00:00:00'), q.get('to', '2999-01-01T00:00:00'), fuseau)]
                return self.rendre(200, {'data': posts})
        if chemin == '/v2/analytics/timelines':
            # mesures d'un compte : une série par appel ; les valeurs viennent de l'état (« mesures » : réseau → mesure → [n, …]),
            # un jour par valeur en finissant aujourd'hui. Réseau absent de l'état : non connecté (404).
            reseau, mesure = q.get('network', ''), q.get('metric', '')
            if codes.get('mesures', 200) != 200:
                return self.rendre(codes['mesures'], {'error': 'forcé'})
            if reseau not in e.get('mesures', {}):
                return self.rendre(404, {'error': 'réseau non connecté'})
            valeurs = e['mesures'][reseau].get(mesure)
            if valeurs is None:
                return self.rendre(200, {'data': []})
            jour = datetime.date.today() - datetime.timedelta(days=len(valeurs) - 1)
            points = [{'dateTime': '%sT00:00:00+01:00' % (jour + datetime.timedelta(days=i)).isoformat(), e.get('cle_valeur', 'value'): v} for i, v in enumerate(valeurs)]
            return self.rendre(200, {'data': [{'metric': mesure, 'values': points}]})
        self.rendre(404, {'error': 'inconnu'})

    def do_POST(self):
        u = urlparse(self.path)
        q = {k: v[0] for k, v in parse_qs(u.query).items()}
        self.noter(u, q)
        e = etat()
        if self.headers.get('X-Mc-Auth') != JETON or q.get('userId') != '42':
            return self.rendre(401, {'error': 'unauthorized'})
        corps = self.rfile.read(int(self.headers.get('Content-Length') or 0)).decode('utf-8')
        if u.path != '/metricool/v2/scheduler/posts':
            return self.rendre(404, {'error': 'inconnu'})
        code = e.get('codes', {}).get('creer', 200)
        if code != 200:
            return self.rendre(code, {'message': e.get('message_refus', 'refus forcé')})
        try:
            demande = json.loads(corps)
        except ValueError:
            return self.rendre(400, {'message': 'corps illisible'})
        if not demande.get('providers') or 'publicationDate' not in demande:
            return self.rendre(400, {'message': 'providers and publicationDate are required'})
        CREES.append(dict(demande, id=9000 + len(CREES) + 1, blogId=q.get('blogId')))
        with open(ETAT + '.crees', 'w', encoding='utf-8') as f:
            json.dump(CREES, f, ensure_ascii=False)
        forme = e.get('forme_creation', 'data')
        cree = {'id': CREES[-1]['id'], 'text': demande.get('text', '')}
        return self.rendre(200, {'data': cree} if forme == 'data' else (cree if forme == 'nue' else {'ok': True}))

    def do_DELETE(self):
        u = urlparse(self.path)
        q = {k: v[0] for k, v in parse_qs(u.query).items()}
        self.noter(u, q)
        if self.headers.get('X-Mc-Auth') != JETON or q.get('userId') != '42':
            return self.rendre(401, {'error': 'unauthorized'})
        m = re.match(r'^/metricool/v2/scheduler/posts/(\d+)$', u.path)
        if not m:
            return self.rendre(404, {'error': 'inconnu'})
        for p in list(CREES):
            if p['id'] == int(m.group(1)):
                CREES.remove(p)
                with open(ETAT + '.crees', 'w', encoding='utf-8') as f:
                    json.dump(CREES, f, ensure_ascii=False)
                return self.rendre(200, {'data': {'deleted': True}})
        return self.rendre(404, {'message': 'post introuvable'})


if __name__ == '__main__':
    ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), Web).serve_forever()
