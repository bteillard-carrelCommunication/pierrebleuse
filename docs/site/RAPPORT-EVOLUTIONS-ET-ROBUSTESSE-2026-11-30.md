# Site Pierre Bleuse — rapport d'analyse avant développement

**Cinq sujets** : le panneau « Find out more » de l'agenda, la lecture automatique de la musique, la veille par adresses et flux RSS, l'aimantation des sections, la robustesse selon les navigateurs (et le plan de tests qui suit). Rédigé le 30 novembre 2026 d'après le code du dépôt (`pierreBleuse/`, état non commité du 30/11) ; **rien n'a été modifié**.

Convention : **[M]** mesuré dans le code ou sur ce poste · **[D]** déduit · **[H]** hypothèse à vérifier.

> **Suite donnée (01/12/2026).** Tout le rapport a été mis en œuvre, sujet 5 compris, sauf la porte d'entrée
> (non recommandée) et le prototype « défilement natif + scroll-snap » (option C, à juger sur demande) : panneau de
> l'agenda, aimantation de proximité + gouverneur, musique (gestes, invitation, préchargement, réencodage),
> sources suivies de la veille, correctifs CSS, polices et bibliothèques servies par le site, mode allégé avec la
> boucle vidéo de la nuée, `diagnostic.html`, contrôle du niveau de langage, script d'analyse des journaux, suite
> de tests (`outils/tests-site.py`, 69 contrôles ; `pupitre/tests/sources-lettre.py`, 37). En plus : le formulaire
> de la lettre, inerte jusque-là, est relié à Pupitre et à Mailjet (double confirmation). Détail dans les deux
> LISEZ-MOI (« Intervention des 30/11 et 01/12/2026 », « Évolutions du 30/11/2026 »). Reste à faire sur la machine
> ancienne du client : ouvrir `diagnostic.html` et lire le palier (§ 6.1), puis les sessions manuelles du § 7.3.
> La matrice de compatibilité par fonction, navigateur et version, établie sur le code livré, est dans
> `MATRICE-COMPATIBILITE-NAVIGATEURS-2026-12-01.md` (même dossier) : elle remplace le § 6.2 ci-dessous.

---

## 0. L'essentiel

1. **Agenda → panneau** : le mécanisme existe déjà pour les albums et les articles (`basculerPanneau` dans `js/sections.js`) et le contenu détaillé d'un concert existe déjà (`ficheConcert` dans `js/agenda.js`, servi sur `concerts.html`). Il s'agit de les relier. Petit chantier (½ à 1 jour). Mais le panneau ne sera pas plus riche que les fiches : **aucun des 18 concerts publiés n'a de présentation**, 3 ont un lien.
2. **Lecture automatique** : aucun navigateur ne laisse un site lancer du son sans geste du visiteur, et aucune astuce ne contourne cette règle. Le site fait déjà le maximum classique (essai au chargement, départ au premier clic ou à la première touche, reprise entre les pages). Il reste quatre gains réels : capter le geste plus tôt (`pointerdown`, barre de défilement), inviter au clic sans lourdeur, **précharger le morceau d'ouverture** (aujourd'hui `preload="none"` sur des fichiers de 5 à 8,5 Mo : le son arrive 0,5 à 3 s après le clic, ce qui ressemble à une panne), alléger les fichiers. La seule solution universelle est une « porte » cliquable à l'entrée : décision de direction artistique.
3. **Veille** : ajouter des **sources suivies** de trois natures (flux RSS/Atom, page à surveiller, adresse annoncée), relevées par les tâches de fond à une fréquence choisie, avec dédoublonnage, politesse HTTP et alerte quand une adresse attendue paraît. Les garde-fous de lecture de pages existent déjà (`page_recuperer`). 1,5 à 2 jours.
4. **Aimantation** : la friction vient de trois réglages mesurés : seuil à **10 %** d'une section (pas 50 %), déclenchement **pendant** le mouvement, et **verrouillage** du défilement 0,85 à 1,6 s (plus une « queue » avalée jusqu'à 1 s). Je recommande une aimantation **de proximité, à l'arrêt, jamais verrouillée** (option B), coupée automatiquement sur les machines lentes ; l'option « au clic seulement » (A) reste le plan de repli ; l'option « défilement natif + `scroll-snap` CSS, sans Lenis » (C) est la plus robuste mais change la sensation.
5. **Navigateurs** : Safari 13.1 n'a **pas WebGL2** (requis par la nuée : `#version 300 es`) — absence attendue et définitive. Chrome 116 a WebGL2 : l'absence vient très probablement de la carte graphique (rendu logiciel ou GPU sur liste noire → refus voulu par `failIfMajorPerformanceCaveat`) **[H]**. Ce qu'il faut : **une page de diagnostic** à ouvrir sur la machine fautive (½ jour) avant de décider ; **pas de site bis**, mais un **mode allégé assumé des mêmes pages** (ouverture avec une boucle vidéo de la nuée pré-rendue, défilement natif, pas d'aimantation), choisi automatiquement et débrayable ; et quatre correctifs CSS peu coûteux pour les Safari 13–14 (`inset`, `gap` en flex, `aspect-ratio`, `:focus-visible`).
6. **Tests** : l'outillage existe en partie (`outils/cdp.py`, `outils/temoin.py`, `outils/syntaxe.sh`). Node est désormais installé sur ce poste (v25) : Playwright devient possible pour WebKit et Firefox. Les anciennes versions se testent avec des Chromium d'archive (109, 116) et sur la machine ancienne du client, pas en simulation.

Ordre proposé : **diagnostic (sonde) → correctifs CSS → panneau agenda → aimantation B + gouverneur → musique → veille → mode allégé → campagne de tests**. Chiffrage en § 9, décisions en § 10.

---

## 1. État des lieux technique (ce sur quoi tout repose)

### 1.1 Chargement de l'accueil [M]

`index.html` charge, dans l'ordre : un script en ligne qui pose `html.js` et un **filet de 4 s** (`js-timeout` : si le moteur n'a pas démarré, tous les textes s'affichent) ; `data/site.js`, `libelles.js`, `textes.js`, `js/contenu.js` (langue, dictionnaire) ; les données (`agenda.js`, `playlist.js`, `visuels.js`, `disques.js`, `presse.js`, `orchestres.js`, `cartes.js`, `parcours.js`, `telechargements.js`, `contacts.js`, `reseaux.js`) ; `js/agenda.js`, `js/sections.js` ; un script en ligne qui rend la page (`appliquer`, `rendreAccueil`, `rendre`, `liensSortants`), chaque appel dans son `try/catch` ; puis **Lenis 1.1.14 (unpkg) et GSAP 3.12.5 (cdnjs)** ; puis `lumiere.js`, `animations.js`, `parametres.js`, `musique.js`, `sync.js`, `nuee.js`, `reglages.js`, `main.js`. Polices Inria Serif et Inter par Google Fonts.

