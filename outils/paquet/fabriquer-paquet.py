#!/usr/bin/env python3
"""Fabrique le paquet de déploiement de Pierre Bleuse : le site statique ET Pupitre.

    python3 outils/paquet/fabriquer-paquet.py --env qualif        la préproduction (production.carrel-communication.com/pierrebleuse/)
    python3 outils/paquet/fabriquer-paquet.py --env prod          la production (www.pierrebleuse.com, à côté de l'ancien site)
    options : --destination URL   adresse publique du site déposé (sans barre finale)
              --reference COMMIT  le commit qui est en ligne (delta, ROLLBACK, fichiers de l'ancien dépôt) ; vide = rien en ligne
              --etiquette mot     ajoute un mot au nom du dossier
              --sans-base         ne réécrit pas la base d'installation (essais)
              --sortie DOSSIER    fabrique ailleurs (essais)

Convention du poste (« _deploy ») : _deploy/pierre-bleuse/_deploy_<site>_<env>_<AAAA-MM-JJ-HHMM>/ avec
    A_DEPOSER/    miroir exact de l'arborescence web. Seul dossier à envoyer par FTP
    ROLLBACK/     les versions en ligne des fichiers écrasés ou retirés (A_REPOSER/), les nouveaux à supprimer (A_SUPPRIMER.txt)
    LISEZ-MOI.md  objet, marche à suivre, contrôles, exclusions, décisions
    BASE/         script SQL d'installation de la base (sans mot de passe ni donnée de personne) ; copie dans
                  A_DEPOSER/pupitre/deploy/installation.sql, que la page de contrôle joue puis efface
    MEDIATHEQUE/  les originaux de la médiathèque, à déposer dans pupitre/stockage/medias/
    OUVERTURE/    (prod seulement) redirections de l'ancien site, robots.txt, sitemap.xml

LE PAQUET EST UNE COPIE DE L'ARBRE DE TRAVAIL : il faut donc avoir publié depuis Pupitre (« Le site » › Publier) avant de le
fabriquer, sinon le site embarque d'anciens contenus. Le script le contrôle, le dit dans le LISEZ-MOI et ne l'écrit pas en silence.
Le delta se CALCULE contre le commit en ligne (--reference), jamais contre le dernier commit : les commits et les dépôts FTP ne
sont pas synchronisés. Aucun secret n'entre dans le paquet ; la base lue pour écrire BASE/ n'est jamais modifiée.
"""
import argparse
import datetime
import hashlib
import json
import os
import re
import secrets
import shutil
import subprocess
import sys
from pathlib import Path

DEPOT = Path(__file__).resolve().parents[2]          # pierreBleuse/
PAQUETS = DEPOT.parent / '_deploy' / 'pierre-bleuse'
MODELES = Path(__file__).resolve().parent
SITE = 'pierre-bleuse'

ENVS = {
    'qualif': {'libelle': 'préproduction', 'destination': 'https://production.carrel-communication.com/pierrebleuse', 'reference': '76b1ce5',
               'modele': 'LISEZ-MOI.qualif.modele.md', 'rollback': 'ROLLBACK.qualif.modele.md', 'ouverture': False, 'htaccess_racine': True},
    'prod': {'libelle': 'production', 'destination': 'https://www.pierrebleuse.com/nouveau', 'reference': '',
             'modele': 'LISEZ-MOI.modele.md', 'rollback': 'ROLLBACK.modele.md', 'ouverture': True, 'htaccess_racine': False},
}

