<?php
declare(strict_types=1);

/**
 * PAGE DE DÉPLOIEMENT — déposée avec le paquet (pupitre/deploiement.php), effacée une fois le travail fait.
 *
 * Elle ne remplace pas le LISEZ-MOI du paquet : celui-ci décrit CE QUI est déposé et dans quel ordre ; elle CONTRÔLE
 * ce qui a été fait et EXÉCUTE les deux gestes qu'on ne peut pas faire par FTP sur un hébergement sans ligne de
 * commande : sauvegarder la base en ligne (téléchargement d'un .sql) et l'installer ou la remplacer depuis le script
 * du paquet (deploy/installation.sql). Les contrôles : l'hébergement (PHP, extensions, limites), le fichier .env
 * (présence des variables, jamais leurs valeurs), la base (connexion, version, tables, migrations, comptes), les
 * droits d'écriture dont Pupitre a besoin pour publier, les fichiers déposés (empreinte SHA-256 de chacun, pour
 * déceler un dépôt interrompu ou des fichiers cachés oubliés), les fichiers d'un ancien dépôt restés en ligne, et
 * les protections du web (stockage/, inclus/, pages/ ne doivent pas se lire par une adresse).
 *
 * QUATRE PARTIS PRIS (repris des pages de déploiement des paquets précédents)
 *
 * 1. ELLE NE DÉPEND PAS DE PUPITRE. C'est la page qu'on ouvre quand on ne sait pas encore si l'application démarre :
 *    elle lit .env elle-même et n'inclut aucun fichier de l'application.
 *
 * 2. ELLE NE MONTRE AUCUN SECRET. Elle dit si une variable est renseignée, jamais ce qu'elle vaut ; une erreur de
 *    connexion à la base est traduite en une phrase, jamais recopiée (le message d'origine nomme l'utilisateur).
 *
 * 3. LA CLÉ VIENT DU LISEZ-MOI. Le serveur ne connaît que son empreinte SHA-256 (EMPREINTE_CLE) ; la clé en clair
 *    n'existe que dans le LISEZ-MOI du paquet, qui ne monte jamais en ligne. Sans clé, la page n'affiche qu'un
 *    formulaire. La clé voyage en POST, pas dans l'adresse.
 *
 * 4. CE QU'ELLE PEUT ÉCRIRE OU EFFACER EST ÉCRIT EN DUR : la base (après confirmation, depuis le seul fichier
 *    deploy/installation.sql), les fichiers d'un ancien dépôt (FANTOMES), elle-même et deploy/ (A_EFFACER). Aucun
 *    chemin ne vient de la requête. Le silence vaut échec : tant que cette page répond, l'outillage est en ligne.
 */

const PAQUET = '__PAQUET__';
const ENVIRONNEMENT = '__ENV__';
const EMPREINTE_CLE = '__EMPREINTE__';
const TABLES_ATTENDUES = '__TABLES__';
const DERNIERE_MIGRATION = '__MIGRATION__';
/** 'installation' : le paquet porte deploy/installation.sql et peut installer ou remplacer la base ; 'mise_a_jour' : la base en
 *  ligne est conservée, la migration se joue dans Pupitre, cette page ne fait que sauvegarder et contrôler. */
const MODE = '__MODE__';
const BASE_SQL = 'deploy/installation.sql';
/** Ce que cette page a le droit d'effacer au dernier clic (chemins relatifs à pupitre/). Liste FERMÉE, plus les copies de
 *  deploy/reprise/ que le manifeste nomme. */
const A_EFFACER = ['deploy/installation.sql', 'deploy/_manifeste.php', 'deploy/.htaccess', 'deploiement.php'];
/** Fichiers ou dossiers d'un dépôt précédent qui ne font plus partie du site (relatifs à la racine du site). Liste FERMÉE, écrite par le constructeur du paquet. */
const FANTOMES = __FANTOMES__;

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$pupitre = __DIR__;
$site = dirname(__DIR__);
$e = static fn($s): string => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

/* ------------------------------------------------------------------ la clé */

$cle = trim((string) ($_POST['cle'] ?? ''));
$cle_ok = false;
$cle_erreur = '';
if ($cle !== '') {
    if (hash_equals(EMPREINTE_CLE, hash('sha256', $cle))) {
        $cle_ok = true;
    } else {
        usleep(900000);
        $cle_erreur = 'Clé incorrecte. Elle est donnée dans le LISEZ-MOI du paquet.';
    }
}
$action = $cle_ok ? (string) ($_POST['action'] ?? 'verifier') : '';

/* ---------------------------------------------------------- aides communes */

/** Une ligne de rapport. Statuts : ok, attention, ko, info. */
function ligne(string $statut, string $libelle, string $detail = ''): array
{
    return ['statut' => $statut, 'libelle' => $libelle, 'detail' => $detail];
}

/** Lit un fichier .env : une variable par ligne, CLE=valeur (même règle que Pupitre). */
function env_lire(string $chemin): ?array
{
    if (!is_readable($chemin)) return null;
    $v = []; $vus = [];
    foreach (file($chemin, FILE_IGNORE_NEW_LINES) ?: [] as $l) {
        $l = trim($l);
        if ($l === '' || $l[0] === '#' || strpos($l, '=') === false) continue;
        [$k, $val] = explode('=', $l, 2);
        $val = trim($val);
        if (strlen($val) >= 2 && ($val[0] === '"' || $val[0] === "'") && substr($val, -1) === $val[0]) $val = substr($val, 1, -1);
        $k = trim($k);
        if (isset($vus[$k])) $v['__doublons'][] = $k;     // comme Pupitre : la dernière ligne gagne, et c'est un piège
        $vus[$k] = true;
        $v[$k] = $val;
    }
    return $v;
}

/** Connexion à la base décrite par .env : [PDO ou null, phrase d'erreur sans secret]. */
function base_connecter(?array $env): array
{
    if ($env === null || ($env['BD_NOM'] ?? '') === '' || ($env['BD_HOTE'] ?? '') === '') return [null, 'impossible à essayer : BD_HOTE ou BD_NOM manque dans .env'];
    try {
        if (!extension_loaded('pdo_mysql')) throw new RuntimeException('pdo_mysql');
        $pdo = new PDO('mysql:host=' . $env['BD_HOTE'] . ';port=' . (int) ($env['BD_PORT'] ?: 3306) . ';dbname=' . $env['BD_NOM'] . ';charset=utf8mb4',
            $env['BD_UTILISATEUR'] ?? '', $env['BD_MOT_DE_PASSE'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
        return [$pdo, ''];
    } catch (Throwable $x) {
        $code = $x instanceof PDOException ? (int) ($x->errorInfo[1] ?? 0) : 0;
        return [null, match (true) {
            $code === 1045 => 'identifiants refusés : vérifier BD_UTILISATEUR et BD_MOT_DE_PASSE',
            $code === 1049 => 'la base indiquée par BD_NOM n\'existe pas',
            $code === 1044 => 'cet utilisateur n\'a pas accès à cette base',
            in_array($code, [2002, 2003, 2006], true) => 'le serveur de base de données ne répond pas : vérifier BD_HOTE et BD_PORT',
            $x->getMessage() === 'pdo_mysql' => 'l\'extension pdo_mysql manque',
            default => 'erreur ' . ($code ?: 'inconnue') . ' (le message d\'origine n\'est pas recopié ici)',
        } . ' (PDO ' . ($code ?: '?') . ')'];
    }
}

function base_tables(PDO $pdo): array
{
    return $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY table_name')->fetchAll(PDO::FETCH_COLUMN);
}

function nom_sql(string $t): string
{
    return '`' . str_replace('`', '``', $t) . '`';
}

/** Statut HTTP d'une adresse du même serveur (redirections suivies), ou null si elle n'est pas joignable d'ici. */
function http_statut(string $url): ?int
{
    if (!function_exists('curl_init')) return null;
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT => 'Pupitre-deploiement', CURLOPT_RANGE => '0-64']);
    curl_exec($c);
    $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    curl_close($c);
    return $code > 0 ? $code : null;
}

/* ---- sonde MySQL sans PDO (reprise de Navista/bo/_sonde.php, éprouvée sur ce conteneur le 17/09/2026) ----
   PDO résume quatre pannes en un seul « gone away ». MySQL, lui, dit pourquoi : on lit son message de bienvenue (version, plugin
   d'authentification), on joue l'authentification et on lit la réponse. Le mot de passe ne circule qu'en empreinte, et rien de ce
   qui est tapé dans .env n'est affiché : seulement ce que le serveur répond. On raccroche proprement (COM_QUIT) : une socket coupée
   en plein vol compte comme une connexion avortée, et cent d'entre elles font bannir l'adresse du serveur web. */
