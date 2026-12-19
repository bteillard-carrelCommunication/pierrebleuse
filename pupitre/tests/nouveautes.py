#!/usr/bin/env python3
"""nouveautes.py : essai, dans un vrai navigateur, des évolutions du 28/11/2026 (Chrome headless, outils/cdp.py du site).

    python3 pupitre/tests/nouveautes.py [partie ...]        sans argument : toutes les parties

Parties :
  gestes      le glisser-déposer : composition de l'accueil de la revue de presse (ordre, numéro d'ordre,
              largeur, enregistrement au fil des gestes), mise en page du tableau de bord (par compte) ;
  album       la fiche album : label et orchestre créés d'ici, textes réduits à la présentation et à la note ;
  apercu      l'aperçu du site non publié : dossier figé, lien personnel, procès-verbal de validation,
              expiration ;
  depot       la zone de dépôt d'un concert : invitation, dépôt d'un fichier par le lien, refus des fichiers
              qui n'ont rien à y faire ;
  connexions  Metricool (marques, relevé des publications, bascule vers les comptes de test), veille (flux
              d'actualités), courrier (boîte lue par IMAP) : sur de faux services locaux (tests/faux-services.py),
              jamais sur les vrais ; passée d'elle-même si ces services sont réglés dans pupitre/.env.

  modeles     les modèles de publication (« Annonce de concert », « Les concerts du mois », « Retour sur… ») et de
              lettre : « Prévoir » d'un geste depuis un concert, texte par l'IA avec la consigne du modèle (fausse API
              locale), visuels générés d'eux-mêmes d'après l'image de fond du modèle, fiche selon la disposition,
              chargement d'une mise en page HTML et de ses zones actives, composition et aperçu isolé d'une lettre ;
  controle    le contrôle de la parution d'une publication, à l'écran : la carte « Contrôle de la parution », « Contrôler
              maintenant », les verdicts (en attente, KO, retrouvée), la date de publication remplie toute seule,
              l'alerte « Publication KO » : sur un faux Metricool (tests/faux-metricool.py), jamais sur le vrai ;
  infos       l'IA cherche sur le web les infos qui manquent à un concert ou à un album (fausse API locale) :
              propositions avec leur page source, tout ce qui est déjà saisi ou sans source écarté, reprise
              à la carte, rien d'écrasé, une proposition écartée ne revient pas ;
  multi       une publication prévue sur plusieurs réseaux en une fois : une action par réseau, reliées entre
              elles ; visuels importés d'un coup et répartis par format ; réseau ajouté après coup ; date
              reportée d'un réseau aux autres ; visuels générés d'après le gabarit, à chaque format ; texte de
              chaque réseau demandé à l'IA d'après un texte de départ (fausse API locale) ;
  regles      les règles de préparation de la communication : mise en service par le pilote, annonce d'un
              concert préparée d'elle-même, lettre du mois et édition trimestrielle avec leurs concerts, ce
              que l'on supprime ne revient pas ; visuels joints à une publication ; texte proposé par l'IA
              et complément d'un bloc visuel (sur une fausse API locale, jamais sur la vraie : passés si une
              clé est réglée dans pupitre/.env).

Complète tests/parcours.py (contenus, publication) et tests/interface.py (cadre, accessibilité). Les gestes
sont de vrais événements de souris, en coordonnées réelles : un geste qui ne marcherait pas à la main ne
marche pas ici.

Trois comptes d'essai en .test sont créés puis retirés. Tout ce que l'essai modifie est remis comme avant
(composition de l'accueil, disposition du tableau de bord) ou supprimé (album, fiches, aperçu, dépôts
d'essai) ; le journal en garde la trace, comme pour les autres essais. Aucun mail ne part : les adresses
d'essai sont en .test, et Pupitre n'écrit jamais à une adresse d'essai.
"""
import json, os, secrets, subprocess, sys, urllib.error, urllib.parse, urllib.request

RACINE = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(RACINE, 'outils'))
from cdp import Chrome, adresse_site, php_cli  # noqa: E402

PHP = php_cli()
SITE = adresse_site()
P = SITE + 'pupitre/'
MDP = secrets.token_urlsafe(18)
echecs = []


def comptes(*args, env=None):
    r = subprocess.run([PHP, os.path.join(RACINE, 'pupitre', 'tests', 'comptes-essai.php'), *args],
                       capture_output=True, text=True, env={**os.environ, **(env or {})})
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


def aller(c, page='', ancre='', **params):
    q = urllib.parse.urlencode({'page': page, **params}) if page else ''
    c.ouvrir(P + 'index.php' + ('?' + q if q else '') + ancre, 0.6)


def remplir(c, valeurs):
    c.js('(function(v){for (var n in v){var e=document.querySelector(\'[name="\'+n+\'"]\'); if(!e) throw new Error("champ introuvable : "+n);'
         ' if (e.type==="checkbox"||e.type==="radio") e.checked=!!v[n]; else e.value=v[n]; e.dispatchEvent(new Event("input",{bubbles:true}));}})(%s)' % json.dumps(valeurs))


def envoyer(c, selecteur):
    c.js('window.confirm = function () { return true; }')
    c.js('(function(){var b=document.querySelector(%s); if(!b) throw new Error("bouton introuvable : " + %s); b.click();})()' % (json.dumps(selecteur), json.dumps(selecteur)))
    c.attendre(1.2)
    for _ in range(40):
        if c.js('document.readyState') == 'complete':
            break
        c.attendre(0.2)
    c.attendre(0.4)


def connecter(c, role='pilote'):
    c.ouvrir(P + 'connexion.php', 0.5)
    remplir(c, {'email': '%s@essai.pupitre.test' % role, 'mot_de_passe': MDP})
    envoyer(c, 'form.porte__bloc button[type="submit"]')


def message(c):
    return c.js('(function(){return Array.prototype.map.call(document.querySelectorAll(".message, .erreurs"), function(m){return m.textContent.trim()}).join(" | ");})()') or ''


def centre(c, selecteur, dx=0.5, dy=0.5):
    """Un point d'un élément, en coordonnées de la fenêtre (l'élément est d'abord amené dans la vue)."""
    r = c.js('(function(){var e=document.querySelector(%s); if(!e) return null; e.scrollIntoView({block:"center"}); var r=e.getBoundingClientRect();'
             ' return [r.left + r.width*%f, r.top + r.height*%f];})()' % (json.dumps(selecteur), dx, dy))
    if not r:
        raise RuntimeError('introuvable : ' + selecteur)
    return r


def point(c, selecteur, dx=0.5, dy=0.5):
    """Le même point, sans faire défiler : pour l'arrivée d'un geste."""
    r = c.js('(function(){var e=document.querySelector(%s); if(!e) return null; var r=e.getBoundingClientRect(); return [r.left + r.width*%f, r.top + r.height*%f];})()'
             % (json.dumps(selecteur), dx, dy))
    if not r:
        raise RuntimeError('introuvable : ' + selecteur)
    return r


def glisser(c, depart, arrivee, pas=14):
    """Un vrai glissement : bouton enfoncé, déplacement pas à pas, bouton relâché."""
    (x0, y0), (x1, y1) = depart, arrivee
    c.cmd('Input.dispatchMouseEvent', type='mouseMoved', x=x0, y=y0)
    c.cmd('Input.dispatchMouseEvent', type='mousePressed', x=x0, y=y0, button='left', buttons=1, clickCount=1)
    for i in range(1, pas + 1):
        c.cmd('Input.dispatchMouseEvent', type='mouseMoved', x=x0 + (x1 - x0) * i / pas, y=y0 + (y1 - y0) * i / pas, button='left', buttons=1)
        c.attendre(0.03)
    c.cmd('Input.dispatchMouseEvent', type='mouseReleased', x=x1, y=y1, button='left', buttons=0, clickCount=1)
    c.attendre(0.9)


# ---------------------------------------------------------------------------------------------------------
def partie_gestes(c):
    print('Revue de presse : composition de l\'accueil')
    avant = json.loads(php('echo json_encode(bd_lignes("SELECT id, ordre_accueil, largeur FROM articles WHERE accueil = 1 ORDER BY ordre_accueil, id"));'))
    if len(avant) < 3:
        print('  (moins de trois articles sur l\'accueil : partie passée)')
    else:
        try:
            aller(c, 'presse', '#accueil')
            page_saine(c, 'écran « Revue de presse »')
            ordre = lambda: c.js('Array.prototype.map.call(document.querySelectorAll("[data-composition-grille] > [data-glisser-element]"), function(e){return parseInt(e.getAttribute("data-id"),10)})')
            rangs = lambda: c.js('Array.prototype.map.call(document.querySelectorAll("[data-composition-grille] [data-rang]"), function(e){return e.textContent.trim()})')
            en_base = lambda: json.loads(php('echo json_encode(array_map("intval", bd_colonne("SELECT id FROM articles WHERE accueil = 1 ORDER BY ordre_accueil, id")));'))
            depart = ordre()
            verifier(depart == [int(a['id']) for a in avant], 'la grille montre les articles de l\'accueil, dans leur ordre')
            # le troisième article est posé sur la moitié gauche du premier : il passe en tête
            c3 = '[data-composition-grille] > [data-glisser-element]:nth-child(3)'
            c1 = '[data-composition-grille] > [data-glisser-element]:nth-child(1)'
            a = centre(c, c3 + ' .grille-presse__media', 0.5, 0.5)
            b = point(c, c1, 0.12, 0.3)
            glisser(c, a, b)
            attendu = [depart[2], depart[0], depart[1]] + depart[3:]
            verifier(ordre() == attendu, 'glisser le troisième article sur le premier le met en tête (ordre de la grille : %s)' % ordre()[:4])
            verifier(rangs() == [str(i + 1) for i in range(len(depart))], 'les numéros d\'ordre suivent d\'eux-mêmes : 1, 2, 3…')
            c.attendre(1.0)
            verifier(en_base() == attendu, 'la nouvelle composition est enregistrée sans bouton (base : %s)' % en_base()[:4])
            verifier('nregistr' in (c.js('document.querySelector("[data-composition-etat]").textContent') or ''), 'l\'écran dit que c\'est enregistré')
            # la largeur : la case change de classe aussitôt, la base suit
            premier = attendu[0]
            largeur_avant = int(php('echo bd_valeur("SELECT largeur FROM articles WHERE id = %d");' % premier))
            nouvelle = 4 if largeur_avant != 4 else 2
            c.js('(function(){var s=document.querySelector("[data-composition-grille] > [data-glisser-element] [data-largeur]"); s.value="%d"; s.dispatchEvent(new Event("change",{bubbles:true}));})()' % nouvelle)
            c.attendre(1.2)
            verifier(c.js('document.querySelector("[data-composition-grille] > [data-glisser-element]").classList.contains("grille-presse__case--%d")' % nouvelle),
                     'changer la largeur redessine la grille aussitôt')
            verifier(int(php('echo bd_valeur("SELECT largeur FROM articles WHERE id = %d");' % premier)) == nouvelle, 'la largeur est enregistrée')
            # au clavier : la flèche « reculer » du premier article
            c.js('document.querySelector("[data-composition-grille] > [data-glisser-element] [data-glisser-apres]").click()')
            c.attendre(1.2)
            attendu2 = [attendu[1], attendu[0]] + attendu[2:]
            verifier(ordre() == attendu2 and en_base() == attendu2, 'la flèche « reculer » déplace l\'article d\'une place, et l\'enregistre')
            aller(c, 'presse', '#accueil')
            verifier(ordre() == attendu2, 'après rechargement, la grille montre la composition enregistrée')
        finally:
            # remise exacte : les rangs d'origine (pas seulement l'ordre), pour ne laisser aucun écart à publier
            for a in avant:
                php('bd_requete("UPDATE articles SET accueil = 1, ordre_accueil = %d, largeur = %d WHERE id = %d");' % (int(a['ordre_accueil']), int(a['largeur']), int(a['id'])))
            apres = json.loads(php('echo json_encode(bd_lignes("SELECT id, ordre_accueil, largeur FROM articles WHERE accueil = 1 ORDER BY ordre_accueil, id"));'))
            verifier(apres == avant, 'composition de l\'accueil remise exactement comme elle était')

    print('Tableau de bord : mise en page')
    try:
        aller(c, 'bord')
        page_saine(c, 'tableau de bord')
        zones = lambda: c.js('(function(){var d={}; Array.prototype.forEach.call(document.querySelectorAll("[data-bord] [data-zone]"), function(z){ d[z.getAttribute("data-zone")] = Array.prototype.map.call(z.querySelectorAll(":scope > [data-bloc]"), function(b){return b.getAttribute("data-bloc")}); }); return d;})()')
        d0 = zones()
        verifier(d0['haut'][:1] == ['raccourcis'], 'par défaut, le bloc « Raccourcis » est en haut du tableau de bord')
        verifier(c.js('!document.querySelector("[data-bord]").classList.contains("bord--edition") && getComputedStyle(document.querySelector(".bord__outils")).display === "none"'),
                 'hors mise en page, les blocs ne montrent ni poignée ni flèches')
        c.cliquer_sel('[data-bord-edition]')
        c.attendre(0.5)
        verifier(c.js('document.querySelector("[data-bord]").classList.contains("bord--edition") && !document.querySelector("[data-bord-aide]").hidden'), 'le bouton « Mise en page » ouvre le mode de mise en page')
        verifier(c.js('getComputedStyle(document.querySelector("[data-bloc=concerts] .liste-dates, [data-bloc=concerts] .vide")).display === "none"'),
                 'en mise en page, les blocs se replient à leur titre : toute la disposition tient à l\'écran')
        # « Prochaines échéances » (à droite) est posé au-dessus de « Prochains concerts » (à gauche)
        a = centre(c, '[data-bloc="echeances"] [data-poignee]')
        b = point(c, '[data-bloc="concerts"]', 0.4, 0.25)
        glisser(c, a, b, pas=18)
        d1 = zones()
        verifier('echeances' in d1['gauche'] and d1['gauche'].index('echeances') < d1['gauche'].index('concerts') and 'echeances' not in d1['droite'],
                 'un bloc se déplace par sa poignée, d\'une colonne à l\'autre (gauche : %s)' % d1['gauche'])
        c.attendre(1.0)
        pref = json.loads(php('echo (string) bd_valeur("SELECT preferences FROM comptes WHERE email = \'pilote@essai.pupitre.test\'");') or '{}')
        verifier(pref.get('bord', {}).get('gauche') == d1['gauche'], 'la disposition est enregistrée pour le compte')
        aller(c, 'bord')
        verifier(zones() == d1, 'au retour sur le tableau de bord, la disposition est celle du compte')
        # au clavier : la flèche « descendre » du premier bloc du haut
        c.cliquer_sel('[data-bord-edition]')
        c.attendre(0.3)
        c.js('document.querySelector("[data-zone=haut] > [data-bloc] [data-glisser-apres]").click()')
        c.attendre(1.0)
        d2 = zones()
        verifier(d2['haut'][:2] == [d1['haut'][1], d1['haut'][0]], 'les flèches déplacent un bloc au clavier')
        envoyer(c, '[data-bord-aide] button[value="bord_defaut"]')
        verifier(zones() == d0 and 'origine' in message(c), '« Rétablir la disposition d\'origine » remet le tableau de bord par défaut')
    finally:
        php('bd_requete("UPDATE comptes SET preferences = NULL WHERE email LIKE \'%@essai.pupitre.test\'");')


