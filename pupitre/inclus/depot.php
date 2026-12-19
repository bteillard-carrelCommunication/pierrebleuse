<?php
/**
 * Zones de dépôt : pour chaque concert, une adresse où son contact « communication » dépose ses
 * photos et ses courtes vidéos, sans compte.
 *
 * L'adresse (1.12, 17/12/2026) est sur le domaine public du site : https://pierrebleuse.com/upload/?z=<jeton>. Le
 * fichier upload/index.php du site n'est qu'une porte : la page est faite ici (depot_porte_servir()), sans session ni
 * cookie ; le formulaire porte un jeton signé (depot_formulaire_jeton()). L'ancienne adresse, sous pupitre/depot.php,
 * ne sert plus (410) : Pupitre reste privé à son adresse technique. Par fichier : 50 Mo au plus ; au-delà (une longue
 * vidéo), la page et le mail invitent à l'envoyer par WeTransfer à DEPOT_ADRESSE_GROS.
 *
 * Le contact se saisit sur la fiche du concert (nom, adresse, langue du mail). Sans contact à l'orchestre, ce sont
 * les agents (les comptes actifs au rôle « agent ») qui le sont par défaut (18/12/2026) : chacun reçoit l'invitation à son
 * nom, dans la langue choisie sur la fiche. Deux jours avant la
 * première représentation (J-2, réglable : écran « Règles de préparation », 1.13 ; la veille avant), Pupitre lui
 * envoie de lui-même l'adresse de la zone (cron/taches.php) ;
 * le pilote peut aussi l'envoyer quand il veut, ou la copier. La zone reste ouverte quelques
 * semaines après la dernière date, puis se ferme d'elle-même.
 *
 * Les fichiers sont rangés sur le serveur, hors du web (stockage/depots/<zone>/) : ils ne se voient
 * que depuis Pupitre, connecté. Leur type est relu sur le fichier lui-même, jamais sur son nom :
 * seules des images et des vidéos entrent. Un fichier retenu rejoint la médiathèque.
 *
 * Les liens (1.14, 19/12/2026) : avec ses fichiers, ou à leur place, le contact peut laisser de zéro à plusieurs liens
 * (WeTransfer, Google Drive, Dropbox, une galerie…), table depots_liens (migration 032). Seulement des adresses http ou
 * https ; Pupitre ne les ouvre jamais lui-même, il les montre avec les fichiers du concert.
 */

defined('PUPITRE') or exit;

/** Ce qu'une zone accepte : type réel => [famille, extension]. */
const DEPOT_TYPES = [
    'image/jpeg' => ['image', 'jpg'], 'image/png' => ['image', 'png'], 'image/webp' => ['image', 'webp'],
    'image/heic' => ['image', 'heic'], 'image/heif' => ['image', 'heif'], 'image/tiff' => ['image', 'tif'],
    'video/mp4' => ['video', 'mp4'], 'video/quicktime' => ['video', 'mov'], 'video/webm' => ['video', 'webm'],
];
const DEPOT_MAX_FICHIER = 52428800;        // 50 Mo par fichier (1.12 ; 300 Mo avant), et jamais plus que ce que PHP accepte
const DEPOT_ADRESSE_GROS = 'communication@pierrebleuse.com';   // où envoyer par WeTransfer ce qui dépasse (1.12)
const DEPOT_FORMULAIRE_DUREE = 172800;     // un formulaire de dépôt affiché reste valable 48 heures (jeton signé, sans cookie)
const DEPOT_MAX_ZONE = 3221225472;         // 3 Go par zone
const DEPOT_MAX_FICHIERS = 200;            // par zone
const DEPOT_JOURS_APRES = 45;              // la zone reste ouverte tant de jours après la dernière représentation
const DEPOT_HEURE_ENVOI = 9;               // l'invitation automatique (J-2) ne part pas avant cette heure
const DEPOT_MAX_LIENS = 20;                // liens par envoi (1.14)
const DEPOT_MAX_LIENS_ZONE = 200;          // liens par zone
const STATUTS_DEPOT = ['recu' => ['Reçu', 'puce--accent'], 'retenu' => ['Retenu', 'puce--ok'], 'ecarte' => ['Écarté', '']];

/** Textes de la page de dépôt et du mail d'invitation, dans les deux langues proposées au contact. */
const DEPOT_TEXTES = [
    'fr' => [
        'titre' => 'Photos et vidéos du concert',
        'intro' => 'Merci de nous confier vos photos et vos courtes vidéos : déposez-les ici, sans créer de compte. Elles ne sont visibles que de l\'équipe de %s.',
        'accepte' => 'Photos (JPEG, PNG, HEIC, WebP, TIFF) et vidéos (MP4, MOV, WebM), jusqu\'à %s par fichier, %s par envoi.',
        'nom' => 'Votre nom', 'credit' => 'Crédit à mentionner', 'credit_aide' => 'Le nom du ou de la photographe, tel qu\'il doit paraître : « © Prénom Nom ».',
        'legende' => 'Un mot sur ces images (facultatif)', 'fichiers' => 'Vos fichiers', 'envoyer' => 'Envoyer', 'envoi' => 'Envoi en cours…',
        'deja' => 'Déjà déposés', 'merci' => 'Merci : %s. Vous pouvez en déposer d\'autres.', 'recu1' => '1 fichier reçu', 'recus' => '%d fichiers reçus',
        'ferme' => 'Cette zone de dépôt est fermée.', 'ferme_detail' => 'Pour nous transmettre des images, écrivez-nous : nous vous en ouvrirons une nouvelle.',
        'inconnu' => 'Cette adresse n\'est pas valable.', 'inconnu_detail' => 'Elle est incomplète ou a été remplacée. Reprenez le lien du mail reçu.',
        'trop' => 'trop lourd', 'trop_total' => 'Trop de fichiers à la fois : envoyez-les en plusieurs fois', 'jusquau' => 'Zone ouverte jusqu\'au %s.',
        'droits' => 'En déposant ces fichiers, vous confirmez que vous pouvez nous les transmettre et que leur auteur accepte leur emploi par %s pour sa communication, avec le crédit indiqué.',
        'gros' => 'Une vidéo plus lourde ? Envoyez-la par WeTransfer (wetransfer.com) et laissez son lien ci-dessous, ou envoyez-la à %s, avec le nom du concert.',
        'liens' => 'Vos liens (facultatif)', 'liens_aide' => 'Des images déjà en ligne, ou trop lourdes ? Laissez un lien par case : WeTransfer, Google Drive, Dropbox, une galerie…',
        'lien_ajouter' => 'Ajouter un lien', 'lien_n' => 'Lien %d', 'lien1' => '1 lien reçu', 'liens_n' => '%d liens reçus', 'rien' => 'Choisissez des fichiers, ou laissez un lien.',
        'lien_ko' => '%s : ce n\'est pas une adresse web (https://…).', 'liens_trop' => 'Seuls les %d premiers liens ont été pris : envoyez les autres ensuite.', 'liens_plein' => 'Cette zone a reçu trop de liens : écrivez-nous pour la suite.',
        'expire' => 'Cette page est restée ouverte trop longtemps : rechargez-la, puis choisissez à nouveau vos fichiers.',
        'ancienne' => 'Cette adresse de dépôt n\'est plus en service.', 'ancienne_detail' => 'Nos zones de dépôt ont changé d\'adresse : reprenez le lien de notre dernier mail, ou écrivez à %s.',
        'retour' => 'Le site de %s', 'langue' => 'English',
    ],
    'en' => [
        'titre' => 'Photos and videos from the concert',
        'intro' => 'Thank you for sharing your photos and short videos with us: drop them here, no account needed. Only %s\'s team can see them.',
        'accepte' => 'Photos (JPEG, PNG, HEIC, WebP, TIFF) and videos (MP4, MOV, WebM), up to %s per file, %s per upload.',
        'nom' => 'Your name', 'credit' => 'Credit to mention', 'credit_aide' => 'The photographer\'s name, as it should appear: "© First name Last name".',
        'legende' => 'A word about these images (optional)', 'fichiers' => 'Your files', 'envoyer' => 'Send', 'envoi' => 'Uploading…',
        'deja' => 'Already uploaded', 'merci' => 'Thank you: %s. You can upload more.', 'recu1' => '1 file received', 'recus' => '%d files received',
        'ferme' => 'This upload area is closed.', 'ferme_detail' => 'To send us images, please write to us: we will open a new one for you.',
        'inconnu' => 'This address is not valid.', 'inconnu_detail' => 'It is incomplete or has been replaced. Please use the link from the email you received.',
        'trop' => 'too large', 'trop_total' => 'Too many files at once: please upload them in several batches', 'jusquau' => 'Open until %s.',
        'droits' => 'By uploading these files, you confirm that you are allowed to share them and that their author agrees to their use by %s for communication purposes, with the credit given.',
        'gros' => 'A larger video? Send it with WeTransfer (wetransfer.com) and leave its link below, or send it to %s, with the name of the concert.',
        'liens' => 'Your links (optional)', 'liens_aide' => 'Images already online, or too large? Leave one link per box: WeTransfer, Google Drive, Dropbox, a gallery…',
        'lien_ajouter' => 'Add a link', 'lien_n' => 'Link %d', 'lien1' => '1 link received', 'liens_n' => '%d links received', 'rien' => 'Please choose files, or leave a link.',
        'lien_ko' => '%s: this is not a web address (https://…).', 'liens_trop' => 'Only the first %d links were taken: please send the others afterwards.', 'liens_plein' => 'This upload area has received too many links: please write to us for the rest.',
        'expire' => 'This page was left open for too long: please reload it, then choose your files again.',
        'ancienne' => 'This upload address is no longer in use.', 'ancienne_detail' => 'Our upload areas have moved: please use the link from our latest email, or write to %s.',
        'retour' => '%s\'s website', 'langue' => 'Français',
    ],
];

