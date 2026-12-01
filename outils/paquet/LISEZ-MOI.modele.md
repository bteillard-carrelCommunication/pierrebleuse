# Mise en ligne de Pierre Bleuse — le site et Pupitre

**Paquet `{{PAQUET}}`** · fabriqué le {{DATE}} à {{HEURE}} · **PREMIÈRE INSTALLATION, dépôt complet, aucune migration à rejouer**

| | |
|---|---|
| **Destination** | l'hébergement de `www.pierrebleuse.com` (d'après ce qui répond : Apache, PHP, hébergement mutualisé OVH — à confirmer dans le Manager). Dépôt **à côté** de l'ancien site, pas dessus : voir § 3 |
| **Environnement** | `prod` — **uniquement** |
| **Contenu** | le site statique ({{NB_SITE}} fichiers) **et** Pupitre ({{NB_PUPITRE}} fichiers), soit **{{NB_FICHIERS}} fichiers, {{TAILLE}}** ; la base d'installation de Pupitre ; sa médiathèque |
| **Version** | Pupitre {{VERSION_PUPITRE}} · site publié en version `{{VERSION_SITE}}` · {{MIGRATIONS}} migrations, la dernière : `{{DERNIERE_MIGRATION}}` |
| **Source** | l'arbre de travail du poste, au-dessus du commit `{{COMMIT}}` (« {{SUJET_COMMIT}} »). **{{NB_MODIFIES}} chemins (fichiers ou dossiers) modifiés ou nouveaux ne sont pas commités** : le paquet reflète ce qui est sur le poste, pas le dépôt Git. Commiter avant de déposer permet de retrouver, plus tard, exactement ce qui est en ligne |

> ## 🔑 Clé de ce paquet
>
> ```
> {{CLE}}
> ```
>
> Elle ouvre la page de contrôle `pupitre/deploiement.php` (étape 6). **Elle n'existe que dans ce fichier**, qui ne monte
> jamais sur le serveur : celui-ci ne reçoit que son empreinte SHA-256. Elle ne vaut que pour ce paquet.

**En bref.** Sauvegarder l'ancien site (étape 0) → préparer PHP 8.3/8.4 et une base MySQL 8 vide (1) → déposer `A_DEPOSER/` dans un dossier
**à part** de WordPress (2) → créer `pupitre/.env` (3) → importer `BASE/` dans la base vide (4) → *(médiathèque, 5)* → ouvrir `pupitre/deploiement.php`
avec la clé : **KO = 0** (6) → première connexion par lien (7) → réglages (8) → cron (9) → effacer l'outillage (10). **Ouvrir au public**, c'est-à-dire
remplacer WordPress, est un second temps (§ 7) qui attend les points du § 1.

---

## 0. Ce qu'il faut savoir avant de commencer

**Rien de ce projet n'est en ligne.** Constat du {{DATE}} : `www.pierrebleuse.com` sert encore **l'ancien site
WordPress** (Elementor, Site Kit, CookieYes ; son plan de site compte 5 pages et une soixantaine de fiches `/event/…`),
et l'adresse sans `www` (`pierrebleuse.com`) répond avec un certificat qui ne lui correspond pas. Il n'y a donc
pas de « paquet précédent » : pas de delta, pas de fichiers écrasés, rien à rejouer côté base.

Deux conséquences, qui structurent tout ce document :

1. **On dépose à côté de WordPress, jamais dessus.** Selon l'hébergeur, l'`index.php` de WordPress peut passer avant un
   `index.html` : déposer le nouveau site à la racine ne l'afficherait pas, ou donnerait un mélange des deux. La page de
   contrôle le détecte (étape 6).
2. **Déposer et ouvrir au public sont deux gestes.** Le dépôt technique (étapes 0 à 10) peut se faire dès maintenant :
   les pages portent `noindex` et l'adresse n'est annoncée à personne. Il sert à éprouver l'hébergement (PHP, base, droits, cron, mails)
   pendant que le contenu s'achève. **L'ouverture** (§ 7), qui remplace WordPress, attend les points du § 1.

---

## 1. Avant d'ouvrir au public — {{NB_BLOQUANTS}} point(s) bloquant(s)

{{PREFLIGHT}}

⛔ = à lever avant l'ouverture · ⚠️ = décision à prendre. **Aucun de ces points n'empêche le dépôt technique** ; ils empêchent
d'ouvrir `www.pierrebleuse.com` sur ce contenu.

