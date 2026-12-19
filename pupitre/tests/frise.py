#!/usr/bin/env python3
"""frise.py : essai, dans un vrai navigateur, de l'agenda de la communication (1.13, 18/12/2026, et 1.14 ; Chrome headless, outils/cdp.py du site).

    python3 pupitre/tests/frise.py

Un concert d'essai, publié, dans vingt jours, avec un contact « communication » en .test : sa colonne sur la frise de la saison
(niveau 1), son parcours (niveau 2) : la zone de dépôt partagée J-2, « In pictures » J+3 ; un « In pictures » préparé à une date
choisie, puis déplacé, puis un second ; la règle d'annonce qui n'en est pas gênée ; les boutons et le clavier de la frise ; la
carte « Parcours de communication » de la fiche du concert ; les deux repères de l'écran « Règles de préparation » ; la frise
verticale d'un petit écran ; la lecture seule de l'agent. 1.14 : les pastilles « Next concert » et « In pictures » de chaque
fiche et leurs couleurs, les concerts passés grisés mais ouvrables, une annonce en double réunie en une étape et signalée.

Comme tests/nouveautes.py : des comptes d'essai en .test créés puis retirés, de vrais clics en coordonnées réelles, et tout ce que
l'essai crée (le concert, ses publications) supprimé à la fin. Aucun mail ne part, aucune IA n'est appelée si pupitre/.env n'a pas
de clé (le texte des publications est alors celui du modèle).
"""
import datetime, json, os, re, secrets, subprocess, sys, urllib.parse

RACINE = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(RACINE, 'outils'))
from cdp import Chrome, adresse_site, php_cli  # noqa: E402

PHP = php_cli()
SITE = adresse_site()
P = SITE + 'pupitre/'
MDP = secrets.token_urlsafe(18)
TITRE = 'Concert d\'essai de la frise'
echecs = []


def comptes(*args, env=None):
    r = subprocess.run([PHP, os.path.join(RACINE, 'pupitre', 'tests', 'comptes-essai.php'), *args], capture_output=True, text=True, env={**os.environ, **(env or {})})
    if r.returncode != 0:
        raise SystemExit('comptes-essai : ' + r.stderr.strip())
    return r.stdout.strip()


def php(code):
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
    verifier(not php_ko and not erreurs, quoi + ('' if not (php_ko or erreurs) else ' → ' + (texte[:300] if php_ko else str(erreurs[:2]))))


def aller(c, page='', ancre='', **params):
    q = urllib.parse.urlencode({'page': page, **params}) if page else ''
    c.ouvrir(P + 'index.php' + ('?' + q if q else '') + ancre, 0.8)


def attendre_page(c):
    c.attendre(1.0)
    for _ in range(40):
        if c.js('document.readyState') == 'complete':
            break
        c.attendre(0.2)
    c.attendre(0.4)


def cliquer(c, selecteur):
    """Un vrai clic, au milieu de l'élément amené dans la vue."""
    r = c.js('(function(){var e=document.querySelector(%s); if(!e) return null; e.scrollIntoView({block:"center", inline:"nearest"}); var r=e.getBoundingClientRect();'
             ' return [r.left + Math.min(r.width/2, 40), r.top + r.height/2];})()' % json.dumps(selecteur))
    if not r:
        raise RuntimeError('introuvable : ' + selecteur)
    c.attendre(0.2)
    c.cliquer(r[0], r[1])


def connecter(c, role):
    c.ouvrir(P + 'connexion.php', 0.5)
    c.js('(function(v){for (var n in v){var e=document.querySelector(\'[name="\'+n+\'"]\'); e.value=v[n];}})(%s)' % json.dumps({'email': '%s@essai.pupitre.test' % role, 'mot_de_passe': MDP}))
    c.js('document.querySelector(\'form.porte__bloc button[type="submit"]\').click()')
    attendre_page(c)


def message(c):
    return c.js('(function(){return Array.prototype.map.call(document.querySelectorAll(".message, .erreurs"), function(m){return m.textContent.trim()}).join(" | ");})()') or ''


