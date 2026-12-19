<?php
/**
 * Nouveautés de Pupitre : les notes de version, depuis la première mise en préproduction. Une version, deux
 * listes : les ÉVOLUTIONS (ce qui est nouveau) et les CORRECTIONS (ce qui ne marchait pas, ou mal). Des phrases
 * courtes, pour qui se sert de Pupitre et du site. S'ouvre depuis le pied du menu et le menu du compte, comme le
 * mode d'emploi : il faut être connecté.
 *
 * À CHAQUE LIVRAISON : ajouter la version EN TÊTE de NOTES_DE_VERSION (et VERSION_PUPITRE dans inclus/config.php).
 * Une ligne commence par l'endroit concerné, puis dit le changement en une phrase ; « Site : » pour ce qui se voit
 * sur le site public. Pas de jargon : on parle des écrans et des gestes, pas du code.
 */

defined('PUPITRE') or exit;

const NOTES_DE_VERSION = [
    '1.14' => [
        'date' => '2026-12-19',
        'titre' => 'Agenda de la communication : pastilles Next concert et In pictures, concerts passés grisés ; liens dans les zones de dépôt',
        'evolutions' => [
            'Agenda de la communication : chaque fiche montre « Next concert » et « In pictures », avec une pastille Instagram et une pastille Facebook. Rouge : en retard ; orange : demain ou aujourd\'hui ; vert : fait, ou à deux jours et plus.',
            'Agenda de la communication : les concerts passés restent sur la frise, grisés ; ils reprennent leurs couleurs au survol, et « Précédents » y ramène.',
            'Next concert : une seule étape par concert, même publiée en plusieurs fois. Deux publications sur un même réseau sont signalées « en double », avec un lien vers chacune.',
            'Next concert : « Préparer » ne crée plus de seconde annonce pour un concert qui en a déjà une ; il ouvre celle qui existe.',
            'Zone de dépôt : le contact peut laisser des liens (WeTransfer, Google Drive, Dropbox…), autant qu\'il en faut, avec ses fichiers ou à leur place.',
            'Images d\'un concert : les liens laissés s\'y lisent, en tête ; on les ouvre, les écarte, les supprime. Espaces médias et l\'alerte « Images déposées » les comptent.',
            'Zones de dépôt des prochains concerts remises à zéro : Pupitre les régénère sous la bonne adresse (pierrebleuse.com/upload/), invitation J-2 ; une zone qui a reçu des fichiers les garde, sous un nouveau lien. Concerts passés inchangés.',
        ],
        'corrections' => [
            'Agenda de la communication : l\'annonce « Next concert » n\'apparaît plus deux fois quand elle a été préparée en deux publications.',
        ],
    ],
    '1.13' => [
        'date' => '2026-12-18',
        'titre' => 'Agenda de la communication : la saison en frise, et le parcours de chaque concert',
        'evolutions' => [
            'Pilotage de la communication › Agenda de la communication : les concerts de la saison sur une frise, avec la ligne « aujourd\'hui » et, pour chacun, sa mise en ligne, son annonce sur les réseaux, sa zone de dépôt et son « In pictures ».',
            'Agenda de la communication : au-dessus des concerts, deux lignes pour les lettres, indépendantes des concerts : les mensuelles et les trimestrielles, envoyées ou prévues par la règle.',
            'Agenda de la communication : « Tous », « À traiter » (ce qui est en retard ou à faire bientôt), « À la une » ; « Précédents », « Aujourd\'hui », « Suivants » et les flèches du clavier font défiler la frise ; la bande de la saison montre où l\'on est.',
            'Agenda de la communication : un clic sur un concert ouvre son parcours, étape par étape, avec son état (fait, programmé, à faire, en retard, en attente), ce qui reste à faire et les lettres qui le citent.',
            'Fiche du concert : la carte « Parcours de communication », en tête, montre le même parcours et mène à l\'agenda.',
            'In pictures : la publication du retour en images est attendue trois jours après la dernière date (J+3). Sa date se choisit en la préparant, se déplace ensuite depuis la frise, et l\'on en ajoute autant qu\'il faut.',
            'Zone de dépôt : l\'invitation part d\'elle-même deux jours avant la première date (J-2), plus la veille.',
            'Zone de dépôt : sans contact communication à l\'orchestre, ce sont les agents qui sont le contact par défaut. Chacun reçoit l\'invitation à son nom, dans la langue choisie sur la fiche ; « Préparer le mail » leur est adressé.',
            'Règles de préparation, « Autour du concert » : les deux repères se règlent (zone de dépôt J-2, In pictures J+3).',
            'Agenda de la communication : l\'agent le consulte, depuis son menu « Concerts », en lecture seule.',
        ],
        'corrections' => [
            'Règles de préparation : une publication « Retour sur un concert » prévue à l\'avance n\'empêche plus la règle de préparer l\'annonce du concert.',
        ],
    ],
    '1.12' => [
        'date' => '2026-12-17',
        'titre' => 'Statistiques du site lues dans Metricool, dépôts des concerts sur pierrebleuse.com, couleur et nombre des points de la nuée',
        'evolutions' => [
            'Réglages › Référencement, « Mesure d\'audience sans cookie : code de suivi Metricool » : collez le code que Metricool donne pour le site (Connexions › Site web).',
            'Site : à la publication, le traceur de Metricool est écrit dans chaque page ; il ne dépose aucun cookie, il compte donc toutes les visites, sans bandeau.',
            'Site : la balise Google, si elle est réglée, reste derrière le bandeau de consentement et se consulte dans Google Analytics.',
            'Réglages › Référencement : le code de suivi du site dans Metricool est déjà posé par la mise à jour. Collé en image (« c3po.jpg ») ou en script, il est reçu ; le site reçoit toujours le script, qui dit aussi les pages vues et les provenances.',
            'Statistiques du site : l\'écran lit désormais la fréquentation dans Metricool (marque des vrais comptes de l\'artiste) : visiteurs, visites, pages vues, comparés à la période d\'avant, et les visites du jour.',
            'Statistiques du site : le graphique des visites, les pages les plus vues, les pays et la façon dont les visiteurs arrivent ; l\'avertissement de Metricool quand le site ne lui envoie plus de visites.',
            'Site, Confidentialité : la page dit que les visites sont comptées par Metricool, sans cookie ni donnée gardée dans le navigateur, et que Google Analytics, lui, ne se charge qu\'avec l\'accord du visiteur.',
            'Site, Confidentialité : la durée de conservation des chiffres de Metricool reste à compléter.',
            'Concerts, zones de dépôt : la page où un contact dépose ses photos et vidéos est maintenant sur le site, à l\'adresse pierrebleuse.com/upload/…, aux couleurs du site. Les mails d\'invitation et « Préparer le mail » donnent cette adresse.',
            'Zones de dépôt : 50 Mo par fichier. Pour une vidéo plus lourde, la page et le mail invitent à l\'envoyer par WeTransfer à communication@pierrebleuse.com.',
            'Zones de dépôt : toutes les zones ouvertes ont été fermées au passage à cette version ; les anciens liens (sous pupitre/depot.php) ne mènent plus à rien.',
            'Fiche du concert, « Rouvrir la zone (nouveau lien) » : la zone rouvre sous une nouvelle adresse, à transmettre ; Concerts › Espaces médias en rouvre plusieurs d\'un coup.',
            'Visuels de la nuée, couleur des points : « Automatique » (clairs sur un fond sombre, comme sur le site ; sombres sur un fond clair), ou une couleur choisie au sélecteur, sur tout fond et sans fond.',
            'Visuels de la nuée : un avertissement paraît quand la couleur des points est trop proche de celle du fond.',
            'Visuels de la nuée : « Générer les images » (ou « Enregistrer la vidéo ») télécharge les fichiers et les range dans la médiathèque d\'un même geste ; deux cases, cochées par défaut, le règlent.',
            'Visuels de la nuée, nombre de points : un curseur de 2 000 à 250 000 points, au réglage du site par défaut (23 000) ; « Revenir au réglage du site » le remet. Il vaut pour les images comme pour les vidéos, sans rien changer au site.',
        ],
        'corrections' => [
            'Visuels de la nuée : après « Générer », rien ne semblait se passer : les fichiers paraissaient plus haut, hors de l\'écran, sans téléchargement ni rangement. Ils viennent maintenant à l\'écran.',
            'Zones de dépôt : sur la page en anglais et dans le mail anglais, les tailles s\'écrivent en MB, plus en Mo.',
        ],
    ],
    '1.11' => [
        'date' => '2026-12-15',
        'titre' => 'Visuels de la nuée : le vol d\'étourneaux du site en images et en vidéos pour les réseaux',
        'evolutions' => [
            'Médiathèque, nouvel écran « Visuels de la nuée » : le vol d\'étourneaux de l\'accueil, dessiné par le moteur du site lui-même avec les réglages en vigueur, se regarde en direct, s\'arrête à l\'instant voulu et se génère en images PNG.',
            'Visuels de la nuée, fond au choix : celui du site, noir, blanc (le vol s\'imprime alors en sombre), une couleur, ou sans fond (PNG transparent).',
            'Visuels de la nuée : les formats des réseaux sont proposés avec le nom du réseau (publication portrait, carré, story, paysage HD, lien partagé, vignette, couvertures et bannières), et une taille libre jusqu\'à 4096 pixels de côté.',
            'Visuels de la nuée : le cadrage du vol se règle par deux curseurs (le site : 60 / 40) ; une figure peut être imposée.',
            'Visuels de la nuée, carrousel : jusqu\'à dix images du même format qui, mises bord à bord, n\'en font qu\'une. Sur Instagram, on glisse de l\'une à l\'autre comme sur un seul panorama.',
            'Visuels de la nuée, vidéo : le vol s\'enregistre en direct pendant la durée choisie (2 à 60 secondes), au format coché, à partir de l\'instant affiché.',
            'Visuels de la nuée, vidéo rangée dans la médiathèque : elle est convertie en MP4 H.264 pour les réseaux quand le serveur a ffmpeg ; sinon elle est gardée telle que le navigateur l\'a produite.',
            'Visuels de la nuée : chaque fichier se télécharge, ou rejoint la médiathèque en un clic, avec le nom et le crédit choisis ; il y sert ensuite comme n\'importe quel média.',
            'Modèles de publication : un modèle peut prendre pour fond de ses visuels le vol d\'étourneaux du site, à l\'instant choisi, à la place d\'une image ; l\'aperçu du modèle le montre.',
            'Publications : le gabarit d\'une publication propose aussi ce fond (« Le vol d\'étourneaux du site ») et son instant.',
            'Réglages › Référencement, « Mesure d\'audience : balise Google du site public » : l\'identifiant du conteneur Google Tag Manager (GTM-…) ou de la propriété Google Analytics 4 (G-…). Vide, rien n\'est mesuré.',
            'Site : à la publication, Pupitre écrit la balise dans l\'en-tête de chaque page (zone MESURE) ; elle ne vaut que sur le domaine public du site, jamais depuis l\'adresse technique du serveur ni dans Pupitre.',
            'Statistiques du site : l\'écran le rappelle tant qu\'aucune balise n\'est réglée.',
            'Site, consentement : quand une balise est réglée, un tout petit bandeau en bas à droite demande au visiteur s\'il autorise la mesure d\'audience (« Oui », « Non », « En savoir plus »).',
            'Site, consentement : rien ne part vers Google avant un oui ; la réponse est gardée six mois dans son navigateur, puis la question est reposée. Ses textes se modifient dans Site internet › Blocs › Pied de page.',
            'Site, Confidentialité : la page dit ce qui est mesuré (données gardées de 2 à 14 mois) et permet de changer d\'avis (« modifier mon choix »).',
        ],
        'corrections' => [],
    ],
    '1.10' => [
        'date' => '2026-12-15',
        'titre' => 'Référencement : en-tête de chaque page, pages détaillées des concerts et des disques, plan du site, IndexNow',
        'evolutions' => [
            'Site : chaque page porte sa propre description, son adresse officielle (canonique) et ses balises de partage.',
            'Site : un lien partagé sur les réseaux ou dans une messagerie montre le bon titre, le bon texte et l\'image de partage du site (assets/img/partage.jpg).',
            'Site, accueil : il décrit aussi l\'artiste et le site aux moteurs (nom, fonction, comptes, entrée Wikidata).',
            'Site internet › Blocs › « Titre du site, description et menu » : une description par page (concerts, presse, pages légales), en anglais et en français. L\'accueil garde sa description générale.',
            'Site, pages Concerts et Presse : la liste complète des concerts et des articles est écrite dans la page, lisible sans JavaScript, par les moteurs de recherche et les assistants d\'IA. Avec JavaScript, rien ne change : le tableau la remplace.',
            'Réglages, nouvelle carte « Référencement » : la case « Pages détaillées des concerts et des disques », arrêtée par défaut. Cochée, chaque publication écrit une page par concert publié (concerts/….html) et par disque (albums/….html), en anglais et en français.',
            'Site, pages détaillées : chaque page reprend la charte du site et dit l\'essentiel : dates, salle, orchestre, programme, solistes, présentation, billetterie, critiques de presse liées.',
            'Site, pages détaillées : un fil d\'Ariane (Accueil › Concerts › le concert) et « Back to home » ramènent à la section de l\'accueil.',
            'Site, pages détaillées : les moteurs y lisent une description structurée du concert ou du disque, les critiques attribuées à leur média et à leur auteur, et le fil d\'Ariane.',
            'Site : rien ne change dans la navigation. Un concert se déplie toujours sur place ; seul le petit lien du bas de sa fiche (« Concert page ») mène à sa page. Le panneau d\'un disque gagne un lien « About this album ».',
            'Site : un concert retiré garde son adresse ; sa page dit qu\'il n\'est plus présenté et renvoie à l\'accueil, sans être proposée aux moteurs de recherche.',
            'Site : le plan du site (sitemap.xml), lu par les moteurs, est réécrit à chaque publication : un index et une partie par genre (pages, concerts, disques). Chaque adresse porte la date de sa dernière modification et, en commentaire, le titre de la page.',
            'Réglages › Référencement : « Prévenir IndexNow à chaque publication », arrêté par défaut. Ouvert, Pupitre publie une clé à la racine du site et signale à IndexNow (Bing, et par lui ChatGPT et Copilot) les pages dont le contenu change.',
            'IndexNow : rien ne part depuis un poste de développement.',
            'Réglages › Référencement : l\'entrée Wikidata de l\'artiste et ses autres pages de référence (Wikipédia, agence…), citées dans les données structurées de l\'accueil.',
            'Site, serveur : les feuilles de style, scripts et polices restent un an dans le cache du navigateur (ils sont versionnés), les images trente jours ; les pages sont toujours revalidées.',
            'Site, serveur : le site se déclare « https seulement » (HSTS) ; les adresses concerts/ et albums/ seules renvoient à la liste des concerts et à la discographie.',
        ],
        'corrections' => [],
    ],
    '1.9' => [
        'date' => '2026-12-13',
        'titre' => 'Concerts : un seul statut ; mails à la charte du site, mode test des mails ; statistiques du site',
        'evolutions' => [
            'Concerts : il n\'y a plus qu\'un statut, celui du concert : à valider, publié, sous embargo, non publié. Il vaut pour toutes ses dates. Le statut de chaque date (connue, annoncée, sous embargo…) a disparu.',
            'Fiche d\'un concert, carte « Dates » : chaque date s\'affiche ou se masque. Une date masquée ne sort pas sur le site ; elle reste dans l\'agenda de l\'équipe et de l\'artiste.',
            'Concerts, liste : une colonne « Statut » et un seul filtre. Les statuts écrits sous le titre sont des liens : un clic filtre la liste. Une date masquée porte « date masquée ».',
            'Extrait de l\'agence : une date ajoutée à un concert déjà publié entre masquée. À vous de l\'afficher, depuis la fiche du concert.',
            'Reprise de l\'existant : rien ne change sur le site. Un concert dit « publié » dont aucune date ne sortait redevient « à valider » ; une date sous embargo devient une date masquée.',
            'Mails : tous les mails de Pupitre ont la même mise en page, à la charte du site : en-tête à sa couleur avec son logo, ses polices, et le pied « Mail powered by Pupitre for… / Pupitre is a solution developed by Carrel Communication ».',
            'Mails : nouvel écran Administration › Mails. Les textes de chaque mail s\'y saisissent et restent en mémoire ; Pupitre n\'y pose que ses informations ({{nom}}, {{lien}}, {{date}}…). Un aperçu montre le résultat.',
            'Point de l\'équipe : l\'objet, le titre, l\'introduction, le texte de fin et le bouton se saisissent sur l\'écran du point et servent à chaque envoi. Seules les rubriques viennent de Pupitre. L\'aperçu montre le vrai mail.',
            'Extrait de l\'agence : les lignes qui attendent une décision sont rassemblées en tête, chacune avec sa case ; ce qui est décidé est replié dessous. « Tout cocher », et un compte des lignes cochées.',
            'Menu : il reste à la hauteur où vous l\'avez laissé. Après un clic sur une entrée du bas, la page suivante ne le remonte plus en haut.',
            'Statistiques du site : nouvel écran Site internet › Statistiques du site. Il montre la fréquentation lue dans Google Analytics : visiteurs, visites, pages vues, durée, pages les plus vues, pays, origine des visites.',
            'Statistiques du site : la liaison se règle sur le serveur (GA_PROPRIETE, GA_CLE). Tant qu\'elle manque, l\'écran donne la marche à suivre. Pupitre lit Google Analytics sans rien y écrire, et ne mesure rien lui-même.',
            'Mode test des mails : il se règle comme celui des comptes sociaux (Réglages, carte « Mails et lettre : Mailjet »). La lettre ne part alors qu\'à la liste de test, et les inscriptions du site entrent dans cette liste.',
            'Marques de test : « [test] » en tête de l\'objet des mails de test, « #test » à la fin des publications envoyées aux comptes de test. Rien de tel sur un envoi aux abonnés ou aux vrais comptes.',
        ],
        'corrections' => [
            'Concerts, liste : « Valider et publier » sur des concerts aux dates « connues » répondait « rien à changer » et ne changeait rien. Le geste les publie, avec leurs dates.',
            'Concerts : pour un même concert, la fiche disait « publié » et la liste « connue ». Une même ligne pouvait porter « connue » et « sous embargo ». Il n\'y a plus qu\'un mot, partout le même.',
            'Extrait de l\'agence : « Valider les lignes cochées » s\'affichait sans case visible, la seule ligne à décider étant perdue parmi les lignes déjà validées. Les boutons n\'apparaissent plus qu\'avec des cases.',
        ],
    ],
    '1.8' => [
        'date' => '2026-12-12',
        'titre' => 'Logos des médias, son du site, lecteur, citations, téléchargements, mentions légales',
        'evolutions' => [
            'Site, son : un clic sur « Click to start » ou sur le bouton de lecture ouvre tous les sons de la page. En descendant, les vidéos s\'ouvrent avec leur son, et la musique se tait pendant ce temps.',
            'Site, revue de presse : dix-neuf médias ont leur logo. Les logos sont alignés à gauche, sous le texte, et de poids voisin, qu\'ils soient larges ou ramassés.',
            'Presse : quand un article fait entrer un nouveau média dans l\'annuaire (saisie ou import), Pupitre retrouve son logo et l\'IA produit le fichier : blanc sur fond transparent, PNG de 800 × 450, au nom du média.',
            'Logos : l\'IA choisit la bonne image, la traite elle-même, regarde le résultat sur fond sombre et le corrige au besoin. Si aucune image ne convient, elle ne rend rien et dit pourquoi.',
            'Annuaire, fiche d\'un média : une carte « Logo ». Le logo produit y est proposé : « Valider ce logo » le fait paraître sur le site, « Refuser » le retire, « Chercher de nouveau » relance la recherche. Tant qu\'il n\'est pas validé, le site écrit le nom.',
            'Annuaire, fiche d\'un média sans logo : « Chercher son logo » lance la même recherche (site du média, Wikidata, recherche sur le web). Sans clé d\'IA, le bouton est grisé.',
            'Tableau de bord : les logos proposés figurent dans « à valider », avec un lien vers la fiche.',
            'Site, lecteur : à droite du pictogramme de la liste des titres, en petit, « Play another track ». Le libellé se traduit comme les autres (Site internet › Langues, ou le bloc « Ouverture »).',
            'Site, lecteur : dans la barre du haut, ce libellé n\'est écrit que sur les fenêtres larges (1440 px et plus).',
            'Site, revue de presse : le logo d\'un média tient exactement la place de son nom. Un média sans logo garde son nom écrit.',
            'Médiathèque : un « Logo de média provisoire ». Rattachez-le à un média depuis sa fiche de l\'annuaire (champ Logo), en attendant son vrai logo.',
            'Site : pour juger la revue de presse avec des logos partout sans rien changer aux contenus, ajoutez ?logos=1 à l\'adresse du site.',
            'Pages légales : le signe {{date}} écrit la date de la dernière publication du site, dans la langue du texte. Les mentions légales s\'en servent pour « Dernière mise à jour » : plus rien à tenir à la main.',
            'Téléchargements : la biographie en anglais (Word) et les photographies (archive ZIP) sont servies depuis le site (assets/downloads/) ; les deux fichiers figurent dans la médiathèque.',
            'Site : « Tous les concerts » et « Tous les articles » s\'ouvrent dans un nouvel onglet, comme tout lien de l\'accueil qui mène à ces deux pages : l\'accueil reste ouvert, sa musique continue.',
        ],
        'corrections' => [
            'Site, musique : à chaque chargement de la page, la musique repart du morceau d\'ouverture. Le dernier titre écouté n\'est plus retenu.',
            'Site, ouverture : sous une citation de presse, l\'auteur, le média et l\'année sont chacun sur leur ligne, du grand écran au téléphone.',
            'Site, « Positions » : toutes les lignes ont le dessin de la ligne mise à la une.',
            'Mentions légales : le nom du directeur de la publication y est écrit ; la marque « à confirmer avec l\'éditeur » est retirée. Le capital et le siège de l\'éditeur n\'y figurent pas.',
            'Téléchargements : un fichier dont le nom porte une espace ou une parenthèse a une adresse bien formée.',
        ],
    ],
    '1.7' => [
        'date' => '2026-12-07',
        'titre' => 'Rôle « agent », validation des concerts, espaces médias, périodes d\'activité',
        'evolutions' => [
            'Un quatrième rôle, « agent » : un menu à quatre entrées (Tableau de bord, Concerts, Espaces médias, Annuaire).',
            'Rôle « agent » : l\'agent voit et complète les concerts, les valide ou les refuse, génère les espaces de dépôt médias, tient l\'annuaire. Réglages, comptes, contenus du site, communication et médiathèque lui restent fermés, aussi par l\'adresse.',
            'Concerts : chaque concert porte un statut de publication : « à valider », « publié », « sous embargo », « non publié ».',
            'Concerts : un concert nouveau, importé ou dupliqué naît « à valider » et ne sort pas sur le site tant qu\'il n\'est pas validé et publié. La carte « Publication » de la fiche porte les gestes ; la liste les offre en masse, avec un filtre « Publication ».',
            'Concerts : « Mettre sous embargo » accepte une date et une heure de publication ; à l\'échéance, Pupitre publie le concert de lui-même et le note au journal (« publication programmée »).',
            'Concerts, embargo : la date se modifie ou s\'annule à tout moment. Valider un concert annonce ses dates « connues ».',
            'Espaces médias : une vue de tous les concerts et de leur espace de dépôt (dates, orchestre, salle, état, lien externe, fichiers reçus).',
            'Espaces médias : « Copier le lien », « Ouvrir », « Préparer le mail » (le mail de transmission, prêt dans votre messagerie, dans la langue du contact).',
            'Espaces médias : « Générer » crée l\'espace des concerts qui n\'en ont pas, un par un ou en masse. Filtres : période, institution, lieu, avec ou sans espace.',
            'Concerts : sur la fiche, la carte « Espace de dépôt médias » dit « Générer un espace de dépôt médias » ; un concert n\'a jamais deux espaces.',
            'Périodes d\'activité : une production lyrique, une résidence, des répétitions, un enregistrement, une tournée, dates de début et de fin, institution, lieu, description, visuel.',
            'Périodes d\'activité : on y rattache des concerts existants, sans les dupliquer. Même statut de publication que les concerts, avec la publication programmée.',
            'Site : une période publiée s\'inscrit dans la chronologie de l\'agenda, dessinée comme une plage (une barre à la place du point, sa durée, « En cours » pendant qu\'elle dure), sur l\'accueil, sur la page des concerts et dans le texte de repli.',
            'Site, période : sa fiche se déplie comme celle d\'un concert et liste ses concerts publiés. Les animations du site ne changent pas.',
            'Tableau de bord de l\'agent : les repères du point de l\'équipe, les prochains concerts, les concerts et périodes à valider (validation en masse), ce qui est sous embargo et les publications programmées, les espaces médias et les concerts qui en manquent.',
            'Alertes : « n concerts attendent une validation » ; une publication programmée dans la semaine est signalée.',
        ],
        'corrections' => [
            'Concerts : le journal du concert garde chaque changement de statut de publication, avec qui l\'a fait et quand.',
        ],
    ],
    '1.6' => [
        'date' => '2026-12-05',
        'titre' => 'Statuts expliqués, concerts enrichis en masse',
        'evolutions' => [
            'Mode d\'emploi : un chapitre « Les statuts et ce qu\'ils veulent dire ». Pour chaque objet (date de concert, article, action, traduction, alerte…), chaque mot d\'état, son sens, et ce qui le fait changer.',
            'Concerts : chaque ligne de la liste a sa case. « Enrichir avec l\'IA » lance, pour les concerts cochés, la recherche de ce qui manque à leur fiche (salle, heures, programme, solistes, billetterie).',
            'Concerts : rien n\'entre dans une fiche sans vous. Ce que l\'IA trouve attend sur chaque fiche ; la liste le signale par la puce « infos de l\'IA à relire », qui y mène.',
            'Concerts : huit concerts au plus par envoi. Une fiche complète, ou dont des infos attendent déjà d\'être relues, est laissée de côté ; l\'écran le dit.',
        ],
        'corrections' => [
            'Concerts : une recherche de l\'IA restée en attente repart quand on ouvre la liste des concerts.',
        ],
    ],
    '1.5' => [
        'date' => '2026-12-03',
        'titre' => 'Retours de qualification, Metricool, suivi de l\'IA',
        'evolutions' => [
            'Site, ouverture : quand le navigateur refuse de lancer la musique seul, « Click to start » tient le milieu de l\'écran. Un clic n\'importe où lance la musique.',
            'Site : la musique et les vidéos partent à 40 % du volume. Le visiteur garde ses réglettes.',
            'Site, téléphone : les citations de l\'ouverture (phrase de l\'artiste, revue de presse) sont de nouveau montrées.',
            'Site, téléphone : sous la carte, les listes s\'empilent dans l\'ordre Europe, Asie, Amériques. Rien ne change sur ordinateur.',
            'Communication › Point de l\'équipe : un mail interne programmé (chaque lundi, par exemple) avec les dates des trois prochains mois, les publications de la semaine et les points de vigilance.',
            'Metricool : une action Instagram, Facebook ou LinkedIn peut être programmée ou envoyée en brouillon depuis sa fiche. L\'écriture est arrêtée tant qu\'un pilote ne l\'ouvre pas (Réglages).',
            'Communication › Comptes sociaux : abonnés, impressions, interactions et mentions J\'aime de chaque compte, sur 30 jours à 12 mois, relevés sur Metricool.',
            'Fiche d\'une publication : une carte « Résultats » (impressions, portée, J\'aime, commentaires, partages) dès que la publication parue est rapprochée.',
            'Lettre : elle peut partir de Pupitre par Mailjet (essai, programmation, envoi, annulation), vers une liste de test puis vers les abonnés. L\'envoi est arrêté tant qu\'un pilote ne l\'ouvre pas.',
            'Modèles de lettre : une règle de plus, <!-- si-vide:zone -->, pour un passage qui ne paraît que si la zone est vide. Le mode d\'emploi liste toutes les règles de contenu.',
            'Concerts : « Dupliquer » crée un autre concert avec les mêmes informations (dates, programme, participants), dépublié, qu\'il ne reste qu\'à modifier.',
            'Concerts : la liste montre d\'abord les prochains concerts, puis « Les concerts passés » des trois derniers mois ; « Voir tous les concerts » affiche le reste.',
            'Veille et Presse : le ton d\'un article (positif, neutre, négatif à l\'égard de l\'artiste), posé à la main ou proposé par l\'IA, un par un ou pour toute une sélection.',
            'Administration › Consommation de l\'IA (pilotes) : appels, jetons et recherches par service et par modèle, coût estimé d\'après les tarifs saisis, budget mensuel, export.',
        ],
        'corrections' => [
            'Journal : l\'empreinte d\'un mot de passe n\'y entre plus (elle y était écrite quand un compte passait au rôle « artiste »). Les lignes existantes sont nettoyées.',
            'Export de la base pour un autre poste : le journal et les appels à l\'IA n\'en font plus partie.',
        ],
    ],
    '1.4' => [
        'date' => '2026-12-02',
        'titre' => 'Retour de préproduction',
        'evolutions' => [
            'Site internet › Pages légales : les mentions légales, la confidentialité et les crédits se rédigent dans Pupitre, une fois par langue, en texte simple.',
            'Pages légales : les passages « à compléter » se comptent page par page, pour ne pas les oublier avant l\'ouverture.',
            'Site, musique : une réglette de volume dans le lecteur de la barre du haut.',
            'Site, vidéos : une réglette de volume dans les commandes des vidéos, commune à « Visuel 2 » et « Visuel 3 ».',
            'Site, crédits : la direction artistique de l\'identité visuelle est nommée, avec son lien.',
            'Site, pied de page : « Pause de l\'animation », « Réglages de la nuée » et « Version allégée » ne paraissent plus. Ils reviennent en ajoutant ?debug à l\'adresse du site.',
            'Presse : des cases à cocher et une barre d\'actions en masse : publier ou dépublier, mettre à la une ou retirer, ajouter à l\'accueil ou retirer, plusieurs articles d\'un coup. Un filtre décoche les lignes qu\'il masque.',
            'Site internet › Blocs › Ouverture : une case « Montrer la phrase de l\'artiste en ouverture ». Décochée, la phrase ne paraît pas, qu\'un texte soit saisi ou non ; rien n\'est effacé.',
        ],
        'corrections' => [
            'Playlist et blocs visuels : l\'analyse des bandes-son était impossible en ligne, l\'outil n\'étant pas déposé sur le serveur. Il voyage désormais avec Pupitre.',
            'Playlist : l\'écran ne propose plus de commande à lancer à la main, qui ne menait à rien. Il dit qu\'un titre sans analyse se publie quand même, sans que la nuée le suive.',
            'Blocs visuels, « Ajouter un élément » : une liste « Type » accompagne l\'adresse externe. Un média de la médiathèque choisi avec une adresse dans le champ voisin est signalé, au lieu que l\'adresse l\'emporte en silence.',
            'Ouverture : effacer le texte de la phrase ne la retirait pas du site tant qu\'une traduction restait saisie. La case « Montrer la phrase » règle cela à part.',
            'Médias par adresse : une page Vimeo, Google Drive ou une chaîne YouTube est refusée avec l\'explication (le site ne lit qu\'un lien YouTube ou un fichier), au lieu de donner un bloc vide sur le site.',
        ],
    ],
    '1.3' => [
        'date' => '2026-12-02',
        'titre' => 'Retours de recette et du client',
        'evolutions' => [
            'Menu : « Presse » passe au premier niveau ; « Distinctions » se range sous « Albums ».',
            'Tableau de bord : valider ou refuser plusieurs actions d\'un coup, par cases à cocher.',
            'Centre de notifications : filtre par type de notification ; classement par niveau, par type ou par date.',
            'Listes : un filtre s\'applique dès qu\'on le change, sans recharger la page.',
            'Veille : retenir ou écarter plusieurs signalements d\'un coup ; « Tout cocher » et « Tout décocher » pour les éditions des actualités.',
            'Presse : la collection se trie et se filtre en cliquant sur les en-têtes de colonne.',
            'Blocs visuels : galerie de vidéos. Plusieurs fichiers déposés d\'un coup, ordre réglé en faisant glisser les lignes, un titre, un lien et un crédit par vidéo.',
            'Site, vidéos : flèches et points pour passer d\'une vidéo à l\'autre ; titre, lien et crédit en bas à droite.',
            'Site, vidéos : des commandes propres à la vidéo, lecture / pause et son / muet. Le lecteur de la barre du haut ne commande plus que la musique.',
            'Site, ouverture : les citations de presse tournent (articles « à la une », citation principale, dans sa langue), avec l\'auteur, le journal et l\'année. La phrase de l\'artiste reste possible. Durée réglable dans Réglages.',
            'Lettre : l\'inscription est directe, sans double confirmation. Un mail confirme l\'inscription ; l\'écran des inscriptions dit s\'il est parti.',
            'Concerts : la fiche dit à quoi sert la case « À la une » (les « Grandes dates à venir » des lettres).',
            'Nouveautés : cette page, tenue à chaque version.',
        ],
        'corrections' => [
            'Tableau de bord : le nombre d\'actions à réaliser suit chaque action. Il restait figé quand plus de trente comptes étaient proposés.',
            'Site : la page ne défile plus toute seule à l\'arrêt du défilement. Le bouton « Scroll » mène de section en section.',
            'Site : les panneaux « En savoir plus » s\'ouvrent dans la page, sans défilement à l\'intérieur.',
            'Site, page Presse : les liens « En savoir plus » et « Lire l\'article » ne sont plus collés.',
            'Site, téléphone : sur une vidéo qui a du son, la musique se tait toujours, puis reprend.',
            'Site, téléphone : le bouton de musique dit ce qu\'on entend. Il n\'affiche plus « lecture » sans son.',
            'Site, téléphone : les vidéos s\'affichent en entier, dans toute la largeur.',
            'Blocs visuels : le cadrage d\'une vidéo s\'enregistre avec une seule valeur. Il était refusé, et le site restait « à jour ».',
            'Lettre : une inscription pouvait être écartée sans rien dire (champ anti-robots rempli par le navigateur). La limite de demandes comptait tous les visiteurs ensemble.',
            'Publication : Pupitre ne réécrit plus la page de diagnostic du site.',
            'Aperçus : un aperçu charge de nouveau tous les scripts du site. Deux manquaient depuis la version 1.2.',
            'Mise à jour : les pages que Pupitre réécrit se laissent de nouveau remplacer lors d\'un dépôt.',
        ],
    ],
    '1.2' => [
        'date' => '2026-12-01',
        'titre' => 'Veille élargie, lettre reliée, site plus robuste',
        'evolutions' => [
            'Veille : sources suivies. Un flux RSS ou Atom, une page à surveiller, l\'adresse annoncée d\'un article : Pupitre prévient à la parution.',
            'Lettre : le formulaire du site est relié à Pupitre et à la liste Mailjet. Nouvel écran « Inscriptions à la lettre ».',
            'Site, agenda : la fiche d\'un concert se déplie sur place ; ses liens sont nommés (billetterie, site de l\'organisateur).',
            'Site, musique : elle part au premier geste ; une invitation discrète le dit.',
            'Site : version allégée, choisie d\'elle-même sur une machine lente, ou par le visiteur. Sans carte graphique récente, une vidéo remplace la nuée.',
            'Site : polices et bibliothèques servies par le site ; page de diagnostic du navigateur.',
        ],
        'corrections' => [
            'Site : affichage rétabli sur les anciens Safari (barre du haut, voiles, espacements).',
            'Site : le défilement automatique entre sections était trop insistant (assoupli, puis retiré en 1.3).',
        ],
    ],
    '1.1' => [
        'date' => '2026-11-30',
        'titre' => 'Nouvelle interface, pilotage de la communication',
        'evolutions' => [
            'Nouvelle interface : menu par sections, tableau de bord à disposer soi-même, recherche, centre de notifications.',
            'L\'anglais devient la langue de rédaction ; écran « Traductions ».',
            'Communication : règles de préparation (lettre du mois, annonces de concerts), publication sur plusieurs réseaux en une fois, modèles de publication et de lettre, visuels générés.',
            'Communication : contrôle des parutions et résultats des publications par Metricool.',
            'Concerts et albums : informations trouvées par l\'IA, à reprendre ou à écarter ; « Prévoir une action » depuis un concert.',
            'Presse : import d\'une revue de presse ; composition de l\'accueil en faisant glisser les articles.',
            'Veille, courrier (retours de mails), images des concerts déposées par les orchestres.',
            'Site : aperçus avant publication, avec lien temporaire et procès-verbal de validation.',
            'Mode d\'emploi intégré.',
            'Tâches de fond par adresse web, pour un serveur sans cron.',
        ],
        'corrections' => [
            'Connexion : session sécurisée derrière le serveur frontal de la préproduction.',
            'Base de données : compte compatible avec MySQL 8.4.',
        ],
    ],
    '1.0' => [
        'date' => '2026-11-18',
        'titre' => 'Première mise en préproduction',
        'evolutions' => [
            'Agenda : concerts, représentations, statuts, embargo ; import de l\'extrait de l\'agence.',
            'Annuaire, parcours, orchestres dirigés, carte du monde.',
            'Contenus du site : textes, blocs visuels, discographie, presse, playlist, téléchargements, contacts.',
            'Médiathèque.',
            'Publication vers le site ; tableau de bord, alertes, vue de l\'artiste.',
            'Comptes et rôles, journal, sauvegardes.',
        ],
        'corrections' => [],
    ],
];