# ---- ce qui part, ce qui reste ------------------------------------------------------------------
SITE_PAGES = ['index.html', 'concerts.html', 'presse.html', 'mentions-legales.html', 'confidentialite.html', 'credits.html']
SITE_DOSSIERS = ['css', 'js', 'data', 'assets']
EXCLUS_SITE = {
    'data/presse-exemples.js': 'faux articles de la maquette (ne sont plus chargés par le site)',
    'assets/presse/exemples': 'faux logos de la maquette (ne sont plus chargés par le site)',
}
EXCLUS_PUPITRE = {
    'pupitre/.env': 'secrets : se crée ou se complète sur le serveur, à partir de .env.exemple',
    'pupitre/LISEZ-MOI.md': 'documentation interne (le mode d\'emploi est dans Pupitre, page « Aide »)',
    'pupitre/stockage': 'données (médiathèque, journaux, sauvegardes, dépôts) : seul stockage/.htaccess part',
    'pupitre/tests': 'essais automatiques, jamais servis',
    'pupitre/ressources/charteGraphique': 'sources de la charte graphique (4 Mo), jamais servies',
    'pupitre/sql/installation': 'aides à l\'installation en ligne de commande, remplacées par BASE/',
    'pupitre/sql/schema.sql': 'structure de la version 1, utile à la seule reprise depuis un ancien site',
    'pupitre/sql/structure.php': 'outil de développement (réécrit sql/installation/)',
    'pupitre/sql/mise-a-jour.php': 'outil de développement (mise à jour de la base d\'un autre poste)',
}
NOMS_IGNORES = {'.DS_Store', '__pycache__', '.git', '.gitkeep'}
OUTILLAGE = {'pupitre/deploiement.php', 'pupitre/deploy/_manifeste.php', 'pupitre/deploy/installation.sql'}
GENERES = {'.htaccess', 'pupitre/deploy/.htaccess'}                                 # écrits par ce script pour l'environnement, sans source dans le dépôt
CHEMINS_SENSIBLES = [re.compile(p) for p in (r'(^|/)\.env$', r'(^|/)secrets?\.php$', r'\.sql$', r'(^|/)stockage/(?!\.htaccess$)', r'(^|/)\.git(/|$)')]
MOTIFS_SECRETS = [re.compile(p) for p in (r'sk-ant-[A-Za-z0-9_\-]{12,}', r'(?m)^(BD_MOT_DE_PASSE|MAILJET_SECRET|MAILJET_CLE|ANTHROPIC_API_KEY|IMAP_MOT_DE_PASSE|METRICOOL_JETON|CRON_CLE)=\S+')]
HTACCESS_QUALIF = """# Préproduction Pierre Bleuse (écrit par outils/paquet/fabriquer-paquet.py, environnement qualif) : jamais indexée, jamais listée.
# Ce fichier est propre à la préproduction : il ne va pas en production.
Options -Indexes
<IfModule mod_headers.c>
  Header always set X-Robots-Tag "noindex, nofollow"
</IfModule>
"""


def php_cli():
    for c in (os.environ.get('PHP_CLI', ''), '/Applications/MAMP/bin/php/php/bin/php', shutil.which('php') or ''):
        if c and Path(c).is_file():
            return c
    sys.exit('PHP en ligne de commande introuvable (variable PHP_CLI).')


PHP = php_cli()


def sha(chemin):
    h = hashlib.sha256()
    with open(chemin, 'rb') as f:
        for bloc in iter(lambda: f.read(1 << 20), b''):
            h.update(bloc)
    return h.hexdigest()


def octets(n):
    return f'{n / 1048576:.1f} Mo' if n >= 1048576 else f'{n / 1024:.0f} Ko'


def exclu(rel):
    """Vrai si ce chemin (relatif au dépôt) ne part pas."""
    if any(p in NOMS_IGNORES or p.startswith('._') for p in rel.split('/')):
        return True
    if rel == 'pupitre/stockage/.htaccess':
        return False
    return any(rel == x or rel.startswith(x + '/') for x in list(EXCLUS_SITE) + list(EXCLUS_PUPITRE))


def dans_le_perimetre(rel):
    """Vrai si ce chemin appartient à ce qu'on dépose (site + Pupitre), avant exclusions."""
    return rel in SITE_PAGES or any(rel.startswith(d + '/') for d in SITE_DOSSIERS) or rel.startswith('pupitre/')


def fichiers_a_deposer():
    """[chemin relatif au dépôt] des fichiers du paquet."""
    sortie = []
    racines = [DEPOT / p for p in SITE_PAGES] + [DEPOT / d for d in SITE_DOSSIERS] + [DEPOT / 'pupitre']
    for r in racines:
        if r.is_file():
            sortie.append(r.relative_to(DEPOT).as_posix())
            continue
        for dossier, sous, noms in os.walk(r):
            sous[:] = sorted(d for d in sous if not exclu(Path(dossier, d).relative_to(DEPOT).as_posix()))
            for n in sorted(noms):
                rel = Path(dossier, n).relative_to(DEPOT).as_posix()
                if not exclu(rel):
                    sortie.append(rel)
    if 'pupitre/stockage/.htaccess' not in sortie and (DEPOT / 'pupitre/stockage/.htaccess').is_file():
        sortie.append('pupitre/stockage/.htaccess')
    return sorted(set(sortie))


