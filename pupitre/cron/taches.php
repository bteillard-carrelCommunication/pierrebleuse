<?php
/**
 * Tâches de fond de Pupitre. En ligne de commande seulement.
 *
 *     php pupitre/cron/taches.php            exécute les tâches en attente, les travaux réguliers (aperçus expirés,
 *                                            invitations à déposer des images (J-2), règles de préparation de la
 *                                            communication), puis les travaux de nuit
 *                                            s'ils n'ont pas encore tourné aujourd'hui
 *     php pupitre/cron/taches.php --nuit     force les travaux de nuit (alertes recalculées)
 *
 * Cron, toutes les cinq minutes (minutes 0, 5, 10… de chaque heure) :
 *     0-59/5 * * * * /chemin/vers/php /chemin/vers/pupitre/cron/taches.php >/dev/null 2>&1
 *
 * Sur le poste local, le bouton « Lancer maintenant » du tableau de bord démarre ce script.
 * Sur un serveur sans cron, la même chose s'appelle par le web : pupitre/cron.php?cle=… (clé CRON_CLE du .env).
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Ligne de commande seulement.'); }

require __DIR__ . '/../inclus/amorce.php';
set_time_limit(0);

foreach (cron_tour(in_array('--nuit', $argv, true)) as $ligne) echo $ligne, "\n";
