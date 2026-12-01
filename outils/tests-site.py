#!/usr/bin/env python3
"""tests-site.py : le site dans un vrai Chrome headless (outils/cdp.py), après les évolutions du 30/11/2026.

    python3 outils/tests-site.py [partie ...]        sans argument : toutes les parties

Parties :
  accueil     accueil en anglais et en français : 0 erreur de console, repli = données (SiteContenu.ecarts vide),
              moteur démarré, nuée active, aucune ressource chargée depuis un autre domaine (polices et
              bibliothèques servies par le site), pas de défilement horizontal, polices chargées ;
  agenda      le panneau d'un concert (bouton « En savoir plus » et titre), Échap, un seul panneau, la ligne
              dépliée du tableau « Les concerts », on ne quitte pas la page ;
  musique     lecture automatique refusée (Chrome sans la règle de complaisance) : l'attente d'un geste et
              l'invitation ; un clic n'importe où lance la musique et efface l'invitation ; avec la règle de
              complaisance, la musique part seule ;
  aimant      l'aimantation de proximité : un arrêt près d'une frontière de section s'aligne, un arrêt au
              milieu d'une longue section ne bouge pas ;
  allege      ?nuee=0 : sans nuée, mode allégé, vidéo de la nuée visible, pas de Lenis, visuels en image seule ;
              ?lite=1 : allégé avec la nuée ; mouvement réduit émulé : aimantation coupée ;
  pages       concerts.html (ligne dépliée, 0 erreur), presse.html, l'accueil au format téléphone (390 px,
              tactile) sans défilement horizontal ;
  diagnostic  diagnostic.html : rapport produit, palier estimé ;
  lettre      le formulaire de la lettre est actif et envoie à Pupitre ; une adresse d'essai (.test) reçoit la
              réponse JSON « ok » (Pupitre : migration 018 passée ; aucun mail ne part pour un domaine d'essai).

Les gestes sont de vrais événements (coordonnées, molette). L'adresse du site vient de pupitre/.env (APP_URL)
ou de SITE_URL. Code de sortie 1 si un contrôle échoue ; les contrôles « informatifs » ne comptent pas.
"""
import json, os, sys, time

RACINE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, os.path.join(RACINE, 'outils'))
from cdp import Chrome, adresse_site  # noqa: E402

SITE = adresse_site()
echecs, infos = [], []
n_ok = 0


def verifier(nom, condition, detail='', informatif=False):
    global n_ok
    if condition:
        n_ok += 1
        print('  ok   ', nom)
    elif informatif:
        infos.append(nom)
        print('  info ', nom, ('— ' + str(detail)[:200]) if detail else '')
    else:
        echecs.append(nom)
        print('  KO   ', nom, ('— ' + str(detail)[:300]) if detail else '')


def erreurs(c):
    return [str(e) for e in c.erreurs if 'favicon' not in str(e)]


def etat(c):
    return json.loads(c.js('JSON.stringify(window.__h4 ? window.__h4.etat() : null)') or 'null')


