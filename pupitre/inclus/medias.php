<?php
/**
 * Médiathèque : dépôt, contrôle, emplois d'un média.
 *
 * Un fichier déposé est contrôlé (type réel lu dans le fichier, taille), renommé, et rangé dans
 * stockage/medias/, où le serveur web n'entre pas et où PHP ne s'exécute pas. Il n'est copié dans
 * assets/ du site qu'à la publication, s'il est employé.
 *
 * Un média peut aussi n'être qu'une adresse externe (image, son, vidéo hébergée, lien YouTube) :
 * rien n'est alors téléchargé ni copié, le site lit le média là où il est.
 *
 * Une seule médiathèque pour tout Pupitre. Le média porte ce qui lui est propre (titre, crédit,
 * droits, texte alternatif) ; ses usages (media_emplois()) disent où il sert. Il sert à plusieurs
 * endroits sans être copié, et ne se supprime pas tant qu'il est employé.
 */

defined('PUPITRE') or exit;

const TYPES_MEDIA = ['image' => 'Image', 'son' => 'Son', 'video' => 'Vidéo', 'document' => 'Document'];

/** Types réels acceptés : type MIME => [type de média, extension]. */
const MIMES_ACCEPTES = [
    'image/jpeg' => ['image', 'jpg'],
    'image/png' => ['image', 'png'],
    'image/webp' => ['image', 'webp'],
    'image/svg+xml' => ['image', 'svg'],
    'audio/mp4' => ['son', 'm4a'],
    'audio/x-m4a' => ['son', 'm4a'],
    'audio/aac' => ['son', 'aac'],
    'audio/mpeg' => ['son', 'mp3'],
    'video/mp4' => ['video', 'mp4'],
    'application/pdf' => ['document', 'pdf'],
    'application/zip' => ['document', 'zip'],
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['document', 'docx'],
];

/** Taille maximale par type, en octets (et jamais plus que ce que PHP accepte). */
const TAILLES_MAX = ['image' => 20971520, 'son' => 62914560, 'video' => 62914560, 'document' => 62914560];

function octets_ini(string $v): int
{
    $n = (int) $v;
    return match (strtolower(substr(trim($v), -1))) { 'g' => $n * 1073741824, 'm' => $n * 1048576, 'k' => $n * 1024, default => $n };
}

function taille_max(string $type): int
{
    $php = min(octets_ini(ini_get('upload_max_filesize')), octets_ini(ini_get('post_max_size')));
    return min(TAILLES_MAX[$type] ?? 20971520, $php > 0 ? $php : PHP_INT_MAX);
}

/** Message lisible pour une erreur de dépôt de PHP. */
function erreur_depot(int $code): string
{
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Le fichier est trop lourd pour ce serveur.',
        UPLOAD_ERR_PARTIAL => 'Le dépôt a été interrompu. Recommencez.',
        UPLOAD_ERR_NO_FILE => 'Aucun fichier n\'a été choisi.',
        default => 'Le fichier n\'a pas pu être reçu.',
    };
}

/**
 * Contrôle un fichier reçu : type réel et taille. Rend [type de média, extension, type MIME], ou
 * une chaîne : le message d'erreur. $attendus : types de médias acceptés ici.
 */
function fichier_controler(string $chemin, string $nom_origine, array $attendus = [], array $mimes_en_plus = [])
{
    $acceptes = MIMES_ACCEPTES + $mimes_en_plus;          // $mimes_en_plus : types admis ici seulement (même forme que MIMES_ACCEPTES)
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($chemin);
    $ext = strtolower(pathinfo($nom_origine, PATHINFO_EXTENSION));
    // un .m4a se présente parfois comme une vidéo MP4 sans image, un .docx comme une archive, un .svg comme du texte
    if ($mime === 'video/mp4' && $ext === 'm4a') $mime = 'audio/mp4';
    if ($mime === 'application/zip' && $ext === 'docx') $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    if (in_array($mime, ['text/plain', 'text/xml', 'application/xml', 'image/svg'], true) && $ext === 'svg') $mime = 'image/svg+xml';
    if (!isset($acceptes[$mime])) return 'Ce type de fichier n\'est pas accepté (' . $mime . ').';
    [$type, $extension] = $acceptes[$mime];
    if ($attendus && !in_array($type, $attendus, true)) {
        return 'Ici, on attend ' . implode(' ou ', array_map(fn($t) => mb_strtolower(TYPES_MEDIA[$t]), $attendus)) . '.';
    }
    $taille = (int) filesize($chemin);
    if ($taille <= 0) return 'Le fichier est vide.';
    if ($taille > taille_max($type)) return 'Le fichier dépasse ' . taille_lisible(taille_max($type)) . '.';
    if ($mime === 'image/svg+xml') {
        // un SVG peut porter du script : on le refuse dans ce cas
        $svg = file_get_contents($chemin);
        if (stripos($svg, '<svg') === false || preg_match('/<script|<foreignObject|\son\w+\s*=|javascript:|<!ENTITY/i', $svg)) {
            return 'Ce SVG contient autre chose qu\'un dessin : il est refusé.';
        }
    }
    return [$type, $extension, $mime];
}

