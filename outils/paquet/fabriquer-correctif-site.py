#!/usr/bin/env python3
"""
Paquet « correctif du site » : dépose sur un site EN PRODUCTION le seul delta git, sans aucune donnée.

    python3 outils/paquet/fabriquer-correctif-site.py --depuis c2c9ee7 --etiquette favicon
    python3 outils/paquet/fabriquer-correctif-site.py --depuis df5a811 --mise-a-jour --precedent <paquet déposé avant> \\
        --etiquette pupitre-1.10 --reglage '…' --apres '…' --controle 'geste|attendu'

À utiliser quand le site en ligne est vivant (contenus saisis et publiés depuis le Pupitre en ligne) et qu'on ne veut y
porter que ce que git a changé. `fabriquer-paquet.py` dépose un miroir du poste, données publiées comprises : entre le dépôt
et la publication en ligne, le site montre les contenus du poste. Ici, non : jamais.

DEUX MODES
- correctif (par défaut) : seuls des fichiers du site ont changé (pages, css/, js/, assets/, racine). Si un fichier de Pupitre
  est dans le delta, le script s'arrête.
- `--mise-a-jour` : le delta porte aussi des fichiers de Pupitre (une nouvelle version : code, migration). Ils sont déposés tels
  quels depuis HEAD ; la migration se passe dans Pupitre, en ligne, après sauvegarde ; puis « Publier » réécrit les pages avec
  les contenus du serveur. Le LISEZ-MOI déroule ces étapes. Les données ne sont pas plus déposées qu'en mode correctif.

CE QUE LE PAQUET CONTIENT
- les fichiers que git a changés entre `--depuis` (le commit en ligne) et HEAD, et rien d'autre ;
- pour une PAGE du site déjà en ligne : la version EN LIGNE, lue à l'instant, dont seul le GABARIT reçoit la retouche de git
  (fusion à trois : en ligne / `--depuis` / HEAD, faite hors des zones publiées). Les zones `NOM-STATIQUE` gardent à l'octet
  près ce que la publication en ligne y a écrit ; une zone nouvelle (absente en ligne) arrive vide, « Publier » la remplit ;
  la version `?v=` passe à celle de HEAD, pour que les navigateurs rechargent les css/js déposés en même temps. Le script
  vérifie que la différence de gabarit entre la version en ligne et la version déposée est exactement celle de git, et
  s'arrête sinon ;
- pour un autre fichier texte modifié des deux côtés : la fusion à trois, avec le même contrôle ;
- la page de contrôle `pupitre/deploiement.php` et `pupitre/deploy/` (clé propre au paquet, manifeste, copies de reprise
  des pages que FTP ne peut pas écraser), à effacer au dernier clic.

CE QUE LE PAQUET NE CONTIENT JAMAIS
- `data/*.js`, `data/*.json`, `css/reglages.css`, le plan du site, les pages détaillées, la clé IndexNow : écrits par la
  publication, ceux du serveur font autorité ;
- la base, `.env`, `stockage/`, la médiathèque, les essais (`pupitre/tests/`), la documentation, les outils.

    options : --depuis COMMIT        le commit dont le site en ligne est issu (obligatoire)
              --mise-a-jour          accepte les fichiers de Pupitre du delta (nouvelle version), LISEZ-MOI « mise à jour »
              --destination URL      où lire le site en ligne et où ouvrir la page de contrôle (sans barre finale)
              --public URL           l'adresse publique du site, pour les contrôles du LISEZ-MOI
              --precedent DOSSIER    le paquet déposé avant celui-ci : ses copies de reprise restées en ligne seront supprimées ;
                                     obligatoire si `.htaccess` est dans le delta (il garde celui qui est en ligne)
              --env prod|qualif      le mot écrit dans le nom du paquet (prod par défaut)
              --etiquette mot        ajoute un mot au nom du dossier
              --reglage TEXTE        (mise à jour) un réglage à faire dans Pupitre AVANT de publier (répétable)
              --apres TEXTE          (mise à jour) une chose à faire APRÈS la mise en ligne (répétable)
              --controle 'geste|attendu'   une ligne de plus au tableau des contrôles du LISEZ-MOI (répétable)
              --sortie DOSSIER       fabrique ailleurs (essais)

Lecture seule partout : git, la base du poste (compte des tables) et des adresses publiques du site. Rien n'est écrit en ligne.
"""
import argparse
import datetime
import difflib
import hashlib
import importlib.util
import os
import re
import secrets
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

ICI = Path(__file__).resolve().parent
_spec = importlib.util.spec_from_file_location('fabriquer_paquet', ICI / 'fabriquer-paquet.py')
fp = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(fp)

DEPOT = fp.DEPOT
RACINE = ('.htaccess', 'robots.txt', 'sitemap.xml', 'favicon.ico')      # fichiers de la racine du site, suivis par git
TEXTE = ('.html', '.css', '.js', '.json', '.txt', '.xml', '.svg', '.webmanifest', '.htaccess')
ZONE = re.compile(r'(<!-- ([A-Z0-9-]+)-STATIQUE:DEBUT.*?-->)(.*?)(<!-- \2-STATIQUE:FIN -->)', re.S)   # comme repli_appliquer()
REPERE = re.compile(r'\n__ZONE_([A-Z0-9-]+)_(\d+)__\n')
VERSION = re.compile(r'\?v=[0-9A-Za-z]+')
MIGRATION = re.compile(r'pupitre/sql/migrations/(\d{3}-[^/]+)\.php')


def donnee_publiee(rel):
    """Ce que la publication écrit en entier : jamais déposé, celui du serveur fait autorité. Depuis le 15/12/2026, le plan
    du site (sitemap.xml et ses parties sitemap-*.xml), les pages détaillées (concerts/….html, albums/….html) et le fichier
    de la clé IndexNow (<clé>.txt) en sont : Pupitre les écrit en ligne."""
    return (rel == 'css/reglages.css' or (rel.startswith('data/') and rel.endswith(('.js', '.json')))
            or re.match(r'^sitemap[\w-]*\.xml$', rel) is not None
            or re.match(r'^(concerts|albums)/[a-z0-9][a-z0-9-]*\.html$', rel) is not None
            or re.match(r'^[0-9a-f]{32}\.txt$', rel) is not None)


def raison_exclusion(rel):
    for cle, raison in {**fp.EXCLUS_SITE, **fp.EXCLUS_PUPITRE}.items():
        if rel == cle or rel.startswith(cle + '/'):
            return raison
    return 'hors du site servi (documentation, outils, sources)'


