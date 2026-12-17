# 02 — Contrats de liaison

Ce chapitre décrit tout ce qui relie le système à l'extérieur, et le contrat entre le site et Pupitre.

- [A. Principes communs](#a-principes-communs)
- [B. Applications externes](#b-applications-externes) : Anthropic, Mailjet, Metricool, IMAP, flux d'actualités, pages web, YouTube, cron, outils système, fréquentation du site
- [C. Contrat entre le site et Pupitre](#c-contrat-entre-le-site-et-pupitre) : fichiers de données, zones statiques, version
- [D. Points d'entrée publics de Pupitre](#d-points-dentrée-publics-de-pupitre)
- [E. Variables d'environnement](#e-variables-denvironnement)

---

## A. Principes communs

- **Client HTTP : cURL**, écrit à la main. Aucun SDK, aucune bibliothèque tierce. La boîte IMAP est lue par un client maison sur
  `stream_socket_client` (l'extension `imap` de PHP n'est pas requise).
- **Aucun flux entrant d'un service tiers** : ni webhook Mailjet, ni webhook Metricool, ni rappel Anthropic. Pupitre interroge, il
  n'est jamais appelé par ces services. Les seules portes ouvertes sans session sont `cron.php` (clé) et `inscription.php` (formulaire).
- **Mode dégradé partout** : un service non configuré ou en panne ne bloque jamais un écran. Chaque fiche ci-dessous dit ce qui se
  passe sans lui.
- **Les secrets sont dans `pupitre/.env`**, lu par `env()` (`pupitre/inclus/config.php`). Une variable absente retombe sur
  l'environnement du processus (`getenv`), puis sur la valeur par défaut du code.
- **Journaux** : fichiers `pupitre/stockage/journaux/<nom>.log` (`journal_fichier()`), table `journal` (`journaliser()`), table
  `appels_ia`, table `courriers`. Ni clé, ni contenu envoyé à l'IA, ni réponse brute d'un service n'y sont écrits.
- **Faux services d'essai** : `pupitre/tests/faux-services.py` et `faux-metricool.py` simulent Metricool (réseaux et fréquentation
  du site), le flux d'actualités, des pages web et l'API de l'IA sur `127.0.0.1`. Ils se branchent par des variables réservées aux essais (§ E.2).

---

## B. Applications externes

### B.1 API Anthropic (Claude)

Le rôle fonctionnel de l'IA est décrit au chapitre 05. Ici, le contrat technique.

| | Appel standard | Recherche sur le web |
|---|---|---|
| Fonction | `pupitre/inclus/ia.php:ia_appeler()`, enveloppée par `ia_services.php:ia_structure()` | `pupitre/inclus/ia_recherche.php:ia_chercher()` |
| Adresse | `POST https://api.anthropic.com/v1/messages` | la même |
| En-têtes | `content-type: application/json`, `anthropic-version: 2026-10-21`, `x-api-key` | les mêmes |
| Modèle | `ANTHROPIC_MODELE`, défaut `claude-opus-5-5` | `ANTHROPIC_MODELE_RECHERCHE`, sinon le même |
| `max_tokens` | 64 000 | 16 000 |
| Réponse | en flux (`stream: true`, événements SSE) | entière |
| Effort | `output_config.effort`, `high` par défaut, réglé par service (`low`, `medium`) | `medium` par défaut |
| Sortie contrainte | `output_config.format = {type: json_schema, schema}` quand un schéma est fourni | aucune : le dernier bloc JSON du texte est extrait par `json_extraire()` |
| Outils | aucun | outil serveur `web_search_20260209` (`max_uses` de 1 à 12, selon le service : 4, 6 ou 8) ; repli sur `web_search_20250305` si l'API refuse la version |
| Repli de modèle | `fallbacks: "default"` et en-tête `anthropic-beta: server-side-fallback-2026-07-01`, pour les modèles listés dans `IA_MODELES_AVEC_REPLI` | non |
| Température, réflexion | non fixées | non fixées |
| Délais | connexion 20 s, total 900 s | connexion 20 s, 600 s par tour |
| Reprises | 3 essais (pauses de 3 s puis 6 s) sur erreur réseau, HTTP 408, 409, 429, 500, 502, 503, 504, 529, ou erreurs `overloaded_error`, `api_error`, `rate_limit_error`. `ia_structure()` ajoute **une** relance si la réponse ne passe pas le contrôle du programme | aucune sur erreur passagère ; 6 tours au plus quand l'API rend `pause_turn` |

**Données envoyées** : une consigne système (fichier `pupitre/inclus/consignes/<nom>.md`) et un message utilisateur fait de blocs :
texte, PDF en base64 (bloc `document`), image en base64 (JPEG, PNG ou WebP, 4,5 Mo au plus).

**Troisième forme d'appel, depuis la 1.8 : l'exécution de code et l'API des fichiers** (`pupitre/inclus/ia_fichiers.php`, pour la
production du logo d'un média : chap. 05, § 3.12). Mêmes en-têtes, aucun en-tête de bêta propre.

| | |
|---|---|
| Déposer un fichier | `POST https://api.anthropic.com/v1/files`, formulaire `multipart/form-data` : `file`, et `expires_in_seconds` = 3600. Réponse : `{id: "file_…", filename, mime_type, size_bytes, downloadable}`. Un fichier déposé ne se retélécharge pas |
| Faire travailler le modèle | `POST /v1/messages`, réponse entière, `max_tokens` 16 000, `tools: [{type: "code_execution_20260521", name: "code_execution"}]`, `output_config.effort` (moyen), repli de modèle comme l'appel standard. Dans le message : blocs `text`, `image` (base64), et `{type: "container_upload", file_id}` par fichier déposé |
| Suivre un travail | `stop_reason: "pause_turn"` : la réponse est renvoyée telle quelle avec `container` = `container.id` de la réponse (sinon nouveau bac à sable, fichiers perdus) ; cinq tours au plus. Le même `container` sert à poursuivre la conversation (une correction demandée) |
| Relever les fichiers produits | tout `file_id` présent dans les blocs `…_tool_result` de la réponse (`ia_fichiers_produits()`) ; seuls les fichiers écrits à la racine de `$OUTPUT_DIR` sont rendus |
| Reprendre un fichier produit | `GET /v1/files/{id}` (nom, type, taille) ; `GET /v1/files/{id}/content` (les octets, 8 Mo au plus) |
| Effacer | `DELETE /v1/files/{id}`, pour chaque fichier déposé ou produit, en fin de traitement, réussite ou échec |
| Délais et reprises | connexion 20 s ; 600 s par tour ; 3 essais sur HTTP 429, 500, 502, 503, 504, 529 (pas sur un délai dépassé : le travail a pu être fait et compté) |
| Journal | une ligne `appels_ia` par appel à `ia_executer()` (jetons cumulés des tours) ; les requêtes à `/v1/files` ne consomment pas de jetons et ne sont pas journalisées |
| Fausse API des essais | `tests/faux-services.py` sert `/anthropic/v1/files…` et simule l'exécution de code ; `ANTHROPIC_URL` (127.0.0.1 seulement) déplace les deux adresses ensemble |

**Données reçues exploitées** : le texte, `stop_reason`, `usage.input_tokens`, `usage.output_tokens`, le modèle réel ; pour la
recherche, les citations (`url`, `title`) et les résultats de recherche, qui servent à vérifier qu'une adresse a réellement été vue.

**Erreurs** : `refusal` → « refusé » ; `max_tokens` → « réponse incomplète » ; flux vide ou sans `stop_reason` → « flux interrompu » ;
un message lisible par code HTTP (401, 402, 403, 404, 413, 400, 429, réseau).

**Sans clé** (`ANTHROPIC_API_KEY` vide) : `ia_configuree()` est faux, les boutons sont désactivés, chaque écran reste utilisable à la main.

**Journal** : table `appels_ia` (objet, modèle, jetons d'entrée et de sortie, durée, résultat `ok` / `refus` / `tronque` / `erreur`,
tâche). **Jamais** la clé, le contenu envoyé ni la réponse. Les 20 derniers appels sont visibles sur l'écran « Journal » (pilote).

**Déclencheur** : presque toujours une tâche de fond (chapitre 03). Seules la géolocalisation d'une ville et la traduction d'un
texte isolé se font dans la requête web.

**Protection de la clé** : `ANTHROPIC_URL` (fausse API d'essai) n'est acceptée que sous la forme `http://127.0.0.1:<port>/` ; toute
autre valeur est ignorée, pour que la clé ne parte jamais ailleurs.

### B.2 Mailjet

Trois usages, trois contrats. Authentification commune : HTTP Basic `MAILJET_CLE:MAILJET_SECRET`.

**a) Envoi des mails** — `pupitre/inclus/mail.php:envoyer_mail()`

En mode test des mails (`mails_mode()`, réglage `mails_mode`), `Subject` est précédé de « [test] » ; les destinataires ne changent pas.
De même pour une lettre envoyée à la liste de test (brouillon de campagne, usage c). Les inscriptions du site entrent dans la liste
du mode actif (`contactslist/<liste>/managecontact`) : celle des abonnés (`MAILJET_LISTE_ID`) ou la liste de test (réglage
`mailjet_liste_test`). Voir le chapitre 04, § N ter.

| | |
|---|---|
| Adresse | `POST https://api.mailjet.com/v3.1/send` |
| Envoyé | `{ Messages: [ { From{Email, Name}, To[{Email, Name}], Subject, TextPart, HTMLPart, ReplyTo? } ] }`. `From` = `MAIL_EXPEDITEUR`, `MAIL_EXPEDITEUR_NOM` |
| Reçu | le code HTTP et `Messages[0].To[0].MessageID`, gardé pour le suivi |
| Délai | 15 s, aucune reprise |
| Mails concernés | lien de connexion ou de mot de passe ; demande et décision de validation d'un aperçu ; invitation à déposer des images ; mails aux inscrits de la lettre (bienvenue, déjà inscrit, à confirmer) ; « article attendu paru » de la veille ; point de l'équipe. Leur registre : `MAILS` (`inclus/mails_textes.php`) |
| Sans configuration | le message entier est écrit dans `stockage/journaux/mails.log`, statut `non_envoye` |
| Adresses d'essai | les domaines `test`, `example`, `invalid`, `localhost`, `example.com/.org/.net` ne reçoivent **jamais** rien (`MAIL_DOMAINES_ESSAI`) |
| Trace | `mails.log` ; table `courriers` (`sens = 'envoye'`), sans le texte si l'option `secret` est posée |

Depuis la version 1.9 (13/12/2026), **un seul gabarit** (`mail_gabarit()`) habille tous les mails, à la charte du **site** : en-tête
à la couleur de fond du site (`couleur_fond_publiee()`, à défaut `couleur_fond()`), logo du site (`MAIL_LOGO_SITE`), polices du
site (`MAIL_POLICES_SITE`, repli Georgia et Helvetica), pied fixe (`MAIL_PIED`, lien `MAIL_CARREL`). Le logo et les polices sont
chargés à l'adresse du **site** (`site_adresse()`) : le site doit être joignable publiquement pour qu'ils s'affichent. Une
messagerie ne charge une police d'un autre domaine que si le serveur l'y autorise (`Access-Control-Allow-Origin`) : c'est le
rôle de `assets/polices/.htaccess` (Apache, `mod_headers`) ; derrière un nginx qui sert les fichiers lui-même, la même en-tête
est à poser dans sa configuration. Sans elle, le mail s'affiche dans les polices de repli.

**b) Suivi du devenir des mails** — `pupitre/inclus/courrier.php:courrier_suivre_envois()`

`GET https://api.mailjet.com/v3/REST/message/{MessageID}`. Le champ `Data[0].Status` est traduit : `sent` → remis, `opened` → ouvert,
`clicked` → cliqué, rebonds → rejeté, `spam`, `blocked` → bloqué. 60 envois au plus par passage, des 10 derniers jours. Déclenché
toutes les 30 minutes par le cron quand la boîte IMAP est réglée.

**c) Liste de contacts de la lettre** — `pupitre/inclus/lettre.php:inscription_mailjet_action()`

| | |
|---|---|
| Adresse | `POST https://api.mailjet.com/v3/REST/contactslist/{MAILJET_LISTE_ID}/managecontact` |
| Envoyé | `{ Email, Action }` : `addnoforce` (inscription), `addforce` (réinscription d'une adresse qui s'était désinscrite), `unsub` (désinscription) |
| Reçu | `Data[0].ContactID` ; en erreur `ErrorMessage` |
| Rattrapage | chaque nuit, 100 adresses au plus (`inscriptions_synchroniser()`), et par bouton |
| Garantie | l'inscription est **enregistrée en base avant** l'appel : un échec Mailjet ne fait jamais perdre une inscription |
| Sans configuration | les inscrits restent dans Pupitre, l'écran « Inscriptions à la lettre » le dit |

**d) Envoi d'une lettre à une liste** (version 1.5) — `pupitre/inclus/mailjet_campagne.php`

| Appel | Usage |
|---|---|
| `GET /v3/REST/contactslist` | les listes de contacts et leur nombre de contacts |
| `POST /v3/REST/campaigndraft` | crée le brouillon : `Locale`, `Sender`, `SenderName`, `SenderEmail`, `Subject`, `ContactsListID`, `Title`, `EditMode: html2` ; l'identifiant est `Data[0].ID` |
| `POST /v3/REST/campaigndraft/{id}/detailcontent` | pose la lettre : `Html-part`, `Text-part` |
| `POST /v3/REST/campaigndraft/{id}/test` | essai : `Recipients [{Email}]` |
| `POST /v3/REST/campaigndraft/{id}/schedule` | programme : `Date` (RFC 3339) |
| `POST /v3/REST/campaigndraft/{id}/send` | envoie tout de suite |
| `DELETE /v3/REST/campaigndraft/{id}/schedule` | annule un envoi programmé |
| `GET /v3/REST/campaigndraft/{id}/status` | `Draft`, `Programmed`, `Sent`… |

Garde-fous : réglage `mailjet_envoi` (arrêté par défaut ; `test` : seulement vers la liste de test ; `reel` : aussi vers la liste
des abonnés) ; toujours un bouton, avec le nombre de contacts à confirmer ; une lettre sans lien de désinscription de Mailjet
(`[[UNSUB_LINK_…]]`) n'est pas envoyée à une liste ; une lettre partie ne repart pas. **Éprouvé contre un faux Mailjet seulement.**
Le suivi (ouvertures, clics, désinscriptions) se lit dans Mailjet : Pupitre ne le relève pas.

Deux limites à connaître :

- **Pupitre envoie lui-même un seul mail de masse : le point de l'équipe**, interne, un message par destinataire (40 au plus).
- **Par défaut, Pupitre n'envoie pas la lettre** : il la compose (modèle HTML + zones), on la télécharge et on la colle dans l'outil
  d'envoi de Mailjet. L'envoi depuis Pupitre (point d ci-dessus) n'existe que si un pilote l'a ouvert.
- **Le sens est unique.** Une désinscription faite par le lien de Mailjet ne revient pas dans Pupitre. Supprimer une adresse dans
  Pupitre ne la retire pas de la liste Mailjet.

### B.3 Metricool

En mode test (`metricool_mode()`), le texte envoyé (`text`) finit par « #test » (`publication_texte_envoye()`) ; vers les vrais
comptes, jamais.

**Par défaut, Pupitre lit Metricool et n'y écrit rien.** Depuis la version 1.5, un pilote peut ouvrir l'écriture : une action peut
alors être programmée depuis sa fiche (voir « Écriture » plus bas). Sans cela, la programmation se fait dans Metricool.

| | |
|---|---|
| Fonction | `pupitre/inclus/metricool.php:metricool_appeler()` |
| Base | `https://app.metricool.com/api` |
| Authentification | en-tête `X-Mc-Auth` (`METRICOOL_JETON`), paramètres `userId` (`METRICOOL_UTILISATEUR`) et `blogId` (la marque du mode actif) |
| Délais | connexion 10 s, total 40 s, aucune reprise automatique |

| Chemin (GET) | Usage |
|---|---|
| `/admin/simpleProfiles` | liste des marques du compte (écran Réglages) |
| `/v2/analytics/posts/{instagram, facebook, linkedin, tiktok, twitter, threads, bluesky}` | publications parues et leurs mesures |
| `/v2/analytics/reels/{instagram, facebook}` | reels |
| `/v2/scheduler/posts` | calendrier des posts programmés |
| `/v2/scheduler/posts/{id}` | un post programmé, désigné par la référence `mc:<id>` |
| `/v2/analytics/timelines` | mesures d'un compte, jour par jour (une lecture par réseau et par mesure) |

**Écriture** (`pupitre/inclus/metricool_ecriture.php`, version 1.5) :

| Appel | Usage |
|---|---|
| `POST /v2/scheduler/posts` | programmer une action, ou l'envoyer en brouillon |
| `DELETE /v2/scheduler/posts/{id}` | retirer un post envoyé par Pupitre |

Corps envoyé : `publicationDate {dateTime: "AAAA-MM-JJTHH:MM:SS", timezone}` (heure locale, fuseau à part), `text`,
`providers [{network}]`, `autoPublish: true`, `draft`, `shortener: false`, `saveExternalMediaFiles: true`, `media` (adresses),
et le bloc du réseau (`instagramData`, `facebookData` : `POST` ou `REEL` ; `linkedinData` : `post`). La réponse de création
n'étant pas documentée, l'identifiant du post est cherché à plusieurs endroits (`metricool_id_cree()`) ; s'il manque, l'action est
quand même « programmée » et le contrôle des parutions la retrouvera par sa date et son texte.

Garde-fous : réglage `metricool_ecriture` (arrêtée par défaut ; `test` : seulement vers la marque de test ; `reel`) ; trois
réseaux (Instagram, Facebook, LinkedIn) ; toujours un bouton, jamais un envoi automatique ; une action déjà envoyée ne repart pas.
Les visuels, qui ne sont pas publics, sont lus par Metricool à une adresse signée et valable sept jours
(`pupitre/media-public.php`) : **Pupitre doit être joignable depuis Internet**.

**Cette écriture n'a été éprouvée que contre le faux Metricool** (`pupitre/tests/metricool-ecriture.py`). L'API de Metricool est
réservée aux formules « Advanced » et « Custom ».

**Champs lus** : pour une publication, l'identifiant, la date, le texte, le lien, le visuel et les mesures (impressions, portée,
mentions J'aime, commentaires, partages, enregistrements, clics, vues, interactions). Les noms varient selon le réseau :
`post_normaliser()` retient le premier champ présent dans une liste de synonymes. Un chiffre absent reste `NULL`. Pour un post
programmé : `id`, `publicationDate`, `text`, `draft`, et par réseau `status` (`PUBLISHED`, `PUBLISHING`, `PENDING`,
`AWAITING_CONFIRMATION`, `ERROR`, `DRAFT`), `publicUrl`, `detailedStatus`.

**Marque réelle et marque de test** : deux réglages en base (`metricool_marque_reelle`, `metricool_marque_test`) et un mode
(`metricool_mode` : `reel` ou `test`). Toute lecture passe par la marque du mode actif. Les publications relevées restent rangées
par marque ; basculer ne supprime rien. Le mode test est refusé sans marque de test, et les deux marques doivent différer.

**YouTube** : connu des libellés, mais aucun chemin de relevé. Le contrôle d'une parution YouTube rend « illisible, à confirmer à la main ».

**Erreurs** : un message lisible pour 401 / 403, 404, 429, autre code, JSON illisible. **Un échec de l'API n'est jamais un échec de
publication** : rien n'est écrit sur l'action, le lot suivant attend 10 minutes, une alerte d'information « injoignable » vit 6 heures.

**Sans configuration** : relevé et contrôle inactifs, l'écran affiche « Non contrôlée », la parution se confirme à la main.

**Déclencheurs** : relevé des résultats chaque nuit (60 jours) ou par bouton (7 à 365 jours) ; contrôle des parutions à chaque tour
de cron (algorithme au chapitre 03).

### B.4 Boîte IMAP de l'expéditeur

| | |
|---|---|
| Fonction | `pupitre/inclus/courrier.php` : classe `BoiteImap`, `courrier_relever()` |
| Liaison | `ssl://IMAP_HOTE:IMAP_PORT` (993 par défaut), certificat et nom vérifiés |
| Authentification | commande `LOGIN` (`IMAP_UTILISATEUR`, `IMAP_MOT_DE_PASSE`) |
| Commandes | `EXAMINE` (lecture seule : rien n'est marqué lu, déplacé ni supprimé), `UID SEARCH SINCE`, `UID FETCH … BODY.PEEK[]<0.262144>` |
| Ce qui est lu | les messages des 21 derniers jours dont l'UID dépasse le dernier vu ; 256 Kio par message ; les en-têtes et la première partie texte (20 000 caractères) ; les pièces jointes sont ignorées |
| Ce qui est gardé | seulement les retours **rapprochés d'un envoi de Pupitre** et les avis de non-remise, classés `rejet`, `absence`, `reponse`, `autre` |
| Fréquence | toutes les 30 minutes au cron, ou bouton « Relever la boîte » |
| Sans configuration | les retours ne sont pas suivis, le bouton est désactivé |

### B.5 Flux d'actualités (veille)

`GET https://news.google.com/rss/search?q="<recherche> when:<jours>d"&hl=…&gl=…&ceid=…` — `pupitre/inclus/veille.php:veille_actualites()`.
Sans clé ni abonnement. 8 recherches au plus (réglage `veille_requetes`, par défaut le nom de l'artiste entre guillemets), pour
chaque édition choisie (réglage `veille_editions`, par défaut `fr-FR`, `en-GB`, `de-DE`, `es-ES`). Champs lus : `title`, `link`,
`pubDate`, `source`, `description`, `guid`. Délai 25 s, 5 Mo au plus. Un flux illisible est compté et rapporté, il n'arrête rien.

### B.6 Pages web : lecture protégée

Toute lecture d'une page tierce (sources suivies de la veille, import d'un article par son adresse, ajout manuel d'un signalement)
passe par `pupitre/inclus/ia_services.php:page_recuperer()`.

- **Pupitre lit « comme un lecteur sans compte »** : pas de témoin, pas d'identifiant, aucun mur de paiement contourné. Un 401, 402,
  403 ou 451 rend le message « le site refuse la lecture… collez le texte ».
- **Protection contre les requêtes vers le réseau interne** (`adresse_sure()`, `ip_publique()`) : `http` ou `https` seulement ; ports
  80 et 443 ; pas d'identifiants dans l'adresse ; nom d'hôte avec un point ; suffixes `.local`, `.internal`, `.lan`, `.test`…
  refusés ; **toutes** les adresses résolues doivent être publiques (plages privées, CGNAT, lien local, multidiffusion refusées, en
  IPv4 et IPv6).
- **Contre le changement d'adresse entre le contrôle et la connexion** : la connexion est épinglée sur l'IP contrôlée
  (`CURLOPT_RESOLVE`). Les redirections ne sont pas suivies par cURL : chacune est recontrôlée, 6 au plus.
- Limites : connexion 8 s, total 20 s, 3 Mo. Agent `Pupitre/1.0 (revue de presse)` ou `Pupitre/1.0 (veille)`.
- Requêtes conditionnelles pour les sources suivies : `If-None-Match` et `If-Modified-Since` ; un 304 vaut « inchangé ».

### B.7 YouTube

- **Aucune API, aucune clé.** Pupitre reconnaît l'identifiant d'une vidéo dans une adresse (`medias.php:youtube_id()` : formes
  `watch?v=`, `youtu.be/`, `/embed/`, `/shorts/`, `/live/`) et garde l'adresse. À la publication, l'élément part dans
  `data/visuels.js` sous la forme `{type: 'youtube', id}`.
- **Sur le site, rien n'est chargé avant l'accord du visiteur** : une boîte de consentement (libellés `yt.texte`, `yt.bouton`), puis,
  au clic, une `<iframe>` vers `https://www.youtube-nocookie.com/embed/<id>?autoplay=1&rel=0` (`js/sections.js`). L'accord n'est pas
  mémorisé : il est redemandé à chaque chargement.
- Le site ne lit qu'un **lien YouTube d'une vidéo** ou un **fichier**. Une page Vimeo, Dailymotion, Google Drive, Dropbox ou une
  chaîne YouTube est refusée par Pupitre avec l'explication (`adresse_service_illisible()`).

### B.8 Service d'appel du cron

Sens : un service externe appelle Pupitre.

| | |
|---|---|
| Adresse | `https://<site>/pupitre/cron.php`, GET ou POST |
| Clé | `CRON_CLE` (16 caractères au moins), en paramètre `cle`, ou en en-tête `Authorization: Bearer …` |
| Option | `nuit=1` force les travaux de nuit |
| Cadence attendue | toutes les **5 minutes** ; délai d'attente du service : 60 s au moins |
| Réponses | texte brut, une ligne par chose faite, « fin du tour » en dernière ligne ; **403** si la clé est fausse ou absente (après une seconde d'attente) ; **404** si `CRON_CLE` n'est pas réglée |
| Exécution | `ignore_user_abort(true)`, 600 s au plus ; le tour va au bout même si le service raccroche |
| Équivalent | `php pupitre/cron/taches.php [--nuit]` dans la crontab du serveur |

Rien dans le code ne vérifie la cadence. Le seul témoin est « dernier tour » dans Réglages › « Ce poste ». Sans aucun appel, les
tâches n'avancent que quand quelqu'un ouvre le tableau de bord.

### B.9 Outils système appelés par `exec`

| Outil | Usage | Recherche | Sans lui |
|---|---|---|---|
| `python3` et `ffmpeg` | analyse d'une bande-son (`pupitre/outils/analyse-bande-son.py`) | variables `PYTHON3`, `FFMPEG`, puis le PATH et les emplacements courants (`taches.php:outil()`) | l'analyse est refusée avec la raison ; le titre se publie quand même, la musique se joue, la nuée ne la suit pas |
| `php` en ligne de commande | lancer `cron/taches.php` en arrière-plan depuis le web (`taches_lancer_en_fond()`) | variable `PHP_CLI`, puis le binaire courant et ses voisins | la tâche attend le prochain tour de cron, l'écran le dit |

Les arguments passent tous par `escapeshellarg`. Réglages › « Ce poste » affiche les versions trouvées (`analyse_versions()`).

### B.10 Fréquentation du site (Metricool, lecture seule, depuis la 1.12 ; Google Analytics de la 1.9 à la 1.11)

**Pupitre lit la fréquentation du site dans Metricool et n'y écrit rien.** La mesure est faite par le traceur de Metricool
(`https://tracker.metricool.com/resources/be.js`, sans cookie ni stockage dans le navigateur), que la publication écrit dans la
zone MESURE des pages d'après le réglage `mesure_metricool` (Réglages › Référencement, `inclus/site/mesure.php`), sur le seul
hôte public. La balise Google (réglage `mesure_id`) reste derrière le bandeau de consentement ; ses chiffres se lisent dans
Google Analytics, plus dans Pupitre (`inclus/analytics.php`, `GA_PROPRIETE`, `GA_CLE` retirés en 1.12).

| | |
|---|---|
| Code | `pupitre/inclus/frequentation.php`, écran `pages/site/statistiques.php` (droit `site.voir`) |
| API | celle de Metricool (§ B.3), marque des **vrais comptes** quel que soit le mode : `GET /stats/timeline/{PageViews, SessionsCount, Visitors}?start=AAAAMMJJ&end=AAAAMMJJ&timezone=…`, `GET /stats/distribution/{referers, sources, country}?…&encode=true`, `GET /stats/rt/values`, `GET /v2/analytics/web/inactivity` |
| Réglages | `METRICOOL_JETON`, `METRICOOL_UTILISATEUR` (déjà là) ; la marque des vrais comptes (Réglages › Metricool) ; le code de suivi (Réglages › Référencement) |
| Côté Metricool | relier le site à la marque (Connexions › Site web), copier le « code de suivi JavaScript » dans Pupitre, publier le site |

- **Noms des séries** : absents de la documentation publique ; relevés le 17/12/2026 dans l'application de Metricool, qui les
  appelle elle-même. Une série rend `[[jour, "valeur"], …]`, le jour en `AAAAMMJJ` (ou en horodatage) ; une répartition rend
  `{ clé encodée : nombre }` ; `referers` = les pages vues (adresse de chaque page). Sans visite, une série rend un seul point à zéro.
- **Huit appels par lecture** (deux périodes d'un coup pour chaque série), gardés une heure dans `stockage/cache/frequentation-*.json`.
  « Relire maintenant » force une lecture. Une lecture qui échoue n'efface pas la dernière gardée : l'écran la montre avec l'erreur.
- **Visiteurs** additionnés jour par jour, comme dans Metricool.
- **Essais** : `pupitre/tests/frequentation.py` contre `pupitre/tests/faux-metricool.py`. Jamais de vraie donnée.

---

## C. Contrat entre le site et Pupitre

### C.1 Principe

À la publication, Pupitre écrit dans le dossier du site :

1. **13 fichiers de données** `data/*.js`, plus `data/agenda.json` ;
2. **`css/reglages.css`** (couleur de fond, blocs masqués) ;
3. **les zones statiques** des pages HTML, entre repères ;
4. **le numéro de version** `?v=…` de tous les scripts et feuilles de style, dans toutes les pages ;
5. **les médias** nouveaux, copiés dans `assets/pupitre/`.

Un fichier de données a toujours cette forme (`pupitre/inclus/site/export.php:fichier_donnees()`) :

```js
/* Généré par Pupitre, ne pas modifier à la main. */
window.NOM = { … JSON strict, indenté de 2 espaces … };
```

Ajouter un fichier : une entrée dans la constante `FICHIERS_DU_SITE` (fichier → variable, fonction d'export), la fonction
`export_xxx()`, la balise `<script>` dans la page, et la lecture dans le script du site.

**Champ multilingue** (noté **M** ci-dessous) : une **chaîne** si aucune traduction validée ne diffère du texte de référence, sinon un
**objet** `{en: "…", fr: "…"}` (`langues.php:multi()`). Le site le lit par `SiteContenu.choisir()`, qui prend la langue courante, puis
la langue de référence, puis `fr`.

### C.2 Les fichiers de données

| Fichier | Variable | Fonction d'export | Lu par |
|---|---|---|---|
| `data/site.js` | `window.SITE` | `export_site()` | `js/contenu.js`, `js/sections.js` |
| `data/libelles.js` | `window.LIBELLES` | `export_libelles()` | `js/contenu.js` |
| `data/textes.js` | `window.TEXTES` | `export_textes()` | `js/contenu.js` |
| `data/agenda.js` (+ `agenda.json`) | `window.AGENDA_DONNEES` | `export_agenda()` | `js/agenda.js` |
| `data/playlist.js` | `window.PLAYLIST` | `export_playlist()` | `js/main.js` |
| `data/visuels.js` | `window.VISUELS` | `export_visuels()` | `js/sections.js`, `js/main.js` |
| `data/disques.js` | `window.DISQUES` | `export_disques()` | `js/sections.js` |
| `data/presse.js` | `window.PRESSE` | `export_presse()` | `js/sections.js`, `js/agenda.js` |
| `data/orchestres.js` | `window.ORCHESTRES` | `export_orchestres()` | `js/sections.js` |
| `data/parcours.js` | `window.PARCOURS` | `export_parcours()` | `js/sections.js` |
| `data/contacts.js` | `window.CONTACTS` | `export_contacts()` | `js/sections.js` |
| `data/reseaux.js` | `window.RESEAUX` | `export_reseaux()` | `js/sections.js` |
| `data/telechargements.js` | `window.TELECHARGEMENTS` | `export_telechargements()` | `js/sections.js` |

`site.js`, `libelles.js` et `textes.js` sont chargés dans le `<head>`, avant `js/contenu.js`. Les autres en fin de page.

**Structure de chaque fichier** (`?` = clé absente quand elle est vide) :

- **`SITE`** : `langues {reference, defaut, liste[{code, nom, locale}]}` ; `blocs {clé: bool}` (visibilité de chaque section) ;
  `lettre.inscription` (adresse absolue de `pupitre/inscription.php`) ; `citations {duree: entier 3–30, phrase: bool}`.
- **`LIBELLES`** : `{clé: M}`. Il remplace le dictionnaire de secours codé dans `js/contenu.js`.
- **`TEXTES`** : `description`, `citation`, `saison`, `lettre`, `credit` (M) ; `biographie` (tableau de M, un par paragraphe).
- **`AGENDA_DONNEES`** : `version` (date), `note`, `maisons {clé: M}`, `evenements[]`. Un événement : `id`, `type`, `titre` M,
  `ensemble` M, `maison`, `ville?` / `pays?` / `salle?` M, `representations[] {date, heure?, ville?, pays?, salle?, lien?}`,
  `avec?[] {nom, role M}`, `programme?[] {compositeur M, oeuvre M, mention? M}`, `mentions?` M, `description?` M, `tempsFort` bool,
  `lien`, `lienNature?` (`billetterie` ou `organisateur`). **Seules sortent** les représentations de statut `annoncee` ou `publiee`
  des concerts `publication = 'publie'` (`publie = 1` en miroir). Depuis la version 1.7, `periodes?[]` (clé absente quand aucune
  période n'est publiée) : `id` (`periode-<année>-<slug>`), `periode: true`, `type` (`production_lyrique`, `residence`,
  `repetitions`, `enregistrement`, `tournee`, `autre`), `debut`, `fin` (AAAA-MM-JJ), `titre` M, `institution?` M, `salle?` /
  `ville?` / `pays?` M, `description?` M, `visuel?` (chemin), `concerts?[]` (clés de ses concerts publiés). Le site
  (`js/agenda.js`, `preparerPeriode()`) les place dans la même chronologie que les concerts ; libellés `agenda.periode.*`.
- **`PLAYLIST`** : tableau de `{id, src, piste, titre M, mention M, compositeur?, oeuvre?, mouvement?, interpretes?, orchestre?,
  nature?, credit?, ouverture?: true}`. `piste` est le chemin de l'analyse (`data/<nom>.json`).
- **`VISUELS`** : `{clé de bloc: {elements[]}}` pour `visuel-1`, `visuel-2`, `visuel-3`, `suivre`. Élément `image`
  (`src, animation?, position?, positionMobile?, alt M, credit?`), `video` (`src, affiche?, son?, piste?, titre?, lien?,
  description?, position?, positionMobile?, alt, credit?`) ou `youtube` (`id`, …). Un bloc masqué ou vide n'a pas de clé.
- **`DISQUES`** : tableau de `{id, titre, annee, maison, descriptif, sousTitre?, sortie?, compositeurs?, oeuvres?, ensemble?,
  interpretes?, presentation?, mot?, distinctions?[], ecouter[], commander[], lien?, visuels?[], articles?[]}`.
- **`PRESSE`** : tableau de `{id, type, media, logo, logoCadre?: [x, y, l, h, L, H] (la boîte du dessin dans l'image du logo), titre M, auteur, date, langue, typo?, citations[] {texte, langue, traduction?,
  principale?}, chapeau, resume, infos, lien, visuels?, concerts?, albums?, accueil?: true (avec rang et largeur 1 / 2 / 4),
  une?: true, exemple?: true}`.
- **`ORCHESTRES`** : `{nom, ville M, lat, lon, zone?}` (carte du monde ; une ligne sans coordonnées ne sort pas).
- **`PARCOURS`** : `fonctions[]`, `collaborations[]` (5 au plus).
- **`CONTACTS`**, **`RESEAUX`**, **`TELECHARGEMENTS`** : listes simples.

Trois fichiers de `data/` ne sont **pas** écrits par l'export : `data/cartes.js` (fond de carte, `outils/generer-cartes.py`), les
analyses de bandes-son `data/*.json` (copiées de `stockage/analyses/` à la publication), et `data/presse-exemples.js` (maquette,
plus chargé, exclu des paquets).

### C.3 Les zones statiques de repli

Chaque page porte en dur les contenus de la langue par défaut, pour un navigateur sans script et pour les moteurs de recherche.
Chaque zone est encadrée :

```html
<!-- AGENDA-STATIQUE:DEBUT (repli sans JavaScript, généré par Pupitre, ne pas modifier à la main) -->
…
<!-- AGENDA-STATIQUE:FIN -->
```

`pupitre/inclus/site/repli.php:repli_zones()` calcule le contenu de chaque zone à partir des **seules données exportées** (jamais de
la base) ; `repli_appliquer()` le pose entre les repères. Un repère absent d'une page est ignoré. `repli_statique()` réécrit ensuite
`<html lang>`, le `<title>` et le contenu des éléments `data-t="clé"`.

| Zone | Pages |
|---|---|
| `DESCRIPTION`, `RESEAUX-BARRE`, `LANGUES` | les six pages |
| `CITATION`, `BIOGRAPHIE`, `AGENDA`, `DISQUES`, `PARCOURS-FONCTIONS`, `PARCOURS-COLLABORATIONS`, `ORCHESTRES`, `PRESSE`, `TELECHARGEMENTS`, `LETTRE`, `RESEAUX`, `CONTACTS`, `CREDIT`, `VISUEL-1`, `VISUEL-2`, `VISUEL-3`, `VISUEL-SUIVRE` | `index.html` |
| `SAISON` | `index.html`, `concerts.html` |
| `PAGE-MENTIONS`, `PAGE-CONFIDENTIALITE`, `PAGE-CREDITS` | les trois pages légales |

Toutes les pages `*.html` de la racine sont réécrites, **sauf `diagnostic.html`** (`SITE_PAGES_OUTILS`).

**Règle pour qui modifie une page à la main** : ne jamais écrire entre deux repères (ce sera écrasé), ne jamais supprimer un repère
(la zone ne serait plus tenue à jour), ne jamais toucher à `?v=`.

### C.4 Numéro de version

Forme `AAAAMMJJ` + une lettre (`20261203a`, puis `b`…). Après `z`, la lettre est remplacée par `HHMMSS`. À chaque publication,
**toutes** les occurrences `?v=…` de toutes les pages sont remplacées : c'est ce qui force les navigateurs à recharger un fichier
modifié. Une feuille de style ou un script modifié à la main, sans changement de contenu, se publie par le bouton « nouvelle version »
(`publier(true)`).

### C.5 Langues

- Côté Pupitre : la langue de référence est celle de rédaction (l'anglais). Seules les traductions de statut **`validee`** sortent
  (`traduction_publiee()`). Une traduction proposée par l'IA ne sort pas : le site affiche alors le texte de référence.
- Côté site (`js/contenu.js`) : la langue est choisie par `?lang=xx` (mémorisé dans `localStorage['pb-langue']`), sinon par cette
  mémoire, sinon par la langue par défaut de `data/site.js`. **La langue du navigateur n'est pas consultée.** Changer de langue
  recharge la page.

---

## D. Points d'entrée publics de Pupitre

Tous passent par l'amorce et reçoivent ses en-têtes de sécurité (chapitre 06). La porte des zones de dépôt (`upload/`, 1.12)
est un dossier du site, servi sur son domaine public : elle passe aussi par l'amorce de Pupitre, sans session.

### D.1 Inscription à la lettre — `pupitre/inscription.php`

| | |
|---|---|
| Appelant | le formulaire du pied de `index.html`, par `fetch` (`js/sections.js:installerLettre()`), ou en envoi classique sans script |
| Méthode | POST, champs `email`, `langue` (`fr` ou `en`), `origine`, et le **champ piège `b7q`** qui doit rester vide |
| Session, CSRF | aucun (point d'entrée public) |
| CORS | seule l'origine du réglage « Adresse du site » est admise (plus `localhost` en développement) |
| Limite | **10 demandes par heure** et par visiteur. L'adresse IP n'est jamais écrite : seule une empreinte salée l'est, purgée chaque nuit |
| Traitement | inscription **directe** (statut `confirmee`), puis ajout à la liste Mailjet, puis mail de bienvenue |
| Réponse JSON | si `Accept: application/json` : `{ok, code, etat}`, toujours en HTTP 200. `code` : `ok`, `invalide`, `trop`, `erreur` |
| Réponse classique | redirection vers `<site>/?lettre=<etat>&lang=…#suivre` ; états : `merci`, `confirmee`, `deja_confirmee`, `desinscrite`, `invalide`, `lien_invalide`, `echec` |
| Piège rempli | réponse `ok`, rien n'est enregistré, une ligne dans `stockage/journaux/lettre.log` sans l'adresse |
| Discrétion | une adresse déjà inscrite reçoit la même réponse qu'une nouvelle (et un mail « déjà inscrit ») : le site ne révèle rien |

Liens des mails (GET) : `?desinscrire=<jeton de 64 caractères>` désinscrit ; `?confirmer=<jeton>` confirme une demande d'avant le
02/12/2026 (valable 30 jours).

Le script du site n'emploie l'adresse absolue de `data/site.js` que si elle est de la même origine que la page ; sinon il garde
l'adresse relative du formulaire. **Conséquence** : tant qu'on n'a pas publié depuis le Pupitre en ligne, `data/site.js` porte
l'adresse du poste, sans effet sur le site en ligne.

### D.2 Autres portes

| Adresse | Qui | Sécurité |
|---|---|---|
| `pupitre/connexion.php?jeton=…` | lien de connexion ou de choix du mot de passe reçu par mail | jeton de 64 caractères, seule son empreinte SHA-256 est en base, valable 15 minutes, usage unique, consommé à l'envoi du formulaire |
| `<site>/apercu/<jeton>/` | aperçu du site avant publication, partagé par lien | jeton de 32 caractères ; `noindex` ; l'accès est coupé 24 h après l'expiration |
| `pupitre/apercu.php?j=…` | lien personnel de validation d'un aperçu | jeton de 64 caractères, haché en base ; décision définitive ; procès-verbal |
| `<site>/upload/?z=…` (depuis la 1.12) | zone de dépôt d'images d'un concert, pour un contact d'orchestre, sur le domaine public du site | jeton de 40 caractères ; **sans session** (le cookie de Pupitre ne vaut pas sur ce domaine) : le formulaire porte un jeton signé HMAC propre à la zone, valable 48 h ; type du fichier relu sur son contenu ; 50 Mo par fichier (au-delà : WeTransfer vers communication@pierrebleuse.com, dit sur la page et dans le mail), 3 Go et 200 fichiers par zone ; rangement hors du web (`pupitre/stockage/depots/`) ; `noindex`, `no-referrer`, `no-store`. Réouvrir une zone fermée lui donne un **nouveau jeton** : l'ancien lien ne mène plus à rien |
| `pupitre/depot.php?z=…` | l'ancienne porte (jusqu'à la 1.11) | répond **410** « plus en service », avec l'adresse à qui écrire ; ne reçoit plus rien. La migration 031 a fermé les zones ouvertes : on les rouvre, sous la nouvelle adresse |
| `pupitre/cron.php` | service d'appel | clé `CRON_CLE` (§ B.8) |
| `pupitre/media-public.php?id=…&e=…&s=…` | Metricool, pour lire un visuel d'une action | signature HMAC du serveur, échéance de sept jours ; seulement un média joint à une action ; 404 sinon |

---

## E. Variables d'environnement

Fichier `pupitre/.env`, modèle `pupitre/.env.exemple`. **Jamais dans git, jamais dans un paquet de déploiement, interdit au web.**

### E.1 Variables du modèle

| Variable | Sert à | Obligatoire |
|---|---|---|
| `APP_URL` | adresse publique de Pupitre, sans barre finale : liens des mails, cookie de session sécurisé | **oui en ligne** (derrière nginx, c'est elle qui met les liens des mails en https) |
| `APP_ENV` | `dev` ou `prod` (défaut `prod`) | non |
| `BD_HOTE`, `BD_PORT`, `BD_NOM`, `BD_UTILISATEUR`, `BD_MOT_DE_PASSE` | connexion MySQL (hôte par défaut `127.0.0.1`, port par défaut `3306`) | oui |
| `ARTISTE_NOM`, `PILOTE_EMAIL`, `PILOTE_NOM` | reprise initiale, création du compte pilote | à l'installation |
| `ANTHROPIC_API_KEY` | clé de l'API de l'IA | non : sans elle, tout se fait à la main |
| `ANTHROPIC_MODELE`, `ANTHROPIC_MODELE_RECHERCHE` | modèles (défaut `claude-opus-5-5`) | non |
| `MAILJET_CLE`, `MAILJET_SECRET`, `MAIL_EXPEDITEUR`, `MAIL_EXPEDITEUR_NOM` | envoi des mails | non : sans elles, les mails vont dans `mails.log` |
| `MAILJET_LISTE_ID` | identifiant numérique de la liste de contacts | non : vide, les inscrits restent dans Pupitre |
| `IMAP_HOTE`, `IMAP_PORT`, `IMAP_UTILISATEUR`, `IMAP_MOT_DE_PASSE`, `IMAP_DOSSIER` | boîte de l'expéditeur | non |
| `METRICOOL_JETON`, `METRICOOL_UTILISATEUR` | lecture de Metricool | non |
| `CRON_CLE` | clé de `cron.php` (16 caractères au moins) | non : vide, l'adresse répond 404 |
| `PHP_CLI`, `PYTHON3`, `FFMPEG` | chemins des outils, s'ils ne sont pas trouvés seuls | non |
| `ESSAIS_RESEAU_LOCAL` | `1` avec `APP_ENV=dev` : la lecture de pages peut joindre `127.0.0.1` | **jamais sur un serveur** |

### E.2 Variables lues par le code, absentes du modèle (réservées aux essais)

| Variable | Effet | Garde-fou |
|---|---|---|
| `ANTHROPIC_URL` | fausse API de l'IA | acceptée seulement en `http://127.0.0.1:<port>/` |
| `METRICOOL_URL` | autre base pour Metricool | **aucun** : si elle est renseignée, le jeton Metricool part vers cet hôte |
| `VEILLE_FLUX_URL` | autre adresse du flux d'actualités | aucun |
| `MAILJET_URL` | autre hôte, pour le seul suivi des messages | aucun |
| `IMAP_SECURITE` | `aucune` ouvre la connexion en clair | aucun |

Ces cinq variables ne doivent jamais figurer dans le `.env` d'un serveur. La page de contrôle du déploiement ne les vérifie pas
(seule `ESSAIS_RESEAU_LOCAL` l'est) : c'est un point à durcir (chapitre 06).

### E.3 Effets du mode `dev`

Détail des erreurs affiché ; CORS `localhost` admis sur l'inscription ; `ESSAIS_RESEAU_LOCAL` possible ; après une publication, le
message rappelle que la mise en ligne reste à faire à la main.
