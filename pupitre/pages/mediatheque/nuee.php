<?php
/**
 * Visuels de la nuée : le vol d'étourneaux du site, en images (PNG) et en vidéos pour les réseaux, dessiné dans le navigateur par le
 * moteur du site lui-même, avec ses réglages (inclus/nuee.php, ressources/js/nuee-visuel.js). Fond au choix (celui du site, noir, blanc,
 * une couleur, ou sans fond), couleur des points (automatique ou choisie, 1.12), nombre de points (1.12), formats des réseaux ou
 * taille libre, carrousel (des images qui, mises bord à bord, n'en font qu'une),
 * durée d'une vidéo. Ce qui est généré se télécharge, ou se range dans la médiathèque (ajax/nuee.php).
 */

defined('PUPITRE') or exit;

$titre = 'Visuels de la nuée';
$manque = nuee_moteur_manque();
$scripts = nuee_scripts();
$lim = NUEE_LIMITES;
$fond_site = nuee_fond_site();
$ffmpeg = nuee_ffmpeg() !== '';
$artiste = reglage('artiste_nom');
?>
<div class="titre"><h1>Visuels de la nuée</h1><span class="titre__suite">le vol d'étourneaux du site, en images et en vidéos</span>
  <div class="titre__actions"><a class="bouton" href="<?= e(url('medias')) ?>"><?= icone('medias') ?>Médiathèque</a></div></div>
