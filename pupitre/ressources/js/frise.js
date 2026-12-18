/*
 * Agenda de la communication (1.13) : le défilement de la frise des concerts (pages/communication/frise.php, inclus/frise.php).
 * Sans ce script, la frise se lit et défile à la main ; avec lui :
 *   - au départ, la frise montre le concert choisi (data-choisi), sinon « aujourd'hui » ;
 *   - les boutons Précédents, Aujourd'hui, Suivants (data-frise-nav) ; les flèches du clavier, sur la frise ;
 *   - sur la bande de la saison, le cadre de ce que la frise montre (data-frise-fenetre).
 * Aucun script dans la page : la politique de sécurité de Pupitre le refuse (script-src 'self').
 */
(function () {
  'use strict';
  const piste = document.querySelector('[data-frise-piste]');
  if (!piste) return;
  const colonnes = Array.from(piste.querySelectorAll('.frise-concert'));
  const jour = piste.querySelector('[data-frise-jour]');
  const bande = document.querySelector('.frise-bande');
  const fenetre = document.querySelector('[data-frise-fenetre]');
  const boutons = document.querySelector('[data-frise-boutons]');
  const doux = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const largeur = () => (colonnes[0] ? colonnes[0].offsetWidth : 272);

  function versJour(anime) {
    const x = jour ? jour.offsetLeft : 0;
    piste.scrollTo({ left: Math.max(0, x - largeur() * 1.15), behavior: anime && doux ? 'smooth' : 'auto' });
  }
  function versColonne(col) {
    const dedans = col.offsetLeft >= piste.scrollLeft && col.offsetLeft + col.offsetWidth <= piste.scrollLeft + piste.clientWidth;
    if (!dedans) piste.scrollTo({ left: Math.max(0, col.offsetLeft - Math.max(0, (piste.clientWidth - col.offsetWidth) / 2)), behavior: 'auto' });
  }

  // le cadre de la bande de la saison : des colonnes visibles, de la première date de l'une à la dernière date de l'autre
  function cadre() {
    if (!bande || !fenetre || !colonnes.length) return;
    const debut = Date.parse(bande.dataset.debut), fin = Date.parse(bande.dataset.fin);
    const pct = (iso) => Math.max(0, Math.min(100, (Date.parse(iso) - debut) / (fin - debut) * 100));
    const W = largeur();
    const i0 = Math.max(0, Math.min(colonnes.length - 1, Math.floor((piste.scrollLeft + 8) / W)));
    const i1 = Math.max(i0, Math.min(colonnes.length - 1, Math.floor((piste.scrollLeft + piste.clientWidth - 40) / W)));
    const a = pct(colonnes[i0].dataset.premiere), b = pct(colonnes[i1].dataset.derniere);
    fenetre.style.left = 'calc(' + a + '% - 10px)';
    fenetre.style.width = 'calc(' + (b - a) + '% + 20px)';
    fenetre.hidden = false;
  }

  if (boutons) {
    boutons.hidden = false;
    boutons.addEventListener('click', (ev) => {
      const b = ev.target.closest('[data-frise-nav]');
      if (!b) return;
      const W = largeur();
      const pas = Math.max(W, Math.floor((piste.clientWidth - 40) / W) * W);
      if (b.dataset.friseNav === 'prec') piste.scrollBy({ left: -pas, behavior: doux ? 'smooth' : 'auto' });
      else if (b.dataset.friseNav === 'suiv') piste.scrollBy({ left: pas, behavior: doux ? 'smooth' : 'auto' });
      else versJour(true);
    });
  }
  piste.addEventListener('keydown', (ev) => {
    if (ev.target !== piste) return;
    if (ev.key === 'ArrowRight' || ev.key === 'ArrowLeft') {
      piste.scrollBy({ left: (ev.key === 'ArrowRight' ? 1 : -1) * largeur(), behavior: doux ? 'smooth' : 'auto' });
      ev.preventDefault();
    }
  });
  let attente = 0;
  piste.addEventListener('scroll', () => { cancelAnimationFrame(attente); attente = requestAnimationFrame(cadre); }, { passive: true });
  window.addEventListener('resize', () => { cancelAnimationFrame(attente); attente = requestAnimationFrame(cadre); });

  const choisi = piste.dataset.choisi && piste.querySelector('.frise-concert[data-id="' + piste.dataset.choisi + '"]');
  if (choisi) versColonne(choisi); else versJour(false);
  cadre();
})();