# ---------------------------------------------------------------------------------------------------------
def partie_apercu(c):
    print('Aperçu du site avant publication')
    fond = php('echo reglage("fond");')
    autre = '#0a1524' if fond.lower() != '#0a1524' else '#0b1a30'
    publie = php('echo couleur_fond_publiee();')
    ids = []
    try:
        php('reglage_ecrire("fond", "%s");' % autre)                      # une modification en attente : la couleur de fond
        aller(c, 'apercus')
        page_saine(c, 'écran « Aperçus et validations »')
        remplir(c, {'titre': 'Aperçu d\'essai de Pupitre', 'note': 'Une nouvelle couleur de fond, pour l\'essai.'})
        envoyer(c, 'form button[type="submit"].bouton--plein')
        verifier('Aperçu créé' in message(c) and 'page=apercu' in c.js('location.href'), 'le pilote crée un aperçu : ' + message(c)[:90])
        ids.append(int(php('echo (int) bd_valeur("SELECT MAX(id) FROM apercus");')))
        adresse = c.js('document.querySelector("#lien-apercu").value')
        jeton = adresse.rstrip('/').split('/')[-1]
        verifier(adresse.startswith(SITE + 'apercu/') and len(jeton) == 32, 'l\'aperçu a son adresse à partager, sous le site : …/apercu/<jeton>/')
        page_saine(c, 'fiche de l\'aperçu')
        verifier('publier exactement ce que montre cet aperçu' in (c.js('document.body.innerText') or ''), 'la fiche dit que l\'aperçu montre l\'état présent de Pupitre')

        # l'aperçu, vu par qui a le lien
        c.erreurs.clear()
        c.ouvrir(adresse, 3.0)
        verifier(not c.erreurs, 'l\'aperçu se charge sans une erreur (scripts, feuilles de style, médias)' + ('' if not c.erreurs else ' → ' + str(c.erreurs[:3])))
        verifier((c.js('getComputedStyle(document.documentElement).getPropertyValue("--bg").trim()') or '').lower() == autre, 'il montre la modification en attente (la nouvelle couleur de fond)')
        verifier(c.js('(function(){var b=document.getElementById("pp-apercu"); return !!b && !b.hidden && /Aperçu avant publication|Preview before publication/.test(b.textContent) && b.querySelector("[data-pp=valider]").hidden;})()'),
                 'son bandeau dit ce que c\'est et jusqu\'à quand ; sans lien personnel, pas de bouton « Valider »')
        verifier(c.js('document.querySelector("meta[name=robots]").content').startswith('noindex'), 'la copie n\'est pas indexable')
        verifier(c.js('Array.prototype.every.call(document.querySelectorAll("img"), function(i){ return !i.currentSrc || i.complete && i.naturalWidth > 0; })'), 'ses images viennent bien du site (aucune image cassée)')
        c.ouvrir(adresse + 'concerts.html', 2.0)
        verifier(not c.erreurs and c.js('!!document.getElementById("pp-apercu") && location.pathname.indexOf("/apercu/") >= 0'), 'les autres pages de l\'aperçu se consultent de la même façon')
        vrai = urllib.request.urlopen(SITE + 'css/reglages.css').read().decode()
        verifier(publie in vrai and autre not in vrai, 'le site publié, lui, n\'a pas changé')
        liste = urllib.request.urlopen(SITE + 'apercu/').read().decode()
        verifier(jeton not in liste, 'le dossier des aperçus ne se liste pas : on ne trouve un aperçu que par son adresse')

        # demande de validation : un lien personnel, pour un compte enregistré
        aller(c, 'apercu', id=ids[0])
        artiste = php('echo (int) bd_valeur("SELECT id FROM comptes WHERE email = \'artiste@essai.pupitre.test\'");')
        remplir(c, {'compte': artiste})
        envoyer(c, '#validations form button[type="submit"]')
        lien = c.js('(document.querySelector("#lien-perso")||{}).value') or ''
        verifier('Demande de validation envoyée' in message(c) and '/apercu.php?j=' in lien, 'le pilote envoie un lien personnel à un compte enregistré')
        verifier('non envoyé (adresse d\'essai)' in php('echo implode("", array_slice(file(STOCKAGE . "/journaux/mails.log"), -40));'), 'aucun mail ne part vers une adresse d\'essai (il est noté dans le journal des mails)')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM apercus_validations WHERE jeton = ?", [hash("sha256", "%s")]);' % lien.split('j=')[1]) == '1'
                 and php('echo (int) bd_valeur("SELECT COUNT(*) FROM apercus_validations WHERE jeton = ?", ["%s"]);' % lien.split('j=')[1]) == '0', 'le lien personnel n\'est gardé que sous forme d\'empreinte')

        # la personne ouvre son lien : l'aperçu, avec « Valider »
        envoyer(c, '.tete__compte button')                                 # hors connexion : le lien suffit
        c.erreurs.clear()
        c.ouvrir(lien, 3.0)
        verifier('/apercu/' + jeton in c.js('location.href') and 'v=' not in c.js('location.search'), 'le lien personnel mène à l\'aperçu (et ne reste pas dans la barre d\'adresse)')
        verifier(c.js('(function(){var v=document.querySelector("#pp-apercu [data-pp=valider]"); return !!v && !v.hidden && v.href.indexOf("apercu.php?pv=1&j=") > 0;})()'), 'le bandeau porte maintenant le bouton « Valider »')
        c.ouvrir(adresse + 'presse.html', 1.5)
        verifier(c.js('!document.querySelector("#pp-apercu [data-pp=valider]").hidden'), 'le bouton reste là de page en page')
        c.ouvrir(c.js('document.querySelector("#pp-apercu [data-pp=valider]").href'), 0.8)
        page_saine(c, 'page du procès-verbal')
        verifier('Validation de l\'aperçu' in (c.js('document.body.innerText') or '') and 'Je soussigné(e) Essai artiste' in (c.js('document.body.innerText') or ''), 'elle présente l\'aperçu et la déclaration à accepter')
        envoyer(c, 'button[value="validee"]')
        verifier('cochez la case' in message(c), 'valider sans cocher la case est refusé')
        envoyer(c, 'button[value="corrections"]')
        verifier('dites lesquelles' in message(c), 'demander des corrections sans dire lesquelles est refusé')
        c.js('document.querySelector("#accord").checked = true; document.querySelector("#remarques").value = "Très bien pour moi.";')
        envoyer(c, 'button[value="validee"]')
        texte = c.js('document.body.innerText') or ''
        verifier('votre validation est enregistrée' in texte and 'Procès-verbal de validation'.upper() in texte.upper() and 'Très bien pour moi.' in texte, 'la validation est enregistrée et le procès-verbal s\'affiche')
        v = json.loads(php('echo json_encode(bd_ligne("SELECT decision, declaration, ip, agent, remarques, vu_le, decide_le FROM apercus_validations WHERE apercu_id = %d"));' % ids[0]))
        verifier(v['decision'] == 'validee' and 'Essai artiste' in v['declaration'] and v['ip'] and 'Chrome' in v['agent'] and v['vu_le'] and v['decide_le'],
                 'la décision est tracée : déclaration, date, adresse IP, navigateur')
        c.ouvrir(lien, 0.8)
        verifier('votre validation est enregistrée' in (c.js('document.body.innerText') or '') and not c.js('!!document.querySelector("button[value=validee]")'), 'le même lien ne permet pas de décider une seconde fois')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM journal WHERE objet_type = \'apercu\' AND objet_id = %d AND action = \'validation\'");' % ids[0]) == '1', 'le journal garde la validation')

        # le pilote en est informé
        connecter(c, 'pilote')
        php('alertes_recalculer();')
        aller(c, 'notifications')
        verifier('a été validé par Essai artiste' in (c.js('document.body.innerText') or ''), 'le pilote reçoit une notification : l\'aperçu est validé, le site peut être publié')
        aller(c, 'apercu', id=ids[0])
        page_saine(c, 'fiche de l\'aperçu, après validation')
        verifier(c.js('!!document.querySelector("#validations .pv")') and 'Validé' in (c.js('document.querySelector("#validations").innerText') or ''), 'le procès-verbal est dans la fiche de l\'aperçu')
        vid = php('echo (int) bd_valeur("SELECT id FROM apercus_validations WHERE apercu_id = %d");' % ids[0])
        aller(c, 'apercu', id=ids[0], pv=vid)
        page_saine(c, 'procès-verbal à imprimer')
        aller(c, 'site')
        page_saine(c, 'écran « Le site »')
        verifier('a été validé par Essai artiste' in (c.js('document.body.innerText') or ''), 'l\'écran de publication dit que ce qui serait publié a été validé')
        php('reglage_ecrire("fond", "#04070d");')
        aller(c, 'site')
        verifier('Pupitre a changé depuis' in (c.js('document.body.innerText') or ''), 'si Pupitre change après la validation, l\'écran de publication le signale')

        # expiration : le lien ne mène plus à rien, le dossier disparaît
        php('bd_requete("UPDATE apercus SET expire_le = ? WHERE id = %d", [date("Y-m-d H:i:s", time() - 60)]);' % ids[0])
        aller(c, 'apercus')
        verifier(not os.path.isdir(os.path.join(RACINE, 'apercu', jeton)), 'à l\'expiration, la copie est retirée du site')
        # un serveur web répond 404 ; le serveur d'essai de PHP, lui, retombe sur la page vide du dossier des aperçus
        try:
            reste = urllib.request.urlopen(adresse + 'index.html').read().decode()
        except urllib.error.HTTPError as e:
            reste = ''
        verifier('pp-apercu' not in reste and '<body' not in reste, 'l\'adresse de l\'aperçu ne montre plus rien')
        verifier('expiré' in (c.js('document.body.innerText') or '') or 'retiré' in (c.js('document.body.innerText') or ''), 'la liste garde la trace de l\'aperçu expiré, et sa validation')
    finally:
        php('reglage_ecrire("fond", "%s");' % fond)
        for i in ids or [int(x) for x in php('echo implode(",", bd_colonne("SELECT id FROM apercus WHERE titre = \'Aperçu d\\\'essai de Pupitre\'"));').split(',') if x]:
            php('$a = bd_ligne("SELECT * FROM apercus WHERE id = %d"); if ($a) { apercu_dossier_supprimer($a["jeton"]); bd_supprimer("apercus_validations", ["apercu_id" => %d]); bd_supprimer("apercus", ["id" => %d]); }' % (i, i, i))
        php('bd_requete("DELETE FROM courriers WHERE correspondant_email LIKE \'%@essai.pupitre.test\'"); alertes_recalculer();')
        verifier(php('echo reglage("fond");') == fond and php('echo (int) bd_valeur("SELECT COUNT(*) FROM apercus WHERE titre LIKE \'Aperçu d%essai de Pupitre\'");') == '0', 'couleur de fond et aperçus d\'essai remis comme avant')


# ---------------------------------------------------------------------------------------------------------
def deposer(c, selecteur, chemins):
    """Choisit des fichiers dans un champ <input type="file">, comme le ferait la boîte de dialogue du navigateur."""
    racine = c.cmd('DOM.getDocument', depth=0)['root']['nodeId']
    noeud = c.cmd('DOM.querySelector', nodeId=racine, selector=selecteur)['nodeId']
    c.cmd('DOM.setFileInputFiles', files=chemins, nodeId=noeud)
    c.attendre(0.3)


def partie_depot(c):
    print('Zone de dépôt d\'un concert')
    import datetime, shutil, tempfile
    demain = (datetime.date.today() + datetime.timedelta(days=1)).isoformat()
    travail = tempfile.mkdtemp(prefix='depot-essai-')
    concert = 0
    try:
        concert = int(php('[$id, $e] = concert_enregistrer(null, ["titre_en" => "Concert d\'essai du dépôt", "ensemble_en" => "", "reps" => [["date" => "%s", "heure" => "20:00"]],'
                          ' "contact_com_nom" => "Camille Essai", "contact_com_email" => "com@essai.pupitre.test", "contact_com_langue" => "en"]); if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); } echo $id;' % demain))
        aller(c, 'concert', id=concert)
        page_saine(c, 'fiche d\'un concert avec son contact communication')
        texte = c.js('document.querySelector("#depot").innerText') or ''
        verifier('Camille Essai' in texte and 'partira d\'elle-même' in texte and 'J-2' in texte, 'la fiche du concert montre le contact et annonce l\'envoi automatique (J-2, 1.13)')
        verifier(php('echo depots_inviter_avant(7);') == '0', 'rien ne part avant neuf heures du matin')
        # (18/12/2026) le compte : au moins ce concert ; un autre concert proche sans contact peut partir avec, aux agents
        verifier(int(php('echo depots_inviter_avant(10);') or 0) >= 1 and json.loads(php('echo json_encode(depot_de_concert(%d));' % concert))['invite_le'],
                 'dans les deux jours qui précèdent le concert, l\'invitation part d\'elle-même')
        verifier(php('echo depots_inviter_avant(11);') == '0', 'elle ne part qu\'une fois')
        z = json.loads(php('echo json_encode(depot_de_concert(%d));' % concert))
        journal = php('echo implode("", array_slice(file(STOCKAGE . "/journaux/mails.log"), -30));')
        verifier(z['invite_a'] == 'com@essai.pupitre.test' and 'Photos and videos: Concert d\'essai du dépôt' in journal and SITE + 'upload/?z=' + z['jeton'] in journal,
                 'le mail, en anglais, porte l\'adresse de la zone, sous la porte upload/ du site (et ne part pas vers une adresse d\'essai)')
        verifier('WeTransfer' in journal and 'communication@pierrebleuse.com' in journal and ' MB' in journal, 'le mail invite à passer par WeTransfer, vers communication@pierrebleuse.com, pour les vidéos plus lourdes ; la taille en MB')

        # le contact ouvre la zone, sans compte, à la porte du site (upload/), plus sous pupitre/
        envoyer(c, '.tete__compte button')
        adresse = SITE + 'upload/?z=' + z['jeton']
        c.erreurs.clear()
        c.ouvrir(adresse, 0.8)
        page_saine(c, 'page de dépôt, hors connexion')
        verifier('Photos and videos from the concert' in (c.js('document.body.innerText') or '') and c.js('document.documentElement.lang') == 'en' and c.js('document.querySelector("#deposant").value') == 'Camille Essai',
                 'la page est dans la langue du contact, à son nom')
        p = c.js('''(function () { var g = document.querySelector('.depot__gros'), a = g && g.querySelector('a[href^="mailto:"]'), l = document.querySelector('.tete__logo img');
          return { gros: g ? g.textContent : '', mail: a ? a.getAttribute('href') : '', aide: (document.getElementById('fichiers-aide') || {}).textContent || '', logo: !!(l && l.complete && l.naturalWidth > 0),
            css: Array.prototype.every.call(document.styleSheets, function (f) { try { return f.cssRules.length > 0; } catch (e) { return true; } }), jeton: (document.querySelector('[name="formulaire"]') || {}).value || '',
            fond: getComputedStyle(document.body).backgroundColor, langue: (document.querySelector('.tete__langue') || {}).textContent || '' }; })()''')
        verifier('WeTransfer' in p['gros'] and p['mail'] == 'mailto:communication@pierrebleuse.com', 'la page invite à envoyer les vidéos plus lourdes par WeTransfer à communication@pierrebleuse.com (lien mailto)' + ('' if p['mail'] else ' → %s' % p))
        verifier(' MB per file' in p['aide'], 'la limite par fichier, en anglais : « … MB per file » (%s)' % p['aide'])
        verifier(p['logo'] and p['css'] and p['fond'] not in ('rgba(0, 0, 0, 0)', 'rgb(255, 255, 255)') and p['langue'] == 'Français', 'aux couleurs du site : logo, feuilles de style chargées, fond sombre, lien « Français » (%s)' % {k: p[k] for k in ('logo', 'css', 'fond', 'langue')})
        verifier(len(p['jeton'].split('.')) == 2, 'le formulaire porte un jeton signé (sans cookie : la porte ne connaît pas la session de Pupitre)')
        en_tetes = c.js('fetch(location.href).then(function (r) { return [r.headers.get("x-robots-tag"), r.headers.get("referrer-policy"), r.headers.get("cache-control"), r.headers.get("set-cookie")]; })')
        verifier(bool(en_tetes[0]) and 'noindex' in en_tetes[0] and en_tetes[1] == 'no-referrer' and 'no-store' in (en_tetes[2] or ''), 'la porte n\'est pas indexée, ne transmet pas son adresse, ne se garde pas en cache (%s)' % en_tetes)
        verifier(not c.js('document.cookie') and not c.js('Object.keys(localStorage).length'), 'la porte ne dépose ni cookie, ni stockage')
        # un envoi sans jeton valable (forgé, ou page restée ouverte plus de 48 h) n'est pas reçu
        vieux = php('echo depot_formulaire_jeton(depot_de_concert(%d), time() - 176400);' % concert)
        for quoi, jeton in (('sans jeton', ''), ('jeton forgé', '1700000000.' + '0' * 40), ('page ouverte depuis 49 h', vieux)):
            r = c.js('''(function (jeton) { var f = new FormData(); f.append('formulaire', jeton); f.append('deposant', 'Essai'); f.append('fichiers[]', new Blob(['x'], {type: 'image/jpeg'}), 'x.jpg');
              return fetch(location.href, {method: 'POST', body: f}).then(function (r) { return r.text(); }); })(%s)''' % json.dumps(jeton))
            verifier('left open for too long' in (r or '') and json.loads(php('echo json_encode(count(depot_fichiers(%d)));' % int(z['id']))) == 0, 'envoi refusé (%s) : rien n\'est reçu, la page dit de la recharger' % quoi)
        # l'ancienne porte (pupitre/depot.php) ne mène plus à rien : 410, et la nouvelle adresse à demander
        ancienne = c.js('fetch(%s).then(function (r) { return r.text().then(function (t) { return [r.status, t]; }); })' % json.dumps(P + 'depot.php?z=' + z['jeton']))
        verifier(ancienne[0] == 410 and 'no longer in use' in ancienne[1] and 'communication@pierrebleuse.com' in ancienne[1] and 'name="fichiers' not in ancienne[1], 'l\'ancienne adresse (pupitre/depot.php) répond 410 « plus en service », sans formulaire (%s)' % ancienne[0])
        image = os.path.join(travail, 'Concert photo 1.jpg')
        source = next((os.path.join(RACINE, 'assets', 'img', n) for n in sorted(os.listdir(os.path.join(RACINE, 'assets', 'img'))) if n.lower().endswith('.jpg')), None)
        shutil.copy(source, image)
        piege = os.path.join(travail, 'piege.jpg')
        with open(piege, 'w') as f:
            f.write('<?php echo "pas une image"; ?>')
        remplir(c, {'credit': '© Camille Essai', 'legende': 'Applause at the end'})
        deposer(c, '#fichiers', [image, piege])
        verifier('Concert photo 1.jpg' in (c.js('document.querySelector("[data-depot-liste]").textContent') or ''), 'les fichiers choisis sont listés avec leur poids avant l\'envoi')
        envoyer(c, 'form[data-depot] button[type="submit"]')
        texte = c.js('document.body.innerText') or ''
        verifier('Thank you: 1 file received' in texte and 'piege.jpg' in texte and 'not accepted' in texte, 'la photo est reçue ; le fichier qui n\'est pas une image est refusé, quel que soit son nom')
        fichiers = json.loads(php('echo json_encode(depot_fichiers(%d));' % int(z['id'])))
        verifier(len(fichiers) == 1 and fichiers[0]['credit'] == '© Camille Essai' and fichiers[0]['type'] == 'image/jpeg'
                 and os.path.isfile(os.path.join(RACINE, 'pupitre', 'stockage', 'depots', str(z['id']), fichiers[0]['fichier'])), 'elle est rangée hors du web, avec son crédit')
        verifier('Concert photo 1.jpg' in texte and not c.js('!!document.querySelector("img[src*=depot-fichier]")'), 'la page liste ce qui a été déposé, sans rien en montrer')
        # 1.14 : des liens, de zéro à plusieurs, avec des fichiers ou à leur place
        c.ouvrir(adresse, 0.6)
        verifier(c.js('!document.querySelector("#fichiers").required') and c.js('document.querySelectorAll(\'input[name="liens[]"]\').length') == 1 and not c.js('document.querySelector("[data-depot-lien-ajouter]").hidden'),
                 'la page propose de laisser des liens (une case, et « Add a link ») ; les fichiers ne sont plus obligatoires')
        verifier(c.js('document.querySelector(\'form[data-depot] button[type="submit"]\').disabled'), 'sans fichier ni lien, l\'envoi reste fermé')
        c.js('document.querySelector("[data-depot-lien-ajouter]").click(); document.querySelector("[data-depot-lien-ajouter]").click();')
        cases = c.js('Array.prototype.map.call(document.querySelectorAll(\'input[name="liens[]"]\'), function (i) { return i.getAttribute("aria-label") || i.id; })')
        verifier(cases == ['lien-1', 'Link 2', 'Link 3'], '« Add a link » ajoute une case, nommée pour les lecteurs d\'écran (%s)' % cases)
        c.js('(function (v) { Array.prototype.forEach.call(document.querySelectorAll(\'input[name="liens[]"]\'), function (i, n) { i.value = v[n]; i.dispatchEvent(new Event("input", {bubbles: true})); }); })(%s)'
             % json.dumps(['we.tl/t-Essai123', 'javascript:alert(1)', 'https://drive.google.com/drive/folders/essai']))
        verifier(not c.js('document.querySelector(\'form[data-depot] button[type="submit"]\').disabled'), 'un lien suffit à ouvrir l\'envoi, sans fichier')
        remplir(c, {'credit': '© Lien Essai'})
        envoyer(c, 'form[data-depot] button[type="submit"]')
        texte = c.js('document.body.innerText') or ''
        liens = json.loads(php('echo json_encode(depot_liens(%d));' % int(z['id'])))
        verifier(sorted(l['url'] for l in liens) == ['https://drive.google.com/drive/folders/essai', 'https://we.tl/t-Essai123'] and all(l['credit'] == '© Lien Essai' for l in liens),
                 'les deux adresses web sont reçues (https:// ajouté quand il manque), avec le crédit ; l\'autre non (%s)' % [l['url'] for l in liens])
        verifier('2 links received' in texte and 'javascript:alert(1): this is not a web address' in texte, 'la page dit ce qui est reçu, et ce qui ne l\'est pas')
        revoir = c.js('Array.prototype.map.call(document.querySelectorAll(\'input[name="liens[]"]\'), function (i) { return i.value; })')
        verifier(revoir == ['javascript:alert(1)'], 'seul le lien refusé revient dans sa case, à corriger (%s)' % revoir)
        recus = c.js('document.querySelector(".depot__recus") ? document.querySelector(".depot__recus").innerText : ""') or ''
        verifier('Link: we.tl' in recus and 'Link: drive.google.com' in recus and 'Essai123' not in recus, 'les liens reçus sont listés par leur site, sans l\'adresse entière')
        # renvoyer un lien déjà reçu : rien en double, et merci quand même
        c.js('(function (i) { i.value = "https://we.tl/t-Essai123"; i.dispatchEvent(new Event("input", {bubbles: true})); })(document.querySelector(\'input[name="liens[]"]\'))')
        envoyer(c, 'form[data-depot] button[type="submit"]')
        texte = c.js('document.body.innerText') or ''
        verifier(len(json.loads(php('echo json_encode(depot_liens(%d));' % int(z['id'])))) == 2 and 'Thank you: 1 link received' in texte and 'Please choose files' not in texte,
                 'un lien déjà reçu, renvoyé, n\'est pas rangé deux fois, et l\'envoi n\'est pas refusé')
        # sans script : la page marche pareil (une case par envoi) ; un envoi vide est refusé
        r = c.js('''(function () { var f = new FormData(); f.append('formulaire', document.querySelector('[name="formulaire"]').value); f.append('deposant', 'Essai'); f.append('liens[]', '');
          return fetch(location.href, {method: 'POST', body: f}).then(function (r) { return r.text(); }); })()''')
        verifier('Please choose files, or leave a link.' in (r or ''), 'ni fichier ni lien : la page le dit')
        c.ouvrir(P + 'depot-fichier.php?id=%d' % int(fichiers[0]['id']), 0.6)
        verifier('connexion.php' in c.js('location.href'), 'hors connexion, un fichier déposé ne se consulte pas')
        c.ouvrir(SITE + 'upload/?z=' + '0' * 40, 0.5)
        verifier('not valid' in (c.js('document.body.innerText') or ''), 'une adresse de zone inconnue ne donne accès à rien')
        c.erreurs.clear()                                     # le 404 de cette adresse inconnue était voulu

        # l'équipe en est avertie et retrouve le fichier
        connecter(c, 'pilote')
        php('alertes_recalculer();')
        aller(c, 'notifications')
        notes = c.js('document.body.innerText') or ''
        verifier('1 fichier déposé et 2 liens laissés attendent d\'être vus pour « Concert d\'essai du dépôt »' in notes, 'une notification signale le dépôt, fichiers et liens')
        aller(c, 'depots')
        page_saine(c, 'écran « Images des concerts »')
        aller(c, 'depot', concert=concert)
        page_saine(c, 'fichiers déposés d\'un concert')
        verifier(c.js('(function(){var i=document.querySelector(".vignette--depot img"); return !!i && i.complete && i.naturalWidth > 0;})()'), 'connecté, le pilote voit l\'image déposée')
        l = c.js('''(function () { var a = document.querySelectorAll('#liens .items--liens-depot a.item__titre'); return { n: a.length, compte: (document.querySelector('#liens .carte__compte') || {}).textContent,
          cible: Array.prototype.every.call(a, function (x) { return x.target === '_blank' && /noopener/.test(x.rel) && /noreferrer/.test(x.rel) && /^https:/.test(x.href); }),
          texte: (document.querySelector('#liens') || {}).innerText || '' }; })()''')
        verifier(l['n'] == 2 and l['compte'] == '2' and l['cible'] and 'crédit : © Lien Essai' in l['texte'] and 'https://we.tl/t-Essai123' in l['texte'],
                 'la carte « Liens laissés » montre chaque lien, entier, avec son crédit ; il s\'ouvre à part, sans transmettre d\'où il vient')
        envoyer(c, '#liens li:first-child button[value="ecarter"]')
        verifier(int(php('echo (int) bd_valeur("SELECT COUNT(*) FROM depots_liens WHERE depot_id = %d AND statut = \'ecarte\'");' % int(z['id']))) == 1 and 'écarté' in (c.js('document.querySelector("#liens").innerText') or ''),
                 '« Écarter » un lien le garde, marqué écarté')
        aller(c, 'espaces')
        page_saine(c, 'écran « Espaces médias » avec des liens')
        verifier('2 liens' in (c.js('document.body.innerText') or ''), 'l\'écran « Espaces médias » compte les liens avec les documents')
        aller(c, 'depot', concert=concert)
        envoyer(c, '.vignette--depot button[value="retenir"]')
        media = php('echo (int) bd_valeur("SELECT media_id FROM depots_fichiers WHERE id = %d");' % int(fichiers[0]['id']))
        m = json.loads(php('echo json_encode(bd_ligne("SELECT type, credit, droits FROM medias WHERE id = %s"));' % (media or '0')) or 'null')
        verifier(bool(m) and m['type'] == 'image' and m['credit'] == '© Camille Essai' and 'Camille Essai' in m['droits'], '« Retenir » met la photo dans la médiathèque, avec son crédit et sa provenance')

        # fermer la zone
        aller(c, 'concert', id=concert)
        envoyer(c, '#depot button[value="depot_fermer"]')
        c.ouvrir(adresse, 0.6)
        verifier('This upload area is closed' in (c.js('document.body.innerText') or '') and not c.js('!!document.querySelector("form[data-depot]")') and c.js('!!document.querySelector(\'a[href="mailto:communication@pierrebleuse.com"]\')'), 'une zone fermée ne reçoit plus rien, et dit à qui écrire')
        # la rouvrir (toujours connecté) : un NOUVEAU lien ; l'ancien ne rouvre rien
        aller(c, 'concert', id=concert)
        verifier('Rouvrir la zone (nouveau lien)' in (c.js('document.querySelector("#depot").innerText') or ''), 'la fiche propose « Rouvrir la zone (nouveau lien) »')
        envoyer(c, '#depot button[value="depot_rouvrir"]')
        z2 = json.loads(php('echo json_encode(depot_de_concert(%d));' % concert))
        verifier(z2['ferme'] == 0 and z2['jeton'] != z['jeton'] and len(z2['jeton']) == 40 and z2['invite_le'] is None and z2['id'] == z['id'], 'rouverte : ouverte, sous un nouveau jeton, l\'invitation à refaire, les fichiers gardés (même zone)')
        verifier(SITE + 'upload/?z=' + z2['jeton'] in (c.js('document.querySelector("#depot").innerText') + ' ' + (c.js('Array.prototype.map.call(document.querySelectorAll("#depot input"), function (i) { return i.value; }).join(" ")') or '')), 'la fiche montre le nouveau lien')
        c.ouvrir(adresse, 0.6)
        verifier('not valid' in (c.js('document.body.innerText') or '') and not c.js('!!document.querySelector("form[data-depot]")'), 'l\'ancien lien ne mène plus à rien')
        c.ouvrir(SITE + 'upload/?z=' + z2['jeton'], 0.6)
        verifier(c.js('!!document.querySelector("form[data-depot]")') and 'Concert photo 1.jpg' in (c.js('document.body.innerText') or ''), 'le nouveau lien ouvre la zone, avec ce qui avait déjà été déposé')
        c.erreurs.clear()                                     # le 404 de l'ancien lien était voulu
    finally:
        if concert:
            php('$m = (int) bd_valeur("SELECT f.media_id FROM depots_fichiers f JOIN depots d ON d.id = f.depot_id WHERE d.concert_id = %d AND f.media_id IS NOT NULL"); $z = depot_de_concert(%d);'
                ' concert_supprimer(%d); if ($m) media_supprimer($m); if ($z) @rmdir(STOCKAGE . "/depots/" . (int) $z["id"]); alertes_recalculer();' % (concert, concert, concert))
        php('bd_requete("DELETE FROM courriers WHERE correspondant_email LIKE \'%@essai.pupitre.test\'");')
        shutil.rmtree(travail, ignore_errors=True)
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM concerts WHERE titre_en = \'Concert d\\\'essai du dépôt\'") + (int) bd_valeur("SELECT COUNT(*) FROM depots d LEFT JOIN concerts c ON c.id = d.concert_id WHERE c.id IS NULL");') == '0',
                 'concert, zone et fichiers d\'essai retirés')


