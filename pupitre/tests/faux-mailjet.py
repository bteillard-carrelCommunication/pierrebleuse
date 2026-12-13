#!/usr/bin/env python3
"""faux-mailjet.py : une fausse API de campagnes de Mailjet, pour essayer l'envoi d'une lettre sans rien envoyer.

    python3 pupitre/tests/faux-mailjet.py <port> <fichier d'état>

Sert, sur 127.0.0.1, ce qu'emploie inclus/mailjet_campagne.php : les listes de contacts, la création d'un brouillon de
campagne, son contenu, l'essai, la programmation, l'annulation, l'envoi, l'état ; et ce qu'emploie inclus/lettre.php : l'entrée
et la sortie d'une adresse dans une liste (« managecontact », notées dans <fichier d'état>.contacts). Authentification Basic « cle-essai:secret-essai ».
L'état (brouillons créés, contenus, essais) est écrit dans <fichier d'état> à chaque changement : l'essai le relit.
<fichier d'état>.consignes (JSON, facultatif) force un refus : {"refus": {"creer": 400, "envoyer": 400}, "message": "…"}.
"""
import base64, json, re, sys
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import urlparse

ETAT = sys.argv[2] if len(sys.argv) > 2 else 'mailjet.json'
ATTENDU = 'Basic ' + base64.b64encode(b'cle-essai:secret-essai').decode()
LISTES = [{'ID': 501, 'Name': 'Liste de test', 'SubscriberCount': 3, 'IsDeleted': False}, {'ID': 900, 'Name': 'Abonnés', 'SubscriberCount': 1240, 'IsDeleted': False},
          {'ID': 777, 'Name': 'Ancienne', 'SubscriberCount': 9, 'IsDeleted': True}]
BROUILLONS = {}


def consignes():
    try:
        with open(ETAT + '.consignes', encoding='utf-8') as f:
            return json.load(f)
    except (OSError, ValueError):
        return {}


def ecrire():
    with open(ETAT, 'w', encoding='utf-8') as f:
        json.dump(BROUILLONS, f, ensure_ascii=False)


class Web(BaseHTTPRequestHandler):
    def log_message(self, *a):
        pass

    def rendre(self, code, corps=None):
        octets = b'' if corps is None else json.dumps(corps, ensure_ascii=False).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json; charset=utf-8')
        self.send_header('Content-Length', str(len(octets)))
        self.end_headers()
        self.wfile.write(octets)

    def traiter(self, methode):
        if self.headers.get('Authorization') != ATTENDU:
            return self.rendre(401, {'ErrorMessage': 'API key authentication/authorization failure.'})
        chemin = urlparse(self.path).path
        corps = {}
        n = int(self.headers.get('Content-Length') or 0)
        if n:
            try:
                corps = json.loads(self.rfile.read(n).decode('utf-8'))
            except ValueError:
                return self.rendre(400, {'ErrorMessage': 'Invalid json input'})
        c = consignes()
        refus = c.get('refus', {})
        dire = lambda quoi: self.rendre(refus[quoi], {'ErrorMessage': c.get('message', 'refus forcé')})
        if methode == 'GET' and chemin == '/v3/REST/contactslist':
            return self.rendre(200, {'Count': len(LISTES), 'Data': LISTES, 'Total': len(LISTES)})
        mc = re.match(r'^/v3/REST/contactslist/(\d+)/managecontact$', chemin)
        if methode == 'POST' and mc:
            try:
                with open(ETAT + '.contacts', encoding='utf-8') as f:
                    gestes = json.load(f)
            except (OSError, ValueError):
                gestes = []
            gestes.append({'liste': mc.group(1), 'email': corps.get('Email'), 'action': corps.get('Action')})
            with open(ETAT + '.contacts', 'w', encoding='utf-8') as f:
                json.dump(gestes, f)
            return self.rendre(201, {'Count': 1, 'Data': [{'ContactID': 4242, 'Email': corps.get('Email'), 'Action': corps.get('Action')}], 'Total': 1})
        if methode == 'POST' and chemin == '/v3/REST/campaigndraft':
            if 'creer' in refus:
                return dire('creer')
            for champ in ('Locale', 'Subject', 'SenderEmail', 'ContactsListID'):
                if not corps.get(champ):
                    return self.rendre(400, {'ErrorMessage': 'Missing property: ' + champ})
            i = str(7000 + len(BROUILLONS) + 1)
            BROUILLONS[i] = {'demande': corps, 'etat': 'Draft', 'contenu': None, 'essais': [], 'date': None}
            ecrire()
            return self.rendre(201, {'Count': 1, 'Data': [{'ID': int(i), 'Status': 0}], 'Total': 1})
        m = re.match(r'^/v3/REST/campaigndraft/(\d+)/(detailcontent|test|schedule|send|status)$', chemin)
        if not m or m.group(1) not in BROUILLONS:
            return self.rendre(404, {'ErrorMessage': 'Object not found'})
        b, quoi = BROUILLONS[m.group(1)], m.group(2)
        if methode == 'GET' and quoi == 'status':
            return self.rendre(200, {'Count': 1, 'Data': [{'Status': b['etat']}], 'Total': 1})
        if methode == 'POST' and quoi == 'detailcontent':
            if not corps.get('Html-part'):
                return self.rendre(400, {'ErrorMessage': 'Html-part is empty'})
            b['contenu'] = corps
            ecrire()
            return self.rendre(201, {'Count': 1, 'Data': [corps], 'Total': 1})
        if methode == 'POST' and quoi == 'test':
            if not corps.get('Recipients'):
                return self.rendre(400, {'ErrorMessage': 'Recipients is required'})
            b['essais'].append(corps['Recipients'])
            ecrire()
            return self.rendre(201, {'Count': 1, 'Data': [{'Status': 'OK'}], 'Total': 1})
        if quoi in ('schedule', 'send') and methode == 'POST':
            if 'envoyer' in refus:
                return dire('envoyer')
            if b['etat'] not in ('Draft', 'Programmed') or not b['contenu']:
                return self.rendre(400, {'ErrorMessage': 'Only campaign drafts in status Draft or Programmed with content can be sent'})
            if quoi == 'schedule':
                if not corps.get('Date'):
                    return self.rendre(400, {'ErrorMessage': 'Date is required'})
                b['etat'], b['date'] = 'Programmed', corps['Date']
            else:
                b['etat'] = 'Sent'
            ecrire()
            return self.rendre(201, {'Count': 1, 'Data': [{'Status': b['etat']}], 'Total': 1})
        if quoi == 'schedule' and methode == 'DELETE':
            b['etat'], b['date'] = 'Draft', None
            ecrire()
            return self.rendre(204)
        return self.rendre(404, {'ErrorMessage': 'Object not found'})

    def do_GET(self):
        self.traiter('GET')

    def do_POST(self):
        self.traiter('POST')

    def do_DELETE(self):
        self.traiter('DELETE')


if __name__ == '__main__':
    ecrire()
    ThreadingHTTPServer(('127.0.0.1', int(sys.argv[1])), Web).serve_forever()
