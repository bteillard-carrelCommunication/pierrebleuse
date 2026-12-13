/* Pupitre : le menu latéral reprend la position où on l'a laissé, avant le premier affichage de la page.
   Chargé juste après le menu (gabarits/entete.php), sans « defer » : c'est ce qui évite de le voir remonter puis redescendre.
   La position est retenue par ressources/js/pupitre.js (sessionStorage, clé « pupitre-menu-defilement »). */
(function () {
  'use strict';
  try {
    var menu = document.querySelector('.menu');
    var haut = parseInt(window.sessionStorage.getItem('pupitre-menu-defilement') || '', 10);
    if (menu && haut > 0) menu.scrollTop = haut;
  } catch (e) { /* stockage indisponible : le menu s'ouvre en haut */ }
})();
