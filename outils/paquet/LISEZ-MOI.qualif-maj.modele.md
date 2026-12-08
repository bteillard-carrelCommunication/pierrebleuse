# Préproduction Pierre Bleuse — mise à jour du site et de Pupitre (fichiers et migration), base conservée

**Paquet `{{PAQUET}}`** · fabriqué le {{DATE}} à {{HEURE}} · **MISE À JOUR d'une version déjà en ligne : les fichiers sont remplacés, la base en ligne est CONSERVÉE et migrée depuis Pupitre**

| | |
|---|---|
| **Destination** | `{{DESTINATION}}/` — le dossier `{{DOSSIER_SERVEUR}}` du conteneur mutualisé (`production.carrel-communication.com`, Apache derrière nginx, PHP 8.4.27 mesuré le 01/12/2026). Dépôt par FTP / FileZilla |
| **Environnement** | `qualif` (la préproduction) — **uniquement**. Ne rien déposer ailleurs avec ce paquet |
| **En ligne aujourd'hui** | {{REFERENCE_DESC}} |
| **Relevé du serveur** | {{RELEVE}} |
| **Ce qui change** | **{{NB_MODIFIES_REF}} fichiers écrasés, {{NB_NOUVEAUX}} nouveaux, {{NB_SUPPRIMES}} retirés**, {{NB_IDENTIQUES}} identiques ; **{{NB_MIGRATIONS_A_JOUER}} migration(s) à passer dans Pupitre** ({{MIGRATIONS_A_JOUER}}) ; `.env` à compléter : {{ENV_NOUVELLES}} ; `stockage/` et la base conservés |
| **Contenu** | le site ({{NB_SITE}} fichiers) **et** Pupitre ({{NB_PUPITRE}} fichiers) : **{{NB_FICHIERS}} fichiers, {{TAILLE}}** ; la médiathèque. **Pas de script de base** : ce paquet n'en remplace pas |
| **Version** | Pupitre {{VERSION_PUPITRE}} · site publié sur le poste en version `{{VERSION_SITE}}` · dernière migration `{{DERNIERE_MIGRATION}}` ({{MIGRATIONS}} au total) |
| **Source** | l'arbre de travail du poste, au-dessus du commit `{{COMMIT}}` (« {{SUJET_COMMIT}} »). {{NB_MODIFIES}} chemin(s) modifié(s) ou nouveau(x) non commité(s) |

> ## 🔑 Clé de ce paquet
>
> ```
> {{CLE}}
> ```
>
> Elle ouvre la page de contrôle `pupitre/deploiement.php` (étapes 3, 4 et 11). **Elle n'existe que dans ce fichier**, qui ne
> monte jamais sur le serveur : celui-ci ne reçoit que son empreinte SHA-256. Elle ne vaut que pour ce paquet ; la clé du paquet
> précédent ne marche plus dès que celui-ci est déposé.

**En bref.** Garder `pupitre/.env` et `pupitre/stockage/` de côté (0) → déposer `A_DEPOSER/` en écrasant, fichiers cachés compris (1) →
`.env` : {{ENV_NOUVELLES}} (2) → page de contrôle avec la clé, **bouton « Mettre en place »** si des fichiers diffèrent (3) → **télécharger
la sauvegarde de la base** (4) → **passer la migration dans Pupitre** (5) → **publier depuis Pupitre** (6) → réglages (7) → médiathèque (8) →
contrôles (9) → tâches de fond (10) → effacer l'outillage (11).

---

## 0. Ce qu'il faut savoir avant de commencer

- **C'est une mise à jour, pas un remplacement.** La base en ligne est gardée : elle a été travaillée depuis le dépôt précédent
  (comptes avec mot de passe, publications en version `{{VERSION_EN_LIGNE}}`). Les contenus du poste et ceux du serveur **divergent
  désormais** ; ce paquet n'y touche pas. Les fichiers `data/`, les pages HTML et `css/reglages.css` qu'il dépose viennent du poste :
  **ils sont réécrits par la publication en ligne à l'étape 6**. Entre les étapes 1 et 6, le site montre les contenus du poste.
- **La migration se passe dans Pupitre**, pas par la page de contrôle : Pupitre sauvegarde la base dans `stockage/sauvegardes/`
  puis joue {{MIGRATIONS_A_JOUER}}. Tant qu'elle attend, Pupitre n'ouvre que l'écran « Base de données ».
- **L'outillage du dépôt précédent n'est plus en ligne** (vérifié à la fabrication : voir « Relevé du serveur »). Ce paquet apporte
  le sien (`pupitre/deploiement.php`, `pupitre/deploy/`) ; **l'étape 11 l'efface**. Ne pas sauter l'étape 11.