def lignes_changees(avant, apres):
    """Les lignes retirées et ajoutées entre deux textes, dans l'ordre : [('-', ligne) | ('+', ligne)]."""
    a, b = avant.decode('utf-8').splitlines(), apres.decode('utf-8').splitlines()
    return [(l[0], l[1:]) for l in difflib.unified_diff(a, b, n=0, lineterm='') if l[:1] in '+-' and l[:3] not in ('+++', '---')]


def fusion(en_ligne, base, tete):
    """Reporte sur la version en ligne ce que git a changé entre base et tête. Rend (octets, nombre de conflits)."""
    with tempfile.TemporaryDirectory() as d:
        noms = []
        for nom, contenu in (('en-ligne', en_ligne), ('base', base), ('tete', tete)):
            (Path(d) / nom).write_bytes(contenu)
            noms.append(str(Path(d) / nom))
        r = subprocess.run(['git', 'merge-file', '-p', *noms], capture_output=True)
        return r.stdout, r.returncode


# ---- les pages : gabarit d'un côté, zones publiées de l'autre -------------------------------------------------------
def gabarit(octets):
    """Ne garde d'une page que son gabarit : le contenu de chaque zone `NOM-STATIQUE` est remplacé par un repère, la version
    `?v=` par `__V__`. Rend (gabarit, {repère: contenu de la zone}, versions rencontrées)."""
    texte = octets.decode('utf-8')
    contenus, compte = {}, {}

    def rempl(m):
        nom = m.group(2)
        compte[nom] = compte.get(nom, 0) + 1
        repere = f'\n__ZONE_{nom}_{compte[nom]}__\n'
        contenus[repere] = m.group(3)
        return m.group(1) + repere + m.group(4)

    texte = ZONE.sub(rempl, texte)
    versions = sorted(set(v[3:] for v in VERSION.findall(texte)))
    return VERSION.sub('?v=__V__', texte).encode('utf-8'), contenus, versions


def remplir(gabarit_octets, zones_en_ligne, zones_tete, version):
    """Remet dans un gabarit fusionné les zones telles qu'elles sont EN LIGNE ; une zone absente en ligne (nouvelle) reste
    vide, avec le retrait qu'elle a dans HEAD, comme l'écrirait repli_appliquer() sans ligne. Rend (octets, zones nouvelles)."""
    nouvelles = []

    def rempl(m):
        repere = m.group(0)
        if repere in zones_en_ligne:
            return zones_en_ligne[repere]
        nouvelles.append(m.group(1))
        dans_tete = zones_tete.get(repere, '\n')
        retrait = dans_tete.rsplit('\n', 1)[-1] if '\n' in dans_tete else ''
        return '\n' + (retrait if retrait.strip() == '' else '')

    texte = REPERE.sub(rempl, gabarit_octets.decode('utf-8')).replace('?v=__V__', '?v=' + version)
    return texte.encode('utf-8'), nouvelles


def retouche_identique(en_ligne, depose, base, tete):
    """Vrai si, gabarits seuls, la différence entre la page en ligne et la page déposée est exactement celle de git, et si
    chaque zone présente en ligne est reprise à l'octet près."""
    g_ligne, z_ligne, _ = gabarit(en_ligne)
    g_depose, z_depose, _ = gabarit(depose)
    if lignes_changees(g_ligne, g_depose) != lignes_changees(gabarit(base)[0], gabarit(tete)[0]):
        return False
    return all(z_depose.get(r) == c for r, c in z_ligne.items() if r in z_depose)


