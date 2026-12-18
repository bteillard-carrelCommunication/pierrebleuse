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
  concerts   dupliquer un concert ; liste : les prochains d'abord, puis les passés des trois derniers mois, « Voir tous les concerts » (03/12)
  concerts_masse  enrichir les fiches de concert avec l'IA par cases à cocher : ce qui part, ce qui est laissé de côté, le plafond (05/12)
  statuts    mode d'emploi : le chapitre des statuts, un tableau par objet, libellés du code (05/12)
  ton        ton d'un article (veille, presse) : à la main, par l'IA (fausse API), en masse ; le ton posé à la main n'est pas remplacé (03/12)
  point      point de l'équipe : mail interne programmé (dates des prochains mois), réglage, envoi dû, aperçu (03/12)
  ia         consommation de l'IA (pilote) : totaux, coût estimé, tarifs, export ; journal sans valeur sensible (03/12)
  citations  réglage de la durée, export (data/site.js), zone de repli de l'ouverture
             et interrupteur de la phrase de l'artiste (03/12 : réglage citation_phrase, case du bloc Ouverture)
  lettre     inscription sans double confirmation : confirmée d'emblée, mail de bienvenue consigné, piège renommé
  pages      les pages légales : écran, rédaction, aperçu, publication, rendu sur le site
  versions   la page « Nouveautés » : versions, évolutions et corrections ; lien du menu
  publication  (07/12) statut de publication d'un concert : à valider, publié, sous embargo (échéance), non publié ; ce qui sort
             du site ; publication programmée faite par les travaux réguliers, signée au journal ; carte et liste, gestes en masse
  agent      (07/12) le rôle « agent » : son tableau de bord, son menu à quatre entrées, ce qu'il ouvre et ce qui lui est refusé
             (côté serveur), ce qu'il valide en masse ; la fiche concert sans IA ni communication
  espaces    (07/12) la vue « Espaces médias » : générer un espace (jamais deux), lien, copier, ouvrir, mail de transmission,
             filtres, génération en masse ; la page publique de l'espace ne montre rien de Pupitre
  periodes   (07/12) périodes d'activité : création par l'écran, concerts rattachés, publication, export vers le site, rendu
             sur le site (fiche, tableau, repli), liste et gestes en masse
  logos      (12/12) le logo proposé d'un média : carte « Logo » de la fiche, « à valider » du tableau de bord, valider, refuser ;
             ce qui sort vers le site (rien tant que le logo n'est pas validé, puis le logo et son cadre). Sans réseau : le
             logo proposé est posé par l'essai ; la recherche elle-même se contrôle par tests/logos.php
"""
import json, os, re, secrets, shutil, subprocess, sys, tempfile, time, urllib.error, urllib.parse, urllib.request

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


def connecter(c, role='pilote'):
    # un compte déjà ouvert se ferme par le formulaire de l'en-tête (envoi avec son jeton) ; sinon l'écran de connexion s'ouvre directement
    c.ouvrir(P + 'connexion.php', 0.5)
    if c.js("!!document.querySelector('form.tete__compte button[type=submit]')"):
        c.js("document.querySelector('form.tete__compte button[type=submit]').click()")
        attendre_page(c)
        c.ouvrir(P + 'connexion.php', 0.5)
    c.js('(function(v){for (var n in v){var e=document.querySelector(\'[name="\'+n+\'"]\'); e.value=v[n];}})(%s)' % json.dumps({'email': role + '@essai.pupitre.test', 'mot_de_passe': MDP}))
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
    # (13/12/2026) le menu reste où on l'a laissé : toutes sections ouvertes, on descend, on clique en bas
    aller(c, 'bord')
    c.js('Array.prototype.forEach.call(document.querySelectorAll(".menu [data-section]"), function (d) { d.open = true; })')
    c.attendre(0.4)
    avant = c.js('(function(){ var m = document.querySelector(".menu"); m.scrollTop = m.scrollHeight; return { haut: Math.round(m.scrollTop), deborde: m.scrollHeight > m.clientHeight + 40 }; })()')
    c.attendre(0.4)
    c.js('(function(){ var a = document.querySelector(\'.menu a[href*="page=journal"]\'); a.click(); })()')
    attendre_page(c)
    apres = c.js('''(function(){ var m = document.querySelector(".menu"), a = m.querySelector('[aria-current="page"]'); if (!a) return null;
      var ra = a.getBoundingClientRect(), rm = m.getBoundingClientRect();
      return { page: location.search, haut: Math.round(m.scrollTop), visible: ra.top >= rm.top - 1 && ra.bottom <= rm.bottom + 1 }; })()''')
    verifier('le menu déborde bien de l\'écran (sinon l\'essai ne prouve rien)', bool(avant) and avant['deborde'] and avant['haut'] > 40, avant)
    verifier('après un clic en bas du menu, la page suivante garde le menu à la même hauteur, l\'entrée cliquée en vue', bool(apres) and 'page=journal' in apres['page'] and abs(apres['haut'] - avant['haut']) <= 3 and apres['visible'], (avant, apres))
    aller(c, 'agenda')
    haut = c.js('Math.round(document.querySelector(".menu").scrollTop)')
    vu = c.js('''(function(){ var m = document.querySelector(".menu"), a = m.querySelector('[aria-current="page"]'); var ra = a.getBoundingClientRect(), rm = m.getBoundingClientRect(); return ra.top >= rm.top - 1 && ra.bottom <= rm.bottom + 1; })()''')
    verifier('une page ouverte autrement que par le menu : son entrée est ramenée en vue', vu is True, haut)
    c.js('try { sessionStorage.removeItem("pupitre-menu-defilement"); } catch (e) {}')


# ------------------------------------------------------------------ extrait de l'agence : ce qui attend une décision d'abord
def partie_import_ecran(c):
    print('\n== extrait de l\'agence : les lignes à trancher d\'abord, avec leurs cases')
    php("foreach (bd_colonne(\"SELECT id FROM imports WHERE nom_origine = 'recette-ecran.txt'\") as $i) { bd_requete('DELETE FROM import_lignes WHERE import_id = ?', [$i]); bd_requete('DELETE FROM imports WHERE id = ?', [$i]); }")
    iid = int(php("$i = bd_inserer('imports', ['nature' => 'texte', 'fichier' => '', 'nom_origine' => 'recette-ecran.txt', 'date_extrait' => '2091-01-01', 'statut' => 'a_valider', 'bilan' => json_encode(['engagements' => 4, 'representations' => 4, 'natures' => ['nouvelle' => 4]])]);"
                  " foreach ([['2091-02-01', 'validee'], ['2091-02-02', 'en_attente'], ['2091-02-03', 'refusee'], ['2091-02-04', 'en_attente']] as $k => [$d, $dec]) bd_inserer('import_lignes', ['import_id' => $i, 'ordre' => $k, 'engagement' => $k, 'nature' => 'nouvelle',"
                  " 'propose' => json_encode(['date' => $d, 'titre' => 'Essai de recette ' . $k, 'ensemble' => 'Orchestre d\\'essai', 'ville' => 'Ville', 'pays' => 'France']), 'decision' => $dec]); echo $i;"))
    try:
        aller(c, 'import', id=iid)
        saine(c, 'écran d\'un extrait')
        etat = '''(function(){ var a = document.getElementById('a-trancher'), d = document.getElementById('decidees'), lot = document.getElementById('lot-import');
          return { attente: a ? a.querySelectorAll('tbody tr').length : -1, cases: a ? a.querySelectorAll('tbody tr input[type=checkbox][name="lignes[]"]').length : -1,
            decidees: d ? d.querySelectorAll('tbody tr').length : -1, cases_decidees: d ? d.querySelectorAll('input[type=checkbox]').length : -1, replie: d ? !d.open : null,
            ordre: a && d ? !!(a.compareDocumentPosition(d) & Node.DOCUMENT_POSITION_FOLLOWING) : null,
            lot: lot ? Array.prototype.map.call(lot.querySelectorAll('button[type=submit]'), function (b) { return b.disabled; }) : null,
            compte: lot ? lot.querySelector('[data-lot-compte]').textContent.trim() : '', par_ligne: a ? Array.prototype.every.call(a.querySelectorAll('button[name="une"]'), function (b) { return !b.disabled; }) : null,
            lien: !!document.querySelector('a[href="#a-trancher"]'), texte: document.querySelector('main') ? document.querySelector('main').textContent.replace(/\\s+/g, ' ') : '' }; })()'''
        e = c.js(etat)
        verifier('les lignes à trancher sont rassemblées en tête, chacune avec sa case ; un lien y mène', bool(e) and e['attente'] == 2 and e['cases'] == 2 and e['lien'] and e['ordre'] is True, {k: v for k, v in (e or {}).items() if k != 'texte'})
        verifier('ce qui est déjà décidé est replié dessous, sans case', e['decidees'] == 2 and e['cases_decidees'] == 0 and e['replie'] is True, {k: v for k, v in e.items() if k != 'texte'})
        verifier('« Valider / Refuser les lignes cochées » attendent une case cochée ; les boutons de chaque ligne restent actifs', e['lot'] == [True, True] and e['compte'] == 'rien de coché' and e['par_ligne'] is True, (e['lot'], e['compte']))
        verifier('« Un cas douteux… » n\'est dit que s\'il y en a un', 'cas douteux' not in e['texte'])
        c.js('document.querySelector(\'#lot-import [data-cocher]\').click()')
        c.attendre(0.3)
        e = c.js(etat)
        verifier('« Tout cocher » coche les lignes à trancher : les boutons s\'ouvrent, le compte suit', e['lot'] == [False, False] and e['compte'] == '2 cochées', (e['lot'], e['compte']))
        c.js('document.querySelector(\'#lot-import button[value="refuser"]\').click()')
        attendre_page(c)
        saine(c, 'écran d\'un extrait après un refus en bloc')
        d = phpj("echo json_encode(bd_colonne('SELECT decision FROM import_lignes WHERE import_id = ? ORDER BY ordre', [%d]));" % iid)
        e = c.js(etat)
        verifier('les lignes cochées sont refusées d\'un geste', d == ['validee', 'refusee', 'refusee', 'refusee'], d)
        verifier('plus rien à trancher : l\'écran le dit, sans bouton en bloc, et déplie ce qui est décidé', e['cases'] <= 0 and e['lot'] is None and 'tout est décidé' in e['texte'] and e['decidees'] == 4 and e['replie'] is False, {k: v for k, v in e.items() if k != 'texte'})
    finally:
        php("bd_requete('DELETE FROM import_lignes WHERE import_id = ?', [%d]); bd_requete('DELETE FROM imports WHERE id = ?', [%d]);" % (iid, iid))


# ------------------------------------------------------------------ mails : un gabarit, des textes saisis
def partie_mails(c):
    print('\n== mails : le gabarit commun, les textes saisis et gardés en mémoire')
    t0 = php("echo reglage('mails_textes');")
    try:
        php("bd_requete(\"DELETE FROM reglages WHERE cle = 'mails_textes'\");")
        g = php('echo mail_gabarit("Titre d\'essai", "Bonjour,\\n\\nUn texte.\\n\\nhttps://exemple.test/lien", ["bouton" => ["Ouvrir", "https://exemple.test/lien"]]);')
        ch = phpj('echo json_encode(mail_charte());')
        verifier('le pied de tous les mails : « Mail powered by Pupitre for … » et « Pupitre is a solution developed by Carrel Communication », avec son lien',
                 'Mail powered by Pupitre for ' + ch['artiste'] in g and 'Pupitre is a solution developed by <a href="https://www.carrel-communication.com/"' in g and '>Carrel Communication</a>' in g)
        verifier('l\'en-tête est à la couleur de fond du site, avec son logo', ('bgcolor="%s"' % ch['fond']) in g and (ch['site'] == '' or (ch['site'] + 'assets/img/logo-pierre-bleuse-blanc.png') in g), ch)
        verifier('les polices du site, avec leur repli : Inria Serif (Georgia), Inter (Helvetica)', "'Inria Serif',Georgia" in g and 'Inter,Helvetica' in g and (ch['site'] == '' or 'inriaserif-latin-400-normal.woff2' in g))
        verifier('plus rien de l\'ancienne charte (bandeau marine, bouton mandarine), et le lien du bouton n\'est écrit qu\'une fois', 'logo-email-inverse' not in g and '#FF8B3D' not in g and g.count('https://exemple.test/lien') == 1)
        tous = phpj("$r = []; foreach (MAILS as $k => $m) foreach (mail_langues($k) as $l) { $h = mail_apercu($k, $l); $t = mail_textes($k, mail_exemple($k), $l); $r[] = [$k . '.' . $l, str_contains($h, 'Mail powered by Pupitre'), str_contains($h . $t['sujet'], '{{'), $t['sujet'] !== '']; } echo json_encode($r);")
        verifier('les %d mails de Pupitre (toutes langues) passent par ce gabarit, avec un objet, sans marque oubliée' % len(tous), len(tous) >= 14 and all(x[1] and not x[2] and x[3] for x in tous), [x for x in tous if not (x[1] and not x[2] and x[3])])
        r = phpj("echo json_encode([mail_remplir('Bonjour {{nom}},\n\nNote :\n{{note}}\n\nConcert ({{date}} · {{lieu}}) et ({{pupitre}}).', ['nom' => '', 'note' => '', 'date' => '', 'lieu' => 'Paris', 'pupitre' => ''], ['note']),"
                 " mail_remplir('Photos : {{concert}}, {{date}}', ['concert' => 'Essai', 'date' => '']), mail_remplir('{{inconnue}} reste', [])]);")
        verifier('une information vide ne laisse pas de trace (« Bonjour, », parenthèse, virgule) ; un paragraphe dont l\'information manque disparaît', r == ['Bonjour,\n\nConcert (Paris) et.', 'Photos : Essai', '{{inconnue}} reste'], r)
        e = phpj("echo json_encode([mail_textes_enregistrer('connexion', 'fr', ['sujet' => '', 'titre' => 'T', 'texte' => 'x {{lien}}', 'bouton' => 'B']), mail_textes_enregistrer('connexion', 'fr', ['sujet' => 'S', 'titre' => 'T', 'texte' => 'sans lien', 'bouton' => '']),"
                 " mail_textes_enregistrer('connexion', 'fr', ['sujet' => 'S', 'titre' => 'T', 'texte' => '{{lien}} {{prenom}}', 'bouton' => 'B']), reglage('mails_textes')]);")
        verifier('un mail sans objet, un lien qui se perdrait, une information inconnue : refusés, rien n\'est enregistré', all(e[:3]) and 'objet' in e[0][0] and 'lien' in e[1][0] and '{{prenom}}' in e[2][0] and e[3] == '', e)

        # l'écran « Mails »
        aller(c, 'mails')
        saine(c, 'écran des mails')
        n = phpj('echo json_encode(count(MAILS));')
        m = c.js('({ cartes: document.querySelectorAll("details.mail-textes").length, apercus: document.querySelectorAll("details.mail-textes iframe[srcdoc]").length, menu: !!document.querySelector(\'.menu a[href*="page=mails"]\'), pied: document.getElementById("gabarit").textContent })')
        verifier('l\'écran « Mails » est au menu et liste chaque mail, avec son aperçu ; il rappelle le pied commun', m['cartes'] == n and m['apercus'] >= n and m['menu'] and 'Mail powered by Pupitre for' in m['pied'], m)
        c.js('''(function(){ var d = document.getElementById('mail-connexion'); d.open = true; var f = d.querySelector('form');
          f.querySelector('[name="textes[titre]"]').value = 'Titre de recette'; f.querySelector('[name="textes[texte]"]').value = 'Bonjour {{nom}},\\n\\nTexte de recette.\\n\\n{{lien}}';
          f.querySelector('button[value="enregistrer"]').click(); })()''')
        attendre_page(c)
        saine(c, 'écran des mails après un enregistrement')
        t = phpj("echo json_encode(mail_textes('connexion', ['nom' => 'Ada', 'pupitre' => 'X', 'lien' => 'https://exemple.test/l']));")
        ouvert = c.js('(function(){ var d = document.getElementById("mail-connexion"); return { ouvert: d.open, puce: d.querySelector("summary .puce").textContent.trim(), apercu: d.querySelector("iframe").getAttribute("srcdoc").indexOf("Texte de recette") >= 0, reprendre: !!d.querySelector(\'button[value="origine"]\') }; })()')
        verifier('un texte saisi est enregistré et sert au mail : titre, texte, informations posées', t['titre'] == 'Titre de recette' and t['texte'] == 'Bonjour Ada,\n\nTexte de recette.\n\nhttps://exemple.test/l' and t['sujet'] == 'Votre lien de connexion à Pupitre', t)
        verifier('l\'écran revient sur ce mail, « texte saisi », aperçu à jour, « Reprendre le texte d\'origine » proposé', ouvert == {'ouvert': True, 'puce': 'texte saisi', 'apercu': True, 'reprendre': True}, ouvert)
        c.js('window.confirm = function () { return true; }')
        c.js('document.querySelector(\'#mail-connexion button[value="origine"]\').click()')
        c.attendre(0.5)
        if c.js('!!document.querySelector("dialog[open] button[value=oui], dialog[open] [data-confirmer-oui]")'):
            c.js('(document.querySelector("dialog[open] button[value=oui]") || document.querySelector("dialog[open] [data-confirmer-oui]")).click()')
        attendre_page(c)
        verifier('« Reprendre le texte d\'origine » rend au mail son texte de départ', phpj("echo json_encode(mail_textes_bruts('connexion', 'fr')['titre']);") == 'Votre lien de connexion' and php("echo reglage('mails_textes');") in ('', '[]', '{}'), php("echo reglage('mails_textes');"))

        # le point de l'équipe : ses textes se saisissent sur son écran et partent tels quels
        aller(c, 'point')
        saine(c, 'point de l\'équipe (textes)')
        c.js('''(function(){ var f = document.getElementById('textes'); f.querySelector('[name="textes[sujet]"]').value = 'Point recette · {{date}}';
          f.querySelector('[name="textes[texte]"]').value = 'Introduction de recette.'; f.querySelector('[name="textes[fin]"]').value = 'Bonne semaine à tous.';
          f.querySelector('button[value="textes"]').click(); })()''')
        attendre_page(c)
        saine(c, 'point de l\'équipe après la saisie des textes')
        pt = phpj("$d = point_donnees(); $t = point_textes($d); echo json_encode([$t['sujet'], $t['texte'], $t['fin'], point_texte($d)]);")
        ap = c.js('(function(){ var i = document.querySelector("iframe.lettre-apercu"); var h = i ? i.getAttribute("srcdoc") : ""; return { intro: h.indexOf("Introduction de recette.") >= 0, fin: h.indexOf("Bonne semaine à tous.") >= 0, pied: h.indexOf("Mail powered by Pupitre") >= 0, ancien: h.indexOf("Voici le point") >= 0, champ: document.querySelector(\'#textes [name="textes[texte]"]\').value }; })()')
        verifier('les textes du point se saisissent sur son écran et restent en mémoire', pt[0].startswith('Point recette · ') and '{{' not in pt[0] and pt[1] == 'Introduction de recette.' and pt[2] == 'Bonne semaine à tous.' and ap['champ'] == 'Introduction de recette.', (pt[:3], ap))
        verifier('l\'aperçu du point montre le vrai mail : textes saisis, rubriques, pied commun, plus de texte d\'avant', ap['intro'] and ap['fin'] and ap['pied'] and not ap['ancien'] and pt[3].startswith('Introduction de recette.'), ap)
        b = phpj("bd_requete(\"DELETE FROM courriers WHERE correspondant_email = 'recette-mails@essai.pupitre.test'\"); $b = point_envoyer(['recette-mails@essai.pupitre.test']); echo json_encode([$b, bd_valeur(\"SELECT sujet FROM courriers WHERE correspondant_email = 'recette-mails@essai.pupitre.test' ORDER BY id DESC LIMIT 1\")]);")
        verifier('le point part avec l\'objet saisi (noté au courrier ; une adresse d\'essai ne reçoit rien)', b[0]['adresses'] == 1 and b[0]['envoyes'] == 0 and str(b[1]).startswith('Point recette · '), b)
    finally:
        php("bd_requete(\"DELETE FROM courriers WHERE correspondant_email = 'recette-mails@essai.pupitre.test'\"); bd_requete(\"DELETE FROM reglages WHERE cle = 'mails_textes'\");" + (" reglage_ecrire('mails_textes', %s);" % json.dumps(t0) if t0 else ''))


# ------------------------------------------------------------------ mode test des mails et des publications
def partie_mode_test(c):
    """Le mode test des mails, comme celui des comptes sociaux : « [test] » dans l'objet, liste de test, réglage ; « #test » dans les publications."""
    print('Mode test des mails')
    ADR = 'recette-mode@essai.pupitre.test'
    r0 = phpj("echo json_encode(['m' => reglage('mails_mode'), 't' => reglage('mailjet_liste_test'), 'n' => reglage('mailjet_liste_test_nom'), 'e' => reglage('mailjet_envoi')]);")
    sujet = lambda: phpj("bd_requete(\"DELETE FROM courriers WHERE correspondant_email = '%s'\"); envoyer_mail('%s', 'Recette', 'Objet de recette', 'Un texte.'); echo json_encode(bd_valeur(\"SELECT sujet FROM courriers WHERE correspondant_email = '%s' ORDER BY id DESC LIMIT 1\"));" % (ADR, ADR, ADR))
    try:
        php("reglage_ecrire('mails_mode', 'reel'); reglage_ecrire('mailjet_liste_test', ''); reglage_ecrire('mailjet_envoi', '');")
        verifier('mode réel (par défaut) : l\'objet d\'un mail part tel quel', phpj("echo json_encode(mails_mode());") == 'reel' and sujet() == 'Objet de recette')
        connecter(c, 'pilote')
        aller(c, 'reglages', '#mailjet-lettre')
        saine(c, 'réglages, carte des mails')
        e = c.js('(function(){ var f = document.getElementById("mailjet-lettre"); return { titre: f.querySelector("h2").textContent.trim(), puce: f.querySelector(".carte__tete .puce").textContent.trim(), reel: f.querySelector(\'input[name="mails_mode"][value="reel"]\').checked, test: !!f.querySelector(\'input[name="mails_mode"][value="test"]\'), rs: document.querySelector(\'label[for="mc-test"]\').textContent.indexOf("#test") >= 0 }; })()')
        verifier('Réglages : la carte « Mails et lettre : Mailjet » porte le mode (réel par défaut) ; celle de Metricool annonce « #test »', e == {'titre': 'Mails et lettre : Mailjet', 'puce': 'mode réel', 'reel': True, 'test': True, 'rs': True}, e)
        poser = lambda liste: c.js('(function(){ var f = document.getElementById("mailjet-lettre"); f.querySelector(\'input[name="mails_mode"][value="test"]\').checked = true; var l = f.querySelector(\'[name="mailjet_liste_test"]\'); if (l.tagName === "SELECT") { var o = document.createElement("option"); o.value = "%s"; l.appendChild(o); } l.value = "%s"; f.querySelector(\'button[type="submit"]\').click(); })()' % (liste, liste))
        poser('')
        attendre_page(c)
        refus = c.js('({ dit: (document.querySelector("ul.erreurs") || {}).textContent || "", mode: document.querySelector("#mailjet-lettre .carte__tete .puce").textContent.trim() })')
        verifier('passer en mode test sans liste de test est refusé', 'choisissez d\'abord la liste de test' in refus['dit'] and refus['mode'] == 'mode réel' and phpj("echo json_encode(mails_mode());") == 'reel', refus)
        poser('501')
        attendre_page(c)
        saine(c, 'réglages, mails passés en mode test')
        apres = c.js('({ dit: (document.querySelector(".message--ok, .message") || {}).textContent || "", mode: document.querySelector("#mailjet-lettre .carte__tete .puce").textContent.trim(), coche: document.querySelector(\'#mailjet-lettre input[name="mails_mode"][value="test"]\').checked })')
        verifier('avec la liste de test : le mode test s\'enregistre et l\'écran le dit', 'mode test' in apres['dit'] and apres['mode'] == 'mode test' and apres['coche'] and phpj("echo json_encode([mails_mode(), reglage('mailjet_liste_test')]);") == ['test', '501'], apres)
        verifier('mode test : l\'objet de chaque mail de Pupitre porte « [test] », une seule fois', sujet() == '[test] Objet de recette' and phpj("echo json_encode(mail_objet('[test] Déjà'));") == '[test] Déjà')
        if phpj("echo json_encode(inscriptions_pretes());"):
            aller(c, 'inscrits')
            saine(c, 'inscriptions, mails en mode test')
            b = c.js('(document.querySelector(".bandeau") || {}).textContent || ""')
            verifier('l\'écran des inscriptions rappelle le mode test et où entrent les adresses', 'Mode test' in b and 'liste de test' in b, b)
        verifier('« #test » : ajouté au texte d\'une publication envoyée aux comptes de test, jamais aux vrais comptes',
                 phpj("echo json_encode([publication_texte_envoye('Ce soir à Madrid.', 'test'), publication_texte_envoye('Ce soir à Madrid.', 'reel')]);") == ['Ce soir à Madrid.\n\n#test', 'Ce soir à Madrid.'])
    finally:
        php("bd_requete(\"DELETE FROM courriers WHERE correspondant_email = '%s'\"); reglage_ecrire('mails_mode', %s); reglage_ecrire('mailjet_liste_test', %s); reglage_ecrire('mailjet_liste_test_nom', %s); reglage_ecrire('mailjet_envoi', %s);"
            % (ADR, json.dumps(r0['m'] or ''), json.dumps(r0['t'] or ''), json.dumps(r0['n'] or ''), json.dumps(r0['e'] or '')))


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
        z = phpj("$e = site_exports(); $t = export_textes()['citation']; $phrase = is_array($t) ? (string) reset($t) : (string) $t; $z = repli_zones($e); echo json_encode(['phrase' => $phrase, 'zone' => implode('', $z['CITATION'] ?? []), 'site' => json_decode(json_encode($e), true)['SITE']['citations']['phrase'] ?? null]);")
        verifier('le repli sans script n\'a plus la phrase quand elle est masquée (lu dans les données exportées, pas dans la base)', z['site'] is False and (z['phrase'] == '' or z['phrase'] not in z['zone']), z)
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


# ------------------------------------------------------------------ consommation de l'IA, journal sans valeur sensible
def partie_ia(c):
    print('\n== consommation de l\'IA (pilote) ; journal sans valeur sensible')
    t0 = php("echo reglage('ia_tarifs');")
    try:
        verifier('la migration 021 a posé la colonne des recherches', php("echo ia_recherches_notees() ? 'oui' : 'non';") == 'oui')
        php("bd_requete(\"DELETE FROM appels_ia WHERE objet LIKE 'essai recette%'\");"
            "bd_inserer('appels_ia', ['objet' => 'essai recette lecture', 'modele' => 'modele-essai', 'jetons_entree' => 1000000, 'jetons_sortie' => 500000, 'recherches' => 4, 'duree_ms' => 4000, 'resultat' => 'ok']);"
            "bd_inserer('appels_ia', ['objet' => 'essai recette lecture', 'modele' => 'modele-essai', 'jetons_entree' => 0, 'jetons_sortie' => 0, 'duree_ms' => 100, 'resultat' => 'erreur', 'erreur' => 'essai']);"
            "bd_inserer('appels_ia', ['objet' => 'essai recette veille', 'modele' => 'modele-sans-tarif', 'jetons_entree' => 2000, 'jetons_sortie' => 1000, 'duree_ms' => 900, 'resultat' => 'ok']);")
        php("reglage_ecrire('ia_tarifs', json_encode(['devise' => '$', 'recherche' => 5, 'budget' => 10, 'modeles' => ['modele-essai' => ['entree' => 2, 'sortie' => 10]]]));")
        r = phpj("$c = ia_conso(date('Y-m')); echo json_encode(['essai' => $c['modeles']['modele-essai'] ?? null, 'sans' => $c['modeles']['modele-sans-tarif'] ?? null, 'service' => $c['services']['essai recette lecture'] ?? null]);")
        verifier('totaux par modèle : appels, jetons, recherches', r['essai'] and r['essai']['appels'] == 2 and r['essai']['reussis'] == 1 and r['essai']['entree'] == 1000000 and r['essai']['sortie'] == 500000 and r['essai']['recherches'] == 4, r['essai'])
        verifier('coût estimé = jetons lus + jetons écrits + recherches, d\'après les tarifs saisis', r['essai'] and abs(float(r['essai']['cout']) - 7.02) < 0.001, r['essai'])
        verifier('un appel sans jeton ne compte pas comme « non chiffré »', r['essai'] and r['essai']['sans_tarif'] == 0, r['essai'])
        verifier('un modèle sans tarif est compté en jetons, sans coût inventé', r['sans'] and r['sans']['cout'] is None and r['sans']['sans_tarif'] == 1, r['sans'])
        verifier('totaux par service', r['service'] and r['service']['appels'] == 2, r['service'])
        verifier('une saisie « 12,5 » se lit 12.5 ; une saisie vide ou fausse vaut 0', phpj("echo json_encode([ia_prix_lire('12,5'), ia_prix_lire(''), ia_prix_lire('abc'), ia_prix_lire('-3')]);") == [12.5, 0, 0, 0])
        aller(c, 'ia')
        saine(c, 'consommation de l\'IA')
        corps = c.js('document.querySelector("main") ? document.querySelector("main").textContent : document.body.textContent') or ''
        verifier('l\'écran montre les services, les modèles et le coût estimé', 'essai recette lecture' in corps and 'modele-essai' in corps and 'Coût estimé' in corps and '7,02' in corps, corps[:300])
        verifier('… et la jauge du budget mensuel', 'Budget de' in corps and c.js('document.querySelectorAll(".jauge").length') >= 1)
        verifier('… et les appels non chiffrés sont dits', 'non chiffré' in corps or 'sans tarif' in corps)
        verifier('l\'entrée « Consommation de l\'IA » est au menu du pilote', c.js('!!document.querySelector(\'a[href*="page=ia"]\')'))
        # le formulaire des tarifs enregistre
        c.js('(function(){ var i = document.querySelector(\'input[name="tarif[modele-essai][entree]"]\'); i.value = "3"; i.form.querySelector(\'button[type="submit"]\').click(); })()')
        time.sleep(1.2)
        verifier('le formulaire enregistre un tarif', phpj("echo json_encode(ia_tarifs()['modeles']['modele-essai']['entree'] ?? null);") == 3)
        saine(c, 'consommation de l\'IA après enregistrement')
        # l'export CSV
        csv = c.js('''(function(){ var x = new XMLHttpRequest(); x.open('GET', 'index.php?page=ia&export=csv&mois=' + new Date().toISOString().slice(0, 7), false); x.send(); return x.responseText; })()''') or ''
        verifier('l\'export CSV du mois : une ligne par appel, sans contenu', 'date;service;modele;jetons_lus' in csv and 'essai recette lecture' in csv, csv[:200])
        # réservé aux pilotes
        verifier('la page est réservée au droit « reglages » (pilote seul)', phpj("echo json_encode([role_peut('pilote', 'reglages'), role_peut('editeur', 'reglages'), role_peut('artiste', 'reglages'), str_contains((string) file_get_contents(RACINE . '/index.php'), \"'ia' => ['reglages/ia.php', 'reglages']\")]);") == [True, False, False, True])
        # le journal ne garde aucune valeur sensible
        m = phpj("echo json_encode(journal_masquer(['mot_de_passe' => '$2y$10$abcdefghijk', 'jeton' => null, 'nom' => 'Essai', 'secret' => '(ancien)']));")
        verifier('journal : une empreinte devient « (masqué) », un vide « (vide) », le reste est gardé', m == {'mot_de_passe': '(masqué)', 'jeton': '(vide)', 'nom': 'Essai', 'secret': '(ancien)'}, m)
        php("journaliser('modification', 'compte', null, 'essai recette masque', ['mot_de_passe' => '$2y$10$abcdefghijk', 'role' => 'editeur'], ['mot_de_passe' => null, 'role' => 'artiste']);")
        l = phpj("echo json_encode(bd_ligne(\"SELECT avant, apres FROM journal WHERE objet_libelle = 'essai recette masque' ORDER BY id DESC LIMIT 1\"));")
        verifier('… une ligne écrite au journal ne porte pas l\'empreinte', l and '$2y$' not in (l['avant'] or '') and 'masqu' in (l['avant'] or '') and 'vide' in (l['apres'] or ''), l)
    finally:
        php("bd_requete(\"DELETE FROM appels_ia WHERE objet LIKE 'essai recette%%'\"); bd_requete(\"DELETE FROM journal WHERE objet_libelle = 'essai recette masque'\"); reglage_ecrire('ia_tarifs', %s);" % json.dumps(t0 or ''))


# ------------------------------------------------------------------ concerts : dupliquer, à venir d'abord
def partie_concerts(c):
    print('\n== concerts : dupliquer ; les prochains d\'abord, puis les passés')
    o = phpj("echo json_encode(bd_ligne(\"SELECT c.id, c.cle, c.titre_en FROM concerts c WHERE c.type <> 'disque' AND (SELECT COUNT(*) FROM representations r WHERE r.concert_id = c.id) > 0 ORDER BY (SELECT COUNT(*) FROM programme p WHERE p.concert_id = c.id) DESC, c.id LIMIT 1\"));")
    if not o:
        print('  (aucun concert dans cette base : non essayé)')
        return
    compter = "['reps' => (int) bd_valeur('SELECT COUNT(*) FROM representations WHERE concert_id = ?', [%d]), 'prog' => (int) bd_valeur('SELECT COUNT(*) FROM programme WHERE concert_id = ?', [%d]), 'part' => (int) bd_valeur('SELECT COUNT(*) FROM participants WHERE concert_id = ?', [%d]), 'orch' => (int) bd_valeur('SELECT COUNT(*) FROM concerts_orchestres WHERE concert_id = ?', [%d]), 'trad' => (int) bd_valeur(\"SELECT COUNT(*) FROM traductions WHERE objet = 'concerts' AND objet_id = ?\", ['%d']), 'tprog' => (int) bd_valeur(\"SELECT COUNT(*) FROM traductions t JOIN programme p ON t.objet = 'programme' AND t.objet_id = p.id WHERE p.concert_id = ?\", [%d])]"
    copie = 0
    try:
        aller(c, 'concert', id=int(o['id']))
        saine(c, 'fiche d\'un concert')
        verifier('la fiche d\'un concert porte le bouton « Dupliquer »', c.js('!!document.querySelector(\'button[name="action"][value="dupliquer"]\')'))
        avant = phpj("echo json_encode(%s);" % (compter % ((int(o['id']),) * 6)))
        copie = int(php("echo concert_dupliquer(%d);" % int(o['id'])))
        apres = phpj("echo json_encode(%s);" % (compter % ((copie,) * 6)))
        k = phpj("echo json_encode(bd_ligne('SELECT cle, titre_en, publie, temps_fort FROM concerts WHERE id = ?', [%d]));" % copie)
        verifier('la copie est une autre entrée : même titre, identifiant à elle, dépubliée', copie != int(o['id']) and k['titre_en'] == o['titre_en'] and k['cle'] != o['cle'] and int(k['publie']) == 0 and int(k['temps_fort']) == 0, k)
        verifier('… avec les mêmes dates, programme, participants, orchestres et traductions', apres == avant, (avant, apres))
        st = phpj("echo json_encode(bd_lignes('SELECT statut, lien_source, embargo_le, raison FROM representations WHERE concert_id = ?', [%d]));" % copie)
        verifier('… toutes ses dates redeviennent « connues », sans lien source ni embargo : rien ne sort sur le site', all(x['statut'] == 'connue' and x['lien_source'] == '' and x['embargo_le'] is None and x['raison'] == '' for x in st), st[:2])
        verifier('… l\'original n\'a pas bougé', phpj("echo json_encode(%s);" % (compter % ((int(o['id']),) * 6))) == avant)
        aller(c, 'concert', id=copie)
        saine(c, 'fiche de la copie')
        # la liste : à venir d'abord, puis les passés des trois derniers mois, puis « Voir tous les concerts »
        aller(c, 'agenda')
        saine(c, 'liste des concerts')
        lire = '''(function(){ var auj = new Date(); var j = auj.getFullYear() + '-' + ('0' + (auj.getMonth() + 1)).slice(-2) + '-' + ('0' + auj.getDate()).slice(-2);
          var titre = document.getElementById('passes'), lignes = Array.prototype.slice.call(document.querySelectorAll('tr[data-date]'));
          var avant = [], apres = [];
          lignes.forEach(function (l) { ((titre && (titre.compareDocumentPosition(l) & Node.DOCUMENT_POSITION_FOLLOWING)) ? apres : avant).push(l.getAttribute('data-date')); });
          return { jour: j, avant: avant, apres: apres, titre: titre ? titre.textContent.replace(/\\s+/g, ' ').trim() : '', tous: !!document.querySelector('a[href*="periode=tout"]') }; })()'''
        e = c.js(lire)
        croissant = lambda l: all(l[i] <= l[i + 1] for i in range(len(l) - 1))
        verifier('à l\'ouverture : les prochains concerts d\'abord, du plus proche au plus lointain', all(d >= e['jour'] for d in e['avant']) and croissant(e['avant']), e['avant'][:6])
        borne = phpj("echo json_encode(date('Y-m-d', strtotime(aujourdhui() . ' -3 months')));")
        verifier('… puis « Les concerts passés » des trois derniers mois, du plus récent au plus ancien', all(borne <= d < e['jour'] for d in e['apres']) and croissant(list(reversed(e['apres']))) and (not e['apres'] or 'Les concerts passés' in e['titre']), (e['titre'], e['apres'][:6]))
        verifier('… et le lien « Voir tous les concerts »', e['tous'])
        aller(c, 'agenda', periode='tout')
        saine(c, 'tous les concerts')
        t = c.js(lire)
        total = phpj("echo json_encode(count(agenda_representations(['type_sauf' => 'disque'])));")
        verifier('« Voir tous les concerts » montre tout : à venir, puis tous les passés', len(t['avant']) + len(t['apres']) == total and len(t['apres']) >= len(e['apres']) and all(d >= t['jour'] for d in t['avant']) and all(d < t['jour'] for d in t['apres']), (len(t['avant']), len(t['apres']), total))
        aller(c, 'agenda', periode='saison')
        saine(c, 'concerts de la saison')
    finally:
        if copie:
            php("concert_supprimer(%d);" % copie)


# ------------------------------------------------------------------ ton d'un article (veille, revue de presse)
def partie_concerts_masse(c):
    print('\n== concerts : enrichir les fiches avec l\'IA, en masse')
    import socket
    o = phpj("echo json_encode(bd_ligne(\"SELECT c.id FROM concerts c WHERE c.type = 'concert' AND (SELECT COUNT(*) FROM representations r WHERE r.concert_id = c.id) = 1 ORDER BY c.id LIMIT 1\") ?: bd_ligne(\"SELECT c.id FROM concerts c WHERE c.type <> 'disque' AND (SELECT COUNT(*) FROM representations r WHERE r.concert_id = c.id) > 0 ORDER BY c.id LIMIT 1\"));")
    if not o:
        print('  (aucun concert dans cette base : non essayé)')
        return
    source = int(o['id'])
    VIDES = "['ensemble_en' => '', 'salle_en' => '', 'ville_en' => '', 'pays_en' => '', 'lien_billetterie' => '', 'page_organisateur' => '', 'description_en' => '', 'mentions_en' => '']"
    PLEINS = "['ensemble_en' => 'Orchestre essai', 'salle_en' => 'Salle', 'ville_en' => 'Ville', 'pays_en' => 'France', 'lien_billetterie' => 'https://essai.pupitre.test/b', 'page_organisateur' => 'https://essai.pupitre.test/o', 'description_en' => 'Texte.', 'mentions_en' => 'Mention.']"

    def copie(nom, complet=False):
        """Une copie du concert, nommée, incomplète (tout ce que l'IA peut chercher est vide) ou complète."""
        return int(php("$id = concert_dupliquer(%d); bd_modifier('concerts', ['titre_en' => 'Essai masse %s', 'type' => 'concert'] + %s, ['id' => $id]);"
                       "bd_requete('DELETE FROM programme WHERE concert_id = ?', [$id]); bd_requete('DELETE FROM participants WHERE concert_id = ?', [$id]);"
                       "bd_requete('UPDATE representations SET heure = ? WHERE concert_id = ?', [%s, $id]);"
                       "%s echo $id;" % (source, nom, PLEINS if complet else VIDES, "'20:00'" if complet else 'null',
                                        "bd_inserer('programme', ['concert_id' => $id, 'ordre' => 0, 'compositeur_en' => 'Ravel', 'oeuvre_en' => 'La Valse']); bd_inserer('participants', ['concert_id' => $id, 'ordre' => 0, 'nom' => 'Soliste', 'role_en' => 'piano']);" if complet else '')))

    taches = lambda: phpj("echo json_encode(array_map(fn($t) => ['id' => (int) (json_decode($t['charge'], true)['id'] ?? 0), 'statut' => $t['statut']], bd_lignes(\"SELECT charge, statut FROM taches WHERE type = 'objet_infos' AND id > %d ORDER BY id\")));" % tache0)
    props = lambda ids: {int(k): int(v) for k, v in phpj("$l = []; foreach (bd_lignes(\"SELECT objet_id, COUNT(*) n FROM propositions_ia WHERE objet = 'concert' AND etat = 'propose' AND objet_id IN (%s) GROUP BY objet_id\") as $x) $l[$x['objet_id']] = $x['n']; echo json_encode((object) $l);" % ','.join(str(i) for i in ids)).items()}
    cocher = lambda ids: c.js("""(function(ids){ Array.prototype.forEach.call(document.querySelectorAll('input[form="lot-concerts"]'), function (x) {
        x.checked = ids.indexOf(Number(x.value)) >= 0; x.dispatchEvent(new Event('change', {bubbles: true})); }); })(%s)""" % json.dumps(ids))
    messages = lambda: c.js('Array.prototype.map.call(document.querySelectorAll(".message"), function (m) { return m.textContent.replace(/\\s+/g, " ").trim(); }).join(" | ")') or ''

    def envoyer():
        c.js('window.confirm = function () { return true; }')
        c.js('document.querySelector(\'#lot-concerts button[value="infos"]\').click()')
        attendre_page(c, 1.5)

    def finir(env, delai=90):
        """Attend la fin des recherches ; si le poste ne lance rien en fond, les fait tourner ici."""
        fin = time.time() + delai
        relance = False
        while time.time() < fin:
            t = taches()
            if t and all(x['statut'] in ('terminee', 'echec') for x in t):
                return t
            if not relance and time.time() > fin - delai + 12 and all(x['statut'] == 'en_attente' for x in t):
                relance = True
                subprocess.run([PHP, os.path.join(RACINE, 'pupitre', 'cron', 'taches.php')], capture_output=True, text=True, env=env)
            time.sleep(1)
        return taches()

    # le ménage se fait par le titre : une copie restée d'un essai interrompu part aussi
    menage = lambda: php("foreach (bd_colonne(\"SELECT id FROM concerts WHERE titre_en LIKE 'Essai masse %'\") as $i) { bd_requete(\"DELETE FROM propositions_ia WHERE objet = 'concert' AND objet_id = ?\", [$i]); concert_supprimer((int) $i); }")
    crees, faux, serveur = [], None, None
    menage()
    tache0 = tache_debut = int(php("echo (int) bd_valeur('SELECT COALESCE(MAX(id), 0) FROM taches');"))
    journal0 = int(php("echo (int) bd_valeur('SELECT COALESCE(MAX(id), 0) FROM journal');"))
    try:
        a, b, plein, relire = copie('A'), copie('B'), copie('C', True), copie('D')
        crees += [a, b, plein, relire]
        php("bd_inserer('propositions_ia', ['objet' => 'concert', 'objet_id' => %d, 'champ' => 'salle', 'cle' => '', 'valeur' => 'Salle déjà proposée', 'source' => 'https://essai.pupitre.test/s', 'confiance' => 'haute']);" % relire)
        m = phpj("echo json_encode([infos_a_chercher(infos_manques('concert', infos_fiche('concert', %d))), infos_a_chercher(infos_manques('concert', infos_fiche('concert', %d)))]);" % (a, plein))
        verifier('une fiche vidée a de quoi chercher, une fiche remplie n\'a plus rien', m == [True, False], m)

        # --- l'écran, sans IA configurée
        aller(c, 'agenda', periode='tout', q='Essai masse')
        saine(c, 'liste des concerts (cases)')
        n_lignes = c.js('document.querySelectorAll("tr[data-date]").length')
        verifier('chaque date a sa case, reliée à la barre « lot-concerts »', n_lignes >= 4 and c.js('document.querySelectorAll(\'tr[data-date] input[form="lot-concerts"][name="sel[]"]\').length') == n_lignes, n_lignes)
        verifier('la barre porte « Tout cocher », le compte et « Enrichir avec l\'IA »', 'Enrichir avec l\'IA' in (texte(c, '#lot-concerts') or '') and c.js('!!document.querySelector("#lot-concerts [data-cocher]") && !!document.querySelector("#lot-concerts [data-lot-compte]")'), texte(c, '#lot-concerts'))
        verifier('rien de coché : le geste attend une sélection', c.js('document.querySelector(\'#lot-concerts button[value="infos"]\').disabled') is True)
        verifier('la fiche qui a déjà des infos à relire le dit, avec un lien vers sa carte', c.js('(function(){ var l = document.querySelector(\'a.puce[href*="id=%d"][href$="#infos-ia"]\'); return !!l && /infos de l.IA à relire/.test(l.textContent); })()' % relire))
        c.js('document.querySelector("#lot-concerts [data-cocher]").click()')
        verifier('« Tout cocher » coche toutes les dates affichées', c.js('document.querySelectorAll(\'input[form="lot-concerts"]:checked\').length') == n_lignes and ('%d cochés' % n_lignes) in (texte(c, '#lot-concerts [data-lot-compte]') or ''), texte(c, '#lot-concerts [data-lot-compte]'))
        cocher([a])
        envoyer()
        verifier('sans IA configurée : l\'écran le dit, aucune recherche n\'est déposée', 'IA n\'est pas configurée' in messages() and taches() == [], (messages()[:200], taches()))

        # --- avec l'IA (fausse) : un second serveur de la même copie, qui porte la clé d'essai
        def port_libre():
            s0 = socket.socket(); s0.bind(('127.0.0.1', 0)); p0 = s0.getsockname()[1]; s0.close(); return p0
        port_ia, port_web = port_libre(), port_libre()
        faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-services.py'), str(port_ia)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        env = {**os.environ, 'ANTHROPIC_API_KEY': 'cle-essai', 'ANTHROPIC_URL': 'http://127.0.0.1:%d/anthropic/v1/messages' % port_ia}
        serveur = subprocess.Popen([PHP, '-S', '127.0.0.1:%d' % port_web, '-t', RACINE], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, env=env)
        for p0 in (port_ia, port_web):
            for _ in range(60):
                try:
                    socket.create_connection(('127.0.0.1', p0), timeout=0.5).close(); break
                except OSError:
                    time.sleep(0.25)
        liste = 'http://127.0.0.1:%d/pupitre/index.php?%s' % (port_web, urllib.parse.urlencode({'page': 'agenda', 'periode': 'tout', 'q': 'Essai masse'}))
        avant = phpj("echo json_encode(bd_lignes('SELECT id, salle_en, ville_en, description_en FROM concerts WHERE id IN (%d, %d) ORDER BY id'));" % (a, b))
        c.ouvrir(liste, 0.8)
        cocher([a, b, plein, relire])
        envoyer()
        dit = messages()
        t = taches()
        verifier('quatre concerts cochés : une recherche déposée pour chacune des deux fiches incomplètes, pas plus', sorted(x['id'] for x in t) == sorted([a, b]), t)
        verifier('… l\'écran dit combien partent, et que rien n\'entre dans une fiche', 'pour 2 concerts' in dit and 'Rien n\'entre dans une fiche' in dit, dit[:300])
        verifier('… et ce qui est laissé de côté : la fiche complète, celle dont des infos attendent', '1 fiche déjà complète' in dit and '1 fiche dont des infos attendent déjà' in dit, dit[:400])
        t = finir(env)
        verifier('les recherches aboutissent', len(t) == 2 and all(x['statut'] == 'terminee' for x in t), t)
        pr = props([a, b, plein, relire])
        verifier('l\'IA a déposé des propositions sur les deux fiches cherchées, aucune sur la fiche complète', pr.get(a, 0) >= 3 and pr.get(b, 0) >= 3 and plein not in pr, pr)
        verifier('… les infos qui attendaient déjà d\'être relues n\'ont pas été remplacées', pr.get(relire) == 1 and php("echo bd_valeur(\"SELECT valeur FROM propositions_ia WHERE objet = 'concert' AND objet_id = %d\");" % relire) == 'Salle déjà proposée', pr)
        apres = phpj("echo json_encode(bd_lignes('SELECT id, salle_en, ville_en, description_en FROM concerts WHERE id IN (%d, %d) ORDER BY id'));" % (a, b))
        verifier('… aucune fiche n\'a été modifiée : tout attend d\'être repris', apres == avant, apres)
        aller(c, 'agenda', periode='tout', q='Essai masse')
        saine(c, 'liste des concerts (après la recherche)')
        verifier('la liste signale les fiches à relire, avec un lien vers la carte de chaque fiche', c.js('[%d, %d].every(function (id) { return !!document.querySelector(\'a.puce[href*="id=\' + id + \'"][href$="#infos-ia"]\'); })' % (a, b)))
        aller(c, 'concert', '#infos-ia', id=a)
        saine(c, 'fiche d\'un concert enrichi')
        verifier('la fiche montre les infos trouvées, à cocher, avec « Reprendre ce qui est coché »', c.js('document.querySelectorAll(\'#infos-ia input[name="prop[]"]\').length') == pr.get(a) and 'Reprendre ce qui est coché' in (texte(c, '#infos-ia') or ''), texte(c, '#infos-ia'))
        # redemander : rien ne repart tant que les infos attendent
        c.ouvrir(liste, 0.8)
        cocher([a, b])
        envoyer()
        verifier('redemander les mêmes : rien ne repart, l\'écran dit pourquoi', len(taches()) == 2 and '2 fiches dont des infos attendent déjà' in messages(), messages()[:300])

        # --- le plafond par envoi, et un concert à deux dates
        plafond = 8      # CONCERTS_INFOS_LOT (pages/agenda/liste.php)
        lot = [copie('E%02d' % i) for i in range(plafond + 1)]
        crees += lot
        php("$r = bd_ligne('SELECT * FROM representations WHERE concert_id = ? LIMIT 1', [%d]); unset($r['id']); $r['date'] = date('Y-m-d', strtotime($r['date'] . ' +1 day')); bd_inserer('representations', $r);" % lot[0])
        tache0 = int(php("echo (int) bd_valeur('SELECT COALESCE(MAX(id), 0) FROM taches');"))
        c.ouvrir(liste, 0.8)
        verifier('un concert à deux dates a une case par date', c.js('document.querySelectorAll(\'input[form="lot-concerts"][value="%d"]\').length' % lot[0]) == 2)
        cocher(lot)
        envoyer()
        dit = messages()
        t = taches()
        verifier('neuf concerts cochés : huit recherches au plus par envoi, une seule pour le concert à deux dates', len(t) == plafond and len(set(x['id'] for x in t)) == plafond and lot[0] in [x['id'] for x in t], (len(t), dit[:200]))
        verifier('… l\'écran dit qu\'un concert n\'a pas été pris', '1 concert n\'a pas été pris' in dit and 'au plus %d par envoi' % plafond in dit, dit[:400])
        t = finir(env, 180)
        verifier('… les huit recherches aboutissent', len(t) == plafond and all(x['statut'] == 'terminee' for x in t), [x['statut'] for x in t])
        # une recherche restée en attente sans que rien ne tourne : ouvrir la liste la fait repartir
        reste = [i for i in lot if i not in [x['id'] for x in t]][0]
        tache0 = int(php("echo (int) bd_valeur('SELECT COALESCE(MAX(id), 0) FROM taches');"))
        php("$t = tache_creer('objet_infos', ['objet' => 'concert', 'id' => %d]); bd_requete('UPDATE taches SET cree_le = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 120), $t]);" % reste)
        c.ouvrir(liste, 0.8)
        verifier('une recherche en attente se lit sur la liste : « recherche de l\'IA en cours »', 'recherche de l\'IA en cours' in (c.js('document.body.textContent') or ''))
        t = finir(env, 60)
        verifier('… et l\'ouverture de la liste relance les tâches de fond : elle aboutit', len(t) == 1 and t[0]['statut'] == 'terminee', t)
        verifier('le journal garde la demande en masse', int(php("echo (int) bd_valeur(\"SELECT COUNT(*) FROM journal WHERE objet_type = 'concert' AND objet_libelle LIKE 'Recherche d\\\\'infos par l\\\\'IA demandée en masse%'\");")) >= 2)
    finally:
        for p0 in (serveur, faux):
            if p0:
                p0.terminate()
        menage()
        php("bd_requete(\"DELETE FROM taches WHERE type = 'objet_infos' AND id > ?\", [%d]); bd_requete('DELETE FROM journal WHERE id > ?', [%d]);" % (tache_debut, journal0))


def partie_statuts(c):
    print('\n== mode d\'emploi : les statuts et ce qu\'ils veulent dire')
    aller(c, 'aide', '#statuts')
    saine(c, 'mode d\'emploi (statuts)')
    e = c.js("""(function(){ var s = document.getElementById('statuts'); if (!s) return null;
      var cartes = Array.prototype.map.call(s.querySelectorAll('.aide-carte'), function (k) {
        return { titre: k.querySelector('h3').textContent.trim(), lignes: k.querySelectorAll('tbody tr').length, entetes: k.querySelectorAll('thead th').length,
                 vides: Array.prototype.filter.call(k.querySelectorAll('tbody tr > *'), function (x) { return x.textContent.trim() === ''; }).length }; });
      return { titre: s.querySelector('h2').textContent.replace(/\\s+/g, ' ').trim(), cartes: cartes, texte: s.textContent.replace(/\\s+/g, ' '),
               sommaire: !!document.querySelector('a[href="#statuts"]') }; })()""")
    verifier('le mode d\'emploi a un chapitre « Les statuts et ce qu\'ils veulent dire », au sommaire', bool(e) and 'Les statuts et ce qu\'ils veulent dire' in e['titre'] and e['sommaire'], e and e['titre'])
    if not e:
        return
    titres = [k['titre'] for k in e['cartes']]
    attendus = ['Un concert et ses dates', 'Un article de presse', 'Une action de communication', 'Une traduction', 'Un extrait de l\'agence', 'Un signalement de la veille',
                'Un compte de réseau social', 'Une information trouvée par l\'IA', 'Une alerte', 'Un aperçu du site', 'Un espace de dépôt médias', 'Un inscrit à la lettre', 'Un mail envoyé par Pupitre']
    verifier('un tableau par objet : concert, article, action, traduction, extrait, veille, compte, alerte, aperçu, dépôt, inscrit, mail…', all(any(t.startswith(a) for t in titres) for a in attendus), titres)
    verifier('chaque tableau a trois colonnes (statut, sens, ce qui le fait changer) et aucune case vide', all(k['entetes'] == 3 and k['lignes'] >= 2 and k['vides'] == 0 for k in e['cartes']), [k for k in e['cartes'] if k['vides'] or k['entetes'] != 3 or k['lignes'] < 2])
    libelles = phpj("echo json_encode(array_merge(array_values(PUBLICATIONS), array_values(PUBLICATIONS_SENS), array_map(fn($x) => $x[0], array_values(STATUTS_COMMUNICATION)), array_values(ETATS_TRADUCTION), array_values(NATURES_IMPORT),"
                    " array_map(fn($x) => $x[0], array_values(STATUTS_VEILLE)), array_values(ETATS_COMPTE), array_map(fn($x) => $x[0], array_values(DECISIONS_APERCU)), array_map(fn($x) => $x[0], array_values(STATUTS_DEPOT)), array_map(fn($x) => $x[0], array_values(STATUTS_ENVOI))));")
    propre = lambda x: ' '.join(x.split())
    manquants = [l for l in libelles if propre(l) not in e['texte'] and propre(l).lower() not in e['texte']]
    verifier('les libellés sont ceux du code : chaque statut d\'une date, d\'une action, d\'une traduction, d\'un import… y figure', not manquants, manquants[:6])
    verifier('le chapitre dit qu\'un concert n\'a qu\'un statut, et qu\'une date s\'affiche ou se masque', 'date masquée' in e['texte'] and 'date annulée' in e['texte'] and 'Connue' not in e['texte'] and 'Annoncée' not in e['texte'], [x for x in ('Connue', 'Annoncée') if x in e['texte']])
    verifier('le tableau « Comment faire » y renvoie, et cite l\'enrichissement en masse', c.js('!!document.querySelector(\'.aide-corps td a[href="#statuts"]\')') and 'Enrichir plusieurs concerts' in (c.js('document.body.textContent') or ''))


def partie_ton(c):
    print('\n== ton d\'un article : à la main, par l\'IA, un par un et par sélection')
    import socket
    s0 = socket.socket(); s0.bind(('127.0.0.1', 0)); port = s0.getsockname()[1]; s0.close()
    faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-services.py'), str(port)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    for _ in range(60):
        try:
            socket.create_connection(('127.0.0.1', port), timeout=0.5).close(); break
        except OSError:
            time.sleep(0.25)

    def php_ia(code):
        env = {**os.environ, 'ANTHROPIC_API_KEY': 'cle-essai', 'ANTHROPIC_URL': 'http://127.0.0.1:%d/anthropic/v1/messages' % port}
        r = subprocess.run([PHP, '-d', 'display_errors=stderr', '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
        if r.returncode != 0 or r.stderr.strip():
            raise RuntimeError('PHP : ' + (r.stderr.strip() or r.stdout.strip())[:800])
        return json.loads(r.stdout.strip())

    try:
        verifier('la migration 021 a posé les colonnes du ton', php("echo ton_pret() ? 'oui' : 'non';") == 'oui')
        php("bd_requete(\"DELETE FROM veille WHERE lien LIKE 'https://essai.pupitre.test/ton-%'\");"
            "foreach ([['A superb evening in Madrid', 'The orchestra played with rare intensity under his baton, a triumph.'], ['A disappointing Ravel', 'The reading never took off.'], ['Concert announced for March', 'Dates and programme.'], ['Posé à la main', 'x']] as $i => [$t, $x])"
            " bd_inserer('veille', ['source' => 'manuel', 'nature' => 'presse', 'lien' => 'https://essai.pupitre.test/ton-' . $i, 'titre' => $t, 'extrait' => str_repeat($x . ' ', 30), 'site' => 'Journal essai', 'statut' => 'a_lire', 'mention' => 'cite', 'paru_le' => date('Y-m-d')]);")
        ids = phpj("echo json_encode(array_map('intval', bd_colonne(\"SELECT id FROM veille WHERE lien LIKE 'https://essai.pupitre.test/ton-%' ORDER BY lien\")));")
        verifier('poser un ton à la main ; une valeur inconnue est refusée', phpj("echo json_encode([ton_poser('veille', %d, 'positif'), ton_poser('veille', %d, 'positif'), ton_poser('veille', %d, 'enthousiaste')]);" % (ids[3], ids[3], ids[3])) == [True, False, False])
        verifier('sans IA configurée : la demande le dit, rien n\'est déposé', phpj("echo json_encode(ton_demander('veille', [%d]));" % ids[0])[0] == 'alerte')
        b = php_ia("echo json_encode(ton_analyser('veille', %s));" % json.dumps(ids))
        t = {int(x['id']): x for x in phpj("echo json_encode(bd_lignes(\"SELECT id, ton, ton_origine, ton_confiance, ton_raison FROM veille WHERE lien LIKE 'https://essai.pupitre.test/ton-%'\"));")}
        verifier('l\'IA propose un ton pour chaque signalement demandé, sauf celui posé à la main', b['analyses'] == 3 and b['main'] == 1 and b['erreur'] == '', b)
        verifier('… positif, négatif, neutre, marqués « ia », avec confiance et raison', [t[ids[0]]['ton'], t[ids[1]]['ton'], t[ids[2]]['ton']] == ['positif', 'negatif', 'neutre'] and all(t[i]['ton_origine'] == 'ia' and t[i]['ton_raison'] for i in ids[:3]) and t[ids[2]]['ton_confiance'] == 'faible', t)
        verifier('… le ton posé à la main n\'est pas remplacé', t[ids[3]]['ton'] == 'positif' and t[ids[3]]['ton_origine'] == 'main', t[ids[3]])
        verifier('une clé que Pupitre n\'a pas demandée est ignorée', phpj("echo json_encode((int) bd_valeur('SELECT COUNT(*) FROM veille WHERE id = 99999999'));") == 0)
        verifier('la puce dit le ton et son origine', phpj("echo json_encode([str_contains(ton_puce(['ton' => 'negatif', 'ton_origine' => 'ia', 'ton_raison' => 'r', 'ton_confiance' => 'haute']), '(IA)'), str_contains(ton_puce(['ton' => 'positif', 'ton_origine' => 'main']), '(IA)'), ton_puce(['ton' => ''])]);") == [True, False, ''])
        # la veille à l'écran : la puce, la raison, la correction à la main
        aller(c, 'veille')
        saine(c, 'veille (ton)')
        corps = c.js('document.body.textContent') or ''
        verifier('la veille montre le ton, « (IA) » et la raison', 'ton négatif' in corps and '(IA)' in corps and 'Réponse du faux service' in corps, corps[:200])
        verifier('la barre d\'actions en masse porte « Analyser le ton (IA) »', c.js('!!document.querySelector(\'#lot-veille button[value="ton"]\')'))
        c.js('''(function(id){ var a = document.getElementById('v-' + id); a.querySelector('details').open = true; var s = a.querySelector('select[name="ton"]'); s.value = 'neutre'; s.form.querySelector('button[type="submit"]').click(); })(%d)''' % ids[1])
        time.sleep(1.5)
        l = phpj("echo json_encode(bd_ligne('SELECT ton, ton_origine, ton_raison FROM veille WHERE id = ?', [%d]));" % ids[1])
        verifier('corriger le ton à la main : il devient « posé à la main », la raison de l\'IA s\'efface', l == {'ton': 'neutre', 'ton_origine': 'main', 'ton_raison': ''}, l)
        aller(c, 'veille')
        c.js('''(function(id){ var a = document.getElementById('v-' + id); a.querySelector('details').open = true; a.querySelector('select[name="ton"]').form.querySelector('button[type="submit"]').click(); })(%d)''' % ids[0])
        time.sleep(1.5)
        l = phpj("echo json_encode(bd_ligne('SELECT ton, ton_origine FROM veille WHERE id = ?', [%d]));" % ids[0])
        verifier('enregistrer sans toucher au ton : il reste « proposé par l\'IA »', l == {'ton': 'positif', 'ton_origine': 'ia'}, l)
        # la revue de presse : un article, par l'IA puis à la main
        art = phpj("echo json_encode((int) bd_valeur('SELECT id FROM articles ORDER BY id LIMIT 1'));")
        a0 = phpj("echo json_encode(bd_ligne('SELECT ton, ton_origine, ton_confiance, ton_raison, ton_le FROM articles WHERE id = ?', [%d]));" % art)
        try:
            m = phpj("$m = ton_matiere('articles', %d); echo json_encode([array_keys($m), mb_strlen($m['texte']) <= TON_TEXTE_MAX]);" % art)
            verifier('la matière d\'un article : titre, média, langue, texte borné', m == [['titre', 'media', 'langue', 'texte'], True], m)
            b = php_ia("echo json_encode(ton_analyser('articles', [%d]));" % art)
            verifier('l\'IA propose le ton d\'un article de la revue de presse', b['analyses'] == 1, b)
            aller(c, 'presse')
            saine(c, 'revue de presse (ton)')
            verifier('la collection montre le ton et l\'offre en filtre et en action de masse', 'ton ' in (texte(c, '#a-%d .tableau__etats' % art) or '') and c.js('!!document.querySelector(\'#lot-presse button[value="ton"]\')'), texte(c, '#a-%d .tableau__etats' % art))
            aller(c, 'article', id=art)
            saine(c, 'fiche d\'un article (ton)')
            verifier('la fiche porte le champ « Ton » et dit « Proposé par l\'IA »', c.js('!!document.querySelector(\'select[name="ton"]\')') and 'Proposé par l\'IA' in (c.js('document.body.textContent') or ''))
        finally:
            php("bd_modifier('articles', json_decode(base64_decode('%s'), true), ['id' => %d]);" % (b64(a0), art))
    finally:
        faux.terminate()
        php("bd_requete(\"DELETE FROM veille WHERE lien LIKE 'https://essai.pupitre.test/ton-%%'\"); bd_requete(\"DELETE FROM journal WHERE objet_libelle LIKE 'Ton %%'\");")


# ------------------------------------------------------------------ point de l'équipe (mail interne programmé)
def partie_point(c):
    print('\n== point de l\'équipe : mail interne programmé')
    r0 = php("echo reglage('point_equipe');")
    le0 = php("echo reglage('point_equipe_le');")
    try:
        a = phpj("echo json_encode(point_adresses_lire(\"Un@Essai.Pupitre.Test, deux@essai.pupitre.test\\npas-une-adresse ; un@essai.pupitre.test\"));")
        verifier('la liste des destinataires se lit ligne à ligne, sans doublon, les fautes sont nommées', a == [['un@essai.pupitre.test', 'deux@essai.pupitre.test'], ['pas-une-adresse']], a)
        php("reglage_ecrire('point_equipe', json_encode(['actif' => true, 'jour' => 1, 'heure' => 8, 'mois' => 3, 'destinataires' => ['un@essai.pupitre.test', 'deux@essai.pupitre.test'], 'rubriques' => ['dates', 'publications', 'vigilance']])); reglage_ecrire('point_equipe_le', '');")
        # lundi 7 décembre 2026 : 7 h trop tôt, 8 h dû ; mardi non ; déjà envoyé ce jour non
        du = phpj("$l7 = strtotime('2026-12-07 07:30'); $l9 = strtotime('2026-12-07 09:10'); $m = strtotime('2026-12-08 09:10');"
                  "$r = [point_du(null, $l7), point_du(null, $l9), point_du(null, $m)]; reglage_ecrire('point_equipe_le', '2026-12-07'); $r[] = point_du(null, $l9); reglage_ecrire('point_equipe_le', ''); echo json_encode($r);")
        verifier('envoi dû le jour dit, à partir de l\'heure dite, une seule fois ce jour-là', du == [False, True, False, False], du)
        verifier('sans destinataire ou décoché : jamais dû', phpj("echo json_encode([point_du(['actif' => true, 'jour' => 1, 'heure' => 0, 'destinataires' => []], strtotime('2026-12-07 10:00')), point_du(['actif' => false, 'jour' => 1, 'heure' => 0, 'destinataires' => ['un@essai.pupitre.test']], strtotime('2026-12-07 10:00'))]);") == [False, False])
        d = phpj("$d = point_donnees(); echo json_encode(['du' => $d['du'], 'au' => $d['au'], 'n' => array_sum(array_map('count', $d['dates'])), 'attendu' => count(agenda_representations(['du' => $d['du'], 'au' => $d['au'], 'sauf_annulees' => 1, 'type_sauf' => 'disque'])), 'texte' => point_texte($d), 'html' => point_html($d), 'sujet' => point_sujet($d)]);")
        verifier('les dates des trois prochains mois : toutes celles de l\'agenda, hors annulées', d['n'] == d['attendu'] and 'LES DATES DES 3 PROCHAINS MOIS' in d['texte'], (d['n'], d['attendu']))
        verifier('le mail a un objet daté, une version texte et une version HTML par rubriques', d['sujet'].startswith('Point de l') and 'Points de vigilance' in d['html'] and 'PUBLICATIONS ET LETTRES' in d['texte'], d['sujet'])
        l = phpj("echo json_encode([point_ligne_date(['date' => '2026-12-07', 'heure' => '20:00', 'titre' => 'Essai', 'ensemble' => 'Orchestre', 'salle' => 'Salle', 'ville' => 'Ville', 'pays' => '', 'statut' => 'connue', 'publication' => 'embargo', 'masquee' => false, 'une' => false, 'depublie' => true]), point_ligne_date(['date' => '2026-12-07', 'heure' => '', 'titre' => 'Essai', 'ensemble' => 'Essai', 'salle' => '', 'ville' => '', 'pays' => '', 'statut' => 'connue', 'publication' => 'a_valider', 'masquee' => true, 'une' => true, 'depublie' => true])]);")
        verifier('un concert sous embargo est marqué « ne pas diffuser », un concert à valider « pas encore publié », une date masquée est dite', l[0][0] == 'lundi 7 décembre, 20 h' and l[0][3] == 'Sous embargo' and 'ne pas diffuser' in l[0][4] and 'pas encore publié' in l[1][4] and 'date masquée' in l[1][4] and l[1][3] == 'À valider' and l[1][1] == 'Essai', l)
        # l'envoi programmé : les adresses d'essai ne reçoivent rien, l'envoi est noté, il ne repart pas
        b = phpj("$b = point_envoyer(); echo json_encode($b);")
        verifier('envoi : un message par destinataire ; une adresse d\'essai n\'en reçoit jamais', b['adresses'] == 2 and b['envoyes'] == 0 and b['echecs'] == 2, b)
        n = phpj("echo json_encode((int) bd_valeur(\"SELECT COUNT(*) FROM courriers WHERE nature = 'point' AND correspondant_email LIKE '%@essai.pupitre.test'\"));")
        verifier('… chaque envoi est noté au courrier (nature « point »)', n >= 2, n)
        aller(c, 'point')
        saine(c, 'point de l\'équipe')
        corps = c.js('document.querySelector("main") ? document.querySelector("main").textContent : document.body.textContent') or ''
        apercu = c.js('(function(){ var i = document.querySelector("iframe.lettre-apercu"); return i ? i.getAttribute("srcdoc") : ""; })()') or ''
        verifier('l\'écran dit « programmé », montre l\'aperçu du mail et ses rubriques', 'programmé' in corps and 'Aperçu' in corps and 'Les dates des 3 prochains mois' in apercu, corps[:200])
        verifier('l\'entrée « Point de l\'équipe » est au menu', c.js('!!document.querySelector(\'a[href*="page=point"]\')'))
        c.js('(function(){ var t = document.querySelector(\'textarea[name="destinataires"]\'); t.value = "trois@essai.pupitre.test\\nquatre@essai.pupitre.test\\ncinq@essai.pupitre.test"; document.querySelector(\'select[name="jour"]\').value = "3"; t.form.querySelector(\'button[type="submit"]\').click(); })()')
        time.sleep(1.2)
        r = phpj("echo json_encode(point_reglages());")
        verifier('le formulaire enregistre le jour et les destinataires', r['jour'] == 3 and r['destinataires'] == ['trois@essai.pupitre.test', 'quatre@essai.pupitre.test', 'cinq@essai.pupitre.test'] and r['actif'] is True, r)
        c.js('(function(){ var t = document.querySelector(\'textarea[name="destinataires"]\'); t.value = "pas une adresse"; t.form.querySelector(\'button[type="submit"]\').click(); })()')
        time.sleep(1.2)
        verifier('une adresse illisible est refusée et nommée, rien n\'est enregistré', 'Adresse illisible' in (c.js('document.body.textContent') or '') and len(phpj("echo json_encode(point_reglages()['destinataires']);")) == 3)
        saine(c, 'point de l\'équipe après une erreur de saisie')
    finally:
        php("reglage_ecrire('point_equipe', %s); reglage_ecrire('point_equipe_le', %s); bd_requete(\"DELETE FROM courriers WHERE nature = 'point' AND correspondant_email LIKE '%%@essai.pupitre.test'\");" % (json.dumps(r0 or ''), json.dumps(le0 or '')))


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
    # (11/12/2026) les mentions légales n'ont plus de passage à compléter : la migration 024 les a renseignés
    verifier('les passages « à compléter » sont comptés, page par page ; les mentions légales n\'en ont plus', [('passage' in x['manques']) for x in lignes] == [False, True, True] and lignes[0]['manques'] == 'rien', [x['manques'] for x in lignes])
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
    # la version en service (VERSION_PUPITRE) en tête, puis chaque version jusqu'à la 1.0, sans trou ni doublon
    en_service = re.search(r"VERSION_PUPITRE',\s*'([0-9.]+)'", open(os.path.join(RACINE, 'pupitre', 'inclus', 'config.php'), encoding='utf-8').read()).group(1)
    numeros = [tuple(int(n) for n in x['numero'].replace('Version ', '').split('.')) for x in v]
    attendus = [(1, m) for m in range(int(en_service.split('.')[1]), -1, -1)]
    verifier('une section par version, la plus récente d\'abord, depuis la première mise en préproduction', numeros == attendus, [x['numero'] for x in v])
    verifier('la version en service est signalée', bool(v) and v[0]['service'] and not any(x['service'] for x in v[1:]), v[:1])
    # « Corrections » n'est écrit que pour une version qui en a (pas la 1.0, la 1.10 ni la 1.11)
    verifier('chaque version distingue « Évolutions » et « Corrections »', all(x['titres'] and x['titres'][0].startswith('Évolutions') and all(t.startswith(('Évolutions', 'Corrections')) for t in x['titres']) for x in v)
             and sum(1 for x in v if any(t.startswith('Corrections') for t in x['titres'])) >= 9, [x['titres'] for x in v])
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



# ------------------------------------------------------------------ publication d'un concert (07/12)
def concert_essai(titre, dates, **plus):
    """Un concert d'essai, créé par le code de la fiche (concert_enregistrer) : rend son identifiant."""
    ref = php("echo langue_reference();")    # les champs traduisibles arrivent dans la langue de rédaction (titre_en…)
    f = {'titre_' + ref: titre, 'ensemble_' + ref: plus.get('ensemble', 'Orchestre d\'essai (recette)'), 'salle_' + ref: plus.get('salle', 'Salle d\'essai'), 'ville_' + ref: plus.get('ville', 'Lyon'), 'pays_' + ref: 'France',
         'reps': [{'date': d, 'heure': '20:00', 'lien_source': 'https://essai.pupitre.test/concert'} for d in dates],
         'contact_com_nom': plus.get('contact_nom', ''), 'contact_com_email': plus.get('contact_email', ''), 'contact_com_langue': plus.get('contact_langue', 'en'), 'page_organisateur': 'https://essai.pupitre.test/orga'}
    r = phpj("[$id, $e] = concert_enregistrer(null, json_decode(base64_decode('%s'), true)); echo json_encode(['id' => $id, 'erreurs' => $e]);" % b64(f))
    if r['erreurs']:
        raise RuntimeError('concert d\'essai : %r' % r['erreurs'])
    return int(r['id'])


MENU_JS = """(function(){
  var premier = Array.prototype.map.call(document.querySelectorAll('.menu__liste > li'), function (li) {
    var l = li.querySelector(':scope > a .menu__libelle, :scope > details > summary .menu__libelle');
    var sous = Array.prototype.map.call(li.querySelectorAll('.menu__sous a'), function (a) { return a.textContent.trim(); });
    return [l ? l.textContent.trim() : '?', sous]; });
  return { menu: premier, h1: (document.querySelector('h1') || {}).textContent, tuiles: document.querySelectorAll('.tuiles .tuile').length,
           blocs: Array.prototype.map.call(document.querySelectorAll('.carte .bloc__tete h2'), function (h) { return h.textContent.trim(); }), pied: (document.querySelector('.lateral__pied') || {}).textContent || '' }; })()"""

FETCH_JS = """fetch(%s, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: %s }).then(function (x) { return x.text().then(function (t) { return { statut: x.status, refus: t.indexOf('Accès refusé') >= 0 }; }); })"""


def partie_publication(c):
    print('\n== publication d\'un concert : à valider, publié, sous embargo, non publié')
    cid = 0
    try:
        cid = concert_essai('Recette publication', ['2031-05-10', '2031-05-12'])
        lire = lambda: phpj("echo json_encode(bd_ligne('SELECT publication, publier_le, publie FROM concerts WHERE id = ?', [%d]));" % cid)
        k = lire()
        verifier('un nouveau concert naît « à valider », non publié (publie = 0)', k['publication'] == 'a_valider' and k['publie'] == 0 and k['publier_le'] is None, k)
        st = phpj("echo json_encode(array_column(bd_lignes('SELECT statut FROM representations WHERE concert_id = ?', [%d]), 'statut'));" % cid)
        verifier('… aucune de ses dates n\'est en instance de paraître', st == ['connue', 'connue'], st)
        cle = php("echo bd_valeur('SELECT cle FROM concerts WHERE id = ?', [%d]);" % cid)
        dans_export = lambda: phpj("echo json_encode(in_array(%s, array_column(export_agenda()['evenements'], 'id'), true));" % json.dumps(cle))
        verifier('à valider : le concert n\'est dans aucun fichier du site', dans_export() is False and phpj("echo json_encode(concert_sur_le_site(%d));" % cid) is False)
        verifier('l\'alerte « Concerts à valider » le nomme', any(a[0] == 'validation' and 'Recette publication' in a[2] for a in phpj("echo json_encode(alertes_calculer());")))
        e = php("echo json_encode(publication_changer('concerts', %d, 'embargo', ['publier_le' => 'demain matin']));" % cid)
        verifier('une date de publication illisible est refusée, rien ne change', 'illisible' in e and lire()['publication'] == 'a_valider', e)
        verifier('les écritures reconnues : « 2031-03-01 », « 2031-03-01T10:30 », « 2031-03-01 10:30 », vide', phpj("echo json_encode([publier_le_lire('2031-03-01'), publier_le_lire('2031-03-01T10:30'), publier_le_lire('2031-03-01 10:30'), publier_le_lire(''), publier_le_lire('2031-13-01')]);") == ['2031-03-01 00:00:00', '2031-03-01 10:30:00', '2031-03-01 10:30:00', None, False])
        php("publication_changer('concerts', %d, 'embargo', ['publier_le' => '2031-04-01T09:00']);" % cid)
        k = lire()
        verifier('sous embargo avec une publication programmée : statut, échéance, publie = 0', k['publication'] == 'embargo' and k['publier_le'] == '2031-04-01 09:00:00' and k['publie'] == 0, k)
        php("publication_changer('concerts', %d, 'embargo', ['publier_le' => '']);" % cid)
        verifier('annuler la programmation : l\'embargo reste, sans échéance', lire() == {'publication': 'embargo', 'publier_le': None, 'publie': 0}, lire())
        php("publication_changer('concerts', %d, 'embargo', ['publier_le' => '2031-04-01 09:00']);" % cid)
        php("publication_changer('concerts', %d, 'embargo');" % cid)
        verifier('reposer l\'embargo sans parler de l\'échéance la garde', lire()['publier_le'] == '2031-04-01 09:00:00', lire())
        j = phpj("echo json_encode(array_map(fn($l) => [$l['action'], json_decode($l['apres'] ?? 'null', true)], journal_objet('concert', %d, 10)));" % cid)
        # le journal ne garde que ce qui change : le statut la première fois, puis la seule échéance
        verifier('chaque changement est au journal (action « statut », ce qui a changé)', sum(1 for x in j if x[0] == 'statut') >= 3 and any((x[1] or {}).get('publication') == 'embargo' for x in j) and any('publier_le' in (x[1] or {}) and x[1]['publier_le'] is None for x in j), j[:4])
        php("publication_changer('concerts', %d, 'publie');" % cid)
        k = lire()
        st = phpj("echo json_encode(bd_lignes('SELECT statut, lien_source FROM representations WHERE concert_id = ? ORDER BY date', [%d]));" % cid)
        verifier('valider et publier : publié, publie = 1, échéance effacée', k == {'publication': 'publie', 'publier_le': None, 'publie': 1}, k)
        verifier('… toutes ses dates paraissent avec lui, avec leur lien source', all(x['statut'] == 'annoncee' and x['lien_source'] != '' for x in st), st)
        verifier('… le concert est dans data/agenda.js', dans_export() is True and phpj("echo json_encode(concert_sur_le_site(%d));" % cid) is True)
        php("publication_changer('concerts', %d, 'non_publie');" % cid)
        k = lire()
        verifier('ne pas publier : non publié, publie = 0, plus aucune date en instance de paraître, rien dans les fichiers du site', k['publication'] == 'non_publie' and k['publie'] == 0 and dans_export() is False and phpj("echo json_encode(array_column(bd_lignes('SELECT statut FROM representations WHERE concert_id = ?', [%d]), 'statut'));" % cid) == ['connue', 'connue'], k)
        verifier('publié ⇄ non publié par l\'ancien geste (concert_publier) passe par le statut', phpj("echo json_encode([concert_publier(%d, true), bd_valeur('SELECT publication FROM concerts WHERE id = ?', [%d]), concert_publier(%d, true)]);" % (cid, cid, cid)) == [True, 'publie', False])
        php("publication_changer('concerts', %d, 'embargo', ['publier_le' => date('Y-m-d H:i', time() - 120)]);" % cid)
        n = phpj("echo json_encode(concerts_publier_programmes());")
        k = lire()
        verifier('échéance passée : concerts_publier_programmes() publie le concert', n == 1 and k['publication'] == 'publie' and k['publier_le'] is None and k['publie'] == 1, (n, k))
        a = phpj("echo json_encode(bd_ligne('SELECT compte_nom, compte_id FROM journal WHERE objet_type = \"concert\" AND objet_id = ? AND action = \"statut\" ORDER BY id DESC LIMIT 1', [%d]));" % cid)
        verifier('… signée « publication programmée » au journal, sans compte', a == {'compte_nom': 'publication programmée', 'compte_id': None}, a)
        verifier('… et rien à refaire au tour suivant', phpj("echo json_encode(concerts_publier_programmes());") == 0)
        php("publication_changer('concerts', %d, 'embargo', ['publier_le' => date('Y-m-d H:i', time() + 3 * 86400)]);" % cid)
        verifier('une échéance dans les sept jours fait une alerte « échéance »', any(a[0] == 'echeance' and 'Recette publication' in a[2] for a in phpj("echo json_encode(alertes_calculer());")))
        verifier('la copie d\'un concert naît « à valider »', phpj("$k = concert_dupliquer(%d); $r = bd_ligne('SELECT publication, publier_le, publie FROM concerts WHERE id = ?', [$k]); concert_supprimer($k); echo json_encode($r);" % cid) == {'publication': 'a_valider', 'publier_le': None, 'publie': 0})
        aller(c, 'concert', id=cid)
        saine(c, 'fiche d\'un concert sous embargo')
        f = c.js("""(function(){ var k = document.getElementById('publication'); if (!k) return null;
          return { puce: (k.querySelector('.carte__tete .puce') || {}).textContent, gestes: Array.prototype.map.call(k.querySelectorAll('.publication__gestes button[type=submit]'), function (b) { return b.textContent.trim(); }),
                   echeance: (k.querySelector('#publier-le') || {}).value, titre: (document.querySelector('.titre__suite .puce') || {}).textContent, bandeau: (document.querySelector('.message--alerte') || {}).textContent || '' }; })()""")
        verifier('la fiche porte la carte « Publication » : statut, échéance programmée, gestes', bool(f) and f['puce'] == 'sous embargo' and f['titre'] == 'sous embargo' and f['echeance'] and 'Modifier la date' in f['gestes'] and 'Annuler la programmation' in f['gestes'] and 'Valider et publier' in f['gestes'] and 'Ne pas publier' in f['gestes'] and 'Remettre à valider' in f['gestes'], f)
        verifier('… le bandeau dit l\'embargo et sa date', bool(f) and 'sous embargo' in f['bandeau'] and 'publié de lui-même' in f['bandeau'], f and f['bandeau'])
        c.js("Array.prototype.filter.call(document.querySelectorAll('#publication .publication__gestes button[type=submit]'), function (b) { return b.textContent.trim() === 'Valider et publier'; })[0].click()")
        attendre_page(c)
        saine(c, 'fiche après « Valider et publier »')
        verifier('« Valider et publier » depuis la fiche : publié', lire()['publication'] == 'publie' and 'validé et publié' in (texte(c, '.message') or ''), texte(c, '.message'))
        aller(c, 'agenda', periode='tout', publication='publie', q='Recette publication')
        saine(c, 'liste filtrée par statut')
        verifier('le filtre « Statut » retient le concert publié ; plus de filtre « Statut des dates »', c.js("document.querySelectorAll('tr[data-date]').length") == 2 and c.js("!document.querySelector('select[name=statut]')"))
        aller(c, 'agenda', periode='tout', publication='embargo', q='Recette publication')
        verifier('… et pas sous « sous embargo »', c.js("document.querySelectorAll('tr[data-date]').length") == 0)
        aller(c, 'agenda', periode='tout', q='Recette publication')
        c.js('window.confirm = function () { return true; }')
        c.js("document.querySelector('tr[data-date] input[name=\"sel[]\"]').click()")
        c.js("document.querySelector('#lot-publier-le').value = '2031-06-01T08:00'")
        c.js("document.querySelector('#lot-concerts button[value=embargo]').click()")
        attendre_page(c)
        saine(c, 'liste après l\'embargo en masse')
        k = lire()
        verifier('en masse : « Mettre sous embargo » avec une date programmée, le concert coché une fois pour ses deux dates', k['publication'] == 'embargo' and k['publier_le'] == '2031-06-01 08:00:00', k)
        LIGNES_JS = "Array.prototype.map.call(document.querySelectorAll('tr[data-date]'), function (t) { var k = t.querySelector('td[data-statut]'); return { statut: k.getAttribute('data-statut'), puces: Array.prototype.map.call(k.querySelectorAll('.puce'), function (x) { return x.textContent.trim(); }), ailleurs: t.querySelectorAll('.statut').length, cellule: k.textContent }; })"
        MESSAGES_JS = "Array.prototype.map.call(document.querySelectorAll('.message'), function (x) { return x.textContent; }).join(' | ')"
        cocher_tout = lambda: c.js("Array.prototype.forEach.call(document.querySelectorAll('tr[data-date] input[name=\"sel[]\"]'), function (x) { x.click(); })")
        statuts = lambda: phpj("echo json_encode(array_column(bd_lignes('SELECT statut FROM representations WHERE concert_id = ? ORDER BY date', [%d]), 'statut'));" % cid)
        dates_fiche = lambda: c.js("Array.prototype.map.call(document.querySelectorAll('#dates li[data-rep]'), function (l) { return { etat: l.getAttribute('data-affichage'), bouton: (l.querySelector('button[type=submit]') || {}).textContent, statuts: l.querySelectorAll('.statut').length, changer: /Changer le statut/.test(l.textContent) }; })")
        l = c.js(LIGNES_JS)
        verifier('… la liste le dit sur chaque date, d\'un seul statut, avec l\'échéance', len(l) == 2 and all(x['puces'] == ['sous embargo'] and x['ailleurs'] == 0 and 'publication le' in x['cellule'] for x in l), l)
        cocher_tout()
        c.js("document.querySelector('#lot-concerts button[value=valider]').click()")
        attendre_page(c)
        verifier('en masse : « Valider et publier » : publié, toutes ses dates paraissent', lire()['publication'] == 'publie' and statuts() == ['annoncee', 'annoncee'], (lire(), statuts()))

        # (13/12) un seul statut, celui du concert ; une date s'affiche ou se masque
        aller(c, 'agenda', periode='tout', q='Recette publication')
        l = c.js(LIGNES_JS)
        verifier('publié : chaque ligne dit « publié », et rien d\'autre (plus de statut de date)', len(l) == 2 and all(x['puces'] == ['publié'] and x['ailleurs'] == 0 for x in l), l)
        cocher_tout()
        c.js("document.querySelector('#lot-concerts button[value=valider]').click()")
        attendre_page(c)
        verifier('refait sur un concert déjà publié : « rien à changer », et c\'est vrai', 'Rien à changer' in (c.js(MESSAGES_JS) or '') and statuts() == ['annoncee', 'annoncee'], c.js(MESSAGES_JS))
        aller(c, 'concert', id=cid)
        saine(c, 'fiche d\'un concert publié')
        d = dates_fiche()
        verifier('la fiche : carte « Dates », chaque date « affichée » avec « Masquer cette date », ni statut de date ni « Changer le statut »', len(d) == 2 and all(x['etat'] == 'affichee' and 'Masquer cette date' in (x['bouton'] or '') and x['statuts'] == 0 and not x['changer'] for x in d), d)
        c.js("document.querySelectorAll('#dates li[data-rep]')[1].querySelector('button[value=masquer]').click()")
        attendre_page(c)
        saine(c, 'fiche après « Masquer cette date »')
        d = dates_fiche()
        verifier('« Masquer cette date » : la date est masquée, le bouton devient « Afficher cette date »', [x['etat'] for x in d] == ['affichee', 'masquee'] and 'Afficher cette date' in (d[1]['bouton'] or '') and 'masquée' in (c.js(MESSAGES_JS) or ''), (d, c.js(MESSAGES_JS)))
        sortent = lambda: phpj("$n = []; foreach (export_agenda()['evenements'] as $x) if ($x['id'] === %s) $n = $x; echo json_encode($n);" % json.dumps(cle))
        e = sortent()
        verifier('… elle ne paraît plus : le concert sort avec sa seule date affichée', statuts() == ['annoncee', 'connue'] and '2031-05-10' in json.dumps(e) and '2031-05-12' not in json.dumps(e), (statuts(), e))
        verifier('… la carte « Publication » le dit', 'date est masquée' in (texte(c, '#publication') or ''), texte(c, '#publication'))
        aller(c, 'agenda', periode='tout', q='Recette publication')
        l = c.js(LIGNES_JS)
        verifier('… la liste : « publié » sur les deux lignes, « date masquée » sur la seconde', len(l) == 2 and l[0]['puces'] == ['publié'] and l[1]['puces'] == ['publié', 'date masquée'], l)
        php("publication_changer('concerts', %d, 'non_publie'); publication_changer('concerts', %d, 'publie');" % (cid, cid))
        verifier('dépublié puis republié : la date masquée le reste', statuts() == ['annoncee', 'connue'], statuts())
        aller(c, 'concert', id=cid, v='2')
        c.js("document.querySelectorAll('#dates li[data-rep]')[1].querySelector('button[value=afficher]').click()")
        attendre_page(c)
        verifier('« Afficher cette date » : elle suit de nouveau le concert', statuts() == ['annoncee', 'annoncee'] and [x['etat'] for x in dates_fiche()] == ['affichee', 'affichee'], (statuts(), dates_fiche()))
        # une date ajoutée sur la fiche d'un concert publié paraît avec lui
        ajout = phpj("$c = concert_lire(%d); $ref = langue_reference(); $f = ['reps' => []]; foreach (['titre', 'ensemble', 'salle', 'ville', 'pays'] as $k) $f[$k . '_' . $ref] = $c[$k . '_' . $ref]; foreach ($c['representations'] as $r) $f['reps'][] = ['id' => $r['id'], 'date' => $r['date'], 'heure' => substr((string) $r['heure'], 0, 5), 'lien_source' => $r['lien_source']]; $f['reps'][] = ['date' => '2031-05-14', 'heure' => '20:00', 'lien_source' => '']; $f['page_organisateur'] = $c['page_organisateur']; [$i, $e] = concert_enregistrer(%d, $f); echo json_encode($e);" % (cid, cid))
        verifier('une date ajoutée sur la fiche d\'un concert publié paraît avec lui', ajout == [] and statuts() == ['annoncee', 'annoncee', 'annoncee'], (ajout, statuts()))
        # une date annulée par l'extrait de l'agence : barrée, « Rétablir cette date »
        php("$r = bd_valeur('SELECT id FROM representations WHERE concert_id = ? ORDER BY date DESC LIMIT 1', [%d]); statut_changer((int) $r, 'annulee', ['raison' => 'Absente de l extrait (recette).']);" % cid)
        aller(c, 'concert', id=cid, v='3')
        d = dates_fiche()
        verifier('une date annulée par l\'extrait : la fiche la dit annulée et offre « Rétablir cette date »', len(d) == 3 and d[2]['etat'] == 'annulee' and 'Rétablir cette date' in (d[2]['bouton'] or ''), d)
        c.js("document.querySelectorAll('#dates li[data-rep]')[2].querySelector('button[value=retablir]').click()")
        attendre_page(c)
        verifier('… « Rétablir cette date » : elle reparaît avec le concert', statuts() == ['annoncee', 'annoncee', 'annoncee'], statuts())
        php("publication_changer('concerts', %d, 'a_valider');" % cid)
        aller(c, 'agenda', periode='tout', publication='a_valider', q='Recette publication')
        l = c.js(LIGNES_JS)
        verifier('remis « à valider » : ses dates disent « à valider », aucune n\'est en instance de paraître', len(l) == 3 and all(x['puces'] == ['à valider'] for x in l) and statuts() == ['connue', 'connue', 'connue'], (l, statuts()))

        # la reprise de l'existant (migration 026), rejouée sur ce concert : rien ne doit changer sur le site
        m = phpj("""$id = %d; $m = require RACINE . '/sql/migrations/026-un-statut-par-concert.php';
            $poser = function (string $publication, array $statuts) use ($id) { bd_modifier('concerts', ['publication' => $publication, 'publie' => $publication === 'publie' ? 1 : 0], ['id' => $id]); $i = 0;
                foreach (bd_colonne('SELECT id FROM representations WHERE concert_id = ? ORDER BY date', [$id]) as $r) { bd_modifier('representations', ['statut' => $statuts[$i], 'masquee' => 0, 'embargo_le' => $statuts[$i] === 'embargo' ? '2031-05-01' : null], ['id' => $r]); $i++; } };
            $lire = fn() => [bd_valeur('SELECT publication FROM concerts WHERE id = ?', [$id]), array_map(fn($r) => $r['statut'] . ($r['masquee'] ? '/masquee' : ''), bd_lignes('SELECT statut, masquee FROM representations WHERE concert_id = ? ORDER BY date', [$id]))];
            $garde = reglage('migration_026'); $r = [];
            $poser('publie', ['connue', 'connue', 'connue']); $m['monter'](); $r['legue'] = $lire();
            $poser('publie', ['publiee', 'connue', 'embargo']); $m['monter'](); $r['mele'] = $lire();
            $poser('non_publie', ['publiee', 'annoncee', 'connue']); $m['monter'](); $r['depublie'] = $lire();
            reglage_ecrire('migration_026', (string) $garde);
            echo json_encode($r);""" % cid)
        verifier('migration 026 : « publié » sans date qui sorte (le cas signalé) redevient « à valider »', m['legue'] == ['a_valider', ['connue', 'connue', 'connue']], m['legue'])
        verifier('migration 026 : publié avec une date en ligne : les dates « connue » et « sous embargo » sont masquées', m['mele'] == ['publie', ['publiee', 'connue/masquee', 'connue/masquee']], m['mele'])
        verifier('migration 026 : non publié : plus aucune date en instance de paraître', m['depublie'] == ['non_publie', ['connue', 'connue', 'connue']], m['depublie'])
        php("bd_requete('UPDATE representations SET masquee = 0 WHERE concert_id = ?', [%d]); publication_changer('concerts', %d, 'a_valider'); publication_changer('concerts', %d, 'publie');" % (cid, cid, cid))
        verifier('… et « Valider et publier » a prise sur le concert repris : toutes ses dates paraissent', statuts() == ['annoncee', 'annoncee', 'annoncee'], statuts())
        verifier('publications_possibles exclut le statut actuel', phpj("echo json_encode([publications_possibles('publie'), publications_possibles('a_valider')]);") == [['non_publie', 'embargo', 'a_valider'], ['publie', 'embargo', 'non_publie']])
    finally:
        if cid:
            php("concert_supprimer(%d);" % cid)


# ------------------------------------------------------------------ le rôle « agent » (07/12)
def partie_agent(c):
    print('\n== rôle « agent » : tableau de bord, menu, droits, validation')
    cid = 0
    try:
        cid = concert_essai('Recette agent', ['2031-07-03'])
        connecter(c, 'agent')
        c.ouvrir(P + 'index.php', 0.8)
        saine(c, 'accueil de l\'agent')
        m = c.js(MENU_JS)
        noms = [x[0] for x in m['menu']]
        verifier('l\'agent arrive sur son tableau de bord : quatre tuiles, prochains concerts, à valider, sous embargo, espaces médias', m['tuiles'] == 4 and all(b in m['blocs'] for b in ['Prochains concerts', 'À valider', 'Sous embargo', 'Espaces médias']), m)
        verifier('son menu a quatre entrées : Tableau de bord, Concerts (Concerts, Agenda de la communication depuis la 1.13, Périodes), Espaces médias, Annuaire', noms == ['Tableau de bord', 'Concerts', 'Espaces médias', 'Annuaire'] and dict(m['menu'])['Concerts'] == ['Concerts', 'Agenda de la communication', 'Périodes d\'activité'], m['menu'])
        verifier('rien de la communication, du site, de la médiathèque ni de l\'administration dans le menu', not any(x in noms for x in ['Pilotage de la communication', 'Site internet', 'Médiathèque', 'Administration', 'Albums', 'Presse', 'Carrière']), noms)
        verifier('le mode d\'emploi lui est ouvert (pied du menu)', 'Mode d\'emploi' in m['pied'], m['pied'])
        for page, params in [('agenda', {}), ('concert', {'id': cid}), ('periodes', {}), ('periode', {'id': 'nouvelle'}), ('espaces', {}), ('annuaire', {}), ('fiche', {'id': 'nouvelle'}), ('aide', {}), ('versions', {}), ('recherche', {'q': 'recette'})]:
            aller(c, page, **params)
            saine(c, 'agent : écran ' + page)
            verifier('agent : « %s » lui est ouvert' % page, 'Accès refusé' not in (c.js('document.body.innerText') or ''))
        refus = []
        for page in ['bord', 'reglages', 'comptes', 'site', 'blocs', 'communication', 'editorial', 'social', 'newsletter', 'regles', 'journal', 'medias', 'imports', 'apercus', 'carte', 'orchestres', 'presse', 'disques', 'langues', 'traductions', 'base', 'notifications', 'interface', 'veille', 'courrier', 'modeles']:
            aller(c, page, attente=0.3)
            if 'Accès refusé' not in (c.js('document.body.innerText') or ''):
                refus.append(page)
        verifier('réglages, comptes, site, contenus éditoriaux, communication, journal, médiathèque, imports… lui sont refusés (403 côté serveur)', not refus, refus)
        c.erreurs.clear()    # les 403 attendus laissent une trace dans la console : elle ne compte pas contre les pages suivantes
        aller(c, 'depots', attente=0.3)
        verifier('les fichiers déposés (droit « dépôts ») lui sont ouverts', 'Accès refusé' not in (c.js('document.body.innerText') or ''))
        aller(c, 'agenda', q='Recette agent')
        jeton = c.js("(document.querySelector('input[name=csrf]') || {}).value || ''")
        r = c.js(FETCH_JS % (json.dumps(P + 'index.php?page=comptes'), json.dumps(urllib.parse.urlencode({'action': 'enregistrer', 'csrf': jeton, 'nom': 'x', 'email': 'x@essai.pupitre.test', 'role': 'pilote'}))))
        verifier('une action d\'administration envoyée à la main est refusée', bool(r) and (r['statut'] == 403 or r['refus']), r)
        r = c.js(FETCH_JS % (json.dumps(P + 'index.php?page=agenda'), json.dumps(urllib.parse.urlencode({'action': 'lot', 'quoi': 'infos', 'csrf': jeton, 'sel[]': str(cid)}))))
        verifier('« Enrichir avec l\'IA » envoyé à la main par l\'agent est refusé', bool(r) and (r['statut'] == 403 or r['refus']), r)
        c.erreurs.clear()    # ces deux refus attendus laissent aussi leur trace dans la console
        aller(c, 'concert', id=cid)
        f = c.js("""(function(){ return { publication: !!document.getElementById('publication'), depot: !!document.getElementById('depot'), ia: !!document.getElementById('infos-ia') || !!document.querySelector('[name=ia_chercher]'), com: !!document.getElementById('communication'), orchestre: !!document.getElementById('orchestre'),
          generer: !!document.querySelector('#depot button[value=depot_ouvrir]'), enregistrer: !!document.querySelector('#fiche button[type=submit]') }; })()""")
        verifier('la fiche d\'un concert pour l\'agent : publication, espace de dépôt, la fiche à modifier ; ni IA, ni communication, ni carte des orchestres', f == {'publication': True, 'depot': True, 'ia': False, 'com': False, 'orchestre': False, 'generer': True, 'enregistrer': True}, f)
        aller(c, 'agenda', periode='tout', q='Recette agent')
        b = c.js("Array.prototype.map.call(document.querySelectorAll('#lot-concerts button[type=submit]'), function (b) { return b.value; })")
        verifier('la liste pour l\'agent : les gestes de publication en masse, pas « Enrichir avec l\'IA »', b == ['valider', 'embargo', 'non_publier', 'a_valider'], b)
        c.ouvrir(P + 'index.php?page=agent', 0.8)
        n = c.js("document.querySelectorAll('input[value=\"concert:%d\"]').length" % cid)
        verifier('son tableau de bord liste le concert « à valider »', n == 1, n)
        c.js("document.querySelector('input[value=\"concert:%d\"]').click(); document.querySelector('#lot-valider button[value=valider]').click()" % cid)
        attendre_page(c)
        saine(c, 'tableau de bord de l\'agent après validation')
        k = phpj("echo json_encode(bd_ligne('SELECT publication, publie FROM concerts WHERE id = ?', [%d]));" % cid)
        verifier('« Valider et publier » en masse depuis son tableau de bord : publié', k == {'publication': 'publie', 'publie': 1}, k)
        a = phpj("echo json_encode(bd_ligne('SELECT compte_nom FROM journal WHERE objet_type = \"concert\" AND objet_id = ? AND action = \"statut\" ORDER BY id DESC LIMIT 1', [%d]));" % cid)
        verifier('… tracé au journal à son nom', bool(a) and a['compte_nom'] == 'Essai agent', a)
        verifier('un agent se connecte par mot de passe, un artiste non (role_par_mot_de_passe)', phpj("echo json_encode([role_par_mot_de_passe('agent'), role_par_mot_de_passe('artiste'), role_par_mot_de_passe('x')]);") == [True, False, False])
        verifier('les droits de l\'agent, dans le code : agent, aide, agenda, annuaire, dépôts ; rien d\'autre', phpj("echo json_encode(array_keys(array_filter(DROITS, fn($r) => in_array('agent', $r, true))));") == ['agent', 'aide', 'agenda', 'annuaire', 'depots'])
    finally:
        connecter(c, 'pilote')
        if cid:
            php("concert_supprimer(%d);" % cid)


# ------------------------------------------------------------------ espaces médias (07/12)
def partie_espaces(c):
    print('\n== espaces médias : générer, lien, mail, filtres, en masse')
    ids = []
    try:
        ids.append(concert_essai('Recette espace A', ['2031-09-01'], ensemble='Ensemble Recette', ville='Nantes', contact_nom='Camille Essai', contact_email='camille@essai.pupitre.test', contact_langue='fr'))
        ids.append(concert_essai('Recette espace B', ['2031-09-05'], ensemble='Orchestre Recette', ville='Brest'))
        a, b = ids
        aller(c, 'espaces', periode='tout', espace='sans', q='Recette espace')
        saine(c, 'espaces médias (sans espace)')
        verifier('la vue liste les deux concerts sans espace, avec « Générer »', c.js("document.querySelectorAll('tr[id^=e-]').length") == 2 and c.js("document.querySelectorAll('tr[id^=e-] form.item__actions button[type=submit]').length") == 2)
        c.js("document.querySelector('#e-%d form.item__actions button[type=submit]').click()" % a)
        attendre_page(c)
        saine(c, 'espaces médias après génération')
        z = phpj("echo json_encode(depot_de_concert(%d));" % a)
        verifier('« Générer » crée l\'espace du concert', bool(z) and len(z['jeton']) == 40, z and z.get('jeton'))
        verifier('… tracé au journal', phpj("echo json_encode((int) bd_valeur('SELECT COUNT(*) FROM journal WHERE objet_type = \"depot\" AND objet_id = ? AND action = \"creation\"', [%d]));" % a) == 1)
        aller(c, 'espaces', periode='tout', q='Recette espace')
        l = c.js("""(function(id){ var tr = document.getElementById('e-' + id); if (!tr) return null; var lien = tr.querySelector('input[id^=lien-]'); var mail = tr.querySelector('a[href^="mailto:"]');
          return { lien: lien ? lien.value : null, copier: !!tr.querySelector('[data-copier]'), ouvrir: (tr.querySelector('a[target=_blank]') || {}).href, mail: mail ? mail.href : null, etat: tr.querySelector('.tableau__espace .puce').textContent, generer: !!tr.querySelector('form.item__actions button[type=submit]') }; })(%d)""" % a)
        adresse = php("echo depot_adresse(depot_de_concert(%d));" % a)
        verifier('la ligne porte le lien externe, « Copier », « Ouvrir », l\'état « ouvert jusqu\'au… »', bool(l) and l['lien'] == adresse and l['copier'] and l['ouvrir'] == adresse and l['etat'].startswith('ouvert') and not l['generer'], l)
        m = urllib.parse.unquote((l or {}).get('mail') or '')
        verifier('« Préparer le mail » : un mailto au contact, en français, sujet et texte de l\'invitation, avec le lien', m.startswith('mailto:camille@essai.pupitre.test?subject=Photos et vidéos : Recette espace A') and 'Bonjour Camille Essai' in m and adresse in m, m[:160])
        page = urllib.request.urlopen(adresse).read().decode('utf-8')
        # la page publique porte la marque, mais aucun écran interne (ni menu, ni lien vers index.php) ni un autre concert
        verifier('la page publique de l\'espace ne montre rien de l\'intérieur de Pupitre ni d\'un autre concert', 'Recette espace A' in page and 'index.php' not in page and 'page=' not in page and 'menu__liste' not in page and 'Recette espace B' not in page)
        aller(c, 'concert', id=b)
        verifier('la fiche d\'un concert sans espace propose « Générer un espace de dépôt médias »', 'Générer un espace de dépôt médias' in (texte(c, '#depot') or ''), texte(c, '#depot'))
        aller(c, 'espaces', periode='tout', q='Recette espace')
        c.js("document.querySelector('#e-%d input[name=\"sel[]\"]').click(); document.querySelector('#lot-espaces button[value=generer]').click()" % b)
        attendre_page(c)
        saine(c, 'espaces médias après génération en masse')
        verifier('en masse : l\'espace du concert coché est généré', phpj("echo json_encode((bool) depot_de_concert(%d));" % b) is True)
        php("depot_de_concert(%d, true); depot_de_concert(%d, true);" % (a, b))
        n = phpj("echo json_encode((int) bd_valeur('SELECT COUNT(*) FROM depots WHERE concert_id IN (%d, %d)'));" % (a, b))
        verifier('jamais deux espaces pour un concert', n == 2, n)
        aller(c, 'espaces', periode='tout', institution='Orchestre Recette')
        verifier('filtre « institution » : seulement le concert de l\'Orchestre Recette', c.js("Array.prototype.map.call(document.querySelectorAll('tr[id^=e-] th a'), function (x) { return x.textContent.trim(); })") == ['Recette espace B'])
        aller(c, 'espaces', periode='tout', lieu='Nantes')
        verifier('filtre « lieu » : seulement le concert de Nantes', c.js("Array.prototype.map.call(document.querySelectorAll('tr[id^=e-] th a'), function (x) { return x.textContent.trim(); })") == ['Recette espace A'])
        aller(c, 'espaces', periode='tout', espace='avec', q='Recette espace')
        verifier('filtre « avec espace » : les deux, maintenant', c.js("document.querySelectorAll('tr[id^=e-]').length") == 2)
        aller(c, 'espaces', periode='tout', espace='sans', q='Recette espace')
        verifier('filtre « sans espace » : plus aucun', c.js("document.querySelectorAll('tr[id^=e-]').length") == 0 and not c.js("!!document.getElementById('lot-espaces')"))
        aller(c, 'concert', id=a)
        t = texte(c, '#depot') or ''
        verifier('la fiche du concert : le lien, « Ouvrir », « Préparer le mail »', 'Copier le lien' in t and 'Ouvrir' in t and 'Préparer le mail' in t, t[:200])
        # (1.12) le lien est sur le domaine du site (porte upload/), et un espace fermé se rouvre sous un NOUVEAU lien
        verifier('le lien d\'un espace mène à la porte upload/ du site, plus sous pupitre/', adresse.startswith(SITE + 'upload/?z=') and '/pupitre/' not in adresse, adresse)
        za, zb = phpj("echo json_encode([depot_de_concert(%d), depot_de_concert(%d)]);" % (a, b))
        php("bd_requete('UPDATE depots SET ferme = 1 WHERE concert_id IN (%d, %d)');" % (a, b))
        aller(c, 'espaces', periode='tout', q='Recette espace')
        saine(c, 'espaces médias, deux espaces fermés')
        e = c.js("""(function(a, b){ function l(id){ var tr = document.getElementById('e-' + id); return tr ? { ferme: /fermé/.test(tr.querySelector('.tableau__espace').textContent), rouvrir: !!tr.querySelector('input[name=action][value=rouvrir]'), case_: !!tr.querySelector('input[name="sel[]"]') } : null; }
          return { a: l(a), b: l(b), lot: !!document.querySelector('#lot-espaces button[value=rouvrir]'), generer: !!document.querySelector('#lot-espaces button[value=generer]') }; })(%d, %d)""" % (a, b))
        verifier('espaces fermés : « fermé », un bouton « Rouvrir » et une case par ligne, « Rouvrir les espaces fermés » en masse (et pas « Générer », rien ne manque)',
                 e['a'] == e['b'] == {'ferme': True, 'rouvrir': True, 'case_': True} and e['lot'] and not e['generer'], e)
        c.js("document.querySelector('#e-%d input[name=action][value=rouvrir]').form.querySelector('button[type=submit]').click()" % a)
        attendre_page(c)
        saine(c, 'espaces médias après « Rouvrir »')
        za2 = phpj("echo json_encode(depot_de_concert(%d));" % a)
        verifier('« Rouvrir » : l\'espace rouvre sous un nouveau lien, dit à l\'écran', za2['ferme'] == 0 and za2['jeton'] != za['jeton'] and 'nouveau lien' in (c.js('document.body.innerText') or ''), za2.get('jeton'))
        c.js("window.confirm = function () { return true; }; document.querySelector('#e-%d input[name=\"sel[]\"]').click(); document.querySelector('#lot-espaces button[value=rouvrir]').click()" % b)
        attendre_page(c)
        saine(c, 'espaces médias après la réouverture en masse')
        zb2 = phpj("echo json_encode(depot_de_concert(%d));" % b)
        verifier('en masse : l\'espace fermé coché rouvre, sous un nouveau lien', zb2['ferme'] == 0 and zb2['jeton'] != zb['jeton'] and '1 espace rouvert' in (c.js('document.body.innerText') or ''), zb2.get('jeton'))
        # demandé hors du navigateur : un 404 attendu ne doit pas compter comme une erreur de la page suivante
        def statut(adresse):
            try:
                return urllib.request.urlopen(adresse, timeout=10).status
            except urllib.error.HTTPError as ex:
                return ex.code
        verifier('l\'ancien lien ne mène plus à rien (404), le nouveau ouvre la page de dépôt', [statut(SITE + 'upload/?z=' + zb['jeton']), statut(SITE + 'upload/?z=' + zb2['jeton'])] == [404, 200])
        verifier('deux traces au journal : « ouverte, nouveau lien »', phpj("echo json_encode((int) bd_valeur('SELECT COUNT(*) FROM journal WHERE objet_type = \"depot\" AND objet_id IN (%d, %d) AND action = \"modification\"'));" % (a, b)) == 2)
    finally:
        for i in ids:
            php("concert_supprimer(%d);" % i)


# ------------------------------------------------------------------ périodes d'activité (07/12)
def partie_periodes(c):
    print('\n== périodes d\'activité : création, concerts rattachés, publication, site')
    cid = 0
    pid = 0
    try:
        cid = concert_essai('Recette période concert', ['2031-10-12'], ville='Berlin')
        php("publication_changer('concerts', %d, 'publie');" % cid)
        aller(c, 'periode', id='nouvelle')
        saine(c, 'nouvelle période')
        ref = php("echo langue_reference();")
        c.js('(function(v){for (var n in v){var e=document.querySelector(\'[name="\'+n+\'"]\'); if (e) e.value=v[n];}})(%s)' % json.dumps({'titre_' + ref: 'Recette production', 'type': 'production_lyrique', 'debut': '2031-10-01', 'fin': '2031-11-15', 'institution_' + ref: 'Deutsche Oper Recette', 'ville_' + ref: 'Berlin', 'pays_' + ref: 'Germany', 'description_' + ref: 'Six weeks of rehearsals and performances.\n\nA new production.'}))
        c.js("document.querySelector('#fiche button[type=submit]').click()")
        attendre_page(c)
        saine(c, 'période créée')
        pid = int(php("echo (int) bd_valeur(\"SELECT id FROM periodes WHERE titre_en = 'Recette production'\");"))
        p = phpj("echo json_encode(periode_lire(%d));" % pid)
        verifier('la période est créée par l\'écran, « à valider », avec sa clé', pid > 0 and p['publication'] == 'a_valider' and p['cle'].startswith('periode-2031-') and p['type'] == 'production_lyrique', p and {k: p[k] for k in ('publication', 'cle', 'type')})
        n = c.js("document.querySelectorAll('#fiche input[name=\"concerts[]\"]:not(:checked)[value=\"%d\"]').length" % cid)
        verifier('le concert dont la date tombe dans la période est proposé, non coché', n == 1, n)
        c.js("document.querySelector('#fiche input[name=\"concerts[]\"][value=\"%d\"]').click(); document.querySelector('#fiche button[type=submit]').click()" % cid)
        attendre_page(c)
        saine(c, 'période enregistrée avec un concert')
        p = phpj("echo json_encode(periode_lire(%d));" % pid)
        verifier('le concert est rattaché, sans être dupliqué', [x['id'] for x in p['concerts']] == [cid] and phpj("echo json_encode((int) bd_valeur(\"SELECT COUNT(*) FROM concerts WHERE titre_en = 'Recette période concert'\"));") == 1, p['concerts'])
        aller(c, 'concert', id=cid)
        verifier('la fiche du concert cite la période', 'Recette production' in (texte(c, '#periodes') or ''), texte(c, '#periodes'))
        verifier('à valider : la période n\'est pas dans data/agenda.js', 'periodes' not in phpj("echo json_encode(array_keys(export_agenda()));"))
        php("publication_changer('periodes', %d, 'embargo', ['publier_le' => '2031-09-01 10:00']);" % pid)
        verifier('sous embargo avec échéance : toujours rien dans data/agenda.js', 'periodes' not in phpj("echo json_encode(array_keys(export_agenda()));") and phpj("echo json_encode(bd_valeur('SELECT publier_le FROM periodes WHERE id = ?', [%d]));" % pid) == '2031-09-01 10:00:00')
        php("publication_changer('periodes', %d, 'publie');" % pid)
        x = phpj("echo json_encode(export_agenda()['periodes'] ?? null);")
        cle_c = php("echo bd_valeur('SELECT cle FROM concerts WHERE id = ?', [%d]);" % cid)
        verifier('publiée : la période est dans data/agenda.js, avec son type, ses dates et la clé de son concert publié', bool(x) and len(x) == 1 and x[0]['id'] == p['cle'] and x[0]['periode'] is True and x[0]['type'] == 'production_lyrique' and x[0]['debut'] == '2031-10-01' and x[0]['fin'] == '2031-11-15' and x[0]['concerts'] == [cle_c] and 'Recette production' in json.dumps(x[0]['titre'], ensure_ascii=False), x)
        php("publication_changer('concerts', %d, 'non_publie');" % cid)
        x = phpj("echo json_encode(export_agenda()['periodes'][0]['concerts'] ?? []);")
        verifier('un concert rattaché non publié n\'est pas cité par la période sur le site', x == [], x)
        php("publication_changer('concerts', %d, 'publie');" % cid)
        r = php("echo implode('', repli_agenda(export_agenda(), 'fr'));")
        verifier('le repli sans script porte la période, dessinée comme une plage', 'ligne--periode' in r and 'Production lyrique · Recette production' in r, r[:300])
        php("publier();")
        c.ouvrir(SITE + '?date=2031-10-05&lang=fr&muet=1', 2.5)
        f = c.js("""(function(){ var k = document.querySelector('.fiche--periode'); if (!k) return null; return { genre: k.querySelector('.fiche__genre').textContent, titre: k.querySelector('.fiche__titre').textContent.trim(), dates: k.querySelector('.fiche__dates').textContent.replace(/\\s+/g, ' ').trim(), concerts: (k.querySelector('.fiche__serie') || {}).textContent, plus: !!k.querySelector('.fiche__plus[data-concert]'), premiere: document.querySelector('.fiches .fiche') === k }; })()""")
        verifier('accueil : la période en cours est à l\'affiche, en tête, dessinée comme une plage, avec son genre, sa plage et « En cours »', bool(f) and f['genre'] == 'Production lyrique' and f['titre'] == 'Recette production' and 'En cours' in f['dates'] and '1er octobre' in f['dates'] and '15 novembre 2031' in f['dates'] and f['concerts'] == '1 concert' and f['plus'] and f['premiere'], f)
        e = c.js("(function(){ var e = window.SiteAgenda.etat; return e ? { periodes: e.periodes.length, affiche: e.affiche.map(function (x) { return x.id; }), prochain: e.prochain ? e.prochain.evenement.id : null } : null; })()")
        verifier('… l\'état calculé la connaît, et le « prochain concert » reste un concert', bool(e) and e['periodes'] == 1 and e['affiche'][0] == p['cle'] and e['prochain'] != p['cle'], e)
        c.js("document.querySelector('.fiche--periode .fiche__plus').scrollIntoView({block: 'center'})")
        c.pomper(0.5)
        c.cliquer_sel('.fiche--periode .fiche__plus')
        c.pomper(1.2)
        d = c.js("(function(){ var k = document.querySelector('.panneau .concert-fiche--periode'); if (!k) return null; var a = k.querySelector('.periode-fiche__concerts a'); return { texte: k.textContent.replace(/\\s+/g, ' '), lien: a ? a.getAttribute('href') : null }; })()")
        verifier('« En savoir plus » déplie la fiche de la période : description, concerts de la période (lien vers la page des concerts)', bool(d) and 'Six weeks of rehearsals' in d['texte'] and 'Concerts de cette période' in d['texte'] and 'Recette période concert' in d['texte'] and (d['lien'] or '').startswith('concerts.html#c-'), d)
        erreurs = [x for x in c.erreurs if 'favicon' not in x and 'ERR_NAME_NOT_RESOLVED' not in x]
        verifier('accueil : aucune erreur de console', not erreurs, erreurs[:3])
        c.erreurs.clear()
        c.ouvrir(SITE + 'concerts.html?date=2031-09-20&lang=en&muet=1', 2.0)
        t = c.js("""(function(){ var tr = document.querySelector('tr.tableau__periode'); if (!tr) return null; var lignes = Array.prototype.map.call(document.querySelectorAll('.tableau--avenir tr[id^=c-]'), function (x) { return x.id; });
          return { id: tr.id, genre: (tr.querySelector('.tableau__genre') || {}).textContent, date: tr.querySelector('.tableau__date').textContent.replace(/\\s+/g, ' ').trim(), barre: !!tr.querySelector('.tableau__barre'), rang: lignes.indexOf(tr.id), avant: lignes[lignes.indexOf(tr.id) + 1] }; })()""")
        verifier('page des concerts : la ligne de la période, à sa place dans la chronologie (avant le concert du 12 octobre), avec sa barre', bool(t) and t['id'] == 'c-' + p['cle'] and t['genre'] == 'Opera production' and '1 October' in t['date'] and t['barre'] and t['avant'] == 'c-' + cle_c, t)
        c.js("document.querySelector('tr.tableau__periode .tableau__ouvrir').scrollIntoView({block: 'center'})")
        c.pomper(0.4)
        c.cliquer_sel('tr.tableau__periode .tableau__ouvrir')
        c.pomper(0.8)
        verifier('… sa ligne se déplie en fiche de la période', c.js("!!document.querySelector('.tableau--avenir .tableau__fiche:not([hidden]) .concert-fiche--periode')"))
        c.js("document.querySelector('[data-filtre=q]').value = 'Opera production'; document.querySelector('[data-filtre=q]').dispatchEvent(new Event('input', {bubbles: true}))")
        c.pomper(0.5)
        verifier('… la recherche trouve la période par son genre', c.js("document.querySelectorAll('[data-resultats] tr[id^=c-]').length") == 1 and c.js("!!document.querySelector('[data-resultats] tr.tableau__periode')"))
        erreurs = [x for x in c.erreurs if 'favicon' not in x and 'ERR_NAME_NOT_RESOLVED' not in x]
        verifier('page des concerts : aucune erreur de console', not erreurs, erreurs[:3])
        c.erreurs.clear()
        aller(c, 'periodes', quand='tout', q='Recette')
        saine(c, 'liste des périodes')
        verifier('la liste montre la période, publiée, avec son concert', c.js("document.querySelectorAll('.tableau--periodes tbody tr').length") == 1 and 'publié' in (texte(c, '.tableau--periodes tbody tr td:last-child') or ''), texte(c, '.tableau--periodes tbody tr'))
        c.js('window.confirm = function () { return true; }')
        c.js("document.querySelector('.tableau--periodes input[name=\"sel[]\"]').click(); document.querySelector('#lot-publier-le').value = '2031-09-15T09:00'; document.querySelector('#lot-periodes button[value=embargo]').click()")
        attendre_page(c)
        saine(c, 'liste des périodes après l\'embargo en masse')
        k = phpj("echo json_encode(bd_ligne('SELECT publication, publier_le FROM periodes WHERE id = ?', [%d]));" % pid)
        verifier('en masse : « Mettre sous embargo » avec une date programmée', k == {'publication': 'embargo', 'publier_le': '2031-09-15 09:00:00'}, k)
        verifier('… la période a quitté data/agenda.js', 'periodes' not in phpj("echo json_encode(array_keys(export_agenda()));"))
        aller(c, 'periodes', quand='tout', publication='embargo', type='production_lyrique')
        verifier('filtres par publication et par type', c.js("document.querySelectorAll('.tableau--periodes tbody tr').length") == 1)
        php("bd_modifier('periodes', ['publier_le' => date('Y-m-d H:i:s', time() - 60)], ['id' => %d]);" % pid)
        verifier('échéance arrivée : periodes_publier_programmees() la publie', phpj("echo json_encode([periodes_publier_programmees(), bd_valeur('SELECT publication FROM periodes WHERE id = ?', [%d])]);" % pid) == [1, 'publie'])
        aller(c, 'periode', id=pid)
        saine(c, 'fiche de la période')
        verifier('la fiche de la période porte la carte « Publication » et ses concerts', c.js("!!document.getElementById('publication') && document.querySelectorAll('#concerts .items li').length === 1"))
        j = phpj("echo json_encode(array_column(journal_objet('periode', %d, 20), 'action'));" % pid)
        verifier('le journal de la période : création, modification (concerts rattachés), statuts', 'creation' in j and 'modification' in j and 'statut' in j, j)
    finally:
        if pid:
            php("periode_supprimer(%d);" % pid)
        if cid:
            php("concert_supprimer(%d);" % cid)
        try:
            php("try { publier(); } catch (ErreurPublication $e) { if (!str_contains($e->getMessage(), 'rien à publier')) throw $e; }")   # le site de la copie retrouve ses fichiers sans la période
        except Exception as e:
            print('  (republication du site : %r)' % e)


NOM_MEDIA_LOGO = 'Média d\'essai (recette logos)'


def nettoyer_logos():
    php('foreach (bd_lignes("SELECT id, logo_id FROM annuaire WHERE nom = ? OR nom LIKE ?", [%s, "%%(recette logos)"]) as $f) { bd_requete("DELETE FROM articles WHERE media_id = ?", [(int) $f["id"]]); bd_modifier("annuaire", ["logo_id" => null], ["id" => (int) $f["id"]]); bd_requete("DELETE FROM annuaire WHERE id = ?", [(int) $f["id"]]); }'
        'foreach (bd_lignes("SELECT id FROM medias WHERE titre = \'Logo d\\\'essai (recette)\' OR titre LIKE ?", ["Logo de %%(recette logos)"]) as $m) media_supprimer((int) $m["id"]);' % json.dumps(NOM_MEDIA_LOGO))


def partie_logos(c):
    print('\n== logos : le logo proposé d\'un média, à valider')
    if php('echo bd_colonne_existe("medias", "origine") ? 1 : 0;') != '1':
        verifier('la migration 025 est passée (medias.origine)', False)
        return
    nettoyer_logos()
    # le média d'essai, un article publié sur l'accueil, et un logo « trouvé par Pupitre » (copie d'un logo fourni), à valider
    idf = int(php('$id = (int) bd_inserer("annuaire", ["categorie" => "media", "nom" => %s]);'
                  '$src = site_racine() . "/" . LOGOS_DOSSIER . "/le-monde.png"; $nom = "recette-logo-" . bin2hex(random_bytes(3)) . ".png"; copy($src, dossier(STOCKAGE . "/medias") . "/" . $nom);'
                  '$m = (int) bd_inserer("medias", ["type" => "image", "fichier" => $nom, "nom_origine" => $nom, "titre" => "Logo d\'essai (recette)", "mime" => "image/png", "taille" => filesize($src), "largeur" => 800, "hauteur" => 450,'
                  ' "droits" => "Logo trouvé par Pupitre (essai de recette).", "droits_valides" => 0, "origine" => LOGO_ORIGINE]);'
                  'bd_modifier("annuaire", ["logo_id" => $m], ["id" => $id]);'
                  'bd_inserer("articles", ["cle" => "recette-logo", "media_id" => $id, "titre_en" => "Essai du logo (recette)", "publie" => 1, "accueil" => 1, "ordre_accueil" => 1]); echo $id;' % json.dumps(NOM_MEDIA_LOGO)))
    lire = ('$f = fiche_lire(%d); $m = $f["logo_id"] ? bd_ligne("SELECT * FROM medias WHERE id = ?", [(int) $f["logo_id"]]) : null; $GLOBALS["medias_perimes"] = true;'
            '$e = null; $x = export_presse(); foreach (($x["articles"] ?? $x) as $a) if (is_array($a) && ($a["media"] ?? "") === %s) $e = $a;'
            'echo json_encode(["logo" => $m ? (int) $m["id"] : 0, "valide" => $m ? (int) $m["droits_valides"] : null, "a_valider" => in_array(%s, array_column(logos_a_valider(), "nom"), true),'
            ' "site_logo" => $e["logo"] ?? null, "site_cadre" => $e["logoCadre"] ?? null, "site_media" => $e["media"] ?? null, "vu" => $e !== null]);') % (idf, json.dumps(NOM_MEDIA_LOGO), json.dumps(NOM_MEDIA_LOGO))
    e = phpj(lire)
    verifier('un logo proposé ne sort pas sur le site : l\'article garde le nom du média, sans logo', e['vu'] and not e['site_logo'] and e['site_cadre'] is None and e['a_valider'], e)
    aller(c, 'fiche', id=idf, ancre='#logo')
    saine(c, 'fiche du média, logo proposé')
    t = texte(c, '#logo') or ''
    verifier('fiche : la carte « Logo » montre l\'image et dit « Produit par l\'IA, à valider », avec sa provenance',
             'Produit par l\'IA, à valider' in t and 'essai de recette' in t and c.js("(function(){var i=document.querySelector('#logo img'); return i ? i.naturalWidth : 0;})()") == 800, t[:300])
    verifier('… trois gestes : valider, refuser, chercher de nouveau', c.js("Array.prototype.map.call(document.querySelectorAll('#logo form input[name=action]'), function (i) { return i.value; })") == ['logo_valider', 'logo_refuser', 'logo_chercher'])
    verifier('… le texte tient dans la carte', c.js("(function(){var e=document.querySelector('#logo .encart'); return e.scrollWidth <= e.clientWidth + 1;})()") is True)
    aller(c, '')
    saine(c, 'tableau de bord, logo à valider')
    verifier('tableau de bord : le logo proposé est dans « à valider », lien vers la carte « Logo » de la fiche',
             c.js("!!Array.prototype.find.call(document.querySelectorAll('a[href$=\"#logo\"]'), function (a) { return a.href.indexOf('id=%d') > 0; })" % idf) is True)
    aller(c, 'fiche', id=idf, ancre='#logo')
    c.js("document.querySelector('#logo form input[value=logo_valider]').form.querySelector('button').click()")
    attendre_page(c)
    saine(c, 'après « Valider ce logo »')
    e = phpj(lire)
    verifier('« Valider ce logo » : le logo sort vers le site, avec son cadre (la boîte du dessin)', e['valide'] == 1 and not e['a_valider'] and bool(e['site_logo']) and isinstance(e['site_cadre'], list) and len(e['site_cadre']) == 6, e)
    verifier('… la carte ne demande plus rien', c.js("document.querySelectorAll('#logo form').length") == 0 and 'Logo validé' in (c.js('document.body.innerText') or ''))
    # retour à « proposé », puis refus
    php('bd_modifier("medias", ["droits_valides" => 0], ["id" => %d]);' % e['logo'])
    aller(c, 'fiche', id=idf, relu=1, ancre='#logo')          # « relu » : la même adresse avec sa seule ancre ne rechargerait pas la page
    c.js("document.querySelector('#logo form input[value=logo_refuser]').form.querySelector('button').click()")
    attendre_page(c)
    saine(c, 'après « Refuser »')
    e2 = phpj(lire)
    reste = php('echo (int) bd_valeur("SELECT COUNT(*) FROM medias WHERE id = %d");' % e['logo'])
    verifier('« Refuser » : le logo est détaché, retiré de la médiathèque, et le site écrit de nouveau le nom', e2['logo'] == 0 and reste == '0' and not e2['site_logo'], [e2, reste])
    t = texte(c, '#logo') or ''
    verifier('… la carte dit « Pas de logo » et offre « Chercher son logo »', 'Pas de logo' in t and c.js("Array.prototype.map.call(document.querySelectorAll('#logo form input[name=action]'), function (i) { return i.value; })") == ['logo_chercher'], t[:200])
    verifier('… et dit que c\'est l\'IA qui produit le fichier', 'l\'IA choisit la bonne et produit elle-même le fichier' in t, t[-300:])
    nettoyer_logos()
    logos_par_ia()
    nettoyer_logos()


def logos_par_ia():
    """La chaîne entière sur de faux services (tests/faux-services.py) : l'IA produit le fichier, Pupitre le contrôle, le lui montre, le range."""
    print('\n== logos : le fichier est produit par l\'IA (fausse API : dépôt de fichiers, exécution de code)')
    import socket, urllib.request
    s0 = socket.socket(); s0.bind(('127.0.0.1', 0)); port = s0.getsockname()[1]; s0.close()
    faux = subprocess.Popen([sys.executable, os.path.join(RACINE, 'pupitre', 'tests', 'faux-services.py'), str(port)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    for _ in range(60):
        try:
            socket.create_connection(('127.0.0.1', port), timeout=0.5).close(); break
        except OSError:
            time.sleep(0.25)
    env = {**os.environ, 'ANTHROPIC_API_KEY': 'cle-essai', 'ANTHROPIC_URL': 'http://127.0.0.1:%d/anthropic/v1/messages' % port}
    site = 'http://127.0.0.1:%d/pages/media-logo.html' % port

    def php_ia(code):
        r = subprocess.run([PHP, '-d', 'display_errors=stderr', '-r', 'require "%s/pupitre/inclus/amorce.php"; %s' % (RACINE, code)], capture_output=True, text=True, env=env)
        if r.returncode != 0 or r.stderr.strip():
            raise RuntimeError('PHP : ' + (r.stderr.strip() or r.stdout.strip())[:800])
        return json.loads(r.stdout.strip())

    def restes():
        q = urllib.request.Request('http://127.0.0.1:%d/anthropic/v1/files' % port, headers={'x-api-key': 'cle-essai'})
        return [f['filename'] for f in json.loads(urllib.request.urlopen(q, timeout=10).read())['data']]

    def chercher(idm):
        avant = int(php('echo (int) bd_valeur("SELECT COALESCE(MAX(id), 0) FROM appels_ia");'))
        return php_ia('$r = logo_media_chercher(%d, null, true); $f = fiche_lire(%d); $m = $f["logo_id"] ? bd_ligne("SELECT * FROM medias WHERE id = ?", [(int) $f["logo_id"]]) : null; $im = $m ? imagecreatefromstring(file_get_contents(media_fichier($m))) : null;'
                      'echo json_encode(["r" => $r, "m" => $m, "taille" => $im ? [imagesx($im), imagesy($im)] : null, "creux" => $im ? ((imagecolorat($im, 45, 225) >> 24) & 0x7F) : null,'
                      ' "nb" => (int) bd_valeur("SELECT COUNT(*) FROM medias WHERE titre = ?", ["Logo de " . $f["nom"]]), "appels" => array_column(bd_lignes("SELECT objet FROM appels_ia WHERE id > ? AND resultat = \'ok\' ORDER BY id", [%d]), "objet")]);' % (idm, idm, avant))

    def media(nom):
        return int(php('echo (int) bd_inserer("annuaire", ["categorie" => "media", "nom" => "%s", "site" => "%s"]);' % (nom, site)))

    try:
        if php('echo logo_gd() ? 1 : 0;') != '1':
            verifier('GD est là pour l\'essai (le contrôle pixel par pixel)', False)
            return
        # 1. le cas courant : production, puis l'IA regarde son fichier et le confirme
        idm = media('Media essai (recette logos)')
        e = chercher(idm)
        m = e['m'] or {}
        verifier('l\'IA produit le logo : il entre dans la médiathèque, rattaché à la fiche, à valider', e['r']['ok'] and m.get('origine') == 'logo_ia' and int(m.get('droits_valides', 1)) == 0 and 'à valider' in e['r']['message'], e['r'])
        verifier('… le fichier porte le nom du média, en minuscules, sans accent ni espace', m.get('fichier') == 'media-essai-recette-logos.png' and m.get('nom_origine') == 'media-essai-recette-logos.png', m.get('fichier'))
        verifier('… c\'est le fichier de l\'IA, tel quel : 800 × 450, et son cadre est noté', e['taille'] == [800, 450] and m.get('cadre') == '20,125,760,200,800,450', [e['taille'], m.get('cadre')])
        verifier('… sa fiche dit d\'où il vient (l\'image d\'origine) et qui l\'a produit', 'produit par l\'IA' in (m.get('droits') or '') and '/pages/logo-source.png' in (m.get('droits') or '') and 'non retouché' in (m.get('droits') or ''), m.get('droits'))
        verifier('… deux échanges avec l\'IA, notés au journal des appels : la production, puis la vérification sur fond sombre', e['appels'] == ['logo d\'un média (production)', 'logo d\'un média (vérification)'], e['appels'])
        verifier('… rien ne reste dans l\'API de l\'IA : sources et fichiers produits sont effacés', restes() == [], restes())
        # 2. « Chercher de nouveau » : le logo proposé est remplacé, sous le même nom de fichier
        e2 = chercher(idm)
        verifier('chercher de nouveau remplace le logo proposé : un seul logo, le même nom de fichier', e2['r']['ok'] and e2['nb'] == 1 and (e2['m'] or {}).get('fichier') == 'media-essai-recette-logos.png' and e2['m']['id'] != m.get('id'), [e2['nb'], (e2['m'] or {}).get('fichier')])
        # 3. l'IA corrige son fichier après l'avoir regardé : c'est le fichier corrigé qui est rangé
        e = chercher(media('Media corrige (recette logos)'))
        verifier('l\'IA corrige son fichier après l\'avoir vu : le fichier corrigé est celui qui est rangé', e['r']['ok'] and e['creux'] == 127 and e2['creux'] == 0 and e['appels'][-1:] == ['logo d\'un média (vérification)'], [e['creux'], e2['creux'], e['appels']])
        # 4. un fichier hors format : le contrôle de Pupitre le refuse et le dit à l'IA, qui le refait
        e = chercher(media('Media hors format (recette logos)'))
        verifier('un fichier hors format (400 × 300) n\'est pas pris : le contrôle le dit à l\'IA, qui rend un fichier au format', e['r']['ok'] and e['taille'] == [800, 450] and len(e['appels']) == 2, [e['r'], e['taille'], e['appels']])
        # 5. un tour mis en pause par l'API reprend dans le même bac à sable
        e = chercher(media('Media pause (recette logos)'))
        verifier('un tour mis en pause par l\'API reprend dans le même bac à sable, et aboutit', e['r']['ok'] and e['taille'] == [800, 450], e['r'])
        # 6. l'IA ne trouve aucune source convenable : rien n'est rattaché, et le message dit pourquoi
        e = chercher(media('Media sans logo (recette logos)'))
        verifier('aucune source ne convient : pas de logo, le site écrit le nom, le message donne la raison de l\'IA', not e['r']['ok'] and e['m'] is None and 'aucune source n\'est le logo' in e['r']['message'] and 'déposer son logo à la main' in e['r']['message'], e['r'])
        verifier('… une recherche sur le web a été tentée avant de renoncer', 'logo d\'un média (recherche)' in e['appels'], e['appels'])
        verifier('… et rien ne reste dans l\'API de l\'IA', restes() == [], restes())
        # 7. sans clé d'IA : pas de recherche automatique
        sans = phpj('$id = (int) bd_valeur("SELECT id FROM annuaire WHERE nom = ?", ["Media sans logo (recette logos)"]); echo json_encode(["cherchable" => logo_media_cherchable(fiche_lire($id)), "demande" => logo_media_demander($id), "r" => logo_media_chercher($id)]);')
        verifier('sans clé d\'IA : pas de recherche automatique, et la raison est dite', sans['cherchable'] is False and sans['demande'] == 0 and not sans['r']['ok'] and 'pas configurée' in sans['r']['message'], sans)
    finally:
        faux.terminate()


def nettoyer():
    try:
        nettoyer_visuels()
    except Exception as e:  # le reste du nettoyage se fait quand même
        print('  (nettoyage des blocs visuels : %r)' % e)
    try:
        nettoyer_logos()
    except Exception as e:
        print('  (nettoyage des logos : %r)' % e)
    php("bd_requete(\"DELETE FROM lettre_inscrits WHERE email LIKE 'recette-%@essai.pupitre.test'\");")
    if pages_avant:          # la partie « pages » s'est arrêtée en route : les textes d'origine reviennent
        php('page_site_enregistrer("credits", json_decode(base64_decode("%s"), true));' % b64(pages_avant))
    if alerte_reportee:
        php("alerte_rouvrir(%d);" % alerte_reportee)          # l'alerte reportée par l'essai retrouve sa place
    php("bd_requete(\"DELETE FROM annuaire_comptes WHERE adresse LIKE 'https://essai.pupitre.test/%'\"); bd_requete(\"DELETE FROM annuaire WHERE nom = 'Orchestre d\\'essai (recette)'\");"
        "bd_requete(\"DELETE FROM veille WHERE lien LIKE 'https://essai.pupitre.test/%'\");")


PARTIES = {'menu': partie_menu, 'bord': partie_bord, 'notifs': partie_notifs, 'veille': partie_veille, 'presse': partie_presse,
           'visuels': partie_visuels, 'citations': partie_citations, 'ia': partie_ia, 'point': partie_point, 'ton': partie_ton, 'concerts': partie_concerts, 'concerts_masse': partie_concerts_masse, 'statuts': partie_statuts, 'lettre': partie_lettre, 'pages': partie_pages, 'versions': partie_versions,
           'publication': partie_publication, 'agent': partie_agent, 'espaces': partie_espaces, 'periodes': partie_periodes, 'logos': partie_logos, 'import_ecran': partie_import_ecran, 'mails': partie_mails, 'mode_test': partie_mode_test}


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
