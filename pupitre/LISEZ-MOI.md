# Pupitre · LISEZ-MOI

Pupitre pilote la communication d'un artiste et administre son site. L'interface affiche
« Pupitre » et, en sous-titre, le nom lu dans les réglages. L'agence pilote, l'artiste consulte.

Du PHP 8 et du MySQL, avec du HTML, du CSS et du JS écrits à la main. Ni framework, ni Composer,
ni npm. Une installation sert un artiste. L'intervention du 27/11/2026 (cahier des charges :
`docs/cahier-des-charges-pupitre.md`) a réorganisé Pupitre en blocs et en collections, l'a rendu
multilingue et a étendu son usage de l'IA. La refonte de l'interface qui a suivi, le même jour, lui a
donné un design system, un nouveau menu (Site internet, Carrière, Pilotage de la communication), un
tableau de bord, un centre de notifications et les écrans du pilotage de la communication.
L'intervention du 28/11/2026 (version 1.1) a fait de l'anglais la langue de rédaction, donné à
Pupitre sa charte graphique, et ajouté les aperçus à valider, les zones de dépôt des concerts, les
résultats des publications (Metricool), la veille et le courrier : la section « Évolutions du
28/11/2026 » les décrit. Celle du 29/11/2026 sépare Concerts et Albums, fait chercher à l'IA les
infos d'un concert ou d'un album, prépare les publications à partir de modèles (avec leur visuel
généré), charge les mises en page des lettres et contrôle seule la parution des publications sur
Metricool. Celle du 07/12/2026 (version 1.7, migration 023) ajoute le rôle « agent », le statut de
publication des concerts (à valider, publié, sous embargo avec publication programmée, non publié), la
vue « Espaces médias » et les périodes d'activité artistique, qui s'inscrivent dans l'agenda du site :
la section « Évolutions du 07/12/2026 » les décrit. Ce document décrit l'état qui en résulte.

Quatre règles tiennent tout le reste :

- **Le site est statique et le reste.** Il lit ses contenus dans les fichiers de `data/`. Pupitre
  est la source de ces contenus : à chaque publication, il écrit ces fichiers et le HTML de repli
  des pages. Le site n'interroge jamais Pupitre et n'accède jamais à la base. Aucun fichier PHP
  hors de `pupitre/`.
- **Le site ne reçoit que ce qui est publié.** Une date connue, sous embargo ou annulée, un
  concert, un album, un article ou une ressource dépubliés, un média dont les droits ne sont pas
  confirmés, une traduction proposée par l'IA et pas encore validée : rien de cela ne sort dans un
  fichier du site.
- **L'IA propose, une personne valide.** Rien n'entre dans l'agenda, dans la revue de presse, sur
  la carte ou dans une traduction publiée sans validation.
- **Aucun script ne se saisit dans Pupitre.** Une animation est un module du site, choisi dans un
  registre.

## Sommaire des procédures