- **Des fichiers ne se laisseront pas écraser par FTP** : ceux que le Pupitre en ligne a réécrits en publiant (ils appartiennent à
  PHP). Depuis la version 1.3, Pupitre laisse ces fichiers remplaçables : le dépôt FTP devrait cette fois les écraser. S'il en reste,
  c'est sans gravité : la page de contrôle les met en place d'un bouton (étapes 1 et 3), comme au dépôt du 02/12/2026.
- **Les droits d'écriture ont été mesurés bons au dépôt précédent** par la page de contrôle (racine, `data/`, `css/`, `assets/`,
  `pupitre/`, `stockage/`). S'ils redevenaient KO après le dépôt (fichiers recréés par FTP sous un autre compte), le remède est à l'étape 3.
- **La préproduction reste invisible des moteurs** : `noindex` sur les pages, `X-Robots-Tag` par Pupitre, `.htaccess` de la racine
  conservé par ce paquet (il n'ira pas en production).
{{NOTES}}

---

## 1. Pour mémoire : ce qui empêche encore d'OUVRIR le site au public ({{NB_BLOQUANTS}} bloquant(s))

{{PREFLIGHT}}

⛔ = à lever avant l'ouverture · ⚠️ = décision à prendre. **Aucun de ces points n'empêche la mise à jour de la préproduction.** Ils ont
été relevés à la fabrication, sur le poste, sans rien modifier ; en ligne, les contenus sont ceux de la base en ligne (étape 6).

---

## 2. Ce que contient le paquet

| Dossier | Rôle |
|---|---|
| `A_DEPOSER/` | **Seul dossier à envoyer par FTP.** Miroir de `{{DOSSIER_SERVEUR}}` : le site à la racine, Pupitre dans `pupitre/`. {{NB_FICHIERS}} fichiers, dont **{{NB_CACHES}} fichiers cachés** — voir l'étape 1 |
| `MEDIATHEQUE/` | {{MEDIA_NB}} fichiers ({{MEDIA_TAILLE}}) : les originaux de la médiathèque du poste, à déposer dans `pupitre/stockage/medias/` (étape 8). {{MEDIA_NOUVEAUX}} |
| `ROLLBACK/` | les versions en ligne des fichiers écrasés et retirés (`A_REPOSER/` : relevé HTTP du {{DATE}} pour les fichiers publics, paquet de référence pour les fichiers de Pupitre), la liste des fichiers nouveaux (`A_SUPPRIMER.txt`), la marche à suivre |

Pas de dossier `BASE/` : la base n'est pas remplacée.

Répartition des fichiers de `A_DEPOSER/` :

{{ARBORESCENCE}}

Fichiers cachés de `A_DEPOSER/` (les protections de Pupitre en dépendent ; FileZilla ne les envoie que si on le lui demande) :

{{FICHIERS_CACHES}}

### Ce qui change, fichier par fichier (par rapport à ce qui est en ligne)

{{DELTA_DETAIL}}

### Fichiers de l'ancien dépôt qui ne font plus partie du site

Le paquet ne les contient pas ; un dépôt FileZilla ne les retire pas. La page de contrôle dit lesquels sont encore en ligne et les
supprime d'un bouton (liste fermée, écrite dans la page).

{{FANTOMES_LISTE}}

---

## 3. Marche à suivre

### Étape 0 — Garder de côté ce qui est en ligne *(5 minutes)*

Par FTP, télécharger sur le poste : `{{DOSSIER_SERVEUR}}pupitre/.env` et `{{DOSSIER_SERVEUR}}pupitre/stockage/` (dossier entier :
médias, journaux, sauvegardes, dépôts). **Ne pas les supprimer du serveur** : le dépôt les laisse en place (absents du paquet).

### Étape 1 — Déposer `A_DEPOSER/` *(FileZilla, d'un seul envoi, en écrasant)*

1. FileZilla : menu **Serveur › Forcer l'affichage des fichiers cachés**. *Sans cela, les `.htaccess` et `.user.ini` ne partent pas.*
2. Envoyer **le contenu** de `A_DEPOSER/` (pas le dossier lui-même) dans `{{DOSSIER_SERVEUR}}`, **en écrasant tout** (« Remplacer »
   pour tous les fichiers), **sans s'arrêter à mi-chemin**. Le dépôt n'écrase ni `.env` ni `stockage/`.
3. Vérifier : `{{DOSSIER_SERVEUR}}pupitre/deploy/_manifeste.php` existe et `{{DOSSIER_SERVEUR}}diagnostic.html` répond.

**Les fichiers que le Pupitre en ligne a réécrits ne se laissent pas écraser par FTP.** Une publication faite sur le serveur réécrit
`data/*.js`, les pages HTML et `css/reglages.css` : ces fichiers appartiennent alors à PHP (`www-data`), et le compte FTP ne peut
plus les remplacer — FileZilla signale l'échec en rouge et continue. D'après le relevé, **{{NB_FICHIERS_PHP}} fichier(s) de ce paquet
sont dans ce cas** : {{FICHIERS_PHP}}. **Laisser FileZilla échouer sur eux, sans s'en soucier** : le paquet porte une copie des
{{NB_REPRISE}} fichiers que la publication réécrit, dans `pupitre/deploy/reprise/`, et la page de contrôle les met en place d'un
bouton (étape 3). À faire **avant** l'étape 6 : sinon la publication en ligne réécrirait les zones des anciennes pages.

Pendant le dépôt (quelques minutes), une page peut appeler un script pas encore remplacé : c'est sans conséquence, les visiteurs de
la préproduction sont les nôtres.

### Étape 2 — `pupitre/.env` du serveur

À ajouter pour cette version : **{{ENV_NOUVELLES}}** (modèle : `A_DEPOSER/pupitre/.env.exemple`). **Ne rien changer d'autre.**
Deux rappels, que la page de contrôle affiche à l'étape 3 :

| Variable | Valeur |
|---|---|
| `MAILJET_LISTE_ID` | l'identifiant numérique de la liste de contacts Mailjet qui reçoit les inscrits du site (Mailjet › Contacts › la liste › son identifiant). **Vide : les inscrits restent dans Pupitre** (écran « Inscriptions à la lettre »), rien ne part vers Mailjet ; le rattrapage se fait d'un bouton une fois la liste réglée. **Depuis cette version l'inscription est directe** : avec une liste réglée, chaque adresse donnée sur le site y entre aussitôt. En préproduction : la laisser vide, ou viser une liste d'essai |
| `ESSAIS_RESEAU_LOCAL` | **ne pas la renseigner** (réservée au poste de développement) |

Ne jamais envoyer ce fichier par mail ni le ranger dans ce paquet.

### Étape 3 — Ouvrir la page de contrôle

`{{DESTINATION_PUPITRE}}/deploiement.php`, saisir la clé de ce paquet, « Lancer les contrôles ». La page ne modifie rien à ce stade
(elle écrit puis efface aussitôt un fichier-témoin dans `stockage/`). Attendu après les étapes 1 et 2 :

| Section | Attendu |
|---|---|
| PHP et hébergement | 8.4.x, toutes les extensions chargées, `exec` permis (information) |
| `.env` | tout « renseignée » ; `MAILJET_LISTE_ID` renseignée ou « vide » (information) |
| Base de données | connexion établie, MySQL 8.4 ; **« Migrations : {{NB_MIGRATIONS_A_JOUER}} en attente ({{MIGRATIONS_A_JOUER}}) : Pupitre affichera l'écran Base »** et **« Migration du paquet : … n'est pas passée »** — À voir : c'est l'étape 5 |
| Droits d'écriture | tout OK |
| Fichiers déposés | d'abord « … identiques sur {{NB_MANIFESTE}}, N différent(s) » : ce sont les fichiers que FTP n'a pas pu écraser (étape 1). Cliquer « **Mettre en place ces N fichier(s)** » (section « Fichiers que le dépôt FTP n'a pas remplacés »), puis « Relancer les contrôles » : « les {{NB_MANIFESTE}} fichiers sont présents et identiques ». **Si le bouton ne paraît pas alors que des fichiers diffèrent** : le dossier `pupitre/deploy/reprise/` n'est pas arrivé en entier, le renvoyer par FTP. **Si la page dit « écriture refusée »** : supprimer par FTP les fichiers nommés, puis les renvoyer depuis `A_DEPOSER/` |
| Fichiers de l'ancien dépôt | la liste du § 2 (étape 11), ou « aucun » |
| Protections du web | tout OK |

**Si des droits d'écriture sont KO** : dans FileZilla, clic droit sur le dossier › *Droits d'accès du fichier…* › `777` pour chacun des
dossiers que la page nomme (dossiers seulement, « Récursion dans les sous-répertoires » pour `pupitre/stockage/`). Puis « Relancer
les contrôles ».

### Étape 4 — Télécharger la sauvegarde de la base *(recommandé)*

Bouton « **Télécharger une sauvegarde de la base** » : un `.sql` de toute la base en ligne arrive sur le poste. Vérifier qu'il se
termine par « Fin de la sauvegarde (… tables, … lignes) », le ranger hors ligne (il contient les comptes). Pupitre fera lui aussi une
sauvegarde à l'étape 5 (`pupitre/stockage/sauvegardes/`, hors web) : celle-ci est la ceinture, celle-là les bretelles.

### Étape 5 — Passer la migration dans Pupitre

`{{DESTINATION_PUPITRE}}/` : se connecter (compte pilote, mot de passe habituel). Tant qu'une migration attend, Pupitre n'affiche que
l'écran **« Base de données »** : y lire la liste ({{MIGRATIONS_A_JOUER}}), puis « **Passer les migrations** ». Attendu : « {{MIGRATIONS}}
migrations passées, aucune en attente ». Retour sur `deploiement.php` › « Relancer les contrôles » : Base de données tout OK.

Ce que fait la migration de la version 1.7, `023-agent-publication-periodes` : elle élargit la liste des rôles d'un compte au rôle
« agent » ; elle donne à chaque concert son **statut de publication** (`publication` : à valider, publié, sous embargo, non publié) et sa
date de publication programmée (`publier_le`), en reprenant l'existant **sans rien changer de ce qui sort sur le site** (un concert
publié reste « publié », un concert dépublié devient « non publié » ; la colonne `publie` reste, tenue en miroir) ; elle crée les tables
des périodes d'activité (`periodes`, `periodes_concerts`) ; elle ajoute 9 libellés du site (`agenda.periode.*` : types de période,
« En cours », « Concerts de cette période »), en anglais avec leur traduction française validée. Rien n'est supprimé dans les contenus.
Si `021` ou `022` attendaient encore, elles passent du même geste.