<p class="intro">Le vol d'étourneaux de l'accueil, tel que le site le dessine (mêmes réglages, même cadrage), pour les réseaux sociaux : des images PNG aux formats des réseaux, un carrousel dont les images mises bord à bord n'en font qu'une, ou une vidéo. Choisissez le fond, arrêtez le vol à l'instant voulu, générez : chaque fichier se télécharge, ou rejoint la médiathèque. Les modèles de publication peuvent aussi prendre ce vol comme fond de leurs visuels.</p>
<?php if ($manque !== ''): ?>
<div class="carte"><?= etat_vide('alerte', 'Le moteur du site est introuvable', 'Pupitre ne peut pas dessiner la nuée : ' . $manque . '.') ?></div>
<?php else: ?>
<div class="atelier" data-nuee-atelier data-fond-site="<?= e($fond_site) ?>" data-ajax="<?= e(chemin_pupitre()) ?>/ajax/nuee.php" data-nom="<?= e(slug($artiste ?: 'nuee', 30) ?: 'nuee') ?>-vol-d-etourneaux"
     data-cote-max="<?= (int) $lim['cote_max'] ?>" data-surface-max="<?= (int) $lim['surface_max'] ?>" data-carrousel-max="<?= (int) $lim['carrousel_max'] ?>"
     data-duree-min="<?= (int) $lim['duree_min'] ?>" data-duree-max="<?= (int) $lim['duree_max'] ?>" data-ffmpeg="<?= $ffmpeg ? '1' : '0' ?>">
  <form class="carte atelier__reglages" data-nuee-forme>
    <h2>Ce qu'on génère</h2>
    <fieldset class="champ"><legend>Image ou vidéo</legend>
      <ul class="cases">
        <li><label><input type="radio" name="genre" value="image" checked> Des images PNG</label></li>
        <li><label><input type="radio" name="genre" value="video"> Une vidéo <span class="discret">enregistrée en direct, au premier format coché</span></label></li>
      </ul></fieldset>
    <div class="champ" data-si-video hidden><label for="nuee-duree">Durée de la vidéo (secondes)</label>
      <input type="number" id="nuee-duree" name="duree" min="<?= (int) $lim['duree_min'] ?>" max="<?= (int) $lim['duree_max'] ?>" step="1" value="8" aria-describedby="nuee-duree-aide">
      <p class="aide" id="nuee-duree-aide">De <?= (int) $lim['duree_min'] ?> à <?= (int) $lim['duree_max'] ?> secondes. La vidéo s'enregistre en direct, à partir de l'instant affiché par l'aperçu : gardez cette page visible pendant l'enregistrement. <?= $ffmpeg ? 'Rangée dans la médiathèque, elle est convertie en MP4 H.264, le format que les réseaux attendent.' : 'Ce serveur n\'a pas ffmpeg : la vidéo est rangée telle que le navigateur la produit (MP4 ou WebM selon lui).' ?></p></div>

    <h2>Le fond</h2>
    <fieldset class="champ"><legend>Fond</legend>
      <ul class="cases">
        <li><label><input type="radio" name="fond" value="site" checked> Comme sur le site <span class="atelier__pastille" style="background:<?= e($fond_site) ?>" aria-hidden="true"></span> <span class="discret"><?= e($fond_site) ?></span></label></li>
        <li><label><input type="radio" name="fond" value="noir"> Noir</label></li>
        <li><label><input type="radio" name="fond" value="blanc"> Blanc <span class="discret">le vol s'imprime en sombre</span></label></li>
        <li><label><input type="radio" name="fond" value="transparent"> Sans fond <span class="discret">PNG transparent, à poser sur une image sombre</span></label></li>
        <li><label><input type="radio" name="fond" value="hex"> Une couleur</label> <input type="color" name="fond_hex" value="#1a2a44" aria-label="La couleur du fond" data-si-hex hidden></li>
      </ul></fieldset>
    <fieldset class="champ"><legend>Couleur des points</legend>
      <ul class="cases">
        <li><label><input type="radio" name="points" value="auto" checked> Automatique <span class="discret">clairs sur un fond sombre, comme sur le site ; sombres sur un fond clair</span></label></li>
        <li><label><input type="radio" name="points" value="couleur"> Une couleur</label> <input type="color" name="points_hex" value="#ffffff" aria-label="La couleur des points" data-si-points hidden></li>
      </ul>
      <p class="aide" data-si-points hidden>Les points prennent cette couleur, plus ou moins intense selon leur lumière : les cœurs denses la portent pleine, les points épars se fondent dans le fond.</p>
      <p class="message message--alerte" data-nuee-points-alerte hidden>Cette couleur est très proche de celle du fond : le vol se verra à peine.</p></fieldset>

    <h2>Les formats</h2>
    <fieldset class="champ"><legend>Formats des réseaux</legend>
      <ul class="cases cases--defile">
        <?php $premier = true; foreach (NUEE_FORMATS as $cle => [$libelle, $l, $h, $reseaux]): ?>
        <li><label><input type="checkbox" name="format" value="<?= e($cle) ?>" data-largeur="<?= (int) $l ?>" data-hauteur="<?= (int) $h ?>" data-reseaux="<?= e(implode(', ', $reseaux)) ?>"<?= $premier ? ' checked' : '' ?>> <?= e($libelle) ?> <span class="discret"><?= (int) $l ?> × <?= (int) $h ?> · <?= e(implode(', ', $reseaux)) ?></span></label></li>
        <?php $premier = false; endforeach; ?>
      </ul></fieldset>
    <?= champ_case('libre', 'Une taille libre', false, ['aide' => 'Largeur et hauteur en pixels, de ' . (int) $lim['cote_min'] . ' à ' . (int) $lim['cote_max'] . ' de côté.']) ?>
    <div class="colonnes" data-si-libre hidden>
      <div class="champ"><label for="nuee-largeur">Largeur</label><input type="number" id="nuee-largeur" name="largeur" min="<?= (int) $lim['cote_min'] ?>" max="<?= (int) $lim['cote_max'] ?>" step="1" value="1920"></div>
      <div class="champ"><label for="nuee-hauteur">Hauteur</label><input type="number" id="nuee-hauteur" name="hauteur" min="<?= (int) $lim['cote_min'] ?>" max="<?= (int) $lim['cote_max'] ?>" step="1" value="1080"></div>
    </div>
    <div class="champ" data-si-image><label for="nuee-carrousel">Carrousel : nombre d'images</label>
      <input type="number" id="nuee-carrousel" name="carrousel" min="1" max="<?= (int) $lim['carrousel_max'] ?>" step="1" value="1" aria-describedby="nuee-carrousel-aide">
      <p class="aide" id="nuee-carrousel-aide">1 : une seule image. Davantage : autant d'images du format choisi qui, mises bord à bord, n'en font qu'une ; sur Instagram, on glisse de l'une à l'autre comme sur un seul panorama. Jusqu'à <?= (int) $lim['carrousel_max'] ?>, moins pour les grands formats.</p></div>

    <h2>Le vol</h2>
    <div class="colonnes">
      <div class="champ"><label for="nuee-cadrage-x">Cadrage horizontal</label><input type="range" id="nuee-cadrage-x" name="cadrage_x" min="0" max="100" value="60"></div>
      <div class="champ"><label for="nuee-cadrage-y">Cadrage vertical</label><input type="range" id="nuee-cadrage-y" name="cadrage_y" min="0" max="100" value="40"></div>
    </div>
    <p class="aide aide--haut">Le site cadre le vol à 60 / 40 : c'est le réglage de départ. Dans un format étroit, le vol se resserre de lui-même, comme sur un téléphone.</p>
    <div class="champ"><label for="nuee-densite">Nombre de points</label>
      <input type="range" id="nuee-densite" name="densite" min="0" max="1000" step="1" value="506" aria-describedby="nuee-densite-aide">
      <p class="aide" id="nuee-densite-aide"><output data-nuee-densite-valeur for="nuee-densite">23 000 points, comme sur le site</output>. Le réglage « nombre de particules » du site ; comme sur le site, le vol en allume plus ou moins selon son intensité. Moins de points : un vol plus aérien ; davantage : des cœurs plus denses et plus lumineux.</p>
      <p><button type="button" class="bouton bouton--petit" data-nuee-densite-site>Revenir au réglage du site</button></p></div>
    <?= champ_choix('figure', 'Figure', ['auto' => 'Comme sur le site : les figures s\'enchaînent', 'traine' => 'Traîne : des filets qui s\'enroulent', 'masse' => 'Masse : un corps compact', 'voile' => 'Voile : une draperie', 'fil' => 'Fil'], 'auto', ['aide' => 'Le site enchaîne les figures de lui-même ; en imposer une fige le vol dans cette figure, le mouvement continue.']) ?>

    <h2>Téléchargement et médiathèque</h2>
    <fieldset class="champ"><legend>À chaque génération</legend>
      <ul class="cases">
        <li><label><input type="checkbox" name="telecharger" value="1" checked> Télécharger les fichiers <span class="discret">sur ce poste</span></label></li>
        <li><label><input type="checkbox" name="ranger" value="1" checked> Les ranger dans la médiathèque</label></li>
      </ul></fieldset>
    <?= champ('titre', 'Nom des fichiers rangés', 'Vol d\'étourneaux', ['max' => 120]) ?>
    <?= champ('credit', 'Crédit', '', ['max' => 255, 'aide' => 'Facultatif : qui créditer quand l\'image paraît.']) ?>
    <div class="actions"><button type="button" class="bouton bouton--plein" data-nuee-generer data-image="Générer les images" data-video="Enregistrer la vidéo"><?= icone('visuels') ?><span data-nuee-generer-texte>Générer les images</span></button></div>
    <p class="aide" data-nuee-etat role="status" aria-live="polite"></p>
  </form>

  <div class="atelier__droite">
    <div class="carte">
      <h2>Le vol, en direct</h2>
      <div class="atelier__toile"><canvas data-nuee-apercu width="480" height="600" role="img" aria-label="Aperçu du vol d'étourneaux, au premier format coché"></canvas></div>
      <div class="atelier__transport">
        <button type="button" class="bouton bouton--petit" data-nuee-lecture data-lire="Lecture" data-pause="Pause" aria-pressed="true">Pause</button>
        <label class="atelier__instant"><span class="sr">Instant du vol, en secondes</span><input type="range" data-nuee-instant min="0" max="120" step="0.1" value="8"></label>
        <output data-nuee-temps aria-live="off">8,0 s</output>
      </div>
      <p class="aide">Le vol se déroule comme sur le site, sans musique. Mettez en pause, ou déplacez le curseur, pour choisir l'instant des images ; une vidéo part de l'instant affiché. L'aperçu montre le premier format coché et, en carrousel, les coupes entre les images.</p>
    </div>
    <div class="carte atelier__resultats" data-nuee-resultats hidden>
      <h2>Fichiers générés</h2>
      <div class="gabarit__apercus atelier__liste" data-nuee-liste></div>
      <div class="actions"><button type="button" class="bouton bouton--sombre" data-nuee-ranger disabled><?= icone('medias') ?>Ranger dans la médiathèque</button></div>
      <p class="aide">Chaque fichier se télécharge de nouveau par son bouton. « Ranger dans la médiathèque » sert à ce qui n'y est pas encore (case décochée, ou dépôt manqué).</p>
      <p class="aide" data-nuee-ranger-etat role="status" aria-live="polite"></p>
    </div>
  </div>
</div>
<?php endif; ?>