function sm_lire($sock, ?int &$no = null): ?string
{
    $tete = '';
    while (strlen($tete) < 4) { $b = @fread($sock, 4 - strlen($tete)); if ($b === false || $b === '') return null; $tete .= $b; }
    $len = ord($tete[0]) | (ord($tete[1]) << 8) | (ord($tete[2]) << 16);
    $no = ord($tete[3]);
    $charge = '';
    while (strlen($charge) < $len) { $b = @fread($sock, $len - strlen($charge)); if ($b === false || $b === '') return null; $charge .= $b; }
    return $charge;
}
function sm_ecrire($sock, string $charge, int $no): void
{
    fwrite($sock, chr(strlen($charge) & 0xFF) . chr((strlen($charge) >> 8) & 0xFF) . chr((strlen($charge) >> 16) & 0xFF) . chr($no) . $charge);
}
function sm_native(string $pass, string $sel): string
{
    if ($pass === '') return '';
    $e1 = sha1($pass, true); $e2 = sha1($e1, true); $e3 = sha1(substr($sel, 0, 20) . $e2, true);
    return $e1 ^ $e3;
}
function sm_sha2(string $pass, string $sel): string
{
    if ($pass === '') return '';
    $e1 = hash('sha256', $pass, true); $e2 = hash('sha256', $e1, true); $e3 = hash('sha256', $e2 . substr($sel, 0, 20), true);
    return $e1 ^ $e3;
}
function sm_erreur(string $p): string
{
    $code = ord($p[1]) | (ord($p[2]) << 8);
    $reste = substr($p, 3);
    if (($reste[0] ?? '') === '#') $reste = substr($reste, 6);
    return '[' . $code . '] ' . trim($reste);
}
/** [etat, dit, version?, plugin?]. États : ferme, vide, autre, refus (bienvenue = erreur), coupe, refuse, tls, ok, inconnu. */
function sonde_mysql(string $hote, int $port, string $user, string $pass, int $delai = 3, bool $tls = false): array
{
    $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]);
    $sock = @stream_socket_client('tcp://' . $hote . ':' . $port, $e, $msg, $delai, STREAM_CLIENT_CONNECT, $ctx);
    if (!$sock) return ['etat' => 'ferme', 'dit' => 'rien n\'écoute (' . ($msg !== '' ? $msg : 'erreur ' . $e) . ')'];
    stream_set_timeout($sock, $delai);
    $bv = sm_lire($sock);
    if ($bv === null) { fclose($sock); return ['etat' => 'vide', 'dit' => 'port ouvert puis refermé sans un mot (pas un MySQL, ou adresse bannie)']; }
    if (ord($bv[0]) === 0xFF) { fclose($sock); return ['etat' => 'refus', 'dit' => 'refusé dès l\'accueil : ' . sm_erreur($bv)]; }
    if (ord($bv[0]) !== 0x0A) { fclose($sock); return ['etat' => 'autre', 'dit' => 'réponse qui n\'est pas du MySQL']; }
    $i = 1;
    $version = substr($bv, $i, strpos($bv, "\0", $i) - $i); $i += strlen($version) + 1;
    $connexion = unpack('V', substr($bv, $i, 4))[1]; $i += 4;
    $sel = substr($bv, $i, 8); $i += 8 + 1;
    $cap = ord($bv[$i]) | (ord($bv[$i + 1]) << 8); $i += 2;
    $i += 1 + 2;
    $cap |= (ord($bv[$i]) << 16) | (ord($bv[$i + 1]) << 24); $i += 2;
    $lenSel = ord($bv[$i] ?? "\0"); $i += 1 + 10;
    if ($lenSel > 8) { $sel .= substr($bv, $i, max(13, $lenSel - 8) - 1); $i += max(13, $lenSel - 8); }
    $plugin = ($cap & 0x00080000) ? rtrim(substr($bv, $i), "\0") : 'mysql_native_password';
    $ssl = (bool) ($cap & 0x00000800);
    $base = ['version' => $version, 'plugin' => $plugin, 'connexion' => $connexion, 'ssl' => $ssl, 'tls' => $tls];
    if ($user === '') { fwrite($sock, "\1\0\0\0\1"); fclose($sock); return $base + ['etat' => 'mysql', 'dit' => 'MySQL ' . $version . ' répond']; }
    $reponse = $plugin === 'caching_sha2_password' ? sm_sha2($pass, $sel) : sm_native($pass, $sel);
    $capCli = 0x00000200 | 0x00008000 | 0x00080000 | 0x00000001 | 0x00000004 | 0x00002000 | 0x00020000;
    $seq = 1;
    if ($tls) {
        if (!$ssl) { fclose($sock); return $base + ['etat' => 'sans_tls', 'dit' => 'le serveur ne propose pas TLS']; }
        $capCli |= 0x00000800;
        sm_ecrire($sock, pack('V', $capCli) . pack('V', 0x1000000) . chr(45) . str_repeat("\0", 23), $seq++);
        if (!@stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { fclose($sock); return $base + ['etat' => 'tls_echec', 'dit' => 'la négociation TLS a échoué' . (($err = error_get_last()) ? ' (' . substr((string) $err['message'], 0, 80) . ')' : '')]; }
    }
    sm_ecrire($sock, pack('V', $capCli) . pack('V', 0x1000000) . chr(45) . str_repeat("\0", 23) . $user . "\0" . chr(strlen($reponse)) . $reponse . $plugin . "\0", $seq);
    $suivi = $plugin;
    for ($tour = 0; $tour < 3; $tour++) {
        $rep = sm_lire($sock, $no);
        if ($rep === null) { fclose($sock); return $base + ['etat' => 'coupe', 'dit' => 'le serveur a COUPÉ pendant l\'authentification, sans un mot (c\'est le « gone away » de PDO)']; }
        $t = ord($rep[0]);
        if ($t === 0x00) { fwrite($sock, "\1\0\0\0\1"); fclose($sock); return $base + ['etat' => 'ok', 'dit' => 'AUTHENTIFIÉ (plugin ' . $suivi . ($tls ? ', sous TLS' : ', par clé RSA') . ')']; }
        if ($t === 0xFF) { fclose($sock); return $base + ['etat' => 'refuse', 'dit' => sm_erreur($rep)]; }
        if ($t === 0xFE) { $fin = strpos($rep, "\0", 1); $suivi = substr($rep, 1, $fin - 1); $sel2 = substr($rep, $fin + 1);
            sm_ecrire($sock, $suivi === 'mysql_native_password' ? sm_native($pass, $sel2) : sm_sha2($pass, $sel2), $no + 1); continue; }
        if ($t === 0x01) { $code = ord($rep[1] ?? "\0"); if ($code === 0x03) continue;
            if ($code === 0x04) {
                // sous TLS, le mot de passe part en clair (c'est le protocole) ; sinon, on demande la clé publique du serveur et on chiffre (mot de passe XOR défi) en RSA-OAEP, comme PDO
                if ($tls) { sm_ecrire($sock, $pass . "\0", $no + 1); continue; }
                if (!function_exists('openssl_public_encrypt')) { fclose($sock); return $base + ['etat' => 'tls', 'dit' => 'authentification complète exigée, et openssl manque pour la finir ici']; }
                sm_ecrire($sock, "\x02", $no + 1);
                $rep = sm_lire($sock, $no);
                if ($rep === null) { fclose($sock); return $base + ['etat' => 'coupe', 'dit' => 'le serveur a COUPÉ à la demande de sa clé publique, sans un mot']; }
                if (ord($rep[0]) === 0xFF) { fclose($sock); return $base + ['etat' => 'refuse', 'dit' => sm_erreur($rep)]; }
                if (ord($rep[0]) !== 0x01) { fclose($sock); return $base + ['etat' => 'inconnu', 'dit' => 'réponse inattendue à la demande de clé (0x' . dechex(ord($rep[0])) . ')']; }
                $pem = substr($rep, 1);
                $clair = $pass . "\0"; $xor = '';
                for ($k = 0; $k < strlen($clair); $k++) $xor .= $clair[$k] ^ $sel[$k % strlen($sel)];
                if (!@openssl_public_encrypt($xor, $chiffre, $pem, OPENSSL_PKCS1_OAEP_PADDING)) { fclose($sock); return $base + ['etat' => 'inconnu', 'dit' => 'clé publique du serveur illisible']; }
                sm_ecrire($sock, $chiffre, $no + 1);
                continue;
            } }
        fclose($sock); return $base + ['etat' => 'inconnu', 'dit' => 'réponse inattendue (0x' . dechex($t) . ')'];
    }
    fclose($sock); return $base + ['etat' => 'inconnu', 'dit' => 'négociation sans fin'];
}
/** Quand PDO échoue : l'hôte et le port du .env, puis les noms de service usuels d'un conteneur, sur le port du .env et sur 3306. Rend des lignes de rapport. */
function sonde_candidats(array $env): array
{
    $s = [];
    $hote = (string) ($env['BD_HOTE'] ?? ''); $port = (int) ($env['BD_PORT'] ?: 3306);
    $user = (string) ($env['BD_UTILISATEUR'] ?? ''); $pass = (string) ($env['BD_MOT_DE_PASSE'] ?? '');
    $hotes = array_values(array_unique(array_filter([$hote, 'database', 'mutualise-prod-mysql8', '127.0.0.1'])));
    $ports = array_values(array_unique([$port, 3306]));
    $trouves = [];
    foreach ($hotes as $h) {
        $nom = $h === $hote ? 'BD_HOTE' : $h;
        $ip = filter_var($h, FILTER_VALIDATE_IP) ? $h : gethostbyname($h);
        if ($ip === $h && !filter_var($h, FILTER_VALIDATE_IP)) { $s[] = ligne($h === $hote ? 'ko' : 'info', 'Sonde ' . $nom, 'nom introuvable sur le réseau du serveur web'); continue; }
        foreach ($ports as $p) {
            $r = sonde_mysql($ip, $p, $user, $pass);
            $detail = ($h === $hote ? '' : $h . ' ') . 'port ' . $p . ' : ' . $r['dit'] . (isset($r['version']) ? ' · MySQL ' . $r['version'] . ', plugin par défaut ' . $r['plugin'] . ', connexion n° ' . $r['connexion'] . ' (à comparer avec SELECT CONNECTION_ID() dans phpMyAdmin), TLS ' . ($r['ssl'] ? 'proposé' : 'non proposé') : '');
            $statut = $r['etat'] === 'ok' ? 'ok' : (in_array($r['etat'], ['coupe', 'refuse', 'tls', 'refus'], true) ? 'attention' : ($h === $hote && $p === $port ? 'ko' : 'info'));
            $s[] = ligne($statut, 'Sonde ' . $nom . ($h === $hote && $p === $port ? ' (le réglage actuel)' : ''), $detail);
            if ($r['etat'] === 'ok') $trouves[] = $h . ':' . $p;
            if ($r['etat'] === 'coupe') $s[] = ligne('attention', 'Que faire', 'un serveur MySQL ' . ($r['version'] ?? '8.4') . ' qui coupe sans un mot pendant l\'authentification : le plus souvent un compte créé avec l\'ancien plugin mysql_native_password, supprimé de MySQL 8.4. À demander à l\'infogéreur : ALTER USER … IDENTIFIED WITH caching_sha2_password BY \'…\' (ou créer le compte avec ce plugin)');
            if ($r['etat'] === 'refuse') $s[] = ligne('attention', 'Que faire', 'le serveur va bien, l\'hôte et le port sont bons : c\'est le COMPTE qui est refusé (inexistant, autre mot de passe, ou pas de droit depuis le réseau web). À demander à l\'infogéreur : le compte, sa base, ses droits — comme pour le projet voisin qui marche sur ce conteneur');
        }
    }
    if ($trouves) $s[] = ligne('ok', 'Un réglage qui marche', 'le compte est AUTHENTIFIÉ sur ' . implode(', ', $trouves) . ' : mettre cet hôte et ce port dans .env (BD_HOTE, BD_PORT), puis relancer');
    elseif (!array_filter($s, fn($l) => $l['statut'] === 'attention')) $s[] = ligne('ko', 'Que faire', 'aucun des hôtes sondés ne répond en MySQL sur ces ports : depuis l\'intérieur d\'un conteneur, l\'hôte et le port ne sont pas ceux de l\'accès externe (un 3307 public n\'y existe pas). Recopier BD_HOTE et BD_PORT depuis la configuration d\'un projet voisin qui marche sur ce serveur');
    return $s;
}
/* ---- fin de la sonde ---- */

