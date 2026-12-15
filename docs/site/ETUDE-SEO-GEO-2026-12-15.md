# Étude SEO / GEO — pierrebleuse.com

État mesuré le 15/12/2026, sur le site en ligne (`https://pierrebleuse.com/`, version publiée `20261213a`), juste après
l'ouverture aux moteurs (noindex levé, `robots.txt` et `sitemap.xml` en ligne, anciennes adresses redirigées).

**SEO** : être trouvé dans Google et Bing. **GEO** : être cité, et cité juste, par les moteurs à réponse (ChatGPT,
Perplexity, Gemini, Copilot, les « AI Overviews » de Google). Les deux reposent sur les mêmes fondations ; le GEO y
ajoute deux exigences : **du texte lisible sans JavaScript** et **une identité sans ambiguïté** (qui est Pierre BLEUSE,
quelles sont ses fonctions, où trouver la source officielle).

---

## 1. Synthèse

Le site part de zéro : il vient d'être ouvert aux moteurs. Les fondations techniques sont saines (HTTPS, une seule
adresse publique, redirections en place, serveur rapide : 0,13 s au premier octet, pages compressées). Ce qui manque
tient en cinq points, par ordre d'effet attendu :

1. **Les concerts, les disques et la presse n'ont pas d'adresse propre.** Tout tient dans trois pages. L'ancien
   WordPress avait une page par concert (75 adresses `/event/…` archivées) ; le nouveau site n'en a aucune. C'est ce
   qui rend le sitemap dynamique utile ou inutile : **un sitemap ne liste que des adresses ; sans pages par concert et
   par disque, il n'aurait rien de plus à dire que celui d'aujourd'hui.**
2. **Les pages « Tous les concerts » et « Tous les articles » sont vides sans JavaScript** : 37 et 34 mots, dont la
   phrase « Le tableau des concerts demande JavaScript » (en français, sur une page déclarée en anglais). Google
   exécute le JavaScript, avec retard ; **les robots des moteurs à réponse (GPTBot, ClaudeBot, PerplexityBot) ne
   l'exécutent pas** : pour eux, l'agenda complet et la revue de presse n'existent pas. L'accueil, lui, est bien servi
   (1 040 mots lisibles sans JavaScript, grâce aux zones statiques écrites par Pupitre).
