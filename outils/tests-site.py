#!/usr/bin/env python3
"""tests-site.py : le site dans un vrai Chrome headless (outils/cdp.py), après les évolutions des 30/11 et 02/12/2026.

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
  defilement  la page ne défile jamais d'elle-même (plus d'aimantation, 02/12/2026) : un arrêt près d'une
              frontière de section reste où il est ; le bouton « Scroll » mène de section en section ;
  videos      un bloc vidéo en galerie (trois vidéos posées sur visuel-2 le temps de l'essai, rien n'est écrit) :
              pleine largeur, flèches, points, cartel en bas à droite ; les commandes propres à la vidéo
              (lecture / pause, son / muet) et le lecteur de la barre du haut, qui ne commande que la musique ;
              la musique se tait devant une vidéo qui a du son et reprend en la quittant ; sur téléphone, la
              vidéo entière dans toute la largeur ;
  volume      les réglettes de volume (02/12/2026, retour de qualif) : une pour la musique dans le lecteur de la barre du haut, une pour
              les vidéos dans les commandes du bloc vidéo ; niveau appliqué au volume réel, mémorisé, retrouvé après
              rechargement ; le relais musique ↔ vidéo inchangé ; pas de réglette sur téléphone ;
  debug       les outils de mise au point (pause de l'animation, réglages de la nuée, version allégée) n'existent
              qu'avec ?debug, ?debug=1 ou #debug : hors de ce mode, rien dans le pied de page, js/reglages.js non
              chargé, touche P et ?panneau=1 sans effet ; en debug, les trois liens, le panneau, la touche P ;
  citations   l'ouverture : les citations des articles « à la une » tournent (deux posées le temps de l'essai),
              source en petites capitales, journal mis en avant ;
  allege      ?nuee=0 : sans nuée, mode allégé, vidéo de la nuée visible, pas de Lenis, visuels en image seule ;
              ?lite=1 : allégé avec la nuée ; mouvement réduit émulé ;
  pages       concerts.html (ligne dépliée, 0 erreur), presse.html (les deux liens d'un article l'un sous
              l'autre), l'accueil au format téléphone (390 px, tactile) sans défilement horizontal ;
  diagnostic  diagnostic.html : rapport produit, palier estimé ;
  lettre      le formulaire de la lettre est actif et envoie à Pupitre ; une adresse d'essai (.test) reçoit la
              réponse JSON « ok » (Pupitre : migrations 018 et 019 passées ; aucun mail ne part pour un domaine
              d'essai) ; le champ piège porte son nouveau nom ;
  referencement  ce que Pupitre écrit pour les moteurs (15/12/2026) : sitemap.xml en index + parties, chaque adresse
              existe et porte son titre en commentaire ; en-tête de l'accueil (description, canonique, partage, données
              structurées) ; concerts.html et presse.html avec leur liste statique (lisible sans JavaScript, remplacée
              par le tableau avec) ; une page de concert et une page de disque (chemins ../, fil d'Ariane, « Back to
              home » vers la section de l'accueil, MusicEvent / MusicAlbum, canonique, titre et fil selon la langue) ;
  consentement  le bandeau de consentement à la mesure d'audience (15/12/2026) : hôte public simulé (pierrebleuse.com
              résolu vers le serveur d'essai, googletagmanager.com vers 127.0.0.1 : rien ne part vers Google), zone
              MESURE d'essai injectée (Pupitre, mesure_tete, id GTM-ESSAI001) ; bandeau en bas à droite, rien chargé
              avant le choix, « No » retenu, choix de plus de six mois reposé, « Yes » charge la balise (demande partie,
              refusée) puis se charge d'office aux pages suivantes, #consentement rouvre le bandeau depuis la page
              Confidentialité, téléphone (sous la barre, toucher), rien hors de l'hôte public ; le compteur Metricool
              (1.12, tracker.metricool.com résolu vers 127.0.0.1) : seul, il se charge sans bandeau ni stockage ; avec
              Google, il se charge avant tout choix, Google attend le « Yes » ; rien hors de l'hôte public.

Les gestes sont de vrais événements (coordonnées, molette). Limite connue : dans Chrome headless sans sortie audio,
un média NON muet est « en lecture » sans que son horloge avance (elle avance dès qu'il est muet). Les contrôles du son
portent donc sur l'état des lecteurs (en pause ou non, muet ou non, volume), pas sur le temps écoulé. L'adresse du site vient de pupitre/.env (APP_URL)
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
            verifier('accueil %s : pas d\'outil de mise au point dans le pied de page (hors mode debug)' % lang, c.js("!document.querySelector('.pied__outils, [data-allege], [data-pause-animation], [data-ouvrir-reglages]')"))
            verifier('accueil %s : formulaire de la lettre actif' % lang, c.js("!!document.querySelector('form[data-lettre]') && !document.querySelector('form[data-lettre] input[name=email]').disabled && !document.querySelector('form[data-lettre] button[type=submit]').disabled"))


def partie_agenda():
    with Chrome() as c:
        c.ouvrir(SITE + '?lang=en&muet=1', attente=3)
        y = c.js("document.getElementById('agenda').getBoundingClientRect().top + window.scrollY")
        c.defiler(int(y), attente=1.2)
        adresse = c.js('location.href')
        n_fiches = c.js("document.querySelectorAll('.fiche__plus[data-concert]').length")
        verifier('agenda : des fiches « À l\'affiche » avec « Find out more »', n_fiches > 0, n_fiches)
        if n_fiches:
            # le bouton de la première carte peut être sous le bord de la fenêtre d'essai (900 px) : on l'amène au milieu avant le clic en coordonnées
            c.js("document.querySelector('.fiche__plus[data-concert]').scrollIntoView({block: 'center'})")
            c.pomper(0.6)
            c.cliquer_sel('.fiche__plus[data-concert]')
            c.pomper(1.2)
            verifier('agenda : le panneau du concert s\'ouvre', c.js("!!document.querySelector('.panneau .concert-fiche')"))
            verifier('agenda : le bouton dit qu\'il est ouvert (aria-expanded)', c.js("document.querySelector('.fiche__plus[data-concert]').getAttribute('aria-expanded') === 'true'"))
            # avec les pages détaillées (réglage de Pupitre), le lien mène à la page du concert (concerts/….html) ; sinon, à sa ligne dans concerts.html
            verifier('agenda : le panneau porte le lien vers la page du concert (ou la page des concerts)', c.js("!!document.querySelector('.panneau .concert-fiche__page a[href^=\"concerts/\"], .panneau .concert-fiche__page a[href^=\"concerts.html#c-\"]')"))
            verifier('agenda : on n\'a pas quitté la page', c.js('location.href') == adresse, c.js('location.href'))
            p = c.js("(function () { var p = document.querySelector('.panneau'), k = document.querySelector('.panneau__corps'); if (!p || !k) return null; var a = getComputedStyle(p), b = getComputedStyle(k); return { maxP: a.maxHeight, ovP: a.overflowY, maxK: b.maxHeight, ovK: b.overflowY, interne: k.scrollHeight - k.clientHeight, lenis: p.hasAttribute('data-lenis-prevent') || k.hasAttribute('data-lenis-prevent') }; })()")
            verifier('agenda : le panneau s\'ouvre dans la page, sans défilement à l\'intérieur', bool(p) and p['maxP'] == 'none' and p['maxK'] == 'none' and p['ovP'] == 'visible' and p['ovK'] == 'visible' and p['interne'] <= 1 and not p['lenis'], p)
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
        # périodes d'activité (07/12) : le calcul les connaît, même quand le fichier du jour n'en porte aucune
        per = c.js('''(function(){ var A = window.SiteAgenda; if (!A || !A.fichePeriode) return null;
          var e = A.calculer({ evenements: [], periodes: [{ id: 'periode-x', periode: true, debut: '2030-01-01', fin: '2030-02-01', titre: { en: 'X' }, type: 'tournee' }] }, { date: '2030-01-15' });
          return { periodes: e.periodes.length, enCours: e.periodes[0] && e.periodes[0].enCours === true, affiche: e.affiche.length, genre: e.periodes[0] && e.periodes[0].genre }; })()''')
        verifier('agenda : les périodes d\'activité sont calculées (plage, en cours, à l\'affiche) et ont leur fiche', bool(per) and per['periodes'] == 1 and per['enCours'] and per['affiche'] >= 1 and bool(per['genre']), per)
        verifier('agenda : aucune erreur de console', not erreurs(c), erreurs(c))


def partie_musique():
    with Chrome(autoplay=False) as c:
        c.ouvrir(SITE + '?lang=en', attente=3.5)
        e = etat(c)
        verifier('musique : lecture automatique refusée → attente d\'un geste', bool(e and e['attenteGeste'] and not e['ecoute']), e and {k: e[k] for k in ('attenteGeste', 'ecoute')})
        verifier('musique : l\'invitation est visible', bool(e and e['invite']), e and e.get('invite'))
        inv = c.js('''(function(){ var n = document.querySelector('[data-invite]'); if (!n) return null; var r = n.getBoundingClientRect();
          return { texte: n.textContent.replace(/\\s+/g, ' ').trim(), dx: Math.abs(r.left + r.width / 2 - innerWidth / 2), dy: Math.abs(r.top + r.height / 2 - innerHeight / 2), bouton: n.tagName }; })()''')
        verifier('musique : l\'invitation dit « Click to start », au milieu de l\'écran, et c\'est un bouton', bool(inv) and inv['texte'] == 'Click to start' and inv['dx'] < 3 and inv['dy'] < 3 and inv['bouton'] == 'BUTTON', inv)
        c.cliquer(180, 420)                     # un clic n'importe où, loin du lecteur
        c.pomper(2.5)
        e = etat(c)
        verifier('musique : le clic lance la musique', bool(e and e['ecoute'] and (e['horloge']['source'] == 'media' or e['musique'] > 0)), e and e['horloge'])
        verifier('musique : l\'invitation s\'efface', bool(e and e['invite'] is False), e and e.get('invite'))
        verifier('musique : préchargement du morceau sur ordinateur', c.js("document.querySelector('[data-audio]').preload === 'auto'"), c.js("document.querySelector('[data-audio]').preload"))
    with Chrome(autoplay=True) as c:
        c.ouvrir(SITE + '?lang=en', attente=3.5)
        e = etat(c)
        verifier('musique : avec la règle de complaisance, elle part seule', bool(e and e['ecoute'] and not e['attenteGeste']), e and {k: e[k] for k in ('attenteGeste', 'ecoute')})
        verifier('musique : pas d\'invitation quand elle joue', bool(e and not e['invite']), e and e.get('invite'))


def partie_defilement():
    with Chrome() as c:
        c.ouvrir(SITE + '?lang=en&muet=1', attente=3.5)
        e = etat(c)
        zones = [z for z in (e['sections'] if e else []) if z['h'] > 0]
        verifier('défilement : des sections mesurées, Lenis présent', bool(e and len(zones) > 3 and e['lenis']), e and len(zones))
        verifier('défilement : plus d\'aimantation dans l\'état du moteur', bool(e) and 'aimant' not in e)
        if zones:
            bio = next((z for z in zones if z['id'] == 'bio'), zones[1])
            c.defiler(bio['haut'] - 70, attente=0.3)
            c.pomper(1.8)
            y = c.js('window.scrollY')
            verifier('défilement : arrêt à 70 px d\'une frontière → la page reste où elle est', abs(y - (bio['haut'] - 70)) <= 2, 'scrollY %s, attendu %s' % (y, bio['haut'] - 70))
            # de vrais crans de molette, puis l'arrêt : une fois l'inertie éteinte, plus rien ne bouge
            c.defiler(0, attente=0.4)
            c.molette(100, n=int(max(1, (bio['haut'] - 90) // 100)))
            c.pomper(2.2)
            y1 = c.js('window.scrollY')
            c.pomper(1.8)
            y2 = c.js('window.scrollY')
            verifier('défilement : à la molette, arrêt près d\'une frontière → rien ne bouge ensuite', abs(y2 - y1) <= 2 and y1 > 0, 'scrollY %s puis %s (frontière à %s)' % (y1, y2, bio['haut']))
            # le bouton Scroll : de section en section
            c.defiler(0, attente=0.8)
            for k in (1, 2, 3):
                if k >= len(zones):
                    break
                href = c.js("document.querySelector('[data-hint]').getAttribute('href')")
                verifier('défilement : le bouton Scroll vise la section suivante (%s)' % zones[k]['id'], href == '#' + zones[k]['id'], href)
                c.cliquer_sel('[data-hint]')
                c.pomper(2.6)
                y = c.js('window.scrollY')
                verifier('défilement : … et y mène, alignée en haut de l\'écran', abs(y - zones[k]['haut']) <= 3, 'scrollY %s, attendu %s' % (y, zones[k]['haut']))
        verifier('défilement : aucune erreur de console', not erreurs(c), erreurs(c))


# Données posées le temps d'un essai, avant les scripts de la page : rien n'est écrit sur le disque.
#  - visuel-2 devient une galerie de trois vidéos (le même fichier) : la première avec titre, lien et crédit, la deuxième
#    sans son, la troisième sans cartel ;
#  - deux articles qui ont une citation passent « à la une », et la durée des citations est de 3 secondes.
POSER = r"""(function () {
  var visuels, presse, site;
  Object.defineProperty(window, 'VISUELS', { configurable: true, get: function () { return visuels; }, set: function (v) {
    try { var b = v && v['visuel-2']; var e = b && b.elements && b.elements[0];
      if (e && e.type === 'video') b.elements = [
        Object.assign({}, e, { son: true, titre: { en: 'First film', fr: 'Premier film' }, lien: 'https://example.org/one', credit: 'Credit one' }),
        Object.assign({}, e, { son: false, piste: undefined, titre: { en: 'Second film', fr: 'Deuxième film' }, lien: '', credit: 'Credit two' }),
        Object.assign({}, e, { son: true, titre: '', lien: '', credit: '' })];
    } catch (x) {}
    visuels = v; } });
  Object.defineProperty(window, 'PRESSE', { configurable: true, get: function () { return presse; }, set: function (v) {
    try { var n = 0; (v || []).forEach(function (a) { if (n < 2 && a.citations && a.citations.length && a.citations[0].texte) { a.une = true; n++; } else delete a.une; }); } catch (x) {}
    presse = v; } });
  Object.defineProperty(window, 'SITE', { configurable: true, get: function () { return site; }, set: function (v) {
    try { v.citations = { duree: 3 }; } catch (x) {}
    site = v; } });
})();"""


def scene(c, ident='visuel-2'):
    e = etat(c)
    return next((v for v in (e['videos'] if e else []) if v['id'] == ident), None), e


def attendre(c, fn, delai=8.0, pas=0.25):
    """Attend que fn() rende une valeur vraie ; rend la dernière valeur."""
    fin = time.time() + delai
    v = fn()
    while not v and time.time() < fin:
        c.pomper(pas)
        v = fn()
    return v


def partie_videos():
    with Chrome(autoplay=True) as c:
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=POSER)
        c.ouvrir(SITE + '?lang=en', attente=3.5)
        v, e = scene(c)
        if not v:
            verifier('vidéos : un bloc vidéo (visuel-2) pour l\'essai', False, 'aucun bloc vidéo dans les données du site', informatif=True)
            return
        verifier('vidéos : la musique joue à l\'ouverture', bool(e['ecoute'] and e['audible'] and not e['musiqueEnPause']), {k: e[k] for k in ('ecoute', 'audible', 'musiqueEnPause')})
        verifier('vidéos : le bloc est une galerie de trois vidéos', v['n'] == 3 and c.js("document.getElementById('visuel-2').classList.contains('visuel--galerie')"), v)
        g = c.js("""(function () { var s = document.getElementById('visuel-2'), q = function (x) { return s.querySelector(x); }, r = function (x) { var n = q(x); if (!n) return null; var b = n.getBoundingClientRect(); return { x: b.left, y: b.top, l: b.width, h: b.height, cache: n.hidden || getComputedStyle(n).visibility === 'hidden' || getComputedStyle(n).display === 'none' }; };
          return { scene: r('.visuel__scene'), section: (function () { var b = s.getBoundingClientRect(); return { l: b.width, h: b.height }; })(), lecture: r('[data-video-lecture]'), son: r('[data-video-son]'), prec: r('[data-video-precedente]'), suiv: r('[data-video-suivante]'),
                   points: s.querySelectorAll('[data-video-point]').length, boitePoints: r('.visuel__points'), cartel: r('[data-video-cartel]'), fond: getComputedStyle(q('[data-video-cartel]')).backgroundColor,
                   texte: q('[data-video-cartel]').textContent.replace(/\\s+/g, ' ').trim(), lien: (q('[data-video-cartel] a') || {}).href || '', vw: window.innerWidth, vh: window.innerHeight }; })()""")
        verifier('vidéos : le bloc occupe toute la largeur de la fenêtre', abs(g['scene']['l'] - g['vw']) <= 1 and abs(g['section']['l'] - g['vw']) <= 1, (g['scene'], g['vw']))
        verifier('vidéos : des commandes propres à la vidéo (lecture / pause, son / muet), des flèches à gauche et à droite', all(g[k] and not g[k]['cache'] for k in ('lecture', 'son', 'prec', 'suiv')) and g['prec']['x'] < g['vw'] * 0.2 and g['suiv']['x'] > g['vw'] * 0.8, {k: g[k] for k in ('lecture', 'son', 'prec', 'suiv')})
        verifier('vidéos : un point par vidéo, en bas au milieu', g['points'] == 3 and g['boitePoints'] and abs(g['boitePoints']['x'] + g['boitePoints']['l'] / 2 - g['vw'] / 2) <= 12 and g['boitePoints']['y'] - g['scene']['y'] > g['scene']['h'] * 0.8, g['boitePoints'])
        verifier('vidéos : le cartel est en bas à droite, sur un fond opacifié', bool(g['cartel']) and g['cartel']['x'] + g['cartel']['l'] > g['vw'] * 0.75 and g['cartel']['x'] > g['vw'] * 0.5 and g['cartel']['y'] - g['scene']['y'] > g['scene']['h'] * 0.6 and g['fond'].startswith('rgba('), (g['cartel'], g['fond']))
        verifier('vidéos : le cartel dit le titre, le lien et le crédit', 'First film' in g['texte'] and 'Credit one' in g['texte'] and g['lien'].startswith('https://example.org/one'), (g['texte'], g['lien']))
        # on arrive sur la vidéo : la musique s'efface, la vidéo se fait entendre
        haut = next(z['haut'] for z in e['sections'] if z['id'] == 'visuel-2')
        c.defiler(haut, attente=0.6)
        ok = attendre(c, lambda: (lambda v, e: v and v['actif'] and not v['enPause'] and e['musiqueEnPause'] and v)(*scene(c)), 9)
        v, e = scene(c)
        verifier('vidéos : sur la vidéo, la musique se tait (elle est en pause, pas seulement baissée)', bool(ok) and e['musiqueEnPause'] and not e['audible'], {k: e[k] for k in ('musiqueEnPause', 'audible', 'duck', 'enRelais')})
        verifier('vidéos : … et la vidéo joue avec son son, à 40 % (niveau de départ)', bool(v) and not v['enPause'] and not v['muette'] and v['son'] and 0.35 < v['volume'] < 0.45, v)
        verifier('vidéos : le lecteur de la barre du haut montre que la musique ne s\'entend pas', c.js("document.querySelector('.mini [data-ecouter]').getAttribute('data-etat')") != 'lecture' and c.js("document.documentElement.classList.contains('musique-couverte')"), c.js("document.querySelector('.mini [data-ecouter]').getAttribute('data-etat')"))
        etats = lambda: c.js("(function () { var s = document.getElementById('visuel-2'); return [s.querySelector('[data-video-lecture]').getAttribute('data-etat'), s.querySelector('[data-video-son]').getAttribute('data-etat')]; })()")
        verifier('vidéos : ses pictogrammes disent « en lecture » et « son »', etats() == ['lecture', 'son'], etats())
        # pause / lecture de la vidéo : la musique n'en sait rien
        c.cliquer_sel('#visuel-2 [data-video-lecture]')
        c.pomper(0.8)
        v, e = scene(c)
        verifier('vidéos : « pause » de la vidéo arrête la vidéo, et seulement elle', v['enPause'] and v['pauseVoulue'] and e['ecoute'] and e['musiqueEnPause'] and etats()[0] == 'arret', (v, etats()))
        c.cliquer_sel('#visuel-2 [data-video-lecture]')
        c.pomper(1.0)
        v, e = scene(c)
        verifier('vidéos : « lecture » la relance, avec son son', not v['enPause'] and not v['muette'] and etats() == ['lecture', 'son'], (v, etats()))
        # son / muet de la vidéo
        c.cliquer_sel('#visuel-2 [data-video-son]')
        c.pomper(0.8)
        v, e = scene(c)
        verifier('vidéos : « muet » coupe le son de la vidéo, qui continue ; la musique ne revient pas d\'elle-même', v['muette'] and not v['enPause'] and e['musiqueEnPause'] and etats() == ['lecture', 'muet'], (v, etats()))
        c.cliquer_sel('#visuel-2 [data-video-son]')
        c.pomper(0.8)
        v, e = scene(c)
        verifier('vidéos : « son » le rend', not v['muette'] and v['son'] and etats() == ['lecture', 'son'], (v, etats()))
        # le lecteur de la barre du haut ne commande que la musique : la demander ici la ramène, et la vidéo se tait
        c.cliquer_sel('.mini [data-ecouter]')
        ok = attendre(c, lambda: (lambda v, e: e['audible'] and not e['musiqueEnPause'] and e['volumeMusique'] > 0.85 * e['niveauMusique'] and e)(*scene(c)), 6)   # le temps du fondu ; le volume attendu est le niveau du visiteur (40 % au départ)
        v, e = scene(c)
        verifier('vidéos : le bouton de la barre du haut ramène la musique ; la vidéo continue, muette', bool(ok) and v['muette'] and not v['enPause'] and v['musiqueVoulue'] and e['volumeMusique'] > 0.85 * e['niveauMusique'], (v, {k: e[k] for k in ('audible', 'musiqueEnPause', 'volumeMusique')}))
        c.cliquer_sel('.mini [data-ecouter]')
        c.pomper(0.8)
        v, e = scene(c)
        verifier('vidéos : un second appui met la musique en pause, sans toucher à la vidéo', not e['ecoute'] and e['musiqueEnPause'] and not v['enPause'] and v['muette'], (v, e['ecoute']))
        c.cliquer_sel('.mini [data-ecouter]')
        c.pomper(0.8)
        c.cliquer_sel('#visuel-2 [data-video-son]')
        ok = attendre(c, lambda: (lambda v, e: e['musiqueEnPause'] and not v['muette'] and e)(*scene(c)), 6)
        v, e = scene(c)
        verifier('vidéos : rendre le son à la vidéo fait de nouveau taire la musique (jamais deux sons)', bool(ok) and not e['audible'] and not v['muette'], (v, {k: e[k] for k in ('audible', 'musiqueEnPause')}))
        # galerie : flèche, point, cartel, bouton de son
        c.cliquer_sel('#visuel-2 [data-video-suivante]')
        c.pomper(1.5)
        v, e = scene(c)
        d = c.js("(function () { var s = document.getElementById('visuel-2'); return { point: Array.prototype.map.call(s.querySelectorAll('[data-video-point]'), function (b) { return b.getAttribute('aria-current') === 'true'; }), cartel: s.querySelector('[data-video-cartel]').textContent.replace(/\\s+/g, ' ').trim(), lien: !!s.querySelector('[data-video-cartel] a'), son: s.querySelector('[data-video-son]').hidden }; })()")
        verifier('vidéos : la flèche de droite passe à la deuxième vidéo, son point s\'allume, son cartel paraît', v['i'] == 1 and d['point'] == [False, True, False] and 'Second film' in d['cartel'] and 'Credit two' in d['cartel'] and not d['lien'], (v['i'], d))
        verifier('vidéos : une vidéo sans son n\'a pas de bouton de son, et ne fait pas taire la musique', d['son'] is True and not v['sonore'] and not v['couvre'], (d['son'], v))
        ok = attendre(c, lambda: (lambda v, e: e['audible'] and not e['musiqueEnPause'] and e)(*scene(c)), 6)
        verifier('vidéos : … la musique reprend donc', bool(ok), scene(c)[1]['musiqueEnPause'])
        c.cliquer_sel('#visuel-2 [data-video-point="2"]')
        c.pomper(1.5)
        v, e = scene(c)
        verifier('vidéos : un point mène à sa vidéo ; sans titre, lien ni crédit, pas de cartel', v['i'] == 2 and c.js("document.querySelector('#visuel-2 [data-video-cartel]').hidden") is True, v['i'])
        c.cliquer_sel('#visuel-2 [data-video-precedente]')
        c.pomper(0.6)
        c.cliquer_sel('#visuel-2 [data-video-precedente]')
        c.pomper(1.2)
        v, e = scene(c)
        verifier('vidéos : la flèche de gauche revient en arrière', v['i'] == 0, v['i'])
        # on quitte la vidéo : elle s'arrête, la musique reprend
        c.defiler(0, attente=0.6)
        ok = attendre(c, lambda: (lambda v, e: e['audible'] and not e['musiqueEnPause'] and v['enPause'] and e)(*scene(c)), 9)
        v, e = scene(c)
        verifier('vidéos : en quittant la vidéo, elle s\'arrête et la musique reprend, à son niveau', bool(ok) and e['volumeMusique'] > 0.85 * e['niveauMusique'], (v and v['enPause'], {k: e[k] for k in ('audible', 'musiqueEnPause', 'volumeMusique')}))
        verifier('vidéos : aucune erreur de console', not erreurs(c), erreurs(c))
    # musique coupée par le visiteur : la vidéo arrive muette, et son bouton de son la rend sonore
    with Chrome(autoplay=True) as c:
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=POSER)
        c.ouvrir(SITE + '?lang=en&muet=1', attente=3.5)
        v, e = scene(c)
        if v:
            c.defiler(next(z['haut'] for z in e['sections'] if z['id'] == 'visuel-2'), attente=0.6)
            attendre(c, lambda: (lambda v, e: v['actif'] and not v['enPause'] and v)(*scene(c)), 8)
            v, e = scene(c)
            verifier('vidéos (musique coupée) : la vidéo arrive muette, en lecture', v['muette'] and not v['enPause'] and not e['ecoute'], v)
            c.cliquer_sel('#visuel-2 [data-video-son]')
            c.pomper(1.0)
            v, e = scene(c)
            verifier('vidéos (musique coupée) : son bouton de son la rend sonore ; la musique reste coupée', not v['muette'] and not e['ecoute'], (v, e['ecoute']))
    # téléphone, en portrait : la vidéo entière, dans toute la largeur
    with Chrome(taille=(390, 844), dpr=2, tactile=True) as c:
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=POSER)
        c.ouvrir(SITE + '?lang=en&muet=1', attente=3.5)
        v, e = scene(c)
        if v:
            c.defiler(max(0, next(z['haut'] for z in e['sections'] if z['id'] == 'visuel-2') - 80), attente=0.8)
            attendre(c, lambda: c.js("(function () { var x = document.querySelector('#visuel-2 video'); return x && x.videoWidth > 0; })()"), 10)
            m = c.js("""(function () { var s = document.getElementById('visuel-2'), x = s.querySelector('video'), b = x.getBoundingClientRect(), k = s.querySelector('[data-video-cartel]'), p = s.querySelector('.visuel__points'), q = function (n) { var r = n.getBoundingClientRect(); return { x: r.left, y: r.top, l: r.width, h: r.height }; };
              return { l: b.width, h: b.height, x: b.left, rapport: x.videoWidth ? x.videoWidth / x.videoHeight : 0, ajust: getComputedStyle(x).objectFit, vw: window.innerWidth, cartel: q(k), points: q(p), video: q(x), lecture: q(s.querySelector('[data-video-lecture]')), large: document.documentElement.scrollWidth }; })()""")
            verifier('téléphone : la vidéo occupe toute la largeur de l\'écran', abs(m['l'] - m['vw']) <= 1 and abs(m['x']) <= 1, m)
            verifier('téléphone : la vidéo est entière (son cadre a les proportions de la vidéo)', m['rapport'] > 0 and (m['ajust'] == 'contain' or abs(m['l'] / max(1, m['h']) - m['rapport']) < 0.03), m)
            verifier('téléphone : les points et le cartel passent sous la vidéo, sans la couvrir', m['points']['y'] >= m['video']['y'] + m['video']['h'] - 1 and m['cartel']['y'] >= m['video']['y'] + m['video']['h'] - 1, (m['points'], m['cartel'], m['video']))
            verifier('téléphone : des commandes assez grandes pour le doigt (40 px au moins)', m['lecture']['l'] >= 40 and m['lecture']['h'] >= 40, m['lecture'])
            verifier('téléphone : aucun défilement horizontal avec la galerie', m['large'] <= m['vw'] + 1, m['large'])
            verifier('téléphone : aucune erreur de console', not erreurs(c), erreurs(c))
    # téléphone : le bouton de musique lance la musique au premier appui, et dit ce qu'on entend
    with Chrome(taille=(390, 844), dpr=2, tactile=True, autoplay=False) as c:
        c.ouvrir(SITE + '?lang=en', attente=3.5)
        e = etat(c)
        avant = c.js("document.querySelector('.mini [data-ecouter]').getAttribute('data-etat')")
        verifier('téléphone : sans geste, pas de musique, et le bouton ne dit pas « lecture »', bool(e) and not e['audible'] and avant != 'lecture', (avant, e and e['ecoute']))
        r = c.js("(function () { var b = document.querySelector('.mini [data-ecouter]').getBoundingClientRect(); return [b.left + b.width / 2, b.top + b.height / 2]; })()")
        c.cmd('Input.dispatchTouchEvent', type='touchStart', touchPoints=[{'x': r[0], 'y': r[1]}])
        c.cmd('Input.dispatchTouchEvent', type='touchEnd', touchPoints=[])
        ok = attendre(c, lambda: (lambda e: e and e['ecoute'] and not e['musiqueEnPause'] and e)(etat(c)), 8)
        apres = c.js("document.querySelector('.mini [data-ecouter]').getAttribute('data-etat')")
        verifier('téléphone : un seul appui sur le bouton lance la musique', bool(ok) and apres == 'lecture', (apres, etat(c) and {k: etat(c)[k] for k in ('ecoute', 'musiqueEnPause', 'attenteGeste')}))


def partie_debug():
    """Les outils de mise au point (pause de l'animation, réglages de la nuée, version allégée) n'existent qu'en mode debug."""
    charge = "performance.getEntriesByType('resource').some(function (r) { return /js\\/reglages\\.js/.test(r.name); })"
    outils = "document.querySelectorAll('.pied__outils, [data-allege], [data-pause-animation], [data-ouvrir-reglages]').length"
    for nom, suffixe in (('sans debug', '?lang=en&muet=1'), ('?debug=0', '?lang=en&muet=1&debug=0'), ('?panneau=1 sans debug', '?lang=en&muet=1&panneau=1')):
        with Chrome() as c:
            c.ouvrir(SITE + suffixe, attente=3.5)
            verifier('debug (%s) : rien dans le pied de page' % nom, c.js(outils) == 0, c.js(outils))
            verifier('debug (%s) : js/reglages.js n\'est pas chargé' % nom, not c.js(charge) and c.js('typeof window.Reglages') == 'undefined', c.js('typeof window.Reglages'))
            c.touche('p', 'KeyP')
            c.pomper(0.6)
            verifier('debug (%s) : la touche P ne fait rien, aucun panneau' % nom, not c.js("!!document.querySelector('.reglages')") and not c.js("document.documentElement.classList.contains('panneau-ouvert')"))
            e = etat(c)
            verifier('debug (%s) : le moteur tourne, nuée active, réglages par défaut' % nom, bool(e and e['nueeOk'] and not e['allege'] and e['params']), e and e.get('raisonAllege'))
            verifier('debug (%s) : repli = données, aucune erreur de console' % nom, c.js('JSON.stringify(window.SiteContenu.ecarts)') == '[]' and not erreurs(c), (c.js('JSON.stringify(window.SiteContenu.ecarts)'), erreurs(c)))
    # les mêmes valeurs de vol avec et sans le panneau : rien de ce qui est publié ne passait par lui
    with Chrome() as c:
        c.ouvrir(SITE + '?lang=en&muet=1&t=12', attente=3.5)
        sans = (etat(c) or {}).get('params')
        c.ouvrir(SITE + '?lang=en&muet=1&t=12&debug', attente=3.5)
        avec = (etat(c) or {}).get('params')
        verifier('debug : la nuée a les mêmes réglages avec et sans le panneau (horloge figée)', bool(sans) and sans == avec, {k: (sans.get(k), avec.get(k)) for k in (sans or {}) if avec and sans.get(k) != avec.get(k)} if sans and avec else (sans, avec))
    for nom, suffixe in (('?debug', '?lang=en&muet=1&debug'), ('?debug=1', '?lang=en&muet=1&debug=1'), ('#debug', '?lang=en&muet=1#debug')):
        with Chrome() as c:
            c.ouvrir(SITE + suffixe, attente=3.5)
            b = c.js("""(function () { var p = document.querySelector('.pied__credit .pied__outils'); if (!p) return null;
              return Array.prototype.map.call(p.querySelectorAll('button.pied__outil'), function (x) { return [x.hasAttribute('data-pause-animation') ? 'pause' : x.hasAttribute('data-ouvrir-reglages') ? 'reglages' : x.hasAttribute('data-allege') ? 'allege' : '?', x.textContent.trim(), x.hidden]; }); })()""")
            verifier('debug (%s) : les trois liens sont dans le pied de page, avec leur libellé' % nom, b == [['pause', 'Pause the animation', False], ['reglages', 'Cloud settings', False], ['allege', 'Lite version', False]], b)
            verifier('debug (%s) : js/reglages.js est chargé' % nom, c.js(charge) and c.js('typeof window.Reglages') == 'object', c.js('typeof window.Reglages'))
            verifier('debug (%s) : repli = données, aucune erreur de console' % nom, c.js('JSON.stringify(window.SiteContenu.ecarts)') == '[]' and not erreurs(c), (c.js('JSON.stringify(window.SiteContenu.ecarts)'), erreurs(c)))
            if nom != '?debug':
                continue
            c.touche('p', 'KeyP')
            c.pomper(0.8)
            verifier('debug : la touche P ouvre le panneau de la nuée', c.js("document.documentElement.classList.contains('panneau-ouvert')") and c.js("!!document.querySelector('.reglages')"))
            verifier('debug : plus d\'aimantation dans le panneau', not c.js("/aimant/i.test((document.querySelector('.reglages') || {}).textContent || '')"))
            c.touche('Escape')
            c.pomper(0.6)
            verifier('debug : Échap le referme', not c.js("document.documentElement.classList.contains('panneau-ouvert')"))
            c.defiler(c.js('document.documentElement.scrollHeight'), attente=1.2)
            c.cliquer_sel('[data-ouvrir-reglages]')
            c.pomper(0.8)
            verifier('debug : le lien « Réglages de la nuée » ouvre le panneau', c.js("document.documentElement.classList.contains('panneau-ouvert')") and c.js("document.querySelector('[data-ouvrir-reglages]').getAttribute('aria-expanded')") == 'true')
            c.touche('Escape')
            c.pomper(0.6)
            c.cliquer_sel('[data-pause-animation]')
            c.pomper(0.6)
            verifier('debug : « Pause de l\'animation » met l\'animation en pause', c.js("document.documentElement.classList.contains('animation-en-pause')") and c.js("document.querySelector('[data-pause-animation]').textContent.trim()") == 'Resume the animation', c.js("document.querySelector('[data-pause-animation]').textContent"))
            c.cliquer_sel('[data-pause-animation]')
            c.pomper(0.6)
            verifier('debug : … et la reprend', not c.js("document.documentElement.classList.contains('animation-en-pause')"))
            c.cliquer_sel('[data-allege]')
            c.pomper(4.0)
            e = etat(c)
            verifier('debug : « Version allégée » recharge la page en mode allégé, et propose « Version complète »', bool(e and e['allege']) and c.js("(document.querySelector('[data-allege]') || {}).textContent") == 'Full version', (e and e['allege'], c.js("(document.querySelector('[data-allege]') || {}).textContent")))
            c.ouvrir(SITE + '?lang=en&muet=1', attente=3.5)
            e = etat(c)
            verifier('debug : la préférence « allégée » vaut aussi hors debug ; ?lite=0 l\'oublie', bool(e and e['allege']))
            c.ouvrir(SITE + '?lang=en&muet=1&lite=0', attente=3.5)
            e = etat(c)
            verifier('debug : … ?lite=0 rend la version complète', bool(e and not e['allege']), e and e.get('raisonAllege'))


def partie_volume():
    """Les réglettes de volume : une pour la musique (barre du haut), une pour les vidéos (commandes du bloc vidéo)."""
    rect = lambda c, sel: c.js("(function () { var n = document.querySelector(%s); if (!n) return null; var b = n.getBoundingClientRect(), s = getComputedStyle(n); return { x: b.left, y: b.top, l: b.width, h: b.height, cache: n.hidden || s.display === 'none' || s.visibility === 'hidden', valeur: n.value, libelle: n.getAttribute('aria-label') }; })()" % json.dumps(sel))
    memoire = lambda c, cle: c.js("window.localStorage.getItem(%s)" % json.dumps(cle))

    def regler(c, sel, part):
        """Un vrai clic sur la réglette, à `part` de sa course (0 à 1)."""
        r = rect(c, sel)
        c.cliquer(r['x'] + 6 + (r['l'] - 12) * part, r['y'] + r['h'] / 2)
        c.pomper(0.5)

    with Chrome(autoplay=True) as c:
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=POSER)
        c.ouvrir(SITE + '?lang=en', attente=3.5)
        e = etat(c)
        if not e or e['volumeFixe']:
            verifier('volume : ce navigateur laisse régler le volume', False, e and e['volumeFixe'], informatif=True)
            return
        verifier('volume : au départ, les deux niveaux sont à 40 % et la musique à ce volume', e['niveauMusique'] == 0.4 and e['niveauVideo'] == 0.4 and 0.35 < e['volumeMusique'] < 0.45, {k: e[k] for k in ('niveauMusique', 'niveauVideo', 'volumeMusique')})
        c.defiler(500, attente=1.2)                       # la barre du haut porte son lecteur dès qu'on défile
        m = rect(c, '.mini [data-volume-musique]')
        b = rect(c, '.mini [data-playlist]')
        verifier('volume : une réglette pour la musique dans le lecteur de la barre du haut, à droite de ses boutons', bool(m) and not m['cache'] and m['l'] >= 50 and m['x'] >= b['x'] + b['l'] - 1 and m['libelle'] == 'Music volume' and m['valeur'] == '40', m)
        verifier('volume : pas de réglette dans le lecteur de l\'ouverture', c.js("document.querySelectorAll('[data-volume-musique]').length") == 1)
        g = c.js("(function () { var l = document.querySelector('.logo').getBoundingClientRect(), d = document.querySelector('.barre__droite').getBoundingClientRect(); return { logo: l.right, droite: d.left, large: document.documentElement.scrollWidth, vw: window.innerWidth }; })()")
        verifier('volume : la barre du haut tient sur sa ligne (1440 px), sans défilement horizontal', g['droite'] > g['logo'] + 8 and g['large'] <= g['vw'] + 1, g)
        regler(c, '.mini [data-volume-musique]', 0.7)
        e = etat(c)
        n1 = e['niveauMusique']
        verifier('volume : un clic sur la réglette règle le niveau de la musique', 0.6 <= n1 <= 0.8, n1)
        verifier('volume : … le volume réel de la musique le suit aussitôt', abs(e['volumeMusique'] - n1) < 0.03 and not e['musiqueMuette'] and not e['musiqueEnPause'], {k: e[k] for k in ('volumeMusique', 'musiqueMuette', 'musiqueEnPause')})
        verifier('volume : … et il est mémorisé (localStorage)', abs(float(memoire(c, 'pb-volume-musique') or -1) - n1) < 0.011, memoire(c, 'pb-volume-musique'))
        c.js("document.querySelector('.mini [data-volume-musique]').focus()")
        c.touche('ArrowRight')
        c.pomper(0.4)
        e = etat(c)
        verifier('volume : au clavier, la flèche droite monte d\'un cran', abs(e['niveauMusique'] - (n1 + 0.01)) < 0.006 and abs(e['volumeMusique'] - e['niveauMusique']) < 0.03, (n1, e['niveauMusique'], e['volumeMusique']))
        n1 = e['niveauMusique']
        # la vidéo : la musique s'efface, la vidéo se fait entendre à SON niveau
        haut = next(z['haut'] for z in e['sections'] if z['id'] == 'visuel-2')
        c.defiler(haut, attente=0.6)
        ok = attendre(c, lambda: (lambda v, e: v and v['actif'] and not v['enPause'] and e['musiqueEnPause'] and v['volume'] > 0.35 and v)(*scene(c)), 9)
        v, e = scene(c)
        verifier('volume : sur la vidéo, le relais se fait comme avant (musique en pause, vidéo à son niveau de départ : 40 %)', bool(ok) and not v['muette'] and 0.35 < v['volume'] < 0.45 and e['musiqueEnPause'], (v, e['musiqueEnPause']))
        r = rect(c, '#visuel-2 [data-video-volume]')
        geo = c.js("""(function () { var s = document.getElementById('visuel-2'), q = function (x) { var n = s.querySelector(x); if (!n || n.hidden) return null; var b = n.getBoundingClientRect(); return b.width && b.height ? { x: b.left, y: b.top, d: b.right, b: b.bottom } : null; };
          var v = q('[data-video-volume]'), autres = ['[data-video-precedente]', '[data-video-suivante]', '.visuel__points', '[data-video-cartel]', '[data-video-lecture]', '[data-video-son]'].map(q).filter(Boolean), sc = q('.visuel__scene');
          return { dans: v && v.x >= sc.x && v.d <= sc.d && v.y >= sc.y && v.b <= sc.b, croise: autres.filter(function (a) { return !(a.x >= v.d || a.d <= v.x || a.y >= v.b || a.b <= v.y); }).length, son: q('[data-video-son]'), v: v }; })()""")
        verifier('volume : une réglette pour les vidéos dans les commandes du bloc, à droite du bouton de son', bool(r) and not r['cache'] and r['libelle'] == 'Video volume' and r['valeur'] == '40' and geo['v']['x'] >= geo['son']['d'] - 1, (r, geo))
        verifier('volume : elle tient dans la vidéo et ne recouvre ni flèches, ni points, ni cartel, ni boutons', bool(geo['dans']) and geo['croise'] == 0, geo)
        regler(c, '#visuel-2 [data-video-volume]', 0.65)
        v, e = scene(c)
        n2 = e['niveauVideo']
        verifier('volume : un clic règle le niveau des vidéos ; le volume réel de la vidéo le suit', 0.5 <= n2 <= 0.9 and abs(v['volume'] - n2) < 0.03 and not v['muette'] and v['son'], (n2, v))
        verifier('volume : … sans toucher au niveau de la musique, et il est mémorisé', abs(e['niveauMusique'] - n1) < 0.001 and abs(float(memoire(c, 'pb-volume-video') or -1) - n2) < 0.011, (e['niveauMusique'], memoire(c, 'pb-volume-video')))
        c.js("document.querySelector('#visuel-2 [data-video-volume]').focus()")
        c.touche('Home')
        c.pomper(0.5)
        v, e = scene(c)
        verifier('volume : réglette des vidéos à zéro : volume nul, mais la vidéo n\'est pas « muette » (le bouton garde son rôle)', e['niveauVideo'] == 0 and v['volume'] == 0 and not v['muette'] and c.js("document.querySelector('#visuel-2 [data-video-son]').getAttribute('data-etat')") == 'son', (e['niveauVideo'], v))
        regler(c, '#visuel-2 [data-video-volume]', 0.5)
        n2 = etat(c)['niveauVideo']
        c.cliquer_sel('#visuel-2 [data-video-son]')
        c.pomper(0.8)
        v, e = scene(c)
        verifier('volume : le bouton de son coupe toujours le son ; la réglette s\'efface un peu, le niveau reste', v['muette'] and abs(e['niveauVideo'] - n2) < 0.001 and c.js("document.querySelector('#visuel-2 [data-video-volume]').classList.contains('est-muette')"), (v, e['niveauVideo']))
        c.cliquer_sel('#visuel-2 [data-video-son]')
        ok = attendre(c, lambda: (lambda v, e: not v['muette'] and abs(v['volume'] - n2) < 0.03 and v)(*scene(c)), 5)
        verifier('volume : … et le rend au niveau choisi', bool(ok), scene(c)[0])
        c.cliquer_sel('#visuel-2 [data-video-suivante]')
        c.pomper(1.5)
        verifier('volume : une vidéo sans son n\'a pas de réglette', c.js("document.querySelector('#visuel-2 [data-video-volume]').hidden") is True)
        # on quitte la vidéo : la musique reprend à SON niveau
        c.defiler(500, attente=0.6)
        ok = attendre(c, lambda: (lambda e: e['audible'] and not e['musiqueEnPause'] and abs(e['volumeMusique'] - n1) < 0.03 and e)(etat(c)), 9)
        e = etat(c)
        verifier('volume : en quittant la vidéo, la musique reprend à son niveau', bool(ok), {k: e[k] for k in ('audible', 'musiqueEnPause', 'volumeMusique', 'niveauMusique')})
        # la réglette de la musique à zéro : la musique joue, inaudible, sans jamais être remise à plein volume
        c.js("document.querySelector('.mini [data-volume-musique]').focus()")
        c.touche('Home')
        c.pomper(0.6)
        e = etat(c)
        verifier('volume : réglette de la musique à zéro : inaudible (un millième), toujours en lecture', e['niveauMusique'] == 0 and e['volumeMusique'] <= 0.002 and not e['musiqueEnPause'] and e['ecoute'], {k: e[k] for k in ('niveauMusique', 'volumeMusique', 'musiqueEnPause')})
        c.cliquer_sel('.mini [data-ecouter]')
        c.pomper(0.6)
        c.cliquer_sel('.mini [data-ecouter]')
        c.pomper(1.0)
        e = etat(c)
        verifier('volume : … pause puis lecture : elle ne revient pas à plein volume', e['ecoute'] and e['volumeMusique'] <= 0.002, {k: e[k] for k in ('ecoute', 'volumeMusique')})
        regler(c, '.mini [data-volume-musique]', 0.6)
        n1 = etat(c)['niveauMusique']
        # rechargement : les deux niveaux sont retrouvés
        c.ouvrir(SITE + '?lang=en', attente=3.5)
        c.defiler(500, attente=1.2)
        e = etat(c)
        m = rect(c, '.mini [data-volume-musique]')
        verifier('volume : après rechargement, les deux niveaux sont retrouvés', abs(e['niveauMusique'] - n1) < 0.011 and abs(e['niveauVideo'] - n2) < 0.011 and m['valeur'] == str(round(n1 * 100)), ({k: e[k] for k in ('niveauMusique', 'niveauVideo')}, m and m['valeur'], n1, n2))
        ok = attendre(c, lambda: (lambda e: not e['musiqueEnPause'] and abs(e['volumeMusique'] - n1) < 0.03 and e)(etat(c)), 6)
        verifier('volume : … et la musique repart à son niveau', bool(ok), etat(c)['volumeMusique'])
        verifier('volume : la réglette du bloc vidéo montre le niveau retrouvé', c.js("(document.querySelector('#visuel-2 [data-video-volume]') || {}).value") == str(round(n2 * 100)), c.js("(document.querySelector('#visuel-2 [data-video-volume]') || {}).value"))
        verifier('volume : repli = données, aucune erreur de console', c.js('JSON.stringify(window.SiteContenu.ecarts)') == '[]' and not erreurs(c), (c.js('JSON.stringify(window.SiteContenu.ecarts)'), erreurs(c)))
    # largeurs intermédiaires : la barre du haut tient, avec la réglette
    for largeur in (1280, 1180, 1024, 800):
        with Chrome(taille=(largeur, 800)) as c:
            c.ouvrir(SITE + '?lang=fr&muet=1', attente=3.0)
            c.defiler(500, attente=1.2)
            g = c.js("""(function () { var l = document.querySelector('.logo').getBoundingClientRect(), d = document.querySelector('.barre__droite').getBoundingClientRect(), m = document.querySelector('[data-volume-musique]'), r = m ? m.getBoundingClientRect() : null;
              var enfants = Array.prototype.filter.call(document.querySelector('.barre__droite').children, function (n) { return getComputedStyle(n).display !== 'none' && n.getBoundingClientRect().width > 0; }).map(function (n) { var b = n.getBoundingClientRect(); return [Math.round(b.left), Math.round(b.right)]; });
              var chevauche = false; for (var i = 1; i < enfants.length; i++) if (enfants[i][0] < enfants[i - 1][1] - 1) chevauche = true;
              return { logo: l.right, droite: d.left, large: document.documentElement.scrollWidth, vw: window.innerWidth, reglette: r ? r.width : 0, visible: !!m && getComputedStyle(m).display !== 'none', chevauche: chevauche, enfants: enfants }; })()""")
            verifier('volume : à %d px, la barre du haut tient avec la réglette (ni chevauchement, ni défilement horizontal)' % largeur, g['visible'] and g['droite'] > g['logo'] + 8 and not g['chevauche'] and g['large'] <= g['vw'] + 1, g)
    # téléphone : pas de réglette (les touches de l'appareil), rien ne déborde
    for largeur in (390, 320):
        with Chrome(taille=(largeur, 780), dpr=2, tactile=True) as c:
            c.cmd('Page.addScriptToEvaluateOnNewDocument', source=POSER)
            c.ouvrir(SITE + '?lang=en&muet=1', attente=3.5)
            c.defiler(500, attente=1.0)
            g = c.js("(function () { var q = document.querySelectorAll('.volume'); return { n: q.length, visibles: Array.prototype.filter.call(q, function (n) { return getComputedStyle(n).display !== 'none'; }).length, large: document.documentElement.scrollWidth, vw: window.innerWidth }; })()")
            verifier('volume : téléphone (%d px) : pas de réglette affichée, aucun défilement horizontal' % largeur, g['visibles'] == 0 and g['large'] <= g['vw'] + 1, g)


