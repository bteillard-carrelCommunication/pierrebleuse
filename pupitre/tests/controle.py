#!/usr/bin/env python3
"""controle.py : essai du contrôle automatique de la parution des publications (inclus/metricool.php), sur une fausse API de Metricool.

    python3 pupitre/tests/controle.py

Lance tests/faux-metricool.py (un faux Metricool local, pilotable) et joue, en ligne de commande, chaque cas du contrôle : la publication
retrouvée (post programmé publié, ou parue sur le compte), à confirmer sur le téléphone, en erreur, bloquée, en brouillon, au texte modifié,
remplacée par une autre, introuvable ; l'échec de l'API, qui n'est jamais un KO ; la cadence ; l'absence d'appel quand rien n'est à contrôler ;
Metricool non relié ; les fuseaux ; les alertes et le résumé de l'écran ; le jeton absent de toute trace. Ni navigateur ni serveur web.

Les actions d'essai, les publications relevées et les réglages touchés sont retirés ou remis comme avant ; le journal garde la trace des
actions d'essai, comme pour les autres essais. Rien n'est envoyé nulle part : seul le faux service local répond, jamais le vrai Metricool.
"""
import base64, datetime, json, os, re, socket, subprocess, sys, tempfile, time
from zoneinfo import ZoneInfo

RACINE = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
PHP = os.environ.get('PHP_CLI') or 'php'
PARIS = ZoneInfo('Europe/Paris')
TRAVAIL = tempfile.mkdtemp(prefix='controle-essai-')
ETAT = os.path.join(TRAVAIL, 'etat.json')
JETON = 'jeton-essai'
URL = ''
faux = None
echecs = []
sorties = []          # tout ce que les commandes PHP ont écrit : à la fin, on y cherche le jeton

TEXTE = 'Tonight we play Ravel and Debussy in Madrid with the Orquesta Nacional de España. Tickets at the link in bio.'
TEXTE_MODIFIE = 'Tonight: Debussy and Ravel in Madrid with the Orquesta Nacional! Book your seats today, link in bio.'
TEXTE_AUTRE = 'Behind the scenes of the rehearsal week in Odense, the hall is quiet and the strings are warming up.'


# ---------------------------------------------------------------------------------------------------------
def verifier(condition, quoi):
    print(('  ok     ' if condition else '  ÉCHEC  ') + quoi)
    if not condition:
        echecs.append(quoi)


def pj(valeur):
    """Une valeur Python, écrite comme une expression PHP (via JSON et base64 : aucun souci de guillemets)."""
    return 'json_decode(base64_decode("%s"), true)' % base64.b64encode(json.dumps(valeur, ensure_ascii=False).encode()).decode()


def php(code, metricool=True):
    """Exécute du PHP dans le contexte de Pupitre ; avec metricool=False, aucun accès à Metricool n'est réglé (METRICOOL_* absents)."""
    env = {k: v for k, v in os.environ.items() if not k.startswith('METRICOOL_')}
    if metricool:
        env.update({'METRICOOL_URL': URL, 'METRICOOL_JETON': JETON, 'METRICOOL_UTILISATEUR': '42'})
    r = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
    sorties.append(r.stdout + r.stderr)
    if r.returncode != 0 or re.search(r'(Warning|Notice|Deprecated|Fatal error|Parse error):', r.stdout + r.stderr):
        raise SystemExit('php : ' + (r.stderr + r.stdout).strip()[:700])
    return r.stdout.strip()


def sql_valeurs(code):
    return json.loads(php('echo json_encode(%s, JSON_UNESCAPED_UNICODE);' % code))


# ---------------------------------------------------------------------------------------------------------
def maintenant():
    return datetime.datetime.now(PARIS).replace(microsecond=0)


def local(dt):
    return dt.astimezone(PARIS).strftime('%Y-%m-%d %H:%M:%S')


def date_api(dt, zone='Europe/Paris'):
    return {'dateTime': dt.astimezone(ZoneInfo(zone)).strftime('%Y-%m-%dT%H:%M:%S'), 'timezone': zone}


def post_programme(id, dt, texte, reseau='instagram', statut='PUBLISHED', url='', detail='', zone='Europe/Paris', brouillon=False):
    return {'id': id, 'publicationDate': date_api(dt, zone), 'text': texte, 'draft': brouillon, 'autoPublish': True,
            'providers': [{'network': reseau, 'id': 'prov-%d' % id, 'status': statut, 'publicUrl': url, 'detailedStatus': detail}]}


def post_compte(reseau, identifiant, dt, texte, url, zone='Europe/Paris'):
    if reseau == 'instagram':
        return {'postId': identifiant, 'publishedAt': date_api(dt, zone), 'url': url, 'content': texte, 'likes': 3, 'comments': 0, 'interactions': 3}
    if reseau == 'facebook':
        return {'postId': identifiant, 'created': date_api(dt, zone), 'link': url, 'text': texte, 'reactions': 3}
    return {'postId': identifiant, 'created': date_api(dt, zone), 'url': url, 'text': texte, 'likes': 3}


def etat(**kw):
    e = {'marque': '111', 'programmes': [], 'comptes': {'instagram': [], 'facebook': [], 'linkedin': []}, 'reels': {}, 'codes': {}}
    e.update(kw)
    with open(ETAT, 'w', encoding='utf-8') as f:
        json.dump(e, f, ensure_ascii=False)


def requetes():
    with open(ETAT + '.requetes', encoding='utf-8') as f:
        return [l for l in f.read().splitlines() if l]


def vider():
    open(ETAT + '.requetes', 'w').close()


def nb(motif):
    return len([l for l in requetes() if re.search(motif, l)])


def demarrer_faux():
    global URL, faux
    s = socket.socket()
    s.bind(('127.0.0.1', 0))
    port = s.getsockname()[1]
    s.close()
    etat()
    vider()
    faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-metricool.py'), str(port), ETAT], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    URL = 'http://127.0.0.1:%d/metricool' % port
    for _ in range(80):
        try:
            socket.create_connection(('127.0.0.1', port), timeout=0.5).close()
            return
        except OSError:
            time.sleep(0.25)
    raise SystemExit('Le faux Metricool ne démarre pas.')


# ---------------------------------------------------------------------------------------------------------
BASE = {}


def preparer():
    """L'état de la base avant l'essai ; les actions qui existent déjà sortent du champ du contrôle (leur date prévue est mise de côté) ; la marque d'essai est réglée."""
    BASE.update(sql_valeurs('["actions" => bd_lignes("SELECT id, prevue_le FROM communications"), "max" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM communications"), '
                            '"posts" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM posts_sociaux"), "journal" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM journal"), '
                            '"reglages" => array_intersect_key(reglages_tous(), array_flip(["metricool_marque_reelle", "metricool_marque_reelle_nom", "metricool_mode", "controle_erreur", "controle_erreur_le", "nuit_le", "travaux_le"])), '
                            '"taches" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM taches")]'))
    php('bd_requete("UPDATE communications SET prevue_le = NULL WHERE id <= %d"); reglage_ecrire("metricool_marque_reelle", "111"); reglage_ecrire("metricool_marque_reelle_nom", "Artiste d\'essai"); '
        'reglage_ecrire("metricool_mode", "reel"); reglage_ecrire("controle_erreur", ""); reglage_ecrire("controle_erreur_le", "");' % BASE['max'])


