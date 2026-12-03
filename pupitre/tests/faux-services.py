#!/usr/bin/env python3
"""faux-services.py : de faux services extérieurs, pour essayer Pupitre sans rien demander à personne.

    python3 pupitre/tests/faux-services.py <port> [<port IMAP>]

Sert, sur 127.0.0.1 :
  /metricool/…     une fausse API de Metricool : deux marques (111 « Artiste d'essai », 222 « Comptes d'essai »),
                   leurs publications Instagram et Facebook avec leurs mesures ; l'en-tête X-Mc-Auth doit valoir
                   « jeton-essai », le paramètre userId « 42 » ;
  /actualites/…    un faux flux d'actualités (RSS), tel que le rend une recherche d'actualités ;
  /pages/…         de fausses pages web citées par le flux ;
  /flux/rss.xml    un flux RSS avec ETag (la relecture conditionnelle reçoit 304), /flux/atom.xml un flux Atom,
  /pages/rubrique.html une page surveillée (un lien nouveau citant l'artiste à partir du second passage),
  /pages/attendu.html une adresse annoncée (404 trois fois, puis l'article) : les sources suivies de la veille.
Et, si un second port est donné, une fausse boîte aux lettres IMAP (sans chiffrement) : une réponse, un message
d'absence et un rejet ; identifiant « essai », mot de passe « secret ».

Les essais (tests/nouveautes.py) le lancent eux-mêmes et l'arrêtent. Rien ici n'est une donnée réelle.
"""
import datetime, json, re, socketserver, sys, threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlparse, parse_qs

AUJ = datetime.datetime.now().replace(microsecond=0)


def jour(n, heure=18):
    return (AUJ - datetime.timedelta(days=n)).replace(hour=heure, minute=0, second=0)


MARQUES = [
    {'id': 111, 'userId': 42, 'label': 'Artiste d\'essai', 'instagram': 'artiste.essai', 'facebook': 'Artiste Essai', 'linkedinCompany': None},
    {'id': 222, 'userId': 42, 'label': 'Comptes d\'essai', 'instagram': 'compte.test', 'facebook': None},
]
INSTAGRAM = {
    '111': [
        {'postId': 'ig-1', 'type': 'FEED_IMAGE', 'publishedAt': {'dateTime': jour(3).isoformat(), 'timezone': 'Europe/Paris'}, 'url': 'https://www.instagram.com/p/ig-1/',
         'content': 'Tonight in Madrid with the Orquesta Nacional: Ravel and Debussy. #essai', 'imageUrl': 'https://example.com/ig-1.jpg',
         'likes': 420, 'comments': 31, 'shares': 12, 'saved': 9, 'interactions': 472, 'engagement': 6.21, 'reach': 7600, 'impressionsTotal': 9100, 'views': 0},
        {'postId': 'ig-2', 'type': 'CAROUSEL_ALBUM', 'publishedAt': {'dateTime': jour(12).isoformat(), 'timezone': 'Europe/Paris'}, 'url': 'https://www.instagram.com/p/ig-2/',
         'content': 'Rehearsal week. Photos from the hall.', 'imageUrl': 'https://example.com/ig-2.jpg',
         'likes': 150, 'comments': 6, 'shares': 2, 'saved': 4, 'interactions': 162, 'engagement': 2.4, 'reach': 4100, 'impressionsTotal': 5200},
        {'postId': 'ig-3', 'type': 'FEED_IMAGE', 'publishedAt': {'dateTime': jour(25).isoformat(), 'timezone': 'Europe/Paris'}, 'url': 'https://www.instagram.com/p/ig-3/',
         'content': 'A new review in the press.', 'likes': 90, 'comments': 2, 'shares': 0, 'saved': 1, 'interactions': 93, 'engagement': 1.6, 'reach': 3000, 'impressionsTotal': 3600},
    ],
    '222': [
        {'postId': 'ig-test-1', 'type': 'FEED_IMAGE', 'publishedAt': {'dateTime': jour(1).isoformat(), 'timezone': 'Europe/Paris'}, 'url': 'https://www.instagram.com/p/ig-test-1/',
         'content': 'Publication de test.', 'likes': 1, 'comments': 0, 'shares': 0, 'saved': 0, 'interactions': 1, 'engagement': 0.1, 'reach': 12, 'impressionsTotal': 14},
    ],
}
FACEBOOK = {
    '111': [
        {'postId': 'fb-1', 'created': {'dateTime': jour(3, 19).isoformat(), 'timezone': 'Europe/Paris'}, 'timestamp': int(jour(3, 19).timestamp()), 'link': 'https://www.facebook.com/essai/posts/fb-1',
         'text': 'Ce soir à Madrid.', 'picture': 'https://example.com/fb-1.jpg', 'reactions': 64, 'comments': 5, 'shares': 7, 'impressions': 2400, 'impressionsUnique': 1900, 'clicks': 40, 'engagement': 3.1},
    ],
    '222': [],
}
REELS = {'111': [{'reelId': 'reel-1', 'publishedAt': {'dateTime': jour(7).isoformat(), 'timezone': 'Europe/Paris'}, 'url': 'https://www.instagram.com/reel/reel-1/', 'content': 'Backstage, thirty seconds.',
                  'likes': 800, 'comments': 44, 'shares': 60, 'saved': 21, 'interactions': 925, 'engagement': 9.8, 'reach': 12000, 'views': 15400}], '222': []}

