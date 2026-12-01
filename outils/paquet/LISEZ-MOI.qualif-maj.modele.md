# Préproduction Pierre Bleuse — mise à jour du site et de Pupitre (fichiers et migration), base conservée

**Paquet `{{PAQUET}}`** · fabriqué le {{DATE}} à {{HEURE}} · **MISE À JOUR d'une version déjà en ligne : les fichiers sont remplacés, la base en ligne est CONSERVÉE et migrée depuis Pupitre**

| | |
|---|---|
| **Destination** | `{{DESTINATION}}/` — le dossier `{{DOSSIER_SERVEUR}}` du conteneur mutualisé (`production.carrel-communication.com`, Apache derrière nginx, PHP 8.4.27 mesuré le {{DATE}}). Dépôt par FTP / FileZilla |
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
compléter `.env` (2) → page de contrôle avec la clé (3) → **télécharger la sauvegarde de la base** (4) → **passer la migration dans
Pupitre** (5) → **publier depuis Pupitre** (6) → réglage « Adresse du site » (7) → médiathèque (8) → contrôles (9) → tâches de fond (10) →
effacer l'outillage (11).

---

## 0. Ce qu'il faut savoir avant de commencer

- **C'est une mise à jour, pas un remplacement.** La base en ligne est gardée : elle a été travaillée depuis le dépôt précédent
  (comptes avec mot de passe, publications en version `{{VERSION_EN_LIGNE}}`). Les contenus du poste et ceux du serveur **divergent
  désormais** ; ce paquet n'y touche pas. Les fichiers `data/`, les pages HTML et `css/reglages.css` qu'il dépose viennent du poste :
  **ils sont réécrits par la publication en ligne à l'étape 6**. Entre les étapes 1 et 6, le site montre les contenus du poste.
- **La migration se passe dans Pupitre**, pas par la page de contrôle : Pupitre sauvegarde la base dans `stockage/sauvegardes/`
  puis joue {{MIGRATIONS_A_JOUER}}. Tant qu'elle attend, Pupitre n'ouvre que l'écran « Base de données ».
- **L'outillage du dépôt précédent était resté en ligne** (`pupitre/deploiement.php` répondait encore le {{DATE}}, avec son dossier
  `deploy/` et son script de base, qui porte le nom et l'adresse du compte pilote). Ce paquet le remplace par le sien ; **l'étape 11
  efface le tout**. Ne pas sauter l'étape 11.
- **Les droits d'écriture ont été mesurés bons le {{DATE}}** par la page de contrôle (racine, `data/`, `css/`, `assets/`, `pupitre/`,
  `stockage/`). S'ils redevenaient KO après le dépôt (fichiers recréés par FTP sous un autre compte), le remède est à l'étape 3.
- **Les tâches de fond ne tournent plus régulièrement** : dernier tour le 30/11/2026 à 22h32 (lu le {{DATE}}). Le service d'appel
  de `cron.php` est à (re)mettre en place : étape 10.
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

Pendant le dépôt (quelques minutes), une page peut appeler un script pas encore remplacé : c'est sans conséquence, les visiteurs de
la préproduction sont les nôtres.

### Étape 2 — Compléter `pupitre/.env` du serveur

Dans le `.env` téléchargé à l'étape 0, **ajouter** ce qui manque (modèle : `A_DEPOSER/pupitre/.env.exemple`), puis le renvoyer sous
le même nom. **Ne rien changer d'autre** : tout le reste marche (mesuré le {{DATE}} : 28 variables, base, Mailjet, IMAP, Metricool, IA,
`CRON_CLE` renseignés).

| Variable | Valeur |
|---|---|
| `MAILJET_LISTE_ID` | **nouvelle** : l'identifiant numérique de la liste de contacts Mailjet qui reçoit les inscrits confirmés depuis le site (Mailjet › Contacts › la liste › son identifiant). **Vide : les inscrits restent dans Pupitre** (écran « Inscriptions à la lettre »), rien ne part vers Mailjet ; le rattrapage se fait d'un bouton une fois la liste réglée. En préproduction, on peut la laisser vide, ou viser une liste d'essai |
| `ESSAIS_RESEAU_LOCAL` | **ne pas la renseigner** (réservée au poste de développement : elle autorise la veille à joindre 127.0.0.1) |