Chaque module du moteur est **optionnel** (`main.js`, en-tête) : sans Lenis, défilement natif ; sans GSAP, boucle `requestAnimationFrame` ; sans Musique ou Sync, la nuée vole en mode autonome ; sans nuée, la page reste lisible (`html.sans-nuee` → le canvas est masqué). Sans JavaScript, le HTML porte les textes (zones de repli écrites par Pupitre). C'est une base de dégradation progressive **déjà solide** ; le présent rapport propose de la rendre explicite et testée.

### 1.2 Exigences de chaque couche [M]

| Couche | Fichiers | Ce qu'elle exige | Si elle manque |
|---|---|---|---|
| Contenu, agenda, sections | `contenu.js`, `agenda.js`, `sections.js` | ES2015 (un gabarit de chaîne et un `...` dans contenu.js) ; `Intl.DateTimeFormat.formatToParts` ; `formatRangeToParts` et `String.normalize` sont protégés | textes français du HTML (repli) |
| Lenis 1.1.14 | CDN, 12,8 Ko | `?.` et `??` (18 et 1 occurrences), `ResizeObserver`, `globalThis` | défilement natif (`typeof Lenis` vérifié) |
| Lumière (visuels 1 et 2) | `lumiere.js` | **WebGL1** + `highp` en fragment, `??` (19) | image seule (`lumiere-echec`) |
| Nuée | `nuee.js` | **WebGL2** (`#version 300 es`, `RGBA32F`, `createVertexArray`) + `highp` en vertex + **aucun « major performance caveat »** (`failIfMajorPerformanceCaveat: true` : le rendu logiciel est refusé) ; `EXT_color_buffer_float` facultatif (replis RGBA8 puis « repli ») | canvas masqué (`sans-nuee`) ; rien n'est affiché à la place |
| Musique, horloge | `musique.js`, `sync.js` | `??` (6), `fetch`, Web Audio seulement pour les tests | la musique joue quand même (Sync suffit) ; sans Sync, horloge de secours |
| Moteur | `main.js` | ES2015 (`const`, flèches, `for…of`, `Set`), `matchMedia`, `performance.now`, `sessionStorage` | sans lui : filet 4 s, page statique |

Plancher de fait : **ES2015 pour l'essentiel, ES2020 (`?.`, `??`) pour Lenis, la lumière et la musique**, soit Chrome 80, Firefox 74, Safari 13.1 (mars 2020). En dessous, ces trois modules échouent à l'analyse syntaxique et le site se dégrade proprement ; en dessous d'ES2015 (Chrome < 51, Safari < 10), tout le JavaScript échoue et la page statique reste.

### 1.3 Poids et médias [M]

- JavaScript : 374 Ko non minifiés (9 200 lignes) ; CSS : 76 Ko ; données chargées au départ ≈ 140 Ko (les trois analyses de bande-son, 627 Ko, et `captation.json` sont chargés à la demande).
- Musique : trois AAC de 4,9 / 6,1 / 8,5 Mo (161 à 194 kb/s, 4 à 6 minutes), `<audio preload="none">`.
- Vidéo du visuel 3 : `captation.mp4` **17,2 Mo** (65 s, 1080p, 2,1 Mb/s) ; l'interview du bloc visuel : 11,5 Mo (77 s, 1,2 Mb/s) ; `preload="none"`, lancée quand la section occupe la moitié de la fenêtre.
- Trois origines externes : Google Fonts, unpkg (Lenis), cdnjs (GSAP). Si l'une ne répond pas, le site tient (voir 1.1) ; mais un réseau d'entreprise qui bloque les CDN donne un site sans défilement lissé et sans polices. L'auto-hébergement est déjà une décision en attente (page de confidentialité).

### 1.4 Aimantation, musique, agenda, veille : comportement actuel [M]