RSS = '''<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0"><channel><title>"Pierre Bleuse" - Actualités</title>
<item><title>Pierre Bleuse triomphe à Madrid - Le Journal d'essai</title><link>http://127.0.0.1:%(port)d/pages/critique-madrid.html</link><guid isPermaLink="false">essai-1</guid>
<pubDate>%(d1)s</pubDate><description>&lt;a href="x"&gt;Pierre Bleuse triomphe à Madrid&lt;/a&gt;&amp;nbsp;&lt;font color="#6f6f6f"&gt;Le Journal d'essai&lt;/font&gt;</description><source url="https://journal.essai.test">Le Journal d'essai</source></item>
<item><title>Saison 2027 : les chefs invités - Gazette d'essai</title><link>http://127.0.0.1:%(port)d/pages/saison-2027.html</link><guid isPermaLink="false">essai-2</guid>
<pubDate>%(d2)s</pubDate><description>Annonce de saison</description><source url="https://gazette.essai.test">Gazette d'essai</source></item>
</channel></rss>'''
PAGES = {
    'critique-madrid.html': '<html lang="fr"><head><title>Pierre Bleuse triomphe à Madrid</title><meta property="og:site_name" content="Le Journal d\'essai"><meta name="description" content="Compte rendu du concert de Madrid."></head>'
                            '<body><article><h1>Pierre Bleuse triomphe à Madrid</h1><p>Sous la baguette de Pierre Bleuse, l\'orchestre a donné un Ravel d\'une rare clarté.</p></article></body></html>',
    'saison-2027.html': '<html lang="fr"><head><title>Saison 2027 : les chefs invités</title></head><body><p>Parmi les chefs invités de la saison : Pierre Bleuse, pour deux programmes.</p></body></html>',
}


