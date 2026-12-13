# 01 — Vue d'ensemble, technologies, versions

## 1. Ce que fait le système

Deux applications vivent dans le même dépôt et le même dossier d'hébergement.

| Application | Rôle | Où |
|---|---|---|
| **Le site public** | Site du chef d'orchestre Pierre Bleuse : ouverture animée (« la nuée »), agenda, biographie, discographie, parcours, presse, téléchargements, contacts, lettre d'information. Six pages HTML statiques, en anglais et en français | racine du dépôt |
| **Pupitre** | Back-office : il administre tous les contenus du site, **écrit les fichiers du site** à la publication, et pilote la communication (réseaux sociaux, lettre, veille, presse, courrier) | `pupitre/` |

Le site ne lit **jamais** la base de données. Il lit des fichiers (`data/*.js`) que Pupitre écrit quand un pilote clique « Publier ».
C'est le principe central : **site statique, contenus générés**.

```
   Personnes (pilote, éditeur, artiste)
                 │  navigateur, session
                 ▼
        ┌──────────────────┐     lit / écrit     ┌──────────────┐
        │  Pupitre (PHP)   │ ───────────────────▶ │  MySQL 8     │
        │  pupitre/        │                      └──────────────┘
        └──────────────────┘
          │ « Publier » écrit data/*.js, les zones statiques des pages,
          │ css/reglages.css, assets/pupitre/*
          ▼
        ┌──────────────────┐   POST inscription à la lettre
        │  Site statique   │ ──────────────────────────────▶ pupitre/inscription.php
        │  *.html js/ css/ │
        └──────────────────┘
                 ▲ navigateur du visiteur

   Pupitre ──▶ API Anthropic (IA)      Pupitre ──▶ Mailjet (mails, liste de contacts)
   Pupitre ──▶ Metricool (lecture)     Pupitre ──▶ boîte IMAP (lecture)
   Pupitre ──▶ flux d'actualités, pages web (veille, import d'article)
   Service d'appel externe ──▶ pupitre/cron.php (tâches de fond, toutes les 5 minutes)
```

## 2. Architecture de Pupitre

Pupitre est écrit **sans framework, sans Composer, sans ORM**. Tout est dans le dépôt.

| Élément | Fichier | Rôle |
|---|---|---|
| Point d'entrée | `pupitre/index.php` | `index.php?page=…`. La constante `PAGES` associe chaque page à son fichier de `pages/` et au **droit** exigé. Connexion obligatoire, jeton anti-CSRF vérifié sur tout POST, redirection vers l'écran « Base » tant qu'une migration attend |
| Amorce | `pupitre/inclus/amorce.php` | Chargée par chaque point d'entrée : configuration, toutes les bibliothèques de `inclus/`, session, en-têtes de sécurité, gestion des erreurs, recalcul des alertes en fin de requête |
| Configuration | `pupitre/inclus/config.php` | `env()` lit `pupitre/.env`, constantes `RACINE`, `STOCKAGE`, `VERSION_PUPITRE` |
| Bibliothèques métier | `pupitre/inclus/*.php` | Une par domaine : `agenda`, `presse`, `medias`, `publication`, `communication`, `metricool`, `veille`, `lettre`, `ia`, `taches`, `alertes`… (59 fichiers, environ 14 400 lignes) |
| Écrans | `pupitre/pages/<domaine>/*.php` | Un fichier par écran : traite le POST en tête, puis affiche (53 fichiers, environ 9 100 lignes) |
| Gabarits | `pupitre/gabarits/` | `entete.php`, `pied.php`, `composants.php` (champs de formulaire, cartes, états vides) |
| Réponses JSON | `pupitre/ajax/*.php` | Ordre par glisser-déposer, préférences, recherche, suivi d'une tâche |
| Points d'entrée publics | `pupitre/inscription.php`, `apercu.php`, `depot.php`, `cron.php`, `connexion.php` | Voir le chapitre 02 |
| Tâches de fond | `pupitre/cron/taches.php`, `pupitre/cron.php` | Voir le chapitre 03 |
| Base | `pupitre/sql/` | Migrations, sauvegarde, restauration, installation |
| Données hors web | `pupitre/stockage/` | Médiathèque d'origine, journaux, sauvegardes, dépôts, analyses. **Jamais dans git**, interdit au web |
| Interface | `pupitre/ressources/` | `css/pupitre.css`, `js/pupitre.js`, polices, marque |

