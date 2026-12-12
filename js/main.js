/*
 * main.js — amorçage de la nuée et du lecteur de musique → window.__h4
 *
 * Un seul mode de vol (12/11/2026). Une seule boucle : le ticker GSAP (lagSmoothing(0)) avec
 * Lenis dedans, ou requestAnimationFrame si GSAP manque. À chaque image :
 *   horloge du titre en cours (Sync) → sources de la nuée (titre en cours, titre sortant,
 *   programme autonome) et leurs poids → réglages du panneau → nuee.layout + nuee.frame.
 *
 * La nuée est un calque fixe : elle ne défile pas avec la page. Sa place dans la profondeur
 * (devant ou derrière une section) est une affaire de CSS (css/site.css). Le défilement ne
 * donne plus qu'une vitesse lissée (cisaillement léger), l'apparition des blocs [data-revele]
 * (achevée par le temps une fois le bloc dans la fenêtre) et la barre du haut (--barre : 0 en
 * haut de page, 1 dès qu'on a défilé).
 *
 * Musique : la liste est window.PLAYLIST (data/playlist.js). Un seul élément <audio>, dont on
 * change la source (un élément déjà lancé par un geste peut enchaîner les titres sans nouveau
 * geste, y compris dans Safari). Le site commence par le morceau d'ouverture (marqué « ouverture »
 * dans Pupitre, quel que soit son rang ; à défaut le premier). Lecture automatique à l'ouverture ;
 * si le navigateur la refuse, elle part au premier clic ou à la première touche. Quand la musique
 * s'arrête, la nuée glisse en FONDU secondes vers le programme autonome du moteur (déterministe,
 * sans hasard à l'exécution) ; quand on change de titre, l'ancien se fond dans le nouveau en
 * FONDU_TITRE. Un seul lecteur : les boutons Play / Pause et les listes de titres de l'ouverture et
 * de la barre du haut le pilotent tous, et montrent le même état. À chaque chargement de la page
 * (rechargement, changement de langue, retour d'une autre page), la musique repart du morceau
 * d'ouverture, à son début : le dernier titre écouté n'est pas retenu (11/12/2026).
 *
 * Vidéos des blocs visuels (data/visuels.js) : la vidéo d'un bloc part quand la section occupe la
 * moitié de la fenêtre, et s'arrête quand on la quitte. Depuis le 02/12/2026, DEUX COMMANDES DISTINCTES,
 * deux sons qui ne se mêlent jamais : le lecteur de la barre du haut (et de l'ouverture) ne commande
 * que la musique ; chaque bloc vidéo a ses propres pictogrammes, lecture / pause et son / muet. Sur une
 * vidéo qui a du son (son: true), la musique se tait toujours : elle s'efface en FONDU_VIDEO et reprend
 * où elle en était quand on quitte la section, si le visiteur ne l'avait pas arrêtée. La vidéo part
 * avec son son si le navigateur l'accepte, si la musique jouait et si le visiteur n'a pas coupé le son
 * d'une vidéo ; sinon elle part muette, et son pictogramme de son le montre : un appui le rend. Demander
 * la musique pendant une vidéo (bouton de la barre) la ramène et coupe le son de la vidéo : la dernière
 * demande l'emporte. UN GESTE VAUT POUR TOUS LES SONS (12/12/2026) : Safari et les navigateurs des téléphones
 * n'accordent le son que lecteur par lecteur, à un lecteur lancé ou chargé pendant un geste du visiteur. Le
 * clic sur « Click to start », sur Play ou n'importe où ouvre donc aussi le son de chaque vidéo de la page
 * (ouvrirSons) : qui a lancé la musique en haut entend les vidéos en y arrivant, sans nouveau geste ; et la
 * vidéo qu'on regarde au moment du geste prend son son tout de suite (sonAuxVideosVues). Demander la musique
 * (Play, choix d'un titre) remet aussi le son des vidéos à sa règle de départ : il suit la musique.
 * Un bloc de plusieurs vidéos est une galerie : deux flèches sur les côtés, des points
 * en bas au centre, un cartel (titre, lien, crédit) en bas à droite ; une seule vidéo est chargée à la
 * fois. Une vidéo YouTube ne se charge qu'à la demande du visiteur ; la musique se tait alors.
 *
 * Images animées des blocs visuels : une scène par section [data-animation], créée par le registre
 * des modules (js/animations.js), mesurée et rendue ici. Aujourd'hui un module : « lumiere » (les
 * découpes, js/lumiere.js).
 *
 * Bouton Scroll : fixe, en bas au centre. Il mène de section en section (les blocs masqués ne sont
 * plus dans la page), et s'efface sur la dernière. C'est le seul défilement que la page fait d'elle-même
 * avec les liens du menu : l'aimantation des sections (un alignement automatique à l'arrêt du
 * défilement) a été retirée le 02/12/2026, à la demande du client : la page ne bouge jamais seule.
 *
 * API de test (window.__h4) : geler(t), degeler(), figure(nom), titre(i), ecouter(), etat(),
 * relayout() ; paramètres d'adresse : figure, hud, t, nolenis, reduit, panneau, muet, debug
 * (mise au point : panneau de la nuée, touche P, liens du pied de page ; « panneau » ne vaut qu'avec lui).
 *
 * Chaque module est optionnel : sans Nuee la page reste lisible, sans Sync ou sans Musique la
 * nuée vole en mode autonome, sans Reglages les valeurs par défaut s'appliquent. Le drapeau
 * d'amorçage n'est posé qu'à la toute fin (filet js-timeout de index.html).
 */