class Web(BaseHTTPRequestHandler):
    def log_message(self, *a):
        pass

    def rendre(self, code, corps, genre='application/json'):
        if not isinstance(corps, (bytes, str)):
            corps = json.dumps(corps)
        if isinstance(corps, str):
            corps = corps.encode()
        self.send_response(code)
        self.send_header('Content-Type', genre + '; charset=utf-8')
        self.send_header('Content-Length', str(len(corps)))
        self.end_headers()
        self.wfile.write(corps)

    def recherche(self, texte):
        src = 'https://exemple.test/evenement?utm_source=essai&id=42'
        if "Fiche d'un album" in texte:
            r = {'champs': {
                'maison': {'valeur': 'Label d\'essai', 'source': src, 'confiance': 'haute'},
                'annee': {'valeur': '2026', 'source': src, 'confiance': 'haute'},
                'descriptif': {'valeur': 'A recording of works by Ravel.', 'source': src, 'confiance': 'moyenne'},
                'oeuvres': {'valeur': ['Maurice Ravel : La Valse', 'Maurice Ravel : Boléro'], 'source': src, 'confiance': 'haute'},
                'ensemble': {'valeur': 'Ne doit pas être proposé car déjà renseigné', 'source': src, 'confiance': 'haute'},
                'compositeurs': {'valeur': ['Maurice Ravel'], 'source': '', 'confiance': 'haute'},
                'interpretes': {'valeur': ['Quelqu\'un'], 'source': src, 'confiance': 'faible'}},
                'liens': [{'nature': 'ecoute', 'nom': 'Spotify', 'url': 'https://open.spotify.com/album/essai?utm_medium=x', 'source': src, 'confiance': 'haute'},
                          {'nature': 'commande', 'nom': 'Boutique', 'url': 'https://boutique.exemple.test/essai', 'source': src, 'confiance': 'moyenne'}],
                'remarques': 'Réponse du faux service.'}
        else:
            date = re.search(r'"date": "(\d{4}-\d{2}-\d{2})"', texte)
            r = {'champs': {
                'salle': {'valeur': 'Salle d\'essai', 'source': src, 'confiance': 'haute'},
                'ville': {'valeur': 'Villeessai', 'source': src, 'confiance': 'haute'},
                'pays': {'valeur': 'France', 'source': src, 'confiance': 'moyenne'},
                'lien_billetterie': {'valeur': 'https://billetterie.exemple.test/e/42?utm_campaign=essai', 'source': src, 'confiance': 'haute'},
                'description': {'valeur': 'An evening of works by Debussy and Ravel.', 'source': src, 'confiance': 'moyenne'},
                'ensemble': {'valeur': 'Ne doit pas être proposé car déjà renseigné', 'source': src, 'confiance': 'haute'},
                'mentions': {'valeur': 'Sans source : à écarter', 'source': '', 'confiance': 'haute'},
                'page_organisateur': {'valeur': 'https://organisateur.exemple.test/', 'source': src, 'confiance': 'faible'}},
                'heures': [{'date': date.group(1) if date else '2030-01-01', 'heure': '20h30', 'source': src, 'confiance': 'haute'}],
                'programme': [{'compositeur': 'Claude Debussy', 'oeuvre': 'La Mer', 'source': src, 'confiance': 'haute'}, {'compositeur': 'Maurice Ravel', 'oeuvre': 'Daphnis et Chloé, suite n° 2', 'source': src, 'confiance': 'haute'}],
                'participants': [{'nom': 'Pierre Bleuse', 'role': 'conductor', 'source': src, 'confiance': 'haute'}, {'nom': 'Soliste d\'essai', 'role': 'piano', 'source': src, 'confiance': 'haute'}],
                'remarques': 'Réponse du faux service.'}
        texte_reponse = 'Voici ce que j\'ai lu.\n```json\n' + json.dumps(r, ensure_ascii=False) + '\n```'
        return {'id': 'msg_essai', 'type': 'message', 'role': 'assistant', 'model': 'faux', 'stop_reason': 'end_turn',
                'usage': {'input_tokens': 900, 'output_tokens': 300, 'server_tool_use': {'web_search_requests': 2}},
                'content': [{'type': 'text', 'text': texte_reponse, 'citations': [{'url': 'https://exemple.test/evenement', 'title': 'Page d\'essai'}]}]}

    def do_POST(self):
        # une fausse API de l'IA : la réponse arrive en flux, comme la vraie, et suit le schéma demandé
        u = urlparse(self.path)
        corps = json.loads(self.rfile.read(int(self.headers.get('Content-Length') or 0)) or b'{}')
        if u.path != '/anthropic/v1/messages':
            return self.rendre(404, {'type': 'error', 'error': {'type': 'not_found_error'}})
        if self.headers.get('x-api-key') != 'cle-essai':
            return self.rendre(401, {'type': 'error', 'error': {'type': 'authentication_error', 'message': 'invalid x-api-key'}})
        blocs = corps.get('messages', [{}])[0].get('content', [])
        if isinstance(blocs, str):
            blocs = [{'type': 'text', 'text': blocs}]
        texte = ' '.join(b.get('text', '') for b in blocs if b.get('type') == 'text')
        if corps.get('tools'):
            # la recherche sur le web (ia_chercher) : réponse complète, non diffusée, qui finit par un bloc JSON ; les cas piégés y sont : ils doivent être écartés
            return self.rendre(200, self.recherche(texte))
        champs = corps.get('output_config', {}).get('format', {}).get('schema', {}).get('properties', {})
        if 'analyses' in champs:
            # le ton d'un article (inclus/ton.php) : une analyse par clé reçue, d'après un mot du titre ; plus une clé
            # que personne n'a demandée, que Pupitre doit ignorer
            analyses = []
            for cle, titre in re.findall(r'"cle": "(\d+)",\s*"titre": "([^"]*)"', texte):
                bas = titre.lower()
                ton = 'positif' if re.search(r'superb|triumph|magnifi', bas) else ('negatif' if re.search(r'disappoint|décev|fails', bas) else 'neutre')
                analyses.append({'cle': cle, 'ton': ton, 'confiance': 'haute' if ton != 'neutre' else 'faible', 'raison': 'Réponse du faux service : ' + ton + '.'})
            analyses.append({'cle': '99999999', 'ton': 'negatif', 'confiance': 'haute', 'raison': 'Clé jamais demandée.'})
            reponse = {'analyses': analyses}
        elif 'alt' in champs:
            if not any(b.get('type') == 'image' and b.get('source', {}).get('type') == 'base64' and b['source'].get('data') for b in blocs):
                return self.rendre(400, {'type': 'error', 'error': {'type': 'invalid_request_error', 'message': 'image attendue'}})
            reponse = {'alt': 'A conductor on the podium, arms raised, seen from the orchestra', 'position': [42, 30], 'mobile': [55, 28], 'remarque': 'Réponse du faux service.'}
        else:
            titre = re.search(r'"titre": "([^"]+)"', texte)
            reseau = re.search(r'Réseau : (.+)', texte)
            depart = re.search(r'<<<\n(.*?)\n>>>', texte, re.S)
            if depart:      # un texte de départ : le faux service l'« adapte » en nommant le réseau
                reponse = {'texte': '%s (adapted for %s) #essai' % (depart.group(1).strip()[:200], reseau.group(1).strip() if reseau else '?'), 'remarques': 'Réponse du faux service.'}
            else:
                modele = re.search(r'## Modèle de publication : (.+)', corps.get('system', ''))          # le modèle de la publication a bien atteint la consigne
                presse = ' [presse]' if ('Ce que la presse a dit de ce concert' in texte and 'A superb evening' in texte) else ''           # les extraits vérifiés d'un retour sur concert sont fournis
                reponse = {'texte': 'On stage soon: %s. #essai%s%s' % (titre.group(1) if titre else 'a concert', ' [modèle : %s]' % modele.group(1).strip() if modele else '', presse), 'remarques': 'Réponse du faux service.'}
        evenements = [
            ('message_start', {'type': 'message_start', 'message': {'model': corps.get('model', 'faux'), 'usage': {'input_tokens': 120}}}),
            ('content_block_start', {'type': 'content_block_start', 'index': 0, 'content_block': {'type': 'text', 'text': ''}}),
            ('content_block_delta', {'type': 'content_block_delta', 'index': 0, 'delta': {'type': 'text_delta', 'text': json.dumps(reponse)}}),
            ('content_block_stop', {'type': 'content_block_stop', 'index': 0}),
            ('message_delta', {'type': 'message_delta', 'delta': {'stop_reason': 'end_turn'}, 'usage': {'output_tokens': 40}}),
            ('message_stop', {'type': 'message_stop'}),
        ]
        self.rendre(200, ''.join('event: %s\ndata: %s\n\n' % (n, json.dumps(d)) for n, d in evenements), 'text/event-stream')

    def do_GET(self):
        u = urlparse(self.path)
        q = {k: v[0] for k, v in parse_qs(u.query).items()}
        if u.path.startswith('/metricool/'):
            if self.headers.get('X-Mc-Auth') != 'jeton-essai' or q.get('userId') != '42':
                return self.rendre(401, {'error': 'unauthorized'})
            chemin = u.path[len('/metricool'):]
            if chemin == '/admin/simpleProfiles':
                return self.rendre(200, MARQUES)
            marque = q.get('blogId', '')
            if chemin == '/v2/analytics/posts/instagram':
                return self.rendre(200, {'data': INSTAGRAM.get(marque, [])})
            if chemin == '/v2/analytics/reels/instagram':
                return self.rendre(200, {'data': REELS.get(marque, [])})
            if chemin == '/v2/analytics/posts/facebook':
                return self.rendre(200, {'data': FACEBOOK.get(marque, [])})
            return self.rendre(404, {'error': 'not connected'})
        if u.path.startswith('/actualites/'):
            fmt = '%a, %d %b %Y %H:%M:%S GMT'
            return self.rendre(200, RSS % {'port': self.server.server_address[1], 'd1': jour(2).strftime(fmt), 'd2': jour(5).strftime(fmt)}, 'application/rss+xml')
        # ---- sources suivies de la veille (inclus/veille_sources.php) ----
        port = self.server.server_address[1]
        fmt = '%a, %d %b %Y %H:%M:%S GMT'
        if u.path == '/flux/rss.xml':
            # un flux RSS avec un ETag : la seconde lecture conditionnelle reçoit 304
            if self.headers.get('If-None-Match') == '"essai-rss-1"':
                self.send_response(304); self.end_headers(); return
            corps = (RSS % {'port': port, 'd1': jour(2).strftime(fmt), 'd2': jour(5).strftime(fmt)}).encode()
            self.send_response(200); self.send_header('Content-Type', 'application/rss+xml; charset=utf-8'); self.send_header('ETag', '"essai-rss-1"'); self.send_header('Content-Length', str(len(corps))); self.end_headers(); self.wfile.write(corps); return
        if u.path == '/flux/atom.xml':
            return self.rendre(200, ATOM % {'port': port, 'd1': jour(1).strftime('%Y-%m-%dT%H:%M:%SZ'), 'd2': jour(9).strftime('%Y-%m-%dT%H:%M:%SZ')}, 'application/atom+xml')
        if u.path == '/pages/rubrique.html':
            # une page surveillée : au second passage, un lien nouveau qui cite l'artiste
            COMPTEURS['rubrique'] = COMPTEURS.get('rubrique', 0) + 1
            return self.rendre(200, RUBRIQUE % {'nouveau': NOUVEAU_LIEN if COMPTEURS['rubrique'] >= 2 else ''}, 'text/html')
        if u.path == '/pages/attendu.html':
            # une adresse annoncée : absente trois fois (la découverte, puis deux relevés), puis l'article paraît
            COMPTEURS['attendu'] = COMPTEURS.get('attendu', 0) + 1
            if COMPTEURS['attendu'] <= 3:
                return self.rendre(404, '<!doctype html><title>Page introuvable</title><p>404', 'text/html')
            return self.rendre(200, PAGES_SOURCES['attendu.html'], 'text/html')
        if u.path.startswith('/pages/') and u.path[7:] in PAGES_SOURCES:
            return self.rendre(200, PAGES_SOURCES[u.path[7:]], 'text/html')
        if u.path.startswith('/pages/') and u.path[7:] in PAGES:
            return self.rendre(200, PAGES[u.path[7:]], 'text/html')
        self.rendre(404, 'introuvable', 'text/plain')