Le parcours d'une requête : `index.php` → `amorce.php` → contrôle de connexion et du droit → le fichier de `pages/` traite l'éventuel
POST (puis redirige) → `gabarits/entete.php` → affichage → `gabarits/pied.php`.

## 3. Architecture du site

| Fichier | Rôle |
|---|---|
| `index.html`, `concerts.html`, `presse.html`, `mentions-legales.html`, `confidentialite.html`, `credits.html` | Les six pages. Chacune porte en dur les textes de la langue par défaut, entre des repères que Pupitre réécrit |
| `diagnostic.html` | Sonde de compatibilité du navigateur, écrite en ES5. Pupitre ne la réécrit jamais |
| `js/contenu.js` | Langues, dictionnaire, traduction des éléments `data-t`, ancres |
| `js/sections.js` | Construit les sections à partir de `data/*.js` : visuels, disques, presse, parcours, contacts, citations, lettre |
| `js/agenda.js` | Agenda calculé (à venir, passé, regroupements) |
| `js/main.js` | Chef d'orchestre de la page : musique, relais musique / vidéo, défilement, gouverneur de cadence, mode allégé |
| `js/nuee.js`, `js/parametres.js`, `js/reglages.js` | Moteur de la nuée (WebGL2), ses paramètres, le panneau de réglage (chargé seulement avec `?debug`) |
| `js/musique.js`, `js/sync.js` | Lecture d'une piste d'analyse, horloge du titre |
| `js/animations.js`, `js/lumiere.js` | Registre des animations de blocs visuels, module « lumière » (WebGL 1) |
| `js/lib/` | GSAP et Lenis, servis par le site |
| `css/site.css`, `css/etourneaux.css`, `css/polices.css` | Feuilles du site |
| `css/reglages.css` | **Écrit par Pupitre** : couleur de fond, blocs masqués |
| `data/` | **Écrit par Pupitre** (sauf `data/cartes.js` et les analyses de bandes-son) |
| `assets/` | Images, polices, médias ; `assets/pupitre/` reçoit les médias copiés à la publication |

## 4. Technologies employées

### 4.1 Site public

| Technologie | Version | Usage |
|---|---|---|
| HTML5, CSS3 | — | Pages statiques ; 4 feuilles, environ 1 450 lignes |
| JavaScript | **ES2020 au plus**, sans framework, sans transpilation ni empaquetage | 11 modules, environ 8 000 lignes. Le niveau de syntaxe est contrôlé par `outils/syntaxe.sh` |
| WebGL2 | shaders `#version 300 es` | La nuée (particules calculées dans le shader) |
| WebGL 1 | — | Module « lumière » des blocs visuels |
| GSAP | 3.12.5 | Son horloge (« ticker ») seulement, aucun ScrollTrigger |
| Lenis | 1.1.14 | Défilement adouci (ordinateur seulement) |
| Polices | Inria Serif, Inter variable (woff2, licence OFL) | Servies par le site (`assets/polices/`) : aucune requête vers Google Fonts |
| Vidéo, audio | MP4 (H.264), AAC 128 kb/s | Blocs visuels, playlist, boucle de repli de la nuée |

Aucun CDN, aucun outil de mesure d'audience, aucun cookie posé par le site. Les préférences (langue, volumes, reprise de la musique)
sont dans `localStorage` et `sessionStorage`.

### 4.2 Pupitre