### Étape 6 — Publier depuis Pupitre *(indispensable)*

Site internet › **Publication** : l'écran liste des écarts (ce sont les fichiers du poste déposés à l'étape 1, qui ne reflètent pas la
base en ligne) → « **Publier** ». Pupitre réécrit `data/*.js`, les zones statiques des pages, `css/reglages.css`, copie les médias
manquants dans `assets/pupitre/` et donne aux pages une nouvelle version (`?v=…`). Relancer l'écran : « aucun écart ». Le site montre
de nouveau les contenus en ligne, avec les nouveaux libellés (périodes d'activité) ; les trois pages légales sont réécrites depuis
la base. **Sans cette publication**, le site garderait les contenus du poste, et le formulaire de la lettre viserait l'adresse du poste
(aucune inscription n'aboutirait).

### Étape 7 — Réglages et contenus de cette version

- Administration › **Réglages** : « Adresse du site » = `{{DESTINATION}}/` (avec la barre finale ; la lettre d'information en a besoin).
- Administration › **Base de données** : {{MIGRATIONS}} migrations, aucune en attente.
- **Nouveautés de la version 1.7** :
  - Administration › **Comptes** : créer le ou les comptes « **agent** » (rôle « Agent », mot de passe de douze caractères au moins, à
    transmettre). L'agent entre par le même écran de connexion ; son menu n'a que Tableau de bord, Concerts (avec les périodes
    d'activité), Espaces médias et Annuaire.
  - **Concerts** : juste après la migration, les concerts qui paraissaient sur le site sont « publié », les autres « non publié » ;
    **aucun n'est « à valider »**, et le site n'a pas changé. Les concerts créés, importés ou dupliqués **à partir de maintenant** naissent
    « à valider » : ils ne sortent sur le site qu'après « Valider et publier » (carte « Publication » de la fiche, gestes en masse de la
    liste, ou tableau de bord de l'agent), puis la publication du site.
  - Administration › **Langues** : les 9 libellés `agenda.periode.*` sont là, en anglais, avec un français « validé » ; relire les deux
    textes et les reprendre si besoin, puis publier.
  - Concerts › **Périodes d'activité** : rien à saisir pour la préproduction ; pour l'essai du § 4, une période publiée doit paraître
    dans l'agenda du site comme une plage et le quitter une fois « non publiée » ou supprimée (après publication du site).
- **Si ce n'est pas encore fait depuis la version 1.5** — ce qui est ARRÊTÉ tant qu'un pilote ne l'ouvre pas (Administration › Réglages) : l'écriture vers Metricool (carte « Réseaux
  sociaux : Metricool ») et l'envoi d'une lettre par Mailjet (carte « Lettre : envoi par Mailjet »). **Ni l'un ni l'autre n'a encore
  été essayé contre le vrai service** : ouvrir d'abord « comptes de test seulement » et « liste de test seulement », et faire un essai.
- Pilotage › **Point de l'équipe** : saisir les destinataires, le jour et l'heure, cocher l'envoi hebdomadaire. Il dépend des tâches
  de fond (étape 10).
- Administration › **Consommation de l'IA** (pilotes) : saisir les tarifs du fournisseur pour avoir un coût estimé.
- Pilotage › **Comptes sociaux** : « Relever maintenant » pour une première lecture des mesures des comptes.
- Site internet › Blocs › **Ouverture** : le libellé « Click to start » s'y règle.
- **Si ce n'est pas encore fait depuis la version 1.4** : les pages légales à compléter ; l'analyse des bandes-son (Musiques ›
  Playlist › « Analyser ») ; les citations de l'ouverture (article « Publié » et « À la une », avec une « Citation principale »).

### Étape 8 — La médiathèque

{{MEDIA_NOUVEAUX}} Déposer les fichiers manquants dans `{{DOSSIER_SERVEUR}}pupitre/stockage/medias/` ; ceux déjà présents sont identiques.

{{MEDIA_LISTE}}

### Étape 9 — Contrôles en ligne

Voir le § 4. Pour la lettre d'information, **n'essayer qu'avec une adresse de l'équipe** : si `MAILJET_LISTE_ID` vise la vraie liste,
l'adresse y entre aussitôt. **Si une inscription ne laisse aucune trace** : lire, par FTP, `pupitre/stockage/journaux/lettre.log` (chaque
demande écartée y est notée avec sa raison, sans l'adresse) et `mails.log` (ce que Mailjet a répondu).

### Étape 10 — Les tâches de fond

Le tour (publications préparées par les règles, textes de l'IA, relevé Metricool, contrôle des parutions, **veille des sources suivies**,
courrier, aperçus expirés, alertes de la nuit) doit être appelé **toutes les cinq minutes** : `{{DESTINATION_PUPITRE}}/cron.php?cle=LA_CLE`
(la valeur de `CRON_CLE` du `.env`). La page de contrôle dit quand a eu lieu le dernier tour : s'il date, **le service d'appel n'est pas
en place**. Le régler (cron-job.org, EasyCron, UptimeRobot « heartbeat »… : GET toutes les 5 min, délai 60 s au moins), puis vérifier dans
Réglages › « Ce poste » que « dernier tour » se met à jour. Un appel sans clé répond 403, c'est voulu.

### Étape 11 — Effacer l'outillage

Retourner sur `pupitre/deploiement.php`, relancer les contrôles une dernière fois (KO = 0), puis « **Effacer cet outillage** » :
`deploiement.php` et le dossier `deploy/` disparaissent, **copies de `deploy/reprise/` comprises**. Contrôler que
`{{DESTINATION_PUPITRE}}/deploiement.php` répond **404**. Si la page dit que des fichiers restent, les supprimer par FTP.
*(Sur un autre projet, ce fichier est resté en ligne trois fois de suite.)*

---

## 4. Contrôles après la mise à jour

| Adresse ou geste | Attendu |
|---|---|
| `{{DESTINATION}}/` | l'accueil, la nuée, la bascule FR / EN. **La page ne défile plus d'elle-même** quand on s'arrête entre deux sections ; le bouton « Scroll » mène à la section suivante, alignée en haut |
| L'ouverture | avec des articles « à la une » : leurs citations tournent, dans leur langue, avec auteur, **journal** et année dessous ; puis la phrase saisie **si la case « Montrer la phrase de l'artiste en ouverture » est cochée** (Pupitre › Site internet › Blocs › Ouverture) ; décochée, la phrase ne paraît pas, texte saisi ou non ; rien s'il n'y a ni phrase montrée ni article « à la une ». Seul « À la une » alimente ces citations : « Sélectionné pour la page d'accueil » et le rang ne règlent que les vignettes de la section Presse |
| Une section vidéo, musique en marche | la musique se tait, la vidéo se fait entendre ; sur l'image, en bas à gauche : **lecture / pause** et **son / muet** de la vidéo ; le bouton de la barre du haut ne commande que la musique (l'actionner ramène la musique, la vidéo se tait) ; en quittant la section, la musique reprend |
| Une galerie (plusieurs vidéos publiées, une vidéo en tête) | pleine largeur ; flèches à gauche et à droite ; points en bas au milieu ; titre, lien et crédit en bas à droite |
| **Sur un téléphone, tenu debout** (à faire sur de vrais appareils, iPhone et Android) | la vidéo s'affiche entière, dans toute la largeur ; la musique se tait sur une vidéo qui a du son et reprend ensuite ; un appui sur le bouton de musique la lance du premier coup |
| « En savoir plus » d'un album, d'un article, d'un concert | le panneau s'ouvre dans la page, sans défilement à l'intérieur |
| `{{DESTINATION}}/presse.html` | les liens « En savoir plus » et « Lire l'article » l'un sous l'autre |
| Formulaire de la lettre (pied de l'accueil), avec une adresse de l'équipe | « Merci ! Votre inscription est enregistrée… » sans quitter la page ; **le mail de confirmation arrive, sans lien à cliquer** ; Pupitre › Inscriptions à la lettre : la ligne est « confirmée », « mail envoyé », « dans la liste » si la liste Mailjet est réglée |
| `{{DESTINATION}}/confidentialite.html` | décrit l'inscription directe (plus de « double consentement ») |
| `{{DESTINATION}}/diagnostic.html`, `/css/polices.css`, `/js/lib/lenis-1.1.14.min.js` | 200 ; la page de diagnostic n'est pas réécrite par la publication |
| Pied de page de l'accueil | **plus de « Pause de l'animation », « Réglages de la nuée », « Version allégée »** ; la touche P ne fait rien |
| `{{DESTINATION}}/?debug` (ou `#debug`) | les trois outils reviennent au pied de page, le panneau de réglages s'ouvre (touche P) |
| Lecteur de la barre du haut, sur ordinateur | une **réglette de volume** pour la musique ; le niveau est retenu au rechargement |
| Une section vidéo, sur ordinateur | une **réglette de volume** dans les commandes de la vidéo ; la même valeur vaut pour « Visuel 2 » et « Visuel 3 » |
| `{{DESTINATION}}/credits.html` | « Direction artistique de l'identité visuelle : Philippe Pouyfourcat », avec son lien, en français et en anglais |
| Pupitre › Site internet › Pages légales | trois pages, « FR, EN », un compte de passages à compléter ; « Modifier » ouvre le texte ; après « Enregistrer » puis « Publier », la page du site suit |
| Pupitre › Administration › Réglages, « Analyse des bandes-son » | « possible », avec les versions de Python et de ffmpeg trouvées sur le serveur (l'outil est écrit pour Python 3.9 et ffmpeg 8 : avec un ffmpeg ancien, 4.x, l'analyse échoue) |
| Pupitre › Musiques › Playlist, « Analyser » sur un titre sans analyse | « analyse demandée », puis, la page rechargée, « analysée » et `data/….json` ; après « Publier », la nuée suit ce titre |
| Pupitre › menu (pilote, éditeur) | neuf entrées au premier niveau ; « **Concerts** » est désormais une section qui s'ouvre sur Concerts, Périodes d'activité, Espaces médias ; « Presse » au premier niveau, « Distinctions » sous « Albums » ; au pied du menu, « Nouveautés » : les notes de version, {{VERSION_PUPITRE}} en tête |
| Pupitre › Tableau de bord › Actions à réaliser | cocher plusieurs lignes, « Valider » ou « Refuser » : les compteurs baissent sans rechargement |
| Pupitre › Presse | un clic sur « Média » ou « Date » trie la collection ; l'entonnoir d'« État » la filtre |
| Le site, lecture automatique refusée par le navigateur (première visite) | « Click to start » au milieu de l'écran ; un clic n'importe où lance la musique et l'efface |
| Le site, musique et vidéos | elles partent à 40 % ; les réglettes du visiteur gardent leur rôle |
| Le site sur un téléphone | les citations de l'ouverture sont visibles en bas de l'écran ; sous la carte, les listes s'empilent : Europe, Asie, Amériques |
| Pupitre › Mode d'emploi (pied du menu) | au sommaire, « Les statuts et ce qu'ils veulent dire » : un tableau par objet (date de concert, article, action, traduction, alerte…) avec le mot affiché, son sens, ce qui le fait changer |
| Pupitre › Concerts | une case par ligne, « Tout cocher », le compte des cases cochées, le bouton « Enrichir avec l'IA » ; sur un téléphone, la case est au-dessus de la date et rien ne dépasse de l'écran |
| Pupitre › Concerts, **un seul** concert incomplet coché, « Enrichir avec l'IA » (appel réel à l'IA : il a un coût) | « Recherche de l'IA demandée pour 1 concert » ; la ligne porte « recherche de l'IA en cours » puis, la page rechargée après une à deux minutes, « infos de l'IA à relire » ; la fiche du concert n'a pas changé, sa carte « Infos trouvées par l'IA » liste ce qui est à reprendre ou à écarter |
| Pupitre › Concerts | les prochains concerts d'abord, puis « Les concerts passés » des trois derniers mois, puis « Voir tous les concerts » ; « Dupliquer » sur une fiche crée une copie « à valider », qui ne sort pas sur le site |
| Pupitre › Concerts, **juste après la migration** | chaque ligne porte la puce de son statut : « publié » pour tous les concerts qui paraissaient déjà sur le site, « non publié » pour les autres, **aucun « à valider »** ; le filtre « Publication » les isole ; après « Publier », l'agenda du site est le même qu'avant |
| Pupitre › Concerts › « Nouveau concert », enregistré | la fiche est « à valider » (mention sous le titre, encart dans la liste « … concert attend une validation ») et porte la carte « **Publication** » ; après « Publier », il n'est pas dans l'agenda du site ; « **Valider et publier** » : « validé et publié » ; après « Publier », il y est |
| Fiche d'un concert, carte « Publication », « Mettre sous embargo » avec une échéance dans cinq minutes | « sous embargo » avec la date ; absent du site après « Publier » ; au premier tour des tâches de fond passé l'échéance (étape 10), il devient « publié » de lui-même, son journal porte une entrée signée « publication programmée », et il paraît à la publication suivante du site ; en attendant, le tableau de bord de l'agent le liste sous « Prochaines publications programmées » |
| Pupitre › Concerts, deux concerts cochés, « Valider et publier » puis « Ne pas publier » | les deux puces changent, sans recharger la page ; le journal de chaque concert porte le geste et son auteur ; un concert à plusieurs dates n'est traité qu'une fois |
| Pupitre › Concerts › **Espaces médias** | une ligne par concert : dates ; concert, orchestre, lieu ; l'espace (« ouvert jusqu'au … » ou « fermé », le nombre de fichiers, « invité le … » / « pas encore invité » / « sans contact com. ») ; le lien externe et les documents. « Générer » sur une ligne crée l'espace **une seule fois** (le refaire ne crée pas de doublon) ; « Copier le lien », « Ouvrir », « Préparer le mail » (la messagerie s'ouvre, texte dans la langue du contact) ; filtres par période et par état ; cases à cocher et « Générer les espaces manquants » |
| Fiche d'un concert sans espace, carte « Espace de dépôt médias » | « **Générer un espace de dépôt médias** » : le même espace que celui de la vue Espaces médias (jamais deux par concert) ; la page externe de dépôt ne montre rien de Pupitre ni d'un autre concert |
| Pupitre › Concerts › **Périodes d'activité** › « Nouvelle période » | titre, type (production lyrique, résidence, répétitions, enregistrement, tournée, autre), début, fin, institution, lieu, ville, pays, description, visuel, notes ; « Concerts rattachés » : une case par concert, ceux dont une date tombe dans la période sont proposés, rien n'est dupliqué ; la fiche naît « à valider » ; la liste a les mêmes gestes en masse que les concerts |
| Une période **publiée**, puis « Publier » le site | `{{DESTINATION}}/` et `{{DESTINATION}}/concerts.html` : dans l'agenda, la période est une **plage** (du début à la fin, son type, « En cours » si la date du jour est dedans, ses concerts rattachés dessous), à sa place dans la chronologie ; les concerts isolés, la nuée et les animations n'ont pas changé ; JavaScript coupé, la liste de repli la montre aussi |
| Se connecter avec un compte « **agent** » | le menu n'a que **Tableau de bord, Concerts, Espaces médias, Annuaire** (plus « Nouveautés » et le mode d'emploi au pied) ; son tableau de bord : prochains concerts, « à valider » (validation en masse), « Sous embargo » et « Prochaines publications programmées », les espaces médias |
| Compte « agent », par l'adresse : `?page=reglages`, `?page=comptes`, `?page=regles`, `?page=presse`, `?page=lettres`, `?page=mediatheque`, `?page=import`, `?page=le-site` | **403**, « Accès refusé » à chaque fois ; un envoi de formulaire vers ces pages est refusé de même |
| Compte « agent », fiche d'un concert | il complète la fiche, valide, met sous embargo ou refuse (« Ne pas publier »), génère l'espace de dépôt ; **pas** d'« Enrichir avec l'IA » (fiche ni liste) |
| Pupitre › Veille et Presse | un ton (positif, neutre, négatif) se pose à la main ; « Ton (IA) » et « Analyser le ton (IA) » le proposent ; un ton posé à la main n'est pas remplacé |
| Pupitre › Pilotage › Point de l'équipe | l'aperçu montre les dates des trois prochains mois ; « M'envoyer un essai » part vers soi seul |
| Pupitre › Pilotage › Comptes sociaux | après « Relever maintenant », les abonnés et les mesures par réseau (rien pour un réseau non connecté) |
| Pupitre › une action Instagram, Facebook ou LinkedIn | carte « Metricool » : tant que l'écriture est arrêtée, elle le dit ; ouverte en test, « Programmer dans Metricool » et « Envoyer en brouillon » |
| Pupitre › une lettre | carte « Envoi par Mailjet » : tant que l'envoi est arrêté, elle le dit ; ouvert en test, un essai puis la liste de test |
| Pupitre › Administration › Consommation de l'IA | visible du pilote seulement ; appels, jetons, recherches par service et par modèle |
| `{{DESTINATION}}/pupitre/media-public.php` (sans paramètre) | **404** |
| Pupitre › Presse › La collection, cases à cocher | cocher deux articles : « 2 cochés », puis « Mettre à la une », « Retirer de la une », « Publier », « Dépublier », « Ajouter à l'accueil », « Retirer de l'accueil » agissent sur eux seuls, sans recharger la page ; un filtre ou une recherche décoche les lignes qu'il masque ; « Tout cocher » ne coche que les lignes visibles ; rien ne paraît sur le site avant « Publier » |
| Pupitre › Blocs › Ouverture, case « Montrer la phrase de l'artiste » | décochée puis « Enregistrer » et « Publier » : plus aucune phrase sur le site, même texte saisi (français compris) ; recochée : elle revient |
| Pupitre › Aperçus et validations | un nouvel aperçu se charge sans script manquant |
| `{{DESTINATION_PUPITRE}}/.env`, `/stockage/.htaccess`, `/inclus/amorce.php` | **403** |
| `{{DESTINATION_PUPITRE}}/cron.php` (sans clé) | **403** ; avec la clé : du texte, « fin du tour » en dernière ligne |
| `{{DESTINATION_PUPITRE}}/deploiement.php` | **404** (après l'étape 11) |
| Pupitre › Aide | le mode d'emploi décrit le rôle « agent » (quatre rôles), la carte « Publication » et les quatre statuts d'un concert, les périodes d'activité, les espaces médias ; et toujours les pages légales, les réglettes de volume, le mode `?debug`, la galerie de vidéos, les citations de l'ouverture |

---

## 5. Retour arrière

`ROLLBACK/LISEZ-MOI.md` : reposer `ROLLBACK/A_REPOSER/`, supprimer les fichiers de `ROLLBACK/A_SUPPRIMER.txt`, puis **republier depuis
Pupitre** (les fichiers publiés se régénèrent). La base peut rester migrée : l'ancienne version de Pupitre ignore les tables et colonnes
qu'elle ne connaît pas. Pour la ramener aussi en arrière : la sauvegarde de l'étape 4 (phpMyAdmin), ou celle de Pupitre dans
`stockage/sauvegardes/`.

---

## 6. Points d'attention

- **Deux bases qui divergent.** Le poste a sa base, le serveur la sienne (comptes, publications, contenus saisis en ligne). Tant que la
  préproduction sert d'essai, décider où l'on saisit ; `php pupitre/sql/mise-a-jour.php` sait rapatrier une base vers l'autre poste.
- **Mailjet** : le mail qui confirme une inscription part par le vrai Mailjet (clés du `.env` en ligne). Avec `MAILJET_LISTE_ID`, chaque
  adresse donnée sur le site entre aussitôt dans cette liste : en préproduction, viser une liste d'essai ou laisser vide.
- **Son sur téléphone** : rien n'émule un vrai téléphone. Le partage du son entre la musique et les vidéos (iPhone : volume non réglable
  par le site, donc arrêt net et non fondu ; Android) est à éprouver sur les appareils où le défaut avait été vu.