# ---------- sources suivies de la veille : un flux Atom, une page surveillée, une adresse annoncée ----------
COMPTEURS = {}
ATOM = '''<?xml version="1.0" encoding="utf-8"?>
<feed xmlns="http://www.w3.org/2005/Atom"><title>Salle d'essai</title><id>tag:essai,2026:salle</id><updated>%(d1)s</updated>
<entry><title>Pierre Bleuse dirige la Symphonie fantastique</title><link rel="alternate" href="http://127.0.0.1:%(port)d/pages/atom-1.html"/><id>tag:essai,2026:atom-1</id><updated>%(d1)s</updated><summary>Un concert d'essai, salle comble.</summary><author><name>Rédaction</name></author></entry>
<entry><title>Saison 2027 : la programmation</title><link href="http://127.0.0.1:%(port)d/pages/atom-2.html"/><id>tag:essai,2026:atom-2</id><updated>%(d2)s</updated><summary>Rien sur l'artiste ici.</summary></entry>
</feed>'''
RUBRIQUE = '''<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Musique · Journal d'essai</title></head><body>
<h1>Musique</h1><ul><li><a href="/pages/critique-madrid.html">Critique : une soirée à Madrid</a></li><li><a href="/pages/autre.html">Un autre article, sans rapport</a></li><li><a href="#haut">Haut de page</a></li><li><a href="mailto:redaction@essai.test">Écrire</a></li>%(nouveau)s</ul></body></html>'''
NOUVEAU_LIEN = '<li><a href="nouveau-bleuse.html">Entretien : Pierre Bleuse à Göteborg</a></li>'