def nettoyer():
    """Retire les actions et les publications d'essai ; efface les alertes et les échecs notés."""
    php('foreach (bd_colonne("SELECT id FROM communications WHERE id > %d") as $id) communication_supprimer((int) $id); bd_requete("DELETE FROM posts_sociaux WHERE id > %d"); '
        'reglage_ecrire("controle_erreur", ""); reglage_ecrire("controle_erreur_le", "");' % (BASE['max'], BASE['posts']))


def restaurer():
    nettoyer()
    for a in BASE['actions']:
        php('bd_modifier("communications", ["prevue_le" => %s], ["id" => %d]);' % (pj(a['prevue_le']), int(a['id'])))
    php('bd_requete("DELETE FROM taches WHERE id > %d");' % BASE['taches'])
    for cle in ('metricool_marque_reelle', 'metricool_marque_reelle_nom', 'metricool_mode', 'controle_erreur', 'controle_erreur_le', 'nuit_le', 'travaux_le'):
        if cle in BASE['reglages']:
            php('reglage_ecrire(%s, %s);' % (pj(cle), pj(BASE['reglages'][cle])))
        else:
            php('bd_requete("DELETE FROM reglages WHERE cle = ?", [%s]);' % pj(cle))
    php('alertes_recalculer();')


def creer(canal, titre, texte, minutes, statut='programmee', sql=None, **plus):
    """Une action d'essai dont l'heure prévue est « minutes » minutes dans le passé (négatif : dans le futur). Rend [identifiant, l'heure prévue]."""
    t = maintenant() - datetime.timedelta(minutes=minutes)
    champs = {'canal': canal, 'titre': titre, 'texte': texte, 'statut': statut, 'date_prevue': t.strftime('%Y-%m-%d'), 'heure_prevue': t.strftime('%H:%M'), 'concerts': []}
    if statut == 'publiee':
        champs.update(date_publiee=t.strftime('%Y-%m-%d'), heure_publiee=t.strftime('%H:%M'))
    champs.update(plus)
    maj = {'prevue_le': local(t)}
    if statut == 'publiee':
        maj['publiee_le'] = local(t)
    maj.update(sql or {})
    id = int(php('[$id, $e] = communication_enregistrer(null, %s); if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); } bd_modifier("communications", %s, ["id" => $id]); echo $id;' % (pj(champs), pj(maj))))
    return id, t


def lire(id):
    return sql_valeurs('bd_ligne("SELECT * FROM communications WHERE id = ?", [%d])' % id)


def controler(id, forcer=True):
    return sql_valeurs('publication_controler(%d, %s)' % (id, 'true' if forcer else 'false'))


def lot(forcer=False):
    return sql_valeurs('publications_controler(%s)' % ('true' if forcer else 'false'))


def resume(id):
    return sql_valeurs('publication_controle_resume(bd_ligne("SELECT * FROM communications WHERE id = ?", [%d]))' % id)


def alertes(type_='parution', metricool=True):
    return json.loads(php('alertes_recalculer(); echo json_encode(bd_lignes("SELECT type, cle, niveau, message FROM alertes WHERE type = ? ORDER BY cle", [%s]), JSON_UNESCAPED_UNICODE);' % pj(type_), metricool))


def regler(id, **champs):
    php('bd_modifier("communications", %s, ["id" => %d]);' % (pj(champs), id))


def journal(id):
    return sql_valeurs('bd_lignes("SELECT action, objet_libelle FROM journal WHERE id > %d AND objet_type = \'communication\' AND objet_id = %d ORDER BY id")' % (BASE['journal'], id))


