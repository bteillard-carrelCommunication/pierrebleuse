#!/usr/bin/env python3
"""Fabrique le paquet de déploiement de Pierre Bleuse : le site statique ET Pupitre.

    python3 outils/paquet/fabriquer-paquet.py --env qualif        la préproduction (production.carrel-communication.com/pierrebleuse/)
    python3 outils/paquet/fabriquer-paquet.py --env prod          la production (www.pierrebleuse.com, à côté de l'ancien site)
    options : --destination URL   adresse publique du site déposé (sans barre finale)
              --reference X       ce qui est en ligne : un COMMIT, ou le DOSSIER d'un paquet déjà déposé (son A_DEPOSER/ sert de
                                  référence). Par défaut : le dernier paquet fabriqué pour cet environnement s'il existe, sinon le
                                  commit de ENVS. '' = rien en ligne (première installation)
              --mise-a-jour       la base en ligne est CONSERVÉE : pas de BASE/ ni de deploy/installation.sql, la migration se joue
                                  dans Pupitre ; LISEZ-MOI et ROLLBACK « mise à jour »
              --sans-releve       ne lit pas les fichiers publics sur le serveur (le relevé HTTP compare ce qui est en ligne à la
                                  référence et fournit au ROLLBACK les versions exactes des fichiers publiés depuis)
              --note TEXTE        une remarque écrite dans le LISEZ-MOI et le ROLLBACK (répétable)
              --etiquette mot     ajoute un mot au nom du dossier
              --sans-base         ne réécrit pas la base d'installation (essais)
              --sortie DOSSIER    fabrique ailleurs (essais)

Convention du poste (« _deploy ») : _deploy/pierre-bleuse/_deploy_<site>_<env>_<AAAA-MM-JJ-HHMM>/ avec
    A_DEPOSER/    miroir exact de l'arborescence web. Seul dossier à envoyer par FTP
    ROLLBACK/     les versions en ligne des fichiers écrasés ou retirés (A_REPOSER/), les nouveaux à supprimer (A_SUPPRIMER.txt)
    LISEZ-MOI.md  objet, marche à suivre, contrôles, exclusions, décisions
    BASE/         (installation seulement) script SQL d'installation de la base (sans mot de passe ni donnée de personne) ;
                  copie dans A_DEPOSER/pupitre/deploy/installation.sql, que la page de contrôle joue puis efface
    MEDIATHEQUE/  les originaux de la médiathèque, à déposer dans pupitre/stockage/medias/
    OUVERTURE/    (prod seulement) redirections de l'ancien site, robots.txt, sitemap.xml

LE PAQUET EST UNE COPIE DE L'ARBRE DE TRAVAIL : il faut donc avoir publié depuis Pupitre (« Le site » › Publier) avant de le
fabriquer, sinon le site embarque d'anciens contenus. Le script le contrôle, le dit dans le LISEZ-MOI et ne l'écrit pas en silence.
Le delta se CALCULE contre ce qui est en ligne (--reference, complété par le relevé HTTP), jamais contre le dernier commit : les
commits et les dépôts FTP ne sont pas synchronisés. Aucun secret n'entre dans le paquet ; la base lue pour écrire BASE/ n'est
jamais modifiée ; le relevé ne fait que lire des adresses publiques.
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
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

DEPOT = Path(__file__).resolve().parents[2]          # pierreBleuse/
PAQUETS = DEPOT.parent / '_deploy' / 'pierre-bleuse'
MODELES = Path(__file__).resolve().parent
SITE = 'pierre-bleuse'

ENVS = {
    'qualif': {'libelle': 'préproduction', 'destination': 'https://production.carrel-communication.com/pierrebleuse', 'reference': '76b1ce5',
               'modele': 'LISEZ-MOI.qualif.modele.md', 'rollback': 'ROLLBACK.qualif.modele.md',
               'modele_maj': 'LISEZ-MOI.qualif-maj.modele.md', 'rollback_maj': 'ROLLBACK.qualif-maj.modele.md',
               'ouverture': False, 'htaccess_racine': True},
    'prod': {'libelle': 'production', 'destination': 'https://www.pierrebleuse.com/nouveau', 'reference': '',
             'modele': 'LISEZ-MOI.modele.md', 'rollback': 'ROLLBACK.modele.md', 'modele_maj': '', 'rollback_maj': '',
             'ouverture': True, 'htaccess_racine': False},
}

# ---- ce qui part, ce qui reste ------------------------------------------------------------------
SITE_PAGES = ['index.html', 'concerts.html', 'presse.html', 'mentions-legales.html', 'confidentialite.html', 'credits.html']
PAGES_OUTILS = ['diagnostic.html']                   # servies au public mais hors site : jamais réécrites par Pupitre, pas de contrôle de contenu
SITE_DOSSIERS = ['css', 'js', 'data', 'assets', 'upcoming-concerts', 'upload']   # upcoming-concerts/ : ancienne adresse WordPress, redirigée (15/12/2026) ; upload/ : porte publique des zones de dépôt (Pupitre 1.12)
EXCLUS_SITE = {
    'data/presse-exemples.js': 'faux articles de la maquette (ne sont plus chargés par le site)',
    'assets/presse/exemples': 'faux logos de la maquette (ne sont plus chargés par le site)',
    'assets/img/_logo-pierre-bleuse-blanc.png': 'copie de l\'ancien logo gardée sur le poste (hors git), que le site n\'appelle pas',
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
# Ce que la publication de Pupitre réécrit sur le serveur : ces fichiers y appartiennent alors à PHP, et le dépôt FTP ne peut
# plus les écraser. Une mise à jour en dépose donc une copie dans pupitre/deploy/reprise/, que la page de contrôle met en place.
def reecrit_par_la_publication(rel):
    return rel in SITE_PAGES or rel == 'css/reglages.css' or (rel.startswith('data/') and rel.endswith(('.js', '.json')))


NOMS_IGNORES = {'.DS_Store', '__pycache__', '.git', '.gitkeep'}
OUTILLAGE = {'pupitre/deploiement.php', 'pupitre/deploy/_manifeste.php', 'pupitre/deploy/installation.sql', 'pupitre/deploy/.htaccess'}
GENERES = {'.htaccess', 'pupitre/deploy/.htaccess'}                                 # écrits par ce script pour l'environnement, sans source dans le dépôt
CHEMINS_SENSIBLES = [re.compile(p) for p in (r'(^|/)\.env$', r'(^|/)secrets?\.php$', r'\.sql$', r'(^|/)stockage/(?!\.htaccess$)', r'(^|/)\.git(/|$)')]
MOTIFS_SECRETS = [re.compile(p) for p in (r'sk-ant-[A-Za-z0-9_\-]{12,}', r'(?m)^(BD_MOT_DE_PASSE|MAILJET_SECRET|MAILJET_CLE|ANTHROPIC_API_KEY|IMAP_MOT_DE_PASSE|METRICOOL_JETON|CRON_CLE|MAILJET_LISTE_ID)=\S+')]
PUBLIC_TEXTE = ('.html', '.css', '.js', '.json', '.txt', '.xml', '.svg')             # ce que le relevé HTTP lit (hors assets/ et pupitre/)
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


def sha_octets(b):
    return hashlib.sha256(b).hexdigest()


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
    return rel in SITE_PAGES or rel in PAGES_OUTILS or any(rel.startswith(d + '/') for d in SITE_DOSSIERS) or rel.startswith('pupitre/')


def fichiers_a_deposer():
    """[chemin relatif au dépôt] des fichiers du paquet."""
    sortie = []
    racines = [DEPOT / p for p in SITE_PAGES + PAGES_OUTILS] + [DEPOT / d for d in SITE_DOSSIERS] + [DEPOT / 'pupitre']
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


# ---- la référence : ce qui est en ligne -----------------------------------------------------------
class Reference:
    """Ce qui est en ligne avant le dépôt : un commit Git, ou le A_DEPOSER/ d'un paquet déjà déposé (plus fidèle : un paquet
    est une copie de l'arbre de travail, pas d'un commit). '' : rien en ligne."""

    def __init__(self, spec):
        self.spec = spec or ''
        self.dossier = None
        self.commit = None
        if not self.spec:
            return
        p = Path(self.spec)
        if not p.is_absolute() and not p.exists() and (PAQUETS / self.spec).exists():
            p = PAQUETS / self.spec
        if p.is_dir():
            self.dossier = p / 'A_DEPOSER' if (p / 'A_DEPOSER').is_dir() else p
        else:
            self.commit = self.spec
            if not git('rev-parse', '--verify', self.commit + '^{commit}'):
                sys.exit(f'Référence inconnue : ni un commit, ni un dossier de paquet : {self.spec}')

    def __bool__(self):
        return bool(self.dossier or self.commit)

    @property
    def est_paquet(self):
        return self.dossier is not None

    @property
    def nom(self):
        if self.dossier:
            return self.dossier.parent.name if self.dossier.name == 'A_DEPOSER' else self.dossier.name
        return self.commit or '(aucune)'

    def date_sujet(self):
        if self.dossier:
            m = re.search(r'(\d{4})-(\d{2})-(\d{2})-(\d{2})(\d{2})', self.nom)
            return (f'{m.group(3)}/{m.group(2)}/{m.group(1)}' if m else '?'), 'paquet déposé'
        if self.commit:
            info = (git('log', '-1', '--format=%ad|%s', '--date=format:%d/%m/%Y', self.commit) or '|').split('|', 1)
            return info[0], (info[1] if len(info) > 1 else '')
        return '', ''

    def arbre(self):
        """Les chemins (relatifs à la racine du site) en ligne d'après la référence, hors outillage de déploiement."""
        if self.dossier:
            s = set()
            for f in self.dossier.rglob('*'):
                if not f.is_file():
                    continue
                rel = f.relative_to(self.dossier).as_posix()
                if rel in OUTILLAGE or rel in GENERES or rel.startswith('pupitre/deploy/') or any(x in NOMS_IGNORES for x in rel.split('/')):
                    continue
                s.add(rel)
            return s
        if self.commit:
            return {p for p in git_arbre(self.commit) if dans_le_perimetre(p)}
        return set()

    def fichier(self, rel):
        if self.dossier:
            f = self.dossier / rel
            return f.read_bytes() if f.is_file() else None
        if self.commit:
            return git_fichier(self.commit, rel)
        return None

    def description(self, version_en_ligne):
        if self.dossier:
            date, _ = self.date_sujet()
            return (f'le paquet `{self.nom}` (fabriqué le {date}, déposé ensuite ; son `A_DEPOSER/` sert de référence pour les fichiers de Pupitre), '
                    f'site en version `{version_en_ligne}`')
        if self.commit:
            date, sujet = self.date_sujet()
            return f'le commit `{self.commit}` du {date} (« {sujet} »), site en version `{version_en_ligne}`'
        return 'rien : première installation'


