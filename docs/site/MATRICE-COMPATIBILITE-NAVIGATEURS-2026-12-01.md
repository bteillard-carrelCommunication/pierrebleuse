# Site Pierre Bleuse — matrice de compatibilité des navigateurs

**État du code** : commit `dc9eeda` + publication `20261201a` du 01/12/2026 (après la mise en œuvre du rapport du 30/11,
sujet 5 compris). Cette matrice remplace le § 6.2 du rapport `RAPPORT-EVOLUTIONS-ET-ROBUSTESSE-2026-11-30.md`, écrit avant les
correctifs.

**Depuis le 02/12/2026** (version 1.3, non reprise dans les tableaux ci-dessous) : l'aimantation des sections est retirée (la
ligne « aimantation » des paliers ne vaut plus) ; les blocs vidéo ont leurs commandes (lecture / pause, son / muet), une galerie
(flèches, points) et, sur écran en hauteur, s'affichent en entier (`aspect-ratio: auto 16 / 9` réserve la place ; sans lui,
Safari < 15, la vidéo prend ses proportions une fois ses métadonnées lues) ; l'ouverture fait tourner des citations (grille CSS, transitions d'opacité : rien de nouveau pour les navigateurs).

Convention : **[C]** lu dans le code (motif trouvé, garde vérifiée) · **[D]** seuil d'après les tables de compatibilité
(MDN, caniuse ; quatre points vérifiés en ligne le 01/12, § 7) · **[M]** mesuré sur une vraie machine · **[H]** hypothèse.
À ce jour, **rien n'est encore [M] sur Safari 13–14, iOS ou Android** : c'est l'objet du § 6.

Lecture des cellules : ✅ complet · 🟡 dégradation cosmétique, lisible · 🔵 repli prévu (une fonction remplacée par une autre) ·
⚫ fonction absente sans remplacement · ❌ page cassée.

---

## 0. L'essentiel

Le site est **un seul jeu de pages** qui choisit son palier à l'exécution (`js/main.js`) ; `diagnostic.html` l'estime et rend un
rapport à copier.

| Palier | Comment le site le décide [C] | Ce que voit le visiteur | Navigateurs concernés [D] |
|---|---|---|---|
| **A — plein** | WebGL2 obtenu avec `failIfMajorPerformanceCaveat` (donc accéléré), moteur ES2020, ≥ 30 images/s | nuée, lumière des visuels, défilement lissé (Lenis), aimantation, musique, vidéos | Chrome / Edge ≥ 80, Firefox ≥ 74, Safari ≥ 15 (macOS Catalina 10.15 à jour et suivants, iOS / iPadOS ≥ 15), Chrome Android ≥ 80, Samsung Internet ≥ 13 — **avec une carte graphique accélérée** |
| **A sans lumière, musique ni Lenis** | WebGL2 accéléré, mais pas de `??` (ES2020) : `lumiere.js`, `musique.js` et Lenis ne se chargent pas | nuée (programme autonome), visuels en image seule, pas de lecteur, défilement natif | Chrome 56–79, Firefox 51–73, Samsung Internet 12, Edge Chromium 79 — rares |
| **B — allégé** (automatique) | pas de WebGL2, ou WebGL2 en rendu logiciel, ou < 30 images/s pendant 3 s, ou `?lite=1` / bouton « Version allégée » du pied de page | **boucle vidéo de la nuée** (3,3 Mo) dans l'ouverture, défilement natif, apparitions instantanées, pas d'aimantation, vidéos sur affiche ; **musique et lecteur inchangés** | Safari 13.1 – 14.1 (macOS 10.13 – 10.14), iOS / iPadOS 13 – 14, tout navigateur sur machine virtuelle, bureau à distance, poste sans pilote graphique ou GPU sur liste noire |
| **B sans musique** | B et pas d'ES2020 | idem, sans lecteur de musique (l'`<audio>` existe mais son lecteur est `js-seulement`) | Safari 10.1 – 13.0 (macOS 10.10 – 10.13 non à jour), iOS 10.3 – 13.0 (iPhone 5s, 6, iPad Air 1, mini 2/3), Chrome 49–55, Edge Legacy 18 |
| **C — statique** | pas d'ES2015, ou JavaScript coupé | textes, photos, agenda en liste (écrit par Pupitre), formulaire de la lettre en envoi classique, liens des fiches vers la page Concerts ; sans variables CSS la mise en page est brute | Internet Explorer 11, Safari ≤ 10.0, navigateur Android natif 4.x, lecteurs d'écran en mode texte |
| **Mouvement réduit** (`prefers-reduced-motion`, `?reduit=1`) | préférence du système lue au chargement | animations et apparitions coupées, nuée remplacée par **son affiche fixe**, défilement natif ; musique au geste | tout navigateur où l'utilisateur l'a demandé |