def partie_accueil():
    for lang in ('en', 'fr'):
        with Chrome() as c:
            c.ouvrir(SITE + '?lang=%s&muet=1' % lang, attente=3.5)
            verifier('accueil %s : aucune erreur de console' % lang, not erreurs(c), erreurs(c))
            verifier('accueil %s : repli statique = données (ecarts vide)' % lang, c.js('JSON.stringify(window.SiteContenu.ecarts)') == '[]', c.js('JSON.stringify(window.SiteContenu.ecarts)'))
            verifier('accueil %s : moteur démarré' % lang, c.js('!!window.__h4Booted'))
            e = etat(c)
            verifier('accueil %s : nuée active (WebGL2)' % lang, bool(e and e['nueeOk']), e and e.get('raisonAllege'))
            verifier('accueil %s : pas de mode allégé sur ce poste' % lang, bool(e and not e['allege']), e and e.get('raisonAllege'))
            verifier('accueil %s : aucun défilement horizontal' % lang, c.js('document.documentElement.scrollWidth <= window.innerWidth + 1'))
            tiers = c.js("JSON.stringify(performance.getEntriesByType('resource').map(function (r) { return r.name; }).filter(function (n) { return n.indexOf(location.origin) !== 0 && n.indexOf('data:') !== 0 && n.indexOf('blob:') !== 0; }))")
            verifier('accueil %s : aucune ressource chargée depuis un autre domaine' % lang, tiers == '[]', tiers)
            verifier('accueil %s : polices Inria Serif et Inter chargées' % lang, c.js("Array.from(document.fonts).some(function (f) { return /Inria/.test(f.family) && f.status === 'loaded'; }) && Array.from(document.fonts).some(function (f) { return /Inter/.test(f.family) && f.status === 'loaded'; })"), c.js("JSON.stringify(Array.from(document.fonts).map(function (f) { return f.family + ':' + f.status; }))"))
            verifier('accueil %s : le bouton « Version allégée » est là' % lang, c.js("!!document.querySelector('[data-allege]') && !document.querySelector('[data-allege]').hidden"))
            verifier('accueil %s : formulaire de la lettre actif' % lang, c.js("!!document.querySelector('form[data-lettre]') && !document.querySelector('form[data-lettre] input[name=email]').disabled && !document.querySelector('form[data-lettre] button[type=submit]').disabled"))


def partie_agenda():
    with Chrome() as c:
        c.ouvrir(SITE + '?lang=en&muet=1&aimant=0', attente=3)
        y = c.js("document.getElementById('agenda').getBoundingClientRect().top + window.scrollY")
        c.defiler(int(y), attente=1.2)
        adresse = c.js('location.href')
        n_fiches = c.js("document.querySelectorAll('.fiche__plus[data-concert]').length")
        verifier('agenda : des fiches « À l\'affiche » avec « Find out more »', n_fiches > 0, n_fiches)
        if n_fiches:
            c.cliquer_sel('.fiche__plus[data-concert]')
            c.pomper(1.2)
            verifier('agenda : le panneau du concert s\'ouvre', c.js("!!document.querySelector('.panneau .concert-fiche')"))
            verifier('agenda : le bouton dit qu\'il est ouvert (aria-expanded)', c.js("document.querySelector('.fiche__plus[data-concert]').getAttribute('aria-expanded') === 'true'"))
            verifier('agenda : le panneau porte le lien vers la page des concerts', c.js("!!document.querySelector('.panneau .concert-fiche__page a[href^=\"concerts.html#c-\"]')"))
            verifier('agenda : on n\'a pas quitté la page', c.js('location.href') == adresse, c.js('location.href'))
            c.touche('Escape')
            c.pomper(0.6)
            verifier('agenda : Échap referme le panneau', c.js("!document.querySelector('.panneau')"))
            # le panneau avait amené la page à lui : le titre de la fiche est remonté hors de l'écran, on le ramène
            c.js("document.querySelector('.fiche__titre a.fiche__vers[data-concert]').scrollIntoView({block: 'center'})")
            c.pomper(0.8)
            c.cliquer_sel('.fiche__titre a.fiche__vers[data-concert]')
            c.pomper(1.2)
            verifier('agenda : le titre ouvre le panneau, sans naviguer', c.js("!!document.querySelector('.panneau .concert-fiche')") and c.js('location.href') == adresse, c.js('location.href'))
            # un second concert : un seul panneau ouvert
            if n_fiches > 1:
                c.js("document.querySelectorAll('.fiche__plus[data-concert]')[1].scrollIntoView({block: 'center'})")
                c.pomper(0.5)
                c.cliquer_sel('.fiche__plus[data-concert]:nth-of-type(1)')  # referme ou bascule : au plus un panneau
                c.pomper(0.8)
                verifier('agenda : au plus un panneau à la fois', c.js("document.querySelectorAll('.panneau').length") <= 1)
        n_lignes = c.js("document.querySelectorAll('.tableau--saison [data-fiche]').length")
        verifier('agenda : le tableau « Les concerts » a des lignes dépliables', n_lignes > 0, n_lignes, informatif=True)
        if n_lignes:
            c.js("document.querySelector('.tableau--saison .tableau__ouvrir').scrollIntoView({block: 'center'})")
            c.pomper(0.6)
            c.cliquer_sel('.tableau--saison .tableau__ouvrir')
            c.pomper(0.8)
            verifier('agenda : la ligne se déplie sous le concert', c.js("!!document.querySelector('.tableau--saison .tableau__fiche:not([hidden]) .concert-fiche')"))
            verifier('agenda : le mois n\'est écrit qu\'une fois (pas de rowspan)', c.js("document.querySelectorAll('.tableau--saison th.tableau__mois[rowspan]').length === 0"))
        verifier('agenda : aucune erreur de console', not erreurs(c), erreurs(c))