# ---------------------------------------------------------------------------------------------------------
def partie_agents(c):
    print('Zone de dépôt : sans contact à l\'orchestre, les agents sont le contact par défaut (18/12/2026)')
    import datetime
    demain = (datetime.date.today() + datetime.timedelta(days=1)).isoformat()
    concert = 0
    agents, agents_actifs = [], []
    try:
        # un deuxième agent, le temps de l'essai : un mail chacun, à son nom
        php('if (!bd_valeur("SELECT id FROM comptes WHERE email = \'agent-bis@essai.pupitre.test\'")) bd_inserer("comptes", ["email" => "agent-bis@essai.pupitre.test", "nom" => "Essai agent bis", "role" => "agent", "actif" => 1]);')
        agents = json.loads(php('echo json_encode(depot_agents());'))
        verifier({'agent@essai.pupitre.test', 'agent-bis@essai.pupitre.test'} <= {a['email'] for a in agents} and all(a['agent'] for a in agents), 'les agents : les comptes actifs au rôle « agent » (%s)' % [a['email'] for a in agents])
        concert = int(php('[$id, $e] = concert_enregistrer(null, ["titre_en" => "Concert d\'essai sans contact", "ensemble_en" => "", "reps" => [["date" => "%s", "heure" => "20:00"]],'
                          ' "contact_com_nom" => "", "contact_com_email" => "", "contact_com_langue" => "fr"]); if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); } echo $id;' % demain))
        d = json.loads(php('echo json_encode(depot_destinataires(bd_ligne("SELECT * FROM concerts WHERE id = %d")));' % concert))
        verifier([x['email'] for x in d] == [a['email'] for a in agents], 'sans contact à l\'orchestre, l\'invitation va aux agents')
        verifier(php('echo depot_noms(["A", "B", "C"]), " | ", depot_noms(["A", "B"], "en"), " | ", depot_noms(["A"]);') == 'A, B et C | A and B | A', 'les noms en une phrase : « A, B et C », « A and B »')

        aller(c, 'concert', id=concert)
        page_saine(c, 'fiche d\'un concert sans contact')
        texte = c.js('document.querySelector("#depot").innerText') or ''
        verifier('Les agents, par défaut' in texte and 'Essai agent et Essai agent bis' in texte and 'mail en français' in texte and 'partira d\'elle-même' in texte,
                 'la carte de dépôt nomme les agents, par défaut, dans la langue de la fiche, et annonce l\'envoi automatique')
        aide = c.js('(document.querySelector("#contact-com + .aide") || {}).textContent') or ''
        verifier('Sans contact à l\'orchestre' in aide and 'aux agents' in aide and 'Essai agent et Essai agent bis' in aide and 'chacun à son nom' in aide, 'sous « Contact communication », la fiche dit qui reçoit l\'invitation à défaut : %s' % aide[-140:])

        php('alertes_recalculer();')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM alertes WHERE cle = ?", ["depot:sans%d"]);' % concert) == '0',
                 'aucune alerte « personne ne sera invité » : les agents le seront')

        verifier(int(php('echo depots_inviter_avant(10);') or 0) >= 1, 'à J-2, l\'invitation part d\'elle-même, aux agents')
        z = json.loads(php('echo json_encode(depot_de_concert(%d));' % concert))
        verifier(bool(z) and z['invite_le'] and z['invite_a'] == php('echo depot_adresses(depot_agents());'), 'la zone retient les adresses des agents (%s)' % (z or {}).get('invite_a'))
        journal = php('echo implode("", array_slice(file(STOCKAGE . "/journaux/mails.log"), -60));')
        verifier('Essai agent <agent@essai.pupitre.test>' in journal and 'Essai agent bis <agent-bis@essai.pupitre.test>' in journal and 'Bonjour Essai agent,' in journal and 'Bonjour Essai agent bis,' in journal
                 and journal.count('Photos et vidéos : Concert d\'essai sans contact') >= 2,
                 'chaque agent reçoit le mail à son nom, en français (la langue de la fiche) ; adresse d\'essai : rien ne part')
        j = json.loads(php('echo json_encode(bd_ligne("SELECT * FROM journal WHERE objet_type = \'depot\' AND objet_id = %d ORDER BY id DESC LIMIT 1"));' % concert) or 'null')
        verifier(bool(j) and 'les agents, faute de contact' in (j.get('apres') or ''), 'le journal dit que l\'invitation est allée aux agents, faute de contact')

        aller(c, 'concert', id=concert)
        texte = c.js('document.querySelector("#depot").innerText') or ''
        mailto = c.js('(document.querySelector("#depot a[href^=\'mailto:\']") || {}).href') or ''
        verifier('Invitation envoyée le' in texte and ' à agent@' not in texte, 'la fiche dit l\'invitation envoyée, sans répéter les adresses des agents')
        verifier('agent%40essai.pupitre.test' in mailto and 'agent-bis%40essai.pupitre.test' in mailto and 'Bonjour%20Essai%20agent%20et%20Essai%20agent%20bis' in mailto, '« Préparer le mail » s\'adresse aux agents, nommés ensemble dans la formule d\'appel')
        aller(c, 'espaces')
        page_saine(c, 'Espaces médias')
        ligne = c.js('(function(){var l=document.getElementById("e-%d"); if(!l) return null; var a=l.querySelector("a[href^=\'mailto:\']"); return {texte: l.innerText, mail: a ? a.href : "", titre: a ? a.title : ""};})()' % concert)
        verifier(bool(ligne) and 'agent-bis%40essai.pupitre.test' in ligne['mail'] and 'transmission, aux agents (Essai agent et Essai agent bis)' in ligne['titre'] and 'pas encore invité' not in ligne['texte'], 'Espaces médias : « Préparer le mail » va aux agents (%s)' % (ligne or {}).get('titre'))
        aller(c, 'frise', concert=concert)
        page_saine(c, 'agenda de la communication, parcours du concert sans contact')
        verifier('aux agents' in (c.js('(document.querySelector("#parcours") || {}).innerText') or ''), 'la frise dit la zone partagée aux agents')

        # sans aucun agent actif : personne à inviter, l'alerte revient, la fiche le dit
        agents_actifs = json.loads(php('echo json_encode(bd_colonne("SELECT id FROM comptes WHERE role = \'agent\' AND actif = 1"));'))
        php('bd_requete("UPDATE comptes SET actif = 0 WHERE role = \'agent\'"); bd_requete("UPDATE concerts SET contact_com_email = \'\' WHERE id = %d");' % concert)
        verifier(php('echo json_encode(depot_destinataires(bd_ligne("SELECT * FROM concerts WHERE id = %d")));' % concert) == '[]', 'sans agent actif, personne ne remplace le contact')
        verifier('aucun compte agent actif' in php('echo depot_inviter(%d);' % concert), 'l\'envoi à la main le dit')
        php('alertes_recalculer();')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM alertes WHERE cle = ?", ["depot:sans%d"]);' % concert) == '1', 'l\'alerte « concert proche sans contact » revient')
        aller(c, 'concert', id=concert)
        verifier('aucun compte agent actif' in (c.js('document.querySelector("#depot").innerText') or ''), 'la fiche le dit')
    finally:
        if agents_actifs:
            php('bd_requete("UPDATE comptes SET actif = 1 WHERE id IN (%s)");' % ','.join(str(int(i)) for i in agents_actifs))
        php('bd_requete("DELETE FROM comptes WHERE email = \'agent-bis@essai.pupitre.test\'");')
        agents_actifs = [i for i in agents_actifs if php('echo (int) bd_valeur("SELECT COUNT(*) FROM comptes WHERE id = %d");' % int(i)) == '1']
        if concert:
            php('$z = depot_de_concert(%d); concert_supprimer(%d); if ($z) @rmdir(STOCKAGE . "/depots/" . (int) $z["id"]); alertes_recalculer();' % (concert, concert))
        php('bd_requete("DELETE FROM courriers WHERE correspondant_email LIKE \'%@essai.pupitre.test\'");')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM concerts WHERE titre_en = \'Concert d\\\'essai sans contact\'") + (int) bd_valeur("SELECT COUNT(*) FROM depots d LEFT JOIN concerts c ON c.id = d.concert_id WHERE c.id IS NULL");') == '0'
                 and php('echo (int) bd_valeur("SELECT COUNT(*) FROM comptes WHERE role = \'agent\' AND actif = 1");') == str(len(agents_actifs) or len([a for a in agents if a['email'] != 'agent-bis@essai.pupitre.test'])),
                 'concert d\'essai retiré, agents rétablis')


# ---------------------------------------------------------------------------------------------------------
def partie_album(c):
    print('Fiche album : label et orchestre créés d\'ici, textes allégés')
    try:
        aller(c, 'disque', id='nouveau')
        page_saine(c, 'nouvel album')
        noms = c.js('Array.prototype.map.call(document.querySelectorAll("#fiche textarea[name], #fiche input[name]"), function(e){return e.name})')
        verifier('presentation_en' in noms and 'mot_en' in noms and not any(n.startswith(('contexte', 'citations', 'infos')) for n in noms),
                 'les textes d\'un album se réduisent à la présentation et à la note de l\'artiste')
        remplir(c, {'titre': 'Album d\'essai de Pupitre', 'maison': 'Label d\'essai de Pupitre', 'ensemble': 'Orchestre d\'essai de Pupitre', 'annee': '2026'})
        etats = c.js('Array.prototype.map.call(document.querySelectorAll("[data-annuaire-etat]"), function(e){return e.textContent})')
        verifier(len(etats) == 2 and all('nouveau' in e or 'nouvel' in e for e in etats), 'un nom qui n\'est pas dans l\'annuaire est annoncé comme nouveau, avant même d\'enregistrer : %s' % etats)
        envoyer(c, '#fiche button[type="submit"]')
        m = message(c)
        verifier('Album créé' in m and 'Label d\'essai de Pupitre' in m and 'Orchestre d\'essai de Pupitre' in m and 'sa fiche est créée' in m, 'l\'album est créé, et les deux fiches avec lui')
        d = json.loads(php('echo json_encode(bd_ligne("SELECT d.id, d.maison_id, d.ensemble_id, m.categorie AS cm, o.categorie AS co FROM disques d LEFT JOIN annuaire m ON m.id = d.maison_id LEFT JOIN annuaire o ON o.id = d.ensemble_id WHERE d.titre = \'Album d\\\'essai de Pupitre\'"));'))
        verifier(bool(d) and d['cm'] == 'maison_de_disques' and d['co'] == 'orchestre', 'le label et l\'orchestre sont des fiches de l\'annuaire, reliées à l\'album')
        verifier(c.js('Array.prototype.every.call(document.querySelectorAll("[data-annuaire-etat]"), function(e){return e.textContent.indexOf("dans l\'annuaire") >= 0})'), 'de retour sur la fiche, les deux noms sont reconnus dans l\'annuaire')
        envoyer(c, '#fiche button[type="submit"]')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM annuaire WHERE nom IN (\'Label d\\\'essai de Pupitre\', \'Orchestre d\\\'essai de Pupitre\')");') == '2', 'enregistrer de nouveau ne crée pas de doublon')
    finally:
        php('$d = bd_ligne("SELECT id FROM disques WHERE titre = \'Album d\\\'essai de Pupitre\'"); if ($d) disque_supprimer((int) $d["id"]);'
            ' foreach (bd_colonne("SELECT id FROM annuaire WHERE nom IN (\'Label d\\\'essai de Pupitre\', \'Orchestre d\\\'essai de Pupitre\')") as $id) { bd_supprimer("annuaire_comptes", ["fiche_id" => $id]); bd_supprimer("annuaire", ["id" => $id]); }')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM disques WHERE titre = \'Album d\\\'essai de Pupitre\'") + (int) bd_valeur("SELECT COUNT(*) FROM annuaire WHERE nom LIKE \'%essai de Pupitre\'");') == '0', 'album et fiches d\'essai retirés')