function taille(int $o): string
{
    return $o >= 1048576 ? round($o / 1048576, 1) . ' Mo' : round($o / 1024) . ' Ko';
}

/** Adresse publique de pupitre/ : APP_URL si elle est écrite, sinon celle de la requête (un serveur frontal cache le https). */
function adresse_pupitre(?array $env): array
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $url = rtrim((string) ($env['APP_URL'] ?? ''), '/');
    if (preg_match('#^https?://#', $url)) return [$url, $https || str_starts_with($url, 'https://')];
    return [($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/'), $https];
}

/** Les fantômes encore présents sur le disque : [chemin relatif => nombre de fichiers]. */
/**
 * Les fichiers du paquet qui ne sont pas (ou plus) à jour en ligne et dont une copie intacte attend dans
 * pupitre/deploy/reprise/ : chemin relatif au site => chemin de la copie. Ce sont ceux que le dépôt FTP n'a pas pu
 * écraser (réécrits par une publication en ligne, ils appartiennent à PHP), et que l'action « reprendre » met en place.
 */
function reprise_possible(string $pupitre, string $site): array
{
    $m = is_file($pupitre . '/deploy/_manifeste.php') ? require $pupitre . '/deploy/_manifeste.php' : null;
    $l = [];
    foreach ((is_array($m) ? ($m['fichiers'] ?? []) : []) as $rel => [$t, $h]) {
        if (str_starts_with($rel, 'pupitre/deploy/')) continue;
        $copie = $pupitre . '/deploy/reprise/' . $rel;
        if (!is_file($copie) || hash_file('sha256', $copie) !== $h) continue;                   // pas de copie, ou copie incomplète : on n'y touche pas
        $f = $site . '/' . $rel;
        if (is_file($f) && filesize($f) === $t && hash_file('sha256', $f) === $h) continue;     // déjà à jour
        $l[$rel] = $copie;
    }
    return $l;
}

function fantomes_presents(string $site): array
{
    $p = [];
    foreach (FANTOMES as $rel) {
        $f = $site . '/' . $rel;
        if (is_file($f)) $p[$rel] = 1;
        elseif (is_dir($f)) $p[$rel] = iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($f, FilesystemIterator::SKIP_DOTS)));
    }
    return $p;
}

/* ------------------------------------------------------------------ rapport */