- **Aimantation** (`main.js`, § « aimantation des sections ») : `SEUIL_AIMANT = 0.10`. Vers le bas, dès que 10 % de la section suivante (plafonnée à l'écran) sont entrés, la page part seule vers son haut. Avec Lenis (ordinateur), le départ a lieu **pendant le mouvement** (`dy !== 0`), par `lenis.scrollTo(cible, { lock: true, force: true })`, durée 0,85 à 1,6 s ; à l'arrivée, si la molette ou l'inertie du pavé tactile parlent encore, les événements `wheel` sont **avalés jusqu'à 1 s** (`aimant.silence`). En tactile (pas de Lenis), le départ a lieu à l'arrêt du geste. Coupée en mouvement réduit, par `?aimant=0`, par la case du panneau.
- **Musique** : à l'amorçage, `lire(true)` tente la lecture ; refus → `armerGeste()` écoute `click`, `keydown`, `touchend` sur le document et relance au premier geste (hors commandes du lecteur) ; pause mémorisée pour la session (`pb-musique`) ; titre et position notés à `pagehide` et repris au retour (`pb-musique-reprise`, 2 h). Le bouton « Scroll » (chevron) est un lien : son clic compte comme geste.
- **Agenda** (`agenda.js`) : sur l'accueil, « En savoir plus » (`lienPlus`) ouvre l'adresse externe (billetterie, sinon organisateur) dans un nouvel onglet ; à défaut, `concerts.html#c-<id>`. Le titre mène toujours à `concerts.html#c-<id>`. Sur `concerts.html`, chaque ligne se déplie en fiche (`ficheConcert` : dates, lieu, orchestre, lien, programme, « avec », mentions, présentation, revue de presse du concert). Albums et articles de l'accueil se déplient dans un **panneau accordéon** sous leur rangée (`basculerPanneau`, un seul ouvert, Échap, focus rendu, `data-lenis-prevent`, trajet annoncé par `pb:trajet`) ; cette fonction n'est **pas exposée** hors de `sections.js`.
- **Données publiées** (`data/agenda.json`, 18 événements) : programme 17, « avec » 13, mentions 8, **lien 3, présentation 0**.
- **Veille** (`pupitre/inclus/veille.php`) : trois sources — flux Google Actualités (RSS) par recherche × édition (adresse fixe, non saisie), recherche de l'IA (lundi et jeudi nuit), ajout à la main (la page est lue par `page_recuperer`, qui refuse déjà les adresses privées et locales, limite la taille à 3 Mo, 8 s / 20 s, agent « Pupitre/1.0 ») ; table `veille` (colonnes `source` et `nature` en `VARCHAR`, donc extensibles sans changer leur type) ; dédoublonnage par empreinte d'adresse canonique et par couple titre/média ; collecte chaque nuit par le cron (14 jours) ; réglages : jusqu'à 8 recherches, 12 éditions. Pas de table de sources. `veille_flux_lire` ne lit que RSS 2.0 (`channel/item`), pas Atom.

---

## 2. Sujet 1 — « Find out more » de l'agenda : un panneau sous la fiche

### Constat
Sur l'accueil, le lien quitte la page (nouvel onglet vers la billetterie, ou page des concerts). Les albums et les articles, eux, se déplient sur place. Le visiteur s'attend au même geste.

### Recommandation
Réemployer l'existant, sans nouveau composant :

1. **Fiches « À l'affiche »** (`.grille.fiches`, cartes `.fiche.bloc-quart`) : « En savoir plus » devient un bouton (`aria-expanded`) qui ouvre le **même panneau** que les albums (`basculerPanneau`, à exposer dans `window.SiteSections`), avec pour contenu `ficheConcert(ev)` (déjà écrit, déjà stylé pour `concerts.html`). Le panneau se place après la dernière fiche de la rangée, pleine largeur, un seul ouvert, Échap le ferme, le défilement intérieur est préservé.
2. **Dans le panneau**, les liens externes restent des liens, mais nommés : « Billetterie » (quand c'est `lien_billetterie`) ou « Site de l'organisateur » (`page_organisateur`), plus un lien discret « Voir sur la page des concerts » (adresse partageable `concerts.html#c-<id>`). L'achat d'un billet quitte forcément le site ; c'est le détail du concert qui ne doit plus le faire. Aujourd'hui `export.php` fond les deux liens dans un seul champ `lien` : pour nommer le bouton, exporter aussi la nature du lien (`billetterie` / `organisateur`), petit ajout à `pupitre/inclus/site/export.php`.
3. **Titre de la fiche** : même geste que « En savoir plus » (ouvre le panneau) ; le permalien vit dans le panneau.
4. **Tableau « Les concerts »** (les dates suivantes) : une rangée de tableau ne se prête pas au panneau de grille ; y reprendre la **ligne dépliée** de `concerts.html` (`tableau__fiche`, `ouvrir(id)`) : même contenu, même règle « un seul ouvert ».
5. **Aimantation et mise en page** : l'ouverture d'un panneau grandit la section ; `main.js` remesure déjà par `ResizeObserver` sur `body`, et le panneau annonce son trajet (`pb:trajet`) : l'aimantation ne se mêle pas du déplacement. À vérifier en test, pas à coder.
6. **Sans JavaScript** : la liste statique de l'agenda reste ; le panneau est une amélioration progressive.

### Ce qui limite l'intérêt du panneau aujourd'hui
Le panneau d'un concert montrera dates, lieu, orchestre, programme, participants, mentions, revue de presse — et la **présentation**, vide sur les 18 concerts. Sans texte de présentation, le panneau répète la fiche. Deux actions côté Pupitre, hors développement : renseigner « Présentation » sur les fiches (l'IA « Infos trouvées » peut aider) ; à terme (phase 2), exporter le **visuel du concert** (médiathèque ou zone de dépôt) vers `agenda.json` et l'afficher dans le panneau avec le petit diaporama existant (`diaporama()`).

### Effort et risque
½ à 1 jour (agenda.js, export de `basculerPanneau`, export.php pour la nature du lien, CSS marginal, scénarios headless). Risque faible : mécanisme éprouvé sur albums et articles depuis le 28/11. `concerts.html` ne change pas.

---

## 3. Sujet 2 — Lecture automatique de la musique : ce qui est possible

### Les règles des navigateurs (2026) [M, documentation des éditeurs]

| Navigateur | Son sans geste du visiteur | Ce qui débloque | À noter |
|---|---|---|---|
| Chrome, Edge, Brave, Opera | **Refusé** (`play()` rejette `NotAllowedError`) | Un clic, un tap ou une touche **n'importe où sur le site** ; l'autorisation vaut ensuite pour les autres pages du site dans la session. Sur ordinateur, un visiteur qui écoute souvent le site finit par être autorisé d'emblée (indice d'engagement média) | La lecture **muette** est acceptée pour `<video>`, pas garantie pour `<audio>` (constaté dans `sync.js`) ; démuter sans geste remet en pause |
| Safari macOS | **Refusé par défaut** (« Stop Media with Sound ») | Le geste du visiteur ; ou le réglage par site « Allow All Auto-Play » que seul le visiteur peut poser | Le réglage par site est la seule « mémoire » ; nous n'y avons pas accès |
| Safari iOS, iPadOS | **Refusé**, sans réglage | Un tap sur la page | Le volume d'un média ne se règle pas : le fondu musique ↔ vidéo est une coupe (déjà noté dans le LISEZ-MOI) |
| Firefox | **Refusé** (« Bloquer l'audio » par défaut) | Un geste **sur la page** (par page, pas par site) ; ou l'autorisation par site donnée par le visiteur | |

Ce qui **ne compte jamais** comme geste : le défilement à la molette, au pavé tactile, au doigt (la fin d'un glissé est un cas à tester : Chrome Android compte parfois `touchend`, Safari iOS exige un tap). Ce qui compte : clic, tap, touche (sauf Échap et modificateurs), **appui sur la barre de défilement** (c'est un `mousedown`), touches de défilement (espace, flèches, Page suivante : ce sont des `keydown`).

Ce qui **ne marche pas** et qu'il ne faut pas tenter : lancer muet puis démuter (remis en pause, `sync.js` le gère déjà), passer par un `<iframe>`, par Web Audio, par un `autoplay` HTML (même règle), simuler un événement (`isTrusted` faux). Un site qui insiste risque en plus d'être classé par Chrome parmi ceux dont l'engagement est faible.

### Ce que le site fait déjà bien [M]
Tentative au chargement ; armement du premier geste (`click`, `keydown`, `touchend`) ; mémoire de la pause pour la session ; reprise du titre et de la position entre les pages (le clic de navigation vaut autorisation pour la page suivante dans Chrome) ; la nuée vole en autonome en attendant ; le chevron « Scroll » est un clic qui lance la musique.

### Gains possibles, par ordre d'efficacité
1. **Capter le geste plus tôt et plus large** : écouter aussi `pointerdown` / `mousedown` (départ dès l'appui, avant le relâchement ; et l'appui sur la **barre de défilement**, geste fréquent qui ne produit pas de `click`) et `pointerup` tactile. Coût : une ligne. Gain : des cas réels de visiteurs qui « ne cliquent jamais » mais tirent l'ascenseur.
2. **Rendre le premier clic désirable, sans porte** : tant que la lecture attend un geste (`attenteGeste`), afficher une légende brève et élégante près du lecteur de l'ouverture (« Le site est en musique — cliquez pour l'entendre » / « Tap to hear the music ») et faire pulser doucement le chevron ; la légende s'efface au premier défilement ou au premier geste. Sur téléphone, où le bloc d'ouverture n'existe pas, la légende se pose sous le mini-lecteur de la barre. Décision de wording et de DA.
3. **Préchargement du morceau d'ouverture** : `preload="none"` sur 5 à 8,5 Mo fait attendre le son 0,5 à 3 s après le clic (réseau moyen), ce qui ressemble à un refus. Passer à `preload="auto"` sur ordinateur et hors « économie de données » (`navigator.connection.saveData`), garder `none` sur mobile cellulaire ; ou lancer le téléchargement après le chargement de la page (`requestIdleCallback`/`setTimeout`). Coût : quelques lignes. Gain : le son part à l'instant du geste.
4. **Alléger les fichiers** : réencoder en AAC 128 kb/s (−30 %, inaudible sur haut-parleurs d'ordinateur), ou raccourcir à 2–3 min les extraits (ils bouclent de toute façon). Coût : une heure ; ffmpeg est sur le poste.
5. **Mémoire longue** : noter dans `localStorage` que le visiteur a déjà écouté ; au retour, tenter la lecture d'emblée (elle réussira sur Chrome si l'engagement est acquis ou si le visiteur a cliqué dans la session). Gain modeste, coût nul.
6. **La porte d'entrée** (option radicale) : un écran d'entrée avec un bouton (« Entrer » / « Enter with sound ») garantit le son sur la première image, partout, parce que le clic sur la porte est le geste. C'est la seule solution universelle. Elle change l'ouverture validée le 12/11 et ajoute un clic à chaque visite : **décision de direction artistique**, pas technique. Variante douce : la porte n'apparaît qu'à la première visite (mémoire locale).

