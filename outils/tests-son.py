#!/usr/bin/env python3
"""tests-son.py : un geste ouvre tous les sons de la page, vidéos comprises (12/12/2026).

    python3 outils/tests-son.py [URL_DU_SITE]        défaut : http://localhost:8888/pierrebleuse/
    python3 outils/tests-son.py URL --ancien         témoin : on attend l'ancien comportement

Le site doit avoir une vidéo (avec bande-son) dans le bloc visuel « visuel-2 ».

Cinq parcours : « Click to start » en haut de page puis descente vers la vidéo ; descente d'abord, clic devant la
vidéo ; bouton de lecture de la barre du haut ; clavier ; téléphone (tap). Chrome est lancé avec
--autoplay-policy=user-gesture-required. Les lectures de l'état se font SANS userGesture (c.js de outils/cdp.py en
donnerait un à chaque appel et fausserait l'essai).

LIMITE : Chrome accorde le son à la page entière dès le premier geste ; Safari (ordinateur, iPhone) l'accorde
vidéo par vidéo. Cet essai contrôle la logique du site (ouvrirSons() de js/main.js, la musique qui se tait, le
bouton de la vidéo), pas la règle de Safari : celle-ci se vérifie à la main, sur un vrai Safari et un vrai iPhone.
"""
import json, os, sys, time
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from cdp import Chrome

SITE = (next((a for a in sys.argv[1:] if not a.startswith('--')), None) or 'http://localhost:8888/pierrebleuse/').rstrip('/') + '/'
ANCIEN = '--ancien' in sys.argv
POLITIQUE = ['--autoplay-policy=user-gesture-required']
ok = ko = 0

def verifier(nom, cond, detail=None):
    global ok, ko
    if cond: ok += 1; print('  ok  ', nom)
    else: ko += 1; print('  KO  ', nom, '—', json.dumps(detail, ensure_ascii=False)[:400])

def lire(c, expr):
    r = c.cmd('Runtime.evaluate', expression=expr, returnByValue=True, awaitPromise=True)
    if 'exceptionDetails' in r: raise RuntimeError(str(r['exceptionDetails']))
    return r.get('result', {}).get('value')

def etat(c):
    return json.loads(lire(c, 'JSON.stringify(window.__h4 ? window.__h4.etat() : null)') or 'null')

def scene(c, ident='visuel-2'):
    e = etat(c)
    return next((v for v in e['videos'] if v['id'] == ident), None), e

def defiler(c, y, attente=0.8):
    lire(c, '(function(){var l=window.__h4&&window.__h4.lenis; if(l&&l.scrollTo) l.scrollTo(%d,{immediate:true,force:true}); window.scrollTo(0,%d);})()' % (y, y))
    c.pomper(attente)

def haut_video(c):
    return int(lire(c, "(function(){var s=document.getElementById('visuel-2'); return s.getBoundingClientRect().top + window.scrollY;})()"))

def attendre(c, cond, duree=8):
    fin = time.time() + duree
    while time.time() < fin:
        c.pomper(0.3)
        r = cond()
        if r: return r
    return None

def clic_sel(c, sel):
    r = lire(c, '(function(){var e=document.querySelector(%s); if(!e) return null; var r=e.getBoundingClientRect(); return [r.left+r.width/2, r.top+r.height/2];})()' % json.dumps(sel))
    c.cliquer(r[0], r[1])