# ---------------------------------------------------------------------------------------------------------
def cas_retrouvee():
    print('Parution retrouvée : un post programmé publié, ou paru sur le compte')
    # ---- un post programmé, PUBLISHED, avec son adresse publique
    id1, t = creer('instagram', 'Annonce · essai 1', TEXTE, 20)
    etat(programmes=[post_programme(101, t + datetime.timedelta(minutes=2), TEXTE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai101/')])
    vider()
    r = controler(id1)
    a = lire(id1)
    verifier(r['etat'] == 'ok' and r['code'] == 'retrouvee' and 'Publiée sur Instagram' in r['message'], 'un post programmé « publié » : retrouvé (%s)' % r['message'])
    verifier(a['statut'] == 'publiee' and a['publiee_le'] == local(t + datetime.timedelta(minutes=2)) and a['lien'] == 'https://www.instagram.com/p/essai101/'
             and a['reference_externe'] == 'mc:101' and a['marque'] == '111' and a['controle'] == 'ok' and a['controle_le'],
             'le contrôle remplit tout seul le statut « publiée », la date de publication, l\'adresse, la référence et la marque')
    verifier(nb(r'^/metricool/v2/scheduler/posts ') == 1 and nb('analytics') == 0, 'publié et retrouvé dans le calendrier : les comptes ne sont pas relus')
    q = [l for l in requetes() if l.startswith('/metricool/v2/scheduler/posts ')][0]
    verifier('blogId=111' in q and 'timezone=Europe/Paris' in q and re.search(r'start=\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}', q) and re.search(r'end=\d{4}-\d{2}-\d{2}T', q), 'le calendrier est demandé pour la bonne marque, avec start, end et le fuseau de Pupitre')
    j = journal(id1)
    verifier(any('retrouvée par le contrôle automatique' in x['objet_libelle'] for x in j), 'le journal garde la trace de ce que le contrôle a rempli')
    avant = len(j)
    r2 = controler(id1)
    verifier(r2['etat'] == 'ok' and len(journal(id1)) == avant, 'un second contrôle, qui ne change rien, n\'ajoute rien au journal')
    res = resume(id1)
    verifier(res['etat'] == 'ok' and res['libelle'] == 'Retrouvée sur Instagram' and res['puce'] == 'puce--ok' and res['applicable'] and res['le'], 'le résumé de l\'écran : « %s »' % res['libelle'])
    nettoyer()

    # ---- paru sur le compte (le calendrier n'en dit rien) : Facebook
    id2, t = creer('facebook', 'Annonce · essai 2', TEXTE, 30)
    etat(comptes={'instagram': [], 'facebook': [post_compte('facebook', 'fb-c1', t + datetime.timedelta(minutes=3), TEXTE, 'https://www.facebook.com/essai/posts/fb-c1')], 'linkedin': []})
    vider()
    r = controler(id2)
    a = lire(id2)
    verifier(r['etat'] == 'ok' and r['code'] == 'retrouvee' and a['statut'] == 'publiee' and a['publiee_le'] == local(t + datetime.timedelta(minutes=3))
             and a['lien'] == 'https://www.facebook.com/essai/posts/fb-c1' and a['reference_externe'] == 'fb-c1', 'paru sur le compte : retrouvé en parcourant les publications du réseau (%s)' % r['message'])
    lie = sql_valeurs('bd_valeur("SELECT communication_id FROM posts_sociaux WHERE identifiant = \'fb-c1\'")')
    verifier(int(lie or 0) == id2, 'la publication du compte est rattachée à l\'action : elle est « de Pupitre »')
    verifier(nb('analytics/posts/facebook') == 1 and nb('analytics/reels/facebook') == 1 and nb('analytics/.*/instagram') == 0, 'seuls les comptes du réseau de l\'action sont lus')
    nettoyer()

    # ---- le texte a été modifié dans Metricool (ressemblance de 50 à 75 %) : la bonne publication, signalée comme modifiée
    id3, t = creer('instagram', 'Annonce · essai 3', TEXTE, 25)
    etat(programmes=[post_programme(103, t, TEXTE_MODIFIE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai103/')])
    r = controler(id3)
    verifier(r['etat'] == 'ok' and r['code'] == 'retrouvee_modifiee' and 'modifié' in r['message'] and lire(id3)['statut'] == 'publiee', 'un texte retouché dans Metricool reste la bonne publication, et le dit (%s)' % r['code'])
    verifier(resume(id3)['libelle'] == 'Retrouvée sur Instagram (texte modifié)', 'le résumé le dit aussi')
    nettoyer()

    # ---- une action « publiée » à la main : seul le contrôle est noté, sa date et son adresse restent
    id4, t = creer('instagram', 'Annonce · essai 4', TEXTE, 40, statut='publiee', sql={'lien': 'https://www.instagram.com/p/a-la-main/'}, lien='https://www.instagram.com/p/a-la-main/')
    etat(programmes=[post_programme(104, t + datetime.timedelta(minutes=1), TEXTE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai104/')])
    r = controler(id4)
    a = lire(id4)
    verifier(r['etat'] == 'ok' and a['controle'] == 'ok' and a['lien'] == 'https://www.instagram.com/p/a-la-main/' and a['publiee_le'] == local(t), 'une action déjà « publiée » à la main : retrouvée, sa date et son adresse sont gardées')
    nettoyer()
    etat()


def cas_attente_et_ko():
    print('À confirmer, erreur, bloquée, brouillon')
    # ---- « publié » sans adresse publique : à confirmer sur le téléphone, puis jamais confirmé
    id1, t = creer('instagram', 'Annonce · essai 5', TEXTE, 30)
    etat(programmes=[post_programme(105, t, TEXTE, 'instagram', 'PUBLISHED', '')])
    r = controler(id1)
    verifier(r['etat'] == 'attente' and r['code'] == 'confirmer' and lire(id1)['statut'] == 'programmee', '« publié » sans adresse publique : à confirmer sur le téléphone, rien n\'est tenu pour publié (%s)' % r['message'][:60])
    verifier(resume(id1)['libelle'] == 'À confirmer sur le téléphone', 'le résumé : « À confirmer sur le téléphone »')
    regler(id1, prevue_le=local(maintenant() - datetime.timedelta(minutes=400)))
    etat(programmes=[post_programme(105, maintenant() - datetime.timedelta(minutes=400), TEXTE, 'instagram', 'PUBLISHED', '')])
    r = controler(id1)
    verifier(r['etat'] == 'ko' and r['code'] == 'jamais_confirmee', 'six heures plus tard, toujours pas confirmé : KO')
    nettoyer()

    # ---- « publié » sans adresse, mais le post est bien paru sur le compte : retrouvé, plus « à confirmer »
    idc, t = creer('instagram', 'Annonce · essai 5 bis', TEXTE, 30)
    etat(programmes=[post_programme(115, t, TEXTE, 'instagram', 'PUBLISHED', '')],
         comptes={'instagram': [post_compte('instagram', 'ig-tel', t + datetime.timedelta(minutes=2), TEXTE, 'https://www.instagram.com/p/tel1/')], 'facebook': [], 'linkedin': []})
    r = controler(idc)
    a = lire(idc)
    verifier(r['etat'] == 'ok' and a['lien'] == 'https://www.instagram.com/p/tel1/' and a['statut'] == 'publiee', '« publié » sans adresse, mais paru sur le compte : les comptes sont relus, la publication est retrouvée')
    nettoyer()

    # ---- ERROR, avec le motif de Metricool ; l'alerte ; le résumé ; le verdict périmé par un report
    id2, t = creer('instagram', 'Annonce · essai 6', TEXTE, 35)
    etat(programmes=[post_programme(106, t, TEXTE, 'instagram', 'ERROR', '', 'Instagram a refusé le média : image trop lourde')])
    r = controler(id2)
    a = lire(id2)
    verifier(r['etat'] == 'ko' and r['code'] == 'erreur' and 'image trop lourde' in r['message'] and a['controle'] == 'ko' and a['statut'] == 'programmee', 'ERROR : KO, avec le motif donné par Metricool (%s)' % r['message'][:70])
    al = [x for x in alertes() if x['cle'] == 'parution:k%d' % id2]
    verifier(len(al) == 1 and al[0]['niveau'] == 'prioritaire' and al[0]['message'].startswith('Publication KO : Instagram « Annonce · essai 6 » prévue le ')
             and 'image trop lourde' in al[0]['message'] and ' à ' in al[0]['message'], 'une alerte prioritaire : « %s »' % (al[0]['message'][:110] if al else ''))
    res = resume(id2)
    verifier(res['etat'] == 'ko' and res['libelle'] == 'Erreur signalée par Metricool' and res['puce'] == 'puce--erreur' and 'image trop lourde' in res['detail'], 'le résumé : « %s »' % res['libelle'])
    regler(id2, prevue_le=local(maintenant() + datetime.timedelta(hours=3)))
    verifier(not [x for x in alertes() if x['cle'] == 'parution:k%d' % id2], 'l\'action est reportée : le verdict d\'avant est périmé, l\'alerte disparaît')
    res = resume(id2)
    verifier(res['etat'] == '' and res['libelle'] == 'Contrôle à l\'heure prévue', 'et le résumé redevient « Contrôle à l\'heure prévue »')
    regler(id2, prevue_le=local(t), statut='publiee', publiee_le=local(t))
    verifier(not [x for x in alertes() if x['cle'] == 'parution:k%d' % id2], 'une action confirmée à la main (« publiée ») n\'alerte plus')
    nettoyer()

    # ---- PENDING : en attente, puis bloquée après deux heures de retard
    id3, t = creer('instagram', 'Annonce · essai 7', TEXTE, 30)
    etat(programmes=[post_programme(107, t, TEXTE, 'instagram', 'PENDING')])
    r = controler(id3)
    verifier(r['etat'] == 'attente' and r['code'] == 'attente_metricool', 'PENDING, trente minutes après l\'heure : en attente')
    t2 = maintenant() - datetime.timedelta(minutes=130)
    regler(id3, prevue_le=local(t2))
    etat(programmes=[post_programme(107, t2, TEXTE, 'instagram', 'PENDING')])
    r = controler(id3)
    verifier(r['etat'] == 'ko' and r['code'] == 'bloquee' and 'resté « en attente »' in r['message'], 'PENDING, deux heures après l\'heure : bloquée dans Metricool, KO')
    nettoyer()

    # ---- DRAFT
    id4, t = creer('instagram', 'Annonce · essai 8', TEXTE, 30)
    etat(programmes=[post_programme(108, t, TEXTE, 'instagram', 'DRAFT', brouillon=True)])
    r = controler(id4)
    verifier(r['etat'] == 'ko' and r['code'] == 'brouillon' and 'brouillon' in r['message'], 'DRAFT : KO, resté en brouillon dans Metricool')
    nettoyer()
    etat()


def cas_introuvable():
    print('Introuvable, ou remplacée par une autre publication')
    # ---- rien nulle part : en attente jusqu'à 90 minutes, puis manquante
    id1, t = creer('instagram', 'Annonce · essai 9', TEXTE, 30)
    r = controler(id1)
    verifier(r['etat'] == 'attente' and r['code'] == 'attente', 'rien trouvé trente minutes après l\'heure : en attente, pas encore KO')
    t2 = maintenant() - datetime.timedelta(minutes=100)
    regler(id1, prevue_le=local(t2))
    r = controler(id1)
    a = lire(id1)
    verifier(r['etat'] == 'ko' and r['code'] == 'manquante' and 'Aucune publication correspondante' in r['message'] and a['controle'] == 'ko' and a['statut'] == 'programmee', 'cent minutes après l\'heure : non retrouvée, KO (%s)' % r['message'][:70])
    res = resume(id1)
    verifier(res['libelle'] == 'Non retrouvée sur Instagram' and res['puce'] == 'puce--erreur', 'le résumé : « %s »' % res['libelle'])
    nettoyer()

    # ---- une autre publication est parue à l'heure prévue : KO « différente » (et, tant que le délai court, rien)
    id2, t = creer('instagram', 'Annonce · essai 10', TEXTE, 30)
    etat(comptes={'instagram': [post_compte('instagram', 'ig-autre', t + datetime.timedelta(minutes=5), TEXTE_AUTRE, 'https://www.instagram.com/p/autre1/')], 'facebook': [], 'linkedin': []})
    r = controler(id2)
    verifier(r['etat'] == 'attente', 'une autre publication à l\'heure prévue, mais le délai court encore : en attente')
    t2 = maintenant() - datetime.timedelta(minutes=100)
    regler(id2, prevue_le=local(t2))
    etat(comptes={'instagram': [post_compte('instagram', 'ig-autre', t2 + datetime.timedelta(minutes=5), TEXTE_AUTRE, 'https://www.instagram.com/p/autre1/')], 'facebook': [], 'linkedin': []})
    r = controler(id2)
    verifier(r['etat'] == 'ko' and r['code'] == 'differente' and 'https://www.instagram.com/p/autre1/' in r['message'] and 'vérifiez que c\'est la bonne' in r['message'], 'le délai passé : KO « publication différente », avec l\'adresse de celle qui a paru')
    al = [x for x in alertes() if x['cle'] == 'parution:k%d' % id2]
    verifier(len(al) == 1 and 'son texte ne correspond pas' in al[0]['message'], 'et l\'alerte le dit')
    nettoyer()

    # ---- une autre publication, mais loin de l'heure prévue (hors fenêtre) : sans effet
    id3, t = creer('instagram', 'Annonce · essai 11', TEXTE, 100)
    etat(comptes={'instagram': [post_compte('instagram', 'ig-lointaine', t - datetime.timedelta(hours=8), TEXTE_AUTRE, 'https://www.instagram.com/p/lointaine/'),
                               post_compte('instagram', 'ig-meme-texte-trop-tard', t + datetime.timedelta(hours=9), TEXTE, 'https://www.instagram.com/p/trop-tard/')], 'facebook': [], 'linkedin': []})
    r = controler(id3)
    verifier(r['etat'] == 'ko' and r['code'] == 'manquante', 'une publication parue huit heures plus tôt, ou neuf plus tard, n\'est pas « la bonne » : non retrouvée')
    nettoyer()
    etat()


def cas_api():
    print('Échec de l\'API : jamais un KO')
    id1, t = creer('instagram', 'Annonce · essai 12', TEXTE, 100)
    for code in (401, 429, 500):
        etat(codes={'programmes': code, 'comptes': code})
        vider()
        r = controler(id1)
        a = lire(id1)
        verifier(r['etat'] == 'inconnu' and r['code'] == 'injoignable' and 'n\'a pas pu se faire' in r['message'] and a['controle'] == '' and a['statut'] == 'programmee',
                 'réponse %d : le contrôle n\'a pas pu se faire, l\'action n\'est pas KO (%s)' % (code, r['message'][:60]))
    verifier(sql_valeurs('reglage("controle_erreur")') != '', 'l\'échec est noté')
    al = alertes()
    verifier([x['cle'] for x in al if x['niveau'] == 'info'] == ['parution:injoignable'] and 'Pupitre réessaie tout seul' in al[0]['message'], 'une seule information, « Metricool injoignable » : « %s »' % (al[0]['message'][:90] if al else ''))
    verifier(not [x for x in al if x['niveau'] == 'prioritaire'], 'aucune alerte prioritaire : ce n\'est pas la publication qui est en cause')
    vider()
    b = lot()
    verifier(b['controlees'] == 0 and not requetes(), 'tout de suite après un échec, le lot suivant attend : aucun nouvel appel (%d requête)' % len(requetes()))
    # une publication déjà « en attente », qui le reste quand l'API échoue
    regler(id1, controle='attente', controle_code='attente', controle_message='Pas encore retrouvée sur Instagram', controle_le=local(maintenant() - datetime.timedelta(minutes=20)))
    etat(codes={'programmes': 500, 'comptes': 500})
    r = controler(id1)
    verifier(lire(id1)['controle'] == 'attente' and r['etat'] == 'inconnu', 'une action « en attente » le reste quand l\'API échoue')
    # l'API revient : la publication est retrouvée, l'échec noté s'efface, l'information disparaît
    etat(programmes=[post_programme(112, t, TEXTE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai112/')])
    r = controler(id1)
    verifier(r['etat'] == 'ok' and sql_valeurs('reglage("controle_erreur")') == '', 'l\'API revient : retrouvée, et l\'échec noté s\'efface')
    verifier(not alertes(), 'plus aucune alerte de parution')
    nettoyer()

    # ---- le calendrier échoue mais les comptes répondent : le contrôle se fait sur les comptes
    id2, t = creer('facebook', 'Annonce · essai 13', TEXTE, 30)
    etat(codes={'programmes': 404}, comptes={'instagram': [], 'facebook': [post_compte('facebook', 'fb-c2', t, TEXTE, 'https://www.facebook.com/essai/posts/fb-c2')], 'linkedin': []})
    r = controler(id2)
    verifier(r['etat'] == 'ok' and sql_valeurs('reglage("controle_erreur")') == '', 'le calendrier de Metricool refuse (404), les comptes répondent : retrouvée, sans échec noté')
    nettoyer()

    # ---- les comptes échouent, le calendrier répond sans rien : on ne peut pas dire « manquante »
    id3, t = creer('instagram', 'Annonce · essai 14', TEXTE, 100)
    etat(codes={'comptes': 500})
    r = controler(id3)
    verifier(r['etat'] == 'inconnu' and lire(id3)['controle'] == '', 'les comptes injoignables, rien au calendrier : pas de KO « manquante » sans avoir pu regarder')
    nettoyer()
    etat()


def cas_cadence():
    print('Cadence : dix minutes tant qu\'en attente, trente quand KO, 48 h au plus, rien sans action')
    # ---- en attente : pas de second appel avant dix minutes
    id1, t = creer('instagram', 'Annonce · essai 15', TEXTE, 30)
    b = lot()
    a = lire(id1)
    verifier(b['controlees'] == 1 and b['attente'] == 1 and a['controle'] == 'attente' and a['controle_le'], 'le lot contrôle l\'action échue : en attente')
    vider()
    b = lot()
    verifier(b['controlees'] == 0 and not requetes(), 'un second lot aussitôt : rien (la cadence), aucun appel')
    regler(id1, controle_le=local(maintenant() - datetime.timedelta(minutes=11)))
    vider()
    b = lot()
    verifier(b['controlees'] == 1 and nb(r'^/metricool/v2/scheduler/posts ') == 1, 'onze minutes plus tard : recontrôlée')
    vider()
    verifier(lot(True)['controlees'] == 1 and requetes(), 'forcé : sans cadence')
    nettoyer()

    # ---- KO : trente minutes
    id2, t = creer('instagram', 'Annonce · essai 16', TEXTE, 100)
    b = lot()
    verifier(b['ko'] == 1 and lire(id2)['controle'] == 'ko', 'cent minutes après l\'heure, rien : KO')
    regler(id2, controle_le=local(maintenant() - datetime.timedelta(minutes=20)))
    vider()
    verifier(lot()['controlees'] == 0 and not requetes(), 'KO contrôlé il y a vingt minutes : pas encore')
    regler(id2, controle_le=local(maintenant() - datetime.timedelta(minutes=31)))
    verifier(lot()['controlees'] == 1, 'trente et une minutes : recontrôlé')
    # la publication finit par paraître : le KO se lève
    etat(comptes={'instagram': [post_compte('instagram', 'ig-tard', maintenant() - datetime.timedelta(minutes=2), TEXTE, 'https://www.instagram.com/p/tard/')], 'facebook': [], 'linkedin': []})
    regler(id2, controle_le=local(maintenant() - datetime.timedelta(minutes=31)))
    b = lot()
    a = lire(id2)
    verifier(a['controle'] == 'ok' and a['statut'] == 'publiee' and not [x for x in alertes() if x['cle'] == 'parution:k%d' % id2], 'une publication retrouvée après un KO (fenêtre de six heures) : l\'état passe à ok et l\'alerte disparaît d\'elle-même')
    nettoyer()
    etat()

    # ---- cinquante heures plus tard : plus rien n'est appelé ; trop tôt : rien non plus
    id3, t = creer('instagram', 'Annonce · essai 17', TEXTE, 50 * 60)
    id4, t = creer('instagram', 'Annonce · essai 18', TEXTE, 5)
    vider()
    b = lot()
    verifier(b['controlees'] == 0 and not requetes(), 'une action échue depuis cinquante heures, une autre dont l\'heure vient de passer (cinq minutes) : aucun appel')
    nettoyer()

    # ---- aucune action : aucun appel
    vider()
    b = lot()
    verifier(b == {'controlees': 0, 'ok': 0, 'ko': 0, 'attente': 0, 'inconnu': 0} and not requetes(), 'aucune action à contrôler : aucun appel à Metricool')
    # une action à venir, une lettre, un « autre réseau » : hors du champ
    creer('instagram', 'Annonce · à venir', TEXTE, -180)
    creer('lettre', 'Lettre · essai', 'Sujet', 30)
    creer('autre', 'Autre réseau · essai', TEXTE, 30)
    vider()
    verifier(lot()['controlees'] == 0 and not requetes(), 'une action à venir, une lettre, un « autre réseau » : hors du champ du lot')
    nettoyer()


def cas_lot_et_fuseaux():
    print('Un lot : un seul calendrier ; les fuseaux')
    ig, t1 = creer('instagram', 'Annonce · essai 19', TEXTE, 30)
    fb, t2 = creer('facebook', 'Annonce · essai 20', TEXTE, 45)
    li, t3 = creer('linkedin', 'Annonce · essai 21', TEXTE, 20)
    # Instagram : au calendrier, en heure de Singapour ; Facebook : sur le compte, en heure de New York ; LinkedIn : rien
    etat(programmes=[post_programme(119, t1 + datetime.timedelta(minutes=1), TEXTE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai119/', zone='Asia/Singapore')],
         comptes={'instagram': [], 'facebook': [post_compte('facebook', 'fb-c3', t2 + datetime.timedelta(minutes=4), TEXTE, 'https://www.facebook.com/essai/posts/fb-c3', zone='America/New_York')], 'linkedin': []})
    vider()
    b = lot()
    verifier(b['controlees'] == 3 and b['ok'] == 2 and b['attente'] == 1, 'trois actions, trois réseaux : deux retrouvées, une en attente (%s)' % json.dumps(b))
    verifier(nb(r'^/metricool/v2/scheduler/posts ') == 1, 'un seul calendrier lu pour tout le lot')
    verifier(nb('analytics/posts/facebook') == 1 and nb('analytics/posts/linkedin') == 1 and nb('analytics/posts/instagram') == 0, 'les comptes ne sont lus que pour les réseaux sans publication retrouvée, une fois chacun')
    a = lire(ig)
    verifier(a['publiee_le'] == local(t1 + datetime.timedelta(minutes=1)), 'une heure donnée à Singapour est ramenée à l\'heure de Pupitre : %s' % a['publiee_le'])
    a = lire(fb)
    verifier(a['publiee_le'] == local(t2 + datetime.timedelta(minutes=4)), 'une heure donnée à New York aussi : %s' % a['publiee_le'])
    verifier(lire(li)['controle'] == 'attente', 'LinkedIn : rien encore, en attente')
    nettoyer()
    etat()


def cas_choix_du_post():
    print('Le bon post : reprogrammé après une erreur, sans texte, désigné par sa référence ; un seul contrôle à la fois')
    # ---- l'ancien post en erreur et le nouveau, reprogrammé : le nouveau l'emporte
    id1, t = creer('instagram', 'Annonce · essai 34', TEXTE, 40)
    etat(programmes=[post_programme(161, t, TEXTE, 'instagram', 'ERROR', '', 'média refusé'), post_programme(162, t + datetime.timedelta(minutes=15), TEXTE, 'instagram', 'PENDING')])
    r = controler(id1)
    verifier(r['etat'] == 'attente' and r['code'] == 'attente_metricool' and lire(id1)['reference_externe'] == 'mc:162', 'un post reprogrammé après une erreur l\'emporte sur l\'ancien en erreur : en attente, pas KO')
    # ---- la référence retenue : le post est suivi par son identifiant, même si son texte change du tout au tout
    etat(programmes=[post_programme(162, t + datetime.timedelta(minutes=15), TEXTE_AUTRE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai162/')])
    vider()
    r = controler(id1)
    verifier(r['etat'] == 'ok' and nb(r'^/metricool/v2/scheduler/posts/162 ') == 1 and lire(id1)['lien'] == 'https://www.instagram.com/p/essai162/',
             'le post repéré est retenu par sa référence (mc:162) : relu par son identifiant, retrouvé même si son texte a été entièrement changé dans Metricool')
    nettoyer()

    # ---- une publication sans texte sur le compte (une vidéo sans légende, par exemple) : on ne peut pas comparer, on accepte de près
    id2, t = creer('instagram', 'Annonce · essai 35', TEXTE, 30)
    etat(comptes={'instagram': [post_compte('instagram', 'ig-muet', t + datetime.timedelta(minutes=2), '', 'https://www.instagram.com/p/muet/')], 'facebook': [], 'linkedin': []})
    r = controler(id2)
    verifier(r['etat'] == 'ok' and 'n\'a pas pu être comparé' in r['message'] and lire(id2)['lien'] == 'https://www.instagram.com/p/muet/', 'une publication sans légende, à l\'heure prévue : retrouvée, en disant que le texte n\'a pas pu être comparé')
    nettoyer()

    # ---- un seul contrôle à la fois
    import fcntl
    id3, t = creer('instagram', 'Annonce · essai 36', TEXTE, 30)
    etat()
    chemin = os.path.join(RACINE, 'pupitre', 'stockage', 'journaux', 'controle.verrou')
    os.makedirs(os.path.dirname(chemin), exist_ok=True)
    vider()
    with open(chemin, 'a') as verrou:
        fcntl.flock(verrou, fcntl.LOCK_EX | fcntl.LOCK_NB)
        b = lot()
        r = controler(id3)
        verifier(b.get('occupe') and b['controlees'] == 0 and r['code'] == 'occupe' and not requetes(), 'un autre contrôle tourne (verrou pris) : rien n\'est fait, aucun appel, et le message le dit')
        fcntl.flock(verrou, fcntl.LOCK_UN)
    verifier(lot()['controlees'] == 1, 'le verrou rendu, le contrôle reprend')
    nettoyer()
    etat()


def cas_deux_actions_une_publication():
    print('Une publication ne vaut que pour une action du lot')
    a1, t = creer('instagram', 'Annonce · essai 32', TEXTE, 40)
    a2, _ = creer('instagram', 'Annonce · essai 33', TEXTE, 38)
    etat(comptes={'instagram': [post_compte('instagram', 'ig-unique', t + datetime.timedelta(minutes=2), TEXTE, 'https://www.instagram.com/p/unique/')], 'facebook': [], 'linkedin': []})
    b = lot()
    x, y = lire(a1), lire(a2)
    verifier(b['controlees'] == 2 and b['ok'] == 1 and b['attente'] == 1 and sorted([x['controle'], y['controle']]) == ['attente', 'ok'], 'deux actions au même texte, une seule publication : elle ne vaut que pour l\'une des deux (%s)' % json.dumps(b))
    nettoyer()
    etat()


def cas_reseaux_et_statuts():
    print('Réseaux hors champ, YouTube, actions « à préparer » ou « publiées » à la main, référence, forme de la réponse')
    # ---- une lettre, « autre réseau » : rien à contrôler
    lettre, _ = creer('lettre', 'Lettre · essai', 'Sujet', 30)
    r = controler(lettre)
    verifier(r['etat'] == 'inconnu' and r['code'] == 'reseau' and not resume(lettre)['applicable'], 'une lettre ne se contrôle pas, et son résumé n\'a rien à montrer')
    nettoyer()

    # ---- YouTube : Pupitre ne lit pas ses publications parues ; rien au calendrier, aucun KO ; une erreur au calendrier, KO
    yt, t = creer('youtube', 'Vidéo · essai', TEXTE, 100)
    etat()
    vider()
    r = controler(yt)
    verifier(r['etat'] == 'inconnu' and r['code'] == 'illisible' and lire(yt)['controle'] == '' and nb('analytics') == 0, 'YouTube : rien au calendrier, et les publications parues ne se lisent pas : à confirmer à la main, pas de KO')
    etat(programmes=[post_programme(131, t, TEXTE, 'youtube', 'ERROR', '', 'Quota YouTube dépassé')])
    r = controler(yt)
    verifier(r['etat'] == 'ko' and r['code'] == 'erreur' and 'Quota YouTube' in r['message'], 'mais une erreur donnée par Metricool pour YouTube est un KO')
    nettoyer()

    # ---- une action « à préparer » : retrouvée, elle devient publiée ; sinon, aucun verdict, aucune alerte
    ap1, t = creer('instagram', 'À préparer · essai 1', TEXTE, 60, statut='a_preparer')
    etat(comptes={'instagram': [post_compte('instagram', 'ig-ap1', t + datetime.timedelta(minutes=2), TEXTE, 'https://www.instagram.com/p/ap1/')], 'facebook': [], 'linkedin': []})
    r = controler(ap1)
    a = lire(ap1)
    verifier(r['etat'] == 'ok' and a['statut'] == 'publiee' and a['lien'] == 'https://www.instagram.com/p/ap1/', 'une action « à préparer » dont la publication est parue : retrouvée, elle devient « publiée »')
    ap2, t = creer('instagram', 'À préparer · essai 2', TEXTE, 200, statut='a_preparer')
    etat()
    r = controler(ap2)
    a = lire(ap2)
    verifier(r['etat'] == 'inconnu' and a['controle'] == '' and a['statut'] == 'a_preparer' and not [x for x in alertes() if x['cle'] == 'parution:k%d' % ap2], 'une action « à préparer » introuvable : aucun verdict, aucune alerte de parution')
    verifier(not resume(ap2)['applicable'], 'et son résumé n\'a rien à montrer')
    nettoyer()

    # ---- une action « publiée » à la main, introuvable : l'état reste, la date du passage est notée pour la cadence
    pu, t = creer('instagram', 'Publiée · essai', TEXTE, 60, statut='publiee')
    r = controler(pu)
    a = lire(pu)
    verifier(r['etat'] == 'inconnu' and a['controle'] == '' and a['controle_le'] and a['statut'] == 'publiee', 'une action « publiée » à la main, introuvable : aucun verdict, le passage est noté')
    res = resume(pu)
    verifier(res['libelle'] == 'Parution confirmée à la main', 'son résumé : « %s »' % res['libelle'])
    nettoyer()

    # ---- le post est désigné par sa référence (« mc:555 »), même reprogrammé hors de la fenêtre ; un post disparu (404) : repli sur le calendrier
    rf, t = creer('instagram', 'Annonce · essai 22', TEXTE, 30, sql={'reference_externe': 'mc:555'})
    etat(programmes=[post_programme(555, t + datetime.timedelta(days=1), TEXTE, 'instagram', 'PENDING')])
    vider()
    r = controler(rf)
    verifier(nb(r'^/metricool/v2/scheduler/posts/555 ') == 1 and r['etat'] == 'attente' and r['code'] == 'attente_metricool', 'un post désigné par sa référence est lu par son identifiant, même reprogrammé un autre jour')
    regler(rf, reference_externe='mc:999')
    etat(programmes=[post_programme(556, t, TEXTE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai556/')])
    r = controler(rf)
    verifier(r['etat'] == 'ok' and lire(rf)['lien'] == 'https://www.instagram.com/p/essai556/', 'un post de référence disparu (404) : le calendrier prend le relais')
    nettoyer()

    # ---- le calendrier rendu en liste nue plutôt que dans {data: […]}
    ln, t = creer('instagram', 'Annonce · essai 23', TEXTE, 30)
    etat(forme='liste', programmes=[post_programme(557, t, TEXTE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai557/')])
    r = controler(ln)
    verifier(r['etat'] == 'ok', 'le calendrier rendu en liste nue est lu aussi')
    nettoyer()
    etat()


def cas_anticipe_et_inactif():
    print('Contrôle anticipé, Metricool non relié, alerte « sans verdict »')
    # ---- avant l'heure : « Contrôler maintenant » regarde le calendrier seulement
    fu1, t = creer('instagram', 'Annonce · essai 24', TEXTE, -120)
    fu2, t2 = creer('facebook', 'Annonce · essai 25', TEXTE, -120)
    etat(programmes=[post_programme(141, t, TEXTE, 'instagram', 'PENDING')])
    vider()
    r = controler(fu1)
    verifier(r['etat'] == 'attente' and r['code'] == 'programmee_metricool' and 'Programmée dans Metricool pour' in r['message'] and lire(fu1)['controle'] == 'attente', 'avant l\'heure, un post bien programmé dans Metricool : « Programmée dans Metricool pour … »')
    r = controler(fu2)
    verifier(r['etat'] == 'inconnu' and r['code'] == 'trop_tot' and lire(fu2)['controle'] == '' and nb('analytics') == 0, 'avant l\'heure, rien au calendrier : « Pas encore l\'heure », rien n\'est noté, les comptes ne sont pas lus')
    verifier(not [x for x in alertes() if x['type'] == 'parution'], 'et aucune alerte')
    nettoyer()
    etat()

    # ---- Metricool non relié : rien n'est marqué ; le lot dit pourquoi ; l'ancienne alerte « publication » reste
    nr, t = creer('instagram', 'Annonce · essai 26', TEXTE, 100)
    b = json.loads(php('echo json_encode(publications_controler(), JSON_UNESCAPED_UNICODE);', metricool=False))
    verifier('inactif' in b and 'METRICOOL_JETON' in b['inactif'] and b['controlees'] == 0, 'Metricool non relié : le lot ne fait rien et dit pourquoi')
    r = json.loads(php('echo json_encode(publication_controler(%d, true), JSON_UNESCAPED_UNICODE);' % nr, metricool=False))
    verifier(r['etat'] == 'inconnu' and r['code'] == 'inactif' and lire(nr)['controle'] == '', 'et une action n\'est marquée ni KO ni autre chose')
    res = json.loads(php('echo json_encode(publication_controle_resume(bd_ligne("SELECT * FROM communications WHERE id = ?", [%d])), JSON_UNESCAPED_UNICODE);' % nr, metricool=False))
    verifier(res['libelle'] == 'Non contrôlée' and 'Metricool n\'est pas relié' in res['detail'], 'le résumé : « Non contrôlée » (Metricool n\'est pas relié)')
    pub = alertes('publication', metricool=False)
    par = alertes('parution', metricool=False)
    verifier([x['cle'] for x in pub if x['cle'] == 'publication:k%d' % nr] and not [x for x in par if x['cle'] == 'parution:k%d' % nr], 'sans Metricool, l\'alerte « publication » habituelle (date passée) tient lieu de trace, sans doublon')
    # ---- Metricool relié : le contrôle suit seul l'action ; l'alerte habituelle s'efface
    verifier(not [x for x in alertes('publication') if x['cle'] == 'publication:k%d' % nr], 'Metricool relié : le contrôle suit l\'action, l\'alerte « date passée » s\'efface')
    nettoyer()

    # ---- relié, mais sans verdict plus d'un jour après l'heure prévue (l'API ne répond pas) : « à confirmer à la main »
    sv, t = creer('instagram', 'Annonce · essai 27', TEXTE, 26 * 60)
    etat(codes={'programmes': 500, 'comptes': 500})
    r = controler(sv)
    al = alertes()
    mine = [x for x in al if x['cle'] == 'parution:k%d' % sv]
    verifier(len(mine) == 1 and mine[0]['niveau'] == 'action' and 'n\'a pas pu être contrôlée' in mine[0]['message'] and 'Confirmez-la à la main' in mine[0]['message'],
             'sans verdict un jour après l\'heure : une alerte « à confirmer à la main » (%s)' % (mine[0]['message'][:80] if mine else ''))
    verifier(not [x for x in alertes('publication') if x['cle'] == 'publication:k%d' % sv], 'sans doublon avec l\'alerte habituelle')
    nettoyer()
    etat()


def cas_regression():
    print('Régressions : relevé, rapprochement, fuseau des dates')
    # ---- metricool_date : l'heure locale et son fuseau
    epoque = int(datetime.datetime(2026, 12, 4, 10, 0, 0, tzinfo=PARIS).timestamp())
    d = php('echo implode(" | ", [metricool_date(["dateTime" => "2026-12-04T10:00:00", "timezone" => "Asia/Singapore"]), metricool_date(["dateTime" => "2026-12-04T10:00:00", "timezone" => "Europe/Paris"]),'
            ' metricool_date("2026-12-04T10:00:00Z"), metricool_date("2026-12-04T10:00:00"), metricool_date(%d), metricool_date(%d * 1000), (string) metricool_date(null)]);' % (epoque, epoque))
    verifier(d == '2026-12-04 03:00:00 | 2026-12-04 10:00:00 | 2026-12-04 11:00:00 | 2026-12-04 10:00:00 | 2026-12-04 10:00:00 | 2026-12-04 10:00:00 |',
             'metricool_date convertit l\'heure locale d\'un fuseau (Singapour 10 h → Paris 3 h), garde celle de Paris, lit « …Z », un horodatage en secondes ou en millisecondes : ' + d)
    # ---- le relevé complet range toujours les publications ; le rapprochement passe par la ressemblance
    id1, t = creer('instagram', 'Annonce · essai 28', TEXTE, 60)
    etat(comptes={'instagram': [post_compte('instagram', 'ig-rel1', t + datetime.timedelta(minutes=3), TEXTE + ' #Ravel #Debussy', 'https://www.instagram.com/p/rel1/')], 'facebook': [], 'linkedin': []})
    b = json.loads(php('echo json_encode(metricool_relever(7), JSON_UNESCAPED_UNICODE);'))
    a = lire(id1)
    verifier(b['nouvelles'] == 1 and b['reseaux'].get('instagram') == 1 and b['rapprochees'] == 1 and a['statut'] == 'publiee' and a['lien'] == 'https://www.instagram.com/p/rel1/',
             'le relevé complet range la publication et la rapproche de l\'action malgré les mots-dièse ajoutés (%s)' % json.dumps({k: b[k] for k in ('nouvelles', 'rapprochees')}))
    verifier(a['controle'] == 'ok' and a['controle_code'] == 'retrouvee' and 'relevé des publications' in a['controle_message'], 'et il en prend note dans le contrôle : « %s »' % a['controle_message'])
    nettoyer()
    # ---- un texte trop différent n'est pas rapproché
    id2, t = creer('instagram', 'Annonce · essai 29', TEXTE, 60)
    etat(comptes={'instagram': [post_compte('instagram', 'ig-rel2', t + datetime.timedelta(minutes=3), TEXTE_AUTRE, 'https://www.instagram.com/p/rel2/')], 'facebook': [], 'linkedin': []})
    b = json.loads(php('echo json_encode(metricool_relever(7), JSON_UNESCAPED_UNICODE);'))
    verifier(b['rapprochees'] == 0 and lire(id2)['statut'] == 'programmee', 'un texte trop différent n\'est pas rapproché')
    nettoyer()
    etat()


def cas_cron_et_web():
    print('Le script du cron, et le tableau de bord sans cron')
    php('reglage_ecrire("nuit_le", date("Y-m-d"));')          # aucun travail de nuit pendant l'essai (il lancerait la veille, le relevé…)
    env = {k: v for k, v in os.environ.items() if not k.startswith('METRICOOL_')}
    env.update({'METRICOOL_URL': URL, 'METRICOOL_JETON': JETON, 'METRICOOL_UTILISATEUR': '42'})
    # ---- le cron, tel qu'on le lance
    id1, t = creer('instagram', 'Annonce · essai 30', TEXTE, 30)
    etat(programmes=[post_programme(150, t, TEXTE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai150/')])
    r = subprocess.run([PHP, os.path.join(RACINE, 'pupitre', 'cron', 'taches.php')], capture_output=True, text=True, env=env, timeout=180)
    sorties.append(r.stdout + r.stderr)
    verifier(r.returncode == 0 and '1 publication contrôlée sur Metricool' in r.stdout and lire(id1)['controle'] == 'ok', 'le cron contrôle les publications échues et le dit : « %s »' % ' / '.join(l[9:] for l in r.stdout.splitlines() if 'Metricool' in l))
    verifier(not [x for x in alertes() if x['type'] == 'parution'], 'sans alerte, puisque tout est retrouvé')
    nettoyer()
    # ---- sur le web (le serveur intégré de PHP) : la page ne fait aucun appel réseau, elle lance le script du cron en arrière-plan
    id2, t = creer('instagram', 'Annonce · essai 31', TEXTE, 30)
    etat(programmes=[post_programme(151, t, TEXTE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai151/')])
    routeur = os.path.join(TRAVAIL, 'routeur.php')
    with open(routeur, 'w', encoding='utf-8') as f:
        f.write('<?php require "%s/pupitre/inclus/amorce.php"; header("Content-Type: text/plain"); echo json_encode(["sapi" => PHP_SAPI, "a_controler" => count(publications_a_controler()), "lance" => publications_controle_lancer()]);' % RACINE)
    s = socket.socket()
    s.bind(('127.0.0.1', 0))
    port = s.getsockname()[1]
    s.close()
    serveur = subprocess.Popen([PHP, '-S', '127.0.0.1:%d' % port, routeur], cwd=TRAVAIL, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        import urllib.request
        for _ in range(60):
            try:
                socket.create_connection(('127.0.0.1', port), timeout=0.5).close()
                break
            except OSError:
                time.sleep(0.25)
        vider()
        etat(latence=4, programmes=[post_programme(151, t, TEXTE, 'instagram', 'PUBLISHED', 'https://www.instagram.com/p/essai151/')])      # un Metricool lent : chaque réponse met quatre secondes
        debut = time.time()
        d = json.loads(urllib.request.urlopen('http://127.0.0.1:%d/' % port, timeout=60).read().decode())
        duree = time.time() - debut
        verifier(d['sapi'] == 'cli-server' and d['a_controler'] == 1 and d['lance'] == 0, 'sur le web, la page repère l\'action à contrôler et ne contrôle pas elle-même (%s)' % json.dumps(d))
        verifier(duree < 3.5 and lire(id2)['controle'] == '', 'et ne fait pas attendre le visiteur : la page répond en %.1f s alors que Metricool met quatre secondes à répondre' % duree)
        for _ in range(120):
            if lire(id2)['controle'] == 'ok':
                break
            time.sleep(0.25)
        verifier(lire(id2)['controle'] == 'ok' and lire(id2)['statut'] == 'publiee', 'le script du cron, lancé en arrière-plan par la page, a contrôlé ensuite : retrouvée')
        etat()
        d = json.loads(urllib.request.urlopen('http://127.0.0.1:%d/' % port, timeout=60).read().decode())
        verifier(d['a_controler'] == 0 and d['lance'] == 0, 'une fois tout contrôlé, la page ne lance plus rien')
    finally:
        serveur.terminate()
    nettoyer()
    etat()


def cas_migration_et_jeton():
    print('Migration réversible, jeton absent de toute trace')
    colonnes = lambda: sql_valeurs('bd_colonne("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = \'communications\' AND column_name LIKE \'controle%\' ORDER BY ordinal_position")')
    verifier(colonnes() == ['controle', 'controle_code', 'controle_message', 'controle_le'], 'la migration a posé controle, controle_code, controle_message, controle_le')
    # ---- elle se défait, et se rejoue : la migration 015 elle-même (« migrer.php --defaire » défait la DERNIÈRE migration passée, qui n'est plus celle-ci),
    # sans toucher aux autres ; ce que le contrôle avait rangé sur les actions (verdict, message, date) est mis de côté, puis remis
    sauve = sql_valeurs('bd_lignes("SELECT id, controle, controle_code, controle_message, controle_le FROM communications WHERE controle <> \'\'")')
    migration = lambda sens: php('$m = require migrations_disponibles()["015-controle-des-publications"]; ($m["%s"])();' % sens)
    migration('descendre')
    verifier(colonnes() == [], 'la migration se défait : les quatre colonnes sont retirées')
    migration('monter')
    verifier(colonnes() == ['controle', 'controle_code', 'controle_message', 'controle_le'], 'et se rejoue : les colonnes reviennent')
    for x in sauve:
        php('bd_modifier("communications", %s, ["id" => %d]);' % (pj({k: x[k] for k in ('controle', 'controle_code', 'controle_message', 'controle_le')}), int(x['id'])))
    # ---- le jeton n'est écrit nulle part
    traces = json.dumps(sql_valeurs('["alertes" => bd_lignes("SELECT message FROM alertes"), "journal" => bd_lignes("SELECT objet_libelle, avant, apres FROM journal WHERE id > %d"), "reglages" => bd_lignes("SELECT cle, valeur FROM reglages"), '
                                    '"actions" => bd_lignes("SELECT controle_message, notes, lien FROM communications")]' % BASE['journal']), ensure_ascii=False)
    journaux = ''
    dossier = os.path.join(RACINE, 'pupitre', 'stockage', 'journaux')
    if os.path.isdir(dossier):
        for f in os.listdir(dossier):
            chemin = os.path.join(dossier, f)
            if os.path.isfile(chemin):
                with open(chemin, encoding='utf-8', errors='replace') as h:
                    journaux += h.read()
    verifier(JETON not in traces and JETON not in journaux and not any(JETON in s for s in sorties), 'le jeton n\'apparaît ni dans les sorties, ni dans la base (alertes, journal, réglages, actions), ni dans les journaux fichiers')


# ---------------------------------------------------------------------------------------------------------
def main():
    reglé = php('echo implode(",", array_keys(array_filter(array_intersect_key(env_lire(RACINE . "/.env"), array_flip(["METRICOOL_JETON", "METRICOOL_UTILISATEUR", "METRICOOL_URL"])), "strlen")));', metricool=False)
    if reglé:
        print('(%s réglé dans pupitre/.env : cet essai ne tourne que sur un faux service, il est passé pour ne toucher à rien de réel)' % reglé)
        return 0
    demarrer_faux()
    try:
        preparer()
        # la ressemblance des textes d'essai tombe bien dans les classes voulues
        s = json.loads(php('echo json_encode([post_similarite(%s, %s), post_similarite(%s, %s), post_similarite(%s, %s)]);' % (pj(TEXTE), pj(TEXTE + ' #essai'), pj(TEXTE), pj(TEXTE_MODIFIE), pj(TEXTE), pj(TEXTE_AUTRE))))
        verifier(s[0] == 100 and 50 <= s[1] < 75 and s[2] < 50, 'ressemblance des textes d\'essai : identique %s, modifié %s, autre %s' % tuple(s))
        for cas in (cas_retrouvee, cas_attente_et_ko, cas_introuvable, cas_api, cas_cadence, cas_lot_et_fuseaux, cas_choix_du_post, cas_deux_actions_une_publication, cas_reseaux_et_statuts, cas_anticipe_et_inactif, cas_regression, cas_cron_et_web, cas_migration_et_jeton):
            cas()
    finally:
        try:
            restaurer()
        finally:
            if faux:
                faux.terminate()
    print('contrôle : ' + ('tout est conforme' if not echecs else '%d échec(s)' % len(echecs)))
    return 1 if echecs else 0


if __name__ == '__main__':
    sys.exit(main())