**Les deux machines signalées** (Chrome 116 et Safari 13.1 sans étourneaux) sont, à l'évidence, **un même Mac sous macOS 10.13
High Sierra** : Chrome 116 est la dernière version pour 10.13 – 10.14, Safari 13.1 la dernière pour 10.13. Attendu désormais :
**palier B avec la boucle vidéo** sur les deux, Safari 13.1 avec quelques espacements de repli (§ 4). À confirmer en y ouvrant
`diagnostic.html`.

---

## 1. Ce que le site exige au minimum, et ce qui se passe en dessous

### 1.1 Langage et API JavaScript [C] + [D]

| Fonction | Où dans le site | Chrome / Edge | Firefox | Safari (macOS = iOS) | Si absente | Protection dans le code |
|---|---|---|---|---|---|---|
| ES2015 (`const`, `let`, flèches, classes, gabarits) | tous les scripts ; GSAP reste ES5 | 49 | 45 | 10 | tous les scripts du site ignorés → **palier C** | HTML autoporteur : agenda en liste, zones statiques écrites par Pupitre, formulaire avec `action` |
| ES2017 `async` / `await` | `sections.js`, `lumiere.js`, `reglages.js`, `sync.js` | 55 | 52 | 10.1 | `sections.js` ignoré : panneaux presse / albums / concerts non dépliables (les titres restent des liens vers les pages), lettre en envoi classique | liens de repli dans le HTML |
| ES2020 `??` (et `?.` dans Lenis) | `lumiere.js` (23), `musique.js` (8), Lenis | 80 | 74 | 13.1 | fichier entier ignoré : visuels en image seule, **pas de lecteur de musique**, défilement natif | `main.js` teste `typeof window.Lenis` ; chaque module est facultatif ; `outils/syntaxe.sh` interdit tout ce qui dépasse ES2020 |
| `URLSearchParams` | `main.js` (ligne 68), `contenu.js` | 49 | 44 | 10.1 | `main.js` s'arrête au démarrage → pas de nuée ni d'effets (palier C pour la mise en scène, sections et agenda fonctionnent) | aucune : seuil couvert par ES2015 côté Chrome / Firefox, Safari 10.0 seul concerné |
| `fetch` + `FormData` | `sections.js` (lettre), `musique.js` | 42 | 39 | 10.1 | lettre : envoi classique du formulaire (Pupitre répond par une page puis ramène sur le site) | `if (!window.fetch \|\| !window.FormData) return` |
| `Intl.DateTimeFormat.formatToParts` | `agenda.js` | 57 | 51 | 11 | agenda calculé non rendu : la liste statique de Pupitre reste | repli écrit dans le HTML à chaque publication |
| `formatRangeToParts` (plages de dates) | `agenda.js` | 76 | **91** | 14.1 | plage écrite « 3 – 5 mars » en deux dates au lieu de la forme fusionnée | `typeof f.formatRangeToParts === 'function'` |
| `ResizeObserver` | `main.js`, Lenis | 64 | 69 | 13.1 | pas de remesure automatique ; Lenis non créé | `if (window.ResizeObserver)` ; Lenis dans `sur()` (try / catch) |
| `MediaQueryList.addEventListener` | `sections.js` (recadrage mobile des visuels) | 45 | 55 | 14 | pas de recadrage au changement d'orientation | `telephone.addEventListener &&` |
| `AudioContext` (analyse du son pour la nuée) | `musique.js` | 35 | 25 | 6 préfixé, 14.1 sans préfixe | — | `window.AudioContext \|\| window.webkitAudioContext` |
| Événements `pointer*` (gestes : musique, aimantation) | `main.js`, Lenis | 55 | 59 | 13 | les gestes `mousedown` / `touchend` prennent le relais | les deux familles sont écoutées |
| `navigator.userActivation` | `sync.js` | 72 | 120 | 16.4 | le démutage est considéré hors geste : son coupé jusqu'au geste suivant | `ua && ua.isActive` |
| `document.fonts.ready` | `main.js` | 35 | 41 | 10 | mesure des sections avant l'arrivée des polices (léger décalage) | `document.fonts && document.fonts.ready` |
| `scrollIntoView({…})`, `scrollTo({…})` | `agenda.js`, `sections.js`, `main.js` | 61 | 36 | 14 (lissé 15.4) | saut sec | tolérance native |
| `localStorage` | langue, mode allégé, musique | tous | tous | tous | navigation privée / bloqué : préférences non mémorisées | try / catch |
| `navigator.connection.saveData` | `main.js` (préchargement) | Chrome seul | — | — | préchargement normal | `navigator.connection &&` |
| `requestIdleCallback`, `structuredClone`, `Array.at`, `replaceAll`… (API 2021+) | **aucune** | — | — | — | — | `outils/syntaxe.sh` les signale ; `piste.at()` de `musique.js` est une méthode maison |

