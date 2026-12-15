/* ==========================================================================
   pupitre.js · comportements de l'interface. Sans bibliothèque.

   Tout passe par des attributs data- posés dans le HTML ; aucun script n'est
   écrit dans les pages (la politique de sécurité du contenu l'interdit).

     data-ouvrir-menu      bouton du menu, sur écran étroit ; data-fermer-menu : le voile qui le referme
     data-replier-menu     réduit le menu à ses pictogrammes, ou le déplie (écrans larges) ; le choix est retenu
     data-section          section du menu (<details>) : celles que l'on laisse ouvertes sont retenues
     data-bascule          bouton qui ouvre ou ferme la fenêtre flottante désignée (notifications, compte) ;
                           un clic ailleurs ou Échap la referme
     data-recherche        recherche de la barre du haut : résultats au fil de la saisie (ajax/recherche.php),
                           flèches et Entrée pour choisir, « / » pour y aller ; sans script, elle mène à la page de résultats
     data-notifs           centre de notifications : filtres par niveau (data-notifs-filtre)
     data-fermer-message   masque un message
     data-liste            liste ordonnable : lignes [data-ligne], modèle <template data-modele>,
                           bouton [data-ajouter] ; dans une ligne : data-monter, data-descendre,
                           data-retirer
     data-confirmer        demande une confirmation avant d'envoyer
     data-auto             envoie le formulaire dès que le champ change (filtres)
     data-tache            suit une tâche de fond et recharge la page quand elle est finie
     data-focal            réglage du point focal d'une image, au clic
     data-cocher           coche toutes les cases du formulaire qui portent ce nom
     data-filtrer-cases    champ de recherche : ne montre, dans la liste désignée, que les lignes [data-texte] qui contiennent la saisie
     data-couleur          formulaire d'une couleur : sélecteur, hexadécimal, RVB et CMJN accordés
     data-carte            carte du monde : en édition (data-carte-edition), le point [data-carte-point] se place
                           au clic ou se fait glisser, accordé aux champs latitude et longitude du formulaire
                           [data-carte-champs]
     data-annuaire         champ relié à l'annuaire : dit, au fil de la saisie, si le nom est celui d'une fiche
                           ou un nom nouveau (dont la fiche sera créée à l'enregistrement)
     data-glisser          conteneur dont les éléments [data-glisser-element] se réordonnent : à la souris ou au
                           doigt (par [data-poignee] s'il y en a une, sinon par l'élément), au clavier par
                           [data-glisser-avant] et [data-glisser-apres]. Les conteneurs d'un même groupe (la valeur
                           de l'attribut) s'échangent leurs éléments. [data-glisser-fige] : rien ne bouge.
                           Événements : « glisser:ordre » à chaque déplacement, « glisser:fin » au lâcher.
     data-composition      composition de l'accueil de la revue de presse : l'ordre et la largeur se règlent sur
                           la grille, le numéro d'ordre suit, tout s'enregistre aussitôt (ajax/presse.php)
     data-bord             tableau de bord : « mise en page » ([data-bord-edition]) rend ses blocs déplaçables ;
                           la disposition est enregistrée pour le compte (ajax/preferences.php)
     data-copier           copie dans le presse-papiers le texte désigné (une adresse à partager)
     data-gabarit          gabarit de visuel d'une publication : dessine le visuel à chaque format coché, selon le modèle
                           (annonce, retour, mois), à l'identité du site, et joint les images générées comme des fichiers
                           importés ; data-auto : tout se fait à l'ouverture de la page, une fois
     data-modele-apercu    aperçu du visuel d'un modèle de publication, au fil des réglages du formulaire
     data-copier-adresse   copie dans le presse-papiers ce que sert l'adresse donnée (le code HTML d'une lettre)
     data-vivant           formulaire POST (ou l'un de ses ancêtres) : l'envoi se fait en arrière-plan, puis seules les
                           zones désignées (sélecteurs séparés par des virgules) sont remplacées par leur nouvelle
                           version ; les messages paraissent en bas de l'écran, le compteur de notifications suit.
                           data-plein (formulaire ou bouton) : envoi ordinaire. Un formulaire de filtres (form.filtres,
                           GET) fait de même à chaque critère : ce qui le suit dans son conteneur est remplacé
     data-lot              formulaire d'actions en masse : ses cases à cocher (reliées par l'attribut form, du nom donné)
                           disent combien sont cochées ([data-lot-compte]) et ses boutons attendent une sélection
                           (tous, ou les seuls [data-lot-bouton] quand le formulaire porte aussi des boutons par ligne)
     data-tableau          tableau dont les en-têtes trient (th[data-tri] : texte, nombre, date) et filtrent
                           (th[data-filtre] : liste, texte) ; [data-tableau-chercher="#id"] cherche dans toutes les
                           colonnes, [data-tableau-bilan="#id"] dit combien de lignes restent. Valeur d'une cellule :
                           data-v, sinon son texte ; plusieurs valeurs d'un filtre « liste » : séparées par « | »
     data-ordre            liste dont l'ordre s'enregistre dès qu'on la réordonne (glisser-déposer ou flèches) : l'adresse
                           d'ajax/ à qui envoyer { ordre: [identifiants data-id] } ; [data-ordre-etat] dit où en est l'envoi
   ========================================================================== */