### Ce que je ne recommande pas
Un démarrage muet de l'`<audio>` (sans son, il n'apporte rien et Chrome le refuse pour l'audio) ; un son déclenché « au défilement » (impossible) ; un son dans la vidéo du visuel 3 lancé sans geste (refusé, déjà géré : elle joue muette).

### Effort
(1)(2)(3)(5) : ½ jour avec les tests ; (4) : 1 h ; (6) : 1 jour si retenue, avec la DA.

---

## 4. Sujet 3 — Veille : sites à pointer et flux RSS

### Besoin
Au-delà de la recherche de l'IA et des flux d'actualités : suivre des **adresses précises** (une rubrique, une page d'auteur, la page d'un orchestre, l'adresse annoncée d'un article à paraître) pour être averti **quand** l'article sort ; et ajouter des **flux RSS** de médias ou de salles.

### Proposition : des « sources suivies »
Une table `veille_sources` (migration 018) : `type`, `adresse`, `libelle`, `mots_cles`, `frequence` (minutes), `actif`, `dernier_releve`, `dernier_etat` (code HTTP ou erreur), `etag`, `last_modified`, `empreinte` (hachage du contenu normalisé), `liens_vus` (JSON, dernier instantané), `echeance` (date attendue, facultative), `cree_par`, `notes`. Trois types :

| Type | Ce que Pupitre fait à chaque relevé | Signalement créé quand |
|---|---|---|
| **Flux RSS / Atom** | Télécharge le flux (requête conditionnelle `If-None-Match` / `If-Modified-Since`), lit RSS 2.0, RSS 1.0 et **Atom** (aujourd'hui RSS 2.0 seulement), dédoublonne par `guid` / lien | Chaque entrée nouvelle ; filtre facultatif par mots-clés (par défaut : aucun pour un flux choisi à la main, l'utilisateur veut tout voir) |
| **Page à surveiller** | Télécharge la page par `page_recuperer` (garde-fous existants), extrait les liens avec leur texte, normalise, compare au dernier instantané | Un lien nouveau dont le texte, l'adresse ou le contexte contient un mot-clé (par défaut : le nom de l'artiste) ; la page liée est lue (`page_analyser`) pour le titre, le média, la date |
| **Adresse annoncée** | Interroge l'adresse ; distingue 404, redirection, page « bientôt », et une vraie page (code 200, titre, longueur, mot-clé) | Au premier passage où la page existe vraiment → signalement **et alerte de niveau « action »** (« Article attendu paru ») ; si l'échéance est dépassée sans parution, une information |

