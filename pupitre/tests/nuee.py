#!/usr/bin/env python3
"""nuee.py : essai de l'atelier « Visuels de la nuée » (Médiathèque) et du fond « vol d'étourneaux » des modèles de publication,
dans un vrai navigateur (Chrome headless, outils/cdp.py du site).

    PHP_CLI=/Applications/MAMP/bin/php/php8.4.1/bin/php python3 pupitre/tests/nuee.py

Sur la base locale, migrations passées (029 comprise), Pupitre servi à APP_URL (pupitre/.env). Trois comptes d'essai en .test sont
créés puis retirés ; les médias et le modèle rangés par l'essai sont supprimés à la fin (le journal garde la trace). Vérifie :

  1. la page : l'entrée du menu « Médiathèque › Visuels de la nuée », le moteur du site chargé par moteur-site.php, WebGL2, l'aperçu
     dessiné (des points clairs sur le fond du site), le vol qui se déroule, la pause, le curseur d'instant ;
  2. les images : une image au format coché (1080 × 1350) ; le fond du site, le fond blanc (le vol en encre), sans fond (PNG transparent :
     alpha variable, couleur remise à pleine lumière), une couleur ; une taille libre ; un carrousel de trois images qui, bord à bord,
     redonnent l'image entière rendue d'un coup au même instant ;
     la couleur des points (1.12) : choisie, sur fond noir, blanc et sans fond, chaque pixel marqué est entre le fond et cette couleur ;
     l'alerte quand elle est trop proche du fond ; le nombre de points (1.12) : le réglage du site au départ, moins de points allumés au
     minimum, davantage au maximum, le retour au réglage du site ;
  3. le rangement dans la médiathèque (ajax/nuee.php) : des lignes « image » PNG, titrées, mesurées, le fichier dans stockage/medias ;
  4. la vidéo : deux secondes au format 1280 × 720, enregistrée en direct, rangée et convertie en MP4 H.264 quand ffmpeg est là ;
  5. le modèle de publication : la case « vol d'étourneaux » montre le curseur d'instant et change l'aperçu ; un modèle d'essai
     enregistré avec ce fond le garde (fond_nuee, fond_nuee_t) et le remontre ;
  6. les droits : l'éditeur ouvre l'atelier, l'agent non (403) ; moteur-site.php ne sert que les deux scripts de la nuée.
  Depuis le 17/12/2026, « Générer » télécharge et range d'un geste (deux cases cochées par défaut) : le téléchargement réel est
  relevé dans un dossier d'essai (Browser.setDownloadBehavior), le rangement en base ; le bloc des fichiers vient à l'écran.
"""
import json, os, secrets, shutil, subprocess, sys, tempfile, time, urllib.parse

RACINE = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(RACINE, 'outils'))
from cdp import Chrome, adresse_site, php_cli  # noqa: E402

PHP = php_cli()
SITE = adresse_site()
P = SITE + 'pupitre/'
MDP = secrets.token_urlsafe(18)
JETON = 'essai-nuee-' + secrets.token_hex(3)
echecs = []


def comptes(*args, env=None):
    r = subprocess.run([PHP, os.path.join(RACINE, 'pupitre', 'tests', 'comptes-essai.php'), *args], capture_output=True, text=True, env={**os.environ, **(env or {})})
    if r.returncode != 0:
        raise SystemExit('comptes-essai : ' + r.stderr.strip())
    return r.stdout.strip()


def php(code):
    """Exécute du PHP dans le contexte de Pupitre et rend la sortie."""
    r = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True)
    if r.returncode != 0:
        raise SystemExit('php : ' + r.stderr.strip() + r.stdout.strip())
    return r.stdout.strip()


def verifier(condition, quoi):
    print(('  ok     ' if condition else '  ÉCHEC  ') + quoi)
    if not condition:
        echecs.append(quoi)


def page_saine(c, quoi):
    texte = c.js('document.body ? document.body.innerText : ""') or ''
    php_ko = any(m in texte for m in ('Warning:', 'Fatal error', 'Notice:', 'Deprecated:', 'Parse error', 'Uncaught'))
    erreurs = list(c.erreurs)
    c.erreurs.clear()
    verifier(not php_ko and not erreurs, quoi + ('' if not (php_ko or erreurs) else ' → ' + (texte[:200] if php_ko else str(erreurs[:2]))))


def aller(c, page='', **params):
    q = urllib.parse.urlencode({'page': page, **params}) if page else ''
    c.ouvrir(P + 'index.php' + ('?' + q if q else ''), 0.8)


def remplir(c, valeurs):
    c.js('(function(v){for (var n in v){var e=document.querySelector(\'[name="\'+n+\'"]\'); if(!e) throw new Error("champ introuvable : "+n);'
         ' if (e.type==="checkbox"||e.type==="radio") e.checked=!!v[n]; else e.value=v[n]; e.dispatchEvent(new Event("input",{bubbles:true})); e.dispatchEvent(new Event("change",{bubbles:true}));}})(%s)' % json.dumps(valeurs))


