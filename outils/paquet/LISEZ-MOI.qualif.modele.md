# Préproduction Pierre Bleuse — le site et Pupitre, en remplacement de la version en ligne

**Paquet `{{PAQUET}}`** · fabriqué le {{DATE}} à {{HEURE}} · **dépôt COMPLET, qui remplace une version déjà en ligne ; la base est remplacée depuis la page de contrôle**

| | |
|---|---|
| **Destination** | `{{DESTINATION}}/` — le dossier `{{DOSSIER_SERVEUR}}` du conteneur mutualisé (`production.carrel-communication.com`, Apache derrière nginx, PHP 8.4.27 mesuré le {{DATE}}). Dépôt par FTP / FileZilla |
| **Environnement** | `qualif` (la préproduction) — **uniquement**. Ne rien déposer ailleurs avec ce paquet |
| **En ligne aujourd'hui** | le commit `{{REFERENCE}}` du {{REFERENCE_DATE}} (« {{REFERENCE_SUJET}} »), identifié par l'empreinte de 25 fichiers publics : site en version `{{VERSION_EN_LIGNE}}`, Pupitre d'avant les migrations (base de 37 tables, sans table `migrations`), avec un `pupitre/.env` qui fonctionne |
| **Ce qui change** | **{{NB_MODIFIES_REF}} fichiers écrasés, {{NB_NOUVEAUX}} nouveaux, {{NB_SUPPRIMES}} retirés**, {{NB_IDENTIQUES}} identiques ; la base remplacée par celle du poste ({{BASE_TABLES}} tables, {{MIGRATIONS}} migrations) ; `.env` et `stockage/` du serveur conservés |
| **Contenu** | le site ({{NB_SITE}} fichiers) **et** Pupitre ({{NB_PUPITRE}} fichiers) : **{{NB_FICHIERS}} fichiers, {{TAILLE}}** ; la base d'installation ; la médiathèque |
| **Version** | Pupitre {{VERSION_PUPITRE}} · site publié en version `{{VERSION_SITE}}` · dernière migration `{{DERNIERE_MIGRATION}}` |
| **Source** | l'arbre de travail du poste, au-dessus du commit `{{COMMIT}}` (« {{SUJET_COMMIT}} »). **{{NB_MODIFIES}} chemins modifiés ou nouveaux ne sont pas commités** : le paquet reflète le poste, pas Git. Commiter avant de déposer permet de retrouver plus tard ce qui est en ligne |

> ## 🔑 Clé de ce paquet
>
> ```
> {{CLE}}
> ```
>
> Elle ouvre la page de contrôle `pupitre/deploiement.php` (étapes 3 à 6). **Elle n'existe que dans ce fichier**, qui ne monte
> jamais sur le serveur : celui-ci ne reçoit que son empreinte SHA-256. Elle ne vaut que pour ce paquet.

**En bref.** Garder `pupitre/.env` et `pupitre/stockage/` du serveur (0) → déposer `A_DEPOSER/` en écrasant, fichiers cachés compris (1) →
compléter `.env` (2) → page de contrôle avec la clé (3) → **télécharger la sauvegarde de la base** (4) → **remplacer la base** (5) →
contrôles **KO = 0** et fichiers de l'ancien dépôt supprimés (6) → médiathèque (7) → première connexion par lien (8) → réglages (9) →
tâches de fond par `cron.php?cle=…` (10) → effacer l'outillage (11).

---

## 0. Ce qu'il faut savoir avant de commencer

- **La préproduction est une copie d'essai ; le poste de travail reste la référence.** Ce dépôt remet le serveur dans l'état exact du
  poste, base comprise : ce qui aurait été saisi dans le Pupitre en ligne depuis le 18/11 est remplacé. La page de contrôle fait
  télécharger la base d'avant, et ne remplace rien sans deux cases cochées.
- **Le `.env` du serveur est à garder** : il porte les identifiants de la base interne du conteneur, les seuls qui marchent. Il manque
  seulement les variables apparues depuis (étape 2).
- **Les droits d'écriture sont le point à surveiller sur ce conteneur.** PHP y tourne sous `www-data` (33) alors que les fichiers
  déposés en SFTP appartiennent au compte `carrel` (1001) : mesuré sur NotaMap, le 25/09/2026, où 775 n'a pas suffi. Pupitre doit
  écrire les fichiers du site à chaque publication (il écrit un fichier temporaire puis le renomme : il lui suffit que le **dossier**
  soit inscriptible). La page de contrôle le mesure ; le remède est à l'étape 3.
