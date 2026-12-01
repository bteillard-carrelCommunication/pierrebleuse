<?php
/**
 * Tâches de fond par adresse web, pour un serveur sans cron : un service externe d'appel d'adresses (cron-job.org,
 * EasyCron…) ou une personne appelle cette adresse toutes les cinq minutes, avec la clé CRON_CLE du fichier .env :
 *
 *     https://…/pupitre/cron.php?cle=LA_CLE            un tour complet (ce que fait php pupitre/cron/taches.php)
 *     https://…/pupitre/cron.php?cle=LA_CLE&nuit=1     force les travaux de nuit (alertes recalculées)
 *
 * La clé se donne en paramètre d'adresse, en champ POST ou en en-tête « Authorization: Bearer … ». Sans CRON_CLE
 * dans .env (16 caractères au moins), l'adresse est fermée : 404. Une clé fausse attend une seconde et répond 403,
 * sans rien dire de plus. La réponse est du texte, une ligne par chose faite, que le journal du service garde.
 * Rien ici ne demande de session ni de compte : la clé est la seule porte, et elle n'ouvre que ce tour.
 */

const PUPITRE_SANS_SESSION = true;   // pas de session ici : la clé est la seule porte
require __DIR__ . '/inclus/amorce.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$attendue = env('CRON_CLE');
if (strlen($attendue) < 16) {
    http_response_code(404);
    exit("Adresse fermée : CRON_CLE n'est pas réglée (16 caractères au moins) dans pupitre/.env.\n");
}
$recue = (string) ($_POST['cle'] ?? $_GET['cle'] ?? '');
if ($recue === '' && preg_match('/^Bearer\s+(\S+)$/i', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), $m)) $recue = $m[1];
if ($recue === '' || !hash_equals($attendue, $recue)) {
    usleep(1000000);
    http_response_code(403);
    exit("Clé refusée.\n");
}

ignore_user_abort(true);      // le service qui appelle peut raccrocher avant la fin : le tour va jusqu'au bout
@set_time_limit(600);
foreach (cron_tour(!empty($_GET['nuit']) || !empty($_POST['nuit'])) as $ligne) echo $ligne, "\n";
echo date('H:i:s'), " fin du tour\n";