# ---------------------------------------------------------------------------------------------------------
def partie_connexions(c):
    """Metricool, veille, courrier : sur de faux services locaux (tests/faux-services.py), en ligne de commande."""
    print('Connexions : Metricool, veille, courrier (faux services)')
    import socket, time
    regles = php('$e = env_lire(RACINE . "/.env"); echo implode(",", array_keys(array_filter(array_intersect_key($e, array_flip(["METRICOOL_JETON", "IMAP_HOTE", "VEILLE_FLUX_URL", "METRICOOL_URL"])), "strlen")));')
    if regles:
        print('  (%s réglé dans pupitre/.env : cette partie ne tourne que sur de faux services, elle est passée pour ne toucher à rien de réel)' % regles)
        return

    def port_libre():
        s = socket.socket(); s.bind(('127.0.0.1', 0)); p = s.getsockname()[1]; s.close(); return p
    web, imap = port_libre(), port_libre()
    faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-services.py'), str(web), str(imap)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    env = {**os.environ, 'METRICOOL_JETON': 'jeton-essai', 'METRICOOL_UTILISATEUR': '42', 'METRICOOL_URL': 'http://127.0.0.1:%d/metricool' % web, 'VEILLE_FLUX_URL': 'http://127.0.0.1:%d/actualites/rss' % web,
           'IMAP_HOTE': '127.0.0.1', 'IMAP_PORT': str(imap), 'IMAP_UTILISATEUR': 'essai', 'IMAP_MOT_DE_PASSE': 'secret', 'IMAP_SECURITE': 'aucune'}

    def phpx(code):
        r = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
        if r.returncode != 0:
            raise SystemExit('php : ' + r.stderr.strip() + r.stdout.strip())
        return r.stdout.strip()
    cles = ['metricool_marque_reelle', 'metricool_marque_reelle_nom', 'metricool_marque_test', 'metricool_marque_test_nom', 'metricool_mode', 'metricool_releve_le', 'veille_requetes', 'veille_editions', 'veille_le', 'courrier_uid', 'courrier_le']
    avant = json.loads(php('echo json_encode(array_intersect_key(reglages_tous(), array_flip(%s)));' % json.dumps(cles)))
    try:
        for _ in range(60):
            try:
                socket.create_connection(('127.0.0.1', web), timeout=0.5).close(); break
            except OSError:
                time.sleep(0.25)
        # ---- Metricool : marques, relevé, bascule vers les comptes de test, retour
        marques = json.loads(phpx('[$m, $e] = metricool_marques(); echo json_encode($m);'))
        verifier([m['id'] for m in marques] == ['111', '222'] and 'instagram' in marques[0]['reseaux'], 'Pupitre lit la liste des marques du compte Metricool, et les réseaux connectés à chacune')
        phpx('reglage_ecrire("metricool_marque_reelle", "111"); reglage_ecrire("metricool_marque_test", "222"); reglage_ecrire("metricool_mode", "reel");')
        b = json.loads(phpx('echo json_encode(metricool_relever(90));'))
        verifier(b['nouvelles'] == 5 and b['reseaux'] == {'instagram': 4, 'facebook': 1}, 'le relevé range les publications de la marque et leurs mesures (%s)' % b['reseaux'])
        verifier(json.loads(phpx('echo json_encode(metricool_relever(90));'))['nouvelles'] == 0, 'un second relevé met les mesures à jour sans rien doubler')
        posts = json.loads(phpx('echo json_encode(array_map(fn($p) => [$p["identifiant"], (int) $p["interactions"], $p["rapport"], $p["portee"]], posts_lister("111")));'))
        reel = next(p for p in posts if p[0] == 'reel-1')
        verifier(reel[1] == 925 and reel[2] and reel[2] > 2, 'chaque publication est rapportée à l\'habitude de son réseau (le reel : × %s)' % reel[2])
        # une action de Pupitre qui correspond à une publication relevée : elle est reconnue comme venue de Pupitre
        action = int(phpx('[$id, $e] = communication_enregistrer(null, ["canal" => "instagram", "titre" => "Essai de rapprochement", "texte" => "Tonight in Madrid with the Orquesta Nacional: Ravel and Debussy. #essai", "statut" => "programmee",'
                          ' "date_prevue" => date("Y-m-d", time() - 3 * 86400), "heure_prevue" => "18:00", "concerts" => []]); if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); } echo $id;'))
        verifier(phpx('echo posts_rapprocher("111");') == '1' and phpx('echo bd_valeur("SELECT statut FROM communications WHERE id = %d");' % action) == 'publiee',
                 'une publication qui correspond à une action de Pupitre lui est rattachée, et l\'action passe à « publiée »')
        phpx('reglage_ecrire("metricool_mode", "test");')
        verifier(phpx('echo metricool_marque()["id"];') == '222' and json.loads(phpx('echo json_encode(metricool_relever(30));'))['reseaux'].get('instagram') == 1, 'en mode test, Pupitre lit la marque des comptes de test')
        verifier(phpx('echo count(posts_lister("111")), "/", count(posts_lister("222"));') == '5/1', 'basculer ne mélange ni ne supprime rien : chaque publication reste avec sa marque')
        phpx('reglage_ecrire("metricool_mode", "reel");')
        verifier(phpx('echo metricool_marque()["id"];') == '111', 'retour aux vrais comptes')
        mauvais = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; [$m, $e] = metricool_marques(); echo $e;' % RACINE], capture_output=True, text=True, env={**env, 'METRICOOL_JETON': 'faux'}).stdout
        verifier('refuse l\'accès' in mauvais and 'faux' not in mauvais, 'un jeton refusé donne un message clair, sans jamais citer le jeton')

        # ---- veille : flux d'actualités
        phpx('reglage_ecrire("veille_requetes", "\\"Pierre Bleuse\\""); reglage_ecrire("veille_editions", "fr-FR,en-GB");')
        r = json.loads(phpx('echo json_encode(veille_actualites(30));'))
        verifier(r[0] == 2 and r[1] == 4, 'la veille lit les flux d\'actualités et note les nouveaux signalements (%d lus, %d nouveaux)' % (r[1], r[0]))
        verifier(json.loads(phpx('echo json_encode(veille_actualites(30));'))[0] == 0, 'un signalement déjà noté ne revient pas (deux éditions, deux collectes)')
        v = json.loads(phpx('echo json_encode(bd_lignes("SELECT id, titre, site, statut, source, paru_le FROM veille WHERE site LIKE \'%d\\\'essai\' ORDER BY id"));'))
        verifier(len(v) == 2 and v[0]['titre'] == 'Pierre Bleuse triomphe à Madrid' and v[0]['site'] == 'Le Journal d\'essai' and v[0]['statut'] == 'a_lire' and v[0]['paru_le'],
                 'chacun arrive « à lire », avec son titre, son média et sa date')
        phpx('veille_decider(%d, "retenue");' % int(v[0]['id']))
        verifier(phpx('echo bd_valeur("SELECT COUNT(*) FROM journal WHERE objet_type = \'veille\' AND objet_id = %d");' % int(v[0]['id'])) == '1', 'ce qu\'on en fait est tracé au journal')

        # ---- courrier : la boîte, par IMAP
        phpx('reglage_ecrire("courrier_uid", ""); courrier_noter_envoi("com@essai.pupitre.test", "Camille Essai", "Photos and videos: Concert d\'essai", "texte", "envoye", "", ["nature" => "depot", "objet" => ["concerts", 0]]);')
        r = json.loads(phpx('echo json_encode(courrier_relever());'))
        verifier(r == [2, 3, ''], 'la boîte est lue ; seuls les retours d\'un envoi de Pupitre et les avis de non-remise sont gardés (%s gardés sur %s lus)' % (r[0], r[1]))
        retours = json.loads(phpx('echo json_encode(bd_lignes("SELECT r.type_retour, r.sujet, r.texte, e.sujet AS envoi FROM courriers r LEFT JOIN courriers e ON e.id = r.reponse_a WHERE r.sens = \'recu\' AND r.correspondant_email LIKE \'%@essai.pupitre.test\' ORDER BY r.uid"));'))
        verifier(len(retours) == 2 and retours[0]['type_retour'] == 'reponse' and retours[0]['envoi'] == 'Photos and videos: Concert d\'essai' and 'Voici les photos' in retours[0]['texte'],
                 'une réponse est rattachée à l\'envoi auquel elle répond')
        verifier(retours[1]['type_retour'] == 'rejet', 'un avis de non-remise est reconnu comme tel')
        verifier(json.loads(phpx('echo json_encode(courrier_relever());'))[1] == 0, 'un message déjà vu n\'est pas relu')
        mauvais = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; echo courrier_relever()[2];' % RACINE], capture_output=True, text=True, env={**env, 'IMAP_MOT_DE_PASSE': 'mauvais-secret'}).stdout
        verifier('refuse l\'identifiant ou le mot de passe' in mauvais and 'mauvais-secret' not in mauvais, 'un mot de passe refusé donne un message clair, sans jamais le citer')

        # ---- mails : jamais vers une adresse d'essai ; le gabarit de la charte
        verifier(phpx('echo (int) mail_adresse_essai("x@essai.pupitre.test"), (int) mail_adresse_essai("y@example.com"), (int) mail_adresse_essai("contact@pierrebleuse.com");') == '110', 'une adresse d\'essai est reconnue : rien ne lui est jamais envoyé')
        gabarit = phpx('echo mail_gabarit("Titre d\'essai", "Bonjour,\\n\\nUn texte.\\n\\nhttps://exemple.test/lien", ["bouton" => ["Ouvrir", "https://exemple.test/lien"]]);')
        verifier('Mail powered by Pupitre for' in gabarit and 'carrel-communication.com' in gabarit and "'Inria Serif'" in gabarit and 'logo-email-inverse.png' not in gabarit and gabarit.count('https://exemple.test/lien') == 1,
                 'le mail suit la charte du site : en-tête à sa couleur, ses polices, pied commun (Pupitre, Carrel Communication)')
        ids = json.loads(phpx('echo json_encode(["Chœur" => compte_identifiant("instagram", "https://www.instagram.com/choeur_elements/?hl=fr"), "num" => compte_identifiant("facebook", "https://www.facebook.com/100063708931727")]);'))
        verifier(ids == {'Chœur': '@choeur_elements', 'num': ''}, 'l\'identifiant d\'un compte se déduit de son adresse (et un compte désigné par un numéro n\'en a pas)')
    finally:
        faux.terminate()
        nettoyage = ('bd_requete("DELETE FROM posts_sociaux WHERE marque IN (\'111\', \'222\')"); foreach (bd_colonne("SELECT id FROM communications WHERE titre = \'Essai de rapprochement\'") as $id) communication_supprimer((int) $id);'
                     ' bd_requete("DELETE FROM veille WHERE site LIKE \'%d\\\'essai\'"); bd_requete("DELETE FROM courriers WHERE correspondant_email LIKE \'%@essai.pupitre.test\'");'
                     ' $avant = json_decode(AVANT, true); foreach ($avant as $k => $v) reglage_ecrire($k, (string) $v);'
                     ' foreach (array_diff(json_decode(CLES, true), array_keys($avant)) as $k) bd_requete("DELETE FROM reglages WHERE cle = ?", [$k]); alertes_recalculer();')
        php(nettoyage.replace('AVANT', json.dumps(json.dumps(avant))).replace('CLES', json.dumps(json.dumps(cles))))
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM posts_sociaux WHERE marque IN (\'111\', \'222\')") + (int) bd_valeur("SELECT COUNT(*) FROM veille WHERE site LIKE \'%d\\\'essai\'") + (int) bd_valeur("SELECT COUNT(*) FROM courriers WHERE correspondant_email LIKE \'%@essai.pupitre.test\'");') == '0',
                 'publications, signalements et courriers d\'essai retirés, réglages remis')


def image_png(chemin, largeur, hauteur):
    """Écrit une image PNG unie aux dimensions voulues, sans bibliothèque."""
    import struct, zlib

    def bloc(nom, donnees):
        return struct.pack('>I', len(donnees)) + nom + donnees + struct.pack('>I', zlib.crc32(nom + donnees) & 0xffffffff)
    ligne = b'\x00' + b'\x12\x26\x3f' * largeur
    with open(chemin, 'wb') as f:
        f.write(b'\x89PNG\r\n\x1a\n' + bloc(b'IHDR', struct.pack('>IIBBBBB', largeur, hauteur, 8, 2, 0, 0, 0)) + bloc(b'IDAT', zlib.compress(ligne * hauteur, 9)) + bloc(b'IEND', b''))