/** Ce que PHP accepte en un envoi : [par fichier, par envoi, nombre de fichiers]. */
function depot_limites(): array
{
    $fichier = octets_ini((string) ini_get('upload_max_filesize')) ?: DEPOT_MAX_FICHIER;
    $envoi = octets_ini((string) ini_get('post_max_size')) ?: PHP_INT_MAX;
    return [min(DEPOT_MAX_FICHIER, $fichier, $envoi), $envoi, max(1, (int) ini_get('max_file_uploads') ?: 20)];
}

/** Une taille lisible dans la langue de la page ou du mail : « 50 Mo », ou « 50 MB » en anglais. */
function depot_taille(int $octets, string $langue): string
{
    $t = taille_lisible($octets);
    return $langue === 'en' ? str_replace([',', ' Mo', ' ko', ' o'], ['.', ' MB', ' KB', ' B'], $t) : $t;
}

/** Dates d'un concert, pour une zone : [première, dernière] représentation non annulée, ou [null, null]. */
function depot_dates(int $concert_id): array
{
    $r = bd_ligne("SELECT MIN(date) AS premiere, MAX(date) AS derniere FROM representations WHERE concert_id = ? AND statut <> 'annulee'", [$concert_id]);
    return [$r['premiere'] ?? null, $r['derniere'] ?? null];
}

/** La zone de dépôt d'un concert. $creer : l'ouvre si elle n'existe pas encore. */
function depot_de_concert(int $concert_id, bool $creer = false): ?array
{
    $d = bd_ligne('SELECT * FROM depots WHERE concert_id = ? ORDER BY id DESC LIMIT 1', [$concert_id]);
    if ($d || !$creer) return $d;
    [, $derniere] = depot_dates($concert_id);
    $id = bd_inserer('depots', [
        'concert_id' => $concert_id,
        'jeton' => bin2hex(random_bytes(20)),
        'expire_le' => depot_expiration($derniere),
    ]);
    journaliser('creation', 'depot', $concert_id, (string) bd_valeur('SELECT titre_en FROM concerts WHERE id = ?', [$concert_id]) . ' : espace de dépôt médias généré');
    return bd_ligne('SELECT * FROM depots WHERE id = ?', [$id]);
}

/** La fermeture d'une zone : DEPOT_JOURS_APRES jours après la dernière représentation (ou après aujourd'hui, si elle est passée). */
function depot_expiration(?string $derniere): string
{
    return date('Y-m-d 23:59:59', strtotime(($derniere && $derniere >= aujourdhui() ? $derniere : aujourdhui()) . ' +' . DEPOT_JOURS_APRES . ' days'));
}

/**
 * Rouvre une zone fermée (ou échue) : jusqu'à DEPOT_JOURS_APRES jours après la dernière date, et SOUS UN NOUVEAU JETON
 * (1.12) : le lien envoyé avant ne rouvre rien, seul le nouveau, à transmettre de nouveau, donne accès. Les fichiers déjà
 * reçus restent attachés à la zone. Rend la zone.
 */
function depot_rouvrir(array $d): array
{
    [, $derniere] = depot_dates((int) $d['concert_id']);
    bd_modifier('depots', ['ferme' => 0, 'expire_le' => depot_expiration($derniere), 'jeton' => bin2hex(random_bytes(20)), 'invite_le' => null, 'invite_a' => '', 'ouvert_le' => null], ['id' => $d['id']]);
    return bd_ligne('SELECT * FROM depots WHERE id = ?', [$d['id']]);
}

/**
 * La porte publique des zones (1.12) : le dossier upload/ du site, sur son domaine public. Sur un poste de développement,
 * celle du site servi avec Pupitre (le réglage « Adresse du site » y vaut souvent le vrai domaine : un lien d'essai ne
 * doit pas y mener).
 */
function depot_porte(): string
{
    $site = en_dev() ? '' : rtrim(reglage('site_adresse'), '/');
    if ($site === '') {
        $p = adresse_pupitre();
        $site = $p === '' ? '' : preg_replace('#/[^/]+$#', '', $p);
    }
    return $site . '/upload/';
}

function depot_adresse(array $d): string
{
    return depot_porte() . '?z=' . $d['jeton'];
}

/** Le secret du serveur qui signe les formulaires de dépôt : tiré de ses réglages privés, jamais écrit ailleurs. */
function depot_secret(): string
{
    return hash('sha256', 'depot|' . env('CRON_CLE') . '|' . env('BD_MOT_DE_PASSE') . '|' . env('BD_NOM') . '|' . env('BD_UTILISATEUR'));
}

