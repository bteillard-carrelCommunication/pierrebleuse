#!/usr/bin/env python3
"""
Paquet « correctif du site » : dépose sur un site EN PRODUCTION le seul delta git du site, sans aucune donnée.

    python3 outils/paquet/fabriquer-correctif-site.py --depuis c2c9ee7 --etiquette favicon

À utiliser quand le site en ligne est vivant (contenus saisis et publiés depuis le Pupitre en ligne) et qu'on ne veut y
porter qu'une retouche des fichiers du site (pages, css/, js/, assets/). `fabriquer-paquet.py` dépose un miroir du poste,
données publiées comprises : entre le dépôt et la publication en ligne, le site montre les contenus du poste. Ici, non.

CE QUE LE PAQUET CONTIENT
- les fichiers du site que git a changés entre `--depuis` (le commit en ligne) et HEAD, et rien d'autre ;
- pour un fichier déjà en ligne (une page, par exemple) : la version EN LIGNE, lue à l'instant, sur laquelle la retouche
  de git est reportée (fusion à trois : en ligne / `--depuis` / HEAD). Les contenus que la publication en ligne y a écrits
  (zones statiques, version `?v=`) sont donc gardés tels quels. Le script vérifie que la différence entre la version en
  ligne et la version déposée est exactement celle de git, et s'arrête sinon ;
- la page de contrôle `pupitre/deploiement.php` et `pupitre/deploy/` (clé propre au paquet, manifeste, copies de reprise
  des pages que FTP ne peut pas écraser), à effacer au dernier clic.

CE QUE LE PAQUET NE CONTIENT JAMAIS
- `data/*.js`, `data/*.json`, `css/reglages.css` : écrits par la publication, ceux du serveur font autorité ;
- un fichier de Pupitre (`pupitre/`) : s'il y en a dans le delta, le script s'arrête (c'est une mise à jour : `fabriquer-paquet.py`) ;
- la base, `.env`, `stockage/`, la médiathèque.

    options : --depuis COMMIT        le commit dont le site en ligne est issu (obligatoire)
              --destination URL      où lire le site en ligne et où ouvrir la page de contrôle (sans barre finale)
              --public URL           l'adresse publique du site, pour les contrôles du LISEZ-MOI
              --precedent DOSSIER    le paquet déposé avant celui-ci : ses copies de reprise restées en ligne seront supprimées
              --env prod|qualif      le mot écrit dans le nom du paquet (prod par défaut)
              --etiquette mot        ajoute un mot au nom du dossier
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


def donnee_publiee(rel):
    """Ce que la publication écrit en entier : jamais déposé, celui du serveur fait autorité. Depuis le 15/12/2026, le plan
    du site (sitemap.xml et ses parties sitemap-*.xml), les pages détaillées (concerts/….html, albums/….html) et le fichier
    de la clé IndexNow (<clé>.txt) en sont : Pupitre les écrit en ligne."""
    return (rel == 'css/reglages.css' or (rel.startswith('data/') and rel.endswith(('.js', '.json')))
            or re.match(r'^sitemap[\w-]*\.xml$', rel) is not None
            or re.match(r'^(concerts|albums)/[a-z0-9][a-z0-9-]*\.html$', rel) is not None
            or re.match(r'^[0-9a-f]{32}\.txt$', rel) is not None)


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


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--depuis', required=True)
    ap.add_argument('--destination', default='https://production.carrel-communication.com/pierrebleuse')
    ap.add_argument('--public', default='https://pierrebleuse.com')
    ap.add_argument('--precedent', default='')
    ap.add_argument('--env', default='prod', choices=['prod', 'qualif'])
    ap.add_argument('--etiquette', default='')
    ap.add_argument('--controle', action='append', default=[])
    ap.add_argument('--sortie', default='')
    args = ap.parse_args()
    destination, public = args.destination.rstrip('/'), args.public.rstrip('/')
    maintenant = datetime.datetime.now()

    # ---- 1. le delta de git ----
    depuis = fp.git('rev-parse', '--short', args.depuis)
    tete = fp.git('rev-parse', '--short', 'HEAD')
    if not depuis:
        sys.exit(f'Commit inconnu : {args.depuis}')
    sales = [l for l in fp.git('status', '--porcelain').splitlines() if not l.startswith('??')]
    if sales:
        sys.exit('L\'arbre de travail porte des modifications non commitées : commiter d\'abord.\n' + '\n'.join(sales))
    print(f'1/6  delta de git {depuis}..{tete}')
    a_deposer_rel, ecartes, retires = [], [], []
    for ligne in fp.git('diff', '--name-status', '--no-renames', depuis, 'HEAD').splitlines():
        etat, rel = ligne.split('\t', 1)
        if rel.startswith('pupitre/') and not fp.exclu(rel):
            sys.exit(f'{rel} : un fichier de Pupitre a changé. Ce script ne dépose que le site : utiliser fabriquer-paquet.py --mise-a-jour.')
        if (not fp.dans_le_perimetre(rel) and rel not in RACINE) or fp.exclu(rel):
            ecartes.append((rel, 'hors du site servi (documentation, outils, sources)'))
        elif donnee_publiee(rel):
            ecartes.append((rel, 'donnée publiée : celle du serveur fait autorité, elle n\'est jamais déposée'))
        elif etat == 'D':
            retires.append(rel)
        else:
            a_deposer_rel.append((etat, rel))
    if not a_deposer_rel and not retires:
        sys.exit('Rien à déposer : aucun fichier du site n\'a changé.')

    # ---- 2. ce qui est en ligne, à l'instant ----
    print(f'2/6  lecture en ligne de {len(a_deposer_rel)} fichier(s) ({destination}/)')
    releve = fp.relever_en_ligne(destination, [rel for _, rel in a_deposer_rel] + ['index.html'])
    m = re.search(rb'\?v=([0-9A-Za-z]+)', (releve.get('index.html') or (0, b''))[1] or b'')
    version_en_ligne = m.group(1).decode() if m else '?'

    # ---- 3. les fichiers à déposer ----
    print('3/6  composition des fichiers')
    fichiers, journal, anciens, nouveaux, remplaces = {}, [], {}, [], {}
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
        fusionne, conflits = fusion(en_ligne, base, tete_octets)
        if conflits:
            sys.exit(f'{rel} : la retouche de git ne se reporte pas sur la version en ligne ({conflits} conflit(s)). Rien n\'est fabriqué.')
        voulu, obtenu = lignes_changees(base, tete_octets), lignes_changees(en_ligne, fusionne)
        if voulu != obtenu:
            sys.exit(f'{rel} : la différence entre la version en ligne et la version à déposer n\'est pas celle de git. Rien n\'est fabriqué.')
        fichiers[rel] = fusionne
        journal.append((rel, f'version EN LIGNE (publiée, `?v={version_en_ligne}`) + la retouche de git : {sum(1 for s, _ in obtenu if s == "-")} ligne(s) retirée(s), '
                             f'{sum(1 for s, _ in obtenu if s == "+")} ajoutée(s), contenus publiés intacts', len(fusionne)))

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
        ancienne = Path(args.precedent) / 'A_DEPOSER' / 'pupitre' / 'deploy' / 'reprise'
        if not ancienne.is_dir():
            sys.exit(f'{ancienne} : pas de copies de reprise dans ce paquet.')
        for x in sorted(ancienne.iterdir()):
            if x.is_dir() and not any(r.startswith(x.name + '/') for r in reprise):
                fantomes.append(f'pupitre/deploy/reprise/{x.name}')
            elif x.is_dir():
                fantomes += [f'pupitre/deploy/reprise/{p.relative_to(ancienne).as_posix()}' for p in sorted(x.rglob('*')) if p.is_file() and p.relative_to(ancienne).as_posix() not in reprise]
            elif x.name not in reprise and x.name not in fp.NOMS_IGNORES:
                fantomes.append(f'pupitre/deploy/reprise/{x.name}')

    c = fp.controles_pupitre()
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
    (rb / 'LISEZ-MOI.md').write_text(f"""# Retour arrière — `{nom}`