def dernier_paquet(env):
    """Le dossier du dernier paquet fabriqué pour cet environnement (son A_DEPOSER/), ou None. Un paquet correctif, fait à la
    main de quelques fichiers (sans index.html), n'est pas un miroir du site : il ne sert pas de référence. Ses fichiers
    ressortiront « modifiés » au paquet suivant, dont le ROLLBACK portera pour eux la version d'avant le correctif."""
    if not PAQUETS.is_dir():
        return None
    candidats = sorted(p for p in PAQUETS.glob(f'_deploy_{SITE}_{env}_*') if (p / 'A_DEPOSER' / 'index.html').is_file() and (p / 'LISEZ-MOI.md').is_file())
    return candidats[-1] if candidats else None


def chemins_publics(chemins):
    return sorted(c for c in chemins if not c.startswith('pupitre/') and not c.startswith('assets/') and c != '.htaccess' and c.endswith(PUBLIC_TEXTE))


def relever_en_ligne(destination, chemins):
    """Lit sur le serveur les fichiers publics du site. Rend {rel: (code HTTP, octets ou None)}. Lecture seule, adresses publiques."""
    res = {}
    for rel in chemins:
        req = urllib.request.Request(destination + '/' + urllib.parse.quote(rel), headers={'User-Agent': 'Mozilla/5.0 (compatible; fabriquer-paquet)', 'Cache-Control': 'no-cache'})
        try:
            with urllib.request.urlopen(req, timeout=25) as r:
                res[rel] = (r.status, r.read())
        except urllib.error.HTTPError as e:
            res[rel] = (e.code, None)
        except Exception as e:  # DNS, délai, TLS…
            res[rel] = (0, None)
    return res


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
    local = {f: [l for l in lire(f).splitlines() if re.search(r'localhost|127\.0\.0\.1|essai\.pupitre', l)] for f in servis}
    local = {f: l for f, l in local.items() if l}
    # data/site.js porte l'adresse du Pupitre qui a publié (lettre.inscription) : sur le poste, c'est localhost. La publication
    # en ligne la réécrit, et le formulaire du site garde une adresse relative de repli : ce n'est pas un faux contenu.
    attendu = {f for f, lignes in local.items() if f == 'data/site.js' and all('"inscription"' in l for l in lignes)}
    if set(local) - attendu:
        p.append(('bloquant', 'Adresse locale ou d\'essai dans les fichiers servis', ', '.join(sorted(set(local) - attendu)), 'À retirer à la source.'))
    if attendu:
        p.append(('decision', 'Adresse du Pupitre du poste dans data/site.js (lettre.inscription)', 'écrite par la publication faite sur le poste ; le formulaire garde une adresse relative de repli',
                  'Réécrite par la publication en ligne (mise à jour : étape 6). Rien à faire sur le poste.'))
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
    # depuis le 02/12/2026, le panneau de réglages et ses liens du pied ne se chargent qu'en mode debug (?debug, #debug) :
    # seule une balise écrite en dur dans la page serait une erreur
    if re.search(r'(?m)^\s*<script src="js/reglages\.js', lire('index.html')):
        p.append(('decision', 'Panneau de réglages de la nuée chargé pour tous les visiteurs',
                  'index.html charge js/reglages.js hors du mode debug', 'Il ne doit être écrit que par le script du mode debug (?debug).'))
    elif 'data-pause-animation' not in lire('index.html'):
        p.append(('decision', 'La pause de l\'animation n\'est plus offerte au visiteur (elle ne paraît qu\'avec ?debug)',
                  'critère d\'accessibilité WCAG 2.2.2 : seul le réglage « réduire les animations » du système arrête la nuée',
                  'Retour de préproduction du 02/12/2026 : choix assumé. À revoir si un audit d\'accessibilité est demandé.'))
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