def jj_mm(iso):
    return iso[8:10] + '/' + iso[5:7]


def essai_pilote(c, concert, premiere):
    print('Niveau 1 : la saison en frise')
    aller(c, 'frise')
    page_saine(c, 'l\'écran « Agenda de la communication » s\'ouvre sans erreur')
    verifier(c.js('!!document.querySelector(\'.menu a[href*="page=frise"], nav a[href*="page=frise"]\')'), 'le menu « Pilotage de la communication » porte l\'entrée « Agenda de la communication »')
    n = c.js('document.querySelectorAll(".frise-concert").length')
    attendu = int(php('echo count(frise_concerts(saison_de(aujourdhui())));'))
    verifier(n == attendu and n > 0, 'la frise montre les %d concerts de la saison (albums exclus)' % attendu)
    verifier(c.js('!!document.querySelector(\'.frise-concert[data-id="%d"]\')' % concert), 'le concert d\'essai a sa colonne')
    verifier(c.js('document.querySelectorAll(".frise-lettres").length') == 2, 'deux lignes de lettres, indépendantes des concerts : mensuelles et trimestrielles')
    verifier(c.js('!!document.querySelector("[data-frise-jour]")'), 'la ligne « aujourd\'hui » est posée sur la frise')
    verifier(c.js('!document.querySelector("[data-frise-boutons]").hidden && !document.querySelector("[data-frise-fenetre]").hidden'), 'avec le script : les boutons Précédents, Aujourd\'hui, Suivants, et le cadre de la saison')
    largeur_cadre = c.js('parseFloat(getComputedStyle(document.querySelector("[data-frise-fenetre]")).width)')
    verifier(largeur_cadre and largeur_cadre > 10, 'le cadre de la bande de la saison couvre ce que la frise montre')
    # 1.14 : la fiche montre toujours « Next concert » et « In pictures », une pastille par réseau
    lignes = c.js('Array.prototype.map.call(document.querySelectorAll(".frise-concert"), function(l){return [l.querySelectorAll(".frise-pub--annonce .frise-pastille").length, l.querySelectorAll(".frise-pub--retour .frise-pastille").length]})')
    verifier(bool(lignes) and all(l == [2, 2] for l in lignes), 'chaque fiche montre « Next concert » et « In pictures », une pastille Instagram et une Facebook (%d fiches)' % len(lignes or []))
    pastilles = c.js('Array.prototype.map.call(document.querySelectorAll(\'.frise-concert[data-id="%d"] .frise-pastille\'), function(p){return p.className.match(/frise-pastille--(\\w+)/)[1]})' % concert)
    verifier(pastilles == ['avenir'] * 4, 'le concert d\'essai, dans vingt jours : quatre pastilles vertes, l\'échéance est loin (%s)' % pastilles)
    verifier(c.js('!!document.querySelector(".frise-legende--pastilles")'), 'la légende dit le sens de chaque couleur')
    # les couleurs, échéance par échéance (le 10/01, action attendue le 09, le 10, le 11, le 12 ; faite ; KO ; pas encore préparée, attendue le 11)
    couleurs = php('$j = "2027-01-10"; $e = fn($d, $etat = "afaire") => [["date" => "2027-01-20", "actions" => ["instagram" => [["id" => 1, "statut" => $etat === "fait" ? "programmee" : "a_preparer", "date" => $d, "etat" => $etat]]]]];'
                   ' echo implode(",", array_map(fn($x) => frise_pastille($x, "instagram", $j)[0], [$e("2027-01-09"), $e("2027-01-10"), $e("2027-01-11"), $e("2027-01-12"), $e("2027-01-05", "fait"), $e("2027-01-20", "ko"), [["date" => "2027-01-11", "actions" => []]]]));')
    verifier(couleurs == 'retard,proche,proche,avenir,fait,retard,proche', 'pastilles : rouge en retard, orange J et J-1, vert à J-2 et plus, vert fait, rouge KO ; sans action, la date de la règle (%s)' % couleurs)
    passe = c.js('(function(){var l=document.querySelector(".frise-concert--passe"); if(!l) return null; var f=l.querySelector(".frise-fiche"), s=getComputedStyle(f); return [l.getAttribute("data-id"), parseFloat(s.opacity), s.filter, !!f.querySelector("a.frise-fiche__titre[href]")];})()')
    if passe:
        verifier(passe[1] < 1 and 'grayscale' in passe[2] and passe[3], 'les concerts passés restent sur la frise, grisés, et s\'ouvrent toujours (%s)' % passe[1:3])
        aller(c, 'frise', '#parcours', concert=passe[0])
        page_saine(c, 'le parcours d\'un concert passé s\'ouvre')
        verifier(c.js('!!document.querySelector("#parcours h2")') and c.js('parseFloat(getComputedStyle(document.querySelector(".frise-concert--choisi .frise-fiche")).opacity)') == 1,
                 'choisi, un concert passé se lit en pleine couleur')
        aller(c, 'frise')
    else:
        print('  (aucun concert passé dans la saison : grisé non vérifié)')
    # Suivants, Aujourd'hui, flèches
    x0 = c.js('document.querySelector("[data-frise-piste]").scrollLeft')
    cliquer(c, '[data-frise-nav="suiv"]')
    c.attendre(0.9)
    x1 = c.js('document.querySelector("[data-frise-piste]").scrollLeft')
    verifier(x1 > x0 or c.js('(function(p){return p.scrollLeft + p.clientWidth >= p.scrollWidth - 2})(document.querySelector("[data-frise-piste]"))'), '« Suivants » fait défiler la frise vers la droite (%s → %s)' % (x0, x1))
    cliquer(c, '[data-frise-nav="jour"]')
    c.attendre(0.9)
    visible = c.js('(function(){var p=document.querySelector("[data-frise-piste]"), j=document.querySelector("[data-frise-jour]"); return j.offsetLeft >= p.scrollLeft && j.offsetLeft <= p.scrollLeft + p.clientWidth;})()')
    verifier(visible, '« Aujourd\'hui » ramène la ligne du jour dans la vue')
    c.js('document.querySelector("[data-frise-piste]").focus()')
    x2 = c.js('document.querySelector("[data-frise-piste]").scrollLeft')
    c.touche('ArrowRight')
    c.attendre(0.8)
    x3 = c.js('document.querySelector("[data-frise-piste]").scrollLeft')
    verifier(x3 != x2 or c.js('(function(p){return p.scrollLeft + p.clientWidth >= p.scrollWidth - 2})(document.querySelector("[data-frise-piste]"))'), 'la flèche droite, sur la frise, la fait défiler')
    # filtre « À traiter »
    compte = c.js('parseInt(document.querySelectorAll(".frise-tete__filtres a")[1].querySelector(".carte__compte").textContent, 10)')
    cliquer(c, '.frise-tete__filtres a:nth-child(2)')
    attendre_page(c)
    verifier('voir=traiter' in c.js('location.href') and c.js('document.querySelectorAll(".frise-concert").length') == compte, '« À traiter » ne garde que les concerts qui demandent une action (%s)' % compte)

    print('Niveau 2 : le parcours d\'un concert')
    aller(c, 'frise')
    cliquer(c, '.frise-concert[data-id="%d"] .frise-fiche__titre' % concert)
    attendre_page(c)
    page_saine(c, 'un clic sur le concert ouvre son parcours')
    verifier(('concert=%d' % concert) in c.js('location.href') and TITRE in (c.js('document.querySelector("#parcours h2").innerText') or ''), 'le parcours est celui du concert cliqué')
    verifier(c.js('(function(){var p=document.querySelector("[data-frise-piste]"), e=p.querySelector(\'.frise-concert[data-id="%d"]\'); return e.offsetLeft >= p.scrollLeft - 2 && e.offsetLeft + e.offsetWidth <= p.scrollLeft + p.clientWidth + 2;})()' % concert),
             'la frise montre la colonne du concert choisi')
    cles = c.js('Array.prototype.map.call(document.querySelectorAll("#parcours .frise-etape"), function(e){return e.className.match(/frise-etape--(site|annonce|zone|concert|retour|publication)/)[1]})')
    verifier(cles[:5] == ['site', 'annonce', 'zone', 'concert', 'retour'], 'les étapes, dans l\'ordre du temps : site, annonce, zone de dépôt, concert, In pictures (%s)' % cles)
    zone = c.js('document.querySelector("#parcours .frise-etape--zone").innerText') or ''
    j2 = (datetime.date.fromisoformat(premiere) - datetime.timedelta(days=2)).isoformat()
    verifier('J-2' in zone and ('Partagée d\'elle-même le ' + jj_mm(j2)) in zone, 'la zone de dépôt est partagée d\'elle-même J-2 (le %s)' % jj_mm(j2))
    retour = c.js('document.querySelector("#parcours .frise-etape--retour").innerText') or ''
    j3 = (datetime.date.fromisoformat(premiere) + datetime.timedelta(days=3)).isoformat()
    verifier('J+3' in retour and j3[8:10] + '/' + j3[5:7] + '/' + j3[:4] in retour, '« In pictures » est attendu J+3 après la dernière date')
    verifier(c.js('!!document.querySelector("#parcours .frise-n2__jour")'), 'la ligne « aujourd\'hui » est posée sur le parcours')

    print('In pictures : une date choisie, déplacée, plusieurs')
    j5 = (datetime.date.fromisoformat(premiere) + datetime.timedelta(days=5)).isoformat()
    c.js('document.querySelector(".frise-n2__ajout input[type=date]").value = %s' % json.dumps(j5))
    cliquer(c, '.frise-n2__ajout button[type="submit"]')
    attendre_page(c)
    verifier('page=communication' in c.js('location.href'), '« Préparer In pictures » prépare la publication et l\'ouvre, à relire')
    lots = json.loads(php('echo json_encode(bd_lignes("SELECT k.id, k.canal, k.lot, k.prevue_le FROM communications k JOIN communications_concerts x ON x.communication_id = k.id JOIN modeles_publication m ON m.id = k.modele_id WHERE x.concert_id = %d AND m.disposition = \'retour\' ORDER BY k.id"));' % concert))
    verifier(len(lots) >= 1 and all(l['prevue_le'][:10] == j5 for l in lots), 'une action par réseau, à la date choisie (%s), au modèle « Retour sur un concert »' % j5)
    aller(c, 'frise', '#parcours', concert=concert)
    page_saine(c, 'le parcours après « In pictures »')
    verifier(c.js('!!document.querySelector("#parcours .frise-etape--retour .frise-deplacer")'), 'une publication pas encore partie se déplace depuis la frise')
    j6 = (datetime.date.fromisoformat(premiere) + datetime.timedelta(days=6)).isoformat()
    c.js('document.querySelector("#parcours .frise-etape--retour .frise-deplacer").open = true')
    c.js('document.querySelector("#parcours .frise-etape--retour .frise-deplacer input[type=date]").value = %s' % json.dumps(j6))
    cliquer(c, '#parcours .frise-etape--retour .frise-deplacer button[type="submit"]')
    attendre_page(c)
    m = message(c)
    dates = php('echo implode(",", bd_colonne("SELECT DATE(prevue_le) FROM communications WHERE lot = %d OR id = %d"));' % (int(lots[0]['lot'] or lots[0]['id']), int(lots[0]['lot'] or lots[0]['id'])))
    verifier('déplacée' in m and set(dates.split(',')) == {j6}, '« Déplacer » change la date de chaque réseau, l\'heure gardée (%s ; %s)' % (dates, m[:80]))
    verifier(('concert=%d' % concert) in c.js('location.href'), 'et l\'on revient au parcours du concert')
    j9 = (datetime.date.fromisoformat(premiere) + datetime.timedelta(days=9)).isoformat()
    c.js('document.querySelector(".frise-n2__ajout input[type=date]").value = %s' % json.dumps(j9))
    cliquer(c, '.frise-n2__ajout button[type="submit"]')
    attendre_page(c)
    aller(c, 'frise', '#parcours', concert=concert)
    titres = c.js('Array.prototype.map.call(document.querySelectorAll("#parcours .frise-etape--retour h3"), function(h){return h.textContent})')
    verifier(titres == ['In pictures 1', 'In pictures 2'], 'un second « In pictures » : les deux sont sur la frise, numérotés (%s)' % titres)
    # l'annonce a pu être préparée pour de bon à la connexion (le tableau de bord applique les règles) : on la retire, la règle doit la reprévoir
    a_blanc = php('foreach (bd_colonne("SELECT k.id FROM communications k JOIN communications_concerts x ON x.communication_id = k.id WHERE x.concert_id = %d AND k.regle LIKE \'annonce:%%\'") as $k) communication_supprimer((int) $k);'
                  ' bd_requete("DELETE FROM regles_occurrences WHERE cle LIKE \'annonce:c%d:%%\'"); echo implode(",", array_column(regles_appliquer(null, true), 0));' % (concert, concert))
    verifier(('annonce:c%d:instagram' % concert) in a_blanc, 'un « In pictures » prévu à l\'avance n\'empêche pas la règle de préparer l\'annonce du concert')

    print('Next concert : une seule étape, même en double')
    # l'annonce, préparée comme depuis la frise, puis une seconde à la main, sur le même réseau (un doublon)
    double = int(php('[$ids, , $err] = communications_prevoir(["concert" => %d, "modele" => "annonce"]); if (!$ids) { fwrite(STDERR, $err); exit(1); } $k = bd_ligne("SELECT * FROM communications WHERE id = ?", [$ids[0]]);'
                     ' $n = bd_inserer("communications", ["canal" => $k["canal"], "titre" => $k["titre"], "statut" => "a_preparer", "prevue_le" => $k["prevue_le"], "modele_id" => $k["modele_id"], "origine" => "main"]);'
                     ' bd_inserer("communications_concerts", ["communication_id" => $n, "concert_id" => %d]); echo $n;' % (concert, concert)))
    aller(c, 'frise', '#parcours', concert=concert, essai='double')       # un paramètre de plus : la même adresse ne se rechargerait pas
    page_saine(c, 'le parcours avec deux annonces sur un même réseau')
    verifier(c.js('document.querySelectorAll("#parcours .frise-etape--annonce").length') == 1, 'deux publications « Next concert » : une seule étape sur le parcours')
    annonce = c.js('document.querySelector("#parcours .frise-etape--annonce").innerText') or ''
    liens = c.js('document.querySelectorAll(\'#parcours .frise-etape--annonce .frise-etape__doublons a[href*="page=communication"]\').length')
    verifier('en double' in annonce and liens == 2, 'le doublon est signalé, avec un lien vers chacune des deux publications (%s lien(s))' % liens + ('' if liens == 2 else ' → ' + annonce[:400].replace('\n', ' | ')))
    verifier(c.js('document.querySelectorAll(\'.frise-concert[data-id="%d"] .frise-pub--annonce\').length' % concert) == 1, 'et la fiche n\'a toujours qu\'une ligne « Next concert »')
    php('communication_supprimer(%d);' % double)

    print('La fiche du concert, les règles')
    aller(c, 'concert', id=concert)
    page_saine(c, 'la fiche du concert, avec sa carte « Parcours de communication »')
    verifier(c.js('document.querySelectorAll("#parcours .frise-etape").length') >= 6 and c.js('!!document.querySelector(\'#parcours a[href*="page=frise"]\')'), 'la carte montre le parcours, et mène à l\'agenda de la communication')
    depot = c.js('document.querySelector("#depot") ? document.querySelector("#depot").innerText : ""') or ''
    verifier('J-2' in depot and 'la veille' not in depot, 'la carte de la zone de dépôt annonce l\'envoi J-2, plus la veille')
    aller(c, 'regles')
    page_saine(c, 'l\'écran « Règles de préparation »')
    verifier(c.js('document.querySelector("[name=depot_jours]").value') == '2' and c.js('document.querySelector("[name=retour_jours]").value') == '3', 'ses deux repères : zone de dépôt J-2, In pictures J+3')

    print('Petit écran')
    c.taille_fenetre(390, 844)
    aller(c, 'frise', '#parcours', concert=concert)
    page_saine(c, 'l\'agenda sur un écran de téléphone')
    verifier(c.js('getComputedStyle(document.querySelector(".frise-n2__etapes")).display') == 'block', 'le parcours devient vertical')
    verifier(c.js('getComputedStyle(document.querySelector(".frise-etape__jour")).display') == 'block', 'aujourd\'hui y est une ligne entre deux étapes')
    verifier(c.js('document.documentElement.scrollWidth <= window.innerWidth + 1'), 'rien ne déborde de la largeur de l\'écran')
    c.capture(os.path.join(os.environ.get('CAPTURES', '/tmp'), 'frise-mobile.png'), pleine=False)
    c.taille_fenetre(1440, 900)