def partie_regles(c):
    """Règles de préparation : mise en service, annonces, lettres, visuels, propositions de l'IA."""
    print('Règles de préparation de la communication')
    import datetime, shutil, socket, tempfile, time
    TITRE = 'Concert d\'essai des règles'
    dans_dix_jours = (datetime.date.today() + datetime.timedelta(days=10)).isoformat()
    demain = (datetime.date.today() + datetime.timedelta(days=1)).isoformat()
    travail = tempfile.mkdtemp(prefix='regles-essai-')
    avant = json.loads(php('echo json_encode(["reglages" => array_intersect_key(reglages_tous(), array_flip(["regles_communication", "regles_le"])), "max" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM communications"),'
                           ' "medias" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM medias"), "taches" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM taches"), "appels" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM appels_ia"), "occurrences" => bd_colonne("SELECT cle FROM regles_occurrences")]);'))
    concert = 0
    element = None
    faux = None
    try:
        concert = int(php('[$id, $e] = concert_enregistrer(null, ["titre_en" => "%s", "ensemble_en" => "", "ville_en" => "Paris", "salle_en" => "Salle d\'essai",'
                          ' "reps" => [["date" => "%s", "heure" => "20:00"], ["date" => "2031-06-12", "heure" => "20:00"], ["date" => "2031-09-03", "heure" => "20:00"]]]);'
                          ' if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); }'
                          ' bd_requete("UPDATE representations SET statut = \'annoncee\' WHERE concert_id = ?", [$id]); bd_requete("UPDATE concerts SET temps_fort = 1, publie = 1, publication = \'publie\' WHERE id = ?", [$id]); echo $id;'
                          % (TITRE, dans_dix_jours)))
        cle_i, cle_f = 'annonce:c%d:instagram' % concert, 'annonce:c%d:facebook' % concert

        # ---- hors service : rien ne se prépare, l'écran dit ce qui le serait
        php('bd_requete("DELETE FROM reglages WHERE cle = \'regles_communication\'");')
        verifier(php('echo count(regles_appliquer());') == '0', 'tant que le pilote n\'a pas enregistré les règles, rien ne se prépare')
        aller(c, 'regles')
        page_saine(c, 'écran des règles, avant la mise en service')
        texte = c.js('document.querySelector("main").innerText') or ''
        verifier('pas encore en service' in texte and 'Instagram · ' + TITRE in texte and not c.js('!!document.querySelector("button[value=appliquer]")'),
                 'hors service, l\'écran annonce ce que les règles prépareraient (dont l\'annonce du concert d\'essai), sans rien créer')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM communications WHERE id > %d");' % avant['max']) == '0', 'l\'aperçu n\'a rien écrit')

        # ---- mise en service par le pilote (sans texte de l'IA : aucun appel ne part)
        remplir(c, {'lettre_active': True, 'lettre_jour': '20', 'lettre_envoi': '28', 'annonce_active': True, 'annonce_jours': '14', 'annonce_ia': False})
        c.js('Array.prototype.forEach.call(document.querySelectorAll(\'input[name="canaux[]"]\'), function(e){ e.checked = (e.value === "instagram" || e.value === "facebook"); });'
             'Array.prototype.forEach.call(document.querySelectorAll(\'input[name="trimestres[]"]\'), function(e){ e.checked = ["1","4","7","10"].indexOf(e.value) >= 0; });')
        envoyer(c, 'form.carte button.bouton--plein')
        page_saine(c, 'écran des règles, après la mise en service')
        verifier('en service' in message(c) and 'préparée' in message(c), 'le pilote enregistre : les règles sont en service et préparent aussitôt (%s)' % message(c)[:110])
        a = json.loads(php('echo json_encode(bd_ligne("SELECT k.id, k.canal, k.statut, k.origine, k.prevue_le, k.titre, (SELECT GROUP_CONCAT(concert_id) FROM communications_concerts x WHERE x.communication_id = k.id) AS concerts FROM communications k WHERE k.regle = ?", ["%s"]));' % cle_i) or 'null')
        verifier(bool(a) and a['statut'] == 'a_preparer' and a['origine'] == 'regle' and a['concerts'] == str(concert) and a['prevue_le'] == demain + ' 10:00:00' and TITRE in a['titre'],
                 'l\'annonce du concert est préparée sur Instagram : à préparer, rattachée au concert, datée (%s)' % (a or {}).get('prevue_le'))
        annonce = int(a['id'])
        facebook = int(php('echo (int) bd_valeur("SELECT id FROM communications WHERE regle = ?", ["%s"]);' % cle_f))
        verifier(facebook > 0, 'et sur Facebook')
        verifier(php('echo implode(",", bd_colonne("SELECT COALESCE(lot, 0) FROM communications WHERE id IN (%d, %d) ORDER BY id"));' % (annonce, facebook)) == '%d,%d' % (min(annonce, facebook), min(annonce, facebook)),
                 'les annonces d\'un même concert forment une seule publication, sur plusieurs réseaux')
        envoyer(c, 'button[value=appliquer]')
        verifier('Rien de nouveau' in message(c), 'appliquer une seconde fois ne double rien')
        # ---- ce que l'on supprime ne revient pas ; une publication prévue à la main vaut l'annonce
        php('communication_supprimer(%d);' % facebook)
        verifier(php('echo count(regles_appliquer());') == '0' and php('echo (int) bd_valeur("SELECT COUNT(*) FROM communications WHERE regle = ?", ["%s"]);' % cle_f) == '0', 'une action préparée puis supprimée n\'est pas recréée')
        php('bd_requete("DELETE FROM regles_occurrences WHERE cle = ?", ["%s"]); [$id, $e] = communication_enregistrer(null, ["canal" => "facebook", "titre" => "Annonce écrite à la main", "texte" => "", "statut" => "a_preparer", "date_prevue" => "%s", "heure_prevue" => "10:00", "concerts" => [%d]]);'
            % (cle_f, demain, concert))
        verifier(php('echo count(regles_appliquer());') == '0', 'une publication déjà prévue à la main pour le même concert sur le même réseau vaut l\'annonce')

        # ---- les lettres : celle du mois, puis l'édition trimestrielle
        verifier(php('echo count(array_filter(regles_appliquer("2031-05-19"), fn($f) => str_starts_with($f[0], "lettre")));') == '0', 'avant le 20, la lettre du mois suivant n\'est pas préparée')
        lettre = json.loads(php('$f = regles_appliquer("2031-05-20"); $id = (int) bd_valeur("SELECT communication_id FROM regles_occurrences WHERE cle = \'lettre-mois:2031-06\'"); $a = $id ? communication_lire($id) : null;'
                                ' echo json_encode($a ? ["id" => $id, "titre" => $a["titre"], "prevue_le" => $a["prevue_le"], "concerts" => $a["concerts"], "statut" => $a["statut"], "alerte" => (string) bd_valeur("SELECT message FROM alertes WHERE type = \'lettre\' AND cle = ?", ["lettre:k" . $id])] : null);'))
        verifier(bool(lettre) and lettre['titre'] == 'Lettre de juin 2031' and lettre['prevue_le'] == '2031-05-28 10:00:00' and [int(x) for x in lettre['concerts']] == [concert] and lettre['statut'] == 'a_preparer',
                 'le 20, la lettre du mois suivant est préparée, avec les concerts annoncés du mois et sa date d\'envoi')
        php('alertes_recalculer();')
        alerte = php('echo (string) bd_valeur("SELECT message FROM alertes WHERE type = \'lettre\' AND cle = ?", ["lettre:k%d"]);' % lettre['id'])
        verifier('Lettre de juin 2031' in alerte and '28 mai 2031' in alerte, 'une alerte signale la lettre à préparer et sa date d\'envoi (« %s »)' % alerte[:90])
        verifier(php('echo count(array_filter(regles_appliquer("2031-05-25"), fn($f) => str_starts_with($f[0], "lettre")));') == '0', 'elle n\'est préparée qu\'une fois')
        aller(c, 'communication', id=lettre['id'])
        page_saine(c, 'fiche d\'une lettre préparée par la règle')
        liste = c.js('(document.querySelector("#liste-mois") || {}).value') or ''
        verifier(liste.startswith('12 Jun & 3 Sep · ' + TITRE + ' · Salle d\'essai, Paris') and 'concerts.html#c-' in liste, 'la fiche de la lettre porte la liste des concerts du mois, prête à copier, avec le lien de chacun vers le site')
        trimestre = json.loads(php('regles_appliquer("2031-06-20"); $id = (int) bd_valeur("SELECT communication_id FROM regles_occurrences WHERE cle = \'lettre-trimestre:2031-07\'"); $a = $id ? communication_lire($id) : null;'
                                   ' echo json_encode($a ? ["id" => $id, "titre" => $a["titre"], "concerts" => $a["concerts"]] : null);'))
        verifier(bool(trimestre) and trimestre['titre'] == 'Lettre trimestrielle · juillet 2031' and concert in [int(x) for x in trimestre['concerts']],
                 'un mois d\'édition trimestrielle, la lettre arrive avec les grandes dates des douze mois (concerts « à la une »)')
        aller(c, 'communication', id=trimestre['id'])
        page_saine(c, 'fiche de la lettre trimestrielle')
        verifier('3 Sep · ' + TITRE in (c.js('(document.querySelector("#liste-grandes") || {}).value') or ''), 'ses grandes dates sont listées à part')

        # ---- les visuels d'une publication : joints par un fichier, reconnus par format, jamais publiés sur le site
        # (une publication qui vient d'un modèle génère ses visuels toute seule à l'ouverture, une fois : ici, on les joint par un fichier)
        php('bd_modifier("communications", ["visuels_le" => date("Y-m-d H:i:s")], ["id" => %d]);' % annonce)
        aller(c, 'communication', id=annonce)
        page_saine(c, 'fiche d\'une publication préparée par la règle')
        verifier('1080 × 1350' in (c.js('document.querySelector("#visuels").innerText') or ''), 'la fiche rappelle les formats attendus sur le réseau')
        visuel = os.path.join(travail, 'annonce-instagram.png')
        image_png(visuel, 1080, 1350)
        deposer(c, '#visuel-fichier', [visuel])
        remplir(c, {'visuel_credit': '© Essai'})
        envoyer(c, '#visuels form.visuel-ajout button[type="submit"]')
        u = json.loads(php('echo json_encode(bd_ligne("SELECT u.id, u.publie, u.role, m.largeur, m.hauteur, m.credit FROM medias_usages u JOIN medias m ON m.id = u.media_id WHERE u.objet = \'communications\' AND u.objet_id = ?", ["%d"]));' % annonce) or 'null')
        verifier('Visuel joint' in message(c) and bool(u) and int(u['publie']) == 0 and u['role'] == 'visuel' and int(u['largeur']) == 1080 and u['credit'] == '© Essai',
                 'un visuel se joint par un fichier : il rejoint la médiathèque, sans jamais partir sur le site')
        verifier('fil, portrait' in (c.js('document.querySelector("#visuels .visuel-ligne").innerText') or ''), 'son format est reconnu (fil, portrait)')
        envoyer(c, '#visuels button[value="visuel_retirer"]')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM medias_usages WHERE objet = \'communications\' AND objet_id = ?", ["%d"]);' % annonce) == '0'
                 and php('echo (int) bd_valeur("SELECT COUNT(*) FROM medias WHERE id > %d");' % avant['medias']) == '1', 'retiré de la publication, le fichier reste dans la médiathèque')

        # ---- le texte proposé par l'IA : posé dans le champ, repris ou écarté par une personne
        php('bd_modifier("communications", ["proposition" => "Proposed text for the test. #essai", "proposition_le" => date("Y-m-d H:i:s")], ["id" => %d]);' % annonce)
        aller(c, 'communication', id=annonce)
        page_saine(c, 'publication avec une proposition de l\'IA')
        verifier('Texte proposé par l\'IA' in (c.js('document.querySelector("#texte").innerText') or '') and c.js('document.querySelector("[name=texte]").value') == 'Proposed text for the test. #essai',
                 'une proposition de l\'IA est posée dans le champ du texte, à relire')
        verifier(php('echo (string) bd_valeur("SELECT texte FROM communications WHERE id = %d");' % annonce) == '', 'elle n\'est pas enregistrée tant que personne ne l\'a relue')
        envoyer(c, '#fiche button[type="submit"]:not([form])')
        verifier(php('echo json_encode(bd_ligne("SELECT texte, COALESCE(proposition, \'\') AS p FROM communications WHERE id = %d"));' % annonce) == '{"texte":"Proposed text for the test. #essai","p":""}',
                 'relue puis enregistrée, elle devient le texte de la publication')
        php('bd_modifier("communications", ["texte" => "", "proposition" => "Proposed text for the test. #essai", "proposition_le" => date("Y-m-d H:i:s")], ["id" => %d]);' % annonce)
        aller(c, 'communication', id=annonce)
        envoyer(c, 'button[form="f-ecarter"]')
        verifier(php('echo (string) bd_valeur("SELECT COALESCE(proposition, \'\') FROM communications WHERE id = %d");' % annonce) == '' and c.js('document.querySelector("[name=texte]").value') == '', '« Écarter » la fait disparaître')
        php('bd_modifier("communications", ["texte" => "Texte écrit à la main.", "proposition" => "Proposed text for the test. #essai", "proposition_le" => date("Y-m-d H:i:s")], ["id" => %d]);' % annonce)
        aller(c, 'communication', id=annonce)
        verifier(c.js('document.querySelector("[name=texte]").value') == 'Texte écrit à la main.', 'un texte déjà écrit n\'est jamais remplacé d\'office')
        envoyer(c, 'button[form="f-adopter"]')
        verifier(php('echo (string) bd_valeur("SELECT texte FROM communications WHERE id = %d");' % annonce) == 'Proposed text for the test. #essai', '« Reprendre ce texte » le remplace, à la demande')

        # ---- complément d'un bloc visuel : la proposition s'affiche, on reprend ce que l'on coche
        element = json.loads(php('echo json_encode(bd_ligne("SELECT u.id, u.alt_en, u.parametres FROM medias_usages u JOIN medias m ON m.id = u.media_id WHERE u.objet = \'blocs\' AND u.role = \'element\' AND m.type = \'image\' AND m.url_externe = \'\' ORDER BY u.id LIMIT 1"));') or 'null')
        if element:
            eid = int(element['id'])
            php('file_put_contents(visuel_proposition_fichier(%d), json_encode(["alt" => "Proposed alt text for the test", "position" => [41, 29], "mobile" => [52, 27], "remarque" => "", "le" => date("Y-m-d H:i:s")]));' % eid)
            aller(c, 'visuels', ancre='#e-%d' % eid)
            page_saine(c, 'blocs visuels, avec une proposition de l\'IA')
            verifier(c.js('!!document.querySelector("#e-%d button[value=completer]")' % eid) and 'Proposed alt text for the test' in (c.js('document.querySelector("#e-%d .proposition-ia").innerText' % eid) or ''),
                     'chaque élément offre « Compléter les champs avec l\'IA », et montre la proposition reçue')
            c.js('document.querySelector(\'#e-%d input[name="prendre[cadrage]"]\').checked = false' % eid)
            # la page des blocs visuels est lourde (vidéos, animations) : on n'attend pas son rechargement, on regarde ce qui a été écrit
            c.js('document.querySelector(\'#e-%d button[value="reprendre"]\').click()' % eid)
            for _ in range(60):
                if php('echo (int) is_file(visuel_proposition_fichier(%d));' % eid) == '0':
                    break
                time.sleep(0.5)
            c.ouvrir(P + 'index.php?page=regles', 0.8)
            c.erreurs.clear()
            apres = json.loads(php('echo json_encode(bd_ligne("SELECT alt_en, parametres FROM medias_usages WHERE id = %d"));' % eid))
            verifier(apres['alt_en'] == 'Proposed alt text for the test' and json.loads(apres['parametres'] or '{}') == json.loads(element['parametres'] or '{}') and php('echo (int) is_file(visuel_proposition_fichier(%d));' % eid) == '0',
                     'on reprend ce que l\'on coche (ici le texte alternatif, pas le cadrage) ; la proposition disparaît')
        else:
            print('  (aucun bloc visuel ne porte d\'image déposée : le complément d\'un visuel n\'est pas essayé à l\'écran)')

        # ---- l'IA elle-même, sur une fausse API locale
        if php('echo (int) (trim((string) (env_lire(RACINE . "/.env")["ANTHROPIC_API_KEY"] ?? "")) !== "");') == '1':
            print('  (une clé de l\'IA est réglée dans pupitre/.env : la rédaction et le complément par l\'IA ne tournent que sur une fausse API, ils sont passés ici)')
        else:
            def port_libre():
                s = socket.socket(); s.bind(('127.0.0.1', 0)); p = s.getsockname()[1]; s.close(); return p
            web = port_libre()
            faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-services.py'), str(web), str(port_libre())], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            env = {**os.environ, 'ANTHROPIC_API_KEY': 'cle-essai', 'ANTHROPIC_URL': 'http://127.0.0.1:%d/anthropic/v1/messages' % web}

            def phpx(code):
                r = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
                if r.returncode != 0:
                    raise SystemExit('php : ' + r.stderr.strip() + r.stdout.strip())
                return r.stdout.strip()
            for _ in range(60):
                try:
                    socket.create_connection(('127.0.0.1', web), timeout=0.5).close(); break
                except OSError:
                    time.sleep(0.25)
            php('bd_modifier("communications", ["texte" => "", "proposition" => null, "proposition_le" => null], ["id" => %d]);' % annonce)
            r = json.loads(phpx('echo json_encode(publication_rediger(%d));' % annonce))
            verifier(r[2] == '' and TITRE in r[0] and php('echo (string) bd_valeur("SELECT proposition FROM communications WHERE id = %d");' % annonce) == r[0] and php('echo (string) bd_valeur("SELECT texte FROM communications WHERE id = %d");' % annonce) == '',
                     'l\'IA rédige d\'après la fiche du concert : son texte attend en proposition, celui de la publication n\'est pas touché (« %s »)' % r[0][:60])
            t = int(phpx('echo tache_creer("publication_redaction", ["communication" => %d]);' % annonce))
            phpx('taches_executer();')
            tache = json.loads(php('echo json_encode(tache_lire(%d));' % t))
            verifier(tache['statut'] == 'terminee' and 'Texte proposé' in tache['message'], 'la même rédaction tourne en tâche de fond (« %s »)' % tache['message'][:70])
            if element:
                r = json.loads(phpx('echo json_encode(visuel_completer(%d));' % eid))
                verifier(r[1] == '' and r[0]['position'] == [42, 30] and r[0]['mobile'] == [55, 28] and 'conductor' in r[0]['alt'].lower() and php('echo (int) is_file(visuel_proposition_fichier(%d));' % eid) == '1',
                         'l\'IA regarde l\'image d\'un bloc visuel : texte alternatif et points de cadrage attendent en proposition')
                verifier(php('echo (string) bd_valeur("SELECT alt_en FROM medias_usages WHERE id = %d");' % eid) == 'Proposed alt text for the test', 'rien n\'est écrit dans l\'élément tant qu\'on ne reprend pas')
            mauvais = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; echo json_encode(publication_rediger(%d));' % (RACINE, annonce)], capture_output=True, text=True, env={**env, 'ANTHROPIC_API_KEY': 'refusee'}).stdout
            verifier(json.loads(mauvais)[2] != '' and 'refusee' not in mauvais, 'une clé refusée donne un message clair, sans jamais citer la clé')
    finally:
        if faux:
            faux.terminate()
            # les appels à la fausse API ne restent pas au journal des appels à l'IA : ils fausseraient le suivi des coûts
            php('bd_requete("DELETE FROM appels_ia WHERE id > %d AND (objet LIKE \'rédaction d\\\'une publication%%\' OR objet = \'complément d\\\'un visuel\')");' % avant['appels'])
        if element:
            php('@unlink(visuel_proposition_fichier(%d)); bd_modifier("medias_usages", ["alt_en" => %s, "parametres" => %s], ["id" => %d]);'
                % (int(element['id']), json.dumps(element['alt_en'], ensure_ascii=False).replace('$', '\\$'), json.dumps(element['parametres'] or '{}', ensure_ascii=False).replace('$', '\\$'), int(element['id'])))
        php('foreach (bd_colonne("SELECT id FROM communications WHERE id > %d") as $id) communication_supprimer((int) $id);'
            ' foreach (bd_colonne("SELECT id FROM medias WHERE id > %d") as $id) media_supprimer((int) $id);'
            ' bd_requete("DELETE FROM taches WHERE id > %d AND type IN (\'publication_redaction\', \'visuel_completer\')");' % (avant['max'], avant['medias'], avant['taches']))
        php('$gardees = %s; foreach (bd_colonne("SELECT cle FROM regles_occurrences") as $cle) if (!in_array($cle, $gardees, true)) bd_requete("DELETE FROM regles_occurrences WHERE cle = ?", [$cle]);'
            ' bd_requete("DELETE FROM reglages WHERE cle IN (\'regles_communication\', \'regles_le\')"); foreach (%s as $cle => $valeur) reglage_ecrire($cle, $valeur);'
            % (json.dumps(avant['occurrences']), 'json_decode(%s, true)' % json.dumps(json.dumps(avant['reglages'] or {}))))
        if concert:
            php('concert_supprimer(%d); alertes_recalculer();' % concert)
        shutil.rmtree(travail, ignore_errors=True)
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM concerts WHERE titre_en = ?", ["%s"]) + (int) bd_valeur("SELECT COUNT(*) FROM communications WHERE id > %d") + (int) bd_valeur("SELECT COUNT(*) FROM medias WHERE id > %d")'
                     ' + (int) bd_valeur("SELECT COUNT(*) FROM alertes WHERE type = \'lettre\' AND message LIKE \'%%2031%%\'");' % (TITRE, avant['max'], avant['medias'])) == '0'
                 and json.loads(php('echo json_encode(array_intersect_key(reglages_tous(), array_flip(["regles_communication", "regles_le"])) ?: new stdClass());')) == (avant['reglages'] or {}),
                 'concert, actions, visuel et lettres d\'essai retirés ; les règles sont remises comme avant')


def partie_multi(c):
    """Une publication prévue sur plusieurs réseaux en une fois : création, visuels, réseau ajouté, report, gabarit, IA."""
    print('Publication sur plusieurs réseaux en une fois')
    import datetime, shutil, socket, tempfile, time
    TITRE = 'Concert d\'essai multi-réseaux'
    INTITULE = '[essai] Annonce multi-réseaux'
    DEPART = 'Texte de départ de l\'essai.'
    jour = datetime.date.today()
    dans = lambda n: (jour + datetime.timedelta(days=n)).isoformat()
    travail = tempfile.mkdtemp(prefix='multi-essai-')
    avant = json.loads(php('echo json_encode(["max" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM communications"), "medias" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM medias"),'
                           ' "taches" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM taches"), "appels" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM appels_ia")]);'))
    concert = 0
    faux = None

    def visuels(action):
        return json.loads(php('echo json_encode(bd_colonne("SELECT CONCAT(m.largeur, \'x\', m.hauteur) FROM medias_usages u JOIN medias m ON m.id = u.media_id WHERE u.objet = \'communications\' AND u.objet_id = ? ORDER BY m.largeur, m.hauteur", ["%d"]));' % action))

    def dates(lot):
        return php('echo implode(",", array_unique(bd_colonne("SELECT prevue_le FROM communications WHERE lot = %d")));' % lot)
    try:
        concert = int(php('[$id, $e] = concert_enregistrer(null, ["titre_en" => "%s", "ensemble_en" => "Orchestre d\'essai", "ville_en" => "Paris", "salle_en" => "Salle d\'essai", "reps" => [["date" => "%s", "heure" => "20:00"]]]);'
                          ' if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); } bd_requete("UPDATE representations SET statut = \'annoncee\' WHERE concert_id = ?", [$id]); echo $id;' % (TITRE, dans(12))))
        # ---- prévoir la publication sur trois réseaux, avec un texte de départ et deux visuels, en une fois
        aller(c, 'communication', id='nouvelle', concert=concert)
        page_saine(c, 'nouvelle publication')
        cases = c.js('Array.prototype.map.call(document.querySelectorAll(\'input[name="canaux[]"]\'), function(e){return e.value})')
        verifier(cases[:4] == ['instagram', 'facebook', 'youtube', 'linkedin'] and not c.js('!!document.querySelector(\'select[name="canal"]\')'), 'une publication nouvelle se prévoit sur un ou plusieurs réseaux : des cases à cocher (%s)' % ', '.join(cases))
        c.js('Array.prototype.forEach.call(document.querySelectorAll(\'input[name="canaux[]"]\'), function(e){ e.checked = ["instagram", "facebook", "linkedin"].indexOf(e.value) >= 0; });')
        remplir(c, {'titre': INTITULE, 'texte': DEPART, 'date_prevue': dans(5), 'heure_prevue': '10:00', 'adapter': False})
        portrait, paysage, story = (os.path.join(travail, n) for n in ('essai-portrait.png', 'essai-paysage.png', 'essai-story.png'))
        image_png(portrait, 1080, 1350); image_png(paysage, 1200, 630); image_png(story, 1080, 1920)
        deposer(c, '#fichiers-visuels', [portrait, paysage])
        envoyer(c, '#fiche button[type="submit"]:not([form])')
        page_saine(c, 'fiche de la publication, après sa création')
        lot = json.loads(php('echo json_encode(bd_lignes("SELECT id, canal, lot, texte, statut, prevue_le, (SELECT GROUP_CONCAT(concert_id) FROM communications_concerts x WHERE x.communication_id = k.id) AS concerts FROM communications k WHERE id > %d ORDER BY id"));' % avant['max']))
        ids = {x['canal']: int(x['id']) for x in lot}
        verifier('prévue sur 3 réseaux' in message(c) and [x['canal'] for x in lot] == ['instagram', 'facebook', 'linkedin'] and len({x['lot'] for x in lot}) == 1 and int(lot[0]['lot'] or 0) == ids.get('instagram')
                 and all(x['texte'] == DEPART and x['prevue_le'] == dans(5) + ' 10:00:00' and x['concerts'] == str(concert) and x['statut'] == 'a_preparer' for x in lot),
                 'une action par réseau, reliées entre elles, avec le même texte de départ, la même date et le même concert')
        principal = ids['instagram']
        verifier(visuels(ids['instagram']) == ['1080x1350'] and visuels(ids['facebook']) == ['1080x1350', '1200x630'] and visuels(ids['linkedin']) == ['1080x1350', '1200x630'],
                 'chaque visuel importé va aux réseaux dont il a le format (le portrait partout, le paysage sur Facebook et LinkedIn)')
        onglets = json.loads(c.js('JSON.stringify(Array.prototype.map.call(document.querySelectorAll(".lot__reseau"), function(a){return [a.textContent.trim().split(/\\s+/)[0], a.getAttribute("aria-current")]}))'))
        verifier([o[0] for o in onglets] == ['Instagram', 'Facebook', 'LinkedIn'] and onglets[0][1] == 'page' and not c.js('!!document.querySelector(\'#fiche select[name="canal"]\')'),
                 'la fiche montre les réseaux de la publication en onglets ; le réseau d\'une fiche ne se change plus')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM taches WHERE id > %d AND type = \'publication_redaction\'");' % avant['taches']) == '0', 'sans la case de l\'IA, aucun texte n\'est demandé')
        # ---- un réseau de plus, après coup
        c.js('document.querySelector("#lot-canal").value = "youtube"')
        envoyer(c, '.lot__ajout button[type="submit"]')
        page_saine(c, 'fiche du réseau ajouté')
        y = json.loads(php('echo json_encode(bd_ligne("SELECT id, lot, texte, prevue_le FROM communications WHERE id > %d AND canal = \'youtube\'"));' % avant['max']) or 'null')
        verifier('Réseau ajouté' in message(c) and bool(y) and int(y['lot'] or 0) == principal and y['texte'] == DEPART and c.js('document.querySelectorAll(".lot__reseau").length') == 4,
                 'un réseau s\'ajoute après coup : il reprend le texte, la date, les concerts')
        ids['youtube'] = int(y['id'])
        # ---- la date se reporte d'un réseau aux autres, à la demande
        aller(c, 'communication', id=principal)
        remplir(c, {'date_prevue': dans(9)})
        envoyer(c, '#fiche button[type="submit"]:not([form])')
        verifier(dates(principal).count(',') == 1, 'sans la case « Reporter », la date ne change que sur ce réseau')
        remplir(c, {'reporter': True})
        envoyer(c, '#fiche button[type="submit"]:not([form])')
        verifier('reportés sur 3 autres réseaux' in message(c) and dates(principal) == dans(9) + ' 10:00:00', 'avec la case, la date prévue est reportée sur les autres réseaux')
        # ---- un visuel importé depuis une fiche va aux réseaux dont il a le format
        aller(c, 'communication', id=ids['facebook'], ancre='#visuels')
        deposer(c, '#visuel-fichier', [story])
        envoyer(c, '#visuels form.visuel-ajout button[type="submit"]')
        verifier('Instagram' in message(c) and '1080x1920' in visuels(ids['instagram']) and '1080x1920' not in visuels(ids['facebook']), 'importée depuis la fiche Facebook, une story va au seul réseau qui l\'attend : Instagram')
        # ---- le gabarit : un visuel dessiné à chaque format attendu, puis joint
        aller(c, 'communication', id=principal, ancre='#gabarit')
        c.js('document.querySelector("#gabarit").open = true')
        for _ in range(60):
            if c.js('(document.querySelector("[data-gabarit-apercus]").getAttribute("data-dessine") || "0") !== "0"'):
                break
            c.attendre(0.3)
        c.attendre(0.5)
        g = json.loads(c.js('JSON.stringify((function(){ var t = document.querySelectorAll("[data-gabarit-apercus] canvas"), k = t[0], x = k.getContext("2d"), d = x.getImageData(0, Math.round(k.height * 0.45), k.width, Math.round(k.height * 0.5)).data, clairs = 0;'
                            ' for (var i = 0; i < d.length; i += 4) if (d[i] > 235 && d[i + 1] > 235 && d[i + 2] > 235) clairs++;'
                            ' return {formats: Array.prototype.map.call(t, function(z){return z.width + "x" + z.height}), clairs: clairs, titre: document.querySelector(\'[name="g_titre"]\').value, date: document.querySelector(\'[name="g_date"]\').value,'
                            ' lieu: document.querySelector(\'[name="g_lieu"]\').value, polices: document.fonts.check(\'italic 300 40px "Inria Serif"\') && document.fonts.check("600 20px Inter")}; })())'))
        verifier(g['formats'] == ['1080x1350', '1080x1080', '1080x1920', '1200x630', '1280x720'] and g['clairs'] > 500 and g['polices'], 'le gabarit dessine le visuel à chaque format attendu par les réseaux de la publication, dans les polices du site (%s)' % ', '.join(g['formats']))
        verifier(g['titre'] == TITRE and g['lieu'] == 'Salle d\'essai, Paris' and g['date'].endswith(str((jour + datetime.timedelta(days=12)).year)), 'ses textes viennent de la fiche du concert (« %s », « %s », « %s »)' % (g['date'], g['titre'], g['lieu']))
        n_avant = int(php('echo (int) bd_valeur("SELECT COUNT(*) FROM medias WHERE id > %d");' % avant['medias']))
        envoyer(c, '[data-gabarit-generer]')
        for _ in range(40):
            if int(php('echo (int) bd_valeur("SELECT COUNT(*) FROM medias WHERE id > %d");' % avant['medias'])) >= n_avant + 5 and c.js('document.readyState') == 'complete':
                break
            c.attendre(0.4)
        c.attendre(0.6)
        page_saine(c, 'fiche de la publication, après la génération')
        verifier('5 visuels joints' in message(c) and '1280x720' in visuels(ids['youtube']) and '1080x1080' in visuels(ids['instagram']) and '1280x720' not in visuels(ids['instagram']),
                 '« Générer et joindre » range les visuels dans la médiathèque et les joint aux réseaux dont ils ont le format')
        m = json.loads(php('echo json_encode(bd_ligne("SELECT mime, largeur, hauteur, taille FROM medias WHERE id > %d ORDER BY id DESC LIMIT 1"));' % avant['medias']))
        verifier(m['mime'] == 'image/jpeg' and int(m['taille']) > 8000, 'les visuels générés sont de vraies images JPEG (%s × %s, %d Ko)' % (m['largeur'], m['hauteur'], int(m['taille']) // 1024))
        # ---- le texte de chaque réseau, demandé à l'IA d'après le texte de départ (fausse API)
        if php('echo (int) (trim((string) (env_lire(RACINE . "/.env")["ANTHROPIC_API_KEY"] ?? "")) !== "");') == '1':
            print('  (une clé de l\'IA est réglée dans pupitre/.env : l\'adaptation par l\'IA ne tourne que sur une fausse API, elle est passée ici)')
        else:
            def port_libre():
                s = socket.socket(); s.bind(('127.0.0.1', 0)); p = s.getsockname()[1]; s.close(); return p
            web = port_libre()
            faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-services.py'), str(web), str(port_libre())], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            env = {**os.environ, 'ANTHROPIC_API_KEY': 'cle-essai', 'ANTHROPIC_URL': 'http://127.0.0.1:%d/anthropic/v1/messages' % web}
            for _ in range(60):
                try:
                    socket.create_connection(('127.0.0.1', web), timeout=0.5).close(); break
                except OSError:
                    time.sleep(0.25)
            r = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; foreach (bd_colonne("SELECT id FROM communications WHERE lot = %d ORDER BY id") as $id) tache_creer("publication_redaction", ["communication" => (int) $id]); taches_executer();'
                                ' echo json_encode(bd_lignes("SELECT canal, texte, COALESCE(proposition, \'\') AS proposition FROM communications WHERE lot = %d ORDER BY id"));' % (RACINE, principal, principal)], capture_output=True, text=True, env=env)
            p = json.loads(r.stdout or '[]')
            verifier(len(p) == 4 and all(x['texte'] == DEPART and x['proposition'].startswith(DEPART + ' (adapted for ') for x in p) and len({x['proposition'] for x in p}) == 4 and 'LinkedIn' in p[2]['proposition'],
                     'l\'IA adapte le texte de départ à chaque réseau : quatre propositions distinctes, le texte de chacun n\'est pas touché')
            aller(c, 'communication', id=ids['facebook'])
            page_saine(c, 'fiche d\'un réseau, avec sa proposition')
            verifier(c.js('document.querySelectorAll(".lot__reseau .puce--accent").length') == 4 and 'adapted for Facebook' in (c.js('document.querySelector("#texte").innerText') or ''),
                     'les onglets signalent les textes proposés ; la fiche de chaque réseau montre le sien')
            envoyer(c, 'button[form="f-adopter"]')
            verifier(php('echo (string) bd_valeur("SELECT texte FROM communications WHERE id = %d");' % ids['facebook']).endswith('(adapted for Facebook) #essai'), '« Reprendre ce texte » : le texte de Facebook devient celui que l\'IA a adapté pour Facebook')
        # ---- supprimer des réseaux : la publication continue, puis redevient une action seule
        php('communication_supprimer(%d); communication_supprimer(%d);' % (ids['youtube'], ids['linkedin']))
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM communications WHERE lot = %d");' % principal) == '2', 'un réseau supprimé quitte la publication, les autres restent reliés')
        php('communication_supprimer(%d);' % ids['facebook'])
        verifier(php('echo json_encode(bd_valeur("SELECT lot FROM communications WHERE id = %d"));' % principal) == 'null', 'restée sur un seul réseau, elle redevient une publication ordinaire')
    finally:
        if faux:
            faux.terminate()
        php('foreach (bd_colonne("SELECT id FROM communications WHERE id > %d") as $id) communication_supprimer((int) $id);'
            ' foreach (bd_colonne("SELECT id FROM medias WHERE id > %d") as $id) media_supprimer((int) $id);'
            ' bd_requete("DELETE FROM taches WHERE id > %d AND type = \'publication_redaction\'");'
            ' bd_requete("DELETE FROM appels_ia WHERE id > %d AND objet LIKE \'rédaction d\\\'une publication%%\'");' % (avant['max'], avant['medias'], avant['taches'], avant['appels']))
        if concert:
            php('concert_supprimer(%d); alertes_recalculer();' % concert)
        shutil.rmtree(travail, ignore_errors=True)
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM concerts WHERE titre_en = ?", ["%s"]) + (int) bd_valeur("SELECT COUNT(*) FROM communications WHERE id > %d") + (int) bd_valeur("SELECT COUNT(*) FROM medias WHERE id > %d");' % (TITRE, avant['max'], avant['medias'])) == '0',
                 'concert, publications et visuels d\'essai retirés')