function verifier(string $pupitre, string $site): array
{
    $r = [];

    /* --- 1. PHP --- */
    $s = [];
    $v = PHP_VERSION;
    if (version_compare($v, '8.3.0', '>=') && version_compare($v, '8.5.0', '<')) $s[] = ligne('ok', 'Version de PHP', $v . ' (Pupitre est éprouvé en 8.3 et 8.4)');
    elseif (version_compare($v, '8.0.0', '>=')) $s[] = ligne('attention', 'Version de PHP', $v . ' : Pupitre est éprouvé en 8.3 et 8.4. Choisir 8.3 ou 8.4 dans l\'hébergement si possible');
    else $s[] = ligne('ko', 'Version de PHP', $v . ' : trop ancienne, PHP 8.3 ou 8.4 est attendu');
    $s[] = ligne('info', 'Mode d\'exécution', PHP_SAPI . (($_SERVER['SERVER_SOFTWARE'] ?? '') !== '' ? ' · ' . $_SERVER['SERVER_SOFTWARE'] : ''));
    foreach ([
        'pdo_mysql' => ['la base de données', true], 'mbstring' => ['les textes (accents, longueurs)', true], 'curl' => ['les appels à l\'IA, à Metricool, à Mailjet', true],
        'fileinfo' => ['le type des fichiers envoyés', true], 'json' => ['les échanges', true], 'session' => ['la connexion', true], 'openssl' => ['le chiffrement des connexions (IMAP, API)', true],
        'dom' => ['la lecture de pages web par l\'IA', true], 'SimpleXML' => ['la veille (flux RSS) et l\'import de documents', true],
        'iconv' => ['le courrier reçu (jeux de caractères)', false], 'zip' => ['l\'import de documents Word et Excel', false], 'intl' => ['les noms de mois selon la langue', false],
        'gd' => ['le contrôle pixel par pixel et le cadrage des logos de médias (sans elle : contrôle sur l\'en-tête du fichier, cadre déclaré par l\'IA)', false],
    ] as $ext => [$pour, $requise]) {
        if (extension_loaded($ext)) $s[] = ligne('ok', 'Extension ' . $ext, 'chargée');
        else $s[] = ligne($requise ? 'ko' : 'attention', 'Extension ' . $ext, 'absente : sert à ' . $pour . ($requise ? '. À activer dans l\'hébergement' : '. Facultative'));
    }
    $interdites = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    $exec = function_exists('exec') && !in_array('exec', $interdites, true);
    $s[] = $exec ? ligne('ok', 'Lancement d\'un programme (exec)', 'permis : le bouton « Lancer maintenant » et les tâches en arrière-plan pourront démarrer')
        : ligne('attention', 'Lancement d\'un programme (exec)', 'interdit par l\'hébergeur : les tâches de fond ne tournent que par le cron ou par l\'adresse pupitre/cron.php?cle=… (CRON_CLE)');
    if (str_starts_with(PHP_SAPI, 'apache')) $s[] = ligne('info', 'pupitre/.user.ini', 'ignoré sous mod_php (apache2handler) : les limites d\'envoi sont celles du serveur, ci-dessous');
    $s[] = ligne('info', 'Limites d\'envoi', 'upload_max_filesize ' . ini_get('upload_max_filesize') . ' · post_max_size ' . ini_get('post_max_size') . ' · memory_limit ' . ini_get('memory_limit') . ' · max_execution_time ' . ini_get('max_execution_time') . ' s');
    $r['PHP et hébergement'] = $s;

    /* --- 2. .env --- */
    $s = [];
    $env = env_lire($pupitre . '/.env');
    if ($env === null) {
        $s[] = ligne('ko', 'Fichier pupitre/.env', 'absent ou illisible : copier .env.exemple en .env et le remplir (voir le LISEZ-MOI, étape « .env »). Les contrôles de la base sont impossibles sans lui');
    } else {
        $doublons = array_values(array_unique($env['__doublons'] ?? [])); unset($env['__doublons']);
        $s[] = ligne('ok', 'Fichier pupitre/.env', 'présent, ' . count($env) . ' variables');
        if ($doublons) $s[] = ligne('ko', 'Clés en double dans .env', implode(', ', $doublons) . ' : la DERNIÈRE ligne de chaque clé est celle qui compte — une ancienne valeur restée plus bas l\'emporte sur la nouvelle. Ne garder qu\'une ligne par clé');
        $mdp = (string) ($env['BD_MOT_DE_PASSE'] ?? '');
        if ($mdp !== '') $s[] = ligne('info', 'Forme de BD_MOT_DE_PASSE', strlen($mdp) . ' caractères' . (preg_match('/^[A-Za-z0-9]+$/', $mdp) ? ', lettres et chiffres seulement' : ', avec des caractères spéciaux (guillemet, barre oblique inverse, espace… : vérifier qu\'ils sont bien ceux donnés à MySQL)') . ' — à comparer avec ce qui a été donné dans ALTER USER');
        foreach (['APP_URL' => 'l\'adresse de Pupitre', 'BD_HOTE' => 'le serveur de la base', 'BD_PORT' => 'le port de la base', 'BD_NOM' => 'le nom de la base', 'BD_UTILISATEUR' => 'l\'utilisateur de la base', 'BD_MOT_DE_PASSE' => 'le mot de passe de la base'] as $k => $pour) {
            $s[] = ($env[$k] ?? '') !== '' ? ligne('ok', $k, 'renseignée') : ligne('ko', $k, 'vide : c\'est ' . $pour);
        }
        $s[] = ($env['APP_ENV'] ?? '') === 'prod' ? ligne('ok', 'APP_ENV', 'prod') : ligne('attention', 'APP_ENV', 'vaut « ' . ($env['APP_ENV'] ?? '') . ' » : mettre prod (en dev, le détail des erreurs s\'affiche aux visiteurs)');
        $url = rtrim($env['APP_URL'] ?? '', '/');
        if ($url !== '') {
            $chemin_url = rtrim((string) parse_url($url, PHP_URL_PATH), '/');
            $chemin_page = rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/');
            $s[] = str_starts_with($url, 'https://') ? ligne('ok', 'APP_URL en https', 'oui') : ligne('attention', 'APP_URL en https', 'non : la connexion à Pupitre doit passer par https://');
            $s[] = $chemin_url === $chemin_page ? ligne('ok', 'APP_URL correspond à cette page', 'le chemin « ' . ($chemin_url ?: '/') . ' » est bien celui de pupitre/')
                : ligne('ko', 'APP_URL correspond à cette page', 'APP_URL se termine par « ' . ($chemin_url ?: '/') . ' » alors que cette page est servie sous « ' . ($chemin_page ?: '/') . ' » : les liens envoyés par mail seraient faux');
        }
        $s[] = ($env['ANTHROPIC_API_KEY'] ?? '') !== '' ? ligne('ok', 'ANTHROPIC_API_KEY', 'renseignée') : ligne('attention', 'ANTHROPIC_API_KEY', 'vide : tout reste faisable à la main, mais l\'IA est coupée (rédaction, infos, traductions, import)');
        $mj = ($env['MAILJET_CLE'] ?? '') !== '' && ($env['MAILJET_SECRET'] ?? '') !== '' && ($env['MAIL_EXPEDITEUR'] ?? '') !== '';
        $s[] = $mj ? ligne('ok', 'Mailjet (MAILJET_CLE, MAILJET_SECRET, MAIL_EXPEDITEUR)', 'renseigné')
            : ligne('attention', 'Mailjet', 'incomplet : les liens de connexion ne partent pas par mail, ils s\'écrivent dans pupitre/stockage/journaux/mails.log (à lire par FTP)');
        $imap = ($env['IMAP_HOTE'] ?? '') !== '' && ($env['IMAP_UTILISATEUR'] ?? '') !== '' && ($env['IMAP_MOT_DE_PASSE'] ?? '') !== '';
        $s[] = $imap ? ligne('ok', 'Boîte aux lettres (IMAP_*)', 'renseignée') : ligne('info', 'Boîte aux lettres (IMAP_*)', 'non reliée : le suivi des retours de mails est coupé (facultatif)');
        $met = ($env['METRICOOL_JETON'] ?? '') !== '' && ($env['METRICOOL_UTILISATEUR'] ?? '') !== '';
        $s[] = $met ? ligne('ok', 'Metricool (METRICOOL_*)', 'renseigné') : ligne('info', 'Metricool (METRICOOL_*)', 'non relié : la lecture des résultats et le contrôle des parutions sont coupés (facultatif)');
        $cron = (string) ($env['CRON_CLE'] ?? '');
        $s[] = strlen($cron) >= 16 ? ligne('ok', 'CRON_CLE', 'renseignée (' . strlen($cron) . ' caractères) : l\'adresse pupitre/cron.php?cle=… est ouverte à qui a la clé')
            : ($cron === '' ? ligne('info', 'CRON_CLE', 'vide : l\'adresse pupitre/cron.php est fermée. Sur un serveur sans cron, la renseigner (LISEZ-MOI, étape « Tâches de fond »)')
                : ligne('ko', 'CRON_CLE', 'trop courte (' . strlen($cron) . ' caractères, 16 au moins) : Pupitre tient l\'adresse fermée'));
        $liste = trim((string) ($env['MAILJET_LISTE_ID'] ?? ''));
        $s[] = $liste === '' ? ligne('info', 'MAILJET_LISTE_ID', 'vide : les inscriptions à la lettre confirmées restent dans Pupitre, rien ne part vers une liste Mailjet (rattrapage possible d\'un bouton)')
            : (ctype_digit($liste) ? ligne('ok', 'MAILJET_LISTE_ID', 'renseignée : les inscriptions confirmées depuis le site entrent dans cette liste Mailjet')
                : ligne('ko', 'MAILJET_LISTE_ID', 'doit être l\'identifiant numérique de la liste (Mailjet › Contacts › la liste), pas son nom'));
        if (($env['ESSAIS_RESEAU_LOCAL'] ?? '') !== '') $s[] = ligne('ko', 'ESSAIS_RESEAU_LOCAL', 'renseignée : réservée au poste de développement, à retirer du .env d\'un serveur');
        $s[] = ($env['PHP_CLI'] ?? '') !== '' ? (is_file($env['PHP_CLI']) ? ligne('ok', 'PHP_CLI', 'renseigné, le fichier existe') : ligne('attention', 'PHP_CLI', 'renseigné mais le fichier est introuvable'))
            : ligne('info', 'PHP_CLI', 'vide : Pupitre cherchera lui-même un PHP en ligne de commande');
    }
    $r['Fichier .env (aucune valeur n\'est affichée)'] = $s;

    /* --- 3. Base --- */
    $s = [];
    [$pdo, $souci] = base_connecter($env);
    $s[] = $pdo ? ligne('ok', 'Connexion à la base', 'établie') : ligne('ko', 'Connexion à la base', $souci);
    if (!$pdo && $env !== null && ($env['BD_HOTE'] ?? '') !== '') {
        @set_time_limit(120);
        foreach (sonde_candidats($env) as $l) $s[] = $l;
    }
    if ($pdo) {
        try {
            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            if (stripos($version, 'mariadb') !== false) $s[] = ligne('ko', 'Version du serveur de base', $version . ' : MariaDB ne convient pas, Pupitre demande MySQL 8');
            elseif (version_compare($version, '8.0.0', '>=')) $s[] = ligne('ok', 'Version du serveur de base', 'MySQL ' . $version);
            else $s[] = ligne('ko', 'Version du serveur de base', 'MySQL ' . $version . ' : Pupitre demande MySQL 8');
            $tables = base_tables($pdo);
            $n = count($tables);
            $attendu = (int) TABLES_ATTENDUES;
            $sql_present = is_file($pupitre . '/' . BASE_SQL);
            if ($n === 0) $s[] = ligne('ko', 'Tables de Pupitre', MODE === 'mise_a_jour' ? 'la base est VIDE : ce paquet de mise à jour ne porte pas de script de base, il faut le paquet d\'installation'
                : 'la base est VIDE : l\'installer avec le bouton « Installer la base » ci-dessous' . ($sql_present ? '' : ' (deploy/installation.sql manque : déposer pupitre/deploy/)'));
            elseif (!in_array('migrations', $tables, true)) $s[] = ligne(MODE === 'mise_a_jour' ? 'ko' : 'attention', 'Tables de Pupitre', $n . ' tables, sans table « migrations » : base d\'une version de Pupitre antérieure au 27/11/2026. '
                . (MODE === 'mise_a_jour' ? 'Ce paquet de mise à jour ne la remplace pas : il faut le paquet d\'installation' : 'À REMPLACER par « Installer la base » ci-dessous, après l\'avoir sauvegardée'));
            elseif ($attendu > 0 && $n < $attendu) $s[] = ligne('attention', 'Tables de Pupitre', $n . ' tables, ' . $attendu . ' après les migrations du paquet (voir « Migrations » ci-dessous : les tables manquantes sont celles qu\'elles créent)');
            elseif ($attendu > 0 && $n !== $attendu) $s[] = ligne('attention', 'Tables de Pupitre', $n . ' tables, ' . $attendu . ' attendues (une base partagée avec un autre site en compte davantage : normal dans ce cas)');
            else $s[] = ligne('ok', 'Tables de Pupitre', $n . ' tables');
            if (in_array('migrations', $tables, true)) {
                $fichiers = array_map(fn($f) => basename($f, '.php'), glob($pupitre . '/sql/migrations/[0-9]*.php') ?: []);
                sort($fichiers);
                $passees = $pdo->query('SELECT nom FROM migrations ORDER BY nom')->fetchAll(PDO::FETCH_COLUMN);
                $attente = array_values(array_diff($fichiers, $passees));
                $s[] = $attente === [] ? ligne('ok', 'Migrations', count($passees) . ' passées sur ' . count($fichiers) . ' fichiers, dernière : ' . end($passees))
                    : ligne('attention', 'Migrations', count($attente) . ' en attente (' . implode(', ', array_slice($attente, 0, 4)) . ') : Pupitre affichera l\'écran « Base » pour les passer');
                if (DERNIERE_MIGRATION !== '' && !str_starts_with(DERNIERE_MIGRATION, '__') && !in_array(DERNIERE_MIGRATION, $passees, true))
                    $s[] = ligne('attention', 'Migration du paquet', DERNIERE_MIGRATION . ' n\'est pas passée dans cette base'
                        . (MODE === 'mise_a_jour' ? ' : se connecter à Pupitre, l\'écran « Base de données » la propose (il sauvegarde la base avant). Rien à faire ici' : ''));
            }
            if (in_array('comptes', $tables, true)) {
                try {
                    $c = $pdo->query("SELECT COUNT(*) AS n, COALESCE(SUM(role = 'pilote' AND actif = 1), 0) AS pilotes, COALESCE(SUM(mot_de_passe IS NOT NULL AND mot_de_passe <> ''), 0) AS avec_mdp FROM comptes")->fetch(PDO::FETCH_ASSOC);
                    $s[] = (int) $c['pilotes'] >= 1 ? ligne('ok', 'Compte pilote', $c['pilotes'] . ' actif, ' . $c['avec_mdp'] . ' compte(s) avec mot de passe' . ((int) $c['avec_mdp'] === 0 ? ' : première connexion par « Recevoir un lien par mail » (voir le LISEZ-MOI)' : ''))
                        : ligne('ko', 'Compte pilote', 'aucun compte pilote actif : personne ne pourra se connecter');
                } catch (Throwable $x) {
                    $s[] = ligne('attention', 'Compte pilote', 'table comptes illisible (' . get_class($x) . ')');
                }
            }
            if (in_array('reglages', $tables, true)) {
                try {
                    $reg = $pdo->query("SELECT cle, valeur FROM reglages WHERE cle IN ('site_adresse','site_racine','metricool_mode','travaux_le')")->fetchAll(PDO::FETCH_KEY_PAIR);
                    $adr = (string) ($reg['site_adresse'] ?? '');
                    $s[] = $adr === '' ? ligne('attention', 'Réglage « Adresse du site »', 'vide : à renseigner dans Pupitre (Administration › Réglages) avec l\'adresse complète du site, https://…/')
                        : ligne('info', 'Réglage « Adresse du site »', $adr);
                    $racine = (string) ($reg['site_racine'] ?? '') ?: '..';
                    $dossier_site = str_starts_with($racine, '/') ? $racine : $pupitre . '/' . $racine;
                    $s[] = is_dir($dossier_site . '/data') ? ligne('ok', 'Réglage « Racine du site »', ($racine === '..' ? '« .. » (le dossier au-dessus de pupitre/)' : $racine) . ' : le dossier data/ s\'y trouve')
                        : ligne('ko', 'Réglage « Racine du site »', 'le dossier data/ est introuvable à « ' . $racine . ' » : Pupitre ne pourra pas publier');
                    $s[] = ligne('info', 'Metricool', 'mode « ' . ($reg['metricool_mode'] ?? 'non réglé') . ' »' . (($reg['metricool_mode'] ?? '') === 'test' ? ' : les lectures et le contrôle visent la marque d\'essai, pas les comptes de l\'artiste' : ''));
                    $s[] = isset($reg['travaux_le']) && ctype_digit((string) $reg['travaux_le']) ? ligne('ok', 'Tâches de fond', 'dernier tour le ' . date('d/m/Y à H:i', (int) $reg['travaux_le']))
                        : ligne('info', 'Tâches de fond', 'aucun tour enregistré : normal avant le premier appel du cron ou de pupitre/cron.php (LISEZ-MOI, étape « Tâches de fond »)');
                } catch (Throwable $x) {
                    $s[] = ligne('attention', 'Réglages', 'table reglages illisible (' . get_class($x) . ')');
                }
            }
        } catch (Throwable $x) {
            $s[] = ligne('ko', 'Lecture de la base', 'erreur inattendue (' . get_class($x) . ')');
        }
    }
    $r['Base de données'] = $s;

    /* --- 4. Droits d'écriture --- */
    $s = [];
    $ecriture = [
        [$site, 'racine du site (dossier apercu/ des aperçus, remplacement des pages)', 'dir'], [$site . '/data', 'data/ (contenus publiés)', 'dir'], [$site . '/css', 'css/ (reglages.css : couleur de fond)', 'dir'],
        [$site . '/assets', 'assets/ (médias publiés dans assets/pupitre/)', 'dir'], [$site . '/assets/pupitre', 'assets/pupitre/', 'dir'],
        [$site . '/data/presse.js', 'data/presse.js', 'file'], [$site . '/index.html', 'index.html', 'file'], [$site . '/concerts.html', 'concerts.html', 'file'],
        [$pupitre, 'pupitre/ (création de stockage/)', 'dir'],
    ];
    foreach ($ecriture as [$chemin, $nom, $type]) {
        if (!file_exists($chemin)) { $s[] = ligne($nom === 'assets/pupitre/' ? 'info' : 'ko', $nom, $nom === 'assets/pupitre/' ? 'absent : Pupitre le créera à la première publication d\'un média' : 'introuvable : fichier non déposé ?'); continue; }
        if (is_writable($chemin)) $s[] = ligne('ok', $nom, 'PHP peut y écrire');
        elseif ($type === 'file' && is_writable(dirname($chemin))) $s[] = ligne('ok', $nom, 'PHP peut le remplacer (le dossier est inscriptible : Pupitre écrit un fichier temporaire à côté, puis le renomme)');
        else { $d = $type === 'dir' ? $chemin : dirname($chemin); $rel = trim(substr($d, strlen($site)), '/'); $s[] = ligne('ko', $nom, 'PHP ne peut PAS y écrire : « Publier » échouera. Quand PHP (souvent www-data) n\'est pas le compte FTP, donner les droits 777 au DOSSIER ' . ($rel === '' ? basename($site) . '/ (la racine du site)' : $rel . '/') . ' (FileZilla : clic droit › Droits d\'accès), ou demander à l\'hébergeur « chown <compte FTP>:<groupe de PHP> + chmod 2775 ». Les fichiers peuvent rester en 644'); }
    }
    $st = $pupitre . '/stockage';
    $s[] = is_dir($st) ? (is_writable($st) ? ligne('ok', 'pupitre/stockage/', 'présent, PHP peut y écrire') : ligne('ko', 'pupitre/stockage/', 'présent mais PHP ne peut pas y écrire : médiathèque, journaux et sauvegardes seront impossibles (777 sur ce dossier et ses sous-dossiers)'))
        : ligne('info', 'pupitre/stockage/', 'absent : Pupitre le créera au premier passage (le dossier pupitre/ doit alors être inscriptible, voir ci-dessus)');
    $r['Droits d\'écriture (ce dont Pupitre a besoin pour publier)'] = $s;

    /* --- 5. Fichiers déposés --- */
    $s = [];
    $m = is_file($pupitre . '/deploy/_manifeste.php') ? require $pupitre . '/deploy/_manifeste.php' : null;
    if (!is_array($m) || empty($m['fichiers'])) {
        $s[] = ligne('ko', 'Manifeste du paquet', 'deploy/_manifeste.php est absent : déposer aussi le dossier pupitre/deploy/');
    } else {
        $manque = []; $autre = []; $caches = []; $bons = 0; $octets = 0;
        foreach ($m['fichiers'] as $rel => [$t, $h]) {
            $f = $site . '/' . $rel;
            if (!is_file($f)) { $manque[] = $rel; if (str_contains('/' . $rel, '/.')) $caches[] = $rel; continue; }
            if (filesize($f) !== $t || hash_file('sha256', $f) !== $h) { $autre[] = $rel; continue; }
            $bons++;
            $octets += $t;
        }
        $total = count($m['fichiers']);
        $s[] = ligne('info', 'Paquet', (string) ($m['paquet'] ?? PAQUET) . ' · ' . $total . ' fichiers attendus');
        $s[] = $bons === $total ? ligne('ok', 'Empreintes', 'les ' . $total . ' fichiers sont présents et identiques (' . taille($octets) . ')')
            : ligne($manque ? 'ko' : 'attention', 'Empreintes', $bons . ' identiques sur ' . $total . ' : ' . count($manque) . ' manquant(s), ' . count($autre) . ' différent(s)');
        if ($caches) $s[] = ligne('ko', 'Fichiers cachés manquants', count($caches) . ' (dont ' . implode(', ', array_slice($caches, 0, 4)) . ') : FileZilla n\'envoie les fichiers cachés (.htaccess, .user.ini) que si « Serveur › Forcer l\'affichage des fichiers cachés » est coché. Sans eux, des dossiers de l\'application ne sont plus protégés');
        if ($manque) $s[] = ligne('ko', 'Fichiers manquants', implode(' · ', array_slice($manque, 0, 25)) . (count($manque) > 25 ? ' · … (' . (count($manque) - 25) . ' de plus)' : '') . ' — redéposer A_DEPOSER/ en entier');
        $reprise = array_keys(reprise_possible($pupitre, $site));
        $GLOBALS['fichiers_a_reprendre'] = $reprise;
        if ($autre) $s[] = ligne('attention', 'Fichiers différents', implode(' · ', array_slice($autre, 0, 25)) . (count($autre) > 25 ? ' · … (' . (count($autre) - 25) . ' de plus)' : '')
            . ' — soit une publication faite depuis le Pupitre en ligne APRÈS le dépôt (normal : data/, pages HTML, reglages.css), soit des fichiers que FileZilla n\'a pas pu écraser parce que PHP les avait réécrits et en est devenu le propriétaire (le transfert échoue, en rouge dans FileZilla)'
            . ($reprise ? ' : ' . count($reprise) . ' d\'entre eux ont leur copie dans deploy/reprise/, bouton « Mettre en place » ci-dessous' : ''));
    }
    $fant = fantomes_presents($site);
    if (FANTOMES) {
        $s[] = $fant ? ligne('attention', 'Fichiers de l\'ancien dépôt', implode(' · ', array_map(fn($k, $n) => $k . ($n > 1 ? " ($n fichiers)" : ''), array_keys($fant), $fant)) . ' — encore en ligne, inutiles désormais : bouton « Supprimer les fichiers de l\'ancien dépôt » ci-dessous')
            : ligne('ok', 'Fichiers de l\'ancien dépôt', 'aucun des ' . count(FANTOMES) . ' chemins connus n\'est resté en ligne');
    }
    $autres = [];
    foreach (['wp-config.php', 'wp-content', 'wp-admin', 'wp-includes', 'index.php', 'wp-login.php'] as $x) if (file_exists($site . '/' . $x)) $autres[] = $x;
    $s[] = $autres ? ligne('attention', 'Autre site dans le même dossier', 'présents : ' . implode(', ', $autres) . '. Selon l\'hébergeur, un index.php passe avant index.html : le nouveau site ne s\'afficherait pas à la racine. Voir le LISEZ-MOI, « Où déposer »')
        : ligne('ok', 'Autre site dans le même dossier', 'aucun (pas de WordPress ni d\'index.php à côté de index.html)');
    $r['Fichiers déposés (empreinte SHA-256 de chacun)'] = $s;

    /* --- 6. Protections du web --- */
    $s = [];
    [$base, $https] = adresse_pupitre($env);
    $s[] = $https ? ligne('ok', 'Pupitre est servi en https', 'oui') : ligne('attention', 'Pupitre est servi en https', 'non : le mot de passe et les liens de connexion ne doivent pas passer en clair');
    // un fichier-témoin dans stockage/ : écrit, demandé par le web, effacé aussitôt (demander un fichier qui n'existe pas ne prouverait rien)
    $st = $pupitre . '/stockage';
    $temoin = 'temoin-' . bin2hex(random_bytes(6)) . '.txt';
    $ecrit = (is_dir($st) || @mkdir($st, 0755)) && is_writable($st) && @file_put_contents($st . '/' . $temoin, 'temoin-deploiement') !== false;
    if ($ecrit) {
        $code = http_statut($base . '/stockage/' . $temoin);
        @unlink($st . '/' . $temoin);
        $s[] = match (true) {
            $code === null => ligne('info', '/stockage/ (fichier-témoin)', 'non vérifiable depuis le serveur : ouvrir dans un navigateur une adresse sous stockage/, elle doit répondre 403'),
            in_array($code, [403, 404], true) => ligne('ok', '/stockage/ (fichier-témoin)', 'HTTP ' . $code . ' : un fichier posé dans stockage/ n\'est pas lisible depuis le web'),
            $code === 200 || $code === 206 => ligne('ko', '/stockage/ (fichier-témoin)', 'HTTP ' . $code . ' : stockage/ (médias, journaux, sauvegardes avec les comptes) est LISIBLE depuis le web. Son .htaccess n\'est pas pris en compte'),
            default => ligne('attention', '/stockage/ (fichier-témoin)', 'HTTP ' . $code . ' (attendu 403 ou 404)'),
        };
    } else {
        $s[] = ligne('attention', '/stockage/ (fichier-témoin)', 'non vérifié : PHP ne peut pas écrire dans pupitre/stockage/ (voir les droits d\'écriture plus haut)');
    }
    // on ne demande que des fichiers qui, sans leur .htaccess, répondraient 200 : ceux de sql/ et de cron/ se refusent d'eux-mêmes hors de la ligne de commande
    $interdits = ['/.env' => 'le fichier .env (secrets)', '/.user.ini' => 'la configuration PHP', '/inclus/amorce.php' => 'le code de l\'application (inclus/)',
        '/gabarits/composants.php' => 'les gabarits (gabarits/)', '/pages/aide/aide.php' => 'les écrans (pages/)'];
    foreach ($interdits as $chemin => $quoi) {
        $code = http_statut($base . $chemin);
        $s[] = match (true) {
            $code === null => ligne('info', $chemin, 'non vérifiable depuis le serveur : l\'ouvrir dans un navigateur, il doit répondre 403 ou 404'),
            in_array($code, [403, 404], true) => ligne('ok', $chemin, 'HTTP ' . $code . ' : ' . $quoi . ' n\'est pas lisible'),
            $code === 200 || $code === 206 => ligne('ko', $chemin, 'HTTP ' . $code . ' : ' . $quoi . ' est LISIBLE depuis le web. Les .htaccess ne sont pas pris en compte (fichiers cachés non déposés, ou serveur sans règle équivalente)'),
            default => ligne('attention', $chemin, 'HTTP ' . $code . ' (attendu 403 ou 404)'),
        };
    }
    $code = http_statut($base . '/cron.php');
    $s[] = match (true) {
        $code === null => ligne('info', '/cron.php sans clé', 'non vérifiable depuis le serveur : l\'ouvrir dans un navigateur sans clé, il doit répondre 403 ou 404'),
        in_array($code, [403, 404], true) => ligne('ok', '/cron.php sans clé', 'HTTP ' . $code . ' : refusé sans la clé'),
        default => ligne('ko', '/cron.php sans clé', 'HTTP ' . $code . ' : les tâches de fond se lanceraient sans clé'),
    };
    $r['Protections du web (ce qui ne doit PAS se lire)'] = $s;

    return $r;
}

