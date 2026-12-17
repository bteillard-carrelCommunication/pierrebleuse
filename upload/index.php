<?php
/**
 * Porte publique des zones de dépôt (Pupitre 1.12, 17/12/2026) : https://pierrebleuse.com/upload/?z=<jeton>.
 * La page est faite par Pupitre (pupitre/inclus/depot.php, depot_porte_servir()) : ce fichier ne fait que l'ouvrir.
 * Sans session ni cookie ; jamais indexée (en-tête X-Robots-Tag et balise robots). Ne pas déplacer : le chemin
 * ../pupitre/ suppose ce dossier à la racine du site, à côté de pupitre/.
 */

const PUPITRE_SANS_SESSION = true;
require __DIR__ . '/../pupitre/inclus/amorce.php';
depot_porte_servir();