(function () {
  'use strict';

  var base = (document.querySelector('meta[name="base"]') || {}).content || '';
  var csrf = (document.querySelector('meta[name="csrf"]') || {}).content || '';

  function plusProche(n, selecteur) { return n && n.closest ? n.closest(selecteur) : null; }

  /* Un témoin de préférence d'interface : un an, limité à Pupitre. */
  function temoin(nom, valeur) {
    document.cookie = nom + '=' + encodeURIComponent(valeur) + '; path=' + (base || '/') + '; max-age=31536000; samesite=lax';
  }

  /* ---------- Menu : tiroir sur écran étroit, réduction sur écran large, sections retenues ---------- */
  var corps = document.body;
  var voile = document.querySelector('[data-fermer-menu]');
  var principal = document.querySelector('.principal');
  function menuOuvert(ouvert) {
    corps.classList.toggle('menu-ouvert', ouvert);
    if (voile) voile.hidden = !ouvert;
    if (principal && 'inert' in principal) principal.inert = ouvert;
    var b = document.querySelector('[data-ouvrir-menu]');
    if (b) b.setAttribute('aria-expanded', ouvert ? 'true' : 'false');
    if (ouvert) { var premier = document.querySelector('.menu a, .menu summary'); if (premier) premier.focus(); }
    else if (b && document.activeElement && plusProche(document.activeElement, '.lateral')) b.focus();
  }
  document.addEventListener('click', function (e) {
    if (plusProche(e.target, '[data-ouvrir-menu]')) { menuOuvert(!corps.classList.contains('menu-ouvert')); return; }
    if (plusProche(e.target, '[data-fermer-menu]')) { menuOuvert(false); return; }
    var replier = plusProche(e.target, '[data-replier-menu]');
    if (replier) {
      var reduit = corps.classList.toggle('menu-reduit');
      replier.setAttribute('aria-pressed', reduit ? 'true' : 'false');
      temoin('pupitre_lateral', reduit ? 'reduit' : '');
      return;
    }
    /* menu réduit : une section n'a pas la place de se déplier ; on rend d'abord sa largeur au menu */
    var section = plusProche(e.target, '.menu__section > summary');
    if (section && corps.classList.contains('menu-reduit') && window.matchMedia('(min-width: 64.0625rem)').matches) {
      e.preventDefault();
      corps.classList.remove('menu-reduit');
      temoin('pupitre_lateral', '');
      var r = document.querySelector('[data-replier-menu]');
      if (r) r.setAttribute('aria-pressed', 'false');
      section.parentNode.open = true;
      retenirSections();
    }
  });
  if (window.matchMedia) {
    var large = window.matchMedia('(min-width: 64.0625rem)');
    var surChangement = function () { if (large.matches && corps.classList.contains('menu-ouvert')) menuOuvert(false); };
    if (large.addEventListener) large.addEventListener('change', surChangement); else if (large.addListener) large.addListener(surChangement);
  }
  function retenirSections() {
    var ouvertes = Array.prototype.filter.call(document.querySelectorAll('[data-section]'), function (d) { return d.open; })
      .map(function (d) { return d.getAttribute('data-section'); });
    temoin('pupitre_menu', ouvertes.join('.'));
  }
  Array.prototype.forEach.call(document.querySelectorAll('[data-section]'), function (d) { d.addEventListener('toggle', retenirSections); });

  /* Le menu reste où on l'a laissé : sa position de défilement est retenue pour la session et reprise à la page suivante
     (gabarits/entete.php la repose avant le premier affichage). L'entrée de la page en cours reste toujours en vue. */
  var menuNav = document.querySelector('.menu');
  if (menuNav) {
    var cleMenu = 'pupitre-menu-defilement';
    var retenirMenu = function () { try { window.sessionStorage.setItem(cleMenu, String(Math.round(menuNav.scrollTop))); } catch (x) { /* stockage indisponible */ } };
    try {
      var hautMenu = parseInt(window.sessionStorage.getItem(cleMenu) || '', 10);
      if (hautMenu > 0 && Math.abs(menuNav.scrollTop - hautMenu) > 1) menuNav.scrollTop = hautMenu;
    } catch (x) { /* stockage indisponible */ }
    var courantMenu = menuNav.querySelector('[aria-current="page"]');
    if (courantMenu) {
      var rc = courantMenu.getBoundingClientRect(), rm = menuNav.getBoundingClientRect();
      if (rc.height && (rc.top < rm.top || rc.bottom > rm.bottom)) menuNav.scrollTop += rc.top - rm.top - (rm.height - rc.height) / 2;
    }
    var attenteMenu = 0;
    menuNav.addEventListener('scroll', function () { window.clearTimeout(attenteMenu); attenteMenu = window.setTimeout(retenirMenu, 120); }, { passive: true });
    menuNav.addEventListener('click', retenirMenu, true);
    window.addEventListener('pagehide', retenirMenu);
  }

  /* ---------- Fenêtres flottantes : une seule ouverte à la fois ---------- */
  function fermerFlottants(sauf) {
    Array.prototype.forEach.call(document.querySelectorAll('[data-bascule][aria-expanded="true"]'), function (b) {
      if (b === sauf) return;
      var cible = document.querySelector(b.getAttribute('data-bascule'));
      if (cible) cible.hidden = true;
      b.setAttribute('aria-expanded', 'false');
    });
  }
  document.addEventListener('click', function (e) {
    var b = plusProche(e.target, '[data-bascule]');
    if (b) {
      var cible = document.querySelector(b.getAttribute('data-bascule'));
      if (!cible) return;
      var ouvrir = cible.hidden;
      fermerFlottants(b);
      cible.hidden = !ouvrir;
      b.setAttribute('aria-expanded', ouvrir ? 'true' : 'false');
      if (ouvrir) { var premier = cible.querySelector('a, button'); if (premier) premier.focus({ preventScroll: true }); }
      return;
    }
    if (!plusProche(e.target, '.flottant')) fermerFlottants(null);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    var ouvert = document.querySelector('[data-bascule][aria-expanded="true"]');
    if (ouvert) { fermerFlottants(null); ouvert.focus(); return; }
    if (corps.classList.contains('menu-ouvert')) menuOuvert(false);
  });

  /* ---------- Messages ---------- */
  document.addEventListener('click', function (e) {
    var b = plusProche(e.target, '[data-fermer-message]');
    var m = b && plusProche(b, '.message');
    if (m) m.parentNode.removeChild(m);
  });

  /* ---------- Centre de notifications : filtres par niveau ---------- */
  /* par délégation : la fenêtre des notifications est remplacée quand une action se fait sans recharger la page */
  document.addEventListener('click', function (e) {
    var f = plusProche(e.target, '[data-notifs-filtre]');
    var centre = f && plusProche(f, '[data-notifs]');
    if (!centre) return;
    var vide = centre.querySelector('[data-notifs-vide]');
    var niveau = f.getAttribute('data-notifs-filtre');
    var vues = 0;
    Array.prototype.forEach.call(centre.querySelectorAll('[data-notifs-filtre]'), function (x) { x.setAttribute('aria-pressed', x === f ? 'true' : 'false'); });
    Array.prototype.forEach.call(centre.querySelectorAll('[data-niveau]'), function (n) {
      n.hidden = niveau !== '' && n.getAttribute('data-niveau') !== niveau;
      if (!n.hidden) vues++;
    });
    if (vide) vide.hidden = vues > 0 || !centre.querySelector('[data-niveau]');
  });

  /* ---------- Recherche de la barre du haut ---------- */
  (function () {
    var forme = document.querySelector('[data-recherche]');
    if (!forme) return;
    var champ = forme.querySelector('input[type="search"]');
    var boite = forme.querySelector('.recherche__resultats');
    var ouvrir = document.querySelector('[data-ouvrir-recherche]');
    var attente = 0, dernier = '', choisi = -1;
    function echapper(t) { var d = document.createElement('div'); d.textContent = String(t == null ? '' : t); return d.innerHTML; }
    function options() { return boite.querySelectorAll('[role="option"]'); }
    function fermer() { boite.hidden = true; champ.setAttribute('aria-expanded', 'false'); choisi = -1; }
    function choisir(i) {
      var o = options();
      if (!o.length) return;
      choisi = (i + o.length) % o.length;
      Array.prototype.forEach.call(o, function (x, n) { x.setAttribute('aria-selected', n === choisi ? 'true' : 'false'); });
      o[choisi].scrollIntoView({ block: 'nearest' });
      champ.setAttribute('aria-activedescendant', o[choisi].id);
    }
    function montrer(groupes, q) {
      var h = '', n = 0;
      groupes.forEach(function (g) {
        h += '<p class="recherche__groupe">' + echapper(g.titre) + '</p>';
        g.resultats.forEach(function (r) {
          h += '<a class="flottant__lien recherche__resultat" role="option" id="rech-' + (n++) + '" aria-selected="false" href="' + echapper(r.url) + '">'
            + (r.icone || '') + '<span>' + echapper(r.libelle) + (r.detail ? '<small>' + echapper(r.detail) + '</small>' : '') + '</span></a>';
        });
      });
      if (!n) h = '<p class="recherche__vide">Rien ne correspond à « ' + echapper(q) + ' ».</p>';
      var annonce = forme.querySelector('[data-recherche-annonce]');
      if (annonce) annonce.textContent = n ? n + (n > 1 ? ' résultats' : ' résultat') : 'Aucun résultat';
      boite.innerHTML = h;
      boite.hidden = false;
      champ.setAttribute('aria-expanded', 'true');
      champ.removeAttribute('aria-activedescendant');
      choisi = -1;
    }
    function chercher() {
      var q = champ.value.trim();
      if (q.length < 2) { fermer(); dernier = ''; return; }
      if (q === dernier) { boite.hidden = false; return; }
      dernier = q;
      fetch(base + '/ajax/recherche.php?q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) { if (champ.value.trim() === q) montrer(d.groupes || [], q); })
        .catch(function () { /* la touche Entrée mène toujours à la page de résultats */ });
    }
    champ.addEventListener('input', function () { window.clearTimeout(attente); attente = window.setTimeout(chercher, 180); });
    champ.addEventListener('focus', function () { if (champ.value.trim().length >= 2) chercher(); });
    champ.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); if (boite.hidden) chercher(); else choisir(choisi + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); if (!boite.hidden) choisir(choisi - 1); }
      else if (e.key === 'Enter' && choisi >= 0 && !boite.hidden) { e.preventDefault(); var o = options()[choisi]; if (o) window.location.href = o.getAttribute('href'); }
      else if (e.key === 'Escape') { if (!boite.hidden) { e.stopPropagation(); fermer(); } else champ.blur(); }
    });
    document.addEventListener('click', function (e) {
      if (plusProche(e.target, '[data-ouvrir-recherche]')) {
        var ouvert = corps.classList.toggle('recherche-ouverte');
        ouvrir.setAttribute('aria-expanded', ouvert ? 'true' : 'false');
        if (ouvert) champ.focus(); else fermer();
        return;
      }
      if (!plusProche(e.target, '[data-recherche]')) fermer();
    });
    /* « / » mène à la recherche, sauf pendant une saisie */
    document.addEventListener('keydown', function (e) {
      if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey) return;
      var t = e.target;
      if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) return;
      e.preventDefault();
      if (ouvrir && window.getComputedStyle(forme).display === 'none') { corps.classList.add('recherche-ouverte'); ouvrir.setAttribute('aria-expanded', 'true'); }
      champ.focus();
      champ.select();
    });
  })();

  /* ---------- Listes ordonnables ---------- */
  function numeroter(liste) {
    Array.prototype.forEach.call(liste.querySelectorAll(':scope > [data-lignes] > [data-ligne]'), function (l, i) {
      var r = l.querySelector('[data-rang]');
      if (r) r.textContent = String(i + 1);
    });
  }
  Array.prototype.forEach.call(document.querySelectorAll('[data-liste]'), numeroter);
  document.addEventListener('click', function (e) {
    var ajouter = plusProche(e.target, '[data-ajouter]');
    if (ajouter) {
      var liste = plusProche(ajouter, '[data-liste]');
      var modele = liste && liste.querySelector(':scope > template[data-modele]');
      var zone = liste && liste.querySelector(':scope > [data-lignes]');
      if (!modele || !zone) return;
      var n = parseInt(liste.getAttribute('data-suivant') || '0', 10);
      liste.setAttribute('data-suivant', String(n + 1));
      var boite = document.createElement('div');
      boite.innerHTML = modele.innerHTML.replace(/__i__/g, 'n' + n);
      var ligne = boite.firstElementChild;
      zone.appendChild(ligne);
      numeroter(liste);
      var premier = ligne.querySelector('input:not([type="hidden"]), textarea, select');
      if (premier) premier.focus();
      return;
    }
    var outil = plusProche(e.target, '[data-monter], [data-descendre], [data-retirer]');
    if (!outil) return;
    var l = plusProche(outil, '[data-ligne]');
    var parent = l && l.parentNode;
    if (!parent) return;
    if (outil.hasAttribute('data-retirer')) {
      var suivant = l.nextElementSibling || l.previousElementSibling;
      parent.removeChild(l);
      var cible = suivant && suivant.querySelector('[data-retirer]');
      if (cible) cible.focus(); else { var a = plusProche(parent, '[data-liste]'); a = a && a.querySelector('[data-ajouter]'); if (a) a.focus(); }
    } else if (outil.hasAttribute('data-monter') && l.previousElementSibling) {
      parent.insertBefore(l, l.previousElementSibling);
      outil.focus();
    } else if (outil.hasAttribute('data-descendre') && l.nextElementSibling) {
      parent.insertBefore(l.nextElementSibling, l);
      outil.focus();
    }
    var li = plusProche(parent, '[data-liste]');
    if (li) numeroter(li);
  });

  /* ---------- Confirmation, envoi automatique ---------- */
  document.addEventListener('submit', function (e) {
    var b = e.submitter && e.submitter.getAttribute('data-confirmer') ? e.submitter : null;
    var message = b ? b.getAttribute('data-confirmer') : e.target.getAttribute('data-confirmer');
    if (message && !window.confirm(message)) e.preventDefault();
  });
  document.addEventListener('change', function (e) {
    var c = e.target;
    if (!c.hasAttribute || !c.hasAttribute('data-auto') || !c.form) return;
    if (filtresVivants(c.form)) return;                       // un formulaire de filtres suit déjà chaque critère, sans recharger
    if (c.form.requestSubmit) c.form.requestSubmit(); else c.form.submit();
  });

  /* ---------- Pages vivantes : envoyer un formulaire ou filtrer une liste sans recharger la page ---------- */
  /* L'écran reste du HTML rendu par le serveur. Après l'envoi (ou à chaque critère d'un filtre), la même page est
     demandée en arrière-plan et seules les zones désignées sont remplacées par leur nouvelle version : compteurs,
     listes, tuiles. Sans script, ou si quoi que ce soit échoue, tout se passe comme avant : la page se recharge. */
  var analyseur = window.DOMParser ? new DOMParser() : null;
  var pageCourante = corps.getAttribute('data-page') || '';
  var TOUJOURS = '[data-vivant-toujours]';
  function vivantPossible() { return !!(analyseur && window.fetch && window.FormData && window.URLSearchParams); }
  function lirePage(texte) { return analyseur.parseFromString(texte, 'text/html'); }
  function selecteurs(liste) { return String(liste || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean); }
  /* Remplace chaque zone désignée par sa version de « doc ». Faux, sans rien toucher, si une zone ne s'y retrouve pas en même nombre. */
  function remplacerZones(doc, liste) {
    var paires = [];
    for (var k = 0; k < liste.length; k++) {
      var ici = document.querySelectorAll(liste[k]), la = doc.querySelectorAll(liste[k]);
      if (ici.length !== la.length) return false;
      for (var i = 0; i < ici.length; i++) paires.push([ici[i], la[i]]);
    }
    paires.forEach(function (p) {
      if (!document.documentElement.contains(p[0])) return;         // déjà partie avec une zone qui la contenait
      var neuf = document.importNode(p[1], true);
      // ce qui était déplié le reste, si la zone garde la même forme
      var avant = p[0].querySelectorAll('details'), apres = neuf.querySelectorAll('details');
      if (avant.length === apres.length) for (var d = 0; d < avant.length; d++) if (avant[d].open) apres[d].open = true;
      p[0].parentNode.replaceChild(neuf, p[0]);
      signaler(neuf, 'pupitre:remplace');
    });
    return true;
  }
  /* Les messages de la page reçue paraissent en bas de l'écran, là où l'on travaille : la page n'a pas bougé. */
  var volants = null;
  function direMessages(doc) {
    var neufs = doc.querySelectorAll('main.contenu > .message--compose');
    if (!neufs.length) return;
    if (!volants) {
      volants = document.createElement('div');
      volants.className = 'messages-volants';
      volants.setAttribute('aria-live', 'polite');
      document.body.appendChild(volants);
    }
    Array.prototype.forEach.call(neufs, function (m) {
      var c = document.importNode(m, true);
      volants.appendChild(c);
      if (!c.classList.contains('message--erreur')) window.setTimeout(function () { if (c.parentNode) c.parentNode.removeChild(c); }, 7000);
    });
  }
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented || !f || !f.getAttribute || !vivantPossible()) return;
    if (String(f.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
    var bouton = e.submitter || null;
    var zone = plusProche(f, '[data-vivant]');
    if (!zone || f.hasAttribute('data-plein') || (bouton && bouton.hasAttribute('data-plein'))) return;
    e.preventDefault();
    if (f.classList.contains('est-en-cours')) return;                 // un envoi à la fois
    var donnees = new FormData(f);
    if (bouton && bouton.name) donnees.append(bouton.name, bouton.value);
    var liste = selecteurs(zone.getAttribute('data-vivant')).concat([TOUJOURS]);
    f.classList.add('est-en-cours');
    fetch(f.getAttribute('action') || window.location.href, { method: 'POST', body: donnees, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) {
        if (!r.ok) throw new Error('HTTP ' + r.status);
        var arrivee = new URL(r.url, window.location.href);
        // l'action mène à un autre écran (ouvrir une fiche, par exemple) : on y va
        if ((arrivee.searchParams.get('page') || pageCourante) !== pageCourante || !/\/index\.php$/.test(arrivee.pathname)) { window.location.href = r.url; return null; }
        return r.text();
      })
      .then(function (texte) {
        if (texte === null) return;
        var doc = lirePage(texte);
        if (!remplacerZones(doc, liste)) { window.location.reload(); return; }
        direMessages(doc);
      })
      .catch(function () { window.location.reload(); })
      .then(function () { f.classList.remove('est-en-cours'); });
  });

  /* Filtres : la liste suit chaque critère. Ce qui suit le formulaire dans son conteneur est remplacé (ou les zones de
     son data-vivant) ; si ses propres champs changent (une période « entre deux dates » fait naître deux champs), lui aussi. */
  function filtresVivants(form) {
    return vivantPossible() && form.classList && form.classList.contains('filtres') && String(form.getAttribute('method') || 'get').toLowerCase() === 'get' && !form.hasAttribute('data-plein');
  }
  function suivants(n) { var l = []; while ((n = n.nextElementSibling)) l.push(n); return l; }
  function nomsDe(form) { return Array.prototype.map.call(form.elements, function (c) { return c.name + ':' + c.type; }).join(','); }
  var tourFiltre = 0, attenteFiltre = 0;
  function filtrer(form, champ) {
    var params = new URLSearchParams(new FormData(form));
    var adresse = (form.getAttribute('action') || window.location.pathname) + '?' + params.toString();
    var tour = ++tourFiltre;
    form.classList.add('est-en-cours');
    fetch(adresse, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
      .then(function (texte) {
        if (tour !== tourFiltre) return;                              // une saisie plus récente est partie depuis
        var doc = lirePage(texte);
        var rang = Array.prototype.indexOf.call(document.querySelectorAll('form.filtres'), form);
        var la = doc.querySelectorAll('form.filtres')[rang];
        if (!la) throw new Error('formulaire absent');
        var zones = selecteurs(form.getAttribute('data-vivant'));
        if (zones.length) { if (!remplacerZones(doc, zones)) throw new Error('zones'); }
        else {
          suivants(form).forEach(function (n) { n.parentNode.removeChild(n); });
          suivants(la).forEach(function (n) { var c = document.importNode(n, true); form.parentNode.appendChild(c); signaler(c, 'pupitre:remplace'); });
        }
        if (nomsDe(la) !== nomsDe(form)) {
          var nom = champ && champ.name;
          form.innerHTML = la.innerHTML;
          var retour = nom ? form.querySelector('[name="' + nom + '"]') : null;
          if (retour) retour.focus();
        }
        try { window.history.replaceState(null, '', adresse); } catch (x) { /* l'adresse reste : sans importance */ }
      })
      .catch(function () { if (tour === tourFiltre) form.submit(); })
      .then(function () { if (tour === tourFiltre) form.classList.remove('est-en-cours'); });
  }
  function marquerFiltres(racine) {
    if (racine.matches && racine.matches('form.filtres') && filtresVivants(racine)) racine.classList.add('filtres--vivant');
    Array.prototype.forEach.call(racine.querySelectorAll('form.filtres'), function (f) { if (filtresVivants(f)) f.classList.add('filtres--vivant'); });
  }
  marquerFiltres(document);
  document.addEventListener('pupitre:remplace', function (e) { marquerFiltres(e.target); });
  document.addEventListener('change', function (e) {
    var c = e.target;
    if (!c || !c.form || !filtresVivants(c.form) || c.type === 'search' || c.type === 'text') return;
    filtrer(c.form, c);
  });
  document.addEventListener('input', function (e) {
    var c = e.target;
    if (!c || !c.form || !filtresVivants(c.form) || (c.type !== 'search' && c.type !== 'text')) return;
    window.clearTimeout(attenteFiltre);
    attenteFiltre = window.setTimeout(function () { filtrer(c.form, c); }, 320);
  });
  document.addEventListener('submit', function (e) {
    if (e.defaultPrevented || !filtresVivants(e.target)) return;
    e.preventDefault();
    window.clearTimeout(attenteFiltre);
    filtrer(e.target, document.activeElement);
  });

  /* ---------- Actions en masse : des cases reliées à un formulaire (attribut form), des boutons qui attendent une sélection ---------- */
  function casesDe(form, nom) {
    return Array.prototype.filter.call(form.elements, function (c) { return c.type === 'checkbox' && (!nom || c.name === nom) && !c.disabled && !(c.closest && c.closest('tr[hidden]')); });
  }
  function majLot(form) {
    var cases = casesDe(form, form.getAttribute('data-lot'));
    var n = cases.filter(function (c) { return c.checked; }).length;
    Array.prototype.forEach.call(form.querySelectorAll('[data-lot-compte]'), function (x) {
      var e = x.getAttribute('data-lot-compte') === 'f' ? 'e' : '';
      x.textContent = n ? n + (n > 1 ? ' coché' + e + 's' : ' coché' + e) : 'rien de coché';
    });
    /* [data-lot-bouton] : seuls ces boutons attendent une sélection (un formulaire qui porte aussi des boutons par ligne) */
    var boutons = form.querySelectorAll('[data-lot-bouton]');
    if (!boutons.length) boutons = form.querySelectorAll('button[type="submit"]');
    Array.prototype.forEach.call(boutons, function (b) { b.disabled = !n; });
    var tout = form.querySelector('[data-cocher]');
    if (tout) { tout.textContent = (cases.length && n === cases.length) ? 'Tout décocher' : 'Tout cocher'; tout.disabled = !cases.length; }
  }
  function majLots(racine) {
    if (racine.matches && racine.matches('form[data-lot]')) majLot(racine);
    Array.prototype.forEach.call(racine.querySelectorAll('form[data-lot]'), majLot);
    // une case remplacée garde son formulaire (attribut form) : ses compteurs se refont aussi
    Array.prototype.forEach.call(racine.querySelectorAll('input[type="checkbox"][form]'), function (c) { if (c.form && c.form.hasAttribute('data-lot')) majLot(c.form); });
  }
  document.addEventListener('change', function (e) {
    var c = e.target;
    if (c && c.type === 'checkbox' && c.form && c.form.hasAttribute('data-lot')) majLot(c.form);
  });
  majLots(document);
  document.addEventListener('pupitre:remplace', function (e) { majLots(e.target); });

  /* ---------- Suivi d'une tâche de fond ---------- */
  function suivreTaches(racine) {
    var boites = Array.prototype.slice.call(racine.querySelectorAll('[data-tache]:not([data-finie])'));
    if (racine.matches && racine.matches('[data-tache]:not([data-finie])')) boites.push(racine);
    boites.forEach(suivreTache);
  }
  document.addEventListener('pupitre:remplace', function (e) { suivreTaches(e.target); });
  function suivreTache(boite) {
    if (boite.__suivie) return;
    boite.__suivie = true;
    var id = boite.getAttribute('data-tache');
    var barre = boite.querySelector('.tache__barre span');
    var message = boite.querySelector('.tache__message');
    function suivre() {
      fetch(base + '/ajax/tache.php?id=' + encodeURIComponent(id), { credentials: 'same-origin', headers: { 'X-CSRF': csrf } })
        .then(function (r) { return r.json(); })
        .then(function (t) {
          if (t.erreur) { message.textContent = t.erreur; return; }
          barre.style.width = t.avancement + '%';
          message.textContent = t.message;
          if (t.statut === 'terminee' || t.statut === 'echec') { window.setTimeout(function () { window.location.reload(); }, 700); return; }
          window.setTimeout(suivre, 2000);
        })
        .catch(function () { window.setTimeout(suivre, 4000); });
    }
    window.setTimeout(suivre, 1200);
  }
  suivreTaches(document);

  /* ---------- Tout cocher, tout décocher ---------- */
  /* les cases du formulaire du bouton qui portent ce nom, y compris celles qui lui sont reliées de loin (attribut form) */
  document.addEventListener('click', function (e) {
    var b = plusProche(e.target, '[data-cocher]');
    if (!b || !b.form) return;
    var cases = casesDe(b.form, b.getAttribute('data-cocher'));
    var tout = cases.length > 0 && cases.every(function (c) { return c.checked; });
    cases.forEach(function (c) { c.checked = !tout; });
    if (b.form.hasAttribute('data-lot')) majLot(b.form);
    else if (b.hasAttribute('data-cocher-libelle')) b.textContent = tout ? 'Tout cocher' : 'Tout décocher';
  });

  /* ---------- Tableaux : tri et filtre par les en-têtes ---------- */
  /* Le tri et les filtres se font dans la page, sur les lignes déjà là : rien n'est rechargé. Trois clics sur un en-tête :
     croissant, décroissant, ordre d'origine. L'état est retenu pour la session et repris quand le tableau est remplacé. */
  var PICTO_FILTRE = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M3 5h18l-7 8.5V19l-4 2v-7.5z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>';
  function sansAccent(s) { s = String(s).toLowerCase(); return s.normalize ? s.normalize('NFD').replace(/[̀-ͯ]/g, '') : s; }
  function valeurDe(td) { return td ? (td.hasAttribute('data-v') ? td.getAttribute('data-v') : td.textContent.replace(/\s+/g, ' ').trim()) : ''; }
  /* la valeur qu'un filtre « liste » regarde : data-f s'il existe (l'année d'une date, les états d'une ligne), sinon la valeur de tri */
  function filtreDe(td) { return td && td.hasAttribute('data-f') ? td.getAttribute('data-f') : valeurDe(td); }
  function installerTableau(table) {
    if (table.__tableau || !table.tHead || !table.tBodies[0]) return;
    table.__tableau = true;
    var cle = 'pupitre-tableau-' + (table.getAttribute('data-tableau') || table.id || pageCourante);
    var etat = { tri: null, sens: 1, filtres: {}, q: '' };
    try { var memo = JSON.parse(window.sessionStorage.getItem(cle) || 'null'); if (memo && typeof memo === 'object') etat = { tri: memo.tri, sens: memo.sens === -1 ? -1 : 1, filtres: memo.filtres || {}, q: memo.q || '' }; } catch (x) { /* état illisible : on repart de rien */ }
    var corpsT = table.tBodies[0];
    var entetes = Array.prototype.slice.call(table.tHead.rows[0].cells);
    var lignes = Array.prototype.slice.call(corpsT.rows);
    lignes.forEach(function (tr, i) { tr.__rang = i; });
    var chercher = table.id ? document.querySelector('[data-tableau-chercher="#' + table.id + '"]') : null;
    var bilan = table.id ? document.querySelector('[data-tableau-bilan="#' + table.id + '"]') : null;
    if (etat.tri !== null && !(entetes[etat.tri] && entetes[etat.tri].hasAttribute('data-tri'))) etat.tri = null;
    Object.keys(etat.filtres).forEach(function (c) { if (!(entetes[c] && entetes[c].hasAttribute('data-filtre'))) delete etat.filtres[c]; });
    if (chercher && chercher.value && !etat.q) etat.q = chercher.value;       // une recherche venue de l'adresse (?q=)
    else if (chercher) chercher.value = etat.q;

    entetes.forEach(function (th, c) {
      var tri = th.getAttribute('data-tri'), filtre = th.getAttribute('data-filtre');
      if (!tri && !filtre) return;
      var libelle = th.textContent.replace(/\s+/g, ' ').trim();
      th.textContent = '';
      var boite = document.createElement('span');
      boite.className = 'entete';
      var nom;
      if (tri) {
        nom = document.createElement('button');
        nom.type = 'button';
        nom.className = 'entete__tri';
        nom.title = 'Trier par « ' + libelle + ' » : croissant, décroissant, puis l\'ordre d\'origine';
        nom.innerHTML = '<span></span><span class="entete__fleche" aria-hidden="true"></span>';
        nom.firstChild.textContent = libelle;
        nom.addEventListener('click', function () {
          if (etat.tri !== c) { etat.tri = c; etat.sens = 1; }
          else if (etat.sens === 1) etat.sens = -1;
          else { etat.tri = null; etat.sens = 1; }
          appliquer();
        });
      } else { nom = document.createElement('span'); nom.textContent = libelle; }
      boite.appendChild(nom);
      if (filtre) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'entete__filtre';
        b.setAttribute('aria-expanded', 'false');
        b.setAttribute('aria-label', 'Filtrer la colonne « ' + libelle + ' »');
        b.title = 'Filtrer « ' + libelle + ' »';
        b.innerHTML = PICTO_FILTRE;
        b.addEventListener('click', function (e) { e.stopPropagation(); ouvrirVolet(th, c, filtre, libelle, b); });
        boite.appendChild(b);
      }
      th.appendChild(boite);
    });

    var volet = null;
    function fermerVolet() {
      if (!volet) return;
      volet.bouton.setAttribute('aria-expanded', 'false');
      if (volet.noeud.parentNode) volet.noeud.parentNode.removeChild(volet.noeud);
      volet = null;
    }
    function ouvrirVolet(th, c, type, libelle, bouton) {
      var deja = volet && volet.c === c;
      fermerVolet();
      if (deja) return;
      var n = document.createElement('div');
      n.className = 'entete__volet';
      n.setAttribute('role', 'group');
      n.setAttribute('aria-label', 'Filtre de la colonne « ' + libelle + ' »');
      var f = etat.filtres[c] || { type: type, valeurs: [], texte: '' };
      if (type === 'texte') {
        var champ = document.createElement('input');
        champ.type = 'search';
        champ.placeholder = 'contient…';
        champ.value = f.texte || '';
        champ.setAttribute('aria-label', 'La colonne « ' + libelle + ' » contient');
        champ.addEventListener('input', function () { etat.filtres[c] = { type: 'texte', texte: champ.value }; if (!champ.value) delete etat.filtres[c]; appliquer(); });
        n.appendChild(champ);
      } else {
        var comptes = {};
        lignes.forEach(function (tr) { filtreDe(tr.cells[c]).split('|').forEach(function (v) { v = v.trim(); if (v !== '') comptes[v] = (comptes[v] || 0) + 1; }); });
        var valeurs = Object.keys(comptes).sort(function (a, b2) { return sansAccent(a).localeCompare(sansAccent(b2), 'fr', { numeric: true }); });
        if (!valeurs.length) { var rien = document.createElement('p'); rien.className = 'discret'; rien.textContent = 'Rien à filtrer.'; n.appendChild(rien); }
        valeurs.forEach(function (v) {
          var l = document.createElement('label');
          var caseV = document.createElement('input');
          caseV.type = 'checkbox';
          caseV.checked = (f.valeurs || []).indexOf(v) >= 0;
          caseV.addEventListener('change', function () {
            var choisies = Array.prototype.filter.call(n.querySelectorAll('input[type="checkbox"]'), function (x) { return x.checked; }).map(function (x) { return x.value; });
            if (choisies.length) etat.filtres[c] = { type: 'liste', valeurs: choisies }; else delete etat.filtres[c];
            appliquer();
          });
          caseV.value = v;
          l.appendChild(caseV);
          l.appendChild(document.createTextNode(' ' + v + ' '));
          var k = document.createElement('span');
          k.className = 'discret';
          k.textContent = String(comptes[v]);
          l.appendChild(k);
          n.appendChild(l);
        });
      }
      var tout = document.createElement('button');
      tout.type = 'button';
      tout.className = 'bouton bouton--petit';
      tout.textContent = 'Tout montrer';
      tout.addEventListener('click', function () { delete etat.filtres[c]; fermerVolet(); appliquer(); bouton.focus(); });
      n.appendChild(tout);
      n.addEventListener('click', function (e) { e.stopPropagation(); });
      n.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.stopPropagation(); fermerVolet(); bouton.focus(); } });
      th.appendChild(n);
      bouton.setAttribute('aria-expanded', 'true');
      volet = { noeud: n, c: c, bouton: bouton };
      var premier = n.querySelector('input');
      if (premier) premier.focus();
    }
    document.addEventListener('click', function () { fermerVolet(); });

    function cleTri(tr, c, type) {
      var v = valeurDe(tr.cells[c]);
      if (type === 'nombre') { var x = parseFloat(String(v).replace(/\s/g, '').replace(',', '.')); return isNaN(x) ? null : x; }
      return v === '' ? null : (type === 'date' ? v : sansAccent(v));
    }
    function appliquer() {
      var q = sansAccent(etat.q || '').trim();
      var vues = 0;
      lignes.forEach(function (tr) {
        var ok = true;
        Object.keys(etat.filtres).forEach(function (c) {
          if (!ok) return;
          var f = etat.filtres[c];
          if (f.type === 'liste') {
            var siennes = filtreDe(tr.cells[c]).split('|').map(function (v) { return v.trim(); });
            if (f.valeurs && f.valeurs.length && !f.valeurs.some(function (v) { return siennes.indexOf(v) >= 0; })) ok = false;
          } else if (f.texte && sansAccent(tr.cells[c] ? tr.cells[c].textContent : '').indexOf(sansAccent(f.texte)) < 0) ok = false;
        });
        if (ok && q && sansAccent(tr.textContent).indexOf(q) < 0) ok = false;
        tr.hidden = !ok;
        if (ok) vues++;
        // une ligne que le filtre cache est décochée : une action en masse ne touche jamais ce qu'on ne voit pas
        if (!ok) Array.prototype.forEach.call(tr.querySelectorAll('input[type="checkbox"][form]'), function (c) {
          if (c.checked) { c.checked = false; if (c.form && c.form.hasAttribute('data-lot')) majLot(c.form); }
        });
      });
      var ordre = lignes.slice();
      if (etat.tri !== null) {
        var type = entetes[etat.tri].getAttribute('data-tri'), c = etat.tri, sens = etat.sens;
        ordre.sort(function (a, b) {
          var x = cleTri(a, c, type), y = cleTri(b, c, type);
          if (x === null || y === null) return x === y ? a.__rang - b.__rang : (x === null ? 1 : -1);     // les vides à la fin, dans les deux sens
          var d = type === 'nombre' ? x - y : (type === 'date' ? (x < y ? -1 : x > y ? 1 : 0) : x.localeCompare(y, 'fr', { numeric: true }));
          return d ? d * sens : a.__rang - b.__rang;
        });
      } else ordre.sort(function (a, b) { return a.__rang - b.__rang; });
      ordre.forEach(function (tr) { corpsT.appendChild(tr); });
      entetes.forEach(function (th, c) {
        if (th.hasAttribute('data-tri')) th.setAttribute('aria-sort', etat.tri === c ? (etat.sens === 1 ? 'ascending' : 'descending') : 'none');
        th.classList.toggle('est-filtree', !!etat.filtres[c]);
      });
      var actifs = Object.keys(etat.filtres).length > 0 || q !== '';
      table.classList.toggle('est-triee', etat.tri !== null || actifs);
      if (bilan) {
        bilan.textContent = '';
        if (actifs || etat.tri !== null) {
          bilan.appendChild(document.createTextNode((actifs ? vues + ' sur ' + lignes.length + (lignes.length > 1 ? ' lignes' : ' ligne') : lignes.length + (lignes.length > 1 ? ' lignes' : ' ligne') + ', triées') + ' · '));
          var raz = document.createElement('button');
          raz.type = 'button';
          raz.className = 'lien-bouton';
          raz.textContent = actifs ? 'Effacer les filtres et le tri' : 'Revenir à l\'ordre d\'origine';
          raz.addEventListener('click', function () { etat = { tri: null, sens: 1, filtres: {}, q: '' }; if (chercher) chercher.value = ''; fermerVolet(); appliquer(); });
          bilan.appendChild(raz);
        }
      }
      try { window.sessionStorage.setItem(cle, JSON.stringify(etat)); } catch (x) { /* stockage indisponible */ }
    }
    if (chercher && !chercher.__tableau) {
      chercher.__tableau = true;
      chercher.addEventListener('input', function () { var t = document.querySelector(chercher.getAttribute('data-tableau-chercher')); if (t && t.__chercher) t.__chercher(chercher.value); });
      if (chercher.form) chercher.form.addEventListener('submit', function (e) { e.preventDefault(); });
    }
    table.__chercher = function (v) { etat.q = v; appliquer(); };
    appliquer();
  }
  function installerTableaux(racine) {
    if (racine.matches && racine.matches('table[data-tableau]')) installerTableau(racine);
    Array.prototype.forEach.call(racine.querySelectorAll('table[data-tableau]'), installerTableau);
  }
  installerTableaux(document);
  document.addEventListener('pupitre:remplace', function (e) { installerTableaux(e.target); });

  /* ---------- Chercher dans une liste de cases ---------- */
  document.addEventListener('input', function (e) {
    var champ = e.target && e.target.hasAttribute && e.target.hasAttribute('data-filtrer-cases') ? e.target : null;
    if (!champ) return;
    var liste = document.querySelector(champ.getAttribute('data-filtrer-cases'));
    if (!liste) return;
    var q = champ.value.trim().toLowerCase();
    Array.prototype.forEach.call(liste.querySelectorAll('[data-texte]'), function (li) {
      var coche = li.querySelector('input[type="checkbox"]');
      li.hidden = q !== '' && li.getAttribute('data-texte').indexOf(q) < 0 && !(coche && coche.checked);
    });
  });

  /* ---------- Couleur : sélecteur, hexadécimal, RVB et CMJN accordés ---------- */
  /* La valeur de référence est l'hexadécimal (sRVB). Le CMJN est converti sans profil
     colorimétrique : c'est une approximation, annoncée comme telle sur l'écran. */
  Array.prototype.forEach.call(document.querySelectorAll('[data-couleur]'), function (forme) {
    var hex = forme.querySelector('[data-couleur-hex]');
    var nuancier = forme.querySelector('[data-couleur-nuancier]');
    var rvb = forme.querySelectorAll('[data-couleur-rvb]');
    var cmjn = forme.querySelectorAll('[data-couleur-cmjn]');
    var apercu = document.querySelector('[data-couleur-apercu]');
    if (!hex) return;
    function borne(n, max) { n = Math.round(Number(n)); return isNaN(n) ? 0 : Math.max(0, Math.min(max, n)); }
    function lireHex(s) {
      s = String(s).trim().replace(/^#/, '').toLowerCase();
      if (/^[0-9a-f]{3}$/.test(s)) s = s[0] + s[0] + s[1] + s[1] + s[2] + s[2];
      return /^[0-9a-f]{6}$/.test(s) ? [parseInt(s.slice(0, 2), 16), parseInt(s.slice(2, 4), 16), parseInt(s.slice(4, 6), 16)] : null;
    }
    function versHex(c) { return '#' + c.map(function (n) { return ('0' + borne(n, 255).toString(16)).slice(-2); }).join(''); }
    function versCmjn(c) {
      var r = c[0] / 255, v = c[1] / 255, b = c[2] / 255, n = 1 - Math.max(r, v, b);
      if (n >= 1) return [0, 0, 0, 100];
      return [(1 - r - n) / (1 - n), (1 - v - n) / (1 - n), (1 - b - n) / (1 - n), n].map(function (x) { return Math.round(x * 100); });
    }
    function depuisCmjn(k) {
      var n = k[3] / 100;
      return [0, 1, 2].map(function (i) { return Math.round(255 * (1 - k[i] / 100) * (1 - n)); });
    }
    /* Pose une couleur partout, sauf dans le champ d'où elle vient (on n'écrase pas une saisie en cours). */
    function poser(c, source) {
      var h = versHex(c);
      if (source !== 'hex') hex.value = h;
      if (nuancier && source !== 'nuancier') nuancier.value = h;
      if (source !== 'rvb') Array.prototype.forEach.call(rvb, function (champ, i) { champ.value = c[i]; });
      if (source !== 'cmjn') { var k = versCmjn(c); Array.prototype.forEach.call(cmjn, function (champ, i) { champ.value = k[i]; }); }
      if (apercu) apercu.style.background = h;
      Array.prototype.forEach.call(forme.querySelectorAll('[data-couleur-choisir]'), function (b) {
        b.setAttribute('aria-pressed', b.getAttribute('data-couleur-choisir').toLowerCase() === h ? 'true' : 'false');
      });
    }
    hex.addEventListener('input', function () { var c = lireHex(hex.value); if (c) poser(c, 'hex'); });
    hex.addEventListener('change', function () { var c = lireHex(hex.value); if (c) poser(c, ''); });
    if (nuancier) nuancier.addEventListener('input', function () { var c = lireHex(nuancier.value); if (c) poser(c, 'nuancier'); });
    Array.prototype.forEach.call(rvb, function (champ) {
      champ.addEventListener('input', function () { poser(Array.prototype.map.call(rvb, function (x) { return borne(x.value, 255); }), 'rvb'); });
    });
    Array.prototype.forEach.call(cmjn, function (champ) {
      champ.addEventListener('input', function () { poser(depuisCmjn(Array.prototype.map.call(cmjn, function (x) { return borne(x.value, 100); })), 'cmjn'); });
    });
    forme.addEventListener('click', function (e) {
      var b = plusProche(e.target, '[data-couleur-choisir]');
      if (!b) return;
      var c = lireHex(b.getAttribute('data-couleur-choisir'));
      if (c) poser(c, '');
    });
    var depart = lireHex(hex.value);
    if (depart) poser(depart, 'hex');
  });

  /* ---------- Carte du monde : placer un point ---------- */
  /* La projection est celle du site (équirectangulaire, de 170° O à 190° E) : x et y du cadre
     ↔ longitude et latitude. Le point suit les champs, les champs suivent le point. */
  Array.prototype.forEach.call(document.querySelectorAll('[data-carte][data-carte-edition]'), function (boite) {
    var svg = boite.querySelector('svg');
    var point = boite.querySelector('[data-carte-point]');
    var forme = document.querySelector('[data-carte-champs]');
    if (!svg || !point || !forme) return;
    var lat = forme.querySelector('[name="latitude"]'), lon = forme.querySelector('[name="longitude"]');
    if (!lat || !lon) return;
    var d = boite.dataset;
    var lon0 = parseFloat(d.lon0), lon1 = parseFloat(d.lon1), lat0 = parseFloat(d.lat0), lat1 = parseFloat(d.lat1), L = parseFloat(d.l), H = parseFloat(d.h);
    function nombre(champ) { var x = parseFloat(String(champ.value).replace(',', '.')); return isFinite(x) ? x : null; }
    function placer() {
      var a = nombre(lat), o = nombre(lon);
      if (a === null || o === null) { point.setAttribute('hidden', ''); return; }
      if (o < lon0) o += 360;
      point.removeAttribute('hidden');
      point.setAttribute('transform', 'translate(' + ((o - lon0) / (lon1 - lon0) * L).toFixed(2) + ' ' + ((lat1 - a) / (lat1 - lat0) * H).toFixed(2) + ')');
    }
    function depuisEcran(e) {
      var r = svg.getBoundingClientRect();
      var x = Math.max(0, Math.min(1, (e.clientX - r.left) / r.width)), y = Math.max(0, Math.min(1, (e.clientY - r.top) / r.height));
      var o = lon0 + x * (lon1 - lon0), a = lat1 - y * (lat1 - lat0);
      if (o > 180) o -= 360;
      lat.value = a.toFixed(2);
      lon.value = o.toFixed(2);
      var v = forme.querySelector('[name="verifie"]');
      if (v) v.checked = false;                     /* un point déplacé reste à vérifier */
      placer();
    }
    var glisse = false;
    svg.addEventListener('pointerdown', function (e) {
      if (plusProche(e.target, 'a')) e.preventDefault();          /* en édition, un clic place le point : il n'ouvre pas une autre ligne */
      glisse = true;
      try { svg.setPointerCapture(e.pointerId); } catch (x) { /* sans importance */ }
      depuisEcran(e);
    });
    svg.addEventListener('pointermove', function (e) { if (glisse) depuisEcran(e); });
    ['pointerup', 'pointercancel'].forEach(function (ev) { svg.addEventListener(ev, function () { glisse = false; }); });
    svg.addEventListener('click', function (e) { if (plusProche(e.target, 'a')) e.preventDefault(); });
    lat.addEventListener('input', placer);
    lon.addEventListener('input', placer);
    placer();
  });

  /* ---------- Point focal d'une image ---------- */
  Array.prototype.forEach.call(document.querySelectorAll('[data-focal]'), function (zone) {
    var forme = plusProche(zone, 'form');
    if (!forme) return;
    function champ(nom) { return forme.querySelector('[name="' + zone.getAttribute('data-focal') + '[' + nom + ']"]'); }
    function cible() {
      var c = forme.querySelector('[name="' + zone.getAttribute('data-focal') + '[cible]"]:checked');
      return c && c.value === 'mobile' ? 'mobile' : 'large';
    }
    function placer() {
      [['large', 'position_x', 'position_y', '.focal__point--large', '.cadrage--large img'],
       ['mobile', 'mobile_x', 'mobile_y', '.focal__point--mobile', '.cadrage--etroit img']].forEach(function (d) {
        var x = champ(d[1]), y = champ(d[2]);
        var point = zone.querySelector(d[3]);
        var vide = !x || x.value === '' || !y || y.value === '';
        if (point) { point.hidden = vide; if (!vide) { point.style.left = x.value + '%'; point.style.top = y.value + '%'; } }
        var apercu = forme.querySelector('[data-cadrages="' + zone.getAttribute('data-focal') + '"] ' + d[4]);
        if (apercu) {
          // sur téléphone, le point focal propre l'emporte ; sinon celui de l'écran large
          var px = vide ? champ('position_x') : x, py = vide ? champ('position_y') : y;
          apercu.style.objectPosition = (px && px.value !== '' ? px.value : 50) + '% ' + (py && py.value !== '' ? py.value : 50) + '%';
        }
      });
    }
    zone.addEventListener('click', function (e) {
      var image = zone.querySelector('img');
      if (!image) return;
      var r = image.getBoundingClientRect();
      var x = Math.round(Math.max(0, Math.min(1, (e.clientX - r.left) / r.width)) * 100);
      var y = Math.round(Math.max(0, Math.min(1, (e.clientY - r.top) / r.height)) * 100);
      var mobile = cible() === 'mobile';
      var cx = champ(mobile ? 'mobile_x' : 'position_x'), cy = champ(mobile ? 'mobile_y' : 'position_y');
      if (cx && cy) { cx.value = x; cy.value = y; }
      placer();
    });
    forme.addEventListener('input', placer);
    placer();
  });
  /* ---------- Champ relié à l'annuaire : fiche existante, ou nom nouveau ---------- */
  function etatAnnuaire(champ) {
    var boite = plusProche(champ, '[data-annuaire]');
    var etat = boite && boite.querySelector('[data-annuaire-etat]');
    var liste = champ.getAttribute('list') && document.getElementById(champ.getAttribute('list'));
    if (!etat || !liste) return;
    var saisie = champ.value.trim().toLowerCase();
    var connu = saisie !== '' && Array.prototype.some.call(liste.options, function (o) { return o.value.trim().toLowerCase() === saisie; });
    etat.textContent = saisie === '' ? '' : champ.getAttribute(connu ? 'data-annuaire-connu' : 'data-annuaire-nouveau');
    etat.classList.toggle('champ__etat--nouveau', saisie !== '' && !connu);
  }
  Array.prototype.forEach.call(document.querySelectorAll('[data-annuaire] input[list]'), etatAnnuaire);
  document.addEventListener('input', function (e) {
    if (e.target && e.target.matches && e.target.matches('[data-annuaire] input[list]')) etatAnnuaire(e.target);
  });

  /* ---------- Glisser-déposer : réordonner des éléments, à la souris, au doigt ou au clavier ---------- */
  /* L'élément saisi reste dans la page et prend la place de celui qu'il survole : ce que l'on voit pendant
     le geste est déjà le résultat. Rien n'est flottant, rien n'est cloné. */
  var glisse = null;
  function signaler(conteneur, nom) { if (conteneur) conteneur.dispatchEvent(new CustomEvent(nom, { bubbles: true })); }
  function conteneurDe(element) { return element && element.parentNode && element.parentNode.closest ? element.parentNode.closest('[data-glisser]') : null; }
  function memeGroupe(a, b) { return !!a && !!b && a.getAttribute('data-glisser') === b.getAttribute('data-glisser'); }
  function figee(conteneur) { return !conteneur || conteneur.hasAttribute('data-glisser-fige') || !!plusProche(conteneur, '[data-glisser-fige]'); }

  document.addEventListener('pointerdown', function (e) {
    if (e.button) return;
    var element = plusProche(e.target, '[data-glisser-element]');
    var conteneur = conteneurDe(element);
    if (!element || figee(conteneur)) return;
    var poignee = element.querySelector('[data-poignee]');
    // avec une poignée, elle seule saisit ; sans poignée, tout l'élément, hors de ses commandes ; au doigt, la poignée seulement
    if (poignee ? !plusProche(e.target, '[data-poignee]') : (e.pointerType !== 'mouse' || plusProche(e.target, 'a, button, input, select, textarea, label, summary'))) return;
    glisse = { element: element, depart: conteneur, x: e.clientX, y: e.clientY, cx: e.clientX, cy: e.clientY, actif: false, pointeur: e.pointerId, dernier: { x: 0, y: 0 }, bouge: false, vitesse: 0, defile: null };
    if (poignee) e.preventDefault();
  });
  /* Où poser l'élément saisi, le pointeur étant en (x, y) : à la place de l'élément survolé, ou au bout d'une zone. */
  function placer(x, y) {
    // après un déplacement, il faut avoir bougé un peu (ou fait défiler la page) avant le suivant :
    // deux éléments de tailles différentes ne s'échangent pas sans fin
    var px = x + window.pageXOffset, py = y + window.pageYOffset;
    if (glisse.bouge && Math.abs(px - glisse.dernier.x) + Math.abs(py - glisse.dernier.y) < 10) return;
    var dessous = document.elementFromPoint(x, y);
    var sur = plusProche(dessous, '[data-glisser-element]');
    while (sur && !memeGroupe(conteneurDe(sur), glisse.depart)) sur = plusProche(sur.parentNode, '[data-glisser-element]');
    var cible = null, repere = null;
    if (sur && sur !== glisse.element && !glisse.element.contains(sur)) {
      cible = conteneurDe(sur);
      var r = sur.getBoundingClientRect(), g = glisse.element.getBoundingClientRect();
      // sur la même rangée, c'est l'axe horizontal qui dit avant ou après ; sinon le vertical
      var memeRangee = glisse.element.parentNode === cible && g.top < r.bottom - 4 && r.top < g.bottom - 4;
      var avant = memeRangee ? x < r.left + r.width / 2 : y < r.top + r.height / 2;
      repere = avant ? sur : sur.nextElementSibling;
      // déjà à cette place : rien à faire
      if (glisse.element.parentNode === cible && (repere === glisse.element || (avant ? sur.previousElementSibling : sur) === glisse.element)) return;
    } else if (!sur) {
      // un conteneur du groupe, vide ou survolé sous son dernier élément : l'élément y prend la dernière place
      cible = plusProche(dessous, '[data-glisser]');
      if (!cible || !memeGroupe(cible, glisse.depart) || figee(cible) || glisse.element.parentNode === cible || glisse.element.contains(cible)) return;
    } else return;
    if (figee(cible)) return;
    cible.insertBefore(glisse.element, repere);
    glisse.dernier = { x: px, y: py };
    glisse.bouge = true;
    signaler(cible, 'glisser:ordre');
  }
  /* Près du haut ou du bas de la fenêtre, la page défile d'elle-même : on peut porter un élément plus loin que l'écran. */
  function defiler() {
    if (!glisse || !glisse.actif || !glisse.vitesse) { if (glisse) glisse.defile = null; return; }
    window.scrollBy(0, glisse.vitesse);
    placer(glisse.cx, glisse.cy);
    glisse.defile = window.requestAnimationFrame(defiler);
  }
  document.addEventListener('pointermove', function (e) {
    if (!glisse || e.pointerId !== glisse.pointeur) return;
    if (!glisse.actif) {
      if (Math.abs(e.clientX - glisse.x) + Math.abs(e.clientY - glisse.y) < 6) return;
      glisse.actif = true;
      glisse.element.classList.add('est-saisi');
      corps.classList.add('glisse-en-cours');
      try { glisse.element.setPointerCapture(glisse.pointeur); } catch (x) { /* pointeur déjà relâché */ }
    }
    e.preventDefault();
    glisse.cx = e.clientX;
    glisse.cy = e.clientY;
    var marge = 90, h = window.innerHeight;
    glisse.vitesse = e.clientY < marge ? -Math.ceil((marge - e.clientY) / 5) : (e.clientY > h - marge ? Math.ceil((e.clientY - (h - marge)) / 5) : 0);
    if (glisse.vitesse && !glisse.defile) glisse.defile = window.requestAnimationFrame(defiler);
    placer(e.clientX, e.clientY);
  }, { passive: false });
  function lacher(e) {
    if (!glisse || (e && e.pointerId !== glisse.pointeur)) return;
    var g = glisse;
    glisse = null;
    if (g.defile) window.cancelAnimationFrame(g.defile);
    if (!g.actif) return;
    g.element.classList.remove('est-saisi');
    corps.classList.remove('glisse-en-cours');
    try { g.element.releasePointerCapture(g.pointeur); } catch (x) { /* déjà relâché */ }
    if (g.bouge) signaler(conteneurDe(g.element), 'glisser:fin');
  }
  document.addEventListener('pointerup', lacher);
  document.addEventListener('pointercancel', lacher);
  // le clic qui suit un glissement ne doit rien déclencher (un lien de l'élément, par exemple)
  document.addEventListener('click', function (e) {
    if (corps.classList.contains('glisse-en-cours')) { e.preventDefault(); e.stopPropagation(); }
  }, true);
  // au clavier : une place avant, une place après
  document.addEventListener('click', function (e) {
    var bouton = plusProche(e.target, '[data-glisser-avant], [data-glisser-apres]');
    var element = bouton && plusProche(bouton, '[data-glisser-element]');
    var conteneur = conteneurDe(element);
    if (!element || figee(conteneur)) return;
    var freres = function (n, sens) { do { n = sens < 0 ? n.previousElementSibling : n.nextElementSibling; } while (n && !n.hasAttribute('data-glisser-element')); return n; };
    if (bouton.hasAttribute('data-glisser-avant')) { var p = freres(element, -1); if (!p) return; conteneur.insertBefore(element, p); }
    else { var n = freres(element, 1); if (!n) return; conteneur.insertBefore(element, n.nextElementSibling); }
    bouton.focus();
    signaler(conteneur, 'glisser:ordre');
    signaler(conteneur, 'glisser:fin');
  });

  /* Envoi d'un réglage au fil des gestes : le dernier état gagne, l'écran dit où en est l'enregistrement. */
  function enregistreur(adresse, lire, dire) {
    var minuterie = null, enCours = false, attente = false;
    function envoyer() {
      if (enCours) { attente = true; return; }
      enCours = true;
      dire('Enregistrement…', '');
      fetch(base + adresse, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': csrf }, body: JSON.stringify(lire()) })
        .then(function (r) { return r.json().catch(function () { return { erreur: 'Réponse illisible.' }; }); })
        .then(function (r) { dire(r.erreur || r.message || 'Enregistré.', r.erreur ? 'erreur' : 'ok', r); })
        .catch(function () { dire('Enregistrement impossible : vérifiez la connexion, puis recommencez le geste.', 'erreur'); })
        .then(function () { enCours = false; if (attente) { attente = false; envoyer(); } });
    }
    return function () { window.clearTimeout(minuterie); minuterie = window.setTimeout(envoyer, 350); };
  }

  /* ---------- Revue de presse : composition de l'accueil sur la grille ---------- */
  Array.prototype.forEach.call(document.querySelectorAll('[data-composition]'), function (zone) {
    var grille = zone.querySelector('[data-composition-grille]');
    var etat = zone.querySelector('[data-composition-etat]');
    if (!grille) return;
    function cases() { return Array.prototype.slice.call(grille.querySelectorAll(':scope > [data-glisser-element]')); }
    function numeroter() {
      cases().forEach(function (c, i) { var r = c.querySelector('[data-rang]'); if (r) r.textContent = String(i + 1); });
    }
    var enregistrer = enregistreur('/ajax/presse.php', function () {
      var largeurs = {};
      cases().forEach(function (c) { var s = c.querySelector('[data-largeur]'); largeurs[c.getAttribute('data-id')] = s ? parseInt(s.value, 10) : 1; });
      return { ordre: cases().map(function (c) { return parseInt(c.getAttribute('data-id'), 10); }), largeurs: largeurs };
    }, function (texte, issue) {
      if (!etat) return;
      etat.textContent = texte;
      etat.classList.toggle('requis', issue === 'erreur');
    });
    grille.addEventListener('glisser:ordre', numeroter);
    grille.addEventListener('glisser:fin', function () { numeroter(); enregistrer(); });
    grille.addEventListener('change', function (e) {
      var choix = e.target && e.target.hasAttribute && e.target.hasAttribute('data-largeur') ? e.target : null;
      var c = choix && plusProche(choix, '[data-glisser-element]');
      if (!c) return;
      ['1', '2', '4'].forEach(function (n) { c.classList.toggle('grille-presse__case--' + n, choix.value === n); });
      enregistrer();
    });
  });

  /* ---------- Tableau de bord : mise en page ---------- */
  Array.prototype.forEach.call(document.querySelectorAll('[data-bord]'), function (bord) {
    var bouton = document.querySelector('[data-bord-edition]');
    var aide = document.querySelector('[data-bord-aide]');
    var etat = document.querySelector('[data-bord-etat]');
    var zones = Array.prototype.slice.call(bord.querySelectorAll('[data-zone]'));
    function edition(oui) {
      bord.classList.toggle('bord--edition', oui);
      zones.forEach(function (z) { if (oui) z.removeAttribute('data-glisser-fige'); else z.setAttribute('data-glisser-fige', ''); });
      if (aide) aide.hidden = !oui;
      if (bouton) {
        bouton.setAttribute('aria-pressed', oui ? 'true' : 'false');
        var libelle = bouton.querySelector('[data-bord-libelle]');
        if (libelle) libelle.textContent = oui ? 'Terminer la mise en page' : 'Mise en page';
        bouton.classList.toggle('bouton--sombre', oui);
      }
    }
    var enregistrer = enregistreur('/ajax/preferences.php', function () {
      var d = {};
      zones.forEach(function (z) {
        d[z.getAttribute('data-zone')] = Array.prototype.map.call(z.querySelectorAll(':scope > [data-bloc]'), function (b) { return b.getAttribute('data-bloc'); });
      });
      return { cle: 'bord', valeur: d };
    }, function (texte, issue) { if (etat) { etat.textContent = issue === 'ok' ? 'Disposition enregistrée pour votre compte.' : texte; } });
    // une zone sans bloc s'efface ; en mise en page, elle montre où déposer
    function vides() { zones.forEach(function (z) { z.classList.toggle('est-vide', !z.querySelector(':scope > [data-bloc]')); }); }
    if (bouton) bouton.addEventListener('click', function () { edition(!bord.classList.contains('bord--edition')); });
    bord.addEventListener('glisser:ordre', vides);
    bord.addEventListener('glisser:fin', function () { vides(); enregistrer(); });
    // au clavier : changer un bloc de zone
    bord.addEventListener('click', function (e) {
      var b = plusProche(e.target, '[data-bord-zone]');
      var bloc = b && plusProche(b, '[data-bloc]');
      if (!bloc || !bord.classList.contains('bord--edition')) return;
      var i = zones.indexOf(bloc.parentNode);
      var cible = zones[(i + 1) % zones.length];
      cible.insertBefore(bloc, cible.firstElementChild);
      b.focus();
      vides();
      enregistrer();
    });
    vides();
    edition(false);
  });

  /* ---------- Liste dont l'ordre s'enregistre au fil des gestes (éléments d'un bloc visuel) ---------- */
  /* [data-ordre="/ajax/…"] : la liste envoie { cle, ordre: [identifiants] } dès qu'on la réordonne. L'écran suit sans se
     recharger (une saisie en cours dans une fiche n'est pas perdue) : les fiches dont l'identifiant porte le préfixe
     data-ordre-cartes se rangent dans le même ordre, leurs rangs [data-rang] et leurs puces [data-element-etat] se
     réécrivent d'après la réponse, comme le résumé désigné par data-ordre-resume. */
  function installerOrdre(zone) {
    if (zone.__ordre) return;
    zone.__ordre = true;
    var etat = zone.id ? document.querySelector('[data-ordre-etat="' + zone.id + '"]') : null;
    function lignes() { return Array.prototype.filter.call(zone.children, function (l) { return l.hasAttribute('data-glisser-element'); }); }
    function numeroter() { lignes().forEach(function (l, i) { var r = l.querySelector('[data-rang]'); if (r) r.textContent = String(i + 1); }); }
    function suivre(r) {
      var prefixe = zone.getAttribute('data-ordre-cartes');
      if (prefixe) {
        var cartes = lignes().map(function (l) { return document.getElementById(prefixe + l.getAttribute('data-id')); }).filter(Boolean);
        if (cartes.length) {
          // les fiches se suivent dans la page : on les repose, dans le nouvel ordre, devant ce qui suivait la dernière
          var parent = cartes[0].parentNode;
          var enPlace = Array.prototype.filter.call(parent.children, function (n) { return cartes.indexOf(n) >= 0; });
          var repere = enPlace[enPlace.length - 1].nextElementSibling;
          cartes.forEach(function (c, i) { parent.insertBefore(c, repere); var rg = c.querySelector('[data-rang]'); if (rg) rg.textContent = String(i + 1); });
        }
      }
      if (r && r.etats) Object.keys(r.etats).forEach(function (id) {
        Array.prototype.forEach.call(document.querySelectorAll('[data-element-etat="' + id + '"]'), function (p) {
          p.className = 'puce ' + (r.etats[id][0] || '');
          p.textContent = r.etats[id][1] || '';
        });
      });
      var resume = zone.getAttribute('data-ordre-resume') && document.getElementById(zone.getAttribute('data-ordre-resume'));
      if (resume && r && r.resume) resume.textContent = r.resume;
    }
    var enregistrer = enregistreur(zone.getAttribute('data-ordre'), function () {
      return { cle: zone.getAttribute('data-ordre-cle') || '', ordre: lignes().map(function (l) { return parseInt(l.getAttribute('data-id'), 10); }) };
    }, function (texte, issue, r) {
      if (etat) { etat.textContent = texte; etat.classList.toggle('requis', issue === 'erreur'); }
      if (issue === 'ok') suivre(r);
    });
    zone.addEventListener('glisser:ordre', numeroter);
    zone.addEventListener('glisser:fin', function () { numeroter(); enregistrer(); });
  }
  Array.prototype.forEach.call(document.querySelectorAll('[data-ordre]'), installerOrdre);
  document.addEventListener('pupitre:remplace', function (e) {
    if (e.target.matches && e.target.matches('[data-ordre]')) installerOrdre(e.target);
    Array.prototype.forEach.call(e.target.querySelectorAll('[data-ordre]'), installerOrdre);
  });

  /* ---------- Imprimer (un procès-verbal) ---------- */
  document.addEventListener('click', function (e) { if (plusProche(e.target, '[data-imprimer]')) window.print(); });

  /* ---------- Copier une adresse ---------- */
  document.addEventListener('click', function (e) {
    var b = plusProche(e.target, '[data-copier]');
    if (!b) return;
    var source = document.querySelector(b.getAttribute('data-copier'));
    var texte = source ? (source.value !== undefined ? source.value : source.textContent) : '';
    if (!texte) return;
    var fait = function () { var t = b.getAttribute('data-copie') || 'Copié'; var avant = b.textContent; b.textContent = t; window.setTimeout(function () { b.textContent = avant; }, 1600); };
    if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(texte).then(fait, function () { if (source.select) source.select(); });
    else if (source.select) { source.select(); try { document.execCommand('copy'); fait(); } catch (x) { /* la sélection reste : Ctrl+C */ } }
  });

  /* ---------- Visuel d'une publication : le dessin ----------
     Un seul dessin sert partout : le gabarit d'une publication ([data-gabarit]) et l'aperçu d'un modèle ([data-modele-apercu]). Il se fait dans
     un canvas à la taille réelle du format. Selon la disposition du modèle : « annonce » (date, titre, orchestre, lieu d'un concert à venir),
     « retour » (la ligne au-dessus, le titre, la date et le lieu d'un concert passé, un extrait de presse), « mois » (la liste des concerts d'un mois).
     Fond : la couleur du site, puis l'image du modèle cadrée par deux curseurs, ou le vol d'étourneaux du site (nuee, nueeInstant : dessiné par
     nuee-visuel.js quand la page l'a chargé), assombris par un voile ; le texte se pose sur la marge du bas.
     cfg : fond (couleur), photo, nuee (vrai : le vol pour fond), nueeInstant (s), logo (Image ou null), signature, dispo, cadrage [x, y] en %, voile (0 à 1),
     couleur du texte, afficherLogo, kicker, date, titre, mention, lieu, citation, lignes [[date, titre, lieu], …]. */
  var SERIF = '"Inria Serif", Georgia, serif', SANS = 'Inter, system-ui, sans-serif';

  /* les champs propres au fond « vol d'étourneaux » d'un formulaire ([data-si-nuee]) : montrés quand ce fond est choisi */
  function montrerNuee(forme, oui) { Array.prototype.forEach.call(forme.querySelectorAll('[data-si-nuee]'), function (e) { e.hidden = !oui; }); }

  function rvbDe(hex) {
    var h = String(hex || '#000000').replace('#', '');
    if (h.length === 3) h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
    return [parseInt(h.substr(0, 2), 16) || 0, parseInt(h.substr(2, 2), 16) || 0, parseInt(h.substr(4, 2), 16) || 0];
  }
  function imageDe(adresse, suite) {
    if (!adresse) { suite(null); return; }
    var i = new Image();
    i.onload = function () { suite(i); };
    i.onerror = function () { suite(null); };
    i.src = adresse;
  }
  /* coupe un texte en lignes qui tiennent dans la largeur donnée, avec la police en cours du contexte */
  function lignesDe(x, texte, largeur) {
    var l = [], cours = '';
    String(texte).split(/\s+/).forEach(function (m) {
      var essai = cours ? cours + ' ' + m : m;
      if (cours && x.measureText(essai).width > largeur) { l.push(cours); cours = m; } else cours = essai;
    });
    if (cours) l.push(cours);
    return l;
  }
  function dessinerVisuel(c, L, H, cfg) {
    c.width = L; c.height = H;
    var x = c.getContext('2d'), f = rvbDe(cfg.fond), t = rvbDe(cfg.couleur);
    var fonce = function (a) { return 'rgba(' + f[0] + ',' + f[1] + ',' + f[2] + ',' + Math.min(1, a) + ')'; };
    var texte = function (a) { return 'rgba(' + t[0] + ',' + t[1] + ',' + t[2] + ',' + a + ')'; };
    x.fillStyle = cfg.fond; x.fillRect(0, 0, L, H);
    var fondDessine = false;
    if (cfg.nuee && window.NueeVisuel) {
      // le vol d'étourneaux du site (nuee-visuel.js), dessiné comme sur le site sur la couleur de fond, à l'instant choisi, cadré par les deux curseurs
      fondDessine = window.NueeVisuel.fond(x, L, H, {couleur: cfg.fond, instant: cfg.nueeInstant, cadrage: [(cfg.cadrage[0] || 0) / 100, (cfg.cadrage[1] || 0) / 100]});
    }
    if (cfg.photo) {
      // l'image couvre le format, cadrée par les deux curseurs
      var e = Math.max(L / cfg.photo.naturalWidth, H / cfg.photo.naturalHeight), l = cfg.photo.naturalWidth * e, h = cfg.photo.naturalHeight * e;
      x.drawImage(cfg.photo, (L - l) * (cfg.cadrage[0] || 0) / 100, (H - h) * (cfg.cadrage[1] || 0) / 100, l, h);
      fondDessine = true;
    }
    if (fondDessine) {
      // un voile de la couleur du site fond l'image, ou le vol, vers le bas, où vient le texte
      var k = cfg.voile / 0.8;
      if (k > 0) {
        var g = x.createLinearGradient(0, 0, 0, H);
        g.addColorStop(0, fonce(0.62 * k)); g.addColorStop(0.28, fonce(0.12 * k)); g.addColorStop(0.55, fonce(0.5 * k)); g.addColorStop(0.8, fonce(0.9 * k)); g.addColorStop(1, fonce(0.97 * k));
        x.fillStyle = g; x.fillRect(0, 0, L, H);
      }
    }
    var paysage = L / H > 1.3, story = H / L > 1.6;
    var base = paysage ? H * 1.3 : L;                                   // l'échelle des textes : la largeur, ou la hauteur d'un format couché
    var m = Math.round(base * 0.078);                                   // la marge
    var haut = story ? Math.round(H * 0.13) : m, bas = story ? Math.round(H * 0.17) : m;      // une story garde libres le haut et le bas, où le réseau pose ses boutons
    var large = paysage ? Math.round(L * 0.58) : L - 2 * m;
    // le logo, en haut à gauche ; sans logo, le nom en toutes lettres
    var hauteurLogo = 0;
    if (cfg.afficherLogo) {
      if (cfg.logo) { var ll = Math.round(base * (paysage ? 0.22 : 0.3)); hauteurLogo = ll * cfg.logo.naturalHeight / cfg.logo.naturalWidth; x.drawImage(cfg.logo, m, haut, ll, hauteurLogo); }
      else if (cfg.signature) { hauteurLogo = base * 0.052; x.fillStyle = texte(1); x.textBaseline = 'top'; x.font = '400 ' + Math.round(hauteurLogo) + 'px ' + SERIF; x.fillText(cfg.signature, m, haut); }
    }
    // le bloc de texte, posé sur la marge du bas. Il se compose à l'échelle k : jamais plus haut que la place libre sous le logo.
    var composer = function (k) {
      var blocs = [], total = 0;
      var ajouter = function (contenu, police, taille, couleur, interligne, espace, capitales, max) {
        if (!contenu) return;
        if (capitales) contenu = String(contenu).toUpperCase();
        taille *= k;
        var ls;
        for (;;) {                                                      // un texte trop long se réduit jusqu'à tenir dans son nombre de lignes
          x.font = police.replace('%', Math.round(taille));
          if ('letterSpacing' in x) x.letterSpacing = (capitales ? Math.round(taille * 0.16) : 0) + 'px';
          ls = lignesDe(x, contenu, large);
          if (ls.length <= max || taille < base * 0.024) break;
          taille *= 0.93;
        }
        if (ls.length > max) ls = ls.slice(0, max);
        blocs.push({lignes: ls, police: police.replace('%', Math.round(taille)), taille: taille, pas: taille * interligne, couleur: couleur, apres: espace * k, lettres: capitales ? Math.round(taille * 0.16) : 0});
      };
      ajouter(cfg.kicker, '600 %px ' + SANS, base * 0.03, texte(0.85), 1.35, base * 0.022, true, 1);
      if (cfg.dispo === 'mois') {
        ajouter(cfg.titre, 'italic 300 %px ' + SERIF, base * 0.105, texte(1), 1.05, base * 0.04, false, 1);
        var lignes = cfg.lignes || [], voulu = paysage ? 4 : (story ? 9 : 7), montres = lignes.slice(0, lignes.length > voulu ? voulu - 1 : voulu);
        montres.forEach(function (ln) {
          ajouter(ln[0], '600 %px ' + SANS, base * 0.026, texte(0.85), 1.3, base * 0.004, true, 1);
          ajouter([ln[1], ln[2]].filter(Boolean).join(' · '), '400 %px ' + SERIF, base * 0.04, texte(1), 1.2, base * 0.022, false, 2);
        });
        if (lignes.length > montres.length) ajouter('+ ' + (lignes.length - montres.length) + ' more', '400 %px ' + SANS, base * 0.03, texte(0.8), 1.3, 0, false, 1);
      } else if (cfg.dispo === 'retour') {
        ajouter(cfg.titre, 'italic 300 %px ' + SERIF, base * 0.094, texte(1), 1.08, base * 0.03, false, paysage ? 3 : 4);
        ajouter(cfg.date, '600 %px ' + SANS, base * 0.03, texte(0.92), 1.35, base * 0.012, true, 2);
        ajouter(cfg.lieu, '400 %px ' + SANS, base * 0.034, texte(1), 1.35, cfg.citation ? base * 0.04 : 0, false, 2);
        ajouter(cfg.citation, 'italic 400 %px ' + SERIF, base * 0.04, texte(0.9), 1.3, 0, false, paysage ? 2 : 4);
      } else {
        ajouter(cfg.date, '600 %px ' + SANS, base * 0.033, texte(0.92), 1.35, base * 0.03, true, 3);
        ajouter(cfg.titre, 'italic 300 %px ' + SERIF, base * 0.094, texte(1), 1.08, base * 0.036, false, paysage ? 3 : 4);
        ajouter(cfg.mention, '400 %px ' + SANS, base * 0.036, texte(0.8), 1.35, base * 0.012, false, 2);
        ajouter(cfg.lieu, '400 %px ' + SANS, base * 0.036, texte(1), 1.35, 0, false, 2);
      }
      blocs.forEach(function (b, i) { total += b.lignes.length * b.pas + (i < blocs.length - 1 ? b.apres : 0); });
      return {blocs: blocs, total: total};
    };
    var libre = H - bas - (haut + hauteurLogo + base * 0.12), k = 1, mise = composer(1);
    while (mise.total > libre && k > 0.35) { k *= 0.93; mise = composer(k); }
    var y = H - bas - mise.total;
    if (mise.blocs.length) {                                            // un filet, au-dessus du bloc
      x.fillStyle = texte(0.7);
      x.fillRect(m, Math.round(y - base * 0.04), Math.round(base * 0.09), Math.max(2, Math.round(base * 0.0022)));
    }
    x.textBaseline = 'top';
    mise.blocs.forEach(function (b) {
      x.font = b.police; x.fillStyle = b.couleur;
      if ('letterSpacing' in x) x.letterSpacing = b.lettres + 'px';
      b.lignes.forEach(function (ln) { x.fillText(ln, m, y + (b.pas - b.taille) / 2); y += b.pas; });
      y += b.apres;
    });
    if ('letterSpacing' in x) x.letterSpacing = '0px';
  }
  /* les polices du site, chargées à la demande (elles ne servent qu'à ce dessin) */
  function policesDuSite(suite) {
    var fin = function () { suite(); };
    if (document.fonts && document.fonts.load) Promise.all([document.fonts.load('italic 300 40px "Inria Serif"'), document.fonts.load('400 20px "Inria Serif"'), document.fonts.load('400 20px Inter'), document.fonts.load('600 20px Inter')]).then(fin, fin);
    else fin();
  }

  /* ---------- Gabarit de visuel d'une publication ----------
     Le formulaire [data-gabarit] dessine le visuel de la publication à chaque format coché (g_format, avec data-largeur et data-hauteur). Ses
     attributs : data-disposition, data-fond (couleur du site), data-logo (adresse du logo), data-logo-affiche (« 0 » : sans logo), data-signature,
     data-voile, data-couleur (réglages du modèle) ; ses champs : g_kicker, g_date, g_titre, g_mention, g_lieu, g_citation, g_lignes (« date | titre | lieu »
     par ligne), g_image (adresse de l'image de fond), g_x et g_y (cadrage). [data-gabarit-generer] range les images dans le champ de fichiers du formulaire
     ([data-gabarit-fichiers]) et l'envoie : elles sont jointes comme des fichiers importés. Avec data-auto, tout se fait à l'ouverture de la page, une fois :
     le visuel du modèle est généré sans qu'on ait à y penser. Rien n'est chargé ni dessiné tant que le volet reste fermé (sauf en auto). */
  Array.prototype.forEach.call(document.querySelectorAll('[data-gabarit]'), function (forme) {
    var zone = forme.querySelector('[data-gabarit-apercus]'), etat = forme.querySelector('[data-gabarit-etat]');
    var bouton = forme.querySelector('[data-gabarit-generer]'), fichiers = forme.querySelector('[data-gabarit-fichiers]');
    var credit = forme.querySelector('[data-gabarit-credit]'), volet = plusProche(forme, 'details');
    var logo = null, photo = null, adressePhoto = null, pret = false, attente = null, auto = forme.hasAttribute('data-auto');

    function champ(n) { return forme.querySelector('[name="' + n + '"]'); }
    function valeur(n) { var e = champ(n); return e ? String(e.value).trim() : ''; }
    function nombre(v, defaut) { var n = parseFloat(v); return isNaN(n) ? defaut : n; }
    function dire(t) { if (etat) etat.textContent = t; }
    function configurer() {
      var lignes = [], brut = champ('g_lignes');
      if (brut) brut.value.split(/\n/).forEach(function (l) { var p = l.split('|').map(function (s) { return s.trim(); }); if (p.join('')) lignes.push(p); });
      return {fond: forme.getAttribute('data-fond') || '#0b1a30', photo: photo, nuee: valeur('g_image') === 'nuee', nueeInstant: nombre(valeur('g_instant'), 12),
        logo: logo, signature: forme.getAttribute('data-signature') || '', dispo: forme.getAttribute('data-disposition') || 'annonce',
        cadrage: [nombre(valeur('g_x'), 50), nombre(valeur('g_y'), 30)], voile: nombre(forme.getAttribute('data-voile'), 80) / 100, couleur: forme.getAttribute('data-couleur') || '#ffffff',
        afficherLogo: forme.getAttribute('data-logo-affiche') !== '0', kicker: valeur('g_kicker'), date: valeur('g_date'), titre: valeur('g_titre'), mention: valeur('g_mention'),
        lieu: valeur('g_lieu'), citation: valeur('g_citation'), lignes: lignes};
    }
    function tout() {
      if (!pret) return;
      var gardes = {}, cfg = configurer();
      Array.prototype.forEach.call(forme.querySelectorAll('[name="g_format"]:checked'), function (coche) {
        var cle = coche.value, L = parseInt(coche.getAttribute('data-largeur'), 10), H = parseInt(coche.getAttribute('data-hauteur'), 10);
        var fig = zone.querySelector('[data-format="' + cle + '"]');
        if (!fig) {
          fig = document.createElement('figure'); fig.className = 'gabarit__apercu'; fig.setAttribute('data-format', cle);
          fig.appendChild(document.createElement('canvas'));
          var legende = document.createElement('figcaption'); legende.textContent = L + ' × ' + H; fig.appendChild(legende);
          zone.appendChild(fig);
        }
        gardes[cle] = true;
        dessinerVisuel(fig.querySelector('canvas'), L, H, cfg);
      });
      Array.prototype.forEach.call(zone.querySelectorAll('[data-format]'), function (fig) { if (!gardes[fig.getAttribute('data-format')]) zone.removeChild(fig); });
      zone.setAttribute('data-dessine', String(Object.keys(gardes).length));
    }
    /* charge l'image de fond choisie si elle a changé, puis redessine ; son crédit suit le visuel */
    function charger() {
      var voulue = valeur('g_image');
      montrerNuee(forme, voulue === 'nuee');
      if (voulue === 'nuee') {                                            // le vol d'étourneaux du site : rien à charger, pas de crédit
        adressePhoto = voulue; photo = null;
        if (credit) credit.value = '';
        var manque = window.NueeVisuel ? window.NueeVisuel.disponible() : 'le moteur de la nuée n\'est pas chargé';
        dire(manque ? 'Le vol ne peut pas être dessiné ici (' + manque + ') : le fond reste uni.' : '');
        tout(); suite(); return;
      }
      if (voulue === adressePhoto) { tout(); return; }
      adressePhoto = voulue;
      var choix = champ('g_image'), option = choix ? choix.options[choix.selectedIndex] : null;
      if (credit) credit.value = (option && option.getAttribute('data-credit')) || '';
      imageDe(voulue, function (i) { photo = i; dire(voulue && !i ? 'Cette image ne se charge pas : choisissez-en une autre.' : ''); tout(); suite(); });
    }
    function suite() {
      if (!auto || !pret) return;
      auto = false;
      dire('Génération des visuels d\'après le modèle…');
      window.setTimeout(generer, 200);
    }
    function planifier() { window.clearTimeout(attente); attente = window.setTimeout(charger, 150); }
    function ouvrir() {
      if (pret) return;
      dire('Préparation du gabarit…');
      policesDuSite(function () { imageDe(forme.getAttribute('data-logo'), function (i) { logo = i; pret = true; dire(''); charger(); }); });
    }
    function generer() {
      var toiles = zone.querySelectorAll('canvas');
      if (!pret || !toiles.length) { dire('Cochez au moins un format.'); return; }
      if (typeof DataTransfer !== 'function' || !fichiers) { dire('Ce navigateur ne sait pas joindre les visuels générés : enregistrez-les depuis leur aperçu (clic droit), puis importez-les.'); return; }
      if (bouton) bouton.disabled = true;
      dire('Génération des visuels…');
      var lot = new DataTransfer(), reste = toiles.length, nom = forme.getAttribute('data-nom') || 'visuel';
      var finir = function () {
        if (--reste > 0) return;
        if (!lot.files.length) { if (bouton) bouton.disabled = false; dire('Les visuels n\'ont pas pu être générés.'); return; }
        fichiers.files = lot.files;
        forme.submit();                                                   // un envoi ordinaire : la page revient avec les visuels joints
      };
      Array.prototype.forEach.call(toiles, function (c) {
        try { c.toBlob(function (b) { if (b) lot.items.add(new File([b], nom + '-' + c.width + 'x' + c.height + '.jpg', {type: 'image/jpeg'})); finir(); }, 'image/jpeg', 0.92); }
        catch (x) { finir(); }
      });
    }
    if (volet) { volet.addEventListener('toggle', function () { if (volet.open) ouvrir(); }); if (volet.open || auto) { volet.open = true; ouvrir(); } } else ouvrir();
    forme.addEventListener('input', planifier);
    forme.addEventListener('change', planifier);
    forme.addEventListener('submit', function (e) { if (!e.submitter && !fichiers.files.length) e.preventDefault(); });          // Entrée dans un champ ne joint rien : seul le bouton envoie
    if (bouton) bouton.addEventListener('click', generer);
  });

  /* ---------- Aperçu d'un modèle de publication ----------
     [data-modele-apercu="#formulaire"] : un canvas qui montre le visuel du modèle en cours de réglage, au format portrait d'un réseau, avec un texte d'exemple. Il lit
     les champs du formulaire désigné (disposition, kicker, voile, couleur_texte, logo, cadrage_x, cadrage_y, fond_fichier, fond_media_id : chaque option porte
     l'adresse de son image dans data-adresse). Attributs : data-fond (couleur du site), data-logo, data-signature, data-fond-actuel (image enregistrée). */
  Array.prototype.forEach.call(document.querySelectorAll('[data-modele-apercu]'), function (boite) {
    var forme = document.querySelector(boite.getAttribute('data-modele-apercu')) || plusProche(boite, 'form'), canvas = boite.querySelector('canvas'), logo = null, photo = null, adresse = null, objet = null;
    if (!forme || !canvas) return;
    var EXEMPLES = {
      annonce: {date: 'THURSDAY 3 DECEMBER 2026', titre: 'In Between trance', mention: 'Ensemble intercontemporain', lieu: 'Cité de la musique, Paris'},
      retour: {date: '28 & 29 NOVEMBER 2026', titre: 'Orquesta y Coro Nacionales de España', lieu: 'Auditorio Nacional de Música, Madrid', citation: '“A well-crafted concert.” — The Guardian'},
      mois: {titre: 'December 2026', lignes: [['3 Dec', 'In Between trance', 'Paris'], ['18 Dec', 'Christmas Concert', 'Valladolid'], ['28 Dec', 'New Year Gala', 'Madrid']]}
    };
    function champ(n) { return forme.querySelector('[name="' + n + '"]'); }
    function val(n, d) { var e = champ(n); return e ? e.value : d; }
    function nueeCochee() { var n = champ('fond_nuee'); return !!(n && n.checked); }
    function dessiner() {
      if (!logo && logo !== false) return;
      var dispo = val('disposition', 'annonce'), ex = EXEMPLES[dispo] || EXEMPLES.annonce, logoCoche = champ('logo');
      var cfg = {fond: boite.getAttribute('data-fond') || '#0b1a30', photo: photo, nuee: nueeCochee(), nueeInstant: parseFloat(val('fond_nuee_t', 12)), logo: logo || null, signature: boite.getAttribute('data-signature') || '', dispo: dispo,
        cadrage: [parseFloat(val('cadrage_x', 50)), parseFloat(val('cadrage_y', 30))], voile: parseFloat(val('voile', 80)) / 100, couleur: val('couleur_texte', '#ffffff') || '#ffffff',
        afficherLogo: logoCoche ? logoCoche.checked : true, kicker: val('kicker', ''), date: ex.date || '', titre: ex.titre || '', mention: ex.mention || '', lieu: ex.lieu || '', citation: ex.citation || '', lignes: ex.lignes || []};
      dessinerVisuel(canvas, 1080, 1350, cfg);
    }
    function adresseFond() {
      if (nueeCochee()) return '';                                         // le vol d'étourneaux pour fond : pas d'image
      var f = champ('fond_fichier');
      if (f && f.files && f.files[0]) { if (objet) URL.revokeObjectURL(objet); objet = URL.createObjectURL(f.files[0]); return objet; }
      var s = champ('fond_media_id');
      if (s && s.value) { var o = s.options[s.selectedIndex]; return o ? (o.getAttribute('data-adresse') || '') : ''; }
      return '';
    }
    function charger() {
      montrerNuee(forme, nueeCochee());
      var voulue = adresseFond();
      if (voulue === adresse) { dessiner(); return; }
      adresse = voulue;
      imageDe(voulue, function (i) { photo = i; dessiner(); });
    }
    policesDuSite(function () { imageDe(boite.getAttribute('data-logo'), function (i) { logo = i || false; charger(); }); });
    forme.addEventListener('input', function () { charger(); });
    forme.addEventListener('change', function () { charger(); });
  });

  /* ---------- Copier ce qu'une adresse sert (le code HTML d'une lettre) ---------- */
  document.addEventListener('click', function (e) {
    var b = plusProche(e.target, '[data-copier-adresse]');
    if (!b) return;
    var avant = b.textContent, dire = function (t) { b.textContent = t; window.setTimeout(function () { b.textContent = avant; }, 1600); };
    window.fetch(b.getAttribute('data-copier-adresse'), {credentials: 'same-origin'}).then(function (r) { return r.text(); }).then(function (texte) {
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(texte).then(function () { dire(b.getAttribute('data-copie') || 'Copié'); }, function () { dire('Copie impossible'); });
      else dire('Copie impossible');
    }, function () { dire('Copie impossible'); });
  });
})();