def partie_citations():
    with Chrome() as c:
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=POSER)
        c.ouvrir(SITE + '?lang=fr&muet=1', attente=2.0)
        lire = """(function () { var k = window.SiteSections && window.SiteSections.citations && window.SiteSections.citations(); var b = document.querySelector('.ouverture__bloc [data-citations]');
          if (!k || !b) return null; var f = b.querySelectorAll('.citation'), m = b.querySelector('.citation.est-montree');
          return { nombre: k.nombre, courant: k.courant(), duree: k.duree, figures: f.length, montrees: b.querySelectorAll('.citation.est-montree').length,
                   langue: m ? m.querySelector('blockquote').getAttribute('lang') : null, classe: m ? m.querySelector('blockquote').className : '', texte: m ? m.querySelector('blockquote').textContent.trim().slice(0, 60) : '',
                   source: m && m.querySelector('.citation__source') ? m.querySelector('.citation__source').textContent.replace(/\\s+/g, ' ').trim() : '' }; })()"""
        e0 = c.js(lire)
        if not e0 or e0['nombre'] < 2:
            verifier('citations : au moins deux citations pour l\'essai', False, e0, informatif=True)
            return
        verifier('citations : l\'ouverture porte ses citations, une seule montrée à la fois', e0['figures'] == e0['nombre'] and e0['montrees'] == 1, e0)
        verifier('citations : la durée réglée dans Pupitre est suivie (3 s posées pour l\'essai)', e0['duree'] == 3000, e0['duree'])
        verifier('citations : la typographie de la phrase de l\'ouverture (même classe)', 'ouverture__citation' in e0['classe'], e0['classe'])
        vues = {e0['courant']: e0}
        fin = time.time() + 3.6 * (e0['nombre'] + 1)
        while time.time() < fin and len(vues) < e0['nombre']:
            c.pomper(0.5)
            e = c.js(lire)
            if e: vues.setdefault(e['courant'], e)
        verifier('citations : elles tournent d\'elles-mêmes, toutes passent', len(vues) == e0['nombre'], sorted(vues))
        presse = [v for v in vues.values() if v['source']]
        verifier('citations : une citation de presse dit sa source (auteur, journal, année)', bool(presse) and all(any(ch.isdigit() for ch in v['source']) for v in presse), [v['source'] for v in vues.values()])
        verifier('citations : elle reste dans sa langue d\'origine, la page étant en français', any(v['langue'] and v['langue'] != 'fr' for v in presse) or all(v['langue'] for v in presse), [(v['langue'], v['texte']) for v in presse])
        t = c.js("""(function () { var s = document.querySelector('.citation__source'), m = document.querySelector('.citation__media'), h = document.querySelector('.hint__mot'); if (!s || !m || !h) return null; var a = getComputedStyle(s), b = getComputedStyle(m), k = getComputedStyle(h);
          return { memePolice: a.fontFamily === k.fontFamily && a.textTransform === k.textTransform && a.fontSize === k.fontSize && a.fontWeight === k.fontWeight, corpsSource: parseFloat(a.fontSize), corpsMedia: parseFloat(b.fontSize), graisseMedia: parseInt(b.fontWeight, 10), graisseSource: parseInt(a.fontWeight, 10), couleurMedia: b.color }; })()""")
        verifier('citations : la source est dans la typographie du libellé « Scroll »', bool(t) and t['memePolice'], t)
        verifier('citations : le nom du journal ressort (plus grand, plus gras, blanc)', bool(t) and t['corpsMedia'] > t['corpsSource'] and t['graisseMedia'] > t['graisseSource'] and t['couleurMedia'] == 'rgb(255, 255, 255)', t)
        # au survol, la rotation attend
        r = c.js("(function () { var b = document.querySelector('[data-citations]').getBoundingClientRect(); return [b.left + b.width / 2, b.top + b.height / 2]; })()")
        c.survoler(r[0], r[1])
        c.pomper(0.3)
        a = c.js(lire)['courant']
        c.pomper(4.2)
        b = c.js(lire)['courant']
        verifier('citations : pointeur dessus, la citation reste (le temps de la lire)', a == b, (a, b))
        verifier('citations : repli = données, aucune erreur de console', not erreurs(c), erreurs(c))


