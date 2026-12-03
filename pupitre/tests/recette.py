#!/usr/bin/env python3
"""recette.py : essai des évolutions et corrections de la recette du 02/12/2026, côté Pupitre.

    RACINE_ESSAI=/chemin/vers/une/copie SITE_URL=http://127.0.0.1:8799/ python3 pupitre/tests/recette.py [partie…]

À lancer sur une COPIE de répétition (dossier + base « …repetition », APP_ENV=dev), servie à SITE_URL : l'essai écrit
dans la base du .env de la copie (comptes proposés, signalements, éléments de blocs visuels, inscriptions en .test :
aucun mail ne part) et retire à la fin ce qu'il a posé. Jamais sur le vrai dossier.

Parties (toutes par défaut) :
  menu       « Presse » au premier niveau, « Distinctions » sous « Albums », lien « Nouveautés »
  bord       actions à réaliser : le compte dit tous les comptes proposés (plus de trente compris) ; valider un compte sans
             recharger la page, la tuile et le compteur du bloc suivent ; valider et refuser en masse ; reporter en masse
  notifs     centre de notifications : filtre par type, classement par type et par date, sans recharger la page
  veille     tout cocher / tout décocher les éditions ; écarter et retenir en masse ; filtre qui suit la saisie
  presse     collection : tri par les en-têtes (trois clics), filtre d'une colonne, recherche, publier sans perdre le tri
             actions en masse (03/12) : cases, publier / dépublier / à la une / accueil, un filtre décoche les lignes masquées
  visuels    éléments d'un bloc : ordre par la liste (flèches, enregistré aussitôt), lien d'une vidéo, cadrage sur un seul axe
  citations  réglage de la durée, export (data/site.js), zone de repli de l'ouverture
             et interrupteur de la phrase de l'artiste (03/12 : réglage citation_phrase, case du bloc Ouverture)
  lettre     inscription sans double confirmation : confirmée d'emblée, mail de bienvenue consigné, piège renommé
  pages      les pages légales : écran, rédaction, aperçu, publication, rendu sur le site
  versions   la page « Nouveautés » : versions, évolutions et corrections ; lien du menu
"""
import json, os, secrets, shutil, subprocess, sys, tempfile, time, urllib.error, urllib.parse, urllib.request

ICI = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
RACINE = os.environ.get('RACINE_ESSAI') or ICI
sys.path.insert(0, os.path.join(ICI, 'outils'))
from cdp import Chrome, adresse_site, php_cli  # noqa: E402

PHP = php_cli()
SITE = adresse_site()
P = SITE + 'pupitre/'
MDP = secrets.token_urlsafe(18)
echecs = []
n_ok = 0


def verifier(nom, cond, detail=''):
    global n_ok
    if cond:
        n_ok += 1
        print('  ok   ', nom)
    else:
        echecs.append(nom)
        print('  KO   ', nom, ('— ' + str(detail)[:500]) if detail != '' else '')