### 1.2 Rendu : WebGL, médias, polices [C] + [D]

| Fonction | Où | Chrome / Edge | Firefox | Safari | Si absente | Protection |
|---|---|---|---|---|---|---|
| **WebGL2 accéléré** (`#version 300 es`, `highp`, `failIfMajorPerformanceCaveat`) | `nuee.js` | 56 | 51 | **15** (macOS 10.15+, iOS 15+) | **palier B** : boucle vidéo de la nuée | `Nuee.create` rend `ok: false` → `html.allege` + `html.sans-nuee` → `<video data-nuee-video>` |
| `EXT_color_buffer_float` / `_half_float` (tampon de luminance) | `nuee.js` | 56 | 51 | 15 (iOS : `half_float` sûr, `float` à partir de 16.4) | passage en RGBA8, puis programme de repli | triple repli dans `nuee.js` : demi-flottant → RGBA8 → `FS_REPLI` |
| WebGL1 (lumière des visuels) | `lumiere.js` | 33 | 24 | 8 | image seule (`lumiere-echec`) | détection du contexte |
| `<video>` H.264 / AAC, `playsinline muted loop` (boucle nuée, captation) | `index.html` | 4 | 35 (codecs du système) | 3.1 ; lecture en ligne iOS 10 | affiche fixe (`poster`) ; Firefox Linux sans codec : affiche | `preload` ajusté, affiche présente |
| `<audio>` AAC (`.m4a` 128 kb/s) | musique | 12 | 35 (codecs du système) | 4 | silence ; lecteur affiché | — |
| Lecture automatique du son | musique | geste requis (Chrome : indice d'engagement) | geste requis, politique lisible par `getAutoplayPolicy` | geste requis | départ au premier appui, invitation affichée | gestes `pointerdown` / `keydown` / `touchend` |
| WOFF2 (Inria Serif, Inter — servies par le site) | `css/polices.css` | 36 | 39 | 10 (macOS 10.12+) | polices du système (pas de `.woff`) | `font-display: swap` |

### 1.3 CSS [C] + [D]

| Fonction | Où | Chrome / Edge | Firefox | Safari | Si absente | Protection |
|---|---|---|---|---|---|---|
| Variables CSS | partout (320 usages) | 49 | 31 | 9.1 | mise en page brute (couleurs, espacements par défaut) → palier C visuel | — (IE11 seul concerné) |
| Grille (`display: grid`, `place-items`) | 24 blocs | 57 (`place-items` 59) | 52 (45) | 10.1 (11) | empilement vertical | — |
| `gap` en flexbox | ~18 blocs (réseaux, commandes, langues…) | 84 | 63 | **14.1** | éléments collés sur les blocs sans marge de repli | marges de repli sur les blocs visibles (correctif du 01/12) 🟡 |
| `inset` raccourci | **plus aucune** règle (13 longhands) | — | — | — | — | `@supports not (inset: 0)` pour les cas restants ✅ |
| `aspect-ratio` | 4 règles (diaporamas, affiches) | 88 | 89 | 15 | hauteur réservée par le repli | `@supports not (aspect-ratio: 1)` → `padding-top` ✅ |
| `:focus-visible` | 30 règles, **toutes dédoublées** (plus de liste `:hover, :focus-visible`) | 86 | 85 | 15.4 | pas d'anneau de focus clavier spécifique (survol intact) | règles séparées 🟡 accessibilité |
| `clamp()` (typographie fluide) | 16 | 79 | 75 | 13.1 | déclaration ignorée : tailles héritées, lisibles | seuil = ES2020, donc même population |
| `min()` / `max()` | 9 | 79 | 75 | 11.1 | déclaration ignorée | — |
| `svh` / `lvh` | 7, **toutes doublées de `vh`** | 108 | 101 | 15.4 | `vh` | ✅ |
| `scroll-behavior: smooth` | 5 | 61 | 36 | 15.4 | sauts secs (Lenis lisse de toute façon sur ordinateur) | — |
| `overscroll-behavior` | 3 | 63 | 59 | 16 | rebond du système, « tirer pour rafraîchir » possible sur mobile | 🟡 |
| `overflow-x: clip` (`body`, `etourneaux.css`) | 2 | 90 | 81 | 16 | déclaration ignorée : un débordement horizontal, s'il s'en produit, devient défilable | **aucune** → § 4 |
| `text-underline-offset`, `text-decoration-thickness` | 10 | 87 | 70 | 12.1 | soulignés par défaut | 🟡 |
| `appearance: none` | 3 (sélecteurs, curseurs) | 84 | 80 | 15.4 | — | `-webkit-appearance` présent ✅ |
| `:has()` | **`css/reglages.css`** (écrit par Pupitre : masque le `<li>` du menu d'un bloc caché) | 105 | **121** | 15.4 | un `<li>` vide reste dans le menu de la barre (le lien est masqué par une autre règle) | **aucune** → § 4 |
| `scrollbar-width` / `scrollbar-color`, `accent-color`, `color-scheme` | panneau de réglages (hors public) | 121 / 93 / 81 | 64 / 92 / 96 | 18.2 / 15.4 / 13 | ascenseurs et cases par défaut | 🟡 |
| `object-fit`, `filter`, `mix-blend-mode` | visuels, nuée | 32 / 53 / 41 | 36 / 35 / 32 | 10 / 9.1 / 8 | images déformées, pas de voile | palier C seul concerné |
| `touch-action` (canvas de la nuée) | 1 | 36 | 52 | 13 | — | `pointer-events: none` sur le canvas |
| `@media (prefers-reduced-motion)` | 6 | 74 | 63 | 10.1 | pas de réduction automatique ; le bouton « Version allégée » reste | — |
| `font-display`, `unicode-range` | `polices.css` | 60 / 36 | 58 / 44 | 11.1 / 10 | texte invisible un instant, toutes les plages chargées | 🟡 |
| Non employés : `backdrop-filter`, `:is()`, `color-mix()`, `oklch()`, `@container`, `@layer`, imbrication, `translate:`, propriétés logiques, `mask`, `text-wrap`, `@starting-style`, `linear()` | — | — | — | — | — | — |

---

## 2. Matrice par navigateur et version [D]

Hors question de carte graphique : la colonne « Palier » suppose WebGL2 accéléré quand le navigateur le sait faire. Un poste sans
accélération (machine virtuelle, bureau à distance, pilote absent, GPU sur liste noire, « accélération matérielle » décochée) passe
en **B** quel que soit le navigateur : c'est voulu (`failIfMajorPerformanceCaveat`).

### 2.1 Chrome, Edge (Chromium), Opera, Brave, Vivaldi — Windows, macOS, Linux, Android, ChromeOS

| Versions Chrome (Edge = même numéro à partir de 79 ; Opera ≈ Chrome − 14 ; Samsung Internet : voir 2.5) | Où on les trouve | Palier | Dégradations restantes |
|---|---|---|---|
| **≥ 121** | postes à jour (Windows 10/11, macOS ≥ 11, Android ≥ 8) | **A** | aucune |
| 105 – 120 | postes mis à jour tard (2022–2023) | **A** | `scrollbar-color` du panneau de réglages (hors public) |
| 90 – 104 | **Chrome 109 = dernier pour Windows 7 et 8.1** ; Android 7 non mis à jour | **A** | `<li>` vide possible dans le menu si un bloc est masqué (`:has()`) |
| 88 – 89 | 2021 | A | + `overflow-x: clip` ignoré |
| 84 – 87 | 2020 | A 🟡 | + `aspect-ratio` par le repli `padding-top`, `:focus-visible` absent (86) |
| 80 – 83 | début 2020 | A 🟡 | + `gap` flex : marges de repli, blocs secondaires collés |
| **56 – 79** | Android 5–6 jamais mis à jour, WebView figés, Chromebooks hors support avant 2020 | **A sans lumière, musique ni Lenis** | pas de `??` : visuels en image seule, pas de lecteur, défilement natif ; `clamp()` ignoré avant 79 (tailles héritées) |
| 49 – 55 | 2016 | **B sans musique** 🟡 | pas de WebGL2 : boucle vidéo ; `gap`, `clamp`, `object-fit`… par défaut |
| ≤ 48 | — | **C** | pas d'ES2015 : scripts ignorés |
| **Chrome 116 (macOS 10.13 – 10.14, dernier)** | le Mac signalé | **A si GPU accéléré, sinon B** | observé sans étourneaux → B attendu (§ 3) |
| **Edge Legacy 18** (EdgeHTML, Windows 10 avant 2020) | postes d'entreprise figés | **B sans musique** 🟡 | pas de WebGL2 fiable ni de `??` ; `gap` flex absent |

### 2.2 Firefox — Windows, macOS, Linux, Android

| Versions | Où on les trouve | Palier | Dégradations restantes |
|---|---|---|---|
| **≥ 121** | postes à jour | **A** | aucune |
| 91 – 120 | **ESR 115 = dernier pour Windows 7/8.1 et macOS 10.12 – 10.14** ; ESR 102, 91 | **A** | `<li>` vide possible dans le menu (`:has()`, 121) ; `scrollbar-color` OK (64) |
| 89 – 90 | 2021 | A 🟡 | + plages de dates en deux dates (`formatRangeToParts`, 91) |
| 85 – 88 | 2021 | A 🟡 | + `aspect-ratio` par le repli |
| 81 – 84 | 2020 | A 🟡 | + `:focus-visible` absent |
| 74 – 80 | 2020 | A 🟡 | + `overflow-x: clip` ignoré ; `clamp()` ignoré en 74 |
| 63 – 73 | 2018–2019 | **A sans lumière, musique ni Lenis** | pas de `??` |
| 51 – 62 | 2017–2018 | A sans lumière, musique ni Lenis 🟡 | + `gap` flex absent |
| 45 – 50 | 2016 | **B sans musique** 🟡 | pas de WebGL2 |
| ≤ 44 | — | **C** | pas d'ES2015 |
| Linux sans codecs H.264 / AAC (rare : paquets `ffmpeg` absents) | distributions minimales | palier inchangé | vidéos sur affiche, musique silencieuse |

### 2.3 Safari — macOS (la version de Safari suit le système)

| Safari | macOS | Palier | Dégradations restantes |
|---|---|---|---|
| **≥ 18** | Sonoma 14, Sequoia 15 et suivants | **A** | aucune |
| 16 – 17.x | **16.6 = dernier pour Big Sur 11**, **17.6 = dernier pour Monterey 12**, Ventura 13 | **A** | `scrollbar-width` du panneau de réglages (18.2) |
| 15.4 – 15.6 | **15.6.1 = dernier pour Catalina 10.15** | **A** | `overscroll-behavior` (16) : rebond du système ; `overflow-x: clip` ignoré |
| 15.0 – 15.3 | Catalina / Big Sur non à jour | A 🟡 | + `:focus-visible` absent, `svh` → `vh`, `scroll-behavior` ignoré |
| **14.1** | **dernier pour Mojave 10.14** | **B** | pas de WebGL2 → boucle vidéo ; tout le reste complet (`gap`, `inset`, `AudioContext`, `formatRange`) |
| 14.0 | Big Sur 11.0 / Mojave non à jour | B 🟡 | + `gap` flex : marges de repli ; plages de dates en deux dates |
| **13.1** | **dernier pour High Sierra 10.13** — le Mac signalé | **B** 🟡 | + `MediaQueryList.addEventListener` (gardé), `AudioContext` préfixé (géré), `:focus-visible` ; `clamp()` OK, `text-underline-offset` OK |
| 12.1 – 13.0 | Sierra 10.12 (12.1 dernier), 10.13 non à jour | **B sans musique** 🟡 | pas de `??` ; `clamp()` ignoré (tailles héritées) ; `ResizeObserver` absent (gardé) |
| 11.0 – 12.0 | El Capitan 10.11 (11.1 dernier), Sierra | B sans musique 🟡 | + `min()`/`max()` avant 11.1, `text-underline-offset` absent |
| 10.1 | Yosemite 10.10 (dernier), El Capitan | B sans musique 🟡 | + `place-items` absent : alignements de grille approximatifs |
| 10.0 | Sierra 10.12.0 | **C** | `URLSearchParams` absent (`main.js` s'arrête), `async` absent (`sections.js` ignoré) |
| ≤ 9 | Mavericks, Yosemite non à jour | **C** | pas d'ES2015 complet ; WOFF2 absent : polices du système ; `object-fit` absent |

### 2.4 Safari iOS / iPadOS — et tout navigateur sur iPhone ou iPad (Chrome, Firefox, Edge iOS = moteur WebKit du système)

| iOS / iPadOS | Appareils bloqués à cette version | Palier | Dégradations restantes |
|---|---|---|---|
| **≥ 16.4** | iPhone 8 / X (16.7), XS et suivants | **A** | aucune ; `EXT_color_buffer_float` disponible |
| 16.0 – 16.3 | — (mises à jour disponibles) | **A** | tampon de la nuée en demi-flottant (`half_float`) : identique à l'œil |
| **15.0 – 15.8** | **iPhone 6s, 7, SE (2016), iPad Air 2, mini 4** (15.8 dernier) | **A** — à mesurer [H] | GPU A9 / A10 : le gouverneur (30 images/s) peut basculer en B ; `:focus-visible` et `svh` avant 15.4 |
| 13 – 14 | iPhone 6s non mis à jour, iPad Air 2 (14.x) | **B** 🟡 | pas de WebGL2 → boucle vidéo ; `gap` flex avant 14.5 |
| **12.x** | **iPhone 5s, 6, 6 Plus, iPad Air 1, mini 2/3** (12.5.7 dernier) | **B sans musique** 🟡 | pas de `??` ; `clamp()` ignoré ; `ResizeObserver` absent (gardé) |
| 10.3 – 11 | iPhone 5, 5c, iPad 4 (10.3.4 dernier) | B sans musique 🟡 | + `place-items` approximatif |
| ≤ 10.2 / 9 | iPhone 4s (9.3.6) | **C** | — |

### 2.5 Autres

| Navigateur | Palier | Remarques |
|---|---|---|
| Samsung Internet ≥ 13 (Chromium 83) | **A** 🟡 | 13 : `gap` flex absent ; 14 (Chromium 87) complet |
| Samsung Internet 12 (Chromium 79) | A sans lumière, musique ni Lenis | pas de `??` |
| Android WebView (applications, « ouvrir dans l'app ») | = version du System WebView | Android ≥ 5 se met à jour par le Play Store ; Android 4.4 figé (Chromium 33) → B sans musique |
| Navigateur Android natif 4.x | **C** | — |
| Internet Explorer 11 | **C** | pas d'ES2015, pas de variables CSS, pas de WOFF2 : page brute mais lisible |
| Lecteurs d'écran (VoiceOver, NVDA) | palier du navigateur hôte | vidéo de la nuée `muted` sans piste ; `:focus-visible` dédoublé partout ; bouton « Version allégée » |
| Machine virtuelle, bureau à distance, poste sans pilote graphique, `--disable-gpu`, accélération décochée | **B** | WebGL2 logiciel refusé volontairement (23 000 points en logiciel seraient injouables) |

---

## 3. Les deux machines signalées : Chrome 116 et Safari 13.1

| | Avant le 01/12 | Maintenant (attendu) | Ce que `diagnostic.html` doit afficher |
|---|---|---|---|
| **Safari 13.1** (macOS 10.13) | pas de WebGL2 → `sans-nuee`, **rien à la place** ; barre et voiles mal placés (`inset`), éléments collés (`gap`) | **B** : boucle vidéo, `inset` en longhands, marges de repli, polices servies par le site (plus de CDN) | « WebGL2 : non » · « Palier estimé : B — allégé » · ES2020 : oui · `gap` mesuré : non |
| **Chrome 116** (macOS 10.13 – 10.14) | WebGL2 existe (depuis 56) mais **rendu logiciel** (SwiftShader) ou GPU sur liste noire → contexte refusé par `failIfMajorPerformanceCaveat`, rien à la place | **B** : boucle vidéo ; tout le reste en plein (ES2020, CSS complet sauf `:has()`, `scrollbar-color`) | « WebGL2 : oui » · « WebGL2 accéléré : **non** » · « Carte graphique : SwiftShader » (ou le nom du GPU avec « accéléré : non ») · « Palier estimé : B » |

Si Chrome 116 y rend au contraire « WebGL2 accéléré : oui » et un palier A, la nuée doit voler : l'absence venait alors d'autre
chose (extension, réglage), et le rapport copié le dira. Dans tous les cas, **copier le rapport et le coller dans la conversation**.

---

## 4. Points d'attention relevés par l'inventaire (par ordre d'intérêt)

1. **`:has()` dans `css/reglages.css`** (écrit par Pupitre) — Safari < 15.4, Chrome < 105, Firefox < 121 : la règle est ignorée,
   un `<li>` vide reste dans le menu de la barre quand un bloc du site est masqué. Remède : faire masquer le `<li>` par
   `js/contenu.js` (parent d'un lien `display: none`) ou faire écrire par Pupitre une règle sans `:has()`. 1 h. [C]
2. **`overflow-x: clip` sans repli** (`css/etourneaux.css`, `body`) — Safari < 16, Chrome < 90, Firefox < 81 : si un élément déborde
   horizontalement (aimantation, panneau), la page devient défilable de côté. Remède : `overflow-x: hidden;` juste avant. 5 min. [C]
3. **Musique = ES2020** : sur Safari 12 – 13.0 et iOS 12 (iPhone 5s / 6, encore en circulation), le lecteur disparaît. Les huit `??`
   de `musique.js` se réécrivent en ternaires ; `lumiere.js` (23) n'en vaut pas la peine (WebGL1 + image seule suffit). 1 h,
   puis `syntaxe.sh`. Option, pas une nécessité. [C]
4. **Performance mobile A** : sur iPhone 6s – 8 et Android d'entrée de gamme, la nuée (23 000 points) peut tomber sous 30 images/s ;
   le gouverneur passe alors en B après 3 s. C'est le comportement voulu, mais le **seuil (30) et la densité de la nuée en A sur
   mobile** n'ont jamais été mesurés sur un vrai appareil. [H] → § 6.
5. **iOS 16.0 – 16.3** : `EXT_color_buffer_float` absent, `half_float` présent → tampon de luminance en 16 bits. Le triple repli de
   `nuee.js` le couvre ; l'écart visuel, s'il existe, est à constater sur un iPhone. [H]
6. **WOFF2 seul** (pas de `.woff`) : Safari 9 – 10.0 et IE11 affichent les polices du système. Population = palier C : acceptable. [D]
7. **Firefox < 91** : plages de dates en deux dates. Cosmétique, Firefox 115 ESR et suivants ne sont pas concernés. [D]

Les correctifs du 30/11 sont, eux, bien en place [C] : plus aucun `inset` raccourci, aucune règle mêlant `:hover` et
`:focus-visible`, chaque `svh` doublé de `vh`, `aspect-ratio` sous `@supports`, préfixe `-webkit-appearance`, Lenis et polices
servis par le site, API modernes protégées par un test, `syntaxe.sh` à « ES2020 au plus, rien à signaler ».

---

## 5. Comment le site se règle (pour tester une ligne de la matrice sur n'importe quelle machine)

| Geste | Effet |
|---|---|
| `?lite=1` | palier B imposé, mémorisé (`localStorage` `pb-allege`) ; `?lite=0` oublie |
| bouton « Version allégée » / « Version complète » (pied de page) | même chose, pour le visiteur |
| `?nuee=0` | nuée coupée → boucle vidéo, sans toucher au reste |
| `?reduit=1` | comme `prefers-reduced-motion` : animations coupées, affiche fixe |
| `?tampon=1` | `preserveDrawingBuffer` pour capturer la nuée (outil) |
| `diagnostic.html` | palier estimé, WebGL, syntaxe acceptée, API, CSS, médias, images par seconde — « Copier le rapport » |
| `python3 outils/tests-site.py` | 69 contrôles dans Chrome headless (accueil, agenda, musique, aimantation, allégé, pages, diagnostic, lettre) |
| `sh outils/syntaxe.sh` | syntaxe et niveau de langage (ES2020 au plus) de `js/` et `data/` |
| `python3 outils/inventaire-navigateurs.py` | régénère l'inventaire des motifs de cette matrice (§ 1) |
| `python3 outils/navigateurs-journaux.py access.log` | part de chaque navigateur et palier estimé d'après les journaux du serveur |

---

## 6. Ce qui reste à mesurer [M à produire]

| Machine | Navigateurs | Ce qu'on attend | Comment |
|---|---|---|---|
| Le Mac sous macOS 10.13 du client | Chrome 116, Safari 13.1 | B, boucle vidéo ; § 3 | `diagnostic.html` → copier le rapport ; puis l'accueil, `?lite=0`, le formulaire de la lettre |
| Un Mac récent | Safari 18, Chrome, Firefox | A | `tests-site.py` le couvre pour Chrome ; Safari et Firefox à la main (§ 7.3 du rapport) |
| Un PC Windows 10/11 | Edge, Chrome, Firefox ESR | A | idem ; plus une session en bureau à distance → B attendu |
| Un iPhone récent et un ancien (6s – 8 si possible) | Safari iOS | A, ou B par la cadence | `diagnostic.html` (images par seconde), puis l'accueil 2 minutes : la bascule en B se lit dans le pied de page |
| Un Android d'entrée de gamme | Chrome Android, Samsung Internet | A ou B par la cadence | idem |
| Une machine virtuelle ou un bureau à distance | n'importe lequel | B | « WebGL2 accéléré : non » |
| Le serveur, une fois le site public | tous | répartition réelle des paliers | `navigateurs-journaux.py` sur un mois de journaux (sans identifiant ni cookie) |

Chaque mesure vient remplacer un [D] de cette matrice par un [M], ou corrige le seuil.

---

## 7. Sources

- Inventaire des motifs : `python3 outils/inventaire-navigateurs.py` sur le code du 01/12/2026 ; gardes lues dans `js/main.js`,
  `js/sections.js`, `js/agenda.js`, `js/musique.js`, `js/sync.js`, `js/nuee.js`, `css/site.css`, `css/etourneaux.css`.
- Seuils [D] : tables de compatibilité MDN et caniuse (décembre 2026). Vérifiés en ligne le 01/12 :
  WebGL2 par défaut dans Safari 15 — [WebKit, « New WebKit Features in Safari 15 »](https://webkit.org/blog/11989/new-webkit-features-in-safari-15/) ;
  `EXT_color_buffer_float` : Safari 15, iOS fiable à partir de 16.4 — [MDN](https://developer.mozilla.org/en-US/docs/Web/API/EXT_color_buffer_float),
  [WebKit bug 247240](https://bugs.webkit.org/show_bug.cgi?id=247240) ;
  `formatRangeToParts` : Firefox 91 — [caniuse](https://caniuse.com/mdn-javascript_builtins_intl_datetimeformat_formatrangetoparts),
  [Bugzilla 1653024](https://bugzilla.mozilla.org/show_bug.cgi?id=1653024) ;
  `overflow: clip` : Chrome 90, Firefox 81, Safari 16 — [caniuse](https://caniuse.com/mdn-css_properties_overflow_clip).
- Dernières versions par système : Chrome 109 (Windows 7/8.1), Chrome 116 (macOS 10.13–10.14), Firefox ESR 115 (idem), Safari 13.1
  (10.13), 14.1 (10.14), 15.6 (10.15), 16.6 (11), 17.6 (12) ; iOS 12.5 (iPhone 5s/6), 15.8 (6s/7/SE 2016), 16.7 (8/X).
