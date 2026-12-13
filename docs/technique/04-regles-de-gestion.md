# 04 — Règles de gestion

États, transitions, droits et valeurs chiffrées, domaine par domaine. Les valeurs entre accents graves sont celles stockées en base.

- [A. Rôles et droits](#a-rôles-et-droits)
- [B. Comptes, connexion, session](#b-comptes-connexion-session)
- [C. Agenda](#c-agenda)
- [D. Revue de presse](#d-revue-de-presse)
- [E. Médias et blocs visuels](#e-médias-et-blocs-visuels)
- [F. Textes, blocs, pages légales, réglages](#f-textes-blocs-pages-légales-réglages)
- [G. Langues](#g-langues)
- [H. Actions de communication](#h-actions-de-communication)
- [I. Lettre d'information](#i-lettre-dinformation)
- [J. Veille](#j-veille)
- [K. Comptes de réseaux des parties prenantes](#k-comptes-de-réseaux-des-parties-prenantes)
- [L. Aperçus et validations](#l-aperçus-et-validations)
- [M. Zones de dépôt](#m-zones-de-dépôt)
- [N. Alertes et notifications](#n-alertes-et-notifications)
- [O. Journal](#o-journal)

---

## A. Rôles et droits

Tout est dans `pupitre/inclus/droits.php`, « et nulle part ailleurs ». Quatre rôles : `pilote`, `editeur`, `agent` (version 1.7,
07/12/2026), `artiste`.

| Droit | Pilote | Éditeur | Agent | Artiste | Couvre |
|---|---|---|---|---|---|
| `bord` | oui | oui | — | — | tableau de bord, alertes, notifications |
| `agent` | — | — | oui | — | tableau de bord de l'agent (`pages/agent.php`) |
| `aide` | oui | oui | oui | — | mode d'emploi, nouveautés, recherche |
| `agenda` | oui | oui | oui | — | concerts, fiches, publication des concerts, périodes d'activité |
| `annuaire` | oui | oui | oui | — | annuaire |
| `depots` | oui | oui | oui | — | espaces médias (vue, génération), fichiers déposés |
| `contenus`, `medias`, `import`, `communication`, `journal` | oui | oui | — | — | les écrans de même nom (presse, discographie, langues et pages légales relèvent de `contenus` ; veille et courrier de `communication`) |
| `site.voir` | oui | oui | — | — | écran « Le site », aperçus |
| **`site.publier`** | oui | — | — | — | publier, revenir à la publication précédente, créer un aperçu |
| **`reglages`** | oui | — | — | — | réglages, apparence, base de données, règles de communication, marques Metricool, ajout d'une langue |
| **`comptes`** | oui | — | — | — | comptes |
| `artiste.vue` | oui | oui | — | oui | vue de l'artiste |
| `artiste.note` | — | — | — | oui | note de l'artiste sur un concert |

- La page demandée est contrôlée dans `pupitre/index.php` (constante `PAGES` : page → fichier, droit) avant d'être chargée. Refus : 403.
- Un artiste arrive sur sa vue, un agent sur son tableau de bord (`page=agent`), les autres sur le tableau de bord.
- Le menu de l'agent est une constante à part (`NAVIGATION_AGENT`, `navigation_sections()` dans `inclus/navigation.php`) : Tableau
  de bord, Concerts (concerts, périodes d'activité), Espaces médias, Annuaire. Sur les écrans qu'il partage avec l'éditeur
  (liste et fiche des concerts, fichiers déposés), ce qui relève de l'IA, de la communication ou de la médiathèque est gardé par
  `peut('contenus')`, `peut('communication')`, `peut('medias')` : la restriction est côté serveur, pas seulement dans le menu.
- Pilote, éditeur et agent se connectent par mot de passe (`role_par_mot_de_passe()`) ; l'artiste par lien à usage unique.
- Tant qu'une migration attend, seul l'écran « Base de données » répond : le pilote y est redirigé, les autres reçoivent un 503.
- **Ajouter un écran** : une ligne dans `PAGES`. **Ajouter un droit** : une ligne dans `DROITS`.

---

## B. Comptes, connexion, session

| Règle | Valeur | Où |
|---|---|---|
| Création d'un compte | sans mot de passe : un lien est envoyé par mail | `pages/reglages/comptes.php` |
| Lien de connexion | valable **15 minutes**, usage unique, consommé à l'envoi du formulaire (pas à l'ouverture de la page) ; seule son empreinte est en base | `inclus/connexion.php` |
| Liens envoyés | **3 au plus** par quart d'heure et par compte | idem |
| Artiste | entre **toujours par lien**, n'a pas de mot de passe | idem |
| Mot de passe | **12 caractères au moins** ; aucune autre règle (ni complexité, ni expiration) ; `password_hash` | `pupitre/connexion.php` |
| Tentatives | blocage d'un quart d'heure après **5 échecs** en 15 minutes, par adresse **ou** par IP | `inclus/connexion.php` |
| Session | cookie `pupitre`, `httponly`, `SameSite=Lax`, `Secure` en https ; fermée après **2 heures** d'inactivité | idem |
| Compte désactivé | perd l'accès à la requête suivante (le compte est relu à chaque requête) | idem |
| Dernier pilote | ne peut être ni désactivé ni rétrogradé | `comptes.php` |
| Discrétion | la demande d'un lien répond toujours la même phrase, que l'adresse soit connue ou non | `pupitre/connexion.php` |

Non prévus dans le code : supprimer un compte, modifier son nom ou son adresse, « rester connecté », durée absolue de session.
Les connexions ne sont pas écrites au journal (seules `comptes.derniere_connexion` et `tentatives_connexion` en gardent trace).

---

## C. Agenda

Un **concert** (`concerts`) est une production ; ses **représentations** (`representations`) sont ses dates. **Le statut est porté
par chaque date**, pas par le concert.

### C.1 Statuts d'une représentation

| Statut | Libellé | Sur le site |
|---|---|---|
| `connue` (défaut) | Connue | non |
| `embargo` | Sous embargo | non ; alerte à l'échéance |
| `annoncee` | Annoncée | oui, à la prochaine publication |
| `publiee` | Publiée | oui |
| `annulee` | Annulée ou reportée | retirée à la prochaine publication |

Une date ne sort que si son statut est `annoncee` ou `publiee` **et** si son concert est publié (`concerts.publication = 'publie'`, `concerts.publie = 1` en miroir ; voir C.4).

### C.2 Transitions

| Depuis | Vers (à la main) |
|---|---|
| connue | embargo, annoncée, annulée |
| embargo | connue, annoncée, annulée |
| annoncée | connue, embargo, annulée |
| publiée | connue, annulée |
| annulée | connue, embargo, annoncée |

| Passage | Condition |
|---|---|
| → `annoncee` | **un lien source** valide est obligatoire (la preuve que l'annonce est publique) |
| → `embargo` | la date de levée de l'embargo est obligatoire |
| → `annulee` | une raison est obligatoire |
| → `publiee` | **jamais à la main** : seule la publication du site le pose, pour toutes les dates `annoncee` |

Le retour à la publication précédente repasse ces dates à `annoncee`. Chaque changement de statut est journalisé.

### C.3 Autres règles

- **Lieu d'une date** : celui de la date s'il est renseigné, sinon celui du concert.
- **Heure** : l'heure de la salle, jamais convertie. La saisie accepte « 19h30 », « 19:30 », « 20 h ».
- **Nature** (`concert`, `opera`, `tournee`, `disque`) : **déduite**, jamais choisie. Deux lieux distincts ou plus font une tournée.
- **Saison** : réglages `saison_debut` et `saison_fin` ; à défaut, du 1er septembre au 31 août. Elle ne sert qu'aux filtres de
  Pupitre et au contrôle « date hors saison » de l'import ; elle n'entre pas dans le site.
- **« À la une »** (`concerts.temps_fort`) : marque éditoriale, indépendante de la publication ; elle alimente les « grandes dates » des lettres.
- **Lien du site** : la billetterie si elle existe, sinon la page de l'organisateur (`lienNature` le dit au site).
- **Jamais exportés** : lien source, notes internes, contact communication, embargo, raison d'annulation.
- **Pour annoncer une date**, la fiche doit avoir : titre, ensemble, salle, ville, pays, heure, programme, lien source.
- **Dupliquer un concert** (version 1.5) : la copie reprend la fiche, les dates, le programme, les participants, les orchestres et
  les traductions. Elle naît **« à valider »**, ses dates repassent à « connue », sans lien source ni embargo ; les notes de l'artiste,
  la zone de dépôt, les actions de communication et les articles liés ne sont pas copiés.
- **Enrichir des concerts avec l'IA, en masse** (version 1.6, `pages/agenda/liste.php`) : pour chaque concert coché, une tâche
  `objet_infos` (la recherche de la fiche). **Aucune fiche n'est modifiée** : les propositions attendent sur chaque fiche.
  Laissés de côté : fiche complète (`infos_a_chercher()` faux), fiche qui a déjà des propositions à relire, recherche déjà en
  attente ou en cours. Au plus **8 concerts par envoi** (`CONCERTS_INFOS_LOT`). Un concert à plusieurs dates n'est cherché
  qu'une fois. L'ouverture de la liste relance les tâches de fond si des recherches attendent depuis plus de 30 secondes et que
  rien ne tourne.
- **Liste des concerts** : à l'ouverture, les prochains concerts d'abord, puis les concerts passés des trois derniers mois ;
  « Voir tous les concerts » montre toute la collection dans le même ordre.
- **Doublons signalés** : même concert et même heure le même jour ; même titre le même jour ; même ensemble, même ville et même heure.

### C.4 Publication d'un concert (version 1.7)

Le concert lui-même porte un statut de publication, `concerts.publication` : `a_valider`, `publie`, `embargo`, `non_publie`
(constantes `PUBLICATIONS`, `PUBLICATIONS_SENS`, `PUBLICATIONS_CLASSES`, `PUBLICATIONS_GESTES` dans `inclus/agenda.php`), et une
date de publication programmée, `concerts.publier_le`.

- **Seul un concert `publie` sort sur le site** (`export_agenda()`, `concert_sur_le_site()`, `publication_medias()`, les
  règles de préparation). La colonne `publie` reste, **tenue en miroir** par `publication_changer()` (`1` ⇔ `publie`) : le code
  qui lit `publie = 1` reste juste.
- **Naissance** : un concert nouveau, importé de l'extrait de l'agence ou dupliqué est `a_valider`, `publie = 0`.
- **Transitions** : toutes par `publication_changer($table, $id, $nouveau, $champs, $automatique)`. Depuis chaque statut, les trois
  autres sont possibles (`publications_possibles()`). Passer à `publie` efface `publier_le`. À chaque changement, les dates
  du concert suivent (`concert_dates_accorder()`, voir C.4 bis). `embargo` accepte `publier_le` (vide :
  l'embargo reste, sans échéance ; absent : l'échéance est gardée). `publier_le` se lit par `publier_le_lire()` : `AAAA-MM-JJ`,
  `AAAA-MM-JJTHH:MM`, `AAAA-MM-JJ HH:MM` ; une écriture illisible est refusée et rien ne change.
- **Publication programmée** : `concerts_publier_programmes()` (et `periodes_publier_programmees()`), appelées par
  `travaux_reguliers()` (clé `programmees`, `inclus/taches.php`) : tout concert `embargo` dont `publier_le` est passé devient
  `publie`. L'écriture au journal est signée « publication programmée » (`$GLOBALS['journal_auteur']`), sans compte.
- **Traçabilité** : chaque changement est une ligne `statut` du journal, avec ce qui a changé (`avant`, `apres`), le compte et la date.
- **Alertes** : `validation` (« n concerts attendent une validation »), `echeance` (publication programmée dans les sept jours).
- **Migration 023** : `publication = IF(publie = 1, 'publie', 'non_publie')` : rien ne change sur le site au passage.

### C.4 bis Un seul statut, celui du concert (version 1.9, 13/12/2026)

Décision de l'éditeur : **on ne règle plus le statut de chaque date**. Les sections C.1 et C.2 décrivent désormais un rouage
interne, que personne ne règle à l'écran.

- **Le statut** est `concerts.publication` (C.4) : il vaut pour toutes les dates du concert. C'est lui que montrent la liste
  (colonne « Statut », filtre `publication`), la fiche, les tableaux de bord, la vue de l'artiste et le point de l'équipe
  (`etiquette_publication()`).
- **Une date s'affiche ou se masque** : `representations.masquee` (migration 026), `date_afficher($rep_id, $afficher)`, fiche du
  concert, carte « Dates ». Une date masquée ne sort pas sur le site ; elle reste dans l'agenda de l'équipe et de l'artiste.
  `etiquette_date()` écrit « date masquée » ou « date annulée » à la suite du statut.
- **`representations.statut` reste**, tenu par `concert_dates_accorder($concert_id)`, appelée à chaque changement de statut du
  concert, à l'enregistrement de la fiche, et quand une date est masquée, affichée ou rétablie :

  | Concert | Date | `statut` interne |
  |---|---|---|
  | `publie` | affichée | `annoncee`, puis `publiee` à la publication du site |
  | `publie` | masquée | `connue` |
  | autre que `publie` | toutes | `connue` |
  | tous | `annulee` | inchangé |

  La publication du site (`annoncee` → `publiee`, retour en arrière), `export_agenda()` et les règles de préparation lisent
  toujours cette colonne : rien n'a changé de leur côté.
- **`annulee`** ne vient plus que de l'extrait de l'agence (date absente ou annulation annoncée, validée par une personne) :
  la fiche la montre barrée, `date_retablir()` la remet. L'embargo d'une seule date (`embargo`, `embargo_le`) n'existe plus.
- **Extrait de l'agence** : un concert nouveau naît `a_valider` ; une date ajoutée à un concert déjà `publie` entre **masquée**
  (l'agence connaît des dates que l'organisateur n'a pas annoncées). Une date ajoutée à la main sur la fiche d'un concert
  publié paraît avec lui.
- **Migration 026**, sans effet sur ce que le site montre : colonne `masquee` ; date `embargo` → masquée ; concert `publie`
  dont aucune date n'était `annoncee` ni `publiee` → `a_valider` ; dans un concert `publie` qui montre des dates, les dates
  `connue` → masquées ; dans un concert non publié, dates `annoncee`/`publiee` → `connue`. L'état d'avant est gardé dans le
  réglage `migration_026` (défaire).
- **Pourquoi** : la migration 023 avait rendu `publie` tous les concerts dont `publie = 1`, y compris ceux dont les dates
  étaient restées `connue`. La fiche disait « publié », la liste « connue », et « Valider et publier » répondait « rien à
  changer ». Deux réglages pour une seule question (« est-ce que ça sort ? ») ne se lisaient pas.
- Alertes : « embargo arrivé à échéance » (d'une date) n'existe plus ; « date passée restée connue » devient « date passée
  jamais publiée » ; « annoncée sans lien source » devient « publiée sans lien source ».

### C.5 Périodes d'activité (version 1.7)

`inclus/periodes.php`, tables `periodes` et `periodes_concerts` (migration 023).

- Une période : titre (traduisible), `type` (`TYPES_PERIODE` : `production_lyrique`, `residence`, `repetitions`, `enregistrement`,
  `tournee`, `autre`), `debut` ≤ `fin` (obligatoires), institution, salle, ville, pays, description (traduisibles), `media_id`
  (visuel), `publication` et `publier_le` comme un concert, clé `periode-<année du début>-<slug>`.
- **Concerts rattachés** : des concerts existants, jamais copiés (`periodes_concerts`). La fiche propose ceux dont une date tombe
  dans la période ; `periodes_de_concert($id)` les lit depuis la fiche du concert. Supprimer une période ne touche pas aux concerts.
- **Export** : seules les périodes `publie` sortent, sous la clé `periodes` de `data/agenda.js` (présente seulement si non vide),
  avec `debut`, `fin`, `type`, les textes multilingues et `concerts` : les clés de leurs concerts **publiés** seulement.
- **Site** (`js/agenda.js`, `preparerPeriode()`) : une période est ancrée à aujourd'hui quand elle est en cours, à son début quand
  elle est à venir, à sa fin quand elle est passée ; elle entre dans la même chronologie que les concerts (À l'affiche, tableau de
  la saison, tableau complet, recherche), dessinée comme une plage (barre à la place du point, « En cours »), avec sa propre fiche
  (`fichePeriode()`) ; le « prochain concert » du site reste un concert. Le repli sans script (`inclus/site/repli.php`) la rend
  en `li.ligne--periode`. Libellés `agenda.periode.*` (table `libelles`, repli dans `js/contenu.js`).

---

## D. Revue de presse

### D.1 Les quatre cases d'un article

| Case | Effet |
|---|---|
| **Publié** (`publie`) | commande tout : un article dépublié ne paraît **nulle part**, quelles que soient les autres cases |
| **À la une** (`une`) | sa **citation principale** tourne dans l'**ouverture** du site |
| **Sélectionné pour la page d'accueil** (`accueil`) | il a une vignette dans la **section Presse** de l'accueil |
| Exemple (`exemple`) | faux article de maquette, à supprimer avant l'ouverture |

« À la une » et « sélectionné pour l'accueil » sont **indépendants** : le premier ne concerne que l'ouverture, le second que la section Presse.

- **Rang sur l'accueil** (`ordre_accueil`) : ordre des vignettes, du plus petit au plus grand. Il ne compte que si l'article est
  sélectionné. La composition par glisser-déposer (`accueil_composer()`) renumérote de 1 à n.
- **Largeur** : 1, 2 ou 4 colonnes (3 n'existe pas).
- **Actions en masse** (depuis le 03/12/2026) : publier, dépublier, mettre à la une, retirer de la une, ajouter à l'accueil, retirer
  de l'accueil ; 300 articles au plus par geste ; un filtre décoche les lignes qu'il masque.

### D.2 Citations

- Une citation garde **sa langue et sa formulation d'origine** : elle n'est jamais traduite à sa place. Sa traduction est un champ à part.
- **Une seule citation principale** par article ; à défaut de choix, la première.
- **« Formulation vérifiée »** (`verifiee`) : cochée pour une citation saisie à la main, décochée pour une citation venue de l'IA ou
  d'un import. **Une citation non vérifiée sort quand même sur le site** : seule une alerte la signale.
- La lecture d'un article par l'IA n'apporte une citation que si elle est retrouvée **mot pour mot** dans le texte
  (`citation_dans_texte()`, 8 caractères au moins).

### D.3 Doublons

Deux articles sont tenus pour doublons s'ils ont : la même adresse (après retrait de `www.` et des paramètres de suivi) ; ou le même
média et le même titre ; ou le même média, la même date **et** un titre proche à 70 %. À la création, c'est **bloquant** (une case
« Ce n'est pas un doublon » permet de passer outre) ; à la modification, c'est un simple bandeau.

### D.4 Trois voies d'entrée

| Voie | Valeurs de départ |
|---|---|
| Saisie à la main | publié, ni à la une, ni sur l'accueil |
| Lecture d'un article par son adresse (ou texte collé) | formulaire prérempli, rien n'est enregistré tant qu'on ne valide pas ; citations « à vérifier » |
| Import d'un fichier JSON (`php pupitre/sql/importer-presse.php`, ligne de commande seulement) | **dépublié**, citations « à vérifier » |

---

## E. Médias et blocs visuels

- Un média est **un fichier déposé** (rangé hors du web dans `stockage/medias/`) ou **une adresse externe**. Il ne sort sur le site
  que si ses droits sont validés (`droits_valides = 1`).
- **Adresse externe** : seuls un lien YouTube d'une vidéo ou l'adresse directe d'un fichier (`.mp4`, `.jpg`, `.m4a`…) sont lisibles
  par le site. Une page Vimeo, Dailymotion, Google Drive, Dropbox, ou une chaîne YouTube, est refusée avec la raison, même si l'on
  force le type.
- **Blocs à médias** (`BLOCS_A_MEDIAS`) : `visuel-1`, `visuel-2`, `visuel-3` (pleine largeur) et `suivre` (fond, jamais de vidéo).
- **Le premier élément publié du bloc décide** : si c'est une image, elle paraît seule ; si c'est une vidéo, toutes les vidéos
  publiées du bloc forment une galerie, dans l'ordre de la liste.
- Un média et une adresse donnés en même temps sont refusés (« deux sources »).
- **Cadrage** : un point pour l'ordinateur, un pour le téléphone (sous 720 px).
- **Analyse de la bande-son** d'un titre ou d'une vidéo : tâche de fond ; sans elle, le média se publie quand même.
- **Playlist** : un titre sort s'il est publié et s'il a une source ; le titre d'ouverture est celui marqué « ouverture ».

---

## F. Textes, blocs, pages légales, réglages

- **Six textes du site** (table `textes`) : phrase de l'ouverture, édito, mention de saison, texte de la lettre, crédit du pied de
  page, description. Chacun se règle sur l'écran de son bloc.
- **Phrase de l'artiste en ouverture** : réglage `citation_phrase`. `0` la masque, quel que soit le texte saisi (rien n'est effacé) ;
  tout autre état la montre. Sans phrase ni article « à la une », l'ouverture est vide : c'est voulu.
- **Libellés** (table `libelles`) : les intitulés et boutons du site, par clé.
- **Blocs** (table `blocs`) : chaque section de l'accueil est visible ou masquée ; le pied de page n'est pas masquable. Un bloc masqué
  garde tous ses contenus.
- **Pages légales** (table `pages_textes`) : un texte par page et par langue, en **texte simple** converti en HTML : `## Titre`, ligne
  vide entre deux paragraphes, `- élément`, `Intitulé :: texte`, `[texte](adresse)`, `*italique*`, `**gras**`, `==à compléter==`.
  Tout est échappé ; une adresse qui n'est ni `https`, ni `mailto`, ni `tel`, ni une page du site ne devient pas un lien. Les passages
  « à compléter » sont comptés et bloquent l'ouverture au public (contrôle du paquet).

**Principaux réglages** (table `reglages`) :

| Clé | Effet |
|---|---|
| `artiste_nom`, `sous_titre`, `fuseau` | identité, fuseau d'affichage |
| `site_racine`, `site_adresse` | dossier du site à alimenter, adresse publique du site (CORS de l'inscription, liens) |
| `saison_debut`, `saison_fin` | saison en cours |
| `fond` | couleur de fond du site (écrite dans `css/reglages.css`) |
| `citations_duree` | durée d'une citation en ouverture, de 3 à 30 s, 7 par défaut |
| `citation_phrase` | montrer ou masquer la phrase de l'artiste |
| `regles_communication` | règles de préparation (JSON) |
| `veille_requetes`, `veille_editions` | recherches et éditions de la veille |
| `metricool_marque_reelle`, `metricool_marque_test`, `metricool_mode` | marques et mode de Metricool |
| `nuit_le`, `travaux_le`, `courrier_le`, `metricool_releve_le`… | horodatages techniques, écrits par le code |

---

## G. Langues

- La **langue de rédaction** est l'anglais ; elle est toujours active et toujours en tête. Elle ne se change pas par un écran.
- La **langue par défaut du site** est la langue de rédaction.
- Une langue ajoutée naît **« en préparation »** (inactive) : on la traduit, puis on l'active. Tant qu'elle est inactive, elle ne
  publie rien. Ajouter une langue ne demande aucune modification de la base.
- Seul le pilote ajoute, active, ordonne ou supprime une langue. **Supprimer une langue supprime toutes ses traductions**, définitivement.
- Une traduction ne sort que **validée**. Une proposition de l'IA attend toujours une validation humaine.

---

## H. Actions de communication

Une **action** (table `communications`) est une publication sur un réseau, ou une lettre.

| Statut | Libellé (réseau / lettre) |
|---|---|
| `a_preparer` (défaut) | À préparer |
| `programmee` | Programmée |
| `publiee` | Publiée / Envoyée |

Il n'y a **que ces trois statuts** : pas de brouillon, pas de circuit de validation d'une action. Le texte proposé par l'IA est gardé
à part (colonne `proposition`) jusqu'à ce qu'une personne clique « Reprendre ce texte ».

| Passage | Condition ou déclencheur |
|---|---|
| → `programmee` | à la main ; une date prévue est obligatoire |
| → `publiee` | à la main, avec la date réelle ; **ou** par le contrôle des parutions (verdict `ok`) ; **ou** par le relevé des résultats |

- **Par défaut, Pupitre ne publie rien lui-même** : on programme dans Metricool (ou sur le réseau), puis on passe l'action à
  « programmée » ; Pupitre vérifie ensuite la parution.
- **Si un pilote a ouvert l'écriture vers Metricool** (réglage `metricool_ecriture`), la fiche d'une action Instagram, Facebook ou
  LinkedIn propose « Programmer dans Metricool » (l'action passe à `programmee`) et « Envoyer en brouillon » (elle reste
  `a_preparer`). Refus dits à l'écran : texte vide, date absente ou à moins de cinq minutes, Instagram sans visuel, action déjà
  envoyée, vrais comptes alors que l'écriture n'est ouverte que pour les comptes de test, visuels depuis un poste non joignable.
  « Retirer de Metricool » la remet à préparer. **Aucune règle ni tâche de fond n'envoie jamais à Metricool.**
- **Point de l'équipe** : un mail interne hebdomadaire (jour, heure, destinataires, rubriques réglés à l'écran). Il montre toutes
  les dates non annulées, y compris « connues » et « sous embargo », marquées comme telles. S'il n'y a aucun tour des tâches de
  fond le jour dit, le point de la semaine ne part pas : il n'est pas rattrapé le lendemain.
- **Plusieurs réseaux en une fois** : une action par réseau coché, réunies par un `lot`. Le texte, la date et les concerts sont
  communs au départ ; « Reporter » recopie la date et les concerts sur les autres réseaux du lot non encore publiés.
- **Formats de visuel attendus** : Instagram 1080×1350, 1080×1080, 1080×1920 ; Facebook 1200×630, 1080×1350 ; LinkedIn 1200×627,
  1080×1350 ; YouTube 1280×720 ; tolérance de proportion de 3 %. Une image est jointe aux réseaux dont elle tient un format.
- **Modèles de publication** : trois dispositions (`annonce`, `mois`, `retour`). Les variables `{{titre}}`, `{{date}}`, `{{lieu}}`,
  `{{programme}}`, `{{billetterie}}`, `{{mois}}`, `{{liste}}`, `{{citation}}` sont remplies à partir des **concerts liés** à l'action.
  Une ligne dont la variable est vide est retirée. Un modèle employé ne se supprime pas : on le désactive.
- **Modèles de lettre** : un fichier HTML nettoyé (scripts, cadres et gestionnaires retirés), avec des marques `{{objet}}`,
  `{{zone:nom}}`, `<!-- zone:nom -->…<!-- /zone -->`. Les zones `concerts`, `grandes_dates`, `a_venir`, `presse`, `publications`,
  `edito` sont remplies par Pupitre. Les marques propres à l'outil d'envoi (lien de désinscription de Mailjet) sont laissées telles quelles.
- **Envoi d'une lettre par Mailjet** (si un pilote l'a ouvert) : un essai (cinq adresses au plus), puis « Programmer l'envoi » à la
  date prévue (l'action passe à `programmee`) ou « Envoyer maintenant » (`publiee`). Un envoi programmé s'annule tant qu'il n'est
  pas parti. Refus : pas de mise en page, objet vide, marque non remplie, pas de lien de désinscription, date à moins de dix
  minutes, liste des abonnés alors que seul l'envoi de test est ouvert. **Aucune règle ni tâche de fond n'envoie de lettre.**
- **Règles de contenu d'un modèle de lettre** : `si:zone` (le passage n'existe que si la zone a du contenu), `si-vide:zone`
  (l'inverse), `si-item:champ` (dans un élément, si le champ a une valeur). Pas de comparaison de valeur, pas d'imbrication.
- **Droits** : pilote et éditeur. Les règles de préparation, les marques Metricool et l'ouverture des envois (Metricool, Mailjet)
  sont réservées au pilote.

---

## I. Lettre d'information

| Statut d'un inscrit | Sens |
|---|---|
| `confirmee` | inscrit |
| `a_confirmer` | demande d'avant le 02/12/2026, quand une confirmation par mail était exigée |
| `desinscrite` | retiré |

- Depuis le 02/12/2026, **l'inscription est directe** : pas de double confirmation. Un mail de bienvenue part, avec un lien de désinscription.
- Une adresse désinscrite qui se réinscrit elle-même est réinscrite, aussi dans Mailjet.
- **10 demandes par heure** et par visiteur ; un champ piège écarte les robots sans rien dire.
- L'adresse IP n'est jamais conservée ; son empreinte l'est 24 heures.
- **Aucune durée de conservation des inscrits n'est codée**, ni purge des demandes restées « à confirmer ».
- Supprimer un inscrit dans Pupitre ne le retire pas de la liste Mailjet.
- Export CSV : `email;langue;statut;demande;confirmation;desinscription;mailjet;mail`.

---

## J. Veille

| Statut d'un signalement | |
|---|---|
| `a_lire` (défaut) | à lire |
| `retenue` | retenu |
| `partagee` | une publication a été préparée à partir de lui |
| `ecartee` | écarté |

**Mention** : `identifie` (la page mène au site ou à un compte de l'artiste), `cite` (elle le nomme seulement), `a_verifier`.
**Nature** : `presse`, `web`, `social`. **Source** : `actualites`, `recherche`, `flux`, `page`, `reseaux`, `manuel`.

- **Ton** d'un signalement ou d'un article : `positif`, `neutre`, `negatif`, ou non évalué ; posé à la main ou proposé par l'IA (marqué
  comme tel). Un ton posé à la main n'est jamais remplacé par l'IA. Classement interne, jamais exporté.
- Rien de la veille ne va sur le site : une personne retient, partage ou écarte. Un signalement peut devenir un **article** (la fiche
  s'ouvre préremplie) ou un **partage** (une action de communication préremplie).
- Décisions une à une ou en masse (300 au plus). « Écarter ce qui attend depuis plus de trente jours » est proposé au-delà de 20 signalements.

---

## K. Comptes de réseaux des parties prenantes

Les comptes de réseaux sociaux d'un orchestre, d'une salle ou d'un soliste (table `annuaire_comptes`) ont trois états :

| État | Sens |
|---|---|
| `propose` | trouvé par l'IA, avec sa source ; à vérifier |
| `verifie` | validé par une personne |
| `a_revoir` | refusé, ou douteux |

**Seuls les comptes `verifie`** sont donnés à copier dans une publication et fournis à l'IA qui rédige. Un compte proposé est affiché
« à vérifier avant de l'employer ».

---

## L. Aperçus et validations

- Un **aperçu** est une copie figée du site tel qu'il serait après publication, dans `<site>/apercu/<jeton>/`. Durée : 1, 3, 7 (défaut),
  15 ou 30 jours. Seul le pilote en crée.
- Un **lien personnel** de validation est envoyé à un compte. Une seule demande par personne et par aperçu.
- **Décisions** : `attente`, `validee`, `corrections`. Valider exige de cocher l'accord ; demander des corrections exige des
  remarques. **Une décision prise est définitive.**
- Le **procès-verbal** garde la décision, la date, les remarques, une déclaration qui cite l'empreinte de ce qui a été vu, l'adresse
  IP et le navigateur.
- À la publication, l'écran dit si ce qui va être publié est **identique** à ce qui a été validé, ou s'il a changé depuis.
  **C'est une information, pas un blocage** : rien n'empêche de publier sans validation.

---

## M. Zones de dépôt

Pour recevoir les images d'un concert d'un contact extérieur, sans compte.

| Règle | Valeur |
|---|---|
| Expiration | 45 jours après la dernière représentation |
| Par fichier | 300 Mo (ou la limite de PHP) |
| Par zone | 3 Go et 200 fichiers |
| Types acceptés | JPEG, PNG, WebP, HEIC / HEIF, TIFF, MP4, MOV, WebM (type relu sur le contenu du fichier) |
| Invitation automatique | la veille du concert, à partir de 9 h, si un contact communication est renseigné |

Un fichier déposé est `recu`, puis `retenu` (copié dans la médiathèque avec son crédit) ou `ecarte`. La médiathèque n'accepte ni
HEIC, ni TIFF, ni MOV : ces fichiers se consultent mais ne se retiennent pas tels quels.

**Espaces médias** (version 1.7, `pages/agenda/espaces.php`, `depots_espaces()` dans `inclus/depot.php`) : la vue de tous les
concerts et de leur zone (dates, orchestre, salle, état, lien externe, fichiers reçus et nouveaux), filtrée par période,
institution, lieu, avec ou sans espace. « Générer un espace de dépôt médias » (fiche du concert, vue, un par un ou en masse) passe
par `depot_de_concert($id, true)`, qui rend la zone existante : **jamais deux espaces pour un concert** ; la création est au journal
(`creation`, type `depot`). « Préparer le mail » est un `mailto:` construit par `depot_mail()`, le même texte que l'invitation
automatique, dans la langue du contact. La page publique d'une zone ne montre que sa page de dépôt : ni écran de Pupitre, ni un
autre concert. L'agent (droit `depots`) voit les fichiers mais ne les retient pas dans la médiathèque (droit `medias`).

---

## N. Alertes et notifications

Trois niveaux : `prioritaire`, `action`, `info`. Trois états : `ouverte`, `reportee`, `ignoree`.

| Type | Exemple de condition | Niveau |
|---|---|---|
| `technique` | site introuvable ; tâche en échec depuis moins de 3 jours | prioritaire |
| `embargo` | embargo arrivé à échéance | prioritaire |
| `parution` | publication programmée non retrouvée | prioritaire |
| `proche` | concert dans les **21 jours** dont la fiche est incomplète | prioritaire |
| `publication` | action dont la date prévue est passée | prioritaire |
| `publication` | action à préparer dans les **7 jours** | action |
| `communication` | concerts annoncés dans les **30 jours** sans aucune action prévue | action |
| `source`, `lieu`, `connue`, `doublon`, `orchestre` | anomalies de l'agenda | action |
| `apercu`, `depot`, `courrier`, `lettre`, `site` | validation rendue, fichiers reçus, retours de mails, lettre à préparer, écarts à publier | action |
| `vide` | citations non vérifiées sur un article publié ; traductions proposées à valider | action |
| `echeance`, `extrait`, `veille`, `vide` | embargo dans les 7 jours ; dernier extrait de plus de 30 jours ; signalements à lire ; contenus à compléter | info |

- Gestes : traiter (lien vers l'écran), reporter de 7 jours, ignorer, rouvrir.
- Une alerte se ferme d'elle-même quand sa cause disparaît.
- **Aucun mail n'est envoyé pour une alerte.** Les seuls mails de Pupitre sont : lien de connexion, validation d'un aperçu, invitation
  à déposer, article attendu paru, mails aux inscrits de la lettre.
- La cloche compte les alertes prioritaires et les actions, pas les informations.

---

## N ter. Mode test : mails et publications (version 1.9, 13/12/2026)

Deux modes test, indépendants, réglés par un pilote (Administration › Réglages) :

| | Mails | Réseaux sociaux |
|---|---|---|
| Réglage | `mails_mode` (`reel` par défaut, `test`), carte « Mails et lettre : Mailjet » | `metricool_mode`, carte « Réseaux sociaux : Metricool » |
| Lecture dans le code | `mails_mode()` (`inclus/mail.php`) | `metricool_mode()` (`inclus/metricool.php`) |
| Préalable | une liste de test (`mailjet_liste_test`) | une marque de test (`metricool_marque_test`) |
| Effet | la lettre ne part qu'à la liste de test (`mailjet_listes_permises()`) ; une inscription du site entre dans la liste de test (`inscription_liste()`) | tout passe par la marque de test |
| Marque | « [test] » en tête de l'objet (`mail_objet()`) | « #test » à la fin du texte envoyé (`publication_texte_envoye()`) |

Règles :

1. **Les marques ne vont qu'aux envois de test.** « [test] » : tout mail de Pupitre en mode test (`envoyer_mail()`), et toute
   lettre envoyée à la liste de test, essai compris, quel que soit le mode (`lettre_brouillon_poser()`). Une lettre envoyée à la
   liste des abonnés ne la porte jamais. « #test » : toute publication envoyée à Metricool en mode test, jamais vers les vrais
   comptes. Le texte gardé dans Pupitre ne change pas ; le contrôle de parution ignore « #test » en comparant les textes.
2. **En mode test, les mails de Pupitre arrivent toujours à leurs destinataires** (lien de connexion, aperçu à valider, point de
   l'équipe…) : seul leur objet change. Le mode test ne détourne aucun mail.
3. **Chaque inscription sait dans quelle liste elle est entrée** (`lettre_inscrits.mailjet_liste`, migration 027 ; vide = liste
   des abonnés). La désinscription la retire de cette liste-là. Revenu au mode réel, une adresse inscrite pendant l'essai reste
   dans la liste de test : l'écran des inscriptions la signale et offre « Envoyer aux abonnés », sur un geste. Le rattrapage
   automatique ne verse jamais une adresse de la liste de test dans celle des abonnés, ni l'inverse.
4. Les deux listes : celle des abonnés dans `pupitre/.env` (`MAILJET_LISTE_ID`), celle de test dans les réglages (la migration
   027 y pose celle donnée par l'éditeur si aucune n'était réglée).

## N bis. Mails : un gabarit, des textes saisis (version 1.9, 13/12/2026)

Décision du 13/12/2026 : tous les mails épousent la charte du site, et **aucun texte de mail n'est écrit dans le programme**,
hors les informations qu'il produit.

- **Gabarit commun** : `mail_gabarit()` (`inclus/mail.php`). En-tête à la couleur de fond du site avec son logo, titres en Inria
  Serif, texte en Inter, bouton à la couleur du site. Pied fixe, en anglais : « Mail powered by Pupitre for <artiste> » /
  « Pupitre is a solution developed by Carrel Communication » (lien vers le site de Carrel Communication). Le pied part aussi dans
  la version texte (`mail_texte_seul()`). L'ancien gabarit des inscrits (`inscription_gabarit()`) et l'option `pied` n'existent plus.
- **Registre** : `MAILS` (`inclus/mails_textes.php`), onze mails. Pour chacun : libellé, moment de l'envoi, langues, champs
  (`sujet`, `titre`, `texte`, `bouton`, et selon le mail `fin`, `mention`), variables, texte d'origine.
- **Textes** : saisis sur Administration › Mails (page `mails`, droit `reglages`), et, pour le point de l'équipe, sur l'écran
  du point (droit `communication`). Réglage `mails_textes` (JSON : mail, langue, champ) : seul ce qui diffère du texte d'origine
  y figure. Tant que rien n'est saisi, le texte d'origine sert (celui d'avant la 1.9) : aucun mail ne part vide. Un champ vidé
  reste vide. « Reprendre le texte d'origine » efface la saisie. Chaque changement est journalisé.
- **Variables** : `{{nom}}`, `{{lien}}`, `{{date}}`… propres à chaque mail. `mail_remplir()` les pose ; une variable vide ne
  laisse pas de trace (« Bonjour, », parenthèse vide) ; un paragraphe dont la variable « bloc » est vide (note, remarques,
  titre d'article) disparaît.
- **Garde-fous à l'enregistrement** : objet obligatoire ; un mail qui porte un lien garde un libellé de bouton ou `{{lien}}`
  dans son texte ; une variable inconnue du mail est refusée.
- **Point de l'équipe** : seules les rubriques et leurs données viennent du programme (`point_html()`, `point_texte()`). L'objet,
  le titre, l'introduction, le texte de fin et le bouton viennent de `point_textes()`.
- **Hors champ** : la lettre d'information (sa mise en page est un modèle chargé par l'utilisateur) et les textes des pages
  publiques de l'inscription (`inscription_textes()`).

## O. Journal

Table `journal` : qui, quoi, quand, avant, après. Écrit par `journaliser()`, ou par les enveloppes `objet_enregistrer()` et
`objet_supprimer()`.

- En modification, seuls les champs qui changent sont gardés ; sans différence, rien n'est écrit.
- Lisible par le pilote et l'éditeur (60 lignes par page, filtres par type et par compte).
- **Non tracés** : connexions et déconnexions, enregistrement des citations d'un article, flèches d'ordre de la collection de presse.
- **Aucune purge** du journal n'est prévue.
- Il n'y a **pas de masquage générique des valeurs sensibles** : voir le point de vigilance au chapitre 06.