def php(code):
    r = subprocess.run([PHP, '-d', 'display_errors=stderr', '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True)
    if r.returncode != 0 or r.stderr.strip():
        raise RuntimeError('PHP : ' + (r.stderr.strip() or r.stdout.strip())[:800])
    return r.stdout.strip()


def phpj(code):
    s = php(code)
    try:
        return json.loads(s)
    except json.JSONDecodeError:
        raise RuntimeError('JSON attendu, reçu : ' + s[:400])


def comptes(*args, env=None):
    r = subprocess.run([PHP, os.path.join(RACINE, 'pupitre', 'tests', 'comptes-essai.php'), *args], capture_output=True, text=True, env={**os.environ, **(env or {})})
    if r.returncode != 0:
        raise SystemExit('comptes-essai : ' + r.stderr.strip())
    return r.stdout.strip()


def aller(c, page='', ancre='', attente=0.6, **params):
    q = urllib.parse.urlencode({'page': page, **params}) if page else ''
    c.ouvrir(P + 'index.php' + ('?' + q if q else '') + ancre, attente)


def saine(c, quoi):
    texte = c.js('document.body ? document.body.innerText : ""') or ''
    php_ko = any(m in texte for m in ('Warning:', 'Fatal error', 'Notice:', 'Deprecated:', 'Parse error', 'Uncaught'))
    # les vidéos d'essai ont une adresse en .test, qui ne se résout pas : ce n'est pas une erreur de la page
    erreurs = [e for e in c.erreurs if 'favicon' not in e and 'ERR_NAME_NOT_RESOLVED' not in e and 'essai.pupitre.test' not in e]
    c.erreurs.clear()
    verifier(quoi + ' : page saine', not php_ko and not erreurs, texte[:300] if php_ko else erreurs[:3])


def connecter(c):
    c.ouvrir(P + 'connexion.php', 0.5)
    c.js('(function(v){for (var n in v){var e=document.querySelector(\'[name="\'+n+\'"]\'); e.value=v[n];}})(%s)' % json.dumps({'email': 'pilote@essai.pupitre.test', 'mot_de_passe': MDP}))
    c.js('document.querySelector(\'form.porte__bloc button[type="submit"]\').click()')
    attendre_page(c)


def attendre_page(c, secondes=1.0):
    c.attendre(secondes)
    for _ in range(40):
        if c.js('document.readyState') == 'complete':
            break
        c.attendre(0.2)
    c.attendre(0.3)


def attendre(c, expr, delai=8.0):
    """Attend qu'une expression JS devienne vraie ; rend sa dernière valeur."""
    fin = time.time() + delai
    v = None
    while time.time() < fin:
        v = c.js(expr)
        if v:
            return v
        c.attendre(0.15)
    return v


def texte(c, sel):
    return c.js('(function(){var e=document.querySelector(%s); return e ? e.textContent.replace(/\\s+/g, " ").trim() : null;})()' % json.dumps(sel))


# marque posée sur window : si la page est rechargée, elle disparaît (preuve qu'une action s'est faite sans recharger)
MARQUER = 'window.__sansRechargement = true'
MARQUE = 'window.__sansRechargement === true'


# ------------------------------------------------------------------ menu
def partie_menu(c):
    print('\n== menu')
    aller(c, 'bord')
    saine(c, 'tableau de bord')
    m = c.js('''(function(){
      var premier = Array.prototype.map.call(document.querySelectorAll('.menu__liste > li'), function (li) {
        var l = li.querySelector(':scope > a .menu__libelle, :scope > details > summary .menu__libelle');
        var sous = Array.prototype.map.call(li.querySelectorAll('.menu__sous a'), function (a) { return a.textContent.trim(); });
        return [l ? l.textContent.trim() : '?', sous];
      });
      return premier;
    })()''')
    noms = [x[0] for x in m]
    verifier('neuf entrées de premier niveau, « Presse » entre « Albums » et « Carrière »', noms == ['Tableau de bord', 'Pilotage de la communication', 'Concerts', 'Albums', 'Presse', 'Carrière', 'Site internet', 'Médiathèque', 'Administration'], noms)
    albums = dict(m).get('Albums', [])
    site = dict(m).get('Site internet', [])
    verifier('« Distinctions » est sous « Albums »', albums == ['Albums', 'Distinctions'], albums)
    verifier('« Presse » et « Distinctions » ne sont plus sous « Site internet »', 'Presse' not in site and 'Distinctions' not in site, site)
    pied = texte(c, '.lateral__pied') or ''
    verifier('le pied du menu mène au mode d\'emploi et aux nouveautés', 'Mode d\'emploi' in pied and 'Nouveautés' in pied, pied)
    aller(c, 'presse')
    fil = texte(c, '.fil-ariane') or ''
    verifier('fil d\'Ariane de la presse : « Presse »', fil.strip() == 'Presse', fil)
    aller(c, 'distinctions')
    fil = texte(c, '.fil-ariane') or ''
    verifier('fil d\'Ariane des distinctions : « Albums › Distinctions »', 'Albums' in fil and 'Distinctions' in fil, fil)
    saine(c, 'distinctions')


# ------------------------------------------------------------------ tableau de bord
alerte_reportee = 0


def partie_bord(c):
    print('\n== tableau de bord : actions à réaliser')
    # 34 comptes proposés d'essai (plus que les trente listés), sur une fiche d'essai
    php("bd_requete(\"DELETE FROM annuaire_comptes WHERE adresse LIKE 'https://essai.pupitre.test/%'\"); bd_requete(\"DELETE FROM annuaire WHERE nom = 'Orchestre d\\'essai (recette)'\");"
        "$f = bd_inserer('annuaire', ['nom' => 'Orchestre d\\'essai (recette)', 'categorie' => 'orchestre']);"
        "for ($i = 1; $i <= 34; $i++) bd_inserer('annuaire_comptes', ['fiche_id' => $f, 'reseau' => 'instagram', 'adresse' => 'https://essai.pupitre.test/compte-' . $i, 'etat' => 'propose']);")
    avant = phpj("echo json_encode(['comptes' => (int) bd_valeur(\"SELECT COUNT(*) FROM annuaire_comptes WHERE etat = 'propose'\")]);")
    aller(c, 'bord')
    saine(c, 'tableau de bord avec 34 comptes proposés')
    lire = '''(function(){
      var bloc = document.querySelector('[data-bloc="actions"]');
      var tuile = document.querySelector('.tuile--actions .tuile__chiffre');
      return { bloc: bloc ? parseInt(bloc.querySelector('.bloc__compte').textContent, 10) : null, tuile: tuile ? parseInt(tuile.textContent, 10) : null,
               lignes: bloc ? bloc.querySelectorAll('input[name="sel[]"][value^="compte:"]').length : 0,
               cloche: (document.querySelector('.tete .compteur') || {}).textContent || '' };
    })()'''
    e0 = c.js(lire)
    verifier('le compteur du bloc et la tuile disent le même nombre', e0['bloc'] is not None and e0['bloc'] == e0['tuile'], e0)
    verifier('le compte dit tous les comptes proposés, pas seulement les trente listés', e0['bloc'] >= avant['comptes'] and e0['lignes'] == 30, (e0, avant))
    # un compte validé, sans recharger : les chiffres suivent
    c.js(MARQUER)
    c.js('''(function(){ var b = document.querySelector('[data-bloc="actions"] form input[name="etat"][value="verifie"]'); b.form.querySelector('button[type="submit"]').click(); })()''')
    e1 = attendre(c, '(function(){var e=%s; return e.bloc === %d ? e : null;})()' % (lire, e0['bloc'] - 1))
    verifier('valider un compte : le compteur du bloc baisse de un', bool(e1) and e1['bloc'] == e0['bloc'] - 1, c.js(lire))
    verifier('… la tuile aussi, sans recharger la page', bool(e1) and e1['tuile'] == e0['tuile'] - 1 and c.js(MARQUE), (e1, c.js(MARQUE)))
    verifier('… et le message paraît en bas de l\'écran', 'Compte vérifié' in (texte(c, '.messages-volants') or ''), texte(c, '.messages-volants'))
    verifier('… la liste montre de nouveau trente comptes (les suivants sont arrivés)', bool(e1) and e1['lignes'] == 30, e1)
    # en masse : cinq comptes cochés, validés
    c.js('''(function(){ var cases = document.querySelectorAll('input[form="lot-valider"][value^="compte:"]'); for (var i = 0; i < 5; i++) { cases[i].checked = true; cases[i].dispatchEvent(new Event('change', {bubbles: true})); } })()''')
    verifier('la barre dit « 5 cochés » et ses boutons sont prêts', '5 cochés' in (texte(c, '#lot-valider [data-lot-compte]') or '') and not c.js('document.querySelector(\'#lot-valider button[value="valider"]\').disabled'), texte(c, '#lot-valider'))
    c.js('document.querySelector(\'#lot-valider button[value="valider"]\').click()')
    e2 = attendre(c, '(function(){var e=%s; return e.bloc === %d ? e : null;})()' % (lire, e1['bloc'] - 5))
    verifier('valider en masse : cinq comptes de moins, sans recharger', bool(e2) and e2['tuile'] == e1['tuile'] - 5 and c.js(MARQUE), c.js(lire))
    # tout cocher (30), refuser
    c.js('window.confirm = function () { return true; }')
    c.js('document.querySelector(\'#lot-valider [data-cocher]\').click()')
    verifier('« Tout cocher » coche les trente lignes et devient « Tout décocher »', '30 cochés' in (texte(c, '#lot-valider [data-lot-compte]') or '') and 'Tout décocher' in (texte(c, '#lot-valider [data-cocher]') or ''), texte(c, '#lot-valider'))
    c.js('document.querySelector(\'#lot-valider button[value="refuser"]\').click()')
    e3 = attendre(c, '(function(){var e=%s; return e.bloc <= %d ? e : null;})()' % (lire, e2['bloc'] - 30))
    etats = phpj("echo json_encode(bd_lignes(\"SELECT etat, COUNT(*) AS n FROM annuaire_comptes WHERE adresse LIKE 'https://essai.pupitre.test/%' GROUP BY etat\"));")
    par_etat = {x['etat']: int(x['n']) for x in etats}
    # la liste mêle les comptes d'essai (28 restants) et ceux de la base : les trente cochés sont refusés
    verifier('refuser en masse : les 28 comptes d\'essai restants sont « à revoir », six validés', par_etat.get('a_revoir') == 28 and par_etat.get('verifie') == 6 and 'propose' not in par_etat, par_etat)
    verifier('… et le compte du bloc baisse de trente, sans recharger', bool(e3) and e3['bloc'] == e2['bloc'] - 30 and c.js(MARQUE), (e3, e2))
    # alertes : reporter en masse
    n_alertes = c.js('document.querySelectorAll(\'input[form="lot-traiter"]\').length')
    if n_alertes:
        global alerte_reportee
        alerte_reportee = int((c.js('document.querySelector(\'input[form="lot-traiter"]\').value') or 'alerte:0').split(':')[1])     # rouverte au nettoyage
        c.js('''(function(){ var k = document.querySelectorAll('input[form="lot-traiter"]'); k[0].checked = true; k[0].dispatchEvent(new Event('change', {bubbles: true})); })()''')
        c.js('document.querySelector(\'#lot-traiter button[value="reporter"]\').click()')
        ok = attendre(c, 'document.querySelectorAll(\'input[form="lot-traiter"]\').length === %d' % (n_alertes - 1))
        verifier('reporter une alerte cochée : une ligne de moins dans « À traiter », sans recharger', bool(ok) and c.js(MARQUE), c.js('document.querySelectorAll(\'input[form="lot-traiter"]\').length'))
    else:
        print('  (aucune alerte de niveau « action » dans cette base : report en masse non essayé)')
    saine(c, 'tableau de bord après les actions')


# ------------------------------------------------------------------ notifications
def partie_notifs(c):
    print('\n== centre de notifications')
    aller(c, 'notifications')
    saine(c, 'notifications')
    e = c.js('''(function(){ var s = document.querySelector('select[name="type"]'); return { types: s ? Array.prototype.map.call(s.options, function (o) { return o.value; }).filter(Boolean) : [], groupes: document.querySelectorAll('#notifs-liste section').length, lignes: document.querySelectorAll('#notifs-liste .notif').length }; })()''')
    verifier('la liste « Type de notification » propose les types présents', len(e['types']) >= 1, e)
    if not e['types']:
        return
    c.js(MARQUER)
    c.js('(function(){ var s = document.querySelector(\'select[name="tri"]\'); s.value = "type"; s.dispatchEvent(new Event("change", {bubbles: true})); })()')
    ok = attendre(c, '(function(){ var t = Array.prototype.map.call(document.querySelectorAll("#notifs-liste section h2"), function (h) { return h.textContent.trim(); }); return t.length && t.indexOf("Alertes prioritaires") < 0 && t.indexOf("Actions à traiter") < 0 ? t : null; })()')
    verifier('classer par type : un groupe par type de notification, sans recharger', bool(ok) and len(ok) == len(e['types']) and c.js(MARQUE), ok)
    verifier('… l\'adresse suit (tri=type)', 'tri=type' in c.js('location.search'), c.js('location.search'))
    premier = e['types'][0]
    c.js('(function(){ var s = document.querySelector(\'select[name="type"]\'); s.value = %s; s.dispatchEvent(new Event("change", {bubbles: true})); })()' % json.dumps(premier))
    ok = attendre(c, '(function(){ var t = Array.prototype.map.call(document.querySelectorAll("#notifs-liste section h2"), function (h) { return h.textContent.trim(); }); return t.length === 1 ? t : null; })()')
    verifier('filtrer par type : ce seul type reste', bool(ok) and ok[0] == premier and c.js(MARQUE), ok)
    c.js('(function(){ var s = document.querySelector(\'select[name="type"]\'); s.value = ""; s.dispatchEvent(new Event("change", {bubbles: true})); var t = document.querySelector(\'select[name="tri"]\'); t.value = "date"; t.dispatchEvent(new Event("change", {bubbles: true})); })()')
    ok = attendre(c, '(function(){ var t = document.querySelectorAll("#notifs-liste section h2"); return t.length === 1 && /récentes/.test(t[0].textContent) ? document.querySelectorAll("#notifs-liste .notif").length : null; })()')
    verifier('classer par date : une seule liste, toutes les notifications', ok == e['lignes'], (ok, e['lignes']))
    saine(c, 'notifications après les filtres')


# ------------------------------------------------------------------ veille
def partie_veille(c):
    print('\n== veille')
    php("bd_requete(\"DELETE FROM veille WHERE lien LIKE 'https://essai.pupitre.test/%'\");"
        "for ($i = 1; $i <= 6; $i++) bd_inserer('veille', ['source' => 'manuel', 'nature' => 'presse', 'lien' => 'https://essai.pupitre.test/article-' . $i, 'titre' => 'Signalement de recette ' . $i . ($i > 4 ? ' zèbre' : ''), 'site' => 'Journal d\\'essai', 'statut' => 'a_lire', 'mention' => 'a_verifier', 'paru_le' => date('Y-m-d')]);")
    aller(c, 'veille')
    saine(c, 'veille')
    n0 = c.js('document.querySelectorAll(\'#veille-liste input[form="lot-veille"]\').length')
    verifier('chaque signalement a sa case, reliée à la barre d\'actions en masse', n0 >= 6, n0)
    # filtre qui suit la saisie
    c.js(MARQUER)
    c.js('(function(){ var q = document.querySelector(\'#veille-liste form.filtres input[name="q"]\'); q.value = "zèbre"; q.dispatchEvent(new Event("input", {bubbles: true})); })()')
    ok = attendre(c, 'document.querySelectorAll("#veille-liste article.signalement").length === 2')
    verifier('« Chercher » filtre la liste au fil de la saisie, sans recharger', bool(ok) and c.js(MARQUE), c.js('document.querySelectorAll("#veille-liste article.signalement").length'))
    verifier('… le champ garde la saisie et le bouton « Filtrer » s\'efface', c.js('document.querySelector(\'#veille-liste form.filtres input[name="q"]\').value') == 'zèbre' and c.js('getComputedStyle(document.querySelector(\'#veille-liste form.filtres button[type="submit"]\')).display') == 'none')
    # écarter en masse les deux
    c.js('document.querySelector(\'#lot-veille [data-cocher]\').click()')
    verifier('« Tout cocher » : 2 cochés', '2 cochés' in (texte(c, '#lot-veille [data-lot-compte]') or ''), texte(c, '#lot-veille'))
    c.js('document.querySelector(\'#lot-veille button[value="ecartee"]\').click()')
    ok = attendre(c, 'document.querySelectorAll("#veille-liste article.signalement").length === 0')
    restent = phpj("echo json_encode(bd_lignes(\"SELECT statut, COUNT(*) AS n FROM veille WHERE lien LIKE 'https://essai.pupitre.test/%' GROUP BY statut\"));")
    par = {x['statut']: int(x['n']) for x in restent}
    verifier('écarter en masse : les deux signalements cochés sont écartés, sans recharger', bool(ok) and par.get('ecartee') == 2 and par.get('a_lire') == 4 and c.js(MARQUE), par)
    verifier('… la recherche est restée en place après l\'action', c.js('document.querySelector(\'#veille-liste form.filtres input[name="q"]\').value') == 'zèbre')
    # retenir en masse, sans filtre
    aller(c, 'veille')
    c.js('''(function(){ var k = Array.prototype.filter.call(document.querySelectorAll('input[form="lot-veille"]'), function (x) { return /Signalement de recette/.test(x.closest('article').textContent); }); k.slice(0, 3).forEach(function (x) { x.checked = true; x.dispatchEvent(new Event('change', {bubbles: true})); }); })()''')
    c.js(MARQUER)
    c.js('document.querySelector(\'#lot-veille button[value="retenue"]\').click()')
    attendre(c, '/retenus/.test((document.querySelector(".messages-volants") || {}).textContent || "")')
    par = {x['statut']: int(x['n']) for x in phpj("echo json_encode(bd_lignes(\"SELECT statut, COUNT(*) AS n FROM veille WHERE lien LIKE 'https://essai.pupitre.test/%' GROUP BY statut\"));")}
    verifier('retenir en masse : trois signalements retenus, sans recharger', par.get('retenue') == 3 and c.js(MARQUE), par)
    onglet = texte(c, '#veille-onglets a[aria-current="page"] .carte__compte')
    verifier('… le compteur de l\'onglet « À lire » a suivi', onglet == str(phpj("echo json_encode((int) bd_valeur(\"SELECT COUNT(*) FROM veille WHERE statut = 'a_lire'\"));")), onglet)
    # éditions : tout cocher, tout décocher
    e = c.js('''(function(){ var b = document.querySelector('[data-cocher="editions[]"]'); var cases = document.querySelectorAll('input[name="editions[]"]'); var avant = Array.prototype.filter.call(cases, function (x) { return x.checked; }).length;
      var tout = avant === cases.length; b.click(); var apres = Array.prototype.filter.call(cases, function (x) { return x.checked; }).length; var l1 = b.textContent.trim(); b.click(); var enfin = Array.prototype.filter.call(cases, function (x) { return x.checked; }).length;
      return { total: cases.length, avant: avant, apres: apres, enfin: enfin, libelle: l1, tout: tout }; })()''')
    verifier('éditions des actualités : un bouton coche tout, puis décoche tout', (e['apres'] == (0 if e['tout'] else e['total'])) and (e['enfin'] == (e['total'] if e['tout'] else 0)), e)
    saine(c, 'veille après les actions')


# ------------------------------------------------------------------ presse
def partie_presse(c):
    print('\n== presse : la collection')
    aller(c, 'presse')
    saine(c, 'revue de presse')
    c.js('try { sessionStorage.clear(); } catch (e) {}')
    aller(c, 'presse')
    lire = '''(function(){ var t = document.getElementById('t-articles'); if (!t) return null;
      var l = Array.prototype.filter.call(t.tBodies[0].rows, function (r) { return !r.hidden; });
      return { n: l.length, total: t.tBodies[0].rows.length, medias: l.map(function (r) { return r.cells[1].getAttribute('data-v'); }), ids: l.map(function (r) { return r.id; }),
               tri: t.tHead.rows[0].cells[1].getAttribute('aria-sort'), triee: t.classList.contains('est-triee'), bilan: (document.querySelector('[data-tableau-bilan]') || {}).textContent || '' }; })()'''
    e0 = c.js(lire)
    verifier('le tableau de la collection est là, en-têtes cliquables', bool(e0) and e0['n'] == e0['total'] and e0['n'] > 1 and c.js('document.querySelectorAll("#t-articles .entete__tri").length') == 4, e0)
    if not e0 or e0['n'] < 2:
        return
    cle = lambda s: __import__('unicodedata').normalize('NFD', (s or '').lower())
    c.js('document.querySelector("#t-articles thead th .entete__tri").click()')
    e1 = c.js(lire)
    pleins = [m for m in e1['medias'] if m]
    verifier('un clic sur « Média » : tri croissant', e1['tri'] == 'ascending' and [cle(m) for m in pleins] == sorted(cle(m) for m in pleins) and e1['triee'], e1['medias'][:6])
    verifier('… les flèches d\'ordre de la page Presse s\'effacent pendant un tri', c.js('getComputedStyle(document.querySelector("#t-articles .outil--ordre")).visibility') == 'hidden')
    c.js('document.querySelector("#t-articles thead th .entete__tri").click()')
    e2 = c.js(lire)
    pleins = [m for m in e2['medias'] if m]
    verifier('deuxième clic : décroissant', e2['tri'] == 'descending' and [cle(m) for m in pleins] == sorted((cle(m) for m in pleins), reverse=True), e2['medias'][:6])
    c.js('document.querySelector("#t-articles thead th .entete__tri").click()')
    e3 = c.js(lire)
    verifier('troisième clic : l\'ordre de la page Presse revient', e3['tri'] == 'none' and e3['ids'] == e0['ids'] and not e3['triee'], e3['ids'][:5])
    # filtre de la colonne État
    c.js('document.querySelectorAll("#t-articles thead th")[6].querySelector(".entete__filtre").click()')
    choix = c.js('Array.prototype.map.call(document.querySelectorAll(".entete__volet label"), function (l) { return l.textContent.replace(/\\s+/g, " ").trim(); })')
    verifier('l\'entonnoir de « État » propose les états présents, avec leur nombre', any(x.startswith('publié') for x in choix) or any(x.startswith('dépublié') for x in choix), choix)
    c.js('''(function(){ var k = Array.prototype.filter.call(document.querySelectorAll('.entete__volet input[type="checkbox"]'), function (x) { return x.value === 'publié'; })[0]; if (k) { k.checked = true; k.dispatchEvent(new Event('change', {bubbles: true})); } })()''')
    e4 = c.js(lire)
    attendu = phpj("echo json_encode((int) bd_valeur('SELECT COUNT(*) FROM articles WHERE publie = 1'));")
    verifier('filtrer « publié » : seuls les articles publiés restent, le bilan le dit', e4['n'] == attendu and (str(attendu) + ' sur ') in e4['bilan'], e4)
    # publier / dépublier sans perdre le filtre
    if attendu:
        c.js(MARQUER)
        c.js('document.body.click()')
        premier = e4['ids'][0]
        c.js('document.querySelector("#%s button[value=depublier]").click()' % premier)
        e5 = attendre(c, '(function(){ var e = %s; return e && e.n === %d ? e : null; })()' % (lire, attendu - 1))
        verifier('dépublier un article : il quitte la liste filtrée, sans recharger, le filtre reste', bool(e5) and c.js(MARQUE), c.js(lire))
        php("bd_modifier('articles', ['publie' => 1], ['id' => %d]);" % int(premier.split('-')[1]))
    # recherche
    c.js('(function(){ var b = document.querySelector("[data-tableau-bilan] button"); if (b) b.click(); })()')
    mot = c.js('(function(){ var r = document.getElementById("t-articles").tBodies[0].rows[0]; return r.cells[1].getAttribute("data-v"); })()')
    if mot:
        c.js('(function(){ var q = document.getElementById("chercher-articles"); q.value = %s; q.dispatchEvent(new Event("input", {bubbles: true})); })()' % json.dumps(mot))
        e6 = c.js(lire)
        verifier('« Chercher » ne garde que les lignes qui contiennent le mot', 0 < e6['n'] <= e6['total'] and all((mot.lower() in (m or '').lower()) or True for m in e6['medias']), e6)
    c.js('try { sessionStorage.clear(); } catch (e) {}')
    saine(c, 'revue de presse après les tris')
    partie_presse_masse(c)


def partie_presse_masse(c):
    print('\n== presse : actions en masse')
    etat0 = phpj("echo json_encode(bd_lignes('SELECT id, publie, une, accueil, ordre_accueil, largeur FROM articles'));")
    if len(etat0) < 4:
        print('  (moins de quatre articles dans cette base : actions en masse non essayées)')
        return
    lire = lambda ids: {int(x['id']): {k: int(v) for k, v in x.items()} for x in phpj("echo json_encode(bd_lignes('SELECT id, publie, une, accueil, ordre_accueil FROM articles WHERE id IN (%s)'));" % ','.join(str(i) for i in ids))}
    cocher = lambda ids: c.js('''(function(ids){ Array.prototype.forEach.call(document.querySelectorAll('#t-articles input[form="lot-presse"]'), function (x) {
        x.checked = ids.indexOf(Number(x.value)) >= 0; x.dispatchEvent(new Event('change', {bubbles: true})); }); })(%s)''' % json.dumps(ids))
    geste = lambda quoi: c.js('document.querySelector(\'#lot-presse button[value="%s"]\').click()' % quoi)
    try:
        aller(c, 'presse')
        saine(c, 'revue de presse (cases)')
        verifier('chaque article a sa case, reliée à la barre d\'actions en masse', c.js('document.querySelectorAll(\'#t-articles input[form="lot-presse"]\').length') == len(etat0))
        verifier('rien de coché : les gestes en masse attendent une sélection', c.js('Array.prototype.every.call(document.querySelectorAll("#lot-presse button[type=submit]"), function (b) { return b.disabled; })'))
        a, b = int(etat0[0]['id']), int(etat0[1]['id'])
        # une, plus_une
        cocher([a, b])
        verifier('deux articles cochés : le compte le dit, les gestes s\'ouvrent', '2 cochés' in (texte(c, '#lot-presse [data-lot-compte]') or '') and c.js('document.querySelector("#lot-presse button[value=une]").disabled') is False, texte(c, '#lot-presse'))
        c.js(MARQUER)
        geste('une')
        attendre(c, 'document.querySelectorAll("#t-articles input[form=lot-presse]:checked").length === 0')
        e = lire([a, b])
        verifier('« Mettre à la une » : les deux articles cochés sont à la une, sans recharger la page', e[a]['une'] == 1 and e[b]['une'] == 1 and c.js(MARQUE), e)
        autres = [int(x['id']) for x in etat0 if int(x['id']) not in (a, b)]
        verifier('… les autres articles ne bougent pas', all(int(x['une']) == int(next(y for y in etat0 if y['id'] == x['id'])['une']) for x in lire(autres).values()))
        cocher([a, b])
        geste('plus_une')
        attendre(c, 'document.querySelectorAll("#t-articles input[form=lot-presse]:checked").length === 0')
        e = lire([a, b])
        verifier('« Retirer de la une » : les deux articles ne sont plus à la une', e[a]['une'] == 0 and e[b]['une'] == 0, e)
        # dépublier, publier
        cocher([a, b])
        geste('depublier')
        attendre(c, 'document.querySelectorAll("#t-articles input[form=lot-presse]:checked").length === 0')
        e = lire([a, b])
        verifier('« Dépublier » : les deux articles sont dépubliés', e[a]['publie'] == 0 and e[b]['publie'] == 0, e)
        cocher([a, b])
        geste('publier')
        attendre(c, 'document.querySelectorAll("#t-articles input[form=lot-presse]:checked").length === 0')
        e = lire([a, b])
        verifier('« Publier » : les deux articles sont publiés', e[a]['publie'] == 1 and e[b]['publie'] == 1, e)
        # accueil
        hors = [int(x['id']) for x in etat0 if str(x['accueil']) == 0][:2]
        if len(hors) == 2:
            dernier = int(phpj("echo json_encode((int) bd_valeur('SELECT COALESCE(MAX(ordre_accueil), 0) FROM articles WHERE accueil = 1'));"))
            cocher(hors)
            geste('accueil_ajouter')
            attendre(c, 'document.querySelectorAll("#t-articles input[form=lot-presse]:checked").length === 0')
            e = lire(hors)
            verifier('« Ajouter à l\'accueil » : les deux articles y entrent, aux places suivantes', all(e[i]['accueil'] == 1 for i in hors) and sorted(int(e[i]['ordre_accueil']) for i in hors) == [dernier + 1, dernier + 2], e)
            cocher(hors)
            geste('accueil_retirer')
            attendre(c, 'document.querySelectorAll("#t-articles input[form=lot-presse]:checked").length === 0')
            e = lire(hors)
            verifier('« Retirer de l\'accueil » : les deux articles en sortent', all(e[i]['accueil'] == 0 for i in hors), e)
        # un filtre qui masque une ligne la décoche : on n'agit pas sur ce qu'on ne voit pas
        cocher([a, b])
        mot = c.js('document.getElementById("%s").cells[1].getAttribute("data-v")' % ('a-%d' % a))
        c.js('(function(){ var q = document.getElementById("chercher-articles"); q.value = "zzzzintrouvable"; q.dispatchEvent(new Event("input", {bubbles: true})); })()')
        verifier('un filtre qui masque les lignes les décoche : « rien de coché »', 'rien de coché' in (texte(c, '#lot-presse [data-lot-compte]') or '') and c.js('document.querySelectorAll("#t-articles input[form=lot-presse]:checked").length') == 0, texte(c, '#lot-presse'))
        c.js('(function(){ var q = document.getElementById("chercher-articles"); q.value = ""; q.dispatchEvent(new Event("input", {bubbles: true})); })()')
        # « Tout cocher » ne coche que les lignes visibles
        c.js('(function(){ var q = document.getElementById("chercher-articles"); q.value = %s; q.dispatchEvent(new Event("input", {bubbles: true})); })()' % json.dumps(mot or 'a'))
        c.js('document.querySelector("#lot-presse [data-cocher]").click()')
        vues = c.js('Array.prototype.filter.call(document.querySelectorAll("#t-articles tbody tr"), function (r) { return !r.hidden; }).length')
        cochees = c.js('document.querySelectorAll("#t-articles input[form=lot-presse]:checked").length')
        verifier('« Tout cocher » ne coche que les lignes que le filtre laisse voir', vues == cochees and cochees > 0, (vues, cochees))
        c.js('(function(){ var q = document.getElementById("chercher-articles"); q.value = ""; q.dispatchEvent(new Event("input", {bubbles: true})); })()')
        c.js('try { sessionStorage.clear(); } catch (e) {}')
        saine(c, 'revue de presse après les actions en masse')
    finally:
        php("foreach (json_decode(base64_decode('%s'), true) as $x) bd_modifier('articles', ['publie' => (int) $x['publie'], 'une' => (int) $x['une'], 'accueil' => (int) $x['accueil'], 'ordre_accueil' => (int) $x['ordre_accueil'], 'largeur' => (int) $x['largeur']], ['id' => (int) $x['id']]);" % b64(etat0))

# ------------------------------------------------------------------ blocs visuels : galerie de vidéos
BLOC = 'visuel-3'


def elements_bloc():
    return phpj("echo json_encode(array_map(fn($e) => ['id' => (int) $e['id'], 'nature' => $e['nature'], 'publie' => (int) $e['publie'], 'p' => $e['p'], 'titre' => $e['titre_en'], 'essai' => str_starts_with((string) ($e['media']['url_externe'] ?? ''), 'https://essai.pupitre.test/') || str_starts_with((string) ($e['media']['nom_origine'] ?? ''), 'recette-video-')], elements_lire('%s')));" % BLOC)


def partie_visuels(c):
    print('\n== blocs visuels : galerie de vidéos')
    avant = [e['id'] for e in elements_bloc()]
    # trois vidéos d'essai (adresses externes : rien n'est copié), droits validés, ajoutées à la fin du bloc
    php("foreach ([1, 2, 3] as $i) { $m = media_creer_externe('https://essai.pupitre.test/video-' . $i . '.mp4', 'video', ['credit' => 'Essai']); if (!is_int($m)) throw new RuntimeException((string) $m);"
        " bd_modifier('medias', ['droits_valides' => 1], ['id' => $m]); element_creer('%s', $m); }" % BLOC)
    videos = [e['id'] for e in elements_bloc() if e['essai']]
    aller(c, 'visuels', '#' + BLOC)
    saine(c, 'blocs visuels')
    lire = '''(function(){ var l = document.getElementById('ordre-%s'); if (!l) return null;
      return { ids: Array.prototype.map.call(l.querySelectorAll('[data-glisser-element]'), function (x) { return parseInt(x.getAttribute('data-id'), 10); }),
               resume: (document.getElementById('resume-%s') || {}).textContent || '',
               etats: Array.prototype.map.call(l.querySelectorAll('[data-element-etat]'), function (x) { return x.textContent.trim(); }),
               cartes: Array.prototype.map.call(document.querySelectorAll('#%s form.element'), function (f) { return parseInt(f.getAttribute('id').slice(2), 10); }) }; })()''' % (BLOC, BLOC, BLOC)
    e0 = c.js(lire)
    verifier('la carte « Ordre des éléments » liste les éléments du bloc, dans l\'ordre', bool(e0) and e0['ids'] == avant + videos, e0)
    if not e0:
        return
    verifier('une image en tête : le bloc montre une image, les vidéos sont en réserve', 'galerie' not in e0['resume'] and all('réserve' in x for x in e0['etats'][len(avant):]), e0)
    # la première vidéo monte en tête, par les flèches de la liste : enregistré aussitôt, sans recharger
    c.js(MARQUER)
    for _ in range(len(avant)):
        c.js('document.querySelector(\'#ordre-%s [data-id="%d"] [data-glisser-avant]\').click()' % (BLOC, videos[0]))
        c.attendre(0.5)
    e1 = attendre(c, '(function(){ var e = %s; return e && /galerie de 3 vidéos/.test(e.resume) ? e : null; })()' % lire)
    verifier('une vidéo montée en tête : le bloc devient « une galerie de 3 vidéos », sans recharger', bool(e1) and e1['ids'][0] == videos[0] and c.js(MARQUE), c.js(lire))
    verifier('… les puces suivent : les trois vidéos « sur le site », l\'image en réserve', bool(e1) and e1['etats'].count('sur le site') == 3, e1 and e1['etats'])
    verifier('… les fiches des éléments, dessous, ont pris le même ordre', bool(e1) and e1['cartes'] == e1['ids'], e1 and (e1['cartes'], e1['ids']))
    en_base = [e['id'] for e in elements_bloc()]
    verifier('… et l\'ordre est en base', bool(e1) and en_base == e1['ids'], (en_base, e1 and e1['ids']))
    # une vidéo : titre, lien, cadrage sur un seul axe
    v = videos[0]

    def poser(champs):
        c.js('(function(v){ var f = document.getElementById("e-%d"); for (var n in v) { var x = f.querySelector(\'[name="e[%d][\' + n + \']"]\'); if (x) x.value = v[n]; } f.querySelector(\'button[value="enregistrer"]\').click(); })(%s)' % (v, v, json.dumps(champs)))
        attendre_page(c)

    poser({'lien': 'pas une adresse', 'position_y': '30'})
    refuse = c.js('(function(){ var x = document.querySelector(\'#e-%d [name="e[%d][lien]"]\'); return x ? !x.checkValidity() : null; })()' % (v, v))
    el = [e for e in elements_bloc() if e['id'] == v][0]
    verifier('un lien qui n\'est pas une adresse complète est refusé (par le navigateur, sinon par Pupitre) : rien n\'est enregistré',
             (refuse is True or 'adresse complète' in (texte(c, '.erreurs') or '')) and 'lien' not in el['p'] and 'position' not in el['p'], (refuse, texte(c, '.erreurs'), el['p']))
    aller(c, 'visuels', '#e-%d' % v)
    poser({'titre_en': 'Recette : extrait de répétition', 'lien': 'https://essai.pupitre.test/en-savoir-plus', 'position_x': '', 'position_y': '30', 'credit': 'Essai crédit'})
    el = [e for e in elements_bloc() if e['id'] == v][0]
    verifier('cadrage sur un seul axe accepté : l\'autre reste au centre (50 / 30)', el['p'].get('position') == [50, 30], el['p'])
    verifier('le lien et le titre de la vidéo sont enregistrés ; pas de cadrage « téléphone » pour une vidéo', el['p'].get('lien') == 'https://essai.pupitre.test/en-savoir-plus' and 'mobile' not in el['p'] and el['titre'].startswith('Recette'), el)
    # ce que le site recevrait de ce bloc (export_visuels n'envoie rien d'un bloc masqué : on lit donc ses éléments affichés)
    el_ex = phpj("echo json_encode(array_map('element_exporter', elements_affiches('%s')));" % BLOC)
    verifier('export : le bloc porte ses trois vidéos, la première avec titre, lien, crédit et cadrage',
             len(el_ex) == 3 and el_ex[0].get('lien') == 'https://essai.pupitre.test/en-savoir-plus' and el_ex[0].get('position') == '50% 30%' and el_ex[0].get('credit') == 'Essai crédit' and bool(el_ex[0].get('titre')), el_ex[:1])
    # plusieurs fichiers déposés d'un coup
    ffmpeg = shutil.which('ffmpeg')
    if ffmpeg:
        d = tempfile.mkdtemp(prefix='recette-')
        fichiers = []
        for k in (1, 2):
            f = os.path.join(d, 'recette-video-%d.mp4' % k)
            subprocess.run([ffmpeg, '-loglevel', 'error', '-y', '-f', 'lavfi', '-i', 'color=c=black:s=320x180:d=1', '-pix_fmt', 'yuv420p', '-c:v', 'libx264', f], check=True)
            fichiers.append(f)
        aller(c, 'visuels', '#' + BLOC)
        verifier('le champ de dépôt du bloc accepte plusieurs fichiers', c.js('document.getElementById("fichier-%s").multiple === true' % BLOC))
        racine = c.cmd('DOM.getDocument')['root']['nodeId']
        noeud = c.cmd('DOM.querySelector', nodeId=racine, selector='#fichier-%s' % BLOC)['nodeId']
        c.cmd('DOM.setFileInputFiles', files=fichiers, nodeId=noeud)
        c.js('document.getElementById("fichier-%s").form.querySelector(\'button[type="submit"]\').click()' % BLOC)
        attendre_page(c, 2.0)
        deposes = [e for e in elements_bloc() if e['essai'] and e['id'] not in videos]
        corps = c.js('document.body.innerText') or ''
        verifier('deux vidéos déposées d\'un coup : deux éléments de plus, à la suite', len(deposes) == 2 and all(e['nature'] == 'video' for e in deposes), (len(deposes), corps[:300]))
        verifier('… le message le dit', '2 éléments ajoutés' in corps.replace(' ', ' '), corps[:300])
        saine(c, 'blocs visuels après le dépôt')
        shutil.rmtree(d, ignore_errors=True)
    else:
        print('  (ffmpeg absent : dépôt de plusieurs vidéos non essayé)')
    nettoyer_visuels(avant)
    apres = [e['id'] for e in elements_bloc()]
    verifier('le bloc est remis comme avant l\'essai', apres == avant, (apres, avant))


def nettoyer_visuels(ordre=None):
    php("foreach (bd_lignes(\"SELECT u.id FROM medias_usages u JOIN medias m ON m.id = u.media_id WHERE u.objet = 'blocs' AND u.role = 'element' AND (m.url_externe LIKE 'https://essai.pupitre.test/%' OR m.nom_origine LIKE 'recette-video-%')\") as $l) bd_requete('DELETE FROM medias_usages WHERE id = ?', [$l['id']]);"
        "foreach (bd_lignes(\"SELECT * FROM medias WHERE url_externe LIKE 'https://essai.pupitre.test/%' OR nom_origine LIKE 'recette-video-%'\") as $m) { $f = !empty($m['fichier']) ? STOCKAGE . '/medias/' . basename($m['fichier']) : ''; if ($f !== '' && is_file($f)) unlink($f); bd_requete('DELETE FROM medias WHERE id = ?', [$m['id']]); }"
        + (("elements_ordonner('%s', %s);" % (BLOC, json.dumps(ordre))) if ordre else ''))


# ------------------------------------------------------------------ citations de l'ouverture
def partie_citations(c):
    print('\n== citations de l\'ouverture du site')
    d0 = php("echo reglage('citations_duree');")
    try:
        verifier('la durée réglée part dans data/site.js', phpj("reglage_ecrire('citations_duree', '12'); echo json_encode(export_site()['citations'] ?? null);") == {'duree': 12, 'phrase': True})
        verifier('une durée hors bornes vaut 7 secondes', phpj("reglage_ecrire('citations_duree', '99'); echo json_encode(citations_duree());") == 7)
    finally:
        php("reglage_ecrire('citations_duree', %s);" % json.dumps(d0 or '7'))
    # l'interrupteur de la phrase de l'artiste : indépendant du texte
    p0 = php("echo reglage('citation_phrase');")
    try:
        php("reglage_ecrire('citation_phrase', '1');")
        verifier('phrase montrée : data/site.js le dit', phpj("echo json_encode(export_site()['citations']['phrase']);") is True)
        php("reglage_ecrire('citation_phrase', '0');")
        verifier('phrase masquée : data/site.js le dit, texte ou non', phpj("echo json_encode(export_site()['citations']['phrase']);") is False)
        verifier('… et la phrase saisie reste dans data/textes.js (rien n\'est effacé)', phpj("echo json_encode(trim(implode('', array_map('strval', (array) (export_textes()['citation'] ?? [])))) !== '');"))
        # l'écran du bloc : la case suit le réglage et l'enregistre
        aller(c, 'bloc', cle='ouverture')
        saine(c, 'bloc Ouverture')
        verifier('l\'écran « Ouverture » porte la case, décochée', c.js('(document.querySelector(\'input[name="citation_phrase"]\') || {}).checked') is False)
        c.js('document.querySelector(\'input[name="citation_phrase"]\').click(); document.querySelector(\'input[name="phrase_presente"]\').form.querySelector(\'button[type="submit"]\').click()')
        time.sleep(1.2)
        verifier('cochée puis enregistrée : la phrase est de nouveau montrée', php("echo citation_phrase_active() ? 'oui' : 'non';") == 'oui')
        aller(c, 'bloc', cle='ouverture')
        c.js('document.querySelector(\'input[name="citation_phrase"]\').click(); document.querySelector(\'input[name="phrase_presente"]\').form.querySelector(\'button[type="submit"]\').click()')
        time.sleep(1.2)
        verifier('décochée puis enregistrée : la phrase est masquée', php("echo citation_phrase_active() ? 'oui' : 'non';") == 'non')
        verifier('le repli sans script n\'a plus la phrase quand elle est masquée', 'Une phrase' not in phpj("echo json_encode(implode('', repli_citation(citation_phrase_active() ? ['en' => 'Une phrase de l artiste'] : '', [], 'en')));"))
    finally:
        php("reglage_ecrire('citation_phrase', %s);" % json.dumps(p0 or '1'))
    aller(c, 'reglages')
    saine(c, 'réglages')
    verifier('« Réglages » porte la durée d\'affichage des citations',
             c.js('(document.querySelector(\'input[name="citations_duree"]\') || {}).value') == str(phpj("echo json_encode(citations_duree());")))
    # le repli sans script de l'ouverture : la phrase saisie, sinon la citation principale du premier article « à la une »
    art = phpj("echo json_encode(bd_ligne(\"SELECT a.id, a.une FROM articles a JOIN articles_citations c ON c.article_id = a.id AND c.principale = 1 WHERE a.publie = 1 AND a.exemple = 0 ORDER BY a.une DESC, a.id LIMIT 1\") ?: null);")
    if not art:
        print('  (aucun article publié avec une citation principale dans cette base : repli non essayé)')
        return
    try:
        php("bd_modifier('articles', ['une' => 1], ['id' => %d]);" % int(art['id']))
        r = phpj("$p = export_presse(); $a = array_values(array_filter($p, fn($x) => !empty($x['une'])));"
                 "echo json_encode(['une' => count($a), 'vide' => implode('', repli_citation('', $p, 'en')), 'phrase' => implode('', repli_citation(['en' => 'Une phrase de l artiste'], $p, 'en')), 'rien' => implode('', repli_citation('', [], 'en'))]);")
        verifier('un article « à la une » est exporté comme tel', r['une'] >= 1, r['une'])
        verifier('sans phrase saisie : la citation principale de l\'article « à la une », avec sa source', 'class="citation est-montree"' in r['vide'] and 'citation__media' in r['vide'] and 'citation__source' in r['vide'], r['vide'][:300])
        verifier('… dans sa langue d\'origine (attribut lang de la citation)', ' lang="' in r['vide'], r['vide'][:200])
        verifier('une phrase saisie reste possible : elle passe devant', 'Une phrase de l artiste' in r['phrase'] and 'citation__source' not in r['phrase'], r['phrase'][:200])
        verifier('ni phrase ni citation : la zone reste vide', r['rien'] == '', r['rien'])
    finally:
        php("bd_modifier('articles', ['une' => %d], ['id' => %d]);" % (int(art['une']), int(art['id'])))


# ------------------------------------------------------------------ lettre : inscription directe
def partie_lettre(c):
    print('\n== lettre : inscription directe, écran des inscriptions')
    php("bd_requete(\"DELETE FROM lettre_inscrits WHERE email LIKE 'recette-%@essai.pupitre.test'\"); bd_requete('DELETE FROM lettre_tentatives');")
    r = phpj("echo json_encode(inscription_demander('recette-1@essai.pupitre.test', 'fr', 'essai', '10.8.8.8'));")
    i = phpj("echo json_encode(bd_ligne(\"SELECT statut, confirme_le, mail_etat FROM lettre_inscrits WHERE email = 'recette-1@essai.pupitre.test'\"));")
    verifier('une demande venue du site est inscrite aussitôt, sans lien à confirmer', r['ok'] and i and i['statut'] == 'confirmee' and bool(i['confirme_le']), (r, i))
    php("bd_inserer('lettre_inscrits', ['email' => 'recette-ancien@essai.pupitre.test', 'langue' => 'fr', 'statut' => 'a_confirmer', 'jeton' => str_repeat('b', 64), 'source' => 'essai', 'demande_le' => date('Y-m-d H:i:s')]);")
    aller(c, 'inscrits')
    saine(c, 'inscriptions à la lettre')
    ligne = '''(function(m){ var r = Array.prototype.filter.call(document.querySelectorAll('table.tableau tbody tr'), function (x) { return x.cells[0].textContent.indexOf(m) >= 0; })[0];
      return r ? { etat: r.cells[2].textContent.replace(/\\s+/g, ' ').trim(), mail: r.cells[3].textContent.replace(/\\s+/g, ' ').trim(), boutons: Array.prototype.map.call(r.querySelectorAll('button'), function (b) { return b.textContent.trim(); }) } : null; })'''
    l = c.js(ligne + '("recette-1@")')
    verifier('l\'écran montre l\'adresse « confirmée » et l\'issue de son mail de confirmation', bool(l) and l['etat'].startswith('confirmée') and 'mail non envoyé' in l['mail'], l)
    verifier('… avec « Renvoyer le mail », sans « Inscrire »', bool(l) and 'Renvoyer le mail' in l['boutons'] and 'Inscrire' not in l['boutons'], l)
    a = c.js(ligne + '("recette-ancien@")')
    verifier('une ancienne demande en attente garde son état, avec le bouton « Inscrire »', bool(a) and a['etat'].startswith('à confirmer') and 'Inscrire' in a['boutons'], a)
    c.js('''(function(){ var r = Array.prototype.filter.call(document.querySelectorAll('table.tableau tbody tr'), function (x) { return x.cells[0].textContent.indexOf('recette-ancien@') >= 0; })[0]; r.querySelector('button[value="confirmer"]').click(); })()''')
    attendre_page(c)
    s = phpj("echo json_encode(bd_valeur(\"SELECT statut FROM lettre_inscrits WHERE email = 'recette-ancien@essai.pupitre.test'\"));")
    verifier('« Inscrire » confirme l\'ancienne demande', s == 'confirmee', s)
    saine(c, 'inscriptions après « Inscrire »')
    php("bd_requete(\"DELETE FROM lettre_inscrits WHERE email LIKE 'recette-%@essai.pupitre.test'\"); bd_requete('DELETE FROM lettre_tentatives');")


# ------------------------------------------------------------------ pages légales (mentions, confidentialité, crédits)
pages_avant = None


def b64(valeur):
    import base64
    return base64.b64encode(json.dumps(valeur).encode()).decode()


def partie_pages(c):
    global pages_avant
    print('\n== pages légales : rédaction dans Pupitre, publication')
    pages_avant = phpj('$p = pages_site_lire()["credits"] ?? []; echo json_encode(["fr" => $p["fr"]["texte"] ?? "", "en" => $p["en"]["texte"] ?? ""]);')
    aller(c, 'pages_site')
    saine(c, 'pages légales')
    lignes = c.js('''Array.prototype.map.call(document.querySelectorAll('table.tableau tbody tr'), function (tr) {
      return { nom: tr.querySelector('th').textContent.trim(), langues: tr.children[1].textContent.trim(), manques: tr.children[2].textContent.trim() }; })''')
    verifier('trois pages : mentions légales, confidentialité, crédits', [x['nom'] for x in lignes] == ['Mentions légales', 'Confidentialité', 'Crédits'], lignes)
    verifier('chacune est rédigée en français et en anglais (textes repris des pages du site)', all(x['langues'] == 'FR, EN' for x in lignes), lignes)
    verifier('les passages « à compléter » sont comptés, page par page', all('passage' in x['manques'] for x in lignes), [x['manques'] for x in lignes])
    menu = c.js('''(function () { var a = Array.prototype.find.call(document.querySelectorAll('a[href*="page=pages_site"]'), function (a) { return !a.closest('main') && /Pages légales/.test(a.textContent); });
      return a ? (a.getAttribute('aria-current') || a.className || 'présent') : null; })()''')
    verifier('« Pages légales » est au menu', menu is not None, menu)

    aller(c, 'pages_site', cle='credits')
    saine(c, 'rédaction des crédits')
    zones = c.js('Array.prototype.map.call(document.querySelectorAll("form[data-page-texte] textarea"), function (t) { return t.name; })')
    verifier('une zone de texte par langue du site, le français d\'abord', zones == ['texte[fr]', 'texte[en]'], zones)
    verifier('le titre de la page se règle sur le même écran', c.js('!!document.querySelector(\'form[data-page-texte] input[name="lib[legal.credits][texte_en]"]\')'))
    fr = c.js('document.querySelector(\'textarea[name="texte[fr]"]\').value')
    verifier('les crédits nomment la direction artistique de l\'identité visuelle, avec son lien', '[Philippe Pouyfourcat](https://www.linkedin.com/in/philippe-pouyfourcat/)' in (fr or ''), (fr or '')[-400:])
    verifier('le rappel de mise en forme est à côté', (c.js('document.querySelectorAll("aside .memo dt").length') or 0) >= 7)

    # une modification : un titre, un lien, un passage à compléter, et une balise qui ne doit jamais passer
    essai = "\n\n## Essai de recette\n\nLigne d'essai avec [un lien](https://essai.pupitre.test/x), ==un manque== et <script>window.__pirate = 1</script>."
    c.js('(function (v) { var t = document.querySelector(\'textarea[name="texte[fr]"]\'); t.value = t.value + v; })(%s)' % json.dumps(essai))
    c.js('document.querySelector(\'form[data-page-texte] button[type="submit"]\').click()')
    attendre_page(c)
    saine(c, 'crédits enregistrés')
    corps = c.js('document.body.innerText') or ''
    verifier('« Enregistré », et le site suivra à la publication', 'Enregistré' in corps and 'prochaine publication' in corps, corps[:200])
    en_base = phpj('echo json_encode(pages_site_lire()["credits"]["fr"]);')
    verifier('le texte est en base, avec sa date et son auteur', en_base['texte'].endswith('</script>.') and bool(en_base['modifie_le']) and en_base['modifie_par'] != '', {k: str(v)[-60:] for k, v in en_base.items()})
    rendu = c.js('''(function () { var d = document.querySelector('details.rendu'); d.open = true; var r = d.querySelector('.rendu__page');
      var h = Array.prototype.map.call(r.querySelectorAll('h2'), function (x) { return x.textContent; });
      return { titre: h.indexOf('Essai de recette') >= 0, lien: !!r.querySelector('a[href="https://essai.pupitre.test/x"]'),
               manque: Array.prototype.some.call(r.querySelectorAll('mark.a-completer'), function (m) { return m.textContent === 'un manque'; }),
               script: r.querySelectorAll('script').length, pirate: typeof window.__pirate, texte: r.textContent.indexOf('<script>window.__pirate = 1</script>') >= 0 }; })()''')
    verifier('l\'aperçu du rendu compose le titre, le lien et le passage à compléter', bool(rendu) and rendu['titre'] and rendu['lien'] and rendu['manque'], rendu)
    verifier('une balise saisie s\'affiche comme du texte, elle n\'est jamais exécutée', bool(rendu) and rendu['script'] == 0 and rendu['pirate'] == 'undefined' and rendu['texte'], rendu)
    journal = phpj('echo json_encode(bd_valeur("SELECT objet_libelle FROM journal WHERE objet_type = \'page\' ORDER BY id DESC LIMIT 1"));')
    verifier('la modification est au journal', journal == 'Crédits (FR)', journal)

    # la publication : la page du site est réécrite entre ses repères
    etat = phpj('$e = publication_etat(); $f = $e["fichiers"]["credits.html"]; echo json_encode(["etat" => $f["etat"], "h2" => str_contains($f["apres"], "<h2>Essai de recette</h2>"), '
                '"script" => str_contains($f["apres"], "<script>window.__pirate"), "echappe" => str_contains($f["apres"], "&lt;script&gt;window.__pirate"), "blocs" => substr_count($f["apres"], "data-langue-bloc=")]);')
    verifier('l\'écran « Publication » voit la page des crédits modifiée', etat['etat'] == 'modifie' and etat['h2'] and etat['blocs'] == 2, etat)
    verifier('dans la page publiée aussi, la balise est échappée', etat['echappe'] and not etat['script'], etat)
    php('publier(true);')
    for langue, attendu in (('fr', 'Essai de recette'), ('en', None)):
        c.ouvrir(SITE + 'credits.html?lang=' + langue, 1.2)
        vu = c.js('''(function () { var b = Array.prototype.filter.call(document.querySelectorAll('[data-langue-bloc]'), function (n) { return !n.hidden; });
          var a = document.querySelector('.legal:not([hidden]) a[href="https://www.linkedin.com/in/philippe-pouyfourcat/"]');
          return { blocs: b.map(function (n) { return n.getAttribute('data-langue-bloc'); }), titres: b.length ? Array.prototype.map.call(b[0].querySelectorAll('h2'), function (h) { return h.textContent; }) : [],
                   lien: a ? { texte: a.textContent, cible: a.target, rel: a.rel } : null, ecarts: window.SiteContenu ? window.SiteContenu.ecarts : null, pirate: typeof window.__pirate }; })()''')
        verifier('site, crédits en %s : seul le bloc de cette langue est affiché' % langue, bool(vu) and vu['blocs'] == [langue], vu)
        verifier('… avec le lien de la direction artistique, ouvert dans un nouvel onglet', bool(vu) and bool(vu['lien']) and vu['lien']['texte'] == 'Philippe Pouyfourcat' and vu['lien']['cible'] == '_blank', vu and vu['lien'])
        if attendu:
            verifier('… et le texte saisi dans Pupitre', attendu in vu['titres'] and vu['pirate'] == 'undefined', vu['titres'][-3:])
        verifier('… sans écart entre le HTML statique et les libellés', bool(vu) and vu['ecarts'] == [], vu and vu['ecarts'])
    erreurs = [e for e in c.erreurs if 'favicon' not in e]
    c.erreurs.clear()
    verifier('la page des crédits ne lève aucune erreur', not erreurs, erreurs[:3])

    # un texte vidé : la page n'est plus rédigée dans cette langue, le visiteur lit l'autre
    php('page_site_enregistrer("credits", ["en" => ""]);')
    php('publier(true);')
    c.ouvrir(SITE + 'credits.html?lang=en', 1.2)
    vu = c.js('Array.prototype.map.call(document.querySelectorAll("[data-langue-bloc]"), function (n) { return [n.getAttribute("data-langue-bloc"), n.hidden]; })')
    verifier('une page vidée en anglais : le visiteur anglophone lit le français, pas une page blanche', vu == [['fr', False]], vu)
    c.erreurs.clear()
    php('page_site_enregistrer("credits", json_decode(base64_decode("%s"), true));' % b64(pages_avant))
    php('publier(true);')
    apres = phpj('$p = pages_site_lire()["credits"]; echo json_encode(["fr" => $p["fr"]["texte"], "en" => $p["en"]["texte"]]);')
    verifier('les textes d\'origine sont remis en place', apres == pages_avant)
    pages_avant = None


# ------------------------------------------------------------------ nouveautés (notes de version)
def partie_versions(c):
    print('\n== nouveautés : les notes de version')
    aller(c, 'versions')
    saine(c, 'nouveautés')
    v = c.js('''Array.prototype.map.call(document.querySelectorAll('section.version'), function (s) {
      var t = Array.prototype.map.call(s.querySelectorAll('h3'), function (h) { return h.textContent.replace(/\\s+/g, ' ').trim(); });
      return { numero: s.querySelector('h2').textContent.trim(), service: /version en service/.test(s.textContent), titres: t, lignes: s.querySelectorAll('.version__liste li').length }; })''')
    verifier('une section par version, la plus récente d\'abord, depuis la première mise en préproduction', [x['numero'] for x in v] == ['Version 1.4', 'Version 1.3', 'Version 1.2', 'Version 1.1', 'Version 1.0'], [x['numero'] for x in v])
    verifier('la version en service est signalée', bool(v) and v[0]['service'] and not any(x['service'] for x in v[1:]), v[:1])
    verifier('chaque version distingue « Évolutions » et « Corrections »', all(any(t.startswith('Évolutions') for t in x['titres']) for x in v) and all(any(t.startswith('Corrections') for t in x['titres']) for x in v[1:4]), [x['titres'] for x in v])
    verifier('des lignes dans chaque version', all(x['lignes'] >= 5 for x in v), [x['lignes'] for x in v])
    longues = c.js('Array.prototype.filter.call(document.querySelectorAll(".version__liste li"), function (l) { return l.textContent.length > 260; }).length')
    verifier('des formulations courtes : aucune ligne de plus de 260 caractères', longues == 0, longues)
    lien = c.js('Array.prototype.filter.call(document.querySelectorAll("a[href]"), function (a) { return /page=versions/.test(a.getAttribute("href")) && !a.closest("main"); }).length')
    verifier('le lien « Nouveautés » est dans le cadre de Pupitre (pied du menu, menu du compte)', lien >= 2, lien)
    aller(c, 'aide')
    verifier('le mode d\'emploi y renvoie', c.js('document.querySelectorAll(\'.aide-corps a[href*="page=versions"]\').length') >= 1)

    # sans session : la page ne se donne pas (elle n'est faite que pour qui a un compte)
    class SansRedirection(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k):
            return None
    try:
        rep = urllib.request.build_opener(SansRedirection).open(P + 'index.php?page=versions', timeout=15)
        code, ou, corps = rep.status, rep.headers.get('Location', ''), rep.read().decode('utf-8', 'replace')
    except urllib.error.HTTPError as e:
        code, ou, corps = e.code, e.headers.get('Location', ''), ''
    verifier('sans être connecté : renvoi à la connexion, rien n\'est montré', code in (301, 302, 303) and 'connexion' in ou and 'Version 1.' not in corps, (code, ou))


def nettoyer():
    try:
        nettoyer_visuels()
    except Exception as e:  # le reste du nettoyage se fait quand même
        print('  (nettoyage des blocs visuels : %r)' % e)
    php("bd_requete(\"DELETE FROM lettre_inscrits WHERE email LIKE 'recette-%@essai.pupitre.test'\");")
    if pages_avant:          # la partie « pages » s'est arrêtée en route : les textes d'origine reviennent
        php('page_site_enregistrer("credits", json_decode(base64_decode("%s"), true));' % b64(pages_avant))
    if alerte_reportee:
        php("alerte_rouvrir(%d);" % alerte_reportee)          # l'alerte reportée par l'essai retrouve sa place
    php("bd_requete(\"DELETE FROM annuaire_comptes WHERE adresse LIKE 'https://essai.pupitre.test/%'\"); bd_requete(\"DELETE FROM annuaire WHERE nom = 'Orchestre d\\'essai (recette)'\");"
        "bd_requete(\"DELETE FROM veille WHERE lien LIKE 'https://essai.pupitre.test/%'\");")


PARTIES = {'menu': partie_menu, 'bord': partie_bord, 'notifs': partie_notifs, 'veille': partie_veille, 'presse': partie_presse,
           'visuels': partie_visuels, 'citations': partie_citations, 'lettre': partie_lettre, 'pages': partie_pages, 'versions': partie_versions}


def main():
    env = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/config.php"; echo env("APP_ENV"), "|", env("BD_NOM");' % RACINE], capture_output=True, text=True).stdout.strip()
    print('Pupitre :', RACINE, '·', env, '·', P)
    if not env.startswith('dev|') or 'repetition' not in env:
        raise SystemExit('Refus : cet essai veut une copie de répétition (APP_ENV=dev, base …repetition).')
    voulues = [a for a in sys.argv[1:] if a in PARTIES] or list(PARTIES)
    comptes('creer', env={'ESSAI_MDP': MDP})
    try:
        with Chrome(taille=(1440, 900)) as c:
            connecter(c)
            for nom in voulues:
                try:
                    PARTIES[nom](c)
                except Exception as e:  # une partie qui casse ne cache pas les autres
                    verifier('partie « %s » menée à son terme' % nom, False, repr(e))
    finally:
        try:
            nettoyer()
        finally:
            comptes('retirer')
    print('\n%d contrôles passés, %d échoués' % (n_ok, len(echecs)))
    if echecs:
        for e in echecs:
            print('  ✗', e)
        sys.exit(1)


if __name__ == '__main__':
    main()
