<?php
/**
 * Ancienne adresse des zones de dépôt (pupitre/depot.php?z=…, jusqu'à la 1.11). Hors service depuis la 1.12
 * (17/12/2026) : les zones se déposent sur le domaine public du site (upload/?z=…, inclus/depot.php), et Pupitre reste
 * privé à son adresse technique. Ce fichier ne reçoit plus rien : il répond 410 (« parti »), sans formulaire et sans
 * dire où est la nouvelle adresse, et invite à reprendre le dernier mail ou à écrire.
 */

const PUPITRE_SANS_SESSION = true;
require __DIR__ . '/inclus/amorce.php';

$d = depot_par_jeton(recu('z'));
$langue = in_array(recu('lang'), ['fr', 'en'], true) ? recu('lang') : ($d && isset(DEPOT_TEXTES[$d['concert']['contact_com_langue']]) ? $d['concert']['contact_com_langue'] : 'en');
$t = DEPOT_TEXTES[$langue];
http_response_code(410);
echo page_publique_tete($t['titre'], true, $langue);
?>
  <h1 class="porte__titre"><?= e($t['ancienne']) ?></h1>
  <p><?= e(sprintf($t['ancienne_detail'], DEPOT_ADRESSE_GROS)) ?></p>
<?php
echo page_publique_pied();