Ils ont été relevés à la fabrication du paquet, sans rien modifier : ni le site, ni la base. Le premier est le plus
simple à lever — Pupitre › Site internet › **Publication** › « Publier » — mais c'est un geste éditorial (c'est
l'état de la base qui part sur le site) : il revient au pilote. Une fois fait, on refabrique le paquet :

```
python3 outils/paquet/fabriquer-paquet.py
```

---

## 2. Ce que contient le paquet

| Dossier | Rôle |
|---|---|
| `A_DEPOSER/` | **Seul dossier à envoyer par FTP.** Miroir de l'arborescence web : le site à la racine, Pupitre dans `pupitre/`. {{NB_FICHIERS}} fichiers, dont **{{NB_CACHES}} fichiers cachés** (`.htaccess`, `.user.ini`, `.env.exemple`) — voir l'étape 2 |
| `BASE/` | `{{BASE_FICHIER}}` ({{BASE_TAILLE}}) : le script qui crée les {{BASE_TABLES}} tables de Pupitre avec leurs contenus. **Première installation uniquement, sur une base VIDE.** Il contient le nom et l'adresse du compte pilote et le journal d'activité : ne pas le partager. Empreinte SHA-256 : `{{BASE_SHA}}` |
| `MEDIATHEQUE/` | {{MEDIA_NB}} fichiers ({{MEDIA_TAILLE}}) : les originaux de la médiathèque, à déposer dans `pupitre/stockage/medias/` (facultatif, étape 5) |
| `OUVERTURE/` | pour le jour de l'ouverture seulement : redirections de l'ancien site, `robots.txt`, `sitemap.xml` (§ 7). **Rien à déposer maintenant** |
| `ROLLBACK/` | quoi sauvegarder avant, comment tout retirer (`A_SUPPRIMER.txt` : la liste exacte des fichiers déposés) |

Répartition des fichiers de `A_DEPOSER/` :

{{ARBORESCENCE}}

Fichiers cachés de `A_DEPOSER/` (les protections de Pupitre en dépendent) :

{{FICHIERS_CACHES}}

### Ce que la base d'installation contient — et ne contient pas

- **Contenus** : concerts, représentations, annuaire, presse, discographie, parcours, traductions, médias, modèles de
  publication et de lettre, règles de préparation, actions de communication, journal, réglages.
- **Comptes** : le compte pilote arrive **sans mot de passe**. Aucun mot de passe, aucune empreinte de mot de passe,
  aucun lien de connexion ne quitte le poste : le pilote choisit le sien à la première connexion (étape 7).
- **Vides volontairement** : liens de connexion et tentatives, file des tâches, aperçus et validations, zones de dépôt,
  courrier relevé, inscrits à la lettre.
- Les réglages « dernier passage » du poste (nuit, veille, courrier, relevé Metricool) ne voyagent pas.

---

## 3. Où déposer

Le dossier de destination se choisit une fois ; tout le reste du document dit « le dossier de destination ».

| Cas | Adresse du site | Adresse de Pupitre | À savoir |
|---|---|---|---|
| **A. Sous-dossier** de l'hébergement actuel *(le plus simple)* | `https://www.pierrebleuse.com/nouveau/` | `https://www.pierrebleuse.com/nouveau/pupitre/` | HTTPS déjà en place ; aucun réglage d'hébergement. Le dossier `nouveau/` se crée par FTP |
| **B. Sous-domaine** | `https://nouveau.pierrebleuse.com/` | `https://nouveau.pierrebleuse.com/pupitre/` | plus propre, demande un enregistrement DNS, l'ajout du domaine dans le Manager et un certificat |
| **C. Racine** (= remplacer WordPress) | `https://www.pierrebleuse.com/` | `https://www.pierrebleuse.com/pupitre/` | **ne pas faire d'emblée** : c'est l'ouverture (§ 7) |

Dans le cas A, remplacer `nouveau` par le nom de dossier voulu partout où il apparaît ci-dessous. Les pages du nouveau
site portent `noindex` : elles n'entrent pas dans Google tant que la balise reste.

**La suite suppose le cas A.** Le passage de A (ou B) à C se fait à l'ouverture, en changeant le dossier racine du domaine
dans le Manager plutôt qu'en déplaçant les fichiers (§ 7) : c'est instantané et réversible.

---

## 4. Marche à suivre

### Étape 0 — Sauvegarder l'existant *(obligatoire, 15 minutes)*

