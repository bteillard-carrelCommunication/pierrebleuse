<?php
/**
 * Range dans la médiathèque ce que l'atelier « Visuels de la nuée » a dessiné dans le navigateur : des images PNG, ou une vidéo
 * enregistrée (MP4 ou WebM selon le navigateur), convertie ici en MP4 H.264 quand ffmpeg est sur le serveur (inclus/nuee.php).
 * L'atelier envoie un fichier par appel, l'un après l'autre.
 *
 *     POST multipart : genre (image | video), titre, credit, fichiers[]
 *     Réponse : { ok, medias: [{ id, nom, url, adresse, converti }], erreurs, ffmpeg }
 */

require __DIR__ . '/../inclus/amorce.php';

if (!est_post()) repondre_json(['erreur' => 'Méthode refusée.'], 405);
verifier_csrf();
if (!peut('medias')) repondre_json(['erreur' => 'Accès refusé.'], 403);

$genre = recu('genre') === 'video' ? 'video' : 'image';
$titre = mb_substr(recu('titre'), 0, 255) ?: 'Vol d\'étourneaux';
$credit = mb_substr(recu('credit'), 0, 255);
$recus = fichiers_recus('fichiers');
if (!$recus) {
    $trop = !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    repondre_json(['erreur' => $trop ? 'Le fichier est trop lourd pour ce serveur (' . ini_get('post_max_size') . ' au plus).' : 'Aucun fichier reçu.'], 400);
}
$meta = ['titre' => $titre, 'credit' => $credit, 'alt_en' => 'Starling murmuration: the flight drawn on the website',
    'droits' => 'Dessin généré par Pupitre d\'après le vol d\'étourneaux du site : libre d\'emploi pour la communication de l\'artiste.'];
$medias = [];
$erreurs = [];
foreach ($recus as $f) {
    $converti = false;
    if ($genre === 'video') {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) { $erreurs[] = $f['name'] . ' : ' . erreur_depot((int) $f['error']); continue; }
        if (!is_uploaded_file($f['tmp_name'])) { $erreurs[] = $f['name'] . ' : le fichier n\'a pas pu être reçu.'; continue; }
        // la vidéo est d'abord posée dans stockage/tmp, convertie si possible, puis rangée comme un fichier produit ici
        $tmp = dossier(STOCKAGE . '/tmp') . '/' . bin2hex(random_bytes(6)) . '-' . (slug(pathinfo((string) $f['name'], PATHINFO_FILENAME), 40) ?: 'video');
        if (!move_uploaded_file($f['tmp_name'], $tmp)) { $erreurs[] = $f['name'] . ' : le fichier n\'a pas pu être rangé (droits du dossier stockage).'; continue; }
        $source = $tmp;
        $nom = (string) $f['name'];
        if (nuee_ffmpeg() !== '' && nuee_video_convertir($tmp, $tmp . '.mp4') === '') {
            @unlink($tmp);
            $source = $tmp . '.mp4';
            $nom = preg_replace('/\.\w+$/', '', $nom) . '.mp4';
            $converti = true;
        }
        $id = media_ranger($source, $nom, $meta, ['video'], false, ['video/webm' => ['video', 'webm']]);
        @unlink($source);
    } else {
        $id = media_deposer($f, $meta, ['image']);
    }
    if (is_string($id)) { $erreurs[] = $f['name'] . ' : ' . $id; continue; }
    $medias[] = ['id' => $id, 'nom' => $titre, 'url' => url('media', ['id' => $id]), 'adresse' => media_adresse($id), 'converti' => $converti];
}
if (!$medias) repondre_json(['erreur' => implode(' ', $erreurs) ?: 'Rien n\'a été rangé.'], 422);
repondre_json(['ok' => true, 'medias' => $medias, 'erreurs' => $erreurs, 'ffmpeg' => nuee_ffmpeg() !== '']);