| Technologie | Version | Usage |
|---|---|---|
| PHP | **8.4** (8.3 accepté par la page de contrôle). Poste : 8.4.1 ; préproduction : 8.4.27 mesuré le 01/12/2026 | Tout Pupitre, sans framework ni dépendance |
| Extensions PHP | PDO MySQL, cURL, mbstring, fileinfo, DOM / libxml, JSON, OpenSSL | Base, appels HTTP, lecture de pages, types de fichiers |
| Extension PHP GD (depuis la 1.8, facultative) | avec le PNG ; à vérifier sur chaque serveur | Logos des médias : contrôle pixel par pixel du fichier rendu par l'IA, vue sur fond sombre, cadre. Sans elle : contrôle sur l'en-tête du PNG seulement, cadre déclaré par l'IA ; les logos fournis restent cadrés par `assets/presse/logos_media/cadres.json` |
| Imagick ou `rsvg-convert` (facultatif) | | Dessiner en PNG un logo vectoriel (SVG) trouvé sur le site d'un média, avant de le confier à l'IA |
| Compte Anthropic : outil « exécution de code » et API des fichiers (depuis la 1.8) | hors bêta ; à autoriser dans la console si l'organisation les a fermés | Production du logo d'un média par l'IA (`inclus/ia_fichiers.php`) |
| MySQL | **8** (poste : 8.0.40 ; préproduction : 8.4). MariaDB est refusé par la page de contrôle | 64 tables InnoDB, `utf8mb4_unicode_ci`, aucune clé étrangère déclarée : les liens sont tenus par le code |
| Accès à la base | PDO, requêtes préparées non émulées | `pupitre/inclus/base.php` (`bd_ligne`, `bd_lignes`, `bd_valeur`, `bd_inserer`, `bd_modifier`, `bd_transaction`) |
| JavaScript de l'interface | ES courant, sans framework | `pupitre/ressources/js/pupitre.js` : comportements déclarés par attributs `data-*` |
| CSS de l'interface | maison | `pupitre/ressources/css/pupitre.css`, charte marine / lin / mandarine, polices Outfit et Manrope locales |
| Serveur web | Apache (fichiers `.htaccess`), derrière nginx en préproduction | Les protections de dossiers sont en `.htaccess` : voir le chapitre 06 pour un serveur nginx seul |

### 4.3 Outils de développement et d'exploitation