def partie_musique():
    with Chrome(autoplay=False) as c:
        c.ouvrir(SITE + '?lang=en&aimant=0', attente=3.5)
        e = etat(c)
        verifier('musique : lecture automatique refusée → attente d\'un geste', bool(e and e['attenteGeste'] and not e['ecoute']), e and {k: e[k] for k in ('attenteGeste', 'ecoute')})
        verifier('musique : l\'invitation est visible', bool(e and e['invite']), e and e.get('invite'))
        c.cliquer(180, 420)                     # un clic n'importe où, loin du lecteur
        c.pomper(2.5)
        e = etat(c)
        verifier('musique : le clic lance la musique', bool(e and e['ecoute'] and (e['horloge']['source'] == 'media' or e['musique'] > 0)), e and e['horloge'])
        verifier('musique : l\'invitation s\'efface', bool(e and e['invite'] is False), e and e.get('invite'))
        verifier('musique : préchargement du morceau sur ordinateur', c.js("document.querySelector('[data-audio]').preload === 'auto'"), c.js("document.querySelector('[data-audio]').preload"))
    with Chrome(autoplay=True) as c:
        c.ouvrir(SITE + '?lang=en&aimant=0', attente=3.5)
        e = etat(c)
        verifier('musique : avec la règle de complaisance, elle part seule', bool(e and e['ecoute'] and not e['attenteGeste']), e and {k: e[k] for k in ('attenteGeste', 'ecoute')})
        verifier('musique : pas d\'invitation quand elle joue', bool(e and not e['invite']), e and e.get('invite'))


def partie_aimant():
    with Chrome() as c:
        c.ouvrir(SITE + '?lang=en&muet=1', attente=3.5)
        e = etat(c)
        zones = e['aimant']['zones'] if e else []
        verifier('aimant : des sections mesurées, Lenis présent', bool(e and len(zones) > 3 and e['lenis'] and e['aimant']['actif']), e and e['aimant'])
        if zones:
            bio = next((z for z in zones if z['id'] == 'bio'), zones[1])
            c.defiler(bio['haut'] - 70, attente=0.3)
            c.pomper(1.6)
            y = c.js('window.scrollY')
            verifier('aimant : arrêt à 70 px d\'une frontière → la page s\'aligne', abs(y - bio['haut']) <= 3, 'scrollY %s, attendu %s' % (y, bio['haut']))
            longue = next((z for z in zones if z['h'] > 1400), None)
            if longue:
                cible = longue['haut'] + 600
                c.defiler(cible, attente=0.3)
                c.pomper(1.6)
                y = c.js('window.scrollY')
                verifier('aimant : arrêt au milieu d\'une longue section → rien ne bouge', abs(y - cible) <= 3, 'scrollY %s, attendu %s' % (y, cible))
            else:
                verifier('aimant : une section longue pour l\'essai', False, 'aucune section de plus de 1400 px', informatif=True)
            agenda = next((z for z in zones if z['id'] == 'agenda'), None)
            if agenda:
                c.defiler(agenda['haut'] - 400, attente=0.3)
                c.pomper(1.6)
                y = c.js('window.scrollY')
                verifier('aimant : arrêt à 400 px d\'une frontière (hors bande) → rien ne bouge', abs(y - (agenda['haut'] - 400)) <= 3, 'scrollY %s' % y)
        verifier('aimant : aucune erreur de console', not erreurs(c), erreurs(c))