# ---- git ------------------------------------------------------------------------------------------
def git(*args, binaire=False):
    r = subprocess.run(['git', '-C', str(DEPOT), *args], capture_output=True, text=not binaire)
    if r.returncode != 0:
        return None if binaire else ''
    return r.stdout if binaire else r.stdout.strip()


def git_arbre(ref):
    return set((git('ls-tree', '-r', '--name-only', ref) or '').splitlines())


def git_fichier(ref, rel):
    return git('show', f'{ref}:{rel}', binaire=True)


# ---- contrôles avant fabrication ------------------------------------------------------------------
def controles_pupitre():
    r = subprocess.run([PHP, str(MODELES / 'controles.php')], capture_output=True, text=True, timeout=120)
    if r.returncode != 0:
        sys.exit('Contrôles de Pupitre impossibles :\n' + (r.stderr or r.stdout)[-800:])
    return json.loads(r.stdout)


def lire(rel):
    try:
        return (DEPOT / rel).read_text(encoding='utf-8')
    except (OSError, UnicodeDecodeError):
        return ''


def preflight(c):
    """Ce qui empêche d'OUVRIR le site au public, ou qui reste à décider. [(niveau, titre, détail, remède)]."""
    p = []
    if c['erreur']:
        p.append(('bloquant', 'Écart base ↔ site impossible à calculer', c['erreur'], 'Lire l\'écran « Le site » de Pupitre.'))
    elif c['ecarts']:
        p.append(('bloquant', f'{len(c["ecarts"])} fichier(s) du site ne reflètent pas la base de Pupitre',
                  ', '.join(c['ecarts']), 'Pupitre › « Le site » › Publier, puis refabriquer le paquet.'))
    if c['migrations_en_attente']:
        p.append(('bloquant', 'Des migrations attendent sur ce poste', ', '.join(c['migrations_en_attente']), 'php pupitre/sql/migrer.php'))
    servis = SITE_PAGES + [f for f in fichiers_a_deposer() if f.startswith('data/') and f.endswith(('.js', '.json'))]
    faux = [f for f in servis if re.search(r'example\.(com|org|net)|assets/presse/exemples|presse-exemples', lire(f))]
    if faux:
        p.append(('bloquant', 'Faux contenus de la maquette encore dans les fichiers servis (liens example.com, logos d\'exemple)', ', '.join(faux),
                  'Supprimer les faux articles dans Pupitre (« Revue de presse »), puis publier : la publication réécrit ces fichiers.'))
    local = [f for f in servis if re.search(r'localhost|127\.0\.0\.1|essai\.pupitre', lire(f))]
    if local:
        p.append(('bloquant', 'Adresse locale ou d\'essai dans les fichiers servis', ', '.join(local), 'À retirer à la source.'))
    marques = {f: len(re.findall(r'class="a-completer"', lire(f))) for f in SITE_PAGES}
    marques = {f: n for f, n in marques.items() if n}
    if marques:
        p.append(('bloquant', f'{sum(marques.values())} passage(s) « à compléter » visibles dans les pages légales', ', '.join(f'{f} ({n})' for f, n in marques.items()),
                  'Compléter les textes (surlignés en ambre) : capital social, droit applicable, autorisations, crédits photo.'))
    pr = c.get('presse') or {}
    if pr and pr.get('a_la_une', 0) == 0:
        p.append(('bloquant', 'La section Presse de l\'accueil sera vide : aucun article publié n\'est « à la une »',
                  f'{pr["total"]} articles dans Pupitre, dont {pr["publies"]} publiés et {pr["total"] - pr["publies"]} non publiés',
                  'Pupitre › Presse : valider et publier les articles à montrer, composer l\'accueil, puis publier le site.'))
    if c.get('alertes_contenu'):
        p.append(('decision', f'Pupitre signale {len(c["alertes_contenu"])} contenu(s) à compléter',
                  ' — '.join(c['alertes_contenu']), 'Tableau de bord › alertes. Le dernier calcul date des travaux de nuit : il peut retarder sur la base.'))
    noindex = [f for f in SITE_PAGES if re.search(r'<meta name="robots" content="noindex', lire(f))]
    if noindex:
        p.append(('decision', f'{len(noindex)} page(s) en noindex : le site ne sera pas indexé tant que la balise reste', ', '.join(noindex),
                  'Volontaire tant que le site n\'est pas ouvert. À retirer le jour de l\'ouverture (6 fichiers), puis refabriquer.'))
    if re.search(r'js/reglages\.js', lire('index.html')):
        p.append(('decision', 'Panneau de réglages de la nuée, rouage et paramètres de mise au point encore dans la page d\'accueil',
                  'index.html charge js/reglages.js', 'Le mode d\'emploi du site prévoit de les retirer avant le lancement en gardant la pause de l\'animation.'))
    return p