Ce paquet n'a touché ni la base, ni les données publiées, ni Pupitre : le retour arrière ne concerne que des fichiers du site.

1. Reposer par FTP le contenu de `A_REPOSER/` ({len(anciens) + len(remplaces)} fichier(s) : les versions lues en ligne le {maintenant.strftime('%d/%m/%Y à %Hh%M')},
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
        if rel.endswith(TEXTE) and lignes_changees(anciens[rel], fichiers[rel]) != lignes_changees(fp.git_fichier(depuis, rel), fp.git_fichier('HEAD', rel)):
            probleme.append(f'{rel} : diffère de la version en ligne autrement que par la retouche de git')
    if probleme:
        shutil.rmtree(sortie)
        sys.exit('PAQUET REFUSÉ (dossier supprimé) :\n' + '\n'.join(probleme))

    # ---- LISEZ-MOI ----
    refuses = [r for r in reprise]
    tableau = '\n'.join(f'| `{rel}` | {quoi} |' for rel, quoi, _ in journal)
    exclus = '\n'.join(f'| `{rel}` | {raison} |' for rel, raison in ecartes) or '| _aucun fichier du delta n\'a été écarté_ | |'
    liste_fantomes = '\n'.join(f'- `{f}`' for f in fantomes) or '_aucun_'
    sujet = fp.git('log', '-1', '--format=%s', 'HEAD')
    controles = [f'| `{public}/{rel}` | 200 |' for rel in nouveaux[:12]]
    controles += [f'| `{public}/{rel}` (recharger sans le cache) | la retouche y est ; **les contenus sont ceux d\'avant** (agenda, presse, textes, vidéos, musique) |' for rel in anciens]
    controles += ['| ' + ' | '.join(x.strip() for x in ligne.split('|', 1)) + ' |' for ligne in args.controle]
    controles = '\n'.join(controles)
    (sortie / 'LISEZ-MOI.md').write_text(f"""# Pierre Bleuse — correctif du site en production, sans aucune donnée

**Paquet `{nom}`** · fabriqué le {maintenant.strftime('%d/%m/%Y')} à {maintenant.strftime('%Hh%M')} · **le site est en production : ce paquet ne porte que la retouche, ni la base, ni les contenus publiés, ni Pupitre**

| | |
|---|---|
| **Destination** | `{destination}/` (le dossier `/pierrebleuse/` du serveur, servi au public par `{public}/`). Dépôt par FTP / FileZilla |
| **Environnement** | `{args.env}` — **uniquement**. Un seul site, un seul environnement |
| **En ligne aujourd'hui** | le commit `{depuis}`, site publié en ligne en version `{version_en_ligne}` (lu le {maintenant.strftime('%d/%m/%Y à %Hh%M')}) |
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
- **Les pages** : chaque page déposée est **la page en ligne, lue le {maintenant.strftime('%d/%m/%Y à %Hh%M')}**, à laquelle la seule retouche est
  ajoutée. Ses contenus publiés (agenda, presse, textes légaux, version `?v={version_en_ligne}`) sont gardés à l'octet près : le script
  l'a vérifié avant d'écrire le paquet.

## Ce que contient `A_DEPOSER/`

| Fichier | D'où il vient |
|---|---|
{tableau}
| `pupitre/deploiement.php`, `pupitre/deploy/` | l'outillage : page de contrôle, manifeste ({n_manifeste} empreintes), copies de reprise de {len(reprise)} page(s) |

## Marche à suivre

### Avant de commencer

**Ne rien publier depuis Pupitre entre la fabrication de ce paquet et la fin de l'étape 2.** Les pages du paquet sont celles de la
version `{version_en_ligne}`. Si une publication a eu lieu depuis le {maintenant.strftime('%d/%m/%Y à %Hh%M')}, faire quand même les étapes 1 et 2, puis
**republier une fois** (Site internet › Publication › Publier) : les pages retrouvent les contenus du jour, et gardent la retouche.

### Étape 1 — Déposer `A_DEPOSER/` *(FileZilla)*

1. Menu **Serveur › Forcer l'affichage des fichiers cachés**.
2. Envoyer **le contenu** de `A_DEPOSER/` dans `/pierrebleuse/`, en écrasant.
3. **FileZilla échouera sur {len(refuses)} page(s), en rouge : c'est attendu.** Ces pages ont été réécrites par la publication en ligne,
   elles appartiennent à PHP et le compte FTP ne peut pas les écraser : {', '.join(f'`{r}`' for r in refuses) or '_aucune_'}. Ne rien
   supprimer, ne pas insister : l'étape 2 les met en place. Tant que l'étape 2 n'est pas faite, le site reste exactement comme avant.
   Si FileZilla n'échoue pas, les pages sont déjà en place : l'étape 2 le dira (« présents et identiques », pas de bouton).

### Étape 2 — Page de contrôle : mettre en place les pages

`{destination}/pupitre/deploiement.php`, saisir la clé, « Lancer les contrôles ».

- Section « Fichiers déposés » : « … identiques sur {n_manifeste}, {len(refuses)} différent(s) ». Cliquer « **Mettre en place ces {len(refuses)} fichier(s)** »,
  puis « Relancer les contrôles » : « les {n_manifeste} fichiers sont présents et identiques ».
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
    print(f'  A_DEPOSER : {len(fichiers)} fichier(s) du site ({len(anciens)} retouché(s), {len(remplaces)} remplacé(s), {len(nouveaux)} nouveau(x)) + outillage ; reprise : {len(reprise)} page(s)')
    for rel, quoi, taille in journal:
        print(f'    {rel} — {quoi}')
    print(f'  Écartés du delta : {[r for r, _ in ecartes] or "aucun"}')
    print(f'  Restes du dépôt précédent à supprimer : {len(fantomes)}')
    print(f'  En ligne : version {version_en_ligne} ; clé du paquet dans le LISEZ-MOI')
    print('  Vérifications : aucune donnée publiée, aucun fichier de Pupitre, aucun secret ; chaque page = la page en ligne + la retouche de git.')


if __name__ == '__main__':
    main()
