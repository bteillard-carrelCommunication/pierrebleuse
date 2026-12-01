#!/usr/bin/env python3
"""nuee-boucle.py : rend une boucle vidéo de la nuée, pour les navigateurs sans WebGL2 (mode allégé).

    python3 outils/nuee-boucle.py [--duree 24] [--ips 25] [--taille 1920x1080] [--debut 40] [--sortie assets/media]

Ouvre l'accueil dans Chrome headless (outils/cdp.py, rendu Metal), avec le canvas de la nuée en mode
« conserve son image » (?tampon=1), fige le programme autonome du moteur à chaque instant t
(window.__h4.geler(t, 'auto') : déterministe, sans hasard à l'exécution), capture le canvas composé sur
la couleur de fond du site (mix-blend-mode lighten, comme dans la page), puis encode avec ffmpeg :
  - assets/media/nuee-boucle.mp4   H.264, yuv420p, faststart, fondu depuis et vers le fond aux deux bouts
                                   (la boucle se raccorde sans saut visible) ;
  - assets/media/nuee-affiche.jpg  l'affiche : l'image à mi-course.
Le site les montre quand la nuée manque (index.html, <video data-nuee-video>, js/main.js). À refaire si
les réglages de la nuée ou la couleur de fond changent (css/reglages.css), puis republier.
"""
import base64, os, shutil, subprocess, sys, tempfile, time

RACINE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, os.path.join(RACINE, 'outils'))
from cdp import Chrome, adresse_site  # noqa: E402


def ffmpeg():
    for c in [os.environ.get('FFMPEG'), shutil.which('ffmpeg'), '/opt/homebrew/bin/ffmpeg', '/usr/local/bin/ffmpeg']:
        if c and os.path.isfile(c): return c
    raise SystemExit('ffmpeg introuvable (FFMPEG=…)')


def main(argv):
    # 1280 × 720 et CRF 28 par défaut : des points fins sur fond sombre coûtent cher à l'encodeur, et la vidéo
    # est étirée en « cover » derrière un texte ; en 1080p à CRF 25 elle pesait 15 Mo, contre 3 à 4 Mo ainsi
    o = {'--duree': '24', '--ips': '25', '--taille': '1280x720', '--debut': '40', '--crf': '28', '--sortie': os.path.join(RACINE, 'assets', 'media')}
    for i in range(0, len(argv) - 1, 2):
        if argv[i] in o: o[argv[i]] = argv[i + 1]
    duree, ips = float(o['--duree']), int(o['--ips'])
    l, h = map(int, o['--taille'].split('x'))
    debut = float(o['--debut'])
    sortie = o['--sortie']
    n = int(duree * ips)
    dossier = tempfile.mkdtemp(prefix='nuee-')
    print('capture : %d images à %d i/s, %d × %d, à partir de t = %.0f s → %s' % (n, ips, l, h, debut, dossier))
    with Chrome(taille=(l, h), dpr=1, autoplay=False) as c:
        c.ouvrir(adresse_site() + '?tampon=1&muet=1&aimant=0&nolenis=1&t=0', attente=3)
        pret = c.js('!!(window.__h4 && window.__h4.nuee && window.__h4.etat().nueeOk)')
        if not pret:
            raise SystemExit('la nuée n\'est pas disponible dans ce Chrome (WebGL2 ?) : ' + str(c.js('JSON.stringify(window.__h4 ? window.__h4.etat() : null)'))[:300])
        fond = c.js("getComputedStyle(document.documentElement).getPropertyValue('--bg').trim() || '#060b16'")
        print('fond :', fond, '· erreurs console :', len(c.erreurs))
        # la composition : le canvas WebGL (alpha prémultiplié) posé en « lighten » sur le fond, comme le CSS
        c.js("window.__capture = function () { var k = document.querySelector('[data-nuee]'); var o = document.createElement('canvas'); o.width = k.width; o.height = k.height;"
             " var g = o.getContext('2d'); g.fillStyle = %r; g.fillRect(0, 0, o.width, o.height); g.globalCompositeOperation = 'lighten'; g.drawImage(k, 0, 0);"
             " return o.toDataURL('image/jpeg', 0.92); }" % fond)
        t0 = time.time()
        for i in range(n):
            t = debut + i / ips
            c.js('window.__h4.geler(%f, "auto")' % t)
            c.pomper(0.05)                                         # deux images du moteur, la seconde avec le gel
            data = c.js('window.__capture()')
            if not isinstance(data, str) or not data.startswith('data:image/jpeg'):
                raise SystemExit('capture impossible à t = %.2f : %r' % (t, str(data)[:120]))
            with open(os.path.join(dossier, 'f%05d.jpg' % i), 'wb') as f:
                f.write(base64.b64decode(data.split(',', 1)[1]))
            if i % 50 == 0: print('  %d / %d  (%.0f s)' % (i, n, time.time() - t0))
        print('erreurs console pendant la capture :', c.erreurs[:3])
    # deux images différentes ? (sinon le gel ne fait pas avancer le programme)
    a = open(os.path.join(dossier, 'f00000.jpg'), 'rb').read()
    b = open(os.path.join(dossier, 'f%05d.jpg' % (n // 2)), 'rb').read()
    if a == b: raise SystemExit('les images sont identiques : le programme autonome ne suit pas t')
    os.makedirs(sortie, exist_ok=True)
    couleur = '0x' + fond.lstrip('#') if fond.startswith('#') else 'black'
    fondu = 1.0
    video = os.path.join(sortie, 'nuee-boucle.mp4')
    affiche = os.path.join(sortie, 'nuee-affiche.jpg')
    cmd = [ffmpeg(), '-v', 'error', '-y', '-framerate', str(ips), '-i', os.path.join(dossier, 'f%05d.jpg'),
           '-vf', 'fade=t=in:st=0:d=%.1f:color=%s,fade=t=out:st=%.1f:d=%.1f:color=%s,format=yuv420p' % (fondu, couleur, duree - fondu, fondu, couleur),
           '-c:v', 'libx264', '-preset', 'slow', '-crf', o['--crf'], '-movflags', '+faststart', '-an', video]
    subprocess.run(cmd, check=True)
    subprocess.run([ffmpeg(), '-v', 'error', '-y', '-i', os.path.join(dossier, 'f%05d.jpg' % (n // 2)), '-q:v', '4', affiche], check=True)
    print('vidéo : %s (%d Ko) · affiche : %s (%d Ko)' % (video, os.path.getsize(video) // 1024, affiche, os.path.getsize(affiche) // 1024))
    shutil.rmtree(dossier, ignore_errors=True)


if __name__ == '__main__':
    main(sys.argv[1:])
