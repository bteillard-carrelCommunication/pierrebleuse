# Réponses, préconisations et décisions en attente — 03/12/2026

Ce document garde les réponses données pendant la séance du 03/12/2026 (Pupitre 1.5), pour qu'elles ne restent pas dans une
conversation. Il complète `docs/technique/` (comment c'est fait) et `docs/REPRISE-DU-TRAVAIL-2026-12-03.md` (où on en est).

- [1. Ce qui a été livré en 1.5](#1-ce-qui-a-été-livré-en-15)
- [2. Les limites à connaître](#2-les-limites-à-connaître)
- [3. Les adresses des tâches de fond](#3-les-adresses-des-tâches-de-fond)
- [4. Blocage des connexions : question à l'infogéreur](#4-blocage-des-connexions--question-à-linfogéreur)
- [5. Préconisation de purge (en attente de décision)](#5-préconisation-de-purge-en-attente-de-décision)
- [6. Les règles de contenu d'une mise en page de lettre](#6-les-règles-de-contenu-dune-mise-en-page-de-lettre)
- [7. Zones dynamiques de la lettre : proposition (en attente de décision)](#7-zones-dynamiques-de-la-lettre--proposition-en-attente-de-décision)
- [8. Presse : « à la une », « page d'accueil », « rang »](#8-presse--à-la-une--page-daccueil--rang)
- [9. Ce qui revient à l'utilisateur](#9-ce-qui-revient-à-lutilisateur)

---

## 1. Ce qui a été livré en 1.5

| Demande | Résultat | Où |
|---|---|---|
| Empreinte de mot de passe au journal | Le journal ne garde plus aucune empreinte ni jeton ; les lignes existantes sont nettoyées par la migration 021 | `inclus/journal.php` |
| Journal dans l'export versionné | Le journal et les appels à l'IA n'en font plus partie | `sql/mise-a-jour.php` |
| Suivi de la consommation de l'IA, pour les administrateurs | Administration › Consommation de l'IA (pilotes) : appels, jetons, recherches par service et modèle, coût **estimé** d'après les tarifs saisis, budget mensuel, export | `pages/reglages/ia.php` |
| Metricool en écriture | Sur une action Instagram, Facebook ou LinkedIn : « Programmer dans Metricool », « Envoyer en brouillon », « Retirer ». **Arrêté par défaut** | `inclus/metricool_ecriture.php` |
| Statistiques des comptes | Pilotage › Comptes sociaux : abonnés, impressions, interactions, J'aime, de 30 jours à 12 mois | `pages/communication/comptes_sociaux.php` |
| Statistiques des publications | Carte « Résultats » sur la fiche de chaque publication | `pages/communication/action.php` |
| Mailjet en écriture | Sur une lettre : essai, programmation, envoi, annulation, vers une liste de contacts. **Arrêté par défaut** | `inclus/mailjet_campagne.php` |
| Musique à l'ouverture | « Click to start » au milieu de l'écran quand le navigateur refuse le son | `js/main.js`, `css/site.css` |
| Vidéos et volume | Musique et vidéos partent à 40 % | `js/main.js` |
| Citations sur mobile | Visibles, en bas de l'ouverture | `css/site.css` |
| Listes de la carte sur mobile | Empilées : Europe, Asie, Amériques | `css/site.css` |
| Mailing programmé vers l'équipe | Pilotage › Point de l'équipe : dates des trois prochains mois, publications de la semaine, points de vigilance | `inclus/point_equipe.php` |
| Ton d'un article | Positif, neutre, négatif à l'égard de l'artiste ; à la main ou par l'IA ; un par un ou par sélection ; veille et presse | `inclus/ton.php` |
| Dupliquer un concert | Bouton « Dupliquer » : copie dépubliée, dates « connues » | `inclus/agenda.php` |
| Liste des concerts | Les prochains d'abord, puis les passés des trois derniers mois, puis « Voir tous les concerts » | `pages/agenda/liste.php` |
| Règles de contenu des lettres | Une règle de plus, `si-vide` ; toutes les règles sont dans le mode d'emploi | `inclus/modeles_lettre.php` |
| Documentation technique | `docs/technique/`, sept chapitres | — |

Essais du 03/12/2026 sur la copie de répétition, sans échec : recette 205, interface 52, nouveautés 252, parcours 126, sources et
lettre 45, contrôle des parutions 104, écriture Metricool 28, envoi Mailjet 23, pages légales 33, site 190.

## 2. Les limites à connaître

- **La musique ne peut pas être forcée.** Aucun navigateur ne laisse lancer un son sans un geste du visiteur. Quand la lecture
  automatique est refusée, « Click to start » tient le milieu de l'écran. Les vidéos démarrent seules, **muettes** tant que le
  visiteur n'a pas cliqué ; l'invitation réapparaît devant une vidéo sonore, et le premier clic rend le son.
- **Metricool en écriture n'a été éprouvé que contre un faux Metricool.** À essayer sur la marque de test : Réglages › Metricool,
  mode « comptes de test », écriture « permise vers les comptes de test seulement ». Les visuels ne partent que depuis le Pupitre en
  ligne (Metricool doit pouvoir les lire). YouTube reste à programmer dans Metricool.
- **Mailjet en écriture n'a été éprouvé que contre un faux Mailjet.** À essayer sur une liste de test créée dans Mailjet avec les
  adresses de l'équipe. Le champ « expéditeur » du brouillon est rempli du nom de l'expéditeur ; la documentation de Mailjet est
  ambiguë sur ce champ : si Mailjet le refuse, son message s'affichera tel quel.
- **Les mesures des comptes** : la forme exacte des réponses de Metricool n'est pas documentée ; la lecture est tolérante, à
  vérifier au premier « Relever maintenant ». YouTube n'est pas relevé.
- **Le coût de l'IA est une estimation** : Pupitre compte les jetons et applique les tarifs que vous saisissez. La facture du
  fournisseur fait foi. Aucun appel n'est bloqué par le budget : le seul plafond réel se règle sur la console du fournisseur.
- **Le point de l'équipe dépend des tâches de fond** : sans tour le jour dit, il ne part pas (pas de rattrapage le lendemain).

## 3. Les adresses des tâches de fond

Une seule adresse, à appeler **toutes les cinq minutes** par un service externe (cron-job.org, EasyCron…) :

```
https://production.carrel-communication.com/pierrebleuse/pupitre/cron.php?cle=LA_CLE
```

- `LA_CLE` est la valeur de `CRON_CLE` du fichier `pupitre/.env` **du serveur** (16 caractères au moins). Elle n'est écrite nulle
  part ailleurs. Elle peut aussi passer en en-tête `Authorization: Bearer LA_CLE`.
- `&nuit=1` force les travaux de nuit (facultatif : le tour les fait une fois par jour).
- Méthode GET, délai d'attente de 60 secondes au moins.
- Réponses : du texte avec « fin du tour » en dernière ligne ; **403** si la clé est fausse ; **404** si `CRON_CLE` n'est pas réglée.
- Vérifier : Pupitre › Administration › Réglages › « Ce poste », ligne « dernier tour ».

## 4. Blocage des connexions : question à l'infogéreur

**Le constat.** Pupitre bloque une connexion quinze minutes après cinq échecs de mot de passe, comptés par adresse e-mail **ou par
adresse IP**. L'IP est lue dans `REMOTE_ADDR`. Derrière nginx, si cette valeur est celle du frontal, tous les visiteurs partagent la
même IP : cinq erreurs de n'importe qui bloqueraient tout le monde. À vérifier sur le serveur.

**Le mail à envoyer :**

> **Objet : production.carrel-communication.com — l'adresse IP du visiteur parvient-elle à PHP ?**
>
> Bonjour,
>
> L'application hébergée dans `/pierrebleuse/pupitre/` bloque une connexion pendant quinze minutes après cinq échecs de mot de
> passe. Elle compte ces échecs par adresse e-mail **ou par adresse IP**, et lit l'IP dans `REMOTE_ADDR`.
>
> Or Apache est derrière nginx. Si `REMOTE_ADDR` vaut l'adresse de nginx et non celle du visiteur, tous les visiteurs partagent la
> même IP : cinq erreurs de n'importe qui bloqueraient alors tout le monde.
>
> Pouvez-vous me confirmer trois points ?
>
> 1. Quelle valeur PHP reçoit-il dans `REMOTE_ADDR` pour une requête venue d'Internet : l'adresse du visiteur, ou celle du frontal ?
> 2. nginx transmet-il `X-Forwarded-For` et `X-Real-IP` ? Écrase-t-il la valeur envoyée par le client, ou la complète-t-il ?
> 3. Apache peut-il rétablir l'adresse réelle avec `mod_remoteip` (`RemoteIPHeader X-Forwarded-For` et `RemoteIPInternalProxy`
>    limité à l'adresse de nginx) ?
>
> La troisième solution a ma préférence : elle corrige l'adresse pour toute l'application et pour les journaux d'Apache, sans que
> le code ait à faire confiance à un en-tête. Si elle n'est pas possible, dites-moi quel en-tête est fiable et je l'utiliserai
> côté application.
>
> Merci d'avance.

**Selon la réponse** : avec `mod_remoteip`, rien à changer dans Pupitre. Sinon, lire l'en-tête fiable dans `adresse_ip()`
(`pupitre/inclus/connexion.php`), comme le fait déjà l'inscription à la lettre (`inscription_ip()`, `inclus/lettre.php`).

## 5. Préconisation de purge (en attente de décision)

Aujourd'hui rien n'est purgé, sauf les tentatives de connexion (30 jours), les liens de connexion expirés et les lectures
d'articles (2 jours). Préconisation : une purge automatique chaque nuit, avec ces durées, et un écran qui montre ce qui sera
effacé avant de l'effacer.

| Quoi | Garder | Pourquoi |
|---|---|---|
| Sauvegardes de la base | les 10 dernières, plus une par mois sur 12 mois | elles contiennent les comptes ; c'est ce qui grossit le plus vite |
| Copies avant publication | les 20 dernières publications | le retour arrière ne défait que la dernière |
| Journal | 24 mois | la trace de qui a fait quoi |
| Appels à l'IA | 24 mois | comparer la consommation d'une année sur l'autre |
| Tâches terminées | 90 jours | sans usage après |
| Mails envoyés et retours | 12 mois | ils portent des adresses |
| Adresse IP d'un déposant d'images ou d'un valideur d'aperçu | 12 mois, puis effacée (la ligne reste) | donnée personnelle sans usage durable |
| Fichiers de journal | 6 mois | diagnostic seulement |
| Inscrits à la lettre désinscrits | 3 ans, puis suppression | durée d'usage pour prouver la désinscription |

**Décision attendue** : valider ou corriger ces durées. Rien n'est codé tant que ce n'est pas validé.

## 6. Les règles de contenu d'une mise en page de lettre

Elles s'écrivent dans le HTML de la mise en page (Communication › Modèles de lettre). À l'enregistrement, Pupitre liste les zones
qu'il a reconnues. Le mode d'emploi de Pupitre porte le même tableau (« Écrire les règles de contenu d'une lettre »).

| Marque | Effet |
|---|---|
| `<!-- si:grandes_dates -->` … `<!-- /si -->` | le passage n'existe que si la zone a du contenu (un titre de rubrique seulement si la rubrique n'est pas vide) |
| `<!-- si-vide:concerts -->` … `<!-- /si-vide -->` | l'inverse : le passage n'existe que si la zone est vide (« Pas de concert ce mois-ci ») |
| `<!-- zone:concerts -->` … `{{item.titre}}` … `<!-- /zone -->` | vous écrivez un élément, Pupitre le répète pour chaque concert, article ou publication |
| `<!-- si-item:billetterie -->` … `<!-- /si-item -->` | dans un élément : le passage n'existe que si ce champ a une valeur |
| `{{zone:edito}}` | une zone dans le rendu par défaut de Pupitre |
| `{{objet}}`, `{{mois}}`, `{{annee}}`, `{{artiste}}`, `{{lien_site}}`, `{{date_envoi}}` | une valeur simple |

- **Zones que Pupitre remplit** : `concerts` (ceux du mois, cochés sur la lettre), `grandes_dates` (concerts « à la une » des douze
  mois), `a_venir` (après le mois de la lettre), `presse`, `publications`, `edito`.
- **Vos propres zones** : tout autre nom (`{{zone:mot_du_chef}}`) devient une zone **de texte libre**, saisie sur la fiche de la
  lettre. `si:` et `si-vide:` valent aussi pour elle.
- **Champs d'un concert** : `date`, `date_longue`, `heure`, `titre`, `orchestre`, `salle`, `ville`, `pays`, `lieu`, `programme`,
  `solistes`, `lien`, `billetterie`, `description`. **D'un article** : `media`, `titre`, `date`, `auteur`, `extrait`, `lien`.
  **D'une publication** : `reseau`, `titre`, `texte`, `date`, `lien`.
- **Ce que les règles ne font pas** : comparer une valeur (« si la ville est Paris »), compter, s'imbriquer dans une règle de même
  marque.
- **Marques de Mailjet** (`[[UNSUB_LINK_EN]]`, `{{var:prenom}}`) : laissées telles quelles. Le lien de désinscription est exigé
  pour un envoi à une liste depuis Pupitre.

## 7. Zones dynamiques de la lettre : proposition (en attente de décision)

**La question** : peut-on créer ses propres zones dynamiques, par exemple « les concerts des 100 prochains jours », leur donner un
nom et les ajouter dans un modèle ?

**La réponse** : pas aujourd'hui. Les zones que l'on crée soi-même sont des zones de texte libre. Les listes dynamiques sont six
zones fixes, écrites dans le code (`ZONES_CONNUES`, `inclus/modeles_lettre.php`).

**La proposition** : un écran Communication › Modèles de lettre › **Zones dynamiques**. On y crée une zone, on lui donne un nom, et
ce nom s'emploie dans n'importe quel modèle comme les zones existantes.

| Champ | Exemple |
|---|---|
| Nom | `concerts_100_jours` |
| Libellé | Concerts des 100 prochains jours |
| Source | Concerts |
| Période | les 100 jours qui suivent la date d'envoi de la lettre |
| Filtres | annoncés seulement |
| Tri et nombre | par date, 12 au plus |

```html
<!-- si:concerts_100_jours -->
  <h2>In the next 100 days</h2>
  <!-- zone:concerts_100_jours -->
    <p>{{item.date}} · {{item.titre}} · {{item.lieu}}</p>
  <!-- /zone -->
<!-- /si -->
```

| Source | Critères proposés |
|---|---|
| Concerts | période (N prochains jours, mois de la lettre, de J+a à J+b), « à la une » seulement, pays ou ville, orchestre, nombre maximum |
| Presse | N derniers jours, type d'article, ton (positif, par exemple), « à la une », nombre maximum |
| Publications des réseaux | réseau, N derniers jours, nombre maximum |

Règles proposées :

- **Date de référence** : la date d'envoi prévue de la lettre, pas le jour où on la compose.
- **Rien de confidentiel** : une zone de concerts ne prend que les dates annoncées ou publiées, jamais « connue » ni « sous embargo ».
- **On garde la main** : sur la fiche de la lettre, la zone liste ses éléments avec des cases à décocher, comme les zones actuelles.
- **Aperçu immédiat** : l'écran de la zone montre ce qu'elle contiendrait aujourd'hui.
- **Noms protégés** : une zone ne reprend pas le nom d'une zone existante ; supprimer une zone employée par un modèle prévient d'abord.
- Les règles `si:`, `si-vide:` et `si-item:` s'y appliquent sans changement, avec les mêmes champs.

**Variante plus légère**, sans écran : écrire les critères dans la marque, par exemple `<!-- zone:concerts jours=100 max=12 -->`.
Plus rapide à faire, mais la zone n'a pas de nom et tout changement oblige à modifier le HTML. **Recommandation : l'écran.**

**Ce que cela demande** : une migration (une table des zones), l'écran, le branchement dans le moteur des lettres
(`lettre_donnees()`, `lettre_analyser()`), les essais. Du même ordre que le point de l'équipe.

**Décision attendue** : coder l'écran, avec les trois sources (concerts, presse, publications) ? Rien n'est codé.

## 8. Presse : « à la une », « page d'accueil », « rang »

- **« À la une »** : la citation principale de l'article tourne dans l'**ouverture** du site.
- **« Sélectionné pour la page d'accueil »** : l'article a une vignette dans la **section Presse** de l'accueil.
- **« Rang sur l'accueil »** : seulement l'ordre de ces vignettes, du plus petit au plus grand ; il ne compte que si la case
  précédente est cochée.
- **« Publié »** commande tout : un article dépublié ne paraît nulle part.
- La phrase de l'artiste a sa propre case (Blocs › Ouverture) : décochée, elle ne paraît pas, quel que soit le texte saisi.

## 9. Ce qui revient à l'utilisateur

1. Déposer le paquet de préproduction de la version 1.5, passer les migrations 021 et 022, publier, effacer l'outillage.
2. Saisir les destinataires du point de l'équipe, puis cocher l'envoi hebdomadaire.
3. Essayer Metricool en écriture sur la marque de test.
4. Créer une liste de test dans Mailjet, puis essayer l'envoi d'une lettre (essai, puis liste de test).
5. Saisir les tarifs de l'IA pour avoir un coût estimé.
6. Envoyer le mail à l'infogéreur (§ 4) et transmettre sa réponse.
7. Décider de la purge (§ 5) et des zones dynamiques (§ 7).
8. Mettre en place le service qui appelle l'adresse des tâches de fond (§ 3) s'il ne l'est pas : le point de l'équipe, le contrôle
   des parutions et la veille en dépendent.