def partie_allege():
    with Chrome() as c:
        c.ouvrir(SITE + '?lang=en&muet=1&nuee=0&debug', attente=3.5)      # debug : le bouton « Version allégée » n'existe que là
        e = etat(c)
        verifier('allégé (?nuee=0) : sans nuée, mode allégé, sans Lenis', bool(e and not e['nueeOk'] and e['allege'] and not e['lenis']), e and {k: e[k] for k in ('nueeOk', 'allege', 'lenis', 'raisonAllege')})
        verifier('allégé : la page porte html.sans-nuee et html.allege', c.js("document.documentElement.classList.contains('sans-nuee') && document.documentElement.classList.contains('allege')"))
        verifier('allégé : la vidéo de la nuée est visible', bool(e and e['nueeVideo'] and e['nueeVideo']['visible']), e and e.get('nueeVideo'))
        c.pomper(1.5)
        e = etat(c)
        verifier('allégé : la vidéo de la nuée joue', bool(e and e['nueeVideo'] and e['nueeVideo']['joue']), 'le fichier assets/media/nuee-boucle.mp4 est-il là ? ' + str(e and e.get('nueeVideo')), informatif=True)
        verifier('allégé : visuels « lumière » en image seule', c.js("document.querySelectorAll('[data-animation].lumiere-echec').length") == c.js("document.querySelectorAll('[data-animation]').length"))
        verifier('allégé : en mode debug, le bouton « Version allégée » se retire (rien à basculer)', c.js("!!document.querySelector('[data-allege]') && document.querySelector('[data-allege]').hidden === true"))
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
        verifier('mouvement réduit : reconnu, sans Lenis', bool(e and e['reduit'] and not e['lenis']), e and {k: e[k] for k in ('reduit', 'lenis')})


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
        for lang in ('fr', 'en'):
            if lang == 'en':
                c.ouvrir(SITE + 'presse.html?lang=en', attente=2.5)
            l = c.js("""(function () { var r = [], q = document.querySelectorAll('.tableau--presse .tableau__action');
              Array.prototype.forEach.call(q, function (td) { var a = td.querySelectorAll('.lien'); if (a.length < 2) return; var x = a[0].getBoundingClientRect(), y = a[1].getBoundingClientRect();
                r.push({ ecart: Math.round(y.top - x.bottom), droite: Math.abs(x.right - y.right) <= 1, textes: [a[0].textContent.trim(), a[1].textContent.trim()] }); });
              return r; })()""")
            verifier('presse.html (%s) : des articles ont leurs deux liens' % lang, len(l) > 0, len(l), informatif=True)
            verifier('presse.html (%s) : les deux liens d\'un article sont l\'un sous l\'autre, espacés, alignés à droite' % lang, all(x['ecart'] >= 8 and x['droite'] for x in l), [x for x in l if x['ecart'] < 8 or not x['droite']][:3])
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
        c.ouvrir(SITE + '?lang=en&muet=1', attente=3)
        adresse = c.js("(function () { var f = document.querySelector('form[data-lettre]'); return f ? f.getAttribute('action') : ''; })()")
        verifier('lettre : le formulaire envoie à pupitre/inscription.php', 'inscription.php' in adresse, adresse)
        reponse = c.js("fetch(document.querySelector('form[data-lettre]').getAttribute('action'), { method: 'POST', headers: { 'Accept': 'application/json' }, body: new URLSearchParams({ email: 'essai-' + Date.now() + '@essai.pupitre.test', langue: 'en', origine: 'essai', b7q: '' }) }).then(function (r) { return r.text(); })")
        try:
            j = json.loads(reponse)
        except Exception:
            j = None
        verifier('lettre : Pupitre répond « ok » en JSON (adresse d\'essai, aucun mail ne part)', bool(j and j.get('ok')), reponse[:300])
        champs = c.js("(function () { var f = document.querySelector('form[data-lettre]'); return { nouveau: !!f.querySelector('input[name=b7q]'), ancien: !!f.querySelector('input[name=site_web]'), complete: (f.querySelector('input[name=b7q]') || {}).autocomplete || '' }; })()")
        verifier('lettre : le champ piège porte son nouveau nom, que le remplissage automatique ne vise pas', champs['nouveau'] and not champs['ancien'], champs)
        piege = c.js("fetch(document.querySelector('form[data-lettre]').getAttribute('action'), { method: 'POST', headers: { 'Accept': 'application/json' }, body: new URLSearchParams({ email: 'robot@essai.pupitre.test', langue: 'en', b7q: 'http://spam' }) }).then(function (r) { return r.text(); })")
        verifier('lettre : le piège à robots répond « ok » sans rien faire', '"ok":true' in piege.replace(' ', ''), piege[:200])
        mauvaise = c.js("fetch(document.querySelector('form[data-lettre]').getAttribute('action'), { method: 'POST', headers: { 'Accept': 'application/json' }, body: new URLSearchParams({ email: 'pas-une-adresse', langue: 'en' }) }).then(function (r) { return r.text(); })")
        verifier('lettre : une adresse invalide est refusée', '"code":"invalide"' in mauvaise.replace(' ', ''), mauvaise[:200])


