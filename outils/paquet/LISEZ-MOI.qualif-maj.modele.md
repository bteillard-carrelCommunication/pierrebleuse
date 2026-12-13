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
- **L'outillage du dépôt précédent** : le 13/12/2026, `pupitre/deploiement.php` du paquet précédent répondait encore (son étape 11
  n'a pas été faite). Ce paquet apporte le sien (`pupitre/deploiement.php`, `pupitre/deploy/`), qui le remplace ; **l'étape 11
  l'efface**. Ne pas sauter l'étape 11.
- **État mesuré le 13/12/2026** par la page de contrôle restée en ligne (lecture seule) : Pupitre 1.8 en place, **25 migrations
  passées sur 25** (024 et 025 comprises), 67 tables, extension GD **chargée**, `MAILJET_LISTE_ID` renseignée, droits d'écriture
  bons, dernier tour des tâches de fond le jour même.
- **Les mails restent en mode réel après la mise à jour.** Le mode test est un réglage de la base (Administration › Réglages,
  carte « Mails et lettre : Mailjet »), pas une variable de `.env` : c'est à l'étape 7 qu'on y passe. **Le numéro de la liste de
  test n'est pas attendu dans `.env`** : la migration 027 l'écrit dans les réglages (n° 10644768) si aucune liste de test n'y est
  déjà choisie.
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
| `GA_PROPRIETE`, `GA_CLE` | **nouvelles, facultatives** : la lecture de Google Analytics 4 (écran « Statistiques du site »). `GA_PROPRIETE` = le numéro de la propriété GA4 (des chiffres, pas l'identifiant « G-… ») ; `GA_CLE` = le chemin du fichier de clé JSON d'un compte de service ajouté comme lecteur de la propriété, par exemple `stockage/secrets/ga.json` (dossier fermé au web). **Les laisser vides tant que la propriété et le compte de service n'existent pas** : l'écran donne alors la marche à suivre, rien d'autre n'en dépend. Le fichier de clé se dépose à la main sur le serveur : il n'est ni dans git ni dans ce paquet |
| `MAILJET_LISTE_ID` | **la liste des abonnés : `10642577`** (« pierrebleuse_newsletter »). Mesurée « renseignée » le 13/12/2026 ; vérifier sa valeur. C'est la liste du **mode réel** : chaque adresse donnée sur le site y entre aussitôt. **La liste de test (n° 10644768, « PierreBleuse-test ») ne se met pas ici** : elle vit dans les réglages de Pupitre (étape 7) |
| `ANTHROPIC_API_KEY` | inchangée |
| `ESSAIS_RESEAU_LOCAL` | **ne pas la renseigner** (réservée au poste de développement) |

Ne jamais envoyer ce fichier par mail ni le ranger dans ce paquet.

### Étape 3 — Ouvrir la page de contrôle

`{{DESTINATION_PUPITRE}}/deploiement.php`, saisir la clé de ce paquet, « Lancer les contrôles ». La page ne modifie rien à ce stade
(elle écrit puis efface aussitôt un fichier-témoin dans `stockage/`). Attendu après les étapes 1 et 2 :

| Section | Attendu |
|---|---|
| PHP et hébergement | 8.4.x, toutes les extensions chargées (GD et intl comprises, mesurées le 13/12/2026), `exec` permis (information) |
| `.env` | tout « renseignée » ; `MAILJET_LISTE_ID` renseignée. La page ne parle pas de `GA_PROPRIETE` ni de `GA_CLE` : elles sont facultatives |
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

Ce que font les deux migrations de la version 1.9 :

- `026-un-statut-par-concert` : **un seul statut, celui du concert** (à valider, publié, sous embargo, non publié), qui vaut pour
  toutes ses dates ; une date peut seulement être **masquée** (colonne `representations.masquee`). La reprise ne change **rien à ce
  que le site montre** : une date qui ne sortait pas (« connue » ou « sous embargo » dans un concert publié) devient une date
  masquée ; un concert dit « publié » dont aucune date ne sortait redevient « **à valider** » (c'est le cas des concerts entrés
  par l'extrait de l'agence avant le 7 décembre et jamais validés) ; dans un concert qui n'est pas publié, plus aucune date n'est
  en instance de paraître. L'état d'avant est gardé (réglage `migration_026`) : la migration se défait.
- `027-mode-test-des-mails` : ajoute à chaque inscription la liste Mailjet où elle est entrée (`lettre_inscrits.mailjet_liste`) et
  **écrit la liste de test n° 10644768 dans les réglages si aucune liste de test n'y est choisie** (une liste déjà choisie est
  gardée). Elle ne change pas le mode : les mails restent en mode réel.

