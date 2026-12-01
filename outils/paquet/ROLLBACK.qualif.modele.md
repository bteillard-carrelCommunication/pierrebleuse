# Retour arrière — préproduction `{{DOSSIER_SERVEUR}}`

Ce paquet **remplace** une version déjà en ligne : celle du commit `{{REFERENCE}}` ({{REFERENCE_DATE}}, « {{REFERENCE_SUJET}} »),
identifiée sur le serveur par l'empreinte de ses fichiers publics (site en version `{{VERSION_EN_LIGNE}}`).

## Ce que ce dossier contient

| Quoi | Où |
|---|---|
| Les versions en ligne des **{{NB_MODIFIES_REF}} fichiers que le dépôt écrase** et des **{{NB_SUPPRIMES}} fichiers qu'il retire**, tirées de Git au commit `{{REFERENCE}}` | `A_REPOSER/` (même arborescence que le site) |
| La liste des **{{NB_NOUVEAUX}} fichiers nouveaux**, à supprimer pour revenir en arrière | `A_SUPPRIMER.txt` |
| La base d'avant le dépôt | **le `.sql` téléchargé à l'étape « Sauvegarder »** de `pupitre/deploiement.php`, rangé hors ligne. Il n'est pas ici : il contient les comptes |

Les fichiers identiques entre la version en ligne et le paquet ne sont pas repris : ils ne changent pas.

## AVANT le dépôt — à garder de côté

1. `pupitre/.env` du serveur (téléchargé par FTP) : il porte les identifiants de la base qui fonctionnent.
2. `pupitre/stockage/` du serveur (téléchargé par FTP) : médias, journaux, sauvegardes de l'ancienne version.
3. La sauvegarde de la base, par le bouton de `pupitre/deploiement.php` (étape 4 du LISEZ-MOI).

## Revenir en arrière

1. Déposer le contenu de `A_REPOSER/` dans `{{DOSSIER_SERVEUR}}`, en écrasant.
2. Supprimer les fichiers de `A_SUPPRIMER.txt` (chemins relatifs à `{{DOSSIER_SERVEUR}}`).
3. Restaurer la base : importer le `.sql` de la sauvegarde avec phpMyAdmin (MySQL 8), ou, si une ligne de commande
   existe, `php pupitre/sql/restaurer.php <fichier> --oui`. Sans sauvegarde, la base d'avant est perdue.
4. Remettre `pupitre/.env` et `pupitre/stockage/` s'ils ont été modifiés.

Valable **tant que la sauvegarde de la base existe**. Les contenus saisis dans le Pupitre du serveur après le dépôt
seraient perdus par la restauration : les exporter avant (Administration › Base de données › Sauvegarder).