Voir `ROLLBACK/LISEZ-MOI.md` : copie FTP complète de ce qui est en ligne (surtout `wp-content/uploads/`), export de la base
de WordPress, réglages d'hébergement à noter. **Aucun fichier de l'ancien site ne sera modifié par ce dépôt**, mais c'est la seule
copie du contenu de l'ancien site.

### Étape 1 — Préparer l'hébergement

Dans le Manager de l'hébergeur (les libellés varient d'une offre à l'autre) :

1. **PHP 8.3 ou 8.4** pour le dossier de destination (éprouvé en 8.3 et 8.4 ; 8.5 non essayé).
2. **Une base MySQL 8, vide**, avec son utilisateur : relever le *nom d'hôte du serveur de base* (pas `localhost`),
   le port (3306), le nom de la base, l'utilisateur, le mot de passe. **Pas MariaDB** : le script de la base utilise des
   fonctions de MySQL 8. Les tables de Pupitre ne portent pas le préfixe `wp_` : elles ne se mélangent pas à celles de WordPress,
   mais une base dédiée reste préférable.
3. Le dossier de destination (cas A : `nouveau/` à la racine web).

### Étape 2 — Déposer `A_DEPOSER/` *(FileZilla, d'un seul envoi)*

1. Dans FileZilla : menu **Serveur › Forcer l'affichage des fichiers cachés**. *Sans cela, les `.htaccess` ne partent pas, et
   les dossiers `inclus/`, `sql/`, `stockage/` de Pupitre seraient lisibles depuis le web.*
2. Envoyer **le contenu** de `A_DEPOSER/` (pas le dossier lui-même) dans le dossier de destination, **sans s'arrêter à mi-chemin**.
   Un dépôt interrompu laisse Pupitre à moitié installé ; la page de contrôle (étape 6) le détecte fichier par fichier.
3. Vérifier : `index.html` et `pupitre/` sont à la racine du dossier de destination, et `pupitre/.htaccess` est visible.

### Étape 3 — Créer `pupitre/.env`

1. Télécharger `pupitre/.env.exemple`, le remplir **sur le poste**, l'envoyer sous le nom `pupitre/.env`, puis **supprimer la
   copie locale**. Ne jamais l'envoyer par mail ni la ranger dans ce paquet.
2. Variables :

| Variable | Valeur |
|---|---|
| `APP_URL` | adresse **exacte** de Pupitre, sans barre finale : `https://www.pierrebleuse.com/nouveau/pupitre` |
| `APP_ENV` | `prod` |
| `BD_HOTE`, `BD_PORT`, `BD_NOM`, `BD_UTILISATEUR`, `BD_MOT_DE_PASSE` | ceux de la base de l'étape 1 |
| `ANTHROPIC_API_KEY` | la clé du `.env` du poste (la copier, ne pas la retaper). Vide : l'IA est coupée, tout reste faisable à la main |
| `MAILJET_CLE`, `MAILJET_SECRET`, `MAIL_EXPEDITEUR`, `MAIL_EXPEDITEUR_NOM` | ceux du poste. **Sans eux, les liens de connexion ne partent pas par mail** : ils s'écrivent dans `pupitre/stockage/journaux/mails.log`, à lire par FTP |
| `IMAP_HOTE`, `IMAP_PORT`, `IMAP_UTILISATEUR`, `IMAP_MOT_DE_PASSE`, `IMAP_DOSSIER` | facultatif : suivi des retours de mails |
| `METRICOOL_JETON`, `METRICOOL_UTILISATEUR` | facultatif. La base est en mode **test** (marque « Comptes tests ») : les lectures et le contrôle des parutions ne visent pas les comptes de l'artiste tant qu'on n'a pas basculé dans les réglages |
| `PHP_CLI` | chemin du PHP en ligne de commande de l'hébergeur (indiqué dans l'aide de l'hébergeur). Vide : Pupitre le cherche |
| `ARTISTE_NOM`, `PILOTE_EMAIL`, `PILOTE_NOM` | inutiles ici (servent à la reprise depuis un ancien site) |

### Étape 4 — Installer la base

1. Vérifier le fichier avant envoi : `shasum -a 256 BASE/{{BASE_FICHIER}}` doit donner `{{BASE_SHA}}`.
2. Le plus simple : la page de contrôle (étape 6), bouton « Installer la base » (elle joue `pupitre/deploy/installation.sql`, même contenu). Sinon, phpMyAdmin (Manager › Bases de données › accès à phpMyAdmin) : choisir **la base vide**, onglet **Importer**, le fichier
   `BASE/{{BASE_FICHIER}}`, jeu de caractères **utf8mb4**, Exécuter. Attendu : « {{BASE_TABLES}} tables » créées, aucune erreur.