/** Le jeton d'un formulaire de dépôt affiché à $instant : « instant.signature », propre à la zone. */
function depot_formulaire_jeton(array $d, ?int $instant = null): string
{
    $instant = $instant ?? time();
    return $instant . '.' . substr(hash_hmac('sha256', 'depot-formulaire:' . $d['jeton'] . ':' . $instant, depot_secret()), 0, 40);
}

/** Vrai si le jeton reçu avec un envoi a été signé pour cette zone, il y a moins de DEPOT_FORMULAIRE_DUREE secondes. */
function depot_formulaire_valide(array $d, string $recu): bool
{
    if (!preg_match('/^(\d{9,11})\.[0-9a-f]{40}$/', $recu, $m)) return false;
    $age = time() - (int) $m[1];
    return $age >= -300 && $age <= DEPOT_FORMULAIRE_DUREE && hash_equals(depot_formulaire_jeton($d, (int) $m[1]), $recu);
}

/** La zone que désigne un jeton, avec son concert. null si elle n'existe pas. */
function depot_par_jeton(string $jeton): ?array
{
    if (!preg_match('/^[0-9a-f]{40}$/', $jeton)) return null;
    $d = bd_ligne('SELECT * FROM depots WHERE jeton = ?', [$jeton]);
    if (!$d || !$d['concert_id']) return null;
    $d['concert'] = bd_ligne('SELECT id, titre_en, ensemble_en, salle_en, ville_en, pays_en, contact_com_nom, contact_com_email, contact_com_langue FROM concerts WHERE id = ?', [$d['concert_id']]);
    return $d['concert'] ? $d : null;
}

function depot_ouvert(array $d): bool
{
    return !(int) $d['ferme'] && ($d['expire_le'] === null || $d['expire_le'] > date('Y-m-d H:i:s'));
}

function depot_fichiers(int $depot_id): array
{
    return bd_lignes('SELECT * FROM depots_fichiers WHERE depot_id = ? ORDER BY id DESC', [$depot_id]);
}

/** Chemin, sur le disque, d'un fichier déposé. '' s'il n'y est plus. */
function depot_fichier_chemin(array $f): string
{
    $chemin = STOCKAGE . '/depots/' . (int) $f['depot_id'] . '/' . basename((string) $f['fichier']);
    return is_file($chemin) ? $chemin : '';
}

/**
 * Reçoit un fichier dans une zone. $recu : une entrée de $_FILES (un seul fichier).
 * Rend '' si le fichier est rangé, sinon le refus, dans la langue $langue.
 */
function depot_recevoir(array $d, array $recu, string $deposant, string $credit, string $legende, string $langue = 'fr'): string
{
    $en = $langue === 'en';
    $nom = mb_substr((string) ($recu['name'] ?? ''), 0, 255);
    $dire = fn(string $fr, string $anglais) => ($nom !== '' ? $nom . ' : ' : '') . ($en ? $anglais : $fr);
    if (($recu['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return in_array($recu['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? $dire('trop lourd pour ce serveur.', 'too large for this server.') : $dire('le fichier n\'a pas pu être reçu.', 'the file could not be received.');
    }
    if (!is_uploaded_file($recu['tmp_name'])) return $dire('le fichier n\'a pas pu être reçu.', 'the file could not be received.');
    // le type se lit sur le fichier, pas sur son nom : rien d'autre qu'une image ou une vidéo n'entre
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($recu['tmp_name']);
    if (!isset(DEPOT_TYPES[$mime])) {
        // les photos HEIC des téléphones : une bibliothèque de reconnaissance ancienne ne les nomme pas ; leur en-tête, si
        $debut = (string) file_get_contents($recu['tmp_name'], false, null, 0, 12);
        if (substr($debut, 4, 4) === 'ftyp' && in_array(substr($debut, 8, 4), ['heic', 'heix', 'hevc', 'heim', 'heis', 'mif1', 'msf1'], true)) $mime = 'image/heic';
    }
    if (!isset(DEPOT_TYPES[$mime])) return $dire('ce type de fichier n\'est pas accepté (photos et vidéos seulement).', 'this type of file is not accepted (photos and videos only).');
    [$famille, $extension] = DEPOT_TYPES[$mime];
    $taille = (int) filesize($recu['tmp_name']);
    if ($taille <= 0) return $dire('le fichier est vide.', 'the file is empty.');
    if ($taille > depot_limites()[0]) return $dire('le fichier dépasse ' . taille_lisible(depot_limites()[0]) . '.', 'the file exceeds ' . taille_lisible(depot_limites()[0]) . '.');
    $deja = bd_ligne('SELECT COUNT(*) AS n, COALESCE(SUM(taille), 0) AS octets FROM depots_fichiers WHERE depot_id = ?', [$d['id']]);
    if ((int) $deja['n'] >= DEPOT_MAX_FICHIERS || (int) $deja['octets'] + $taille > DEPOT_MAX_ZONE) {
        return $dire('la zone est pleine : écrivez-nous pour la suite.', 'this upload area is full: please write to us for the rest.');
    }
    $rangement = dossier(STOCKAGE . '/depots/' . (int) $d['id']);
    $fichier = date('Ymd-His') . '-' . bin2hex(random_bytes(5)) . '.' . $extension;
    if (!move_uploaded_file($recu['tmp_name'], $rangement . '/' . $fichier)) return $dire('le fichier n\'a pas pu être rangé.', 'the file could not be stored.');
    @chmod($rangement . '/' . $fichier, 0640);
    bd_inserer('depots_fichiers', [
        'depot_id' => $d['id'], 'nom' => $nom, 'fichier' => $fichier, 'type' => $mime, 'taille' => $taille,
        'deposant' => mb_substr(trim($deposant), 0, 190), 'credit' => mb_substr(trim($credit), 0, 255), 'legende' => mb_substr(trim($legende), 0, 500), 'ip' => adresse_ip(),
    ]);
    $GLOBALS['donnees_modifiees'] = true;
    return '';
}

/**
 * Une adresse laissée par le déposant (1.14), rendue propre. Sans protocole (« we.tl/… », « www… »), elle reçoit https://.
 * '' si ce n'est pas une adresse web : seulement http et https, un vrai nom de domaine, ni espace, ni identifiants.
 */
function depot_lien_normaliser(string $url): string
{
    $url = trim($url);
    if ($url === '' || preg_match('/\s/u', $url) || mb_strlen($url) > 2000) return '';
    if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) $url = 'https://' . ltrim($url, '/');
    $p = parse_url($url);
    if (!$p || !in_array(strtolower((string) ($p['scheme'] ?? '')), ['http', 'https'], true) || isset($p['user']) || isset($p['pass'])) return '';
    if (!preg_match('/^[\p{L}\p{N}-]+(\.[\p{L}\p{N}-]+)+$/u', (string) ($p['host'] ?? ''))) return '';
    return $url;
}

/** Le site d'un lien, pour le nommer sans le montrer en entier : « we.tl », « drive.google.com ». */
function depot_lien_hote(string $url): string
{
    return preg_replace('/^www\./', '', mb_strtolower((string) parse_url($url, PHP_URL_HOST)));
}

/** Pour une requête sur les zones (alias $d) : le nombre de liens reçus, ceux qui attendent d'être vus, le dernier (zéro avant la migration 032). */
function depot_sql_liens(string $d): string
{
    if (!bd_table_existe('depots_liens')) return '0 AS liens, 0 AS liens_nouveaux, NULL AS dernier_lien';
    return "(SELECT COUNT(*) FROM depots_liens l WHERE l.depot_id = $d.id) AS liens, (SELECT COUNT(*) FROM depots_liens l WHERE l.depot_id = $d.id AND l.statut = 'recu') AS liens_nouveaux,"
        . " (SELECT MAX(l.depose_le) FROM depots_liens l WHERE l.depot_id = $d.id) AS dernier_lien";
}

/** Les liens laissés dans une zone, le plus récent d'abord ([] avant la migration 032). */
function depot_liens(int $depot_id): array
{
    return bd_table_existe('depots_liens') ? bd_lignes('SELECT * FROM depots_liens WHERE depot_id = ? ORDER BY id DESC', [$depot_id]) : [];
}

/**
 * Reçoit les liens laissés dans une zone (1.14) : DEPOT_MAX_LIENS par envoi, DEPOT_MAX_LIENS_ZONE en tout ; un lien déjà
 * reçu n'est pas rangé deux fois. Rend [nombre de liens rangés, refus dans la langue $langue, liens à revoir (refusés, tels que
 * saisis : la page les rend dans leurs cases), nombre de liens déjà reçus].
 */
function depot_recevoir_liens(array $d, array $liens, string $deposant, string $credit, string $legende, string $langue = 'fr'): array
{
    $t = DEPOT_TEXTES[$langue] ?? DEPOT_TEXTES['en'];
    $liens = array_values(array_filter(array_map(fn($l) => trim((string) $l), $liens), 'strlen'));
    if (!$liens || !bd_table_existe('depots_liens')) return [0, [], [], 0];
    $refus = count($liens) > DEPOT_MAX_LIENS ? [sprintf($t['liens_trop'], DEPOT_MAX_LIENS)] : [];
    $revoir = array_slice($liens, DEPOT_MAX_LIENS);
    $deja = array_flip(bd_colonne('SELECT url FROM depots_liens WHERE depot_id = ?', [$d['id']]));
    $recus = $doubles = 0;
    foreach (array_slice($liens, 0, DEPOT_MAX_LIENS) as $brut) {
        $url = depot_lien_normaliser($brut);
        if ($url === '') { $refus[] = sprintf($t['lien_ko'], mb_substr($brut, 0, 80)); $revoir[] = $brut; continue; }
        if (isset($deja[$url])) { $doubles++; continue; }                  // déjà reçu : rien de plus à garder
        if (count($deja) >= DEPOT_MAX_LIENS_ZONE) { $refus[] = $t['liens_plein']; break; }
        bd_inserer('depots_liens', ['depot_id' => $d['id'], 'url' => $url, 'deposant' => mb_substr(trim($deposant), 0, 190), 'credit' => mb_substr(trim($credit), 0, 255),
            'legende' => mb_substr(trim($legende), 0, 500), 'ip' => adresse_ip()]);
        $deja[$url] = true;
        $recus++;
    }
    if ($recus) $GLOBALS['donnees_modifiees'] = true;
    return [$recus, $refus, array_slice($revoir, 0, DEPOT_MAX_LIENS), $doubles];
}

/**
 * Les agents (18/12/2026) : les comptes actifs au rôle « agent » qui ont une adresse valable, par nom. Ils sont le contact
 * « communication » par défaut d'un concert dont la fiche n'en nomme aucun à l'orchestre. Chacun : ['nom', 'email', 'agent' => true].
 */
function depot_agents(): array
{
    static $agents = null;
    if ($agents === null) {
        $agents = [];
        try {
            foreach (bd_lignes("SELECT nom, email FROM comptes WHERE role = 'agent' AND actif = 1 ORDER BY nom, id") as $a) {
                $email = trim((string) $a['email']);
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) $agents[] = ['nom' => trim((string) $a['nom']), 'email' => $email, 'agent' => true];
            }
        } catch (Throwable $e) {
            // base injoignable : personne
        }
    }
    return $agents;
}