/**
 * Les fichiers reçus d'un champ, qu'il en accepte un ou plusieurs (`multiple`, nom en « [] ») : une liste de
 * tableaux au format de $_FILES, un par fichier réellement choisi.
 */
function fichiers_recus(string $champ): array
{
    $f = $_FILES[$champ] ?? null;
    if (!is_array($f) || !isset($f['name'])) return [];
    if (!is_array($f['name'])) return ((string) $f['name'] === '') ? [] : [$f];
    $l = [];
    foreach ($f['name'] as $i => $nom) {
        if ((string) $nom === '') continue;
        $l[] = ['name' => $nom, 'type' => $f['type'][$i] ?? '', 'tmp_name' => $f['tmp_name'][$i] ?? '', 'error' => $f['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $f['size'][$i] ?? 0];
    }
    return $l;
}

/**
 * Range un fichier reçu ($_FILES) dans la médiathèque. Rend l'identifiant du média, ou une
 * chaîne : le message d'erreur.
 */
function media_deposer(array $recu, array $meta = [], array $attendus = [])
{
    if (($recu['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return erreur_depot((int) ($recu['error'] ?? UPLOAD_ERR_NO_FILE));
    if (!is_uploaded_file($recu['tmp_name'])) return 'Le fichier n\'a pas pu être reçu.';
    return media_ranger($recu['tmp_name'], (string) $recu['name'], $meta, $attendus, true);
}

/**
 * Range dans la médiathèque un fichier qui est déjà sur le disque : contrôle, renommage, fiche. $televerse : le fichier vient d'un
 * envoi (move_uploaded_file) ; sinon il est déplacé (un fichier produit ici, par exemple une vidéo convertie par ajax/nuee.php).
 * $mimes_en_plus : types acceptés ici en plus de MIMES_ACCEPTES. $meta : titre, alt_en, credit, droits. Rend l'identifiant du média,
 * ou une chaîne : le message d'erreur.
 */
function media_ranger(string $chemin, string $nom_origine, array $meta = [], array $attendus = [], bool $televerse = false, array $mimes_en_plus = [])
{
    $controle = fichier_controler($chemin, $nom_origine, $attendus, $mimes_en_plus);
    if (is_string($controle)) return $controle;
    [$type, $extension, $mime] = $controle;
    $nom = date('Ymd') . '-' . bin2hex(random_bytes(4)) . '-' . (slug(pathinfo($nom_origine, PATHINFO_FILENAME), 40) ?: 'fichier') . '.' . $extension;
    $cible = dossier(STOCKAGE . '/medias') . '/' . $nom;
    if (!($televerse ? move_uploaded_file($chemin, $cible) : @rename($chemin, $cible))) return 'Le fichier n\'a pas pu être rangé (droits du dossier stockage/medias).';
    @chmod($cible, 0644);
    $largeur = $hauteur = null;
    if ($type === 'image' && $extension !== 'svg' && ($t = @getimagesize($cible))) [$largeur, $hauteur] = [$t[0], $t[1]];
    $c = compte();
    $id = objet_enregistrer('medias', null, [
        'type' => $type,
        'fichier' => $nom,
        'nom_origine' => mb_substr($nom_origine, 0, 255),
        'titre' => mb_substr(trim((string) ($meta['titre'] ?? '')), 0, 255),
        'mime' => $mime,
        'taille' => (int) filesize($cible),
        'largeur' => $largeur,
        'hauteur' => $hauteur,
        'alt_en' => mb_substr(trim((string) ($meta['alt_en'] ?? '')), 0, 500),
        'credit' => mb_substr(trim((string) ($meta['credit'] ?? '')), 0, 255),
        'droits' => trim((string) ($meta['droits'] ?? '')),
        'cree_par' => $c['id'] ?? null,
    ], 'media', $nom_origine);
    $GLOBALS['medias_perimes'] = true;
    return $id;
}

/** Adresse acceptée pour un média externe : http ou https, sans espace ni guillemet. */
function adresse_media_valide(string $u): bool
{
    return $u !== '' && (bool) preg_match('#^https?://[^\s<>"\']+$#i', $u) && strlen($u) <= 500;
}

/** Identifiant d'une vidéo YouTube lu dans une adresse (watch?v=, youtu.be/, embed/, shorts/, live/) ; '' sinon. */
function youtube_id(string $u): string
{
    if (!preg_match('#^https?://(?:www\.|m\.)?(?:youtube\.com|youtube-nocookie\.com|youtu\.be)/#i', $u)) return '';
    return preg_match('#(?:[?&]v=|youtu\.be/|/embed/|/shorts/|/live/)([\w-]{6,20})#', $u, $m) ? $m[1] : '';
}

/** Identifiant YouTube d'un média à adresse externe ; '' si ce n'en est pas un. */
function media_youtube(?array $m): string
{
    return ($m && ($m['url_externe'] ?? '') !== '') ? youtube_id($m['url_externe']) : '';
}

/** Type d'un média d'après l'extension du fichier que désigne son adresse : image, son, video ; '' si elle ne dit rien. */
function adresse_media_type(string $url): string
{
    $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg', 'gif', 'avif'], true)) return 'image';
    if (in_array($ext, ['mp4', 'webm', 'mov', 'm4v'], true)) return 'video';
    if (in_array($ext, ['mp3', 'm4a', 'aac', 'ogg', 'wav'], true)) return 'son';
    return '';
}

/**
 * Le service d'une adresse qui mène à une PAGE et non à un fichier (Vimeo, Google Drive…) : le site ne sait pas la lire,
 * il ne lit que YouTube ou un fichier. '' si l'adresse n'est pas de ces services.
 */
function adresse_service_illisible(string $url): string
{
    $hote = strtolower((string) parse_url($url, PHP_URL_HOST));
    $services = ['vimeo.com' => 'Vimeo', 'dailymotion.com' => 'Dailymotion', 'dai.ly' => 'Dailymotion', 'facebook.com' => 'Facebook', 'fb.watch' => 'Facebook',
        'instagram.com' => 'Instagram', 'tiktok.com' => 'TikTok', 'drive.google.com' => 'Google Drive', 'docs.google.com' => 'Google Drive',
        'dropbox.com' => 'Dropbox', 'wetransfer.com' => 'WeTransfer', 'we.tl' => 'WeTransfer', 'youtube.com' => 'YouTube', 'youtu.be' => 'YouTube'];
    foreach ($services as $domaine => $nom) {
        if ($hote === $domaine || str_ends_with($hote, '.' . $domaine)) return $nom;
    }
    return '';
}

/**
 * Crée un média qui n'est qu'une adresse externe. $type : image, son, video ; vide : deviné d'après
 * l'adresse. Rend l'identifiant du média, ou une chaîne : le message d'erreur.
 */
function media_creer_externe(string $url, string $type = '', array $meta = [])
{
    $url = trim($url);
    if (!adresse_media_valide($url)) return 'Cette adresse est illisible : elle doit commencer par https:// ou http://.';
    $devine = youtube_id($url) !== '' ? 'video' : adresse_media_type($url);
    if ($devine === '' && ($service = adresse_service_illisible($url)) !== '') {
        // une page de service, sans fichier au bout : la déclarer « vidéo » donnerait un bloc vide sur le site
        return $service === 'YouTube'
            ? 'Ce lien YouTube ne désigne pas une vidéo (une chaîne, une liste de lecture ?). Donnez le lien d\'une vidéo : celui du bouton « Partager ».'
            : 'Le site ne sait pas lire une page ' . $service . '. Il lit un lien YouTube, ou un fichier : déposez la vidéo (MP4) ou donnez son lien YouTube.';
    }
    if ($type === '') {
        if ($devine === '') return 'Pupitre ne reconnaît pas ce que désigne cette adresse : ni un lien YouTube, ni un fichier dont le nom finit par .mp4, .jpg, .m4a… Si elle mène bien à un fichier, choisissez son type dans la liste « Type », à côté de l\'adresse.';
        $type = $devine;
    }
    if (!in_array($type, ['image', 'son', 'video'], true)) return 'Type de média inconnu.';
    $deja = bd_valeur('SELECT id FROM medias WHERE url_externe = ?', [$url]);
    if ($deja) return (int) $deja;                    // la même adresse n'entre pas deux fois
    $c = compte();
    $nom = youtube_id($url) !== '' ? 'YouTube ' . youtube_id($url) : (basename((string) parse_url($url, PHP_URL_PATH)) ?: (string) parse_url($url, PHP_URL_HOST));
    $id = objet_enregistrer('medias', null, [
        'type' => $type, 'url_externe' => $url, 'nom_origine' => mb_substr($nom, 0, 255),
        'titre' => mb_substr(trim((string) ($meta['titre'] ?? '')), 0, 255),
        'alt_en' => mb_substr(trim((string) ($meta['alt_en'] ?? '')), 0, 500),
        'credit' => mb_substr(trim((string) ($meta['credit'] ?? '')), 0, 255),
        'droits' => trim((string) ($meta['droits'] ?? '')),
        'cree_par' => $c['id'] ?? null,
    ], 'media', $nom);
    $GLOBALS['medias_perimes'] = true;
    return $id;
}

/** Un média peut-il sortir sur le site ? Un fichier ou une adresse, et des droits d'utilisation validés. */
function media_publiable(?array $m): bool
{
    if (!$m || (int) ($m['droits_valides'] ?? 1) !== 1) return false;
    return media_chemin_site($m) !== '';
}

/** Chemin du fichier d'un média sur le disque : dans stockage/, sinon dans le site. '' s'il manque. */
function media_fichier(array $m): string
{
    if (!empty($m['fichier'])) {
        $f = STOCKAGE . '/medias/' . basename($m['fichier']);
        if (is_file($f)) return $f;
    }
    if (!empty($m['chemin_site']) && ($racine = site_racine()) !== '') {
        $f = realpath($racine . '/' . $m['chemin_site']);
        if ($f && str_starts_with($f, $racine . DIRECTORY_SEPARATOR) && is_file($f)) return $f;
    }
    return '';
}

function media_adresse(int $id): string
{
    $m = medias_par_id()[$id] ?? null;
    if ($m && ($m['url_externe'] ?? '') !== '') return $m['url_externe'];
    return chemin_pupitre() . '/media.php?id=' . $id;
}

function media_nom(array $m): string
{
    if (trim((string) ($m['titre'] ?? '')) !== '') return $m['titre'];
    return $m['nom_origine'] !== '' ? $m['nom_origine'] : basename((string) ($m['chemin_site'] ?: $m['fichier']));
}

/**
 * Aperçu d'un média dans Pupitre : image, lecteur de son ou de vidéo, vignette d'une vidéo YouTube,
 * lien d'un document. $classe : classe CSS de l'image ou du lecteur.
 */
function media_apercu(?array $m, string $classe = 'apercu-media'): string
{
    if (!$m) return '<p class="rien">Pas de média.</p>';
    $id = (int) $m['id'];
    $externe = ($m['url_externe'] ?? '') !== '';
    if (!$externe && media_fichier($m) === '') return '<p class="message message--erreur">Le fichier de ce média est introuvable.</p>';
    $src = e(media_adresse($id));
    if ($m['type'] === 'image') return '<img class="' . e($classe) . '" src="' . $src . '" alt="' . e($m['alt_en']) . '" loading="lazy">';
    if ($m['type'] === 'son') return '<audio controls preload="none" src="' . $src . '"></audio>';
    if ($m['type'] === 'video') {
        $yt = media_youtube($m);
        if ($yt !== '') {
            return '<a class="apercu-youtube ' . e($classe) . '" href="' . e($m['url_externe']) . '" target="_blank" rel="noopener">'
                . '<img src="https://i.ytimg.com/vi/' . e($yt) . '/hqdefault.jpg" alt="" loading="lazy"><span>Vidéo YouTube · ouvrir</span></a>';
        }
        return '<video class="lecteur ' . e($classe) . '" controls preload="metadata" src="' . $src . '"></video>';
    }
    return '<p><a class="bouton" href="' . $src . '">Télécharger le document</a></p>';
}

/** Noms des objets qui emploient des médias par `medias_usages` : table => [nom, page de Pupitre, paramètre de la clé, paramètres fixes]. */
const OBJETS_A_MEDIAS = [
    'blocs' => ['Bloc', 'visuels', '', []],
    'disques' => ['Album', 'disque', 'id', []],
    'articles' => ['Article de presse', 'article', 'id', []],
    'communications' => ['Publication', 'communication', 'id', []],
];

/**
 * Les endroits où un média est employé : [[libellé, adresse dans Pupitre], …]. Tous les usages y
 * sont : ceux de `medias_usages` (éléments des blocs visuels, visuels des albums et des articles) et
 * ceux des tables qui ne désignent qu'un média (titres de la playlist, téléchargements, logos).
 */
function media_emplois(int $id): array
{
    $e = [];
    foreach (bd_lignes('SELECT * FROM medias_usages WHERE media_id = ? OR affiche_id = ? ORDER BY objet, objet_id, ordre', [$id, $id]) as $u) {
        [$nom, $page, $param, $fixes] = OBJETS_A_MEDIAS[$u['objet']] ?? [ucfirst($u['objet']), '', '', []];
        $libelle = $u['objet'] === 'blocs' ? (blocs_tous()[$u['objet_id']]['nom'] ?? $u['objet_id']) : '';
        if ($u['objet'] === 'disques') $libelle = (string) bd_valeur('SELECT titre FROM disques WHERE id = ?', [$u['objet_id']]);
        if ($u['objet'] === 'articles') $libelle = (string) bd_valeur('SELECT titre_en FROM articles WHERE id = ?', [$u['objet_id']]);
        if ($u['objet'] === 'communications') $libelle = (string) bd_valeur('SELECT titre FROM communications WHERE id = ?', [$u['objet_id']]);
        $adresse = $page === '' ? '' : url($page, $fixes + ($param !== '' ? [$param => $u['objet_id']] : [])) . ($u['objet'] === 'blocs' ? '#' . $u['objet_id'] : '');
        $e[] = [$nom . ' « ' . preg_replace('/\*/', '', $libelle) . ' »' . ((int) $u['affiche_id'] === $id && (int) $u['media_id'] !== $id ? ' (image d\'attente)' : '') . ($u['publie'] ? '' : ' · non publié'), $adresse];
    }
    foreach (bd_lignes('SELECT titre_en FROM musiques WHERE media_id = ?', [$id]) as $t) {
        $e[] = ['Playlist « ' . preg_replace('/\*/', '', $t['titre_en']) . ' »', url('musiques')];
    }
    foreach (bd_lignes('SELECT libelle_en FROM telechargements WHERE media_id = ?', [$id]) as $t) {
        $e[] = ['Téléchargement « ' . $t['libelle_en'] . ' »', url('contenu', ['type' => 'telechargements'])];
    }
    foreach (bd_lignes('SELECT id, nom FROM annuaire WHERE logo_id = ?', [$id]) as $f) {
        $e[] = ['Logo de « ' . $f['nom'] . ' » (annuaire, presse)', url('fiche', ['id' => $f['id']])];
    }
    return $e;
}

/** Médias proposés dans une liste de choix, par types. */
function medias_choix(array $types): array
{
    $marques = implode(',', array_fill(0, count($types), '?'));
    $choix = [];
    foreach (bd_lignes("SELECT * FROM medias WHERE type IN ($marques) ORDER BY id DESC", $types) as $m) {
        $choix[(int) $m['id']] = media_nom($m) . (($m['url_externe'] ?? '') !== '' ? ' (adresse externe)' : '');
    }
    return $choix;
}

function media_supprimer(int $id): ?string
{
    $m = bd_ligne('SELECT * FROM medias WHERE id = ?', [$id]);
    if (!$m) return null;
    $emplois = media_emplois($id);
    if ($emplois) return 'Ce média est employé à ' . pluriel(count($emplois), 'endroit', 'endroits') . ' : retirez-le d\'abord des écrans qui s\'en servent (ils sont listés sur sa fiche).';
    if (!empty($m['fichier'])) @unlink(STOCKAGE . '/medias/' . basename($m['fichier']));
    objet_supprimer('medias', $id, 'media', media_nom($m));
    $GLOBALS['medias_perimes'] = true;
    return null;
}
