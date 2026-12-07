# Approche technique — profil Agent, workflow de publication, espaces médias, périodes d'activité

Date : 07/12/2026. État de départ : Pupitre 1.6, 22 migrations, dépôt `main` à `6f87f52`.
Cible : Pupitre 1.7, migration 023. Ce document formalise les choix avant le code ; la réalisation suit dans le même lot.

## 1. Ce que l'existant apporte déjà

| Besoin du cahier | Ce qui existe | Réemploi |
|---|---|---|
| Rôles et droits | `inclus/droits.php` : `ROLES`, `DROITS` (droit → rôles), `role_peut()` ; `peut()` / `exiger_droit()` dans `inclus/connexion.php` ; chaque page de `index.php` porte son droit (`PAGES`), chaque action POST passe par `verifier_csrf()` | Ajouter le rôle et ses droits dans ce seul fichier ; les contrôles serveur sont déjà systématiques |
| Menu adapté | `inclus/navigation.php` : `NAVIGATION` filtrée par `peut()` | Une constante `NAVIGATION_AGENT` (quatre sections), choisie selon le rôle |
| Indicateurs du lundi | `inclus/point_equipe.php` : `point_donnees()` (dates des prochains mois, publications prévues, vigilance) | Le tableau de bord de l'agent lit `point_donnees()` : mêmes chiffres que le mail |
| Visibilité d'un concert | `concerts.publie` (0/1) + statut de chaque date (`representations.statut`, seules « annoncée » et « publiée » sortent : `STATUTS_SUR_LE_SITE`) ; `export_agenda()`, `concert_sur_le_site()` | Le statut de publication à quatre valeurs devient la commande ; `publie` est maintenu en miroir pour tout le code qui le lit |
| Traçabilité | `journaliser()` (compte, date, avant/après), `journal_objet()`, carte « Journal » de la fiche | Chaque changement de statut y passe |
| Actions en masse | `form.lot[data-lot]` + `data-cocher` + `[data-lot-compte]` (`ressources/js/pupitre.js`), action `lot` de `pages/agenda/liste.php` | Nouvelles valeurs de `quoi` sur le même formulaire |
| Tâches planifiées | `travaux_reguliers()` (cron, et ouverture du tableau de bord sur un poste sans cron) | Une clé de plus : les publications programmées arrivées à échéance |
| Espaces de dépôt | `inclus/depot.php` : `depot_de_concert($id, true)` (idempotent : une zone par concert), `depot_adresse()`, `depot_ouvert()`, `depots_lister()`, `DEPOT_TEXTES` ; page publique `depot.php?z=` par jeton, qui ne montre que les fichiers de sa zone | « Générer un espace » = `depot_de_concert($id, true)` ; aucune nouvelle table |
| Agenda du site | `data/agenda.js` (`export_agenda()`), `js/agenda.js` (`calculer()`, fiches, tableaux), `repli_agenda()` sans JavaScript, libellés `libelles` + `data/libelles.js` + secours dans `js/contenu.js` et `LIBELLES_SITE` | Une clé `periodes` de plus dans les données ; `calculer()` ne lisait que `evenements` : rétrocompatible |
| Traductions | `TRADUISIBLES` / `SECTIONS_TRADUCTION`, `champ_tr()`, `recu_tr()`, `multi()` | La table `periodes` s'y inscrit comme `concerts` |

## 2. Profil « Agent »

- `ROLES` : `agent => 'Agent'` ; `comptes.role` est un ENUM : la migration 023 l'élargit (défaire : les agents redeviennent éditeurs, puis l'ENUM est resserré).
- Droits (tous vérifiés côté serveur par `exiger_droit()` et `peut()`) :
  - **ouverts à l'agent** : `agenda` (concerts, périodes), `annuaire`, nouveaux droits `depots` (zones de dépôt : ouvrir, fermer, inviter, voir les fichiers ; écran « Espaces médias »), `agent` (son tableau de bord) et `aide` (mode d'emploi, nouveautés, recherche) ;
  - **fermés** : `bord`, `contenus`, `medias`, `import`, `communication`, `site.voir`, `site.publier`, `journal`, `reglages`, `comptes`, `artiste.*`.