- **Derrière le nginx**, PHP ne voit pas le https : Pupitre tenait son cookie de session sans l'attribut `Secure` (mesuré sur la
  version en ligne). Ce paquet le corrige d'après `APP_URL` et l'en-tête `X-Forwarded-Proto`.
- **La préproduction reste invisible des moteurs** : les 6 pages portent `noindex`, Pupitre envoie `X-Robots-Tag`, et ce paquet
  ajoute un `.htaccess` à la racine de `{{DOSSIER_SERVEUR}}` (`X-Robots-Tag: noindex, nofollow`, pas de listage), propre à cet
  environnement — il n'ira pas en production.
- **Aucune migration à jouer** : la base arrive déjà au niveau `{{DERNIERE_MIGRATION}}`.

---

## 1. Pour mémoire : ce qui empêche encore d'OUVRIR le site au public ({{NB_BLOQUANTS}} bloquant(s))

{{PREFLIGHT}}

⛔ = à lever avant l'ouverture · ⚠️ = décision à prendre. **Aucun de ces points n'empêche le dépôt en préproduction** : c'est
précisément pour les regarder en ligne qu'on la fait. Ils ont été relevés à la fabrication, sans rien modifier. Une fois les
contenus corrigés **sur le poste** et publiés, on refabrique le paquet (`python3 outils/paquet/fabriquer-paquet.py --env qualif`)
et on rejoue les étapes 1, 4, 5 et 8.

---

## 2. Ce que contient le paquet

| Dossier | Rôle |
|---|---|
| `A_DEPOSER/` | **Seul dossier à envoyer par FTP.** Miroir de `{{DOSSIER_SERVEUR}}` : le site à la racine, Pupitre dans `pupitre/`. {{NB_FICHIERS}} fichiers, dont **{{NB_CACHES}} fichiers cachés** — voir l'étape 1 |
| `BASE/` | `{{BASE_FICHIER}}` ({{BASE_TAILLE}}) : le script qui crée les {{BASE_TABLES}} tables de Pupitre avec leurs contenus, **sans mot de passe** ni donnée de personne (liens, tâches, dépôts, courrier). La même copie est dans `A_DEPOSER/pupitre/deploy/installation.sql`, que la page de contrôle joue (étape 5) et efface (étape 11). Empreinte SHA-256 : `{{BASE_SHA}}`. Il contient le nom et l'adresse du compte pilote et le journal : ne pas le partager |
| `MEDIATHEQUE/` | {{MEDIA_NB}} fichiers ({{MEDIA_TAILLE}}) : les originaux de la médiathèque, à déposer dans `pupitre/stockage/medias/` (étape 7) |
| `ROLLBACK/` | les versions en ligne des fichiers écrasés et retirés (`A_REPOSER/`, tirées de Git au commit `{{REFERENCE}}`), la liste des fichiers nouveaux (`A_SUPPRIMER.txt`), la marche à suivre |

Répartition des fichiers de `A_DEPOSER/` :

{{ARBORESCENCE}}

Fichiers cachés de `A_DEPOSER/` (les protections de Pupitre en dépendent ; FileZilla ne les envoie que si on le lui demande) :

{{FICHIERS_CACHES}}

### Fichiers de l'ancien dépôt qui ne font plus partie du site

Le paquet ne les contient pas ; un dépôt FileZilla ne les retire pas. La page de contrôle dit lesquels sont encore en ligne et les
supprime d'un bouton (liste fermée, écrite dans la page). Ils ne gênent pas le site — mais les deux premiers sont servis au public.

{{FANTOMES_LISTE}}

---

## 3. Marche à suivre

### Étape 0 — Garder de côté ce qui est en ligne *(5 minutes)*

Par FTP, télécharger sur le poste : `{{DOSSIER_SERVEUR}}pupitre/.env` et `{{DOSSIER_SERVEUR}}pupitre/stockage/` (dossier entier).
La base d'avant sera téléchargée à l'étape 4, par la page. Le reste des fichiers est dans `ROLLBACK/` (voir son LISEZ-MOI).
**Ne pas supprimer `pupitre/.env` ni `pupitre/stockage/` du serveur** : le dépôt les laisse en place.

### Étape 1 — Déposer `A_DEPOSER/` *(FileZilla, d'un seul envoi, en écrasant)*

1. FileZilla : menu **Serveur › Forcer l'affichage des fichiers cachés**. *Sans cela, les `.htaccess` et `.user.ini` ne partent
   pas : `inclus/`, `pages/`, `stockage/` deviendraient lisibles depuis le web, et la préproduction indexable.*
