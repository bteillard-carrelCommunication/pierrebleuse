# Documentation technique — site Pierre Bleuse et Pupitre

État décrit : **Pupitre 1.5**, 22 migrations, au **03/12/2026** (soir).

Cette documentation est faite pour confier la gestion, l'évolution et la maintenance du projet à un développeur qui ne le connaît pas.
Elle a été écrite à partir d'une lecture du code, fichier par fichier. Elle ne remplace pas les deux documents de référence du dépôt,
qui restent les plus détaillés sur chaque évolution : `LISEZ-MOI.md` (le site) et `pupitre/LISEZ-MOI.md` (Pupitre).

## Sommaire

| Fichier | Contenu |
|---|---|
| [01-vue-d-ensemble-technologies-versions.md](01-vue-d-ensemble-technologies-versions.md) | Ce que fait le système, architecture, arborescence, technologies employées, tableau des versions |
| [02-contrats-de-liaison.md](02-contrats-de-liaison.md) | Applications externes interconnectées (Anthropic, Mailjet, Metricool, IMAP, flux d'actualités, YouTube, cron, outils système), contrat entre le site et Pupitre, points d'entrée publics, variables d'environnement |
| [03-algorithmes.md](03-algorithmes.md) | Publication du site, tâches de fond, contrôle des parutions, règles de préparation, veille, import de l'agence, traductions, nuée, analyse des bandes-son, relais musique / vidéo |
| [04-regles-de-gestion.md](04-regles-de-gestion.md) | États, transitions, droits et règles chiffrées, domaine par domaine |
| [05-role-de-l-ia.md](05-role-de-l-ia.md) | Les neuf services d'IA, ce qui leur est envoyé, ce qu'ils rendent, les garde-fous, ce qu'une personne doit toujours valider |
| [06-exploitation-et-passation.md](06-exploitation-et-passation.md) | Installer un poste, tester, déployer, sauvegarder, surveiller, étendre ; conventions du code ; écarts connus et points de vigilance |

## Comment lire ces pages

- Les chemins sont relatifs à la racine du dépôt. Le site est à la racine, Pupitre dans `pupitre/`.
- Une référence s'écrit `fichier:fonction()`. Les numéros de ligne ne sont donnés que là où ils aident : ils bougent à chaque modification.
- « **Non trouvé dans le code** » signifie que le point a été cherché et n'existe pas. Ce n'est pas un oubli de la documentation.
- Les valeurs chiffrées (délais, plafonds, seuils) sont celles des constantes du code au 03/12/2026.
- Le code, les commentaires, les noms de tables et de fonctions sont **en français**. Les contenus se rédigent **en anglais** (langue de
  référence depuis la migration 011) ; le français est une traduction.

## Ce que cette documentation ne contient pas

- **Aucun secret** : ni clé, ni jeton, ni mot de passe, ni valeur du fichier `pupitre/.env`, ni nom de marque Metricool. Seuls les
  noms des variables sont donnés.
- Le mode d'emploi pour les utilisateurs : il est dans Pupitre, écran « Aide » (`pupitre/pages/aide/aide.php`).
- L'historique jour par jour des demandes : `docs/REPRISE-DU-TRAVAIL-2026-12-03.md`.

## Limites de ce relevé

- Tout vient d'une **lecture** du code. Rien n'a été exécuté pour l'établir, sauf les essais automatiques habituels du projet.
- Les parties sur les scripts du site (`js/main.js`, `js/sections.js`, `js/agenda.js`, `js/contenu.js`) et sur les contenus de Pupitre
  (agenda, annuaire, discographie, médias, langues) ont été relevées par des lectures déléguées, recoupées entre elles mais pas
  relues ligne à ligne une seconde fois. En cas de doute, le code fait foi.
- Les versions de Python et de ffmpeg du serveur de préproduction ne sont pas connues.

## Tenir cette documentation à jour

À chaque livraison : compléter le tableau des versions (chapitre 01), l'écran « Nouveautés » de Pupitre
(`pupitre/pages/aide/versions.php`) et la section « Évolutions du … » de `pupitre/LISEZ-MOI.md`. Une règle de gestion ou un contrat
qui change se corrige dans le chapitre concerné, dans le même commit que le code.