3. **Sur une base vide.** Le script supprime puis recrée chacune de ses tables : tout ce qui a été saisi dans le Pupitre du serveur est
   remplacé par l'état du poste, et le compte pilote repasse sans mot de passe (étape 7 à refaire). Tant que le poste est la référence (§ 8), c'est
   ainsi qu'on rafraîchit la copie d'essai ; une fois le serveur devenu la référence, **ne plus jamais le rejouer**.

### Étape 5 — La médiathèque *(facultatif)*

Déposer le contenu de `MEDIATHEQUE/` dans `pupitre/stockage/medias/` (le créer si besoin). Sans elle, Pupitre fonctionne mais
la médiathèque n'a pas les originaux : les médias déjà publiés restent servis par le site (`assets/pupitre/`), seuls
leurs aperçus et leur re-publication manquent.

{{MEDIA_LISTE}}

### Étape 6 — Contrôler l'installation

Ouvrir `https://www.pierrebleuse.com/nouveau/pupitre/deploiement.php`, saisir la clé du paquet (en haut de ce fichier), lancer
les contrôles. La page ne modifie rien (elle écrit puis efface aussitôt un fichier-témoin dans `stockage/`, pour s'assurer qu'il n'est pas lisible depuis le web). Elle vérifie, dans cet ordre : PHP et extensions ; `.env` (présence des variables, jamais leurs
valeurs) ; base (connexion, version, {{BASE_TABLES}} tables, migrations, compte pilote) ; **droits d'écriture** dont Pupitre a besoin pour
publier ; **empreinte de chacun des {{NB_MANIFESTE}} fichiers déposés** ; protections du web (`.env`, `stockage/`, `inclus/`, `pages/`, `gabarits/`
ne doivent PAS répondre 200).

**Attendu : KO = 0.** Les « À voir » sont expliqués dans la page. Corriger puis « Relancer les contrôles ». Cas fréquents :

| La page dit | Cause probable | Remède |
|---|---|---|
| fichiers cachés manquants | FileZilla n'envoie pas les fichiers cachés | étape 2, point 1, puis redéposer |
| `…/stockage/…` LISIBLE depuis le web | `.htaccess` ignorés (serveur Nginx, ou fichiers cachés absents) | redéposer ; sinon demander à l'hébergeur la règle équivalente |
| PHP ne peut PAS écrire dans `data/`, `index.html`… | le compte PHP n'est pas celui du FTP | droits 755 (dossiers) / 644 (fichiers) ; **ne pas** passer en 777 |
| `index.php` à côté de `index.html` | WordPress dans le même dossier | déposer dans un dossier à part (§ 3) |
| `APP_URL` ne correspond pas à cette page | adresse recopiée avec une faute ou un autre dossier | corriger `.env` |
| MariaDB / MySQL < 8 | base créée avec la mauvaise version | recréer la base en MySQL 8 |

### Étape 7 — Première connexion

Ouvrir `https://www.pierrebleuse.com/nouveau/pupitre/`. Le compte pilote n'a pas encore de mot de passe : sur la page de connexion,
déplier **« Recevoir un lien par mail »**, saisir **l'adresse du compte pilote** (celle de votre compte sur le poste de travail), puis
ouvrir le lien reçu : il est valable **quinze minutes** et ne sert **qu'une fois**. Choisir un mot de passe de 12 caractères au moins.

Sans Mailjet, le lien est dans `pupitre/stockage/journaux/mails.log` (à télécharger par FTP). Le fichier est interdit au web.

### Étape 8 — Réglages dans Pupitre

Administration › **Réglages** : « **Adresse du site** » = l'adresse publique du site déposé, avec la barre finale
(`https://www.pierrebleuse.com/nouveau/`) ; « Racine du site » : laisser `..`. Administration › **Comptes** : créer les comptes des éditeurs
(le lien « choisir son mot de passe » part par mail). Administration › **Base de données** : {{MIGRATIONS}} migrations passées.

### Étape 9 — Le cron *(tâches de fond)*

Pupitre prépare les publications des règles, relève la boîte et les parutions, rédige avec l'IA : tout cela passe par un script que
l'hébergeur doit lancer à intervalles réguliers. Manager › **Tâches planifiées (CRON)** : script `www/nouveau/pupitre/cron/taches.php`,
PHP 8.3 ou 8.4, **toutes les 5 minutes** (`0-59/5 * * * *`) ou la fréquence la plus proche que l'offre autorise. Une offre qui ne permet
qu'un passage par heure ou par jour fonctionne, avec ce retard sur les tâches.

