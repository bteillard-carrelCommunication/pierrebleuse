/* ==========================================================================
   Consentement à la mesure d'audience (15/12/2026)

   Un tout petit bandeau fixe, en bas à droite, posé seulement si la page porte une balise de
   mesure (window.pbMesure, écrit par Pupitre dans la zone MESURE de l'en-tête, et seulement sur
   l'hôte public du site) et si le visiteur n'a pas encore choisi.
   - Oui : la balise se charge (pbMesure.charger()), à cette page et aux suivantes, pendant six
     mois, sans redemander.
   - Non : rien ne part vers Google, et la question n'est pas reposée pendant six mois.
   Le choix est gardé dans le stockage local du navigateur (clé pb-consentement, « oui|AAAA-MM-JJ »
   ou « non|AAAA-MM-JJ »), jamais transmis. Il se refait depuis la page Confidentialité : un lien
   vers #consentement rouvre le bandeau (sur la page même, ou en arrivant avec cette ancre).
   Textes : libellés consentement.* (Pupitre › Site internet › Blocs › Pied de page, publiés dans
   data/libelles.js), avec un secours ici. La langue est celle de la page (js/contenu.js).
   Sans balise (poste de développement, adresse technique du serveur, réglage vide) : rien.
   Chargé en defer, après contenu.js ; ES2020 au plus (outils/syntaxe.sh).
   ========================================================================== */
(function () {
  'use strict';

  var CLE = 'pb-consentement';
  var JOURS = 183;                                     /* six mois : au-delà, la question est reposée (CNIL) */
  var mesure = window.pbMesure || null;
  var SC = window.SiteContenu || null;
  var langue = (SC && SC.langue) || document.documentElement.lang || 'en';
  var racine = document.documentElement;
  var bandeau = null;

  /* Secours si data/libelles.js ne porte pas (encore) ces clés : [français, anglais]. */
  var SECOURS = {
    'consentement.texte': ['Autoriser la mesure d’audience (Google Analytics) ?', 'Allow audience measurement (Google Analytics)?'],
    'consentement.accepter': ['Oui', 'Yes'],
    'consentement.refuser': ['Non', 'No'],
    'consentement.savoir': ['En savoir plus', 'Learn more']
  };

  function texte(cle) {
    var s = SC ? SC.t(cle) : '';
    return s || SECOURS[cle][langue === 'fr' ? 0 : 1];
  }
  function echapper(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function html(s) { return SC ? SC.html(s) : echapper(s); }
  function brut(s) { return SC ? SC.brut(s) : String(s); }

  /* ---------- le choix gardé ---------- */

  function lire() {
    var v = null;
    try { v = window.localStorage.getItem(CLE); } catch (e) { return null; }
    var m = /^(oui|non)\|(\d{4}-\d{2}-\d{2})$/.exec(v || '');
    if (!m) return null;
    var age = (Date.now() - new Date(m[2] + 'T00:00:00Z').getTime()) / 86400000;
    if (!(age >= 0 && age < JOURS)) return null;        /* date illisible ou choix trop ancien : on redemande */
    return m[1];
  }
  function ecrire(choix) {
    try { window.localStorage.setItem(CLE, choix + '|' + new Date().toISOString().slice(0, 10)); }
    catch (e) { /* stockage indisponible : le choix vaut pour cette page */ }
  }

  /* ---------- la balise ---------- */

  function charger() {
    if (!mesure || typeof mesure.charger !== 'function') return;
    try { mesure.charger(); } catch (e) { if (window.console) console.error(e); }
  }

  /* ---------- le bandeau ---------- */

  function mesurer() {
    if (!bandeau || bandeau.hidden) return;
    racine.style.setProperty('--consentement-h', bandeau.offsetHeight + 'px');
  }
  function fermer() {
    if (!bandeau) return;
    bandeau.hidden = true;
    racine.classList.remove('consentement-visible');
    racine.style.removeProperty('--consentement-h');
  }
  function choisir(choix) {
    if (choix !== 'oui' && choix !== 'non') return;
    ecrire(choix);
    fermer();
    if (choix === 'oui') charger();
  }
  function construire() {
    /* le lien vers la page Confidentialité : celui du pied, tel que la page l'écrit (« ../confidentialite.html »
       depuis une page détaillée) ; pas de lien sur la page Confidentialité elle-même */
    var pied = document.querySelector('a[href$="confidentialite.html"]');
    var ici = /(^|\/)confidentialite\.html$/.test(window.location.pathname);
    var href = (pied ? pied.getAttribute('href') : 'confidentialite.html') + '#consentement';
    var a = document.createElement('aside');
    a.className = 'consentement';
    a.setAttribute('aria-label', brut(texte('consentement.texte')));
    a.innerHTML =
      '<span class="consentement__texte">' + html(texte('consentement.texte')) + '</span>' +
      '<span class="consentement__choix">' +
      '<button type="button" class="consentement__bouton" data-consentement="oui">' + html(texte('consentement.accepter')) + '</button>' +
      '<button type="button" class="consentement__bouton" data-consentement="non">' + html(texte('consentement.refuser')) + '</button>' +
      (ici ? '' : '<a class="consentement__savoir" href="' + echapper(href) + '">' + html(texte('consentement.savoir')) + '</a>') +
      '</span>';
    a.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('[data-consentement]') : null;
      if (b) choisir(b.getAttribute('data-consentement'));
    });
    document.body.appendChild(a);
    return a;
  }
  function ouvrir() {
    if (!mesure) return false;
    if (!bandeau) bandeau = construire();
    bandeau.hidden = false;
    racine.classList.add('consentement-visible');
    mesurer();
    return true;
  }

  /* Un lien vers #consentement sur la page même (« modifier mon choix » de la page Confidentialité) rouvre le
     bandeau. En phase de capture : avant le défilement doux de contenu.js, qui laisse un clic déjà traité. */
  function surClic(e) {
    var lien = e.target && e.target.closest ? e.target.closest('a[href$="#consentement"]') : null;
    if (!lien || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
    var u;
    try { u = new URL(lien.getAttribute('href'), window.location.href); } catch (err) { return; }
    if (u.origin !== window.location.origin || u.pathname !== window.location.pathname) return;   /* une autre page : on y va */
    e.preventDefault();
    ouvrir();
  }

  function demarrer() {
    if (!mesure) return;                                /* pas de balise sur cette page : rien à demander */
    var choix = lire();
    if (choix === 'oui') charger();
    if (choix === null || window.location.hash === '#consentement') ouvrir();
    window.addEventListener('resize', mesurer);
    window.addEventListener('hashchange', function () { if (window.location.hash === '#consentement') ouvrir(); });
    document.addEventListener('click', surClic, true);
  }

  if (document.body) demarrer();
  else document.addEventListener('DOMContentLoaded', demarrer);

  /* pour le diagnostic et les essais */
  window.pbConsentement = { cle: CLE, etat: lire, ouvrir: ouvrir, choisir: choisir, actif: !!mesure };
})();