$titre = 'Nouveautés';
$versions = NOTES_DE_VERSION;
?>
<div class="titre">
  <h1>Nouveautés de Pupitre</h1>
  <span class="titre__suite">version <?= e(VERSION_PUPITRE) ?> · <?= e(pluriel(count($versions), 'version', 'versions')) ?> depuis la première mise en préproduction</span>
  <div class="titre__actions"><a class="bouton" href="<?= e(url('aide')) ?>"><?= icone('aide') ?>Mode d'emploi</a></div>
</div>
<p class="intro">Ce qui a changé dans Pupitre et sur le site, version par version : les évolutions (ce qui est nouveau) et les corrections (ce qui ne marchait pas, ou mal). La plus récente d'abord.</p>

<nav class="onglets" aria-label="Aller à une version">
  <?php foreach ($versions as $numero => $v): ?>
    <a href="#v-<?= e(str_replace('.', '-', $numero)) ?>">Version <?= e($numero) ?></a>
  <?php endforeach; ?>
</nav>

<?php foreach ($versions as $numero => $v): ?>
<section class="carte version" id="v-<?= e(str_replace('.', '-', $numero)) ?>" aria-labelledby="t-<?= e(str_replace('.', '-', $numero)) ?>">
  <div class="carte__tete">
    <h2 id="t-<?= e(str_replace('.', '-', $numero)) ?>">Version <?= e($numero) ?></h2>
    <?php if ((string) $numero === VERSION_PUPITRE): ?><span class="puce puce--accent">version en service</span><?php endif; ?>
    <span class="carte__suite discret"><?= e(date_fr($v['date'], false, true)) ?></span>
  </div>
  <p class="version__titre"><?= e($v['titre']) ?></p>
  <div class="version__listes">
    <?php if ($v['evolutions']): ?>
    <div>
      <h3><span class="puce puce--accent">Évolutions</span> <span class="discret"><?= count($v['evolutions']) ?></span></h3>
      <ul class="version__liste"><?php foreach ($v['evolutions'] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>
    <?php if ($v['corrections']): ?>
    <div>
      <h3><span class="puce puce--ok">Corrections</span> <span class="discret"><?= count($v['corrections']) ?></span></h3>
      <ul class="version__liste"><?php foreach ($v['corrections'] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php endforeach; ?>