Points de conception :
- **Fréquence** au choix de l'utilisateur (toutes les heures / toutes les 3 heures / une fois par jour), exécutée par le tour des tâches de fond (déjà toutes les 5 minutes par le cron ou `cron.php`) ; **repli automatique** en cas d'erreurs répétées (intervalle doublé jusqu'à 24 h, état visible), respect de `Retry-After`.
- **Auto-découverte** : coller l'adresse d'un site suffit ; Pupitre cherche `<link rel="alternate" type="application/rss+xml|atom+xml">` et propose le type « flux » s'il en trouve un, « page » sinon.
- **Sécurité** : mêmes garde-fous que `page_recuperer` (http(s) seulement, adresses privées et locales refusées après résolution DNS, 3 Mo, délais) ; agent déclaré (« Pupitre/1.0 (veille; +https://www.pierrebleuse.com) ») ; pas de JavaScript exécuté : une page rendue par script côté client reste illisible (le flux ou la recherche de l'IA prennent le relais ; l'état « page vide » le dit).
- **Dans l'écran Veille** : une carte « Sources suivies » (type, adresse, mots-clés, fréquence, dernier relevé, état, « Relever maintenant », « Suspendre », « Supprimer ») et un formulaire « Ajouter une source » ; sur chaque signalement, la source ; dans `SOURCES_VEILLE`, deux entrées (`flux`, `page`) — les colonnes sont en `VARCHAR`, aucune contrainte à lever.
- **Prévenir** : l'alerte « Veille » existe (information). Pour une adresse annoncée, une alerte « action » ; en option, un **mail** au pilote (le module de courrier existe) — décision.
- **robots.txt** : un lecteur de flux ne le consulte pas ; une surveillance de page devrait le respecter pour les hôtes qui l'interdisent. Décision ; je recommande de le respecter et de l'afficher dans l'état de la source.
- Limites honnêtes : pages dynamiques, murs payants, protections anti-robots (403) → l'état de la source le montre, rien n'est inventé.

### Effort
1,5 à 2 jours : migration 018, moteur (`inclus/veille.php` : relevé, lecteurs RSS/Atom, comparaison d'instantanés), tâche de fond, écran, alertes, `aide.php` et LISEZ-MOI, essais sur `tests/faux-services.py` (qui sert déjà de faux flux RSS).

---

## 5. Sujet 4 — Aimantation des sections

### Diagnostic [M]
La lourdeur décrite tient à trois réglages et à un contexte :
1. **Seuil 10 %** : l'aimantation part dès qu'un dixième de la section suivante paraît — bien avant la « moitié » perçue ; presque chaque cran de molette près d'une frontière la déclenche.
2. **Départ pendant le mouvement et verrouillage** : avec Lenis, `scrollTo(…, { lock: true })` confisque le défilement 0,85 à 1,6 s ; impossible d'interrompre ou de corriger ; puis la queue d'inertie est avalée (`wheel` empêchés jusqu'à 1 s).
3. **Trois lissages empilés** : Lenis (lerp 1,2 s), l'aimantation, la nuée qui lit la vitesse. À 60 i/s c'est fluide ; à 20–30 i/s (machine ancienne, GPU faible, onglet lourd), le lerp de Lenis saccade et chaque aimantation devient un à-coup. C'est exactement « les vieux navigateurs » du constat.
4. Les touches de défilement et l'ascenseur produisent un déplacement natif que l'aimantation redouble (cas partiellement traité : ascenseur tenu, Tab).

### Options

| | A — Au clic seulement | B — Proximité, à l'arrêt, sans verrou (**recommandée**) | C — Natif + `scroll-snap` CSS, sans Lenis |
|---|---|---|---|
| Principe | Plus d'aimantation automatique. Le chevron, le menu et les touches (Page suivante, flèches) mènent de section en section | On ne bouge jamais pendant que le visiteur défile. Quand le défilement **s'arrête** (plus de `wheel` depuis ~150 ms, vitesse ~0) et qu'une frontière de section est **proche** (≤ 15–20 % de la hauteur d'écran), la page glisse en 0,6 s vers elle, **interruptible** par tout geste. Loin d'une frontière : rien | Retirer Lenis sur ordinateur ; `scroll-snap-type: y proximity` sur la racine, `scroll-snap-align: start` sur les sections, `scroll-padding-top` pour la barre. Le navigateur fait tout, nativement, sur tous les moteurs |
| Ce qu'on garde | La liberté totale ; les apparitions `[data-revele]` finissent seules (déjà) | L'arrêt « propre » sur une section, l'intention de la DA | Un comportement standard, zéro script de défilement, aucune friction sur machine lente |
| Ce qu'on perd | L'alignement sur les visuels pleine page quand on s'arrête à mi-chemin | Rien de visible ; une section longue reste libre comme aujourd'hui | Le défilement lissé de Lenis (la « douceur » validée le 12/11) ; l'aimantation CSS est sèche sur certains navigateurs ; Lenis et `scroll-snap` sont incompatibles, il faut choisir |
| Coût | 2 h | ½ jour (modifier `majAimant` / `lancerAimant` : critère « au repos + proche », sans `lock`, durée courte, suppression de la queue avalée) | 1 jour (CSS, retrait de Lenis, re-réglage des apparitions et du cisaillement de la nuée qui lit `scrollY` — il continue de fonctionner en natif) |

Dans tous les cas, un **gouverneur de performance** (½ jour) : `main.js` mesure déjà les images par seconde (`ips`). Si elles restent sous ~30 pendant 3 s, ou si `prefers-reduced-motion` (déjà), ou en mode allégé (§ 7) : couper l'aimantation, détruire Lenis (défilement natif), réduire le nombre de points de la nuée (`maxPoints`), désactiver le flou des apparitions. Les visiteurs sur machines lentes retrouvent un défilement normal sans rien régler.

### Recommandation
B maintenant, gouverneur avec, A en repli si B gêne encore (c'est un réglage de seuils, pas une réécriture). Prototyper C sur une copie pour que la DA juge la sensation : c'est l'option la plus robuste à long terme, mais elle change le toucher du site.

---

## 6. Sujet 5 — Robustesse selon les navigateurs

### 6.1 Pourquoi Chrome 116 et Safari 13.1 n'affichent pas les étourneaux

- **Safari 13.1** [M] : WebGL2 n'y existe pas (il arrive en Safari 15, septembre 2021). La nuée exige WebGL2. Absence **attendue, définitive**, et propre : `Nuee.create` rend `ok: false`, `main.js` pose `sans-nuee`, le canvas est masqué. Le reste de la page devrait fonctionner, aux défauts CSS près (6.2).
- **Chrome 116** [M] : WebGL2 y est pris en charge depuis Chrome 56. L'absence vient donc de la **carte graphique ou de son pilote** [H] : soit Chrome rend WebGL en logiciel (SwiftShader) et `failIfMajorPerformanceCaveat: true` fait, **volontairement**, refuser le contexte (23 000 points en logiciel seraient injouables) ; soit WebGL2 est désactivé par la liste noire de Chrome pour ce GPU (anciens Intel HD / AMD / NVIDIA sous macOS 10.13) ; soit l'accélération matérielle est désactivée dans les réglages de Chrome. Chrome 116 est la **dernière version pour macOS 10.13 et 10.14**, et Safari 13.1 la dernière pour macOS 10.13 : les deux observations décrivent sans doute **une même machine sous High Sierra**, dont le matériel date de 2010–2012. `main.js` ne transmet jamais `logicielPermis` : il n'existe aucun paramètre d'adresse pour forcer le rendu logiciel (et il n'y a pas intérêt).
- **Conséquence** : la question n'est pas « comment faire voler la nuée là » (on ne le fera pas), mais **« que montre-t-on à la place »** (6.4) et **« quelle part du public est concernée »** (6.3).

**À faire d'abord : une page de diagnostic** (`diagnostic.html`, statique, exclue des robots), à ouvrir sur la machine fautive, qui rend un rapport à copier-coller : navigateur et système ; WebGL1 et WebGL2 disponibles, avec et sans `failIfMajorPerformanceCaveat` ; fournisseur et rendu non masqués (`WEBGL_debug_renderer_info` : révèle « SwiftShader » ou le GPU) ; précision `highp` ; extensions `EXT_color_buffer_float/half_float` ; taille maximale de texture ; syntaxe ES acceptée (essais `new Function` sur `?.`, `??`, champs de classe) ; API présentes (`ResizeObserver`, `Intl.formatToParts`, `fetch`…) ; `CSS.supports` pour `inset`, `aspect-ratio`, `svh`, `scroll-snap-type`, `:focus-visible` ; formats médias (`canPlayType` AAC, H.264, WebM) ; images par seconde mesurées sur 3 s ; `devicePixelRatio`, cœurs, mémoire ; politique de lecture automatique quand le navigateur l'expose (Firefox). Un bouton « Copier le rapport ». ½ jour. **C'est la première chose à faire : on arrête de deviner.**

### 6.2 Matrice de compatibilité des fonctionnalités employées [M pour l'usage, D pour les seuils d'après les tables caniuse]

| Fonctionnalité | Où | Minimum (Chrome / Firefox / Safari) | Si absente | État du repli |
|---|---|---|---|---|
| WebGL2 + `highp` + pas de rendu logiciel | nuée | 56 / 51 / 15 ; GPU accéléré | pas de nuée | propre (`sans-nuee`), mais **rien à la place** |
| WebGL1 + `highp` fragment | lumière | ~ 33 / 24 / 8 | image seule | propre (`lumiere-echec`) |
| `?.`, `??` | Lenis, lumière, musique | 80 / 74 / 13.1 | module ignoré | propre (chaque module optionnel) |
| `inset` (raccourci) | `.barre` fixe, voiles `::before`, médias des visuels, YouTube — 12 règles | 87 / 66 / **14.1** | **barre et voiles mal placés, halos sombres réduits à zéro** | **aucun** : à corriger (longhands `top/right/bottom/left`) |
| `gap` en flexbox | ~18 blocs (réseaux de la barre, commandes, langues…) | 84 / 63 / **14.1** | éléments collés | cosmétique ; marges de repli sur les 5–6 blocs visibles |
| `aspect-ratio` | diaporama des panneaux | 88 / 89 / 15 | images sans hauteur réservée | cosmétique ; repli `padding-top` |
| `:focus-visible` dans une liste de sélecteurs | 11 règles `:hover, :focus-visible` | 86 / 85 / 15.4 | **toute la règle est ignorée, survol compris** | cosmétique ; dédoubler les règles ou `:focus` |
| `svh`, `lvh` | hauteurs plein écran | 108 / 101 / 15.4 | — | **déjà** doublé par `vh` sur la même ligne |
| `scroll-behavior`, `overscroll-behavior` | défilement | 61 / 36 / 15.4 ; – / 59 / 16 | sauts secs | acceptable |
| `ResizeObserver` | `main.js` | 64 / 69 / 13.1 | pas de remesure auto | protégé (`if (window.ResizeObserver)`) |
| `Intl.DateTimeFormat.formatToParts` | dates | 57 / 51 / 11 | agenda non rendu | repli statique |
| AAC dans `<audio>`, H.264 dans `<video>` | musique, vidéos | partout sauf certains Firefox Linux | silence / vidéo noire | affiche de la vidéo présente |

Lecture : hors nuée, **le site est intact à partir de Chrome 87, Firefox 74, Safari 14.1**, et lisible mais abîmé en Safari 13.1–14.0 (barre, voiles, espacements). Quatre correctifs CSS d'une demi-journée ramènent Safari 13.1 au niveau « intact sans nuée ».

### 6.3 Qui est concerné, et comment le savoir
Le public visé (programmateurs, journalistes, mélomanes) est surtout équipé de machines récentes. Mais trois populations réelles tombent dans le mode sans nuée : **les postes d'entreprise et d'institution** (Windows mis à jour tard, ou Chrome 109 maximum sur Windows 7/8.1, GPU sans pilote, **bureaux à distance et machines virtuelles** où WebGL est logiciel), les Mac de 2010–2014 restés sous macOS 10.13–10.14 (Chrome 116, Safari 13–14, Firefox 115 ESR), les iPhone/iPad sous iOS 13–14 (Safari sans WebGL2).

Pour mesurer sans traceur : **compter les navigateurs dans les journaux du serveur** (nginx/Apache : agent utilisateur, sans identifiant, sans cookie — compatible avec la page de confidentialité actuelle). Un script d'une heure sur un mois de journaux donne la répartition des versions et la part du mode sans nuée. Décider des paliers avec ce chiffre, pas à l'estime.

### 6.4 Trois paliers, un seul site

| Palier | Qui | Ce qu'il voit |
|---|---|---|
| **A — plein** | WebGL2 accéléré, navigateurs des ~3 dernières années | tout : nuée, lumière, Lenis, aimantation, musique, vidéos |
| **B — allégé** (automatique) | pas de WebGL2 ou rendu logiciel, images par seconde faibles, `prefers-reduced-motion`, ou `?lite=1` / bouton « Version allégée » | **ouverture avec une boucle vidéo de la nuée pré-rendue** (voir ci-dessous), images des visuels en pleine lumière, défilement natif, pas d'aimantation, apparitions instantanées, vidéos sur affiche avec bouton lecture, musique et lecteur **inchangés** (un `<audio>` joue partout) |
| **C — statique** | pas de JavaScript, ou moteur ES < 2015 | ce qui existe déjà : textes, agenda en liste, images |

**L'ouverture sans nuée.** Aujourd'hui, palier B = fond sombre, citation, lecteur : correct mais nu. Trois façons de rendre l'identité du site :
- (i) une **image fixe** de la nuée rendue par le vrai moteur (PNG ~200 Ko) en fond de l'ouverture ;
- (ii) une **boucle vidéo** de 20–30 s du programme autonome de la nuée (déterministe : on la capture une fois en Chrome headless, 1080p, H.264 ~3–5 Mo, `muted loop playsinline`, affiche = l'image (i)), fondue au noir aux deux bouts ; respecte `prefers-reduced-motion` (image seule) ; ne réagit ni au son ni au défilement, mais donne le vol ;
- (iii) une animation CSS légère (quelques dizaines de points) : moins fidèle.
Je recommande **(ii) avec (i) en affiche** : 1 jour (capture, encodage, intégration, `sans-nuee` → `.ouverture` avec vidéo, CSS, tests). C'est aussi ce qui s'affichera sur les postes d'entreprise sans GPU.

**Faut-il un « site bis » ?** Non. Un second jeu de pages doublerait la publication (Pupitre écrit les zones de repli dans un jeu de pages ; il faudrait les écrire dans deux), le CSS, les tests, et vieillirait séparément. Le palier B est **les mêmes pages**, dont les couches lourdes ne se chargent pas : une seule source, publiée une fois par Pupitre, choisie à l'exécution par un petit script de détection en tête de `main.js` (et un bouton « Version allégée » dans le pied de page, mémorisé). Le palier C existe déjà.

### 6.5 Correctifs à faire quoi qu'il arrive (peu coûteux)
1. `inset` → longhands (12 règles) ; marges de repli pour `gap` en flex sur les blocs visibles ; repli `padding-top` pour `aspect-ratio` ; dédoubler `:hover` et `:focus-visible` (½ jour pour les quatre, vérification Safari comprise).
2. **Auto-héberger** Inria Serif, Inter, Lenis et GSAP (décision déjà ouverte côté confidentialité) : plus de dépendance à trois CDN, versions figées, un seul domaine. 2 h.
3. `preload="none"` → stratégie de préchargement (musique § 3, vidéo : `preload="metadata"` + mise en mémoire quand la section approche à un écran).
4. Réencoder `captation.mp4` (17,2 Mo pour 65 s) : H.264 1080p à ~1,2 Mb/s suffit sur ce type d'image (≈ 10 Mo), variante 720p pour mobile (~5 Mo) choisie par `media` ; même traitement pour l'interview (11,5 Mo).
5. Un paramètre d'essai `?nuee=0` pour forcer le palier B sur n'importe quelle machine (indispensable aux tests ; aujourd'hui `sans-nuee` ne se teste qu'en coupant WebGL dans le navigateur).

---

## 7. Plan de tests (à lancer après les développements)

### 7.1 Ce qui existe [M]
- `sh outils/syntaxe.sh` : analyse syntaxique de tous les scripts par JavaScriptCore (macOS). À compléter d'un contrôle du **niveau de langage** (interdire tout ce qui dépasse ES2020 dans `js/`, par une passe `jsc` avec un `new Function` par construction, ou un simple `grep` des constructions récentes : champs de classe, `??=`, `.at(`, `structuredClone`, `Object.groupBy`…). C'est ce qui empêchera un futur correctif de casser Safari 14.
- `outils/cdp.py` : Chrome headless (GPU Metal) piloté par DevTools, sans dépendance : JavaScript, défilement, clics, captures, erreurs de console.
- `outils/temoin.py` : témoin de non-régression (DOM, texte visible, écarts, erreurs) sur les trois pages et les deux langues.
- `pupitre/tests/*` (Pupitre) et `tests/faux-services.py` (faux flux RSS, utile pour la veille).
- Sur ce poste : macOS 26.3, Chrome 158, Safari 26.3, Firefox 161, **Node 25.9** (nouveau : le LISEZ-MOI dit encore « Node absent »), Python 3.15, ffmpeg ; un WebKit de Playwright déjà en cache (`~/Library/Caches/ms-playwright`). Pas de Xcode complet (Command Line Tools seulement) : pas de simulateur iOS sans l'installer (~12 Go).

### 7.2 Automatisé, sur ce poste (à écrire : ~1,5 jour, puis rejouable à chaque livraison)
Scénarios Chrome headless (`cdp.py`), chacun avec « 0 erreur de console, `SiteContenu.ecarts` vide, aucun débordement horizontal » :
1. **Panneau agenda** : ouvrir / fermer / un seul ouvert / Échap / focus rendu / liens nommés / ligne dépliée du tableau / `#c-<id>` sur `concerts.html` inchangé.
2. **Musique** : lecture refusée → `attenteGeste` vrai → `pointerdown` n'importe où → lecture ; pause mémorisée ; reprise entre pages ; légende d'invitation affichée puis effacée ; `?muet=1`.
3. **Aimantation B** : crans de molette simulés (`Input.dispatchMouseEvent` type `mouseWheel`) : près d'une frontière à l'arrêt → glisse ; en mouvement → rien ; interruption par un cran ; sections longues libres ; touches ; `?aimant=0`.
4. **Paliers** : `?nuee=0` → `sans-nuee`, vidéo d'ouverture présente et en lecture, pas de Lenis, pas d'aimantation ; Chrome lancé avec `--disable-gpu` / `--disable-webgl` → même résultat sans paramètre ; `--disable-webgl2` seul → lumière présente, nuée absente.
5. **Machine lente simulée** : `Emulation.setCPUThrottlingRate` ×4 et ×6 → le gouverneur coupe aimantation et Lenis dans les 3 s, la page reste manipulable.
6. **Réseau lent** : `Network.emulateNetworkConditions` (3G) → textes visibles avant 4 s (filet), affiche de la vidéo, musique différée sans erreur ; **CDN bloqués** (`Fetch.enable` sur unpkg, cdnjs, fonts) → site fonctionnel sans Lenis/GSAP/polices.
7. **Mouvement réduit** (`Emulation.setEmulatedMedia`) ; **tailles** 1920, 1440, 1280, 1024, 834, 390 ; FR et EN.
8. `temoin.py` : nouvelle référence après les évolutions voulues, puis comparaison à chaque livraison.
9. **Playwright** (Node présent) : les mêmes scénarios 1, 3, 4, 7 sur **WebKit et Firefox** headless — moteurs récents seulement ; WebKit de Playwright n'est pas Safari (politiques média et GPU différentes) : il valide la mise en page et le JavaScript, pas le son.
10. **Anciennes versions de Chromium** : builds d'archive (snapshots) **109** (dernier Windows 7/8.1) et **116** (dernier macOS 10.13–10.14), lancés avec `cdp.py` sur ce Mac (GPU réel) : ils valident la syntaxe et le comportement, pas le GPU de la vieille machine. 2 h.

### 7.3 Manuel, sur vraies machines (une demi-journée de session, à deux)
Grille : **Chrome 158 / Firefox 161 / Safari 26** (ce Mac) · **Edge et Chrome Windows 11** (un PC) · **Safari iOS récent** (iPhone), **Chrome Android** (un Android) · **la machine ancienne** du client : Safari 13.1, Chrome 116, et **Firefox 115 ESR** (installable sur macOS 10.13 ; c'est le troisième navigateur « ancien » utile) · si disponibles : un iPad, un iPhone sous iOS 15–16, un PC d'entreprise avec bureau à distance (palier B « naturel »).

Liste de contrôle par navigateur (résultat attendu selon le palier) :

| # | Point | Palier A | Palier B |
|---|---|---|---|
| 1 | Sonde `diagnostic.html` : rapport copié et archivé | — | — |
| 2 | Nuée visible dans l'ouverture, ≥ 30 i/s | oui | vidéo d'ouverture en boucle |
| 3 | Visuels 1 et 2 « en lumière » | oui | image seule, pleine lumière |
| 4 | Musique : état au chargement, départ au 1er geste (clic, touche, barre, tap), reprise page suivante | oui | oui |
| 5 | Vidéo du visuel 3 : départ, relais du son, retour de la musique ; sur iOS : coupe nette | oui | affiche + bouton |
| 6 | Défilement : fluide, aimantation B (ou absente en B), chevron, menu, retour en haut | oui | natif |
| 7 | Agenda : panneau, liens nommés, tableau déplié ; `concerts.html` filtres et ancre | oui | oui |
| 8 | Presse, albums : panneaux ; diaporama | oui | oui |
| 9 | Barre du haut, voiles, espacements (régressions `inset`/`gap`) | oui | oui |
| 10 | Langue EN/FR, pages légales, pied | oui | oui |
| 11 | Téléphone : pas de défilement horizontal, barre entière, mini-lecteur, tap = geste | oui | oui |
| 12 | Clavier seul : focus visible, Échap, panneaux | oui | oui |

### 7.4 Protocoles particuliers
- **Son** : première visite (profil neuf, aucune interaction) → silence attendu, bouton Play, légende ; geste → son en moins de 300 ms si préchargé ; navigation vers Concerts puis retour → reprise (Chrome) / nouveau geste (Firefox, Safari) ; Safari macOS avec « Allow All Auto-Play » → son d'emblée ; iOS → tap obligatoire.
- **Performance** : budget : ≥ 50 i/s sur portable récent ; ≥ 30 i/s ou gouverneur actif sur machine ancienne ; premier texte visible < 1,5 s en 4G ; poids initial (hors musique et vidéos) < 1,2 Mo.
- **Accessibilité** : `prefers-reduced-motion` honoré (pas d'aimantation, pas de vidéo automatique), navigation clavier complète.

### 7.5 Ordre
Sonde sur la machine ancienne → lecture du rapport → correctifs CSS → développements retenus → suite automatisée → session manuelle → compte rendu avec les écarts et les décisions de palier.

---

## 8. Ce que je n'ai pas pu vérifier ici
Le comportement réel de Chrome 116 et Safari 13.1 sur la machine du client (d'où la sonde) ; les vrais téléphones (iOS : son de la vidéo, volume non réglable ; Android : `touchend` comme geste) ; la part de public par navigateur (journaux du serveur à exploiter) ; le ressenti de l'option C (prototype à juger).

---

## 9. Chiffrage et ordre proposé

| # | Lot | Effort | Dépend de | Risque |
|---|---|---|---|---|
| 1 | Page de diagnostic + lecture du rapport sur la machine ancienne | ½ j | — | nul |
| 2 | Correctifs CSS (`inset`, `gap`, `aspect-ratio`, `:focus-visible`) + `?nuee=0` + contrôle du niveau de langage dans `syntaxe.sh` | ½ j | — | faible |
| 3 | Panneau agenda (+ nature du lien dans l'export) | ½–1 j | — | faible |
| 4 | Aimantation B + gouverneur de performance | 1 j | — | moyen (réglage à l'œil) |
| 5 | Musique : geste élargi, légende, préchargement, mémoire longue ; réencodage des extraits | ½ j + 1 h | décision légende | faible |
| 6 | Veille : sources suivies (migration 018) | 1,5–2 j | décisions § 10 | moyen |
| 7 | Palier B : vidéo d'ouverture pré-rendue, détection, bouton « Version allégée » | 1 j | 1, 2 | faible |
| 8 | Auto-hébergement polices et bibliothèques ; réencodage des vidéos ; préchargement vidéo | ½ j | décision confidentialité | faible |
| 9 | Suite de tests automatisés (cdp + Playwright + Chromium 109/116) | 1,5 j | 3–7 | — |
| 10 | Session manuelle multi-appareils + compte rendu | ½ j | 9 | — |
| | **Total** | **≈ 8 à 9,5 jours** | | |

Prototype de l'option C (défilement natif + `scroll-snap`, sans Lenis) : 1 jour en plus, à décider après la session de tests.

## 10. Décisions attendues
1. Aimantation : B d'abord (recommandé), ou A tout de suite ; prototyper C ou non.
2. Musique : légende d'invitation (oui / non, wording FR-EN) ; porte d'entrée (non recommandée, à trancher avec la DA) ; réencodage 128 kb/s.
3. Agenda : titre de la fiche = ouvre le panneau (recommandé) ; renseigner les présentations des concerts dans Pupitre ; exporter les visuels de concert (phase 2).
4. Veille : fréquences proposées ; alerte par mail pour une adresse annoncée ; respect de `robots.txt` (recommandé) ; nombre maximal de sources (proposé : 30).
5. Navigateurs : exploiter les journaux du serveur pour mesurer les versions (oui / non) ; palier B avec vidéo d'ouverture (recommandé) ou image fixe ; bouton « Version allégée » visible dans le pied (recommandé).
6. Auto-hébergement des polices et bibliothèques (lié à la page de confidentialité).
7. Ordre et calendrier des lots ; qui fournit la machine ancienne pour la sonde et les sessions.
