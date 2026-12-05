# Reprendre le travail sur Pierre Bleuse depuis un autre poste — état au 03/12/2026

Ce fichier est dans git : il suffit de `git pull` pour l'avoir. Il dit **où on en est**, **ce qui a été demandé et fait depuis le
28/11/2026**, **comment reprendre** et **ce qui reste**. Le détail technique de chaque évolution est dans `pupitre/LISEZ-MOI.md`
(sections « Évolutions du … ») et dans `LISEZ-MOI.md` (le site) ; les messages de commit résument chaque lot.

> **Réponses, préconisations et décisions en attente** (limites, mail à l'infogéreur, purge, zones dynamiques de la lettre) :
> `docs/REPONSES-ET-DECISIONS-2026-12-03.md`.
>
> **Documentation technique complète** (architecture, contrats de liaison, algorithmes, règles de gestion, rôle de l'IA, exploitation) :
> `docs/technique/00-LISEZ-MOI.md`.
>
> **La mémoire de Claude Code n'est pas dans git.** Elle vit dans `~/.claude/` du poste d'origine et ne se transporte pas. Sur un
> autre poste, demander à Claude de **lire ce fichier, `LISEZ-MOI.md` et `pupitre/LISEZ-MOI.md`** avant toute chose : tout ce qu'il
> faut savoir y est.

## 1. Règles qui s'appliquent toujours

- **Pierre BLEUSE** s'écrit avec un **S**, jamais un Z.
- On répond en français ; Pupitre est écrit en français (noms, écrans). L'anglais est la langue de rédaction des contenus.
- **Commit et push seulement sur demande** (« commit push Pierre Bleuse »). Tout est sur `main`, pas de branche.
- **Aucun secret dans git ni dans un message** : `pupitre/.env` (clés Mailjet, Anthropic, Metricool, `CRON_CLE`), clés de
  déploiement des paquets (elles n'existent que dans le `LISEZ-MOI.md` de leur paquet), mots de passe, liens de connexion.
- Les essais ne touchent **jamais la vraie base** : on travaille sur une copie de répétition (§ 5). Aucun vrai mail ne part en
  essai (comptes de test en `@essai.pupitre.test`) ; appels réels à l'API Anthropic réduits au minimum.
- Les noms de marques Metricool d'autres clients n'apparaissent nulle part dans le code ni les messages.
- Un fichier **réécrit par PHP** en ligne ne peut plus être écrasé par FTP : le paquet apporte des copies de « reprise » que la page
  de contrôle (`deploiement.php`, bouton « Mettre en place ») installe. Le dépôt par navigateur a été abandonné.

## 2. Ce qui a été demandé et fait, jour par jour (28/11 → 03/12/2026)

| Date | Demande | Réalisé | Commit |
|---|---|---|---|
| 27–28/11 | Nouvelle interface de Pupitre, charte graphique, anglais comme langue de rédaction, aperçus avant publication, zones de dépôt, veille, courrier, comptes des parties prenantes | Pupitre 1.1 : migrations 011-012, charte marine / lin / mandarine, aperçus à lien temporaire, tableau de bord par glisser-déposer, composition de l'accueil sur la grille | `12d41aa`, `e7e09b5` |
| 29–30/11 | Règles de préparation, publication multi-réseaux, contrôle Metricool, modèles de publication et de lettre, veille de sources suivies, lettre d'information reliée à Mailjet, robustesse des navigateurs, rapport d'analyse | Migrations 013 à 018 ; agenda dépliable ; aimantation de proximité (retirée le 02/12) ; mode allégé et boucle vidéo de la nuée ; polices et bibliothèques servies par le site ; `diagnostic.html` ; `tests-site.py` | `dc9eeda` |
| 30/11 → 01/12 | Installer la préproduction sur le serveur mutualisé, puis la mettre à jour sans écraser la base | `outils/paquet/fabriquer-paquet.py` (installation puis `--mise-a-jour`, relevé HTTP des fichiers publics, ROLLBACK), page de contrôle `deploiement.php`, matrice de compatibilité des navigateurs | `fedef1c` |
| 02/12 | Recette fonctionnelle et retour du client : sections qui ne défilent plus d'elles-mêmes, vidéos avec leurs propres commandes, galerie de vidéos, citations tournantes à l'ouverture, panneaux « En savoir plus » dans la page, inscription directe à la lettre, actions en masse, pages vivantes, écran « Nouveautés » | Pupitre 1.3, migration 019, reprise des fichiers par la page de contrôle | `13ddc25` |
| 02/12 | Retour de préproduction : réglettes de volume (musique, vidéos), outils du pied de page seulement avec `?debug`, pages légales rédigées dans Pupitre, crédits (direction artistique de l'identité visuelle) | Pupitre 1.4, migration 020 (`pages_textes`) | `3e8e37c` |
| 02/12 | « Export full de la base » pour l'autre poste | `mise-a-jour-base/pupitre-mise-a-jour-<date>.sql` (voir § 4) | `b92b657` |
| 03/12 | « Analyse impossible : outils/analyse-bande-son.py est introuvable » | L'outil est rangé dans `pupitre/outils/` et part avec Pupitre ; les versions de Python et ffmpeg sont lues dans Réglages | `a89d877` |
| 03/12 | « Je ne vois pas comment mettre plusieurs vidéos dans Visuel 3 avec défilement » | Rien à coder : explication de la galerie (la première vidéo publiée du bloc l'ouvre, toutes les vidéos publiées défilent dans l'ordre de la liste, « Ordre des éléments » dès deux éléments) | — |
| 03/12 | « Le type de ce média ne se devine pas à son adresse » en ajoutant une vidéo | Liste « Type » à côté de l'adresse, refus de deux sources, refus expliqué des pages Vimeo, Drive, Dropbox, chaînes YouTube | `a89d877` |
| 03/12 | Question sur « Rang sur l'accueil » et « À la une » ; le site réclamait encore la phrase de l'ouverture, et le français revenait après suppression | Règle expliquée (§ 3) ; **case « Montrer la phrase de l'artiste en ouverture »** (Blocs › Ouverture) ; **actions en masse dans Presse › La collection** (publier, dépublier, à la une, accueil) | voir `git log` (commit du 03/12 après-midi) |
| 03/12 (soir) | Documentation technique pour confier le projet à un développeur | `docs/technique/` (7 chapitres) | voir `git log` |
| 03/12 (soir) | Corriger l'empreinte au journal et l'export du journal ; suivi de la consommation de l'IA pour les pilotes ; passer Metricool en écriture (essais à faire sur les comptes de test) ; statistiques des comptes et des publications | Pupitre 1.5, migration 021 : `journal_masquer()`, écran « Consommation de l'IA », `inclus/metricool_ecriture.php` (programmation arrêtée par défaut), écran « Comptes sociaux », carte « Résultats » d'une publication | voir `git log` |
| 03/12 (soir) | Retours de qualification : musique à l'ouverture ou « Click to start », vidéos et musique à 40 %, citations visibles sur mobile, ordre des listes de la carte sur mobile ; mailing hebdomadaire vers l'équipe | « Click to start » centré, niveaux de départ à 40 %, CSS mobile, écran « Point de l'équipe » (destinataires à saisir) | voir `git log` |

### Séance du 05/12/2026 : Pupitre 1.6

| Demande | Ce qui a été fait | Où |
|---|---|---|
| Ajouter à la notice le sens des statuts des différents objets (concert : « publiée », « connue »…) | Chapitre « Les statuts et ce qu'ils veulent dire » : un tableau par objet (mot affiché, sens, ce qui le fait changer), libellés tirés des constantes du code | `pupitre/pages/aide/aide.php` (`#statuts`) |
| Enrichir les fiches de concert avec l'IA, en masse, par cases à cocher | Cases dans la liste des concerts, bouton « Enrichir avec l'IA » : une recherche par concert coché, 8 au plus par envoi ; rien n'entre dans une fiche, les trouvailles se relisent sur chaque fiche ; puces « infos de l'IA à relire » et « recherche de l'IA en cours » | `pupitre/pages/agenda/liste.php`, `pupitre/tests/recette.py concerts_masse` |

Aucune migration. Détail : `pupitre/LISEZ-MOI.md`, « Évolutions du 05/12/2026 ».

## 3. Règle à retenir sur la presse

- **« À la une »** : alimente les citations qui tournent à l'**ouverture** du site (la citation principale de l'article).
- **« Sélectionné pour la page d'accueil »** + **« Rang sur l'accueil »** : règlent seulement les **vignettes de la section Presse**
  de l'accueil (le rang ne compte que si la case est cochée, du plus petit au plus grand). **« Largeur »** : 1, 2 ou 4 colonnes.
- **« Publié »** commande tout : un article dépublié ne paraît nulle part.
- La phrase de l'artiste (Blocs › Ouverture) a sa propre case ; décochée, elle ne paraît pas, quel que soit le texte saisi.

## 4. Reprendre sur un autre poste

1. `git clone https://github.com/bteillard-carrelCommunication/pierrebleuse.git` (ou `git pull`), branche `main`.
2. **PHP 8.4 en ligne de commande** et MySQL 8 (sur le poste d'origine : MAMP, `/Applications/MAMP/bin/php/php/bin/php`, MySQL
   sur 127.0.0.1:8889). Les commandes ci-dessous disent `php` : mettre le chemin du poste.
3. `pupitre/.env` n'est **pas** dans git : le créer à partir de `pupitre/.env.exemple` et demander les valeurs au pilote du projet.
4. Base de référence : `php pupitre/sql/restaurer.php mise-a-jour-base/pupitre-mise-a-jour-20261203.sql --oui`. Elle remplace 53
   tables, garde les comptes du poste d'arrivée, et laisse vides les 9 tables liées à un poste ou à des personnes (aperçus,
   dépôts, courriers, inscriptions à la lettre, tâches, journal, appels à l'IA). Elle contient les contenus (concerts, albums, presse, textes, pages
   légales) mais **aucun mot de passe ni clé**. Puis `php pupitre/sql/migrer.php --etat` : 22 migrations, aucune en attente.
   Pour la regénérer : `php pupitre/sql/mise-a-jour.php` ; sauvegarde complète (non versionnée) : `php pupitre/sql/sauvegarder.php`.
5. Les **paquets de déploiement** sont dans `../_deploy/pierre-bleuse/` (à côté du dépôt, **hors git**). Ils se refabriquent :
   `python3 outils/paquet/fabriquer-paquet.py --env qualif --mise-a-jour` (voir l'en-tête du script ; sans paquet de référence,
   donner `--reference <commit>` ou le dossier d'un paquet déposé). Il lit des adresses publiques du serveur, ne modifie rien.
   **Publier depuis Pupitre en local avant de fabriquer** : le paquet est une copie de l'arbre de travail.
6. Essais (sur une **copie de répétition**, jamais sur le vrai dossier) : voir `pupitre/tests/recette.py` (en-tête : parties et mode
   d'emploi), `interface.py`, `nouveautes.py`, `parcours.py`, `sources-lettre.py`, `pages-site.php`, `repli.php`, `equivalence.php`
   et, pour le site, `python3 outils/tests-site.py`. Procédure : copier le dépôt (sans `.git`, `pupitre/stockage/`, `pupitre/.env`)
   dans un dossier d'essai, créer une base « …repetition » clonée de la base locale, pointer un `.env` d'essai dessus
   (`APP_ENV=dev`), servir par `php -S 127.0.0.1:8799 -t <copie>`, puis `RACINE_ESSAI=<copie> SITE_URL=http://127.0.0.1:8799/ python3 pupitre/tests/<essai>.py`.
   Écueil : rejouer `interface.py` sans recloner la base échoue sur les données laissées par l'essai précédent.
   Chrome headless ne produit pas de son : le partage musique ↔ vidéo se vérifie sur de vrais appareils.

## 5. Où en est la préproduction (production.carrel-communication.com/pierrebleuse/)

- **En ligne au 03/12/2026 (soir)** : le paquet `_deploy_pierre-bleuse_qualif_2026-12-03-1446` (Pupitre 1.4 avec les actions en
  masse de la presse et la case de la phrase d'ouverture), vérifié par l'empreinte de `js/sections.js` ; son outillage de
  déploiement est effacé (`deploiement.php` répond 404). Site publié en ligne en version `20261203e`.
- **Paquet prêt, non déposé : celui de la version 1.5**, fabriqué le 03/12 au soir (le plus récent dossier
  `_deploy_pierre-bleuse_qualif_2026-12-03-…` de `../_deploy/pierre-bleuse/`). Il porte les migrations 021 et 022. Après le dépôt :
  page de contrôle (« Mettre en place » si FTP refuse des fichiers), **passer les migrations dans Pupitre**, **publier depuis
  Pupitre en ligne**, puis effacer l'outillage. Marche à suivre complète : le `LISEZ-MOI.md` du paquet.
- Le service qui appelle `pupitre/cron.php?cle=…` toutes les cinq minutes n'est pas confirmé en place.

## 6. Ce qui reste, côté utilisateur ou à décider

**Après la version 1.5 (03/12 au soir)** :

- Passer la migration 021 en ligne (au prochain dépôt), puis publier.
- **Metricool en écriture : à essayer sur la marque de test** avant tout envoi réel. Réglages › Metricool : mode « comptes de
  test », écriture « permise vers les comptes de test seulement ». Elle n'a tourné que contre un faux Metricool.
- Saisir les destinataires du point de l'équipe (Pilotage › Point de l'équipe), puis cocher l'envoi hebdomadaire.
- Saisir les tarifs de l'IA (Administration › Consommation de l'IA) si l'on veut un coût estimé.
- Question à l'infogéreur : le serveur frontal transmet-il l'adresse du visiteur (`X-Forwarded-For`) et faut-il s'y fier
  pour le blocage des tentatives de connexion ?
- Décider d'une politique de purge (sauvegardes, copies de publication, journal, appels à l'IA).

- Déposer le paquet `…1446`, publier en ligne, effacer l'outillage de déploiement.
- Lire dans Réglages › « Analyse des bandes-son » les versions de Python et ffmpeg du serveur ; si l'analyse d'une bande-son échoue
  (l'outil est écrit pour Python 3.9 et ffmpeg 8 ; un ffmpeg 4.x n'a pas le filtre `aspectralstats`), les donner pour corriger l'outil.
- Bloquants avant l'ouverture au public (relevés par le paquet) : 25 passages « à compléter » dans les pages légales, section Presse
  vide tant qu'aucun article publié n'est « sélectionné pour la page d'accueil », photos 992 px à remplacer par des HD, balise `noindex`
  à retirer le jour de l'ouverture. `www.pierrebleuse.com` sert encore l'ancien WordPress.
- Régler le service d'appel du cron (cron-job.org ou équivalent) et `MAILJET_LISTE_ID` si les inscrits doivent entrer dans Mailjet.
- Non éprouvé : le formulaire « ajouter un élément » des blocs visuels n'a pas été rejoué dans un vrai navigateur ; le son sur
  téléphones ; le contrôle des parutions Metricool (éprouvé seulement sur un faux Metricool, la base est en mode test).
- Question restée sans réponse : ce que contenait le champ « adresse externe » lors de l'ajout de vidéo qui a provoqué le message
  sur le type.
- Décision en suspens : versionner aussi une sauvegarde complète de la base (elle contient des empreintes de mots de passe et des
  adresses d'inscrits : non fait, volontairement).
