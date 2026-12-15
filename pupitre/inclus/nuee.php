<?php
/**
 * La nuée dans Pupitre : l'atelier « Visuels de la nuée » (Médiathèque, pages/mediatheque/nuee.php) et le fond « vol d'étourneaux »
 * des visuels de publication (inclus/modeles.php, pupitre.js). Le dessin se fait dans le navigateur, par le moteur du site lui-même
 * (js/nuee.js et js/parametres.js, lus dans le dossier du site et servis par moteur-site.php) et ressources/js/nuee-visuel.js.
 * Rien n'est recopié : le vol est celui que le site montre, avec ses réglages.
 *
 * Ici : les formats proposés, les limites, les scripts à charger dans une page, la couleur de fond du site, la conversion d'une
 * vidéo enregistrée par le navigateur en MP4 pour les réseaux (ffmpeg, s'il est sur le serveur).
 */

defined('PUPITRE') or exit;

/** Formats proposés par l'atelier : clé => [libellé, largeur, hauteur, réseaux]. Le premier est coché au départ. */
const NUEE_FORMATS = [
    '1080x1350' => ['Publication, portrait', 1080, 1350, ['Instagram', 'Facebook', 'LinkedIn']],
    '1080x1080' => ['Publication, carré', 1080, 1080, ['Instagram', 'Facebook', 'LinkedIn', 'X']],
    '1080x1920' => ['Story, reel, short', 1080, 1920, ['Instagram', 'Facebook', 'TikTok', 'YouTube Shorts']],
    '1920x1080' => ['Paysage HD, vidéo', 1920, 1080, ['YouTube', 'LinkedIn', 'Facebook', 'X']],
    '1200x630' => ['Lien partagé, publication paysage', 1200, 630, ['Facebook', 'LinkedIn', 'aperçu d\'un lien']],
    '1600x900' => ['Publication, paysage', 1600, 900, ['X']],
    '1280x720' => ['Vignette de vidéo', 1280, 720, ['YouTube']],
    '851x315' => ['Couverture de page', 851, 315, ['Facebook']],
    '1584x396' => ['Bannière de profil', 1584, 396, ['LinkedIn']],
    '1500x500' => ['En-tête de profil', 1500, 500, ['X']],
    '2560x1440' => ['Bannière de chaîne', 2560, 1440, ['YouTube']],
];

/**
 * Les limites de l'atelier : côté d'une taille libre (px), surface d'une image carrousel compris (px² ; au-delà, Safari refuse le
 * canvas), nombre d'images d'un carrousel, durée d'une vidéo (s).
 */
const NUEE_LIMITES = ['cote_min' => 200, 'cote_max' => 4096, 'surface_max' => 16000000, 'carrousel_max' => 10, 'duree_min' => 2, 'duree_max' => 60];

/** Les scripts du site qui dessinent la nuée, dans js/ du site, servis par moteur-site.php. */
const NUEE_SCRIPTS_SITE = ['parametres.js', 'nuee.js'];

/** Le moteur du site est-il là ? '' si oui, sinon ce qui manque. */
function nuee_moteur_manque(): string
{
    $racine = site_racine();
    if ($racine === '') return 'le dossier du site est introuvable (réglage « Dossier du site »)';
    foreach (NUEE_SCRIPTS_SITE as $f) if (!is_file($racine . '/js/' . $f)) return 'le fichier js/' . $f . ' manque dans le dossier du site';
    return '';
}

/**
 * Les scripts à charger pour dessiner la nuée dans une page de Pupitre, dans l'ordre (gabarits/entete.php les écrit d'après $scripts) :
 * les deux du site, puis nuee-visuel.js. [] si le moteur manque : la page le dit, et les visuels se passent du vol.
 */
function nuee_scripts(): array
{
    if (nuee_moteur_manque() !== '') return [];
    $racine = site_racine();
    $l = [];
    foreach (NUEE_SCRIPTS_SITE as $f) $l[] = chemin_pupitre() . '/moteur-site.php?f=' . $f . '&v=' . (int) @filemtime($racine . '/js/' . $f);
    $l[] = chemin_pupitre() . '/ressources/js/nuee-visuel.js?v=' . VERSION_PUPITRE . '-' . (int) @filemtime(RACINE . '/ressources/js/nuee-visuel.js');
    return $l;
}

/** La couleur de fond du site, telle qu'il la montre aujourd'hui (css/reglages.css), sinon le réglage « Apparence ». */
function nuee_fond_site(): string
{
    return couleur_fond_publiee() ?: couleur_fond();
}

/** ffmpeg, s'il est là et si le serveur permet de lancer un outil ; '' sinon. */
function nuee_ffmpeg(): string
{
    return function_exists('exec') ? outil('ffmpeg', 'FFMPEG') : '';
}

/**
 * Convertit une vidéo enregistrée par le navigateur (MP4 fragmenté ou WebM) en MP4 H.264 lisible partout et accepté des réseaux :
 * yuv420p en plage vidéo limitée (Chrome enregistre en plage complète « yuvj420p », que certains lecteurs délavent ou bouchent),
 * 30 images par seconde, côtés pairs, en-tête en tête de fichier (faststart), sans piste son. Rend '' si tout va bien, sinon le message.
 */
function nuee_video_convertir(string $source, string $cible): string
{
    $ffmpeg = nuee_ffmpeg();
    if ($ffmpeg === '') return 'ffmpeg est introuvable sur ce serveur';
    $filtres = 'scale=trunc(iw/2)*2:trunc(ih/2)*2:in_range=auto:out_range=tv,fps=30,format=yuv420p';
    $commande = escapeshellarg($ffmpeg) . ' -y -loglevel error -i ' . escapeshellarg($source)
        . ' -an -vf ' . escapeshellarg($filtres) . ' -c:v libx264 -preset medium -crf 18 -color_range tv -movflags +faststart '
        . escapeshellarg($cible) . ' 2>&1';
    $lignes = [];
    exec($commande, $lignes, $code);
    if ($code !== 0 || !is_file($cible) || filesize($cible) === 0) {
        @unlink($cible);
        journal_fichier('erreurs', 'nuee-video : ffmpeg code ' . $code . ' · ' . mb_substr(implode(' / ', array_slice($lignes, -3)), 0, 300));
        return 'la conversion en MP4 a échoué (code ' . $code . ')';
    }
    return '';
}
