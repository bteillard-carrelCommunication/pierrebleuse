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
  Array.prototype.forEach.call(document.querySelectorAll('[data-notifs]'), function (centre) {
    var vide = centre.querySelector('[data-notifs-vide]');
    centre.addEventListener('click', function (e) {
      var f = plusProche(e.target, '[data-notifs-filtre]');
      if (!f) return;
      var niveau = f.getAttribute('data-notifs-filtre');
      var vues = 0;
      Array.prototype.forEach.call(centre.querySelectorAll('[data-notifs-filtre]'), function (x) { x.setAttribute('aria-pressed', x === f ? 'true' : 'false'); });
      Array.prototype.forEach.call(centre.querySelectorAll('[data-niveau]'), function (n) {
        n.hidden = niveau !== '' && n.getAttribute('data-niveau') !== niveau;
        if (!n.hidden) vues++;
      });
      if (vide) vide.hidden = vues > 0 || !centre.querySelector('[data-niveau]');
    });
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
    if (e.target.hasAttribute && e.target.hasAttribute('data-auto') && e.target.form) e.target.form.submit();
  });

  /* ---------- Suivi d'une tâche de fond ---------- */
  Array.prototype.forEach.call(document.querySelectorAll('[data-tache]:not([data-finie])'), function (boite) {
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
  });

  /* ---------- Tout cocher ---------- */
  document.addEventListener('click', function (e) {
    var b = plusProche(e.target, '[data-cocher]');
    if (!b || !b.form) return;
    var cases = b.form.querySelectorAll('input[type="checkbox"][name="' + b.getAttribute('data-cocher') + '"]');
    var tout = Array.prototype.every.call(cases, function (c) { return c.checked; });
    Array.prototype.forEach.call(cases, function (c) { c.checked = !tout; });
  });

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
        .then(function (r) { dire(r.erreur || r.message || 'Enregistré.', r.erreur ? 'erreur' : 'ok'); })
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
     Fond : la couleur du site, puis l'image du modèle cadrée par deux curseurs, assombrie par un voile ; le texte se pose sur la marge du bas.
     cfg : fond (couleur), photo, logo (Image ou null), signature, dispo, cadrage [x, y] en %, voile (0 à 1), couleur du texte, afficherLogo, kicker, date,
     titre, mention, lieu, citation, lignes [[date, titre, lieu], …]. */
  var SERIF = '"Inria Serif", Georgia, serif', SANS = 'Inter, system-ui, sans-serif';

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
    if (cfg.photo) {
      // l'image couvre le format, cadrée par les deux curseurs ; un voile de la couleur du site la fond vers le bas, où vient le texte
      var e = Math.max(L / cfg.photo.naturalWidth, H / cfg.photo.naturalHeight), l = cfg.photo.naturalWidth * e, h = cfg.photo.naturalHeight * e;
      x.drawImage(cfg.photo, (L - l) * (cfg.cadrage[0] || 0) / 100, (H - h) * (cfg.cadrage[1] || 0) / 100, l, h);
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
      return {fond: forme.getAttribute('data-fond') || '#0b1a30', photo: photo, logo: logo, signature: forme.getAttribute('data-signature') || '', dispo: forme.getAttribute('data-disposition') || 'annonce',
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
    function dessiner() {
      if (!logo && logo !== false) return;
      var dispo = val('disposition', 'annonce'), ex = EXEMPLES[dispo] || EXEMPLES.annonce, logoCoche = champ('logo');
      var cfg = {fond: boite.getAttribute('data-fond') || '#0b1a30', photo: photo, logo: logo || null, signature: boite.getAttribute('data-signature') || '', dispo: dispo,
        cadrage: [parseFloat(val('cadrage_x', 50)), parseFloat(val('cadrage_y', 30))], voile: parseFloat(val('voile', 80)) / 100, couleur: val('couleur_texte', '#ffffff') || '#ffffff',
        afficherLogo: logoCoche ? logoCoche.checked : true, kicker: val('kicker', ''), date: ex.date || '', titre: ex.titre || '', mention: ex.mention || '', lieu: ex.lieu || '', citation: ex.citation || '', lignes: ex.lignes || []};
      dessinerVisuel(canvas, 1080, 1350, cfg);
    }
    function adresseFond() {
      var f = champ('fond_fichier');
      if (f && f.files && f.files[0]) { if (objet) URL.revokeObjectURL(objet); objet = URL.createObjectURL(f.files[0]); return objet; }
      var s = champ('fond_media_id');
      if (s && s.value) { var o = s.options[s.selectedIndex]; return o ? (o.getAttribute('data-adresse') || '') : ''; }
      return '';
    }
    function charger() {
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