/**
 * À qui va l'invitation à déposer des images : le contact « communication » saisi sur la fiche du concert ; à défaut, les
 * agents. Une liste de ['nom', 'email', 'agent' => vrai pour un agent] ; vide : personne.
 */
function depot_destinataires(array $c): array
{
    $email = trim((string) ($c['contact_com_email'] ?? ''));
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) return [['nom' => trim((string) ($c['contact_com_nom'] ?? '')), 'email' => $email, 'agent' => false]];
    return depot_agents();
}

/** Vrai si l'invitation d'un concert va aux agents, faute de contact à l'orchestre. */
function depot_aux_agents(array $destinataires): bool
{
    return !empty($destinataires[0]['agent']);
}

/** Des noms en une phrase : « A », « A et B », « A, B et C » (« and » en anglais). */
function depot_noms(array $noms, string $langue = 'fr'): string
{
    $noms = array_values(array_filter(array_map('trim', $noms), 'strlen'));
    $dernier = array_pop($noms);
    return $noms ? implode(', ', $noms) . ($langue === 'en' ? ' and ' : ' et ') . $dernier : (string) $dernier;
}

/** À qui, en clair et avec sa préposition, pour les écrans : « à Anna Keller », « à l'agent (…) », « aux agents (François Guyard et Yeijin Park) ». */
function depot_a_qui(array $destinataires): string
{
    if (!$destinataires) return '';
    $noms = depot_noms(array_map(fn($p) => $p['nom'] !== '' ? $p['nom'] : $p['email'], $destinataires));
    if (!depot_aux_agents($destinataires)) return 'à ' . $noms;
    return (count($destinataires) > 1 ? 'aux agents (' : 'à l\'agent (') . $noms . ')';
}

/** Les adresses des destinataires, comme la zone les retient (`depots.invite_a`, 190 caractères). */
function depot_adresses(array $destinataires): string
{
    return mb_substr(implode(', ', array_column($destinataires, 'email')), 0, 190);
}

/**
 * Envoie au contact « communication » d'un concert (à défaut, à chacun des agents) l'adresse de sa zone de dépôt.
 * $automatique : l'envoi automatique, avant le concert (journalisé comme tel). Rend '' si le mail est parti, sinon pourquoi il ne part pas.
 */
