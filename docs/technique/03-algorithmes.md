# 03 — Algorithmes

Les traitements qui demandent d'être compris avant d'être modifiés. Les règles de gestion (états, droits, seuils par domaine) sont au
chapitre 04.

- [A. Publication du site](#a-publication-du-site)
- [B. Tâches de fond](#b-tâches-de-fond)
- [C. Contrôle des parutions](#c-contrôle-des-parutions)
- [D. Règles de préparation de la communication](#d-règles-de-préparation-de-la-communication)
- [E. Veille : collecte et sources suivies](#e-veille--collecte-et-sources-suivies)
- [F. Import de l'extrait de l'agence](#f-import-de-lextrait-de-lagence)
- [G. Traductions](#g-traductions)
- [H. Alertes](#h-alertes)
- [I. Le site : la nuée](#i-le-site--la-nuée)
- [J. Le site : analyse d'une bande-son](#j-le-site--analyse-dune-bande-son)
- [K. Le site : musique, vidéos, cadence, replis](#k-le-site--musique-vidéos-cadence-replis)
- [L. Le site : agenda, citations, langue](#l-le-site--agenda-citations-langue)

---

## A. Publication du site

Fichier : `pupitre/inclus/publication.php`. Écran : `pupitre/pages/site/site.php`. Droit : `site.publier` (pilote seul).

### A.1 Calcul des écarts — `publication_etat()`

1. Trouver la racine du site (réglage `site_racine`, `..` par défaut). Sans dossier `data/` : erreur.
2. Calculer le contenu **attendu** des 13 fichiers `data/*.js`, de `data/agenda.json` et de `css/reglages.css` (`site_exports()`,
   `site_fichiers()`).
3. Calculer les zones statiques (`repli_zones()`) et les appliquer à chaque page (`repli_appliquer()`).
4. Comparer chaque fichier attendu au fichier présent :

| État | Sens | Compté comme écart |
|---|---|---|
| `nouveau` | le fichier n'existe pas | oui |
| `modifie` | le contenu diffère | oui |
| `equivalent` | mêmes données, autre écriture (`{en: X, fr: X}` vaut `X`, clés triées, `version` et `note` ignorées) | non |
| `identique` | mêmes octets | non |

5. Ajouter les médias à copier (`publication_medias()`) : médias des emplois publiés, musiques publiées, téléchargements, logos de
   presse et de distinctions. Copie si la cible manque ou si sa **taille** diffère. Les analyses de bandes-son vont de
   `stockage/analyses/` à `data/<nom>.json` si leur empreinte diffère.

Aucune variante d'image n'est générée (ni vignette, ni redimensionnement) : le fichier d'origine est copié tel quel.

### A.2 Écriture — `publier()`

1. `publication_etat()`. Refus « Le site est déjà à jour : rien à publier » s'il n'y a ni fichier à écrire ni média.
2. Calcul de la nouvelle version (`version_suivante()`), posée dans **toutes** les pages : toutes les pages sont donc réécrites à
   chaque publication.
3. Création du dossier de sauvegarde `stockage/publications/<AAAAMMJJ-HHMMSS>/`.
4. **Les médias d'abord** : sauvegarde de la cible, copie vers `<cible>.pupitre.tmp`, puis `rename`.
5. **Le lot de fichiers** (`ecrire_lot()`) : copie de sauvegarde de chaque fichier existant (si une copie échoue, arrêt avant toute
   écriture), puis écriture de chacun par `ecrire_atomique()` (fichier temporaire à côté, puis `rename`). Sur une erreur, les
   fichiers déjà remplacés sont remis depuis la sauvegarde et les fichiers créés sont supprimés.
6. **En transaction de base** : les représentations `annoncee` passent à `publiee` ; `medias.chemin_site` est mis à jour ; un
   `manifeste.json` est écrit dans le dossier de sauvegarde ; une ligne entre dans `publications` ; le journal reçoit `publication`.

### A.3 Ce qui est atomique, ce qui ne l'est pas

| Niveau | Garantie |
|---|---|
| Un fichier | atomique (`rename`) |
| Le lot de fichiers | tout ou rien, par restauration |
| Les médias | copiés un à un ; si l'étape suivante échoue, ils ne sont pas retirés |
| La base | la transaction vient **après** les fichiers : si elle échoue, les fichiers restent écrits |
| Deux publications en même temps | **aucun verrou** dans le code |

### A.4 Droits des fichiers écrits

Sur un hébergement où PHP et le compte FTP sont deux utilisateurs différents, un fichier réécrit par Pupitre appartient à PHP, et le
dépôt FTP suivant ne peut plus l'écraser. `ecrire_atomique()` donne donc au fichier le mode `0666` quand son dossier est inscriptible
par tous, `0644` sinon. Le paquet de déploiement apporte en plus des copies de « reprise » que la page de contrôle installe (chapitre 06).

### A.5 Retour arrière — `publication_revenir()`

Défait **la dernière** publication non annulée : remet les fichiers remplacés, supprime les fichiers créés, repasse les
représentations de `publiee` à `annoncee`, marque la publication `annulee`. Ne défait pas les médias copiés. Les contenus de Pupitre
ne changent pas : les écarts réapparaissent. Un seul niveau à la fois.

---

## B. Tâches de fond

Fichier : `pupitre/inclus/taches.php`. Points d'entrée : `pupitre/cron/taches.php` (ligne de commande), `pupitre/cron.php` (adresse à clé).

### B.1 La file

Table `taches` : `type`, `charge` (JSON), `statut` (`en_attente`, `en_cours`, `terminee`, `echec`), `avancement` (0 à 100), `message`.

Douze types (`TACHES`) : `import_lecture`, `analyse_son`, `traduction`, `article_lecture`, `metricool_releve`, `annuaire_completer`,
`veille`, `veille_sources`, `courrier`, `publication_redaction`, `visuel_completer`, `objet_infos`.

`taches_executer($max = 10)` :

1. Prendre le verrou `stockage/journaux/taches.verrou`, sans attendre. S'il est pris, rendre la main : un autre exécutant travaille.
2. Passer en `echec` (« Interrompue : relancez-la. ») les tâches `en_cours` depuis plus de **1 200 s** (`TACHE_DELAI`).
3. Prendre jusqu'à 10 tâches `en_attente`, par identifiant croissant, une à une, de façon atomique.
4. Succès : `terminee`. Exception : `echec`, avec le message d'une `ErreurLisible`, sinon un message générique ; le journal
   `erreurs.log` ne reçoit que la classe, le fichier et la ligne.

**Il n'y a aucune relance automatique d'une tâche en échec** : une personne la redépose.

Pour qu'une tâche déposée depuis un écran démarre tout de suite, `taches_lancer_en_fond()` lance `nohup <php> cron/taches.php &`.
Si le serveur ne le permet pas (pas de PHP en ligne de commande, `exec` interdit), la tâche attend le prochain tour et l'écran le dit.
L'écran suit l'avancement par `ajax/tache.php`, toutes les 2 secondes.

### B.2 Un tour — `cron_tour()`

| Ordre | Travail | Fréquence |
|---|---|---|
| 1 | Exécuter les tâches en attente (10 au plus) | chaque tour |
| 2 | Travaux réguliers (`travaux_reguliers()`) : publier les concerts et les périodes d'activité dont la publication programmée est échue (`concerts_publier_programmes()`, `periodes_publier_programmees()`, clé `programmees`, version 1.7) ; envoyer le point de l'équipe s'il est dû (le jour dit, à partir de l'heure dite, une fois) ; purger les aperçus expirés ; inviter à déposer les images des concerts du lendemain (à partir de 9 h) ; appliquer les règles de préparation ; lancer le contrôle des parutions ; déposer une tâche si des sources de veille sont dues | chaque tour |
| 3 | Exécuter de nouveau les tâches, si l'étape 2 en a déposé | si besoin |
| 4 | Relever la boîte IMAP et suivre les envois Mailjet | toutes les 30 minutes |
| 5 | Travaux de nuit | une fois par jour |

Les **travaux de nuit** se font au **premier tour de chaque jour civil** (pas à heure fixe) : recalcul des alertes ; purge des
tentatives de connexion de plus de 30 jours, des liens de connexion expirés, des lectures d'articles de plus de 2 jours ; dépôt d'une
tâche de veille (14 jours ; recherche de l'IA le lundi et le jeudi) ; dépôt d'un relevé Metricool (60 jours : publications parues et mesures des comptes) ; purge des tentatives
d'inscription et rattrapage de la liste Mailjet (100 adresses au plus). Les tâches déposées la nuit s'exécutent au tour suivant.

Hors cron, `travaux_reguliers()` est aussi appelé à l'ouverture du tableau de bord, **au plus une fois par quart d'heure**. Sans
service d'appel, c'est le seul moteur : rien n'avance tant que personne n'ouvre Pupitre.

---

## C. Contrôle des parutions

Fichier : `pupitre/inclus/metricool.php`. But : savoir si une publication « programmée » dans Pupitre a bien paru sur le réseau.

### C.1 Quand une action est contrôlée

Canaux suivis : Instagram, Facebook, YouTube, LinkedIn. Une action est contrôlée entre **l'heure prévue + 10 minutes** et
**l'heure prévue + 48 heures**, toutes les 10 minutes tant qu'elle est « en attente », toutes les 30 minutes sinon. Elle ne l'est plus
une fois le verdict `ok` rendu. Le bouton « Contrôler maintenant » passe outre la cadence.

### C.2 Recherche de la publication

1. Si l'action porte une référence `mc:<n>`, le post Metricool est relu par son identifiant.
2. Le calendrier Metricool est lu **une seule fois par lot**. Candidats : même réseau, écart d'heure d'au plus **6 heures**.
3. Si rien de paru n'est retenu, les publications parues du réseau sont relues et rangées dans `posts_sociaux`.

**Ressemblance des textes** (`post_similarite()`) : minuscules, sans ponctuation, 160 premiers caractères. 100 si le plus court (20
caractères au moins) est le début du plus long ; sinon `similar_text`. Classes : `meme` à partir de 75, `modifiee` à partir de 50,
`autre` en dessous, `inconnue` si un texte est vide.

**Choix du candidat** : `meme`, puis `modifiee`, puis `inconnue` (seulement à moins de 90 minutes). À égalité : le plus abouti, puis
le plus proche de l'heure. Un candidat retenu pour une action n'est plus proposé aux suivantes du lot.

### C.3 Verdicts

| État | Code | Condition |
|---|---|---|
| `ok` | `retrouvee` | publication relevée sur le compte, ou post « publié » avec une adresse publique |
| `ok` | `retrouvee_modifiee` | idem, texte modifié |
| `attente` | `confirmer` | publié sans adresse depuis moins de 6 heures, ou en attente de confirmation sur le téléphone |
| `attente` | `programmee_metricool`, `attente_metricool`, `attente` | programmée, ou pas encore parue dans les délais |
| `ko` | `manquante` | rien trouvé **90 minutes** après l'heure |
| `ko` | `bloquee` | restée en attente dans Metricool **120 minutes** |
| `ko` | `jamais_confirmee` | publiée sans adresse depuis **360 minutes** |
| `ko` | `differente` | une autre publication à moins de 45 minutes de l'heure |
| `ko` | `erreur`, `brouillon` | erreur signalée par Metricool, ou post resté en brouillon |
| sans verdict | `injoignable`, `illisible`, `trop_tot`, `occupe`… | l'état précédent est gardé |

Un verdict `ok` passe l'action à `publiee`. **Un échec de l'API n'est jamais un `ko`** : rien n'est écrit sur l'action, et le lot
suivant attend 10 minutes. Un verrou (`controle.verrou`) empêche deux contrôles simultanés.

### C.4 Relevé des résultats et rapprochement

Chaque nuit, `metricool_relever()` lit les publications parues des 60 derniers jours. `posts_rapprocher()` rattache une publication
relevée à une action de Pupitre si : même adresse, **ou** référence égale à l'identifiant, **ou** écart d'au plus **36 heures** avec
une ressemblance de texte d'au moins 75. L'action passe alors à `publiee`. Sur l'écran des résultats, le « rapport » d'une
publication est son nombre d'interactions divisé par la médiane du réseau sur la période (vert à partir de 1,5, orange sous 0,6).

---

## D. Règles de préparation de la communication

Fichier : `pupitre/inclus/regles.php`. Réglage `regles_communication` (JSON). Les règles ne tournent qu'**après avoir été
enregistrées une fois par le pilote** ; avant, elles ne font que simuler.

**Règle « lettre »** (défauts : active, jour 20, envoi le 28, trimestres en janvier, avril, juillet, octobre). À partir du jour dit,
Pupitre prépare la lettre du mois suivant : clé `lettre-mois:AAAA-MM` ou `lettre-trimestre:AAAA-MM`, une seule lettre par mois,
concerts du mois rattachés (et, pour une édition trimestrielle, les concerts « à la une » des douze mois).

**Règle « annonce »** (défauts : active, 14 jours avant, Instagram et Facebook, texte de l'IA demandé). Pour chaque concert annoncé
dont la première date tombe dans les `jours + 30` jours, et pour chaque réseau : clé `annonce:c<id>:<canal>`, date prévue =
`max(demain, première date − jours)` à 10 h, titre « Annonce · <titre> ». Si l'option est cochée et l'IA configurée, une tâche de
rédaction est déposée.

**Jamais deux fois** : une occurrence (table `regles_occurrences`) n'est préparée qu'une fois, même si l'action a été supprimée
ensuite. Une action déjà existante pour le même concert et le même réseau vaut l'occurrence.

**Ce qui est créé** : toujours une action au statut `a_preparer`, `origine = regle`. Une règle ne modifie jamais une action
existante, ne programme rien, ne publie rien.

---

## E. Veille : collecte et sources suivies

### E.1 Collecte générale — tâche `veille`

1. Flux d'actualités : chaque recherche × chaque édition, sur la période demandée.
2. Recherche de l'IA sur le web (si demandée) : 8 recherches au plus ; **seules les adresses réellement vues par l'outil de recherche
   sont gardées**.
3. Chaque trouvaille passe par `veille_noter()` : empreinte SHA-1 de l'adresse canonique (sans `www.`, sans paramètres de suivi) ;
   refus si l'empreinte est connue ou si le même titre existe déjà pour le même site.

### E.2 Sources suivies — `pupitre/inclus/veille_sources.php`

Trois types : `flux` (RSS ou Atom), `page` (liens nouveaux), `adresse` (une adresse annoncée, interrogée jusqu'à parution).
30 sources au plus, 12 relevées par tour, 50 secondes de budget par tâche.

- **Intervalle entre deux relevés** : `min(1440, fréquence × 2^min(4, échecs))` minutes. La fréquence vaut 60, 180 (défaut) ou 1 440
  minutes ; l'intervalle double à chaque échec de suite, jusqu'à 16 fois, sans dépasser 24 heures. Un 304 remet les échecs à zéro.
- **Page** : au premier relevé, Pupitre prend des repères et ne signale rien. Ensuite, tout lien nouveau dont le texte ou l'adresse
  porte un mot-clé est signalé ; les 5 premiers sont lus pour leur titre.
- **Adresse annoncée** : une réponse 404, 410 ou 5xx vaut « pas encore là » (ce n'est pas un échec). Elle est tenue pour parue quand
  la page a un titre et un texte d'au moins 400 caractères : signalement, source fermée, mail au compte à prévenir.

---

## F. Import de l'extrait de l'agence

Fichier : `pupitre/inclus/import.php`. L'IA **lit** le document ; le **code** compare ; une **personne** valide.

### F.1 Lecture

Le PDF, le tableur (converti en texte) ou le texte collé est envoyé à l'IA avec la consigne `lecture-extrait.md` et le schéma
`schema_extrait()` (engagements, représentations, programme, solistes). La réponse est contrôlée par `import_controler_reponse()`
(dates et heures valides ; un engagement sans date lisible est écarté). Deux essais au plus, puis l'import passe en `echec`.

### F.2 Rapprochement — `import_comparer()`

Pour chaque représentation lue, parmi les représentations non annulées de l'agenda **à la même date** :

1. **première passe** : l'ensemble correspond **et** (même heure, ou heure absente d'un côté, ou un seul candidat ce jour-là) ;
2. **seconde passe** : l'ensemble correspond.

« L'ensemble correspond » (`ensemble_correspond()`) : l'ensemble de l'extrait (ou son titre) est comparé à l'ensemble et au titre du
concert, à leurs traductions validées, au nom et aux autres noms de la fiche d'annuaire. Tolérance (`noms_proches()`) : égalité après
normalisation (minuscules, sans accents ni ponctuation), ou inclusion de l'un dans l'autre si la chaîne incluse fait **au moins 6
caractères**.

Si rien n'est trouvé : toutes les dates libres du même jour, ou à défaut celles du même ensemble **à 3 jours au plus**, deviennent
des candidats ; la ligne est alors « douteuse », sinon « nouvelle ».

### F.3 Nature de chaque ligne

| Nature | Condition | Décision de départ |
|---|---|---|
| `inchangee` | rapprochée, rien ne diffère | validée d'office |
| `modifiee` | rapprochée, heure ou lieu différents | en attente |
| `programme` | les compositeurs diffèrent (une ligne par concert) | en attente |
| `nouvelle` | aucun rapprochement, aucun candidat | en attente |
| `douteuse` | des candidats possibles | en attente, choix obligatoire |
| `annulee` | le document annonce l'annulation d'une date connue | en attente |
| `disparue` | date de l'agenda absente du document, dans la période couverte | en attente |

Deux limites à connaître : le programme n'est comparé que sur le **dernier mot du nom de chaque compositeur** (un changement d'œuvre
du même compositeur n'est pas vu) ; un extrait dont toutes les lignes sont inchangées reste « à valider ».

### F.4 Règles de non-écrasement

- Rien n'est écrit dans l'agenda avant validation.
- **L'extrait ne vide jamais un champ** : il complète ou remplace, jamais il n'efface.
- Une date validée entre toujours au statut « connue » : elle ne sort jamais d'elle-même sur le site.
- Une ligne « modifiée » ne touche que l'heure et le lieu de la **représentation**, jamais le titre, les textes, les liens, le
  statut, ni les traductions.
- Une date absente du document n'est jamais annulée d'office.

---

## G. Traductions

Fichier : `pupitre/inclus/langues.php`.

- **Écriture transparente** : `bd_inserer()` et `bd_modifier()` envoient d'eux-mêmes une clé `champ_fr` dans la table `traductions`.
- **Deux statuts stockés**, `validee` et `proposee` ; deux états **calculés** à la lecture :

| État | Condition | Sort sur le site |
|---|---|---|
| manquante | pas de ligne, ou texte vide | non : texte de référence |
| proposée | proposée par l'IA, non validée | non : texte de référence |
| à revoir | validée, mais le texte de référence a changé depuis (empreinte MD5 différente) | **oui**, et signalée |
| validée | validée, texte de référence inchangé | oui |

- Changer le texte anglais ne touche pas les traductions : la comparaison d'empreinte se fait à la lecture.
- Une traduction **validée n'est jamais remplacée** par l'IA.
- Proposition par lot (`traductions_proposer()`) : d'abord la reprise, sans IA, d'une traduction déjà validée pour un texte identique ;
  puis l'IA, chaque texte distinct une seule fois, par lots de 30, 400 textes au plus par passage.
- Trois champs ne sont **jamais traduits par lot** (`TRADUCTION_A_LA_MAIN`) : la phrase de l'artiste en ouverture, le mot de l'artiste
  et les citations d'un album, la traduction d'une citation de presse.

---

## H. Alertes

Fichier : `pupitre/inclus/alertes.php`. Les alertes ne sont pas créées par des événements : elles sont **recalculées** entièrement.

- `alertes_calculer()` rend la liste de ce qui devrait être signalé, chaque alerte ayant une clé `type:sujet`.
- `alertes_recalculer()` crée les nouvelles, met à jour les messages, **supprime celles dont la clé n'est plus calculée**, rouvre un
  report arrivé à terme, rouvre une alerte ignorée dont le message a changé.
- Le recalcul a lieu en fin de toute requête qui a modifié des données (drapeau `$GLOBALS['donnees_modifiees']`, posé par
  `journaliser()`), chaque nuit, et par bouton.

Conséquence pour un développeur : **toute écriture qui doit rafraîchir les alertes doit passer par `journaliser()`** ou poser le drapeau.

---

## I. Le site : la nuée

Fichier : `js/nuee.js` (environ 1 400 lignes), exposé en `window.Nuee`. C'est l'animation de l'ouverture : un vol de points.

**Principe : des particules sans état.** Aucune position n'est gardée d'une image à l'autre. La position de chaque point est une
fonction pure de ses graines (un hachage de son numéro) et d'un **squelette** recalculé en JavaScript à chaque image :

```
point = épine(u, t − retard) + repère tordu × section + bruit cohérent + vagues d'attaque
```

- Le squelette est une courbe de **8 nœuds** (Catmull-Rom), évaluée à **4 instants** et rangée dans une texture flottante 32 × 4.
  La queue du vol est en retard de 2,4 s sur la tête.
- **Quatre figures** (`traine`, `masse`, `voile`, `fil`) sont des jeux de paramètres du même squelette. On passe de l'une à l'autre
  par **interpolation des paramètres**, jamais par fondu de deux nuages.
- **Avec une musique analysée**, une figure change à chaque « rupture » de la pièce (au moins 9 s entre deux changements). Le choix
  suit la musique : `masse` pour les graves et l'énergie, `voile` pour les médiums et les aigus, `traine` pour le calme.
- **Sans musique**, un programme autonome déterministe tient lieu d'énergie (trois sinus lents), avec un changement de figure toutes
  les 26 secondes environ.
- Tout est **déterministe** : aucun tirage au hasard à l'exécution. Deux visiteurs voient le même vol au même instant d'un titre.

**Ce que la musique commande** : l'énergie règle la vitesse, le nombre de points, la lumière, la dilatation ; les graves l'épaisseur ;
les médiums la largeur ; les aigus le scintillement ; les attaques déclenchent des vagues de la tête à la queue. Au-dessus d'un seuil
d'énergie, les points gagnent une sphère (« la boule »).

**Rendu en deux passes** : accumulation additive des points dans un tampon de luminance, puis rampe de couleur et tramage. Le canvas
est posé en `mix-blend-mode: lighten`.

**Qualité adaptative du moteur** : au-dessus de 22 ms par image pendant 1,5 s, le nombre de points est réduit de 20 %, puis la
définition ; la remontée se fait sous 14,5 ms pendant 4 s.

**Paramètres** : `js/parametres.js` (15 curseurs, valeurs par défaut du site, plafonds par appareil : 250 000 points sur ordinateur,
60 000 sur tactile). Le panneau de réglage `js/reglages.js` n'est chargé qu'avec `?debug` dans l'adresse ; hors de ce mode, les
réglages mémorisés dans le navigateur ne sont pas lus.

La « grammaire de mouvement » en douze règles qui a guidé la direction artistique est décrite dans
`_archives/phase-hypotheses/hypotheses/BRIEF-COMMUN.md`. Seules quatre règles sont citées par leur numéro dans `nuee.js` ; il n'existe
pas de table de correspondance règle par règle.

---

## J. Le site : analyse d'une bande-son

Outil : `pupitre/outils/analyse-bande-son.py` (Python, bibliothèque standard, ffmpeg). Lancé par la tâche `analyse_son`
(`taches.php:analyse_tache()`). Résultat : `stockage/analyses/<nom>.json`, copié en `data/<nom>.json` à la publication.

**Une seule passe ffmpeg**, à 48 kHz, par trames de 10 ms :

- sonie R128 (`ebur128`) ;
- centroïde spectral (`aspectralstats`) ;
- trois bandes larges (graves sous 250 Hz, médiums de 250 Hz à 2 kHz, aigus au-dessus) mesurées par `astats` ;
- un banc de 18 passe-bandes de 55 Hz à 14 kHz, pour le flux spectral.

**Sept canaux** en sortie, chacun un tableau d'entiers de 0 à 255 à **30 valeurs par seconde** : `energie`, `graves`, `mediums`,
`aigus`, `brillance`, `attaque`, `nouveaute`. Deux listes d'événements : `ruptures` (changements de climat, espacés d'au moins 8 s)
et `attaques`.

**Anticipation** : la valeur écrite à l'instant t est celle de la musique à **t + 0,25 s** (0,05 s pour les attaques). L'animation
part ainsi légèrement avant le son, comme un geste de chef.

Côté site, `js/musique.js` charge ce fichier (`chargerPiste()`), `js/sync.js` tient l'horloge du titre (asservie à
`audio.currentTime`), `js/main.js:composerSources()` mélange le titre courant, le titre sortant, une vidéo sonore et le programme
autonome ; `js/nuee.js` lit le mélange. **Un titre sans analyse se joue quand même** : sa part revient au programme autonome.

---

## K. Le site : musique, vidéos, cadence, replis

Fichier : `js/main.js`.

**Lecteur.** Un seul élément `<audio>`, dont on change la source. Le titre d'ouverture est celui marqué `ouverture`, sinon le premier.
La lecture part d'elle-même si le navigateur l'autorise, sinon au premier geste du visiteur. Les titres s'enchaînent en boucle.
Depuis le 11/12/2026, chaque chargement de page repart du titre d'ouverture, à son début (plus de reprise de position).

**Un geste vaut pour tous les sons** (12/12/2026, `ouvrirSons()`). Chrome et Firefox accordent le son à la page entière au premier
geste ; Safari (ordinateur, iPhone) l'accorde **élément par élément**, à un `<video>` lancé ou chargé pendant un geste. Au premier
clic ou à la première touche qui compte (`navigator.userActivation.isActive`, sinon clic ou touche hors touches muettes), en phase
de capture sur le document, chaque `<video>` de la page est donc « ouvert » une fois : `play()` s'il joue déjà, `play()` puis
`pause()` s'il était en pause en cours de lecture, `load()` s'il n'a pas commencé (son affiche reste). En arrivant plus bas sur une
vidéo sonore, elle part avec son son sans nouveau geste, et la musique se tait (relais ci-dessous). Le même geste rend aussitôt son
son à la vidéo qu'on regarde (`sonAuxVideosVues()`). Demander la musique (bouton de lecture, autre titre) efface le choix « vidéo
muette » de la session (`prefSonVideo`). Essai : `python3 outils/tests-son.py` ; la règle de Safari elle-même ne se vérifie qu'à la
main, sur un vrai Safari et un vrai iPhone.

**Relais musique / vidéo.** Une vidéo sonore visible à moitié au moins, ou un lecteur YouTube chargé, **couvre** la musique : fondu
de 1,5 s puis pause. Quand plus rien ne couvre, la musique reprend où elle en était. Deux niveaux maîtres, réglés par le visiteur et
gardés dans `localStorage` : `pb-volume-musique` et `pb-volume-video`. Sur iPhone et iPad, où un script ne peut pas régler le volume
(détecté en écrivant puis relisant `audio.volume`), il n'y a pas de réglette et les relais se font par pause nette.

**Galeries vidéo.** Quand le premier élément publié d'un bloc est une vidéo, toutes ses vidéos forment une galerie (flèches, points,
cartel). Un seul `<video>` par bloc, une seule vidéo à la fois sur la page.

**Cadence et replis**, du plus riche au plus sobre :

| Situation | Comportement |
|---|---|
| WebGL2 accéléré, 30 images par seconde au moins | nuée complète, défilement adouci (Lenis), animations « lumière » |
| Trois secondes de suite sous 30 images par seconde (gouverneur de `main.js`) | passage en **mode allégé** : pas de Lenis, apparitions en simple fondu, densité de la nuée divisée par deux |
| `?lite=1` | mode allégé demandé |
| Pas de WebGL2, rendu logiciel refusé, ou `?nuee=0` | une **boucle vidéo** du vol remplace la nuée (`assets/media/nuee-boucle.mp4`, fabriquée par `outils/nuee-boucle.py`) |
| « Réduire les animations » du système, ou `?reduit=1` | nuée en image fixe, pas de Lenis, vidéos sans lecture automatique |
| Pas de JavaScript | les zones statiques : textes, photos, agenda en liste |

`?debug` (ou `#debug`) ajoute au pied de page la pause de l'animation, le panneau de réglage et le bouton de version allégée.
Hors de ce mode, aucun bouton de pause n'est offert au visiteur.

**Défilement.** Lenis (ordinateur seulement) et l'horloge de GSAP. Le bouton « Scroll » mène à la section suivante. Il n'y a plus
d'aimantation : la page ne défile jamais d'elle-même.

---

## L. Le site : agenda, citations, langue

**Agenda** (`js/agenda.js`). Une représentation est passée si sa date est antérieure à la **date locale du navigateur** ; l'heure
n'entre pas en compte et aucun fuseau n'est converti. Un événement est passé quand il n'a plus aucune date à venir. L'accueil montre
4 fiches « à l'affiche », puis un tableau par mois. `concerts.html` montre tout, avec recherche et filtres. Une série ou une tournée
reste une seule fiche.

**Citations de l'ouverture** (`js/sections.js:rendreCitations()`). Dans l'ordre : la phrase de l'artiste (si `SITE.citations.phrase`
n'est pas `false` et si un texte existe), puis la citation principale de chaque article marqué `une`, dans sa langue d'origine.
Rotation toutes les `SITE.citations.duree` secondes, en fondu ; pause au survol, au focus et onglet caché. Une seule entrée : elle
reste fixe. Aucune : la zone est vide.

**Langue** (`js/contenu.js`). Trois couches, la dernière gagne : le dictionnaire de secours du script, `data/libelles.js`,
`data/textes.js`. Un élément `data-t="clé"` reçoit son texte ; `data-t-attr="attribut:clé"` règle un attribut. Tant que la langue
choisie diffère de celle du HTML statique, les textes sont masqués jusqu'au rendu (4 s au plus).

---

## M. Logos des médias de la revue de presse (version 1.8, 12/12/2026)

Fichiers : `pupitre/inclus/logos.php` (son en-tête dit l'essentiel), `pupitre/inclus/ia_fichiers.php` (API des fichiers et
exécution de code) ; tâche de fond `logo_media` ; contrôles `php pupitre/tests/logos.php` et `recette.py logos`.

**Principe (décision du 12/12/2026).** Le fichier du logo est **produit par l'IA**, pas par Pupitre. La commande de l'équipe est
reprise mot pour mot dans la consigne `logo-generation.md` : « retrouver le logo du média et le traiter pour le fournir au format
800 × 450 px en monochrome blanc, PNG transparent ; le fichier porte le nom du média, en minuscules, sans accent ni espace ».
Pupitre retrouve et télécharge les images (le bac à sable de l'IA n'a pas d'accès à Internet), contrôle le fichier rendu, le range.
Il ne dessine rien : une première version (matin du 12/12) convertissait elle-même l'image avec GD ; elle a été retirée.

**Format.** Tous les logos : PNG de 800 × 450 (`LOGO_TOILE`), dessin blanc sur fond transparent, centré dans 760 × 340 (`LOGO_UTILE`).

**Déclenchement.** `logo_media_demander()` dépose la tâche quand un article fait entrer un nouveau média dans l'annuaire
(`pages/presse/article.php` : premier article du média ; `presse_importer()` : médias créés par l'import), pour un média sans logo,
si l'IA est configurée (`logo_media_cherchable()`), s'il n'y a pas déjà une recherche en attente pour lui. Le bouton « Chercher son
logo » de la fiche dépose la même tâche (`remplacer` : un logo proposé et pas encore validé est remplacé).

**1. Retrouver : les candidats** (`logo_media_chercher()`), triés par poids ; les quatre premiers qui se téléchargent sont gardés
(`logo_sources_reunir()` : PNG, JPEG, WebP ou GIF de 3 Mo au plus, de 48 × 12 à 7 500 px ; doublons écartés par empreinte) :

| Poids | Source | Fonction |
|---|---|---|
| 95 | logo de l'entrée Wikidata (P154), **seulement si** son site officiel (P856) a le même hôte que le site de la fiche ; l'image vient de Wikimedia Commons, rendue en PNG de 1600 px (`Special:FilePath`) | `logo_wikidata()` |
| 90 | `logo` déclaré dans les données structurées (JSON-LD) du site ou du dernier article du média | `logo_candidats_page()` |
| 75 / 60 | image « logo » de l'en-tête / de la page, **qui porte le nom du média ou de son site, ou qui mène à l'accueil** | idem |
| 55 / 45 | adresse trouvée par l'IA sur le web (confiance haute / moyenne) : seulement si rien ne s'est téléchargé, ou si l'IA a refusé toutes les images | `logo_ia_chercher()` |
| 40 | image « logo » sans lien certain avec le média | `logo_candidats_page()` |
| 30 | icône du site (`apple-touch-icon`) | idem |

Une image « logo » prise dans un lien vers un autre site est écartée (c'est le logo d'un autre). Le poids ne sert qu'à l'ordre :
c'est l'IA, qui voit les images, qui dit laquelle est le logo du média.

**SVG.** Le bac à sable de l'IA n'a pas de quoi dessiner du vectoriel. Un SVG est donc dessiné en PNG par Pupitre avant d'être
confié à l'IA, si le serveur a Imagick ou `rsvg-convert` (`logo_svg_moyen()` ; `qlmanage` sur un poste de développement macOS) et
s'il ne contient qu'un dessin (`logo_svg_sur()` : ni script, ni objet étranger, ni ressource externe). Sinon il part tel quel (400 Ko
au plus), sans être montré, et la consigne dit à l'IA de l'écarter si elle ne sait pas le dessiner fidèlement.

**2. Traiter : la production par l'IA** (`logo_ia_generer()`).

1. Chaque image est déposée dans l'API des fichiers (`ia_fichier_deposer()`, une heure de vie au plus) sous le nom `source-N.ext`.
2. Un message : le nom du média, son site, le nom exact du fichier à produire (`logo_nom_fichier()` : « Le Monde » → `le-monde.png`,
   « Colin's Column » → `colins-column.png`), la provenance de chaque source ; puis, par source, un bloc `image` (l'IA la voit) et un
   bloc `container_upload` (elle la trouve dans son bac à sable). Outil : `code_execution_20260521` (`ia_executer()`).
3. L'IA choisit la source, écrit et lance son code (Python, Pillow, numpy), écrit `<nom>.png` et `apercu.png` à la racine de
   `$OUTPUT_DIR`, et termine par un JSON `{fichier, source, cadre, agrandissement, raison}` ; `fichier: null` si aucune source ne
   convient (refus motivé).
4. Pupitre relève les fichiers produits dans les résultats d'outil de la réponse (`ia_fichiers_produits()`), les reconnaît à leur nom
   (`GET /v1/files/{id}`), télécharge le logo (`GET /v1/files/{id}/content`).

**3. Contrôler** (`logo_controler()`, sans retouche). Toujours : signature et en-tête du PNG (`logo_png_lire()`, sans GD), 800 × 450,
présence d'une transparence, 1,5 Mo au plus. Avec GD, pixel par pixel : 25 % au moins de pixels transparents ; un dessin (0,3 % au
moins de pixels visibles) ; 1 % au plus de pixels bien opaques qui ne sont pas blancs ; la boîte du dessin tient dans la zone utile
(4 px de tolérance), en couvre 92 % de la largeur ou de la hauteur, est centrée à 8 px près ; moins de 93 % de la boîte est pleine
(sinon c'est un aplat). Le cadre relevé est gardé (`medias.cadre`).

**4. Le regard de l'IA.** Un PNG blanc et transparent ne se voit pas : Pupitre pose le fichier sur le fond du site (`logo_apercu()`,
#070A16 ; sans GD, l'aperçu que l'IA a produit elle-même) et le renvoie à l'IA, dans la même conversation et le même bac à sable
(`container` de la première réponse), avec ce que le contrôle a relevé. Elle confirme (aucun fichier nouveau), corrige (nouveaux
fichiers, recontrôlés), ou renonce. **Trois échanges au plus.** Est rangé le dernier fichier qui a passé le contrôle ; s'il n'y en a
pas, rien n'est rangé. Un tour mis en pause par l'API (`pause_turn`) est repris tel quel, cinq fois au plus. Dans tous les cas, les
fichiers déposés et produits sont supprimés de l'API (`ia_fichier_supprimer()`, bloc `finally`).

**Rangement.** Le fichier entre **tel quel** dans `stockage/medias/` sous le nom du média (suffixe `-2`… si le nom est pris ; le logo
proposé qu'il remplace est retiré d'abord et lui laisse son nom) ; la ligne `medias` porte `droits_valides = 0`,
`origine = 'logo_ia'`, `cadre` et, dans `droits`, l'image d'origine retenue ; `annuaire.logo_id` pointe dessus.
`media_publiable()` le retient hors du site jusqu'à `logo_valider()` ; `logo_refuser()` le détache et le supprime. Le PNG rendu par
l'API porte une signature de provenance (Content Credentials, C2PA) : elle est laissée.

**Mesures du 12/12/2026** (`claude-opus-5-5`, effort moyen). « Le Figaro » : quatre sources, logo de Wikidata retenu, deux appels,
36 923 jetons en entrée, 2 093 en sortie, 73 s. « Seen and Heard International » : seule source, l'icône « S&H » du site, refusée
par l'IA (ce n'est pas le logotype ; la première version, sans ce regard, l'avait retenue), recherche sur le web sans résultat,
40 314 et 2 024 jetons, 65 s : aucun logo, le site écrit le nom.

**Sur le site.** `export_presse()` ajoute `logoCadre` `[x, y, l, h, L, H]` ; `js/sections.js` et `repli_presse()` écrivent
`.article__logo--cadre` avec ces six nombres en variables CSS ; `css/site.css` rogne l'image à la boîte, aligne le logo à gauche et
borne sa hauteur et sa largeur pour que les logos aient un poids voisin.

**Logos fournis.** `logos_dossier_rattacher()` inscrit les fichiers de `assets/presse/logos_media/` (`medias.chemin_site`, rien
n'est copié) et les rattache au média du même nom, comparé sur ses lettres et chiffres seuls ; tenus pour validés.

**Sans GD.** `logo_gd()` faux : le contrôle du fichier rendu se limite à l'en-tête du PNG, l'IA regarde l'aperçu qu'elle a produit,
le cadre est celui qu'elle déclare (vérifié : dans la toile). Le cadre d'un logo fourni se lit dans
`assets/presse/logos_media/cadres.json` (`logo_cadre_releve()`), relevé d'avance par `php pupitre/outils/logos-cadres.php` ; le
cadre d'un logo déposé à la main reste vide, et sera calculé le jour où GD sera là.