Ne jamais envoyer ce fichier par mail ni le ranger dans ce paquet.

### Étape 3 — Ouvrir la page de contrôle

`{{DESTINATION_PUPITRE}}/deploiement.php`, saisir la clé de ce paquet, « Lancer les contrôles ». La page ne modifie rien à ce stade
(elle écrit puis efface aussitôt un fichier-témoin dans `stockage/`). Attendu après les étapes 1 et 2 :

| Section | Attendu |
|---|---|
| PHP et hébergement | 8.4.x, toutes les extensions chargées, `exec` permis (information) |
| `.env` | tout « renseignée » ; `MAILJET_LISTE_ID` renseignée ou « vide » (information) |
| Base de données | connexion établie, MySQL 8.4 ; **« Migrations : {{NB_MIGRATIONS_A_JOUER}} en attente ({{MIGRATIONS_A_JOUER}}) : Pupitre affichera l'écran Base »** et **« Migration du paquet : … n'est pas passée »** — À voir : c'est l'étape 5 ; « Adresse du site : vide » À voir : étape 7 |
| Droits d'écriture | tout OK (mesuré le {{DATE}}) |
| Fichiers déposés | « les {{NB_MANIFESTE}} fichiers sont présents et identiques » — sinon le dépôt a été interrompu : renvoyer les fichiers nommés |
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

Ce que fait `018-veille-sources-et-inscriptions` : les tables `veille_sources` (sources suivies par la veille) et `lettre_tentatives`
(garde-fou du formulaire), des colonnes sur `lettre_inscrits` (jeton, langue, statut, dates, envoi vers Mailjet), quinze libellés du
site et le nouveau texte du formulaire de la lettre. Rien n'est supprimé ni modifié dans les contenus existants.

### Étape 6 — Publier depuis Pupitre *(indispensable)*

Site internet › **Publication** : l'écran liste des écarts (ce sont les fichiers du poste déposés à l'étape 1, qui ne reflètent pas la
base en ligne) → « **Publier** ». Pupitre réécrit `data/*.js`, les zones statiques des pages, `css/reglages.css`, copie les médias
manquants dans `assets/pupitre/` et donne aux pages une nouvelle version (`?v=…`). Relancer l'écran : « aucun écart ». Le site montre
de nouveau les contenus en ligne, avec les nouveaux libellés (agenda, lettre, pied de page).

### Étape 7 — Réglages

Administration › **Réglages** : « **Adresse du site** » = `{{DESTINATION}}/` (avec la barre finale). Elle était **vide le {{DATE}}** ;
la lettre d'information en a besoin (retour du formulaire vers le site, origine admise pour l'envoi). « Racine du site » : laisser `..`.
Administration › **Base de données** : {{MIGRATIONS}} migrations, aucune en attente. Pilotage › **Inscriptions à la lettre** : l'écran
existe, vide ; s'il dit « liste Mailjet non réglée », c'est `MAILJET_LISTE_ID` (étape 2).

### Étape 8 — La médiathèque

{{MEDIA_NOUVEAUX}} Déposer les fichiers manquants dans `{{DOSSIER_SERVEUR}}pupitre/stockage/medias/` ; ceux déjà présents sont identiques.

{{MEDIA_LISTE}}

### Étape 9 — Contrôles en ligne

Voir le § 4. Pour la lettre d'information, **n'essayer qu'avec une adresse de l'équipe** : si `MAILJET_LISTE_ID` vise la vraie liste,
l'adresse confirmée y entre.

### Étape 10 — Les tâches de fond

