# 05 — Rôle de l'IA

## 1. Le principe : l'IA propose, une personne valide

C'est la règle écrite en tête de `pupitre/inclus/ia.php`, et tenue par construction dans le code :

- **Aucune sortie de l'IA n'atteint le site ni un réseau social sans un geste humain.** Chaque résultat arrive dans un état
  d'attente : « à valider », « proposée », « proposé », « à lire », ou un fichier d'attente.
- **Pupitre ne publie rien sur les réseaux** : il n'envoie rien à Metricool (chapitre 02).
- **Tout reste faisable à la main.** Sans clé d'API, les boutons de l'IA sont désactivés et chaque écran fonctionne.
- **Il n'y a aucune IA sur le site public** : le site ne fait aucun appel à un modèle. Les traductions qu'il affiche viennent des
  fichiers écrits par Pupitre, après validation.

Le modèle employé est Claude, par l'API d'Anthropic (contrat technique au chapitre 02, § B.1). Modèle par défaut : `claude-opus-5-5`,
réglable par `ANTHROPIC_MODELE`.

## 2. Architecture

| Élément | Fichier | Rôle |
|---|---|---|
| Appel simple | `pupitre/inclus/ia.php:ia_appeler()` | seul point d'appel hors recherche web |
| Sortie contrôlée | `pupitre/inclus/ia_services.php:ia_structure()` | sortie contrainte par un schéma JSON, contrôle par le programme, **une** relance |
| Recherche sur le web | `pupitre/inclus/ia_recherche.php:ia_chercher()` | appel avec l'outil de recherche du modèle |
| Consignes | `pupitre/inclus/consignes/*.md` | une consigne par service, lue par `ia_consignes()` |
| File d'exécution | table `taches`, `pupitre/inclus/taches.php` | presque tous les appels sont des tâches de fond |
| Journal | table `appels_ia` | jetons, durée, résultat ; jamais le contenu |

**Modifier le comportement d'un service**, c'est le plus souvent modifier son fichier de consigne. **Modifier ce qu'il rend**, c'est
modifier son schéma et le contrôle qui le suit.

## 3. Les douze services

| # | Service | Tâche | Déclenché par | Recherche web |
|---|---|---|---|---|
| 1 | Lecture de l'extrait de l'agence | `import_lecture` | une personne (dépôt d'un document) | non |
| 2 | Lecture d'un article de presse | `article_lecture` | une personne | non |
| 3 | Traduction | `traduction` | une personne | non |
| 4 | Géolocalisation d'une ville | (dans la requête) | une personne | non |
| 5 | Texte d'une publication de réseau | `publication_redaction` | une personne, **ou une règle de préparation** | non |
| 6 | Complément d'un visuel (texte alternatif, cadrage) | `visuel_completer` | une personne | non |
| 7 | Comptes de réseaux des parties prenantes | `annuaire_completer` | une personne | oui (4 recherches par fiche) |
| 8 | Informations sur un concert ou un album | `objet_infos` | une personne (case cochée par défaut à la création) | oui (6 recherches) |
| 9 | Veille par recherche | `veille` | **la nuit, le lundi et le jeudi**, ou une personne | oui (8 recherches) |
| 10 | Ton d'un article (positif, neutre, négatif) | `ton_analyse` | une personne, pour un élément ou une sélection | non |
| 11 | Recherche du logo d'un média | `logo_media` | **l'entrée d'un nouveau média par un article**, ou une personne | oui (3 recherches), seulement si Pupitre n'a rien pu télécharger, ou si l'IA a refusé toutes les images |
| 12 | **Production du logo** : l'IA choisit l'image et fabrique elle-même le fichier, par du code lancé dans son bac à sable | `logo_media` | idem | non (exécution de code, API des fichiers) |

Trois services tournent **sans geste humain immédiat** : la rédaction d'une annonce par une règle de préparation (si le
pilote a activé la règle et son option), la veille de nuit, et la recherche du logo d'un nouveau média (version 1.8). Dans les
trois cas, le résultat attend une personne.

### 3.1 Lecture de l'extrait de l'agence

