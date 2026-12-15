<?php
/**
 * Ancienne adresse du site WordPress (« Upcoming concerts ») : redirection permanente vers l'agenda du site.
 * Un dossier et son index.php plutôt qu'une règle de réécriture : ce fichier ne peut gêner que sa propre adresse.
 * L'adresse d'arrivée est écrite en dur : le même dossier est servi aussi par l'adresse technique du serveur.
 */
header('Location: https://pierrebleuse.com/#agenda', true, 301);
header('Cache-Control: public, max-age=86400');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Pierre Bleuse, upcoming concerts</title>
<link rel="canonical" href="https://pierrebleuse.com/"></head>
<body><p><a href="https://pierrebleuse.com/#agenda">Upcoming concerts</a></p></body></html>
