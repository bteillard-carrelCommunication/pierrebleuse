<?php
/**
 * Un visuel d'une action de communication, servi à Metricool par une adresse signée et bornée dans le temps
 * (03/12/2026, inclus/metricool_ecriture.php : media_adresse_publique()). Les visuels ne sont pas publics : ils sont
 * dans stockage/. Cette porte n'ouvre qu'un média à la fois, seulement s'il est joint à une action de communication,
 * seulement avec la signature que Pupitre a calculée, et seulement jusqu'à son échéance (sept jours).
 * Ni session, ni compte : la signature est la seule clé. Une adresse fausse ou périmée répond 404, sans rien dire.
 */

const PUPITRE_SANS_SESSION = true;
require __DIR__ . '/inclus/amorce.php';

header('X-Robots-Tag: noindex, nofollow');
$id = (int) ($_GET['id'] ?? 0);
$e = (int) ($_GET['e'] ?? 0);
$s = (string) ($_GET['s'] ?? '');
$refus = function (): void { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit("Introuvable.\n"); };
if ($id <= 0 || $e < time() || $e > time() + MEDIA_PUBLIC_DUREE + 3600 || !hash_equals(media_signature($id, $e), $s)) $refus();
$m = bd_ligne('SELECT * FROM medias WHERE id = ?', [$id]);
if (!$m || !in_array($m['type'], ['image', 'video'], true)) $refus();
if (!bd_valeur("SELECT 1 FROM medias_usages WHERE media_id = ? AND objet = 'communications' AND role = 'visuel' LIMIT 1", [$id])) $refus();
$f = media_fichier($m);
if ($f === '' || !is_file($f)) $refus();
$type = (string) ((new finfo(FILEINFO_MIME_TYPE))->file($f) ?: 'application/octet-stream');
if (!preg_match('#^(image|video)/#', $type)) $refus();
header_remove('Content-Security-Policy');
header('Content-Type: ' . $type);
header('Content-Length: ' . filesize($f));
header('Cache-Control: private, max-age=600');
header('Content-Disposition: inline; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', basename($f)) . '"');
while (ob_get_level() > 0) ob_end_clean();
readfile($f);