| | |
|---|---|
| Code | `pupitre/inclus/import.php:import_tache()` ; consigne `lecture-extrait.md` |
| Envoyé | le document entier : PDF (30 Mo au plus), tableur converti en texte, ou texte collé |
| Consigne | transcrire fidèlement, ne rien inventer, garder les dates telles qu'écrites, ne pas convertir les fuseaux, ne rendre que les représentations publiques, ne pas recopier les remarques internes |
| Rendu | engagements, représentations, programme, solistes (`schema_extrait()`) |
| Contrôle | dates et heures valides ; un engagement sans date lisible est écarté ; deux essais, puis échec |
| Ce que l'IA ne fait pas | **comparer avec l'agenda** : c'est le code qui le fait (`import_comparer()`, chapitre 03) |
| Statut du résultat | import « à valider », ligne par ligne |
| Geste humain | valider, corriger ou refuser chaque ligne. Une date validée entre « connue » : elle ne sort pas sur le site sans une annonce |

**Donnée sensible** : le document de l'agence peut contenir des informations internes (cachets, voyages, contrats). La consigne
interdit de les recopier, mais **elles sont transmises au modèle**. Le contenu n'est écrit dans aucun journal.

### 3.2 Lecture d'un article de presse

| | |
|---|---|
| Code | `pupitre/inclus/ia_services.php:article_lire_source()` ; consigne `lecture-article.md` |
| Avant l'IA | Pupitre récupère la page lui-même (`page_recuperer()`) et lit ses métadonnées sans IA (`page_analyser()`) |
| Envoyé | nom de l'artiste, langues du site, métadonnées, liste des concerts et albums connus, texte de l'article |
| Rendu | titre, média, auteur, date, chapeau, résumé, 3 à 6 citations, liens vers concerts et albums, incertitudes |
| Contrôle | les métadonnées de la page l'emportent sur l'IA ; **toute citation absente mot pour mot du texte est écartée** ; liens seulement vers des concerts et albums existants |
| Statut du résultat | formulaire prérempli, **rien n'est enregistré** ; citations marquées « à vérifier » ; traductions « proposées » |
| Geste humain | relire chaque champ, choisir les citations, créer l'article, valider les traductions |

### 3.3 Traduction

| | |
|---|---|
| Code | `ia_services.php:ia_traduire()`, `traductions_proposer()` ; consigne `traduction.md` |
| Envoyé | langue source, langue cible, liste de textes avec leur contexte |
| Consigne | fidèle ; noms propres non traduits ; titres d'œuvres selon l'usage ; italiques et variables conservés ; typographie de la langue cible |
| Avant l'IA | reprise d'une traduction déjà validée pour un texte identique |
| Statut du résultat | traduction `proposee` |
| Geste humain | valider (case « valider cette proposition »). **Seule une traduction validée sort sur le site** |

Trois champs ne sont **jamais traduits par lot**, parce qu'ils portent une parole : la phrase de l'artiste en ouverture, le mot de
l'artiste et les citations d'un album, la traduction d'une citation de presse.

### 3.4 Géolocalisation d'une ville

Envoyé : nom de l'orchestre, ville, pays. Rendu : latitude et longitude. **Rien n'est enregistré** : les coordonnées reviennent à
l'écran avec la mention « à vérifier sur la carte ». L'IA n'est appelée que si Pupitre ne connaît pas déjà les coordonnées.

### 3.5 Texte d'une publication de réseau

| | |
|---|---|
| Code | `pupitre/inclus/regles.php:publication_rediger()` ; consigne `publication-reseau.md`, complétée par la consigne du modèle de publication |
| Envoyé | réseau, artiste, dates, texte de départ de l'équipe, fiches des concerts (programme, solistes, liens), extraits de presse pour un « retour », comptes **vérifiés seulement**, mots-dièse |
| Consigne | en anglais ; les faits donnés et eux seuls ; ni superlatif ni emoji ; 5 mots-dièse au plus ; longueur selon le réseau |
| Statut du résultat | colonne `proposition`, **jamais** le texte de l'action |
| Geste humain | « Reprendre ce texte » ou « Écarter », puis relire, programmer dans Metricool, passer l'action à « programmée » |
| Si l'IA échoue | le texte de repli du modèle est posé, à compléter |