- Pages : `agent` (tableau de bord de l'agent), `espaces`, `periodes`, `periode` ; `depot` (fichiers d'une zone) et `depots` passent au droit `depots` (le menu de la communication garde son entrée sous `communication`). `aide`, `versions`, `recherche` passent au droit `aide`.
- Connexion : l'agent entre par mot de passe comme l'agence (`connecter_par_mot_de_passe()` ne refuse que l'artiste). Page d'accueil selon le rôle dans `index.php`.
- Sur la fiche d'un concert, ce qui relève du pilotage éditorial reste masqué à l'agent : carte « Communication », infos de l'IA (`peut('contenus')`), import.
- Tableau de bord de l'agent (`pages/agent.php`) : tuiles (concerts à venir, à valider, sous embargo, publications programmées, espaces ouverts), « Prochains concerts » par mois (`point_donnees()`), « À valider » avec validation en masse, « Sous embargo et publications programmées », « Espaces médias ». `travaux_reguliers()` est appelé à l'ouverture (publications programmées sur un poste sans cron).

## 3. Workflow de validation et de publication des concerts

### Modèle
- `concerts.publication ENUM('a_valider','publie','embargo','non_publie')` et `concerts.publier_le DATETIME NULL` (migration 023).
- `concerts.publie` est **conservé et tenu en miroir** (`publie = 1 ⇔ publication = 'publie'`) : `export_agenda()`, `concert_sur_le_site()`, `point_donnees()`, la liste, la fiche continuent de fonctionner ; l'export et `concert_sur_le_site()` filtrent explicitement sur `publication = 'publie'`.
- Reprise : `publie = 1 → 'publie'`, `publie = 0 → 'non_publie'`. **Aucune visibilité ne change** : ce qui sortait sort, ce qui ne sortait pas ne sort pas (base locale du 07/12 : 18 concerts, tous `publie = 1`, 30 dates toutes « publiée »).
- Les statuts des dates (connue, embargo, annoncée, publiée, annulée) demeurent : ils gèrent le détail date par date (une date annulée, une date encore sous embargo dans une série). Le statut du concert est la commande d'ensemble ; le statut des dates, le détail.

### Transitions (`concert_publication_changer($id, $statut, ['publier_le' => …])`)
- « Valider et publier » / « Publier » → `publie`. Si **aucune** date du concert n'est annoncée ni publiée, ses dates « connues » passent à « annoncée » (sans quoi « Publié » ne ferait rien paraître) ; le lien source manquant est repris de la page de l'organisateur, sinon l'alerte « annoncée sans lien source » le signale. Si des dates sont déjà annoncées, les autres ne sont pas touchées (mélange voulu).
- « Refuser » / « Ne pas publier » → `non_publie` (volontairement masqué). « Dépublier » = la même transition depuis `publie`.
- « Mettre sous embargo » → `embargo`, avec `publier_le` facultatif. **« Programmer la publication »** = `embargo` + date : à l'échéance, `concerts_publier_programmes()` (clé `programmees` de `travaux_reguliers()`) publie seul, journal à « tâche planifiée ». « Modifier la date » met à jour `publier_le` ; « Annuler la programmation » l'efface (le concert reste sous embargo, à valider à la main).
- « Remettre à valider » → `a_valider`.
- Toute transition est journalisée (`journaliser('statut', 'concert', …)` : compte, date, avant/après) ; la carte « Journal » de la fiche la montre.
- Nouveaux concerts (fiche, import, copie) : `a_valider`. Un concert `a_valider`, `embargo` ou `non_publie` ne sort dans aucun fichier du site (`data/agenda.js`, `data/agenda.json`, presse, parcours) : un seul point de filtrage, `export_agenda()` + `concert_sur_le_site()`.

### Écrans
- Liste des concerts : filtre « Publication », puce de statut par ligne (`etiquette_publication()`), échéance programmée ; actions en masse `quoi = valider | non_publier | embargo (date) | a_valider` à côté de « Enrichir avec l'IA ».
- Fiche : la paire « Publier / Dépublier ce concert » est remplacée par une carte « Publication » (statut, date programmée, boutons des transitions possibles, champ de date pour embargo et programmation).
- Alertes : « Concerts à valider » (niveau action, agrégée) ; « Échéance à venir » pour une publication programmée dans la semaine.

## 4. Espaces de dépôt médias par concert

- Aucune nouvelle table : la zone de dépôt existante (`depots`) est l'espace médias. « Générer un espace de dépôt médias » appelle `depot_de_concert($id, true)` : idempotent, pas de doublon.
- Écran « Espaces médias » (`pages/agenda/espaces.php`, droit `depots`, pilote/éditeur/agent) : un tableau par concert (date, titre, orchestre ou maison, salle et ville, état de l'espace, lien externe, documents déposés) ; filtres période, orchestre/institution, salle, avec ou sans espace ; actions par ligne : copier le lien (`data-copier`), ouvrir l'espace (nouvel onglet), préparer un mail (`mailto:` composé d'après `DEPOT_TEXTES`, à l'adresse du contact communication), voir les documents, générer l'espace.
- La page publique `depot.php?z=` ne connaît que sa zone : pas d'accès aux autres concerts ni à Pupitre. Les fichiers se lisent par `depot-fichier.php?id=` sous session.
- Sur la fiche du concert, la carte « Images du concert » passe du droit `communication` au droit `depots` ; « Retenir » (copie dans la médiathèque) reste réservé à `medias`.

## 5. Périodes d'activité artistique

- Tables : `periodes` (clé, titre, type ENUM production_lyrique / residence / repetitions / enregistrement / tournee / autre, début, fin, institution, salle, ville, pays, description, `media_id`, `publication`, `publier_le`, notes internes) et `periodes_concerts` (période ↔ concert, sans duplication).
- Même workflow de publication que les concerts (mêmes constantes `PUBLICATIONS`, même fonction de transition, même publication programmée). Traductions : `periodes` dans `TRADUISIBLES` et dans la section « Concerts » de l'écran Traductions.
- Écrans : liste `periodes` (filtres type, période, publication ; actions en masse) et fiche `periode` (rattachement de concerts par cases). Au menu, sous « Concerts ».
- Export : clé `periodes` de `data/agenda.js` (`id` préfixé `periode-`, type, titre, institution, lieu, `debut`, `fin`, description, `concerts` = clés des concerts publiés rattachés, `visuel` si le média est publiable ; `publication_medias()` copie ce média).
- Site : dans `js/agenda.js`, `calculer()` prépare les périodes ; une période en cours ou à venir dans l'horizon des quatre fiches « À l'affiche » devient une fiche `fiche--periode` (plage de dates, nature, institution, lieu) à sa place chronologique, sans retirer aucune fiche de concert ; les autres s'insèrent dans le tableau « Les concerts » (ligne `tableau__periode`, au mois de leur début, plage complète écrite) ; sur `concerts.html`, lignes dans les tableaux « à venir » et « passés », recherche incluse. Le dépliage (`installerDepliage`) rend `fichePeriode()` au lieu de `ficheConcert()`. Repli sans JavaScript : `<li class="ligne ligne--periode">` avec la plage. Feuille de style : ajouts seulement (`.fiche--periode`, `.tableau__periode`, `.ligne--periode`), aucune animation modifiée.
- Libellés (migration, EN + FR, secours dans `js/contenu.js` et `LIBELLES_SITE`) : `agenda.periode.<type>`, `agenda.periode.encours`, `agenda.periode.concerts`.

## 6. Migration 023 (sans perte)

1. `comptes.role` : ENUM élargi à `agent`.
2. `concerts` : `publication`, `publier_le`, index ; valeurs dérivées de `publie`.
3. `periodes`, `periodes_concerts`.
4. Libellés et traductions françaises validées (`traductions`, origine `reprise`).
Défaire : suppression des tables et colonnes, agents → éditeurs, libellés retirés. Les sauvegardes automatiques de `migrer.php` restent la ceinture.

## 7. Essais

- Copie de répétition (scratchpad) : `recette.py` reçoit quatre parties : `agent` (menu réduit, pages ouvertes, pages refusées en 403 côté serveur, tableau de bord), `publication` (statuts, journal, export filtré, validation en masse, embargo et publication programmée via `concerts_publier_programmes()` et `travaux_reguliers(true)`), `espaces` (génération sans doublon, filtres, lien, mail), `periodes` (fiche, concerts rattachés, export, repli, rendu du site après publication).
- `tests/repli.php` (pages identiques), `outils/tests-site.py` (site), `tests/interface.py` et `tests/parcours.py` (écrans sains) sur la copie ; la migration est passée sur la copie avant la vraie base.

**Résultats du 07/12/2026, sur la copie de répétition** (migration 023 passée dessus d'abord) : recette complète 356 contrôles
sans échec (dont les quatre parties nouvelles : 117) ; parcours des écrans 134, conforme (une étape « Valider et publier »
ajoutée : le concert d'essai naît « à valider ») ; site public 191 (le calcul des périodes compris ; le clic « Find out more »
de la première carte est désormais précédé d'un défilement, le bouton étant sous le bord de la fenêtre d'essai, défaut
d'essai présent aussi sur la version précédente) ; repli sans script : six pages identiques ; pages légales 33 ; interface :
le tableau des espaces médias a été ramené à quatre colonnes de données pour tenir à 1440 px, « Concerts » est devenu une
section du menu (concerts, périodes d'activité, espaces médias) ; `nouveautes.py` : voir le compte rendu de livraison.

## 8. Ce qui ne change pas

Import de l'extrait de l'agence, « Enrichir avec l'IA » en masse, statuts des dates et leurs alertes, publication du site, zones de dépôt publiques, animations du site, direction artistique.
