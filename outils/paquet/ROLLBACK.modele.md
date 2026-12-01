# Retour arrière — première installation de Pierre Bleuse

Ce paquet est une **première installation** : il n'écrase aucune version précédente de Pierre Bleuse, donc il n'y a
pas de « versions écrasées » à ranger ici. Le retour arrière consiste à **retirer ce que le paquet a déposé** et à
**ne jamais avoir touché à l'ancien site**.

## AVANT le dépôt — sauvegardes obligatoires

À faire une fois, même si le paquet est déposé « à côté » de l'ancien site :

1. **Copie FTP complète** de ce qui est en ligne aujourd'hui sur l'hébergement de `www.pierrebleuse.com` : à la
   racine, `wp-config.php`, `.htaccess`, `wp-content/` (surtout `wp-content/uploads/`, où se trouvent les
   biographies et photos téléchargeables liées depuis d'autres sites) et le reste de WordPress.
   Ne jamais la poser dans `A_DEPOSER/`.
2. **Export de la base de WordPress** (Manager de l'hébergeur › Bases de données › Exporter) : même si on n'y touche
   pas, c'est la seule copie du contenu de l'ancien site.
3. **Noter les réglages d'hébergement** qu'on s'apprête à modifier (version de PHP, dossier racine du domaine,
   tâches planifiées) pour pouvoir les remettre.

## Retirer ce que le paquet a déposé

| Quoi | Comment |
|---|---|
| Les fichiers | supprimer le dossier de destination s'il était neuf ; sinon supprimer les fichiers listés dans `A_SUPPRIMER.txt` (liste exacte, chemins relatifs au dossier de destination). Ne rien supprimer d'autre |
| La base de Pupitre | supprimer la base créée pour Pupitre (Manager › Bases de données), ou, si elle partageait la base d'un autre site, supprimer ses 61 tables (voir `BASE/`). **Ne jamais** toucher aux tables `wp_…` de WordPress |
| Le fichier `.env` | il se trouve dans `pupitre/` : parti avec le dossier |
| Le cron | supprimer la tâche planifiée créée à l'étape « Cron » |
| Les réglages d'hébergement | remettre ceux notés avant le dépôt (version de PHP, dossier racine du domaine) |

## Jusqu'où le retour arrière reste valable

- **Tant que le site n'est pas ouvert au public** (l'ancien WordPress répond toujours à `www.pierrebleuse.com`) : à tout
  moment, sans perte, puisque le nouveau site n'a servi à personne.
- **Après la bascule de l'adresse publique** (LISEZ-MOI, § 7) : remettre le dossier racine du domaine sur l'ancien
  dossier (ou restaurer la copie FTP de l'étape 1). Les contenus saisis entre-temps dans Pupitre restent dans sa base
  et ne se perdent pas ; seuls les visiteurs retrouvent l'ancien site.
- **La base de Pupitre n'a pas de retour arrière propre** une fois qu'on y a travaillé : avant toute manipulation
  risquée, faire une sauvegarde depuis Pupitre (Administration › Base de données › « Sauvegarder la base maintenant »)
  et copier `pupitre/stockage/` par FTP.