def essai_agent(c, concert):
    print('L\'agent : lecture seule')
    aller(c, 'frise', '#parcours', concert=concert)
    page_saine(c, 'l\'agent ouvre l\'agenda de la communication')
    verifier(c.js('!!document.querySelector(\'a[href*="page=frise"]\')'), 'son menu porte l\'entrée')
    verifier(c.js('document.querySelectorAll(\'form[action*="page=prevoir"], .frise-deplacer, .frise-n2__ajout\').length') == 0, 'aucun geste de communication : ni préparer, ni déplacer, ni ajouter')
    verifier(c.js('document.querySelectorAll(\'.frise-reseaux a[href*="page=communication"]\').length') == 0, 'les publications se lisent, sans lien vers l\'écran de communication')
    verifier(c.js('document.querySelectorAll(".frise-pastille").length') > 0 and c.js('document.querySelectorAll("a.frise-pastille").length') == 0, 'les pastilles se lisent, sans lien')


def main():
    premiere = (datetime.date.today() + datetime.timedelta(days=20)).isoformat()
    comptes('creer', env={'ESSAI_MDP': MDP})
    concert = 0
    try:
        concert = int(php('[$id, $e] = concert_enregistrer(null, ["titre_en" => "%s", "ensemble_en" => "Orchestre d\'essai", "ville_en" => "Paris", "reps" => [["date" => "%s", "heure" => "20:00"]],'
                          ' "contact_com_nom" => "Camille Essai", "contact_com_email" => "com@essai.pupitre.test", "contact_com_langue" => "en"]); if ($e) { fwrite(STDERR, implode(" ", $e)); exit(1); }'
                          ' bd_modifier("concerts", ["publication" => "publie", "publie" => 1], ["id" => $id]); bd_requete("UPDATE representations SET statut = \'annoncee\' WHERE concert_id = ?", [$id]); echo $id;' % (TITRE, premiere)))
        with Chrome(taille=(1440, 900), gpu=False) as c:
            c.erreurs = []
            connecter(c, 'pilote')
            essai_pilote(c, concert, premiere)
        with Chrome(taille=(1440, 900), gpu=False) as c:
            c.erreurs = []
            connecter(c, 'agent')
            essai_agent(c, concert)
    finally:
        if concert:
            php('foreach (bd_colonne("SELECT communication_id FROM communications_concerts WHERE concert_id = %d") as $k) { bd_supprimer("regles_occurrences", ["communication_id" => $k]); communication_supprimer((int) $k); }'
                ' concert_supprimer(%d); alertes_recalculer();' % (concert, concert))
            reste = php('echo (int) bd_valeur("SELECT COUNT(*) FROM concerts WHERE id = %d") + (int) bd_valeur("SELECT COUNT(*) FROM communications_concerts WHERE concert_id = %d");' % (concert, concert))
            verifier(reste == '0', 'remise en état : le concert d\'essai et ses publications sont supprimés')
        comptes('retirer')
    print('frise : ' + ('tout est conforme' if not echecs else '%d échec(s)' % len(echecs)))
    return 1 if echecs else 0


if __name__ == '__main__':
    sys.exit(main())