def partie_infos(c):
    """Infos trouvées par l'IA : concert et album, sur une fausse API locale."""
    print('Infos trouvées par l\'IA : concerts et albums')
    import datetime, socket, time
    TITRE = 'Concert d\'essai des infos'
    ALBUM = '*Album d\'essai des infos*'
    LABEL = 'Label d\'essai'
    avant = json.loads(php('echo json_encode(["taches" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM taches"), "appels" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM appels_ia"), "annuaire" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM annuaire")]);'))
    concert = concert2 = disque = 0
    faux = None
    try:
        if php('echo (int) (trim((string) (env_lire(RACINE . "/.env")["ANTHROPIC_API_KEY"] ?? "")) !== "");') == '1':
            print('  (une clé de l\'IA est réglée dans pupitre/.env : la recherche d\'infos ne tourne que sur une fausse API, elle est passée ici)')
            return

        def port_libre():
            s = socket.socket(); s.bind(('127.0.0.1', 0)); p = s.getsockname()[1]; s.close(); return p
        web = port_libre()
        faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-services.py'), str(web), str(port_libre())], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        env = {**os.environ, 'ANTHROPIC_API_KEY': 'cle-essai', 'ANTHROPIC_URL': 'http://127.0.0.1:%d/anthropic/v1/messages' % web}

        def phpx(code):
            r = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
            if r.returncode != 0:
                raise SystemExit('php : ' + r.stderr.strip() + r.stdout.strip())
            return r.stdout.strip()
        for _ in range(60):
            try:
                socket.create_connection(('127.0.0.1', web), timeout=0.5).close(); break
            except OSError:
                time.sleep(0.25)
        date = (datetime.date.today() + datetime.timedelta(days=400)).isoformat()
        concert = int(php('[$id, $e] = concert_enregistrer(null, ["titre_en" => "%s", "ensemble_en" => "Ensemble d\'essai des infos", "reps" => [["date" => "%s", "heure" => ""]]]);'
                          ' if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); } echo $id;' % (TITRE, date)))
        m = json.loads(php('echo json_encode(infos_manques("concert", concert_lire(%d)));' % concert))
        verifier(sorted(m['champs']) == ['description', 'lien_billetterie', 'mentions', 'page_organisateur', 'pays', 'salle', 'ville'] and m['heures'] == [date] and m['programme'] and m['participants'],
                 'Pupitre sait ce qui manque à la fiche : %s' % ', '.join(sorted(m['champs'])))

        # ---- la recherche : seul ce qui manque, avec une source lue et une confiance suffisante, entre « proposé »
        r = json.loads(phpx('echo json_encode(objet_infos_chercher("concert", %d));' % concert))
        verifier(r[2] == '' and r[0] == 8, 'la recherche propose 8 informations (%s) : %s' % (r[0], r[2] or 'sans erreur'))
        props = json.loads(php('echo json_encode(bd_lignes("SELECT champ, cle, valeur, source, etat FROM propositions_ia WHERE objet = \'concert\' AND objet_id = %d ORDER BY id"));' % concert))
        champs = [p['champ'] for p in props]
        verifier(sorted(champs) == ['description', 'heure', 'lien_billetterie', 'participants', 'pays', 'programme', 'salle', 'ville'] and all(p['etat'] == 'propose' for p in props),
                 'ne sont proposés ni ce qui était déjà saisi (l\'orchestre), ni ce qui n\'a pas de source, ni ce dont la confiance est faible : %s' % ', '.join(sorted(champs)))
        par = {p['champ']: p for p in props}
        verifier(par['lien_billetterie']['valeur'] == 'https://billetterie.exemple.test/e/42' and par['salle']['source'] == 'https://exemple.test/evenement?id=42', 'les paramètres de suivi (utm_…) sont retirés des adresses')
        verifier(par['heure']['valeur'] == '20:30' and par['heure']['cle'] == date, 'une heure lue « 20h30 » est rangée en 20:30, rattachée à sa date')
        verifier('Pierre Bleuse' not in par['participants']['valeur'] and 'Soliste d\'essai' in par['participants']['valeur'], 'l\'artiste du site n\'est pas proposé comme participant : il dirige tous ses concerts')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM concerts WHERE id = %d AND salle_en = \'\' AND ville_en = \'\'");' % concert) == '1', 'rien n\'est écrit dans la fiche tant qu\'on n\'a pas repris')

        # ---- l'écran : la carte montre les propositions, on reprend ce qui est coché
        aller(c, 'concert', id=concert)
        page_saine(c, 'fiche d\'un concert avec des propositions de l\'IA')
        n_cases = c.js('document.querySelectorAll("#infos-ia input[name=\'prop[]\']").length')
        verifier(n_cases == 8 and c.js('Array.prototype.every.call(document.querySelectorAll("#infos-ia input[name=\'prop[]\']"), function(e){return e.checked})'), 'la carte « Infos trouvées par l\'IA » liste les 8 propositions, cochées, chacune avec sa page source')
        verifier(c.js('document.querySelectorAll("#infos-ia a[href^=\'https://exemple.test\']").length') == 8, 'chaque proposition porte le lien de la page lue')
        c.js('Array.prototype.forEach.call(document.querySelectorAll("#infos-ia input[name=\'prop[]\']"), function(e){ if (e.closest("li").innerText.indexOf("Pays") === 0 || e.closest("li").innerText.indexOf("Description") === 0) e.checked = false; })')
        envoyer(c, '#infos-ia button[value="infos_reprendre"]')
        page_saine(c, 'fiche après la reprise')
        verifier('6 informations reprises' in message(c), 'le bouton reprend ce qui est coché : %s' % message(c)[:90])
        f = json.loads(php('echo json_encode(bd_ligne("SELECT salle_en, ville_en, pays_en, lien_billetterie, description_en FROM concerts WHERE id = %d"));' % concert))
        verifier(f['salle_en'] == 'Salle d\'essai' and f['ville_en'] == 'Villeessai' and f['lien_billetterie'] == 'https://billetterie.exemple.test/e/42' and f['pays_en'] == '' and f['description_en'] in ('', None),
                 'salle, ville et billetterie sont dans la fiche ; le pays et la description, décochés, n\'y sont pas')
        rep = json.loads(php('echo json_encode(bd_ligne("SELECT heure FROM representations WHERE concert_id = %d"));' % concert))
        prog = json.loads(php('echo json_encode(bd_lignes("SELECT compositeur_en, oeuvre_en FROM programme WHERE concert_id = %d ORDER BY ordre"));' % concert))
        part = json.loads(php('echo json_encode(bd_lignes("SELECT nom, role_en FROM participants WHERE concert_id = %d"));' % concert))
        verifier(rep['heure'] == '20:30' and [p['oeuvre_en'] for p in prog] == ['La Mer', 'Daphnis et Chloé, suite n° 2'] and part == [{'nom': 'Soliste d\'essai', 'role_en': 'piano'}],
                 'l\'heure, le programme (dans l\'ordre) et le soliste sont reportés dans la fiche')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM propositions_ia WHERE objet = \'concert\' AND objet_id = %d AND etat = \'propose\'");' % concert) == '2', 'il reste deux propositions en attente : celles qu\'on n\'a pas reprises')
        envoyer(c, '#infos-ia button[value="infos_ecarter"]')
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM propositions_ia WHERE objet = \'concert\' AND objet_id = %d AND etat = \'ecartee\'");' % concert) == '2', '« Écarter » les met de côté')

        # ---- une proposition écartée ne revient pas ; ce qui est reparti dans la fiche ne se cherche plus
        r = json.loads(phpx('echo json_encode(objet_infos_chercher("concert", %d));' % concert))
        verifier(r[2] == '' and r[0] == 0 and php('echo (int) bd_valeur("SELECT COUNT(*) FROM propositions_ia WHERE objet = \'concert\' AND objet_id = %d AND etat = \'propose\'");' % concert) == '0',
                 'une nouvelle recherche ne repropose ni ce qui a été écarté, ni ce qui est repris')

        # ---- ce qui est saisi entre-temps n'est jamais écrasé
        concert2 = int(php('[$id, $e] = concert_enregistrer(null, ["titre_en" => "%s bis", "ensemble_en" => "Ensemble d\'essai des infos", "reps" => [["date" => "%s", "heure" => "19:00"]]]); echo $id;' % (TITRE, date)))
        phpx('echo json_encode(objet_infos_chercher("concert", %d));' % concert2)
        php('bd_modifier("concerts", ["salle_en" => "Salle saisie à la main"], ["id" => %d]);' % concert2)
        aller(c, 'concert', id=concert2)
        c.js('Array.prototype.forEach.call(document.querySelectorAll("#infos-ia input[name=\'prop[]\']"), function(e){ e.checked = e.closest("li").innerText.indexOf("Salle") === 0; })')
        envoyer(c, '#infos-ia button[value="infos_reprendre"]')
        verifier('renseigné depuis' in message(c) and php('echo (string) bd_valeur("SELECT salle_en FROM concerts WHERE id = %d");' % concert2) == 'Salle saisie à la main', 'une salle saisie entre-temps n\'est pas écrasée : %s' % message(c)[:90])

        # ---- un album
        disque = int(php('echo (int) objet_enregistrer("disques", null, ["cle" => cle_unique("disques", "album-essai-infos"), "titre" => "%s", "ensemble" => "Orchestre d\'essai des infos", "publie" => 0, "ordre" => 0], "disque", "essai");' % ALBUM))
        m = json.loads(php('echo json_encode(infos_manques("disque", disque_lire(%d)));' % disque))
        verifier('ensemble' not in m['champs'] and m['liens'] and {'maison', 'annee', 'descriptif', 'oeuvres'} <= set(m['champs']), 'Pupitre sait ce qui manque à l\'album : %s' % ', '.join(sorted(m['champs'])))
        r = json.loads(phpx('echo json_encode(objet_infos_chercher("disque", %d));' % disque))
        verifier(r[2] == '' and r[0] == 6, 'la recherche propose 6 informations pour l\'album (%s)' % r[0])
        aller(c, 'disque', id=disque)
        page_saine(c, 'fiche d\'un album avec des propositions de l\'IA')
        envoyer(c, '#infos-ia button[value="infos_reprendre"]')
        d = json.loads(php('echo json_encode(bd_ligne("SELECT d.annee, d.descriptif_en, d.oeuvres_en, d.maison_id, a.nom AS maison FROM disques d LEFT JOIN annuaire a ON a.id = d.maison_id WHERE d.id = %d"));' % disque))
        liens = json.loads(php('echo json_encode(bd_lignes("SELECT nature, plateforme, url FROM disques_liens WHERE disque_id = %d ORDER BY nature"));' % disque))
        verifier(d['annee'] == 2026 and d['maison'] == LABEL and d['oeuvres_en'] == 'Maurice Ravel : La Valse\nMaurice Ravel : Boléro' and d['descriptif_en'].startswith('A recording'), 'année, label (fiche créée dans l\'annuaire), œuvres et descriptif sont repris')
        verifier(sorted(liens, key=lambda l: l['nature']) == [{'nature': 'commande', 'plateforme': '', 'url': 'https://boutique.exemple.test/essai'}, {'nature': 'ecoute', 'plateforme': 'spotify', 'url': 'https://open.spotify.com/album/essai'}],
                 'les liens d\'écoute et de commande sont repris, la plateforme reconnue, le suivi retiré')
        # ---- la sortie d'un album est une date de l'agenda, à part de la liste des concerts
        verifier(php('echo count(agenda_representations(["type_sauf" => "disque"])) < count(agenda_representations());') == '1' or php('echo (int) bd_valeur("SELECT COUNT(*) FROM concerts WHERE type = \'disque\'");') == '0',
                 'la liste des concerts n\'affiche pas les sorties d\'album')
    finally:
        if faux:
            faux.terminate()
        for x in (concert, concert2):
            if x:
                php('concert_supprimer(%d);' % x)
        if disque:
            php('disque_supprimer(%d);' % disque)
        php('bd_requete("DELETE FROM propositions_ia WHERE objet IN (\'concert\', \'disque\') AND objet_id NOT IN (SELECT id FROM concerts) AND objet = \'concert\'");'
            ' bd_requete("DELETE FROM propositions_ia WHERE objet = \'disque\' AND objet_id NOT IN (SELECT id FROM disques)");'
            ' foreach (bd_colonne("SELECT id FROM annuaire WHERE id > %d AND nom LIKE ?", ["Label d%%essai"]) as $f) { bd_supprimer("annuaire_comptes", ["fiche_id" => $f]); bd_supprimer("annuaire", ["id" => $f]); }'
            ' bd_requete("DELETE FROM taches WHERE id > %d AND type = \'objet_infos\'");'
            ' bd_requete("DELETE FROM appels_ia WHERE id > %d AND objet LIKE \'recherche d%%infos%%\'");' % (avant['annuaire'], avant['taches'], avant['appels']))
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM concerts WHERE titre_en LIKE \'%%essai des infos%%\'") + (int) bd_valeur("SELECT COUNT(*) FROM disques WHERE titre LIKE \'%%essai des infos%%\'") + (int) bd_valeur("SELECT COUNT(*) FROM annuaire WHERE id > %d AND nom LIKE ?", ["Label d%%essai"]);' % avant['annuaire']) == '0',
                 'concerts, album, fiche de label et propositions d\'essai retirés')