def partie_allege():
    with Chrome() as c:
        c.ouvrir(SITE + '?lang=en&muet=1&nuee=0', attente=3.5)
        e = etat(c)
        verifier('allégé (?nuee=0) : sans nuée, mode allégé, sans Lenis', bool(e and not e['nueeOk'] and e['allege'] and not e['lenis']), e and {k: e[k] for k in ('nueeOk', 'allege', 'lenis', 'raisonAllege')})
        verifier('allégé : la page porte html.sans-nuee et html.allege', c.js("document.documentElement.classList.contains('sans-nuee') && document.documentElement.classList.contains('allege')"))
        verifier('allégé : la vidéo de la nuée est visible', bool(e and e['nueeVideo'] and e['nueeVideo']['visible']), e and e.get('nueeVideo'))
        c.pomper(1.5)
        e = etat(c)
        verifier('allégé : la vidéo de la nuée joue', bool(e and e['nueeVideo'] and e['nueeVideo']['joue']), 'le fichier assets/media/nuee-boucle.mp4 est-il là ? ' + str(e and e.get('nueeVideo')), informatif=True)
        verifier('allégé : visuels « lumière » en image seule', c.js("document.querySelectorAll('[data-animation].lumiere-echec').length") == c.js("document.querySelectorAll('[data-animation]').length"))
        verifier('allégé : aimantation coupée', bool(e and not e['aimant']['actif']))
        verifier('allégé : le bouton « Version allégée » se retire (rien à basculer)', c.js("document.querySelector('[data-allege]').hidden === true"))
        verifier('allégé : aucune erreur de console', not erreurs(c), erreurs(c))
    with Chrome() as c:
        c.ouvrir(SITE + '?lang=en&muet=1&lite=1', attente=3.5)
        e = etat(c)
        verifier('allégé (?lite=1) : la nuée reste, allégé, sans Lenis', bool(e and e['nueeOk'] and e['allege'] and not e['lenis']), e and {k: e[k] for k in ('nueeOk', 'allege', 'lenis')})
        verifier('allégé (?lite=1) : moitié moins de points demandés', bool(e and e['params'] and e['params']['densite'] <= 11500), e and e['params'] and e['params']['densite'])
    with Chrome() as c:
        c.cmd('Emulation.setEmulatedMedia', features=[{'name': 'prefers-reduced-motion', 'value': 'reduce'}])
        c.ouvrir(SITE + '?lang=en&muet=1', attente=3.5)
        e = etat(c)
        verifier('mouvement réduit : reconnu, aimantation coupée, sans Lenis', bool(e and e['reduit'] and not e['aimant']['actif'] and not e['lenis']), e and {k: e[k] for k in ('reduit', 'lenis')})


def partie_pages():
    with Chrome() as c:
        c.ouvrir(SITE + 'concerts.html?lang=en', attente=2.5)
        verifier('concerts.html : aucune erreur de console', not erreurs(c), erreurs(c))
        if c.js("!!document.querySelector('.tableau__ouvrir')"):
            c.cliquer_sel('.tableau__ouvrir')
            c.pomper(0.8)
            verifier('concerts.html : la ligne se déplie', c.js("!!document.querySelector('.tableau__fiche:not([hidden]) .concert-fiche')"))
        verifier('concerts.html : aucune ressource tierce', c.js("performance.getEntriesByType('resource').every(function (r) { return r.name.indexOf(location.origin) === 0 || r.name.indexOf('data:') === 0; })"))
    with Chrome() as c:
        c.ouvrir(SITE + 'presse.html?lang=fr', attente=2.5)
        verifier('presse.html : aucune erreur de console', not erreurs(c), erreurs(c))
    with Chrome(taille=(390, 844), dpr=2, tactile=True) as c:
        c.ouvrir(SITE + '?lang=en&muet=1', attente=3.5)
        verifier('téléphone : aucun défilement horizontal', c.js('document.documentElement.scrollWidth <= window.innerWidth + 1'), c.js('document.documentElement.scrollWidth'))
        e = etat(c)
        verifier('téléphone : tactile reconnu, sans Lenis', bool(e and e['tactile'] and not e['lenis']))
        verifier('téléphone : aucune erreur de console', not erreurs(c), erreurs(c))