3. **Le français n'est pas indexable.** Les pages sont écrites en anglais (`<html lang="en">`) ; le français n'apparaît
   qu'après exécution du JavaScript, à la même adresse (`?lang=fr`), sans déclaration `hreflang`. Les recherches en
   français (« Pierre Bleuse chef d'orchestre », « Pierre Bleuse concert Paris ») n'ont pas de page à trouver.
   L'ancien site avait des dossiers `/fr/` et `/de/`.
4. **Aucune donnée structurée, aucune adresse canonique, aucune carte de partage** (Open Graph) : ni `Person`, ni
   `MusicEvent`, ni `MusicAlbum`. Rien ne relie le site à la fiche Wikidata de Pierre BLEUSE (Q24936302), qui existe et
   qui est riche (MusicBrainz, Discogs, Spotify, ISNI, VIAF, BnF).
5. **Les sources tierces pointent vers l'ancienne adresse** : Wikidata (site officiel = `http://www.pierrebleuse.com`),
   Wikipédia FR et EN. Elles redirigent, mais ce sont les sources que les moteurs à réponse croisent en premier.

**Réponse à la proposition du sitemap dynamique : oui, et c'est le bon moment, à condition de le faire avec ce qui lui
donne du sens** : une page statique par concert et par disque, écrite par Pupitre à chaque publication, en anglais et
en français, avec ses données structurées ; et le sitemap régénéré dans le même geste. Pour la presse, pas une page par
article (voir § 3.3).

---

## 2. Ce qui a été mesuré

| Point | Constat | Preuve |
|---|---|---|
| Ouverture aux moteurs | ✅ site indexable sur `pierrebleuse.com`, noindex gardé sur l'adresse technique, `diagnostic.html` et tout `pupitre/` | en-têtes relevés le 15/12 |
| Accès des robots | ✅ Googlebot, Bingbot, GPTBot, ClaudeBot, PerplexityBot, CCBot : 200 | requêtes avec leurs signatures |
| `robots.txt` / `sitemap.xml` | ✅ en ligne ; le sitemap liste 6 pages, à la main | `https://pierrebleuse.com/sitemap.xml` |
| HTTPS, `www`, `http` | ✅ une seule adresse, 301 vers `https://pierrebleuse.com/` | |
| Temps de réponse | ✅ 0,13 s au premier octet ; HTML, CSS, JS compressés (gzip) | 3 mesures |
| Cache navigateur | ❌ **aucun en-tête `Cache-Control` ni `Expires`**, ni sur les CSS/JS versionnés (`?v=`), ni sur les images | `css/site.css`, `js/sections.js`, `assets/img/bleuse-1.jpg` |
| Images | ⚠️ JPEG non compressés pour le web (285 Ko pour `bleuse-1.jpg`), pas de WebP/AVIF ni de `srcset` ; photos principales en `alt=""` | accueil |
| HSTS | ⚠️ absent | en-têtes |
| Adresse canonique | ❌ aucune page ; `/` et `/index.html` répondent tous deux 200 | |
| Données structurées | ❌ aucune (ni dans le HTML, ni injectée par le JavaScript : vérifié dans `js/`) | |
| Open Graph / Twitter | ❌ aucune balise : un lien partagé (WhatsApp, LinkedIn, Facebook) s'affiche sans image ni texte choisis | |
| Titres | ⚠️ corrects mais anglais seulement, sans « official website » : `Pierre Bleuse, conductor`, `All concerts · Pierre Bleuse` | |
| Descriptions | ❌ **la même description sur les 7 pages** | |
| Langues | ❌ une seule version indexable (anglais) ; `?lang=fr` change la langue par JavaScript ; pas de `hreflang` | `js/contenu.js` |
| Texte sans JavaScript | ✅ accueil 1 040 mots ; ❌ `concerts.html` 37 mots, `presse.html` 34 mots | HTML brut |
| Pages par contenu | ❌ aucune : 17 événements, 4 disques, 33 articles dans 3 pages | `data/*.js` en ligne |
| Contenus « à compléter » visibles | ⚠️ `credits.html` (« Photographer to be completed » × 3, et en français), `confidentialite.html` (date de mise à jour) | |
| Anciennes adresses | ✅ WordPress (`/event/…`, `/upcoming-concerts/`…) en 301 ; ❌ **le site d'avant WordPress** (`profil.php`, `concerts.php`, `news.php`, `contact.php`, `galerie.php`, `media.php`, `espacepro.php`, `archives.php`, `index.php`) **et `/fr/`, `/de/` répondent 404** | archives publiques du web : 148 adresses HTML |
| Wikidata Q24936302 | ⚠️ existe ; site officiel = `http://www.pierrebleuse.com` (ancienne forme) ; pas d'Instagram ni de YouTube ; Facebook = `Pierrebleuseconductor`, **alors que le site renvoie à `facebook.com/pierre.bleuse`** ; description allemande « französischer Geiger und Dirigent » | fiche Wikidata |
| Wikipédia | ✅ FR et EN (et HE) ; lien externe vers `http://www.pierrebleuse.com/` | API Wikipédia |

**Le contenu disponible** (publié en ligne le 13/12) : 17 événements (14 concerts, 1 opéra, 1 tournée, 1 sortie de
disque), 27 dates (11 passées, 16 à venir, du 15/10/2026 au 14/05/2027), une dizaine d'ensembles, 41 compositeurs,
19 solistes ; 4 disques (OUR Recordings, Alpha Classics × 2, Dacapo), avec liens d'écoute ; 33 articles de 21 médias
en 5 langues, 26 citations. C'est un matériau très favorable : précis, daté, sourcé, exactement ce que les moteurs à
réponse cherchent à citer.

**Non mesuré** (à faire, voir § 6) : l'indexation réelle et les requêtes (pas d'accès à la Search Console),
les Core Web Vitals (PageSpeed non lancé), les liens entrants, ce que répondent aujourd'hui ChatGPT / Perplexity /
Gemini à « Qui est Pierre Bleuse ? ».

---

## 3. Le sitemap dynamique, et ce qui doit l'accompagner

### 3.1 Le principe