def partie_referencement():
    """Ce que Pupitre écrit pour les moteurs (15/12/2026) : plan du site en parties, en-têtes, pages détaillées, listes statiques."""
    import re
    import urllib.request
    from xml.etree import ElementTree
    ns = {'s': 'http://www.sitemaps.org/schemas/sitemap/0.9'}

    def lire(chemin):
        with urllib.request.urlopen(SITE + chemin, timeout=10) as r:
            return r.read().decode('utf-8'), r.headers

    index, _ = lire('sitemap.xml')
    racine = ElementTree.fromstring(index)
    verifier('sitemap.xml : un index de plans', racine.tag == '{%s}sitemapindex' % ns['s'], racine.tag)
    parties = [e.text for e in racine.findall('s:sitemap/s:loc', ns)]
    verifier('sitemap.xml : la partie des pages et celle des concerts y sont', any(p.endswith('/sitemap-pages.xml') for p in parties) and any(p.endswith('/sitemap-concerts.xml') for p in parties), parties)
    base = parties[0].rsplit('/', 1)[0] + '/' if parties else ''
    adresses, titres = [], 0
    for p in parties:
        xml, _ = lire(p.split('/')[-1])
        u = ElementTree.fromstring(xml)
        locs = [e.text for e in u.findall('s:url/s:loc', ns)]
        verifier('%s : des adresses, toutes sous la même racine, toutes datées' % p.split('/')[-1], len(locs) > 0 and all(l.startswith(base) for l in locs) and len(u.findall('s:url/s:lastmod', ns)) == len(locs), locs[:3])
        titres += len(re.findall(r'</url> <!-- .+ -->', xml))
        adresses += locs
    verifier('plan : chaque adresse est suivie du titre de sa page, en commentaire', titres == len(adresses), (titres, len(adresses)))
    manquantes = [a for a in adresses if not os.path.exists(os.path.join(RACINE, a[len(base):] or 'index.html'))]
    verifier('plan : chaque adresse correspond à un fichier du site', not manquantes, manquantes[:5])
    concerts = [a for a in adresses if '/concerts/' in a]
    albums = [a for a in adresses if '/albums/' in a]
    verifier('plan : des pages de concerts (concerts/….html) et de disques (albums/….html)', bool(concerts) and bool(albums), (len(concerts), len(albums)), informatif=True)
    accueil, _ = lire('index.html')
    verifier('accueil : description, canonique, og:title, og:image, données structurées d\'identité', all(x in accueil for x in ('<meta name="description"', '<link rel="canonical" href="%s">' % base, '<meta property="og:title"', '<meta property="og:image"', '"@type":"Person"', '"ProfilePage"')))
    concerts_html, _ = lire('concerts.html')
    verifier('concerts.html : une description propre à la page et la liste statique des concerts', 'data-description="meta.description.concerts"' in concerts_html and concerts_html.count('agenda__simple--tous') >= 1 and len(re.findall(r'<li class="ligne">', concerts_html)) >= 3)
    presse_html, _ = lire('presse.html')
    verifier('presse.html : la liste statique des articles, avec leurs liens', 'agenda__simple--tous' in presse_html and 'ligne__detail' in presse_html)

    if concerts:
        chemin = concerts[0][len(base):]
        with Chrome() as c:
            c.ouvrir(SITE + chemin + '?lang=en', attente=2.5)
            verifier('page de concert : aucune erreur de console', not erreurs(c), erreurs(c))
            verifier('page de concert : les feuilles de style et scripts sont chargés depuis la racine (../)', c.js("getComputedStyle(document.body).fontFamily !== '' && !!document.querySelector('link[href^=\"../css/site.css\"]') && performance.getEntriesByType('resource').every(function (r) { return r.name.indexOf(location.origin) === 0 || r.name.indexOf('data:') === 0; })"))
            # un fil par bloc de langue : on lit celui qui est affiché
            fil_js = "(function () { var n = Array.prototype.filter.call(document.querySelectorAll('.fil-ariane'), function (x) { return x.getBoundingClientRect().height > 0; })[0]; if (!n) return null; var li = n.querySelectorAll('li'); return { fils: document.querySelectorAll('.fil-ariane').length, etapes: li.length, premier: li[0] && li[0].querySelector('a') && li[0].querySelector('a').getAttribute('href'), accueil: li[0] && li[0].textContent.trim(), dernier: li[li.length - 1] && li[li.length - 1].getAttribute('aria-current') }; })()"
            fil = c.js(fil_js)
            verifier('page de concert : un fil d\'Ariane visible en trois étapes, Accueil → Concerts → la page', bool(fil) and fil['etapes'] == 3 and fil['premier'] == '../' and fil['accueil'] == 'Home' and fil['dernier'] == 'page', fil)
            retour = c.js("(function () { var a = document.querySelector('.page__retour a'); return a ? a.getAttribute('href') : null; })()")
            verifier('page de concert : « Back to home » revient à l\'agenda de l\'accueil', retour == '../#agenda', retour)
            ld = c.js("Array.prototype.map.call(document.querySelectorAll('script[type=\"application/ld+json\"]'), function (s) { try { var d = JSON.parse(s.textContent); return (d['@graph'] || [d]).map(function (x) { return x['@type']; }); } catch (e) { return ['INVALIDE']; } })")
            verifier('page de concert : données structurées MusicEvent + BreadcrumbList, lisibles', bool(ld) and 'MusicEvent' in ld[0] and 'BreadcrumbList' in ld[0], ld)
            verifier('page de concert : canonique sur sa propre adresse', c.js("(document.querySelector('link[rel=canonical]') || {}).href") == concerts[0])
            titre_en = c.js('document.title')
            c.ouvrir(SITE + chemin + '?lang=fr', attente=2.5)
            verifier('page de concert : le titre change avec la langue', c.js('document.title') != titre_en and c.js('document.documentElement.lang') == 'fr', (titre_en, c.js('document.title')))
            fil = c.js(fil_js)
            verifier('page de concert (fr) : le fil d\'Ariane affiché est en français', bool(fil) and fil['accueil'] == 'Accueil', fil)
            # le clic sur « Back to home » arrive bien sur l'agenda de l'accueil
            c.cliquer_sel('.page__retour a')
            c.pomper(3)
            verifier('page de concert : le retour mène à l\'accueil, section agenda', c.js('location.pathname').endswith('/') and c.js('location.hash') == '#agenda' and c.js('window.scrollY') > 200, (c.js('location.href'), c.js('window.scrollY')))
    if albums:
        with Chrome() as c:
            c.ouvrir(SITE + albums[0][len(base):] + '?lang=en', attente=2.5)
            verifier('page de disque : aucune erreur de console', not erreurs(c), erreurs(c))
            verifier('page de disque : « Back to home » revient à la discographie', c.js("(document.querySelector('.page__retour a') || {}).getAttribute('href')") == '../#disques')
            ld = c.js("Array.prototype.map.call(document.querySelectorAll('script[type=\"application/ld+json\"]'), function (s) { try { var d = JSON.parse(s.textContent); return (d['@graph'] || [d]).map(function (x) { return x['@type']; }); } catch (e) { return ['INVALIDE']; } })")
            verifier('page de disque : données structurées MusicAlbum + BreadcrumbList', bool(ld) and 'MusicAlbum' in ld[0] and 'BreadcrumbList' in ld[0], ld)
    # sans JavaScript : la liste statique de concerts.html est lisible ; avec : le tableau l'a remplacée
    with Chrome() as c:
        c.cmd('Emulation.setScriptExecutionDisabled', value=True)
        c.ouvrir(SITE + 'concerts.html', attente=1.5)
        # les scripts de la page ne s'exécutent pas ; Runtime.evaluate (le pilote) lit le DOM tel que le HTML l'a posé
        n = c.js("document.querySelectorAll('.agenda__simple--tous .ligne').length", attendre_promesse=False)
        verifier('concerts.html sans JavaScript : la liste statique des concerts est dans la page', isinstance(n, int) and n >= 3, n)
        v = c.js("(function () { var e = document.querySelector('.agenda__simple--tous'); return e ? getComputedStyle(e).visibility + '/' + getComputedStyle(e).display + '/' + Math.round(e.getBoundingClientRect().height) : 'absent'; })()", attendre_promesse=False) or ''
        verifier('concerts.html sans JavaScript : la liste est visible', bool(v) and not v.startswith('hidden') and '/none/' not in v and not v.endswith('/0'), v)
        verifier('concerts.html sans JavaScript : aucun script n\'a tourné (le tableau n\'est pas construit)', not c.js("!!document.querySelector('[data-concerts] table, [data-concerts] .tableau')", attendre_promesse=False))
    with Chrome() as c:
        c.ouvrir(SITE + 'concerts.html?lang=en', attente=2.5)
        verifier('concerts.html avec JavaScript : le tableau a remplacé la liste statique', c.js("!document.querySelector('.agenda__simple--tous') && !!document.querySelector('[data-concerts] table, [data-concerts] .tableau')"))