def article_essai(titre, texte):
    return ('<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>%s · Journal d\'essai</title><meta property="og:site_name" content="Journal d\'essai">'
            '<meta property="article:published_time" content="%s"><meta name="description" content="%s"></head><body><article><h1>%s</h1>%s</article></body></html>'
            % (titre, jour(0).strftime('%Y-%m-%d'), texte[:120], titre, ''.join('<p>%s</p>' % texte for _ in range(6))))


PAGES_SOURCES = {
    'nouveau-bleuse.html': article_essai('Entretien : Pierre Bleuse à Göteborg', 'Le chef Pierre Bleuse fait ses débuts à Göteborg avec la Cinquième de Mahler : rencontre avant la première répétition, dans une salle encore vide.'),
    'autre.html': article_essai('Un autre article, sans rapport', 'Une chronique qui ne parle pas de l\'artiste suivi par la veille, mais de tout autre chose, longuement, pour faire une vraie page.'),
    'atom-1.html': article_essai('Pierre Bleuse dirige la Symphonie fantastique', 'Compte rendu d\'essai du concert, avec un orchestre d\'essai et un public d\'essai, dans une salle d\'essai.'),
    'atom-2.html': article_essai('Saison 2027 : la programmation', 'La saison prochaine en détail, sans l\'artiste.'),
    'attendu.html': article_essai('Pierre Bleuse, portrait d\'un chef', 'L\'article attendu, enfin paru : un long portrait du chef Pierre Bleuse, de l\'Ensemble intercontemporain à Odense, qui compte largement plus de quatre cents caractères pour passer pour une vraie page et non pour une page vide.'),
}


