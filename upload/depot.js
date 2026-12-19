/* ==========================================================================
   depot.js · la page de dépôt d'un concert (upload/?z=…, Pupitre 1.12) : montre les fichiers
   choisis et leur poids avant l'envoi, refuse ce qui dépasse la limite, dit que l'envoi est en
   cours. 1.14 : les liens (de zéro à plusieurs) : « Ajouter un lien » ajoute une case ; l'envoi
   part avec des fichiers, des liens, ou les deux. Sans script, la page marche pareil, avec moins
   de confort (une case de lien par envoi). ES5 : rien de récent.
   ========================================================================== */
(function () {
  'use strict';

  var en = document.documentElement.lang === 'en';                 // la page est en français ou en anglais : ses unités aussi
  function poids(n) {
    var l = en ? 'en' : 'fr';
    if (n >= 1048576) return (Math.round(n / 104857.6) / 10).toLocaleString(l) + (en ? ' MB' : ' Mo');
    return Math.max(1, Math.round(n / 1024)).toLocaleString(l) + (en ? ' KB' : ' ko');
  }
  Array.prototype.forEach.call(document.querySelectorAll('[data-depot]'), function (forme) {
    var champ = forme.querySelector('input[type="file"]');
    var liste = forme.querySelector('[data-depot-liste]');
    var bouton = forme.querySelector('button[type="submit"]');
    var liens = forme.querySelector('[data-depot-liens]');
    var ajouter = forme.querySelector('[data-depot-lien-ajouter]');
    var max = parseInt(forme.getAttribute('data-depot-max') || '0', 10);
    var maxTotal = parseInt(forme.getAttribute('data-depot-total') || '0', 10);
    var maxLiens = parseInt(forme.getAttribute('data-depot-liens-max') || '20', 10);
    var refus = false;
    if (!champ || !liste) return;
    function cases() { return liens ? liens.querySelectorAll('input[name="liens[]"]') : []; }
    function desLiens() {
      return Array.prototype.some.call(cases(), function (c) { return c.value.replace(/\s/g, '') !== ''; });
    }
    function etat() {
      if (bouton) bouton.disabled = refus || (!champ.files.length && !desLiens());
      if (ajouter) ajouter.hidden = cases().length >= maxLiens;
    }
    function montrer() {
      liste.textContent = '';
      var total = 0;
      refus = false;
      Array.prototype.forEach.call(champ.files, function (f) {
        var li = document.createElement('li');
        var trop = max && f.size > max;
        total += f.size;
        refus = refus || trop;
        li.textContent = f.name + ' · ' + poids(f.size) + (trop ? ' · ' + (forme.getAttribute('data-depot-trop') || 'trop lourd') : '');
        if (trop) li.className = 'requis';
        liste.appendChild(li);
      });
      if (maxTotal && total > maxTotal) {
        refus = true;
        var li = document.createElement('li');
        li.className = 'requis';
        li.textContent = (forme.getAttribute('data-depot-trop-total') || 'Trop de fichiers à la fois') + ' (' + poids(total) + ')';
        liste.appendChild(li);
      }
      etat();
    }
    champ.addEventListener('change', montrer);
    if (liens) liens.addEventListener('input', etat);
    if (ajouter && liens) {
      ajouter.addEventListener('click', function () {
        var n = cases().length + 1;
        if (n > maxLiens) return;
        var li = document.createElement('li');
        var c = document.createElement('input');
        c.type = 'text';
        c.name = 'liens[]';
        c.setAttribute('inputmode', 'url');
        c.setAttribute('autocomplete', 'off');
        c.setAttribute('spellcheck', 'false');
        c.maxLength = 2000;
        c.placeholder = 'https://';
        c.setAttribute('aria-label', (liens.getAttribute('data-depot-lien-n') || 'Lien %d').replace('%d', n));
        li.appendChild(c);
        liens.appendChild(li);
        c.focus();
        etat();
      });
    }
    forme.addEventListener('submit', function () {
      if (bouton) { bouton.disabled = true; bouton.textContent = forme.getAttribute('data-depot-envoi') || '…'; }
    });
    montrer();
  });
})();