/* ------------------------------------------------------------- les gestes */

$bilan = null;
$env = env_lire($pupitre . '/.env');

if ($action === 'sauvegarder') {
    [$pdo, $souci] = base_connecter($env);
    if (!$pdo) {
        $bilan = ['ok' => false, 'msg' => 'Sauvegarde impossible : ' . $souci];
    } else {
        @set_time_limit(600);
        $nom = 'pupitre-' . preg_replace('/[^A-Za-z0-9_-]/', '-', (string) ($env['BD_NOM'] ?? 'base')) . '-' . date('Ymd-His') . '-avant-depot.sql';
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nom . '"');
        echo "-- Sauvegarde de la base avant le dépôt " . PAQUET . ", écrite le " . date('d/m/Y à H:i') . " par pupitre/deploiement.php.\n";
        echo "-- À restaurer par : php pupitre/sql/restaurer.php <ce fichier> --oui (ou par import dans phpMyAdmin). Contient les comptes : à garder hors ligne.\n";
        echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n";
        $tables = base_tables($pdo);
        $n = 0;
        foreach ($tables as $t) {
            $q = nom_sql($t);
            $creation = $pdo->query('SHOW CREATE TABLE ' . $q)->fetch(PDO::FETCH_NUM)[1];
            echo "DROP TABLE IF EXISTS $q;\n", preg_replace('/ AUTO_INCREMENT=\d+/', '', $creation), ";\n";
            $req = $pdo->query('SELECT * FROM ' . $q, PDO::FETCH_NUM);
            $lot = [];
            while ($l = $req->fetch()) {
                $lot[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)), $l)) . ')';
                $n++;
                if (count($lot) >= 200) { echo "INSERT INTO $q VALUES ", implode(',', $lot), ";\n"; $lot = []; }
            }
            if ($lot) echo "INSERT INTO $q VALUES ", implode(',', $lot), ";\n";
        }
        echo "SET FOREIGN_KEY_CHECKS = 1;\n-- Fin de la sauvegarde (" . count($tables) . " tables, $n lignes)\n";
        exit;
    }
}

