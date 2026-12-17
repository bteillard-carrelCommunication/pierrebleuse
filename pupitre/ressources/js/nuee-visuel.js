/* ==========================================================================
   nuee-visuel.js · le vol d'étourneaux du site, dessiné dans Pupitre.

   Deux emplois :
     - l'atelier « Visuels de la nuée » (Médiathèque, pages/mediatheque/nuee.php) : [data-nuee-atelier],
       images PNG et vidéos aux formats des réseaux, carrousel, choix du fond ;
     - les visuels de publication (pupitre.js, dessinerVisuel) : NueeVisuel.fond() peint le vol sous le texte
       quand le modèle, ou la publication, le demande.

   Il s'appuie sur les DEUX scripts du site, servis par Pupitre depuis le dossier du site (moteur-site.php) et
   chargés avant lui (gabarits/entete.php, $scripts) : js/parametres.js (window.H4Parametres : les réglages en
   vigueur, valeurs par défaut des visiteurs) et js/nuee.js (window.Nuee : le moteur WebGL2). Rien n'est recopié :
   ce que le site montre, l'atelier le dessine, avec les mêmes réglages, le même programme autonome (sans musique)
   et le même cadrage : le repère 1920 × 1080 couvre le format (« cover »), point focal réglable (le site : 0,6 ; 0,4).

   Composition sur un fond. Le site pose le canvas de la nuée en « lighten » sur sa couleur de fond ; ici, de même
   sur un fond sombre ou coloré. Sur un fond clair (blanc, ou une couleur claire), le vol est dessiné en encre
   (« difference ») : des points sombres, sinon il serait invisible. Sans fond : PNG transparent, l'alpha de chaque
   point vaut sa lumière, le fichier se pose sur une image sombre comme sur le site.

   Couleur des points (1.12) : « automatique » (ce qui précède), ou une couleur choisie. Le moteur n'est pas touché : la
   nuée rendue sert de masque (sa lumière, de 0 à 1), et chaque pixel devient fond × (1 − masque) + couleur × masque, par
   des opérations de composition du canvas (aussi pour la vidéo, image par image). Sans fond : la couleur, et l'alpha du
   masque. Nombre de points (1.12) : le réglage « densite » du site (js/parametres.js), remplacé pour ce rendu seulement.

   Vidéo : enregistrement en direct (MediaRecorder) du vol qui se déroule à l'horloge réelle pendant la durée
   demandée ; l'onglet doit rester visible. Le serveur convertit en MP4 H.264 quand ffmpeg y est (ajax/nuee.php).
   Une vidéo n'a pas de transparence : « sans fond » devient fond noir.
   ========================================================================== */