| Outil | Version | Usage |
|---|---|---|
| Python 3 | bibliothèque standard seule ; 3.9 au moins pour l'analyse des bandes-son | `outils/` (paquets de déploiement, essais du site, boucle vidéo), `pupitre/tests/*.py`, `pupitre/outils/analyse-bande-son.py` |
| ffmpeg, ffprobe | **8** (un ffmpeg 4.x n'a pas le filtre `aspectralstats`) | Analyse des bandes-son, fabrication de la boucle vidéo |
| Chrome sans tête | protocole CDP, piloté par `outils/cdp.py` | Essais d'interface de Pupitre et du site |
| JavaScriptCore | — | Contrôle de syntaxe ES2020 (`outils/syntaxe.sh`) |
| Git, GitHub | branche `main` seule | Dépôt `bteillard-carrelCommunication/pierrebleuse` |
| FTP / SFTP (FileZilla) | — | Dépôt des paquets sur le serveur |
| MAMP | — | Poste de développement d'origine (Apache 8888, MySQL 8889) |

### 4.4 Services externes

| Service | Usage | Chapitre |
|---|---|---|
| API Anthropic (Claude) | Lecture de documents, traduction, rédaction de propositions, recherche sur le web | 02 et 05 |
| Mailjet | Envoi des mails, suivi de leur devenir, liste de contacts de la lettre | 02 |
| Metricool | Lecture des publications parues et des mesures des comptes, contrôle des parutions ; programmation d'une publication si l'écriture est ouverte | 02 et 03 |
| Boîte IMAP de l'expéditeur | Lecture des retours de mails | 02 |
| Google Actualités (flux RSS) | Veille de presse | 02 |
| YouTube (`youtube-nocookie.com`) | Vidéos intégrées, après accord du visiteur | 02 |
| Service d'appel d'adresses (cron-job.org ou équivalent) | Déclenche les tâches de fond | 02 |

## 5. Arborescence du dépôt

```
pierreBleuse/
├── index.html, concerts.html, presse.html, mentions-legales.html, confidentialite.html, credits.html
├── diagnostic.html              sonde de compatibilité (jamais réécrite par Pupitre)
├── css/  js/  js/lib/  assets/  le site
├── data/                        écrit par Pupitre à la publication
├── pupitre/                     le back-office
│   ├── index.php, connexion.php, inscription.php, apercu.php, depot.php, cron.php, media.php…
│   ├── inclus/                  bibliothèques métier ; inclus/site/ (export, repli) ; inclus/consignes/ (consignes de l'IA)
│   ├── pages/  gabarits/  ajax/  ressources/
│   ├── cron/taches.php          tâches de fond en ligne de commande
│   ├── outils/                  analyse-bande-son.py (interdit au web)
│   ├── sql/                     migrations/, migrer.php, sauvegarder.php, restaurer.php, mise-a-jour.php, installer-serveur.php
│   ├── tests/                   essais automatiques (jamais déployés)
│   ├── stockage/                HORS GIT : medias/, journaux/, sauvegardes/, depots/, analyses/, imports/, publications/
│   ├── .env                     HORS GIT : secrets et réglages du poste
│   └── LISEZ-MOI.md             référence détaillée de Pupitre
├── outils/                      paquet/ (déploiement), tests-site.py, syntaxe.sh, cdp.py, nuee-boucle.py…
├── mise-a-jour-base/            export de la base pour un autre poste
├── docs/                        cahier des charges, rapports, cette documentation
├── _archives/                   phase des hypothèses (figée)
├── LISEZ-MOI.md                 référence détaillée du site
└── HANDOFF.md                   passation d'origine (octobre 2026, historique)
```

Volumes au 03/12/2026 : 723 fichiers suivis par git ; Pupitre environ 25 000 lignes de PHP ; le site environ 8 000 lignes de
JavaScript ; les essais environ 4 900 lignes.

## 6. Tableau des versions

Les versions sont celles de Pupitre (`VERSION_PUPITRE`, `pupitre/inclus/config.php`). Le site n'a pas de numéro propre : il porte la
**version de publication** `?v=AAAAMMJJx` posée par Pupitre. Le détail ligne à ligne est dans Pupitre, écran « Nouveautés ».

| Version | Date | Titre | Ce que la version inclut | Migrations | Commits |
|---|---|---|---|---|---|
| **1.0** | 18/11/2026 | Première mise en préproduction | Agenda (concerts, représentations, statuts, embargo), import de l'extrait de l'agence ; annuaire, parcours, orchestres dirigés, carte du monde ; contenus du site (textes, blocs visuels, discographie, presse, playlist, téléchargements, contacts) ; médiathèque ; publication vers le site ; tableau de bord, alertes, vue de l'artiste ; comptes, rôles, journal, sauvegardes | 001 à 009 | avant `12d41aa` |
| **1.1** | 30/11/2026 | Nouvelle interface, pilotage de la communication | Menu par sections, tableau de bord à disposer soi-même, recherche, centre de notifications ; l'anglais devient la langue de rédaction, écran « Traductions » ; règles de préparation, publication sur plusieurs réseaux, modèles de publication et de lettre ; contrôle des parutions et résultats par Metricool ; informations trouvées par l'IA ; import d'une revue de presse, composition de l'accueil ; veille, courrier, zones de dépôt ; aperçus avant publication avec procès-verbal ; mode d'emploi ; tâches de fond par adresse web. Corrections : session derrière le serveur frontal, compte compatible MySQL 8.4 | 010 à 017 | `12d41aa`, `e7e09b5`, `dc9eeda` |
| **1.2** | 01/12/2026 | Veille élargie, lettre reliée, site plus robuste | Sources suivies de la veille (flux, page, adresse annoncée) ; formulaire de la lettre relié à Pupitre et à la liste Mailjet, écran « Inscriptions » ; fiche d'un concert qui se déplie ; musique au premier geste ; version allégée et vidéo de repli de la nuée ; polices et bibliothèques servies par le site ; page de diagnostic. Corrections : anciens Safari | 018 | `dc9eeda`, `fedef1c` |
| **1.3** | 02/12/2026 | Retours de recette et du client | Actions en masse (tableau de bord, veille), listes qui se filtrent sans recharger, collection de presse triable ; galerie de vidéos, commandes propres aux vidéos ; citations de presse tournantes en ouverture ; inscription directe à la lettre ; écran « Nouveautés ». Corrections : la page ne défile plus toute seule, panneaux « En savoir plus » dans la page, vidéos entières sur téléphone, fichiers publiés de nouveau remplaçables par un dépôt | 019 | `13ddc25` |
| **1.4** | 02/12/2026, complétée le 03/12 | Retour de préproduction | Pages légales rédigées dans Pupitre ; réglettes de volume (musique, vidéos) ; outils du pied de page seulement avec `?debug` ; crédits ; **actions en masse sur la presse** ; **case « Montrer la phrase de l'artiste en ouverture »**. Corrections : analyse des bandes-son possible en ligne (l'outil voyage avec Pupitre), médias par adresse (liste « Type », refus expliqués) | 020 | `3e8e37c`, `b92b657`, `a89d877`, `8d60093` |
| **1.5** | 03/12/2026 | Retours de qualification, Metricool, suivi de l'IA | Site : « Click to start » centré quand la lecture automatique est refusée, niveaux de départ à 40 %, citations de l'ouverture et ordre des listes de la carte sur téléphone. Point de l'équipe (mail interne programmé). Metricool : programmation depuis la fiche d'une action (arrêtée par défaut), écran « Comptes sociaux », résultats par publication. Mailjet : envoi d'une lettre à une liste (arrêté par défaut), règle `si-vide` des modèles. Ton d'un article par l'IA (veille, presse). Concerts : duplication, prochains concerts d'abord. Consommation de l'IA (pilotes). Corrections : journal sans empreinte de mot de passe, export sans journal | 021, 022 | à venir |
| **1.6** | 05/12/2026 | Statuts expliqués, concerts enrichis en masse | Mode d'emploi : chapitre « Les statuts et ce qu'ils veulent dire » (un tableau par objet, libellés tirés des constantes du code) ; Concerts : cases à cocher et « Enrichir avec l'IA » (une tâche `objet_infos` par concert coché, huit au plus par envoi, propositions à relire sur chaque fiche, puces dans la liste) ; aucune migration |
| **1.7** | 07/12/2026 | Rôle « agent », validation des concerts, espaces médias, périodes d'activité | Quatrième rôle `agent` (menu à quatre entrées, tableau de bord propre, restrictions côté serveur) ; statut de publication des concerts (`a_valider`, `publie`, `embargo`, `non_publie`) avec publication programmée faite par les travaux réguliers, carte « Publication », gestes en masse, filtre ; vue « Espaces médias » (génération un par un ou en masse, lien, mail de transmission) ; périodes d'activité artistique (table `periodes`, concerts rattachés) publiées dans l'agenda du site comme des plages, sans changer les animations | 023 | à venir |
| **1.8** | 12/12/2026 | Logos des médias, son du site, lecteur, téléchargements, mentions légales | Logo d'un média produit par l'IA (exécution de code + API des fichiers, `inclus/ia_fichiers.php`, `inclus/logos.php`), proposé puis validé sur la fiche ; un geste ouvre tous les sons du site ; `{{date}}` dans les pages légales ; téléchargements servis par la médiathèque ; migrations 024 et 025. |
| **1.9** | 13/12/2026 | Concerts : un seul statut ; mails à la charte du site ; statistiques du site ; extrait de l'agence, menu | `concerts.publication` vaut pour toutes les dates ; une date s'affiche ou se masque (`representations.masquee`, `date_afficher()`) ; `representations.statut` devient un rouage interne tenu par `concert_dates_accorder()` ; liste, fiche et tableaux de bord alignés ; migration 026 (reprise sans effet sur le site). ; **mails** : gabarit commun à la charte du site (`mail_gabarit()`), textes saisis et gardés (`inclus/mails_textes.php`, page `mails`, réglage `mails_textes`) ; extrait de l'agence : lignes à trancher en tête, avec leurs cases ; menu latéral qui garde sa position ; **statistiques du site** : lecture de Google Analytics 4 par compte de service (`inclus/analytics.php`, page `statistiques`, `GA_PROPRIETE`, `GA_CLE`), sans traceur posé par Pupitre ; **mode test des mails** (`mails_mode`, « [test] » dans l'objet, liste de test, `lettre_inscrits.mailjet_liste`, migration 027) et « #test » dans les publications envoyées aux comptes de test |