if ($action === 'installer_base') {
    [$pdo, $souci] = base_connecter($env);
    $fichier = $pupitre . '/' . BASE_SQL;
    if (MODE === 'mise_a_jour') {
        $bilan = ['ok' => false, 'msg' => 'Ce paquet est une mise à jour : la base en ligne est conservée, rien n\'a été fait. La migration se joue dans Pupitre (écran « Base de données »).'];
    } elseif (!$pdo) {
        $bilan = ['ok' => false, 'msg' => 'Installation impossible : ' . $souci];
    } elseif (!is_file($fichier)) {
        $bilan = ['ok' => false, 'msg' => 'Installation impossible : ' . BASE_SQL . ' est absent. Déposer le dossier pupitre/deploy/ du paquet.'];
    } else {
        $existantes = base_tables($pdo);
        if ($existantes && (($_POST['confirmer'] ?? '') !== 'remplacer' || ($_POST['sauvegarde_faite'] ?? '') !== '1')) {
            $bilan = ['ok' => false, 'msg' => 'La base contient déjà ' . count($existantes) . ' tables : rien n\'a été fait. Pour la REMPLACER, cocher les deux cases (sauvegarde téléchargée, remplacement voulu).'];
        } else {
            @set_time_limit(900);
            $sql = (string) file_get_contents($fichier);
            $instructions = preg_split('/;\n(?=(?:DROP TABLE|CREATE TABLE|INSERT INTO|SET |PREPARE |EXECUTE |DEALLOCATE |ALTER TABLE |--|\s*$))/', $sql);
            $n = 0; $erreur = '';
            foreach ($instructions as $i) {
                $i = trim((string) preg_replace('/^--.*$/m', '', $i));
                if ($i === '') continue;
                try {
                    $pdo->exec($i);
                    $n++;
                } catch (PDOException $x) {
                    $erreur = 'instruction n° ' . ($n + 1) . ' (' . substr($i, 0, 40) . '…) refusée : SQLSTATE ' . $x->getCode();
                    break;
                }
            }
            $apres = base_tables($pdo);
            $bilan = ['ok' => $erreur === '', 'msg' => ($erreur === '' ? 'Base installée : ' : 'Installation INTERROMPUE : ' . $erreur . '. ') . $n . ' instructions jouées, ' . count($apres) . ' tables à présent'
                . ($erreur === '' ? '. Relancer les contrôles, puis première connexion par « Recevoir un lien par mail ».' : '. Relancer l\'installation (tout est rejouable) ; si l\'erreur persiste, restaurer la sauvegarde.')];
        }
    }
}

