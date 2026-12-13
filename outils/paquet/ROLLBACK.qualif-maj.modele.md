# Retour arrière — préproduction `{{DOSSIER_SERVEUR}}` (mise à jour `{{PAQUET}}`)

Ce paquet **met à jour** une version déjà en ligne : {{REFERENCE_DESC}}

## Ce que ce dossier contient

| Quoi | Où |
|---|---|
| Les versions en ligne des **{{NB_MODIFIES_REF}} fichiers que le dépôt écrase** et des **{{NB_SUPPRIMES}} fichiers qu'il retire** | `A_REPOSER/` (même arborescence que le site) |
| La liste des **{{NB_NOUVEAUX}} fichiers nouveaux**, à supprimer pour revenir en arrière | `A_SUPPRIMER.txt` |
| La base d'avant la migration | **le `.sql` téléchargé à l'étape 4** du LISEZ-MOI (hors ligne : il contient les comptes), ou la sauvegarde que Pupitre a faite dans `pupitre/stockage/sauvegardes/` avant de migrer |

D'où viennent les copies de `A_REPOSER/` :

- **fichiers publics du site** (pages, `css/`, `js/`, `data/`) : **lus sur le serveur le {{DATE}}** (relevé HTTP) — ce sont exactement
  les versions en ligne, publications faites depuis le Pupitre en ligne comprises ;
- **fichiers de Pupitre** (`pupitre/`) : tirés du paquet de référence (`A_DEPOSER/` de `{{REFERENCE}}`), puisqu'un fichier PHP ne se lit
  pas depuis le web. Si un fichier de Pupitre a été redéposé à la main depuis ce paquet, sa copie ici est celle du paquet, pas celle du
  serveur : voir les notes ci-dessous.

{{ROLLBACK_NOTES}}

Les fichiers identiques entre la version en ligne et le paquet ne sont pas repris : ils ne changent pas.

## AVANT le dépôt — à garder de côté

1. `pupitre/.env` du serveur (téléchargé par FTP).
2. `pupitre/stockage/` du serveur (téléchargé par FTP) : médias, journaux, sauvegardes, dépôts.
3. La sauvegarde de la base, par le bouton de `pupitre/deploiement.php` (étape 4 du LISEZ-MOI).

## Revenir en arrière

1. Déposer le contenu de `A_REPOSER/` dans `{{DOSSIER_SERVEUR}}`, en écrasant.
2. Supprimer les fichiers de `A_SUPPRIMER.txt` (chemins relatifs à `{{DOSSIER_SERVEUR}}`).
3. **Republier depuis Pupitre** (Site internet › Publication) : les fichiers publiés (`data/`, zones des pages, `css/reglages.css`)
   se régénèrent depuis la base en ligne, avec une nouvelle version.
4. La base peut rester migrée : l'ancienne version de Pupitre ignore les colonnes qu'elle ne connaît pas ({{MIGRATIONS_A_JOUER}}
   ajoutent `representations.masquee` et `lettre_inscrits.mailjet_liste`, et deux réglages). Trois réserves :
   - la migration 026 a **changé des statuts** : des concerts dits « publiés » qui ne montraient rien sont redevenus « à valider »,
     des dates sont revenues à « connue ». L'ancienne version les lit telles quelles et **le site reste le même** (une date masquée
     y est une date « connue », qui ne sort pas) ; mais elle remontre ses statuts date par date. Pour retrouver exactement les
     statuts d'avant : **défaire la 026 avant de reposer les fichiers** (Administration › Base de données, dans la version 1.9),
     ou importer la sauvegarde ;
   - **si le mode test des mails était actif**, l'ancienne version ne le connaît pas : elle envoie sans « [test] » et inscrit les
     adresses du site dans la liste des abonnés. Les adresses entrées dans la liste de test pendant l'essai y restent ;
   - les textes de mails saisis (Administration › Mails) restent en base, ignorés : l'ancienne version reprend ses libellés.

   Pour ramener la base en arrière : importer la sauvegarde de l'étape 4 (phpMyAdmin, MySQL 8). Les inscriptions à la lettre, les
   textes de mails et les contenus saisis entre-temps seraient perdus.
5. Remettre `pupitre/.env` s'il a été modifié (`GA_PROPRIETE` et `GA_CLE` en plus ne gênent pas l'ancienne version).

Valable tant que `A_REPOSER/` et, pour la base, la sauvegarde existent.