function depot_inviter(int $concert_id, bool $automatique = false): string
{
    $c = bd_ligne('SELECT * FROM concerts WHERE id = ?', [$concert_id]);
    if (!$c) return 'Concert introuvable.';
    $destinataires = depot_destinataires($c);
    if (!$destinataires) return 'Ce concert n\'a pas de contact « communication » (une adresse e-mail est nécessaire), et aucun compte agent actif ne peut le remplacer.';
    $d = depot_de_concert($concert_id, true);
    if (!depot_ouvert($d)) return 'La zone de dépôt de ce concert est fermée : rouvrez-la d\'abord.';
    $partis = 0;
    foreach ($destinataires as $p) {
        // un mail par personne, à son nom : le contact de l'orchestre, ou chaque agent
        [$sujet, $texte, $lien, $t, $langue] = depot_mail(['contact_com_nom' => $p['nom']] + $c, $d);
        $partis += envoyer_mail($p['email'], $p['nom'], $sujet, $texte, [
            'titre' => $t['titre'], 'bouton' => [$t['bouton'], $lien], 'nature' => 'depot', 'objet' => ['concerts', $concert_id], 'langue' => $langue,
        ]) ? 1 : 0;
    }
    $tous = count($destinataires);
    // l'envoi est noté même s'il n'a pas pu partir (poste sans Mailjet, adresse d'essai) : l'envoi automatique ne se rejoue pas en boucle
    bd_modifier('depots', ['invite_le' => date('Y-m-d H:i:s'), 'invite_a' => depot_adresses($destinataires)], ['id' => $d['id']]);
    journaliser('envoi', 'depot', $concert_id, $c['titre_en'] . ' : invitation à déposer des images' . ($automatique ? ' (envoi automatique, J-' . regles()['depot']['jours'] . ')' : ''), null, [
        'a' => implode(', ', array_map(fn($p) => trim($p['nom'] . ' (' . adresse_masquee($p['email']) . ')'), $destinataires)) . (depot_aux_agents($destinataires) ? ' : les agents, faute de contact à l\'orchestre' : ''),
        'parti' => $partis === $tous ? 'oui' : ($partis ? $partis . ' sur ' . $tous . ' : voir le journal des mails' : 'non : voir le journal des mails'),
    ]);
    if ($partis === $tous) return '';
    return $partis
        ? 'L\'invitation n\'est partie qu\'à ' . $partis . ' destinataire' . ($partis > 1 ? 's' : '') . ' sur ' . $tous . ' : voir le journal des mails.'
        : 'Le mail n\'a pas pu partir (envoi de mails non configuré, ou adresse d\'essai) : copiez l\'adresse de la zone et transmettez-la vous-même.';
}

/**
 * Le lien « Préparer le mail » (mailto:, la messagerie de la personne) : le mail de transmission, adressé au contact ou, à
 * défaut, aux agents (tous en destinataires, nommés ensemble dans la formule d'appel). '' : personne à qui l'adresser.
 */
function depot_mailto(array $c, array $d): string
{
    $destinataires = depot_destinataires($c);
    if (!$destinataires) return '';
    $langue = isset(DEPOT_TEXTES[$c['contact_com_langue'] ?? '']) ? $c['contact_com_langue'] : 'en';
    [$sujet, $texte] = depot_mail(['contact_com_nom' => depot_noms(array_column($destinataires, 'nom'), $langue)] + $c, $d);
    return 'mailto:' . implode(',', array_map(fn($p) => rawurlencode($p['email']), $destinataires)) . '?subject=' . rawurlencode($sujet) . '&body=' . rawurlencode($texte);
}

/**
 * Le mail de transmission d'un espace de dépôt, dans la langue du contact : [sujet, texte, lien]. Le même texte sert à
 * l'invitation envoyée par Pupitre (depot_inviter) et au bouton « Préparer le mail » (depot_mailto).
 * $c : la ligne du concert (contact_com_nom : à qui s'adresse le mail) ; $d : sa zone de dépôt.
 */
function depot_mail(array $c, array $d): array
{
    $langue = isset(DEPOT_TEXTES[$c['contact_com_langue'] ?? '']) ? $c['contact_com_langue'] : 'en';
    [$premiere] = depot_dates((int) $c['id']);
    $lien = depot_adresse($d);
    // (13/12/2026) le texte se saisit dans Pupitre (Administration › Mails) ; ici, seules les informations du concert
    $t = mail_textes('depot', [
        'nom' => trim((string) ($c['contact_com_nom'] ?? '')), 'artiste' => reglage('artiste_nom') ?: 'Pierre Bleuse', 'concert' => $c['titre_en'],
        'date' => $premiere ? ($langue === 'en' ? date('j F Y', strtotime($premiere)) : date_fr($premiere)) : '',
        'lieu' => implode(', ', array_filter([$c['salle_en'] ?? '', $c['ville_en'] ?? ''], 'strlen')),
        'taille' => depot_taille(depot_limites()[0], $langue), 'gros' => DEPOT_ADRESSE_GROS,
        'expire' => $langue === 'en' ? date('j F Y', strtotime($d['expire_le'])) : date_fr(substr($d['expire_le'], 0, 10)), 'lien' => $lien,
    ], $langue);
    return [$t['sujet'], $t['texte'], $lien, $t, $langue];
}

/**
 * La vue « Espaces médias » (07/12/2026) : chaque concert (hors albums) avec, s'il en a un, son espace de dépôt. Filtres :
 * du, au (sur la première date), institution (orchestre ou ensemble), lieu (salle ou ville), espace ('avec' | 'sans'),
 * q (titre). Dans l'ordre des premières dates, les plus proches d'aujourd'hui d'abord quand $filtres['proches'] est posé.
 */
function depots_espaces(array $filtres = []): array
{
    $ou = ["c.type <> 'disque'"];
    $p = [];
    $comme = fn(string $v) => '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($v)) . '%';
    if (trim((string) ($filtres['institution'] ?? '')) !== '') { $ou[] = '(c.ensemble_en LIKE ? OR EXISTS (SELECT 1 FROM concerts_orchestres co JOIN annuaire a ON a.id = co.fiche_id WHERE co.concert_id = c.id AND a.nom LIKE ?))'; $p[] = $comme($filtres['institution']); $p[] = $comme($filtres['institution']); }
    if (trim((string) ($filtres['lieu'] ?? '')) !== '') { $ou[] = '(c.salle_en LIKE ? OR c.ville_en LIKE ? OR EXISTS (SELECT 1 FROM representations r2 WHERE r2.concert_id = c.id AND (r2.salle_en LIKE ? OR r2.ville_en LIKE ?)))'; array_push($p, $comme($filtres['lieu']), $comme($filtres['lieu']), $comme($filtres['lieu']), $comme($filtres['lieu'])); }
    if (trim((string) ($filtres['q'] ?? '')) !== '') { $ou[] = 'c.titre_en LIKE ?'; $p[] = $comme($filtres['q']); }
    if (($filtres['espace'] ?? '') === 'avec') $ou[] = 'd.id IS NOT NULL';
    elseif (($filtres['espace'] ?? '') === 'sans') $ou[] = 'd.id IS NULL';
    if (!empty($filtres['du'])) { $ou[] = "(SELECT MIN(r.date) FROM representations r WHERE r.concert_id = c.id AND r.statut <> 'annulee') >= ?"; $p[] = $filtres['du']; }
    if (!empty($filtres['au'])) { $ou[] = "(SELECT MIN(r.date) FROM representations r WHERE r.concert_id = c.id AND r.statut <> 'annulee') <= ?"; $p[] = $filtres['au']; }
    $sql = "SELECT c.id, c.cle, c.titre_en, c.ensemble_en, c.salle_en, c.ville_en, c.pays_en, c.publication, c.publier_le, c.contact_com_nom, c.contact_com_email, c.contact_com_langue,
            (SELECT MIN(r.date) FROM representations r WHERE r.concert_id = c.id AND r.statut <> 'annulee') AS premiere,
            (SELECT MAX(r.date) FROM representations r WHERE r.concert_id = c.id AND r.statut <> 'annulee') AS derniere,
            d.id AS depot_id, d.jeton, d.expire_le, d.ferme, d.invite_le, d.invite_a, d.ouvert_le, d.cree_le AS depot_cree_le,
            (SELECT COUNT(*) FROM depots_fichiers f WHERE f.depot_id = d.id) AS fichiers,
            (SELECT COUNT(*) FROM depots_fichiers f WHERE f.depot_id = d.id AND f.statut = 'recu') AS nouveaux,
            " . depot_sql_liens('d') . "
        FROM concerts c LEFT JOIN depots d ON d.id = (SELECT MAX(d2.id) FROM depots d2 WHERE d2.concert_id = c.id)
        WHERE " . implode(' AND ', $ou) . ' ORDER BY premiere IS NULL, premiere, c.id';
    $l = bd_lignes($sql, $p);
    if (!empty($filtres['proches'])) {
        $jour = aujourdhui();
        usort($l, function ($a, $b) use ($jour) {
            $fa = $a['premiere'] === null || $a['premiere'] < $jour;      // passés (ou sans date) après les à venir
            $fb = $b['premiere'] === null || $b['premiere'] < $jour;
            if ($fa !== $fb) return $fa <=> $fb;
            return $fa ? [(string) $b['premiere'], $b['id']] <=> [(string) $a['premiere'], $a['id']] : [(string) $a['premiere'], $a['id']] <=> [(string) $b['premiere'], $b['id']];
        });
    }
    return $l;
}