### Les 26 migrations

| N° | Objet |
|---|---|
| 001 | Langues, traductions, libellés de l'interface du site |
| 002 | Blocs du site et leur visibilité |
| 003 | Médias : adresses externes, titres, usages |
| 004 | Playlist détaillée, blocs visuels |
| 005 | Concerts : publication, description, orchestres ; carte du monde |
| 006 | Revue de presse : types, citations, relations, mise en avant |
| 007 | Discographie détaillée, distinctions, fonctions, collaborations |
| 008 | Import : annulation annoncée par le document |
| 009 | Anglais par défaut, téléchargements |
| 010 | Pilotage de la communication ; niveaux des alertes |
| 011 | L'anglais devient la langue de rédaction (colonnes `_en`) |
| 012 | Aperçus à valider, zones de dépôt, publications des réseaux, veille, courrier, tableau de bord |
| 013 | Règles de préparation ; texte proposé par l'IA |
| 014 | Publication sur plusieurs réseaux en une fois |
| 015 | Contrôle automatique des parutions |
| 016 | Propositions de l'IA pour les concerts et les albums |
| 017 | Modèles de publication et de lettre |
| 018 | Sources suivies de la veille, inscriptions à la lettre |
| 019 | Inscriptions directes à la lettre, libellés des vidéos et des citations |
| 020 | Pages légales rédigées dans Pupitre, réglettes de volume |
| 021 | Recherches de l'IA par appel, journal nettoyé, envoi à Metricool et mesures des comptes, ton des articles, libellé « Click to start » |
| 022 | Envoi d'une lettre par Mailjet depuis Pupitre |
| 023 | Rôle « agent » (`comptes.role` élargi) ; `concerts.publication` et `publier_le` (`publie` tenu en miroir, reprise : publié → `publie`, dépublié → `non_publie`) ; tables `periodes`, `periodes_concerts` ; neuf libellés `agenda.periode.*` |
| 024 | Libellé `lecteur.autre` ; logo provisoire et fichiers de `assets/downloads/` inscrits dans la médiathèque (`medias.chemin_site`) ; mentions légales (directeur de la publication, `{{date}}`) |
| 025 | Logos des médias : `medias.cadre`, `medias.origine` ; logos de `assets/presse/logos_media/` inscrits et rattachés ; capital et siège retirés des mentions légales |
| 026 | Un seul statut par concert : `representations.masquee` ; reprise de l'existant sans effet sur le site |