### 3.6 Complément d'un visuel

Envoyé : l'image (4,5 Mo au plus ; pour une vidéo, son image d'attente), le nom de l'artiste, le texte alternatif actuel. Rendu : un
texte alternatif en anglais de 60 à 140 caractères et deux points de cadrage. Résultat rangé dans un fichier d'attente ; la personne
clique « reprendre » ou « écarter ». Consigne : seul le chef peut être nommé.

### 3.7 Comptes de réseaux des parties prenantes

Envoyé : nom, catégorie, ville, pays, site et comptes déjà connus (pas les contacts de la fiche). Consigne : comptes officiels
seulement, jamais d'adresse devinée, **source obligatoire**. Contrôle : réseau connu, confiance haute ou moyenne, source valide, pas de
doublon. Résultat : compte à l'état `propose`. **Seul un compte passé à `verifie` par une personne** est employé dans une publication.

### 3.8 Informations sur un concert ou un album

Envoyé : la fiche telle qu'elle est et la liste de ce qui manque. Consigne : rien sans source lue à l'instant, rien pour un champ
déjà rempli. Résultat : table `propositions_ia`, état `propose`, chaque proposition avec sa source. Geste humain : cocher puis
« Reprendre » ou « Écarter ». **Ce qui a été saisi entre-temps n'est jamais écrasé.** Une proposition écartée n'est pas reproposée.

Depuis la version 1.6, la même recherche se demande **en masse** depuis la liste des concerts (cases à cocher, « Enrichir avec
l'IA ») : une tâche par concert, huit concerts au plus par envoi, soit au plus 48 recherches sur le web par envoi. Le geste humain
ne change pas : chaque fiche se relit une à une. Une fiche dont des propositions attendent n'est pas recherchée de nouveau en
masse, pour ne pas remplacer ce qui n'a pas été lu.

### 3.9 Veille par recherche

Envoyé : nom de l'artiste, période, langues, recherches de l'équipe, 12 concerts au plus, les 60 dernières adresses déjà signalées.
Contrôle : **seules les adresses réellement vues par l'outil de recherche sont gardées**. Résultat : signalements « à lire ».

### 3.10 Ton d'un article (version 1.5)

| | |
|---|---|
| Code | `pupitre/inclus/ton.php:ton_analyser()` ; consigne `ton.md` |
| Sur quoi | un signalement de la veille, ou un article de la revue de presse ; un par un ou par sélection (80 au plus, lots de 8) |
| Envoyé | nom de l'artiste ; pour chaque élément : titre, média, langue, et le texte dont Pupitre dispose (chapeau, résumé, citations, texte source ; pour un signalement, son extrait, et la page relue si l'extrait est trop court) |
| Consigne | le ton **à l'égard de l'artiste**, pas l'humeur du texte ; trois valeurs seulement ; un article mêlé prend le ton qui domine ; sans matière : « neutre », confiance faible ; une phrase de raison |
| Rendu | par élément : `ton`, `confiance`, `raison` |
| Contrôle | une analyse par clé demandée ; ton parmi les trois ; une clé non demandée est ignorée |
| Statut du résultat | posé sur l'élément, **marqué « (IA) »**, avec sa raison ; c'est un classement interne, il ne sort pas sur le site |
| Geste humain | corriger d'un geste. **Un ton posé à la main n'est jamais remplacé par l'IA** |

### 3.11 Recherche du logo d'un média (version 1.8)

| | |
|---|---|
| Code | `pupitre/inclus/logos.php:logo_ia_chercher()` ; consigne `logo-media.md` ; recherche web, 3 recherches, effort bas |
| Quand | seulement si Pupitre n'a rien pu télécharger par ses propres moyens (Wikidata, site du média : chap. 03, § M), ou si l'IA a jugé qu'aucune des images confiées n'est le logo du média |
| Envoyé | le nom du média, ses autres noms, son site, son pays, sa langue. **Rien sur l'artiste** |
| Rendu | `logos[]` : `adresse` d'une image, `source` (la page où elle a été vue), `confiance` ; `remarques` |
| Contrôle | adresses valides seulement ; confiance « haute » ou « moyenne » ; quatre au plus ; une adresse de Wikimedia est ramenée à son rendu PNG ; l'image est ensuite téléchargée par Pupitre et confiée à l'IA (§ 3.12) |