print('A. « Click to start » en haut de page, puis on descend vers la vidéo')
with Chrome(autoplay=False, extra=POLITIQUE) as c:
    c.ouvrir(SITE + '?lang=en', attente=3.5)
    e = etat(c)
    verifier('la musique attend un geste, l\'invitation est là', e['attenteGeste'] and e['invite'] and not e['ecoute'], {k: e[k] for k in ('attenteGeste', 'invite', 'ecoute')})
    c.cliquer(720, 450)                       # « Click to start », au milieu de l'écran
    c.pomper(2.5)
    e = etat(c)
    verifier('le clic lance la musique', e['ecoute'] and not e['musiqueEnPause'], {k: e[k] for k in ('ecoute', 'musiqueEnPause')})
    if not ANCIEN:
        verifier('le clic a ouvert le son de chaque vidéo de la page', bool(e.get('sonsOuverts')) and all(e['sonsOuverts']), e.get('sonsOuverts'))
        aff = lire(c, "(function(){var v=document.querySelector('#visuel-2 video'); return {pause: v.paused, t: v.currentTime, muette: v.muted, affiche: !!v.getAttribute('poster')};})()")
        verifier('… sans la lancer : elle attend, au début, muette', aff['pause'] and aff['t'] == 0 and aff['muette'], aff)
    defiler(c, haut_video(c), attente=0.5)
    r = attendre(c, lambda: (lambda v, e: v['actif'] and not v['enPause'] and e['musiqueEnPause'] and (v, e))(*scene(c)), 9)
    v, e = r if r else scene(c)
    if ANCIEN:
        verifier('TÉMOIN (ancien code) : la vidéo part MUETTE, le navigateur lui a refusé le son', v['actif'] and not v['enPause'] and v['muette'], v)
    else:
        verifier('en arrivant sur la vidéo, elle part AVEC son son, sans nouveau geste', v['actif'] and not v['enPause'] and not v['muette'] and v['son'], v)
        verifier('… et la musique s\'est tue (jamais deux sons)', e['musiqueEnPause'] and not e['audible'], {k: e[k] for k in ('musiqueEnPause', 'audible')})
        # on remonte : la musique reprend ; on redescend : la vidéo retrouve son son
        defiler(c, 0, attente=0.5)
        r = attendre(c, lambda: (lambda v, e: e['audible'] and not e['musiqueEnPause'] and v['enPause'] and (v, e))(*scene(c)), 9)
        verifier('en remontant, la vidéo s\'arrête et la musique reprend', bool(r), scene(c)[0])
        defiler(c, haut_video(c), attente=0.5)
        r = attendre(c, lambda: (lambda v, e: v['actif'] and not v['enPause'] and not v['muette'] and (v, e))(*scene(c)), 9)
        verifier('en redescendant, la vidéo a de nouveau son son', bool(r), scene(c)[0])
        # couper le son de la vidéo, remonter, relancer la musique par Play : tous les sons reviennent
        clic_sel(c, '#visuel-2 [data-video-son]'); c.pomper(0.6)
        v, e = scene(c)
        verifier('le bouton de la vidéo coupe son son', v['muette'] and e['prefSonVideo'] is False, (v['muette'], e['prefSonVideo']))
        defiler(c, 400, attente=1.0)
        attendre(c, lambda: (lambda v, e: e['audible'] and not e['musiqueEnPause'])(*scene(c)), 9)
        clic_sel(c, '.mini [data-ecouter]'); c.pomper(0.8)       # pause
        e = etat(c)
        verifier('Pause arrête la musique', not e['ecoute'], e['ecoute'])
        clic_sel(c, '.mini [data-ecouter]'); c.pomper(1.5)       # play
        e = etat(c)
        verifier('Play relance la musique, et le son des vidéos suit de nouveau la musique', e['ecoute'] and e['prefSonVideo'] is None, (e['ecoute'], e['prefSonVideo']))
        defiler(c, haut_video(c), attente=0.5)
        r = attendre(c, lambda: (lambda v, e: v['actif'] and not v['enPause'] and not v['muette'] and (v, e))(*scene(c)), 9)
        verifier('… la vidéo repart donc avec son son', bool(r), scene(c)[0])
    print('    erreurs de console :', [x for x in c.erreurs][:3])