Les deux évolutions du 03/12/2026 (actions en masse, case de la phrase) n'ont pas demandé de migration : la case est un réglage
(`citation_phrase`), créé à la première écriture.

## 7. Modèle de données, par domaine

65 tables (avec `comptes_sociaux_mesures`, migration 021). Aucune clé étrangère n'est déclarée : la cohérence est tenue par le code. Référence de structure :
`pupitre/sql/installation/2-structure.sql`, réécrit par `php pupitre/sql/structure.php`.

| Domaine | Tables |
|---|---|
| Socle | `reglages`, `comptes`, `liens_connexion`, `tentatives_connexion`, `journal`, `taches`, `appels_ia`, `alertes`, `migrations` |
| Langues | `langues`, `traductions` |
| Médiathèque | `medias`, `medias_usages` (emploi d'un média par un objet) ; `visuels` (ancienne table, plus employée) |
| Annuaire | `annuaire` (référentiel unique, 11 catégories), `annuaire_comptes`, `annuaire_contacts` |
| Agenda et import | `maisons`, `concerts`, `representations` (les dates : elles portent le statut), `programme`, `participants`, `participants_fiches`, `concerts_orchestres`, `notes_artiste`, `imports`, `import_lignes`, `propositions_ia` |
| Contenus du site | `textes`, `libelles`, `blocs`, `pages_textes`, `parcours_lignes`, `parcours_orchestres`, `fonctions`, `collaborations`, `disques`, `disques_liens`, `distinctions`, `articles`, `articles_citations`, `articles_concerts`, `articles_disques`, `musiques`, `telechargements`, `contacts_groupes`, `contacts_personnes`, `reseaux` |
| Publication | `publications`, `apercus`, `apercus_validations` |
| Communication | `communications`, `communications_concerts`, `regles_occurrences`, `modeles_publication`, `modeles_lettre`, `posts_sociaux`, `courriers`, `depots`, `depots_fichiers`, `lettre_inscrits`, `lettre_tentatives`, `veille`, `veille_sources`, `comptes_sociaux_mesures` |

Trois principes de modélisation à connaître :

- **Texte de référence et traductions.** Le texte de référence d'un champ traduisible est dans une colonne `<champ>_en` de la table
  de l'objet. Toutes les autres langues sont dans la table `traductions` (objet, identifiant, champ, langue, texte, statut). Ajouter
  une langue ne demande aucune colonne.
- **Un média, plusieurs emplois.** Un fichier est une ligne de `medias` ; chaque emploi (bloc visuel, album, article, publication)
  est une ligne de `medias_usages`.
- **Les réglages sont en base**, pas dans `.env` : table `reglages` (clé, valeur). `.env` ne porte que les secrets et ce qui dépend
  du serveur.