if ($action === 'essayer_compte') {
    $u = trim((string) ($_POST['essai_utilisateur'] ?? '')); $m = (string) ($_POST['essai_mot_de_passe'] ?? '');
    $hote = (string) ($env['BD_HOTE'] ?? ''); $port = (int) (($env['BD_PORT'] ?? '') ?: 3306);
    $lignes = [];
    if ($env === null || $hote === '' || $u === '') {
        $lignes[] = 'Essai impossible : .env illisible, BD_HOTE vide ou utilisateur vide.';
    } else {
        $ip = filter_var($hote, FILTER_VALIDATE_IP) ? $hote : gethostbyname($hote);
        $env_u = (string) ($env['BD_UTILISATEUR'] ?? ''); $env_m = (string) ($env['BD_MOT_DE_PASSE'] ?? '');
        $lignes[] = 'Utilisateur saisi « ' . $u . ' » : ' . ($u === $env_u ? 'identique à BD_UTILISATEUR' : 'DIFFÉRENT de BD_UTILISATEUR du .env');
        $lignes[] = 'Mot de passe saisi : ' . strlen($m) . ' caractères, ' . (hash_equals($env_m, $m) ? 'IDENTIQUE à BD_MOT_DE_PASSE du .env' : 'DIFFÉRENT de BD_MOT_DE_PASSE du .env (' . strlen($env_m) . ' caractères)');
        $masque = fn(string $s) => preg_replace('/\'[^\']*\'@/', '\'…\'@', $s);
        $r = sonde_mysql($ip, $port, $u, $m);
        $lignes[] = 'Sonde, clé RSA, avec la saisie : ' . strtoupper($r['etat']) . ' — ' . $r['dit'] . (isset($r['connexion']) ? ' (connexion n° ' . $r['connexion'] . ', TLS ' . ($r['ssl'] ? 'proposé' : 'non proposé') . ')' : '');
        if (!empty($r['ssl'])) { $r3 = sonde_mysql($ip, $port, $u, $m, 3, true); $lignes[] = 'Sonde, sous TLS, avec la saisie : ' . strtoupper($r3['etat']) . ' — ' . $r3['dit']; }
        $r2 = sonde_mysql($ip, $port, $env_u, $env_m);
        $lignes[] = 'Sonde, clé RSA, avec le .env : ' . strtoupper($r2['etat']) . ' — ' . $r2['dit'];
        if (function_exists('mysqli_init')) {
            mysqli_report(MYSQLI_REPORT_OFF);
            $mi = mysqli_init(); mysqli_options($mi, MYSQLI_OPT_CONNECT_TIMEOUT, 8);
            $ok = @mysqli_real_connect($mi, $hote, $u, $m, null, $port);
            $lignes[] = 'mysqli sans TLS, avec la saisie : ' . ($ok ? 'connecté' : 'refusé (' . mysqli_connect_errno() . ' — ' . $masque((string) mysqli_connect_error()) . ')');
            if ($ok) mysqli_close($mi);
            $mi = mysqli_init(); mysqli_options($mi, MYSQLI_OPT_CONNECT_TIMEOUT, 8); @mysqli_ssl_set($mi, null, null, null, null, null);
            $ok = @mysqli_real_connect($mi, $hote, $u, $m, null, $port, null, MYSQLI_CLIENT_SSL | (defined('MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT') ? MYSQLI_CLIENT_SSL_DONT_VERIFY_SERVER_CERT : 0));
            $lignes[] = 'mysqli sous TLS, avec la saisie : ' . ($ok ? 'connecté' : 'refusé (' . mysqli_connect_errno() . ' — ' . $masque((string) mysqli_connect_error()) . ')');
            if ($ok) mysqli_close($mi);
        }
        try {
            new PDO('mysql:host=' . $hote . ';port=' . $port . ';charset=utf8mb4', $u, $m, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
            $lignes[] = 'PDO avec la saisie, sans nom de base : connecté';
            try {
                new PDO('mysql:host=' . $hote . ';port=' . $port . ';dbname=' . ($env['BD_NOM'] ?? '') . ';charset=utf8mb4', $u, $m, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
                $lignes[] = 'PDO avec la saisie, sur la base BD_NOM : connecté — mettre exactement cette saisie dans .env et relancer';
            } catch (PDOException $x) { $lignes[] = 'PDO avec la saisie, sur la base BD_NOM : refusé (PDO ' . (int) ($x->errorInfo[1] ?? 0) . ') — le compte entre, mais pas sur cette base : vérifier BD_NOM et le GRANT'; }
        } catch (PDOException $x) { $lignes[] = 'PDO avec la saisie, sans nom de base : refusé (PDO ' . (int) ($x->errorInfo[1] ?? 0) . ' — ' . $masque(substr((string) $x->getMessage(), 0, 120)) . ')'; }
        try {
            new PDO('mysql:host=' . $hote . ';port=' . $port . ';charset=utf8mb4', $u, $m, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8, PDO::MYSQL_ATTR_SSL_CA => '/etc/ssl/certs/ca-certificates.crt', PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false]);
            $lignes[] = 'PDO sous TLS, avec la saisie : connecté';
        } catch (PDOException $x) { $lignes[] = 'PDO sous TLS, avec la saisie : refusé (PDO ' . (int) ($x->errorInfo[1] ?? 0) . ' — ' . $masque(substr((string) $x->getMessage(), 0, 120)) . ')'; }
    }
    $bilan = ['ok' => str_contains(implode(' ', $lignes), 'AUTHENTIFIÉ'), 'msg' => 'Essai du compte (rien n\'est enregistré) : ' . implode(' · ', $lignes)];
}

if ($action === 'creer_compte') {
    // crée (ou remet en état) le compte et la base de Pupitre SUR LE MYSQL QUE VOIT CE SERVEUR, avec un compte d'administration
    // saisi ici (jamais gardé) : le nom de base, l'utilisateur et le mot de passe viennent du .env, qui n'a donc rien à changer
    $au = trim((string) ($_POST['admin_utilisateur'] ?? '')); $am = (string) ($_POST['admin_mot_de_passe'] ?? '');
    $u = (string) ($env['BD_UTILISATEUR'] ?? ''); $m = (string) ($env['BD_MOT_DE_PASSE'] ?? ''); $b = (string) ($env['BD_NOM'] ?? '');
    $hote = (string) ($env['BD_HOTE'] ?? ''); $port = (int) (($env['BD_PORT'] ?? '') ?: 3306);
    $lignes = [];
    if ($env === null || $hote === '' || $au === '' || $u === '' || $m === '' || $b === '') $lignes[] = 'Impossible : .env incomplet (BD_HOTE, BD_NOM, BD_UTILISATEUR, BD_MOT_DE_PASSE) ou compte d\'administration vide.';
    elseif (!preg_match('/^[A-Za-z0-9_]{1,32}$/', $u) || !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $b)) $lignes[] = 'Impossible : BD_UTILISATEUR ou BD_NOM contient des caractères inattendus.';
    else {
        try {
            $pdo = new PDO('mysql:host=' . $hote . ';port=' . $port . ';charset=utf8mb4', $au, $am, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
            $lignes[] = 'Compte d\'administration : connecté (MySQL ' . $pdo->query('SELECT VERSION()')->fetchColumn() . ', hôte ' . $pdo->query('SELECT @@hostname')->fetchColumn() . ')';
            $cu = "'" . $u . "'@'%'"; $cb = '`' . str_replace('`', '``', $b) . '`';
            foreach ([
                'CREATE USER IF NOT EXISTS ' . $cu,
                'ALTER USER ' . $cu . ' IDENTIFIED WITH caching_sha2_password BY ' . $pdo->quote($m),
                'CREATE DATABASE IF NOT EXISTS ' . $cb . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci',
                'GRANT ALL PRIVILEGES ON ' . $cb . '.* TO ' . $cu,
                'FLUSH PRIVILEGES',
            ] as $sql) {
                try { $pdo->exec($sql); $lignes[] = preg_replace('/ BY .*$/', ' BY …', substr($sql, 0, 60)) . ' : fait'; }
                catch (PDOException $x) { $lignes[] = preg_replace('/ BY .*$/', ' BY …', substr($sql, 0, 60)) . ' : REFUSÉ (MySQL ' . (int) ($x->errorInfo[1] ?? 0) . ' — ' . preg_replace('/\'[^\']*\'@/', '\'…\'@', (string) ($x->errorInfo[2] ?? '')) . ')'; break; }
            }
            $ip = filter_var($hote, FILTER_VALIDATE_IP) ? $hote : gethostbyname($hote);
            $r = sonde_mysql($ip, $port, $u, $m);
            $lignes[] = 'Puis le compte du .env : ' . strtoupper($r['etat']) . ' — ' . $r['dit'];
        } catch (PDOException $x) {
            $lignes[] = 'Compte d\'administration refusé par ce MySQL (PDO ' . (int) ($x->errorInfo[1] ?? 0) . ')';
        }
    }
    $bilan = ['ok' => str_contains(implode(' ', $lignes), 'AUTHENTIFIÉ'), 'msg' => 'Création du compte (le compte d\'administration n\'est pas gardé) : ' . implode(' · ', $lignes)];
}

if ($action === 'reprendre') {
    // Les fichiers que le Pupitre en ligne a réécrits (publication) appartiennent à PHP : le compte FTP ne peut plus les
    // écraser, PHP si. Le paquet en dépose donc une copie dans pupitre/deploy/reprise/ (un dossier neuf, que FTP crée sans
    // peine), et cette action les met en place. On n'écrit QUE des fichiers du manifeste, vérifiés par leur empreinte :
    // aucun chemin, aucun contenu ne vient de la requête.
    $faits = []; $refus = [];
    foreach (reprise_possible($pupitre, $site) as $rel => $copie) {
        $cible = $site . '/' . $rel;
        $tmp = $cible . '.deploiement.tmp';
        if (!@copy($copie, $tmp) || !@rename($tmp, $cible)) { @unlink($tmp); $refus[] = $rel . ' (écriture refusée : droits du dossier ' . (dirname($rel) === '.' ? 'racine du site' : dirname($rel) . '/') . ')'; continue; }
        @chmod($cible, (((int) @fileperms(dirname($cible))) & 0002) ? 0666 : 0644);        // dans un dossier ouvert à tous, le fichier reste remplaçable par FTP
        $faits[] = $rel;
    }
    $bilan = ['ok' => $faits !== [] && $refus === [], 'msg' => ($faits ? count($faits) . ' fichier(s) mis en place : ' . implode(', ', $faits) . '. ' : 'Aucun fichier à mettre en place. ')
        . ($refus ? 'Refusés : ' . implode(' ; ', $refus) . '.' : '')];
}

if ($action === 'nettoyer') {
    $faits = 0; $restants = [];
    foreach (FANTOMES as $rel) {
        $f = $site . '/' . $rel;
        if (is_file($f)) { if (@unlink($f)) $faits++; else $restants[] = $rel; }
        elseif (is_dir($f)) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($f, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $x) {
                if ($x->isDir() ? !@rmdir($x->getPathname()) : !@unlink($x->getPathname())) $restants[] = $rel; else $faits++;
            }
            if (!@rmdir($f)) $restants[] = $rel;
        }
    }
    $restants = array_values(array_unique($restants));
    $bilan = ['ok' => $restants === [], 'msg' => $restants ? 'Reste à supprimer par FTP (droits insuffisants) : ' . implode(', ', $restants) : $faits . ' fichier(s) ou dossier(s) de l\'ancien dépôt supprimé(s).'];
}

if ($action === 'effacer') {
    $faits = []; $restants = [];
    $m = is_file($pupitre . '/deploy/_manifeste.php') ? require $pupitre . '/deploy/_manifeste.php' : null;
    $copies_reprise = [];
    foreach (array_keys(is_array($m) ? ($m['fichiers'] ?? []) : []) as $rel) if (str_starts_with($rel, 'pupitre/deploy/reprise/')) $copies_reprise[] = substr($rel, strlen('pupitre/deploy/reprise/'));
    foreach (A_EFFACER as $rel) {
        $f = $pupitre . '/' . $rel;
        if (!is_file($f)) continue;
        if (@unlink($f)) $faits[] = $rel; else $restants[] = $rel;
    }
    // les copies de deploy/reprise/ : celles que le manifeste nommait (lu avant d'être effacé), puis leurs dossiers, vides
    foreach ($copies_reprise as $rel) { $f = $pupitre . '/deploy/reprise/' . $rel; if (is_file($f)) { if (@unlink($f)) $faits[] = 'deploy/reprise/' . $rel; else $restants[] = 'deploy/reprise/' . $rel; } }
    $dossiers = array_unique(array_map(fn($rel) => dirname($rel), $copies_reprise));
    usort($dossiers, fn($a, $b) => strlen($b) <=> strlen($a));
    foreach ($dossiers as $d) { for ($x = $d; $x !== '.' && $x !== ''; $x = dirname($x)) @rmdir($pupitre . '/deploy/reprise/' . $x); }
    @rmdir($pupitre . '/deploy/reprise');
    @rmdir($pupitre . '/deploy');   // ne part que s'il est vide : c'est la garantie voulue
    $bilan = ['ok' => $restants === [], 'msg' => $restants
        ? 'ÉCHEC sur : ' . implode(', ', $restants) . '. Droits insuffisants : supprimer ces fichiers par FTP.'
        : 'Terminé : ' . count($faits) . ' fichier(s) supprimé(s) (' . implode(', ', array_slice($faits, 0, 6)) . (count($faits) > 6 ? '…' : '') . '). Recharger cette page doit désormais donner une erreur 404 : c\'est le résultat attendu.'];
}