Rien n'est supprimé dans les contenus. Sur le poste, la 026 a laissé 18 concerts publiés et 30 dates affichées, sans écart de
publication ; **en ligne, les nombres seront ceux de la base en ligne** : après la migration, ouvrir Concerts et lire l'encart
« … concert(s) attendent une validation ».

### Étape 6 — Publier depuis Pupitre *(indispensable)*

Site internet › **Publication** : l'écran liste des écarts (ce sont les fichiers du poste déposés à l'étape 1, qui ne reflètent pas la
base en ligne) → « **Publier** ». Pupitre réécrit `data/*.js`, les zones statiques des pages, `css/reglages.css`, copie les médias
manquants dans `assets/pupitre/` et donne aux pages une nouvelle version (`?v=…`). Relancer l'écran : « aucun écart ». Le site montre
de nouveau les contenus en ligne ; **l'agenda doit être le même qu'avant la mise à jour** (la migration 026 ne retire ni n'ajoute
aucune date au site). **Sans cette publication**, le site garderait les contenus du poste, et le formulaire de la lettre viserait l'adresse du poste
(aucune inscription n'aboutirait).

### Étape 7 — Réglages et contenus de cette version

- Administration › **Réglages** : « Adresse du site » = `{{DESTINATION}}/` (avec la barre finale ; la lettre d'information en a besoin).
- Administration › **Base de données** : {{MIGRATIONS}} migrations, aucune en attente.
- **Nouveautés de la version 1.9** :
  - **Concerts** : la fiche n'a plus qu'**un statut**, dans sa carte « Publication » ; chaque date porte seulement « affichée » ou
    « masquée ». Relire les concerts redevenus « à valider » (étape 5) : « Valider et publier » fait paraître toutes leurs dates,
    sauf les masquées.
  - **Import**, extrait de l'agence : les lignes à décider sont en tête, chacune avec sa case ; une date ajoutée à un concert
    déjà publié entre masquée : à vous de l'afficher depuis la fiche.
  - **Menu** : il garde sa position quand on change de page.
  - Administration › **Mails** : tous les mails de Pupitre sont à la charte du site (fond, logo, polices, pied « Mail powered by
    Pupitre for Pierre Bleuse ») ; **leurs textes se saisissent là et sont gardés**. Le texte d'avant sert de texte de départ :
    les relire, les réécrire. Le point de l'équipe a ses textes sur son propre écran.
  - Administration › Réglages › **« Mails et lettre : Mailjet »** (la carte a changé de nom) : « **Mode actif** » réel ou test.
    Vérifier que la liste de test est bien « PierreBleuse-test » (n° 10644768), puis, **pour la recette, passer en mode test** :
    l'objet de chaque mail commence par « [test] », la lettre ne part qu'à la liste de test, une adresse donnée sur le site
    entre dans la liste de test. Les mails de Pupitre gardent leurs vrais destinataires. Revenir en mode réel avant l'ouverture :
    une adresse inscrite pendant l'essai reste dans la liste de test, l'écran « Inscriptions à la lettre » la signale et propose
    « Envoyer aux abonnés ».
  - **Comptes sociaux de test** : « #test » est ajouté à la fin du texte envoyé à Metricool, jamais vers les vrais comptes.
  - Site internet › **Statistiques du site** : tant que `GA_PROPRIETE` et `GA_CLE` sont vides, l'écran donne la marche à suivre
    (créer le compte de service, l'ajouter comme lecteur de la propriété GA4, déposer sa clé). **Le site lui-même ne porte pas
    encore la balise Google Analytics** : sans elle, la propriété ne reçoit rien (décision en attente : balise, consentement,
    page de confidentialité).
- **Si ce n'est pas encore fait depuis la version 1.8** : Annuaire, fiche d'un média sans logo, « **Chercher son logo** » (l'IA
  produit le fichier, environ 0,20 $ et une à deux minutes par média ; le logo est proposé, « Valider ce logo » le fait paraître) ;
  relire les mentions légales ; trois logos fournis sont à refaire un jour (Fanfare, Gramophone, Klassik Heute).
- **Si ce n'est pas encore fait depuis la version 1.7** : créer le ou les comptes « **agent** » (Administration › Comptes) ; les
  concerts créés depuis naissent « à valider » et ne sortent qu'après « Valider et publier ».
- **Si ce n'est pas encore fait depuis la version 1.5** — ce qui est ARRÊTÉ tant qu'un pilote ne l'ouvre pas (Administration › Réglages) : l'écriture vers Metricool (carte « Réseaux
  sociaux : Metricool ») et l'envoi d'une lettre par Mailjet (carte « Mails et lettre : Mailjet »). **Ni l'un ni l'autre n'a encore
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

Voir le § 4. Pour la lettre d'information, **passer d'abord en mode test** (étape 7) et n'essayer qu'avec une adresse de l'équipe :
en mode réel, l'adresse entre aussitôt dans la liste des abonnés (`MAILJET_LISTE_ID`). **Si une inscription ne laisse aucune trace** : lire, par FTP, `pupitre/stockage/journaux/lettre.log` (chaque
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
| **Nouveau en 1.9.** Pupitre › Concerts, **juste après la migration 026** puis « Publier » | l'agenda du site est le même qu'avant ; chaque concert porte une seule puce de statut ; un encart dit combien de concerts attendent une validation |
| **Nouveau en 1.9.** Fiche d'un concert à plusieurs dates, publié | carte « Publication » : un seul statut ; carte « Dates » : chaque date s'affiche ou se masque ; une date masquée ne sort pas sur le site après « Publier » (elle reste dans l'agenda de l'équipe), les autres oui ; plus aucun statut à régler date par date. Dans la liste, une colonne « Statut », un seul filtre, « date masquée » sur la ligne concernée |
| **Nouveau en 1.9.** Pupitre › Import, un extrait de l'agence | les lignes qui attendent une décision sont en tête, chacune avec sa case ; ce qui est décidé est replié dessous ; « Tout cocher » et le compte des lignes cochées ; les boutons ne paraissent qu'avec des cases. Une date ajoutée à un concert déjà publié entre **masquée** |
| **Nouveau en 1.9.** Pupitre, menu de gauche, descendre puis cliquer un lien du bas | la page suivante s'affiche avec le menu **à la hauteur du lien cliqué**, pas revenu en haut |
| **Nouveau en 1.9.** Pupitre › Administration › **Mails** | la liste des mails de Pupitre, chacun avec son objet et ses textes saisis, l'aperçu à la charte du site (fond sombre, logo blanc, pied « Mail powered by Pupitre for Pierre Bleuse / Pupitre is a solution developed by Carrel Communication » avec le lien) ; un texte modifié puis enregistré se retrouve dans le mail suivant |
| **Nouveau en 1.9.** Un mail réel de Pupitre (« M'envoyer un essai » du point de l'équipe, ou un lien de connexion) | reçu à la charte du site ; **dans la messagerie, les polices du site ne paraissent que si l'en-tête CORS est servi sur `assets/polices/`** (voir le § 6) : sinon une police de repli, rien d'autre ne change |
| **Nouveau en 1.9.** Administration › Réglages › « Mails et lettre : Mailjet », « Mode actif » = test, sans liste de test choisie | refusé : « Pour passer en mode test, choisissez d'abord la liste de test. » ; avec la liste « PierreBleuse-test » : la carte porte la puce « mode test » |
| **Nouveau en 1.9.** En mode test, « M'envoyer un essai » (point de l'équipe) | l'objet du mail reçu commence par « **[test]** » ; revenu en mode réel, le même essai arrive sans « [test] » |
| **Nouveau en 1.9.** En mode test, une lettre, carte « Envoi par Mailjet » (envoi ouvert « liste de test seulement ») | seule la liste de test est proposée ; l'essai et l'envoi à la liste de test portent « [test] » dans l'objet. **Premier envoi réel par Mailjet : il n'a été éprouvé que sur un faux Mailjet** |
| **Nouveau en 1.9.** En mode test, formulaire de la lettre du site, avec une adresse de l'équipe | Pupitre › Inscriptions à la lettre : un bandeau « Mode test », la ligne porte « **dans la liste de test** » ; dans Mailjet, l'adresse est dans « PierreBleuse-test », pas dans « pierrebleuse_newsletter ». Revenu en mode réel : la ligne propose « **Envoyer aux abonnés** » |
| **Nouveau en 1.9.** Comptes sociaux de test actifs, une action « Programmer dans Metricool » ou « Envoyer en brouillon » | dans Metricool (marque de test), le texte se termine par « **#test** » ; le texte de la fiche dans Pupitre n'a pas changé. **Premier envoi réel vers Metricool : éprouvé sur un faux Metricool seulement** |
| **Nouveau en 1.9.** Pupitre › Site internet › **Statistiques du site** | sans `GA_PROPRIETE` / `GA_CLE` : la marche à suivre, aucun chiffre, aucune erreur ; une fois réglées : visiteurs, pages vues, pages les plus vues, provenances, pays (en français), sur 7 jours, 28 jours, 90 jours ou 12 mois |
| **Nouveau en 1.9.** Pupitre › Nouveautés et Mode d'emploi | « 1.9 » en tête des notes de version ; au mode d'emploi, « Passer en mode test : mails et réseaux sociaux » et « Statistiques du site » |
| `{{DESTINATION}}/`, section Presse (articles sélectionnés pour l'accueil) | le **logo** du média remplace son nom quand sa fiche a un logo validé : blanc, aligné à gauche sur le texte, de poids voisin d'un média à l'autre ; un média sans logo garde son nom écrit ; JavaScript coupé, la liste de repli montre les mêmes logos |
| Le site, « Click to start » ou le bouton de lecture, puis descendre jusqu'aux vidéos | **un seul geste ouvre tous les sons** : à l'arrivée sur une vidéo, elle s'ouvre avec son son et la musique se tait ; en la quittant, la musique ne reprend pas d'elle-même (le bouton « Play another track » la relance). **À éprouver sur un vrai Safari et un vrai iPhone** : Safari accorde le son vidéo par vidéo, et seul Chrome a pu être essayé automatiquement |
| `{{DESTINATION}}/mentions-legales.html` | en français et en anglais : ni capital, ni siège ; le directeur de la publication ; « Dernière mise à jour » à la date de la dernière publication |
| Les liens vers un concert ou un article de presse | s'ouvrent dans un nouvel onglet |
| Pupitre › Annuaire › un média rattaché par la migration (Le Monde, The Guardian…) | carte « Logo » : l'image sur fond sombre, « Sur le site, ce logo remplace le nom du média », aucun bouton de validation |
| Pupitre › Annuaire › un média **sans logo**, dont le « Site » est renseigné, « **Chercher son logo** » (appel réel à l'IA : environ 0,20 $) | « recherche demandée », puis, la page rechargée après une à deux minutes : soit le logo, « **Produit par l'IA, à valider** », avec sa provenance et les boutons « Valider ce logo », « Refuser », « Chercher de nouveau » ; soit « Aucun logo n'a été produit », avec la raison donnée par l'IA. Dans la médiathèque, le fichier porte le nom du média (`le-figaro.png`). **Si le message dit que l'API a refusé la requête ou que l'exécution de code n'est pas autorisée** : voir l'étape 2 |
| Le même logo, « Valider ce logo », puis « Publier » | le logo paraît sur le site si un article de ce média est sélectionné pour l'accueil ; « Refuser » le retire et le site écrit le nom |
| Pupitre › Administration › Consommation de l'IA | les appels « logo d'un média (production) », « (vérification) », « (recherche) » y figurent |
| Pupitre › Médiathèque | le « Logo de média provisoire », les fichiers à télécharger et les 19 logos y sont, sans avoir été copiés (ils restent dans `assets/`) |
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
| Pupitre › Aide | le mode d'emploi décrit « Le logo du média » (chapitre Presse) ; et toujours le rôle « agent » (quatre rôles), la carte « Publication » et les quatre statuts d'un concert, les périodes d'activité, les espaces médias ; et toujours les pages légales, les réglettes de volume, le mode `?debug`, la galerie de vidéos, les citations de l'ouverture |

---

## 5. Retour arrière

`ROLLBACK/LISEZ-MOI.md` : reposer `ROLLBACK/A_REPOSER/`, supprimer les fichiers de `ROLLBACK/A_SUPPRIMER.txt`, puis **republier depuis
Pupitre** (les fichiers publiés se régénèrent). La base peut rester migrée : l'ancienne version de Pupitre ignore les colonnes
qu'elle ne connaît pas (une date masquée y redevient une date « connue », qui ne sort pas non plus). Pour la ramener aussi en arrière : la sauvegarde de l'étape 4 (phpMyAdmin), ou celle de Pupitre dans
`stockage/sauvegardes/`.

---

## 6. Points d'attention

- **Deux bases qui divergent.** Le poste a sa base, le serveur la sienne (comptes, publications, contenus saisis en ligne). Tant que la
  préproduction sert d'essai, décider où l'on saisit ; `php pupitre/sql/mise-a-jour.php` sait rapatrier une base vers l'autre poste.
- **Mailjet et le mode test** : le mail qui confirme une inscription part par le vrai Mailjet (clés du `.env` en ligne). En mode
  réel, chaque adresse donnée sur le site entre aussitôt dans la liste des abonnés (`MAILJET_LISTE_ID`, n° 10642577) ; en mode
  test, dans la liste de test (n° 10644768). **Le mode test ne détourne pas les mails de Pupitre** : ils arrivent à leurs vrais
  destinataires, avec « [test] » dans l'objet. Basculer ne déplace aucune adresse d'une liste à l'autre. **Tant que la
  préproduction sert d'essai, la laisser en mode test.**
- **Polices dans les mails** : les mails chargent Inria Serif et Inter depuis `assets/polices/` du site. Le fichier
  `assets/polices/.htaccess` de ce paquet pose l'en-tête `Access-Control-Allow-Origin` sous Apache ; si nginx sert ces fichiers
  lui-même, l'en-tête est à poser dans sa configuration (infogéreur). Sans lui, les messageries qui savent charger une police
  retombent sur la police de repli.
- **Google Analytics** : la lecture n'a été éprouvée que sur une fausse API. Le fichier de clé du compte de service est un secret :
  `pupitre/stockage/secrets/` (fermé au web, hors paquet), jamais par mail.
- **Logos produits par l'IA.** L'IA propose, une personne valide : regarder chaque logo proposé avant de le valider (est-ce bien ce
  média, entier, net ?). Les images sources et le fichier produit transitent par l'API d'Anthropic et y sont effacés à la fin de
  chaque recherche. Le PNG porte une signature de provenance (Content Credentials) qui dit qu'il sort d'un outil d'Anthropic. Un
  import de presse qui fait entrer vingt nouveaux médias lance vingt recherches (environ 4 $) : elles passent une à une, en tâche de fond.
- **Son sur téléphone** : rien n'émule un vrai téléphone. Le partage du son entre la musique et les vidéos (iPhone : volume non réglable
  par le site, donc arrêt net et non fondu ; Android) est à éprouver sur les appareils où le défaut avait été vu.
- **Metricool est en mode test** dans la base ; l'écriture et le contrôle des parutions n'ont été éprouvés que sur un faux Metricool.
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