# ---------- une fausse boîte IMAP : juste ce que Pupitre lui demande ----------
def message(de, sujet, corps, n, extra=''):
    date = jour(n).strftime('%a, %d %b %Y %H:%M:%S +0100')
    return ('From: %s\r\nTo: contact@essai.pupitre.test\r\nSubject: %s\r\nDate: %s\r\nMessage-ID: <essai-%d@faux.test>\r\n%sMIME-Version: 1.0\r\nContent-Type: text/plain; charset=utf-8\r\n'
            'Content-Transfer-Encoding: 8bit\r\n\r\n%s\r\n' % (de, sujet, date, n, extra, corps)).encode()


BOITE = {
    1: message('"Camille Essai" <com@essai.pupitre.test>', 'Re: Photos and videos: Concert d\'essai', 'Bonjour,\r\nVoici les photos, merci !\r\nCamille', 1, 'In-Reply-To: <x@y>\r\n'),
    2: message('Service presse <presse@essai.pupitre.test>', '=?UTF-8?B?UsOpcG9uc2UgYXV0b21hdGlxdWUgOiBhYnNlbnQ=?=', 'Je suis absent jusqu\'au 12.', 2, 'Auto-Submitted: auto-replied\r\n'),
    3: message('Mail Delivery System <MAILER-DAEMON@essai.pupitre.test>', 'Undelivered Mail Returned to Sender', 'The mail could not be delivered to inconnu@essai.pupitre.test: user unknown.', 3),
}