/** Quand part l'invitation, en clair : « Deux jours avant la première date », « La veille de la première date »… */
function depot_quand_texte(): string
{
    $n = regles()['depot']['jours'];
    return match ($n) { 0 => 'Le jour de la première date', 1 => 'La veille de la première date', 2 => 'Deux jours avant la première date', 3 => 'Trois jours avant la première date', default => $n . ' jours avant la première date' };
}

/**
 * L'envoi automatique, J-n (n : regles()['depot']['jours'], 2 par défaut ; la veille avant la 1.13) : chaque concert dont
 * la première représentation tombe d'ici n jours (ou aujourd'hui, si le contact a été saisi tard), qui a un contact
 * « communication » (à défaut, des agents : 18/12/2026) et n'a pas encore été invité. Rien ne part avant DEPOT_HEURE_ENVOI
 * heures. Rend le nombre d'invitations.
 */
function depots_inviter_avant(?int $heure = null): int
{
    if (($heure ?? (int) date('G')) < DEPOT_HEURE_ENVOI) return 0;      // $heure : pour les essais
    // sans agent, un concert sans contact n'a personne à inviter
    $contact = depot_agents() ? '' : "c.contact_com_email <> '' AND ";
    try {
        $concerts = bd_colonne("SELECT c.id FROM concerts c
            WHERE $contact c.type <> 'disque'
              AND (SELECT MIN(r.date) FROM representations r WHERE r.concert_id = c.id AND r.statut <> 'annulee') BETWEEN ? AND ?
              AND NOT EXISTS (SELECT 1 FROM depots d WHERE d.concert_id = c.id AND (d.invite_le IS NOT NULL OR d.ferme = 1))",
            [aujourdhui(), ajouter_jours(aujourdhui(), regles()['depot']['jours'])]);
    } catch (Throwable $e) {
        return 0;       // base d'avant la migration 012
    }
    $n = 0;
    foreach ($concerts as $id) {
        depot_inviter((int) $id, true);
        $n++;
    }
    return $n;
}

/**
 * Retient un fichier déposé : il rejoint la médiathèque (les types qu'elle accepte), avec son crédit.
 * Rend l'identifiant du média, ou une chaîne : pourquoi il n'y entre pas.
 */
function depot_fichier_retenir(int $fichier_id)
{
    $f = bd_ligne('SELECT * FROM depots_fichiers WHERE id = ?', [$fichier_id]);
    $chemin = $f ? depot_fichier_chemin($f) : '';
    if ($chemin === '') return 'Fichier introuvable.';
    if ($f['media_id']) return (int) $f['media_id'];
    $controle = fichier_controler($chemin, (string) $f['nom'], ['image', 'video']);
    if (is_string($controle)) return 'La médiathèque ne prend pas ce format tel quel (' . $f['type'] . ') : téléchargez le fichier et convertissez-le (JPEG, PNG, WebP ou MP4), puis déposez-le dans la médiathèque.';
    [$type, $extension, $mime] = $controle;
    $nom = date('Ymd') . '-' . bin2hex(random_bytes(4)) . '-' . (slug(pathinfo((string) $f['nom'], PATHINFO_FILENAME), 40) ?: 'depot') . '.' . $extension;
    $cible = dossier(STOCKAGE . '/medias') . '/' . $nom;
    if (!@copy($chemin, $cible)) return 'Le fichier n\'a pas pu être copié dans la médiathèque.';
    @chmod($cible, 0644);
    $largeur = $hauteur = null;
    if ($type === 'image' && ($t = @getimagesize($cible))) [$largeur, $hauteur] = [$t[0], $t[1]];
    $c = compte();
    $concert = bd_valeur('SELECT c.titre_en FROM depots d JOIN concerts c ON c.id = d.concert_id WHERE d.id = ?', [$f['depot_id']]);
    $media = objet_enregistrer('medias', null, [
        'type' => $type, 'fichier' => $nom, 'nom_origine' => mb_substr((string) $f['nom'], 0, 255), 'mime' => $mime, 'taille' => (int) filesize($cible),
        'largeur' => $largeur, 'hauteur' => $hauteur, 'alt_en' => '', 'credit' => (string) $f['credit'],
        'droits' => trim('Déposé par ' . ($f['deposant'] ?: 'le contact communication') . ' le ' . date_fr(substr($f['depose_le'], 0, 10)) . ($concert ? ', pour « ' . $concert . ' »' : '') . '.' . ($f['legende'] !== '' ? ' ' . $f['legende'] : '')),
        'cree_par' => $c['id'] ?? null,
    ], 'media', (string) $f['nom']);
    bd_modifier('depots_fichiers', ['statut' => 'retenu', 'media_id' => $media], ['id' => $fichier_id]);
    $GLOBALS['medias_perimes'] = true;
    $GLOBALS['donnees_modifiees'] = true;
    return (int) $media;
}

/** Supprime un fichier déposé (le fichier et sa ligne). Le média qui en a été tiré reste dans la médiathèque. */
function depot_fichier_supprimer(int $fichier_id): void
{
    $f = bd_ligne('SELECT * FROM depots_fichiers WHERE id = ?', [$fichier_id]);
    if (!$f) return;
    $chemin = depot_fichier_chemin($f);
    if ($chemin !== '') @unlink($chemin);
    bd_supprimer('depots_fichiers', ['id' => $fichier_id]);
    $GLOBALS['donnees_modifiees'] = true;
}