$rapport = ($cle_ok && $action !== 'effacer') ? verifier($pupitre, $site) : null;
$compte = ['ok' => 0, 'attention' => 0, 'ko' => 0, 'info' => 0];
foreach ($rapport ?? [] as $lignes) foreach ($lignes as $l) $compte[$l['statut']]++;
$etiquette = ['ok' => 'OK', 'attention' => 'À voir', 'ko' => 'KO', 'info' => 'Info'];
$nb_tables = null;
if ($rapport) { [$pdo_etat] = base_connecter($env); if ($pdo_etat) { try { $nb_tables = count(base_tables($pdo_etat)); } catch (Throwable $x) { $nb_tables = null; } } }
$fant_restants = $rapport ? fantomes_presents($site) : [];
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Déploiement · Pupitre</title>
<style>
  :root { --fond: #f5f1ea; --encre: #1a2233; --doux: #55607a; --trait: #d9d2c4; --carte: #fff; --ok: #1d6b3c; --attention: #8a5a00; --ko: #a3262a; --info: #3a4a6b; }
  * { box-sizing: border-box; }
  body { margin: 0; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--fond); color: var(--encre); }
  main { max-width: 62rem; margin: 0 auto; padding: 1.5rem 1rem 4rem; }
  h1 { font-size: 1.5rem; margin: 0 0 .25rem; }
  h2 { font-size: 1.15rem; margin: 2rem 0 .5rem; }
  p { margin: .5rem 0; }
  .doux { color: var(--doux); }
  .carte { background: var(--carte); border: 1px solid var(--trait); border-radius: .5rem; padding: 1rem; margin: .75rem 0; }
  label { display: block; font-weight: 600; margin-bottom: .25rem; }
  label.case { font-weight: 400; margin: .35rem 0; }
  input[type=password], input[type=text] { width: 100%; max-width: 26rem; padding: .6rem .7rem; border: 1px solid #8b93a5; border-radius: .35rem; font: inherit; }
  button { font: inherit; font-weight: 600; padding: .6rem 1.1rem; border-radius: .35rem; border: 1px solid var(--encre); background: var(--encre); color: #fff; cursor: pointer; min-height: 2.75rem; margin: .25rem .25rem .25rem 0; }
  button.second { background: #fff; color: var(--encre); }
  button.danger { background: #fff; color: var(--ko); border-color: var(--ko); }
  .erreur { color: var(--ko); font-weight: 600; }
  .bon { color: var(--ok); font-weight: 600; }
  table { width: 100%; border-collapse: collapse; background: var(--carte); border: 1px solid var(--trait); }
  th, td { text-align: left; vertical-align: top; padding: .5rem .65rem; border-bottom: 1px solid var(--trait); }
  th { width: 15rem; font-weight: 600; }
  td.s { width: 5.5rem; font-weight: 700; white-space: nowrap; }
  tr.ok td.s { color: var(--ok); } tr.attention td.s { color: var(--attention); } tr.ko td.s { color: var(--ko); } tr.info td.s { color: var(--info); }
  tr.ko { background: #fdf0f0; } tr.attention { background: #fdf6e6; }
  .bilan { display: flex; gap: .75rem; flex-wrap: wrap; margin: 1rem 0; }
  .bilan span { padding: .35rem .75rem; border-radius: 2rem; border: 1px solid var(--trait); background: var(--carte); font-weight: 600; }
  code { background: #ece6d9; padding: 0 .25rem; border-radius: .2rem; font-size: .92em; }
  @media (max-width: 40rem) { th { width: auto; display: block; border-bottom: 0; padding-bottom: 0; } td { display: block; } td.s { display: inline-block; } }
</style>
</head>
<body>
<main>
  <h1>Déploiement de Pupitre</h1>
  <p class="doux">Paquet <?= $e(PAQUET) ?> (<?= $e(ENVIRONNEMENT) ?>) · page temporaire, à effacer une fois les contrôles verts.</p>

  <?php if ($bilan): ?>
    <p class="carte <?= $bilan['ok'] ? 'bon' : 'erreur' ?>" role="status"><?= $e($bilan['msg']) ?></p>
  <?php endif; ?>

  <?php if (!$cle_ok): ?>
    <form method="post" class="carte">
      <label for="cle">Clé du paquet</label>
      <p class="doux">Elle est écrite dans le LISEZ-MOI du paquet (jamais sur le serveur). Rien n'est affiché ni modifié avant qu'elle soit saisie.</p>
      <input type="password" id="cle" name="cle" autocomplete="off" required autofocus>
      <?php if ($cle_erreur): ?><p class="erreur" role="alert"><?= $e($cle_erreur) ?></p><?php endif; ?>
      <p><button type="submit" name="action" value="verifier">Lancer les contrôles</button></p>
    </form>
  <?php elseif ($rapport): ?>
    <div class="bilan" role="status">
      <span style="color:var(--ok)">OK : <?= $compte['ok'] ?></span>
      <span style="color:var(--attention)">À voir : <?= $compte['attention'] ?></span>
      <span style="color:var(--ko)">KO : <?= $compte['ko'] ?></span>
      <span style="color:var(--info)">Info : <?= $compte['info'] ?></span>
    </div>
    <p><?= $compte['ko'] > 0 ? '<strong class="erreur">Des points sont KO : les corriger (le détail dit comment) puis relancer les contrôles.</strong>'
        : ($compte['attention'] > 0 ? '<strong>Rien de bloquant. Les points « À voir » sont expliqués : les lire avant de poursuivre.</strong>' : '<strong class="bon">Tout est vert.</strong>') ?></p>
    <?php foreach ($rapport as $titre => $lignes): ?>
      <h2><?= $e($titre) ?></h2>
      <table>
        <?php foreach ($lignes as $l): ?>
          <tr class="<?= $e($l['statut']) ?>"><td class="s"><?= $e($etiquette[$l['statut']]) ?></td><th scope="row"><?= $e($l['libelle']) ?></th><td><?= $e($l['detail']) ?></td></tr>
        <?php endforeach; ?>
      </table>
    <?php endforeach; ?>

    <?php if (!empty($GLOBALS['fichiers_a_reprendre'])): $a_reprendre = $GLOBALS['fichiers_a_reprendre']; ?>
      <h2>Fichiers que le dépôt FTP n'a pas remplacés</h2>
      <form method="post" class="carte">
        <input type="hidden" name="cle" value="<?= $e($cle) ?>">
        <p><?= count($a_reprendre) ?> fichier(s) en ligne ne sont pas ceux du paquet : <code><?= implode('</code> · <code>', array_map($e, $a_reprendre)) ?></code>.</p>
        <p>Cause habituelle : réécrits par le Pupitre en ligne (publication), ils appartiennent à PHP, et le compte FTP n'a pas pu les écraser. Leur copie est arrivée avec le paquet, dans <code>pupitre/deploy/reprise/</code> : ce bouton la met en place, fichier par fichier, après avoir vérifié son empreinte. <strong>À faire avant de publier depuis Pupitre</strong> : une publication réécrirait les anciennes pages.</p>
        <p><button type="submit" name="action" value="reprendre">Mettre en place ces <?= count($a_reprendre) ?> fichier(s)</button></p>
      </form>
    <?php endif; ?>

    <h2>La base</h2>
    <form method="post" class="carte">
      <input type="hidden" name="cle" value="<?= $e($cle) ?>">
      <?php if ($nb_tables === null): ?>
        <p class="erreur">La base n'est pas joignable : corriger <code>.env</code> d'abord (voir plus haut).</p>
        <p><strong>Essayer un compte</strong> : la page compare la saisie au <code>.env</code> (sans afficher ni garder l'un ni l'autre), puis tente l'authentification MySQL avec la saisie et avec le <code>.env</code>.</p>
        <label for="essai_utilisateur">Utilisateur</label>
        <input type="text" id="essai_utilisateur" name="essai_utilisateur" autocomplete="off" value="<?= $e($env['BD_UTILISATEUR'] ?? '') ?>">
        <label for="essai_mot_de_passe">Mot de passe</label>
        <input type="password" id="essai_mot_de_passe" name="essai_mot_de_passe" autocomplete="off">
        <p><button type="submit" name="action" value="essayer_compte" class="second">Essayer ce compte</button></p>
        <p><strong>Créer le compte sur ce MySQL</strong> : avec un compte d'administration valable sur le MySQL que voit ce serveur (par exemple celui d'un projet voisin qui marche), la page crée <code>BD_UTILISATEUR</code> en <code>caching_sha2_password</code> avec <code>BD_MOT_DE_PASSE</code>, la base <code>BD_NOM</code>, et tous les droits dessus. Rien à changer dans <code>.env</code> ensuite. Le compte d'administration n'est ni gardé ni affiché.</p>
        <label for="admin_utilisateur">Compte d'administration</label>
        <input type="text" id="admin_utilisateur" name="admin_utilisateur" autocomplete="off">
        <label for="admin_mot_de_passe">Son mot de passe</label>
        <input type="password" id="admin_mot_de_passe" name="admin_mot_de_passe" autocomplete="off">
        <p><button type="submit" name="action" value="creer_compte" class="second" onclick="return confirm('Créer le compte et la base du .env sur le MySQL de ce serveur ?');">Créer le compte et la base</button></p>
      <?php else: ?>
        <p><strong>1. Sauvegarder</strong> : télécharge un <code>.sql</code> de toute la base telle qu'elle est en ligne (<?= $nb_tables ?> tables). Rien n'est gardé sur le serveur. À faire avant toute <?= MODE === 'mise_a_jour' ? 'migration' : 'installation, même sur une base qu\'on croit vide' ?>.</p>
        <p><button type="submit" name="action" value="sauvegarder" class="second">Télécharger une sauvegarde de la base</button></p>
      <?php endif; ?>
      <?php if ($nb_tables !== null && MODE === 'mise_a_jour'): ?>
        <p><strong>2. Migrer</strong> : ce paquet est une <strong>mise à jour</strong>, la base en ligne est conservée et ce bouton n'existe pas ici. Se connecter à Pupitre : tant qu'une migration attend, il n'ouvre que l'écran « Base de données », qui sauvegarde puis migre. Revenir ensuite « Relancer les contrôles ».</p>
      <?php elseif ($nb_tables !== null): ?>
        <p><strong>2. Installer</strong> : joue <code><?= $e(BASE_SQL) ?></code> du paquet. <?= $nb_tables === 0 ? 'La base est vide : rien n\'est écrasé.' : '<span class="erreur">La base contient ' . $nb_tables . ' tables : elles seront SUPPRIMÉES et remplacées par l\'état du poste de travail (comptes compris, sans mot de passe).</span>' ?></p>
        <?php if ($nb_tables > 0): ?>
          <label class="case"><input type="checkbox" name="sauvegarde_faite" value="1"> J'ai téléchargé la sauvegarde et je l'ai rangée hors ligne.</label>
          <label class="case"><input type="checkbox" name="confirmer" value="remplacer"> Je veux remplacer les <?= $nb_tables ?> tables de la base en ligne par celles du paquet.</label>
        <?php endif; ?>
        <p><button type="submit" name="action" value="installer_base" class="<?= $nb_tables > 0 ? 'danger' : '' ?>" onclick="return confirm('<?= $nb_tables > 0 ? 'Remplacer la base en ligne par celle du paquet ?' : 'Installer la base ?' ?>');"><?= $nb_tables > 0 ? 'Remplacer la base' : 'Installer la base' ?></button></p>
      <?php endif; ?>
    </form>

    <?php if ($fant_restants): ?>
      <h2>Fichiers de l'ancien dépôt</h2>
      <form method="post" class="carte">
        <input type="hidden" name="cle" value="<?= $e($cle) ?>">
        <p>Encore en ligne, et plus dans le site : <?= $e(implode(' · ', array_keys($fant_restants))) ?>. Le bouton ne supprime que ces chemins-là.</p>
        <p><button type="submit" name="action" value="nettoyer" class="second">Supprimer les fichiers de l'ancien dépôt</button></p>
      </form>
    <?php endif; ?>

    <h2>Suite</h2>
    <form method="post" class="carte">
      <input type="hidden" name="cle" value="<?= $e($cle) ?>">
      <p>Relancer les contrôles après une correction, ou, quand tout est en ordre, <strong>effacer cet outillage</strong> : le bouton supprime <code>deploiement.php</code> et le dossier <code>deploy/</code> (manifeste et script de base), rien d'autre.</p>
      <p><button type="submit" name="action" value="verifier">Relancer les contrôles</button>
         <button type="submit" name="action" value="effacer" class="danger" onclick="return confirm('Effacer deploiement.php et deploy/ du serveur ?');">Effacer cet outillage</button></p>
    </form>
  <?php endif; ?>
</main>
</body>
</html>
