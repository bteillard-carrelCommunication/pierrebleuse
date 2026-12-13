#!/usr/bin/env python3
"""faux-analytics.py : un faux Google (jeton OAuth et API « Analytics Data »), pour essayer les statistiques du site (tests/analytics.py).

    python3 pupitre/tests/faux-analytics.py <port> <fichier d'état .json>

Sert, sur 127.0.0.1 :
  POST /token                                        rend un jeton (« jeton-ga-essai ») si la demande est un « jwt-bearer » dont l'assertion
                                                     a trois parties, la bonne portée et le bon émetteur ; l'assertion reçue est écrite dans
                                                     « <état>.assertion » (l'essai en vérifie la signature) ;
  POST /v1beta/properties/<numéro>:batchRunReports   rend les rapports du fichier d'état, si le jeton est le bon et le numéro « 424242 ».
Chaque requête est notée, une par ligne, dans « <état>.requetes ». Le fichier d'état est relu à chaque requête :
    { "code": 403, "message": "…", "rapports": [ {rows: […]}, … ] }      # code : un code HTTP forcé pour l'API
Rien ici n'est une donnée réelle.
"""
import base64, json, sys
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs

ETAT = sys.argv[2] if len(sys.argv) > 2 else 'etat.json'
JETON = 'jeton-ga-essai'
PROPRIETE = '424242'


def etat():
    try:
        with open(ETAT, encoding='utf-8') as f:
            return json.load(f)
    except Exception:
        return {}


def noter(ligne):
    with open(ETAT + '.requetes', 'a', encoding='utf-8') as f:
        f.write(ligne + '\n')


class Faux(BaseHTTPRequestHandler):
    def log_message(self, *a):
        pass

    def rendre(self, code, corps):
        brut = json.dumps(corps).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(brut)))
        self.end_headers()
        self.wfile.write(brut)

    def do_POST(self):
        brut = self.rfile.read(int(self.headers.get('Content-Length') or 0)).decode('utf-8', 'replace')
        if self.path == '/token':
            noter('jeton')
            q = parse_qs(brut)
            assertion = (q.get('assertion') or [''])[0]
            parties = assertion.split('.')
            try:
                revendications = json.loads(base64.urlsafe_b64decode(parties[1] + '=' * (-len(parties[1]) % 4)))
            except Exception:
                revendications = {}
            bon = ((q.get('grant_type') or [''])[0] == 'urn:ietf:params:oauth:grant-type:jwt-bearer' and len(parties) == 3
                   and revendications.get('scope') == 'https://www.googleapis.com/auth/analytics.readonly'
                   and str(revendications.get('iss', '')).endswith('.iam.gserviceaccount.com') and revendications.get('exp', 0) > revendications.get('iat', 0))
            if not bon:
                return self.rendre(400, {'error': 'invalid_grant'})
            with open(ETAT + '.assertion', 'w', encoding='utf-8') as f:
                f.write(assertion)
            return self.rendre(200, {'access_token': JETON, 'expires_in': 3600, 'token_type': 'Bearer'})
        if self.path.startswith('/v1beta/properties/') and self.path.endswith(':batchRunReports'):
            noter('rapports')
            e = etat()
            if self.headers.get('Authorization') != 'Bearer ' + JETON:
                return self.rendre(401, {'error': {'code': 401, 'status': 'UNAUTHENTICATED', 'message': 'Request had invalid authentication credentials.'}})
            if e.get('code'):
                return self.rendre(int(e['code']), {'error': {'code': int(e['code']), 'status': 'ERREUR', 'message': e.get('message', '')}})
            if self.path.split('/')[3].split(':')[0] != PROPRIETE:
                return self.rendre(403, {'error': {'code': 403, 'status': 'PERMISSION_DENIED', 'message': 'User does not have sufficient permissions for this property.'}})
            try:
                demandes = json.loads(brut).get('requests', [])
            except Exception:
                return self.rendre(400, {'error': {'code': 400, 'status': 'INVALID_ARGUMENT', 'message': 'JSON illisible'}})
            with open(ETAT + '.demande', 'w', encoding='utf-8') as f:
                json.dump(demandes, f)
            return self.rendre(200, {'reports': e.get('rapports', [])[:len(demandes)], 'kind': 'analyticsData#batchRunReports'})
        self.rendre(404, {'error': {'code': 404}})


if __name__ == '__main__':
    ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), Faux).serve_forever()