- **Metricool est en mode test** dans la base ; le contrôle des parutions n'a été éprouvé que sur un faux Metricool.
- **Tâches de fond par adresse** : la clé passe dans l'adresse, donc dans les journaux du serveur et du service d'appel ; la changer dans
  `.env` suffit à la révoquer.
- **Sauvegardes** : Administration › Base de données › « Sauvegarder la base maintenant » ; une copie FTP de `pupitre/stockage/` de temps
  en temps.

---

## 7. Volontairement exclus

| Élément | Raison |
|---|---|
{{EXCLUS}}
| `HANDOFF.md`, `LISEZ-MOI.md`, `_archives/`, `docs/`, `hypotheses/` | documentation et sources internes, jamais servies |
| `outils/`, `mise-a-jour-base/`, `.claude/`, `.git*` | outils de développement et scripts de l'autre poste |
| `apercu/` | dossier de travail que Pupitre crée lui-même |
| `BASE/`, `pupitre/deploy/installation.sql` | ce paquet ne remplace pas la base : la migration se joue dans Pupitre |
| `OUVERTURE/` (redirections de l'ancien site, robots.txt, sitemap) | n'a de sens qu'en production, sur `www.pierrebleuse.com` : fabriqué avec `--env prod` |
| `.env`, clés, mots de passe, liens de connexion | secrets : jamais dans un paquet |