Le tour (publications préparées par les règles, textes de l'IA, relevé Metricool, contrôle des parutions, **veille des sources suivies**,
courrier, aperçus expirés, alertes de la nuit) doit être appelé **toutes les cinq minutes** : `{{DESTINATION_PUPITRE}}/cron.php?cle=LA_CLE`
(la valeur de `CRON_CLE` du `.env`). Le {{DATE}}, le dernier tour datait du 30/11 à 22h32 : **le service d'appel n'est pas en place**.
Le régler (cron-job.org, EasyCron, UptimeRobot « heartbeat »… : GET toutes les 5 min, délai 60 s au moins), puis vérifier dans
Réglages › « Ce poste » que « dernier tour » se met à jour. Un appel sans clé répond 403, c'est voulu.

### Étape 11 — Effacer l'outillage

Retourner sur `pupitre/deploiement.php`, relancer les contrôles une dernière fois (KO = 0), puis « **Effacer cet outillage** » :
`deploiement.php` et le dossier `deploy/` disparaissent — **y compris le script de base du dépôt du 30/11** resté en ligne. Contrôler
que `{{DESTINATION_PUPITRE}}/deploiement.php` répond **404**. *(Sur un autre projet, ce fichier est resté en ligne trois fois de suite ;
ici il l'était depuis le 30/11.)*

---

## 4. Contrôles après la mise à jour

| Adresse ou geste | Attendu |
|---|---|
| `{{DESTINATION}}/` | l'accueil, la nuée (ou sa vidéo sur une machine sans WebGL2), la bascule FR / EN, l'agenda : le titre d'un concert ou « Find out more » **déplie la fiche sur place** |
| `{{DESTINATION}}/?lite=1` puis `?lite=0` | mode allégé (défilement natif, apparitions instantanées, vidéo de la nuée) puis retour ; bouton « Version allégée » dans le pied de page |
| `{{DESTINATION}}/?nuee=0` | la boucle vidéo de la nuée dans l'ouverture (`assets/media/nuee-boucle.mp4`, 3,3 Mo) |
| `{{DESTINATION}}/diagnostic.html` | la page de diagnostic : « Palier estimé : A — plein » sur une machine récente ; bouton « Copier le rapport ». Titre « Diagnostic du navigateur », pas réécrit par la publication |
| `{{DESTINATION}}/css/polices.css`, `/js/lib/lenis-1.1.14.min.js`, `/assets/polices/` | 200 : polices et bibliothèques servies par le site (plus de CDN) |
| Formulaire de la lettre (pied de l'accueil), avec une adresse de l'équipe | « Merci ! Un e-mail… » sans quitter la page ; le mail de confirmation arrive ; son lien ramène sur le site avec « Inscription confirmée » ; Pupitre › Inscriptions à la lettre : la ligne passe « Confirmée », « Mailjet » coché si la liste est réglée |
| `{{DESTINATION}}/concerts.html`, `presse.html`, `mentions-legales.html`, `confidentialite.html` | 200 ; en-tête `x-robots-tag: noindex, nofollow` ; la page de confidentialité décrit la lettre (double consentement, Mailjet), les polices et bibliothèques hébergées |
| `{{DESTINATION_PUPITRE}}/.env`, `/stockage/.htaccess`, `/inclus/amorce.php` | **403** |
| `{{DESTINATION_PUPITRE}}/cron.php` (sans clé) | **403** ; avec la clé : du texte, « fin du tour » en dernière ligne |
| `{{DESTINATION_PUPITRE}}/deploiement.php` | **404** (après l'étape 11) |
| Pupitre › Veille › carte « Sources suivies » | ajouter un flux RSS d'essai ; après un tour de `cron.php`, « relevé le … » renseigné |
| Pupitre › Aide | le mode d'emploi décrit les sources suivies et les inscriptions à la lettre |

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
- **Mailjet** : la confirmation d'inscription part par le vrai Mailjet (clés du `.env` en ligne). Avec `MAILJET_LISTE_ID`, chaque adresse
  confirmée entre dans cette liste : en préproduction, viser une liste d'essai ou laisser vide.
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