# ---- composition du paquet ------------------------------------------------------------------------
def php_chaine(s):
    return "'" + s.replace('\\', '\\\\').replace("'", "\\'") + "'"


def ecrire_manifeste(a_deposer, paquet, chemin):
    lignes = ['<?php', '// Empreintes des fichiers de ce paquet (écrit par outils/paquet/fabriquer-paquet.py). Effacé avec deploiement.php.', 'return [',
              f"    'paquet' => {php_chaine(paquet)},", "    'fichiers' => ["]
    n = 0
    for f in sorted(p for p in a_deposer.rglob('*') if p.is_file()):
        rel = f.relative_to(a_deposer).as_posix()
        if rel in ('pupitre/deploiement.php', 'pupitre/deploy/_manifeste.php'):
            continue
        lignes.append(f"        {php_chaine(rel)} => [{f.stat().st_size}, '{sha(f)}'],")
        n += 1
    lignes += ['    ],', '];', '']
    chemin.parent.mkdir(parents=True, exist_ok=True)
    chemin.write_text('\n'.join(lignes), encoding='utf-8')
    return n


def delta_reference(ref, liste, a_deposer):
    """Compare le paquet au commit en ligne. Rend (identiques, modifies, nouveaux, supprimes, fantomes) : listes de chemins."""
    if not ref:
        return [], [], list(liste), [], []
    arbre = {p for p in git_arbre(ref) if dans_le_perimetre(p)}
    identiques, modifies, nouveaux = [], [], []
    for rel in liste:
        if rel not in arbre:
            nouveaux.append(rel)
            continue
        ancien = git_fichier(ref, rel)
        if ancien is not None and hashlib.sha256(ancien).hexdigest() == sha(a_deposer / rel):
            identiques.append(rel)
        else:
            modifies.append(rel)
    supprimes = sorted(p for p in arbre if p not in set(liste) and not any(x in NOMS_IGNORES for x in p.split('/')))
    # les fantômes : ce que la page de contrôle peut retirer, regroupé par dossier exclu quand tout le dossier a disparu
    fantomes = set()
    for p in supprimes:
        dossier = next((x for x in list(EXCLUS_SITE) + list(EXCLUS_PUPITRE) if p.startswith(x + '/')), None)
        fantomes.add(dossier if dossier else p)
    fantomes.discard('pupitre/.env'); fantomes.discard('pupitre/stockage')
    return identiques, modifies, nouveaux, supprimes, sorted(fantomes)


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--env', choices=sorted(ENVS), required=True)
    ap.add_argument('--destination', default='')
    ap.add_argument('--reference', default=None)
    ap.add_argument('--etiquette', default='')
    ap.add_argument('--sans-base', action='store_true')
    ap.add_argument('--sortie', default='')
    args = ap.parse_args()
    E = ENVS[args.env]
    destination = (args.destination or E['destination']).rstrip('/')
    reference = E['reference'] if args.reference is None else args.reference
    if reference and not git('rev-parse', '--verify', reference + '^{commit}'):
        sys.exit(f'Commit de référence inconnu : {reference}')

    maintenant = datetime.datetime.now()
    nom = f'_deploy_{SITE}_{args.env}_{maintenant.strftime("%Y-%m-%d-%H%M")}' + (f'_{args.etiquette}' if args.etiquette else '')
    sortie = (Path(args.sortie) if args.sortie else PAQUETS) / nom
    if sortie.exists():
        sys.exit(f'Ce paquet existe déjà : {sortie}')

    print(f'1/8  contrôles de Pupitre (lecture seule) — environnement {args.env} ({E["libelle"]}), destination {destination}/')
    c = controles_pupitre()
    pre = preflight(c)
    for niveau, titre, detail, _ in pre:
        print(f'     [{niveau.upper():8}] {titre}')

    print('2/8  composition de A_DEPOSER/…')
    liste = fichiers_a_deposer()
    a_deposer = sortie / 'A_DEPOSER'
    for rel in liste:
        src, dst = DEPOT / rel, a_deposer / rel
        dst.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(src, dst)
        os.chmod(dst, 0o644)
    if E['htaccess_racine']:
        (a_deposer / '.htaccess').write_text(HTACCESS_QUALIF, encoding='utf-8')
    for d in [a_deposer] + [p for p in a_deposer.rglob('*') if p.is_dir()]:
        os.chmod(d, 0o755)

    print('3/8  BASE/ (installation de la base, sans mot de passe ni donnée de personne)…')
    base = sortie / 'BASE'
    base.mkdir(parents=True)
    base_nom = f'pupitre-installation-{maintenant.strftime("%Y%m%d")}.sql'
    base_info = {'fichier': '', 'taille': '', 'sha': ''}
    if not args.sans_base:
        r = subprocess.run([PHP, str(DEPOT / 'pupitre' / 'sql' / 'installer-serveur.php'), str(base / base_nom)], capture_output=True, text=True, timeout=300)
        if r.returncode != 0:
            sys.exit('Écriture de la base d\'installation impossible :\n' + (r.stderr or r.stdout)[-800:])
        contenu = (base / base_nom).read_text(encoding='utf-8')
        if re.search(r'\$2y\$|\$argon2', contenu):
            sys.exit('ARRÊT : le script de base contient une empreinte de mot de passe.')
        base_info.update(fichier=base_nom, taille=octets((base / base_nom).stat().st_size), sha=sha(base / base_nom))
        (base / 'SHA256.txt').write_text(f'{base_info["sha"]}  {base_nom}\n', encoding='utf-8')
        (a_deposer / 'pupitre' / 'deploy').mkdir(parents=True, exist_ok=True)
        shutil.copyfile(base / base_nom, a_deposer / 'pupitre' / 'deploy' / 'installation.sql')
        os.chmod(a_deposer / 'pupitre' / 'deploy' / 'installation.sql', 0o644)

    print('4/8  delta contre le commit en ligne' + (f' ({reference})' if reference else ' (aucun : première installation)') + '…')
    identiques, modifies, nouveaux, supprimes, fantomes = delta_reference(reference, liste, a_deposer)
    if E['htaccess_racine']:
        nouveaux.append('.htaccess')

    print('5/8  outillage de déploiement (page de contrôle, manifeste)…')
    cle = secrets.token_hex(12)
    gabarit = (MODELES / 'deploiement.php').read_text(encoding='utf-8')
    gabarit = (gabarit.replace('__PAQUET__', nom).replace('__ENV__', args.env).replace('__EMPREINTE__', hashlib.sha256(cle.encode()).hexdigest())
               .replace('__TABLES__', str(c['tables'])).replace('__MIGRATION__', c['derniere_migration'])
               .replace('__FANTOMES__', '[' + ', '.join(php_chaine(f) for f in fantomes) + ']'))
    (a_deposer / 'pupitre' / 'deploiement.php').write_text(gabarit, encoding='utf-8')
    os.chmod(a_deposer / 'pupitre' / 'deploiement.php', 0o644)
    (a_deposer / 'pupitre' / 'deploy').mkdir(parents=True, exist_ok=True)
    (a_deposer / 'pupitre' / 'deploy' / '.htaccess').write_text("# Outillage de déploiement : jamais lu depuis le web (deploiement.php l'inclut en PHP). Effacé avec lui.\nRequire all denied\n", encoding='utf-8')
    n_manifeste = ecrire_manifeste(a_deposer, nom, a_deposer / 'pupitre' / 'deploy' / '_manifeste.php')
    os.chmod(a_deposer / 'pupitre' / 'deploy', 0o755)
    os.chmod(a_deposer / 'pupitre' / 'deploy' / '_manifeste.php', 0o644)

    print('6/8  MEDIATHEQUE/' + (' et OUVERTURE/' if E['ouverture'] else '') + '…')
    media = sortie / 'MEDIATHEQUE'
    media.mkdir()
    sources = [f for f in sorted((DEPOT / 'pupitre' / 'stockage' / 'medias').glob('*')) if f.is_file() and f.name not in NOMS_IGNORES]
    for f in sources:
        shutil.copyfile(f, media / f.name)
    media_taille = sum(f.stat().st_size for f in sources)
    if E['ouverture']:
        shutil.copytree(MODELES / 'ouverture', sortie / 'OUVERTURE')

    print('7/8  ROLLBACK/…')
    rb = sortie / 'ROLLBACK'
    rb.mkdir()
    reposes = 0
    if reference:
        for rel in modifies + [p for p in supprimes if not p.startswith('pupitre/')]:
            ancien = git_fichier(reference, rel)
            if ancien is None:
                continue
            dst = rb / 'A_REPOSER' / rel
            dst.parent.mkdir(parents=True, exist_ok=True)
            dst.write_bytes(ancien)
            reposes += 1
        (rb / 'A_SUPPRIMER.txt').write_text(
            f'# Fichiers NOUVEAUX de ce paquet (absents du commit en ligne {reference}), chemins relatifs à la destination.\n'
            '# Les supprimer, avec les fichiers de A_REPOSER/ remis en place, ramène le serveur à son état d\'avant le dépôt.\n'
            + '\n'.join(sorted(nouveaux)) + '\n', encoding='utf-8')
    else:
        (rb / 'A_SUPPRIMER.txt').write_text(
            '# Tout ce que ce paquet dépose, chemins relatifs au dossier de destination. Les retirer ramène le serveur\n'
            '# à son état d\'avant le dépôt (si le dossier de destination était neuf, supprimer le dossier suffit).\n'
            '# NE PAS supprimer d\'autres fichiers : en cas de dépôt dans le dossier d\'un autre site, cette liste est exacte.\n'
            + '\n'.join(sorted(p.relative_to(a_deposer).as_posix() for p in a_deposer.rglob('*') if p.is_file())) + '\n', encoding='utf-8')

    # ---- vérifications ----
    print('8/8  vérifications du paquet…')
    probleme = []
    a_fichiers = sorted(p for p in a_deposer.rglob('*') if p.is_file())
    for f in a_fichiers:
        rel = f.relative_to(a_deposer).as_posix()
        if rel in OUTILLAGE or rel in GENERES:
            continue
        if sha(f) != sha(DEPOT / rel):
            probleme.append(f'différent de sa source : {rel}')
        if any(m.search(rel) for m in CHEMINS_SENSIBLES) and rel != 'pupitre/stockage/.htaccess':
            probleme.append(f'chemin sensible dans le paquet : {rel}')
    for f in a_fichiers:
        rel = f.relative_to(a_deposer).as_posix()
        if f.stat().st_size < 3_000_000 and f.suffix in ('.php', '.js', '.json', '.html', '.md', '.txt', '.exemple', '.css', '.ini', '.htaccess', '') and rel != 'pupitre/deploy/installation.sql':
            texte = f.read_text(encoding='utf-8', errors='ignore')
            for m in MOTIFS_SECRETS:
                if m.search(texte):
                    probleme.append(f'motif de secret dans : {rel}')
    if base_info['sha'] and sha(a_deposer / 'pupitre' / 'deploy' / 'installation.sql') != base_info['sha']:
        probleme.append('deploy/installation.sql diffère de BASE/')
    ignores = [p for p in sortie.rglob('*') if p.name in NOMS_IGNORES or p.name.startswith('._')]
    probleme += [f'fichier parasite : {p}' for p in ignores]
    attendus = ['pupitre/.htaccess', 'pupitre/.user.ini', 'pupitre/.env.exemple', 'pupitre/stockage/.htaccess', 'pupitre/inclus/.htaccess', 'pupitre/sql/.htaccess',
                'index.html', 'data/presse.js', 'pupitre/index.php', 'pupitre/connexion.php', 'pupitre/cron.php', 'pupitre/deploiement.php', 'pupitre/deploy/_manifeste.php', 'pupitre/deploy/.htaccess']
    if E['htaccess_racine']:
        attendus.append('.htaccess')
    for attendu in attendus:
        if not (a_deposer / attendu).is_file():
            probleme.append(f'fichier attendu absent : {attendu}')
    for absent in ('pupitre/.env', 'pupitre/LISEZ-MOI.md', 'data/presse-exemples.js', 'pupitre/sql/schema.sql'):
        if (a_deposer / absent).exists():
            probleme.append(f'fichier qui ne devait pas partir : {absent}')
    for f in a_fichiers:
        if f.suffix == '.php':
            r = subprocess.run([PHP, '-l', str(f)], capture_output=True, text=True)
            if r.returncode != 0:
                probleme.append(f'{f.relative_to(a_deposer)} : {r.stdout.strip()[:140]}')
    if reference:
        for f in (rb / 'A_REPOSER').rglob('*') if (rb / 'A_REPOSER').exists() else []:
            if f.is_file():
                rel = f.relative_to(rb / 'A_REPOSER').as_posix()
                ancien = git_fichier(reference, rel)
                if ancien is None or hashlib.sha256(ancien).hexdigest() != sha(f):
                    probleme.append(f'ROLLBACK/A_REPOSER/{rel} ne correspond pas au commit {reference}')

    n_site = sum(1 for f in a_fichiers if not f.relative_to(a_deposer).as_posix().startswith('pupitre/'))
    n_pup = len(a_fichiers) - n_site
    caches = sorted(f.relative_to(a_deposer).as_posix() for f in a_fichiers if f.name.startswith('.'))
    total = sum(f.stat().st_size for f in a_fichiers)
    arbo = {}
    for f in a_fichiers:
        rel = f.relative_to(a_deposer).as_posix()
        haut = rel.split('/')[0] + ('/' + rel.split('/')[1] if rel.startswith('pupitre/') and rel.count('/') > 1 else '')
        e = arbo.setdefault(haut if '/' in rel else '(fichiers à la racine)', [0, 0])
        e[0] += 1
        e[1] += f.stat().st_size

    # ---- LISEZ-MOI ----
    commit = git('rev-parse', '--short', 'HEAD')
    sujet = git('log', '-1', '--format=%s')
    modifies_git = [l for l in git('status', '--porcelain').splitlines() if l.strip()]
    nb_bloq = sum(1 for p in pre if p[0] == 'bloquant')
    ref_info = (git('log', '-1', '--format=%ad|%s', '--date=format:%d/%m/%Y', reference) or '|').split('|', 1) if reference else ['', '']
    version_en_ligne = ''
    if reference:
        idx = git_fichier(reference, 'index.html') or b''
        m = re.search(rb'\?v=([0-9a-z]+)', idx)
        version_en_ligne = m.group(1).decode() if m else '?'

    def tableau_pre():
        if not pre:
            return '_Aucun point à lever : les fichiers servis sont à jour de la base, sans faux contenu ni texte à compléter._'
        l = ['| | Point | Détail | Remède |', '|---|---|---|---|']
        for niveau, titre, detail, remede in pre:
            l.append(f'| {"⛔" if niveau == "bloquant" else "⚠️"} | {titre} | {detail} | {remede} |')
        return '\n'.join(l)

    def arborescence():
        l = ['| Où | Fichiers | Poids |', '|---|---:|---:|']
        for k in sorted(arbo):
            l.append(f'| {k if k.startswith("(") else "`" + k + "/`"} | {arbo[k][0]} | {octets(arbo[k][1])} |')
        return '\n'.join(l)

    def liste_fantomes():
        if not fantomes:
            return '_Aucun._'
        servis = [f for f in fantomes if not f.startswith('pupitre/')]
        autres = [f for f in fantomes if f.startswith('pupitre/')]
        l = [f'- `{f}` — servi au public' for f in servis] + [f'- `{f}` — protégé par un `.htaccess`, non vérifiable depuis l\'extérieur' for f in autres]
        return '\n'.join(l)

    valeurs = {
        'PAQUET': nom, 'ENV': args.env, 'DATE': maintenant.strftime('%d/%m/%Y'), 'HEURE': maintenant.strftime('%Hh%M'), 'COMMIT': commit, 'SUJET_COMMIT': sujet,
        'NB_MODIFIES': str(len(modifies_git)), 'NB_FICHIERS': str(len(a_fichiers)), 'NB_SITE': str(n_site), 'NB_PUPITRE': str(n_pup), 'NB_MANIFESTE': str(n_manifeste),
        'TAILLE': octets(total), 'CLE': cle, 'PREFLIGHT': tableau_pre(), 'NB_BLOQUANTS': str(nb_bloq),
        'ARBORESCENCE': arborescence(), 'FICHIERS_CACHES': '\n'.join(f'- `{p}`' for p in caches), 'NB_CACHES': str(len(caches)),
        'BASE_FICHIER': base_info['fichier'] or '(non écrit)', 'BASE_TAILLE': base_info['taille'], 'BASE_SHA': base_info['sha'], 'BASE_TABLES': str(c['tables']),
        'MIGRATIONS': str(c['migrations']), 'DERNIERE_MIGRATION': c['derniere_migration'], 'VERSION_SITE': c['version_site'], 'VERSION_PUPITRE': c['version_pupitre'],
        'MEDIA_NB': str(len(sources)), 'MEDIA_TAILLE': octets(media_taille), 'MEDIA_LISTE': '\n'.join(f'- `{f.name}` ({octets(f.stat().st_size)})' for f in sources),
        'EXCLUS': '\n'.join(f'| `{k}` | {v} |' for k, v in {**EXCLUS_SITE, **EXCLUS_PUPITRE}.items()),
        'DESTINATION': destination, 'DESTINATION_PUPITRE': destination + '/pupitre', 'DOSSIER_SERVEUR': (re.sub(r'^https?://[^/]+', '', destination) or '') + '/',
        'REFERENCE': reference or '(aucun)', 'REFERENCE_DATE': ref_info[0], 'REFERENCE_SUJET': ref_info[1] if len(ref_info) > 1 else '', 'VERSION_EN_LIGNE': version_en_ligne,
        'NB_IDENTIQUES': str(len(identiques)), 'NB_MODIFIES_REF': str(len(modifies)), 'NB_NOUVEAUX': str(len(nouveaux)), 'NB_SUPPRIMES': str(len(supprimes)),
        'FANTOMES_LISTE': liste_fantomes(),
    }
    for nom_modele, cible in ((E['modele'], sortie / 'LISEZ-MOI.md'), (E['rollback'], rb / 'LISEZ-MOI.md')):
        texte = (MODELES / nom_modele).read_text(encoding='utf-8')
        for k, v in valeurs.items():
            texte = texte.replace('{{' + k + '}}', v)
        restes = sorted(set(re.findall(r'\{\{[A-Z_]+\}\}', texte)))
        if restes:
            probleme.append(f'marqueurs non remplacés dans {nom_modele} : ' + ', '.join(restes))
        cible.write_text(texte, encoding='utf-8')

    print()
    print(f'Paquet : {sortie}')
    print(f'  A_DEPOSER : {len(a_fichiers)} fichiers ({n_site} du site, {n_pup} de Pupitre), {octets(total)}, dont {len(caches)} fichiers cachés')
    if reference:
        print(f'  Delta contre {reference} : {len(identiques)} identiques, {len(modifies)} modifiés, {len(nouveaux)} nouveaux, {len(supprimes)} supprimés ; ROLLBACK/A_REPOSER : {reposes} fichiers ; fantômes : {len(fantomes)}')
    print(f'  BASE      : {base_info["fichier"] or "(non écrit)"} {base_info["taille"]}')
    print(f'  MEDIATHEQUE : {len(sources)} fichiers, {octets(media_taille)}')
    print(f'  Clé de déploiement : {cle}')
    print(f'  Points à lever avant l\'ouverture au public : {nb_bloq} bloquant(s), {len(pre) - nb_bloq} à décider')
    if probleme:
        print('\nPROBLÈMES DU PAQUET :')
        for p in probleme:
            print('  ✗', p)
        sys.exit(1)
    print('  Vérifications : chaque fichier identique à sa source, aucun secret, aucun fichier parasite, tous les PHP passent la syntaxe' + (', ROLLBACK conforme au commit en ligne.' if reference else '.'))


if __name__ == '__main__':
    main()