(function () {
  'use strict';

  const racineDoc = document.documentElement;
  const P = window.H4Parametres || null;
  const RG = window.Reglages || null;
  const S = window.Sync || null;
  const M = window.Musique || null;
  const N = window.Nuee || null;
  const C = window.SiteContenu || null;

  const url = new URLSearchParams(location.search);
  const REDUIT = url.get('reduit') === '1' || matchMedia('(prefers-reduced-motion: reduce)').matches;
  const TACTILE = matchMedia('(hover: none), (pointer: coarse)').matches;
  const ETROIT = matchMedia('(max-width: 720px)');           // téléphone : la barre du haut est là d'emblée (css/site.css)
  const SANS_LENIS = url.get('nolenis') === '1';
  const NUEE_OFF = url.get('nuee') === '0';                   // pas de nuée, comme sur une machine sans WebGL2 (essais)
  // Mode de mise au point : adresse chargée avec ?debug (ou ?debug=1) ou #debug. index.html le décide (window.__debug)
  // et ne charge js/reglages.js que dans ce mode ; hors de lui, ni le panneau de la nuée, ni la touche P, ni les
  // liens du pied de page (pause de l'animation, réglages de la nuée, version allégée) n'existent.
  const DEBUG = window.__debug === true;
  // Mode allégé (palier B du site) : demandé par ?lite=1 ou par la préférence « Version allégée » du
  // pied de page (localStorage), imposé quand la nuée est indisponible, ou décidé en cours de route
  // par le gouverneur d'images par seconde (passerEnAllege). ?lite=0 oublie la préférence.
  const CLE_ALLEGE = 'pb-allege';
  const local = {
    lire(k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
    ecrire(k, v) { try { if (v === null) window.localStorage.removeItem(k); else window.localStorage.setItem(k, v); } catch (e) { /* stockage indisponible */ } },
  };
  if (url.get('lite') === '0') local.ecrire(CLE_ALLEGE, null);
  let ALLEGE = url.get('lite') === '1' || local.lire(CLE_ALLEGE) === '1' || NUEE_OFF;
  let raisonAllege = NUEE_OFF ? 'nuée coupée (?nuee=0)' : (ALLEGE ? 'demandé' : '');
  racineDoc.classList.add(TACTILE ? 'is-touch' : 'is-pointer');
  if (REDUIT) racineDoc.classList.add('reduit');

  const IMAGE = { l: 1920, h: 1080 };       // repère de la nuée (les figures sont dessinées en 16:9)
  const CLE_REGLAGES = 'pb-nuee-reglages-v1';
  const CLE_MUSIQUE = 'pb-musique';         // sessionStorage : '0' si le visiteur a mis la musique en pause
  const CLE_REPRISE = 'pb-musique-reprise'; // ancienne clé (titre et position à la sortie de la page) : plus lue, effacée au chargement
  const CLE_VOLUME_MUSIQUE = 'pb-volume-musique';   // localStorage : niveau de la musique choisi par le visiteur (0 à 1)
  const CLE_VOLUME_VIDEO = 'pb-volume-video';       // localStorage : niveau du son des vidéos (un seul pour tous les blocs)
  const FONDU = 2.5;                        // s : musique ↔ programme autonome
  const FONDU_TITRE = 2;                    // s : ancien titre → nouveau
  const FONDU_VIDEO = 1.5;                  // s : musique ↔ son de la vidéo d'un bloc visuel
  const IPS_MIN = 30;                       // images par seconde : en dessous trois secondes de suite, le site passe en mode allégé
  const FIGURES = ['auto', 'traine', 'masse', 'voile', 'fil'];
  const PLAYLIST = Array.isArray(window.PLAYLIST) ? window.PLAYLIST : [];

  /* ---------- outils ---------- */
  const avertis = new Set();
  function avertir(ctx, err) {
    if (avertis.has(ctx)) return;
    avertis.add(ctx);
    console.warn('[nuée] ' + ctx, err === undefined ? '' : err);
  }
  function sur(ctx, fn, defaut) {
    try { return fn(); } catch (e) { avertir(ctx, e); return defaut; }
  }
  const clamp01 = (x) => (x < 0 ? 0 : x > 1 ? 1 : x);
  const lisse = (x) => { x = clamp01(x); return x * x * (3 - 2 * x); };
  // Anacrouse puis résolution longue (grammaire de mouvement du site)
  function anac(t) {
    t = clamp01(t);
    const a = 0.10 * (1 - Math.cos(Math.min(t, 1 / 3) * 1.5 * Math.PI));
    const u = clamp01((t - 1 / 3) * 1.5);
    const b = 0.10 + 0.90 * (1 - Math.pow(1 - u, 1.6));
    return a + (b - a) * lisse((t - 0.18) / 0.60);
  }
  function estSaisie(cible) {
    if (!cible || !cible.tagName) return false;
    const t = cible.tagName;
    if (t === 'TEXTAREA' || t === 'SELECT' || cible.isContentEditable) return true;
    return t === 'INPUT' && !/^(range|checkbox|radio|button|submit|reset)$/i.test(cible.type || '');
  }
  const $ = (s) => document.querySelector(s);
  const $$ = (s) => Array.from(document.querySelectorAll(s));
  const memoire = {
    lire(k) { try { return window.sessionStorage.getItem(k); } catch (e) { return null; } },
    ecrire(k, v) { try { if (v === null) window.sessionStorage.removeItem(k); else window.sessionStorage.setItem(k, v); } catch (e) { /* stockage indisponible */ } },
  };
  const texte = (champ) => (C ? C.choisir(champ) : (typeof champ === 'string' ? champ : (champ && champ.fr) || ''));
  const enHtml = (s) => (C ? C.html(s) : String(s));
  const brut = (s) => (C ? C.brut(s) : String(s));
  const t = (cle, repli) => (C && C.t(cle)) || repli;
  const economieDonnees = () => !!(navigator.connection && navigator.connection.saveData);

  /* ---------- éléments ---------- */
  const canvas = $('[data-nuee]');
  const hero = $('[data-ouverture]');
  const hint = $('[data-hint]');
  const hud = $('[data-hud]');
  const audio = $('[data-audio]');
  const boutonsEcouter = $$('[data-ecouter]');
  const listesTitres = $$('[data-titres]');
  const titresCourants = $$('[data-titre-courant]');
  // listes de titres : un bouton et son volet par lecteur (ouverture, barre du haut)
  const playlists = $$('[data-lecteur]').map((boite) => ({
    boite, bouton: boite.querySelector('[data-playlist]'), volet: boite.querySelector('[data-playlist-volet]'), barre: boite.classList.contains('mini'),
  })).filter((p) => p.bouton && p.volet);
  // Liens de mise au point du pied de page : construits ici, en mode debug seulement (rien dans le HTML).
  if (DEBUG) {
    const boite = $('.pied__credit');
    if (boite) {
      const p = document.createElement('p');
      p.className = 'pied__outils';
      p.innerHTML =
        '<button type="button" class="pied__outil" data-pause-animation aria-pressed="false" data-t="pied.pause"></button>' +
        '<button type="button" class="pied__outil" data-ouvrir-reglages aria-expanded="false" aria-controls="reglages" aria-keyshortcuts="P" data-t="pied.reglages"></button>' +
        '<button type="button" class="pied__outil" data-allege aria-pressed="false" data-t="pied.allege"></button>';
      const libelles = [['pied.pause', 'Pause de l\'animation'], ['pied.reglages', 'Réglages de la nuée'], ['pied.allege', 'Version allégée']];
      Array.from(p.children).forEach((b, k) => { b.textContent = brut(t(libelles[k][0], libelles[k][1])); });
      boite.appendChild(p);
    }
  }
  const boutonsReglages = $$('[data-ouvrir-reglages]');
  const boutonsPause = $$('[data-pause-animation]');

  /* ---------- réglages (panneau, ou valeurs par défaut s'il manque) ---------- */
  const forces = {};
  if (FIGURES.indexOf(url.get('figure')) >= 0) forces.figure = url.get('figure');
  if (url.get('hud') === '1') forces.hud = true;
  const secours = {
    valeurs: P ? P.defauts() : null,
    globaux: Object.assign({ figure: 'auto', hud: false, animation: true }, P ? P.GLOBAUX : {}, forces),
  };
  let panneau = null;
  const G = () => (panneau ? panneau.globaux : secours.globaux);
  const V = () => (panneau ? panneau.valeurs : secours.valeurs);
  function definirGlobal(id, v, o) {
    if (panneau) return panneau.definirGlobal(id, v, o);
    const ancien = secours.globaux[id];
    secours.globaux[id] = v;
    if (ancien !== v) surGlobal(id, v);
    return true;
  }

  /* ---------- état ---------- */
  let lenis = null, nuee = null, nueeEnPanne = false;
  let gel = null;                  // { t, mur, auto } : horloges figées (tests, ?t=)
  let mur = 0, dernier = performance.now(), sale = true;
  let vLisse = 0, yPrec = null, dprVu = window.devicePixelRatio || 1;
  let nImages = 0, tIps = performance.now(), ips = 0, tHud = 0, opaciteVue = -1, canvasVisible = null, sansNueeVu = null, hintVu = null, barreVue = -1;
  let lentes = 0;                  // secondes de suite sous IPS_MIN (gouverneur)
  const tDebut = performance.now();
  const L = { vw: innerWidth, vh: innerHeight, cw: innerWidth, ch: innerHeight, dpr: 1, rect: { x: 0, y: 0, w: innerWidth, h: innerHeight } };
  const dern = { v: 0, params: null, opacite: 0, sources: [], barre: 0 };

  if (DEBUG && RG && P) {
    panneau = sur('Reglages.creer', () => RG.creer({
      parametres: P, cle: CLE_REGLAGES, forces,
      sousTitre: 'Nuée · un seul mode de vol · touche P',
      surGlobal: (id, v) => surGlobal(id, v),
      surValeur: () => { sale = true; },
      surAction: (nom) => { if (nom === 'ecouter') basculerEcoute(); },
      surOuverture: (ouvert) => surOuverture(ouvert),
    }), null);
  }

  /* ---------- la nuée ---------- */
  const appareil = (P && P.APPAREILS && P.APPAREILS[TACTILE ? 'tactile' : 'ordinateur']) || { maxPoints: 60000, dprMax: 1.5 };
  if (N && P && canvas && !NUEE_OFF && typeof N.create === 'function') {
    // conserverTampon (?tampon=1) : le canvas garde son image, pour la capturer (outils/nuee-boucle.py)
    nuee = sur('Nuee.create', () => N.create(canvas, { maxPoints: appareil.maxPoints, dprMax: appareil.dprMax, tactile: TACTILE, conserverTampon: url.get('tampon') === '1' }), null) || null;
  }
  const nueeOk = () => !!nuee && !nueeEnPanne && nuee.ok !== false;
  // Sans nuée (WebGL2 absent ou refusé, moteur absent, ?nuee=0) : le site est allégé, et la vidéo
  // de l'ouverture (une boucle du vol, rendue une fois par le moteur) tient la place de la nuée.
  if (!nueeOk() && !ALLEGE) { ALLEGE = true; raisonAllege = nuee ? 'WebGL2 indisponible' : 'moteur de la nuée indisponible'; }
  racineDoc.classList.toggle('allege', ALLEGE);
  if (!nueeOk()) racineDoc.classList.add('sans-nuee');
  const nueeVideo = $('[data-nuee-video]');
  function demarrerNueeVideo() {
    if (!nueeVideo || nueeOk()) return;
    nueeVideo.hidden = false;
    if (REDUIT || G().animation === false) return;           // l'affiche seule
    nueeVideo.preload = 'auto';
    sur('vidéo de la nuée', () => { const p = nueeVideo.play(); if (p && p.catch) p.catch(() => {}); });
  }

  /* ---------- musique : titres, lecteur, pistes pré-analysées ---------- */
  const titres = PLAYLIST.map((d, i) => ({ d, i, piste: null, charge: false }));
  let courant = 0;                 // indice du titre en cours
  let lecteur = null;              // horloge du titre en cours (Sync.lecteur)
  let ecoute = false;              // le visiteur veut la musique (ou la lecture automatique est en cours)
  let attenteGeste = false;        // lecture automatique refusée : elle partira au premier geste
  let m = 0;                       // 0 : programme autonome, 1 : musique (glisse en FONDU)
  let sortant = null;              // { piste, t, x } : titre qu'on quitte, x de 1 à 0 en FONDU_TITRE
  let attenteLecture = 0;
  let enRelais = false;            // la musique s'est tue pour une vidéo : elle reprendra quand on quittera sa section
  let duck = 0;                    // 0 : musique à son volume, 1 : effacée devant une vidéo (glisse en FONDU_VIDEO)
  let attenteVue = null;           // dernier état « on attend que le son sorte » montré par les boutons
  let prefSonVideo = null;         // son des vidéos : null tant que le visiteur n'a rien demandé (il suit alors la musique), puis son choix
  const horloge = { t: 0, source: 'virtuelle', enLecture: false };
  // Certains appareils ne laissent pas régler le volume d'un média (iPhone, iPad) : pas de fondu possible,
  // les relais entre musique et vidéo se font alors net, sans chevauchement.
  let volumeFixe = false;
  if (audio) sur('réglage du volume', () => { const v0 = audio.volume; audio.volume = 0.5; volumeFixe = Math.abs(audio.volume - 0.5) > 0.01; audio.volume = v0; });
  // Niveaux choisis par le visiteur (réglettes : une pour la musique, dans la barre du haut ; une pour les vidéos,
  // dans les commandes de chaque bloc vidéo, la même valeur pour tous). Ce sont des niveaux MAÎTRES : ils
  // multiplient les volumes que les fondus et les relais calculent, sans rien changer à cette logique. Là où le
  // volume ne se règle pas par script (volumeFixe), il n'y a pas de réglette : ce sont les touches de l'appareil.
  // Sans choix du visiteur, la musique et les vidéos partent à 40 % (retour de qualification du 03/12/2026).
  const NIVEAU_DEFAUT = 0.4;
  const lireNiveau = (cle) => { const x = parseFloat(local.lire(cle)); return isFinite(x) ? clamp01(x) : NIVEAU_DEFAUT; };
  let niveauMusique = volumeFixe ? 1 : lireNiveau(CLE_VOLUME_MUSIQUE);
  let niveauVideo = volumeFixe ? 1 : lireNiveau(CLE_VOLUME_VIDEO);
  // La musique n'est jamais mise à zéro par sa réglette : l'horloge (js/sync.js) remettrait à 1 un volume nul au
  // moment de lui rendre le son. Réglette à zéro : un millième, inaudible.
  const PLANCHER = 0.001;
  const volMusique = () => Math.max(0, Math.min(1, Math.max(PLANCHER, niveauMusique) * (1 - lisse(duck))));
  const volVideo = (S) => Math.max(0, Math.min(1, niveauVideo * lisse(S.x)));

  function chargerPiste(T) {
    if (!T || T.charge || !T.d.piste || !M || typeof M.chargerPiste !== 'function') return;
    T.charge = true;
    sur('Musique.chargerPiste', () => {
      Promise.resolve(M.chargerPiste(T.d.piste)).then(
        (p) => { T.piste = p || null; if (p && !p.titre) p.titre = brut(texte(T.d.titre)); sale = true; },
        (e) => avertir('piste pré-analysée indisponible (' + T.d.id + ')', e)
      );
    });
  }
  // Horloge de secours (Sync absent) : le temps du média quand il joue, figé sinon.
  function lecteurSecours(media) {
    const joue = () => !!media && !media.paused && !media.ended && media.readyState >= 2;
    return {
      get source() { return joue() ? 'media' : 'virtuelle'; },
      get enLecture() { return joue(); },
      temps() { return media ? media.currentTime || 0 : 0; },
      ecouter() {
        if (!media) return Promise.resolve('virtuelle');
        media.muted = false;
        let p;
        try { p = media.play(); } catch (e) { p = Promise.reject(e); }
        return Promise.resolve(p).then(() => 'media', () => 'virtuelle');
      },
      pause() { if (media) media.pause(); },
      aller(x) { if (media) { try { media.currentTime = x; } catch (e) { /* pas encore de métadonnées */ } } },
      detruire() {},
    };
  }
  // Un lecteur neuf par titre, arrêté au début : rien n'est téléchargé avant la lecture.
  function installerTitre(i) {
    const T = titres[i];
    if (!T || !audio) return;
    if (lecteur && typeof lecteur.detruire === 'function') sur('lecteur.detruire', () => lecteur.detruire());
    const src = T.d.src;
    if (audio.getAttribute('src') !== src) {
      audio.pause();
      // le morceau se met en mémoire tout de suite sur ordinateur : au premier geste, le son part sans attendre ;
      // sur tactile ou en économie de données, rien n'est téléchargé avant la lecture
      audio.preload = (TACTILE || economieDonnees()) ? 'none' : 'auto';
      audio.setAttribute('src', src);
      sur('audio.load', () => audio.load());
    }
    audio.loop = false;
    let l = null;
    if (S && typeof S.lecteur === 'function') l = sur('Sync.lecteur', () => S.lecteur({ media: audio, boucle: null, debut: 0 }), null);
    if (!l || typeof l.temps !== 'function') { if (S) avertir('Sync.lecteur indisponible : horloge de secours'); l = lecteurSecours(audio); }
    lecteur = l;
    sur('lecteur.pause', () => l.pause());         // l'horloge attend au début du titre
    sur('lecteur.aller', () => l.aller(0));
    courant = i;
    chargerPiste(T);
    majLecteur();
  }

  // Lancer la lecture du titre en cours. À appeler dans un geste, sauf pour la tentative de
  // lecture automatique (auto), qui arme le premier geste si le navigateur la refuse.
  function lire(auto) {
    const l = lecteur;
    if (!l) return;
    ecoute = true;
    attenteLecture = 0;
    majLecteur();
    // une vidéo qui a du son tient l'écran : la musique est voulue, mais elle attend qu'on quitte la vidéo
    if (couvrante()) { enRelais = true; return; }
    Promise.resolve(sur('lecteur.ecouter', () => l.ecouter(), 'virtuelle')).then((r) => {
      if (lecteur !== l || !ecoute || r !== 'virtuelle') return;
      // lecture refusée : l'horloge revient au début du titre et attend ; le prochain geste retentera
      ecoute = false;
      sur('lecteur.pause', () => l.pause());
      if (auto) armerGeste();
      majLecteur();
    }, () => {});
  }
  function arreter() {
    ecoute = false;
    enRelais = false;
    if (lecteur) sur('lecteur.pause', () => lecteur.pause());
    majLecteur();
  }
  // Bouton Play / Pause : un geste du visiteur, qui ne commande que la MUSIQUE. Son choix est mémorisé
  // pour la session. Sur une vidéo qui a du son, la musique est couverte : la demander la ramène, et
  // c'est la vidéo qui se tait (la dernière demande l'emporte, jamais deux sons ensemble).
  function basculerEcoute() {
    desarmerGeste();
    const S = couvrante();
    if (S) {
      S.musiqueVoulue = true;
      if (S.youtube) { retirerYouTube(S); S.relaisYt = false; } else sonVideo(S, false);
      enRelais = false;
      prefSonVideo = null;
      lire(false);
      memoire.ecrire(CLE_MUSIQUE, null);
      return;
    }
    if (ecoute) { arreter(); memoire.ecrire(CLE_MUSIQUE, '0'); }
    // lancer la musique, c'est demander tous les sons de la page : celui des vidéos suit de nouveau la musique,
    // même si le visiteur avait coupé le son d'une vidéo plus tôt
    else { prefSonVideo = null; lire(false); memoire.ecrire(CLE_MUSIQUE, null); }
  }
  // Changer de titre : l'ancien continue de conduire la nuée le temps du fondu (son horloge est
  // prolongée image par image), le nouveau part du début.
  function changerTitre(i, o) {
    o = o || {};
    if (!titres[i]) return;
    desarmerGeste();
    if (!o.auto && o.jouer !== false) prefSonVideo = null;     // un titre choisi par le visiteur : comme Play, tous les sons
    if (i === courant) { if (!ecoute) { lire(false); memoire.ecrire(CLE_MUSIQUE, null); } return; }
    const A = titres[courant];
    if (A && A.piste && m > 0.01) sortant = { piste: A.piste, t: horloge.t, x: 1 };
    const jouer = o.jouer !== false;
    installerTitre(i);
    if (jouer) { lire(false); if (!o.auto) memoire.ecrire(CLE_MUSIQUE, null); }
    fermerPlaylist();
  }
  if (audio) {
    audio.addEventListener('ended', () => {        // fin d'un titre : le suivant, en boucle sur la liste
      if (!ecoute || !titres.length) return;
      changerTitre((courant + 1) % titres.length, { auto: true });
    });
  }

  // Premier geste : la lecture automatique refusée part au premier geste qui compte pour le
  // navigateur : clic, appui (souris, barre de défilement), fin d'un tap, touche. Le défilement à la
  // molette ou au doigt n'en est pas un. Un geste qui n'a pas suffi (un appui au doigt, par
  // exemple) réarme l'attente : le suivant retentera. Les commandes du lecteur et le panneau
  // s'occupent d'elles-mêmes. Tant qu'on attend, une invitation discrète le dit, jusqu'au premier
  // défilement ou au premier geste.
  const TOUCHES_MUETTES = ['Tab', 'Shift', 'Control', 'Alt', 'Meta', 'Escape', 'CapsLock'];
  const GESTES = ['pointerdown', 'mousedown', 'pointerup', 'click', 'keydown', 'touchend'];
  const invites = $$('[data-invite]');
  // « Click to start » (03/12/2026) : quand le navigateur refuse la lecture automatique, l'invitation tient le
  // milieu de l'écran tant qu'aucun geste n'a été fait. Elle paraît sur l'ouverture, et de nouveau devant une vidéo
  // qui a du son (elle joue muette tant que le visiteur n'a rien touché : un navigateur ne rend pas le son sans geste).
  let inviteVue = false;
  let inviteZone = true;
  function majInvite() {
    const voir = attenteGeste && inviteZone && !gel;
    for (const n of invites) n.hidden = !voir;
    racineDoc.classList.toggle('invite-visible', voir);
  }
  function surGeste(e) {
    if (!attenteGeste) return;
    if (e.type === 'keydown' && (TOUCHES_MUETTES.indexOf(e.key) >= 0 || estSaisie(e.target))) return;
    if ((e.type === 'pointerdown' || e.type === 'mousedown' || e.type === 'pointerup') && e.button !== 0) return;
    // au doigt ou au stylet, l'appui ne vaut pas geste pour le navigateur (il refuserait le son, et le bouton
    // dirait « lecture » un instant pour rien) : c'est la fin du tap qui compte (pointerup, touchend, click)
    if (e.type === 'pointerdown' && e.pointerType && e.pointerType !== 'mouse') return;
    const c = e.target && e.target.closest ? e.target : null;
    if (c && (c.closest('[data-lecteur]') || c.closest('.reglages'))) return;
    inviteVue = true;
    desarmerGeste();
    lire(true);
  }
  function armerGeste() {
    if (attenteGeste) return;
    attenteGeste = true;
    for (const ev of GESTES) document.addEventListener(ev, surGeste, true);
    majInvite();
  }
  function desarmerGeste() {
    if (!attenteGeste) return;
    attenteGeste = false;
    for (const ev of GESTES) document.removeEventListener(ev, surGeste, true);
    majInvite();
  }

  /* ---------- lecteur : boutons, liste des titres (ouverture et barre du haut) ---------- */
  function construireTitres() {
    for (const ul of listesTitres) {
      ul.textContent = '';
      for (const T of titres) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'titre';
        b.setAttribute('data-titre', String(T.i));
        const mention = texte(T.d.mention);
        b.innerHTML = '<span class="titre__nom">' + enHtml(texte(T.d.titre)) + '</span>' +
          (mention ? '<span class="titre__mention">' + enHtml(mention) + '</span>' : '');
        b.addEventListener('click', () => changerTitre(T.i));
        const li = document.createElement('li');
        li.appendChild(b);
        ul.appendChild(li);
      }
    }
  }
  // Les boutons disent ce qu'on ENTEND, pas ce qu'on a demandé : « lecture » quand la musique sort (ou va
  // sortir : le morceau se charge, marque est-en-attente), « arrêt » sinon, y compris quand elle est
  // couverte par une vidéo (un appui la ramène alors).
  function majLecteur() {
    const audible = ecoute && !couvrante();
    const lib = audible ? t('lecteur.pause', 'Pause') : t('lecteur.play', 'Play');
    const attend = audible && !(horloge.enLecture && horloge.source !== 'virtuelle');
    attenteVue = attend;
    for (const b of boutonsEcouter) {
      b.setAttribute('data-etat', audible ? 'lecture' : 'arret');
      b.setAttribute('aria-label', lib);
      b.setAttribute('aria-pressed', audible ? 'true' : 'false');
      b.classList.toggle('est-en-attente', attend);
      const s = b.querySelector('[data-ecouter-libelle]');
      if (s && s.textContent !== lib) s.textContent = lib;
    }
    const T = titres[courant];
    for (const ul of listesTitres) {
      for (const b of ul.querySelectorAll('[data-titre]')) {
        const on = Number(b.getAttribute('data-titre')) === courant;
        b.classList.toggle('est-courant', on);
        if (on) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current');
      }
    }
    if (T) for (const n of titresCourants) { const h = enHtml(texte(T.d.titre)); if (n.innerHTML !== h) n.innerHTML = h; }
    racineDoc.classList.toggle('musique-en-cours', audible);
    racineDoc.classList.toggle('musique-couverte', ecoute && !audible);
  }
  // Liste des titres : un volet par lecteur, un seul ouvert à la fois.
  function ouvrirPlaylist(p, ouvrir) {
    if (ouvrir) for (const q of playlists) if (q !== p) ouvrirPlaylist(q, false);
    p.volet.hidden = !ouvrir;
    p.bouton.setAttribute('aria-expanded', ouvrir ? 'true' : 'false');
  }
  function fermerPlaylist() { for (const p of playlists) if (!p.volet.hidden) ouvrirPlaylist(p, false); }
  const playlistOuverte = () => playlists.find((p) => !p.volet.hidden) || null;
  for (const b of boutonsEcouter) b.addEventListener('click', basculerEcoute);
  for (const p of playlists) p.bouton.addEventListener('click', () => ouvrirPlaylist(p, p.volet.hidden));
  if (playlists.length) {
    document.addEventListener('click', (e) => {
      const p = playlistOuverte();
      if (!p) return;
      const c = e.target && e.target.closest ? e.target : null;
      if (!c || !p.boite.contains(c)) fermerPlaylist();
    });
  }

  /* ---------- réglettes de volume : musique (barre du haut), vidéos (commandes de chaque bloc vidéo) ---------- */
  // Construites ici, et seulement là où le volume se règle par script (pas sur iPhone ni iPad : volumeFixe).
  const reglettesVideo = [];
  let regletteMusique = null;
  function montrerNiveau(n, x) {
    const v = String(Math.round(clamp01(x) * 100));
    if (n.value !== v) n.value = v;
    n.style.setProperty('--niveau', v + '%');
    n.setAttribute('aria-valuetext', v + ' %');
  }
  function creerReglette(classe, cle, repli, x, surChoix) {
    const n = document.createElement('input');
    n.type = 'range';
    n.min = '0'; n.max = '100'; n.step = '1';
    n.className = 'volume ' + classe;
    const lib = brut(t(cle, repli));
    n.setAttribute('aria-label', lib);
    n.title = lib;
    montrerNiveau(n, x);
    n.addEventListener('input', () => surChoix(clamp01(Number(n.value) / 100)));
    return n;
  }
  // Le visiteur règle un niveau : il vaut tout de suite (le fondu en cours continue, à ce niveau), et il est mémorisé.
  function reglerNiveauMusique(x) {
    niveauMusique = x;
    local.ecrire(CLE_VOLUME_MUSIQUE, String(Math.round(x * 100) / 100));
    if (regletteMusique) montrerNiveau(regletteMusique, x);
    if (audio && !volumeFixe) audio.volume = volMusique();
  }
  function reglerNiveauVideo(x) {
    niveauVideo = x;
    local.ecrire(CLE_VOLUME_VIDEO, String(Math.round(x * 100) / 100));
    for (const n of reglettesVideo) montrerNiveau(n, x);
    for (const S of scenes) if (S.v && S.son && !volumeFixe) S.v.volume = volVideo(S);
  }
  if (!volumeFixe && audio) {
    const barre = playlists.find((p) => p.barre);
    if (barre) {
      regletteMusique = creerReglette('mini__volume', 'lecteur.volume', 'Volume de la musique', niveauMusique, reglerNiveauMusique);
      regletteMusique.setAttribute('data-volume-musique', '');
      barre.boite.insertBefore(regletteMusique, barre.volet);
      barre.boite.classList.add('a-volume');
      racineDoc.classList.add('a-volume-barre');           // css/site.css resserre un peu la barre là où la place manque
    }
  }

  /* ---------- vidéos des blocs visuels : lecture, commandes propres, partage du son avec la musique ---------- */
  // Une scène par bloc vidéo (js/sections.js les recense : SiteSections.videos). Dans une scène :
  // liste : les vidéos du bloc ; i : celle qui est chargée ; v : l'élément <video> (un seul par bloc) ;
  // cadre : la boîte qui porte le média et ses commandes ; x : part de la vidéo dans le son et dans la
  // conduite de la nuée (0 → 1 en FONDU_VIDEO, quand elle joue vraiment) ; sonore : la vidéo chargée a du
  // son ; son : elle le donne en ce moment (elle n'est pas muette) ; musiqueVoulue : sur cette vidéo, le
  // visiteur a redemandé la musique (la vidéo reste muette tant qu'on est là) ; pauseVoulue : il a mis la
  // vidéo en pause ; youtube : la vidéo chargée est un lecteur YouTube ; relaisYt : il l'a chargé (la musique
  // se tait jusqu'à ce qu'on quitte la section).
  const SV = (window.SiteSections && window.SiteSections.videos) || {};
  const scenes = Object.keys(SV).map((id) => {
    const d = SV[id], el = d.section;
    const v = el.querySelector('video[data-video-bloc]');
    const q = (sel) => el.querySelector(sel);
    return {
      el, v, cadre: q('.visuel__scene') || el, liste: d.elements, i: 0, outils: d, piste: null, pistes: {}, haut: 0, h: 0, actif: false, x: 0, vue: 0,
      sonore: !!(d.elements[0] && d.elements[0].son && d.elements[0].type !== 'youtube'), son: false, tSon: 0, musiqueVoulue: false, pauseVoulue: false, relaisYt: false,
      youtube: !!(d.elements[0] && d.elements[0].type === 'youtube'), boiteYt: v ? null : q('.visuel__yt'),
      cmd: {
        lecture: q('button[data-video-lecture]'), son: q('button[data-video-son]'), precedente: q('button[data-video-precedente]'), suivante: q('button[data-video-suivante]'),
        points: Array.from(el.querySelectorAll('[data-video-point]')), cartel: q('[data-video-cartel]'), boite: q('[data-video-commandes]'), volume: null,
      },
    };
  });
  let scene = null;                // la scène qui a la main : celle qu'on regarde, ou celle qu'on vient de quitter tant que son fondu dure
  // La scène devant laquelle la musique se tait : une vidéo qui a du son (ou un lecteur YouTube chargé) tient
  // la moitié de l'écran, et le visiteur n'y a pas redemandé la musique.
  function couvrante() {
    for (const S of scenes) if (S.actif && !S.musiqueVoulue && ((S.sonore && !S.youtube) || S.relaisYt)) return S;
    return null;
  }
  // La vidéo doit-elle partir avec son son ? Tant que le visiteur n'a pas touché au son d'une vidéo, elle
  // suit la musique : qui écoute la musique entend la vidéo, qui l'a coupée garde le silence.
  const veutSon = (S) => S.sonore && !S.youtube && !S.musiqueVoulue && (prefSonVideo === null ? ecoute : prefSonVideo);
  function chargerPisteVideo(S) {
    const adresse = S.sonore && S.liste[S.i] ? S.liste[S.i].piste : null;
    S.piste = adresse ? (S.pistes[adresse] || null) : null;
    if (!adresse || S.pistes[adresse] !== undefined || !M || typeof M.chargerPiste !== 'function') return;
    S.pistes[adresse] = null;
    sur('Musique.chargerPiste (vidéo)', () => {
      Promise.resolve(M.chargerPiste(adresse)).then(
        (p) => { S.pistes[adresse] = p || null; if (S.liste[S.i] && S.liste[S.i].piste === adresse) S.piste = p || null; },
        (e) => avertir('piste de la vidéo indisponible', e));
    });
  }
  function jouerVideo(S) {
    let p;
    try { p = S.v.play(); } catch (e) { p = Promise.reject(e); }
    return Promise.resolve(p);
  }
  // Donner ou retirer le son de la vidéo. Refusé par le navigateur hors d'un geste : elle joue muette, et
  // son pictogramme le montre (un appui, qui est un geste, le rendra).
  function sonVideo(S, oui) {
    const v = S.v;
    if (!v) return;
    if (!oui) { v.muted = true; S.son = false; majCommandes(S); return; }
    v.muted = false;
    v.volume = volumeFixe ? 1 : Math.max(PLANCHER, volVideo(S));
    S.son = true;
    S.tSon = performance.now();
    if (S.pauseVoulue || !S.actif) { majCommandes(S); return; }       // en pause, ou hors champ : le son est prêt pour la reprise
    jouerVideo(S).then(() => majCommandes(S), () => {
      if (!S.son) return;
      v.muted = true; S.son = false;                                    // son refusé : muette, et l'image repart
      jouerVideo(S).then(() => {}, () => {});
      majCommandes(S);
    });
    majCommandes(S);
  }
  function reprendreMusique() {
    if (!ecoute || !lecteur) return;
    if (audio && !volumeFixe) audio.volume = Math.max(PLANCHER, volMusique());
    const l = lecteur;
    Promise.resolve(sur('lecteur.ecouter', () => l.ecouter(), 'virtuelle')).then((r) => {
      if (lecteur !== l || !ecoute || r !== 'virtuelle') return;
      ecoute = false;                                // reprise refusée : le bouton revient à Play, le prochain geste relancera
      sur('lecteur.pause', () => l.pause());
      armerGeste();
      majLecteur();
    }, () => {});
  }
  // Lance la vidéo chargée : avec son son si c'est voulu (veutSon), muette sinon.
  function lancerVideo(S) {
    if (!S.v || S.youtube) return;
    if (veutSon(S)) sonVideo(S, true);
    else { S.v.muted = true; S.son = false; jouerVideo(S).then(() => {}, () => {}); }
  }
  // Un geste vaut pour tous les sons de la page (12/12/2026). Chrome et Firefox accordent le son à toute la
  // page dès le premier geste ; Safari, et les navigateurs des téléphones, ne l'accordent que lecteur par
  // lecteur : un <video> doit avoir été lancé ou chargé PENDANT un geste pour pouvoir, plus tard, partir avec
  // son son sans nouveau geste. À chaque clic et à chaque touche qui comptent pour le navigateur, les vidéos
  // de la page qui ne l'ont pas encore été sont donc « ouvertes », sans que rien ne change à l'écran :
  //   - celle qui joue (muette) est relancée, ce qui ne fait rien d'autre que la marquer ;
  //   - celle qu'on a arrêtée en cours de route est relancée puis remise en pause aussitôt : elle garde sa place ;
  //   - celle qui n'a pas encore joué est chargée : elle garde son affiche.
  // Mouvement réduit : rien à ouvrir, le visiteur lance chaque vidéo lui-même, par les commandes du navigateur.
  const sonsOuverts = typeof WeakSet === 'function' ? new WeakSet() : null;
  function gesteCompte(e) {
    if (!e || e.isTrusted === false) return false;
    const ua = navigator.userActivation;
    if (ua && typeof ua.isActive === 'boolean') return ua.isActive;      // le navigateur dit lui-même si ce geste compte
    return e.type === 'click' || (e.type === 'keydown' && TOUCHES_MUETTES.indexOf(e.key) < 0);
  }
  function ouvrirSons(e) {
    if (REDUIT || !sonsOuverts || !gesteCompte(e)) return;
    for (const S of scenes) {
      const v = S.v;
      if (!v || sonsOuverts.has(v)) continue;
      sonsOuverts.add(v);
      sur('ouverture du son (vidéo)', () => {
        const lancer = () => { let p; try { p = v.play(); } catch (err) { p = null; } if (p && p.catch) p.catch(() => {}); };
        if (!v.paused) lancer();
        else if (v.currentTime > 0) { lancer(); v.pause(); }
        else v.load();
      });
    }
  }
  // … et la vidéo qu'on regarde au moment du geste prend son son tout de suite, si elle devait l'avoir (veutSon) :
  // elle jouait muette parce que le navigateur l'avait refusé, ou parce que la musique n'était pas encore lancée
  // (« Click to start » devant une vidéo). Qui a coupé le son d'une vidéo, ou redemandé la musique devant elle,
  // n'est pas concerné : veutSon dit non.
  function sonAuxVideosVues(e) {
    if (REDUIT || !gesteCompte(e)) return;
    for (const S of scenes) if (S.actif && S.v && !S.youtube && S.v.muted && veutSon(S)) sonVideo(S, true);
  }
  if (scenes.length && !REDUIT) {
    for (const ev of ['click', 'keydown']) {
      document.addEventListener(ev, ouvrirSons, true);              // d'abord (capture) : ouvrir, sans rien changer
      window.addEventListener(ev, sonAuxVideosVues, false);         // ensuite (après les commandes elles-mêmes) : rendre le son dû
    }
  }
  // Arrêt net d'une scène (une autre prend la main, ou la vidéo change) : plus de son, plus d'image qui tourne.
  function couperScene(S) {
    if (S.v) { if (!S.v.paused) S.v.pause(); S.v.muted = true; }
    S.son = false; S.x = 0;
  }
  function retirerYouTube(S) {
    // le lecteur YouTube chargé est retiré : la boîte de consentement revient, plus rien ne joue
    if (!S.youtube || !S.boiteYt || !S.boiteYt.querySelector('iframe')) return;
    const neuve = S.outils.mediaYouTube(S.liste[S.i], S.el);
    neuve.classList.add('visuel__media');
    S.boiteYt.parentNode.replaceChild(neuve, S.boiteYt);
    S.boiteYt = neuve;
  }
  function entrerScene(S) {
    if (scene && scene !== S) couperScene(scene);
    scene = S;
    S.pauseVoulue = false;
    S.musiqueVoulue = false;
    lancerVideo(S);
    majCommandes(S);
    majLecteur();
  }
  function quitterScene(S) {
    retirerYouTube(S);
    S.pauseVoulue = false;
    S.musiqueVoulue = false;
    S.relaisYt = false;
    if (volumeFixe && S.v && S.son) { S.v.muted = true; S.son = false; }     // pas de fondu possible : le son de la vidéo s'arrête net, la musique revient
    majCommandes(S);
    majLecteur();
  }
  // Charge une autre vidéo du bloc dans le même lecteur ; elle part si on regarde la section.
  function changerVideo(S, i) {
    const n = S.liste.length;
    if (n < 2) return;
    i = ((i % n) + n) % n;
    if (i === S.i) return;
    const e = S.liste[i];
    retirerYouTube(S);
    S.i = i;
    S.youtube = e.type === 'youtube';
    S.sonore = !!e.son && !S.youtube;
    S.pauseVoulue = false;
    S.relaisYt = false;
    if (S.youtube) {
      if (S.v) { couperScene(S); S.v.hidden = true; }
      const boite = S.outils.mediaYouTube(e, S.el);
      boite.classList.add('visuel__media');
      if (S.boiteYt) S.boiteYt.parentNode.replaceChild(boite, S.boiteYt); else S.cadre.insertBefore(boite, S.cadre.firstChild);
      S.boiteYt = boite;
    } else {
      if (S.boiteYt) { S.boiteYt.parentNode.removeChild(S.boiteYt); S.boiteYt = null; }
      if (!S.v) {
        // le bloc commençait par une vidéo YouTube : son lecteur vidéo est créé à la première vraie vidéo
        const v = document.createElement('video');
        v.className = 'visuel__media';
        v.muted = true; v.defaultMuted = true; v.playsInline = true;
        v.setAttribute('muted', ''); v.setAttribute('playsinline', ''); v.setAttribute('disablepictureinpicture', ''); v.setAttribute('data-video-bloc', '');
        v.preload = 'metadata';
        S.cadre.insertBefore(v, S.cadre.firstChild);
        S.v = v;
        armerVideo(S);
      }
      S.v.hidden = false;
      S.v.pause();
      S.son = false;
      S.outils.poserVideo(S.v, e);
      sur('video.load', () => S.v.load());
      chargerPisteVideo(S);
      if (S.actif && !REDUIT) { S.x = Math.min(S.x, 0.999); lancerVideo(S); }     // le son suit la règle commune (veutSon)
    }
    S.el.classList.toggle('visuel--youtube', S.youtube);
    S.el.classList.toggle('visuel--video', !S.youtube);
    majCommandes(S);
    majLecteur();
  }
  // Commandes du bloc : lecture / pause et son / muet de la vidéo chargée, point courant de la galerie,
  // cartel (titre, lien, crédit).
  function majCommandes(S) {
    const c = S.cmd, v = S.v;
    const joue = !!v && !S.youtube && !v.paused && !v.ended;
    if (c.lecture) {
      c.lecture.hidden = S.youtube || REDUIT;               // YouTube et mouvement réduit : les commandes du lecteur lui-même
      c.lecture.setAttribute('data-etat', joue ? 'lecture' : 'arret');
      c.lecture.setAttribute('aria-label', brut(joue ? t('video.pause', 'Pause the video') : t('video.lire', 'Play the video')));
    }
    if (c.son) {
      const muette = !v || v.muted;
      c.son.hidden = S.youtube || REDUIT || !S.sonore;      // une vidéo sans son n'a pas de bouton de son
      c.son.setAttribute('data-etat', muette ? 'muet' : 'son');
      c.son.setAttribute('aria-pressed', muette ? 'false' : 'true');
      c.son.setAttribute('aria-label', brut(muette ? t('video.son', 'Turn the video sound on') : t('video.muet', 'Mute the video')));
    }
    if (c.volume) {
      c.volume.hidden = S.youtube || REDUIT || !S.sonore;   // comme le bouton de son : une vidéo sans son n'a pas de réglette
      c.volume.classList.toggle('est-muette', !v || v.muted);   // muette : la réglette s'efface un peu, le niveau reste réglable
    }
    c.points.forEach((b, k) => {
      const on = k === S.i;
      if (on) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current');
    });
    if (c.cartel) {
      const e = S.liste[S.i] || {};
      const h = S.outils.cartel ? S.outils.cartel(e, S.i, S.liste.length) : '';
      if (c.cartel.innerHTML !== h) { c.cartel.innerHTML = h; if (C && h) sur('liens du cartel', () => C.liensSortants(c.cartel)); }
      c.cartel.hidden = !h;
    }
  }
  function armerVideo(S) {
    const v = S.v;
    v.loop = S.liste.length < 2;                       // une seule vidéo : en boucle ; plusieurs : la suivante à la fin
    v.addEventListener('ended', () => { if (S.liste.length > 1 && S.actif) changerVideo(S, S.i + 1); });
    for (const ev of ['play', 'playing', 'volumechange']) v.addEventListener(ev, () => majCommandes(S));
    v.addEventListener('pause', () => {
      // certains navigateurs mettent en pause une vidéo à qui l'on rend le son hors d'un geste, au lieu de refuser : muette, elle repart
      if (S.actif && S.son && !S.pauseVoulue && !v.ended && !REDUIT && performance.now() - S.tSon < 1500) {
        v.muted = true; S.son = false;
        jouerVideo(S).then(() => {}, () => {});
      }
      majCommandes(S);
    });
    if (REDUIT) {
      // mouvement réduit : pas de lecture automatique ; le visiteur lance la vidéo lui-même, avec
      // les commandes du navigateur, et la musique se tait à ce moment-là
      v.controls = true;
      v.muted = false;
      v.classList.add('est-commandee');
      v.addEventListener('play', () => {
        if (!ecoute) return;
        ecoute = false;
        if (lecteur) sur('lecteur.pause', () => lecteur.pause());
        majLecteur();
      });
    }
  }
  for (const S of scenes) {
    if (S.v) armerVideo(S);
    chargerPisteVideo(S);
    const c = S.cmd;
    if (c.lecture) {
      // lecture / pause de la VIDÉO : un geste du visiteur, qui ne touche pas à la musique
      c.lecture.addEventListener('click', () => {
        if (!S.v || S.youtube) return;
        if (S.v.paused) { S.pauseVoulue = false; jouerVideo(S).then(() => majCommandes(S), () => majCommandes(S)); }
        else { S.pauseVoulue = true; S.v.pause(); }
        majCommandes(S);
      });
    }
    if (c.son) {
      // son / muet de la VIDÉO : rendre le son à la vidéo fait taire la musique ; le couper ne la ramène pas
      // tant qu'on regarde la vidéo (le bouton de la barre du haut le fait)
      c.son.addEventListener('click', () => {
        if (!S.v || S.youtube) return;
        if (S.v.muted) { prefSonVideo = true; S.musiqueVoulue = false; sonVideo(S, true); }
        else { prefSonVideo = false; sonVideo(S, false); }
        majLecteur();
      });
    }
    if (c.boite && !volumeFixe) {
      // niveau du son des VIDÉOS : une réglette par bloc, une seule valeur pour tous ; elle ne coupe ni ne rend le son (c'est le bouton)
      c.volume = creerReglette('visuel__volume', 'video.volume', 'Volume de la vidéo', niveauVideo, reglerNiveauVideo);
      c.volume.setAttribute('data-video-volume', '');
      c.boite.appendChild(c.volume);
      reglettesVideo.push(c.volume);
    }
    if (c.precedente) c.precedente.addEventListener('click', () => changerVideo(S, S.i - 1));
    if (c.suivante) c.suivante.addEventListener('click', () => changerVideo(S, S.i + 1));
    c.points.forEach((b, k) => b.addEventListener('click', () => changerVideo(S, k)));
    // lecteur YouTube chargé par le visiteur : la musique se tait, elle reprendra quand on quittera la section
    S.el.addEventListener('pb:youtube', () => { S.relaisYt = true; S.musiqueVoulue = false; majLecteur(); });
    majCommandes(S);
  }
  function majScene(S, dt, y) {
    const v = S.v;
    // la vidéo se met en mémoire quand sa section approche (deux écrans et demi), pour partir sans noir ;
    // sur tactile ou en économie de données, seulement ses métadonnées
    if (v && !S.youtube && !S.precharge && y + L.vh * 2.5 > S.haut) {
      S.precharge = true;
      if (v.readyState === 0) { v.preload = (TACTILE || economieDonnees()) ? 'metadata' : 'auto'; sur('video.load', () => v.load()); }
    }
    S.vue = clamp01((Math.min(y + L.vh, S.haut + S.h) - Math.max(y, S.haut)) / Math.max(1, Math.min(L.vh, S.h)));
    const veut = S.vue >= 0.5 && G().animation !== false && !REDUIT && !gel;
    if (veut !== S.actif) { S.actif = veut; if (veut) entrerScene(S); else quitterScene(S); }
    if (!v || S.youtube) { if (S.x !== 0) S.x = 0; return; }
    const joue = !v.paused && !v.ended && v.readyState >= 2;
    const cible = S.actif && joue ? 1 : 0;
    if (S.x !== cible) S.x = cible > S.x ? Math.min(1, S.x + dt / FONDU_VIDEO) : Math.max(0, S.x - dt / FONDU_VIDEO);
    if (S.son && !volumeFixe) {                          // le son de la vidéo monte et descend avec elle
      const vol = volVideo(S);
      if (Math.abs(v.volume - vol) > 0.004 || (vol === 0) !== (v.volume === 0)) v.volume = vol;
    }
    if (!S.actif && S.x <= 0) {
      if (!v.paused) v.pause();                          // sortie terminée : la vidéo s'arrête
      if (S.son) { S.son = false; v.muted = true; }
    }
  }
  // Partage du son : devant une vidéo qui a du son, la musique s'efface (FONDU_VIDEO) puis se met en pause ;
  // quand plus aucune vidéo ne la couvre, elle reprend où elle en était, si le visiteur la veut toujours.
  function majPartage(dt) {
    const S = couvrante();
    const cible = S ? 1 : 0;
    if (duck !== cible) duck = cible > duck ? Math.min(1, duck + dt / FONDU_VIDEO) : Math.max(0, duck - dt / FONDU_VIDEO);
    if (S && volumeFixe) duck = 1;                       // pas de fondu possible : la musique s'arrête net
    if (audio && !volumeFixe) { const va = volMusique(); if (Math.abs(audio.volume - va) > 0.004 || (va === 0) !== (audio.volume === 0)) audio.volume = va; }
    if (S && duck >= 1 && ecoute && !enRelais) {
      enRelais = true;
      if (lecteur) sur('lecteur.pause', () => lecteur.pause());
    } else if (!S && enRelais) {
      enRelais = false;
      reprendreMusique();
    }
  }

  /* ---------- images animées des blocs visuels : une scène par section [data-animation] ---------- */
  // Le module vient du registre (js/animations.js) ; ses réglages, de Pupitre (data/visuels.js).
  // « lumieres » garde son nom : le seul module d'aujourd'hui est « lumiere » (les découpes).
  const AN = window.SiteAnimations || null;
  const lumieres = [];
  for (const sec of $$('[data-animation]')) {
    if (ALLEGE) { sec.classList.add('lumiere-echec'); continue; }       // mode allégé : l'image seule, en pleine lumière
    const module = sec.getAttribute('data-animation');
    const reglages = sur('réglages de l\'animation', () => JSON.parse(sec.getAttribute('data-animation-reglages') || '{}'), {}) || {};
    const foc = (sec.getAttribute('data-focal') || '').split(',').map(Number);
    const sc = AN ? sur('SiteAnimations.creer', () => AN.creer(module, sec, Object.assign({}, reglages, {
      reduit: REDUIT, focus: foc.length === 2 && foc.every((x) => isFinite(x)) ? foc : null,
    })), null) : null;
    if (!sc) { sec.classList.add('lumiere-echec'); continue; }          // l'image reste seule
    lumieres.push(sc);
    sc.init().then(() => planifier(), (e) => avertir('image animée indisponible, image seule (' + (sec.id || '?') + ')', e));
  }
  if (!AN && $('[data-animation]')) avertir('animations.js absent : images animées en image seule');

  /* ---------- sections de la page (bouton Scroll) ---------- */
  // Une zone par section de la page, pied compris : le bouton Scroll mène de l'une à la suivante. La page ne
  // défile jamais d'elle-même : l'aimantation des sections (alignement automatique à l'arrêt du défilement)
  // a été retirée le 02/12/2026.
  const zones = $$('main > section, footer.pied').map((el) => ({ el, haut: 0, h: 0 }));

  /* ---------- mode allégé ---------- */
  // Le palier « allégé » du site : pas de défilement lissé, apparitions sans flou,
  // nuée à moitié de densité (ou absente : la vidéo de l'ouverture la remplace, voir demarrerNueeVideo).
  // Choisi au chargement (?lite=1, préférence « Version allégée » du pied de page, nuée indisponible,
  // ?nuee=0) ou en cours de route par le gouverneur : moins de IPS_MIN images par seconde pendant
  // trois secondes, et l'on y passe pour de bon, sans rien demander.
  function passerEnAllege(raison) {
    if (ALLEGE) return;
    ALLEGE = true;
    raisonAllege = raison;
    racineDoc.classList.add('allege');
    if (lenis) { sur('lenis.destroy', () => lenis.destroy()); lenis = null; }
    for (const r of revelations) { r.el.style.transform = ''; r.el.style.filter = ''; }
    sale = true;
    avertir('mode allégé (' + raison + ')');
  }

  /* ---------- apparitions (blocs sous l'ouverture) ---------- */
  // Un bloc apparaît avec le défilement (fonction de scrollY) ; une fois entré dans la fenêtre, il
  // finit d'apparaître tout seul en une seconde environ : quand la page s'arrête sur une section (bouton
  // Scroll, lien du menu), le bas de l'écran ne doit pas rester à demi révélé.
  const revelations = $$('[data-revele]')
    .filter((el) => !hero || !hero.contains(el))
    .map((el) => {
      const freres = Array.from(el.parentNode.children).filter((x) => x.hasAttribute('data-revele'));
      return { el, haut: 0, q: -1, t: 0, decalage: Math.min(4, Math.max(0, freres.indexOf(el))) * 0.08 };
    });
  function majRevelations(y, force, dt) {
    for (const r of revelations) {
      if (r.haut < y + L.vh * 0.98) r.t = Math.min(1.4, r.t + (dt > 0 ? dt : 0) / 0.9);
      else r.t = 0;
      const q = Math.max(anac((y + L.vh * 0.92 - r.haut) / (0.32 * L.vh) - r.decalage), anac(r.t - r.decalage));
      if (!force && Math.abs(q - r.q) < 0.002) continue;
      r.q = q;
      const s = r.el.style;
      s.opacity = q.toFixed(3);
      if (REDUIT || ALLEGE) continue;                 // allégé : l'opacité seule, ni montée ni flou
      const fini = q >= 0.999;
      s.transform = fini ? '' : 'translate3d(0,' + ((1 - q) * 10).toFixed(2) + 'px,0)';   // montée de 10 px
      s.filter = fini ? '' : 'blur(' + ((1 - q) * 2).toFixed(2) + 'px)';                  // flou 2 px → net
    }
  }

  /* ---------- mise en page ---------- */
  // Rectangle de la nuée : le repère 16:9 en « cover » dans le calque fixe, point focal lu dans
  // le CSS (--focal-x, --focal-y du canvas : le cadrage validé de l'ouverture).
  function mesurer() {
    const sy = window.scrollY;
    L.vw = window.innerWidth;
    L.vh = window.innerHeight;
    L.cw = (canvas && canvas.clientWidth) || L.vw;
    L.ch = (canvas && canvas.clientHeight) || L.vh;
    L.dpr = Math.min(window.devicePixelRatio || 1, appareil.dprMax || 2);
    let fx = 0.6, fy = 0.4;
    if (canvas) {
      const cs = getComputedStyle(canvas);
      const lireF = (nom, d) => { const x = parseFloat(cs.getPropertyValue(nom)); return isFinite(x) ? x : d; };
      fx = lireF('--focal-x', fx); fy = lireF('--focal-y', fy);
    }
    const s = Math.max(L.cw / IMAGE.l, L.ch / IMAGE.h);
    const w = IMAGE.l * s, h = IMAGE.h * s;
    L.rect = { x: (L.cw - w) * fx, y: (L.ch - h) * fy, w, h };
    for (const r of revelations) r.el.style.transform = '';
    for (const r of revelations) r.haut = r.el.getBoundingClientRect().top + sy;
    for (const z of zones) { z.haut = z.el.getBoundingClientRect().top + sy; z.h = z.el.offsetHeight; }
    for (const S of scenes) { S.haut = S.el.getBoundingClientRect().top + sy; S.h = S.el.offsetHeight; }
  }
  function relayout() {
    sur('mise en page', mesurer);
    for (const s of lumieres) sur('lumière : mise en page', () => { s.mesurer(); s.poser(); });
    majRevelations(window.scrollY, true, 0);
    sale = true;
  }
  let attente = false;
  function planifier() {
    if (attente) return;
    attente = true;
    requestAnimationFrame(() => { attente = false; relayout(); });
  }

  /* ---------- globaux ---------- */
  function appliquerHud() {
    if (!hud) return;
    hud.hidden = !G().hud;
    tHud = 0;
  }
  function appliquerAnimation() {
    const on = G().animation !== false;
    if (nueeVideo && !nueeVideo.hidden && !REDUIT) {
      if (on) sur('vidéo de la nuée', () => { const p = nueeVideo.play(); if (p && p.catch) p.catch(() => {}); });
      else nueeVideo.pause();
    }
    for (const b of boutonsPause) {
      b.setAttribute('aria-pressed', on ? 'false' : 'true');
      const s = b.querySelector('[data-pause-libelle]') || b;
      s.textContent = on ? t('pied.pause', 'Pause de l\'animation') : t('pied.reprise', 'Reprendre l\'animation');
    }
    racineDoc.classList.toggle('animation-en-pause', !on);
    if (on) dernier = performance.now();
    sale = true;
  }
  function surGlobal(id) {
    if (id === 'hud') { appliquerHud(); planifier(); }
    else if (id === 'animation') appliquerAnimation();
    sale = true;
  }
  function surOuverture(ouvert) {
    for (const b of boutonsReglages) b.setAttribute('aria-expanded', ouvert ? 'true' : 'false');
    racineDoc.classList.toggle('panneau-ouvert', !!ouvert);
    planifier();
  }
  function basculerPanneau() { if (panneau) panneau.basculer(); }

  /* ---------- commandes ---------- */
  for (const b of boutonsPause) b.addEventListener('click', () => definirGlobal('animation', G().animation === false));
  for (const b of boutonsReglages) {
    if (panneau) b.addEventListener('click', basculerPanneau);
    else b.hidden = true;
  }
  document.addEventListener('keydown', (e) => {
    if (e.defaultPrevented || e.altKey || e.ctrlKey || e.metaKey || estSaisie(e.target)) return;
    if (DEBUG && (e.key === 'p' || e.key === 'P')) { e.preventDefault(); basculerPanneau(); }
    else if (e.key === 'Escape') {
      const ouverte = playlistOuverte();
      if (ouverte) { fermerPlaylist(); ouverte.bouton.focus(); }
      else if (panneau && panneau.ouvert) panneau.fermer();
    }
  });
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) { dernier = performance.now(); sale = true; }   // reprise à l'instant courant
  });

  /* ---------- boucle ---------- */
  function figureForcee() {
    const f = G().figure;
    return f && f !== 'auto' ? f : null;
  }
  function lireHorloge() {
    const l = lecteur;
    if (!l) { horloge.enLecture = false; horloge.source = 'virtuelle'; return; }
    const x = Number(sur('lecteur.temps', () => l.temps(), NaN));
    if (isFinite(x)) horloge.t = x;
    horloge.source = sur('lecteur.source', () => l.source, 'virtuelle') || 'virtuelle';
    horloge.enLecture = !!sur('lecteur.enLecture', () => l.enLecture, false);
  }
  // Sources de la nuée et leurs poids : programme autonome (1 − m), titre en cours, titre sortant.
  // Une piste pas encore chargée laisse sa part au programme autonome.
  function composerSources(tMur) {
    const out = [];
    const T = titres[courant];
    if (gel) {
      if (!gel.auto && T && T.piste) return [{ piste: T.piste, t: gel.t, poids: 1 }];
      return [{ piste: null, t: gel.t, poids: 1 }];
    }
    // la vidéo d'un bloc visuel, quand elle joue : sa bande-son conduit la nuée, le reste s'efface d'autant
    const wv = scene && scene.v && scene.piste && scene.x > 0.001 ? lisse(scene.x) : 0;
    const part = 1 - wv;
    const me = lisse(m);
    const xs = sortant ? lisse(sortant.x) : 0;
    let reste = part;
    if (me > 0.001 && part > 0.001) {
      if (sortant && xs > 0.001) { out.push({ piste: sortant.piste, t: sortant.t, poids: part * me * xs }); reste -= part * me * xs; }
      if (T && T.piste) { out.push({ piste: T.piste, t: horloge.t, poids: part * me * (1 - xs) }); reste -= part * me * (1 - xs); }
    }
    if (wv > 0.001) out.push({ piste: scene.piste, t: scene.v.currentTime || 0, poids: wv });
    if (reste > 0.001) out.push({ piste: null, t: tMur, poids: reste });
    return out;
  }

  function tick() {
    const now = performance.now();
    let dt = (now - dernier) / 1000;
    dernier = now;
    if (!(dt > 0)) dt = 0;
    if (dt > 0.1) dt = 0.1;
    if (lenis) sur('lenis.raf', () => lenis.raf(now));
    if ((window.devicePixelRatio || 1) !== dprVu) { dprVu = window.devicePixelRatio || 1; planifier(); }
    nImages++;
    if (now - tIps >= 1000) {
      ips = nImages * 1000 / (now - tIps); nImages = 0; tIps = now;
      // gouverneur : une machine qui ne tient pas IPS_MIN images par seconde (page visible, animée, et
      // passé le chargement) pendant trois secondes de suite passe en mode allégé, pour de bon
      if (!ALLEGE && !gel && !document.hidden && G().animation !== false && now - tDebut > 6000) {
        lentes = ips < IPS_MIN ? lentes + 1 : 0;
        if (lentes >= 3) passerEnAllege(Math.round(ips) + ' images par seconde');
      }
    }

    // défilement : vitesse lissée, barre du haut, apparitions
    const y = window.scrollY;
    { const z = y < 0.6 * L.vh || scenes.some((S) => S.actif && S.sonore && !S.youtube);
      if (z !== inviteZone) { inviteZone = z; majInvite(); } }      // on défile : l'invitation à la musique s'efface
    const vBrut = yPrec === null || dt <= 0 ? 0 : (y - yPrec) / dt;
    yPrec = y;
    vLisse += (vBrut - vLisse) * (1 - Math.exp(-dt / 0.2));
    if (Math.abs(vLisse) < 0.5) vLisse = 0;
    // barre du haut : invisible en haut de page, elle apparaît sur le premier cinquième d'écran ;
    // le bloc de l'ouverture s'efface d'autant (css/site.css lit --barre). Sur téléphone, le bloc
    // de l'ouverture n'est pas affiché : la barre (menu, petit lecteur) est entière dès le haut.
    const barre = ETROIT.matches ? 1 : anac(y / Math.max(1, 0.2 * L.vh));
    if (Math.abs(barre - barreVue) > 0.002 || (barre === 0 || barre === 1) !== (barreVue === 0 || barreVue === 1)) {
      barreVue = barre;
      racineDoc.style.setProperty('--barre', barre.toFixed(3));
      racineDoc.classList.toggle('barre-visible', barre > 0.5);
      racineDoc.classList.toggle('barre-pleine', barre > 0.98);
      racineDoc.classList.toggle('barre-nulle', barre < 0.02);
      // un volet ne reste pas ouvert quand son lecteur s'efface : celui de la barre en haut de page, celui de l'ouverture au défilement
      const ouverte = playlistOuverte();
      if (ouverte && (ouverte.barre ? barre <= 0.5 : barre > 0.5)) fermerPlaylist();
    }
    if (hint) {
      // bouton Scroll : il mène à la section suivante, et s'efface quand il n'y en a plus
      const fin = y >= Math.max(0, racineDoc.scrollHeight - L.vh) - 2;
      let suivante = '';
      if (!fin) for (const z of zones) { if (z.haut > y + 2) { suivante = z.el.id || ''; break; } }
      if (suivante !== hintVu) {
        hintVu = suivante;
        if (suivante) hint.setAttribute('href', '#' + suivante);
        hint.classList.toggle('hint--fin', !suivante);
        if (suivante) hint.removeAttribute('tabindex'); else hint.setAttribute('tabindex', '-1');
      }
    }
    majRevelations(y, false, dt);
    for (const s of lumieres) sur('lumière', () => { s.maj(y, dt); if (G().animation !== false) s.respirer(now); });

    // musique : un média joue vraiment → la nuée glisse vers lui ; sinon vers le programme autonome
    lireHorloge();
    const musique = horloge.enLecture && horloge.source !== 'virtuelle' && !(audio && audio.muted);     // un média muet ne s'entend pas
    const cible = musique ? 1 : 0;
    if (m !== cible) m = cible > m ? Math.min(1, m + dt / FONDU) : Math.max(0, m - dt / FONDU);
    if (sortant) {
      sortant.t += dt;
      sortant.x -= dt / FONDU_TITRE;
      if (sortant.x <= 0 || m <= 0) sortant = null;
    }
    for (const S of scenes) sur('vidéo', () => majScene(S, dt, y));
    if (scene && !scene.actif && scene.x <= 0) scene = null;                       // plus personne n'a la main
    sur('partage du son', () => majPartage(dt));
    // Le bouton ne ment pas : si la musique est voulue mais que rien ne sort (lecture refusée, média resté
    // muet, pause imposée par le navigateur), il revient à Play au bout d'une seconde et demie, et le
    // prochain geste relancera. Tant que le morceau se télécharge, on patiente (marque est-en-attente).
    if (ecoute && !musique && !enRelais && !couvrante()) {
      attenteLecture += dt;
      const charge = !!audio && !audio.error && audio.networkState === 2 && audio.readyState < 3;
      if (attenteLecture > (charge ? 12 : 1.5)) {
        ecoute = false;
        if (lecteur) sur('lecteur.pause', () => lecteur.pause());
        armerGeste();
        majLecteur();
      }
    } else attenteLecture = 0;
    if (attenteVue !== (ecoute && !couvrante() && !musique)) majLecteur();

    // calque : opacité CSS = réglage « Opacité globale », fixe ; à 0 le canvas n'est plus composé
    const params = V() ? Object.assign({}, V()) : null;
    if (params && ALLEGE && isFinite(params.densite)) params.densite = Math.max(2000, Math.round(params.densite / 2));   // allégé : moitié moins de points
    const ok = nueeOk();
    if (ok !== sansNueeVu) { sansNueeVu = ok; racineDoc.classList.toggle('sans-nuee', !ok); }
    const opacite = params && isFinite(params.opacite) ? clamp01(params.opacite / 100) : 0;
    if (canvas && Math.abs(opacite - opaciteVue) > 0.0005) {
      const visible = opacite > 0.0005;
      if (visible !== canvasVisible) { canvasVisible = visible; canvas.style.visibility = visible ? '' : 'hidden'; }
      opaciteVue = opacite;
      canvas.style.opacity = opacite.toFixed(4);
    }

    // la nuée
    let sources = dern.sources;
    if (ok && !document.hidden && params) {
      const anime = G().animation !== false && !REDUIT;
      let murF, dtF, rendre;
      if (gel) { murF = gel.mur; dtF = 0; rendre = true; }
      else if (anime) { mur += dt; murF = mur; dtF = dt; rendre = true; }
      else { murF = mur; dtF = 0; rendre = sale; }                       // image fixe
      if (opacite <= 0.0005 && !sale) rendre = false;                    // invisible : rien à dessiner
      if (rendre) {
        sources = composerSources(murF);
        try {
          nuee.layout({ largeur: L.cw, hauteur: L.ch, dpr: L.dpr, rectImage: L.rect });
          nuee.frame({ mur: murF, dt: dtF, sources, scroll: { v: vLisse }, params, figure: figureForcee(), reduit: REDUIT });
        } catch (e) {
          nueeEnPanne = true;
          avertir('nuée : erreur de rendu', e);
        }
        sale = false;
      }
    }

    dern.v = vLisse; dern.params = params; dern.opacite = opacite; dern.sources = sources; dern.barre = barre;
    if (panneau && panneau.ouvert) {
      const T = titres[courant];
      panneau.etat({ ecoute, musique: lisse(m), titre: T ? 'Titre : ' + brut(texte(T.d.titre)) + (T.piste ? '' : ' (analyse en cours de chargement)') : '', nuee: nuee ? sur('nuee.stats', () => nuee.stats(), null) : null });
    }
    if (hud && !hud.hidden && now - tHud > 250) { tHud = now; majHud(); }
  }

  /* ---------- HUD ---------- */
  const f = (x, d) => (typeof x === 'number' && isFinite(x) ? x.toFixed(d === undefined ? 2 : d) : '—');
  function majHud() {
    const st = nuee ? sur('nuee.stats', () => nuee.stats(), null) : null;
    const fig = st && st.figures ? ['traine', 'masse', 'voile', 'fil'].map((k) => k + ' ' + f(st.figures[k], 2)).join('  ') : '—';
    const T = titres[courant];
    hud.textContent = [
      'ips ' + f(st && typeof st.ips === 'number' ? st.ips : ips, 0) + '  (boucle ' + f(ips, 0) + ')   points ' +
        (st && isFinite(st.points) ? Math.round(st.points).toLocaleString('fr-FR') : '—') + ' / ' + (st ? Math.round(st.voulu).toLocaleString('fr-FR') : '—') + '   ' + f(st && st.ms, 2) + ' ms',
      'titre ' + (T ? T.d.id : '—') + '  ' + f(gel ? gel.t : horloge.t, 2) + ' s' + (gel ? ' (figé)' : '') + '  ' + horloge.source + (horloge.enLecture ? ' lecture' : ' arrêt') +
        '  piste ' + (T && T.piste ? 'chargée' : '—'),
      'sources ' + (st && st.sources ? st.sources.map((s) => (s.piste === 'autonome' ? 'autonome' : 'piste') + ' ' + f(s.poids, 2)).join('  ') : '—') + '   musique ' + f(lisse(m), 2),
      'énergie ' + f(st && st.energie) + '  volume ' + f(st && st.volume) + '  puissance ' + f(st && st.puissance) + '  attaque ' + f(st && st.attaque),
      'nombre ×' + f(st && st.population) + '  opacité ' + f(st && st.intensite, 3) + '  dilatation ×' + f(st && st.dilatation) + '  boule ' + f(st && st.boule),
      'figures ' + fig,
      'opacité globale ' + Math.round(dern.opacite * 100) + ' %  v ' + f(dern.v, 0) + ' px/s  barre ' + f(dern.barre) + (nueeOk() ? '' : '  nuée inactive') + (ALLEGE ? '  allégé (' + raisonAllege + ')' : '') +
        (figureForcee() ? '  figure ' + figureForcee() : '') + (attenteGeste ? '  lecture auto en attente d\'un geste' : ''),
      'vidéo ' + ((scene || scenes[0]) ? ((scene || scenes[0]).actif ? 'active' : 'hors champ') + '  part ' + f(lisse((scene || scenes[0]).x)) + ((scene || scenes[0]).son ? '  son' : '  muette') + (enRelais ? '  la musique attend' : '') : '—') +
        '   musique effacée ' + f(lisse(duck)) + (volumeFixe ? ' (volume fixe)' : '') +
        '   lumière ' + (lumieres.length ? lumieres.map((s) => f(s.p < 0 ? 0 : s.p)).join(' ') : '—'),
    ].join('\n');
  }

  /* ---------- API de test ---------- */
  function etatScene(S) {
    if (!S) return null;
    const v = S.v;
    return { id: S.el.id, actif: S.actif, vue: S.vue, x: S.x, son: S.son, relais: enRelais && couvrante() === S, couvre: couvrante() === S, sonore: S.sonore, youtube: S.youtube, n: S.liste.length, i: S.i,
      pauseVoulue: S.pauseVoulue, musiqueVoulue: S.musiqueVoulue, muette: v ? v.muted : null, enPause: v ? v.paused : null, t: v ? v.currentTime : 0, volume: v ? v.volume : 0, src: v ? v.getAttribute('src') : null, piste: !!S.piste };
  }
  function etat() {
    const st = nuee ? sur('nuee.stats', () => nuee.stats(), null) : null;
    const T = titres[courant];
    return {
      horloge: { t: gel ? gel.t : horloge.t, source: horloge.source, enLecture: horloge.enLecture, gelee: !!gel },
      mur: gel ? gel.mur : mur,
      titre: T ? T.d.id : null, piste: !!(T && T.piste), ecoute, attenteGeste, musique: lisse(m),
      sources: dern.sources.map((s) => ({ piste: s.piste ? (s.piste.titre || 'piste') : 'autonome', t: s.t, poids: s.poids })),
      params: dern.params ? Object.assign({}, dern.params) : null,
      figure: figureForcee(), opacite: dern.opacite, rect: Object.assign({}, L.rect), barre: dern.barre,
      v: dern.v, scrollY: window.scrollY,
      nuee: st, nueeOk: nueeOk(),
      animation: G().animation !== false, reduit: REDUIT, lenis: !!lenis, tactile: TACTILE,
      allege: ALLEGE, raisonAllege, nueeOff: NUEE_OFF, invite: invites.length ? !invites[0].hidden : null,
      nueeVideo: nueeVideo ? { visible: !nueeVideo.hidden, joue: !nueeVideo.paused && !nueeVideo.ended } : null,
      video: etatScene(scene || scenes[0] || null),
      videos: scenes.map(etatScene),
      volumeMusique: audio ? audio.volume : null, musiqueMuette: audio ? audio.muted : null, musiqueEnPause: audio ? audio.paused : null,
      audible: ecoute && !couvrante(), enRelais, duck, volumeFixe, prefSonVideo, niveauMusique, niveauVideo,
      sonsOuverts: scenes.map((S) => !!(S.v && sonsOuverts && sonsOuverts.has(S.v))),
      sections: zones.map((z) => ({ id: z.el.id, haut: Math.round(z.haut), h: Math.round(z.h) })),
      lumieres: lumieres.map((s) => ({ id: s.section.id, preset: s.nom, pret: s.pret, p: s.p, cible: s.cible, visible: s.visible, composition: s.cle })),
    };
  }
  window.__h4 = {
    // fige les horloges : geler(96) lit la piste du titre en cours à 96 s ; geler(40, 'auto') le
    // programme autonome à 40 s
    geler(x, mode) {
      const v = isFinite(Number(x)) ? Number(x) : horloge.t;
      gel = { t: v, mur: v, auto: mode === 'auto' };
      sale = true;
      return v;
    },
    degeler() { gel = null; sale = true; dernier = performance.now(); },
    figure(nom) {
      const v = nom === null || nom === undefined || nom === '' ? 'auto' : String(nom);
      if (FIGURES.indexOf(v) < 0) return false;
      definirGlobal('figure', v, { sansSauver: true });
      return true;
    },
    titre(i) { changerTitre(Number(i)); return courant; },
    ecouter() { basculerEcoute(); return ecoute; },
    etat,
    relayout,
    get nuee() { return nuee; },
    get lecteur() { return lecteur; },
    get piste() { const T = titres[courant]; return T ? T.piste : null; },
    get reglages() { return panneau; },
    get lenis() { return lenis; },
    get lumieres() { return lumieres; },
    get video() { return scene || scenes[0] || null; },
    get videos() { return scenes; },
    videoSuivante(id) { const S = scenes.find((x) => x.el.id === id) || scenes[0]; if (S) changerVideo(S, S.i + 1); return S ? S.i : -1; },
    videoAller(id, i) { const S = scenes.find((x) => x.el.id === id) || scenes[0]; if (S) changerVideo(S, Number(i)); return S ? S.i : -1; },
  };

  /* ---------- amorçage ---------- */
  if (!TACTILE && !SANS_LENIS && !REDUIT && !ALLEGE && typeof window.Lenis === 'function') {
    lenis = sur('Lenis : scroll natif', () => new window.Lenis({
      duration: 1.2,
      smoothWheel: true,
      easing: (x) => Math.min(1, 1.001 - Math.pow(2, -10 * x)),
    }), null);
  }
  if (url.has('t')) {
    const x = parseFloat(url.get('t'));
    if (isFinite(x)) gel = { t: x, mur: x, auto: false };
  }
  appliquerHud();
  appliquerAnimation();
  construireTitres();
  // Le morceau d'ouverture : celui que Pupitre marque, quel que soit son rang ; à défaut le premier.
  // À chaque chargement de la page on repart de lui, à son début : ni le dernier titre écouté ni sa
  // position ne sont retenus (11/12/2026). Ce qu'une version précédente avait noté est effacé.
  const OUVERTURE = Math.max(0, titres.findIndex((T) => T.d && T.d.ouverture));
  memoire.ecrire(CLE_REPRISE, null);
  if (titres.length && audio) installerTitre(OUVERTURE);
  else majLecteur();
  if (!panneau && (P || RG)) avertir('panneau de réglages indisponible : valeurs par défaut');
  if (!nuee) avertir('nuée indisponible');
  else if (!nueeOk()) avertir('nuée inactive (WebGL2 refusé)');

  addEventListener('resize', planifier);
  addEventListener('load', planifier);
  addEventListener('pageshow', planifier);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(planifier, () => {});
  if (window.ResizeObserver) new ResizeObserver(planifier).observe(document.body);
  relayout();

  const aGsap = !!(window.gsap && window.gsap.ticker);
  const tickSur = () => { try { tick(); } catch (e) { avertir('boucle', e); } };
  if (aGsap) {
    window.gsap.ticker.lagSmoothing(0);
    window.gsap.ticker.add(tickSur);
  } else {
    avertir('GSAP absent : boucle requestAnimationFrame');
    const boucle = () => { tickSur(); requestAnimationFrame(boucle); };
    requestAnimationFrame(boucle);
  }

  if (url.get('panneau') === '1' && panneau) panneau.ouvrir();

  // Lecture automatique à l'ouverture, sauf si le visiteur a mis la musique en pause pendant la
  // session (ou ?muet=1). Refusée par le navigateur : elle partira au premier geste.
  if (titres.length && lecteur && url.get('muet') !== '1' && memoire.lire(CLE_MUSIQUE) !== '0' && !gel) lire(true);

  // Les textes de l'ouverture entrent quand les polices sont là (au plus tard après 1,2 s)
  const polices = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
  Promise.race([polices, new Promise((r) => setTimeout(r, 1200))]).then(() => {
    racineDoc.classList.add('h4-pret');
    racineDoc.classList.remove('js-timeout');
    planifier();
  });

  // Sans nuée : la vidéo de l'ouverture prend sa place (muette, en boucle ; l'affiche seule en mouvement réduit)
  demarrerNueeVideo();
  majInvite();
  // « Version allégée » / « Version complète » (pied de page) : la préférence du visiteur, mémorisée ;
  // sans WebGL2 ou avec ?nuee=0, il n'y a rien à basculer : le bouton se retire
  for (const b of $$('[data-allege]')) {
    if (!nueeOk()) { b.hidden = true; continue; }
    const prefere = local.lire(CLE_ALLEGE) === '1';
    b.setAttribute('aria-pressed', prefere ? 'true' : 'false');
    b.textContent = brut(t(prefere ? 'pied.complete' : 'pied.allege', prefere ? 'Version complète' : 'Version allégée'));
    b.addEventListener('click', () => { local.ecrire(CLE_ALLEGE, prefere ? null : '1'); location.reload(); });
  }
  if (ALLEGE) avertir('mode allégé (' + raisonAllege + ')');

  window.__h4Booted = true;
})();