2. Envoyer **le contenu** de `A_DEPOSER/` (pas le dossier lui-même) dans `{{DOSSIER_SERVEUR}}`, **en écrasant tout** (« Remplacer »
   pour tous les fichiers), **sans s'arrêter à mi-chemin**. Le dépôt n'écrase ni `.env` ni `stockage/` (absents du paquet).
3. Vérifier : `{{DOSSIER_SERVEUR}}.htaccess`, `{{DOSSIER_SERVEUR}}pupitre/.htaccess` et `{{DOSSIER_SERVEUR}}pupitre/deploy/` sont visibles.

### Étape 2 — Compléter `pupitre/.env` du serveur

Dans le `.env` téléchargé à l'étape 0, **ajouter** ce qui manque (modèle : `A_DEPOSER/pupitre/.env.exemple`), puis le renvoyer
sous le même nom. **Ne pas** toucher aux lignes `BD_*` : elles marchent.

| Variable | Valeur |
|---|---|
| `APP_URL` | doit valoir exactement `{{DESTINATION_PUPITRE}}` (sans barre finale) ; la page de contrôle le vérifie |
| `APP_ENV` | `prod` (en `dev`, le détail des erreurs s'affiche aux visiteurs) |
| `CRON_CLE` | **nouvelle** : 24 caractères au moins, tirés au hasard — la clé de l'adresse des tâches de fond (étape 10). Sur le poste : `php -r 'echo bin2hex(random_bytes(16));'` |
| `ANTHROPIC_MODELE_RECHERCHE` | nouvelle, facultative (modèle plus léger pour les recherches web) |
| `METRICOOL_JETON`, `METRICOOL_UTILISATEUR` | nouvelles, facultatives : les copier du poste si on veut le contrôle des parutions en préproduction. La base arrive en mode **test** (marque « Comptes tests ») |
| `IMAP_HOTE`, `IMAP_PORT`, `IMAP_UTILISATEUR`, `IMAP_MOT_DE_PASSE`, `IMAP_DOSSIER` | nouvelles, facultatives : suivi des retours de mails |
| `MAILJET_CLE`, `MAILJET_SECRET`, `MAIL_EXPEDITEUR`, `MAIL_EXPEDITEUR_NOM` | déjà là ou non : **sans elles, les liens de connexion s'écrivent dans `pupitre/stockage/journaux/mails.log`** au lieu de partir par mail (étape 8) |
| `PHP_CLI` | vide : Pupitre cherche lui-même ; sur ce conteneur `exec` peut être interdit, la page le dit (étape 10) |

Ne jamais envoyer ce fichier par mail ni le ranger dans ce paquet.

**Si la page dit « Connexion à la base : … » KO et la sonde `[1045] Access denied for user 'pupitre'…`** : le compte n'existe pas
sur ce MySQL. Avec phpMyAdmin (onglet SQL, aucune base sélectionnée, un compte qui peut créer des utilisateurs) : jouer
`BASE/0-compte-et-base.sql` après y avoir mis le mot de passe de `BD_MOT_DE_PASSE`. Sans ce droit : `DEMANDE-HEBERGEUR.md`.

### Étape 3 — Ouvrir la page de contrôle

`{{DESTINATION_PUPITRE}}/deploiement.php`, saisir la clé, « Lancer les contrôles ». La page ne modifie rien à ce stade (elle écrit
puis efface aussitôt un fichier-témoin dans `stockage/`). Attendu après l'étape 1 :

| Section | Attendu |
|---|---|
| PHP et hébergement | 8.4.x, toutes les extensions requises chargées ; `exec` permis ou non (information) |
| `.env` | tout « renseignée » ; `CRON_CLE` OK ; `APP_URL correspond à cette page` OK |
| Base de données | connexion établie, MySQL 8.4 ; **« 37 tables, sans table migrations : base d'une version antérieure »** (À voir : c'est l'étape 5) |
| Droits d'écriture | **c'est ici que ça peut être KO** (voir ci-dessous) |
| Fichiers déposés | « les {{NB_MANIFESTE}} fichiers sont présents et identiques » ; « Fichiers de l'ancien dépôt » À voir (étape 6) |
| Protections du web | tout OK, ou « non vérifiable depuis le serveur » (alors l'essayer dans un navigateur, voir § 4) |

**Si des droits d'écriture sont KO** : dans FileZilla, clic droit sur le dossier › *Droits d'accès du fichier…* › `777`, pour chacun
des dossiers que la page nomme — vraisemblablement `{{DOSSIER_SERVEUR}}` lui-même (remplacement des pages, création de `apercu/`),
`data/`, `css/`, `assets/`, `assets/pupitre/`, `pupitre/`, et `pupitre/stockage/` **avec ses sous-dossiers** (« Récursion dans les
sous-répertoires », dossiers seulement). Les fichiers peuvent rester en 644. Puis « Relancer les contrôles ». Solution propre, à
demander à l'infogéreur quand on voudra : `chown -R 1001:33` + `chmod 2775` sur ces dossiers.

### Étape 4 — Télécharger la sauvegarde de la base *(obligatoire)*

Bouton « **Télécharger une sauvegarde de la base** » : un `.sql` de toute la base en ligne (37 tables) arrive sur le poste. Vérifier
qu'il se termine par « Fin de la sauvegarde (… tables, … lignes) », le ranger hors ligne (il contient le compte pilote). C'est le seul
retour arrière de la base.

### Étape 5 — Remplacer la base

Cocher « J'ai téléchargé la sauvegarde » et « Je veux remplacer les 37 tables », puis « **Remplacer la base** ». Attendu : « Base
installée : … instructions jouées, {{BASE_TABLES}} tables à présent ». La table `publications_reseaux` de l'ancienne version est
retirée au passage. Tout est rejouable en cas d'interruption. Puis « Relancer les contrôles » : Base de données → **{{BASE_TABLES}}
tables**, **{{MIGRATIONS}} migrations passées**, « Compte pilote : 1 actif, 0 compte avec mot de passe ».

### Étape 6 — Contrôles verts et ménage

« Relancer les contrôles » doit donner **KO = 0**. Puis « **Supprimer les fichiers de l'ancien dépôt** » (section « Fichiers de
l'ancien dépôt »), et relancer : « aucun des … chemins connus n'est resté en ligne ».

### Étape 7 — La médiathèque

Déposer le contenu de `MEDIATHEQUE/` dans `{{DOSSIER_SERVEUR}}pupitre/stockage/medias/` (le créer s'il manque). Sans eux, la
médiathèque en ligne n'a pas les originaux de ces cinq médias ; ceux déjà publiés restent servis par `assets/pupitre/`.

{{MEDIA_LISTE}}

### Étape 8 — Première connexion

`{{DESTINATION_PUPITRE}}/` : le compte pilote arrive **sans mot de passe** (l'ancien, s'il existait, n'est plus valable). Déplier
**« Recevoir un lien par mail »**, saisir l'adresse du compte pilote (celle du poste), ouvrir le lien reçu (quinze minutes, une seule
fois), choisir un mot de passe de 12 caractères au moins. Sans Mailjet dans `.env`, le lien est dans
`pupitre/stockage/journaux/mails.log` (par FTP ; le fichier est interdit au web).

### Étape 9 — Réglages

Administration › **Réglages** : « Adresse du site » = `{{DESTINATION}}/` (avec la barre finale) ; « Racine du site » : laisser `..`.
Administration › **Base de données** : {{MIGRATIONS}} migrations, aucune en attente. Site internet › **Publication** : « aucun écart »
si le paquet a été fabriqué après la publication sur le poste, sinon la liste des fichiers (c'est le § 1 : ne pas publier depuis le
serveur, corriger sur le poste).

### Étape 10 — Les tâches de fond

Elles tournent par un tour toutes les cinq minutes (publications préparées par les règles, textes rédigés par l'IA, relevé Metricool,
contrôle des parutions, courrier, aperçus expirés, alertes de la nuit). Trois façons, cumulables :

1. **À la main** : ouvrir `{{DESTINATION_PUPITRE}}/cron.php?cle=LA_CLE` (la valeur de `CRON_CLE`) dans le navigateur ; la réponse est
   une ligne par chose faite, ou « rien à faire ». `&nuit=1` force le recalcul des alertes.
2. **Par un service externe d'appel d'adresses** (cron-job.org, EasyCron, UptimeRobot en mode « heartbeat »…) : la même adresse,
   toutes les 5 minutes, méthode GET (ou POST avec un champ `cle`), délai d'attente 60 s au moins. Un appel sans clé répond 403,
   une adresse fermée 404 : le service le verra comme une erreur, c'est voulu. Changer `CRON_CLE` dans `.env` révoque l'ancienne
   adresse.
3. **Le bouton « Lancer maintenant »** du tableau de bord, seulement si la page de contrôle a dit `exec` permis.

Sur le poste, le même tour reste `php pupitre/cron/taches.php`.

### Étape 11 — Effacer l'outillage

Retourner sur `pupitre/deploiement.php`, relancer les contrôles une dernière fois (KO = 0), puis « **Effacer cet outillage** » :
`deploiement.php` et le dossier `deploy/` (manifeste, script de base, `.htaccess`) disparaissent. Contrôler que
`{{DESTINATION_PUPITRE}}/deploiement.php` répond **404**. *(Sur un autre projet, ce fichier est resté en ligne trois fois de suite.)*

---

## 4. Contrôles après la mise en ligne

| Adresse ou geste | Attendu |
|---|---|
| `{{DESTINATION}}/` | l'accueil, la nuée, la bascule FR / EN, la presse (vide ou avec les faux articles tant que le § 1 n'est pas levé) |
| `{{DESTINATION}}/concerts.html`, `presse.html`, `mentions-legales.html` | 200 ; en-tête `x-robots-tag: noindex, nofollow` sur chaque page (`curl -sI`) |
| `{{DESTINATION}}/data/presse-exemples.js` | **404** (fichier de l'ancien dépôt supprimé à l'étape 6) |
| `{{DESTINATION_PUPITRE}}/` | la page de connexion de Pupitre ; cookie `pupitre` avec `Secure` (outils du navigateur › Application › Cookies) |
| `{{DESTINATION_PUPITRE}}/.env`, `/stockage/.htaccess`, `/inclus/amorce.php` | **403** |
| `{{DESTINATION_PUPITRE}}/cron.php` (sans clé) | **403** ; avec la clé : du texte, « fin du tour » en dernière ligne |
| `{{DESTINATION_PUPITRE}}/deploiement.php` | **404** (après l'étape 11) |
| Tableau de bord | s'affiche ; « Base de données » : {{MIGRATIONS}} migrations, aucune en attente |
| Site internet › Aperçus et validations › créer un aperçu | l'adresse `{{DESTINATION}}/apercu/<jeton>/` répond : PHP écrit à la racine |
| Réglages › « Ce poste » | les connexions renseignées (IA, Metricool, mails…) sont « en place » ; dernier tour des tâches de fond daté après un appel de `cron.php` |

---

## 5. Retour arrière

`ROLLBACK/LISEZ-MOI.md` : reposer `ROLLBACK/A_REPOSER/`, supprimer les fichiers de `ROLLBACK/A_SUPPRIMER.txt`, réimporter la sauvegarde
de l'étape 4 (phpMyAdmin, ou `php pupitre/sql/restaurer.php <fichier> --oui`), remettre `.env` et `stockage/` de l'étape 0.
Valable tant que la sauvegarde de l'étape 4 existe.

---

## 6. Points d'attention

- **Une seule référence : le poste.** Tant que la préproduction sert à regarder, on ne travaille pas dedans — ou alors on sait que le
  prochain paquet effacera ce travail (sauf `stockage/`). Le jour où la préproduction deviendra la production, c'est le serveur qui
  deviendra la référence (paquet `--env prod`, § 7 de son LISEZ-MOI).
- **Metricool est en mode test** dans la base ; le contrôle des parutions n'a été éprouvé que sur un faux Metricool. Un premier
  relevé réel sur la marque « Comptes tests » reste à faire avant de se fier aux alertes « Publication KO ».
- **Mailjet** : les liens de connexion et les notifications partent par mail si les clés sont dans `.env` ; en préproduction, les
  destinataires sont les vrais comptes (le pilote). L'envoi des lettres n'existe pas encore.
- **Tâches de fond par adresse** : la clé passe dans l'adresse, donc dans les journaux du serveur et du service d'appel. C'est accepté
  pour une clé qui n'ouvre que ce tour ; la changer dans `.env` suffit à la révoquer.
- **Sauvegardes** : Administration › Base de données › « Sauvegarder la base maintenant » écrit dans `pupitre/stockage/sauvegardes/`
  (hors web) ; une copie FTP de `pupitre/stockage/` de temps en temps.

---

## 7. Volontairement exclus

| Élément | Raison |
|---|---|
{{EXCLUS}}
| `HANDOFF.md`, `LISEZ-MOI.md`, `_archives/`, `docs/`, `hypotheses/` | documentation et sources internes, jamais servies |
| `outils/`, `mise-a-jour-base/`, `.claude/`, `.git*` | outils de développement et scripts de l'autre poste |
| `apercu/` | dossier de travail que Pupitre crée lui-même |
| `OUVERTURE/` (redirections de l'ancien site, robots.txt, sitemap) | n'a de sens qu'en production, sur `www.pierrebleuse.com` : fabriqué avec `--env prod` |
| `.env`, clés, mots de passe, liens de connexion | secrets : jamais dans un paquet |