- [Composer un écran avec le design system](#composer-un-écran)
- [Ajouter une entrée au menu](#ajouter-une-entrée-au-menu)
- [Ajouter une langue](#ajouter-une-langue)
- [Administrer les blocs visuels](#administrer-les-blocs-visuels)
- [Ajouter un module d'animation](#ajouter-un-module-danimation)
- [Configurer l'API Anthropic](#configurer-lapi-anthropic)
- [Sauvegarder et restaurer les données](#sauvegarder-et-restaurer-les-données)
- [Avant la mise en production](#avant-la-mise-en-production)

## Installer en local (MAMP)

1. **Variables d'environnement.** Copier `pupitre/.env.exemple` en `pupitre/.env` et le remplir
   (tableau plus bas). `.env` n'est jamais commité.
2. **Base.** Créer une base `utf8mb4` et un utilisateur qui n'a de droits que sur elle, puis
   reporter leurs noms dans `.env`.
3. **Données.** Restaurer une sauvegarde de la base de référence, puis vérifier les migrations :

   ```
   /Applications/MAMP/bin/php/php8.3.14/bin/php pupitre/sql/restaurer.php <fichier.sql> --oui
   /Applications/MAMP/bin/php/php8.3.14/bin/php pupitre/sql/migrer.php --etat
   ```

   Le détail est dans `sql/installation/LISEZ-MOI.md`. `sql/depart.php` (reprise depuis les
   fichiers d'un site d'avant l'intervention) ne sert plus qu'à ce cas : il refuse de tourner sur
   un site déjà géré par blocs.
4. **Ouvrir** `http://localhost:8888/pierrebleuse/pupitre/`. Compte pilote absent ou mot de passe
   perdu : `php pupitre/sql/depart.php --pilote` donne un lien valable quinze minutes.

`php` n'est pas dans le PATH du poste : appeler celui de MAMP par son chemin complet.

### Variables d'environnement

| Variable | Rôle |
|---|---|
| `APP_URL` | adresse de Pupitre, sans barre finale. Sert aux liens envoyés par mail et à la ligne de commande |
| `APP_ENV` | `dev` (le détail des erreurs s'affiche) ou `prod` |
| `BD_HOTE`, `BD_PORT`, `BD_NOM`, `BD_UTILISATEUR`, `BD_MOT_DE_PASSE` | la base. Avec MAMP : `127.0.0.1`, port `8889` |
| `ARTISTE_NOM` | nom de l'artiste, pour la reprise. Vide : lu sur le logo de la page d'accueil du site |
| `PILOTE_EMAIL`, `PILOTE_NOM` | compte pilote créé par la reprise |
| `ANTHROPIC_API_KEY` | clé de l'API d'Anthropic : import des concerts, lecture d'un article, traduction, géolocalisation. Sans elle, tout reste faisable à la main |
| `ANTHROPIC_MODELE` | modèle. Vide : `claude-opus-5-5` |
| `ANTHROPIC_MODELE_RECHERCHE` | modèle des recherches sur le web (complément de l'annuaire, veille). Vide : le même. Ces recherches lisent beaucoup de pages : un modèle plus léger en réduit le coût |
| `METRICOOL_JETON`, `METRICOOL_UTILISATEUR` | jeton d'API et identifiant du compte Metricool (Metricool › Paramètres du compte › API). La marque se choisit dans les réglages de Pupitre. Servent aussi, depuis la 1.12, à l'écran « Statistiques du site » (fréquentation du site, toujours lue dans la marque des vrais comptes) |
| `CRON_CLE` | clé de l'adresse `pupitre/cron.php?cle=…`, qui fait un tour des tâches de fond depuis le web (serveur sans cron : service externe d'appel d'adresses, ou lancement à la main). Vide : l'adresse est fermée |
| `IMAP_HOTE`, `IMAP_PORT`, `IMAP_UTILISATEUR`, `IMAP_MOT_DE_PASSE`, `IMAP_DOSSIER` | boîte de l'expéditeur, lue pour suivre les retours des mails. Boîte OVH : `ssl0.ovh.net`, `993`, l'adresse complète, `INBOX` |
| `MAILJET_CLE`, `MAILJET_SECRET`, `MAIL_EXPEDITEUR`, `MAIL_EXPEDITEUR_NOM` | envoi des mails par Mailjet. Sans clé, les messages sont écrits dans `stockage/journaux/mails.log` |
| `PHP_CLI`, `PYTHON3`, `FFMPEG` | chemins complets des outils. Vides : cherchés sur le poste |

Aucune de ces valeurs ne sort dans un journal ni dans un message d'erreur.

### Sans Mailjet

Sur le poste local, le lien de connexion de l'artiste et le lien de choix du mot de passe sont
écrits dans `pupitre/stockage/journaux/mails.log` au lieu d'être envoyés. C'est là qu'on les lit.

## Sauvegarder et restaurer les données

Les contenus du site vivent dans la base de Pupitre ; les fichiers de `data/` n'en sont que la
copie publiée. Trois choses sont à sauvegarder : la base, `pupitre/stockage/` (médias déposés,
extraits importés, sauvegardes de publication) et `pupitre/.env`.

**Sauvegarder la base.** Écran « Base de données » (pilote), bouton « Sauvegarder la base maintenant », ou :

```
php pupitre/sql/sauvegarder.php [motif]
```

Le fichier est écrit dans `pupitre/stockage/sauvegardes/pupitre-AAAAMMJJ-HHMMSS-motif.sql`. C'est
du SQL ordinaire, écrit par PHP (aucun outil du serveur n'est requis), lisible par `mysql` ou par
phpMyAdmin. Il contient tout : contenus, traductions, comptes, journal. Une sauvegarde est faite
d'office avant chaque migration et avant chaque retrait de migration.

**Restaurer.** En ligne de commande seulement, parce que l'opération remplace toute la base :

```
php pupitre/sql/restaurer.php pupitre/stockage/sauvegardes/<fichier>.sql --oui
```

Sans `--oui`, la commande dit ce qu'elle ferait et s'arrête. Après une restauration, l'écran « Le
site » montre les écarts entre la base restaurée et le site : publier les efface.

**Revenir sur une publication** n'est pas une restauration : l'écran « Le site », « Revenir à la
publication précédente », remet les fichiers du site tels qu'ils étaient ; la base ne change pas.

**Sauvegarder `stockage/`.** Le dossier est hors git. Le copier avec la base : une sauvegarde de la
base seule ne contient pas les fichiers de la médiathèque.

### Migrations

La structure évolue par des migrations numérotées, dans `sql/migrations/NNN-nom.php`. Chacune rend
un titre, de quoi monter et de quoi redescendre, et reprend les données existantes sans rien perdre.

```
php pupitre/sql/migrer.php            passe les migrations en attente (sauvegarde d'abord)
php pupitre/sql/migrer.php --etat     dit où en est la base
php pupitre/sql/migrer.php --defaire  retire la dernière migration (sauvegarde d'abord)
php pupitre/sql/structure.php         réécrit sql/installation/2-structure.sql (référence)
php pupitre/sql/mise-a-jour.php       écrit mise-a-jour-base/pupitre-mise-a-jour-AAAAMMJJ.sql, pour la base d'un autre poste
```

Tant qu'une migration attend, Pupitre n'ouvre que l'écran « Base de données », où le pilote la
passe d'un bouton. Les migrations en place :

| Migration | Ce qu'elle apporte | Données reprises |
|---|---|---|
| 001 | langues, traductions, libellés de l'interface | les textes anglais des colonnes `_en`, 91 libellés du site |
| 002 | blocs du site et leur visibilité | 15 blocs, tous affichés |
| 003 | médias : adresses externes, titres, droits, usages | les usages existants |
| 004 | playlist détaillée, blocs visuels | les 4 visuels, réordonnés ; les 3 titres du lecteur |
| 005 | concerts : publication, description, orchestres ; carte du monde | 18 concerts publiés ; 24 lignes de la carte, « à confirmer » ; le Tokyo Symphony Orchestra replacé à Tokyo |
| 006 | revue de presse : types, citations, relations, mise en avant | 4 articles réels ; 8 exemples de maquette, marqués comme tels |
| 007 | discographie détaillée, distinctions, fonctions, collaborations | 4 albums, leurs liens ; 2 distinctions du disque Ligeti ; 3 fonctions ; 3 collaborations en brouillon |
| 008 | import des concerts : annulation annoncée | aucune |
| 009 | anglais par défaut, téléchargements, cadrage de « Restons en contact » | les 4 ressources, publiées |
| 010 | pilotage de la communication (actions, concerts associés), niveaux des alertes | aucune ; la place gardée `publications_reseaux`, vide, est retirée |
| 011 | l'anglais devient la langue de rédaction ; le français, une traduction | chaque texte : sa traduction anglaise validée devient le texte de référence, le français est gardé comme traduction validée ; les traductions anglaises seulement proposées attendent sur l'écran « Langues » |
| 012 | aperçus à valider, zones de dépôt, publications des réseaux, veille, courrier, mise en page du tableau de bord | aucune ; les trois rubriques d'album retirées étaient vides (gardées dans un réglage si elles ne l'étaient pas) |
| 013 | règles de préparation de la communication (`communications.regle`, `proposition`, table `regles_occurrences`) | aucune : colonnes et table ajoutées, vides |
| 014 | publication prévue sur plusieurs réseaux en une fois (`communications.lot`) | aucune : colonne ajoutée, vide |
| 015 | contrôle de la parution d'une publication (`communications.controle`, `controle_code`, `controle_message`, `controle_le`) | aucune : colonnes ajoutées, vides |
| 016 | propositions de l'IA pour les fiches de concerts et d'albums (table `propositions_ia`) | aucune : table vide |
| 017 | modèles de publication et de lettre (tables `modeles_publication`, `modeles_lettre` ; `communications.modele_id`, `periode`, `visuels_le`, `modele_lettre_id`, `zones`) | trois modèles de publication sans image de fond, une lettre de départ |
| 018 | sources suivies de la veille (`veille_sources`), inscriptions à la lettre (`lettre_inscrits` : jeton, statut, Mailjet ; `lettre_tentatives`), quinze libellés du site | aucune : tables ajoutées, vides |
| 019 | recette du 02/12/2026 : issue du mail de confirmation d'une inscription (`lettre_inscrits.mail_etat`, `mail_le`), libellés des vidéos, des citations et de la lettre, réglage `citations_duree` | aucune ; `lettre.merci` et `lettre.piege` ne sont réécrits que s'ils n'avaient pas été modifiés |
| 020 | retour de préproduction du 02/12/2026 : table `pages_textes` (mentions légales, confidentialité, crédits, un texte par langue, repris des pages du site ; textes de départ dans `sql/migrations/donnees/020-pages/`), libellés des réglettes de volume (`lecteur.volume`, `video.volume`) |
| 021 | suivi de la consommation de l'IA (`appels_ia.recherches`, index sur la date), nettoyage du journal (anciennes empreintes de mot de passe) | les lignes du journal concernées sont masquées |
| 022 | envoi d'une lettre par Mailjet depuis Pupitre (`communications.mailjet_brouillon`, `mailjet_liste`, `mailjet_etat`, `mailjet_le`) | aucune : colonnes ajoutées, vides |
| 023 | rôle « agent » (`comptes.role` élargi), statut de publication des concerts (`concerts.publication`, `publier_le` ; `publie` tenu en miroir), périodes d'activité (`periodes`, `periodes_concerts`), neuf libellés `agenda.periode.*` | chaque concert publié devient « publié », chaque concert dépublié « non publié » : rien ne change sur le site |
| 024 | libellé `lecteur.autre`, logo provisoire et fichiers de `assets/downloads/` inscrits dans la médiathèque (`medias.chemin_site`), mentions légales (directeur de la publication, `{{date}}`) | les passages « à compléter » des mentions légales sont remplacés s'ils sont encore écrits comme au départ |
| 025 | logos des médias : `medias.cadre` (la boîte du dessin), `medias.origine` (« logo_ia » : trouvé par la recherche automatique) ; les logos de `assets/presse/logos_media/` inscrits et rattachés | chaque média dont un fichier porte le nom reçoit son logo, sauf s'il en a déjà un ; le capital et le siège écrits par la première forme de la 024 sont retirés des mentions légales |
| 026 | un seul statut par concert : `representations.masquee` (la date ne sort pas sur le site) ; reprise sans effet sur le site (date sous embargo → masquée, concert « publié » sans date qui sorte → « à valider ») |

## Frise, Next concert, liens déposés (19/12/2026, version 1.14, migration 032)

- **Fiche d'un concert sur la frise** : « Next concert » et « In pictures » toujours montrés, une pastille
  Instagram et une Facebook chacun (`FRISE_PASTILLES`, `frise_pastille()`, `frise_pastilles_html()`).
  Couleur selon l'échéance de l'action la plus proche qui n'est pas faite (sans action : la date de la
  règle) : rouge en retard ou publication KO, orange le jour même et la veille, vert plein publié ou
  programmé, vert contour à deux jours et plus. Légende `FRISE_COULEURS`. Le pilote ouvre l'action d'un
  clic sur sa pastille ; l'agent la lit sans lien.
- **Concerts passés** : toujours sur la frise et ouvrables, grisés (`.frise-concert--passe`), en pleine
  couleur au survol, au focus et une fois choisis.
- **« Next concert » en double** : le parcours faisait une étape par lot de publications ; deux
  publications d'annonce pour un concert (la règle, plus une préparée à la main) en faisaient deux.
  Désormais une seule étape réunit toutes les annonces du concert (`frise_etape_lot()`), et deux actions
  sur un même réseau y sont signalées « en double », avec un lien vers chacune (`doublons`). Préparer
  l'annonce d'un concert qui en a déjà une rend celle qui existe (`concert_annonces()`,
  `communications_prevoir()` → quatrième valeur `true`) au lieu d'en créer une seconde.
- **Liens déposés** : la page de dépôt reçoit de zéro à plusieurs liens (`depots_liens`,
  `DEPOT_MAX_LIENS` par envoi, `DEPOT_MAX_LIENS_ZONE` par zone), avec ou sans fichiers : http ou https
  seulement (`depot_lien_normaliser()` ajoute `https://` s'il manque), jamais ouverts par Pupitre.
  Après une erreur, seuls les liens refusés reviennent dans leurs cases ; un lien déjà reçu n'est pas
  rangé deux fois. Pupitre les montre dans « Images des concerts » (carte « Liens laissés » : écarter,
  remettre, supprimer), les compte dans « Espaces médias », la frise et la notification de dépôt.
- **Migration 032** : crée `depots_liens` ; les zones des concerts À VENIR (première date non annulée à
  partir du jour de la migration) sont remises à zéro : sans fichier, supprimées (régénérées d'elles-mêmes
  sous `upload/`, invitation J-2) ; avec fichiers, gardées et rouvertes sous un nouveau jeton, invitation
  à refaire. Les zones des concerts passés ne bougent pas. La trace (`reglages.migration_032`) permet de
  tout défaire.
- Essais : `tests/frise.py` (pastilles, couleurs, grisé, doublon), `tests/nouveautes.py depot` (liens).

## Agenda de la communication (18/12/2026, version 1.13, sans migration)

Un écran, « Pilotage de la communication › Agenda de la communication » (`page=frise`, droit `agenda` :
pilote, éditeur, agent), et une carte en tête de la fiche du concert (`#parcours`). Maquette d'origine :
`docs/pupitre/maquettes/timeline-concerts.html`.

- **Niveau 1** : les concerts d'une saison (septembre à août ; albums exclus), une colonne chacun dans
  l'ordre des dates, la ligne « aujourd'hui », la bande de la saison avec le cadre de ce qui est visible ;
  au-dessus, deux lignes de lettres (mensuelles, trimestrielles), indépendantes des concerts : celles qui
  existent (canal `lettre`, genre lu sur `regle`, `modeles_lettre.nature` ou le titre) et celles que la
  règle « lettre » préparera. Filtres `voir=traiter|une`, saison `saison=2026`.
- **Niveau 2** : le parcours d'un concert, `frise_parcours()` : site (statut de publication), annonce
  (lots au modèle `annonce` ou de règle `annonce:` ; sinon l'échéance de la règle), zone de dépôt
  (`depots`, J-n), concert, In pictures (lots au modèle `retour`, autant qu'il y en a ; sinon l'échéance
  J+n), autres publications rattachées. États : `ETATS_FRISE`. Rien n'est stocké : tout est recalculé.
- **Gestes** : « Préparer / Ajouter un In pictures » poste vers `prevoir` avec `date` (nouveau paramètre
  de `communications_prevoir()`) ; « Déplacer la date » (`action=deplacer`, `frise_deplacer()`) change
  `prevue_le` de chaque réseau d'une publication, sauf ce qui est publié ou déjà envoyé à Metricool.
  Droit `communication` pour ces gestes ; l'agent lit sans geste.
- **Réglages** : `regles_communication` (JSON) gagne `depot.jours` (2) et `retour.jours` (3), sans
  migration (fusion avec `REGLES_DEFAUT`). L'invitation automatique de la zone de dépôt part J-2
  (`depots_inviter_avant()`, ex-`depots_inviter_veille()`).
- **Contact par défaut : les agents.** Sans contact communication à l'orchestre (`concerts.contact_com_email`
  vide), l'invitation va aux comptes actifs au rôle `agent` (`depot_agents()`, `depot_destinataires()`) :
  un mail par agent, à son nom, dans la langue choisie sur la fiche ; `depots.invite_a` garde les adresses.
  « Préparer le mail » (`depot_mailto()`) les met tous en destinataires. L'alerte « concert proche sans
  contact » ne sort plus que s'il n'y a aucun agent.
- Code : `inclus/frise.php`, `pages/communication/frise.php`, `ressources/js/frise.js` (défilement,
  boutons, clavier, cadre de la saison), section « Agenda de la communication » de `pupitre.css`.
  Essai : `tests/frise.py`.

## Logos des médias et son du site (12/12/2026, version 1.8, migration 025)

- **Le format d'un logo de média.** Un PNG de 800 × 450, le dessin en blanc sur fond transparent, centré, dans une zone utile
  de 760 × 340. Dix-neuf logos fournis sont dans `assets/presse/logos_media/`, chacun au nom de son média
  (`le-monde.png`, `the-new-york-times.png`).
- **Trois chemins vers la fiche d'un média** (`inclus/logos.php`, dont l'en-tête dit tout) : un fichier choisi dans la
  médiathèque (champ « Logo ») ; un fichier posé dans `assets/presse/logos_media/` au nom du média, que
  `logos_dossier_rattacher()` inscrit et rattache (la migration 025 l'appelle ; nom et fichier se reconnaissent à leurs
  lettres et chiffres seuls : « Colin's Column » ↔ `colins-column.png`) ; la **recherche automatique**.
- **La recherche automatique** (tâche de fond `logo_media`) : **c'est l'IA qui produit le fichier, pas Pupitre.** Elle part
  d'elle-même quand un article fait entrer un NOUVEAU média dans l'annuaire (formulaire d'article : premier article du
  média ; import de presse : `logos_demandes` au bilan), ou par le bouton « Chercher son logo » de la fiche. Elle suit la
  commande de l'équipe, reprise dans les consignes `logo-generation` : « retrouver le logo du média et le traiter pour le
  fournir au format 800 × 450 px en monochrome blanc, PNG transparent ; le fichier porte le nom du média, en minuscules,
  sans accent ni espace ». Dans l'ordre :
  (a) *retrouver* : Pupitre relève des images candidates (le logo de l'entrée Wikidata du média, P154, si son site officiel,
  P856, est celui de la fiche ; le logo déclaré dans les données structurées de son site et de son dernier article,
  JSON-LD ; les images « logo » de sa page ; son icône) et les télécharge (`logo_sources_reunir()`, quatre au plus) ; s'il
  n'en a aucune, l'IA cherche une image sur le web (consignes `logo-media`) ;
  (b) *traiter* : les images sont déposées dans l'API des fichiers d'Anthropic ; l'IA les voit, choisit celle qui est bien
  le logo du média, et produit elle-même le PNG par du code qu'elle écrit et lance dans son bac à sable (outil
  « exécution de code », `inclus/ia_fichiers.php`, `logo_ia_generer()`) ; ou n'en produit aucun et dit pourquoi ;
  (c) *contrôler* : Pupitre reprend le fichier et le contrôle sans le retoucher (`logo_controler()` : PNG, 800 × 450, fond
  transparent, dessin blanc, dans la zone utile, centré, pas un aplat), puis le MONTRE à l'IA sur le fond sombre du site
  (`logo_apercu()`) : elle le confirme, ou le corrige dans le même bac à sable. Trois échanges au plus ; un fichier qui
  ne passe pas le contrôle n'est jamais rangé. Si l'IA juge qu'aucune image ne convient, une recherche sur le web est
  tentée, puis un second essai.
  Le fichier rendu entre tel quel dans la médiathèque, sous le nom du média (`logo_nom_fichier()` : « Le Monde » →
  `le-monde.png`, publié dans `assets/pupitre/`). Tout ce qui a été déposé ou produit dans l'API est effacé à la fin.
  **Pourquoi Pupitre télécharge encore les images** : le bac à sable de l'IA n'a pas d'accès à Internet.
  **Sans clé d'IA, pas de recherche automatique** (bouton grisé, rien à l'entrée d'un nouveau média) : les logos se
  déposent à la main. Une image qui mène à un autre site est toujours écartée (le logo d'un autre).
- **Ce que cela coûte** (mesuré le 12/12/2026 sur deux médias, modèle `claude-opus-5-5`) : un logo produit = deux appels
  (production, vérification), 37 000 jetons en entrée et 2 100 en sortie, 73 secondes, soit environ 0,19 $ au tarif de ce
  jour (4 $ et 20 $ le million de jetons) ; un média sans logo trouvable = un appel de production et une recherche sur le
  web, 40 000 et 2 000 jetons, 65 secondes, environ 0,20 $. Le temps de bac à sable est facturé à part par Anthropic
  (1 550 heures offertes par mois et par organisation, 0,05 $ l'heure au-delà ; cinq minutes comptées par appel) : très
  en dessous du seuil pour une revue de presse. Chaque appel est au journal (`appels_ia`, Administration ›
  Consommation de l'IA), sous « logo d'un média (production) », « (vérification) », « (recherche) ».
- **L'IA propose, une personne valide.** Le logo produit entre dans la médiathèque avec `droits_valides = 0` et
  `origine = 'logo_ia'` ; sa provenance (l'image d'origine retenue) est écrite dans « droits ». Il est rattaché à la fiche,
  mais `media_publiable()` le retient : le site écrit le nom tant que quelqu'un n'a pas cliqué « Valider ce logo » (carte
  « Logo » de la fiche ; aussi « Refuser » et « Chercher de nouveau », qui remplace le logo proposé sous le même nom de
  fichier). Le tableau de bord liste les logos proposés dans « à valider ». Le PNG rendu par l'API porte une signature de
  provenance (Content Credentials, C2PA) qui dit qu'il sort d'un outil d'Anthropic : Pupitre la laisse.
- **Ce que le serveur doit avoir.** Une clé d'API d'Anthropic dont le compte autorise l'outil « exécution de code » et
  l'API des fichiers (éprouvé le 12/12 avec la clé du poste ; si un compte les refusait, la tâche le dirait). L'extension **GD** de PHP n'est plus indispensable à la recherche : elle
  sert au contrôle pixel par pixel du fichier rendu, à la vue sur fond sombre et au calcul du cadre d'un logo (**à
  vérifier sur chaque serveur** : `php -m | grep -i gd`). Sans GD : le contrôle se limite à l'en-tête du PNG, l'IA regarde
  l'aperçu qu'elle a produit elle-même, le cadre est celui qu'elle déclare (éprouvé le 12/12 sur la fausse API), et un
  logo déposé à la main s'affiche sans cadrage. Les logos fournis restent cadrés : leurs cadres sont relevés d'avance dans
  `assets/presse/logos_media/cadres.json` (`php pupitre/outils/logos-cadres.php` le refait quand un logo du dossier
  change ; `tests/logos.php` contrôle qu'il est à jour). Un logo vectoriel (SVG) est dessiné en PNG par Pupitre avant
  d'être confié à l'IA si le serveur a l'extension Imagick ou la commande `rsvg-convert` ; sinon il part tel quel, et
  l'IA l'écarte si son bac à sable ne sait pas le dessiner (Wikimedia Commons rend lui-même ses SVG en PNG : cette source
  n'en dépend pas). Un SVG venu du web n'est accepté que s'il ne contient qu'un dessin (`logo_svg_sur()`).
- **Sur le site.** `data/presse.js` porte `logoCadre` (la boîte du dessin dans le fichier : `medias.cadre`, calculé une fois
  par `logo_cadre()`). `js/sections.js` et `repli_presse()` écrivent alors `.article__logo--cadre` : la boîte est rognée
  par CSS, le logo s'aligne à gauche sur le texte et les logos ont un poids voisin, qu'ils soient larges ou ramassés
  (`css/site.css`).
- **Son : un geste vaut pour tous les sons** (`js/main.js`, `ouvrirSons()`). Un clic sur « Click to start » ou sur le
  bouton de lecture ouvre aussi le son des vidéos placées plus bas : à l'arrivée sur une vidéo, elle s'ouvre avec son son,
  et la musique se tait. Chrome et Firefox accordent le son à la page entière au premier geste ; Safari l'accorde vidéo par
  vidéo, d'où l'ouverture de chaque vidéo pendant le geste. Demander la musique (bouton de lecture, autre titre) efface le
  choix « vidéo muette » de la session.
- **Sur un serveur, déposer `assets/presse/logos_media/` (logos et `cadres.json`) AVANT de passer la migration 025** : elle
  ne rattache que les fichiers qu'elle trouve. Puis « Publier ».

Essais : `php pupitre/tests/logos.php` (41, sans base ni réseau : le contrôle du fichier rendu, les sources, les logos
fournis) ; `python3 pupitre/tests/recette.py logos` (28 : carte « Logo », tableau de bord, valider, refuser, ce qui sort
vers le site, puis la chaîne entière sur la fausse API de `tests/faux-services.py` : production, vérification, correction,
fichier hors format, tour mis en pause, aucune source, sans clé ; rien de payant) ; `python3 outils/tests-son.py` (le son, dans
Chrome ; la règle propre à Safari se vérifie à la main sur un vrai Safari et un vrai iPhone).

## Corrections du 11/12/2026 (version 1.8, migration 024)

Une liste de corrections du site, dont plusieurs passent par Pupitre.

- **Musique.** À chaque chargement de la page, le site repart du morceau d'ouverture, à son début : `js/main.js` ne note plus
  le titre ni la position en quittant la page (clé `pb-musique-reprise`, effacée si elle existe). Le choix « musique en pause »
  de la session (`pb-musique`) reste suivi.
- **« Play another track ».** Libellé `lecteur.autre` (migration 024, repli dans `js/contenu.js`), écrit dans le bouton de la
  liste des titres (`.ecoute__mot`) : sous la citation de l'ouverture, et dans la barre du haut à partir de 1440 px de large.
  Il se traduit sur l'écran Langues et dans le bloc « Ouverture » (`inclus/blocs.php`).
- **Citations de l'ouverture.** La phrase, puis l'auteur, le média et l'année, chacun sur sa ligne, à toutes les largeurs
  (`.citation__source span { display: block }`, plus de point médian).
- **Positions.** Toutes les lignes de la liste des fonctions ont le dessin de `.liste__une` (CSS seulement : la case « à la une »
  d'une fonction ne change plus rien à l'écran pour cette liste).
- **Logos de la revue de presse.** Le mécanisme existait (Annuaire › fiche d'un média › Logo → `logo` dans `data/presse.js`) ;
  le logo prend désormais la hauteur d'une ligne du nom qu'il remplace. `assets/presse/logo-provisoire.svg` est un logo
  provisoire, inscrit dans la médiathèque par la migration : à rattacher à un média en attendant son vrai logo (blanc,
  monochrome ; le site rend de toute façon en blanc tout ce qui est opaque, donc pas d'aplat de fond dans un logo). Sans logo,
  le nom reste écrit. `?logos=1` sur l'adresse du site montre le logo provisoire à la place de tous les noms sans logo : un
  outil de mise au point, qui ne change aucun contenu.
- **Téléchargements.** Les fichiers de `assets/downloads/` (biographie en anglais, photographies) sont inscrits dans la
  médiathèque là où ils sont (`medias.chemin_site`, rien n'est copié) et rattachés aux lignes `bio-en` et `photos`. Le champ
  « adresse » d'un téléchargement n'accepte qu'une adresse complète (https://…) : un fichier du site passe par la médiathèque.
  Le chemin d'un fichier du site est encodé segment par segment, à l'identique dans `js/sections.js` (`cheminFichier`) et dans
  `repli_telechargements()` : un nom avec une espace ou une parenthèse donne une adresse bien formée.
  **Sur un serveur, déposer `assets/downloads/` et `assets/presse/logo-provisoire.svg` AVANT de passer la migration 024** : elle
  n'inscrit que les fichiers qu'elle trouve.
- **Mentions légales.** La migration remplace, dans les deux langues et seulement s'ils sont encore écrits comme au départ, les
  passages « à compléter » : nom du directeur de la publication, « à confirmer avec l'éditeur » retiré. **Le capital et le
  siège de l'éditeur n'y figurent pas** (décision du 12/12/2026) : la 024 ne les écrit plus, et la 025 les retire d'une base
  où sa première forme les avait écrits.
- **`{{date}}` dans une page légale** : la date de la dernière publication du site, dans la langue du texte
  (`page_date_html()`, `inclus/pages_site.php`). `site_exports()` donne le jour de la version en place (`@maj`, lu dans le
  `?v=AAAAMMJJx` de `index.html`) : entre deux publications la page ne change pas, le site n'est pas « à publier » parce que le
  jour a changé. `publier()` remet ces dates au jour de la nouvelle version (`publication_dater()`).
- **Nouvel onglet.** Depuis l'accueil, « Tous les concerts », « Tous les articles » et tout lien vers `concerts.html` ou
  `presse.html` s'ouvrent dans un nouvel onglet (`liensSortants()` de `js/contenu.js`) ; les titres des fiches « À l'affiche »
  déplient toujours la fiche sur place ; entre ces deux pages, et pour revenir à l'accueil, on reste dans l'onglet.

Essais : `php pupitre/tests/pages-site.php` (40), `php pupitre/tests/repli.php`, `python3 outils/tests-site.py`.

## Évolutions du 07/12/2026 (version 1.7)

Cahier des charges : `docs/APPROCHE-TECHNIQUE-2026-12-07.md` (analyse de l'existant et approche retenue).

- **Rôle « agent »** (`inclus/droits.php`, `NAVIGATION_AGENT` dans `inclus/navigation.php`, `pages/agent.php`). Un menu à
  quatre entrées : Tableau de bord, Concerts (concerts et périodes d'activité), Espaces médias, Annuaire. Droits : `agent`,
  `aide`, `agenda`, `annuaire`, `depots`, rien d'autre ; `index.php` refuse les autres écrans (403), et les actions qui
  touchent à l'IA ou à la communication sur les écrans partagés sont gardées par `peut()`. Un agent se connecte par mot de
  passe (`role_par_mot_de_passe()`). Son tableau de bord : repères du point de l'équipe, prochains concerts, concerts et
  périodes à valider (validation en masse), embargos et publications programmées, espaces médias et concerts sans espace.
- **Publication des concerts** (`inclus/agenda.php` : `PUBLICATIONS`, `publication_changer()`, `concerts_publier_programmes()`).
  `concerts.publication` : `a_valider`, `publie`, `embargo`, `non_publie` ; `concerts.publier_le` : la publication programmée.
  La colonne `publie` reste, en miroir (`1` ⇔ `publie`) : tout ce qui lisait `publie = 1` continue de fonctionner, et le site ne
  reçoit que les concerts « publiés ». Un concert nouveau, importé ou dupliqué naît « à valider ». Depuis la 1.9, c'est LE statut, le seul que l'on
  règle : il vaut pour toutes les dates du concert ; une date peut seulement être masquée (`representations.masquee`,
  `date_afficher()`). `representations.statut` n'est plus qu'un rouage interne, tenu par `concert_dates_accorder()`. La publication programmée est faite par les travaux réguliers
  (`travaux_reguliers()`, tâche `programmees`) et signée « publication programmée » au journal. Carte « Publication »
  (`publication_carte()`, gabarits/composants.php) sur la fiche ; gestes en masse sur la liste ; filtre « Publication ».
- **Espaces médias** (`pages/agenda/espaces.php`, `depots_espaces()` et `depot_mail()` dans `inclus/depot.php`). La vue de tous
  les concerts et de leur zone de dépôt ; « Générer » (un par un ou en masse) passe par `depot_de_concert($id, true)`, qui rend
  la zone existante : jamais deux espaces. « Préparer le mail » est un `mailto:` construit avec le texte de l'invitation.
- **Périodes d'activité** (`inclus/periodes.php`, `pages/agenda/periodes.php`, `pages/agenda/periode.php`). Tables `periodes`
  (titre, type, début, fin, institution, lieu, ville, pays, description, visuel, publication, publier_le) et `periodes_concerts`.
  Exportées sous la clé `periodes` de `data/agenda.js` (seulement les publiées, avec les clés de leurs concerts publiés) ; le
  site les prépare (`preparerPeriode()`, `js/agenda.js`) et les dessine comme des plages dans l'agenda (accueil, page des
  concerts, repli sans script), sans toucher aux animations. Libellés `agenda.periode.*` (migration 023, repli dans `contenu.js`).
- **Tests** : `tests/recette.py publication agent espaces periodes` (117 contrôles), écrans ajoutés à `tests/parcours.py`,
  contrôle des périodes dans `outils/tests-site.py`.

## Tâches de fond et cron

Une table de tâches (`taches`), exécutée par `cron/taches.php` : lecture d'un extrait de l'agence,
lecture d'un article de presse, propositions de traduction, analyse d'une bande-son, relevé des
publications (Metricool), recherche des comptes d'une fiche par l'IA, recherche des infos d'un concert
ou d'un album (`objet_infos`), rédaction du texte d'une publication (`publication_redaction`),
collecte de la veille, relevé de la boîte aux lettres. À chaque passage, le même script contrôle la
parution des publications programmées (Metricool relié : voir « Évolutions du 29/11/2026 »), retire les aperçus expirés, envoie les
invitations à déposer des images (J-2, réglable ; à partir de neuf heures) et, toutes les demi-heures, relève la
boîte aux lettres si elle est reliée. Une fois par nuit, il recalcule les alertes, lance la collecte
de la veille et le relevé des publications, et efface les lectures d'articles de plus de deux
jours. Sur un poste sans cron, l'ouverture du tableau de bord fait le strict nécessaire (aperçus
expirés, invitations à déposer des images). Une requête web ne porte jamais un travail long (MAMP coupe à trente secondes).

```
0-59/5 * * * * /chemin/vers/php /chemin/vers/pupitre/cron/taches.php >/dev/null 2>&1
php pupitre/cron/taches.php --nuit     force le recalcul des alertes
```

Sur le poste local, pas besoin de cron : déposer un extrait ou demander une analyse démarre le
script en arrière-plan, et le bouton « Lancer maintenant » le relance.

**Serveur sans cron.** `pupitre/cron.php?cle=…` fait le même tour que `cron/taches.php` (`cron_tour()`,
dans `inclus/taches.php`) quand on l'appelle par le web avec la clé `CRON_CLE` du `.env` ; `&nuit=1` force
les travaux de nuit. Un service externe d'appel d'adresses (cron-job.org, EasyCron…) réglé toutes les cinq
minutes suffit ; ouvrir l'adresse dans un navigateur lance un tour à la main. La réponse est du texte, une
ligne par chose faite, que le journal du service garde. Une clé fausse répond 403 après une seconde
d'attente ; sans `CRON_CLE`, l'adresse répond 404. La clé passe en paramètre d'adresse, en champ POST ou en
en-tête `Authorization: Bearer`.

## Structure

```
pupitre/
  index.php              point d'entrée de toutes les pages : index.php?page=…
  connexion.php, deconnexion.php
  media.php              sert un fichier de la médiathèque à une personne connectée
  lettre-apercu.php      l'aperçu d'une lettre, isolé (sans script) : modèle de lettre ou lettre composée
  pages/                 un dossier par module : blocs, agenda, import, contenus (blocs visuels,
                         playlist, orchestres et carte, listes), discographie, parcours, presse,
                         langues, communication, annuaire, mediatheque, site, reglages, journal,
                         artiste ; tableau-de-bord.php, notifications.php, recherche.php
  ajax/                  tache.php (avancement d'une tâche de fond), recherche.php (barre du haut)
  inclus/                amorce, config, base, connexion, droits, journal, mail, reglages ;
                         navigation (menu, fil d'Ariane, recherche), icones (pictogrammes),
                         notifications ; langues (multilingue), blocs, visuels, animations
                         (registre), medias ; agenda, orchestres, discographie, parcours, presse,
                         annuaire, contenus, communication ; publication, taches, alertes,
                         sauvegarde, migrations ; regles (règles de préparation), modeles (modèles de
                         publication), modeles_lettre (modèles de lettre et leurs zones), metricool
                         (relevé des résultats, contrôle de la parution) ;
                         ia (l'appel), ia_services (lecture d'article, traduction, géolocalisation),
                         ia_recherche (comptes officiels), ia_objets (infos d'un concert ou d'un album), import
  inclus/site/           l'adaptateur du site : export.php (fichiers de data/), repli.php (HTML statique)
  inclus/consignes/      les consignes données à l'IA, une par service
  gabarits/              le cadre de page (entete.php, pied.php) et les composants (composants.php)
  cron/taches.php
  sql/migrations/        les migrations numérotées
  sql/migrer.php, sauvegarder.php, restaurer.php, structure.php
  sql/schema.sql         structure de la version 1, sur laquelle les migrations s'appliquent
  sql/installation/      création de la base, structure de référence, marche à suivre
  tests/                 contrôles et essais (voir « Vérifier »)
  stockage/              imports, médias déposés, sauvegardes (base, publications), analyses, journaux
  ressources/            css/pupitre.css (le design system), js/pupitre.js, polices/ (Poppins ; Inria Serif et Inter pour les visuels générés)
```

`inclus/`, `sql/`, `stockage/`, `cron/`, `tests/`, `gabarits/` et `pages/` sont interdits au web
par `.htaccess`. `stockage/` est hors git. Tout Pupitre porte `noindex`.

C'est dans `inclus/site/` que Pupitre connaît la forme du site. Si le site change de gabarit, ce
sont ces deux fichiers qu'on adapte.

## Interface et design system

L'interface suit la **charte graphique de Pupitre** (`ressources/charteGraphique/`, version 1.0) :
un fond clair et chaud (lin), une navigation marine, une seule couleur vive (mandarine) pour les
actions et les repères, Outfit pour les titres et Manrope pour tout le reste. Aplats, pas de
dégradé, pas d'ombre, coins très arrondis. Trois règles passent avant tout : jamais de texte blanc
sur mandarine (le texte y est marine) ; la mandarine sert aux actions et aux repères, jamais au
texte courant (un lien est cuivre) ; un seul bouton plein par zone. Elle tient en quatre fichiers,
sans bibliothèque :

| Fichier | Ce qu'il porte |
|---|---|
| `ressources/css/pupitre.css` | les jetons (variables CSS) et tous les composants |
| `gabarits/composants.php` | les fonctions qui écrivent un composant : champs, tuiles, indicateurs, états vides, logotype (`marque_logo()`, `marque_tete()`), pages hors connexion… |
| `inclus/icones.php` | les pictogrammes, en SVG dans la page : `icone('concerts')` |
| `ressources/js/pupitre.js` | les comportements, par attributs `data-` ; aucun script dans les pages |

`ressources/marque/` porte les logos, le symbole, les icônes et les logos des mails, recopiés du
pack de la charte ; le logotype ne se recompose jamais en texte. Le dossier de la charte lui-même
(`ressources/charteGraphique/`) n'est pas servi par le web. Les mails suivent la même charte
(`inclus/mail.php` : tableaux de 600 px, bandeau marine, bouton mandarine à texte marine).

« Administration › Bibliothèque d'interface » montre le tout sur pièces : règles, logotype,
couleurs, typographie, boutons, étiquettes, messages, champs, tuiles, tableaux, notifications,
pictogrammes, chacun avec son balisage. C'est la référence à ouvrir avant d'écrire un écran.

**Trois étages de jetons.** La palette, celle de la charte et elle seule (`--pp-marine`,
`--pp-mandarine`, `--pp-lin`…, avec quelques mélanges pour les surfaces et les traits) ; les rôles,
qui disent à quoi sert une valeur (`--primaire` est un fond, `--accent` un texte, `--surface`,
`--texte-doux`, `--trait`) ; les réglages propres à un composant (`--tuile-fond`). Un composant
passe toujours par un rôle. Deux écarts assumés à la lettre de la charte, pour l'accessibilité : le
bord d'un champ est plus soutenu que le « trait » (3:1 exigé), et les couleurs d'état sont celles
que la charte propose « à valider ».

**Rien ne vient d'ailleurs.** Les polices (Outfit et Manrope, licence OFL) sont dans
`ressources/polices/`, les pictogrammes (tracés de Lucide, licence ISC) sont recopiés dans
`inclus/icones.php` : aucune requête ne part vers un service tiers, et la politique de sécurité du
contenu reste `'self'`.

**Accessibilité.** Tenue au niveau AA des règles WCAG 2.2, et vérifiée par `tests/interface.py` :
contraste des textes (4,5:1), bord des champs perceptible (3:1), un nom accessible pour chaque
lien, bouton et champ, un seul titre de premier niveau, des cibles d'au moins 24 px, aucun
débordement à 320 px de large, le mouvement réduit respecté. Une couleur d'état ne dit jamais rien
seule : le mot la dit. Le menu se replie en tiroir sous 1024 px ; fermé, il sort du parcours au
clavier.

**Écrans étroits.** Les grilles passent sur une colonne, les indicateurs et les vignettes par deux
sur un téléphone. Un tableau à l'étroit défile dans son cadre (`defile`) plutôt que d'écraser ses
colonnes (`tableau--large` à partir de six colonnes). Les listes du quotidien, agenda, tableau de
bord éditorial, publications et lettres, ne défilent pas de côté : leur cadre porte `defile--pile`
(`defile--pile-large` pour l'agenda), et chaque ligne s'empile en fiche dès que le cadre n'a plus
la largeur des colonnes. C'est le cadre qui est mesuré (requête de conteneur), pas la fenêtre :
dans une fenêtre de 1280 px, l'agenda est en fiches menu ouvert, en tableau menu réduit (il est un
tableau à partir de 1332 px de fenêtre menu ouvert, de 1128 px menu réduit). Le balisage de ces tableaux porte les rôles ARIA (`table`, `row`, `cell`…), pour
qu'ils restent lus comme des tableaux. Un navigateur sans requêtes de conteneur garde le tableau,
qui défile.

### Composer un écran

1. Un titre : `<div class="titre"><h1>…</h1><span class="titre__suite">…</span><div class="titre__actions">…</div></div>`.
   Un seul bouton plein (`bouton bouton--plein`) : l'action principale.
2. Du contenu dans des cartes (`carte`), en une colonne ou en deux (`deux`). Une liste : un
   tableau (`tableau`, dans un `div.defile`) ou une liste (`items`, `liste-dates`).
3. Des champs par les fonctions de `gabarits/composants.php` (`champ`, `champ_bi`, `champ_choix`,
   `champ_texte`, `champ_case`) : le libellé, l'aide et l'identifiant unique sont posés pour vous.
4. Quand il n'y a rien à montrer : `etat_vide()`, qui dit pourquoi et quoi faire. Jamais une
   donnée d'exemple.
5. Aucune couleur en dur, aucun style propre à la page : un besoin que rien ne couvre s'ajoute à
   la feuille de style, puis à la bibliothèque d'interface.
6. Déclarer la page dans `index.php` (`PAGES`, avec son droit), puis au menu.

### Ajouter une entrée au menu

Le menu, le fil d'Ariane et la recherche des écrans se lisent dans `inclus/navigation.php`
(`NAVIGATION`). Une entrée : `[libellé, page, paramètres, droit, pages qui l'allument, pictogramme]`.
Les « pages qui l'allument » disent aussi où l'on est : `concert` allume « Concerts ». Une ligne
`['@' => 'Données']` pose un intertitre dans une section. Ajouter un pictogramme : copier
l'intérieur du `<svg>` de Lucide dans `ICONES`, sous un nom français.

Neuf entrées de premier niveau, dans cet ordre (réglé le 28/11/2026, Albums séparé de Concerts le 29/11/2026, Presse au premier niveau et Distinctions sous Albums le 02/12/2026) :

| Section du menu | Ce qu'elle réunit |
|---|---|
| Tableau de bord | l'accueil, le centre de notifications, la recherche |
| Pilotage de la communication | tableau de bord éditorial, Social Media, Newsletter, règles de préparation, modèles de publication, modèles de lettre, résultats des publications, veille, courrier, images des concerts |
| Concerts | les concerts, leurs dates et leurs statuts, l'import de l'extrait de l'agence (entrée sans sous-menu) |
| Albums | la discographie : liste et fiche d'un album, sa date de sortie ; les distinctions |
| Presse | la revue de presse : composition de l'accueil, collection des articles (entrée sans sous-menu) |
| Carrière | parcours, orchestres du monde, carte interactive, annuaire |
| Site internet | textes du site, blocs visuels ; données (playlist, téléchargements, contacts) ; mise en ligne (traductions, langues, apparence, aperçus et validations, publication) |
| Médiathèque | les fichiers, communs au site et à la communication |
| Administration | comptes, réglages, base de données, journal, bibliothèque d'interface |

Les **nouveautés** (`pages/aide/versions.php`, page `versions`) sont les notes de version, depuis la première
mise en préproduction : pour chaque version, ses évolutions et ses corrections, en phrases courtes. Le lien
« Nouveautés » est au pied du menu et dans le menu du compte : il faut être connecté. **À chaque livraison** :
ajouter la version en tête de `NOTES_DE_VERSION` et monter `VERSION_PUPITRE` (`inclus/config.php`).

Le **mode d'emploi** (`pages/aide/aide.php`, page `aide`) est la documentation fonctionnelle, à la
charte de Pupitre : quelle partie pour faire quoi, les gestes pas à pas, le réglage des règles. Il
s'ouvre depuis le pied du menu et le menu du compte, et s'imprime (ou s'enregistre en PDF) par son
bouton. À tenir à jour quand un écran change.

La section de la page affichée est ouverte ; celles que l'on ouvre à la main le restent d'une page
à l'autre, et le menu se réduit à ses pictogrammes (deux témoins de préférence, sans donnée
personnelle : `pupitre_menu`, `pupitre_lateral`). La vue de l'artiste est dans le menu du compte.

## Tableau de bord et notifications

Le **tableau de bord** est l'accueil : quatre tuiles (points de vigilance, actions à réaliser,
prochain concert, état du site), puis les prochains concerts, les actions à réaliser (ce qui
attend une validation, puis les alertes à traiter), les dernières actualisations du site
(publications, contenus modifiés), les points de vigilance, les prochaines échéances (fins
d'embargo, actions de communication datées), les dernières publications et des raccourcis. Tout
chiffre est lu dans la base ; un bloc sans donnée le dit.

Le **centre de notifications** (la cloche de la barre du haut, et l'écran « Notifications »)
réunit les alertes ouvertes et ce qui attend une validation, sur trois niveaux :

| Niveau | Sens | Exemples |
|---|---|---|
| Alerte prioritaire | une échéance est passée, ou quelque chose ne fonctionne pas | embargo levé, concert à moins de 21 jours dont la fiche est incomplète, publication dont la date est passée, tâche de fond interrompue, site introuvable |
| Action à traiter | demande une intervention, sans urgence | extrait de l'agence à valider, note de l'artiste, concerts annoncés sans communication, traductions à valider, écarts à publier |
| Information | à savoir, rien ne presse | contenu à actualiser, embargo qui se lève dans la semaine, extrait ancien |

Le compteur de la cloche ne compte que les deux premiers niveaux. Le niveau est posé au calcul de
l'alerte (`alertes_calculer()`, dernier argument de `$ajouter`) et rangé avec elle
(`alertes.niveau`). Une alerte se traite, se reporte d'une semaine ou s'ignore.

La **recherche** de la barre du haut (touche `/`) cherche parmi les écrans, les concerts, les
articles, les albums, l'annuaire et les actions de communication, selon les droits du compte.

## Pilotage de la communication

Cette partie centralise les actions de communication : tout s'y saisit à la main, ou se prépare
d'un geste à partir d'un concert (voir « Évolutions du 29/11/2026 »). Pupitre ne publie rien sur les
réseaux et n'envoie aucune lettre ; quand Metricool est relié, il le **lit** : résultats des
publications et contrôle de leur parution. Sans lui, une publication ne se connaît que par ce que
l'on y note.

Une **action** (table `communications`) est une publication sur un réseau ou une lettre : un canal
(Instagram, Facebook, YouTube, LinkedIn, autre réseau, lettre), un intitulé, un texte, un statut
(à préparer, programmée, publiée ou envoyée), une date prévue, une date réelle, l'adresse de la
publication, des notes internes, et les concerts qu'elle concerne (`communications_concerts` : une
action pour plusieurs concerts, un concert pour plusieurs actions).

| Écran | Ce qu'il montre |
|---|---|
| Tableau de bord éditorial | les indicateurs ; chaque concert à venir avec ses actions, et ceux pour lesquels rien n'est prévu ; le calendrier éditorial du mois (concerts, actions, fins d'embargo) |
| Social Media | les publications à préparer, programmées, publiées ; les comptes de l'artiste |
| Newsletter | les lettres à venir et envoyées ; l'état des inscriptions (le formulaire du site est inactif) |
| Fiche d'une action | sa saisie ; depuis « Prévoir », elle arrive rattachée au concert |

La fiche d'un concert liste sa communication, et le tableau de bord général en montre les
échéances et les dernières publications. Une règle vient de l'agenda : **on ne communique que sur
un concert annoncé par son organisateur**. Un concert « connu » ou « sous embargo » n'est pas
compté « sans communication » : il ne peut pas encore en avoir.

Deux alertes en découlent : les concerts annoncés dans les 30 jours sans aucune action
(`DELAI_COMMUNICATION`), et les actions à préparer dont la date tombe dans les 7 jours
(`DELAI_PREPARATION`), prioritaires quand la date est passée.

Pour la seconde phase, la table attend déjà une action venue d'une plateforme : `origine` (`main`
aujourd'hui) et `reference_externe` (son identifiant là-bas). La table `lettre_inscrits`, place
gardée depuis la version 1, attend les inscriptions.

### Règles de préparation (migration 013)

Écran « Règles de préparation » (`pages/communication/regles.php`, moteur `inclus/regles.php`). Une
règle **prépare** : elle crée, à sa date, une action « à préparer » déjà rattachée à ses concerts
(`origine = 'regle'`, colonne `regle` = clé de l'occurrence). Elle ne publie rien, n'envoie rien, et
ne revient jamais sur une action préparée : son texte, sa date, ses concerts se corrigent à la main
comme ceux d'une autre. Chaque occurrence n'est préparée qu'une fois (table `regles_occurrences`) :
une action supprimée n'est pas recréée.

| Règle | Ce qu'elle prépare | Clé de l'occurrence |
|---|---|---|
| Lettre du mois | à partir du 20 (réglable), la lettre du mois suivant, avec les concerts annoncés du mois ; date d'envoi prévue le 28 (réglable) ; une alerte « Lettre à préparer » la signale | `lettre-mois:AAAA-MM` |
| Édition trimestrielle | les mois choisis (janvier, avril, juillet, octobre par défaut), la lettre porte en plus les grandes dates des douze mois : les concerts « à la une » | `lettre-trimestre:AAAA-MM` |
| Annonce d'un concert | pour chaque concert annoncé, une publication par réseau choisi, datée N jours avant la première date (14 par défaut) ; une publication déjà prévue à la main pour le même concert sur le même réseau vaut l'annonce | `annonce:c<concert>:<canal>` |

Les règles ne sont **en service** qu'après un premier enregistrement de leurs réglages par le pilote
(réglage `regles_communication`) : d'ici là, l'écran montre ce qu'elles prépareraient, sans rien
créer (`regles_appliquer(null, true)`). Elles tournent ensuite à chaque passage du cron et, sans
cron, à l'ouverture du tableau de bord (`travaux_reguliers()`).

**Texte d'une publication proposé par l'IA** (`publication_rediger()`, consignes
`inclus/consignes/publication-reseau.md`). Le texte est rédigé en anglais d'après les fiches des
concerts associés (dates, lieu, programme, artistes, billetterie) et les comptes vérifiés de
l'annuaire. Il est rangé dans `communications.proposition` : posé dans le champ quand la publication
n'a pas encore de texte, repris à la demande sinon, ou écarté. Il est demandé d'office pour une
annonce préparée par la règle (option réglable) et pour une publication créée depuis « Prévoir »
sans texte ; le bouton « Rédiger avec l'IA » le redemande.

**Visuels d'une publication.** Ils se joignent par un fichier sur la fiche de la publication
(`medias_usages`, objet `communications`, rôle `visuel`, jamais publiés sur le site). La fiche
rappelle les formats attendus sur le réseau (`FORMATS_VISUEL`) et reconnaît celui du fichier.

**Lettre préparée.** Sa fiche porte la liste des concerts du mois (et, pour l'édition
trimestrielle, les grandes dates), en anglais, avec le lien de chaque concert vers le site, prête à
copier. La liste suit les concerts cochés sur la fiche : c'est là que l'on choisit les dates dont
on parle. La composition du mail, sa validation et son envoi par Mailjet ne sont pas faits : ils
attendent les gabarits des deux lettres.

### Publication sur plusieurs réseaux en une fois (migration 014)

« Nouvelle publication » (et « Prévoir », depuis un concert) propose les réseaux en cases à cocher.
Pupitre crée **une action par réseau coché** (`communications_creer()`), avec le même intitulé, le
même texte de départ, la même date et les mêmes concerts, et les relie par `communications.lot`
(l'identifiant de la première). Chaque réseau garde sa fiche, son texte, son statut et ses visuels :
c'est ce que demandent le suivi par réseau et le rapprochement avec Metricool.

- **Onglets.** La fiche d'une action montre les réseaux de sa publication (`communication_lot()`),
  permet d'en ajouter un (`communication_ajouter_reseau()` : il reprend intitulé, texte, date, concerts
  et visuels) et de demander à l'IA le texte de chaque réseau. Le réseau d'une action reliée ne se
  change plus : on en ajoute, on en supprime. Restée sur un seul réseau, elle redevient une action
  seule. La case « Reporter… » reporte la date prévue et les concerts sur les autres réseaux
  (`communication_reporter()`).
- **Texte de départ.** Le texte écrit une fois vaut pour tous les réseaux. L'IA l'adapte à chacun, en
  anglais (`publication_rediger()` : texte de départ, puis fiches des concerts ; sans concert, elle
  s'en tient au texte de départ). Chaque texte arrive en proposition sur la fiche de son réseau.
- **Visuels importés.** Un ou plusieurs fichiers à la fois, à la création ou depuis la fiche. Chacun
  va aux réseaux dont il tient un format attendu, à 3 % près (`visuels_repartir()`, `FORMATS_VISUEL`) ;
  s'il n'en tient aucun, il va à tous, signalé « hors des formats attendus ».
- **Visuels générés d'après le gabarit.** Sur la fiche, « Générer les visuels d'après le gabarit »
  dessine l'annonce à chaque format attendu (`formats_attendus()`), dans le navigateur (canvas,
  `data-gabarit` dans `pupitre.js`) : couleur de fond du site, photographie de la médiathèque au
  choix (assombrie vers le bas), logo blanc du site (`gabarit_logo()` : `assets/img/logo-*-blanc.png`),
  date, titre, mention et lieu tirés de la fiche du concert (`gabarit_textes()`) et corrigeables, dans
  les polices du site (Inria Serif, Inter : fichiers dans `ressources/polices/`, licence OFL, chargés
  seulement à l'ouverture du gabarit). « Générer et joindre » envoie les JPEG comme des fichiers
  importés. Le dessin du gabarit est dans une seule fonction (`dessinerVisuel()`, qui lit la disposition du modèle) : c'est là qu'on le
  retouche.
- Les annonces qu'une règle prépare pour un même concert forment de même une seule publication.

**Blocs visuels : « Compléter les champs avec l'IA »** (`visuel_completer()`, consignes
`inclus/consignes/visuel.md`). L'IA regarde l'image de l'élément (pour une vidéo, son image
d'attente) et propose le texte alternatif, en anglais, et les deux points de cadrage. La proposition
attend dans `stockage/ia/visuel-<id>.json` : on reprend ce que l'on coche, ou on écarte.

### Import d'une revue de presse (fichier JSON)

`docs/pupitre/MODELE-IMPORT-REVUE-DE-PRESSE.md` est la consigne à donner à une autre IA : elle rend un
JSON (format `pupitre-revue-de-presse/1`). `php pupitre/sql/importer-presse.php fichier.json` en dit
d'abord le contenu (à blanc) ; avec `--ecrire`, il l'importe après sauvegarde de la base
(`--sans-exemples` retire d'abord les faux articles de maquette). Moteur : `inclus/presse_import.php`.

- Le **média** est retrouvé dans l'annuaire (fiche créée si nouveau, site et pays complétés).
- Les **albums** sont retrouvés par leur titre ; les **concerts**, par une de leurs dates puis la ville,
  la salle ou l'orchestre. Dans le doute, aucun lien. Les concerts passés n'étant plus dans l'agenda,
  beaucoup d'articles restent sans concert : leurs indices sont dans le compte rendu de l'import.
- Un article **déjà en collection** (même adresse, ou même média et même titre) est complété : seuls
  ses champs vides le sont, ses citations manquantes s'ajoutent. Rejouer un fichier ne double rien.
- Les articles entrent **non publiés**. Leurs citations sont « à vérifier » (une alerte les signale
  sur un article publié) ; chapeaux, résumés et traductions sont des propositions à valider sur
  « Traductions ». Un titre d'article ni en anglais ni en français garde son original dans
  « Informations complémentaires » (`Original title (German): …`).

## Blocs et collections

Le menu suit cette distinction.

**Un bloc** est une section de la page d'accueil : hero, édito, trois blocs visuels, agenda,
discographie, parcours (fonctions, grands débuts et collaborations, carte du monde), presse,
téléchargement, « Restons en contact », contact, pied de page. « Blocs et visibilité » les liste
dans l'ordre de la page. Chaque bloc s'affiche ou se masque d'un geste ; masquer ne supprime rien,
le bloc n'occupe plus de place, quitte le menu du site et ne charge plus ses médias. L'écran d'un
bloc réunit ses textes, ses intitulés et boutons, et les liens vers ce qu'il affiche. « Général »
porte ce qui vaut pour tout le site (titre, description pour les moteurs de recherche).

**Une collection** est une liste d'objets que les blocs affichent : concerts, orchestres,
discographie, distinctions, parcours (fonctions, collaborations), revue de presse, playlist,
téléchargements, contacts et réseaux, médiathèque, annuaire. Les objets se relient entre eux :

| Relation | Où elle se règle | Ce qu'elle produit sur le site |
|---|---|---|
| concert ↔ orchestres | fiche du concert | reconnaissance de l'orchestre ; signalement s'il n'est pas sur la carte |
| orchestre ↔ carte du monde | « Orchestres » | un point sur la carte, dans la ville de l'orchestre |
| article ↔ concerts | fiche de l'article | « Revue de presse de ce concert » sur un concert passé |
| article ↔ albums | fiche de l'article, ou de l'album | « La critique » dans le panneau de l'album |
| album ↔ distinctions | « Distinctions », ou fiche de l'album | la distinction sur la vignette et dans le panneau |
| collaboration ↔ orchestre, concert | « Parcours » | une ligne de « Grands débuts et collaborations » |
| tout objet ↔ médias | l'objet (visuels), les blocs visuels | les visuels, sans dupliquer le fichier |

Un média et ses usages sont deux choses (`medias`, `medias_usages`) : le même fichier sert à
plusieurs endroits, et sa fiche dit où. Un média employé ne se supprime pas sans avertissement.
Un média peut être un fichier déposé ou une adresse externe (image, son, vidéo, YouTube) : rien
n'est alors téléchargé.

**Configuration** : apparence (couleur de fond du site : hexadécimal, RVB ou CMJN, avec retour à
la couleur d'origine), langues et traductions, réglages, base de données, comptes.

## Langues et traductions

Les contenus sont rédigés dans la **langue de rédaction : l'anglais** (migration 011). Son texte vit
dans les tables des objets (colonnes `champ_en`). Toutes les autres langues, le français compris,
vivent dans la table `traductions` : une ligne par objet, champ et langue, avec son statut. Ce qui
n'est pas du texte (dates, coordonnées, liens, relations) n'existe qu'une fois. `TRADUISIBLES`, dans
`inclus/langues.php`, dit table par table quels champs se traduisent.

**Sur les écrans de saisie, on n'écrit que l'anglais.** Chaque champ traduisible (`champ_tr()`)
porte la marque « EN » et, pour chaque autre langue, un lien qui dit où en est sa traduction
(validée, proposée, à revoir, à traduire) et mène à sa ligne sur l'écran « Traductions ».

**L'écran « Traductions »** (Site internet › Mise en ligne) liste tous les textes, langue par
langue, par sections : textes des pages, concerts, presse, discographie, parcours, playlist,
téléchargements, contacts, médias, annuaire. Chaque ligne montre le texte anglais et sa traduction,
qui se saisit ou se corrige sur place ; l'IA peut proposer ce qui manque (une section, ou un seul
texte), et chaque proposition se relit et se valide.

| Statut | Sens | Sur le site |
|---|---|---|
| validée | saisie ou relue par une personne | oui |
| proposée | proposée par l'IA, pas encore relue | non : le site garde le texte anglais |
| à revoir | validée, mais le texte anglais a changé depuis | oui, et elle est signalée |
| sans traduction | rien n'est saisi | le site affiche le texte anglais |

**L'écran « Langues »** ajoute, retire, active et ordonne les langues. L'anglais est toujours la
première langue de la bascule du site et celle de la première visite, sauf si l'adresse en demande
une autre (`?lang=fr`) ou si le visiteur en a déjà choisi une. La bascule du site suit la liste
d'elle-même à la publication. Le HTML statique des pages est écrit en anglais.

### Ajouter une langue

1. « Langues », « Ajouter une langue » : son code (`de`), son nom dans cette langue (`Deutsch`), son
   nom en français, le format de ses dates (`de-DE`). Elle est créée hors du site : elle se prépare
   sans paraître. Aucune colonne n'est ajoutée à la base.
2. « Traductions », cette langue : traduire, section par section. « Proposer les traductions
   manquantes » demande une proposition à l'IA ; chaque proposition se relit, se corrige et se valide.
3. Traduire les pages rédigées à la main : `mentions-legales.html`, `confidentialite.html` et
   `credits.html` portent un bloc par langue (`<div class="legal" data-langue-bloc="de" lang="de">`).
   Sans bloc dans cette langue, la page montre celui de l'anglais.
4. « Langues » : cocher « sur le site », régler sa place dans la bascule.
5. Publier (« Le site ») : la bascule devient EN | FR | DE.

Retirer une langue : la décocher (elle quitte le site, ses traductions restent), ou la supprimer
avec ses traductions. L'anglais ne se retire pas.

## Blocs visuels

### Administrer les blocs visuels

Écran « Blocs visuels ». Quatre emplacements portent des médias : les trois blocs visuels de la
page (pleine page) et le fond de « Restons en contact » (une photographie derrière le bloc de texte).

Chaque emplacement porte une **liste d'éléments**. Un élément est un média de la médiathèque et la
manière de le montrer :

| Présentation | Ce que le site montre | Réglages |
|---|---|---|
| Image fixe | la photographie | cadrage (horizontal et vertical, en %), cadrage sur téléphone, texte alternatif, crédit |
| Image animée | la photographie, animée par un module du registre | les mêmes, plus le module et ses réglages (préréglage) |
| Vidéo | une vidéo : fichier déposé, adresse directe ou lien YouTube | titre, description, image d'attente, « joue avec son son », crédit |

**Ce que le site affiche se déduit de la liste : le premier élément publié décide.** Si c'est une
image, elle seule est montrée. Si c'est une vidéo, toutes les vidéos publiées du bloc se suivent,
et le visiteur passe de l'une à l'autre (flèches, position « 2 / 3 », titre et description). Les
autres éléments restent en réserve : pour changer ce que montre un bloc, on réordonne (↑ ↓) ou on
publie et dépublie, sans rien ressaisir.

- **Ajouter un élément** : en bas de chaque bloc, choisir un média de la médiathèque, déposer un
  fichier, ou donner une adresse (image, vidéo, lien YouTube). Une adresse externe n'est pas
  téléchargée.
- **Déplacer un élément** vers un autre bloc : liste « Déplacer vers un autre bloc » de l'élément,
  puis « Enregistrer cet élément ». Son média, ses textes et ses réglages le suivent.
- **Remplacer le média** d'un élément : liste « Média ». Les réglages restent. Pour passer d'une
  image à une vidéo, on ajoute un nouvel élément.
- **Vidéo avec son** : cocher « La vidéo joue avec son son ». Elle prend alors le relais de la
  musique quand elle démarre, et la musique reprend à sa fin. « Analyser la bande-son » calcule ce
  que suit la nuée (fichier déposé seulement ; outils requis : Python et ffmpeg).
- **YouTube** : la vidéo n'est chargée qu'après l'accord du visiteur (aucun témoin avant).
- **Masquer un bloc visuel** : « Blocs et visibilité ». Un bloc visuel sans élément publié ne
  s'affiche pas non plus.

Le vol d'étourneaux ne se montre pas sur un bloc visuel : le média couvre la section, la nuée
continue derrière et reparaît à la section suivante. C'est une règle du site, pas un réglage.

Les visuels d'un album et d'un article se règlent sur leur fiche, avec la même médiathèque.

### Ajouter un module d'animation

Une animation est du code du site. Pupitre n'en choisit que l'identifiant et les réglages : aucun
script ne se saisit dans Pupitre, et une valeur hors du registre est refusée.

1. **Écrire le module** dans un fichier du site, par exemple `js/mon-animation.js`. Il expose de
   quoi créer une scène pour une section : `creer(section, options)` rend un objet avec `init()`
   (une promesse), `mesurer()`, `poser()`, `maj(y, dt)`, `respirer(t)` et les propriétés que lit le
   moteur (`section`, `nom`, `pret`, `p`, `cible`, `visible`, `cle`). Le contrat est écrit en tête
   de `js/animations.js`. `options` porte les réglages venus de Pupitre, plus `reduit` (mouvement
   réduit demandé) et `focus` (le point de cadrage). `creer()` rend `null` s'il ne peut pas servir :
   l'image reste alors seule.
2. **Le charger** dans `index.html`, avant `js/animations.js`
   (`<script src="js/mon-animation.js?v=…" defer></script>`, comme `js/lumiere.js`).
3. **Le déclarer au registre du site**, à la fin de `js/animations.js` :

   ```js
   SiteAnimations.declarer('mon-animation', {
     creer: function (section, options) { return MonAnimation.creer(section, options); }
   });
   ```

4. **Le déclarer au registre de Pupitre**, sous le même identifiant, dans `inclus/animations.php`
   (constante `ANIMATIONS`) : son nom, sa description, et ses réglages, chacun avec la liste fermée
   de ses valeurs et sa valeur par défaut.
5. Dans « Blocs visuels », l'élément en « Image animée » propose alors ce module et ses réglages.
   Publier, puis « Renouveler la version des fichiers » si seul le code du site a changé.

Le module existant, `lumiere` (découpes de lumière, `js/lumiere.js`), est déclaré ainsi, sans que
son algorithme ait été modifié. Ses préréglages `bleuse-1` et `bleuse-3` sont dessinés pour ces
deux photographies ; `generique` suit le point de cadrage de toute autre image.

## Évolutions du 28/11/2026

**Couleur de fond du site : un seul fichier.** La couleur (variables `--bg`, `--bg-rvb`) et les
blocs masqués étaient recopiés dans le `<head>` de chacune des six pages, et la couleur aussi dans
`data/site.js`, que rien ne lisait : sept fichiers pour une couleur. Ils tiennent désormais dans
`css/reglages.css`, que Pupitre génère (`site_reglages_css()`) et que chaque page charge après
`css/site.css`. Changer la couleur ne fait plus qu'un écart. Une page qui porterait encore
l'ancienne zone est convertie à la publication suivante (`repli_convertir_reglages()`). À chaque
publication, les pages reçoivent toujours leur numéro de version `?v=` : c'est lui qui fait
recharger aux navigateurs un fichier modifié ; le message de publication distingue désormais les
fichiers modifiés des pages qui ne reçoivent que ce numéro.

**Aperçus et validations** (`inclus/apercu.php`, `pages/site/apercus.php`, `apercu.php`). Un aperçu
est une copie figée du site tel qu'il serait publié, dans `<site>/apercu/<jeton>/` (hors git) :
pages, données et feuilles de style du moment ; les médias en ligne ne sont pas recopiés, ceux qui
attendent leur publication sont rangés dans la copie. Son adresse se partage ; il expire (un jour à
un mois) et son dossier est alors retiré (cron, écran « Le site », tableau de bord ; son bandeau le
déclare expiré d'ici là). Pour une validation, Pupitre envoie à un compte un lien personnel : il
mène à l'aperçu, avec un bouton « Valider » qui ouvre le procès-verbal (valider, ou demander des
corrections). La décision, la déclaration acceptée, la date, l'adresse IP et le navigateur sont
gardés ; le pilote est prévenu par mail et par une notification. L'empreinte de l'aperçu (SHA-256
de ce qui serait publié) dit, sur l'écran de publication, si ce qu'on s'apprête à publier est bien
ce qui a été validé. C'est une signature électronique simple, pas une signature qualifiée.

**Zones de dépôt** (`inclus/depot.php`, `depot.php`, « Images des concerts »). La fiche d'un concert
porte un contact « communication » (nom, adresse, langue du mail). Deux jours avant la première date
(J-2, `regles()['depot']['jours']`, réglable ; la veille avant la 1.13), à partir de neuf heures, le cron
(`depots_inviter_avant()`) lui envoie l'adresse de la zone de dépôt du concert ; la fiche permet
aussi de l'envoyer à la main, de la copier, de fermer la zone. La page de dépôt, sans compte, en
français ou en anglais, reçoit photos et courtes vidéos : le type est relu sur le fichier, jamais
sur son nom. Les fichiers sont rangés dans `stockage/depots/`, hors du web ; « Retenir » en met une
copie dans la médiathèque avec le crédit donné par le déposant. `pupitre/.user.ini` demande 300 Mo
par envoi à PHP (CGI ou FPM) ; l'écran dit la limite en vigueur. **Depuis la 1.12**, la page de dépôt est
sur le domaine du site : `upload/?z=…` (dossier `upload/` à la racine du site, `upload/index.php` →
`depot_porte_servir()`), sans session (un jeton de formulaire signé la remplace), 50 Mo par fichier
(`upload/.user.ini`, lu par PHP en CGI ou FPM ; `upload/.htaccess` ferme le dossier au listage et à l'indexation), et l'adresse communication@pierrebleuse.com pour envoyer
le plus lourd par WeTransfer. `pupitre/depot.php` répond 410. Rouvrir une zone lui donne un nouveau
jeton (`depot_rouvrir()`) ; la migration 031 a fermé toutes les zones ouvertes. **Depuis la 1.14**, le déposant peut aussi
laisser des liens (WeTransfer, Google Drive…), avec ou sans fichiers (table `depots_liens`) ; la migration 032
a remis à zéro les zones des concerts à venir. Google Drive : non fait. Il
faudrait un compte de service Google, membre d'un Drive partagé (un compte de service n'a pas
d'espace de stockage à lui), et l'envoi par l'API Drive ; le stockage sur le serveur ne dépend de
personne et suffit pour commencer.

**Résultats des publications** (`inclus/metricool.php`, « Résultats des publications »). Pupitre lit
dans Metricool ce qui a été publié sur les comptes de l'artiste, par lui ou autrement, et les
mesures de chaque publication ; chaque résultat est rapporté à la médiane de son réseau sur la
période. Une publication « vient de Pupitre » quand une action de communication lui correspond
(même adresse, ou même réseau, même jour et même début de texte) : l'action passe alors à
« publiée ». Les réglages portent deux marques, celle des vrais comptes et celle de comptes de
test, et un mode actif ; basculer ne supprime rien.

**Comptes des parties prenantes et IA** (`inclus/ia_recherche.php`). L'annuaire porte déjà les
comptes de chaque fiche (proposé, vérifié, à revoir). L'IA peut chercher sur le web le site officiel
et les comptes officiels d'une fiche (outil de recherche de l'API d'Anthropic) : ils entrent
« proposés », avec la page où ils ont été trouvés, et se valident sur la fiche ou au tableau de bord.
Sur une publication, la carte « Comptes à identifier » donne, pour le réseau choisi, les
identifiants vérifiés des orchestres, salles et solistes des concerts associés, prêts à coller.

**Veille** (`inclus/veille.php`, « Veille »). Trois sources : des flux d'actualités (Google
Actualités, par recherche et par pays), une recherche de l'IA sur le web (ce que les flux ne voient
pas, avec une première lecture : l'artiste est-il identifié, ou seulement cité), et l'ajout à la
main. Un signalement arrive « à lire » ; on le retient (il peut devenir un article de la revue de
presse), on le partage (une action de communication est créée), ou on l'écarte. Collecte chaque
nuit par le cron (la recherche de l'IA deux fois par semaine), et à la demande.

**Courrier** (`inclus/courrier.php`, « Courrier »). Chaque mail envoyé par Pupitre est noté. La boîte
de l'expéditeur est lue par IMAP, en lecture seule (client écrit dans Pupitre, sans extension) :
réponses, messages d'absence, avis de non-remise sont rattachés à l'envoi auquel ils répondent ;
le reste de la boîte n'est ni copié ni montré. Mailjet dit ce que sont devenus les envois (remis,
ouvert, rejeté). Aucun mail ne part vers une adresse d'essai (`.test`, `example.com`…).

**Tableau de bord.** Les raccourcis sont en haut. « Mise en page » replie les blocs à leur titre et
les rend déplaçables, par leur poignée ou par leurs flèches, entre trois zones (haut, gauche,
droite) ; la disposition est enregistrée par compte (`comptes.preferences`).

**Revue de presse.** La composition de l'accueil se fait sur la grille : on fait glisser un article
(ou on emploie ses flèches), on choisit sa largeur ; le numéro d'ordre se déduit de la place, la
grille se redessine et tout s'enregistre aussitôt (`ajax/presse.php`).

**Discographie.** Le label et l'orchestre d'un album se choisissent dans l'annuaire ou se créent
depuis la fiche de l'album (`champ_annuaire()`) : un nom nouveau ouvre sa fiche à l'enregistrement.
Les textes d'un album se réduisent à la présentation et à la note de l'artiste.

**Concerts.** Plus de type à choisir : un concert est un concert. Des dates dans des lieux
différents en font de lui-même une tournée (`concert_nature()`), et le site donne alors son lieu à
chaque date. Les fiches « opéra » et « disque » d'avant, ou venues de l'extrait de l'agence, gardent
leur nature.

## Évolutions du 29/11/2026

**Concerts et Albums, deux entrées du menu.** Le menu compte huit entrées de premier niveau (voir
« Ajouter une entrée au menu »). « Albums » est l'ancienne « Discographie » (liste et fiche d'un
album : pages `disques` et `disque`). Les dates de sortie d'un album que l'agence note dans son
agenda (un « concert » de nature `disque`, qui porte le titre de l'album) quittent la liste des
concerts (`agenda_representations()`, filtre `type_sauf`) : elles se lisent dans la colonne
« Sortie, label » de la liste des albums et dans la carte « Sortie » de la fiche
(`disque_sortie()`). La fiche d'une telle date reste atteignable (lien « dans l'agenda ») et le
menu la range sous « Albums » (`navigation_repere()` : repère `concert:disque`).

**Chercher les infos avec l'IA** (`inclus/ia_objets.php`, consigne `inclus/consignes/chercher-infos.md`,
migration 016, table `propositions_ia`). Sur la fiche d'un concert ou d'un album, la carte « Infos
trouvées par l'IA » porte le bouton « Chercher les infos avec l'IA » ; à la création, la case
« Chercher avec l'IA les infos qui manquent, après la création » est cochée d'office. La recherche
est une tâche de fond (`objet_infos`) : l'IA lit le web (outil de recherche de l'API,
`ia_chercher()`) et ne propose que ce qui manque à la fiche (`infos_manques()`), lu sur une page
qu'elle cite, avec une confiance haute ou moyenne. Pour un concert : orchestre, salle, ville, pays,
billetterie, page de l'organisateur, description, mentions, puis l'heure de chaque date, le
programme et les participants ; pour un album : label (annuaire), année, date de sortie, orchestre,
descriptif, compositeurs, œuvres, interprètes, liens d'écoute et de commande (`INFOS_CHAMPS`).
Chaque information arrive **proposée**, avec sa source : on coche ce que l'on reprend (« Reprendre
ce qui est coché ») ou on l'écarte. Rien n'entre dans la fiche d'elle-même, rien de déjà saisi n'est
touché, et une proposition décidée n'est jamais reproposée. Sans clé d'API, le bouton est inactif
et la fiche se remplit à la main.

**« Prévoir une action » d'un concert est préécrit** (`communications_prevoir()`, `inclus/modeles.php`).
Un seul geste, depuis la fiche du concert : une publication par réseau (ceux du modèle, sinon ceux
des règles), reliées entre elles, rattachées au concert, avec le **modèle de publication** qui
convient à sa date : « Annonce de concert » pour un concert à venir (publication datée de 14 jours
avant la première date, réglable dans les règles, jamais avant demain), « Retour sur un concert »
pour un concert passé (deux jours après la dernière date, jamais avant demain). Le texte de chaque
réseau est demandé à l'IA (tâche de fond `publication_redaction`, consigne du modèle + fiche du
concert + extraits de presse vérifiés) et arrive en proposition sur la fiche du réseau ; sans IA,
c'est le texte de repli du modèle (`{{titre}}`, `{{date}}`, `{{lieu}}`…). Le lien « Publication
libre » ouvre le formulaire vide, comme avant.

**Modèles de publication** (`pages/communication/modeles.php`, `inclus/modeles.php`, migration 017,
table `modeles_publication`). Trois modèles sont livrés : « Annonce de concert », « Les concerts du
mois », « Retour sur un concert ». Chacun porte :

| Réglage | Rôle |
|---|---|
| Disposition | ce que présente le visuel : `annonce` (un concert à venir : date, titre, orchestre, lieu), `mois` (la liste des concerts annoncés d'un mois), `retour` (un concert passé : titre, date, lieu, un extrait de presse si l'on en a un) |
| Consigne pour l'IA | ce que l'on demande en plus des consignes communes aux publications |
| Texte de repli | utilisé sans IA, avec `{{titre}}`, `{{date}}`, `{{lieu}}`, `{{programme}}`, `{{billetterie}}`, `{{mois}}`, `{{liste}}`, `{{citation}}` |
| **Image de fond** | l'image fournie pour ce modèle (médiathèque : on la dépose depuis l'écran du modèle) ; son cadrage (x, y), le voile qui l'assombrit sous le texte, la couleur du texte |
| Ligne au-dessus du titre, logo, réseaux par défaut | « Looking back at », « Concerts »… ; le logo blanc du site, en haut ; les réseaux préparés d'un geste |

L'écran montre un aperçu vivant du visuel (le même dessin que celui des publications). **Les modèles
livrés n'ont pas d'image de fond** : le visuel se dessine alors sur la couleur de fond du site ; c'est
à l'utilisateur de déposer l'image de chacun.

Une publication garde le modèle dont elle vient (`communications.modele_id`). Quand elle en a un et
qu'elle n'a encore aucun visuel, **ses visuels se génèrent tout seuls à l'ouverture de sa fiche, une
fois** (`communications.visuels_le`) : le navigateur dessine l'image à chaque format attendu sur
ses réseaux (portrait 1080 × 1350, carré, story 1080 × 1920, paysage 1200 × 630), la poste et la joint
aux réseaux qui en tiennent le format. Le dessin (`dessinerVisuel()` dans `pupitre.js`) prend le
fond du modèle, la couleur et les polices du site (Inria Serif, Inter), le logo blanc, puis les textes
de la fiche du concert, corrigeables avant « Générer et joindre ». « Générer les visuels d'après le
gabarit » les redessine à la demande.

« **Les concerts du mois** » se prévoit d'un bouton de la liste Social Media : une publication par
réseau (`communications.periode` = `AAAA-MM`) avec tous les concerts annoncés du **mois prochain**,
dans l'ordre des dates ; elle est rattachée à chacun d'eux. Pour un autre mois, « Nouvelle
publication » accepte `&modele=mois&mois=AAAA-MM` dans son adresse.

**Modèles de lettre** (`pages/communication/modeles_lettre.php`, `inclus/modeles_lettre.php`,
migration 017, table `modeles_lettre`). On charge **sa propre mise en page HTML** (un fichier, ou du
code collé), avec ses **zones actives** : l'endroit où Pupitre range le contenu dynamique. Une
lettre de départ est livrée pour essayer ; elle se remplace par la mise en page de l'utilisateur.
Les marques s'écrivent dans le HTML ordinaire :

| Marque | Effet |
|---|---|
| `{{objet}}` `{{mois}}` `{{annee}}` `{{artiste}}` `{{lien_site}}` | des valeurs simples |
| `{{zone:concerts}}` | une zone : Pupitre y pose son rendu par défaut |
| `<!-- zone:concerts --> … {{item.titre}} … <!-- /zone -->` | une zone dont on écrit le rendu d'**un** élément, répété pour chacun |
| `<!-- si:concerts --> … <!-- /si -->` | un passage qui n'existe que si la zone a du contenu (un titre de rubrique) |
| `<!-- si-item:billetterie --> … <!-- /si-item -->` | dans un élément, un passage qui n'existe que si ce champ a une valeur |

Zones que Pupitre sait remplir (`ZONES_CONNUES`) : `concerts` (ceux du mois, cochés sur la fiche de
la lettre), `grandes_dates` (les concerts « à la une » des douze mois à venir), `a_venir` (les
prochains, après le mois), `presse` (derniers articles publiés, avec leur extrait vérifié),
`publications` (les publications des réseaux du mois dernier), et `edito` (le texte du champ
« Édito »). Champs d'un élément : `ZONES_CHAMPS` (date, titre, orchestre, salle, ville, lieu,
programme, solistes, lien, billetterie…). **Toute autre zone est une zone libre** : un texte que
l'on saisit sur la lettre. Les marques d'un autre outil (Mailjet : `{{var:…}}`, `[[UNSUB_LINK_EN]]`)
ne sont pas touchées ; scripts et gestionnaires d'événements sont retirés à l'enregistrement
(`lettre_nettoyer()`).

L'écran du modèle liste les zones reconnues et ce qui mérite attention (aucune zone marquée, images
sans adresse complète, absence de lien de désinscription) et montre un aperçu isolé
(`lettre-apercu.php`, dans une page à part, sans script).
Sur la fiche d'une lettre (`communications.modele_lettre_id`, `zones`), on choisit sa mise en page,
on décoche les éléments à écarter de chaque liste, on saisit les zones libres, puis on relit la
lettre rendue, à copier ou à télécharger. **L'envoi par Mailjet et la validation avant envoi
restent à faire** : la lettre se compose ici, elle se colle dans l'outil d'envoi.

**Contrôle automatique de la parution** (`inclus/metricool.php`, migration 015, colonnes
`communications.controle`, `controle_code`, `controle_message`, `controle_le`). Quand Metricool est
relié, Pupitre vérifie tout seul que **la bonne publication a paru sur le bon réseau**, pour
chaque action « programmée » d'un réseau que Metricool suit. Au cron (toutes les cinq minutes) et,
sur le web, par un script lancé en arrière-plan : jamais une page n'attend Metricool.

1. À l'heure prévue + 10 minutes (`DELAI_PREMIER_CONTROLE`), puis toutes les 10 minutes tant que la
   publication est « en attente » et toutes les 30 minutes quand elle est KO (`CADENCE_CONTROLE_*`),
   pendant 48 heures (`DUREE_CONTROLE`), il cherche la publication dans le calendrier des posts
   programmés de Metricool (statut par réseau : `PUBLISHED`, `PENDING`, `ERROR`, `DRAFT`…), puis,
   à défaut, parmi les publications déjà parues sur les comptes. Un post est « le bon » quand son
   réseau, son heure (à 6 h près) et son texte (ressemblance d'au moins 75 sur 100 ; 50 : « texte
   modifié ») correspondent ; une fois repéré, il est suivi par sa référence (`reference_externe`,
   `mc:<identifiant>`).
2. **Retrouvée** : l'action passe à « publiée », et Pupitre remplit lui-même la **date de
   publication**, l'adresse et la référence. Le champ reste modifiable à la main (Metricool non
   relié, ou YouTube, dont les publications parues ne se lisent pas).
3. **KO**, avec la phrase qui dit pourquoi : erreur signalée par Metricool (avec le motif), bloquée
   dans Metricool (plus de 2 h en attente), restée en brouillon, jamais confirmée sur le téléphone
   (publiée sans adresse publique : l'application attend la confirmation, 6 h), publication
   différente de celle prévue (une autre publication à l'heure prévue), non retrouvée sur le réseau
   (90 min après l'heure prévue).
4. **Un échec de l'API** (réseau, accès refusé, trop d'appels) n'est **jamais** un KO : l'état reste
   tel quel, et une seule alerte d'information le dit.

La fiche de la publication montre le verdict (carte « Contrôle de la parution », puce verte, orange
ou rouge, et la date du dernier contrôle) et le bouton « Contrôler maintenant »
(`publication_controler($id, true)`, qui passe outre la cadence). Les alertes : **« Publication KO »**
(prioritaire, par action), « sa parution n'a pas pu être contrôlée, confirmez-la à la main » (un jour
après l'heure prévue sans verdict), et l'information sur l'échec de l'API (type `parution`). Une
action programmée dont le contrôle est actif n'a plus l'alerte « publication à préparer » en double.
Un verdict KO rendu avant une nouvelle heure prévue est périmé (l'action a été reportée).
`tests/controle.py` l'éprouve sur un faux Metricool (104 vérifications, jamais le vrai) ;
**la forme exacte des réponses de l'API réelle n'a pas été vue** (pas de compte relié sur ce
poste) : un premier relevé réel reste à faire.

## Évolutions du 30/11/2026

- **Tâches de fond par adresse web** : `pupitre/cron.php?cle=…` (voir « Tâches de fond et cron ») pour un
  serveur sans cron ; `cron/taches.php` et cette adresse partagent `cron_tour()`.
- **Derrière un serveur frontal** (nginx devant Apache, comme sur l'hébergement de préproduction), le cookie
  de session prend l'attribut `Secure` d'après l'en-tête `X-Forwarded-Proto` ou l'adresse `APP_URL`.
- **Installation d'un serveur** : `php pupitre/sql/installer-serveur.php` écrit le script de la base sans
  mot de passe ni donnée de personne (voir `sql/installation/LISEZ-MOI.md`), et
  `python3 outils/paquet/fabriquer-paquet.py --env qualif|prod` fabrique le paquet de déploiement du site et
  de Pupitre, avec sa page de contrôle `deploiement.php` (sauvegarde et remplacement de la base depuis le
  navigateur, empreinte de chaque fichier, droits, protections du web). Quand une version est déjà en ligne,
  `--mise-a-jour` : la base est conservée et migrée depuis Pupitre (écran « Base de données »), pas de `BASE/` ;
  le delta et le ROLLBACK se calculent contre le paquet déposé (`--reference`, par défaut le dernier fabriqué)
  corrigé par un relevé HTTP des fichiers publics du serveur ; `--note` consigne une remarque dans les LISEZ-MOI.
  Pupitre ne réécrit jamais `diagnostic.html` (`SITE_PAGES_OUTILS` dans `inclus/site/repli.php`).
- **Sources suivies de la veille** (`inclus/veille_sources.php`, migration 018, écran « Veille », carte « Sources
  suivies ») : un flux RSS ou Atom, une page à surveiller, une adresse annoncée ; découverte automatique de ce
  qu'est une adresse (`veille_source_decouvrir` : le flux qu'une page annonce est préféré) ; relevé par la tâche
  `veille_sources`, déposée par `travaux_reguliers` quand des sources sont dues (`SOURCES_PAR_TOUR`,
  `SOURCE_BUDGET` secondes par tour, `SOURCE_LECTURES_MAX` pages liées lues) ; requêtes conditionnelles
  (`page_recuperer` accepte `agent` et `entetes`, rend `etag`, `modifie`, `type` ; une réponse 304 vaut
  « inchangé ») ; repli en cas d'échecs (l'intervalle double jusqu'à 24 h ; « pas encore en ligne » n'est pas un
  échec pour une adresse annoncée) ; mail à la parution si demandé ; alertes « Source suivie » (parution :
  action ; source en panne depuis trois relevés, échéance passée : information). Les signalements portent les
  sources `flux` et `page`. Trente sources au plus.
- **Inscriptions à la lettre** (`inclus/lettre.php`, point d'entrée public `pupitre/inscription.php`, écran
  « Inscriptions à la lettre », migration 018 : colonnes de `lettre_inscrits`, table `lettre_tentatives`) : le
  formulaire du site est actif. **Depuis le 02/12/2026, l'inscription est directe (voir la section du 02/12) ; ce
  qui suit décrit l'état du 30/11.** Double confirmation (jeton de 64 caractères valable 30 jours, mail de
  confirmation dans un gabarit sobre aux couleurs du site : `envoyer_mail` accepte `html`), liste de contacts
  Mailjet `MAILJET_LISTE_ID` (`contactslist/{id}/managecontact`, `addnoforce` à la confirmation, `unsub` à la
  désinscription ; rattrapage chaque nuit et d'un bouton), piège à robots (`site_web`), six demandes par heure et
  par adresse IP (empreinte salée, purgée la nuit), export CSV, ajout à la main. Les liens des mails renvoient
  vers le site (`?lettre=<etat>#suivre`). CORS : l'origine du site réglée dans Pupitre et, en développement,
  localhost. Une adresse déjà confirmée qui se réinscrit reçoit un mot le disant, le site ne révèle rien.
- **Export du site** : `lienNature` (`billetterie` ou `organisateur`) sur les concerts qui ont un lien, pour
  nommer le bouton de la fiche ; `data/site.js` porte `lettre.inscription` (l'adresse du point d'entrée).
  Quinze nouveaux libellés et le texte de `lettre.note` (migration 018) : **publier après la migration**.
- **Essais** : `ESSAIS_RESEAU_LOCAL=1` (en développement seulement) admet 127.0.0.1 dans `adresse_sure` ;
  `RACINE_ESSAI=<copie> python3 pupitre/tests/sources-lettre.py [adresse du site servi]` sur une copie de
  répétition (faux services de `tests/faux-services.py` : flux RSS avec ETag, flux Atom, page surveillée qui
  gagne un lien, adresse annoncée qui finit par paraître) ; `python3 outils/tests-site.py` pour le site.

## Évolutions du 02/12/2026 (recette fonctionnelle et retour client) : Pupitre 1.3

Dites pour l'utilisateur dans l'écran « Nouveautés » ; ici, pour qui reprend le code.

- **Pages vivantes** (`ressources/js/pupitre.js`, sans dépendance). Un formulaire POST placé dans une zone
  `data-vivant="sélecteurs"` part par `fetch` ; la réponse (la page, après la redirection habituelle) ne
  remplace que les régions nommées, plus celles marquées `data-vivant-toujours` (état du site, cloche) : la
  page ne se recharge pas, les `<details>` ouverts le restent, le message de retour paraît en bas de l'écran
  (`.messages-volants`). `data-plein` sur un formulaire ou un bouton garde l'envoi classique ; une redirection
  vers une autre page est suivie normalement. Les pages n'ont rien à savoir : elles redirigent comme avant.
- **Filtres au fil de l'eau** : un formulaire `.filtres` en GET se soumet à chaque changement (saisie
  temporisée), remplace la liste qui le suit (ou ses zones `data-vivant`) et tient l'adresse à jour
  (`history.replaceState`) ; son bouton « Filtrer » ne reste que sans script.
- **Actions en masse** : `form.lot[data-lot="sel[]"]`, des cases reliées par l'attribut HTML `form`,
  « Tout cocher » (`data-cocher`, `data-cocher-libelle`), compteur `data-lot-compte`. Tableau de bord
  (`action=lot` : `compte:ID`, `note:ID`, `alerte:ID` ; valider, refuser, reporter, ignorer), veille
  (`action=lot` : retenir, écarter, remettre à lire), éditions des actualités (tout cocher, tout décocher).
- **Tableau de bord** : le nombre d'actions à réaliser compte tous les comptes proposés (`COUNT(*)`), plus
  seulement les trente listés : il restait figé tant qu'il en restait plus de trente.
- **Notifications** : filtre par type, classement par niveau, par type ou par date (`pages/notifications.php`).
- **Tableaux triables et filtrables** : `table[data-tableau]`, `th[data-tri="texte|nombre|date"]`,
  `th[data-filtre="liste|texte"]`, valeurs `data-v` (tri) et `data-f` (filtre, plusieurs séparées par `|`),
  recherche `[data-tableau-chercher="#id"]`, bilan `[data-tableau-bilan="#id"]`, état gardé dans
  `sessionStorage`. Premier emploi : la collection de la presse (`pages/presse/liste.php`).
- **Menu** : « Presse » au premier niveau, « Distinctions » sous « Albums » (`inclus/navigation.php`).
- **Blocs visuels** (`pages/contenus/visuels.php`, `inclus/visuels.php`, `ajax/visuels.php`) : plusieurs
  fichiers déposés d'un coup (`fichiers[]`), ordre des éléments par glisser-déposer ou flèches, enregistré
  aussitôt (`[data-ordre]` → `ajax/visuels.php` → `elements_ordonner`), lien d'une vidéo (`parametres.lien`),
  cadrage sur un seul axe (l'autre au centre), plus de cadrage « téléphone » pour une vidéo. Le premier élément
  publié décide : une vidéo en tête, et toutes les vidéos publiées du bloc forment la galerie du site.
- **Citations de l'ouverture** : `export_site()` porte `citations.duree` (`citations_duree()`, réglage
  `citations_duree`, 3 à 30 s) ; `repli_citation()` écrit le repli sans script (la phrase, sinon la première
  citation « à la une »). Les citations elles-mêmes sont celles de `data/presse.js` (`une`, citation principale).
- **Inscriptions à la lettre : inscription directe** (`inclus/lettre.php`). `inscription_demander()` inscrit
  aussitôt (`statut = confirmee`), envoie à la liste Mailjet (`addforce` pour une adresse qui revient après une
  désinscription) et envoie le mail de confirmation (`inscription_mail($i, 'bienvenue')`), dont l'issue est
  notée (`mail_etat`, `mail_le`) et montrée dans l'écran. Les liens de confirmation d'avant le 02/12 valent
  toujours ; une demande restée en attente s'inscrit d'un bouton. Trois causes de perte silencieuse corrigées :
  le champ piège `site_web`, rempli par le remplissage automatique de navigateurs (renommé `b7q`, l'ancien nom
  vaut encore) ; la limite par adresse IP qui, derrière le serveur frontal, comptait tous les visiteurs ensemble
  (`inscription_ip()` lit l'adresse transmise ; dix demandes par heure) ; l'absence de trace
  (`stockage/journaux/lettre.log` : chaque demande écartée et pourquoi, jamais l'adresse).
- **Publication** : dans un dossier ouvert à tous (hébergement où PHP et le dépôt FTP n'ont pas le même
  compte), `ecrire_atomique()` laisse le fichier inscriptible par tous : un fichier réécrit par Pupitre se
  laisse de nouveau écraser par le dépôt suivant.
- **Paquet de mise à jour** (`outils/paquet/`) : le paquet porte une copie des fichiers que la publication
  réécrit, dans `pupitre/deploy/reprise/` ; la page de contrôle les met en place d'un bouton (action
  `reprendre`, chaque copie vérifiée par son empreinte) quand le dépôt FTP n'a pas pu les écraser, et les
  efface avec le reste de l'outillage. L'envoi de fichiers par le navigateur, essayé le 01/12, est retiré.
- **Essais** : `RACINE_ESSAI=<copie> SITE_URL=<adresse> python3 pupitre/tests/recette.py [partie…]` (92
  contrôles : menu, bord, notifs, veille, presse, visuels, citations, lettre, versions) ; `sources-lettre.py`
  suit l'inscription directe ; `python3 outils/tests-site.py` pour le site (125 contrôles).

## Évolutions du 02/12/2026 (retour de préproduction) : Pupitre 1.4

- **Pages légales rédigées dans Pupitre** (`inclus/pages_site.php`, écran `pages/site/pages.php`, page `pages_site`, menu Site
  internet › Pages légales, droit `contenus`). Les mentions légales, la politique de confidentialité et les crédits ne s'écrivent
  plus à la main dans leur fichier HTML : chaque page a un texte par langue du site (table `pages_textes`, clé `page` + `langue`),
  saisi en **texte simple**. La mise en forme tient en huit signes, rappelés à côté de la zone de saisie : `## Titre`, ligne vide
  entre deux paragraphes, `- élément`, `Intitulé :: texte` (liste en deux colonnes ; les lignes suivantes continuent le texte),
  `[texte](adresse)`, adresse `https://…` ou e-mail écrite seule, `*italique*` et `**gras**`, `==à compléter==`. Un paragraphe qui
  commence par « Dernière mise à jour » reçoit la classe `legal__maj`. Tout est échappé : une balise saisie s'affiche comme du
  texte ; une adresse qui n'est ni `https`, ni `mailto`, ni `tel`, ni une page du site ne devient pas un lien.
- **Publication.** `site_exports()` porte les textes sous `@pages` (comme `@reglages`, hors fichier de données) ; `repli_zones()`
  y ajoute `repli_pages()` : une zone `PAGE-MENTIONS`, `PAGE-CONFIDENTIALITE`, `PAGE-CREDITS` par page, écrite entre ses repères
  `…-STATIQUE`, un bloc `[data-langue-bloc]` par langue rédigée, dans l'ordre des langues du site, un seul affiché. Une page sans
  texte n'a pas de zone : elle reste telle quelle. Un texte vidé retire la page de cette langue (le visiteur lit alors la langue par
  défaut). Avant la migration 020, `pages_site_pretes()` rend faux et la publication laisse les trois pages en l'état.
- **L'écran** liste les trois pages (langues rédigées, passages « à compléter », dernière modification), et ouvre la rédaction :
  le titre de la page (libellé `legal.<clé>`, avec ses liens de traduction), une zone par langue (le français d'abord), un « Aperçu
  du rendu » du texte enregistré. Chaque enregistrement est au journal (type `page`).
- **Crédits** : le texte de départ nomme la direction artistique de l'identité visuelle (Philippe Pouyfourcat, lien LinkedIn).
- **Libellés du site** : `lecteur.volume` et `video.volume` (réglettes de volume, voir le LISEZ-MOI du site).
- **Mode d'emploi et notes de version** à jour (`page=aide` : « Rédiger les pages légales », les réglettes, le mode `?debug` ;
  `page=versions` : 1.4).
- **Essais** : `php pupitre/tests/pages-site.php` (33 contrôles, sans base : conversion, zones, repères des pages, textes de
  départ) ; partie `pages` de `recette.py` (28 contrôles : écran, rédaction, aperçu, journal, publication, rendu sur le site dans
  les deux langues, page vidée).
- **L'outil d'analyse des bandes-son est rangé dans Pupitre** (`pupitre/outils/analyse-bande-son.py`, dossier interdit au web ;
  `analyse_script()` dans `inclus/taches.php`). Il était dans `outils/`, à la racine du site, que le paquet de déploiement ne
  dépose pas : en ligne, la Playlist répondait « outils/analyse-bande-son.py est introuvable dans le site » et aucune analyse ne
  pouvait se faire. Il part désormais avec Pupitre. L'écran ne propose plus de lancer une commande à la main : son résultat
  n'était lu par personne (`musiques.piste` restait vide). Sans python3 ni ffmpeg sur un serveur, un titre se publie sans analyse :
  la musique se joue, la nuée ne la suit pas. Administration › Réglages affiche les versions trouvées (`analyse_versions()`) :
  l'outil est écrit pour Python 3.9 et ffmpeg 8, et un ffmpeg ancien (4.x) n'a pas son filtre `aspectralstats`.
- **Médias par adresse : des refus qui s'expliquent** (`inclus/medias.php` : `adresse_media_type()`, `adresse_service_illisible()`).
  Le site ne lit qu'un lien YouTube ou un fichier. Une page Vimeo, Dailymotion, Google Drive, Dropbox… sans fichier au bout, ou un
  lien YouTube qui n'est pas une vidéo (chaîne, liste), est refusé avec la raison, même si le type « vidéo » est choisi à la main :
  il donnait un bloc vide sur le site. Blocs visuels › « Ajouter un élément à ce bloc » porte désormais la liste « Type du média à
  cette adresse » (le message demandait de préciser le type, l'écran ne le permettait pas) ; un média de la médiathèque ET une
  adresse donnés ensemble sont refusés (« deux sources »), au lieu que l'adresse l'emporte en silence.

## Évolutions du 03/12/2026 (après-midi) : presse en masse, phrase de l'ouverture

- **Actions en masse sur la collection de la presse** (`pages/presse/liste.php`, action `lot`, formulaire `#lot-presse`
  en `data-lot="sel[]"`, cases de chaque ligne reliées par l'attribut `form`) : Publier, Dépublier, Mettre à la une,
  Retirer de la une, Ajouter à l'accueil, Retirer de l'accueil. Les cases sont dans une première colonne du tableau
  (`.tableau__case`) : les essais `recette.py` lisent le média en colonne 1 et l'état en colonne 6. « Ajouter à l'accueil »
  prend les articles dans l'ordre de la collection et les place après le dernier rang (`accueil_composer()`, un seul
  enregistrement au journal). Un geste qui ne change rien le dit (« Rien à changer »). 300 articles au plus par geste.
  **Un filtre ou une recherche du tableau décoche les lignes qu'il masque** (`pupitre.js`, `appliquer()`), et `casesDe()` ignore
  les lignes `tr[hidden]` : « Tout cocher » ne coche que ce qui se voit. La page ne se recharge pas (`data-vivant`).
- **Interrupteur de la phrase de l'artiste en ouverture** : réglage `citation_phrase` (`« 0 »` la masque, tout autre état,
  y compris jamais réglé, la montre ; `citation_phrase_active()` dans `inclus/site/export.php`). La case est sur l'écran du
  bloc (Site internet › Blocs › Ouverture, `pages/blocs/bloc.php`, au-dessus du texte ; le champ caché `phrase_presente`
  signale que la case figurait dans le formulaire). Exporté dans `data/site.js` (`citations.phrase`, booléen), lu par
  `rendreCitations()` (`js/sections.js` : sans réglage connu, la phrase paraît) et par le repli sans script
  (`repli_citation()` reçoit un champ vide quand elle est masquée). Rien n'est effacé : le texte et ses traductions restent.
  **Pourquoi** : effacer le texte de référence (l'anglais) laissait sa traduction française publiée, donc le français
  réapparaissait sur le site ; et sans phrase ni article « à la une », l'ouverture est vide, c'est voulu.
- **Rappel de règle** : seules les cases « À la une » alimentent les citations qui tournent en ouverture (leur citation
  principale). « Sélectionné pour la page d'accueil » et « Rang sur l'accueil » règlent uniquement les vignettes de la section
  Presse de l'accueil ; le rang ne compte que si l'article est sélectionné, du plus petit au plus grand, puis par identifiant.
- **Essais** : `recette.py presse citations versions` (49 contrôles sur la copie de répétition), dont la nouvelle partie
  `presse_masse` (cases, six gestes, filtre qui décoche, « Tout cocher » limité aux lignes visibles, état d'origine rétabli)
  et le contrôle de l'interrupteur (export, écran du bloc, repli) ; publication de bout en bout éprouvée : phrase masquée,
  aucune citation sur le site, en français comme en anglais ; montrée, une.
- **Notes de version** 1.4 : deux évolutions et une correction de plus (`pages/aide/versions.php`).

## Évolutions du 03/12/2026 (soir) : Pupitre 1.5, migration 021

Retours de qualification fonctionnelle, Metricool en écriture, suivi de l'IA. Détail des règles dans `docs/technique/`.

- **Journal sans valeur sensible** : `journal_masquer()` (`inclus/journal.php`, `JOURNAL_MASQUES`) remplace par « (masqué) » ou
  « (vide) » la valeur des champs `mot_de_passe`, `jeton`, `jeton_hache`, `cle_api`, `secret`. Avant, passer un compte au rôle
  « artiste » écrivait l'ancienne empreinte au journal. La migration 021 nettoie les lignes existantes.
- **Export pour un autre poste** (`sql/mise-a-jour.php`, `sql/installer-serveur.php`) : `journal` et `appels_ia` arrivent vides.
- **Consommation de l'IA** (`inclus/ia_conso.php`, `pages/reglages/ia.php`, page `ia`, droit `reglages`) : totaux de `appels_ia`
  par mois, service, modèle et jour ; colonne `recherches` (recherches sur le web d'un appel, notée par `ia_chercher()`) ; coût
  **estimé** d'après des tarifs saisis à l'écran (réglage `ia_tarifs`, JSON : prix du million de jetons lus et écrits par modèle,
  prix de mille recherches, devise, budget mensuel) ; export CSV. Pupitre ne connaît aucun prix : sans tarif, pas de coût. Un
  modèle sans tarif est compté en jetons. Aucun appel n'est jamais bloqué par le budget : c'est un repère.
- **Point de l'équipe** (`inclus/point_equipe.php`, `pages/communication/point.php`, page `point`, droit `communication`) : mail
  interne programmé. Réglage `point_equipe` (JSON : actif, jour 1-7, heure, mois, destinataires, rubriques) ; `point_equipe_le` :
  date du dernier envoi programmé. Rubriques (`POINT_RUBRIQUES`) : dates des N prochains mois (toutes les dates non annulées,
  statut affiché, « ne pas diffuser » pour un embargo), publications prévues sous sept jours, alertes prioritaires. Envoi par
  `point_lancer()` dans `travaux_reguliers()` : le jour dit, à partir de l'heure dite, une fois ; pas de rattrapage le lendemain.
  Un mail par destinataire, par `envoyer_mail()` (option nouvelle `corps_html` de `mail_gabarit()`), nature de courrier `point`.
  Depuis la 1.9 (13/12/2026), ses textes (objet, titre, introduction, fin, bouton) se saisissent sur son écran : `point_textes()`.
- **Mode test des mails, version 1.9 (13/12/2026)** : réglage `mails_mode` (Réglages, carte « Mails et lettre : Mailjet »),
  comme le mode des comptes sociaux. En mode test : « [test] » en tête de l'objet de chaque mail (`mail_objet()`), la lettre ne
  part qu'à la liste de test, les inscriptions du site entrent dans la liste de test (`inscription_liste()`,
  `lettre_inscrits.mailjet_liste`, migration 027). Une lettre envoyée à la liste de test porte « [test] » quel que soit le mode.
  Publications : « #test » à la fin du texte envoyé à Metricool en mode test (`publication_texte_envoye()`), jamais vers les
  vrais comptes. Essais : `tests/mailjet-campagne.py`, `tests/metricool-ecriture.py` (`PHP_CLI` à donner), `recette.py mode_test`.
- **Statistiques du site, version 1.9 (13/12/2026)** : `inclus/analytics.php` lit Google Analytics 4 (Data API,
  `batchRunReports`) par un compte de service ; page `statistiques` (`pages/site/statistiques.php`, droit `site.voir`), au menu
  Site internet. Lecture seule, un appel par lecture, résultat gardé une heure dans `stockage/cache/`. Pupitre ne pose aucun
  traceur : la balise de mesure du site et le consentement qu'elle demande sont une autre affaire. Essais : `tests/analytics.py`
  contre `tests/faux-analytics.py` ; jamais éprouvé contre le vrai Google à ce jour. **Retiré en 1.12** : voir plus bas.
- **Statistiques du site par Metricool, version 1.12 (17/12/2026)** : `inclus/frequentation.php` lit la fréquentation du site
  dans Metricool (`/stats/timeline/{PageViews,SessionsCount,Visitors}`, `/stats/distribution/{referers,sources,country}`,
  `/stats/rt/values`, `/v2/analytics/web/inactivity` ; noms relevés dans l'application de Metricool), toujours dans la marque
  des vrais comptes ; huit appels par lecture, gardés une heure dans `stockage/cache/frequentation-*.json`. La mesure : le traceur
  de Metricool, sans cookie, écrit par la publication dans la zone MESURE (réglage `mesure_metricool`, `inclus/site/mesure.php`),
  chargé sans bandeau ; la balise Google reste derrière le bandeau de consentement et se lit dans Google Analytics. Le code
  de suivi se colle en script ou en image (`c3po.jpg?hash=…`, la variante sans JavaScript de Metricool) : seul le hash est gardé,
  le site reçoit toujours le script (`be.js` envoie la même image, avec l'adresse de la page, la fenêtre et la provenance). La
  migration 031 pose le hash de la marque « Pierre Bleuse » (`14f53e72c363110b5caffae206c85ce2`) si le réglage est vide.
  `inclus/analytics.php`, `GA_PROPRIETE` et `GA_CLE` sont retirés. Essais : `tests/frequentation.py` contre `tests/faux-metricool.py`.
- **Zones de dépôt sur le domaine du site, version 1.12** : la porte `upload/?z=…` (voir « Zones de dépôt »), le lien
  `depot_adresse()` construit sur le réglage « Adresse du site » (`depot_porte()` ; en développement, à côté de Pupitre), 50 Mo
  par fichier, WeTransfer vers `DEPOT_ADRESSE_GROS` au-delà (page et mail, variable `{{gros}}`), ancienne porte en 410, zones
  fermées par la migration 031 et rouvertes sous un nouveau jeton (fiche du concert, « Espaces médias » un par un ou en masse).
  `fabriquer-paquet.py` emporte le dossier `upload/`. Essais : `tests/nouveautes.py depot`, `tests/recette.py espaces`.
- **Atelier de la nuée, version 1.12** : couleur des points (automatique, ou choisie : la nuée rendue sert de masque,
  `peindreColore()` dans `ressources/js/nuee-visuel.js`) et nombre de points (le réglage `densite` du site, remplacé pour le
  rendu seulement, curseur logarithmique). Le moteur du site (`js/nuee.js`, `js/parametres.js`) n'est pas touché. Essais :
  `tests/nuee.py`.
- **Mails, version 1.9 (13/12/2026)** : un seul gabarit pour tous les mails, à la charte du site (`mail_gabarit()`,
  `mail_charte()` dans `inclus/mail.php` : couleur de fond, logo et polices du site, pied fixe « Mail powered by Pupitre for… /
  Pupitre is a solution developed by Carrel Communication »). Les textes ne sont plus dans le code : registre `MAILS`
  (`inclus/mails_textes.php`), saisie sur la page `mails` (`pages/reglages/mails.php`, droit `reglages`), réglage `mails_textes`.
  `mail_textes($cle, $variables, $langue)` rend les textes prêts à partir. Aucune migration : sans saisie, le texte d'origine sert.
  Les polices ne se chargent dans une messagerie que si le site les sert avec `Access-Control-Allow-Origin`
  (`assets/polices/.htaccess`).
- **Metricool en écriture** (`inclus/metricool_ecriture.php`) : `publication_envoyer_metricool()` (POST `/v2/scheduler/posts`),
  `publication_retirer_metricool()` (DELETE). Réglage `metricool_ecriture` : `''` arrêtée (défaut), `test` (seulement en mode
  test), `reel`. Réseaux : Instagram, Facebook, LinkedIn. Colonnes `communications.metricool_le`, `metricool_etat`. Les visuels
  partent par une adresse signée (`media-public.php`, `media_signature()`, sept jours) ; d'un poste non joignable depuis
  Internet l'envoi avec visuel est refusé (`adresse_du_poste()`). Jamais d'envoi automatique. **Éprouvé contre le faux Metricool
  seulement** (`tests/metricool-ecriture.py`, `tests/faux-metricool.py`) : à essayer sur la marque de test.
- **Comptes sociaux** (`pages/communication/comptes_sociaux.php`, page `comptes_sociaux`) : mesures des comptes lues par
  `/v2/analytics/timelines` (`METRICOOL_COMPTES` : réseau → mesure → sujet, mesure de Metricool, nature « niveau » ou « flux »),
  rangées dans `comptes_sociaux_mesures`, relevées avec la tâche `metricool_releve` (chaque nuit, ou « Relever maintenant »).
  La clé qui porte la valeur d'un point n'étant pas documentée, `mesure_lire_valeur()` est tolérante. YouTube n'est pas relevé.
- **Résultats d'une publication** : carte « Résultats » sur la fiche d'une action (`publication_resultats()` : la ligne de
  `posts_sociaux` rapprochée de l'action).
- **Envoi d'une lettre par Mailjet** (`inclus/mailjet_campagne.php`, migration 022, carte « Envoi par Mailjet » de la fiche
  d'une lettre) : brouillon de campagne (`POST /v3/REST/campaigndraft`), contenu (`/detailcontent`), essai (`/test`),
  programmation (`/schedule`), envoi (`/send`), annulation (`DELETE /schedule`), état (`/status`). Réglage `mailjet_envoi` :
  `''` arrêté (défaut), `test` (liste de test seulement, réglage `mailjet_liste_test`), `reel` (aussi la liste des abonnés,
  `MAILJET_LISTE_ID`). Colonnes `communications.mailjet_brouillon`, `mailjet_liste`, `mailjet_etat`, `mailjet_le`. Refus :
  pas de mise en page, objet vide, marque de Pupitre non remplie, pas de `[[UNSUB_LINK_…]]` (sauf pour un essai), lettre déjà
  partie ou programmée. `MAILJET_URL` n'est admise que vers `127.0.0.1` (`mailjet_base()`). `lettres_envois_verifier()`
  (travaux réguliers) relit chez Mailjet les lettres programmées dont l'heure est passée. **Éprouvé contre un faux Mailjet
  seulement** (`tests/faux-mailjet.py`, `tests/mailjet-campagne.py`, 25 contrôles). Le champ `Sender` de la création est rempli
  du nom de l'expéditeur : la documentation de Mailjet est ambiguë (nom, ou identifiant de l'adresse) ; au premier essai réel,
  un refus sera dit tel quel.
- **Modèles de lettre** : règle `<!-- si-vide:zone --> … <!-- /si-vide -->` (`lettre_rendre()`), le pendant de `si:`.
- **Concerts** : `concert_dupliquer()` (`inclus/agenda.php`, bouton « Dupliquer » de la fiche) copie la fiche, les dates, le
  programme, les participants, les orchestres et les traductions ; la copie naît dépubliée, toutes ses dates « connues », sans
  lien source ni embargo (rien ne sort sur le site sans une nouvelle annonce). La liste (`pages/agenda/liste.php`) s'ouvre sur
  la période `prochains` : à venir d'abord (croissant), puis « Les concerts passés » des trois derniers mois (décroissant,
  `CONCERTS_PASSES_MOIS`), puis « Voir tous les concerts » (`periode=tout`, même ordre). Les autres périodes restent chronologiques.
- **Ton d'un article** (`inclus/ton.php`, consigne `inclus/consignes/ton.md`, tâche `ton_analyse`) : positif, neutre, négatif à
  l'égard de l'artiste, sur `veille` et sur `articles` (colonnes `ton`, `ton_origine`, `ton_confiance`, `ton_raison`, `ton_le`).
  À la main (`ton_poser()`) ou par l'IA (`ton_analyser()` : lots de 8, 80 éléments au plus, sortie contrainte à trois valeurs et
  contrôlée ; `ton_matiere()` donne le titre, le média et le texte disponible, et relit la page d'un signalement trop court).
  Un par un ou en masse (barres `data-lot` de la veille et de la presse). **Un ton posé à la main n'est jamais remplacé par
  l'IA.** Classement interne : rien ne sort sur le site. Dixième service d'IA.
- **Site** : libellé `ouverture.demarrer` (« Click to start »), réglable sur le bloc Ouverture ; classes
  `orchestres-zone--<zone>` dans le repli des orchestres. Voir le LISEZ-MOI du site.
- **Essais** : parties `ia` et `point` de `recette.py` ; `metricool-ecriture.py` (27 contrôles) ; `tests-site.py` adapté au
  niveau de départ de 40 %.

## Évolutions du 05/12/2026 : Pupitre 1.6 (aucune migration)

Deux demandes : expliquer les statuts dans le mode d'emploi, enrichir les fiches de concert avec l'IA par cases à cocher.

- **Mode d'emploi, chapitre « Les statuts et ce qu'ils veulent dire »** (`pages/aide/aide.php`, section `#statuts`, entrée du
  sommaire `statuts`). Un tableau par objet : le mot affiché, son sens, ce qui le fait changer. Objets couverts : date de concert,
  concert, article de presse, action de communication (statut, contrôle de la parution, envoi Metricool et Mailjet), traduction,
  extrait de l'agence et ses lignes, signalement de la veille et source suivie, compte de réseau, information trouvée par l'IA,
  alerte, aperçu et validation, zone de dépôt et fichiers, inscrit à la lettre, mail envoyé, média, bande-son, bloc, langue, site,
  compte, note de l'artiste, tâche de fond. **Les libellés viennent des constantes du code** (`STATUTS`, `STATUTS_SENS`,
  `STATUTS_COMMUNICATION`, `CONTROLE_CODES`, `ETATS_TRADUCTION`, `NATURES_IMPORT`, `STATUTS_VEILLE`, `MENTIONS_VEILLE`,
  `ETATS_COMPTE`, `NIVEAUX_ALERTE`, `DECISIONS_APERCU`, `STATUTS_DEPOT`, `INSCRIPTION_STATUTS`, `INSCRIPTION_MAILS`,
  `STATUTS_ENVOI`, `TYPES_RETOUR`, `TONS`) : renommer un statut dans le code le renomme dans la notice. Les puces écrites en dur
  dans un écran (import, blocs, bandes-son, inscrits) sont recopiées à la main : à tenir si l'écran change.
- **Concerts › « Enrichir avec l'IA », en masse** (`pages/agenda/liste.php`). Chaque ligne de la liste a une case (colonne de tête,
  `form="lot-concerts"`, valeur = identifiant du concert ; un concert à plusieurs dates a une case par date et n'est cherché qu'une
  fois). Le bouton dépose une tâche de fond `objet_infos` par concert : la même recherche que « Chercher les infos avec l'IA » de la
  fiche (`inclus/ia_objets.php`, jusqu'à six recherches sur le web par concert). Règles :
  - **rien n'entre dans une fiche** : les trouvailles vont dans `propositions_ia` (état `propose`) et attendent sur la fiche ;
  - sont **laissés de côté**, et l'écran le dit : une fiche déjà complète, une fiche dont des infos attendent déjà d'être relues
    (une nouvelle recherche les remplacerait), un concert dont la recherche est déjà demandée ;
  - **huit concerts au plus par envoi** (`CONCERTS_INFOS_LOT`) : un passage des tâches de fond mène dix tâches, et chaque recherche
    a un coût ; les concerts en trop ne sont pas pris, l'écran le dit ;
  - la liste porte deux puces : « infos de l'IA à relire » (lien vers la carte `#infos-ia` de la fiche) et « recherche de l'IA en
    cours » ;
  - si des recherches attendent depuis plus de trente secondes sans qu'aucune tâche ne tourne (poste sans cron), **l'ouverture de
    la liste relance les tâches de fond** ;
  - sans clé d'IA : message d'erreur, aucune tâche déposée. La demande en masse est écrite au journal.
- Feuille de style : `.tableau--agenda.tableau--cochable` (une colonne de plus, en table comme en fiches sur petit écran),
  `a.puce`, `.aide-statuts`.
- Essais : `tests/recette.py concerts_masse` (27 contrôles, fausse IA, second serveur de la copie qui porte la clé d'essai) et
  `tests/recette.py statuts`.

## Rôles

Les droits sont dans un seul fichier, `inclus/droits.php`, et vérifiés côté serveur à chaque page
et à chaque action.

| Rôle | Qui | Droits |
|---|---|---|
| Pilote | Carrel, direction du projet | tout : réglages, comptes, validations, publication |
| Éditeur | équipe Carrel | agenda, fiches, annuaire, contenus, médias, validation des imports, pilotage de la communication. Ni réglages, ni comptes, ni publication |
| Artiste | l'artiste | sa vue, en lecture. Une action : laisser une note sur un concert |

L'agence entre par adresse et mot de passe (douze caractères au moins). L'artiste entre par un
lien à usage unique reçu par mail, valable quinze minutes. Cinq échecs en un quart d'heure
bloquent l'adresse et le poste pendant ce quart d'heure.

## Agenda

Le statut se règle par représentation, avec une action pour tout le concert.

| Statut | Sens | Sur le site |
|---|---|---|
| Connue | dans l'extrait de l'agence, pas encore annoncée par l'organisateur | non |
| Sous embargo | annonce prévue à une date fixe (obligatoire) | non, alerte à l'échéance |
| Annoncée | annoncée par l'organisateur, lien source obligatoire | à la prochaine publication |
| Publiée | présente dans la dernière publication | oui |
| Annulée ou reportée | raison obligatoire | retirée à la prochaine publication |

« Publiée » est posé par la publication, jamais à la main. Les dates passées et publiées restent
dans l'agenda du site. Indépendamment du statut de ses dates, un concert entier se **dépublie**
(il quitte le site, rien n'est supprimé) et se republie d'un bouton. « À la une » le met en
avant ; sa description et sa revue de presse nourrissent sa fiche, qui s'ouvre sur
`concerts.html` (adresse `concerts.html#c-<identifiant>`) quand le concert n'a pas de page chez
l'organisateur. Les dates et les heures sont celles de la salle, jamais converties ; le
fuseau de la salle ne sert qu'à afficher l'heure de l'artiste sur le tableau de bord.

## Publication

L'écran « Le site » montre la dernière publication et les écarts entre Pupitre et le site, fichier
par fichier, avec les lignes qui changent. « Publier » :

1. sauvegarde les fichiers qui vont être remplacés dans `stockage/publications/<date>/` ;
2. copie dans `assets/pupitre/` les médias employés qui n'y sont pas encore ;
3. écrit les fichiers de `data/`, les zones de repli des pages entre leurs repères et le numéro
   de version `?v=` des scripts. Chaque fichier est écrit à côté, puis renommé. Si une écriture
   échoue, tout est remis en place ;
4. passe les représentations annoncées à « publiée ».

« Revenir à la publication précédente » remet les fichiers sauvegardés et rend leur statut
« annoncée » aux représentations que cette publication avait publiées. Les contenus de Pupitre ne
changent pas : les écarts réapparaissent. Un média copié reste dans `assets/pupitre/`.

Un fichier dont les données sont les mêmes mais l'écriture différente (retraits, ordre des clés)
n'est pas compté comme un écart ; il est réécrit à la publication suivante. C'est le cas de
`data/agenda.js` et de `data/agenda.json` à la première publication.

Le HTML statique des pages est écrit dans la langue de la première visite (voir « Langues et
traductions »). Quand aucun contenu n'a changé mais qu'une feuille de style ou un script du site a
été modifié à la main, « Renouveler la version des fichiers » donne aux pages un nouveau numéro
`?v=`, pour que les navigateurs rechargent ces fichiers.

Sur le poste de travail, la mise en ligne (envoi vers le serveur, git) reste manuelle ; sur le serveur, « Publier »
écrit dans le dossier servi et le site est à jour aussitôt (`publication_suite()`, message de l'écran « Le site »).

## Import de l'extrait de l'agence

1. Dépôt d'un PDF, d'un tableur (`.xlsx`, `.csv`) ou d'un texte collé. Le fichier reste dans
   `stockage/imports/`.
2. Lecture en tâche de fond. L'IA rend des engagements dans un JSON que le code contrôle. Un
   échec de contrôle donne une seule relance, puis une erreur lisible.
3. Comparaison avec l'agenda, par le code : nouvelles dates, dates modifiées, programmes changés,
   annulations annoncées par le document, dates de l'agenda absentes du document. Rapprochement
   sur la date et l'ensemble : un concert déjà présent n'est jamais créé une seconde fois. Un cas
   douteux (même jour avec un autre ensemble, même ensemble à trois jours près) est présenté à la
   main.
4. Contrôle : lieu, ville ou heure manquants, date hors saison, date passée, doublon probable.
5. Validation ligne par ligne ou en bloc, avec correction possible et vue des différences. Une
   date validée entre dans l'agenda au statut « connue ». L'orchestre est reconnu parmi les fiches
   de l'annuaire ; s'il n'est pas sur la carte du monde, la fiche du concert et le tableau de bord
   le signalent.
6. « Proposer les traductions des concerts » : les traductions manquantes sont proposées par
   l'IA, à valider dans « Langues et traductions ».

Deux cas se distinguent. Une **annulation annoncée** (le document dit « annulé ») : valider marque
la date « annulée ». Une **date absente** du document : rien ne l'annule ni ne la dépublie
d'office, un extrait pouvant être partiel ; la refuser la garde, la valider l'annule. Rien ne
change dans l'agenda sans validation, et tout reste faisable à la main.

Les consignes sont dans `inclus/consignes/lecture-extrait.md`. Lire un extrait déjà déposé, depuis
le terminal, sans afficher son contenu :

```
php pupitre/tests/extrait.php nom-du-fichier.pdf
```

## Revue de presse : importer un article par son adresse

« Revue de presse », « Nouvel article », carte « Préremplir à partir de l'article ».

1. On donne l'adresse de l'article. Pupitre lit la page lui-même, comme un lecteur sans abonnement
   (`page_recuperer()`, dans `inclus/ia_services.php`) : `http` et `https` seulement, jamais une
   machine du réseau interne, redirections recontrôlées une à une, taille et durée bornées. Aucun
   accès réservé n'est contourné.
2. Sans IA, le programme relève ce que la page déclare : titre, média, auteur, date, langue,
   adresse canonique, image (balises Open Graph, données structurées, balises meta). Le média est
   cherché dans le référentiel, par son nom puis par son site.
3. L'IA structure le reste : type d'article, chapeau et résumé dans chaque langue du site,
   citations, concerts et albums concernés, ce qui reste incertain.
4. Le programme recontrôle : **une citation n'est gardée que si elle se retrouve mot pour mot dans
   le texte de l'article** ; une relation n'est gardée que vers un concert ou un album qui existe.
5. Le formulaire de l'article s'ouvre prérempli. Rien n'est enregistré tant qu'il n'est pas relu
   et créé : on choisit la citation principale, on garde ou on retire les autres, on coche
   « formulation vérifiée », on corrige les traductions. Un doublon (même adresse, même adresse
   canonique, ou même média avec le même titre ou la même date) est signalé dès la lecture.

Si la page ne se laisse pas lire (accès réservé, page écrite par un script), on colle le texte de
l'article : l'analyse porte alors sur ce texte. L'image que propose la page n'est jamais
téléchargée ; gardée par son adresse si on le demande, elle entre « droits à confirmer » et ne
paraît qu'une fois ses droits validés sur sa fiche. Une citation reste dans sa langue et dans sa
formulation ; sa traduction est un champ à part, que le site présente comme une traduction.

## Intelligence artificielle

### Configurer l'API Anthropic

1. Créer une clé dans la console d'Anthropic, pour un espace de travail réservé à Pupitre.
2. L'écrire dans `pupitre/.env`, sur le serveur seulement :

   ```
   ANTHROPIC_API_KEY=…
   ANTHROPIC_MODELE=
   ```

   `ANTHROPIC_MODELE` vide : `claude-opus-5-5`. `.env` n'est pas commité et n'est pas servi par le
   web. La clé ne sort ni dans une page, ni dans un journal, ni dans un message d'erreur ; elle
   n'atteint jamais le navigateur.
3. Vérifier : « Réglages » affiche « IA : clé renseignée » et le modèle. Le bas du « Journal »
   (pilote) liste chaque appel : objet, modèle, jetons, durée, issue, jamais le contenu.
4. Installer le cron des tâches de fond sur le serveur (plus haut) : la lecture d'un extrait ou
   d'un article et les traductions par lots y tournent.

Sans clé, ou si l'API ne répond pas, chaque écran le dit et tout reste faisable à la main : les
formulaires ne dépendent pas de l'IA.

### Un service commun

`inclus/ia.php` est le seul endroit qui parle à l'API (`ia_appeler()`), en cURL : réponse
contrainte par un schéma JSON, lue en flux, trois essais en cas d'erreur passagère, repli sur un
autre modèle si les filtres de sécurité refusent la demande. `ia_structure()`
(`inclus/ia_services.php`) y ajoute le contrôle de la réponse par le programme et une seule
relance. Les consignes sont des fichiers, un par service, dans `inclus/consignes/`.

| Service | Où | Ce qui est fait sans IA d'abord | Ce que l'IA propose |
|---|---|---|---|
| Import des concerts | « Import des concerts » | comparaison à l'agenda, contrôles, reconnaissance des orchestres | les engagements lus dans le document |
| Lecture d'un article | « Nouvel article » | métadonnées de la page, média, doublons, contrôle des citations | résumé, citations, type, relations |
| Traduction | « Langues et traductions », import des concerts | reprise d'une traduction déjà validée pour le même texte ; textes déjà jugés sans traduction propre | les traductions manquantes, à valider |
| Géolocalisation | « Orchestres » | coordonnées d'une ville déjà connue de Pupitre | les coordonnées d'une ville inconnue, à vérifier sur la carte |
| Infos d'un concert ou d'un album | fiche du concert ou de l'album, création | ce qui manque à la fiche (`infos_manques()`) | salle, billetterie, programme, label, liens d'écoute… avec leur source, à reprendre ou écarter |
| Texte d'une publication | fiche d'une publication, « Prévoir » | le texte de repli du modèle | le texte de chaque réseau, en anglais, d'après la fiche du concert |

Règles communes : ce qui vient d'un document ou d'un site est une donnée à analyser, jamais une
consigne ; une proposition préremplit un formulaire ou attend une validation ; une traduction
validée n'est jamais remplacée. Les paroles de l'artiste (sa citation, son mot sur un album) et
les citations de presse ne sont pas traduites par lots : elles se demandent une à une, ou se
traduisent à la main.

## Alertes

Chacune a un niveau (voir « Tableau de bord et notifications »). Recalculées après chaque
modification et chaque nuit : anomalie technique (tâche de fond interrompue, site introuvable) ;
concerts annoncés sans communication ; action de communication à préparer ou en retard ;
publication programmée KO sur Metricool, ou dont la parution n'a pas pu être contrôlée ; embargo
qui se lève dans la semaine ; représentation à venir sans salle, ville
ou heure ; représentation annoncée sans lien source ; concert à moins de 21 jours dont la fiche
est incomplète ; embargo arrivé à échéance ; date passée restée « connue » ; doublon probable
(agenda, annuaire) ; orchestre d'un concert absent de la carte du monde ; album sans lien d'écoute
ni de commande ; article sans citation ; citation à vérifier ; exemples de maquette encore dans la
revue de presse ; écart entre Pupitre et le site ; dernier extrait importé il y a plus de
30 jours ; contenu du site resté vide. « Traiter » mène à l'écran où corriger, « Reporter » cache
l'alerte une semaine, « Ignorer » la cache tant que son sujet ne change pas.

## Vérifier

| Commande | Ce qu'elle prouve | Base |
|---|---|---|
| `sh outils/syntaxe.sh` | aucun script du site n'a d'erreur de syntaxe | non |
| `php pupitre/tests/repli.php` | le HTML statique régénéré est identique aux pages, à l'octet près | non |
| `php pupitre/tests/equivalence.php` | une publication ne changerait rien au contenu du site | oui |
| `php pupitre/tests/annonce.php` | le site ne reçoit que les représentations annoncées ; règles des statuts | oui, rien n'est écrit |
| `php pupitre/tests/import.php` | contrôle du JSON, comparaison, annulation annoncée, contrôle, validation, confidentialité des journaux, sur un extrait fictif et sans appel à l'IA | oui, rien n'est écrit |
| `php pupitre/tests/article.php` | lecture d'un article : refus des adresses du réseau interne, métadonnées d'une page, citations retrouvées mot pour mot, doublons ; sans réseau et sans appel à l'IA | oui, rien n'est écrit |
| `php pupitre/sql/migrer.php --etat` | toutes les migrations sont passées | oui |
| `python3 pupitre/tests/parcours.py` | dans Chrome : chaque écran, parcours complet (citation, album, concert annoncé, publication, vérification sur le site, retour en arrière), droits des trois rôles, vue de l'artiste à 390 px et au clavier | oui, remise en état à la fin |
| `python3 pupitre/tests/interface.py` | dans Chrome : le cadre (menu, tiroir, notifications, compte, recherche), le pilotage de la communication de bout en bout, les tableaux de 320 à 1440 px (aucune colonne écrasée, fiches empilées à l'étroit), l'accessibilité de trente écrans à 1440 px et à 320 px | oui, remise en état à la fin |
| `python3 pupitre/tests/nouveautes.py` | dans Chrome, avec de vrais gestes de souris : glisser-déposer (accueil de la presse, mise en page du tableau de bord), fiche album, aperçu du site et procès-verbal de validation, zone de dépôt (dépôt réel d'une photo, refus d'un faux fichier), puis Metricool, veille et courrier sur de faux services locaux (`tests/faux-services.py`), jamais sur les vrais ; règles de préparation (mise en service, annonces, lettres, visuels d'une publication, propositions de l'IA sur une fausse API locale) ; publication sur plusieurs réseaux en une fois (création, visuels répartis par format, réseau ajouté, date reportée, visuels générés d'après le gabarit, textes adaptés par l'IA) ; infos d'un concert ou d'un album cherchées par l'IA (`infos`) ; modèles de publication, « Prévoir » d'un geste, visuels générés, modèles de lettre et composition (`modeles`) ; contrôle de la parution à l'écran, sur un faux Metricool et un second serveur web réglé pour lui : carte « Contrôle de la parution », « Contrôler maintenant », verdicts, date de publication remplie toute seule, alerte « Publication KO » (`controle`) | oui, remise en état à la fin |
| `python3 pupitre/tests/controle.py` | le contrôle de la parution des publications, en ligne de commande, sur un faux Metricool pilotable (`tests/faux-metricool.py`) : publication retrouvée, à confirmer sur le téléphone, en erreur, bloquée, en brouillon, au texte modifié, remplacée, introuvable ; échec de l'API (jamais un KO), cadence, fuseaux, alertes, jeton absent de toute trace. Il se déclare passé si un vrai jeton Metricool est dans `.env` | oui, remise en état à la fin |
| `RACINE_ESSAI=<copie> SITE_URL=<adresse> python3 pupitre/tests/recette.py` | dans Chrome, sur une copie de répétition : la recette du 02/12/2026 (menu, actions en masse et compteurs du tableau de bord sans rechargement, notifications par type, veille, collection de la presse triée et filtrée, galerie de vidéos avec dépôt de plusieurs fichiers, citations, inscription directe, page « Nouveautés ») | oui, sur la copie ; remise en état à la fin |
| `php pupitre/tests/pages-site.php` | sans base : les pages légales rédigées dans Pupitre (conversion du texte simple, ce qui ne passe jamais, zones par langue, repères des trois pages, textes de départ de la migration 020) |
| `RACINE_ESSAI=<copie> python3 pupitre/tests/sources-lettre.py <adresse>` | sources suivies de la veille et inscriptions à la lettre, sur de faux services locaux (`ESSAIS_RESEAU_LOCAL=1` dans le `.env` de la copie : `tests/article.php`, qui prouve le refus des adresses locales, se passe alors de ce réglage) | oui, sur la copie |
| `python3 outils/temoin.py capturer dossier`, puis `comparer` | le rendu du site, section par section, face à un témoin | non |

`tests/annonce.php` et `tests/import.php` travaillent dans une transaction annulée à la fin.
`tests/parcours.py` crée trois comptes d'essai en `.test`, publie, revient en arrière, vérifie avec
git que le site n'a pas changé, et retire ses comptes. Les deux essais de navigateur retirent ce
qu'ils ont créé, mais le journal en garde la trace (note, concert et actions « d'essai ») : il
n'est jamais retouché, même par un essai. Le site s'ouvrant en anglais, les essais
qui lisent du français le demandent par `?lang=fr`. Le témoin d'avant l'intervention est dans
`docs/pupitre/captures/reference-avant-intervention-20261127/`.

## Choix faits

1. **Identifiant d'un concert.** Un concert créé dans Pupitre reçoit un identifiant tiré de son
   titre, sans date : celui du site portait la date de la première représentation, qui peut ne
   pas être annoncée. Les concerts repris gardent leur identifiant.
2. **Lien source à la reprise.** Quand le site donnait une adresse pour un événement (4 sur 18),
   elle devient la page de l'organisateur et le lien source de ses représentations. Les 14 autres
   n'ont pas de lien source : ils restent « publiés », et leur fiche le signale.
3. **Solistes de l'annuaire.** Toute personne citée dans « avec » entre comme soliste, y compris
   un metteur en scène : la liste des catégories n'a pas d'autre place pour elle. À reclasser.
4. **Carte du monde.** Un orchestre se place dans sa ville, pas dans celle du concert (arbitrage
   du 27/11/2026 : le Tokyo Symphony Orchestra est à Tokyo, même s'il a été dirigé à Kawasaki).
   La carte est une liste administrée « orchestre + ville » (`parcours_orchestres`), que l'on
   complète comme on veut. Les coordonnées viennent, dans l'ordre : d'une ville déjà connue de
   Pupitre ; d'une proposition de l'IA, à confirmer ; du point que l'on place ou déplace à la main
   sur la carte du site, reprise dans Pupitre. Aucun service de géocodage externe, aucun fichier
   de villes à tenir à jour. Une ligne non vérifiée reste « à confirmer ».
5. **Blocs visuels.** Le type du média, son module d'animation et ses réglages sont trois choses
   distinctes. Seul le média est entre repères dans le HTML ; les classes de la section sont
   posées par le script du site.
6. **Fuseau de la salle.** Déduit du pays quand il n'en a qu'un, ou de la ville quand un fuseau
   porte son nom ; sinon il reste à choisir sur la fiche (Porto, Valladolid aujourd'hui).
7. **Exemples de maquette de la presse.** Les huit faux articles sont gardés pour l'instant
   (arbitrage du 27/11/2026), dans la collection, marqués « exemple de maquette » ainsi que leurs
   médias inventés : ils se suppriment d'un bouton (voir « Avant la mise en production »).
8. **Albums et liens.** Les liens d'écoute et de commande sont des lignes à part (plateforme
   reconnue à son adresse, pictogramme, ordre) ; les deux distinctions du disque Ligeti sont deux
   objets distincts, rattachés au même album.
9. **Modèle de l'IA.** `claude-opus-5-5` par défaut, avec repli sur un autre modèle si les filtres
   de sécurité refusent la demande. Effort élevé pour la lecture d'un extrait, moyen pour un
   article et une traduction, faible pour une géolocalisation.
10. **Multilingue.** Une table de traductions générique plutôt que des colonnes par langue ; les
    anciennes colonnes `_en` sont gardées en miroir de ce qui est publié, pour que rien de ce qui
    les lisait ne casse. Elles pourront être retirées par une migration ultérieure.
11. **Fiche d'un concert sur le site.** Un panneau dépliable dans `concerts.html`, adressable par
    son ancre, plutôt qu'une page par concert : le site reste un jeu de pages fixes.
12. **Texte d'un article.** Le texte lu ou collé est gardé dans la base (`articles.texte_source`)
    pour recontrôler les citations ; il n'est jamais publié ni exporté.
13. **Lecture d'une page de presse.** Pupitre se présente sous son nom (`Pupitre/1.0`) et ne se
    fait pas passer pour un navigateur ; un site qui refuse la lecture est respecté, et l'on colle
    le texte.
14. **Images et médias externes.** La politique de sécurité de Pupitre (CSP) autorise l'affichage
    d'images et de médias en `https` pour prévisualiser un média externe ; aucun script externe.

15. **Interface sans bibliothèque.** Le design system est écrit à la main (une feuille de style,
    des fonctions PHP, des pictogrammes en SVG) plutôt que tiré d'un gabarit : Pupitre reste sans
    dépendance, et sa politique de sécurité n'autorise que ses propres fichiers. La police et les
    pictogrammes sont embarqués, pas chargés d'un service.
16. **Menu.** L'architecture demandée (Site internet, Carrière, Pilotage de la communication) est
    complétée de ce qui existait : blocs visuels, discographie, playlist, téléchargements, contacts
    sous « Site internet » ; annuaire sous « Carrière » ; médiathèque à part, parce qu'elle sert le
    site et la communication ; « Administration » pour le reste. « Import des concerts » n'est plus
    au menu : il s'ouvre depuis l'agenda. Depuis le 28/11/2026, l'agenda est une entrée de premier
    niveau (« Agenda concerts ») et l'ordre est : Tableau de bord, Pilotage de la communication,
    Agenda concerts, Carrière, Site internet, Médiathèque, Administration.
17. **Orchestres du monde et carte interactive** sont deux vues du même écran
    (`pages/contenus/orchestres.php`) : la collection d'un côté, les lignes de la carte de l'autre.
18. **Communication saisie à la main.** Plutôt que des écrans vides en attendant les connexions,
    un modèle simple et durable : il rend le tableau de bord éditorial utile tout de suite, et une
    plateforme connectée écrira plus tard dans la même table.
19. **État du site dans la barre du haut.** Il vient du dernier calcul des alertes, pas d'une
    comparaison de fichiers à chaque page.
20. **Pas de thème sombre.** Les jetons le permettent ; il n'a pas été demandé.
21. **Tableaux sur écran étroit.** Deux conduites, selon l'usage : les listes consultées chaque
    jour (agenda, tableau de bord éditorial, publications et lettres) s'empilent en fiches ; les
    tableaux de réglage et de référence (presse, comptes, orchestres, journal…) défilent dans leur
    cadre, comme dans le gabarit de référence. Tout empiler aurait demandé de réécrire chaque
    tableau pour un usage rare sur téléphone.

## Avant la mise en production

- **Supprimer les exemples de maquette de la presse** : « Revue de presse », « Supprimer tous les
  faux articles » (pilote : articles, citations, médias inventés ; le filtre « Exemples de
  maquette » les montre). Puis retirer
  du dépôt `data/presse-exemples.js` et `assets/presse/exemples/`, que le site ne charge plus.
- **Valider ou écarter les traductions proposées** par l'IA : « Langues et traductions », état
  « Proposées par l'IA, à valider ».
- **Confirmer les lignes de la carte du monde** restées « à confirmer » (« Orchestres »).
- **Compléter** : les liens d'écoute et de commande des albums, les fichiers de l'espace de
  téléchargement, les collaborations (trois brouillons non publiés, dont une à confirmer).
- **Droits** : confirmer les droits des médias encore « à confirmer » (médiathèque) et ceux des
  extraits ARD, ARTE et Prades.
- Retirer `<meta name="robots" content="noindex">` des pages du site au moment voulu.
- Sur le serveur : `.env` (base, clé de l'API, Mailjet), le cron des tâches de fond, les réglages
  « racine du site » et « adresse du site », puis une restauration de la base de référence.
  Le paquet de déploiement prépare tout cela : `python3 outils/paquet/fabriquer-paquet.py` écrit, dans
  `_deploy/pierre-bleuse/`, le site et Pupitre à déposer, la base d'installation sans mot de passe
  (`sql/installer-serveur.php`), la médiathèque, la page de contrôle `deploiement.php` (empreinte de chaque fichier,
  droits, protections du web) et un LISEZ-MOI. Il relève, sans rien modifier, ce qui empêche d'ouvrir le site au public.
- Sauvegarder la base et `stockage/` avant et après.

## Ce qui reste à faire

- Les contenus qui attendent Pierre Bleuse ou une validation éditoriale (section 76 du cahier des
  charges) : nouvelle formulation de la citation, morceau d'ouverture, enregistrements studio,
  notes personnelles et critiques des albums, distinctions, sélection des grands débuts et
  collaborations, confirmation du CBSO, validation des données géographiques, bleu nuit.
- Éprouver l'import des concerts sur les documents réels de l'agence, quand ils seront transmis :
  la lecture par l'IA tourne (essais sur des extraits fictifs), le format réel reste à voir.
- Renseigner Mailjet pour que les liens partent par mail ; installer le cron sur le serveur (il porte
  aussi l'invitation à déposer des images, J-2, la veille de la nuit et le relevé de la boîte).
- Relier Metricool (`METRICOOL_JETON`, `METRICOOL_UTILISATEUR`), choisir les deux marques dans les
  réglages ; relier la boîte de l'expéditeur (`IMAP_*`). Les deux connexions ont été écrites d'après
  la documentation et éprouvées sur de faux services : un premier relevé réel reste à faire.
- Zones de dépôt : sur le serveur, vérifier la taille d'envoi acceptée (écran « Images des
  concerts ») et, sous nginx, que `pupitre/stockage/` et `pupitre/.user.ini` ne sont pas servis.
  Depuis la 1.12 : la même vérification sous `https://pierrebleuse.com/upload/` (limite de nginx
  `client_max_body_size` comprise, et `upload/.user.ini` non servi), puis rouvrir les zones.
  L'envoi des fichiers vers Google Drive n'est pas fait (voir « Évolutions du 28/11/2026 »).
- Publier depuis Pupitre vers Metricool (programmer une publication) n'est pas fait : Pupitre lit,
  il n'envoie pas encore. Le client (`metricool_appeler()`) et la bascule vers la marque de test sont là.
  Le contrôle de la parution (voir « Évolutions du 29/11/2026 ») a été écrit d'après la documentation
  de l'API et éprouvé sur un faux Metricool : la forme exacte de `GET /v2/scheduler/posts`, le fuseau
  de ses dates, le délai de mise à jour des publications parues et les noms de réseau restent à
  confirmer sur un compte réel, avant de se fier aux alertes « Publication KO ».
- Lettres : la mise en page et ses zones sont faites ; la validation avant envoi et l'envoi par
  Mailjet (campagne) ne le sont pas. Les modèles de publication livrés n'ont pas d'image de fond :
  à déposer sur « Modèles de publication ». La lettre de départ est à remplacer par la mise en page
  de l'utilisateur.
- Compléter les fiches : liens source, billetteries, fuseaux de Porto et de Valladolid.
- Pilotage de la communication, seconde phase : spécifications détaillées, connexion aux réseaux
  sociaux et à l'outil d'envoi de la lettre, inscriptions. Le modèle et les écrans l'attendent.
- Éprouver l'interface sur Safari et Firefox, sur iOS et Android : les essais automatisés tournent
  dans Chrome (bureau, et téléphone émulé).
- Reportée par le cahier des charges (section 77) : la synchronisation sonore avancée entre la
  musique d'ouverture et la première vidéo. Rien n'a été développé sur ce sujet.
- Hors de cette version : plusieurs artistes, mise en ligne automatique.

## Poste de développement (relevé du 12/11/2026, inchangé le 27/11/2026)

| Outil | Version | Où |
|---|---|---|
| PHP servi par Apache | 8.3.14 | MAMP, `http://localhost:8888/` |
| PHP en ligne de commande | 8.4.1 | `/Applications/MAMP/bin/php/php/bin/php` (absent du PATH). Relevé du 28/11/2026 : sur ce poste, la version 8.3.14 de MAMP n'a que `php-cgi` ; `php_cli()` cherche de lui-même une version voisine, et les essais se lancent avec `PHP_CLI=/Applications/MAMP/bin/php/php/bin/php` |
| MySQL | 8.0.40 | MAMP, port 8889 |
| Python | 3.15.2 | `/opt/homebrew/bin/python3` |
| ffmpeg | 8.0 | `/opt/homebrew/bin/ffmpeg` |
| Chrome | pour les tests | piloté par `outils/cdp.py` (Node n'est pas installé) |