class Imap(socketserver.StreamRequestHandler):
    def handle(self):
        self.wfile.write(b'* OK faux IMAP pret\r\n')
        connecte = False
        while True:
            ligne = self.rfile.readline()
            if not ligne:
                return
            morceaux = ligne.decode('utf-8', 'replace').strip().split(' ', 2)
            if len(morceaux) < 2:
                continue
            tag, commande = morceaux[0], morceaux[1].upper()
            reste = morceaux[2] if len(morceaux) > 2 else ''
            if commande == 'UID' and reste:
                commande = 'UID ' + reste.split(' ', 1)[0].upper()
                reste = reste.split(' ', 1)[1] if ' ' in reste else ''
            if commande == 'LOGIN':
                connecte = reste.replace('"', '') == 'essai secret'
                self.wfile.write(('%s %s\r\n' % (tag, 'OK LOGIN fait' if connecte else 'NO identifiants refuses')).encode())
            elif commande == 'LOGOUT':
                self.wfile.write(('* BYE\r\n%s OK\r\n' % tag).encode())
                return
            elif not connecte:
                self.wfile.write(('%s NO pas connecte\r\n' % tag).encode())
            elif commande in ('SELECT', 'EXAMINE'):
                self.wfile.write(('* %d EXISTS\r\n* OK [UIDVALIDITY 1] ok\r\n%s OK [READ-ONLY] fait\r\n' % (len(BOITE), tag)).encode())
            elif commande == 'UID SEARCH':
                self.wfile.write(('* SEARCH %s\r\n%s OK fait\r\n' % (' '.join(str(u) for u in sorted(BOITE)), tag)).encode())
            elif commande == 'UID FETCH':
                uid = int(reste.split(' ', 1)[0])
                if uid in BOITE:
                    brut = BOITE[uid]
                    self.wfile.write(('* %d FETCH (UID %d BODY[] {%d}\r\n' % (uid, uid, len(brut))).encode() + brut + b')\r\n')
                self.wfile.write(('%s OK fait\r\n' % tag).encode())
            else:
                self.wfile.write(('%s OK\r\n' % tag).encode())


class ServeurImap(socketserver.ThreadingMixIn, socketserver.TCPServer):
    allow_reuse_address = True
    daemon_threads = True


if __name__ == '__main__':
    port = int(sys.argv[1]) if len(sys.argv) > 1 else 8798
    if len(sys.argv) > 2:
        imap = ServeurImap(('127.0.0.1', int(sys.argv[2])), Imap)
        threading.Thread(target=imap.serve_forever, daemon=True).start()
    web = ThreadingHTTPServer(('127.0.0.1', port), Web)
    print('faux services sur le port %d' % port, flush=True)
    web.serve_forever()