def choisir(c, nom, valeur):
    """Coche la case ou le bouton radio de ce nom qui porte cette valeur (les autres radios se décochent d'eux-mêmes)."""
    c.js('(function(){var e=document.querySelector(\'[name="%s"][value="%s"]\'); if(!e) throw new Error("introuvable : %s=%s"); e.checked=true;'
         ' e.dispatchEvent(new Event("input",{bubbles:true})); e.dispatchEvent(new Event("change",{bubbles:true}));})()' % (nom, valeur, nom, valeur))


def decocher(c, nom, valeur):
    c.js('(function(){var e=document.querySelector(\'[name="%s"][value="%s"]\'); if(e){e.checked=false; e.dispatchEvent(new Event("change",{bubbles:true}));}})()' % (nom, valeur))


def envoyer(c, selecteur):
    c.js('window.confirm = function () { return true; }')
    c.js('(function(){var b=document.querySelector(%s); if(!b) throw new Error("bouton introuvable : " + %s); b.click();})()' % (json.dumps(selecteur), json.dumps(selecteur)))
    c.pomper(1.2)
    for _ in range(40):
        if c.js('document.readyState') == 'complete':
            break
        c.pomper(0.2)
    c.pomper(0.4)


def connecter(c, role='pilote'):
    c.ouvrir(P + 'connexion.php', 0.5)
    remplir(c, {'email': '%s@essai.pupitre.test' % role, 'mot_de_passe': MDP})
    envoyer(c, 'form.porte__bloc button[type="submit"]')


def cliquer(c, sel):
    """Amène l'élément dans la fenêtre puis clique à ses coordonnées réelles (un clic hors écran n'atteint rien)."""
    c.js('(function(){var e=document.querySelector(%s); if(!e) throw new Error("introuvable : " + %s); e.scrollIntoView({block: "center"});})()' % (json.dumps(sel), json.dumps(sel)))
    c.pomper(0.25)
    c.cliquer_sel(sel)


def deconnecter(c):
    aller(c)
    envoyer(c, '.tete__compte button')


def attendre(c, expr, delai=10, pas=0.25):
    """Pompe les événements jusqu'à ce que l'expression soit vraie (ou que le délai passe) ; rend sa valeur."""
    fin = time.time() + delai
    while time.time() < fin:
        v = c.js(expr)
        if v:
            return v
        c.pomper(pas)
    return c.js(expr)


def etat(c):
    return c.js('(document.querySelector("[data-nuee-etat]") || {}).textContent || ""') or ''


# Analyse des pixels d'un canvas : clairs (une composante > 60), sombres, alpha nul, alpha partiel, pixels « pleine lumière » (max = 255 quand alpha > 0),
# couleur dominante (quantifiée), nombre total.
PIXELS = '''(function(sel, i){
  var toiles = document.querySelectorAll(sel), c = toiles[i || 0]; if (!c) return null;
  var d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data, r = {w: c.width, h: c.height, n: d.length / 4, clairs: 0, sombres: 0, a0: 0, aPartiel: 0, pleins: 0, aPos: 0}, comptes = {};
  for (var k = 0; k < d.length; k += 4) {
    var m = Math.max(d[k], d[k + 1], d[k + 2]), a = d[k + 3];
    if (m > 60) r.clairs++; else r.sombres++;
    if (a === 0) r.a0++; else { r.aPos++; if (a < 255) r.aPartiel++; if (m >= 253) r.pleins++; }
    var cle = (d[k] >> 4) + ',' + (d[k + 1] >> 4) + ',' + (d[k + 2] >> 4); comptes[cle] = (comptes[cle] || 0) + 1;
  }
  var meilleur = null; for (var q in comptes) if (!meilleur || comptes[q] > comptes[meilleur]) meilleur = q;
  r.dominante = meilleur; r.dominanteN = comptes[meilleur];
  return r;
})'''

RESULTATS = '''(function(){ return Array.prototype.map.call(document.querySelectorAll('[data-nuee-liste] .atelier__resultat'), function (f) {
  var c = f.querySelector('canvas, video'), a = f.querySelector('a.atelier__telecharger');
  return {tag: c.tagName, w: c.width || c.videoWidth, h: c.height || c.videoHeight, legende: (f.querySelector('figcaption') || {}).textContent, nom: a ? a.getAttribute('download') : '', pret: !!(a && !a.hidden), media: !!f.querySelector('.atelier__media')}; }); })()'''