def partie_consentement():
    """Le bandeau de consentement à la mesure d'audience (15/12/2026, js/consentement.js). L'hôte public est simulé
    (pierrebleuse.com résolu vers le serveur d'essai) et googletagmanager.com vers 127.0.0.1 : rien ne part vers Google,
    la balise demandée se heurte à un refus de connexion, ce qui prouve qu'elle l'a été. La zone MESURE des pages du
    dépôt est vide : le script qu'y écrirait la publication (mesure_tete, id d'essai) est injecté avant chaque page."""
    import subprocess
    from urllib.parse import urlsplit, urlunsplit
    from cdp import php_cli
    u = urlsplit(SITE)
    hote = u.hostname or 'localhost'
    public = urlunsplit((u.scheme, 'pierrebleuse.com' + (':%d' % u.port if u.port else ''), u.path, '', ''))
    regles = ['--host-resolver-rules=MAP pierrebleuse.com %s, MAP www.googletagmanager.com 127.0.0.1' % ('127.0.0.1' if hote == 'localhost' else hote)]
    r = subprocess.run([php_cli(), '-r', 'require "%s/pupitre/inclus/amorce.php"; echo implode("\\n", array_slice(mesure_tete("https://pierrebleuse.com/", "GTM-ESSAI001", ""), 1, -1));' % RACINE],
                       capture_output=True, text=True, cwd=RACINE)
    zone = r.stdout if r.returncode == 0 else ''
    verifier('la zone MESURE d\'essai se calcule (mesure_tete, Pupitre)', 'window.pbMesure' in zone, (r.returncode, r.stderr[-300:]))
    if 'window.pbMesure' not in zone: return
    ETAT = """(function () { var b = document.querySelector('.consentement'); var r = b && !b.hidden ? b.getBoundingClientRect() : null;
      return { present: !!b, visible: !!(b && !b.hidden && r && r.width > 0), rect: r ? [Math.round(r.left), Math.round(r.top), Math.round(r.right), Math.round(r.bottom)] : null,
        texte: b ? b.textContent.replace(/\\u00a0/g, ' ').trim() : '', savoir: b && b.querySelector('.consentement__savoir') ? b.querySelector('.consentement__savoir').getAttribute('href') : null,
        etat: window.pbConsentement ? window.pbConsentement.etat() : 'pas de script', actif: window.pbConsentement ? window.pbConsentement.actif : null,
        balise: !!document.querySelector('script[src*="googletagmanager.com"]'), dataLayer: Array.isArray(window.dataLayer) ? window.dataLayer.length : null,
        retourHaut: (function () { var e = document.querySelector('.retour-haut'); return e ? getComputedStyle(e).bottom : null; })(), vw: innerWidth, vh: innerHeight }; })()"""
    def balise_demandee(c): return any('googletagmanager' in e or 'ERR_CONNECTION_REFUSED' in e for e in c.erreurs)
    def autres_erreurs(c): return [e for e in c.erreurs if 'googletagmanager' not in e and 'ERR_CONNECTION_REFUSED' not in e]

    with Chrome(extra=regles) as c:
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=zone)
        c.ouvrir(public + 'index.html?muet=1&lang=en', attente=3.0)
        e = c.js(ETAT)
        verifier('hôte public : le bandeau est posé, visible, en bas à droite', e['actif'] is True and e['visible'] and e['rect'][2] <= e['vw'] and e['rect'][3] <= e['vh'] and e['rect'][0] > e['vw'] / 2 and e['rect'][1] > e['vh'] * 0.8, e)
        verifier('bandeau : la question, Yes, No, Learn more (vers confidentialite.html#consentement)', e['texte'].startswith('Allow audience measurement (Google Analytics)?') and 'Yes' in e['texte'] and 'Learn more' in e['texte'] and e['savoir'] == 'confidentialite.html#consentement', e)
        hint = c.js("(function(){var h=document.querySelector('.hint'); if(!h) return null; var r=h.getBoundingClientRect(); return [Math.round(r.left), Math.round(r.right)];})()")
        verifier('bandeau : ne recouvre pas le bouton Scroll', hint is None or e['rect'][0] >= hint[1], (hint, e['rect']))
        verifier('avant tout choix : aucune balise, aucun dataLayer, rien demandé à googletagmanager', not e['balise'] and e['dataLayer'] is None and not balise_demandee(c) and e['etat'] is None, (e, c.erreurs))
        verifier('bandeau : le retour en haut est monté au-dessus', float((e['retourHaut'] or '0').replace('px', '')) > 40, e['retourHaut'])
        verifier('bandeau : aucune erreur de console', not c.erreurs, c.erreurs)
        c.cliquer_sel('[data-consentement="non"]')
        c.pomper(0.5)
        e = c.js(ETAT)
        verifier('« No » : fermé, choix « non » gardé, toujours rien vers Google', not e['visible'] and e['etat'] == 'non' and not e['balise'] and not balise_demandee(c), (e, c.erreurs))
        c.ouvrir(public + 'concerts.html?lang=en', attente=2.5)
        e = c.js(ETAT)
        verifier('page suivante : le refus est retenu, pas de bandeau, pas de balise', not e['present'] and not e['balise'] and e['etat'] == 'non', e)
        c.js("localStorage.setItem('pb-consentement', 'non|2026-01-01')")
        c.ouvrir(public + 'presse.html?lang=fr', attente=2.5)
        e = c.js(ETAT)
        verifier('un choix de plus de six mois : la question est reposée, en français', e['visible'] and e['etat'] is None and 'Autoriser la mesure d\'audience (Google Analytics) ?' in e['texte'].replace('’', "'") and 'Oui' in e['texte'], e)
        c.cliquer_sel('[data-consentement="oui"]')
        c.pomper(1.0)
        e = c.js(ETAT)
        verifier('« Yes » : fermé, choix « oui », balise ajoutée au <head>, dataLayer amorcé, demande partie vers googletagmanager', not e['visible'] and e['etat'] == 'oui' and e['balise'] and e['dataLayer'] == 1 and balise_demandee(c), (e, c.erreurs))
        verifier('« Yes » : le retour en haut reprend sa place', e['retourHaut'] == '24px', e['retourHaut'])
        c.ouvrir(public + 'index.html?muet=1&lang=en', attente=3.0)
        e = c.js(ETAT)
        verifier('page suivante : pas de bandeau, la balise se charge d\'elle-même', not e['present'] and e['balise'] and e['dataLayer'] == 1, e)
        verifier('aucune autre erreur de console', not autres_erreurs(c), autres_erreurs(c))
        # changer d'avis depuis la page Confidentialité (ancre #consentement : à l'arrivée, puis par un lien de la page)
        c.ouvrir(public + 'confidentialite.html?lang=en#consentement', attente=2.5)
        e = c.js(ETAT)
        verifier('confidentialite.html#consentement : le bandeau se rouvre malgré le oui gardé, sans lien « Learn more »', e['visible'] and e['etat'] == 'oui' and e['savoir'] is None, e)
        c.cliquer_sel('[data-consentement="non"]')
        c.pomper(0.4)
        lien = c.js("(function () { var a = document.querySelector('a[href=\"#consentement\"]'); if (!a) { document.body.insertAdjacentHTML('beforeend', '<a id=\"essai-consentement\" href=\"#consentement\" style=\"position:fixed;left:20px;top:300px;z-index:99\">x</a>'); return 'pose'; } a.scrollIntoView({ block: 'center' }); return 'page'; })()")
        c.pomper(0.3)
        c.cliquer_sel('a[href="#consentement"]')
        c.pomper(0.5)
        e = c.js(ETAT)
        verifier('un clic sur « change my choice » (#consentement) rouvre le bandeau (lien %s)' % ('de la page' if lien == 'page' else 'posé pour l\'essai : la page n\'est pas publiée avec le nouveau texte'), e['visible'], e)
        verifier('confidentialité : aucune autre erreur de console (la balise, chargée d\'office après le oui, est refusée par 127.0.0.1 : attendu)', not autres_erreurs(c), autres_erreurs(c))
    with Chrome(taille=(390, 844), dpr=2, tactile=True, extra=regles) as c:
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=zone)
        c.ouvrir(public + 'index.html?muet=1&lang=en', attente=3.5)
        e = c.js(ETAT)
        barre = c.js("(function(){var b=document.querySelector('.barre'); if(!b) return null; return Math.round(b.getBoundingClientRect().bottom);})()")
        verifier('téléphone : bandeau sous la barre du haut, à droite, dans la fenêtre', e['visible'] and e['rect'][2] <= e['vw'] and e['rect'][0] >= 0 and (barre is None or e['rect'][1] >= barre - 2) and e['rect'][3] < e['vh'] * 0.6, (barre, e))
        verifier('téléphone : aucune erreur de console', not c.erreurs, c.erreurs)
        p = c.js("(function(){var r=document.querySelector('[data-consentement=\"oui\"]').getBoundingClientRect(); return [r.left+r.width/2, r.top+r.height/2];})()")
        c.cmd('Input.dispatchTouchEvent', type='touchStart', touchPoints=[{'x': p[0], 'y': p[1]}])
        c.cmd('Input.dispatchTouchEvent', type='touchEnd', touchPoints=[])
        c.pomper(0.8)
        e = c.js(ETAT)
        verifier('téléphone : un toucher sur « Yes » ferme et charge', not e['visible'] and e['etat'] == 'oui' and e['balise'], e)
    with Chrome() as c:
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=zone)
        c.ouvrir(SITE + 'index.html?muet=1&lang=en#consentement', attente=3.0)
        e = c.js(ETAT)
        verifier('hors de l\'hôte public : pas de pbMesure, script inactif, aucun bandeau même avec #consentement, aucune balise', e['actif'] is False and not e['present'] and not e['balise'] and not c.erreurs, (e, c.erreurs))

    # Le compteur Metricool (1.12) : sans cookie, chargé sans attendre ; il ne fait pas paraître le bandeau, qui ne concerne que Google.
    # tracker.metricool.com est résolu vers 127.0.0.1 (la demande se heurte à un refus : elle est partie, rien n'atteint Metricool) ;
    # une cale posée avant la page répond à la place de be.js (window.beTracker) pour vérifier l'appel fait avec le hash.
    HASH = 'essaiMetricool0123456789abcdef01'
    def zone_de(ga, mc):
        r = subprocess.run([php_cli(), '-r', 'require "%s/pupitre/inclus/amorce.php"; echo implode("\\n", array_slice(mesure_tete("https://pierrebleuse.com/", "%s", "%s"), 1, -1));' % (RACINE, ga, mc)],
                           capture_output=True, text=True, cwd=RACINE)
        if r.returncode != 0: return ''
        # dans une page, la zone est dans le <head> : injectée avant la page, elle attend qu'il existe (comme à sa vraie place)
        return ('(function () { function zone() {\n' + r.stdout + '\n} if (document.head) zone(); else { var o = new MutationObserver(function () {'
                ' if (document.head) { o.disconnect(); zone(); } }); o.observe(document, { childList: true, subtree: true }); } })();')
    CALE = """window.__mc = []; (function () { var ap = Node.prototype.appendChild; Node.prototype.appendChild = function (n) { var r = ap.call(this, n);
      if (n && n.tagName === 'SCRIPT' && /tracker\\.metricool\\.com/.test(n.src)) { window.beTracker = { t: function (o) { window.__mc.push(o); } }; setTimeout(function () { if (n.onload) n.onload(); }, 0); }
      return r; }; })();"""
    MC = """(function () { var s = document.querySelector('script[src*="tracker.metricool.com"]'); return { src: s ? s.src : null, appels: window.__mc || null,
      bandeau: !!document.querySelector('.consentement'), actif: window.pbConsentement ? window.pbConsentement.actif : null, google: !!document.querySelector('script[src*="googletagmanager.com"]'),
      cookie: document.cookie, choix: localStorage.getItem('pb-consentement') }; })()"""
    def tracker_demande(c): return any('ERR_CONNECTION_REFUSED' in e for e in c.erreurs)
    regles_mc = [regles[0] + ', MAP tracker.metricool.com 127.0.0.1']
    seule = zone_de('', HASH)
    verifier('la zone MESURE Metricool seul se calcule (mesure_tete, Pupitre)', 'tracker.metricool.com' in seule and 'pbMesure' not in seule, seule[:200])
    deux = zone_de('GTM-ESSAI001', HASH)
    if 'tracker.metricool.com' not in seule or 'pbMesure' not in deux: return
    with Chrome(extra=regles_mc) as c:
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=CALE)
        ident = c.cmd('Page.addScriptToEvaluateOnNewDocument', source=seule).get('identifier')
        c.ouvrir(public + 'index.html?muet=1&lang=en', attente=3.0)
        m = c.js(MC)
        verifier('Metricool seul : be.js demandé dès l\'arrivée (refusé par 127.0.0.1 : attendu), appelé avec le hash', m['src'] == 'https://tracker.metricool.com/resources/be.js' and tracker_demande(c) and m['appels'] == [{'hash': HASH}], (m, c.erreurs))
        verifier('Metricool seul : aucun bandeau (rien à consentir), rien vers Google', not m['bandeau'] and m['actif'] is False and not m['google'], m)
        verifier('Metricool seul : aucun cookie, aucun choix enregistré', m['cookie'] == '' and m['choix'] is None, m)
        c.erreurs.clear()
        c.cmd('Page.removeScriptToEvaluateOnNewDocument', identifier=ident)
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=deux)
        c.cmd('Storage.clearDataForOrigin', origin=urlunsplit((u.scheme, 'pierrebleuse.com' + (':%d' % u.port if u.port else ''), '', '', '')), storageTypes='all')
        c.ouvrir(public + 'concerts.html?lang=en', attente=2.5)
        m = c.js(MC)
        verifier('Metricool et Google : avant tout choix, Metricool compte déjà, Google attend (bandeau visible)', m['src'] and m['appels'] == [{'hash': HASH}] and m['bandeau'] and m['actif'] is True and not m['google'], m)
        c.cliquer_sel('[data-consentement="oui"]')
        c.pomper(0.8)
        m = c.js(MC)
        verifier('Metricool et Google : « Yes » charge Google, Metricool n\'est pas appelé une seconde fois', m['google'] and m['appels'] == [{'hash': HASH}], m)
    with Chrome(extra=regles_mc) as c:
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=CALE)
        c.cmd('Page.addScriptToEvaluateOnNewDocument', source=seule)
        c.ouvrir(SITE + 'index.html?muet=1&lang=en', attente=2.5)
        m = c.js(MC)
        verifier('hors de l\'hôte public : Metricool ne se charge pas', m['src'] is None and m['appels'] == [] and not tracker_demande(c), (m, c.erreurs))


PARTIES = {'accueil': partie_accueil, 'agenda': partie_agenda, 'musique': partie_musique, 'defilement': partie_defilement, 'videos': partie_videos,
           'volume': partie_volume, 'debug': partie_debug, 'citations': partie_citations, 'allege': partie_allege,
           'pages': partie_pages, 'diagnostic': partie_diagnostic, 'lettre': partie_lettre, 'referencement': partie_referencement,
           'consentement': partie_consentement}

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