def delta_en_ligne(ref, releve, liste, a_deposer):
    """Compare le paquet à ce qui est en ligne : la référence, corrigée par le relevé HTTP quand il a lu le fichier.
    Rend (identiques, modifies, nouveaux, supprimes, fantomes) : listes de chemins."""
    if not ref:
        return [], [], list(liste), [], []
    arbre = ref.arbre()
    en_ligne = set(arbre) | {rel for rel, (code, _) in releve.items() if code == 200}

    def octets_en_ligne(rel):
        r = releve.get(rel)
        if r and r[0] == 200:
            return r[1]
        return ref.fichier(rel)

    identiques, modifies, nouveaux = [], [], []
    for rel in liste:
        if rel not in en_ligne:
            nouveaux.append(rel)
            continue
        ancien = octets_en_ligne(rel)
        if ancien is not None and sha_octets(ancien) == sha(a_deposer / rel):
            identiques.append(rel)
        else:
            modifies.append(rel)
    absents = {rel for rel, (code, _) in releve.items() if code == 404}            # dans la référence mais plus en ligne : rien à retirer
    supprimes = sorted(p for p in arbre if p not in set(liste) and p not in absents and not any(x in NOMS_IGNORES for x in p.split('/')))
    # les fantômes : ce que la page de contrôle peut retirer, regroupé par dossier exclu quand tout le dossier a disparu
    fantomes = set()
    for p in supprimes:
        dossier = next((x for x in list(EXCLUS_SITE) + list(EXCLUS_PUPITRE) if p.startswith(x + '/')), None)
        fantomes.add(dossier if dossier else p)
    fantomes.discard('pupitre/.env'); fantomes.discard('pupitre/stockage')
    return identiques, modifies, nouveaux, supprimes, sorted(fantomes)