# Fidélité à une couleur de points : pour chaque pixel marqué (écarté du fond de plus de 30), sa distance au segment fond → couleur
# (un pixel peint vaut fond × (1 − m) + couleur × m). Sans fond (alpha) : la couleur de chaque pixel visible, à l'arrondi près (le canvas
# garde ses couleurs multipliées par l'alpha : relue, une composante dérive d'au plus 255 / alpha).
FIDELITE = '''(function(sel, fond, coul){
  function rvb(h){ return [parseInt(h.slice(1,3),16), parseInt(h.slice(3,5),16), parseInt(h.slice(5,7),16)]; }
  var c = document.querySelector(sel); if (!c) return null;
  var d = c.getContext('2d').getImageData(0, 0, c.width, c.height).data, k = rvb(coul), r = {marques: 0, fideles: 0, visibles: 0, exacts: 0, pleins: 0};
  if (!fond) { for (var i = 0; i < d.length; i += 4) { var a = d[i + 3]; if (!a) continue; r.visibles++; var tol = Math.ceil(255 / a) + 1;
    if (Math.abs(d[i] - k[0]) <= tol && Math.abs(d[i + 1] - k[1]) <= tol && Math.abs(d[i + 2] - k[2]) <= tol) r.exacts++; if (a >= 128) r.pleins++; } return r; }
  var f = rvb(fond), dd = [k[0] - f[0], k[1] - f[1], k[2] - f[2]], n2 = dd[0] * dd[0] + dd[1] * dd[1] + dd[2] * dd[2];
  for (var i = 0; i < d.length; i += 4) {
    var v = [d[i] - f[0], d[i + 1] - f[1], d[i + 2] - f[2]], lv = Math.sqrt(v[0] * v[0] + v[1] * v[1] + v[2] * v[2]);
    if (lv <= 30) continue;
    r.marques++;
    var m = Math.max(0, Math.min(1, (v[0] * dd[0] + v[1] * dd[1] + v[2] * dd[2]) / n2)), e0 = v[0] - m * dd[0], e1 = v[1] - m * dd[1], e2 = v[2] - m * dd[2];
    if (Math.sqrt(e0 * e0 + e1 * e1 + e2 * e2) < 24) r.fideles++;
  }
  return r;
})'''


def generer(c, delai=20):
    cliquer(c, '[data-nuee-generer]')
    attendre(c, "(function(){var l=document.querySelectorAll('[data-nuee-liste] .atelier__resultat'); return l.length && Array.prototype.every.call(l, function(f){var a=f.querySelector('a.atelier__telecharger'); return a && !a.hidden;});})()", delai)
    return c.js(RESULTATS) or []


def range_auto(c, delai=60):
    """Attend la fin du rangement lancé par « Générer » (case cochée) ; rend l'état sous le bouton."""
    attendre(c, "/rangé|Rien n'a été rangé/.test((document.querySelector('[data-nuee-etat]') || {}).textContent || '')", delai)
    return etat(c)


def telecharges(dossier, noms, delai=8):
    """Les fichiers arrivés dans le dossier de téléchargement (Chrome écrit un .crdownload, puis renomme)."""
    fin = time.time() + delai
    while time.time() < fin:
        if all(os.path.isfile(os.path.join(dossier, n)) for n in noms):
            break
        time.sleep(0.25)
    return [n for n in noms if os.path.isfile(os.path.join(dossier, n))]


def ranger(c, delai=60):
    cliquer(c, '[data-nuee-ranger]')
    attendre(c, "/rang|Rien/.test((document.querySelector('[data-nuee-ranger-etat]') || {}).textContent || '')", delai)
    return c.js('(document.querySelector("[data-nuee-ranger-etat]") || {}).textContent || ""') or ''