/** Les zones de dépôt, avec leur concert et ce qu'elles ont reçu : la plus récemment servie d'abord. */
function depots_lister(): array
{
    $l = bd_lignes("SELECT d.*, c.titre_en, c.contact_com_nom, c.contact_com_email,
            (SELECT MIN(r.date) FROM representations r WHERE r.concert_id = c.id AND r.statut <> 'annulee') AS premiere,
            (SELECT COUNT(*) FROM depots_fichiers f WHERE f.depot_id = d.id) AS fichiers,
            (SELECT COUNT(*) FROM depots_fichiers f WHERE f.depot_id = d.id AND f.statut = 'recu') AS nouveaux,
            (SELECT MAX(f.depose_le) FROM depots_fichiers f WHERE f.depot_id = d.id) AS dernier,
            " . depot_sql_liens('d') . "
        FROM depots d JOIN concerts c ON c.id = d.concert_id");
    // le dernier dépôt, fichier ou lien (1.14) ; la zone qui vient de recevoir d'abord
    foreach ($l as &$z) $z['dernier'] = max((string) $z['dernier'], (string) $z['dernier_lien']) ?: null;
    unset($z);
    usort($l, fn($a, $b) => [$b['dernier'] ?? $b['cree_le'], (int) $b['id']] <=> [$a['dernier'] ?? $a['cree_le'], (int) $a['id']]);
    return $l;
}

/**
 * Le bloc des liens du formulaire de dépôt (1.14) : une case par lien ; « Ajouter un lien » en ajoute une (upload/depot.js).
 * Après un envoi refusé, les liens saisis reviennent dans leurs cases.
 */
function depot_porte_liens_html(array $t, array $saisis = []): string
{
    $cases = '';
    foreach ($saisis ?: [''] as $i => $v) {
        $cases .= '<li><input type="text" inputmode="url" autocomplete="off" spellcheck="false" name="liens[]" maxlength="2000" placeholder="https://"'
            . ($i === 0 ? ' id="lien-1" aria-describedby="liens-aide"' : ' aria-label="' . e(sprintf($t['lien_n'], $i + 1)) . '"') . ' value="' . e($v) . '"></li>';
    }
    return '    <div class="champ depot__liens"><label for="lien-1">' . e($t['liens']) . '</label>'
        . '<p class="aide" id="liens-aide">' . e($t['liens_aide']) . '</p>'
        . '<ul class="depot__liens-liste" data-depot-liens data-depot-lien-n="' . e($t['lien_n']) . '">' . $cases . '</ul>'
        . '<p><button type="button" class="bouton bouton--discret" data-depot-lien-ajouter hidden>+ ' . e($t['lien_ajouter']) . '</button></p></div>';
}

/**
 * La page de dépôt (1.12), servie par la porte publique du site (upload/index.php, sur pierrebleuse.com) :
 *
 *     upload/?z=<jeton>[&lang=fr|en][&merci=<n>][&merci_liens=<n>]
 *
 * Sans session ni cookie : le formulaire porte un jeton signé pour la zone (depot_formulaire_jeton(), 48 heures). Toutes
 * les adresses de la page sont relatives au dossier upload/ (le même site se sert sous deux hôtes et, derrière nginx, avec
 * un préfixe). Ses feuilles de style et son script sont ceux du site et du dossier upload/ : rien n'y nomme Pupitre.
 * On ne peut qu'y déposer : la page liste le nom de ce qui a déjà été reçu, sans rien en montrer.
 */
function depot_porte_servir(): void
{
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');          // le jeton est dans l'adresse : il ne part vers aucun autre site
    $jeton = recu('z');
    $d = depot_par_jeton($jeton);
    $langue = in_array(recu('lang'), ['fr', 'en'], true) ? recu('lang') : ($d && isset(DEPOT_TEXTES[$d['concert']['contact_com_langue']]) ? $d['concert']['contact_com_langue'] : 'en');
    $t = DEPOT_TEXTES[$langue];
    $artiste = reglage_sur('artiste_nom') ?: 'Pierre Bleuse';
    $moi = '?z=' . rawurlencode($jeton) . '&lang=' . $langue;
    $erreurs = [];
    $recus = $liens_recus = 0;
    $liens_revoir = [];                 // après une erreur : les liens refusés, rendus dans leurs cases (ceux reçus sont listés plus bas)

    if ($d && $d['ouvert_le'] === null && !est_post()) bd_modifier('depots', ['ouvert_le' => date('Y-m-d H:i:s')], ['id' => $d['id']]);
    if ($d && est_post()) {
        if (!$_POST && !$_FILES) {
            // un envoi plus gros que ce que PHP accepte arrive vide : le dire, plutôt que de refuser le formulaire
            $erreurs[] = $langue === 'en' ? 'This upload was too large for the server: please send fewer files at a time.' : 'Cet envoi était trop lourd pour le serveur : envoyez moins de fichiers à la fois.';
        } elseif (!depot_formulaire_valide($d, recu('formulaire'))) {
            $erreurs[] = $t['expire'];
        } elseif (!depot_ouvert($d)) {
            $erreurs[] = $t['ferme'];
        } else {
            $f = $_FILES['fichiers'] ?? null;
            $n = is_array($f['name'] ?? null) ? count($f['name']) : 0;
            for ($i = 0; $i < $n; $i++) {
                if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                $refus = depot_recevoir($d, ['name' => $f['name'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]], recu('deposant'), recu('credit'), recu('legende'), $langue);
                if ($refus === '') $recus++; else $erreurs[] = $refus;
            }
            // les liens (1.14) : de zéro à plusieurs, avec les fichiers ou à leur place
            [$liens_recus, $refus, $liens_revoir, $doubles] = depot_recevoir_liens($d, is_array($_POST['liens'] ?? null) ? $_POST['liens'] : [], recu('deposant'), recu('credit'), recu('legende'), $langue);
            $erreurs = array_merge($erreurs, $refus);
            if (!$recus && !$liens_recus && !$doubles && !$erreurs) $erreurs[] = $t['rien'];
            if ($recus || $liens_recus) {
                $c = $d['concert'];
                journaliser('creation', 'depot', (int) $c['id'], $c['titre_en'] . ' : ' . implode(', ', array_filter([$recus ? pluriel($recus, 'fichier déposé', 'fichiers déposés') : '', $liens_recus ? pluriel($liens_recus, 'lien laissé', 'liens laissés') : ''])),
                    null, ['par' => recu('deposant') ?: $c['contact_com_nom'], 'credit' => recu('credit')]);
            }
            $liens_recus += $doubles;              // renvoyé après une erreur : déjà reçu, il compte comme reçu (sans second enregistrement)
            if (($recus || $liens_recus) && !$erreurs) {
                header('Location: ' . $moi . '&merci=' . $recus . '&merci_liens=' . $liens_recus, true, 303);
                exit;
            }
        }
    }
    $merci = $recus ?: max(0, min(DEPOT_MAX_FICHIERS, (int) recu('merci')));
    $merci_liens = $liens_recus ?: max(0, min(DEPOT_MAX_LIENS, (int) recu('merci_liens')));
    if (!$d) http_response_code(404);

    $v = rawurlencode(VERSION_PUPITRE . '-' . (int) @filemtime(__FILE__));
    $date = fn(?string $iso) => $iso ? ($langue === 'en' ? date('j F Y', strtotime($iso)) : date_fr($iso)) : '';
    echo '<!doctype html>' . "\n" . '<html lang="' . $langue . '">' . "\n<head>\n"
        . '  <meta charset="utf-8">' . "\n" . '  <meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
        . '  <meta name="robots" content="noindex, nofollow">' . "\n" . '  <meta name="referrer" content="no-referrer">' . "\n"
        . '  <title>' . e($t['titre'] . ' · ' . $artiste) . "</title>\n"
        . '  <link rel="icon" type="image/svg+xml" href="../assets/img/favicon/favicon.svg">' . "\n"
        . '  <link rel="stylesheet" href="../css/polices.css?v=' . $v . '">' . "\n"
        . '  <link rel="stylesheet" href="../css/reglages.css?v=' . $v . '">' . "\n"
        . '  <link rel="stylesheet" href="depot.css?v=' . $v . '">' . "\n"
        . '  <script src="depot.js?v=' . $v . '" defer></script>' . "\n"
        . "</head>\n<body>\n"
        . '<header class="tete"><a class="tete__logo" href="../" aria-label="' . e(sprintf($t['retour'], $artiste)) . '"><img src="../assets/img/logo-pierre-bleuse-blanc.png" alt="" width="1000" height="361"></a>'
        . ($d ? '<a class="tete__langue" href="' . e('?z=' . rawurlencode($jeton) . '&lang=' . ($langue === 'en' ? 'fr' : 'en')) . '" lang="' . ($langue === 'en' ? 'fr' : 'en') . '" hreflang="' . ($langue === 'en' ? 'fr' : 'en') . '">' . e($t['langue']) . '</a>' : '')
        . "</header>\n<main class=\"depot\">\n";
    if (!$d) {
        echo '  <h1>' . e($t['inconnu']) . "</h1>\n  <p>" . e($t['inconnu_detail']) . "</p>\n";
    } else {
        $c = $d['concert'];
        [$premiere, $derniere] = depot_dates((int) $c['id']);
        $quand = $premiere && $derniere && $premiere !== $derniere ? $date($premiere) . ' – ' . $date($derniere) : $date($premiere);
        $ou = implode(', ', array_filter([$c['salle_en'], $c['ville_en']], 'strlen'));
        [$max, $max_envoi, $max_nombre] = depot_limites();
        echo '  <h1>' . e($t['titre']) . "</h1>\n"
            . '  <p class="depot__concert"><strong>' . e($c['titre_en']) . '</strong>' . ($quand !== '' ? ' · ' . e($quand) : '') . ($ou !== '' ? ' · ' . e($ou) : '') . "</p>\n";
        $merci_mots = array_filter([$merci ? ($merci === 1 ? $t['recu1'] : sprintf($t['recus'], $merci)) : '', $merci_liens ? ($merci_liens === 1 ? $t['lien1'] : sprintf($t['liens_n'], $merci_liens)) : '']);
        if ($merci_mots) echo '  <p class="message message--ok" role="status">' . e(sprintf($t['merci'], implode(', ', $merci_mots))) . "</p>\n";
        if ($erreurs) echo '  <ul class="message message--erreur" role="alert">' . implode('', array_map(fn($m) => '<li>' . e($m) . '</li>', $erreurs)) . "</ul>\n";
        if (!depot_ouvert($d)) {
            echo '  <p class="message">' . e($t['ferme']) . ' ' . e($t['ferme_detail']) . ' <a href="mailto:' . e(DEPOT_ADRESSE_GROS) . '">' . e(DEPOT_ADRESSE_GROS) . "</a></p>\n";
        } else {
            $total = $max_envoi === PHP_INT_MAX ? 0 : (int) ($max_envoi * 0.95);
            echo '  <p>' . e(sprintf($t['intro'], $artiste)) . "</p>\n"
                . '  <form method="post" action="' . e($moi) . '" enctype="multipart/form-data" class="depot__forme" data-depot data-depot-max="' . (int) $max . '" data-depot-total="' . $total . '" data-depot-liens-max="' . DEPOT_MAX_LIENS . '"'
                . ' data-depot-trop="' . e($t['trop']) . '" data-depot-trop-total="' . e($t['trop_total']) . '" data-depot-envoi="' . e($t['envoi']) . '">' . "\n"
                . '    <input type="hidden" name="formulaire" value="' . e(depot_formulaire_jeton($d)) . '">' . "\n"
                . '    <div class="depot__colonnes">'
                . '<div class="champ"><label for="deposant">' . e($t['nom']) . '</label><input type="text" id="deposant" name="deposant" maxlength="190" autocomplete="name" value="' . e(est_post() ? recu('deposant') : $c['contact_com_nom']) . '"></div>'
                . '<div class="champ"><label for="credit">' . e($t['credit']) . '</label><input type="text" id="credit" name="credit" maxlength="255" value="' . e(recu('credit')) . '" placeholder="© " aria-describedby="credit-aide"><p class="aide" id="credit-aide">' . e($t['credit_aide']) . '</p></div>'
                . "</div>\n"
                . '    <div class="champ"><label for="legende">' . e($t['legende']) . '</label><input type="text" id="legende" name="legende" maxlength="500" value="' . e(recu('legende')) . '"></div>' . "\n"
                . '    <div class="champ"><label for="fichiers">' . e($t['fichiers']) . '</label>'
                . '<input type="file" id="fichiers" name="fichiers[]" multiple accept="image/jpeg,image/png,image/webp,image/heic,image/heif,image/tiff,video/mp4,video/quicktime,video/webm,.heic,.heif,.mov" aria-describedby="fichiers-aide">'
                . '<p class="aide" id="fichiers-aide">' . e(sprintf($t['accepte'], depot_taille($max, $langue), depot_taille($max_envoi === PHP_INT_MAX ? $max : $max_envoi, $langue)))
                . ($max_nombre < 100 ? ' ' . e($langue === 'en' ? 'Up to ' . $max_nombre . ' files at a time.' : 'Jusqu\'à ' . $max_nombre . ' fichiers à la fois.') : '') . '</p>'
                . '<p class="aide depot__gros">' . str_replace(e(DEPOT_ADRESSE_GROS), '<a href="mailto:' . e(DEPOT_ADRESSE_GROS) . '">' . e(DEPOT_ADRESSE_GROS) . '</a>', e(sprintf($t['gros'], DEPOT_ADRESSE_GROS))) . '</p>'
                . '<ul class="depot__liste" data-depot-liste aria-live="polite"></ul></div>' . "\n"
                . depot_porte_liens_html($t, $liens_revoir) . "\n"
                . '    <p class="aide">' . e(sprintf($t['droits'], $artiste)) . "</p>\n"
                . '    <p class="depot__actions"><button type="submit" class="bouton">' . e($t['envoyer']) . "</button></p>\n"
                . "  </form>\n";
        }
        $fichiers = depot_fichiers((int) $d['id']);
        $liens = depot_liens((int) $d['id']);
        if ($fichiers || $liens) {
            $quand = fn(string $iso) => $langue === 'en' ? date('j M Y, H:i', strtotime($iso)) : horodatage_fr($iso);
            echo '  <h2>' . e($t['deja']) . ' <span class="depot__compte">' . (count($fichiers) + count($liens)) . "</span></h2>\n  <ul class=\"depot__recus\">";
            foreach ($fichiers as $f) echo '<li>' . e($f['nom']) . ' <span>· ' . e(depot_taille((int) $f['taille'], $langue)) . ' · ' . e($quand($f['depose_le'])) . '</span></li>';
            // un lien se dit par son site, sans le montrer en entier
            foreach ($liens as $l) echo '<li>' . e(($langue === 'en' ? 'Link: ' : 'Lien : ') . depot_lien_hote($l['url'])) . ' <span>· ' . e($quand($l['depose_le'])) . '</span></li>';
            echo "</ul>\n";
        }
        if ($d['expire_le'] && depot_ouvert($d)) echo '  <p class="depot__pied">' . e(sprintf($t['jusquau'], $date(substr($d['expire_le'], 0, 10)))) . "</p>\n";
    }
    echo "</main>\n</body>\n</html>\n";
}