def grouper(chemins):
    """Une ligne Markdown par dossier de premier niveau (pupitre/ : second niveau), avec les noms de fichiers."""
    if not chemins:
        return '_aucun_'
    groupes = {}
    for rel in chemins:
        parts = rel.split('/')
        if rel.startswith('pupitre/') and len(parts) > 2:
            cle, nom = '/'.join(parts[:2]) + '/', '/'.join(parts[2:])
        elif len(parts) > 1:
            cle, nom = parts[0] + '/', '/'.join(parts[1:])
        else:
            cle, nom = '(racine)', rel
        groupes.setdefault(cle, []).append(nom)
    return '\n'.join(f'- `{k}` ({len(v)}) : ' + ', '.join(f'`{n}`' for n in v) for k, v in sorted(groupes.items()))


def variables_env(texte):
    return set(re.findall(r'(?m)^([A-Z][A-Z0-9_]+)=', texte))


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--env', choices=sorted(ENVS), required=True)
    ap.add_argument('--destination', default='')
    ap.add_argument('--reference', default=None)
    ap.add_argument('--mise-a-jour', action='store_true')
    ap.add_argument('--sans-releve', action='store_true')
    ap.add_argument('--note', action='append', default=[])
    ap.add_argument('--etiquette', default='')
    ap.add_argument('--sans-base', action='store_true')
    ap.add_argument('--sortie', default='')
    ap.add_argument('--miroir-du-poste', action='store_true')
    args = ap.parse_args()
    if not args.miroir_du_poste and not args.sortie:
        sys.exit('ARRÊT. Depuis le 15/12/2026, le dossier de la préproduction EST la production (https://pierrebleuse.com/).\n'
                 'Ce script dépose un MIROIR DU POSTE : les données publiées du poste (data/, pages), et pour « qualif » un .htaccess\n'
                 'qui remet tout le site en « noindex ». Sur un site vivant, cela remplace les contenus en ligne par ceux du poste.\n'
                 '  - une retouche du site : python3 outils/paquet/fabriquer-correctif-site.py --depuis <commit en ligne>\n'
                 '  - en connaissance de cause (essai, réinstallation) : ajouter --miroir-du-poste, ou --sortie DOSSIER pour un essai.')
    E = ENVS[args.env]
    destination = (args.destination or E['destination']).rstrip('/')
    if args.mise_a_jour and not E['modele_maj']:
        sys.exit(f'Pas de gabarit « mise à jour » pour l\'environnement {args.env}.')
    if args.reference is None:
        precedent = dernier_paquet(args.env)
        ref = Reference(str(precedent)) if precedent else Reference(E['reference'])
    else:
        ref = Reference(args.reference)
    if args.mise_a_jour and not ref:
        sys.exit('Une mise à jour suppose une version en ligne : donner --reference.')
    sans_base = args.sans_base or args.mise_a_jour

    maintenant = datetime.datetime.now()
    nom = f'_deploy_{SITE}_{args.env}_{maintenant.strftime("%Y-%m-%d-%H%M")}' + (f'_{args.etiquette}' if args.etiquette else '')
    sortie = (Path(args.sortie) if args.sortie else PAQUETS) / nom
    if sortie.exists():
        sys.exit(f'Ce paquet existe déjà : {sortie}')

    print(f'1/8  contrôles de Pupitre (lecture seule) — environnement {args.env} ({E["libelle"]}), destination {destination}/, '
          f'{"MISE À JOUR (base conservée)" if args.mise_a_jour else "installation ou remplacement (base dans le paquet)"}')
    print(f'     référence (ce qui est en ligne) : {ref.nom}' + (' — A_DEPOSER/ d\'un paquet' if ref.est_paquet else (' — commit Git' if ref else '')))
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

    base_info = {'fichier': '', 'taille': '', 'sha': ''}
    base_nom = f'pupitre-installation-{maintenant.strftime("%Y%m%d")}.sql'
    if args.mise_a_jour:
        print('3/8  BASE/ : aucun — mise à jour, la base en ligne est conservée et migrée depuis Pupitre')
    else:
        print('3/8  BASE/ (installation de la base, sans mot de passe ni donnée de personne)…')
        base = sortie / 'BASE'
        base.mkdir(parents=True)
        if not sans_base:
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

    # ---- relevé HTTP : ce que le serveur sert vraiment (fichiers publics texte), pour corriger la référence ----
    releve, releve_texte, releve_resume = {}, '', {}
    version_en_ligne = ''
    publics = chemins_publics(set(liste) | ref.arbre()) if ref else []
    if ref and not args.sans_releve and publics:
        print(f'4/8  relevé en ligne de {len(publics)} fichiers publics ({destination}/) et delta…')
        releve = relever_en_ligne(destination, publics)
        arbre_ref = ref.arbre()
        codes = {}
        for rel, (code, data) in releve.items():
            if code == 200 and rel in arbre_ref:
                ancien = ref.fichier(rel)
                codes[rel] = 'identique' if ancien is not None and sha_octets(ancien) == sha_octets(data) else 'republie'
            elif code == 200:
                codes[rel] = 'present_hors_reference'
            elif code == 404:
                codes[rel] = 'absent' if rel in arbre_ref else 'nouveau'
            else:
                codes[rel] = 'erreur'
        releve_resume = {k: sorted(r for r, v in codes.items() if v == k) for k in ('identique', 'republie', 'present_hors_reference', 'absent', 'nouveau', 'erreur')}
        idx = releve.get('index.html', (0, None))[1] or b''
        m = re.search(rb'\?v=([0-9A-Za-z]+)', idx)
        version_en_ligne = m.group(1).decode() if m else ''
        lus = sum(1 for v in codes.values() if v != 'erreur')
        if lus == 0:
            releve_texte = f'**impossible le {maintenant.strftime("%d/%m/%Y à %Hh%M")}** (serveur injoignable ou toutes les lectures en erreur) : le ROLLBACK s\'appuie sur la seule référence'
        else:
            republies = releve_resume['republie']
            releve_texte = (f'relevé HTTP du {maintenant.strftime("%d/%m/%Y à %Hh%M")} : {lus} fichiers publics lus ; {len(releve_resume["identique"])} identiques à la référence ; '
                            + (f'**{len(republies)} republiés en ligne depuis** (site en version `{version_en_ligne}`) : ' + ', '.join(f'`{r}`' for r in republies) if republies else 'aucun republié depuis')
                            + (f' ; {len(releve_resume["absent"])} de la référence absents du serveur (' + ', '.join(f'`{r}`' for r in releve_resume['absent']) + ')' if releve_resume['absent'] else '')
                            + (f' ; {len(releve_resume["present_hors_reference"])} présents en ligne sans être dans la référence (' + ', '.join(f'`{r}`' for r in releve_resume['present_hors_reference']) + ')' if releve_resume['present_hors_reference'] else '')
                            + (f' ; {len(releve_resume["erreur"])} en erreur de lecture' if releve_resume['erreur'] else ''))
            if republies and len(republies) > lus / 2:
                releve_texte += ' — **plus de la moitié des fichiers diffèrent : le serveur ne porte sans doute pas la référence choisie**'
    else:
        print('4/8  delta contre la référence' + (' (relevé en ligne non demandé)' if ref else ' (aucune : première installation)') + '…')
        releve_texte = 'non fait (`--sans-releve`)' if ref else 'sans objet'
    if not version_en_ligne and ref:
        idx = ref.fichier('index.html') or b''
        m = re.search(rb'\?v=([0-9A-Za-z]+)', idx)
        version_en_ligne = (m.group(1).decode() if m else '?') + (' (d\'après la référence, non relevé)' if not releve else '')
    identiques, modifies, nouveaux, supprimes, fantomes = delta_en_ligne(ref, releve, liste, a_deposer)
    if E['htaccess_racine'] and not (ref.est_paquet and ref.dossier and (ref.dossier / '.htaccess').is_file()):
        nouveaux.append('.htaccess')

    print('5/8  outillage de déploiement (page de contrôle, manifeste)…')
    # mise à jour : une copie de ce que la publication en ligne a pu réécrire, pour que la page de contrôle le mette en place
    reprise = []
    if args.mise_a_jour:
        for rel in liste:
            if not reecrit_par_la_publication(rel):
                continue
            dst = a_deposer / 'pupitre' / 'deploy' / 'reprise' / rel
            dst.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(a_deposer / rel, dst)
            os.chmod(dst, 0o644)
            reprise.append(rel)
        for d in [p for p in (a_deposer / 'pupitre' / 'deploy').rglob('*') if p.is_dir()]:
            os.chmod(d, 0o755)
    cle = secrets.token_hex(12)
    gabarit = (MODELES / 'deploiement.php').read_text(encoding='utf-8')
    gabarit = (gabarit.replace('__PAQUET__', nom).replace('__ENV__', args.env).replace('__EMPREINTE__', hashlib.sha256(cle.encode()).hexdigest())
               .replace('__TABLES__', str(c['tables'])).replace('__MIGRATION__', c['derniere_migration'])
               .replace('__MODE__', 'mise_a_jour' if args.mise_a_jour else 'installation')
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
    media_precedents = set()
    if ref.est_paquet and ref.dossier and (ref.dossier.parent / 'MEDIATHEQUE').is_dir():
        media_precedents = {f.name for f in (ref.dossier.parent / 'MEDIATHEQUE').iterdir() if f.is_file()}
    media_nouveaux = [f for f in sources if f.name not in media_precedents] if media_precedents else list(sources)
    if E['ouverture']:
        shutil.copytree(MODELES / 'ouverture', sortie / 'OUVERTURE')

    print('7/8  ROLLBACK/…')
    rb = sortie / 'ROLLBACK'
    rb.mkdir()
    reposes, reposes_releve = 0, []
    if ref:
        for rel in modifies + [p for p in supprimes if not p.startswith('pupitre/')]:
            r = releve.get(rel)
            ancien = r[1] if r and r[0] == 200 else ref.fichier(rel)
            if ancien is None:
                continue
            dst = rb / 'A_REPOSER' / rel
            dst.parent.mkdir(parents=True, exist_ok=True)
            dst.write_bytes(ancien)
            reposes += 1
            if r and r[0] == 200:
                reposes_releve.append(rel)
        (rb / 'A_SUPPRIMER.txt').write_text(
            f'# Fichiers NOUVEAUX de ce paquet (absents de ce qui est en ligne : référence {ref.nom}' + (' + relevé HTTP' if releve else '') + '), chemins relatifs à la destination.\n'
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
        if rel.startswith('pupitre/deploy/reprise/'):
            if sha(f) != sha(a_deposer / rel[len('pupitre/deploy/reprise/'):]):
                probleme.append(f'copie de reprise différente de son fichier : {rel}')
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
    if args.mise_a_jour and ((a_deposer / 'pupitre' / 'deploy' / 'installation.sql').exists() or (sortie / 'BASE').exists()):
        probleme.append('mise à jour : un script de base est présent')
    ignores = [p for p in sortie.rglob('*') if p.name in NOMS_IGNORES or p.name.startswith('._')]
    probleme += [f'fichier parasite : {p}' for p in ignores]
    attendus = ['pupitre/.htaccess', 'pupitre/.user.ini', 'pupitre/.env.exemple', 'pupitre/stockage/.htaccess', 'pupitre/inclus/.htaccess', 'pupitre/sql/.htaccess',
                'index.html', 'data/presse.js', 'pupitre/index.php', 'pupitre/connexion.php', 'pupitre/cron.php', 'pupitre/deploiement.php', 'pupitre/deploy/_manifeste.php', 'pupitre/deploy/.htaccess'] + PAGES_OUTILS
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
    if ref:
        for f in (rb / 'A_REPOSER').rglob('*') if (rb / 'A_REPOSER').exists() else []:
            if f.is_file():
                rel = f.relative_to(rb / 'A_REPOSER').as_posix()
                r = releve.get(rel)
                attendu = r[1] if r and r[0] == 200 else ref.fichier(rel)
                if attendu is None or sha_octets(attendu) != sha(f):
                    probleme.append(f'ROLLBACK/A_REPOSER/{rel} ne correspond ni au relevé ni à la référence {ref.nom}')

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

    # ---- ce que la mise à jour demande en ligne : migrations à passer, variables d'environnement nouvelles ----
    arbre_ref = ref.arbre() if ref else set()
    migrations_a_jouer = sorted(Path(m).stem for m in liste if re.fullmatch(r'pupitre/sql/migrations/\d{3}-[^/]+\.php', m) and m not in arbre_ref)      # les fichiers de migration seuls, pas leurs données (donnees/020-pages/…)
    env_ref = ref.fichier('pupitre/.env.exemple') if ref else None
    env_nouvelles = sorted(variables_env(lire('pupitre/.env.exemple')) - variables_env(env_ref.decode('utf-8', 'ignore') if env_ref else ''))

    # ---- LISEZ-MOI ----
    commit = git('rev-parse', '--short', 'HEAD')
    sujet = git('log', '-1', '--format=%s')
    modifies_git = [l for l in git('status', '--porcelain').splitlines() if l.strip()]
    nb_bloq = sum(1 for p in pre if p[0] == 'bloquant')
    ref_date, ref_sujet = ref.date_sujet() if ref else ('', '')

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

    def delta_detail():
        return (f'**Écrasés ({len(modifies)})**\n\n{grouper(modifies)}\n\n**Nouveaux ({len(nouveaux)})**\n\n{grouper(nouveaux)}\n\n'
                f'**Retirés ({len(supprimes)})** — le paquet ne les contient plus ; un dépôt FTP ne les supprime pas (voir les fantômes ci-dessous)\n\n{grouper(supprimes)}')

    def media_nouveaux_texte():
        if not sources:
            return 'La médiathèque du poste est vide : rien à déposer.'
        if media_precedents and not media_nouveaux:
            return f'**Tous déjà déposés** avec `{ref.nom}` (mêmes noms) : rien à faire, sauf si `pupitre/stockage/medias/` du serveur a été vidé.'
        if media_precedents:
            return f'**{len(media_nouveaux)} nouveau(x)** depuis `{ref.nom}` : ' + ', '.join(f'`{f.name}`' for f in media_nouveaux) + ' ; les autres sont déjà en ligne.'
        return f'{len(sources)} fichiers à déposer.'

    notes = '\n'.join(f'- **Note.** {n}' for n in args.note)
    valeurs = {
        'PAQUET': nom, 'ENV': args.env, 'DATE': maintenant.strftime('%d/%m/%Y'), 'HEURE': maintenant.strftime('%Hh%M'), 'COMMIT': commit, 'SUJET_COMMIT': sujet,
        'NB_MODIFIES': str(len(modifies_git)), 'NB_FICHIERS': str(len(a_fichiers)), 'NB_SITE': str(n_site), 'NB_PUPITRE': str(n_pup), 'NB_MANIFESTE': str(n_manifeste),
        'TAILLE': octets(total), 'CLE': cle, 'PREFLIGHT': tableau_pre(), 'NB_BLOQUANTS': str(nb_bloq),
        'ARBORESCENCE': arborescence(), 'FICHIERS_CACHES': '\n'.join(f'- `{p}`' for p in caches), 'NB_CACHES': str(len(caches)),
        'BASE_FICHIER': base_info['fichier'] or '(non écrit)', 'BASE_TAILLE': base_info['taille'], 'BASE_SHA': base_info['sha'], 'BASE_TABLES': str(c['tables']),
        'MIGRATIONS': str(c['migrations']), 'DERNIERE_MIGRATION': c['derniere_migration'], 'VERSION_SITE': c['version_site'], 'VERSION_PUPITRE': c['version_pupitre'],
        'MEDIA_NB': str(len(sources)), 'MEDIA_TAILLE': octets(media_taille), 'MEDIA_LISTE': '\n'.join(f'- `{f.name}` ({octets(f.stat().st_size)})' + ('' if f in media_nouveaux else ' — déjà en ligne') for f in sources),
        'MEDIA_NOUVEAUX': media_nouveaux_texte(), 'MEDIA_NB_NOUVEAUX': str(len(media_nouveaux)),
        'EXCLUS': '\n'.join(f'| `{k}` | {v} |' for k, v in {**EXCLUS_SITE, **EXCLUS_PUPITRE}.items()),
        'DESTINATION': destination, 'DESTINATION_PUPITRE': destination + '/pupitre', 'DOSSIER_SERVEUR': (re.sub(r'^https?://[^/]+', '', destination) or '') + '/',
        'REFERENCE': ref.nom if ref else '(aucun)', 'REFERENCE_DATE': ref_date, 'REFERENCE_SUJET': ref_sujet, 'VERSION_EN_LIGNE': version_en_ligne or '?',
        'REFERENCE_DESC': ref.description(version_en_ligne or '?') if ref else 'rien : première installation', 'RELEVE': releve_texte,
        'NB_IDENTIQUES': str(len(identiques)), 'NB_MODIFIES_REF': str(len(modifies)), 'NB_NOUVEAUX': str(len(nouveaux)), 'NB_SUPPRIMES': str(len(supprimes)),
        'FANTOMES_LISTE': liste_fantomes(), 'DELTA_DETAIL': delta_detail(),
        'MIGRATIONS_A_JOUER': ', '.join(f'`{m}`' for m in migrations_a_jouer) if migrations_a_jouer else 'aucune', 'NB_MIGRATIONS_A_JOUER': str(len(migrations_a_jouer)),
        # les fichiers que le Pupitre en ligne a réécrits appartiennent à PHP (www-data) : le compte FTP ne peut plus les écraser
        'FICHIERS_PHP': (', '.join(f'`{r}`' for r in releve_resume.get('republie', []) if r in set(liste)) or '_aucun d\'après le relevé_') if releve else '_relevé non fait : inconnu_',
        'NB_FICHIERS_PHP': str(len([r for r in releve_resume.get('republie', []) if r in set(liste)])) if releve else '?',
        'NB_REPRISE': str(len(reprise)),
        'ENV_NOUVELLES': ', '.join(f'`{v}`' for v in env_nouvelles) if env_nouvelles else 'rien de nouveau',
        'NOTES': notes, 'ROLLBACK_NOTES': (notes + '\n' if notes else '') + (
            f'- Les copies de `A_REPOSER/` tirées du relevé HTTP ({len(reposes_releve)}) : ' + ', '.join(f'`{r}`' for r in reposes_releve) if reposes_releve else '- Aucune copie tirée du relevé HTTP : toutes viennent de la référence.'),
    }
    for nom_modele, cible in (((E['modele_maj'] if args.mise_a_jour else E['modele']), sortie / 'LISEZ-MOI.md'), ((E['rollback_maj'] if args.mise_a_jour else E['rollback']), rb / 'LISEZ-MOI.md')):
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
    if ref:
        print(f'  Delta contre {ref.nom}{" + relevé HTTP" if releve else ""} : {len(identiques)} identiques, {len(modifies)} modifiés, {len(nouveaux)} nouveaux, {len(supprimes)} retirés ; '
              f'ROLLBACK/A_REPOSER : {reposes} fichiers (dont {len(reposes_releve)} lus en ligne) ; fantômes : {len(fantomes)}')
        if releve:
            print(f'  Relevé   : {releve_texte}')
        print(f'  En ligne : migrations à passer {migrations_a_jouer or "aucune"} ; variables .env nouvelles {env_nouvelles or "aucune"}')
    print(f'  BASE      : {base_info["fichier"] or ("aucune (mise à jour)" if args.mise_a_jour else "(non écrit)")} {base_info["taille"]}')
    print(f'  MEDIATHEQUE : {len(sources)} fichiers, {octets(media_taille)}' + (f', dont {len(media_nouveaux)} nouveau(x) depuis {ref.nom}' if media_precedents else ''))
    print(f'  Clé de déploiement : {cle}')
    print(f'  Points à lever avant l\'ouverture au public : {nb_bloq} bloquant(s), {len(pre) - nb_bloq} à décider')
    if probleme:
        print('\nPROBLÈMES DU PAQUET :')
        for p in probleme:
            print('  ✗', p)
        sys.exit(1)
    print('  Vérifications : chaque fichier identique à sa source, aucun secret, aucun fichier parasite, tous les PHP passent la syntaxe' + (', ROLLBACK conforme à ce qui est en ligne.' if ref else '.'))


if __name__ == '__main__':
    main()