def partie_diagnostic():
    with Chrome() as c:
        c.ouvrir(SITE + 'diagnostic.html', attente=4.5)
        rapport = c.js("document.getElementById('rapport').value")
        verifier('diagnostic : un rapport est produit', 'Palier estimé' in rapport and 'WebGL2' in rapport, rapport[:200])
        verifier('diagnostic : images par seconde mesurées', 'Images par seconde' in rapport)
        verifier('diagnostic : aucune erreur de console', not erreurs(c), erreurs(c))
        print('       ' + rapport.split('\n')[2])


def partie_lettre():
    with Chrome() as c:
        c.ouvrir(SITE + '?lang=en&muet=1&aimant=0', attente=3)
        adresse = c.js("(function () { var f = document.querySelector('form[data-lettre]'); return f ? f.getAttribute('action') : ''; })()")
        verifier('lettre : le formulaire envoie à pupitre/inscription.php', 'inscription.php' in adresse, adresse)
        reponse = c.js("fetch(document.querySelector('form[data-lettre]').getAttribute('action'), { method: 'POST', headers: { 'Accept': 'application/json' }, body: new URLSearchParams({ email: 'essai-' + Date.now() + '@essai.pupitre.test', langue: 'en', origine: 'essai', site_web: '' }) }).then(function (r) { return r.text(); })")
        try:
            j = json.loads(reponse)
        except Exception:
            j = None
        verifier('lettre : Pupitre répond « ok » en JSON (adresse d\'essai, aucun mail ne part)', bool(j and j.get('ok')), reponse[:300])
        piege = c.js("fetch(document.querySelector('form[data-lettre]').getAttribute('action'), { method: 'POST', headers: { 'Accept': 'application/json' }, body: new URLSearchParams({ email: 'robot@essai.pupitre.test', langue: 'en', site_web: 'http://spam' }) }).then(function (r) { return r.text(); })")
        verifier('lettre : le piège à robots répond « ok » sans rien faire', '"ok":true' in piege.replace(' ', ''), piege[:200])
        mauvaise = c.js("fetch(document.querySelector('form[data-lettre]').getAttribute('action'), { method: 'POST', headers: { 'Accept': 'application/json' }, body: new URLSearchParams({ email: 'pas-une-adresse', langue: 'en' }) }).then(function (r) { return r.text(); })")
        verifier('lettre : une adresse invalide est refusée', '"code":"invalide"' in mauvaise.replace(' ', ''), mauvaise[:200])


PARTIES = {'accueil': partie_accueil, 'agenda': partie_agenda, 'musique': partie_musique, 'aimant': partie_aimant, 'allege': partie_allege,
           'pages': partie_pages, 'diagnostic': partie_diagnostic, 'lettre': partie_lettre}

if __name__ == '__main__':
    voulues = [a for a in sys.argv[1:] if a in PARTIES] or list(PARTIES)
    debut = time.time()
    for nom in voulues:
        print('\n== ' + nom)
        try:
            PARTIES[nom]()
        except Exception as e:  # noqa: BLE001
            echecs.append(nom + ' (exception)')
            print('  KO    exception :', repr(e)[:300])
    print('\n%d contrôles passés, %d échoués, %d informatifs · %.0f s' % (n_ok, len(echecs), len(infos), time.time() - debut))
    for x in echecs: print('  KO  ', x)
    for x in infos: print('  info', x)
    sys.exit(1 if echecs else 0)