(function () {
  'use strict';

  var IMAGE = { l: 1920, h: 1080 };            // repère de la nuée (js/main.js : IMAGE)
  var FOCAL_SITE = [0.6, 0.4];                 // --focal-x, --focal-y du canvas du site
  var P = window.H4Parametres || null, N = window.Nuee || null;
  var moteur = null, toile = null, raison = '';

  /* ---------- le moteur du site, créé une fois ---------- */
  function creer() {
    if (moteur) return moteur;
    if (raison) return null;
    if (!P || !N || typeof N.create !== 'function' || typeof P.defauts !== 'function') { raison = 'le moteur de la nuée du site est introuvable (js/nuee.js, js/parametres.js)'; return null; }
    toile = document.createElement('canvas');
    var appareil = (P.APPAREILS && P.APPAREILS.ordinateur) || { maxPoints: 250000 };
    try {
      // conserverTampon : le canvas garde son image pour qu'on la recopie ; logicielPermis : un rendu logiciel vaut mieux que rien ;
      // adaptatif à faux : jamais moins de points ni moins de pixels pour tenir la cadence, la qualité prime
      moteur = N.create(toile, { maxPoints: appareil.maxPoints, dprMax: 1, tactile: false, conserverTampon: true, logicielPermis: true, adaptatif: false });
    } catch (e) { moteur = null; }
    if (!moteur || moteur.ok === false) { moteur = null; raison = 'WebGL2 n\'est pas disponible dans ce navigateur : la nuée ne peut pas être dessinée ici'; return null; }
    return moteur;
  }

  /* le rectangle du repère 1920 × 1080 en « cover » dans un format L × H, point focal [fx, fy] (fractions) : js/main.js, mesurer() */
  function cadre(L, H, focal) {
    var fx = focal && isFinite(focal[0]) ? Math.min(1, Math.max(0, focal[0])) : FOCAL_SITE[0];
    var fy = focal && isFinite(focal[1]) ? Math.min(1, Math.max(0, focal[1])) : FOCAL_SITE[1];
    var s = Math.max(L / IMAGE.l, H / IMAGE.h), w = IMAGE.l * s, h = IMAGE.h * s;
    return { x: (L - w) * fx, y: (H - h) * fy, w: w, h: h };
  }

  /* Les réglages du moteur : ceux du site (valeurs par défaut des visiteurs) ; densite, si elle est donnée, remplace le nombre
     de points, borné comme sur le site. */
  function parametres(densite) {
    var p = P.defauts();
    if (typeof densite === 'number' && isFinite(densite) && densite > 0) p.densite = typeof P.borner === 'function' ? P.borner('densite', densite) : densite;
    return p;
  }
  /* Le nombre de points du site et ses bornes : { defaut, min, max }. */
  function densiteSite() {
    var d = null;
    if (P && P.DEFS) for (var i = 0; i < P.DEFS.length; i++) if (P.DEFS[i].id === 'densite') d = P.DEFS[i];
    return { defaut: d ? d.defaut : 23000, min: d ? d.min : 2000, max: d ? d.max : 250000 };
  }

  /* Dessine la nuée dans le canvas du moteur, au format demandé.
     o : largeur, hauteur (px), cadrage [fx, fy], figure ('auto', 'traine', 'masse', 'voile', 'fil'), mur (instant du programme
     autonome, en secondes), dt (secondes écoulées depuis l'image précédente : 0 pour une image fixe), densite (nombre de points ;
     absent : celui du site). Rend le canvas du moteur, qui peut être plus petit que demandé (garde-fou mémoire du moteur, ~9 Mpx) :
     on le recopie toujours à l'échelle. */
  function rendre(o) {
    var m = creer();
    if (!m) return null;
    var L = Math.max(1, Math.round(o.largeur)), H = Math.max(1, Math.round(o.hauteur));
    m.layout({ largeur: L, hauteur: H, dpr: 1, rectImage: cadre(L, H, o.cadrage) });
    m.frame({ mur: o.mur || 0, dt: o.dt || 0, sources: [], scroll: { v: 0 }, params: parametres(o.densite), figure: o.figure || 'auto', reduit: false });
    return toile;
  }

  /* ---------- fonds ---------- */
  function rvb(hex) {
    var h = String(hex || '#000000').replace('#', '');
    if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
    return [parseInt(h.substr(0, 2), 16) || 0, parseInt(h.substr(2, 2), 16) || 0, parseInt(h.substr(4, 2), 16) || 0];
  }
  function luminance(hex) {
    var c = rvb(hex).map(function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  }
  /* Le contraste entre deux couleurs (WCAG) : 1 (identiques) à 21 (noir et blanc). */
  function contraste(a, b) {
    var la = luminance(a), lb = luminance(b);
    return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
  }
  /* 'lumiere' : le vol éclaire le fond (le site) ; 'encre' : il s'y imprime en sombre (fond clair) ; 'alpha' : sans fond */
  function mode(fond) {
    if (!fond || fond.transparent) return 'alpha';
    return luminance(fond.couleur) > 0.45 ? 'encre' : 'lumiere';
  }
  /* un canvas de travail, gardé d'un dessin à l'autre (la vidéo en redessine trente par seconde) */
  var travaux = {};
  function travail(nom, L, H) {
    var c = travaux[nom] || (travaux[nom] = document.createElement('canvas'));
    if (c.width !== L || c.height !== H) { c.width = L; c.height = H; }
    return c;
  }
  /* La nuée rendue, en gris : sa lumière, de noir (rien) à blanc (cœur saturé). */
  function masque(L, H) {
    var m = travail('masque', L, H), mx = m.getContext('2d');
    mx.globalCompositeOperation = 'source-over';
    mx.fillStyle = '#000000'; mx.fillRect(0, 0, L, H);
    mx.drawImage(toile, 0, 0, L, H);
    mx.globalCompositeOperation = 'saturation';                         // saturation nulle : le gris de même luminosité
    mx.fillStyle = '#808080'; mx.fillRect(0, 0, L, H);
    mx.globalCompositeOperation = 'source-over';
    return m;
  }
  /* Points d'une couleur choisie : fond × (1 − masque) + couleur × masque. Sans fond : la couleur, l'alpha du masque. */
  function peindreColore(x, L, H, fond) {
    var m = masque(L, H);
    if (fond.transparent) {
      x.globalCompositeOperation = 'source-over';
      x.clearRect(0, 0, L, H);
      x.drawImage(m, 0, 0);
      var d = x.getImageData(0, 0, L, H), p = d.data, k = rvb(fond.points), i;
      for (i = 0; i < p.length; i += 4) { p[i + 3] = p[i]; p[i] = k[0]; p[i + 1] = k[1]; p[i + 2] = k[2]; }
      x.putImageData(d, 0, 0);
      return;
    }
    var c = travail('couleur', L, H), cx = c.getContext('2d');
    cx.globalCompositeOperation = 'source-over';
    cx.fillStyle = fond.points; cx.fillRect(0, 0, L, H);
    cx.globalCompositeOperation = 'multiply'; cx.drawImage(m, 0, 0);   // couleur × masque
    cx.globalCompositeOperation = 'source-over';
    x.globalCompositeOperation = 'source-over';
    x.fillStyle = '#ffffff'; x.fillRect(0, 0, L, H);
    x.globalCompositeOperation = 'difference'; x.drawImage(m, 0, 0);    // 1 − masque
    x.globalCompositeOperation = 'multiply';
    x.fillStyle = fond.couleur; x.fillRect(0, 0, L, H);                 // fond × (1 − masque)
    x.globalCompositeOperation = 'lighter'; x.drawImage(c, 0, 0);       // + couleur × masque
    x.globalCompositeOperation = 'source-over';
  }
  /* Recopie la nuée rendue (toile) dans un contexte 2D de L × H, sur le fond demandé. Le contexte reçoit tout le dessin : fond compris.
     fond : { couleur: '#rrggbb' } ou { transparent: true }, et points : '#rrggbb' (une couleur choisie) ou rien (automatique). */
  function peindre(x, L, H, fond) {
    if (!toile) return;
    if (fond && /^#[0-9a-fA-F]{6}$/.test(fond.points || '')) { peindreColore(x, L, H, fond); return; }
    var m = mode(fond);
    x.globalCompositeOperation = 'source-over';
    if (m === 'alpha') {
      x.clearRect(0, 0, L, H);
      x.drawImage(toile, 0, 0, L, H);
      alphaDepuisNoir(x, L, H);
      return;
    }
    x.fillStyle = fond.couleur;
    x.fillRect(0, 0, L, H);
    x.globalCompositeOperation = m === 'encre' ? 'difference' : 'lighten';
    x.drawImage(toile, 0, 0, L, H);
    x.globalCompositeOperation = 'source-over';
  }
  /* Le noir devient transparent : l'alpha d'un pixel est sa plus forte composante, sa couleur est remise à pleine lumière
     (c / alpha), de sorte que posé sur du noir il redonne exactement le pixel du moteur. */
  function alphaDepuisNoir(x, L, H) {
    var d = x.getImageData(0, 0, L, H), p = d.data, i, r, g, b, a, k;
    for (i = 0; i < p.length; i += 4) {
      r = p[i]; g = p[i + 1]; b = p[i + 2];
      a = r > g ? (r > b ? r : b) : (g > b ? g : b);
      if (a === 0) { p[i + 3] = 0; continue; }
      k = 255 / a;
      p[i] = Math.min(255, Math.round(r * k)); p[i + 1] = Math.min(255, Math.round(g * k)); p[i + 2] = Math.min(255, Math.round(b * k));
      p[i + 3] = a;
    }
    x.putImageData(d, 0, 0);
  }

  /* ---------- images ---------- */
  /* Une image fixe : o = largeur, hauteur, cadrage, figure, instant (s), densite, fond ({transparent: true} ou {couleur: '#rrggbb'},
     et points). Rend un canvas 2D. */
  function image(o) {
    if (!rendre({ largeur: o.largeur, hauteur: o.hauteur, cadrage: o.cadrage, figure: o.figure, mur: o.instant, dt: 0, densite: o.densite })) return null;
    var c = document.createElement('canvas');
    c.width = Math.round(o.largeur); c.height = Math.round(o.hauteur);
    peindre(c.getContext('2d'), c.width, c.height, o.fond);
    return c;
  }
  /* Pour pupitre.js (dessinerVisuel) : peint le vol dans un contexte dont le fond est déjà posé, à la couleur donnée (celle du site).
     o : couleur, instant, cadrage [fx, fy], figure. Rend vrai si la nuée a été dessinée. */
  function fond(x, L, H, o) {
    if (!rendre({ largeur: L, hauteur: H, cadrage: o.cadrage, figure: o.figure, mur: isFinite(o.instant) ? o.instant : 12, dt: 0 })) return false;
    x.globalCompositeOperation = mode({ couleur: o.couleur }) === 'encre' ? 'difference' : 'lighten';
    x.drawImage(toile, 0, 0, L, H);
    x.globalCompositeOperation = 'source-over';
    return true;
  }
  /* Les n tranches d'un canvas, bord à bord : les images d'un carrousel. */
  function tranches(c, n) {
    var l = [], L = Math.round(c.width / n), k;
    for (k = 0; k < n; k++) {
      var t = document.createElement('canvas');
      t.width = L; t.height = c.height;
      t.getContext('2d').drawImage(c, k * L, 0, L, c.height, 0, 0, L, c.height);
      l.push(t);
    }
    return l;
  }

  /* ---------- vidéo ---------- */
  var TYPES_VIDEO = ['video/mp4;codecs="avc1.640028"', 'video/mp4;codecs=avc1', 'video/mp4', 'video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'];
  function typeVideo() {
    if (typeof MediaRecorder === 'undefined' || !MediaRecorder.isTypeSupported) return '';
    for (var i = 0; i < TYPES_VIDEO.length; i++) if (MediaRecorder.isTypeSupported(TYPES_VIDEO[i])) return TYPES_VIDEO[i];
    return '';
  }
  function debit(L, H) { return Math.round(Math.min(2.4e7, Math.max(4e6, L * H * 5))); }
  /* Enregistre le vol en direct : o = largeur, hauteur, cadrage, figure, densite, fond ({couleur, points}), instant (départ, s), duree (s),
     surImage(canvas, ecoule, duree) appelé à chaque image. Promesse : { blob, type ('video/mp4' ou 'video/webm'), instantFin, images }. */
  function enregistrer(o) {
    return new Promise(function (resoudre, rejeter) {
      if (typeof MediaRecorder === 'undefined' || !HTMLCanvasElement.prototype.captureStream) { rejeter(new Error('Ce navigateur ne sait pas enregistrer une vidéo (MediaRecorder) : essayez Chrome, Edge ou Safari.')); return; }
      var type = typeVideo();
      if (!type) { rejeter(new Error('Ce navigateur ne propose aucun format vidéo enregistrable.')); return; }
      if (!creer()) { rejeter(new Error(raison)); return; }
      var L = Math.round(o.largeur), H = Math.round(o.hauteur), c = document.createElement('canvas');
      c.width = L; c.height = H;
      var x = c.getContext('2d'), fondVideo = o.fond && !o.fond.transparent ? o.fond : { couleur: '#000000', points: o.fond && o.fond.points };
      var rec;
      try { rec = new MediaRecorder(c.captureStream(30), { mimeType: type, videoBitsPerSecond: debit(L, H) }); }
      catch (e) { rejeter(new Error('L\'enregistrement ne peut pas démarrer dans ce navigateur.')); return; }
      var morceaux = [], mur = isFinite(o.instant) ? o.instant : 0, dernier = null, debut = null, n = 0, fini = false, erreur = null;
      rec.ondataavailable = function (e) { if (e.data && e.data.size) morceaux.push(e.data); };
      rec.onerror = function () { terminer(new Error('L\'enregistrement a échoué.')); };
      rec.onstop = function () {
        if (erreur) { rejeter(erreur); return; }
        resoudre({ blob: new Blob(morceaux, { type: type.split(';')[0] }), type: type.split(';')[0], instantFin: mur, images: n });
      };
      function terminer(err) {
        if (fini) return;
        fini = true; erreur = err || null;
        try { rec.stop(); } catch (e) { if (erreur) rejeter(erreur); }
      }
      function imageSuivante(now) {
        if (fini) return;
        if (document.hidden) { terminer(new Error('L\'onglet a été masqué : l\'enregistrement est interrompu. Gardez cette page visible pendant la vidéo.')); return; }
        if (dernier === null) { dernier = now; debut = now; }
        var dt = Math.min(0.25, Math.max(0, (now - dernier) / 1000));
        dernier = now; mur += dt;
        rendre({ largeur: L, hauteur: H, cadrage: o.cadrage, figure: o.figure, mur: mur, dt: dt, densite: o.densite });
        peindre(x, L, H, fondVideo); n++;
        if (o.surImage) o.surImage(c, (now - debut) / 1000, o.duree);
        if (now - debut >= o.duree * 1000) { terminer(null); return; }
        requestAnimationFrame(imageSuivante);
      }
      rendre({ largeur: L, hauteur: H, cadrage: o.cadrage, figure: o.figure, mur: mur, dt: 0, densite: o.densite });     // une première image, pour que le flux en ait une
      peindre(x, L, H, fondVideo);
      rec.start(1000);
      requestAnimationFrame(imageSuivante);
    });
  }

  window.NueeVisuel = {
    FOCAL_SITE: FOCAL_SITE, IMAGE: IMAGE,
    disponible: function () { return creer() ? '' : raison; },
    mode: mode, rendre: rendre, peindre: peindre, image: image, fond: fond, tranches: tranches, enregistrer: enregistrer, typeVideo: typeVideo,
    contraste: contraste, densiteSite: densiteSite
  };

  /* ==========================================================================
     L'atelier : [data-nuee-atelier]. Attributs : data-fond-site (couleur du site), data-ajax (ajax/nuee.php), data-nom (début du nom des
     fichiers), data-cote-max, data-surface-max (px² d'une image, carrousel compris), data-carrousel-max, data-duree-min, data-duree-max.
     Formulaire [data-nuee-forme] : fond (site | noir | blanc | transparent | hex), fond_hex, points (auto | couleur), points_hex,
     format (cases, data-largeur, data-hauteur, data-reseaux), libre (case), largeur, hauteur, carrousel, cadrage_x, cadrage_y (0 à 100),
     densite (curseur de 0 à 1000, en échelle logarithmique des bornes du site), figure, genre (image | video), duree, titre, credit.
     [data-nuee-points-alerte] : la couleur des points trop proche du fond ; [data-nuee-densite-valeur], [data-nuee-densite-site]. Aperçu : canvas [data-nuee-apercu], [data-nuee-lecture] (lecture / pause), [data-nuee-instant] (curseur), [data-nuee-temps],
     [data-nuee-etat]. Résultats : [data-nuee-resultats] (le bloc), [data-nuee-liste], [data-nuee-ranger], [data-nuee-ranger-etat].
     ========================================================================== */
  Array.prototype.forEach.call(document.querySelectorAll('[data-nuee-atelier]'), function (atelier) {
    var forme = atelier.querySelector('[data-nuee-forme]'), apercu = atelier.querySelector('[data-nuee-apercu]');
    var lecture = atelier.querySelector('[data-nuee-lecture]'), curseur = atelier.querySelector('[data-nuee-instant]'), temps = atelier.querySelector('[data-nuee-temps]');
    var etat = atelier.querySelector('[data-nuee-etat]'), generer = atelier.querySelector('[data-nuee-generer]');
    var bloc = atelier.querySelector('[data-nuee-resultats]'), liste = atelier.querySelector('[data-nuee-liste]');
    var ranger = atelier.querySelector('[data-nuee-ranger]'), rangerEtat = atelier.querySelector('[data-nuee-ranger-etat]');
    var cadreApercu = apercu ? apercu.parentNode : null;
    if (!forme || !apercu) return;
    var nombre = function (attr, defaut) { var v = parseFloat(atelier.getAttribute(attr)); return isNaN(v) ? defaut : v; };
    var COTE_MAX = nombre('data-cote-max', 4096), SURFACE_MAX = nombre('data-surface-max', 16000000), CARROUSEL_MAX = nombre('data-carrousel-max', 10);
    var DUREE_MIN = nombre('data-duree-min', 2), DUREE_MAX = nombre('data-duree-max', 60);
    var csrf = (document.querySelector('meta[name="csrf"]') || {}).content || '';
    var generTexte = generer ? (generer.querySelector('[data-nuee-generer-texte]') || generer) : null;
    var instant = 8, enLecture = false, dernier = 0, occupe = false, resultats = [], messageGeneration = '';

    function champ(n) { return forme.querySelector('[name="' + n + '"]'); }
    function valeur(n) { var e = champ(n); return e ? String(e.value).trim() : ''; }
    function coche(n) { var e = forme.querySelector('[name="' + n + '"]:checked'); return e ? e.value : ''; }
    function cochee(n) { var e = champ(n); return !!(e && e.checked); }
    function dire(t) { if (etat) etat.textContent = t || ''; }
    function direRanger(t) { if (rangerEtat) rangerEtat.textContent = t || ''; }
    function borne(v, a, b) { return Math.min(b, Math.max(a, v)); }

    montrerSelon();
    var indispo = window.NueeVisuel.disponible();
    if (indispo) {
      dire(indispo.charAt(0).toUpperCase() + indispo.slice(1) + '.');
      if (generer) generer.disabled = true;
      if (lecture) lecture.disabled = true;
      if (curseur) curseur.disabled = true;
      return;
    }

    /* ---------- ce que le formulaire demande ---------- */
    function fondSeul() {
      var f = coche('fond');
      if (f === 'transparent') return { transparent: true, cle: 'sans-fond' };
      if (f === 'noir') return { couleur: '#000000', cle: 'noir' };
      if (f === 'blanc') return { couleur: '#ffffff', cle: 'blanc' };
      if (f === 'hex') { var h = valeur('fond_hex'); return { couleur: /^#[0-9a-fA-F]{6}$/.test(h) ? h.toLowerCase() : '#000000', cle: 'couleur' }; }
      return { couleur: atelier.getAttribute('data-fond-site') || '#060b16', cle: 'site' };
    }
    /* la couleur des points : '#rrggbb' choisie, ou '' (automatique : clairs sur un fond sombre, sombres sur un fond clair) */
    function points() {
      if (coche('points') !== 'couleur') return '';
      var h = valeur('points_hex');
      return /^#[0-9a-fA-F]{6}$/.test(h) ? h.toLowerCase() : '';
    }
    function fondChoisi() {
      var f = fondSeul(), p = points();
      if (p) { f.points = p; f.cle += '-points-' + p.slice(1); }
      return f;
    }
    /* le nombre de points : un curseur de 0 à 1000, en échelle logarithmique entre les bornes du site (le réglage du site, 23 000,
       tombe vers le milieu ; les grands nombres restent à portée sans écraser les petits) */
    var DENSITE = window.NueeVisuel.densiteSite();
    function versNombre(t) { var n = DENSITE.min * Math.pow(DENSITE.max / DENSITE.min, borne(t, 0, 1000) / 1000); return borne(Math.round(n / 1000) * 1000, DENSITE.min, DENSITE.max); }
    function versCurseur(n) { return Math.round(1000 * Math.log(borne(n, DENSITE.min, DENSITE.max) / DENSITE.min) / Math.log(DENSITE.max / DENSITE.min)); }
    function densite() { var e = champ('densite'); return e ? versNombre(parseFloat(e.value)) : DENSITE.defaut; }
    function majDensite() {
      var n = densite(), sortie = atelier.querySelector('[data-nuee-densite-valeur]'), site = atelier.querySelector('[data-nuee-densite-site]');
      if (sortie) sortie.textContent = n.toLocaleString('fr-FR') + ' points' + (n === DENSITE.defaut ? ', comme sur le site' : '');
      if (site) site.disabled = n === DENSITE.defaut;
    }
    /* la couleur des points trop proche du fond : le vol se verrait à peine */
    function majAlertePoints() {
      var a = atelier.querySelector('[data-nuee-points-alerte]'), f = fondSeul(), p = points();
      if (a) a.hidden = !(p && !f.transparent && window.NueeVisuel.contraste(p, f.couleur) < 1.6);
    }
    function formatsChoisis() {
      var l = [];
      Array.prototype.forEach.call(forme.querySelectorAll('[name="format"]:checked'), function (c) {
        l.push({ cle: c.value, largeur: parseInt(c.getAttribute('data-largeur'), 10), hauteur: parseInt(c.getAttribute('data-hauteur'), 10), reseaux: c.getAttribute('data-reseaux') || '' });
      });
      var libre = champ('libre');
      if (libre && libre.checked) {
        var L = Math.round(borne(parseFloat(valeur('largeur')) || 0, 200, COTE_MAX)), H = Math.round(borne(parseFloat(valeur('hauteur')) || 0, 200, COTE_MAX));
        if (L >= 200 && H >= 200) l.push({ cle: L + 'x' + H, largeur: L, hauteur: H, reseaux: 'taille libre' });
      }
      return l;
    }
    function carrousel() { return Math.round(borne(parseFloat(valeur('carrousel')) || 1, 1, CARROUSEL_MAX)); }
    function cadrage() { return [borne(parseFloat(valeur('cadrage_x')) || 0, 0, 100) / 100, borne(parseFloat(valeur('cadrage_y')) || 0, 0, 100) / 100]; }
    function figure() { return valeur('figure') || 'auto'; }
    function genre() { return coche('genre') === 'video' ? 'video' : 'image'; }
    function duree() { return borne(parseFloat(valeur('duree')) || 8, DUREE_MIN, DUREE_MAX); }
    function premierFormat() { return formatsChoisis()[0] || { cle: '1080x1350', largeur: 1080, hauteur: 1350, reseaux: '' }; }

    /* ---------- l'aperçu : le vol, en direct ou arrêté, au format du premier choix ---------- */
    function dessinerApercu(dt) {
      var f = premierFormat(), n = genre() === 'video' ? 1 : carrousel(), L = f.largeur * n, H = f.hauteur, fond = fondChoisi();
      var k = Math.min(1, 1200 / L, 520 / H), l = Math.max(1, Math.round(L * k)), h = Math.max(1, Math.round(H * k));
      if (apercu.width !== l || apercu.height !== h) { apercu.width = l; apercu.height = h; }
      var x = apercu.getContext('2d');
      window.NueeVisuel.rendre({ largeur: l, hauteur: h, cadrage: cadrage(), figure: figure(), mur: instant, dt: dt, densite: densite() });
      window.NueeVisuel.peindre(x, l, h, fond);
      if (n > 1) {                                                        // les coupes du carrousel
        x.save(); x.globalCompositeOperation = 'source-over'; x.fillStyle = 'rgba(255, 255, 255, 0.55)';
        for (var i = 1; i < n; i++) x.fillRect(Math.round(i * l / n) - 1, 0, 2, h);
        x.restore();
      }
      if (cadreApercu) cadreApercu.classList.toggle('atelier__toile--transparent', !!fond.transparent);
    }
    function majTemps() {
      if (temps) temps.textContent = instant.toFixed(1).replace('.', ',') + ' s';
      if (curseur && document.activeElement !== curseur) curseur.value = String(Math.min(parseFloat(curseur.max) || 120, instant));
    }
    function boucle(now) {
      if (!enLecture) return;
      var dt = Math.min(0.25, Math.max(0, (now - dernier) / 1000));
      dernier = now; instant += dt;
      dessinerApercu(dt); majTemps();
      requestAnimationFrame(boucle);
    }
    function lire() {
      if (enLecture || occupe) return;
      enLecture = true; dernier = performance.now();
      if (lecture) { lecture.setAttribute('aria-pressed', 'true'); lecture.textContent = lecture.getAttribute('data-pause') || 'Pause'; }
      requestAnimationFrame(boucle);
    }
    function pause() {
      enLecture = false;
      if (lecture) { lecture.setAttribute('aria-pressed', 'false'); lecture.textContent = lecture.getAttribute('data-lire') || 'Lecture'; }
    }
    if (lecture) lecture.addEventListener('click', function () { if (enLecture) pause(); else lire(); });
    if (curseur) curseur.addEventListener('input', function () { pause(); instant = parseFloat(curseur.value) || 0; dessinerApercu(0); majTemps(); });
    forme.addEventListener('input', function (e) {
      var n = e.target && e.target.name;
      if (n === 'genre' || n === 'libre' || n === 'format' || n === 'points') montrerSelon();
      if (n === 'densite') majDensite();
      if (!enLecture) dessinerApercu(0);
    });
    var versSite = atelier.querySelector('[data-nuee-densite-site]');
    if (versSite) versSite.addEventListener('click', function () {
      var e = champ('densite');
      if (e) e.value = String(versCurseur(DENSITE.defaut));
      majDensite();
      if (!enLecture) dessinerApercu(0);
    });
    forme.addEventListener('change', function () { montrerSelon(); if (!enLecture) dessinerApercu(0); });
    forme.addEventListener('submit', function (e) { e.preventDefault(); });

    /* ce qui se montre selon le genre et le fond : la durée pour une vidéo, la taille libre, la couleur */
    function montrerSelon() {
      var video = genre() === 'video', libre = champ('libre'), fond = coche('fond');
      Array.prototype.forEach.call(atelier.querySelectorAll('[data-si-video]'), function (e) { e.hidden = !video; });
      Array.prototype.forEach.call(atelier.querySelectorAll('[data-si-image]'), function (e) { e.hidden = video; });
      Array.prototype.forEach.call(atelier.querySelectorAll('[data-si-libre]'), function (e) { e.hidden = !(libre && libre.checked); });
      Array.prototype.forEach.call(atelier.querySelectorAll('[data-si-hex]'), function (e) { e.hidden = fond !== 'hex'; });
      Array.prototype.forEach.call(atelier.querySelectorAll('[data-si-points]'), function (e) { e.hidden = coche('points') !== 'couleur'; });
      majAlertePoints();
      if (generTexte) generTexte.textContent = video ? (generer.getAttribute('data-video') || 'Enregistrer la vidéo') : (generer.getAttribute('data-image') || 'Générer les images');
    }

    /* ---------- les résultats ---------- */
    function nomFichier(f, fond, k, n, ext, t) {
      var base = atelier.getAttribute('data-nom') || 'vol-d-etourneaux';
      return base + '-' + fond.cle + '-' + f.largeur + 'x' + f.hauteur + (n > 1 ? '-' + (k + 1) + '-sur-' + n : '') + '-t' + Math.round(isFinite(t) ? t : instant) + 's.' + ext;
    }
    function viderResultats() {
      resultats.forEach(function (r) { if (r.url) URL.revokeObjectURL(r.url); });
      resultats = [];
      messageGeneration = '';
      while (liste.firstChild) liste.removeChild(liste.firstChild);
      direRanger('');
    }
    function ajouterResultat(r) {
      var fig = document.createElement('figure');
      fig.className = 'gabarit__apercu atelier__resultat';
      if (r.transparent) fig.classList.add('atelier__resultat--transparent');
      fig.appendChild(r.element);
      var legende = document.createElement('figcaption');
      legende.textContent = r.legende;
      fig.appendChild(legende);
      var lien = document.createElement('a');
      lien.className = 'bouton bouton--petit atelier__telecharger';
      lien.textContent = 'Télécharger';
      lien.setAttribute('download', r.nom);
      lien.setAttribute('aria-label', 'Télécharger ' + r.nom);
      lien.href = '#';
      lien.hidden = true;
      fig.appendChild(lien);
      liste.appendChild(fig);
      r.lien = lien;
      resultats.push(r);
      bloc.hidden = false;
      return r;
    }
    function pret(r, blob) {
      r.blob = blob;
      r.url = URL.createObjectURL(blob);
      r.lien.href = r.url;
      r.lien.hidden = false;
      if (r.element.tagName === 'VIDEO') r.element.src = r.url;
      toutPret();
    }
    function rate(r) { r.echec = true; r.lien.hidden = true; toutPret(); }
    function toutPret() {
      if (resultats.length && resultats.every(function (x) { return !!x.blob || !!x.echec; })) livrer();
    }

    /* ---------- une fois les fichiers produits : les télécharger et les ranger, selon les deux cases (cochées par défaut) ---------- */
    function telecharger(r) {
      var a = document.createElement('a');
      a.href = r.url; a.download = r.nom; a.hidden = true;
      document.body.appendChild(a); a.click(); document.body.removeChild(a);
    }
    function livrer() {
      var prets = resultats.filter(function (r) { return !!r.blob; });
      var base = messageGeneration + resultats.filter(function (r) { return r.echec; }).map(function (r) { return ' ' + r.nom + ' : le fichier n\'a pas pu être produit.'; }).join('');
      var tel = cochee('telecharger') && prets.length > 0, ran = cochee('ranger') && prets.length > 0;
      // l'un après l'autre : un navigateur refuse plusieurs téléchargements lancés au même instant
      if (tel) prets.forEach(function (r, i) { setTimeout(function () { telecharger(r); }, i * 400); });
      var dl = !tel ? '' : prets.length > 1 ? ' Téléchargement des ' + prets.length + ' fichiers lancé (si le navigateur demande d\'autoriser plusieurs téléchargements, acceptez).' : ' Téléchargement lancé.';
      if (bloc && bloc.scrollIntoView) bloc.scrollIntoView({ behavior: 'smooth', block: 'nearest' });   // les fichiers, à l'écran
      // une nouvelle génération libère les fichiers d'avant : pas avant que le dernier téléchargement soit parti
      if (!ran) { dire(base + dl); setTimeout(termine, tel ? (prets.length - 1) * 400 + 100 : 0); return; }
      dire(base + dl + ' Rangement dans la médiathèque…');
      rangerTout(prets, function (faits, erreurs) { dire(base + dl + ' ' + bilanRanger(faits, erreurs)); termine(); });
    }
    function termine() {
      occupe = false;
      if (generer) generer.disabled = false;
      if (ranger) ranger.disabled = !resultats.some(function (r) { return r.blob && !r.media; });
    }

    function genererImages() {
      var fmts = formatsChoisis();
      if (!fmts.length) { dire('Cochez au moins un format, ou donnez une taille libre.'); return; }
      pause(); occupe = true;
      if (generer) generer.disabled = true;
      if (ranger) ranger.disabled = true;
      viderResultats();
      var fond = fondChoisi(), cadr = cadrage(), fig = figure(), n = carrousel(), dens = densite(), notes = [], total = 0;
      fmts.forEach(function (f) {
        var nMax = Math.max(1, Math.floor(SURFACE_MAX / (f.largeur * f.hauteur))), nf = Math.min(n, nMax);
        if (nf < n) notes.push(f.largeur + ' × ' + f.hauteur + ' : ' + nf + ' images au plus dans un carrousel (limite de taille), au lieu de ' + n);
        var c = window.NueeVisuel.image({ largeur: f.largeur * nf, hauteur: f.hauteur, cadrage: cadr, figure: fig, instant: instant, fond: fond, densite: dens });
        if (!c) { notes.push(f.largeur + ' × ' + f.hauteur + ' : le rendu a échoué'); return; }
        var parts = nf > 1 ? window.NueeVisuel.tranches(c, nf) : [c];
        parts.forEach(function (t, k) {
          total++;
          var r = ajouterResultat({ element: t, transparent: !!fond.transparent, nom: nomFichier(f, fond, k, nf, 'png'), genre: 'image',
            legende: f.largeur + ' × ' + f.hauteur + (nf > 1 ? ' · ' + (k + 1) + '/' + nf : '') + (f.reseaux ? ' · ' + f.reseaux : '') });
          t.toBlob(function (b) { if (b) pret(r, b); else rate(r); }, 'image/png');
        });
      });
      messageGeneration = (total ? total + (total > 1 ? ' images générées' : ' image générée') + ' à ' + instant.toFixed(1).replace('.', ',') + ' s' : 'Rien n\'a été généré') + (notes.length ? '. ' + notes.join('. ') + '.' : '.');
      dire(messageGeneration);
      if (!total) termine();
    }

    function genererVideo() {
      var fmts = formatsChoisis();
      if (!fmts.length) { dire('Cochez un format, ou donnez une taille libre.'); return; }
      var f = fmts[0], fond = fondChoisi(), d = duree(), depart = instant;   // le fichier porte l'instant de départ
      pause(); occupe = true;
      if (generer) generer.disabled = true;
      if (ranger) ranger.disabled = true;
      if (lecture) lecture.disabled = true;
      if (curseur) curseur.disabled = true;
      viderResultats();
      var notes = [];
      if (fmts.length > 1) notes.push('la vidéo se fait au premier format coché (' + f.largeur + ' × ' + f.hauteur + ')');
      if (fond.transparent) { notes.push('une vidéo n\'a pas de transparence : fond noir'); fond = { couleur: '#000000', cle: 'noir' + (fond.points ? '-points-' + fond.points.slice(1) : ''), points: fond.points }; }
      var type = window.NueeVisuel.typeVideo();
      dire('Enregistrement… Gardez cette page visible.' + (notes.length ? ' (' + notes.join(' ; ') + ')' : ''));
      var x = apercu.getContext('2d');
      window.NueeVisuel.enregistrer({ largeur: f.largeur, hauteur: f.hauteur, cadrage: cadrage(), figure: figure(), densite: densite(), fond: fond, instant: instant, duree: d,
        surImage: function (c, ecoule) {
          var k = Math.min(1, 1200 / c.width, 520 / c.height), l = Math.max(1, Math.round(c.width * k)), h = Math.max(1, Math.round(c.height * k));
          if (apercu.width !== l || apercu.height !== h) { apercu.width = l; apercu.height = h; }
          x.globalCompositeOperation = 'source-over'; x.clearRect(0, 0, l, h); x.drawImage(c, 0, 0, l, h);
          instant += 0;                                                   // l'instant suit à la fin (instantFin)
          dire('Enregistrement… ' + Math.min(d, ecoule).toFixed(1).replace('.', ',') + ' s sur ' + d + ' s. Gardez cette page visible.');
        } }).then(function (r) {
        instant = r.instantFin; majTemps();
        var ext = r.type === 'video/mp4' ? 'mp4' : 'webm', v = document.createElement('video');
        v.controls = true; v.muted = true; v.playsInline = true; v.setAttribute('preload', 'metadata');
        var res = ajouterResultat({ element: v, transparent: false, nom: nomFichier(f, fond, 0, 1, ext, depart), genre: 'video', type: r.type,
          legende: f.largeur + ' × ' + f.hauteur + ' · ' + d + ' s' + (f.reseaux ? ' · ' + f.reseaux : '') + ' · ' + ext.toUpperCase() });
        messageGeneration = 'Vidéo enregistrée : ' + d + ' s, ' + r.images + ' images, ' + (r.blob.size / 1048576).toFixed(1).replace('.', ',') + ' Mo (' + ext.toUpperCase() + (type.indexOf('mp4') < 0 ? ', ce navigateur ne produit pas de MP4' : '') + ').'
          + (notes.length ? ' ' + notes.join(' ; ').charAt(0).toUpperCase() + notes.join(' ; ').slice(1) + '.' : '')
          + (atelier.getAttribute('data-ffmpeg') === '1' ? ' Rangée dans la médiathèque, elle est convertie en MP4 H.264 pour les réseaux.' : ' Le serveur n\'a pas ffmpeg : le fichier est rangé tel quel.');
        dire(messageGeneration);
        fin();
        pret(res, r.blob);
      }, function (e) { dire(e && e.message ? e.message : 'L\'enregistrement a échoué.'); occupe = false; if (generer) generer.disabled = false; fin(); });
      function fin() { if (lecture) lecture.disabled = false; if (curseur) curseur.disabled = false; dessinerApercu(0); }
    }

    if (generer) generer.addEventListener('click', function () { if (occupe) return; if (genre() === 'video') genererVideo(); else genererImages(); });

    /* ---------- ranger dans la médiathèque : un envoi par fichier, l'un après l'autre ---------- */
    function envoyer(r) {
      var fd = new FormData();
      fd.append('genre', r.genre);
      fd.append('titre', valeur('titre'));
      fd.append('credit', valeur('credit'));
      fd.append('fichiers[]', r.blob, r.nom);
      return window.fetch(atelier.getAttribute('data-ajax'), { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF': csrf }, body: fd })
        .then(function (rep) { return rep.json().then(function (j) { if (!rep.ok || !j.ok) throw new Error(j.erreur || 'Le dépôt a échoué.'); return j; }); });
    }
    function bilanRanger(faits, erreurs) {
      return (faits ? faits + (faits > 1 ? ' fichiers rangés dans la médiathèque' : ' fichier rangé dans la médiathèque') : 'Rien n\'a été rangé') + (erreurs.length ? '. ' + erreurs.join(' ') : '.');
    }
    function rangerTout(a_faire, ensuite) {
      if (ranger) ranger.disabled = true;
      var faits = 0, erreurs = [], suite = function (i) {
        if (i >= a_faire.length) { direRanger(bilanRanger(faits, erreurs)); ensuite(faits, erreurs); return; }
        var r = a_faire[i];
        direRanger('Dépôt ' + (i + 1) + ' sur ' + a_faire.length + '…');
        envoyer(r).then(function (j) {
          var m = j.medias && j.medias[0];
          if (m) {
            r.media = m; faits++;
            var lien = document.createElement('a');
            lien.className = 'atelier__media';
            lien.href = m.url; lien.textContent = m.converti ? 'Dans la médiathèque (MP4)' : 'Dans la médiathèque';
            r.lien.parentNode.appendChild(lien);
          }
          suite(i + 1);
        }, function (e) { erreurs.push(r.nom + ' : ' + (e && e.message ? e.message : 'échec.')); suite(i + 1); });
      };
      suite(0);
    }
    if (ranger) ranger.addEventListener('click', function () {
      if (occupe) return;
      var a_faire = resultats.filter(function (r) { return r.blob && !r.media; });
      if (!a_faire.length) { direRanger('Rien à ranger : générez d\'abord.'); return; }
      occupe = true;
      if (generer) generer.disabled = true;
      rangerTout(a_faire, termine);
    });

    /* ---------- départ ---------- */
    var curseurDensite = champ('densite');
    if (curseurDensite) curseurDensite.value = String(versCurseur(DENSITE.defaut));   // le réglage du site, lu dans js/parametres.js
    majDensite();
    montrerSelon();
    instant = 8;
    dessinerApercu(0); majTemps();
    dire('');
    lire();
  });
})();