print('B. on descend sans rien toucher, puis « Click to start » devant la vidéo')
with Chrome(autoplay=False, extra=POLITIQUE) as c:
    c.ouvrir(SITE + '?lang=en', attente=3.5)
    defiler(c, haut_video(c), attente=0.5)
    r = attendre(c, lambda: (lambda v, e: v['actif'] and not v['enPause'] and (v, e))(*scene(c)), 9)
    v, e = r if r else scene(c)
    verifier('sans geste, la vidéo joue muette et l\'invitation revient devant elle', v['actif'] and v['muette'] and e['invite'] and e['attenteGeste'], (v['muette'], e['invite'], e['attenteGeste']))
    c.cliquer(720, 450); c.pomper(1.5)
    v, e = scene(c)
    if ANCIEN:
        verifier('TÉMOIN (ancien code) : après le clic, la vidéo reste MUETTE', v['muette'] and not v['enPause'], v)
    else:
        verifier('le clic rend son son à la vidéo qu\'on regarde, tout de suite', not v['muette'] and v['son'] and not v['enPause'], v)
        verifier('… la musique est demandée et attend qu\'on quitte la vidéo', e['ecoute'] and e['musiqueEnPause'] and not e['invite'], {k: e[k] for k in ('ecoute', 'musiqueEnPause', 'invite')})
        defiler(c, 0, attente=0.5)
        r = attendre(c, lambda: (lambda v, e: e['audible'] and not e['musiqueEnPause'])(*scene(c)), 9)
        verifier('en remontant, la musique part', bool(r), etat(c)['musiqueEnPause'])

print('C. Play de la barre du haut (pas « Click to start »), puis on descend')
with Chrome(autoplay=False, extra=POLITIQUE) as c:
    c.ouvrir(SITE + '?lang=en', attente=3.5)
    clic_sel(c, '.lecteur [data-ecouter]'); c.pomper(2.0)
    e = etat(c)
    verifier('Play lance la musique', e['ecoute'] and not e['musiqueEnPause'], {k: e[k] for k in ('ecoute', 'musiqueEnPause')})
    defiler(c, haut_video(c), attente=0.5)
    r = attendre(c, lambda: (lambda v, e: v['actif'] and not v['enPause'] and e['musiqueEnPause'] and (v, e))(*scene(c)), 9)
    v, e = r if r else scene(c)
    if ANCIEN: verifier('TÉMOIN (ancien code) : la vidéo part MUETTE', v['muette'], v)
    else: verifier('la vidéo part avec son son', not v['muette'] and v['son'] and not v['enPause'], v)

print('D. au clavier : une touche vaut un geste')
with Chrome(autoplay=False, extra=POLITIQUE) as c:
    c.ouvrir(SITE + '?lang=en', attente=3.5)
    c.touche('a'); c.pomper(2.0)
    e = etat(c)
    verifier('la touche lance la musique', e['ecoute'] and not e['musiqueEnPause'], {k: e[k] for k in ('ecoute', 'musiqueEnPause')})
    defiler(c, haut_video(c), attente=0.5)
    r = attendre(c, lambda: (lambda v, e: v['actif'] and not v['enPause'] and e['musiqueEnPause'] and (v, e))(*scene(c)), 9)
    v, e = r if r else scene(c)
    if not ANCIEN: verifier('la vidéo part avec son son', not v['muette'] and v['son'], v)

print('E. téléphone (tactile, 390 px) : un tap, puis on descend')
with Chrome(taille=(390, 844), dpr=2, tactile=True, autoplay=False, extra=POLITIQUE) as c:
    c.ouvrir(SITE + '?lang=en', attente=3.5)
    c.cmd('Input.dispatchTouchEvent', type='touchStart', touchPoints=[{'x': 195, 'y': 420}])
    c.cmd('Input.dispatchTouchEvent', type='touchEnd', touchPoints=[])
    c.pomper(2.5)
    e = etat(c)
    verifier('le tap lance la musique', e['ecoute'] and not e['musiqueEnPause'], {k: e[k] for k in ('ecoute', 'musiqueEnPause', 'attenteGeste')})
    if not ANCIEN: verifier('le tap a ouvert le son des vidéos', bool(e.get('sonsOuverts')) and all(e['sonsOuverts']), e.get('sonsOuverts'))
    defiler(c, haut_video(c), attente=0.5)
    r = attendre(c, lambda: (lambda v, e: v['actif'] and not v['enPause'] and e['musiqueEnPause'] and (v, e))(*scene(c)), 9)
    v, e = r if r else scene(c)
    if ANCIEN: verifier('TÉMOIN (ancien code) : la vidéo part MUETTE', v['muette'], v)
    else: verifier('la vidéo part avec son son', not v['muette'] and v['son'] and not v['enPause'], v)

print('\n%d ok, %d KO' % (ok, ko))
sys.exit(1 if ko else 0)