def main():
    comptes('creer', env={'ESSAI_MDP': MDP})
    ffmpeg = php('echo nuee_ffmpeg() !== "" ? "oui" : "non";') == 'oui'
    fond_site = php('echo nuee_fond_site();')
    try:
        with Chrome(taille=(1440, 1000)) as c:
            connecter(c, 'pilote')
            dl = tempfile.mkdtemp(prefix='nuee-dl-')
            dl_ok = False
            for methode in ('Browser.setDownloadBehavior', 'Page.setDownloadBehavior'):
                try:
                    c.cmd(methode, behavior='allow', downloadPath=dl)
                    dl_ok = True
                    break
                except RuntimeError:
                    pass

            print('1. La page')
            aller(c, 'nuee')
            page_saine(c, 'la page « Visuels de la nuée » s\'ouvre sans erreur')
            verifier(c.js('document.querySelector("h1") && document.querySelector("h1").textContent.trim()') == 'Visuels de la nuée', 'un titre « Visuels de la nuée »')
            verifier(c.js('(function(){var a=document.querySelector(".menu a[aria-current=\\"page\\"]"); return a ? a.textContent.trim() : "";})()') == 'Visuels de la nuée', 'le menu : Médiathèque › Visuels de la nuée, entrée active')
            verifier(c.js('!!(window.H4Parametres && window.Nuee && window.NueeVisuel)'), 'le moteur du site (H4Parametres, Nuee) et nuee-visuel.js sont chargés')
            verifier(c.js('window.NueeVisuel ? window.NueeVisuel.disponible() : "absent"') == '', 'WebGL2 disponible : la nuée se dessine')
            verifier(c.js('Array.prototype.some.call(document.scripts, function(s){return /moteur-site\\.php\\?f=nuee\\.js/.test(s.src);})'), 'js/nuee.js vient du dossier du site, par moteur-site.php')
            c.pomper(1.0)
            p = c.js(PIXELS + '("[data-nuee-apercu]")')
            verifier(p and p['clairs'] > 50 and p['sombres'] > p['clairs'], 'l\'aperçu est dessiné : des points clairs sur un fond sombre (%s)' % json.dumps(p and {k: p[k] for k in ('w', 'h', 'clairs', 'sombres')}))
            verifier(p and abs(p['w'] / p['h'] - 1080 / 1350) < 0.01, 'l\'aperçu a les proportions du premier format coché, 1080 × 1350')
            t1 = c.js('document.querySelector("[data-nuee-temps]").textContent'); c.pomper(0.8); t2 = c.js('document.querySelector("[data-nuee-temps]").textContent')
            verifier(t1 != t2, 'le vol se déroule : l\'instant avance (%s → %s)' % (t1, t2))
            cliquer(c, '[data-nuee-lecture]'); c.pomper(0.3)
            t3 = c.js('document.querySelector("[data-nuee-temps]").textContent'); c.pomper(0.6); t4 = c.js('document.querySelector("[data-nuee-temps]").textContent')
            verifier(t3 == t4 and c.js('document.querySelector("[data-nuee-lecture]").getAttribute("aria-pressed")') == 'false', 'la pause arrête le vol')
            c.js('(function(){var s=document.querySelector("[data-nuee-instant]"); s.value="10"; s.dispatchEvent(new Event("input",{bubbles:true}));})()')
            verifier(c.js('document.querySelector("[data-nuee-temps]").textContent') == '10,0 s', 'le curseur choisit l\'instant : 10,0 s')

            print('2. Les images')
            verifier(c.js('document.querySelector(\'[name="telecharger"]\').checked && document.querySelector(\'[name="ranger"]\').checked'), 'les cases « Télécharger les fichiers » et « Les ranger dans la médiathèque » sont cochées par défaut')
            remplir(c, {'titre': JETON + '-auto', 'credit': ''})
            res = generer(c)
            verifier(len(res) == 1 and res[0]['w'] == 1080 and res[0]['h'] == 1350 and res[0]['pret'], 'une image 1080 × 1350, prête à télécharger (%s)' % json.dumps(res))
            texte = range_auto(c)
            verifier('1 image générée' in texte and 'Téléchargement lancé' in texte and '1 fichier rangé dans la médiathèque' in texte, 'un seul clic : générée, téléchargée et rangée, dit sous le bouton : « %s »' % texte)
            if dl_ok:
                verifier(res and telecharges(dl, [res[0]['nom']]) == [res[0]['nom']], 'le fichier est téléchargé sous son nom (%s)' % (res and res[0]['nom']))
            else:
                print('  (ce Chrome ne règle pas les téléchargements : le fichier téléchargé n\'est pas relevé)')
            auto = json.loads(php('echo json_encode(bd_lignes("SELECT type, mime, largeur, hauteur FROM medias WHERE titre = ?", [%s]));' % json.dumps(JETON + '-auto')))
            verifier(len(auto) == 1 and auto[0]['mime'] == 'image/png' and int(auto[0]['largeur']) == 1080, 'en base : l\'image est dans la médiathèque, sans autre geste (%s)' % json.dumps(auto))
            verifier(c.js('(function(){var q=document.querySelector("[data-nuee-resultats]").getBoundingClientRect(); return q.top >= 0 && q.top < innerHeight - 100;})()'), 'le bloc « Fichiers générés » est venu à l\'écran')
            verifier(c.js('document.querySelector("[data-nuee-ranger]").disabled') and res and c.js('!!document.querySelector("[data-nuee-liste] .atelier__media")'), 'le fichier renvoie à sa fiche ; « Ranger » n\'a plus rien à faire (désactivé)')
            decocher(c, 'ranger', '1')                              # la suite des essais d'images ne remplit pas la médiathèque
            verifier(res and res[0]['nom'].endswith('-site-1080x1350-t10s.png'), 'nommée d\'après le fond, le format et l\'instant : %s' % (res and res[0]['nom']))
            p = c.js(PIXELS + '("[data-nuee-liste] canvas")')
            verifier(p and p['clairs'] > 2000 and p['sombres'] > p['clairs'] and p['a0'] == 0, 'fond du site : opaque, des points clairs sur fond sombre (%s pixels clairs)' % (p and p['clairs']))
            choisir(c, 'fond', 'blanc'); res = generer(c)
            p = c.js(PIXELS + '("[data-nuee-liste] canvas")')
            verifier(p and p['dominante'] == '15,15,15' and p['clairs'] > p['sombres'] and p['dominanteN'] < p['n'], 'fond blanc : le vol s\'imprime en encre (pixels blancs dominants, des pixels assombris : %s sur %s)' % (p and p['n'] - p['dominanteN'], p and p['n']))
            choisir(c, 'fond', 'transparent'); res = generer(c)
            p = c.js(PIXELS + '("[data-nuee-liste] canvas")')
            verifier(p and p['a0'] > 0 and p['aPartiel'] > 0 and p['aPos'] > 0 and p['pleins'] >= 0.99 * p['aPos'], 'sans fond : alpha nul là où rien ne vole, partiel sur les points, couleur remise à pleine lumière (%s)' % json.dumps(p and {k: p[k] for k in ('a0', 'aPartiel', 'aPos', 'pleins')}))
            verifier(res and '-sans-fond-' in res[0]['nom'], 'le nom dit « sans-fond »')
            verifier(c.js('document.querySelector("[data-nuee-liste] .atelier__resultat").classList.contains("atelier__resultat--transparent")'), 'l\'aperçu du résultat montre un damier sous la transparence')
            choisir(c, 'fond', 'hex'); c.js('(function(){var e=document.querySelector(\'[name="fond_hex"]\'); e.value="#1a2a44"; e.dispatchEvent(new Event("input",{bubbles:true}));})()')
            verifier(c.js('!document.querySelector(\'[name="fond_hex"]\').hidden'), 'le choix « une couleur » montre le sélecteur de couleur')
            res = generer(c)
            p = c.js(PIXELS + '("[data-nuee-liste] canvas")')
            verifier(p and p['dominante'] == '1,2,4' and p['dominanteN'] > 0.5 * p['n'] and p['clairs'] > 0, 'une couleur (#1a2a44) : elle domine, le vol l\'éclaire (dominante %s)' % (p and p['dominante']))

            print('2 bis. La couleur et le nombre des points')
            verifier(c.js('document.querySelector(\'[name="points"][value="auto"]\').checked && document.querySelector(\'[name="points_hex"]\').hidden'), 'au départ, des points « automatiques », sans sélecteur de couleur')
            choisir(c, 'fond', 'noir'); choisir(c, 'points', 'couleur')
            verifier(c.js('!document.querySelector(\'[name="points_hex"]\').hidden'), 'le choix « une couleur » montre le sélecteur de la couleur des points')
            remplir(c, {'points_hex': '#ff3300'}); res = generer(c)
            f = c.js(FIDELITE + '("[data-nuee-liste] canvas", "#000000", "#ff3300")')
            verifier(f and f['marques'] > 1000 and f['fideles'] >= 0.99 * f['marques'], 'fond noir, points #ff3300 : chaque pixel marqué est entre le noir et cette couleur (%s)' % json.dumps(f))
            verifier(res and '-noir-points-ff3300-' in res[0]['nom'], 'le nom dit la couleur des points : %s' % (res and res[0]['nom']))
            choisir(c, 'fond', 'blanc'); remplir(c, {'points_hex': '#0033cc'}); res = generer(c)
            f = c.js(FIDELITE + '("[data-nuee-liste] canvas", "#ffffff", "#0033cc")')
            verifier(f and f['marques'] > 1000 and f['fideles'] >= 0.99 * f['marques'], 'fond blanc, points #0033cc : des points bleus, pas d\'encre noire (%s)' % json.dumps(f))
            verifier(c.js('document.querySelector("[data-nuee-points-alerte]").hidden'), 'bleu sur blanc : pas d\'alerte de contraste')
            remplir(c, {'points_hex': '#f4f4f4'})
            verifier(c.js('!document.querySelector("[data-nuee-points-alerte]").hidden'), 'presque blanc sur blanc : l\'alerte « très proche du fond » apparaît')
            choisir(c, 'fond', 'transparent'); c.pomper(0.2)
            verifier(c.js('document.querySelector("[data-nuee-points-alerte]").hidden'), 'sans fond : pas d\'alerte')
            remplir(c, {'points_hex': '#ff3300'}); res = generer(c)
            f = c.js(FIDELITE + '("[data-nuee-liste] canvas", "", "#ff3300")')
            p = c.js(PIXELS + '("[data-nuee-liste] canvas")')
            verifier(f and f['visibles'] > 1000 and f['exacts'] == f['visibles'] and p['a0'] > 0 and p['aPartiel'] > 0, 'sans fond, points #ff3300 : tout pixel visible a cette couleur, l\'alpha porte la lumière (%s)' % json.dumps(f))
            choisir(c, 'points', 'auto'); choisir(c, 'fond', 'site')
            verifier(c.js('document.querySelector(\'[name="points_hex"]\').hidden'), 'revenu à « automatique », le sélecteur se cache')
            # le nombre de points : un curseur logarithmique, le réglage du site au départ
            sortie = lambda: c.js('document.querySelector("[data-nuee-densite-valeur]").textContent') or ''
            site_desactive = lambda: c.js('document.querySelector("[data-nuee-densite-site]").disabled')
            verifier(sortie() == '23\u202f000 points, comme sur le site' or sortie().replace('\u00a0', '\u202f') == '23\u202f000 points, comme sur le site', 'au départ : « 23 000 points, comme sur le site » (%s)' % sortie())
            verifier(site_desactive(), 'au réglage du site, le bouton « Revenir au réglage du site » est inactif')
            def clairs_a(valeur):
                remplir(c, {'densite': valeur}); generer(c)
                q = c.js(PIXELS + '("[data-nuee-liste] canvas")')
                return q and q['clairs']
            moyen = clairs_a(str(c.js('document.querySelector(\'[name="densite"]\').value')))
            peu = clairs_a('0')
            verifier(sortie().replace('\u00a0', '\u202f') == '2\u202f000 points' and not site_desactive(), 'au minimum : « 2 000 points », le retour au site possible (%s)' % sortie())
            beaucoup = clairs_a('1000')
            verifier(sortie().replace('\u00a0', '\u202f') == '250\u202f000 points', 'au maximum : « 250 000 points » (%s)' % sortie())
            verifier(peu is not None and moyen and beaucoup and peu < moyen < beaucoup, 'moins de points allumés au minimum, davantage au maximum (%s < %s < %s pixels clairs)' % (peu, moyen, beaucoup))
            res = c.js(RESULTATS)
            cliquer(c, '[data-nuee-densite-site]'); c.pomper(0.2)
            verifier(c.js('document.querySelector(\'[name="densite"]\').value') == '506' and site_desactive(), 'le bouton ramène le curseur au réglage du site')
            verifier(c.js('NueeVisuel.densiteSite().defaut') == c.js('H4Parametres.defauts().densite'), 'le réglage de départ est lu dans js/parametres.js (%s)' % c.js('H4Parametres.defauts().densite'))
            choisir(c, 'fond', 'site')
            decocher(c, 'format', '1080x1350'); choisir(c, 'libre', '1'); remplir(c, {'largeur': '800', 'hauteur': '600'})
            verifier(c.js('!document.querySelector("[data-si-libre]").hidden'), 'la taille libre montre largeur et hauteur')
            res = generer(c)
            verifier(len(res) == 1 and res[0]['w'] == 800 and res[0]['h'] == 600, 'taille libre : une image 800 × 600 (%s)' % json.dumps(res))
            remplir(c, {'largeur': '9000', 'hauteur': '100'}); res = generer(c)
            verifier(len(res) == 1 and res[0]['w'] == 4096 and res[0]['h'] == 200, 'taille libre bornée : 9000 × 100 devient 4096 × 200')
            decocher(c, 'libre', '1'); choisir(c, 'format', '1080x1350')
            remplir(c, {'carrousel': '3'}); res = generer(c)
            verifier(len(res) == 3 and all(r['w'] == 1080 and r['h'] == 1350 for r in res), 'carrousel de 3 : trois images 1080 × 1350')
            if dl_ok:
                noms = [r['nom'] for r in res]
                verifier(telecharges(dl, noms) == noms, 'les trois fichiers du carrousel sont téléchargés, l\'un après l\'autre')
            attendre(c, '!document.querySelector("[data-nuee-generer]").disabled', 5)
            verifier('médiathèque' not in etat(c) and not c.js('document.querySelector("[data-nuee-ranger]").disabled'), 'case « ranger » décochée : rien n\'est rangé, le bouton « Ranger dans la médiathèque » reste offert')
            verifier(res and [r['nom'] for r in res] == ['%s-site-1080x1350-%d-sur-3-t10s.png' % (res[0]['nom'].split('-site-')[0], k) for k in (1, 2, 3)], 'nommées 1-sur-3, 2-sur-3, 3-sur-3')
            cont = c.js('''(function(){ var inst = parseFloat(document.querySelector('[data-nuee-instant]').value), fond = document.querySelector('[data-nuee-atelier]').getAttribute('data-fond-site');
              var full = NueeVisuel.image({largeur: 3240, hauteur: 1350, cadrage: [0.6, 0.4], figure: 'auto', instant: inst, fond: {couleur: fond}});
              var toiles = document.querySelectorAll('[data-nuee-liste] canvas'), xf = full.getContext('2d'), diff = 0, n = 0, clairs = 0;
              for (var k = 0; k < 3; k++) { var xk = toiles[k].getContext('2d'); for (var j = 0; j < 60; j++) { var px = Math.floor(Math.random() * 1080), py = Math.floor(Math.random() * 1350);
                var a = xf.getImageData(k * 1080 + px, py, 1, 1).data, b = xk.getImageData(px, py, 1, 1).data; if (Math.max(a[0], a[1], a[2]) > 60) clairs++;
                if (Math.abs(a[0] - b[0]) + Math.abs(a[1] - b[1]) + Math.abs(a[2] - b[2]) > 6) diff++; n++; } }
              // la jointure : la dernière colonne d'une tranche et la première de la suivante sont voisines dans l'image entière
              var joints = 0; for (var k = 1; k < 3; k++) { var g = toiles[k - 1].getContext('2d').getImageData(1079, 0, 1, 1350).data, d = toiles[k].getContext('2d').getImageData(0, 0, 1, 1350).data, e = xf.getImageData(k * 1080 - 1, 0, 1, 1350).data, f = xf.getImageData(k * 1080, 0, 1, 1350).data; for (var i = 0; i < g.length; i++) if (g[i] !== e[i] || d[i] !== f[i]) joints++; }
              return {diff: diff, n: n, clairs: clairs, joints: joints}; })()''')
            verifier(cont and cont['diff'] <= 0.03 * cont['n'] and cont['joints'] == 0, 'bord à bord, les trois images redonnent l\'image entière rendue d\'un coup au même instant (%s)' % json.dumps(cont))

            print('3. Le rangement dans la médiathèque')
            remplir(c, {'titre': JETON, 'credit': 'Essai'})
            texte = ranger(c)
            verifier('3 fichiers rangés' in texte, 'trois fichiers rangés : « %s »' % texte)
            res = c.js(RESULTATS)
            verifier(res and all(r['media'] for r in res), 'chaque résultat renvoie à sa fiche dans la médiathèque')
            lignes = json.loads(php('echo json_encode(bd_lignes("SELECT id, type, mime, largeur, hauteur, titre, credit, fichier, taille FROM medias WHERE titre = ? ORDER BY id", [%s]));' % json.dumps(JETON)))
            verifier(len(lignes) == 3 and all(l['type'] == 'image' and l['mime'] == 'image/png' and int(l['largeur']) == 1080 and int(l['hauteur']) == 1350 and l['credit'] == 'Essai' and int(l['taille']) > 1000 for l in lignes), 'en base : trois images PNG 1080 × 1350, titrées et créditées (%s)' % json.dumps([{k: l[k] for k in ('type', 'mime', 'largeur', 'hauteur')} for l in lignes]))
            verifier(lignes and all(os.path.isfile(os.path.join(RACINE, 'pupitre', 'stockage', 'medias', l['fichier'])) for l in lignes), 'les fichiers sont dans stockage/medias')
            if lignes:
                aller(c, 'media', id=lignes[0]['id'])
                page_saine(c, 'la fiche du média s\'ouvre')
                verifier(c.js('!!document.querySelector("img.apercu-media")'), 'la fiche montre l\'image')
                aller(c, 'nuee')
                cliquer(c, '[data-nuee-lecture]')

            print('4. La vidéo')
            c.js('(function(){var s=document.querySelector("[data-nuee-instant]"); s.value="30"; s.dispatchEvent(new Event("input",{bubbles:true}));})()')
            choisir(c, 'genre', 'video')
            verifier(c.js('!document.querySelector("[data-si-video]").hidden && document.querySelector("[data-si-image]").hidden'), 'en vidéo : la durée apparaît, le carrousel disparaît')
            verifier(c.js('document.querySelector("[data-nuee-generer-texte]").textContent') == 'Enregistrer la vidéo', 'le bouton dit « Enregistrer la vidéo »')
            decocher(c, 'format', '1080x1350'); choisir(c, 'format', '1280x720'); remplir(c, {'duree': '2', 'titre': JETON + '-video'})
            choisir(c, 'ranger', '1')                               # la vidéo : téléchargée et rangée d'un geste
            if c.js('!!(window.MediaRecorder && HTMLCanvasElement.prototype.captureStream)'):
                cliquer(c, '[data-nuee-generer]')
                attendre(c, "/Vidéo enregistrée|échou|interrompu|ne sait pas|aucun format/.test((document.querySelector('[data-nuee-etat]') || {}).textContent || '')", 30)
                res = c.js(RESULTATS)
                verifier(len(res) == 1 and res[0]['tag'] == 'VIDEO' and res[0]['pret'] and 'Vidéo enregistrée' in etat(c), 'une vidéo de 2 s enregistrée : « %s »' % etat(c)[:120])
                verifier(res and res[0]['nom'].split('.')[-1] in ('mp4', 'webm') and '-1280x720-t30s.' in res[0]['nom'], 'nommée au format 1280 × 720 et à l\'instant de départ, .mp4 ou .webm : %s' % (res and res[0]['nom']))
                verifier(abs(float(c.js('document.querySelector("[data-nuee-instant]").value')) - 32) < 1.0, 'l\'instant a avancé de la durée de la vidéo (30 → ~32 s)')
                texte = range_auto(c, 90)
                verifier('1 fichier rangé' in texte, 'la vidéo est rangée sans autre geste : « %s »' % texte)
                if dl_ok and res:
                    verifier(telecharges(dl, [res[0]['nom']]) == [res[0]['nom']], 'la vidéo est téléchargée (%s)' % res[0]['nom'])
                v = json.loads(php('echo json_encode(bd_ligne("SELECT id, type, mime, fichier, taille FROM medias WHERE titre = ?", [%s]));' % json.dumps(JETON + '-video')) or 'null')
                verifier(v and v['type'] == 'video' and int(v['taille']) > 1000, 'en base : une vidéo (%s)' % json.dumps(v))
                if v:
                    chemin = os.path.join(RACINE, 'pupitre', 'stockage', 'medias', v['fichier'])
                    if ffmpeg:
                        verifier(v['mime'] == 'video/mp4' and v['fichier'].endswith('.mp4'), 'convertie en MP4 par ffmpeg')
                        sonde = subprocess.run(['/opt/homebrew/bin/ffprobe', '-v', 'error', '-select_streams', 'v:0', '-show_entries', 'stream=codec_name,pix_fmt,width,height,r_frame_rate', '-of', 'json', chemin], capture_output=True, text=True) if os.path.isfile('/opt/homebrew/bin/ffprobe') else None
                        flux = json.loads(sonde.stdout)['streams'][0] if sonde and sonde.returncode == 0 else {}
                        verifier(flux.get('codec_name') == 'h264' and flux.get('pix_fmt') == 'yuv420p' and flux.get('width') == 1280 and flux.get('height') == 720 and flux.get('r_frame_rate') == '30/1', 'H.264 yuv420p 1280 × 720 à 30 i/s (%s)' % json.dumps(flux))
                    else:
                        verifier(v['mime'] in ('video/mp4', 'video/webm'), 'sans ffmpeg : gardée telle que le navigateur l\'a produite (%s)' % v['mime'])
            else:
                print('  (ce Chrome n\'a pas MediaRecorder : la vidéo n\'est pas essayée)')

            print('5. Le modèle de publication')
            aller(c, 'modeles', id='nouveau')
            page_saine(c, 'la page « Nouveau modèle » s\'ouvre')
            verifier(c.js('!!document.querySelector(\'[name="fond_nuee"]\') && document.querySelector("[data-si-nuee]").hidden'), 'la case « vol d\'étourneaux » est là, le curseur d\'instant caché')
            attendre(c, '(function(){var c=document.querySelector("canvas.modele-apercu"); if(!c) return false; var d=c.getContext("2d").getImageData(0,0,c.width,c.height).data; for (var i=0;i<d.length;i+=4) if (d[i+3]) return true; return false;})()', 8)
            avant = c.js(PIXELS + '("canvas.modele-apercu")')
            choisir(c, 'fond_nuee', '1'); c.pomper(1.0)
            apres = c.js(PIXELS + '("canvas.modele-apercu")')
            verifier(c.js('!document.querySelector("[data-si-nuee]").hidden'), 'cochée, la case montre le curseur d\'instant')
            verifier(avant and apres and apres['clairs'] > avant['clairs'] + 500, 'l\'aperçu du modèle change : le vol apparaît (%s → %s pixels clairs)' % (avant and avant['clairs'], apres and apres['clairs']))
            remplir(c, {'nom': JETON, 'fond_nuee_t': '33.5'})
            envoyer(c, '#modele button[type="submit"]')
            page_saine(c, 'le modèle d\'essai est enregistré')
            m = json.loads(php('echo json_encode(bd_ligne("SELECT id, fond_nuee, fond_nuee_t FROM modeles_publication WHERE nom = ?", [%s]));' % json.dumps(JETON)) or 'null')
            verifier(m and int(m['fond_nuee']) == 1 and abs(float(m['fond_nuee_t']) - 33.5) < 0.01, 'en base : fond_nuee = 1, instant 33,5 s (%s)' % json.dumps(m))
            if m:
                aller(c, 'modeles', id=m['id'])
                verifier(c.js('document.querySelector(\'[name="fond_nuee"]\').checked && !document.querySelector("[data-si-nuee]").hidden && parseFloat(document.querySelector(\'[name="fond_nuee_t"]\').value) === 33.5'), 'rouvert, le modèle garde la case cochée et l\'instant 33,5')
                aller(c, 'modeles')
                verifier(c.js('Array.prototype.some.call(document.querySelectorAll(".modele__vide"), function(e){return /vol d.étourneaux/.test(e.textContent);})'), 'la liste des modèles dit « Fond : le vol d\'étourneaux du site »')

            print('6. Les droits')
            deconnecter(c); connecter(c, 'editeur'); aller(c, 'nuee')
            verifier(c.js('document.querySelector("h1") && document.querySelector("h1").textContent.trim()') == 'Visuels de la nuée', 'l\'éditeur ouvre l\'atelier')
            verifier(c.js('fetch(%s, {credentials: "same-origin"}).then(function(r){return r.status;})' % json.dumps(P + 'moteur-site.php?f=nuee.js')) == 200, 'moteur-site.php sert js/nuee.js à une personne connectée')
            verifier(c.js('fetch(%s, {credentials: "same-origin"}).then(function(r){return r.status;})' % json.dumps(P + 'moteur-site.php?f=../index.php')) == 404, 'moteur-site.php refuse tout autre fichier (404)')
            deconnecter(c); connecter(c, 'agent')
            verifier(c.js('fetch(%s, {credentials: "same-origin"}).then(function(r){return r.status;})' % json.dumps(P + 'index.php?page=nuee')) == 403, 'l\'agent n\'ouvre pas l\'atelier (403)')
            verifier(c.js('fetch(%s, {method: "POST", credentials: "same-origin", headers: {"X-CSRF": (document.querySelector("meta[name=csrf]") || {}).content || ""}, body: new FormData()}).then(function(r){return r.status;})' % json.dumps(P + 'ajax/nuee.php')) == 403, 'l\'agent ne range rien par ajax/nuee.php (403)')
    finally:
        print(php('foreach (bd_lignes("SELECT id FROM medias WHERE titre LIKE ?", [%s]) as $m) { $e = media_supprimer((int) $m["id"]); echo $e ? "média " . $m["id"] . " : " . $e . "\\n" : ""; }'
                  ' bd_requete("DELETE FROM modeles_publication WHERE nom = ?", [%s]); echo "nettoyage fait";' % (json.dumps(JETON + '%'), json.dumps(JETON))))
        comptes('retirer')
        if 'dl' in locals():
            shutil.rmtree(dl, ignore_errors=True)
    print()
    if echecs:
        print('%d ÉCHEC(S) :' % len(echecs))
        for e in echecs:
            print('  - ' + e)
        sys.exit(1)
    print('nuee.py : tout passe')


if __name__ == '__main__':
    main()