def partie_modeles(c):
    """Modèles de publication et de lettre : prévoir d'un geste, visuels du modèle, composition d'une lettre."""
    print('Modèles de publication et de lettre')
    import datetime, shutil, socket, tempfile, time
    TITRE = 'Concert d\'essai des modèles'
    PASSE = 'Concert passé d\'essai des modèles'
    JOUR = datetime.date.today()
    dans = lambda n: (JOUR + datetime.timedelta(days=n)).isoformat()
    travail = tempfile.mkdtemp(prefix='modeles-essai-')
    avant = json.loads(php('echo json_encode(["max" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM communications"), "medias" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM medias"),'
                           ' "taches" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM taches"), "appels" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM appels_ia"),'
                           ' "modeles" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM modeles_publication"), "lettres" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM modeles_lettre"),'
                           ' "articles" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM articles"), "originaux" => bd_lignes("SELECT id, cle, fond_media_id, kicker FROM modeles_publication")]);'))
    futur = passe = 0
    faux = None
    try:
        def concert(titre, jours, statut, avec_programme=True):
            return int(php('[$id, $e] = concert_enregistrer(null, ["titre_en" => "%s", "ensemble_en" => "Orchestre d\'essai des modèles", "salle_en" => "Salle d\'essai", "ville_en" => "Villeessai", "pays_en" => "France",'
                           ' "reps" => [["date" => "%s", "heure" => "20:00"]]%s]); if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); }'
                           ' bd_requete("UPDATE representations SET statut = \'%s\' WHERE concert_id = ?", [$id]);'
                           ' bd_requete("UPDATE concerts SET publie = 1, publication = \'publie\' WHERE id = ?", [$id]); echo $id;'      # 07/12 : un concert naît « à valider » ; ici, il est publié
                           % (titre, dans(jours), ', "prog" => [["compositeur_en" => "Claude Debussy", "oeuvre_en" => "La Mer"]]' if avec_programme else '', statut)))
        futur = concert(TITRE, 20, 'annoncee')
        passe = concert(PASSE, -10, 'publiee')
        php('$a = bd_inserer("articles", ["cle" => cle_unique("articles", "essai-modeles"), "titre_en" => "Review of the essai concert", "publie" => 1, "date_article" => "%s"]);'
            ' bd_inserer("articles_citations", ["article_id" => $a, "texte" => "“A superb evening.”", "langue" => "en", "principale" => 1, "verifiee" => 1, "ordre" => 0]);'
            ' bd_inserer("articles_concerts", ["article_id" => $a, "concert_id" => %d]);' % (dans(-8), passe))
        ids = json.loads(php('echo json_encode(array_column(modeles_lister(), "id", "cle"));'))
        photo = php('echo (int) bd_valeur("SELECT id FROM medias WHERE type = \'image\' AND url_externe = \'\' AND mime <> \'image/svg+xml\' AND largeur >= 1500 ORDER BY id LIMIT 1");')
        if photo != '0':
            php('bd_modifier("modeles_publication", ["fond_media_id" => %s], ["id" => %d]);' % (photo, ids['annonce']))
        verifier(sorted(ids) == ['annonce', 'mois', 'retour'], 'trois modèles de publication sont livrés : Annonce de concert, Les concerts du mois, Retour sur un concert')

        # ---- l'écran des modèles : une vignette par modèle ; l'aperçu du visuel ; l'image de fond fournie
        aller(c, 'modeles')
        page_saine(c, 'écran des modèles de publication')
        verifier(c.js('document.querySelectorAll(".modele").length') >= 3, 'chaque modèle a sa vignette')
        aller(c, 'modeles', id=ids['annonce'])
        page_saine(c, 'fiche du modèle « Annonce de concert »')
        c.attendre(1.5)
        clairs = c.js('(function(){ var k = document.querySelector("[data-modele-apercu] canvas"), x = k.getContext("2d"), d = x.getImageData(0, Math.round(k.height * 0.68), k.width, Math.round(k.height * 0.24)).data, n = 0; for (var i = 0; i < d.length; i += 4) if (d[i] > 235 && d[i + 1] > 235 && d[i + 2] > 235) n++; return [k.width, k.height, n]; })()')
        verifier(clairs[0] == 1080 and clairs[1] == 1350 and clairs[2] > 400, 'l\'aperçu du modèle est dessiné (date, titre et lieu d\'exemple en blanc sur le fond)')
        fond = os.path.join(travail, 'fond-retour.png')
        image_png(fond, 1080, 1350)
        aller(c, 'modeles', id=ids['retour'])
        deposer(c, '#fond_fichier', [fond])
        remplir(c, {'fond_credit': '© Essai'})
        c.attendre(0.6)
        envoyer(c, '#modele .actions--bas button[type="submit"]')
        m = json.loads(php('echo json_encode(bd_ligne("SELECT m.fond_media_id, x.largeur, x.credit FROM modeles_publication m LEFT JOIN medias x ON x.id = m.fond_media_id WHERE m.id = %d"));' % ids['retour']))
        verifier('Modèle enregistré' in message(c) and m['fond_media_id'] and int(m['largeur']) == 1080 and m['credit'] == '© Essai', 'l\'image de fond fournie rejoint la médiathèque et devient celle du modèle (crédit gardé)')
        # un modèle neuf, puis supprimé
        aller(c, 'modeles', id='nouveau')
        remplir(c, {'nom': 'Modèle d\'essai', 'disposition': 'retour'})
        envoyer(c, '#modele .actions--bas button[type="submit"]')
        verifier('Modèle créé' in message(c), 'un modèle se crée : %s' % message(c)[:60])
        neuf = int(php('echo (int) bd_valeur("SELECT id FROM modeles_publication WHERE nom = \'Modèle d\\\'essai\'");'))
        envoyer(c, 'form button.bouton--danger')
        verifier('Modèle supprimé' in message(c) and php('echo (int) bd_valeur("SELECT COUNT(*) FROM modeles_publication WHERE id = %d");' % neuf) == '0', 'un modèle sans emploi se supprime')

        # ---- « Prévoir une action » depuis un concert : une publication par réseau, du modèle qui convient, avec son texte et ses visuels
        aller(c, 'concert', id=futur)
        page_saine(c, 'fiche d\'un concert à venir')
        verifier(c.js('!!document.querySelector("#communication form[action*=\'prevoir\'] button")'), '« Prévoir une action » est un envoi : rien ne se crée par un simple lien')
        envoyer(c, '#communication form[action*="prevoir"] button[type="submit"]')
        page_saine(c, 'fiche de la publication prévue')
        lot = json.loads(php('echo json_encode(bd_lignes("SELECT id, canal, lot, modele_id, titre, texte, prevue_le, visuels_le, (SELECT GROUP_CONCAT(concert_id) FROM communications_concerts x WHERE x.communication_id = k.id) AS concerts FROM communications k WHERE id > %d ORDER BY id"));' % avant['max']))
        ids_a = {x['canal']: int(x['id']) for x in lot}
        verifier([x['canal'] for x in lot] == ['instagram', 'facebook'] and len({x['lot'] for x in lot}) == 1 and all(int(x['modele_id']) == ids['annonce'] and x['concerts'] == str(futur) for x in lot),
                 '« Prévoir » crée une publication par réseau, reliées, avec le modèle « Annonce de concert » et le concert')
        verifier(lot[0]['titre'] == 'Annonce · ' + TITRE and lot[0]['prevue_le'] == dans(6) + ' 10:00:00', 'titre et date viennent du modèle : « Annonce · … », quatorze jours avant le concert (%s)' % lot[0]['prevue_le'])
        verifier('La Mer' in lot[0]['texte'] and TITRE in lot[0]['texte'] and 'Tickets' not in lot[0]['texte'] and 'Salle d\'essai, Villeessai' in lot[0]['texte'],
                 'sans IA, le texte du modèle est posé, rempli d\'après la fiche (une ligne sans valeur, « Tickets: », disparaît)')
        # une fiche dont les visuels du modèle n'ont pas encore été générés les génère d'elle-même : le HTML que le serveur envoie le dit (avant tout script)
        neuve = int(php('[$id, $e] = communication_enregistrer(null, ["canal" => "instagram", "titre" => "Essai auto", "texte" => "x", "statut" => "a_preparer", "concerts" => [%d], "modele_id" => %d]); echo $id;' % (futur, ids['annonce'])))
        html_fiche = c.js('fetch("index.php?page=communication&id=%d", {credentials: "same-origin"}).then(function(r){ return r.text(); }).then(function(t){ return JSON.stringify([t.indexOf("data-auto") >= 0, /<details class="gabarit" id="gabarit" open/.test(t)]); })' % neuve)
        verifier(json.loads(html_fiche) == [True, True], 'la fiche d\'une publication dont les visuels du modèle manquent ouvre le gabarit et le lance d\'elle-même (data-auto)')
        php('communication_supprimer(%d);' % neuve)
        for _ in range(80):
            if int(php('echo (int) bd_valeur("SELECT COUNT(*) FROM medias_usages WHERE objet = \'communications\' AND objet_id = ?", ["%d"]);' % ids_a['instagram'])) >= 3:
                break
            c.attendre(0.4)
        c.attendre(1.0)
        def formats(action):
            return sorted(json.loads(php('echo json_encode(bd_colonne("SELECT CONCAT(m.largeur, \'x\', m.hauteur) FROM medias_usages u JOIN medias m ON m.id = u.media_id WHERE u.objet = \'communications\' AND u.objet_id = ?", ["%d"]));' % action)))
        verifier(formats(ids_a['instagram']) == ['1080x1080', '1080x1350', '1080x1920'] and formats(ids_a['facebook']) == ['1080x1350', '1200x630'],
                 'les visuels sont générés à chaque format, et joints aux réseaux dont ils ont le format (Instagram : portrait, carré, story ; Facebook : portrait, 1200 × 630)')
        verifier(php('echo (int) (bd_valeur("SELECT visuels_le FROM communications WHERE id = %d") !== null);' % ids_a['instagram']) == '1' and php('echo (int) (bd_valeur("SELECT visuels_le FROM communications WHERE id = %d") !== null);' % ids_a['facebook']) == '1',
                 'l\'envoi marque la génération faite, sur toutes les fiches de la publication')
        n_avant = int(php('echo (int) bd_valeur("SELECT COUNT(*) FROM medias WHERE id > %d");' % avant['medias']))
        aller(c, 'communication', id=ids_a['instagram'])
        c.attendre(2.5)
        verifier(not c.js('!!document.querySelector("[data-auto]")') and int(php('echo (int) bd_valeur("SELECT COUNT(*) FROM medias WHERE id > %d");' % avant['medias'])) == n_avant, 'rouverte, la fiche ne régénère rien : les visuels du modèle ne sont générés qu\'une fois')
        taille = int(php('echo (int) bd_valeur("SELECT MAX(taille) FROM medias WHERE id > %d AND mime = \'image/jpeg\'");' % avant['medias']))
        if photo != '0':
            verifier(taille > 60000, 'le visuel porte l\'image de fond du modèle (%d Ko : un fond uni ne pèserait presque rien)' % (taille // 1024))

        # ---- le formulaire d'une publication neuve : le modèle propose titre, date, concerts et réseaux
        aller(c, 'communication', id='nouvelle', concert=futur)
        page_saine(c, 'nouvelle publication depuis un concert')
        s = json.loads(c.js('JSON.stringify({modele: document.querySelector("#m-modele").value, titre: document.querySelector("[name=titre]").value, coches: Array.prototype.filter.call(document.querySelectorAll("input[name=\'canaux[]\']"), function(e){return e.checked}).map(function(e){return e.value}), cache: (document.querySelector("input[name=modele_id]") || {}).value, concert: document.querySelector("input[name=\'concerts[]\'][value=\'%d\']").checked})' % futur))
        verifier(s['modele'] == 'annonce' and s['titre'] == 'Annonce · ' + TITRE and s['cache'] == str(ids['annonce']) and s['concert'] and 'instagram' in s['coches'], 'sans choix, le modèle qui convient à la date du concert est proposé, avec son titre, ses réseaux et le concert coché')
        aller(c, 'communication', id='nouvelle', concert=futur, modele='libre')
        verifier(c.js('document.querySelector("#m-modele").value') == 'libre' and c.js('document.querySelector("[name=titre]").value') == '' and not c.js('!!document.querySelector("input[name=modele_id]")'), '« Publication libre » : rien n\'est proposé, aucun modèle ne s\'attache')
        mois = dans(20)[:7]
        aller(c, 'communication', id='nouvelle', modele='mois', mois=mois)
        page_saine(c, 'nouvelle publication : les concerts du mois')
        verifier(c.js('!!document.querySelector("select[name=mois]")') and c.js('document.querySelector("input[name=\'concerts[]\'][value=\'%d\']").checked' % futur) and c.js('document.querySelector("input[name=periode]").value') == mois,
                 '« Les concerts du mois » demande le mois, et coche les concerts annoncés de ce mois')

        # ---- l'IA, sur une fausse API : le modèle atteint la consigne ; les extraits de presse vérifiés sont fournis pour un retour
        def phpx_env():
            def port_libre():
                s = socket.socket(); s.bind(('127.0.0.1', 0)); p = s.getsockname()[1]; s.close(); return p
            web = port_libre()
            f = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-services.py'), str(web), str(port_libre())], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            for _ in range(60):
                try:
                    socket.create_connection(('127.0.0.1', web), timeout=0.5).close(); break
                except OSError:
                    time.sleep(0.25)
            return f, {**os.environ, 'ANTHROPIC_API_KEY': 'cle-essai', 'ANTHROPIC_URL': 'http://127.0.0.1:%d/anthropic/v1/messages' % web}
        if php('echo (int) (trim((string) (env_lire(RACINE . "/.env")["ANTHROPIC_API_KEY"] ?? "")) !== "");') == '1':
            print('  (une clé de l\'IA est réglée dans pupitre/.env : la rédaction par l\'IA ne tourne que sur une fausse API, elle est passée ici)')
        else:
            faux, env = phpx_env()

            def phpx(code):
                r = subprocess.run([PHP, '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
                if r.returncode != 0:
                    raise SystemExit('php : ' + r.stderr.strip() + r.stdout.strip())
                return r.stdout.strip()
            # 1.14 : une seule annonce par concert : la seconde demande rend celle qui existe, sans rien créer
            r = json.loads(phpx('echo json_encode(communications_prevoir(["concert" => %d]));' % futur))
            verifier(len(r) == 4 and r[3] is True and sorted(int(i) for i in r[0]) == sorted(ids_a.values()) and r[1] == [], '« Prévoir » l\'annonce d\'un concert qui l\'a déjà rend celle qui existe : rien n\'est créé en double')
            php('foreach (concert_annonces(%d) as $i) communication_supprimer($i);' % futur)
            r = json.loads(phpx('echo json_encode(communications_prevoir(["concert" => %d]));' % futur))
            phpx('taches_executer();')
            props = json.loads(php('echo json_encode(bd_colonne("SELECT proposition FROM communications WHERE id IN (%s) ORDER BY id"));' % ','.join(str(i) for i in r[0])))
            verifier(r[2] == '' and len(r[1]) == 2 and all(TITRE in p and '[modèle : Annonce de concert]' in p for p in props), 'avec l\'IA, « Prévoir » demande un texte par réseau, et la consigne du modèle « Annonce de concert » arrive à l\'IA')
            r = json.loads(phpx('echo json_encode(communications_prevoir(["concert" => %d]));' % passe))
            phpx('taches_executer();')
            retour = [int(i) for i in r[0]]
            props = json.loads(php('echo json_encode(bd_lignes("SELECT titre, proposition, prevue_le FROM communications WHERE id IN (%s) ORDER BY id"));' % ','.join(str(i) for i in retour)))
            verifier(r[2] == '' and all(p['titre'] == 'Retour sur ' + PASSE and '[modèle : Retour sur un concert]' in p['proposition'] and '[presse]' in p['proposition'] for p in props) and props[0]['prevue_le'] == dans(1) + ' 10:00:00',
                     'un concert passé reçoit « Retour sur… » : l\'extrait de presse vérifié est fourni à l\'IA, la date est celle de demain (%s)' % props[0]['prevue_le'])
            r = json.loads(phpx('echo json_encode(communications_prevoir(["modele" => "mois", "mois" => "%s"]));' % mois))
            phpx('taches_executer();')
            du_mois = [int(i) for i in r[0]]
            props = json.loads(php('echo json_encode(bd_lignes("SELECT proposition, periode, (SELECT COUNT(*) FROM communications_concerts x WHERE x.communication_id = k.id AND x.concert_id = %d) AS notre FROM communications k WHERE id IN (%s) ORDER BY id"));' % (futur, ','.join(str(i) for i in du_mois))))
            verifier(all('[modèle : Les concerts du mois]' in p['proposition'] and p['periode'] == mois and int(p['notre']) == 1 for p in props), '« Les concerts du mois » rattache les concerts annoncés du mois, mémorise le mois, et l\'IA reçoit le modèle')
            v = json.loads(phpx('echo json_encode(communications_prevoir(["modele" => "mois", "mois" => "2099-01"]));'))
            verifier(v[0] == [] and 'Aucun concert annoncé' in v[2], 'un mois sans concert annoncé : rien n\'est créé, la raison est dite')
            # ---- le visuel selon la disposition : un retour porte sa ligne, sa date passée et son extrait ; un mois, ses lignes
            php('bd_requete("UPDATE communications SET visuels_le = NOW() WHERE id > %d");' % avant['max'])
            aller(c, 'communication', id=retour[0])
            page_saine(c, 'fiche d\'un retour sur concert')
            g = json.loads(c.js('JSON.stringify({dispo: document.querySelector("form[data-gabarit]").getAttribute("data-disposition"), kicker: document.querySelector("[name=g_kicker]").value, titre: document.querySelector("[name=g_titre]").value, date: document.querySelector("[name=g_date]").value, citation: document.querySelector("[name=g_citation]").value})'))
            verifier(g['dispo'] == 'retour' and g['kicker'] == 'Looking back at' and g['titre'] == PASSE and g['date'] != '' and 'A superb evening' in g['citation'], 'le gabarit d\'un retour : « Looking back at », le titre, la date passée, l\'extrait de presse vérifié')
            aller(c, 'communication', id=du_mois[0])
            page_saine(c, 'fiche des concerts du mois')
            g = json.loads(c.js('JSON.stringify({dispo: document.querySelector("form[data-gabarit]").getAttribute("data-disposition"), lignes: document.querySelector("[name=g_lignes]").value, titre: document.querySelector("[name=g_titre]").value})'))
            verifier(g['dispo'] == 'mois' and TITRE in g['lignes'] and 'Villeessai' in g['lignes'] and g['titre'][-4:] == mois[:4], 'le gabarit des concerts du mois : une ligne « date | titre | lieu » par concert annoncé, et le mois en titre')
            c.js('document.querySelector("#gabarit").open = true')
            dessine = None
            for _ in range(40):
                c.attendre(0.3)
                dessine = c.js('document.querySelector("[data-gabarit-apercus]").getAttribute("data-dessine")')
                if dessine not in (None, '0'):
                    break
            verifier(dessine not in (None, '0'), 'le visuel du mois se dessine, une fois le volet ouvert (%s formats)' % dessine)

        # ---- une lettre : charger sa mise en page, ses zones actives, sa composition
        aller(c, 'modeles_lettre')
        page_saine(c, 'écran des modèles de lettre')
        verifier('Lettre de départ' in c.js('document.querySelector("main").innerText'), 'la mise en page de départ est livrée')
        html = os.path.join(travail, 'lettre-essai.html')
        with open(html, 'w', encoding='utf-8') as f:
            f.write('<html><body><h1>{{objet}}</h1><script>alert(1)</script><div onclick="x()">{{zone:edito}}</div>\n<!-- si:concerts --><ul><!-- zone:concerts --><li>{{item.date}} — {{item.titre}} ({{item.lieu}})<!-- si-item:billetterie --> <a href="{{item.billetterie}}">Tickets</a><!-- /si-item --></li><!-- /zone --></ul><!-- /si -->\n'
                    '<p>{{zone:mot_du_mois}}</p><img src="logo.png"><a href="[[UNSUB_LINK_EN]]">x</a> {{var:prenom:""}}</body></html>')
        aller(c, 'modeles_lettre', id='nouveau')
        remplir(c, {'nom': 'Lettre d\'essai des modèles', 'nature': 'mois'})
        deposer(c, '#html_fichier', [html])
        envoyer(c, '#modele-lettre .actions--bas button[type="submit"]')
        page_saine(c, 'fiche du modèle de lettre chargé')
        ml = json.loads(php('echo json_encode(bd_ligne("SELECT id, html, fichier FROM modeles_lettre WHERE nom = \'Lettre d\\\'essai des modèles\'"));'))
        verifier('Modèle chargé' in message(c) and '3 zones actives' in message(c) and ml['fichier'] == 'lettre-essai.html', 'le fichier HTML est chargé : %s' % message(c)[:70])
        verifier('<script' not in ml['html'] and 'onclick' not in ml['html'] and '{{var:prenom:""}}' in ml['html'], 'les scripts et les gestionnaires d\'événements sont retirés, les marques de l\'outil d\'envoi gardées')
        zones = c.js('Array.prototype.map.call(document.querySelectorAll("#zones .items code"), function(e){return e.textContent}).join(",")')
        verifier(zones == 'edito,concerts,mot_du_mois' or sorted(zones.split(',')) == ['concerts', 'edito', 'mot_du_mois'], 'Pupitre reconnaît les zones : %s (la dernière est une zone libre)' % zones)
        verifier('adresse complète' in c.js('document.querySelector("#zones").innerText'), 'une image sans adresse complète est signalée')
        lettre = int(php('[$id, $e] = communication_enregistrer(null, ["canal" => "lettre", "titre" => "Lettre d\'essai", "texte" => "Hello **world**", "statut" => "a_preparer", "date_prevue" => "%s", "concerts" => [%d], "modele_lettre_id" => %d]); if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); } echo $id;' % (dans(3), futur, ml['id'])))
        aller(c, 'communication', id=lettre)
        page_saine(c, 'fiche d\'une lettre composée')
        verifier(c.js('!!document.querySelector("#mise-en-page iframe.lettre-apercu")') and c.js('!!document.querySelector("textarea[name=\'zone_libre[mot_du_mois]\']")'), 'la fiche montre l\'aperçu de la lettre, et un champ pour la zone libre')
        remplir(c, {'zone_libre[mot_du_mois]': 'A *free* word.'})
        envoyer(c, '#mise-en-page form.composition button[type="submit"]')
        verifier('Composition enregistrée' in message(c), 'la composition s\'enregistre')
        rendu = php('$a = communication_lire(%d); echo lettre_rendre(modele_lettre_lire(%d), $a);' % (lettre, ml['id']))
        esc = lambda x: x.replace('&', '&amp;').replace("'", '&#039;')
        verifier(esc('<h1>Lettre d\'essai</h1>') in rendu and '<strong>world</strong>' in rendu and 'A <em>free</em> word.' in rendu and esc(TITRE) in rendu and 'Villeessai' in rendu and '{{' not in rendu.replace('{{var:prenom:""}}', '') and '[[UNSUB_LINK_EN]]' in rendu and 'Tickets' not in rendu,
                 'la lettre est rendue : objet, édito (gras), zone libre (italique), concerts du mois ; « Tickets » absent faute de billetterie ; les marques de l\'outil d\'envoi intactes')
        c.js('document.querySelector("#mise-en-page form.composition input[name^=\'zone_gardes[concerts]\']").checked = false')
        envoyer(c, '#mise-en-page form.composition button[type="submit"]')
        rendu = php('$a = communication_lire(%d); echo lettre_rendre(modele_lettre_lire(%d), $a);' % (lettre, ml['id']))
        verifier('<li>' not in rendu and esc(TITRE) not in rendu and '<ul>' not in rendu, 'un concert décoché est écarté de la lettre ; sans plus aucun concert, la rubrique disparaît')
        h = json.loads(c.js('fetch("lettre-apercu.php?id=%d&vue=source", {credentials: "same-origin"}).then(function(r){ return r.text().then(function(t){ return JSON.stringify([r.status, r.headers.get("x-frame-options"), r.headers.get("content-security-policy"), t.indexOf("<strong>world") >= 0]); }); })' % lettre))
        verifier(h[0] == 200 and h[1] == 'SAMEORIGIN' and 'sandbox' in h[2] and h[3], 'l\'aperçu est servi dans un cadre isolé (sandbox, sans script), le HTML se copie')
        aller(c, 'modeles_lettre', id=ml['id'])
        envoyer(c, 'form button.bouton--danger')
        verifier('sert à 1 lettre' in message(c) and php('echo (int) bd_valeur("SELECT COUNT(*) FROM modeles_lettre WHERE id = %d");' % ml['id']) == '1', 'un modèle qui sert à une lettre ne se supprime pas : on le désactive')
    finally:
        if faux:
            faux.terminate()
        php('foreach (bd_colonne("SELECT id FROM communications WHERE id > %d") as $id) communication_supprimer((int) $id);'
            ' foreach (bd_colonne("SELECT id FROM medias WHERE id > %d") as $id) media_supprimer((int) $id);'
            ' bd_requete("DELETE FROM taches WHERE id > %d AND type = \'publication_redaction\'");'
            ' bd_requete("DELETE FROM appels_ia WHERE id > %d AND objet LIKE \'rédaction d%%\'");'
            ' bd_requete("DELETE FROM modeles_publication WHERE id > %d"); bd_requete("DELETE FROM modeles_lettre WHERE id > %d");'
            ' foreach (bd_colonne("SELECT id FROM articles WHERE id > %d") as $a) article_supprimer((int) $a);' % (avant['max'], avant['medias'], avant['taches'], avant['appels'], avant['modeles'], avant['lettres'], avant['articles']))
        for o in avant['originaux']:
            php('bd_modifier("modeles_publication", ["fond_media_id" => %s, "kicker" => "%s"], ["id" => %d]);' % ('null' if not o['fond_media_id'] else o['fond_media_id'], o['kicker'].replace('"', ''), int(o['id'])))
        for x in (futur, passe):
            if x:
                php('concert_supprimer(%d);' % x)
        php('alertes_recalculer();')
        shutil.rmtree(travail, ignore_errors=True)
        verifier(php('echo (int) bd_valeur("SELECT COUNT(*) FROM concerts WHERE titre_en LIKE \'%%essai des modèles%%\'") + (int) bd_valeur("SELECT COUNT(*) FROM communications WHERE id > %d") + (int) bd_valeur("SELECT COUNT(*) FROM modeles_publication WHERE id > %d") + (int) bd_valeur("SELECT COUNT(*) FROM modeles_lettre WHERE id > %d");' % (avant['max'], avant['modeles'], avant['lettres'])) == '0',
                 'concerts, publications, visuels, modèles et lettres d\'essai retirés ; les trois modèles livrés sont remis comme avant')


def partie_controle(c):
    """Le contrôle de la parution d'une publication, à l'écran : la carte « Contrôle de la parution », « Contrôler maintenant », les verdicts
    (en attente, KO, retrouvée), la date de publication remplie toute seule, l'alerte « Publication KO ». Sur un faux Metricool
    (tests/faux-metricool.py) et un second serveur web réglé pour lui : jamais sur le vrai."""
    global P
    import base64, datetime, shutil, socket, tempfile, time
    from zoneinfo import ZoneInfo
    print('Le contrôle de la parution, à l\'écran')
    reglees = php('$e = env_lire(RACINE . "/.env"); echo implode(",", array_keys(array_filter(array_intersect_key($e, array_flip(["METRICOOL_JETON", "METRICOOL_UTILISATEUR", "METRICOOL_URL"])), "strlen")));')
    if reglees:
        print('  (%s réglé dans pupitre/.env : cette partie ne tourne que sur un faux Metricool, elle est passée pour ne toucher à rien de réel)' % reglees)
        return
    if php('echo (int) bd_colonne_existe("communications", "controle");') != '1':
        print('  (la migration « contrôle des publications » n\'est pas passée : partie passée)')
        return
    PARIS = ZoneInfo('Europe/Paris')
    maintenant = lambda: datetime.datetime.now(PARIS).replace(microsecond=0)
    local = lambda dt: dt.astimezone(PARIS).strftime('%Y-%m-%d %H:%M:%S')
    pj = lambda v: 'json_decode(base64_decode("%s"), true)' % base64.b64encode(json.dumps(v, ensure_ascii=False).encode()).decode()
    TEXTE = 'Tonight we play Ravel and Debussy in Madrid with the Orquesta Nacional de España. Tickets at the link in bio.'
    TITRE = '[essai] Contrôle de la parution'
    LIEN = 'https://www.instagram.com/p/essai-controle/'
    travail = tempfile.mkdtemp(prefix='controle-ecran-')
    fichier_etat = os.path.join(travail, 'etat.json')

    def etat(**kw):
        e = {'marque': '111', 'programmes': [], 'comptes': {'instagram': [], 'facebook': [], 'linkedin': []}, 'reels': {}, 'codes': {}}
        e.update(kw)
        with open(fichier_etat, 'w', encoding='utf-8') as f:
            json.dump(e, f, ensure_ascii=False)

    def port_libre():
        t = socket.socket(); t.bind(('127.0.0.1', 0)); p = t.getsockname()[1]; t.close(); return p

    def attendre_port(p):
        for _ in range(80):
            try:
                socket.create_connection(('127.0.0.1', p), timeout=0.5).close(); return
            except OSError:
                time.sleep(0.25)
        raise SystemExit('Le service d\'essai ne démarre pas (port %d).' % p)

    base = json.loads(php('echo json_encode(["actions" => bd_lignes("SELECT id, prevue_le FROM communications"), "max" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM communications"), '
                          '"reglages" => array_intersect_key(reglages_tous(), array_flip(["metricool_marque_reelle", "metricool_marque_reelle_nom", "metricool_mode", "controle_erreur", "controle_erreur_le"])), '
                          '"taches" => (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM taches")], JSON_UNESCAPED_UNICODE);'))
    faux = serveur = None
    ancien_p = P
    try:
        # les actions qui existent déjà sortent du champ du contrôle (leur date prévue est mise de côté, puis remise)
        php('bd_requete("UPDATE communications SET prevue_le = NULL WHERE id <= %d"); reglage_ecrire("metricool_marque_reelle", "111"); reglage_ecrire("metricool_marque_reelle_nom", "Artiste d\'essai"); '
            'reglage_ecrire("metricool_mode", "reel"); reglage_ecrire("controle_erreur", ""); reglage_ecrire("controle_erreur_le", "");' % base['max'])
        etat()
        pf, pw = port_libre(), port_libre()
        faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-metricool.py'), str(pf), fichier_etat], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        attendre_port(pf)
        env = {**os.environ, 'METRICOOL_JETON': 'jeton-essai', 'METRICOOL_UTILISATEUR': '42', 'METRICOOL_URL': 'http://127.0.0.1:%d/metricool' % pf}
        serveur = subprocess.Popen([PHP, '-S', '127.0.0.1:%d' % pw], cwd=RACINE, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        attendre_port(pw)
        for _ in range(40):                      # la première page d'un serveur tout neuf est lente : on la sert avant d'y envoyer le navigateur
            try:
                urllib.request.urlopen('http://127.0.0.1:%d/pupitre/connexion.php' % pw, timeout=30).read()
                break
            except OSError:
                time.sleep(0.5)

        # une publication Instagram programmée, dont l'heure prévue est passée depuis 30 minutes
        prevue = maintenant() - datetime.timedelta(minutes=30)
        champs = {'canal': 'instagram', 'titre': TITRE, 'texte': TEXTE, 'statut': 'programmee', 'date_prevue': prevue.strftime('%Y-%m-%d'), 'heure_prevue': prevue.strftime('%H:%M'), 'concerts': []}
        pub = int(php('[$id, $e] = communication_enregistrer(null, %s); if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); } bd_modifier("communications", ["prevue_le" => %s], ["id" => $id]); echo $id;' % (pj(champs), pj(local(prevue)))))

        # --- Metricool non relié (le serveur de l'essai ordinaire) : la carte le dit, sans bouton
        aller(c, 'communication', id=pub)
        page_saine(c, 'fiche d\'une publication programmée, Metricool non relié')
        carte = c.js('(document.querySelector("#controle") || {}).innerText') or ''
        verifier('Contrôle de la parution' in carte and 'Non contrôlée' in carte and 'pas relié' in carte, 'Metricool non relié : « Non contrôlée », et la raison (%s)' % carte.replace('\n', ' ')[:110])
        verifier(not c.js('!!document.querySelector("#controle button[form=\\"f-controler\\"]")'), 'Metricool non relié : pas de bouton « Contrôler maintenant »')

        # --- Metricool relié : un second serveur web, réglé pour le faux Metricool
        P = 'http://127.0.0.1:%d/pupitre/' % pw
        with Chrome(taille=(1440, 900), port=port_libre()) as c2:          # un second navigateur : son propre port de pilotage, sa propre session
            c2.erreurs = []
            connecter(c2, 'pilote')
            aller(c2, 'communication', id=pub)
            page_saine(c2, 'fiche d\'une publication programmée, Metricool relié')
            carte = c2.js('(document.querySelector("#controle") || {}).innerText') or ''
            verifier('Contrôle en attente' in carte and 'Contrôler maintenant' in carte, 'Metricool relié : « Contrôle en attente » et le bouton « Contrôler maintenant » (%s)' % carte.replace('\n', ' ')[:110])
            # 1. rien sur Metricool, l'heure est passée depuis 30 minutes : en attente de parution
            envoyer(c2, '#controle button[form="f-controler"]')
            page_saine(c2, 'après « Contrôler maintenant » (en attente)')
            carte = c2.js('(document.querySelector("#controle") || {}).innerText') or ''
            verifier('En attente de parution' in carte and bool(message(c2)), '30 minutes après l\'heure prévue, sans rien sur Metricool : « En attente de parution » (%s)' % message(c2)[:80])
            # 2. deux heures après l'heure prévue, toujours rien : KO, avec une alerte prioritaire
            prevue = maintenant() - datetime.timedelta(minutes=130)
            php('bd_modifier("communications", ["prevue_le" => %s], ["id" => %d]);' % (pj(local(prevue)), pub))
            aller(c2, 'communication', id=pub)
            envoyer(c2, '#controle button[form="f-controler"]')
            carte = c2.js('(document.querySelector("#controle") || {}).innerText') or ''
            verifier('Non retrouvée sur Instagram' in carte and bool(c2.js('!!document.querySelector("#controle .puce--erreur")')) and bool(c2.js('!!document.querySelector(".message--erreur")')),
                     'rien après 2 h : « Non retrouvée sur Instagram », puce rouge, message d\'erreur (%s)' % carte.replace('\n', ' ')[:100])
            alerte = json.loads(php('alertes_recalculer(); echo json_encode(bd_ligne("SELECT niveau, message FROM alertes WHERE type = \'parution\' AND message LIKE ? ORDER BY id DESC LIMIT 1", ["%%" . %s . "%%"]) ?: null, JSON_UNESCAPED_UNICODE);' % pj(TITRE)) or 'null')
            verifier(bool(alerte) and alerte['niveau'] == 'prioritaire' and 'Publication KO' in alerte['message'], 'l\'alerte prioritaire « Publication KO » est levée (%s)' % (alerte or {}).get('message', '')[:90])
            aller(c2, 'notifications', niveau='prioritaire')
            verifier(TITRE in (c2.js('document.querySelector("main").innerText') or ''), 'elle est dans le centre de notifications')
            # 3. la publication est maintenant sur Metricool, à l'heure prévue : retrouvée, et Pupitre remplit la date de publication
            etat(programmes=[{'id': 9001, 'publicationDate': {'dateTime': (prevue + datetime.timedelta(minutes=2)).strftime('%Y-%m-%dT%H:%M:%S'), 'timezone': 'Europe/Paris'}, 'text': TEXTE, 'draft': False, 'autoPublish': True,
                              'providers': [{'network': 'instagram', 'id': 'prov-9001', 'status': 'PUBLISHED', 'publicUrl': LIEN, 'detailedStatus': ''}]}])
            aller(c2, 'communication', id=pub)
            envoyer(c2, '#controle button[form="f-controler"]')
            page_saine(c2, 'après « Contrôler maintenant » (retrouvée)')
            carte = c2.js('(document.querySelector("#controle") || {}).innerText') or ''
            champs_vus = json.loads(c2.js('JSON.stringify({statut: document.querySelector("[name=statut]").value, date: document.querySelector("[name=date_publiee]").value, lien: document.querySelector("[name=lien]").value})'))
            verifier('Retrouvée sur Instagram' in carte and bool(c2.js('!!document.querySelector("#controle .puce--ok")')), 'la publication est retrouvée sur Metricool : « Retrouvée sur Instagram », puce verte (%s)' % carte.replace('\n', ' ')[:100])
            verifier(champs_vus['statut'] == 'publiee' and champs_vus['date'] == (prevue + datetime.timedelta(minutes=2)).strftime('%Y-%m-%d') and champs_vus['lien'] == LIEN,
                     'Pupitre a rempli tout seul le statut « Publiée », la date de publication et l\'adresse : %s' % champs_vus)
            reste = php('alertes_recalculer(); echo (int) bd_valeur("SELECT COUNT(*) FROM alertes WHERE type = \'parution\' AND message LIKE ?", ["%%" . %s . "%%"]);' % pj(TITRE))
            verifier(reste == '0', 'l\'alerte « Publication KO » disparaît une fois la publication retrouvée')
    finally:
        P = ancien_p
        for processus in (serveur, faux):
            if processus:
                processus.terminate()
        php('foreach (bd_colonne("SELECT id FROM communications WHERE id > %d") as $id) communication_supprimer((int) $id);' % base['max'])
        for a in base['actions']:
            php('bd_modifier("communications", ["prevue_le" => %s], ["id" => %d]);' % (pj(a['prevue_le']), int(a['id'])))
        php('bd_requete("DELETE FROM taches WHERE id > %d");' % base['taches'])
        for cle in ('metricool_marque_reelle', 'metricool_marque_reelle_nom', 'metricool_mode', 'controle_erreur', 'controle_erreur_le'):
            if cle in base['reglages']:
                php('reglage_ecrire(%s, %s);' % (pj(cle), pj(base['reglages'][cle])))
            else:
                php('bd_requete("DELETE FROM reglages WHERE cle = ?", [%s]);' % pj(cle))
        php('alertes_recalculer();')
        shutil.rmtree(travail, ignore_errors=True)
        print('(remise en état : actions d\'essai supprimées, réglages et dates prévues remis comme avant)')


PARTIES = {'controle': partie_controle, 'modeles': partie_modeles, 'infos': partie_infos, 'regles': partie_regles, 'multi': partie_multi, 'gestes': partie_gestes, 'album': partie_album, 'apercu': partie_apercu, 'depot': partie_depot, 'agents': partie_agents, 'connexions': partie_connexions}


def main():
    voulues = [p for p in sys.argv[1:] if p in PARTIES] or list(PARTIES)
    comptes('creer', env={'ESSAI_MDP': MDP})
    try:
        with Chrome(taille=(1440, 900)) as c:
            c.erreurs = []
            connecter(c, 'pilote')
            for nom in voulues:
                PARTIES[nom](c)
    finally:
        comptes('retirer')
    print('nouveautés : ' + ('tout est conforme' if not echecs else '%d échec(s)' % len(echecs)))
    return 1 if echecs else 0


if __name__ == '__main__':
    sys.exit(main())