### Étape 10 — Effacer l'outillage

Retourner sur `pupitre/deploiement.php`, **relancer les contrôles une dernière fois** (KO = 0), puis le bouton **« Effacer cet outillage »** :
il supprime `deploiement.php` et le dossier `deploy/` (manifeste, script de base, `.htaccess`), rien d'autre. Contrôler que
`https://www.pierrebleuse.com/nouveau/pupitre/deploiement.php` répond **404** — ici, la page d'erreur de WordPress, qui reçoit toutes les adresses
inconnues du domaine ; si WordPress renvoie plutôt vers l'accueil, l'essentiel est de ne plus voir la page « Déploiement de Pupitre ». *(Ce fichier est resté
en ligne trois fois de suite sur un autre projet : c'est le contrôle qu'on oublie.)*

---

## 5. Contrôles après la mise en ligne

| Adresse ou geste | Attendu |
|---|---|
| `…/nouveau/` | l'accueil du nouveau site, la nuée, la bascule FR / EN ; **l'ancien WordPress de `www.pierrebleuse.com/` est inchangé** |
| `…/nouveau/concerts.html`, `presse.html`, `mentions-legales.html` | 200 |
| `…/nouveau/pupitre/` | la page de connexion de Pupitre, sans erreur |
| `…/nouveau/pupitre/.env` | **403** (ou 404) |
| `…/nouveau/pupitre/stockage/.htaccess` | **403** |
| `…/nouveau/pupitre/inclus/amorce.php` | **403** |
| `…/nouveau/pupitre/deploiement.php` | **404** (après l'étape 10) |
| Connexion, puis le tableau de bord | s'affiche, sans message d'erreur ; « Base de données » : {{MIGRATIONS}} migrations, aucune en attente |
| Site internet › Publication | l'écart entre Pupitre et le site : **« aucun écart »** si le paquet a été fabriqué après la publication, sinon la liste des fichiers (c'est le § 1) |
| Site internet › Aperçus et validations › créer un aperçu | l'adresse `…/nouveau/apercu/<jeton>/` répond : PHP peut écrire à la racine du site |
| « Recevoir un lien par mail » avec un compte d'essai | le mail arrive (ou la ligne apparaît dans `mails.log`) |

---

## 6. Retour arrière

Valable **sans perte tant que le site n'est pas ouvert** : supprimer le dossier de destination (ou les fichiers de
`ROLLBACK/A_SUPPRIMER.txt`), supprimer la base de Pupitre et la tâche planifiée. L'ancien site n'a jamais été touché. Le détail est dans
`ROLLBACK/LISEZ-MOI.md`.

---

## 7. Ouvrir au public — remplacer l'ancien site *(second temps)*

À faire seulement quand le § 1 est levé et que Pierre Bleuse a validé le site.