À chaque **Publier** de Pupitre (Site internet › Publication), dans le même lot d'écriture que les données et les
pages :

1. Pupitre écrit **une page statique par concert** et **une par disque**, dans chaque langue ;
2. il réécrit `concerts.html` et `presse.html` avec la **liste complète en HTML** (comme les zones statiques de
   l'accueil), et non plus « demande JavaScript » ;
3. il régénère **`sitemap.xml`** à partir de la liste des pages réellement écrites ;
4. il signale les adresses changées à **IndexNow** (Bing, et par lui ChatGPT et Copilot ; voir § 4.2).

Un sitemap seul n'aurait aucun effet : Google ne l'utilise que pour découvrir des adresses, et le site n'en a que six.

### 3.2 Les pages par concert et par disque

**Adresses proposées** (stables : elles reprennent l'identifiant que Pupitre donne déjà à chaque fiche) :

| Contenu | Anglais (par défaut) | Français |
|---|---|---|
| un concert, un opéra, une tournée | `/concerts/2026-10-15-malmo/` | `/fr/concerts/2026-10-15-malmo/` |
| un disque | `/albums/ravel-abroad/` | `/fr/albums/ravel-abroad/` |

Un dossier avec un `index.html` : aucune réécriture d'adresse côté serveur (pas de mod_rewrite ici), adresses propres.

**Une page par événement, pas par date** : une tournée de quatre dates fait une page, pas quatre presque identiques.
Une sortie de disque de l'agenda renvoie à la page du disque.

**Ce que porte une page de concert** (tout existe déjà dans Pupitre) :

- un titre qui répond à la recherche : *Pierre Bleuse conducts the Malmö SymfoniOrkester · Malmö Live Konserthus,
  15 October 2026* / *Pierre Bleuse dirige le Malmö SymfoniOrkester…* ;
- date(s), heure, salle, ville, pays ; programme (compositeur, œuvre) ; solistes et leur instrument ; lien vers la
  billetterie ou l'organisateur ;
- **les critiques de ce concert**, avec leurs citations et le lien vers l'article (voir § 3.3 : il faut relier, dans
  Pupitre, un article à un concert) ;
- liens vers le concert précédent / suivant, vers l'ensemble, vers le disque s'il y en a un ;
- les données structurées `MusicEvent` (§ 4.1) ;
- une fois la date passée : la page **reste**, au passé (« Ce concert a eu lieu le… »), et s'enrichit des critiques.
  C'est l'archive qui fait autorité dans la durée (« Pierre Bleuse Concertgebouw », « Pierre Bleuse Boulez ») et que
  les moteurs à réponse citent pour dire avec qui il a joué. **Ne jamais supprimer une page de concert passé.**

**Ce que porte une page de disque** : titre, label, date de sortie, interprètes, œuvres et compositeurs, pochette,
liens d'écoute et d'achat, distinctions (Diapason d'or de l'année, Choc de Classica pour *Ligeti*), critiques de
l'album avec citations ; données `MusicAlbum`.

**Volume** : environ 16 pages de concert et 4 de disque, × 2 langues, soit une quarantaine de pages, qui grandit à
chaque saison. C'est modeste et c'est sain : chaque page a un contenu propre, aucune n'est une page « de remplissage ».

### 3.3 La presse : pas une page par article

Une page par article ne porterait qu'un extrait et un résumé d'un texte écrit par un autre média : contenu mince, en
double avec l'original. Google le classe comme peu utile, et cela peut peser sur tout le site. À la place :

- `presse.html` écrite en HTML complet (tous les articles, citations, médias, dates, liens), triée par date ;
- chaque critique **affichée sur la page du concert ou du disque dont elle parle** : c'est là qu'elle a de la valeur,
  pour le lecteur comme pour le moteur. Il faut pour cela un champ « concert concerné » sur la fiche presse de Pupitre
  (le lien vers un disque existe déjà : champ `albums`) ;
- les citations balisées comme `Review` (auteur, média, date, lien) dans les données structurées de la page concernée.
  On n'en attend pas d'étoiles dans Google (il n'y a pas de note), mais une attribution lisible par les machines :
  c'est ce qui permet à un moteur à réponse d'écrire « salué par le Guardian pour… » en citant la source.

### 3.4 Le fichier `sitemap.xml` généré

- toutes les pages indexables, **et seulement elles** (pas `diagnostic.html`, pas les aperçus, pas Pupitre) ;
- les deux langues de chaque page, liées par `xhtml:link rel="alternate" hreflang` (`en`, `fr`, `x-default`) ;
- `lastmod` **juste** : la date du jour pour une page dont le contenu a changé à cette publication, l'ancienne date pour
  les autres (Pupitre sait déjà, fichier par fichier, ce qui a changé : `publication_etat()`). Google ignore un
  `lastmod` qui bouge à chaque fois sans raison ;
- pas de `priority` ni de `changefreq` (ignorés par Google) ;
- éventuellement les images des pages (`image:image`) : utile pour la recherche d'images (photos de presse).

Google ne se « prévient » plus par un ping de sitemap (supprimé en 2023) : il relit le sitemap déclaré dans la Search
Console et dans `robots.txt`. Bing, lui, accepte IndexNow (§ 4.2).

### 3.5 Comment l'intégrer à Pupitre sans risque pour la production

- **Où** : `publication_etat()` (`pupitre/inclus/publication.php`) compose déjà la liste des fichiers à écrire
  (données + pages à zones statiques) ; `ecrire_lot()` les écrit en bloc, avec sauvegarde et retour arrière. Les pages
  par concert/disque, `fr/…` et `sitemap.xml` s'y ajoutent comme d'autres fichiers. Les fonctions de repli
  (`pupitre/inclus/site/repli.php`) prennent déjà la langue en paramètre : le français statique est à portée.
- **Retirer** une page ? Seulement si un concert est retiré du site (statut « non publié ») : la page doit alors
  répondre 410 ou rediriger vers `concerts.html`, et sortir du sitemap. Un concert passé, lui, reste.
- **Liens relatifs** : une page dans `/concerts/x/` doit citer `../../assets/…` (ou une balise `<base>`) ; le site doit
  continuer de fonctionner à l'adresse technique (`/pierrebleuse/…`), donc pas de lien commençant par `/`.
- **Le dépôt** : `sitemap.xml` devient une **donnée publiée**, comme `data/` : écrit par Pupitre en ligne, jamais
  déposé par un paquet. À faire en même temps : l'ajouter à `donnee_publiee()` de
  `outils/paquet/fabriquer-correctif-site.py`. Les dossiers `concerts/`, `albums/`, `fr/` seront créés par PHP en
  ligne : ils lui appartiendront (FTP ne pourra pas les modifier, c'est voulu).
- **Livraison** : ces changements touchent Pupitre ; ils partent par un paquet de mise à jour de Pupitre **sans
  aucune donnée** (règle du 15/12 : la préprod est la prod). Essai complet sur la copie de répétition, puis une
  première publication en ligne, contrôlée page par page.

---

## 4. Autres pistes

### 4.1 SEO

| # | Piste | Pourquoi | Effort |
|---|---|---|---|
| S1 | **Données structurées JSON-LD**, écrites par Pupitre dans une zone de chaque page : `ProfilePage` + `Person` sur l'accueil (nom, `jobTitle`, fonctions actuelles, image, `sameAs` vers Wikidata, Wikipédia FR/EN, MusicBrainz, Discogs, Spotify, ISNI, VIAF, BnF, HarrisonParrott, Instagram, Facebook, YouTube, LinkedIn) ; `WebSite` ; `MusicEvent` par concert (date, lieu avec ville et pays, interprètes, œuvres et compositeurs, lien billetterie, statut) ; `MusicAlbum` par disque | Relie le site à l'entité connue des moteurs ; résultats enrichis « événements » dans Google pour les concerts à venir ; base du GEO | M |
| S2 | **Adresse canonique** sur chaque page (`https://pierrebleuse.com/…`, sans `?lang`, sans `index.html`) | `/` et `/index.html` en double ; `?lang=` | S |
| S3 | **Une description par page**, et des titres plus explicites : `Pierre Bleuse, conductor · Official website` / `Pierre Bleuse, chef d'orchestre · Site officiel` ; `Concerts 2026/27 · Pierre Bleuse` | 7 descriptions identiques aujourd'hui | S |
| S4 | **Open Graph et Twitter** (titre, description, image 1200×630 par page ; pochette pour un disque, photo pour un concert) | Partages sur les réseaux (et par Pupitre via Metricool) avec une vraie carte | S |
| S5 | **Versions françaises statiques `/fr/…`**, écrites par Pupitre, avec `hreflang` réciproques + `x-default` ; le sélecteur EN/FR pointe vers l'autre adresse ; la langue de l'adresse prime sur le choix mémorisé du visiteur (`js/contenu.js`) | Les recherches en français n'ont aucune page aujourd'hui ; la carrière est internationale mais l'artiste est français | L |
| S6 | **`concerts.html` et `presse.html` en HTML complet** (zones statiques, comme l'accueil), passés compris | 37 mots aujourd'hui | M |
| S7 | **Redirections du site d'avant WordPress** : `profil.php` → biographie, `concerts.php` et `archives.php` → `concerts.html`, `news.php` → `presse.html`, `contact.php` → contacts, `media.php` / `espacepro.php` → téléchargements, `index.php`, `galerie.php`, `musika*.php`, `/de/` → accueil (`/fr/` attend S5) | Ces adresses ont pu garder des liens entrants ; elles répondent 404 | S |
| S8 | **Cache navigateur** dans le `.htaccess` racine : un an pour CSS/JS/polices/images (ils sont versionnés `?v=`), court pour le HTML ; HSTS | Visites répétées plus rapides (Core Web Vitals) | S |
| S9 | **Images** : WebP/AVIF, tailles adaptées (`srcset`), texte `alt` descriptif sur les photos de Pierre BLEUSE (« Pierre Bleuse dirigeant… ») | 285 Ko par photo ; la recherche d'images compte pour les programmateurs et la presse | M |
| S10 | **Terminer les « à compléter »** visibles (crédits photo, date de la politique de confidentialité) | Signal de qualité, et droit des photographes | S |
| S11 | Plus tard : **une page par maison** (Ensemble intercontemporain, Orchestre symphonique d'Odense, Festival Pablo Casals) regroupant historique, concerts et disques | Requêtes « Pierre Bleuse Ensemble intercontemporain » ; à faire seulement si le contenu dépasse la liste | M |

### 4.2 GEO (moteurs à réponse)

| # | Piste | Pourquoi | Effort |
|---|---|---|---|
| G1 | **Tout le contenu utile en HTML statique** (S6 + pages par concert et disque) | Les robots d'IA ne lisent pas le JavaScript : aujourd'hui ils ne voient ni l'agenda complet ni la presse | inclus dans le § 3 |
| G2 | **Corriger les sources d'identité** : Wikidata (site officiel → `https://pierrebleuse.com/`, ajouter Instagram et YouTube, **vérifier quelle page Facebook est la bonne**, corriger la description allemande) ; lien externe de Wikipédia FR et EN ; page HarrisonParrott et pages des ensembles qui renvoient au site | Les moteurs à réponse croisent ces sources ; une incohérence (deux pages Facebook) brouille l'entité. **Attention** : sur Wikipédia, une agence rémunérée doit déclarer son lien d'intérêt et passer de préférence par la page de discussion ; sur Wikidata, une correction factuelle sourcée est admise | S |
| G3 | **Un bloc « Repères » factuel** dans la biographie : fonctions avec dates, orchestres invités, labels, distinctions, en phrases courtes et vérifiables | C'est la forme que les moteurs à réponse reprennent (« Pierre Bleuse est directeur musical de l'Ensemble intercontemporain depuis… ») ; à faire valider par l'équipe de l'artiste | S (rédaction) |
| G4 | **Bing Webmaster Tools** (import depuis la Search Console) + **IndexNow** appelé par Pupitre à chaque publication, avec les adresses changées | L'index de Bing alimente ChatGPT Search et Copilot ; IndexNow le prévient en minutes au lieu de jours. C'est la vraie part « dynamique » du sitemap | S |
| G5 | **Citations attribuées en données structurées** (`Review` avec média, auteur, date, lien) sur les pages concernées | Une citation attribuée est reprise comme preuve ; une citation anonyme ne l'est pas | inclus dans S1 |
| G6 | **Suivi** : un panel de 10 questions posées chaque mois à ChatGPT, Perplexity, Gemini et Copilot (« Qui est Pierre Bleuse ? », « Prochains concerts de Pierre Bleuse », « Discographie de Pierre Bleuse », « Pierre Bleuse Ensemble intercontemporain »…) : est-il cité, juste, avec le site en source ? + dans GA4, les visites venues de `chatgpt.com`, `perplexity.ai`, `copilot.microsoft.com`, `gemini.google.com` (la page Statistiques de Pupitre attend sa connexion GA4) | Mesurer avant / après | S |
| G7 | Facultatif : un **`llms.txt`** écrit par Pupitre (résumé factuel + liste des pages) | Peu coûteux, mais **aucun grand moteur n'a confirmé l'utiliser** : à ne pas présenter comme un levier | S |

---

## 5. Plan proposé

**Lot 1 — rapide, sans changer l'architecture** (correctif du site + Pupitre léger, 1 à 2 jours)
S2 canonique, S3 titres et descriptions, S4 Open Graph, S1 limité à `Person`/`WebSite` sur l'accueil, S7 redirections,
S8 cache et HSTS, S10 « à compléter », G2 sources d'identité, G4 Bing Webmaster Tools, déclaration du sitemap dans la
Search Console. Relevé de départ G6.

**Lot 2 — les pages par concert et par disque, et le sitemap généré** (Pupitre, 3 à 5 jours avec essais)
§ 3 en entier (anglais d'abord), S6, S1 `MusicEvent` / `MusicAlbum` / `Review`, champ « concert concerné » sur la
fiche presse, IndexNow à la publication, `sitemap.xml` sorti des paquets.

**Lot 3 — le français indexable** (Pupitre, 3 à 4 jours)
S5 : `/fr/…` pour toutes les pages, `hreflang` dans les pages et le sitemap, sélecteur de langue par adresse.

**Lot 4 — contenu et suivi** (continu)
G3 repères, S9 images, S11 pages par maison si le contenu le justifie, G6 tous les mois, G7 si on le souhaite.
Éventuellement : reconstituer l'archive des concerts d'avant 2026 (l'ancien site en avait 75) dans Pupitre, ce qui
alimente automatiquement les pages du lot 2.

Chaque lot suit la règle de la production : essai complet sur la copie de répétition, paquet sans aucune donnée,
contrôle en ligne après dépôt.

---

## 6. Décisions à prendre et accès à fournir

1. **Les adresses** des pages de concert et de disque (`/concerts/<identifiant>/`, `/albums/<identifiant>/`,
   `/fr/…`) : à figer avant le lot 2, elles ne devront plus changer.
2. **Les concerts passés** : garder toutes leurs pages sans limite de durée (recommandé) ; reconstituer ou non
   l'archive d'avant 2026.
3. **Le français à `/fr/`**, l'anglais restant à la racine (recommandé), ou l'inverse.
4. **Wikidata / Wikipédia** : qui corrige, sous quel compte, avec quelle déclaration d'intérêt ; quelle est la bonne
   page Facebook (`pierre.bleuse` ou `Pierrebleuseconductor`).
5. **Accès** : Search Console (propriété `pierrebleuse.com`) et Bing Webmaster Tools, pour un relevé de départ avant
   le lot 1 ; GA4 (déjà en attente pour la page Statistiques de Pupitre).
6. **La biographie « Repères »** : rédaction et validation par l'équipe de l'artiste (HarrisonParrott).

À mesurer dès les accès obtenus : pages indexées, requêtes et positions (Search Console), Core Web Vitals
(PageSpeed Insights sur l'accueil, en mobile), liens entrants, réponses actuelles des moteurs à réponse (G6).

---

## 7. Réalisation du 15/12/2026 (en local, non commitée à l'écriture de ces lignes)

Les lots 1 et 2 sont codés et éprouvés en local (Pupitre 1.10, migration 028). Le lot 3 (le français à `/fr/`) n'est
pas fait, volontairement : il touche toute la mécanique du site (chemins construits par les scripts, sélecteur de
langue, `hreflang` dans les pages et le plan), c'est un chantier à part, à décider après les premiers relevés.

### 7.1 Ce qui est en place

| Piste | Réalisation |
|---|---|
| S2 canonique, S3 descriptions, S4 partage | Zone `DESCRIPTION-STATIQUE` de chaque page écrite par Pupitre : description propre à la page (libellés `meta.description.<page>`, saisissables dans Blocs › « Titre du site, description et menu » ; l'accueil garde sa description générale), `<link rel="canonical">`, Open Graph + Twitter (`og:image` = `assets/img/partage.jpg`, 992 × 519, tirée de la photo 1). `js/contenu.js` lit `data-description` sur `<html>` pour la langue affichée. |
| S1 données structurées | Accueil : `WebSite` + `Person` (chef d'orchestre, comptes, Wikidata `Q24936302`, pages de référence saisies dans Réglages) + `ProfilePage`. Page de concert : `MusicEvent` (une par représentation, `review` = critiques liées) + `BreadcrumbList`. Page de disque : `MusicAlbum` (+ `review`) + `BreadcrumbList`. |
| § 3 pages par concert et par disque | **Adresses retenues : `concerts/<clé>.html` et `albums/<clé>.html`** (et non `/concerts/<clé>/`) : le serveur répond à une adresse sans barre finale par une redirection vers son chemin technique (`/pierrebleuse/…`), un dossier par page exposerait ce chemin ; un fichier `.html` dans un dossier n'a pas ce défaut. Fil d'Ariane visible (Accueil › Concerts › le concert) et « Back to home » vers `#agenda` / `#disques`. Réglage « Pages détaillées » (Réglages › Référencement), arrêté par défaut. |
| S6 listes complètes | `concerts.html` et `presse.html` portent désormais la liste entière (zones `CONCERTS` / `ARTICLES`, dessin de la liste simple de l'accueil + ligne de détail), lisible sans JavaScript et par les moteurs ; le tableau la remplace quand le script tourne. |
| § 3.4 plan du site | Index `sitemap.xml` + parties `sitemap-pages.xml`, `sitemap-concerts.xml`, `sitemap-albums.xml` ; chaque adresse datée, suivie du titre de la page en commentaire XML (le format n'admet ni hiérarchie ni titre : le commentaire est pour le lecteur humain, l'arborescence est dans les adresses et le fil d'Ariane). |
| IndexNow | Réglage « Prévenir IndexNow », arrêté par défaut ; clé tirée par Pupitre et publiée à la racine (`<clé>.txt`) ; à chaque publication, les pages dont le contenu change sont signalées. Rien ne part d'un poste de développement ni vers une adresse non publique. Journal `stockage/journaux/indexnow.log`. |
| S7 redirections, S8 cache et HSTS | `.htaccess` : `/concerts/` → `concerts.html`, `/albums/` → `/#disques` ; `Cache-Control` un an pour css/js/polices (versionnés), trente jours pour images/sons/vidéos, `no-cache` pour pages/xml/json/txt ; HSTS six mois sur le seul domaine public. |

Essais : `php pupitre/tests/referencement.php` (sans base, 35 contrôles), `php pupitre/tests/repli.php` (pages identiques, zone
`DESCRIPTION` comprise), `php pupitre/tests/equivalence.php`, `python3 outils/tests-site.py referencement` (plan, en-têtes,
pages de concert et de disque dans Chrome, liste sans JavaScript).

### 7.2 Ce qui reste à faire par l'utilisateur

1. Déposer Pupitre 1.10 en ligne (paquet de mise à jour, migration 028), puis **Publier** : c'est la publication qui écrit
   en ligne les en-têtes, les listes, les pages détaillées et le plan en parties.
2. En ligne seulement : cocher « Prévenir IndexNow » (Réglages › Référencement) et vérifier dans Bing Webmaster Tools
   que la clé est lue.
3. Search Console et Bing : déclarer `sitemap.xml` (l'index suffit), relevé de départ.
4. Renseigner les pages de référence (Wikipédia, HarrisonParrott…) dans Réglages › Référencement ; trancher la page
   Facebook ; remplacer `assets/img/partage.jpg` par une image choisie (1 200 × 630 conseillé, même proportion 1,91:1).
5. Saisir les descriptions par page (Blocs) si les textes de départ ne conviennent pas.
6. Décider le lot 3 (`/fr/`) après un mois de relevés.