### 3.12 Production du logo par l'IA (version 1.8, 12/12/2026)

Le seul service où l'IA **fabrique un fichier**. Décision du 12/12/2026 : « la génération du logo doit être demandée à l'IA, pas
produite par l'appli ».

| | |
|---|---|
| Code | `logo_ia_generer()` ; `inclus/ia_fichiers.php` : `ia_fichier_deposer()`, `ia_executer()`, `ia_fichier_telecharger()`, `ia_fichier_supprimer()` ; consigne `logo-generation.md` ; effort moyen ; réponse non diffusée |
| Briques de l'API | API des fichiers (`/v1/files`) et outil « exécution de code » (`code_execution_20260521`), toutes deux hors bêta. Le code tourne dans un bac à sable chez Anthropic : Python, Pillow, numpy ; **ni Internet, ni installation de paquets** |
| Envoyé | le nom du média, son site, le nom du fichier à produire ; quatre images au plus (montrées, et déposées dans le bac à sable), avec leur provenance. **Rien sur l'artiste** |
| Consigne | la commande de l'équipe, mot pour mot ; choisir l'image qui est le logo de CE média (le logotype, pas une icône ni le logo d'un autre) ; la traiter sans rien redessiner ni recomposer ; fond transparent, dessin blanc pur, bords lissés, creux gardés ; 800 × 450, dessin dans 760 × 340, centré ; ne rien rendre dans le doute |
| Rendu | les fichiers `<nom-du-média>.png` et `apercu.png`, et un JSON `{fichier, source, cadre, agrandissement, raison}` ; `fichier: null` = refus motivé |
| Contrôle | `logo_controler()` : format, transparence, blanc, cadrage (chap. 03, § M). Puis Pupitre montre le fichier à l'IA sur le fond sombre du site : elle le confirme ou le corrige. Trois échanges au plus ; un fichier non conforme n'est jamais rangé ; Pupitre ne retouche pas le fichier |
| Ce qui reste chez Anthropic | rien : sources et fichiers produits sont supprimés de l'API à la fin de chaque recherche, y compris en cas d'échec (vérifié le 12/12 : liste vide après les essais) |
| Statut du résultat | le logo est **proposé** : dans la médiathèque avec ses droits « à confirmer », rattaché à la fiche, **hors du site** ; la raison de l'IA est dans le message de la tâche |
| Geste humain | carte « Logo » de la fiche : « Valider ce logo », « Refuser », « Chercher de nouveau ». Le tableau de bord liste les logos à valider |
| Sans clé | pas de recherche automatique : le bouton est grisé, rien ne part à l'entrée d'un nouveau média ; les logos se déposent à la main |
| Coût mesuré | un logo produit : 2 appels, environ 37 000 jetons en entrée et 2 100 en sortie, 73 s, soit environ 0,19 $ (`claude-opus-5-5`, 4 $ / 20 $ le million au 12/12/2026) ; le temps de bac à sable est compté à part par Anthropic (1 550 heures offertes par mois) |

## 4. Garde-fous transverses

| Garde-fou | Comment il est tenu |
|---|---|
| L'IA ne publie jamais | tout résultat arrive dans un état d'attente ; Pupitre n'a aucun appel d'écriture vers un réseau |
| L'IA ne modifie pas une citation | contrôle mot pour mot (`presse.php:citation_dans_texte()`) |
| La parole de l'artiste n'est pas traduite d'office | `TRADUCTION_A_LA_MAIN` (`ia_services.php`) |
| Une traduction validée n'est jamais remplacée | `langues.php:traduction_poser()` |
| Rien de saisi n'est écrasé | les services 7 et 8 ne proposent que ce qui manque ; le service 10 laisse un ton posé à la main |
| Une adresse inventée ne passe pas | source obligatoire (7, 8) ; adresse vue par la recherche (9) |
| Un texte externe ne commande pas l'IA | chaque consigne dit que le contenu fourni est une donnée, pas une instruction ; les balises d'encadrement sont retirées du texte avant envoi |
| La clé ne part pas ailleurs | `ia_adresse()` n'accepte qu'une fausse API locale |
| D'abord sans IA | coordonnées connues, traductions déjà validées, métadonnées de la page |

**Une limite à connaître** : une citation de presse venue de l'IA est marquée « à vérifier », et une alerte la signale tant qu'elle
l'est sur un article publié. Mais **l'export ne filtre pas sur cette marque** : si l'article est publié avec sa citation non
vérifiée, elle sort sur le site. Le garde-fou réel est le contrôle mot pour mot fait à la lecture.

## 5. Données envoyées au modèle

| Service | Données personnelles ou sensibles possibles |
|---|---|
| Extrait de l'agence | document interne entier |
| Article de presse | nom du journaliste, personnes citées (données publiques) |
| Publication, informations, veille | noms d'artistes et d'institutions (données publiques) |
| Visuel | une photographie, qui peut montrer des personnes |
| Comptes des parties prenantes | noms d'institutions et d'artistes ; pas leurs contacts |

Ne sont **jamais** envoyés : les comptes de Pupitre, les adresses des inscrits à la lettre, les contacts de l'annuaire, les mails.

## 6. Sans clé, ou en cas d'erreur

- Sans clé : boutons désactivés, message « L'IA n'est pas configurée ».
- Replis : lecture d'article limitée aux métadonnées de la page ; publication avec le texte de repli du modèle ; veille limitée aux
  flux d'actualités.
- Un refus du modèle ou une réponse coupée sont traités comme des échecs, avec un message lisible.
- Deux réponses de suite qui ne passent pas le contrôle : « Rien n'a été retenu : faites-le à la main, ou réessayez. »
- **Une tâche en échec n'est pas relancée d'elle-même.**

## 7. Suivi de la consommation

- La table `appels_ia` garde, pour chaque appel : l'objet, le modèle, les jetons d'entrée et de sortie, la durée, le résultat. Les 20
  derniers appels sont visibles par le pilote sur l'écran « Journal ».
- **Écran « Consommation de l'IA »** (Administration, pilotes seulement ; version 1.5) : appels, jetons lus et écrits, recherches
  sur le web, par mois, service, modèle et jour ; les appels en échec ; les douze derniers mois ; un export CSV.
- **Le coût est une estimation** : Pupitre ne connaît aucun prix. Le pilote saisit les tarifs de son fournisseur (par modèle, plus
  le prix des recherches) et, s'il le veut, un budget mensuel affiché en jauge. **Aucun appel n'est bloqué par ce budget** : le
  seul plafond réel est celui réglé sur la console du fournisseur. Les bornes de Pupitre restent techniques : nombre de recherches
  par appel (4, 6 ou 8), 400 textes par passage de traduction, 12 fiches par lot, deux nuits par semaine pour la veille, 30 Mo
  pour un PDF, 4,5 Mo pour une image.
- La table `appels_ia` n'est jamais purgée.

Pour surveiller la dépense, deux leviers existent sans rien coder : la console d'Anthropic (limites par clé), et les réglages qui
déclenchent l'IA sans geste humain (option « texte de l'IA » de la règle d'annonce ; recherches de la veille).

## 8. Ajouter ou modifier un service

1. Écrire la consigne dans `pupitre/inclus/consignes/<nom>.md`. Y dire que le contenu fourni est une donnée.
2. Écrire le schéma JSON de la réponse et le **contrôle PHP** de ce qui revient : c'est lui le garde-fou, pas la consigne.
3. Passer par `ia_structure()` (ou `ia_chercher()` pour une recherche), jamais par un appel cURL neuf.
4. En faire une tâche de fond : une entrée dans `TACHES` (`taches.php`) et une fonction de traitement.
5. **Ranger le résultat dans un état d'attente**, et prévoir le geste humain qui le reprend ou l'écarte.
6. Prévoir l'écran sans IA (bouton désactivé, saisie à la main).
7. Éprouver sur la copie de répétition avec la fausse API (`pupitre/tests/faux-services.py`), pas avec la vraie clé.