1. **Lever les points du § 1 sur le poste** (il reste la référence jusqu'à l'ouverture), republier depuis Pupitre, retirer
   `<meta name="robots" content="noindex">` des 6 pages (`index.html`, `concerts.html`, `presse.html`, `mentions-legales.html`, `confidentialite.html`,
   `credits.html`) **dans le dépôt** (pas sur le serveur seulement : la prochaine publication le remettrait), puis **refabriquer le paquet**
   et rejouer les étapes 2 (fichiers) et 4 (base, puis l'étape 7 pour le mot de passe). `.env` et `stockage/` ne sont jamais touchés.
2. **Rapatrier ce qui vit dans WordPress et qu'on ne veut pas perdre.** L'ancien site sert trois fichiers téléchargeables, liés depuis d'autres sites :
   `wp-content/uploads/2025/03/2023-24-Pierre-Bleuse-Programme-biography-FRA.docx`,
   `wp-content/uploads/2025/02/2024-25-Pierre-Bleuse-Programme-biography-ENG.docx`,
   `wp-content/uploads/2022/02/PierreBleuse-Photos-LD-Marine-Pierrot-Detry.zip`.
   Le nouvel espace de téléchargement affiche pour l'instant « à venir » pour la biographie (français et anglais), les photographies et l'identité visuelle,
   alors que l'ancien site les propose déjà : les y déposer (Pupitre › « Téléchargements »), ou **garder `wp-content/uploads/` sur le serveur** :
   les redirections de `OUVERTURE/` ne les touchent pas.
3. **Basculer l'adresse publique.** Recommandé : dans le Manager, **changer le dossier racine du domaine** `www.pierrebleuse.com` pour qu'il
   pointe sur le dossier du nouveau site (instantané ; revenir à l'ancien dossier = retour arrière en une minute, WordPress intact). À défaut, déplacer les
   fichiers à la racine : c'est plus long et moins réversible. **Ne pas supprimer WordPress** avant plusieurs semaines.
4. **Poser les fichiers de `OUVERTURE/`** à la racine du site : `htaccess-redirections.txt` renommé `.htaccess`, `robots.txt`, `sitemap.xml`.
5. **Mettre à jour les adresses** : `APP_URL` dans `pupitre/.env`, réglage « Adresse du site » dans Pupitre, `Sitemap:` de `robots.txt` si le domaine change.
   Le cron garde son chemin tant que le dossier ne bouge pas ; sinon le corriger dans le Manager.
6. **Search Console** : ajouter le nouveau plan du site, surveiller les erreurs 404 pendant un mois.

Redirections prévues (relevé du plan de site de l'ancien site, le {{DATE}}) :

| Ancienne adresse | Nouvelle | Code |
|---|---|---|
| `/upcoming-concerts/`, `/concert-archives/` | `/concerts.html` | 301 |
| `/event/<nom>/` (une soixantaine de fiches) | `/concerts.html` | 301 |
| `/media/` | `/#telechargement` | 301 |
| `/privacy-policy/` | `/confidentialite.html` | 301 |
| `/legal-notices/` | `/mentions-legales.html` | 301 |
| `/wp-sitemap*.xml` | `/sitemap.xml` | 301 |
| `/author/…`, `/feed/…`, `/comments/…` | `/` | 301 |
| `/wp-admin/`, `/wp-includes/`, `/wp-json/`, `/wp-login.php`, `/xmlrpc.php` | — | 410 |

Les redirections `/event/…` envoient toutes vers la liste des concerts, faute de correspondance un à un (les fiches de l'ancien site
n'ont pas d'équivalent individuel). Elles n'ont pas été éprouvées sur l'hébergeur : après la pose du `.htaccess`, essayer chaque ligne ci-dessus
dans un navigateur ; en cas d'erreur 500, retirer le fichier.

À régler à cette occasion, hors de ce paquet : l'adresse **sans `www`** (`pierrebleuse.com`) répond avec un certificat de sécurité qui
ne lui correspond pas ; l'ajouter à l'hébergement avec son certificat, ou la rediriger vers `www`.

---

## 8. Points d'attention

- **Une seule référence à la fois.** Jusqu'à l'ouverture, le poste est la référence et le serveur une copie d'essai (on le rafraîchit par une nouvelle
  fabrication du paquet). À partir de l'ouverture, c'est le Pupitre du serveur : la base du poste n'est plus qu'une copie, et redéposer un paquet fabriqué
  sur le poste écraserait les contenus publiés depuis le serveur. Décider le jour où l'on change de référence, et s'y tenir.
- **Metricool reste en mode test** dans la base installée. Le contrôle des parutions et la lecture des résultats n'ont été éprouvés que sur un faux
  Metricool : un premier relevé réel reste à faire avant de se fier aux alertes « Publication KO ».
- **Mailjet** sert aux liens de connexion et aux notifications. La validation puis l'envoi des lettres d'information n'existent pas encore.
- **L'historique des publications** arrive sans ses fichiers de retour en arrière : « Revenir à la publication précédente » ne vaut qu'à partir de
  la première publication faite sur le serveur.
- **Sauvegardes** : Administration › Base de données › « Sauvegarder la base maintenant », et copie FTP de `pupitre/stockage/` (hors Git). Une sauvegarde
  contient les comptes : la garder hors ligne.
- **PHP 8.5** n'a pas été essayé ; rester en 8.3 ou 8.4 tant que ce n'est pas fait.

---

## 9. Volontairement exclus

| Élément | Raison |
|---|---|
{{EXCLUS}}
| `HANDOFF.md`, `LISEZ-MOI.md`, `_archives/`, `docs/`, `hypotheses/` | documentation et sources internes, jamais servies |
| `outils/`, `mise-a-jour-base/`, `.claude/`, `.git*` | outils de développement et scripts de l'autre poste |
| `apercu/` | dossier de travail que Pupitre crée lui-même (il faut que PHP puisse écrire à la racine du site) |
| `.env`, clés, mots de passe, liens de connexion | secrets : jamais dans un paquet |