def version_pupitre(ref):
    m = re.search(r"VERSION_PUPITRE',\s*'([^']+)'", (fp.git_fichier(ref, 'pupitre/inclus/config.php') or b'').decode('utf-8', 'ignore'))
    return m.group(1) if m else '?'


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--depuis', required=True)
    ap.add_argument('--mise-a-jour', action='store_true')
    ap.add_argument('--destination', default='https://production.carrel-communication.com/pierrebleuse')
    ap.add_argument('--public', default='https://pierrebleuse.com')
    ap.add_argument('--precedent', default='')
    ap.add_argument('--env', default='prod', choices=['prod', 'qualif'])
    ap.add_argument('--etiquette', default='')
    ap.add_argument('--reglage', action='append', default=[])
    ap.add_argument('--apres', action='append', default=[])
    ap.add_argument('--controle', action='append', default=[])
    ap.add_argument('--sortie', default='')
    args = ap.parse_args()
    destination, public = args.destination.rstrip('/'), args.public.rstrip('/')
    maintenant = datetime.datetime.now()
    mode = 'mise à jour' if args.mise_a_jour else 'correctif'

    # ---- 1. le delta de git ----
    depuis = fp.git('rev-parse', '--short', args.depuis)
    tete = fp.git('rev-parse', '--short', 'HEAD')
    if not depuis:
        sys.exit(f'Commit inconnu : {args.depuis}')
    sales = [l for l in fp.git('status', '--porcelain').splitlines() if not l.startswith('??')]
    if sales:
        sys.exit('L\'arbre de travail porte des modifications non commitées : commiter d\'abord.\n' + '\n'.join(sales))
    print(f'1/6  delta de git {depuis}..{tete} ({mode})')
    a_deposer_rel, pupitre_rel, ecartes, retires = [], [], [], []
    for ligne in fp.git('diff', '--name-status', '--no-renames', depuis, 'HEAD').splitlines():
        etat, rel = ligne.split('\t', 1)
        if fp.exclu(rel) or (not fp.dans_le_perimetre(rel) and rel not in RACINE):
            ecartes.append((rel, raison_exclusion(rel)))
        elif rel.startswith('pupitre/'):
            if not args.mise_a_jour:
                sys.exit(f'{rel} : un fichier de Pupitre a changé. En mode correctif ce script ne dépose que le site : relancer avec --mise-a-jour.')
            if etat == 'D':
                retires.append(rel)
            else:
                pupitre_rel.append((etat, rel))
        elif donnee_publiee(rel):
            ecartes.append((rel, 'donnée publiée : celle du serveur fait autorité, elle n\'est jamais déposée'))
        elif etat == 'D':
            retires.append(rel)
        else:
            a_deposer_rel.append((etat, rel))
    if not a_deposer_rel and not pupitre_rel and not retires:
        sys.exit('Rien à déposer : aucun fichier du site ni de Pupitre n\'a changé.')
    if args.mise_a_jour and not pupitre_rel:
        sys.exit('--mise-a-jour, mais aucun fichier de Pupitre dans le delta : fabriquer un correctif (sans l\'option).')

    # ce que la mise à jour demande en ligne : migrations à passer, variables d'environnement nouvelles
    migrations = sorted(MIGRATION.fullmatch(rel).group(1) for etat, rel in pupitre_rel if etat == 'A' and MIGRATION.fullmatch(rel))
    env_nouvelles = sorted(fp.variables_env((fp.git_fichier('HEAD', 'pupitre/.env.exemple') or b'').decode('utf-8', 'ignore'))
                           - fp.variables_env((fp.git_fichier(depuis, 'pupitre/.env.exemple') or b'').decode('utf-8', 'ignore')))
    c = fp.controles_pupitre()
    toutes = sorted(MIGRATION.fullmatch(f).group(1) for f in fp.git('ls-tree', '-r', '--name-only', 'HEAD', 'pupitre/sql/migrations').splitlines() if MIGRATION.fullmatch(f))
    if toutes and c['derniere_migration'] != toutes[-1]:
        sys.exit(f'La base du poste est à la migration {c["derniere_migration"]}, le code à {toutes[-1]} : passer la migration sur le poste d\'abord (la page de contrôle en attend le nom).')

    # ---- 2. ce qui est en ligne, à l'instant ----
    print(f'2/6  lecture en ligne de {len(a_deposer_rel)} fichier(s) ({destination}/)')
    releve = fp.relever_en_ligne(destination, [rel for _, rel in a_deposer_rel] + ['index.html'])
    m = re.search(rb'\?v=([0-9A-Za-z]+)', (releve.get('index.html') or (0, b''))[1] or b'')
    version_en_ligne = m.group(1).decode() if m else '?'

    # ---- 3. les fichiers à déposer ----
    print('3/6  composition des fichiers')
    fichiers, journal, anciens, nouveaux, remplaces, zones_vides = {}, [], {}, [], {}, {}
    version_tete = '?'
    for etat, rel in a_deposer_rel:
        code, en_ligne = releve[rel]
        tete_octets = fp.git_fichier('HEAD', rel)
        base = fp.git_fichier(depuis, rel)
        if rel == '.htaccess':
            # illisible depuis le web (403) : celui en ligne est celui du paquet précédent, gardé pour le retour arrière
            ancien = Path(args.precedent) / 'A_DEPOSER' / '.htaccess' if args.precedent else None
            if ancien is None or not ancien.is_file():
                sys.exit('.htaccess : il faut --precedent (le paquet déposé avant) pour garder celui qui est en ligne dans ROLLBACK/.')
            if etat != 'A' and fp.sha_octets(ancien.read_bytes()) != fp.sha_octets(base):
                sys.exit('.htaccess : celui du paquet précédent n\'est pas celui du commit en ligne. À regarder à la main.')
            remplaces[rel] = ancien.read_bytes()
            fichiers[rel] = tete_octets
            journal.append((rel, 'REMPLACE le `.htaccess` de la racine (celui du paquet précédent, gardé dans `ROLLBACK/`)', len(tete_octets)))
            continue
        if etat == 'A':
            if code == 200 and fp.sha_octets(en_ligne) != fp.sha_octets(tete_octets):
                sys.exit(f'{rel} : nouveau dans git, mais un AUTRE fichier de ce nom est déjà en ligne. À regarder à la main.')
            fichiers[rel] = tete_octets
            if code != 200:
                nouveaux.append(rel)
            journal.append((rel, 'nouveau' if code != 200 else 'nouveau dans git, déjà en ligne à l\'identique', len(tete_octets)))
            continue
        if code != 200 or en_ligne is None:
            sys.exit(f'{rel} : modifié dans git, mais illisible en ligne (HTTP {code}). Rien n\'est fabriqué.')
        anciens[rel] = en_ligne
        if fp.sha_octets(en_ligne) == fp.sha_octets(base):
            fichiers[rel] = tete_octets
            journal.append((rel, f'en ligne = commit {depuis} : la version de git est déposée', len(tete_octets)))
            continue
        if not rel.endswith(TEXTE):
            sys.exit(f'{rel} : fichier binaire modifié dans git ET différent en ligne du commit {depuis}. À regarder à la main.')
        if rel in fp.SITE_PAGES:
            # une page : seul le gabarit est fusionné ; les zones publiées en ligne et la version sont mises à part
            g_ligne, z_ligne, v_ligne = gabarit(en_ligne)
            g_base, _, _ = gabarit(base)
            g_tete, z_tete, v_tete = gabarit(tete_octets)
            if len(v_tete) != 1:
                sys.exit(f'{rel} : la version ?v= n\'est pas unique dans HEAD ({v_tete}). À regarder à la main.')
            version_tete = v_tete[0]
            fusionne, conflits = fusion(g_ligne, g_base, g_tete)
            if conflits:
                sys.exit(f'{rel} : la retouche de git ne se reporte pas sur le gabarit de la page en ligne ({conflits} conflit(s)). Rien n\'est fabriqué.')
            depose, nouvelles = remplir(fusionne, z_ligne, z_tete, version_tete)
            if not retouche_identique(en_ligne, depose, base, tete_octets):
                sys.exit(f'{rel} : la différence entre la page en ligne et la page à déposer n\'est pas celle de git. Rien n\'est fabriqué.')
            obtenu = lignes_changees(g_ligne, fusionne)
            fichiers[rel] = depose
            zones_vides[rel] = nouvelles
            journal.append((rel, f'page EN LIGNE (publiée, `?v={",".join(v_ligne)}`) + la retouche de git sur son gabarit : {sum(1 for s, _ in obtenu if s == "-")} ligne(s) retirée(s), '
                                 f'{sum(1 for s, _ in obtenu if s == "+")} ajoutée(s) ; {len(z_ligne)} zone(s) publiée(s) intacte(s)'
                                 + (f', {len(nouvelles)} zone(s) nouvelle(s) vide(s) jusqu\'à « Publier » ({", ".join(nouvelles)})' if nouvelles else '')
                                 + f' ; version passée à `?v={version_tete}`', len(depose)))
            continue
        fusionne, conflits = fusion(en_ligne, base, tete_octets)
        if conflits:
            sys.exit(f'{rel} : la retouche de git ne se reporte pas sur la version en ligne ({conflits} conflit(s)). Rien n\'est fabriqué.')
        voulu, obtenu = lignes_changees(base, tete_octets), lignes_changees(en_ligne, fusionne)
        if voulu != obtenu:
            sys.exit(f'{rel} : la différence entre la version en ligne et la version à déposer n\'est pas celle de git. Rien n\'est fabriqué.')
        fichiers[rel] = fusionne
        journal.append((rel, f'version EN LIGNE + la retouche de git : {sum(1 for s, _ in obtenu if s == "-")} ligne(s) retirée(s), '
                             f'{sum(1 for s, _ in obtenu if s == "+")} ajoutée(s)', len(fusionne)))

    # les fichiers de Pupitre : tels quels depuis HEAD ; ceux du commit en ligne vont dans ROLLBACK/
    for etat, rel in pupitre_rel:
        fichiers[rel] = fp.git_fichier('HEAD', rel)
        if etat == 'A':
            nouveaux.append(rel)
            journal.append((rel, 'Pupitre : nouveau' + (' (migration, à passer dans Pupitre)' if MIGRATION.fullmatch(rel) else ''), len(fichiers[rel])))
        else:
            remplaces[rel] = fp.git_fichier(depuis, rel)
            journal.append((rel, f'Pupitre : version du commit `{tete}` ; celle de `{depuis}`, en ligne, gardée dans `ROLLBACK/`', len(fichiers[rel])))
    for rel in retires:
        remplaces[rel] = fp.git_fichier(depuis, rel)      # pour le retour arrière

    # ---- 4. le paquet ----
    nom = f'_deploy_pierre-bleuse_{args.env}_{maintenant.strftime("%Y-%m-%d-%H%M")}' + (f'_{args.etiquette}' if args.etiquette else '')
    sortie = (Path(args.sortie) if args.sortie else fp.PAQUETS) / nom
    if sortie.exists():
        sys.exit(f'{sortie} existe déjà.')
    print(f'4/6  {sortie}')
    a_deposer = sortie / 'A_DEPOSER'
    for rel, contenu in fichiers.items():
        f = a_deposer / rel
        f.parent.mkdir(parents=True, exist_ok=True)
        f.write_bytes(contenu)
        os.chmod(f, 0o644)
    reprise = []
    for rel in fichiers:
        if fp.reecrit_par_la_publication(rel):
            dst = a_deposer / 'pupitre' / 'deploy' / 'reprise' / rel
            dst.parent.mkdir(parents=True, exist_ok=True)
            dst.write_bytes(fichiers[rel])
            os.chmod(dst, 0o644)
            reprise.append(rel)

    # les copies de reprise du paquet précédent restées en ligne : à supprimer (elles portent des contenus du poste)
    fantomes = list(retires)
    if args.precedent:
        if not (Path(args.precedent) / 'A_DEPOSER').is_dir():
            sys.exit(f'{args.precedent} : ce n\'est pas un paquet (pas de dossier A_DEPOSER).')
        ancienne = Path(args.precedent) / 'A_DEPOSER' / 'pupitre' / 'deploy' / 'reprise'
        # un paquet sans page (Pupitre seul) n'a déposé aucune copie de reprise : rien à nettoyer
        for x in (sorted(ancienne.iterdir()) if ancienne.is_dir() else []):
            if x.is_dir() and not any(r.startswith(x.name + '/') for r in reprise):
                fantomes.append(f'pupitre/deploy/reprise/{x.name}')
            elif x.is_dir():
                fantomes += [f'pupitre/deploy/reprise/{p.relative_to(ancienne).as_posix()}' for p in sorted(x.rglob('*')) if p.is_file() and p.relative_to(ancienne).as_posix() not in reprise]
            elif x.name not in reprise and x.name not in fp.NOMS_IGNORES:
                fantomes.append(f'pupitre/deploy/reprise/{x.name}')

    cle = secrets.token_hex(12)
    page = (ICI / 'deploiement.php').read_text(encoding='utf-8')
    page = (page.replace('__PAQUET__', nom).replace('__ENV__', args.env).replace('__EMPREINTE__', hashlib.sha256(cle.encode()).hexdigest())
            .replace('__TABLES__', str(c['tables'])).replace('__MIGRATION__', c['derniere_migration']).replace('__MODE__', 'mise_a_jour')
            .replace('__FANTOMES__', '[' + ', '.join(fp.php_chaine(f) for f in fantomes) + ']'))
    (a_deposer / 'pupitre').mkdir(parents=True, exist_ok=True)
    (a_deposer / 'pupitre' / 'deploiement.php').write_text(page, encoding='utf-8')
    (a_deposer / 'pupitre' / 'deploy').mkdir(parents=True, exist_ok=True)
    (a_deposer / 'pupitre' / 'deploy' / '.htaccess').write_text("# Outillage de déploiement : jamais lu depuis le web (deploiement.php l'inclut en PHP). Effacé avec lui.\nRequire all denied\n", encoding='utf-8')
    n_manifeste = fp.ecrire_manifeste(a_deposer, nom, a_deposer / 'pupitre' / 'deploy' / '_manifeste.php')
    for p in a_deposer.rglob('*'):
        os.chmod(p, 0o755 if p.is_dir() else 0o644)

    # ---- 5. retour arrière ----
    rb = sortie / 'ROLLBACK'
    for rel, contenu in {**anciens, **remplaces}.items():
        f = rb / 'A_REPOSER' / rel
        f.parent.mkdir(parents=True, exist_ok=True)
        f.write_bytes(contenu)
    rb.mkdir(parents=True, exist_ok=True)
    (rb / 'A_SUPPRIMER.txt').write_text('# Fichiers NOUVEAUX de ce paquet, chemins relatifs à la destination. Les supprimer, avec les fichiers de A_REPOSER/\n'
                                        '# remis en place, ramène le serveur à son état d\'avant le dépôt.\n' + '\n'.join(sorted(nouveaux)) + '\n', encoding='utf-8')
    quand = maintenant.strftime('%d/%m/%Y à %Hh%M')
    n_reposer = len(anciens) + len(remplaces)
    if args.mise_a_jour:
        v_avant, v_apres = version_pupitre(depuis), version_pupitre('HEAD')
        (rb / 'LISEZ-MOI.md').write_text(f"""# Retour arrière — `{nom}`

Ce paquet a changé des fichiers du site et de Pupitre ({v_avant} → {v_apres}) et demandé une migration de la base (passée dans Pupitre,
après sauvegarde). Il n'a déposé aucune donnée publiée.

1. Reposer par FTP le contenu de `A_REPOSER/` ({n_reposer} fichier(s) : pour les pages, les versions lues en ligne le {quand} ;
   pour `.htaccess`, celle du paquet précédent ; pour Pupitre, les fichiers du commit `{depuis}`, ceux qui étaient en ligne ; afficher
   les fichiers cachés), en écrasant. Si FTP refuse d'écraser une page (elle appartient à PHP) : la supprimer par FTP, puis la renvoyer.
2. Supprimer les {len(nouveaux)} fichier(s) de `A_SUPPRIMER.txt`.
3. **La base.** La migration {', '.join(f'`{m}`' for m in migrations) or '(aucune)'} a été passée dans Pupitre, qui a sauvegardé la base avant dans
   `pupitre/stockage/sauvegardes/` ; la page de contrôle en a aussi proposé une copie à télécharger. Pour revenir à l'état exact :
   restaurer cette sauvegarde. Pour laisser la base telle quelle : la version {v_avant} ignore les réglages et libellés qu'une
   migration ajoute ; vérifier seulement que Pupitre s'ouvre (s'il réclame une migration inconnue, restaurer la sauvegarde).
4. **Republier depuis Pupitre** (Site internet › Publication › Publier) : les pages reposées retrouvent les contenus du jour, et le
   plan du site (`sitemap.xml`) est réécrit par la version {v_avant}. Supprimer par FTP ce que la version {v_apres} seule écrivait, s'il
   existe : les dossiers `concerts/` et `albums/`, les fichiers `sitemap-*.xml`, le fichier `<clé>.txt` d'IndexNow (32 caractères hexadécimaux).

Valable tant que `A_REPOSER/` existe.
""", encoding='utf-8')
    else:
        (rb / 'LISEZ-MOI.md').write_text(f"""# Retour arrière — `{nom}`

Ce paquet n'a touché ni la base, ni les données publiées, ni Pupitre : le retour arrière ne concerne que des fichiers du site.

1. Reposer par FTP le contenu de `A_REPOSER/` ({n_reposer} fichier(s) : les versions lues en ligne le {quand},
   et pour `.htaccess` celle du paquet précédent ; afficher les fichiers cachés), en écrasant. Si FTP refuse d'écraser une page (elle appartient à PHP) : la supprimer par FTP, puis la renvoyer.
2. Supprimer les {len(nouveaux)} fichier(s) de `A_SUPPRIMER.txt`.
3. Si une publication a eu lieu en ligne entre le dépôt et ce retour arrière : **republier depuis Pupitre** (Site internet ›
   Publication), pour que les pages reposées retrouvent les contenus du jour.

Valable tant que `A_REPOSER/` existe. Aucune sauvegarde de base n'est nécessaire : la base n'a pas bougé.
""", encoding='utf-8')

    # ---- 6. vérifications ----
    print('6/6  vérifications')
    probleme = []
    permis = set(fichiers) | {'pupitre/deploiement.php', 'pupitre/deploy/.htaccess', 'pupitre/deploy/_manifeste.php'} | {f'pupitre/deploy/reprise/{r}' for r in reprise}
    for f in sorted(p for p in a_deposer.rglob('*') if p.is_file()):
        rel = f.relative_to(a_deposer).as_posix()
        if rel not in permis:
            probleme.append(f'fichier inattendu : {rel}')
        if donnee_publiee(rel) or (rel.startswith('pupitre/deploy/reprise/') and donnee_publiee(rel[len('pupitre/deploy/reprise/'):])):
            probleme.append(f'donnée publiée dans le paquet : {rel}')
        if any(x.search(rel) for x in fp.CHEMINS_SENSIBLES):
            probleme.append(f'chemin sensible : {rel}')
        if f.suffix in ('.php', '.js', '.json', '.html', '.css', '.svg', '.webmanifest', ''):
            texte = f.read_text(encoding='utf-8', errors='ignore')
            if any(x.search(texte) for x in fp.MOTIFS_SECRETS):
                probleme.append(f'secret possible : {rel}')
    for rel in ['pupitre/deploiement.php', 'pupitre/deploy/_manifeste.php'] + [r for r in fichiers if r.endswith('.php')]:
        r = subprocess.run([fp.PHP, '-l', str(a_deposer / rel)], capture_output=True, text=True)
        if r.returncode != 0:
            probleme.append(f'syntaxe PHP : {rel}')
    for rel in anciens:
        if rel in fp.SITE_PAGES:
            if not retouche_identique(anciens[rel], fichiers[rel], fp.git_fichier(depuis, rel), fp.git_fichier('HEAD', rel)):
                probleme.append(f'{rel} : diffère de la page en ligne autrement que par la retouche de git sur son gabarit')
            if VERSION.findall(fichiers[rel].decode('utf-8')) and set(v[3:] for v in VERSION.findall(fichiers[rel].decode('utf-8'))) != {version_tete}:
                probleme.append(f'{rel} : version ?v= inattendue')
        elif rel.endswith(TEXTE) and lignes_changees(anciens[rel], fichiers[rel]) != lignes_changees(fp.git_fichier(depuis, rel), fp.git_fichier('HEAD', rel)):
            probleme.append(f'{rel} : diffère de la version en ligne autrement que par la retouche de git')
    if not args.mise_a_jour and any(r.startswith('pupitre/') for r in fichiers):
        probleme.append('un fichier de Pupitre dans un correctif')
    if probleme:
        shutil.rmtree(sortie)
        sys.exit('PAQUET REFUSÉ (dossier supprimé) :\n' + '\n'.join(probleme))

    # ---- LISEZ-MOI ----
    refuses = [r for r in reprise]
    tableau = '\n'.join(f'| `{rel}` | {quoi} |' for rel, quoi, _ in journal)
    exclus = '\n'.join(f'| `{rel}` | {raison} |' for rel, raison in ecartes) or '| _aucun fichier du delta n\'a été écarté_ | |'
    liste_fantomes = '\n'.join(f'- `{f}`' for f in fantomes) or '_aucun_'
    sujet = fp.git('log', '-1', '--format=%s', 'HEAD')
    # un fichier caché (.htaccess, .user.ini) est fermé au web, un script PHP répond selon ses paramètres : leurs contrôles
    # se donnent par --controle
    controles = [f'| `{public}/{rel}` | 200 |' for rel in nouveaux[:12]
                 if not rel.startswith('pupitre/') and not os.path.basename(rel).startswith('.') and not rel.endswith('.php')]
    if args.mise_a_jour:
        pages = [r for r in anciens if r in fp.SITE_PAGES]
        controles += [f'| chaque page du site{" (" + ", ".join(f"`{r}`" for r in pages) + ")" if pages else ""}, rechargée sans le cache | s\'affiche comme avant, avec les contenus publiés à l\'étape 7 |']
    else:
        controles += [f'| `{public}/{rel}` (recharger sans le cache) | la retouche y est ; **les contenus sont ceux d\'avant** (agenda, presse, textes, vidéos, musique) |' for rel in anciens if rel in fp.SITE_PAGES]
    controles += ['| ' + ' | '.join(x.strip() for x in ligne.split('|', 1)) + ' |' for ligne in args.controle]
    controles = '\n'.join(controles)
    liste_refus = ', '.join(f'`{r}`' for r in refuses)
    mise_en_place = (f'- Section « Fichiers déposés » : « … identiques sur {n_manifeste}, {len(refuses)} différent(s) ». Cliquer « **Mettre en place ces {len(refuses)} fichier(s)** »,\n'
                     f'  puis « Relancer les contrôles » : « les {n_manifeste} fichiers sont présents et identiques ».' if refuses else
                     f'- Section « Fichiers déposés » : « les {n_manifeste} fichiers sont présents et identiques » (aucune page à mettre en place dans ce paquet).')
    filezilla_aucun = ('3. **FileZilla ne doit échouer sur aucun fichier** : ce paquet ne dépose aucune page réécrite par la publication en ligne.\n'
                       '   Un fichier en rouge est anormal : ne pas insister, l\'étape 2 dira lequel manque.')
    filezilla_refus = (f'3. **FileZilla échouera sur {len(refuses)} page(s), en rouge : c\'est attendu.** Ces pages ont été réécrites par la publication en ligne,\n'
                       f'   elles appartiennent à PHP et le compte FTP ne peut pas les écraser : {liste_refus}. Ne rien\n'
                       '   supprimer, ne pas insister : l\'étape 2 les met en place. Si FileZilla n\'échoue pas, les pages sont déjà en place : l\'étape 2 le dira.')
    filezilla_refus_correctif = (f'3. **FileZilla échouera sur {len(refuses)} page(s), en rouge : c\'est attendu.** Ces pages ont été réécrites par la publication en ligne,\n'
                                 f'   elles appartiennent à PHP et le compte FTP ne peut pas les écraser : {liste_refus}. Ne rien\n'
                                 '   supprimer, ne pas insister : l\'étape 2 les met en place. Tant que l\'étape 2 n\'est pas faite, le site reste exactement comme avant.\n'
                                 '   Si FileZilla n\'échoue pas, les pages sont déjà en place : l\'étape 2 le dira (« présents et identiques », pas de bouton).')
    site_fichiers = [r for r in fichiers if not r.startswith('pupitre/')]
    pup_fichiers = [r for r in fichiers if r.startswith('pupitre/')]
    pup_nouveaux = [r for r in nouveaux if r.startswith('pupitre/')]
    site_nouveaux = [r for r in nouveaux if not r.startswith('pupitre/')]
    zones_txt = '\n'.join(f'  - `{rel}` : {", ".join(z)}' for rel, z in zones_vides.items() if z) or '  - _aucune_'
    n_migr_avant = sum(1 for f in fp.git('ls-tree', '-r', '--name-only', depuis, 'pupitre/sql/migrations').splitlines() if MIGRATION.fullmatch(f))
    pages_bloc = f"""- **Les pages** : chaque page déposée est **la page en ligne, lue le {quand}**, dont seul le gabarit reçoit la retouche.
  Ses zones publiées (agenda, presse, textes légaux, description…) sont gardées à l'octet près : le script l'a vérifié avant d'écrire
  le paquet. Seule sa version `?v=` passe de `{version_en_ligne}` à `{version_tete}`, pour que les navigateurs rechargent les css/js
  déposés en même temps. Une zone nouvelle dans le gabarit arrive vide : « Publier » la remplit avec les contenus du serveur.
  Zones nouvelles, vides jusqu'à « Publier » :
{zones_txt}"""

    if args.mise_a_jour:
        v_avant, v_apres = version_pupitre(depuis), version_pupitre('HEAD')
        reglages_txt = '\n'.join(f'{i}. {t}' for i, t in enumerate(args.reglage, 1)) or '_rien de particulier : les réglages existants suffisent_'
        apres_txt = '\n'.join(f'- {t}' for t in args.apres) or '_rien_'
        migr_txt = ', '.join(f'`{m}`' for m in migrations) or 'aucune'
        env_txt = ', '.join(f'`{v}`' for v in env_nouvelles) or 'aucune variable nouvelle'
        (sortie / 'LISEZ-MOI.md').write_text(f"""# Pierre Bleuse — mise à jour de Pupitre ({v_avant} → {v_apres}) et retouche du site en production, sans aucune donnée

**Paquet `{nom}`** · fabriqué le {maintenant.strftime('%d/%m/%Y')} à {maintenant.strftime('%Hh%M')} · **le site est en production : ce paquet porte le code (site et Pupitre) et une migration à passer dans Pupitre ; ni la base, ni les contenus publiés**

| | |
|---|---|
| **Destination** | `{destination}/` (le dossier `/pierrebleuse/` du serveur, servi au public par `{public}/`). Dépôt par FTP / FileZilla |
| **Environnement** | `{args.env}` — **uniquement**. Un seul site, un seul environnement |
| **En ligne aujourd'hui** | le commit `{depuis}` (Pupitre {v_avant}, {n_migr_avant} migrations), site publié en ligne en version `{version_en_ligne}` (lu le {quand}) |
| **Ce qui change** | site : **{len(anciens) + sum(1 for r in remplaces if not r.startswith('pupitre/'))} fichier(s) retouché(s) ou remplacé(s), {len(site_nouveaux)} nouveau(x)** ; Pupitre : **{len(pup_fichiers) - len(pup_nouveaux)} fichier(s) remplacé(s), {len(pup_nouveaux)} nouveau(x)** ; {len(retires)} retiré(s). **Migration à passer dans Pupitre : {migr_txt}.** `.env` : {env_txt} |
| **Source** | le commit `{tete}` (« {sujet} »), delta `{depuis}..{tete}` |

> ## 🔑 Clé de ce paquet
>
> ```
> {cle}
> ```
>
> Elle ouvre la page de contrôle `pupitre/deploiement.php`. Elle n'existe que dans ce fichier, qui ne monte jamais sur le serveur.

**En bref.** Déposer `A_DEPOSER/` (1) → page de contrôle, « Mettre en place » les pages (2) → restes du dépôt précédent (3) →
**télécharger la sauvegarde de la base** (4) → **passer la migration dans Pupitre** (5) → réglages propres à cette livraison (6) →
**Publier** (7) → contrôles (8) → après la mise en ligne (9) → effacer l'outillage (10).

## Ce que ce paquet ne touche pas

- **La base de données** : aucun script SQL dans le paquet, aucun bouton de base sur la page de contrôle. La seule écriture est la
  migration {migr_txt}, **passée dans Pupitre** (étape 5), après la sauvegarde que Pupitre fait lui-même et celle de l'étape 4.
- **Les contenus publiés** : `data/*.js`, `data/*.json`, `css/reglages.css`, `sitemap.xml` ne sont pas dans le paquet. Ceux du serveur restent,
  jusqu'à ce que « Publier » (étape 7) les réécrive **avec les contenus de la base en ligne**.
- **`.env`, `stockage/`, la médiathèque, les comptes** : absents du paquet. Le compte FTP ne touche pas à `pupitre/.env` ni à `pupitre/stockage/`
  en déposant `A_DEPOSER/` par-dessus (ces chemins n'y sont pas).
{pages_bloc}

## Ce que contient `A_DEPOSER/`

| Fichier | D'où il vient |
|---|---|
{tableau}
| `pupitre/deploiement.php`, `pupitre/deploy/` | l'outillage : page de contrôle, manifeste ({n_manifeste} empreintes), copies de reprise de {len(reprise)} page(s) |

## Marche à suivre

### Avant de commencer

- **Ne rien publier depuis Pupitre entre la fabrication de ce paquet et la fin de l'étape 2.** Les pages du paquet sont celles de la
  version `{version_en_ligne}`. Si une publication a eu lieu depuis le {quand}, faire quand même les étapes 1 et 2 : l'étape 7 republie.
- **Pupitre est indisponible entre l'étape 1 et l'étape 5** : dès que les fichiers {v_apres} sont en place, il n'ouvre que l'écran
  « Base de données » tant que la migration n'est pas passée. Prévenir, et finir les saisies en cours avant de déposer.
- Le site, lui, reste servi pendant toute l'opération ; entre l'étape 1 et l'étape 7, il montre ses pages d'avant, avec la retouche.

### Étape 1 — Déposer `A_DEPOSER/` *(FileZilla)*

1. Menu **Serveur › Forcer l'affichage des fichiers cachés**.
2. Envoyer **le contenu** de `A_DEPOSER/` dans `/pierrebleuse/`, en écrasant.
{filezilla_refus if refuses else filezilla_aucun}

### Étape 2 — Page de contrôle : mettre en place les pages

`{destination}/pupitre/deploiement.php`, saisir la clé, « Lancer les contrôles ».

{mise_en_place}
- Section « Base » : « Migrations : {len(migrations)} en attente ({', '.join(migrations)}) : Pupitre affichera l'écran « Base » pour les passer » et
  « Migration du paquet : {migrations[-1] if migrations else '…'} n'est pas passée dans cette base ». **C'est l'état attendu** avant l'étape 5.

### Étape 3 — Supprimer les restes du dépôt précédent

Bouton « **Supprimer les fichiers de l'ancien dépôt** », s'il paraît : ce sont les copies de reprise du paquet précédent restées dans
`pupitre/deploy/reprise/` (elles portent des contenus du poste) et les fichiers que cette version retire. S'il ne paraît pas, il n'y a rien à supprimer.

{liste_fantomes}

### Étape 4 — Sauvegarder la base *(page de contrôle)*

Bouton « **Télécharger une sauvegarde** » : un `.sql` de toute la base telle qu'elle est en ligne, à garder sur le poste. Rien n'est écrit
sur le serveur. C'est la copie qui sert au retour arrière de la base (`ROLLBACK/LISEZ-MOI.md`).

### Étape 5 — Passer la migration dans Pupitre

Ouvrir `{destination}/pupitre/` et se connecter. Pupitre n'ouvre que l'écran **« Base de données »** : il propose {migr_txt}. Le lancer :
Pupitre **sauvegarde la base dans `stockage/sauvegardes/`**, passe la migration, puis s'ouvre normalement ; l'écran « Nouveautés {v_apres} »
(Aide › Nouveautés) résume la livraison. Revenir sur la page de contrôle, « Relancer les contrôles » : « Migrations : {n_migr_avant + len(migrations)} passées
sur {n_migr_avant + len(migrations)} fichiers, dernière : {migrations[-1] if migrations else '…'} ».

### Étape 6 — Réglages propres à cette livraison *(dans Pupitre, avant de publier)*

{reglages_txt}

### Étape 7 — Publier *(indispensable)*

Pupitre › **Site internet › Publication**. L'écran liste des écarts : ce sont les zones des pages déposées (vides ou d'avant) et tout
ce que la version {v_apres} écrit de nouveau. Cliquer **« Publier »**. Les pages, `data/`, `css/reglages.css` et le plan du site sont réécrits
**avec les contenus de la base en ligne**. Relancer l'écran : aucun écart.

### Étape 8 — Contrôler

| Adresse ou geste | Attendu |
|---|---|
{controles}
| Pupitre › Site internet › Publication | aucun écart après « Publier » |

### Étape 9 — Après la mise en ligne

{apres_txt}

### Étape 10 — Effacer l'outillage *(ne pas la sauter)*

Sur la page de contrôle : « **Effacer cet outillage** ». Vérifier que `{destination}/pupitre/deploiement.php` répond **404**. Si la
page dit que des fichiers restent, les supprimer par FTP (`pupitre/deploiement.php`, dossier `pupitre/deploy/`).

## Retour arrière

`ROLLBACK/LISEZ-MOI.md` : fichiers du site et de Pupitre à reposer, fichiers nouveaux à supprimer, et la base par la sauvegarde de l'étape 4.

## Volontairement exclus

| Élément | Raison |
|---|---|
{exclus}
| `data/`, `css/reglages.css`, `sitemap.xml` et ses parties, `concerts/`, `albums/`, la clé IndexNow | écrits par la publication en ligne : ceux du serveur font autorité |
| la base, `.env`, `stockage/`, la médiathèque | ce paquet n'y touche pas (hors la migration, passée dans Pupitre) |
| `docs/`, `outils/`, `mise-a-jour-base/`, `pupitre/tests/` | jamais servis |

## Suite, pour le dépôt de code

Le prochain paquet se fabrique avec `--depuis {tete}` (ce commit est celui qui sera en ligne), et `--precedent` sur ce dossier-ci.
""", encoding='utf-8')
    else:
        (sortie / 'LISEZ-MOI.md').write_text(f"""# Pierre Bleuse — correctif du site en production, sans aucune donnée

**Paquet `{nom}`** · fabriqué le {maintenant.strftime('%d/%m/%Y')} à {maintenant.strftime('%Hh%M')} · **le site est en production : ce paquet ne porte que la retouche, ni la base, ni les contenus publiés, ni Pupitre**

| | |
|---|---|
| **Destination** | `{destination}/` (le dossier `/pierrebleuse/` du serveur, servi au public par `{public}/`). Dépôt par FTP / FileZilla |
| **Environnement** | `{args.env}` — **uniquement**. Un seul site, un seul environnement |
| **En ligne aujourd'hui** | le commit `{depuis}`, site publié en ligne en version `{version_en_ligne}` (lu le {quand}) |
| **Ce qui change** | **{len(anciens) + len(remplaces)} fichier(s) retouché(s) ou remplacé(s), {len(nouveaux)} nouveau(x)**, {len(retires)} retiré(s). Aucune migration, rien dans `.env` |
| **Source** | le commit `{tete}` (« {sujet} »), delta `{depuis}..{tete}` |

> ## 🔑 Clé de ce paquet
>
> ```
> {cle}
> ```
>
> Elle ouvre la page de contrôle `pupitre/deploiement.php`. Elle n'existe que dans ce fichier, qui ne monte jamais sur le serveur.

## Ce que ce paquet ne touche pas

- **La base de données** : aucune migration, aucun script SQL, aucun bouton de base à utiliser.
- **Les contenus publiés** : `data/*.js`, `data/*.json` et `css/reglages.css` ne sont pas dans le paquet. Ceux du serveur restent.
- **Pupitre** : aucun fichier de l'application. Seuls `pupitre/deploiement.php` et `pupitre/deploy/` (l'outillage, à effacer) arrivent.
- **`.env`, `stockage/`, la médiathèque** : absents du paquet.
{pages_bloc}

## Ce que contient `A_DEPOSER/`

| Fichier | D'où il vient |
|---|---|
{tableau}
| `pupitre/deploiement.php`, `pupitre/deploy/` | l'outillage : page de contrôle, manifeste ({n_manifeste} empreintes), copies de reprise de {len(reprise)} page(s) |

## Marche à suivre

### Avant de commencer

**Ne rien publier depuis Pupitre entre la fabrication de ce paquet et la fin de l'étape 2.** Les pages du paquet sont celles de la
version `{version_en_ligne}`. Si une publication a eu lieu depuis le {quand}, faire quand même les étapes 1 et 2, puis
**republier une fois** (Site internet › Publication › Publier) : les pages retrouvent les contenus du jour, et gardent la retouche.

### Étape 1 — Déposer `A_DEPOSER/` *(FileZilla)*

1. Menu **Serveur › Forcer l'affichage des fichiers cachés**.
2. Envoyer **le contenu** de `A_DEPOSER/` dans `/pierrebleuse/`, en écrasant.
{filezilla_refus_correctif if refuses else filezilla_aucun}

### Étape 2 — Page de contrôle : mettre en place les pages

`{destination}/pupitre/deploiement.php`, saisir la clé, « Lancer les contrôles ».

{mise_en_place}
- **Ne pas utiliser** « Télécharger une sauvegarde » (inutile ici, sans danger) ; la page n'offre aucun bouton qui écrive dans la base.

### Étape 3 — Supprimer les restes du dépôt précédent

Bouton « **Supprimer les fichiers de l'ancien dépôt** ». Ce sont les copies de reprise du paquet précédent, restées dans
`pupitre/deploy/reprise/` parce que son outillage n'avait pas été effacé. **Elles portent des contenus du poste de travail** : tant
qu'elles étaient là avec l'ancienne page de contrôle, un clic sur « Mettre en place » aurait remplacé les contenus en ligne par ceux
du poste. La page de contrôle de ce paquet-ci ne sait pas les mettre en place ; ce bouton les supprime.

{liste_fantomes}

### Étape 4 — Contrôler

| Adresse ou geste | Attendu |
|---|---|
{controles}
| Pupitre › Site internet › Publication | aucun écart nouveau ; « Publier » n'est pas nécessaire (sauf le cas de « Avant de commencer ») |

### Étape 5 — Effacer l'outillage *(ne pas la sauter)*

Sur la page de contrôle : « **Effacer cet outillage** ». Vérifier que `{destination}/pupitre/deploiement.php` répond **404**. Si la
page dit que des fichiers restent, les supprimer par FTP (`pupitre/deploiement.php`, dossier `pupitre/deploy/`).

## Retour arrière

`ROLLBACK/LISEZ-MOI.md`. Il ne concerne que des fichiers du site ; la base n'a pas bougé.

## Volontairement exclus

| Élément | Raison |
|---|---|
{exclus}
| `data/`, `css/reglages.css` | écrits par la publication en ligne : ceux du serveur font autorité |
| tout `pupitre/` hors outillage | aucun fichier de Pupitre n'a changé entre `{depuis}` et `{tete}` |
| la base, `.env`, `stockage/`, la médiathèque | ce paquet n'y touche pas |
| `docs/`, `outils/`, `mise-a-jour-base/` | jamais servis |
""", encoding='utf-8')

    print(f'\nPaquet : {sortie}')
    print(f'  A_DEPOSER : {len(site_fichiers)} fichier(s) du site ({len(anciens)} retouché(s), {sum(1 for r in remplaces if not r.startswith("pupitre/"))} remplacé(s), {len(site_nouveaux)} nouveau(x))'
          + (f' + {len(pup_fichiers)} fichier(s) de Pupitre ({len(pup_nouveaux)} nouveau(x))' if pup_fichiers else '') + f' + outillage ; reprise : {len(reprise)} page(s)')
    for rel, quoi, taille in journal:
        print(f'    {rel} — {quoi}')
    print(f'  Écartés du delta : {[r for r, _ in ecartes] or "aucun"}')
    print(f'  Restes du dépôt précédent à supprimer : {len(fantomes)}')
    if args.mise_a_jour:
        print(f'  Migration(s) à passer dans Pupitre : {migrations or "aucune"} ; .env : {env_nouvelles or "rien de nouveau"}')
    print(f'  En ligne : version {version_en_ligne} ; clé du paquet dans le LISEZ-MOI')
    print('  Vérifications : aucune donnée publiée, aucun secret ; chaque page = la page en ligne + la retouche de git sur son gabarit, zones publiées intactes.')


if __name__ == '__main__':
    main()
