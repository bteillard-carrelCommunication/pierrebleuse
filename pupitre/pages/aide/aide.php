<?php
/**
 * Mode d'emploi de Pupitre : la documentation fonctionnelle, à la charte de Pupitre.
 *
 * Elle s'adresse à qui se sert de l'outil (pilote, éditeurs), pas à qui le développe : quelle partie
 * pour faire quoi, les gestes pas à pas, les réglages. Les libellés cités sont ceux des écrans. Ce qui
 * peut changer d'un jour à l'autre est lu en direct, pour que la page ne dise rien de faux : règles en
 * vigueur, délais des alertes, droits des rôles, état des connexions.
 *
 * Styles propres : la fin de ressources/css/pupitre.css (classes « aide-… »). Aucun script : le bouton d'impression
 * passe par l'attribut data-imprimer.
 */

defined('PUPITRE') or exit;

$titre = 'Mode d\'emploi';
$artiste = reglage('artiste_nom') ?: 'l\'artiste';
$langue_redaction = function_exists('langue_reference') ? mb_strtolower(langue_nom(langue_reference())) : 'anglais';

/** Le nom d'un écran, entre guillemets ; un lien quand le compte peut l'ouvrir. */
$ecran = function (string $libelle, string $page, array $p = [], string $ancre = ''): string {
    $droit = defined('PAGES') ? (PAGES[$page][1] ?? null) : null;
    $ouvert = $droit === null || peut($droit);
    return '« ' . ($ouvert ? '<a href="' . e(url($page, $p) . $ancre) . '">' . e($libelle) . '</a>' : e($libelle)) . ' »';
};
$etat = fn(bool $ok, string $oui, string $non): string => '<span class="puce ' . ($ok ? 'puce--ok' : 'puce--alerte') . '">' . e($ok ? $oui : $non) . '</span>';
$quantieme = fn(int $n): string => $n === 1 ? '1er' : (string) $n;

// ---------- les règles de préparation, telles qu'elles sont réglées aujourd'hui ----------
$mois = defined('MOIS_EN_LETTRES') ? MOIS_EN_LETTRES : ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$r = function_exists('regles') ? regles() : [
    'lettre' => ['active' => 1, 'jour' => 20, 'envoi' => 28, 'trimestres' => [1, 4, 7, 10]],
    'annonce' => ['active' => 1, 'jours' => 14, 'canaux' => ['instagram', 'facebook'], 'ia' => 1],
];
$en_service = function_exists('regles_en_service') && regles_en_service();
$an = (int) date('Y');
$jour_lettre = (int) $r['lettre']['jour'];
$jour_envoi = (int) $r['lettre']['envoi'];
$jours_annonce = (int) $r['annonce']['jours'];
$reseaux_regle = array_map(fn($c) => CANAUX[$c][0] ?? $c, $r['annonce']['canaux']);
$trimestres = array_map(fn($m) => $mois[$m - 1], $r['lettre']['trimestres']);
// exemples datés, calculés d'après ces réglages
$ex_envoi = $quantieme($jour_envoi) . ' ' . ($jour_envoi > $jour_lettre ? 'novembre' : 'décembre') . ' ' . $an;
$ex_concert = $an . '-12-18';
$ex_annonce = date('Y-m-d', strtotime($ex_concert . ' -' . $jours_annonce . ' days'));
$t = $r['lettre']['trimestres'][0] ?? null;
$ex_trimestre = null;
if ($t) {
    $an_lettre = $t === 1 ? $an + 1 : $an;
    $ex_trimestre = [
        'le' => $quantieme($jour_lettre) . ' ' . $mois[($t + 10) % 12] . ' ' . $an,
        'titre' => 'Lettre trimestrielle · ' . $mois[$t - 1] . ' ' . $an_lettre,
        'du' => '1er ' . $mois[$t - 1] . ' ' . $an_lettre,
        'au' => '1er ' . $mois[$t - 1] . ' ' . ($an_lettre + 1),
    ];
}

// ---------- délais fixes (ils ne se règlent pas dans les écrans) ----------
$delai_fiche = defined('DELAI_FICHE') ? DELAI_FICHE : 21;
$delai_extrait = defined('DELAI_EXTRAIT') ? DELAI_EXTRAIT : 30;
$delai_communication = defined('DELAI_COMMUNICATION') ? DELAI_COMMUNICATION : 30;
$delai_preparation = defined('DELAI_PREPARATION') ? DELAI_PREPARATION : 7;
$depot_jours = defined('DEPOT_JOURS_APRES') ? DEPOT_JOURS_APRES : 45;
$depot_heure = defined('DEPOT_HEURE_ENVOI') ? DEPOT_HEURE_ENVOI : 9;

// ---------- ce qui est relié sur ce poste ----------
$relie = [
    'ia' => function_exists('ia_configuree') && ia_configuree(),
    'mails' => env('MAILJET_CLE') !== '' && env('MAILJET_SECRET') !== '' && env('MAIL_EXPEDITEUR') !== '',
    'metricool' => function_exists('metricool_configure') && metricool_configure(),
    'boite' => function_exists('imap_configure') && imap_configure(),
    'liste' => function_exists('inscription_mailjet_configure') && inscription_mailjet_configure(),
    'frequentation' => frequentation_manque() === '' && mesure_metricool() !== '',
];

// ---------- ce que chaque rôle peut faire : lu dans la table des droits ----------
$droits = [
    ['Tableau de bord, notifications, validations en attente', 'bord'],
    ['Tableau de bord de l\'agent', 'agent'],
    ['Mode d\'emploi, nouveautés, recherche', 'aide'],
    ['Concerts : fiches, dates, statuts ; publication d\'un concert (valider, embargo, programmer, ne pas publier) ; périodes d\'activité', 'agenda'],
    ['Espaces médias : les espaces de dépôt des concerts et leurs fichiers', 'depots'],
    ['Extrait de l\'agence : dépôt, validation', 'import'],
    ['Pilotage de la communication : publications, lettres, inscriptions à la lettre, modèles, résultats, veille et sources suivies, courrier, images des concerts', 'communication'],
    ['Annuaire', 'annuaire'],
    ['Contenus du site : textes, blocs visuels, presse, albums, parcours, playlist, traductions', 'contenus'],
    ['Médiathèque', 'medias'],
    ['Écran de publication et aperçus : voir les écarts, consulter', 'site.voir'],
    ['Publier le site, revenir à la publication précédente ; créer un aperçu, demander une validation', 'site.publier'],
    ['Journal', 'journal'],
    ['Réglages, apparence, base de données, langues du site ; régler les règles de préparation et la veille', 'reglages'],
    ['Comptes', 'comptes'],
    ['Vue de l\'artiste', 'artiste.vue'],
    ['Laisser une note sur un concert', 'artiste.note'],
];

$sommaire = [
    'en-bref' => ['Pupitre en bref', []],
    'menu' => ['Quelle partie pour faire quoi', ['je-veux' => 'Je veux… j\'ouvre…']],
    'comment-faire' => ['Comment faire', [
        'faire-concert' => 'Inscrire un concert et le faire paraître',
        'faire-import' => 'Importer l\'extrait de l\'agence',
        'faire-communication' => 'Préparer la communication d\'un concert',
        'faire-agenda' => 'Suivre la communication de la saison',
        'multi-reseaux' => 'Publier sur plusieurs réseaux en une fois',
        'modeles-publication' => 'Les modèles de publication',
        'controle-parution' => 'Savoir si une publication a bien paru',
        'faire-lettre' => 'Préparer la lettre du mois',
        'modeles-lettre' => 'Charger la mise en page d\'une lettre',
        'faire-presse' => 'Ajouter un article de presse',
        'faire-album' => 'Ajouter un album',
        'faire-visuel' => 'Changer un visuel de l\'accueil',
        'faire-pages' => 'Rédiger les pages légales',
        'faire-traduire' => 'Traduire',
        'faire-valider' => 'Faire valider avant de publier',
        'faire-publier' => 'Publier, revenir en arrière',
        'faire-photos' => 'Récupérer les photos d\'un concert',
        'faire-suivre' => 'Suivre résultats, veille, courrier',
    ]],
    'regles' => ['Régler les règles de préparation', []],
    'reglages' => ['Les autres réglages', []],
    'alertes' => ['Tableau de bord, alertes, notifications', []],
    'statuts' => ['Les statuts et ce qu\'ils veulent dire', []],
    'roles' => ['Rôles et droits', []],
    'ia' => ['L\'IA dans Pupitre', []],
    'connexions' => ['Ce qui est relié, ce qui ne l\'est pas', []],
    'securite' => ['Sauvegardes, journal, retour en arrière', []],
    'lexique' => ['Lexique', []],
];
$numero = array_flip(array_keys($sommaire));
$chapitre = fn(string $id): string => '<span class="aide-numero" aria-hidden="true">' . ($numero[$id] + 1) . '</span>';
$retour = '<p class="aide-retour"><a href="#sommaire">↑ Retour au sommaire</a></p>';
?>
<div class="aide-couverture" aria-hidden="true">
  <div><?= marque_logo('principal', 56, 'aide-couverture__logo') ?></div>
  <div>
    <p class="aide-couverture__sur">Documentation fonctionnelle</p>
    <p class="aide-couverture__titre">Mode d'emploi</p>
    <span class="aide-couverture__filet"></span>
    <p class="aide-couverture__artiste"><?= e(reglage('sous_titre') ?: (reglage('artiste_nom') ?: 'Pupitre')) ?></p>
    <p class="aide-couverture__resume">Quelle partie pour faire quoi, comment faire, comment régler ce que Pupitre prépare de lui-même.</p>
  </div>
  <p class="aide-couverture__pied">Pupitre <?= e(VERSION_PUPITRE) ?> · document imprimé le <?= e(date_fr(date('Y-m-d'))) ?></p>
</div>

<div class="titre aide-entete">
  <h1>Mode d'emploi</h1>
  <span class="titre__suite">Pupitre <?= e(VERSION_PUPITRE) ?></span>
  <div class="titre__actions"><button type="button" class="bouton" data-imprimer><?= icone('document') ?>Imprimer ou enregistrer en PDF</button></div>
</div>
<p class="intro aide-entete">Ce que fait Pupitre, quelle partie ouvrir pour faire quoi, les gestes courants pas à pas, et comment régler ce qu'il prépare de lui-même. Les noms entre guillemets sont ceux des écrans et des boutons ; ceux qui sont soulignés y mènent.</p>

<div class="aide-page">
<nav class="aide-sommaire" id="sommaire" aria-label="Sommaire">
  <p class="aide-sommaire__titre">Sommaire</p>
  <ol class="aide-sommaire__liste">
    <?php foreach ($sommaire as $id => [$nom, $sous]): ?>
      <li><a href="#<?= e($id) ?>"><?= e($nom) ?></a>
        <?php if ($sous): ?><ul class="aide-sommaire__sous"><?php foreach ($sous as $sid => $snom): ?><li><a href="#<?= e($sid) ?>"><?= e($snom) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
</nav>

<div class="aide-corps">

<?php /* ================================================================== 1. Pupitre en bref */ ?>
<section class="aide-section" id="en-bref">
  <h2><?= $chapitre('en-bref') ?>Pupitre en bref</h2>
  <p class="aide-chapo">Pupitre est l'outil de travail de l'agence autour de <?= e($artiste) ?>. Il tient l'agenda des concerts, alimente le site internet et aide à piloter la communication : réseaux, lettre, presse. L'agence y travaille ; l'artiste y consulte sa saison.</p>

  <div class="aide-principes">
    <div class="aide-principe">
      <span class="aide-principe__picto"><?= icone('publier') ?></span>
      <h3>Le site ne change que par « Publier »</h3>
      <p>Tout ce que vous saisissez reste dans Pupitre. Le site ne reçoit rien tant que le pilote n'a pas publié : avant, l'écran montre ce qui va changer ; après, on peut revenir en arrière.</p>
    </div>
    <div class="aide-principe">
      <span class="aide-principe__picto"><?= icone('ia') ?></span>
      <h3>L'IA propose, une personne valide</h3>
      <p>L'IA lit, traduit, rédige ou cherche. Elle n'enregistre jamais rien d'elle-même : chaque proposition attend d'être relue, puis reprise, corrigée ou écartée.</p>
    </div>
    <div class="aide-principe">
      <span class="aide-principe__picto"><?= icone('langues') ?></span>
      <h3>On rédige en <?= e($langue_redaction) ?></h3>
      <p>Les écrans de saisie n'attendent que le texte <?= e($langue_redaction) ?>. Les autres langues sont des traductions, réglées sur un écran à part. Là où une traduction manque, le site montre le texte <?= e($langue_redaction) ?>.</p>
    </div>
  </div>

  <h3 class="aide-sous-titre">Ce qui ne sort jamais sur le site</h3>
  <ul class="aide-liste">
    <li>un concert qui n'est pas « publié » (à valider, sous embargo, non publié), une date masquée ou annulée : seul un concert publié paraît, avec ses dates affichées, à la publication suivante ;</li>
    <li>un concert, un album ou un article « dépublié » ;</li>
    <li>un média dont les droits d'utilisation ne sont pas validés sur sa fiche ;</li>
    <li>une traduction proposée par l'IA et pas encore validée.</li>
  </ul>

  <h3 class="aide-sous-titre">Se repérer dans l'écran</h3>
  <ul class="aide-liste">
    <li><strong>Le menu</strong>, à gauche, a neuf entrées. La section de la page ouverte se déplie ; celles que vous dépliez le restent. Le bouton en haut du menu le réduit à ses pictogrammes.</li>
    <li><strong>La barre du haut</strong> dit où vous êtes, porte la recherche (touche « / » : écrans, concerts, articles, albums, annuaire, actions de communication), l'état du site (« Site à jour », ou le nombre de modifications à publier), la cloche des notifications et votre compte.</li>
    <li><strong>Le menu du compte</strong> donne « Vue de l'artiste », « Voir le site », « Mode d'emploi », « Nouveautés » et « Se déconnecter ». <?= $ecran('Nouveautés', 'versions') ?> liste, version par version, les évolutions et les corrections de Pupitre et du site ; le lien est aussi au pied du menu.</li>
    <li><strong>Les listes se filtrent sur place.</strong> Un filtre s'applique dès qu'on le change, sans recharger la page ; une action (valider, reporter, retenir…) ne recharge que la partie concernée. Là où des cases à cocher précèdent les lignes, on agit sur plusieurs d'un coup : « Tout cocher », puis le bouton de l'action.</li>
    <li><strong>Sur la plupart des fiches</strong>, la colonne de droite montre ce qui leur est lié et leur journal : qui a changé quoi, et quand.</li>
  </ul>
  <?= $retour ?>
</section>

<?php /* ================================================================== 2. Quelle partie pour faire quoi */ ?>
<section class="aide-section" id="menu">
  <h2><?= $chapitre('menu') ?>Quelle partie pour faire quoi</h2>
  <p class="aide-chapo">Le menu suit l'ordre du travail : ce qui attend aujourd'hui, la communication, les concerts et les albums, puis ce qui change moins souvent.</p>

  <div class="carte aide-carte">
    <div class="aide-partie__tete"><span class="aide-picto"><?= icone('tableau') ?></span><h3>Tableau de bord</h3></div>
    <p>L'accueil : ce qui arrive, ce qui attend, ce qui cloche. Rien ne s'y saisit ; tout y mène.</p>
    <dl class="aide-ecrans">
      <div><dt><?= $ecran('Tableau de bord', 'bord') ?></dt><dd>Les raccourcis, la synthèse (points de vigilance, actions à réaliser, prochain concert, état du site), les prochains concerts, ce qui attend une validation, les dernières actualisations du site, les prochaines échéances, les dernières publications.</dd></div>
      <div><dt><?= $ecran('Notifications', 'notifications') ?></dt><dd>La cloche de la barre du haut : toutes les alertes, à filtrer par niveau et par type, à classer par niveau, par type ou par date. Voir <a href="#alertes">Tableau de bord, alertes, notifications</a>.</dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <div class="aide-partie__tete"><span class="aide-picto"><?= icone('communication') ?></span><h3>Pilotage de la communication</h3></div>
    <p>Ce qui se dit autour des concerts : ce qui est prévu, ce qui est fait, ce que cela a donné. Une « action » est une publication sur un réseau ou une lettre, rattachée aux concerts qu'elle concerne.</p>
    <dl class="aide-ecrans">
      <div><dt><?= $ecran('Tableau de bord éditorial', 'editorial') ?></dt><dd>Chaque concert à venir avec ses actions, et ceux pour lesquels rien n'est prévu (bouton « Prévoir », qui prépare d'un clic les publications du concert, déjà rédigées) ; le calendrier éditorial du mois : concerts, actions, fins d'embargo.</dd></div>
      <div><dt><?= $ecran('Social Media', 'social') ?></dt><dd>Les publications sur les réseaux : à préparer, programmées, publiées. « Nouvelle publication » en crée une ; « Les concerts du mois » prépare celle du mois prochain. Rappelle les comptes de l'artiste.</dd></div>
      <div><dt><?= $ecran('Newsletter', 'newsletter') ?></dt><dd>Les lettres : à préparer, programmées, envoyées. « Nouvelle lettre » en crée une. Montre l'état des inscriptions.</dd></div>
      <div><dt><?= $ecran('Inscriptions à la lettre', 'inscrits') ?></dt><dd>Les adresses venues du formulaire du site : inscrites aussitôt (et envoyées à la liste Mailjet), ou désinscrites. Pour chacune, si le mail de confirmation est parti. Renvoyer ce mail, désinscrire, ajouter une adresse à la main, exporter en CSV.</dd></div>
      <div><dt><?= $ecran('Règles de préparation', 'regles') ?></dt><dd>Ce que Pupitre prépare de lui-même (la lettre du mois, l'annonce de chaque concert) et ses réglages. Voir <a href="#regles">Régler les règles de préparation</a>.</dd></div>
      <div><dt><?= $ecran('Modèles de publication', 'modeles') ?></dt><dd>« Annonce de concert », « Les concerts du mois », « Retour sur un concert » : pour chacun, la consigne donnée à l'IA, un texte-type et l'image de fond du visuel. Voir <a href="#modeles-publication">Les modèles de publication</a>.</dd></div>
      <div><dt><?= $ecran('Modèles de lettre', 'modeles_lettre') ?></dt><dd>Les mises en page HTML des lettres, avec leurs zones actives. Voir <a href="#modeles-lettre">Charger la mise en page d'une lettre</a>.</dd></div>
      <div><dt><?= $ecran('Comptes sociaux', 'comptes_sociaux') ?></dt><dd>Les abonnés, les impressions, les interactions et les mentions J'aime de chaque compte, sur 30 jours à 12 mois. Les chiffres sont lus dans Metricool, chaque nuit ou à la demande.</dd></div>
      <div><dt><?= $ecran('Point de l\'équipe', 'point') ?></dt><dd>Le mail interne qui part chaque semaine vers l'équipe : les dates des prochains mois, les publications prévues, les points de vigilance. On y règle le jour, l'heure, les destinataires, et les textes du message.</dd></div>
      <div><dt><?= $ecran('Résultats des publications', 'resultats') ?></dt><dd>Ce qui a été publié sur les réseaux, par Pupitre ou autrement, et ce que chaque publication a donné. Les chiffres sont lus dans Metricool.</dd></div>
      <div><dt><?= $ecran('Veille', 'veille') ?></dt><dd>Ce qui se publie sur <?= e($artiste) ?> : chaque signalement se lit, puis se retient, se partage ou s'écarte, un par un ou plusieurs d'un coup (cases à cocher). Les « Sources suivies » : des flux RSS ou Atom, des pages à surveiller, des adresses annoncées, relevés à la fréquence choisie.</dd></div>
      <div><dt><?= $ecran('Courrier', 'courrier') ?></dt><dd>Les mails envoyés par Pupitre, et ce qui en est revenu : réponses, messages d'absence, avis de non-remise.</dd></div>
      <div><dt><?= $ecran('Images des concerts', 'depots') ?></dt><dd>Les zones de dépôt où les organisateurs déposent photos et vidéos, concert par concert.</dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <div class="aide-partie__tete"><span class="aide-picto"><?= icone('concerts') ?></span><h3>Concerts</h3></div>
    <p>Les concerts et leurs dates. Le statut se règle sur le concert, et vaut pour toutes ses dates : à valider, publié, sous embargo, non publié. Seul un concert publié paraît sur le site. Une date peut seulement être masquée : elle reste dans l'agenda de l'équipe, sans sortir sur le site.</p>
    <dl class="aide-ecrans">
      <div><dt><?= $ecran('Concerts', 'agenda') ?></dt><dd>Toutes les représentations, avec leurs filtres (période, statut, maison, recherche) ; les statuts du titre sont des liens, qui filtrent. « Nouveau concert » ouvre une fiche vierge. En cochant des lignes : « Valider et publier », « Mettre sous embargo » (avec une date de publication), « Ne pas publier », « Remettre à valider ». Les sorties d'albums n'y figurent pas : elles se lisent sous « Albums ».</dd></div>
      <div><dt>Fiche d'un concert</dt><dd>Titre, orchestre, lieu, représentations, programme, participants, présentation et liens, contact communication. À droite : la carte « Publication » (le statut du concert et ses gestes), les périodes d'activité qui le contiennent, sa communication (« Prévoir une action »), ses images, ce qui manque à la fiche, ses dates (chacune s'affiche ou se masque), son espace de dépôt médias, les notes de l'artiste. La carte « Infos trouvées par l'IA » propose ce qui manque à la fiche.</dd></div>
      <div><dt><?= $ecran('Périodes d\'activité', 'periodes') ?></dt><dd>Une production lyrique, une résidence, des répétitions, un enregistrement, une tournée : un titre, un type, des dates de début et de fin, l'institution, le lieu, une description, un visuel, et les concerts qui en font partie (rattachés, jamais dupliqués). Même statut de publication qu'un concert. Publiée, la période s'inscrit dans l'agenda du site, dessinée comme une plage.</dd></div>
      <div><dt><?= $ecran('Espaces médias', 'espaces') ?></dt><dd>Tous les concerts et leur espace de dépôt médias : dates, orchestre, salle, état de l'espace, lien externe, fichiers reçus. « Générer » pour ceux qui n'en ont pas (un par un ou en masse), « Copier le lien », « Ouvrir », « Préparer le mail » : le mail de transmission s'ouvre dans votre messagerie, dans la langue du contact.</dd></div>
      <div><dt><?= $ecran('Extrait de l\'agence', 'imports') ?></dt><dd>Bouton « Importer l'agenda de l'agence » : on dépose le document de l'agence artistique, l'IA le lit, vous validez ligne par ligne.</dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <div class="aide-partie__tete"><span class="aide-picto"><?= icone('disques') ?></span><h3>Albums</h3></div>
    <p>La discographie : chaque album, sa date de sortie, ses liens d'écoute et de commande, ses critiques, et les distinctions reçues.</p>
    <dl class="aide-ecrans">
      <div><dt><?= $ecran('Albums', 'disques') ?></dt><dd>Les albums, dans l'ordre du site, avec leur date de sortie (prise dans l'agenda de l'agence quand elle s'y trouve) et ce qui reste à renseigner. « Nouvel album » ouvre une fiche vierge.</dd></div>
      <div><dt>Fiche d'un album</dt><dd>Informations générales, textes, liens d'écoute et de commande, distinctions, visuels, critiques, et la carte « Sortie ». La carte « Infos trouvées par l'IA » propose le label, l'année, les œuvres, les liens…</dd></div>
      <div><dt><?= $ecran('Distinctions', 'distinctions') ?></dt><dd>Les récompenses, rattachées chacune à un album.</dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <div class="aide-partie__tete"><span class="aide-picto"><?= icone('presse') ?></span><h3>Presse</h3></div>
    <dl class="aide-ecrans">
      <div><dt><?= $ecran('Presse', 'presse') ?></dt><dd>La revue de presse : la composition de l'accueil, puis la collection des articles, qui se trie et se filtre en cliquant sur les en-têtes de colonne. Les articles « à la une » donnent aussi les citations qui tournent à l'ouverture du site.</dd></div>
      <div><dt>Fiche d'un article</dt><dd>Média, titre, type, chapeau, résumé, citations (dont la « Citation principale »), concerts et albums associés, publication et mise en avant.</dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <div class="aide-partie__tete"><span class="aide-picto"><?= icone('carriere') ?></span><h3>Carrière</h3></div>
    <p>Le parcours de l'artiste et le carnet d'adresses où puisent les concerts et la communication.</p>
    <dl class="aide-ecrans">
      <div><dt><?= $ecran('Parcours', 'parcours') ?></dt><dd>Les fonctions, puis les grands débuts et collaborations, dans l'ordre où le site les montre.</dd></div>
      <div><dt><?= $ecran('Orchestres du monde', 'orchestres') ?></dt><dd>La collection des orchestres et ensembles dirigés. Signale les orchestres de concerts qui ne sont pas encore référencés.</dd></div>
      <div><dt><?= $ecran('Carte interactive', 'carte') ?></dt><dd>Les lignes de la carte du monde du site : un orchestre, une ville, un point. Une ligne « à confirmer » se vérifie avant d'être tenue pour sûre.</dd></div>
      <div><dt><?= $ecran('Annuaire', 'annuaire') ?></dt><dd>Les fiches des orchestres, ensembles, salles, festivals, solistes, compositeurs, maisons de disques, médias, photographes, producteurs et agences, avec leurs comptes sur les réseaux et leurs contacts.</dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <div class="aide-partie__tete"><span class="aide-picto"><?= icone('site') ?></span><h3>Site internet</h3></div>
    <p>Ce que le site affiche, ses traductions, et sa mise en ligne. Rien de ce qui se fait ici ne paraît avant « Publier ».</p>
    <dl class="aide-ecrans">
      <div><dt><?= $ecran('Textes du site', 'blocs') ?></dt><dd>Les sections de la page d'accueil, dans leur ordre. Chaque bloc s'affiche ou se masque (« Masquer », « Afficher ») et se règle (« Régler ») : ses textes, ses intitulés et boutons, ce qu'il affiche. « Général » porte ce qui vaut pour tout le site.</dd></div>
      <div><dt><?= $ecran('Blocs visuels', 'visuels') ?></dt><dd>Les images et les vidéos des blocs visuels de l'accueil (une vidéo en tête, et les vidéos publiées du bloc forment une galerie), et la photographie de fond du bloc de contact.</dd></div>
      <div><dt><?= $ecran('Pages légales', 'pages_site') ?></dt><dd>Les mentions légales, la politique de confidentialité et les crédits : chacune se rédige ici, une fois par langue, en texte simple. L'écran compte les passages « à compléter » de chaque page. Le signe <code>{{date}}</code> y écrit la date de la dernière publication du site (« Dernière mise à jour : {{date}} »).</dd></div>
    </dl>
    <p class="aide-ecrans__rubrique">Données</p>
    <dl class="aide-ecrans aide-ecrans--suite">
      <div><dt><?= $ecran('Playlist', 'musiques') ?></dt><dd>Les titres du lecteur du site, le morceau d'ouverture, l'analyse des bandes-son.</dd></div>
      <div><dt><?= $ecran('Téléchargements', 'contenu', ['type' => 'telechargements']) ?></dt><dd>Les ressources de l'espace de téléchargement.</dd></div>
      <div><dt><?= $ecran('Contacts et réseaux', 'contenu', ['type' => 'contacts']) ?></dt><dd>Les contacts et les comptes de l'artiste que le site affiche.</dd></div>
    </dl>
    <p class="aide-ecrans__rubrique">Mise en ligne</p>
    <dl class="aide-ecrans aide-ecrans--suite">
      <div><dt><?= $ecran('Traductions', 'traductions') ?></dt><dd>Tous les textes, langue par langue : saisir une traduction, demander une proposition à l'IA, valider.</dd></div>
      <div><dt><?= $ecran('Langues', 'langues') ?></dt><dd>Les langues du site : en ajouter, en retirer, régler leur ordre ; les intitulés de l'interface du site.</dd></div>
      <div><dt><?= $ecran('Apparence', 'apparence') ?></dt><dd>La couleur de fond du site (pilote).</dd></div>
      <div><dt><?= $ecran('Aperçus et validations', 'apercus') ?></dt><dd>Montrer le site tel qu'il serait publié, sans le publier, et le faire valider par procès-verbal.</dd></div>
      <div><dt><?= $ecran('Publication', 'site') ?></dt><dd>L'écran « Le site » : les écarts entre Pupitre et le site, « Publier », « Revenir à la publication précédente », l'historique.</dd></div>
      <div><dt><?= $ecran('Statistiques du site', 'statistiques') ?></dt><dd>La fréquentation du site, lue dans Metricool : visiteurs, visites, pages vues, aujourd'hui, pages les plus vues, pays, origine des visites.</dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <div class="aide-partie__tete"><span class="aide-picto"><?= icone('medias') ?></span><h3>Médiathèque</h3></div>
    <dl class="aide-ecrans">
      <div><dt><?= $ecran('Médiathèque', 'medias') ?></dt><dd>Tous les fichiers, communs au site et à la communication : images, sons, vidéos, déposés ou désignés par une adresse externe. La fiche d'un média porte son texte alternatif, son crédit, ses droits d'usage, et dit où il est employé.</dd></div>
      <div><dt><?= $ecran('Visuels de la nuée', 'nuee') ?></dt><dd>Le vol d'étourneaux du site, dessiné par son propre moteur avec ses réglages, en images PNG aux formats des réseaux (fond du site, noir, blanc, une couleur, ou sans fond ; des points clairs ou sombres selon le fond, ou d'une couleur choisie ; plus ou moins de points), en carrousel (des images qui, mises bord à bord, n'en font qu'une) ou en vidéo d'une durée choisie. Le vol se regarde en direct et s'arrête à l'instant voulu. « Générer » télécharge les fichiers et les range dans la médiathèque, d'un geste (deux cases, cochées par défaut) ; un modèle de publication peut prendre ce vol comme fond de ses visuels.</dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <div class="aide-partie__tete"><span class="aide-picto"><?= icone('administration') ?></span><h3>Administration</h3></div>
    <dl class="aide-ecrans">
      <div><dt><?= $ecran('Comptes', 'comptes') ?></dt><dd>Créer un compte, changer un rôle, envoyer un lien de connexion, désactiver (pilote).</dd></div>
      <div><dt><?= $ecran('Réglages', 'reglages') ?></dt><dd>L'artiste et son site (dont la durée des citations de l'ouverture), les maisons, Metricool, et l'état des connexions de ce poste (pilote).</dd></div>
      <div><dt><?= $ecran('Mails', 'mails') ?></dt><dd>Tous les mails que Pupitre envoie : leur mise en page commune, à la charte du site, et leurs textes, qui se saisissent là et restent en mémoire (pilote).</dd></div>
      <div><dt><?= $ecran('Base de données', 'base') ?></dt><dd>Les sauvegardes et les mises à niveau de la base (pilote).</dd></div>
      <div><dt><?= $ecran('Consommation de l\'IA', 'ia') ?></dt><dd>Ce que Pupitre a demandé à l'IA : appels, jetons et recherches par service et par modèle, coût estimé d'après les tarifs saisis, budget du mois (pilote).</dd></div>
      <div><dt><?= $ecran('Journal', 'journal') ?></dt><dd>Tout ce qui a été créé, modifié, supprimé, validé : par qui, quand.</dd></div>
      <div><dt><?= $ecran('Bibliothèque d\'interface', 'interface') ?></dt><dd>La charte de Pupitre sur pièces (pilote) : sans usage au quotidien.</dd></div>
    </dl>
  </div>

  <h3 class="aide-sous-titre" id="je-veux">Je veux… j'ouvre…</h3>
  <div class="defile aide-defile"><table class="tableau aide-tableau">
    <thead><tr><th scope="col">Je veux…</th><th scope="col">J'ouvre…</th></tr></thead>
    <tbody>
      <tr><th scope="row">Ajouter un concert</th><td><?= $ecran('Concerts', 'agenda') ?>, puis « Nouveau concert ». Il naît « à valider »</td></tr>
      <tr><th scope="row">Valider un concert et le faire paraître</th><td>La fiche du concert, carte « Publication », « Valider et publier » ; puis <?= $ecran('Publication', 'site') ?>, « Publier »</td></tr>
      <tr><th scope="row">Valider plusieurs concerts d'un coup</th><td><?= $ecran('Concerts', 'agenda', ['etat' => 'a_valider', 'periode' => 'tout']) ?> : cocher, puis « Valider et publier »</td></tr>
      <tr><th scope="row">Programmer la publication d'un concert</th><td>La fiche du concert, carte « Publication », « Mettre sous embargo » avec la date et l'heure ; « Modifier la date » ou « Annuler la programmation » ensuite. À l'échéance, Pupitre publie le concert de lui-même</td></tr>
      <tr><th scope="row">Ne pas montrer une des dates d'un concert</th><td>La fiche du concert, carte « Dates », « Masquer cette date ». « Afficher cette date » la remet</td></tr>
      <tr><th scope="row">Générer l'espace de dépôt médias d'un concert, envoyer son lien</th><td><?= $ecran('Espaces médias', 'espaces') ?>, « Générer », puis « Copier le lien » ou « Préparer le mail » ; ou la fiche du concert, carte « Espace de dépôt médias »</td></tr>
      <tr><th scope="row">Inscrire une production lyrique, une résidence, une tournée</th><td><?= $ecran('Périodes d\'activité', 'periodes') ?>, « Nouvelle période », puis cocher les concerts qui en font partie</td></tr>
      <tr><th scope="row">Reprendre l'agenda envoyé par l'agence</th><td><?= $ecran('Concerts', 'agenda') ?>, « Importer l'agenda de l'agence »</td></tr>
      <tr><th scope="row">Préparer une publication pour un concert</th><td>La fiche du concert, « Prévoir une action » : une publication par réseau, déjà rédigée ; ou <?= $ecran('Tableau de bord éditorial', 'editorial') ?>, « Prévoir »</td></tr>
      <tr><th scope="row">Préparer « Les concerts du mois »</th><td><?= $ecran('Social Media', 'social') ?>, « Les concerts du mois »</td></tr>
      <tr><th scope="row">Donner l'image de fond d'un type de publication</th><td><?= $ecran('Modèles de publication', 'modeles') ?>, le modèle, « Image de fond »</td></tr>
      <tr><th scope="row">Charger la mise en page d'une lettre</th><td><?= $ecran('Modèles de lettre', 'modeles_lettre') ?>, « Charger un modèle »</td></tr>
      <tr><th scope="row">Faire chercher à l'IA les infos d'un concert ou d'un album</th><td>La fiche, carte « Infos trouvées par l'IA », « Chercher les infos avec l'IA »</td></tr>
      <tr><th scope="row">Enrichir plusieurs concerts d'un coup avec l'IA</th><td><?= $ecran('Concerts', 'agenda') ?> : cocher les concerts, puis « Enrichir avec l'IA » (huit au plus par envoi). Ce qu'elle trouve attend sur chaque fiche : puce « infos de l'IA à relire »</td></tr>
      <tr><th scope="row">Savoir ce que veut dire un statut</th><td><a href="#statuts">Les statuts et ce qu'ils veulent dire</a></td></tr>
      <tr><th scope="row">Savoir si une publication a bien paru</th><td>La fiche de la publication, « Contrôle de la parution »</td></tr>
      <tr><th scope="row">Voir ce qui est prévu ce mois-ci</th><td><?= $ecran('Tableau de bord éditorial', 'editorial', [], '#calendrier') ?>, le calendrier éditorial</td></tr>
      <tr><th scope="row">Préparer la lettre du mois</th><td><?= $ecran('Newsletter', 'newsletter') ?></td></tr>
      <tr><th scope="row">Changer ce que Pupitre prépare tout seul</th><td><?= $ecran('Règles de préparation', 'regles') ?></td></tr>
      <tr><th scope="row">Savoir ce qu'une publication a donné</th><td><?= $ecran('Résultats des publications', 'resultats') ?></td></tr>
      <tr><th scope="row">Savoir ce qui se publie sur l'artiste</th><td><?= $ecran('Veille', 'veille') ?></td></tr>
      <tr><th scope="row">Suivre un flux RSS, une page, l'adresse d'un article à paraître</th><td><?= $ecran('Veille', 'veille', [], '#sources') ?>, « Sources suivies », « Ajouter une source »</td></tr>
      <tr><th scope="row">Voir qui s'est inscrit à la lettre, exporter les adresses</th><td><?= $ecran('Inscriptions à la lettre', 'inscrits') ?></td></tr>
      <tr><th scope="row">Récupérer les photos d'un concert</th><td><?= $ecran('Images des concerts', 'depots') ?></td></tr>
      <tr><th scope="row">Savoir si un mail est arrivé, lire une réponse</th><td><?= $ecran('Courrier', 'courrier') ?></td></tr>
      <tr><th scope="row">Changer le texte d'un mail envoyé par Pupitre</th><td><?= $ecran('Mails', 'mails') ?> ; pour le point de l'équipe, aussi <?= $ecran('Point de l\'équipe', 'point', [], '#textes') ?>. Voir <a href="#faire-mails">Écrire les textes des mails</a>.</td></tr>
      <tr><th scope="row">Changer un texte de la page d'accueil</th><td><?= $ecran('Textes du site', 'blocs') ?>, « Régler » sur le bloc</td></tr>
      <tr><th scope="row">Masquer une section du site</th><td><?= $ecran('Textes du site', 'blocs') ?>, « Masquer »</td></tr>
      <tr><th scope="row">Changer une photo ou une vidéo de l'accueil</th><td><?= $ecran('Blocs visuels', 'visuels') ?></td></tr>
      <tr><th scope="row">Monter une galerie de vidéos, en régler l'ordre</th><td><?= $ecran('Blocs visuels', 'visuels') ?>, le bloc, « Ajouter un élément à ce bloc » (plusieurs fichiers d'un coup), puis « Ordre des éléments »</td></tr>
      <tr><th scope="row">Modifier les mentions légales, la confidentialité ou les crédits</th><td><?= $ecran('Pages légales', 'pages_site') ?>, « Modifier », puis publier</td></tr>
      <tr><th scope="row">Faire tourner des citations de presse à l'ouverture du site</th><td>La fiche de l'article (<?= $ecran('Presse', 'presse') ?>) : « Publié », « À la une », et une « Citation principale ». Durée : <?= $ecran('Réglages', 'reglages') ?></td></tr>
      <tr><th scope="row">Ajouter un article de presse</th><td><?= $ecran('Presse', 'presse') ?>, « Importer depuis une adresse » ou « Nouvel article »</td></tr>
      <tr><th scope="row">Ajouter un album, une distinction</th><td><?= $ecran('Albums', 'disques') ?>, <?= $ecran('Distinctions', 'distinctions') ?></td></tr>
      <tr><th scope="row">Changer la musique du site</th><td><?= $ecran('Playlist', 'musiques') ?></td></tr>
      <tr><th scope="row">Traduire, ajouter une langue</th><td><?= $ecran('Traductions', 'traductions') ?>, <?= $ecran('Langues', 'langues') ?></td></tr>
      <tr><th scope="row">Changer la couleur de fond du site</th><td><?= $ecran('Apparence', 'apparence') ?></td></tr>
      <tr><th scope="row">Montrer le site avant de le publier, le faire valider</th><td><?= $ecran('Aperçus et validations', 'apercus') ?></td></tr>
      <tr><th scope="row">Mettre le site à jour</th><td><?= $ecran('Publication', 'site') ?></td></tr>
      <tr><th scope="row">Voir la fréquentation du site</th><td><?= $ecran('Statistiques du site', 'statistiques') ?>. Voir <a href="#faire-statistiques">Lire les statistiques du site</a></td></tr>
      <tr><th scope="row">Retrouver ou déposer une image</th><td><?= $ecran('Médiathèque', 'medias') ?></td></tr>
      <tr><th scope="row">Faire une image ou une vidéo du vol d'étourneaux pour les réseaux</th><td><?= $ecran('Visuels de la nuée', 'nuee') ?></td></tr>
      <tr><th scope="row">Retrouver le compte d'un orchestre sur un réseau</th><td><?= $ecran('Annuaire', 'annuaire') ?>, sa fiche, « Comptes sociaux »</td></tr>
      <tr><th scope="row">Ajouter un orchestre à la carte du monde</th><td><?= $ecran('Orchestres du monde', 'orchestres') ?>, puis <?= $ecran('Carte interactive', 'carte') ?></td></tr>
      <tr><th scope="row">Donner un accès à quelqu'un</th><td><?= $ecran('Comptes', 'comptes') ?>, « Nouveau compte »</td></tr>
      <tr><th scope="row">Valider, refuser, reporter plusieurs actions d'un coup</th><td><?= $ecran('Tableau de bord', 'bord') ?>, « Actions à réaliser » : cochez les lignes, puis le bouton de l'action</td></tr>
      <tr><th scope="row">Savoir ce qui a changé dans Pupitre</th><td><?= $ecran('Nouveautés', 'versions') ?>, au pied du menu et dans le menu du compte</td></tr>
      <tr><th scope="row">Savoir qui a fait quoi</th><td><?= $ecran('Journal', 'journal') ?>, ou le journal en bas de chaque fiche</td></tr>
      <tr><th scope="row">Voir ce que voit l'artiste</th><td>Le menu du compte, <?= $ecran('Vue de l\'artiste', 'artiste') ?></td></tr>
    </tbody>
  </table></div>
  <?= $retour ?>
</section>

<?php /* ================================================================== 3. Comment faire */ ?>
<section class="aide-section" id="comment-faire">
  <h2><?= $chapitre('comment-faire') ?>Comment faire</h2>
  <p class="aide-chapo">Les gestes courants, pas à pas. Partout, les textes se saisissent en <?= e($langue_redaction) ?> ; partout, « Enregistrer » ne change que Pupitre, jamais le site.</p>

  <section class="carte aide-carte" id="faire-concert">
    <h3>Inscrire un concert et le faire paraître</h3>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Concerts', 'agenda') ?> et cliquez <?= $ecran('Nouveau concert', 'concert', ['id' => 'nouveau']) ?>.</li>
      <li>Remplissez la fiche : « Titre », « Orchestre ou ensemble », le lieu (« Salle », « Ville », « Pays »), au moins une représentation (« Date », « Heure »), le programme, les participants. Cliquez « Créer le concert » (la case « Chercher avec l'IA les infos qui manquent, après la création » est cochée d'office quand l'IA est configurée).</li>
      <li>Le concert existe, <strong>« à valider »</strong> : rien ne sort sur le site. La carte « Pour annoncer » dit ce qui manque encore à la fiche ; la carte « Infos trouvées par l'IA » montre ce que l'IA a trouvé sur le web (salle, billetterie, heures, programme, participants), avec la page où elle l'a lu. Cochez ce que vous reprenez, « Reprendre ce qui est coché » ; ce que vous avez déjà saisi n'est jamais touché.</li>
      <li>Quand la fiche est relue : carte « Publication », « Valider et publier ». Le concert est « publié », avec toutes ses dates. Pas encore le moment ? « Mettre sous embargo », avec la date et l'heure où Pupitre le publiera de lui-même ; ou « Ne pas publier ». Plusieurs concerts à valider : cochez-les dans la liste, « Valider et publier ».</li>
      <li>Une date que le site ne doit pas montrer (une séance scolaire, une date pas encore annoncée par l'organisateur) : carte « Dates », « Masquer cette date ». Une date ajoutée ensuite à la fiche d'un concert publié paraît avec lui ; une date ajoutée par l'extrait de l'agence entre masquée, à vous de l'afficher.</li>
      <li>Le pilote publie le site (<?= $ecran('Publication', 'site') ?>, « Publier ») : le concert paraît sur le site, avec ses dates affichées.</li>
    </ol>
    <div class="defile aide-defile"><table class="tableau aide-tableau">
      <thead><tr><th scope="col">Statut du concert</th><th scope="col">Ce qu'il veut dire</th><th scope="col">Sur le site</th><th scope="col">Comment on le pose</th></tr></thead>
      <tbody>
        <tr><th scope="row">À valider</th><td>Le concert est enregistré, pas encore relu.</td><td>Non</td><td>D'office à la création ; « Remettre à valider ».</td></tr>
        <tr><th scope="row">Publié</th><td>Le concert est validé.</td><td>Oui, avec ses dates affichées, à la prochaine publication du site.</td><td>« Valider et publier ».</td></tr>
        <tr><th scope="row">Sous embargo</th><td>Retenu jusqu'à une date programmée, ou jusqu'à un geste.</td><td>Non. À l'échéance, Pupitre le publie seul.</td><td>« Mettre sous embargo », avec ou sans date.</td></tr>
        <tr><th scope="row">Non publié</th><td>Volontairement masqué.</td><td>Non</td><td>« Ne pas publier ». Rien n'est supprimé.</td></tr>
      </tbody>
    </table></div>
    <ul class="aide-liste">
      <li><strong>« Ne pas publier »</strong> (carte « Publication », ou la liste en cochant) retire tout le concert du site sans rien supprimer. « Valider et publier » le remet.</li>
      <li><strong>Une date masquée</strong> ne sort pas sur le site, quel que soit le statut du concert : fiche, carte « Dates », « Masquer cette date » ou « Afficher cette date ». La liste la signale par « date masquée ».</li>
      <li><strong>Une date annulée</strong> ne vient que de l'extrait de l'agence (date absente ou annulation, que vous avez validée). La fiche la montre barrée ; « Rétablir cette date » la remet.</li>
      <li><strong>« À la une »</strong> met le concert en avant sur le site. C'est aussi ce qui en fait une « grande date » de la lettre trimestrielle.</li>
      <li>Les dates et les heures sont celles de la salle. Le « Fuseau de la salle » ne sert qu'à montrer l'heure de l'artiste.</li>
    </ul>
  </section>

  <section class="carte aide-carte" id="faire-import">
    <h3>Importer l'extrait de l'agence</h3>
    <p>L'agence artistique tient un document des engagements. Plutôt que de le ressaisir, on le dépose : l'IA le lit, le programme le compare à l'agenda, vous validez.</p>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Concerts', 'agenda') ?>, « Importer l'agenda de l'agence ».</li>
      <li>Carte « Déposer un extrait » : choisissez le fichier (PDF, tableur .xlsx ou .csv, texte) ou collez le texte, puis « Déposer et lire ».</li>
      <li>La lecture prend d'une à quelques minutes ; la page se met à jour seule. Si rien n'avance, « Lancer maintenant ».</li>
      <li>Le résultat est rangé par nature : « Nouvelles dates », « Dates modifiées », « Programmes changés », « Annulations annoncées par le document », « Dates de l'agenda absentes de l'extrait », « Cas douteux ». La rubrique « Contrôle » signale ce qui manque ou étonne.</li>
      <li>Ce qui attend votre décision est rassemblé en tête, sous « À trancher » ; ce qui est déjà décidé est replié dessous. Décidez ligne par ligne (« Valider », « Refuser », « Corriger »), ou cochez plusieurs lignes (« Tout cocher ») puis « Valider les lignes cochées » ou « Refuser les lignes cochées ».</li>
      <li>« Proposer les traductions des concerts » demande à l'IA les traductions manquantes ; elles attendent ensuite sur l'écran « Traductions ».</li>
    </ol>
    <p class="aide-note">Un concert nouveau entre « à valider » : il ne sort pas sur le site. Une date que l'extrait ajoute à un concert déjà publié entre masquée : elle ne sort pas tant que vous ne l'affichez pas (fiche du concert, carte « Dates »). Une date de l'agenda absente du document n'est ni annulée ni dépubliée d'office : la refuser la garde, la valider l'annule. Le document est confidentiel ; il est envoyé à l'IA pour être lu, et son contenu n'est écrit dans aucun journal.</p>
  </section>

  <section class="carte aide-carte" id="faire-communication">
    <h3>Préparer la communication d'un concert</h3>
    <p>On ne communique que sur un concert publié : un concert « à valider » ou « sous embargo » ne peut pas encore avoir de communication. Un concert passé peut avoir son « retour ».</p>
    <ol class="aide-etapes">
      <li>Depuis la fiche du concert, carte « Communication », cliquez « Prévoir une action » ; ou, depuis le <?= $ecran('Tableau de bord éditorial', 'editorial') ?>, « Prévoir » sur la ligne du concert. <strong>Un clic suffit</strong> : Pupitre crée aussitôt une publication par réseau, rattachée au concert, avec le modèle qui convient à sa date : « Annonce de concert » pour un concert à venir, « Retour sur un concert » pour un concert passé (voir <a href="#modeles-publication">Les modèles de publication</a>). La date prévue est calculée (l'annonce, quelques jours avant le concert ; le retour, deux jours après), jamais avant demain.</li>
      <li><strong>Le texte arrive pré-rédigé.</strong> L'IA écrit un texte par réseau, en anglais, d'après la consigne du modèle, la fiche du concert (dates, lieu, programme, solistes, billetterie) et les extraits de presse vérifiés. Il apparaît en proposition au-dessus du champ « Texte de la publication » quelques instants plus tard (la page se met à jour seule) : relisez-le, « Reprendre ce texte » ou corrigez-le. Sans IA, le champ reçoit le texte-type du modèle, à compléter. « Rédiger avec l'IA » le redemande plus tard.</li>
      <li><strong>Les visuels.</strong> Quand le modèle a une image de fond, les visuels se dessinent tout seuls à la première ouverture de la fiche, aux formats du réseau, et sont joints (une seule fois). Vous pouvez en importer d'autres, ou « Générer les visuels d'après le gabarit » pour les redessiner après avoir corrigé les textes.</li>
      <li><strong>Les comptes à identifier.</strong> La carte du même nom donne, pour ce réseau, les comptes vérifiés de l'orchestre, de la salle et des solistes du concert, prêts à coller (« Copier »). S'il en manque, « Chercher les comptes manquants avec l'IA ».</li>
      <li>Quand tout est prêt, passez le « Statut » à « Programmée » (une date prévue est requise), et programmez la publication dans Metricool (ou publiez sur le réseau lui-même). Pupitre vérifie ensuite qu'elle a bien paru : voir <a href="#controle-parution">Savoir si une publication a bien paru</a>.</li>
    </ol>
    <p class="aide-note">« Publication libre », à côté du bouton « Prévoir une action », ouvre le formulaire vide, pour une publication sans modèle. Pupitre prépare, garde la trace et contrôle ; il ne publie rien sur les réseaux à votre place.</p>
  </section>

  <section class="carte aide-carte" id="faire-agenda">
    <h3>Suivre la communication de la saison</h3>
    <p><?= $ecran('Agenda de la communication', 'frise') ?> (depuis la version 1.13) montre la saison sur une frise : les concerts dans l'ordre des dates, la ligne « aujourd'hui », et pour chacun où en est sa communication. Rien ne s'y saisit : tout est lu dans les fiches des concerts, leurs publications et leurs zones de dépôt.</p>
    <ol class="aide-etapes">
      <li><strong>La frise de la saison.</strong> Chaque concert montre son statut sur le site, « Next concert » et « In pictures » avec une pastille Instagram et une pastille Facebook (rouge : en retard ; orange : l'échéance est demain ou aujourd'hui ; vert plein : publié ou programmé ; vert cerclé : l'échéance est à deux jours ou plus ; un clic ouvre la publication), ses images, et son parcours en miniature : un point par étape, à la couleur de son état. Un nombre rouge sur le concert dit ce qui est en retard. Les concerts passés restent sur la frise, grisés : « Précédents » y ramène. « À traiter » ne garde que les concerts qui demandent une action, « À la une » les grandes dates. « Précédents », « Aujourd'hui », « Suivants » (ou les flèches du clavier) font défiler la frise ; la bande de la saison, au-dessus, montre où l'on est.</li>
      <li><strong>Les lettres</strong> ont leurs deux lignes au-dessus des concerts, car elles n'appartiennent à aucun : les mensuelles et les trimestrielles. Une lettre en pointillés sera préparée par la règle ; un clic ouvre une lettre existante.</li>
      <li><strong>Le parcours d'un concert.</strong> Un clic sur un concert ouvre son parcours, étape par étape : la mise en ligne sur le site ; l'annonce « Next concert » (J-<?= (int) $jours_annonce ?>) ; la zone de dépôt, créée et partagée d'elle-même J-<?= (int) $r['depot']['jours'] ?> ; le concert ; « In pictures », le retour en images, J+<?= (int) $r['retour']['jours'] ?> après la dernière date. Chaque étape dit son état : fait, programmé, à faire, à faire bientôt, en retard, en attente (« In pictures » attend les images), pas encore préparé (une règle ou un geste viendra), non applicable. L'annonce « Next concert » est une seule étape, même publiée en plusieurs fois : deux publications sur le même réseau y sont signalées « en double », avec un lien vers chacune, pour supprimer celle qui est de trop ; « Préparer » n'en crée jamais une seconde. Sous la frise : ce qui reste à faire, par échéance, et les lettres qui citent le concert. La même carte, « Parcours de communication », est en tête de la fiche du concert.</li>
      <li><strong>In pictures, à la date voulue.</strong> « Préparer In pictures », sous le parcours, prépare la publication à la date choisie (une par réseau, au modèle « Retour sur un concert » ; l'IA en propose le texte). « Déplacer la date », sur l'étape, la change pour tous ses réseaux, tant qu'elle n'est pas publiée ni envoyée à Metricool. « Ajouter un In pictures » en prépare un autre : une tournée, un second temps fort.</li>
    </ol>
    <p class="aide-note">L'agent consulte l'agenda depuis son menu « Concerts », sans les gestes de communication. Un concert terminé depuis plus de <?= (int) (defined('FRISE_CLOS') ? FRISE_CLOS : 30) ?> jours ne compte plus en retard ce qui n'a pas été fait : l'étape dit « non fait ».</p>
  </section>

  <section class="carte aide-carte" id="multi-reseaux">
    <h3>Publier sur plusieurs réseaux en une fois</h3>
    <p>Une même annonce paraît le plus souvent sur plusieurs réseaux. Pupitre la prévoit d'un seul geste : vous écrivez un texte et cochez les réseaux ; il crée <strong>une fiche par réseau</strong>, reliées entre elles. Chaque réseau garde son texte, son statut, sa date de publication et ses visuels, parce qu'on n'écrit pas sur LinkedIn comme sur Instagram et que tout ne paraît pas le même jour.</p>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Social Media', 'social') ?>, « Nouvelle publication » ; ou « Prévoir » depuis un concert : il est alors déjà coché dans « Concerts concernés ».</li>
      <li><strong>« Réseaux ».</strong> Cochez-en un ou plusieurs : Instagram, Facebook, YouTube, LinkedIn, autre réseau. Ceux des règles de préparation sont cochés d'avance<?= $reseaux_regle ? ' (aujourd\'hui : ' . e(implode(', ', $reseaux_regle)) . ')' : '' ?>.</li>
      <li><strong>« Texte de départ ».</strong> Écrivez-le une fois, dans la langue que vous voulez : il vaut pour tous les réseaux cochés. Laissé vide, il faut au moins un intitulé, et l'IA rédigera d'après la fiche du concert.</li>
      <li><strong>« Demander à l'IA le texte de chaque réseau, en anglais ».</strong> Cochée, l'IA adapte votre texte à chaque réseau : longueur, ton, place du lien, comptes vérifiés à identifier. Elle garde votre sujet et vos faits, et n'en ajoute pas.</li>
      <li><strong>« Visuels »</strong> (facultatif). Choisissez un ou plusieurs fichiers : chacun est joint aux réseaux dont il a le format.</li>
      <li>Donnez la date prévue, puis « Prévoir la publication ». Pupitre ouvre la fiche du premier réseau.</li>
    </ol>

    <h4>Sur la fiche : un onglet par réseau</h4>
    <ul class="aide-liste">
      <li>Sous le titre, « Une publication, N réseaux » : chaque onglet ouvre la fiche d'un réseau, avec son statut. « texte proposé » signale qu'une proposition de l'IA y attend.</li>
      <li>Sur chaque fiche, la proposition de l'IA s'affiche au-dessus de votre texte de départ : « Reprendre ce texte » la met à sa place, « Écarter la proposition » la retire. Rien ne change tant que vous n'avez pas choisi.</li>
      <li>« Demander à l'IA le texte de chaque réseau » redemande toutes les propositions d'un coup, après une correction du texte de départ par exemple.</li>
      <li>« Ajouter un réseau » crée une fiche de plus, qui reprend l'intitulé, le texte, la date, les concerts et les visuels. Sur une publication ordinaire, le même bouton s'appelle « Publier aussi sur ».</li>
      <li>La case « Reporter la date prévue et les concerts sur les autres réseaux de cette publication » applique aux autres ce que vous enregistrez ici. Sans elle, vous ne changez que ce réseau. Une fiche déjà publiée n'est plus touchée.</li>
      <li>Le réseau d'une fiche reliée ne se change plus : on ajoute un réseau, ou on supprime la fiche. Supprimer une fiche ne supprime pas les autres.</li>
    </ul>

    <h4>Les visuels : importer, ou générer d'après le gabarit</h4>
    <p>Chaque réseau attend ses formats ; la carte « Visuels » les rappelle.</p>
    <div class="defile aide-defile"><table class="tableau aide-tableau">
      <thead><tr><th scope="col">Réseau</th><th scope="col">Formats attendus</th></tr></thead>
      <tbody>
        <?php foreach (canaux_de('social') as $cle_reseau => $nom_reseau): ?>
          <tr><th scope="row"><?= e($nom_reseau) ?></th><td><?= e(implode(' ; ', array_map(fn($x) => $x[0] . ' ' . $x[1] . ' × ' . $x[2], FORMATS_VISUEL[$cle_reseau] ?? FORMATS_VISUEL['autre']))) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <ul class="aide-liste">
      <li><strong>Importer.</strong> « Importer des fichiers » accepte plusieurs images (JPEG, PNG, WebP) ou vidéos MP4 à la fois. Avec la case « Joindre chaque fichier aux réseaux dont il a le format », un portrait 1080 × 1350 va à Instagram, Facebook et LinkedIn, une story au seul Instagram. Un fichier qui n'a le format d'aucun réseau est joint à tous, avec la mention « hors des formats attendus ». Décochée, la case ne joint qu'au réseau de la fiche.</li>
      <li><strong>Générer.</strong> « Générer les visuels d'après le gabarit » dessine le visuel à chaque format attendu, d'après le <a href="#modeles-publication">modèle de publication</a> de la fiche, à l'identité du site : sa couleur de fond, ses polices, son logo. Quand la publication vient d'un modèle et n'a encore aucun visuel, la carte s'ouvre et les visuels sont générés et joints tout seuls, une fois.
        <ol class="aide-etapes">
          <li>Vérifiez les textes : ils viennent de la fiche du concert et se corrigent librement ; un champ vidé disparaît du visuel. Une annonce porte « Date », « Titre », « Orchestre, ou mention » et « Lieu ». Un retour sur un concert porte « Ligne au-dessus du titre », « Date », « Titre », « Lieu » et « Extrait de presse » (facultatif : les extraits vérifiés des articles associés au concert sont proposés). « Les concerts du mois » porte « Ligne au-dessus du titre », « Titre (le mois) » et « Les concerts », un par ligne : date | titre | lieu.</li>
          <li>« Image de fond » : par défaut, l'image du modèle ; ou une autre image de la médiathèque ; ou « Aucune : fond uni, de la couleur du site ». Les deux curseurs « Cadrage horizontal » et « Cadrage vertical » choisissent ce qui reste visible ; l'image est assombrie vers le bas pour que le texte se lise (sauf si le modèle n'ajoute aucun voile).</li>
          <li>« Formats » : décochez ceux dont vous ne voulez pas. L'aperçu de chaque format se redessine à mesure.</li>
          <li>« Générer et joindre » : les images rejoignent la médiathèque et sont jointes aux réseaux dont elles ont le format, avec le crédit de l'image de fond.</li>
        </ol></li>
      <li>« Retirer » détache un visuel de la fiche ; le fichier reste dans la médiathèque. « Ouvrir » le montre en taille réelle, pour l'enregistrer et le publier.</li>
    </ul>
    <p class="aide-note">Le visuel d'une publication qui vient d'un modèle est dessiné d'après lui (son image de fond, sa disposition) : pour une création particulière, importez vos fichiers. Les annonces que la règle prépare pour un même concert forment de la même façon une seule publication, avec un onglet par réseau.</p>
  </section>

  <section class="carte aide-carte" id="modeles-publication">
    <h3>Les modèles de publication</h3>
    <p>Un modèle dit à Pupitre comment préparer un type de publication. Trois sont livrés : <strong>Annonce de concert</strong>, <strong>Les concerts du mois</strong> et <strong>Retour sur un concert</strong>. Chacun porte la consigne donnée à l'IA pour le texte, un texte-type de repli, et le visuel à générer, avec <strong>l'image de fond que vous fournissez</strong>.</p>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Modèles de publication', 'modeles') ?>, puis le modèle à compléter.</li>
      <li>Carte « Le visuel », « Image de fond » : déposez un fichier (JPEG, PNG ou WebP, en grand format de préférence : un fond de 1080 px de large paraîtra flou) avec son « Crédit de l'image déposée », ou choisissez « ou une image de la médiathèque ». Sans image, le visuel se dessine sur la couleur de fond du site. Le fichier rejoint la médiathèque ; « Retirer l'image de fond de ce modèle » la détache sans la supprimer.</li>
      <li>Réglez le « Cadrage horizontal » et le « Cadrage vertical » (ce qui reste visible de l'image), le « Voile sous le texte » (l'assombrissement sous le texte ; 0 si votre image est déjà dessinée), la « Couleur du texte », la « Ligne au-dessus du titre » et « Le logo du site, en haut du visuel ». L'aperçu se redessine à mesure.</li>
      <li>Carte « Le texte » : « Ce qu'on demande à l'IA » s'ajoute aux consignes communes à toutes les publications (accroche, faits, appel à l'action…) ; « Texte de repli » est posé, en anglais, quand l'IA n'est pas configurée ou ne répond pas, avec des marques comme <code>{{titre}}</code>, <code>{{date}}</code>, <code>{{lieu}}</code>, <code>{{programme}}</code>, <code>{{billetterie}}</code> (une ligne dont la valeur manque disparaît).</li>
      <li>Carte « Les réseaux », « Réseaux proposés d'emblée » : ceux que « Prévoir » prépare d'un clic ; aucun coché, ce sont ceux des règles de préparation. Case « En service : le modèle est proposé » : décochée, le modèle n'est plus proposé. Enregistrez.</li>
    </ol>
    <ul class="aide-liste">
      <li><strong>Annonce de concert</strong> : la date, le titre, l'orchestre et le lieu d'un concert à venir. <strong>Retour sur un concert</strong> : le titre, la date et le lieu d'un concert passé, avec un extrait de presse si l'on en a un. <strong>Les concerts du mois</strong> : la liste des concerts annoncés d'un mois, dans l'ordre des dates.</li>
      <li><strong>Où ils servent.</strong> « Prévoir une action » depuis un concert choisit le modèle de sa date. Sur <?= $ecran('Social Media', 'social') ?>, « Les concerts du mois » prépare la publication du mois prochain (pour un autre mois : « Nouvelle publication », avec <code>&amp;modele=mois&amp;mois=AAAA-MM</code> dans l'adresse).</li>
      <li><strong>Les visuels se génèrent une seule fois</strong>, à la première ouverture de la fiche de la publication ; « Générer les visuels d'après le gabarit » les redessine à la demande, et rien n'est joint avant « Générer et joindre ».</li>
    </ul>
    <p class="aide-note">Les trois modèles livrés n'ont pas d'image de fond : le visuel est alors uni, de la couleur du site. À vous de déposer l'image de chacun.</p>
  </section>

  <section class="carte aide-carte" id="controle-parution">
    <h3>Savoir si une publication a bien paru</h3>
    <p>Quand Metricool est relié, Pupitre contrôle tout seul les publications « programmées » : il vérifie, auprès de Metricool, que <strong>la bonne publication a paru sur le bon réseau</strong>, remplit lui-même la date de publication et l'adresse, et prévient si ce n'est pas le cas. Sur ce poste : <?= $etat($relie['metricool'], 'Metricool relié', 'Metricool non relié : la parution se confirme à la main') ?></p>
    <ul class="aide-liste">
      <li><strong>Quand.</strong> Dix minutes après l'heure prévue, puis toutes les dix minutes tant que la publication est en attente, pendant 48 heures. Le contrôle tourne avec les tâches de fond (le cron du serveur ; à défaut, l'ouverture du tableau de bord le lance) : jamais une page n'attend Metricool. Le bloc « Contrôle de la parution » de la fiche dit où l'on en est, et « Contrôler maintenant » regarde tout de suite.</li>
      <li><strong>Où.</strong> Pupitre regarde la marque du « Mode actif » (<?= $ecran('Réglages', 'reglages') ?> : vrais comptes ou comptes de test), dans le calendrier des publications programmées de Metricool, puis, à défaut, parmi les publications déjà parues sur les comptes. Une publication est « la bonne » quand son réseau, son heure (à six heures près) et son texte correspondent ; un texte un peu retouché est reconnu.</li>
      <li><strong>Retrouvée.</strong> La publication passe à « publiée », avec sa date, son heure et son adresse. Si son texte a été modifié dans Metricool, elle est retrouvée quand même : la fiche le dit.</li>
      <li><strong>KO</strong>, avec la raison : une erreur signalée par Metricool (son motif est donné), une publication bloquée ou restée en brouillon, jamais confirmée sur le téléphone (Instagram attend votre confirmation), une autre publication parue à l'heure prévue, ou aucune publication retrouvée sur le réseau. Une alerte prioritaire « Publication KO » est levée.</li>
      <li><strong>Un souci de connexion n'est jamais un KO.</strong> Si Metricool ne répond pas, ou refuse l'accès, l'état reste tel quel et une alerte d'information le dit ; le contrôle reprend au passage suivant.</li>
      <li><strong>À la main.</strong> Le champ « Date de publication » reste modifiable : pour une publication faite hors Metricool, ou YouTube, dont les publications parues ne se lisent pas. Une action passée à « Publiée » à la main n'est plus jamais KO.</li>
    </ul>
    <p class="aide-note">Si une publication est reportée (nouvelle date ou heure prévue), un ancien verdict KO ne compte plus : elle sera contrôlée à sa nouvelle heure.</p>
  </section>

  <section class="carte aide-carte" id="faire-metricool">
    <h3>Programmer une publication dans Metricool depuis Pupitre</h3>
    <p>Par défaut, Pupitre ne fait que <strong>lire</strong> Metricool. Un pilote peut ouvrir l'écriture (<?= $ecran('Réglages', 'reglages') ?>, carte « Metricool », « Écriture vers Metricool ») : d'abord vers les comptes de test seulement, puis, une fois les essais faits, vers les vrais comptes.</p>
    <ul class="aide-liste">
      <li><strong>Où.</strong> Sur la fiche d'une action Instagram, Facebook ou LinkedIn, sous la date prévue : « Programmer dans Metricool » ou « Envoyer en brouillon ». YouTube se programme dans Metricool.</li>
      <li><strong>Ce qui part.</strong> L'action telle qu'elle est <strong>enregistrée</strong> : son texte, sa date et son heure prévues, ses visuels joints. Enregistrez avant d'envoyer.</li>
      <li><strong>Programmer.</strong> La publication entre au planning de Metricool et paraîtra à l'heure dite. L'action passe à « programmée » ; Pupitre contrôle ensuite la parution, comme pour toute publication programmée.</li>
      <li><strong>Brouillon.</strong> Elle arrive en brouillon dans Metricool : rien ne paraît sans un geste là-bas. L'action reste « à préparer ».</li>
      <li><strong>Corriger.</strong> « Retirer de Metricool », modifier l'action, l'enregistrer, la renvoyer. Une action déjà envoyée ne repart pas deux fois.</li>
      <li><strong>Ce que Pupitre refuse</strong>, en le disant : un texte vide, une date passée, Instagram sans image ni vidéo, un envoi vers les vrais comptes quand l'écriture n'est ouverte que pour les comptes de test.</li>
      <li><strong>Jamais tout seul.</strong> Aucune règle, aucune tâche de fond n'envoie à Metricool : c'est toujours un bouton, sur une action.</li>
    </ul>
    <p class="aide-note">Les visuels sont lus par Metricool à une adresse que Pupitre signe pour sept jours. Il faut donc envoyer depuis le Pupitre en ligne : d'un poste de travail, Metricool ne peut pas les lire, et Pupitre le dit.</p>
  </section>

  <section class="carte aide-carte" id="faire-regles-lettre">
    <h3>Écrire les règles de contenu d'une lettre</h3>
    <p>Une mise en page de lettre est du HTML ordinaire, où des <strong>marques</strong> disent à Pupitre quoi poser, et à quelle condition. Elles s'écrivent dans le fichier de la mise en page (<?= $ecran('Modèles de lettre', 'modeles_lettre') ?>) ; à l'enregistrement, Pupitre liste les zones qu'il a reconnues.</p>
    <div class="defile"><table class="tableau tableau--serre">
      <thead><tr><th>Marque</th><th>Ce qu'elle fait</th></tr></thead>
      <tbody>
        <tr><td><code>{{objet}}</code> <code>{{mois}}</code> <code>{{annee}}</code> <code>{{artiste}}</code> <code>{{lien_site}}</code> <code>{{date_envoi}}</code></td><td>Une valeur simple, posée telle quelle.</td></tr>
        <tr><td><code>{{zone:edito}}</code></td><td>Une zone, dans le rendu par défaut de Pupitre.</td></tr>
        <tr><td><code>&lt;!-- zone:concerts --&gt;</code> … <code>{{item.titre}}</code> … <code>&lt;!-- /zone --&gt;</code></td><td>Une zone dont <strong>vous</strong> écrivez un élément : il est répété pour chaque concert, article ou publication.</td></tr>
        <tr><td><code>&lt;!-- si:grandes_dates --&gt;</code> … <code>&lt;!-- /si --&gt;</code></td><td><strong>Règle « s'il y en a »</strong> : le passage n'existe que si la zone a du contenu. Sert à ne montrer un titre de rubrique que si la rubrique n'est pas vide.</td></tr>
        <tr><td><code>&lt;!-- si-vide:concerts --&gt;</code> … <code>&lt;!-- /si-vide --&gt;</code></td><td><strong>Règle « s'il n'y en a pas »</strong> : le passage n'existe que si la zone est vide (« Pas de concert ce mois-ci »).</td></tr>
        <tr><td><code>&lt;!-- si-item:billetterie --&gt;</code> … <code>&lt;!-- /si-item --&gt;</code></td><td>Dans un élément : le passage n'existe que si ce champ a une valeur (un bouton « Tickets » seulement s'il y a une billetterie).</td></tr>
      </tbody>
    </table></div>
    <ul class="aide-liste">
      <li><strong>Les zones que Pupitre remplit</strong> : <code>concerts</code> (ceux du mois, cochés sur la lettre), <code>grandes_dates</code> (concerts « à la une » des douze mois), <code>a_venir</code> (après le mois de la lettre), <code>presse</code>, <code>publications</code>, <code>edito</code>.</li>
      <li><strong>Vos propres zones</strong> : tout autre nom (<code>{{zone:mot_du_chef}}</code>) devient une zone libre, un texte saisi sur la fiche de la lettre. Les règles <code>si:</code> et <code>si-vide:</code> valent aussi pour elle : remplie ou non.</li>
      <li><strong>Champs d'un concert</strong> : <code>date</code>, <code>date_longue</code>, <code>heure</code>, <code>titre</code>, <code>orchestre</code>, <code>salle</code>, <code>ville</code>, <code>pays</code>, <code>lieu</code>, <code>programme</code>, <code>solistes</code>, <code>lien</code>, <code>billetterie</code>, <code>description</code>. D'un article : <code>media</code>, <code>titre</code>, <code>date</code>, <code>auteur</code>, <code>extrait</code>, <code>lien</code>. D'une publication : <code>reseau</code>, <code>titre</code>, <code>texte</code>, <code>date</code>, <code>lien</code>.</li>
      <li><strong>Ce que les règles ne savent pas faire</strong> : comparer une valeur (« si la ville est Paris »), s'imbriquer l'une dans l'autre avec la même marque, ni compter. Une règle porte sur une chose : la zone a du contenu, ou ce champ a une valeur.</li>
      <li><strong>Les marques de Mailjet</strong> (<code>[[UNSUB_LINK_EN]]</code>, <code>{{var:prenom}}</code>) ne sont pas touchées : elles arrivent telles quelles chez Mailjet. Le lien de désinscription est exigé pour un envoi à une liste.</li>
    </ul>
  </section>

  <section class="carte aide-carte" id="faire-envoi-lettre">
    <h3>Envoyer la lettre par Mailjet depuis Pupitre</h3>
    <p>Par défaut, la lettre se télécharge et s'envoie depuis Mailjet. Un pilote peut ouvrir l'envoi depuis Pupitre (<?= $ecran('Réglages', 'reglages') ?>, carte « Mails et lettre : Mailjet ») : d'abord vers une <strong>liste de test</strong>, puis vers la liste des abonnés. Un essai, ou un envoi à la liste de test, porte « [test] » en tête de son objet ; un envoi aux abonnés, jamais.</p>
    <ol class="aide-etapes">
      <li>Composez la lettre, enregistrez-la : ce qui part est ce que montre l'aperçu, avec pour objet l'intitulé de la lettre.</li>
      <li>Carte « Envoi par Mailjet » : <strong>envoyez un essai</strong> à votre adresse (cinq au plus). L'essai ne va pas à la liste.</li>
      <li>Choisissez la liste (son nom et son nombre de contacts sont affichés), puis « Programmer l'envoi » (à la date prévue) ou « Envoyer maintenant ».</li>
      <li>Un envoi programmé s'annule tant qu'il n'est pas parti. Une lettre partie ne repart pas.</li>
    </ol>
    <p>Quand les mails sont en <strong>mode test</strong> (voir <a href="#faire-mode-test">Passer en mode test</a>), seule la liste de test est proposée, même si l'envoi aux abonnés est ouvert.</p>
    <p class="aide-note">Un envoi ne se rattrape pas : Pupitre demande confirmation, et refuse une lettre sans lien de désinscription, sans objet, ou dont des marques ne sont pas remplies. Aucune règle, aucune tâche de fond n'envoie de lettre : c'est toujours un bouton.</p>
  </section>

  <section class="carte aide-carte" id="faire-ton">
    <h3>Connaître le ton d'un article</h3>
    <p>Chaque signalement de la veille et chaque article de la revue de presse peut porter un <strong>ton</strong> : positif, neutre ou négatif <strong>à l'égard de l'artiste</strong>. C'est un classement interne : il ne paraît jamais sur le site.</p>
    <ul class="aide-liste">
      <li><strong>À la main.</strong> Dans la veille, « Identifié ou seulement cité ? Le ton ? » ; dans la fiche d'un article, « Ton de l'article ».</li>
      <li><strong>Par l'IA, un par un.</strong> « Ton (IA) » sur un signalement ; « Demander le ton à l'IA » sur la fiche d'un article.</li>
      <li><strong>Par l'IA, pour une sélection.</strong> Cochez des signalements ou des articles, puis « Analyser le ton (IA) » dans la barre d'actions. 80 au plus à la fois.</li>
      <li><strong>Ce que l'IA rend.</strong> L'un des trois tons, sa confiance, et une phrase qui dit sur quoi elle s'appuie. Sans matière (un titre seul), elle rend « neutre », confiance faible.</li>
      <li><strong>Vous gardez la main.</strong> Le ton de l'IA est marqué « (IA) » ; corrigez-le d'un geste. Un ton posé à la main n'est jamais remplacé par l'IA : remettez-le à « non évalué » pour le redemander.</li>
      <li><strong>Filtrer.</strong> Dans la collection de la presse, l'entonnoir de la colonne « État » propose les tons.</li>
    </ul>
  </section>

  <section class="carte aide-carte" id="faire-point">
    <h3>Envoyer le point de l'équipe chaque semaine</h3>
    <ol class="aide-etapes">
      <li><?= $ecran('Point de l\'équipe', 'point') ?> : donnez les destinataires, une adresse par ligne.</li>
      <li>Choisissez le jour et l'heure, la période des dates (trois mois par défaut) et les rubriques.</li>
      <li>Cochez « Envoyer le point chaque semaine », enregistrez. L'aperçu montre le mail tel qu'il partirait aujourd'hui.</li>
      <li>Carte « Textes du mail » : l'objet, le titre, le texte d'introduction, le texte de fin et le libellé du bouton. Ce que vous écrivez reste en mémoire et part à chaque envoi, jusqu'à ce que vous le changiez. Un champ vide n'écrit rien.</li>
      <li>« M'envoyer un essai » ne part que vers vous. « Envoyer à toute la liste » part tout de suite, sans changer l'envoi programmé.</li>
    </ol>
    <p class="aide-note">C'est un mail interne : il nomme aussi les concerts « à valider » et « sous embargo », et les dates masquées, marqués comme tels. L'envoi programmé dépend des tâches de fond ; l'écran prévient si elles ne tournent pas.</p>
  </section>

  <section class="carte aide-carte" id="faire-lettre">
    <h3>Préparer la lettre du mois</h3>
    <ol class="aide-etapes">
      <li>Quand les règles sont en service, la lettre du mois suivant est préparée d'elle-même à partir du <?= e($quantieme($jour_lettre)) ?> du mois, et une alerte « Lettre à préparer » la signale. Sinon, <?= $ecran('Newsletter', 'newsletter') ?>, « Nouvelle lettre ».</li>
      <li>Ouvrez-la. Réécrivez l'« Objet de la lettre » (ce que le destinataire lira dans sa boîte) et écrivez l'« Édito de la lettre » : c'est le texte qui prend la place de la zone « édito » de la mise en page.</li>
      <li>Carte « Mise en page » : choisissez le modèle de lettre (voir <a href="#modeles-lettre">Charger la mise en page d'une lettre</a>). La lettre s'affiche, rendue, dans l'aperçu. Chaque liste de la mise en page (concerts du mois, grandes dates, dates à venir, presse, publications) se compose : décochez les éléments que vous ne voulez pas y voir, saisissez le texte des zones libres, puis « Enregistrer la composition ».</li>
      <li>Pour ajouter ou retirer un concert du mois, cochez ou décochez-le dans « Concerts concernés », puis enregistrez : la liste suit. Pour une édition trimestrielle, les « Grandes dates à venir » s'ajoutent : ce sont les concerts « à la une ».</li>
      <li>« Copier le HTML » (ou « Télécharger le HTML ») : collez la lettre dans votre outil d'envoi, composez et envoyez-la. Revenez ensuite sur la fiche : statut « Envoyée », date d'envoi, et l'« Adresse de la lettre en ligne ».</li>
    </ol>
    <p class="aide-note">Pupitre compose le contenu de la lettre dans votre mise en page et en garde la trace. La validation avant envoi et l'envoi aux abonnés ne se font pas encore dans Pupitre : l'envoi part de Mailjet, à la liste de contacts où vont les inscriptions.</p>
    <h4>Les inscriptions venues du site</h4>
    <p>Le formulaire « Restons en contact » du site envoie chaque adresse à Pupitre. <strong>L'inscription est directe</strong> : l'adresse est inscrite aussitôt, elle part dans la liste de contacts Mailjet réglée sur le serveur (<code>MAILJET_LISTE_ID</code>), et l'inscrit reçoit un mail qui confirme son inscription et porte son lien de désinscription. Il n'y a plus de lien à cliquer pour confirmer.</p>
    <p>L'écran <?= $ecran('Inscriptions à la lettre', 'inscrits') ?> montre chaque adresse, son état, si le mail de confirmation est parti (colonne « Mail de confirmation ») et si elle est dans la liste Mailjet. « Renvoyer le mail » le renvoie ; « Envoyer à Mailjet » rattrape une adresse restée hors de la liste ; « Désinscrire » la retire. Une demande d'avant la version 1.3, restée « à confirmer », s'inscrit par le bouton « Inscrire ». On peut ajouter à la main une adresse dont le consentement a été recueilli ailleurs, et exporter le tout en CSV.</p>
    <p class="aide-note">Si une inscription n'apparaît pas, le journal <code>pupitre/stockage/journaux/lettre.log</code> du serveur dit pourquoi elle a été écartée : champ anti-robots rempli, trop de demandes depuis la même adresse internet (dix par heure), adresse invalide.</p>
  </section>

  <section class="carte aide-carte" id="modeles-lettre">
    <h3>Charger la mise en page d'une lettre</h3>
    <p>Pupitre ne dessine pas vos lettres : vous apportez la mise en page HTML (celle de votre outil d'envoi, ou la vôtre) et vous y marquez des <strong>zones actives</strong>, là où il rangera le contenu qui change : les concerts du mois, les dates à venir, l'édito…</p>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Modèles de lettre', 'modeles_lettre') ?>, « Charger un modèle » : choisissez un « Fichier HTML » (<code>.html</code>), ou collez « le code HTML ». « Partir de la mise en page de départ » offre une lettre simple pour essayer. Un export MJML doit d'abord être converti en HTML.</li>
      <li>Donnez-lui un « Nom du modèle » et dites « Pour » quoi : « La lettre du mois », « L'édition trimestrielle » ou « Une autre lettre ». Les lettres que les règles préparent prennent le modèle de leur nature. Puis « Charger le modèle ».</li>
      <li>Après l'enregistrement, la carte « Zones actives » liste les zones que Pupitre y a reconnues et ce qui mérite attention (aucune zone marquée, images sans adresse complète, pas de lien de désinscription) ; la carte « Aperçu » montre la lettre avec les concerts du mois prochain et un texte d'exemple ; la carte « Écrire les zones » rappelle la syntaxe.</li>
    </ol>
    <div class="defile aide-defile"><table class="tableau aide-tableau">
      <thead><tr><th scope="col">Dans votre HTML</th><th scope="col">Effet</th></tr></thead>
      <tbody>
        <tr><th scope="row"><code>{{objet}}</code> <code>{{mois}}</code> <code>{{annee}}</code> <code>{{artiste}}</code> <code>{{lien_site}}</code></th><td>Une valeur simple.</td></tr>
        <tr><th scope="row"><code>{{zone:edito}}</code></th><td>Une zone : Pupitre y pose son rendu par défaut.</td></tr>
        <tr><th scope="row"><code>&lt;!-- zone:concerts --&gt; … {{item.titre}} … &lt;!-- /zone --&gt;</code></th><td>Une zone dont vous écrivez le rendu d'<strong>un</strong> élément ; Pupitre le répète pour chacun.</td></tr>
        <tr><th scope="row"><code>&lt;!-- si:concerts --&gt; … &lt;!-- /si --&gt;</code></th><td>Un passage qui n'existe que si la zone a du contenu (le titre d'une rubrique, par exemple).</td></tr>
        <tr><th scope="row"><code>&lt;!-- si-item:billetterie --&gt; … &lt;!-- /si-item --&gt;</code></th><td>Dans un élément, un passage qui n'existe que si ce champ a une valeur.</td></tr>
      </tbody>
    </table></div>
    <ul class="aide-liste">
      <li><strong>Zones que Pupitre remplit.</strong> <code>concerts</code> (les concerts du mois de la lettre), <code>grandes_dates</code> (les concerts « à la une » des douze mois à venir), <code>a_venir</code> (les prochains concerts), <code>presse</code> (les derniers articles publiés, avec leur extrait vérifié), <code>publications</code> (les publications des réseaux du mois dernier) et <code>edito</code> (le texte de l'édito).</li>
      <li><strong>Champs d'un élément</strong> (concerts) : <code>date</code>, <code>date_longue</code>, <code>heure</code>, <code>titre</code>, <code>orchestre</code>, <code>salle</code>, <code>ville</code>, <code>pays</code>, <code>lieu</code>, <code>programme</code>, <code>solistes</code>, <code>lien</code>, <code>billetterie</code>, <code>description</code>. L'écran du modèle donne la liste complète, liste par liste.</li>
      <li><strong>Toute autre zone est une zone libre</strong> : un texte que vous saisissez sur chaque lettre. Écrivez par exemple <code>{{zone:coulisses}}</code> pour une rubrique à rédiger.</li>
      <li>Les marques de votre outil d'envoi (Mailjet : <code>{{var:…}}</code>, <code>[[UNSUB_LINK_EN]]</code>) sont laissées telles quelles. Les scripts et les gestionnaires d'événements sont retirés à l'enregistrement : une lettre n'en porte pas.</li>
    </ul>
    <p class="aide-note">La mise en page livrée est un exemple : remplacez-la par la vôtre. Les images de votre mise en page doivent avoir une adresse complète (https://…) pour s'afficher dans le courrier.</p>
  </section>

  <section class="carte aide-carte" id="faire-presse">
    <h3>Ajouter un article de presse et composer l'accueil</h3>
    <h4>Ajouter l'article</h4>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Presse', 'presse') ?> et cliquez « Importer depuis une adresse ».</li>
      <li>Carte « Préremplir à partir de l'article » : collez l'adresse de l'article, puis « Lire l'article ». Si la page ne se laisse pas lire (accès réservé), collez le texte de l'article.</li>
      <li>Le formulaire s'ouvre prérempli ; <strong>rien n'est encore enregistré</strong>. Relisez le média, le titre, le type, le chapeau, le résumé.</li>
      <li>Carte « Citations » : choisissez la « Citation principale », retirez celles que vous ne gardez pas, cochez « Formulation vérifiée dans l'article ». Une citation reste dans sa langue et dans ses mots ; sa traduction est un champ à part.</li>
      <li>Carte « Concerts et albums associés » : cochez ce dont parle l'article.</li>
      <li>Carte « Publication et mise en avant » : « Publié : visible sur le site », « À la une », « Sélectionné pour la page d'accueil ». Puis « Créer l'article ».</li>
    </ol>
    <p>« Nouvel article » ouvre le même formulaire, vide, pour une saisie à la main.</p>
    <h4>Le logo du média</h4>
    <p>Sur le site, le nom d'un média est remplacé par son logo quand sa fiche de l'annuaire en a un. Quand un article fait entrer un <strong>nouveau média</strong> dans l'annuaire, Pupitre retrouve des images de son logo (sur le site du média, sur Wikidata, puis par une recherche sur le web), et <strong>l'IA produit elle-même le fichier</strong> au format du site : un PNG de 800 × 450, le dessin en blanc sur fond transparent, au nom du média (« le-monde.png »). Elle choisit l'image qui est bien le logo de ce média, la traite, regarde le résultat sur fond sombre et le corrige au besoin ; si aucune image ne convient, elle ne rend rien et dit pourquoi.</p>
    <ol class="aide-etapes">
      <li>Le logo produit est <strong>proposé</strong> : il paraît dans « à valider » sur le tableau de bord et sur la fiche du média (<?= $ecran('Annuaire', 'annuaire') ?>), carte « Logo », sur fond sombre comme sur le site.</li>
      <li>Vérifiez que c'est bien le logo de ce média, entier et net. « Valider ce logo » : il remplacera le nom à la prochaine publication. « Refuser » : il est retiré. « Chercher de nouveau » : l'IA recommence, et le nouveau fichier remplace le premier.</li>
      <li>Rien de convenable n'a été trouvé, ou la fiche n'a pas de logo ? « Chercher son logo » relance la recherche (renseignez d'abord le « Site » de la fiche : elle en dépend). Le message de la tâche dit ce que l'IA a vu et pourquoi elle n'a rien rendu. Vous pouvez aussi déposer vous-même un logo à ce format dans la <?= $ecran('Médiathèque', 'medias') ?>, puis le choisir dans le champ « Logo » de la fiche.</li>
    </ol>
    <p class="aide-note">Tant qu'un logo proposé n'est pas validé, le site écrit le nom du média, comme avant. La recherche demande une minute ou deux et se fait en tâche de fond ; sans clé d'IA sur le serveur, elle n'existe pas (le bouton est grisé) et les logos se déposent à la main. Un logo fait partie de l'identité du média : ne le modifiez pas, et retirez-le si le média le demande.</p>
    <h4>Composer l'accueil de la revue de presse</h4>
    <p>Sur <?= $ecran('Presse', 'presse', [], '#accueil') ?>, la carte « Composition de l'accueil » est la grille du site : quatre colonnes. Faites glisser un article pour changer sa place (ou employez ses flèches), choisissez sa largeur (une, deux ou quatre colonnes) : tout s'enregistre aussitôt. « Ajouter un article à l'accueil » en propose d'autres ; la croix d'un article le retire de l'accueil.</p>
    <p class="aide-note">Publier, mettre sur l'accueil et mettre « à la une » sont trois réglages indépendants : un article dépublié ne paraît nulle part, même sélectionné pour l'accueil.</p>
    <h4>Retrouver un article dans la collection</h4>
    <p>Sous la composition de l'accueil, la collection est un tableau. Un clic sur un en-tête (« Média », « Article », « Date », « Liens ») trie la colonne, un second inverse le tri, un troisième rend l'ordre de la page Presse. Le petit entonnoir d'un en-tête ouvre son filtre : un média, un type, une année, un état (« publié », « accueil », « à la une »). Le champ de recherche filtre sur tout le texte de la ligne. Tris et filtres se combinent, s'appliquent aussitôt, et se retrouvent en revenant sur l'écran ; « Tout montrer » les efface.</p>
    <h4>Les citations qui tournent à l'ouverture du site</h4>
    <p>La première section du site fait tourner des citations de presse. Y paraît la <strong>« Citation principale »</strong> de chaque article <strong>publié</strong> et coché <strong>« À la une »</strong>, dans sa langue et ses mots d'origine, jamais traduite. Dessous : l'auteur, le nom du journal et l'année. L'ordre est celui des articles.</p>
    <ul class="aide-liste">
      <li>La phrase de l'artiste (<?= $ecran('Textes du site', 'blocs') ?>, bloc d'ouverture) reste possible : si elle est remplie, elle tourne avec les citations, en premier. Vide, seules les citations s'affichent. Sans citation, seule la phrase s'affiche ; sans l'une ni l'autre, la zone reste vide.</li>
      <li>La durée d'affichage se règle dans <?= $ecran('Réglages', 'reglages') ?>, « L'artiste et son site » : de 3 à 30 secondes (7 au départ).</li>
      <li>Le changement paraît à la publication suivante du site.</li>
    </ul>
    <h4>Importer toute une revue de presse d'un coup</h4>
    <p>Demandez à une autre IA un fichier JSON selon la consigne <code>docs/pupitre/MODELE-IMPORT-REVUE-DE-PRESSE.md</code>, puis faites-le importer : c'est une opération technique (<code>php pupitre/sql/importer-presse.php fichier.json</code>, qui dit d'abord ce qu'elle ferait, sans rien écrire). Les articles arrivent <strong>non publiés</strong>, leurs citations « à vérifier » ; un article déjà présent est complété, jamais doublé ; le média, les albums et les concerts cités sont reliés quand Pupitre les retrouve. Chapeaux, résumés et traductions attendent sur l'écran « Traductions ».</p>
  </section>

  <section class="carte aide-carte" id="faire-album">
    <h3>Ajouter un album</h3>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Albums', 'disques') ?> et cliquez <?= $ecran('Nouvel album', 'disque', ['id' => 'nouveau']) ?>.</li>
      <li>« Informations générales » : « Titre », « Label ou éditeur », « Année », « Orchestre ou ensemble ». Le label et l'orchestre se choisissent dans l'annuaire ; un nom nouveau y crée sa fiche à l'enregistrement.</li>
      <li>« Textes » : la présentation, et la note de l'artiste (seulement ce qu'il a écrit ou validé).</li>
      <li>« Écouter » et « Commander » : les liens vers les plateformes.</li>
      <li>Cochez « Publié : l'album figure dans la discographie du site », puis « Créer l'album ». La case « Chercher avec l'IA les infos qui manquent, après la création » est cochée d'office quand l'IA est configurée.</li>
      <li>Une fois l'album créé, la fiche s'enrichit : « Distinctions et récompenses », « Visuels », « Critiques » (les articles de presse associés). La carte « Infos trouvées par l'IA » montre ce que l'IA a trouvé sur le web, avec la page où elle l'a lu : cochez ce que vous reprenez (« Reprendre ce qui est coché »), écartez le reste. « Chercher les infos avec l'IA » relance la recherche.</li>
    </ol>
    <p>L'ordre de la liste « Albums » est celui du site. La date de sortie d'un album vient de l'agenda de l'agence quand elle s'y trouve : elle ne figure pas dans la liste des concerts, mais dans la carte « Sortie ».</p>
  </section>

  <section class="carte aide-carte" id="faire-visuel">
    <h3>Changer un visuel de la page d'accueil</h3>
    <p>Sur <?= $ecran('Blocs visuels', 'visuels') ?>, chaque bloc porte une liste d'éléments : image fixe, image animée ou vidéo. <strong>Le premier élément publié décide</strong> de ce que le site montre. Si c'est une image, les autres éléments restent en réserve. Si c'est une vidéo, <strong>toutes les vidéos publiées du bloc forment une galerie</strong>, dans l'ordre de la liste.</p>
    <ol class="aide-etapes">
      <li>En bas du bloc, « Ajouter un élément à ce bloc » : un média de la médiathèque, un ou plusieurs fichiers à déposer, ou une adresse externe. Puis « Ajouter au bloc ».</li>
      <li>Réglez l'élément. Pour une image : cliquez dessus pour poser le point de cadrage (ce qui reste à l'écran quand elle est rognée), sur « Écran large » puis, si besoin, sur « Téléphone ». Renseignez le « Texte alternatif » et le « Crédit ».</li>
      <li>Pour qu'il soit montré : cochez « Publié » et placez-le dans la carte « Ordre des éléments » : faites glisser sa ligne par la poignée, ou employez ses flèches. L'ordre s'enregistre aussitôt. « Enregistrer cet élément » garde ses autres réglages.</li>
      <li>Publiez le site pour que le changement paraisse.</li>
    </ol>
    <h4>Une galerie de vidéos</h4>
    <ol class="aide-etapes">
      <li>Dans le bloc, « Ajouter un élément à ce bloc », « un ou plusieurs fichiers à déposer » : choisissez plusieurs vidéos MP4 d'un coup. Chacune devient un élément, à la suite. (L'envoi entier est limité par le serveur : la limite est rappelée sous le champ. Au-delà, déposez-les en plusieurs fois.)</li>
      <li>Sur chaque vidéo : un « Titre », un « Lien » (adresse complète) et un « Crédit », tous facultatifs. Le site les montre dans la vidéo, en bas à droite, sur un fond légèrement opacifié.</li>
      <li>Cochez « Publié » sur celles que le site doit montrer, et réglez leur place dans « Ordre des éléments ». Une vidéo doit être en tête pour que le bloc soit une galerie.</li>
      <li>Publiez le site.</li>
    </ol>
    <p>Sur le site, la galerie occupe toute la largeur. Des flèches à gauche et à droite passent d'une vidéo à l'autre ; des points, en bas au milieu, mènent à chacune. Le cadrage d'une vidéo (« horizontal », « vertical ») ne demande qu'une valeur ; vide, c'est le centre. Sur téléphone, la vidéo s'affiche en entier, dans toute la largeur : il n'y a rien à cadrer.</p>
    <h4>Le son : la musique du site et les vidéos</h4>
    <p>Deux commandes, jamais deux sons à la fois. <strong>Le lecteur de la barre du haut</strong> ne commande que la musique du site. <strong>Chaque vidéo a les siennes</strong>, sur l'image : lecture / pause, et son / muet. Quand une vidéo qui a du son arrive à l'écran, la musique s'efface et la vidéo se fait entendre ; la musique reprend quand on quitte la vidéo.</p>
    <ul class="aide-liste">
      <li>« Pause » sur la vidéo arrête la vidéo, pas la musique ; « muet » coupe le son de la vidéo, qui continue : c'est alors le silence.</li>
      <li>Si le visiteur relance la musique depuis la barre du haut alors qu'il est sur une vidéo, la musique revient et la vidéo se tait.</li>
      <li>S'il avait coupé la musique, les vidéos arrivent muettes : leur bouton de son les rend sonores.</li>
      <li>Une vidéo dont la case « La vidéo joue avec son son, et prend le relais de la musique » est décochée n'a pas de bouton de son et ne fait pas taire la musique.</li>
    </ul>
    <p><strong>Deux réglettes de volume.</strong> Celle de la musique est dans le lecteur de la barre du haut. Celle des vidéos est dans les commandes de la vidéo ; elle vaut pour toutes les vidéos de « Visuel 2 » et de « Visuel 3 ». Le navigateur du visiteur retient les deux niveaux. Sur iPhone et iPad, le volume ne se règle qu'avec les boutons de l'appareil : les réglettes n'y paraissent pas.</p>
    <h4>« Compléter les champs avec l'IA »</h4>
    <p>Ce bouton, sous chaque élément, demande à l'IA de regarder l'image (pour une vidéo, son image d'attente). Elle propose un texte alternatif en anglais et les deux points de cadrage. La proposition s'affiche en tête de l'élément, rien n'est encore changé : cochez ce que vous gardez (« Texte alternatif », « Cadrage »), puis « Reprendre ce qui est coché », ou « Écarter ».</p>
    <ul class="aide-liste">
      <li>« Déplacer vers un autre bloc » emporte l'élément ailleurs, avec ses réglages.</li>
      <li>« Retirer du bloc » ne supprime pas le média : il reste dans la médiathèque.</li>
      <li>Un bloc se masque tout entier depuis <?= $ecran('Textes du site', 'blocs') ?>.</li>
    </ul>
  </section>

  <section class="carte aide-carte" id="faire-pages">
    <h3>Rédiger les pages légales</h3>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Pages légales', 'pages_site') ?>, puis « Modifier » sur la page : mentions légales, confidentialité ou crédits.</li>
      <li>Écrivez le texte de chaque langue dans sa zone. Pas de code : le rappel « Mise en forme », à droite, donne les quelques signes utiles.</li>
      <li>« Enregistrer ». « Aperçu du rendu », sous chaque zone, montre le texte enregistré tel qu'il sera composé.</li>
      <li>Publiez (<?= $ecran('Publication', 'site') ?>) : la page du site est réécrite.</li>
    </ol>
    <div class="defile aide-defile"><table class="tableau aide-tableau">
      <thead><tr><th scope="col">J'écris…</th><th scope="col">Le site affiche…</th></tr></thead>
      <tbody>
        <tr><th scope="row"><code>## Hébergement</code></th><td>Un intertitre.</td></tr>
        <tr><th scope="row">Une ligne vide</th><td>Un nouveau paragraphe. Un simple retour à la ligne reste un retour à la ligne.</td></tr>
        <tr><th scope="row"><code>- un élément</code></th><td>Une liste à puces, un tiret par ligne.</td></tr>
        <tr><th scope="row"><code>Éditeur :: Ortus Creatio</code></th><td>Une ligne en deux colonnes : l'intitulé à gauche, le texte à droite. Les lignes suivantes, sans « :: », continuent le texte.</td></tr>
        <tr><th scope="row"><code>[Crédits](credits.html)</code></th><td>Un lien. L'adresse peut être <code>https://…</code>, <code>mailto:…</code>, <code>tel:+33…</code> ou une page du site.</td></tr>
        <tr><th scope="row">Une adresse seule</th><td>Une adresse <code>https://…</code> ou une adresse e-mail devient un lien d'elle-même.</td></tr>
        <tr><th scope="row"><code>*italique*</code>, <code>**gras**</code></th><td>Un titre d'œuvre, un mot à souligner.</td></tr>
        <tr><th scope="row"><code>==à compléter==</code></th><td>Un passage en couleur d'alerte, compté sur l'écran : une information qui manque encore.</td></tr>
      </tbody>
    </table></div>
    <ul class="aide-liste">
      <li>Un texte vidé retire la page de cette langue : le visiteur lit alors celui de la langue par défaut du site.</li>
      <li>Un paragraphe qui commence par « Dernière mise à jour » est composé en petit, comme une mention.</li>
      <li>Le titre de la page se règle sur le même écran, au-dessus des textes. Les liens du pied de page (« Mentions légales », « Crédits »…) se règlent sur <?= $ecran('Textes du site', 'blocs') ?>, bloc « Pied de page ».</li>
    </ul>
  </section>

  <section class="carte aide-carte" id="faire-traduire">
    <h3>Traduire</h3>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Traductions', 'traductions') ?>, choisissez la langue et la section (textes des pages, concerts, presse…).</li>
      <li>Chaque ligne montre le texte <?= e($langue_redaction) ?> et sa traduction : saisissez-la ou corrigez-la sur place.</li>
      <li>Pour gagner du temps : « Proposer les traductions manquantes » (toute la section) ou « Proposer (IA) » (une ligne).</li>
      <li>Une proposition de l'IA ne paraît pas sur le site : relisez-la, cochez « valider cette proposition ».</li>
      <li>« Enregistrer cette page ».</li>
    </ol>
    <div class="defile aide-defile"><table class="tableau aide-tableau">
      <thead><tr><th scope="col">État d'une traduction</th><th scope="col">Ce qu'il veut dire</th><th scope="col">Sur le site</th></tr></thead>
      <tbody>
        <tr><th scope="row">validée</th><td>Saisie ou relue par une personne.</td><td>Oui</td></tr>
        <tr><th scope="row">à valider</th><td>Proposée par l'IA, pas encore relue.</td><td>Non : le site garde le texte <?= e($langue_redaction) ?>.</td></tr>
        <tr><th scope="row">à revoir</th><td>Validée, mais le texte <?= e($langue_redaction) ?> a changé depuis.</td><td>Oui, et elle est signalée.</td></tr>
        <tr><th scope="row">à traduire</th><td>Rien n'est saisi.</td><td>Le site montre le texte <?= e($langue_redaction) ?>.</td></tr>
      </tbody>
    </table></div>
    <p>Sur les écrans de saisie, chaque champ traduisible porte la marque de la langue de rédaction. Pour corriger le texte d'origine depuis l'écran des traductions : « Modifier le texte anglais ». Ajouter une langue se fait sur <?= $ecran('Langues', 'langues') ?> (pilote) : elle se prépare d'abord hors du site, puis se coche quand elle est prête.</p>
  </section>

  <section class="carte aide-carte" id="faire-valider">
    <h3>Faire valider le site avant de publier</h3>
    <p>Un aperçu montre le site tel qu'il serait publié maintenant, sans rien publier. Créer un aperçu et demander une validation reviennent au pilote.</p>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Aperçus et validations', 'apercus') ?>. Carte « Créer un aperçu » : un « Titre », « Ce que vous voulez en dire », et sa durée (« Valable » : de 24 heures à 30 jours). « Créer l'aperçu ».</li>
      <li>Pour seulement le montrer : carte « Lien à partager », « Copier l'adresse ».</li>
      <li>Pour une validation : « Demander une validation », choisissez « À qui » (un compte de Pupitre ; le rôle « artiste » suffit), puis « Envoyer le lien personnel ».</li>
      <li>La personne ouvre l'aperçu depuis son mail. Le bouton « Valider » y mène au procès-verbal : « Signer et valider », ou « Demander des corrections » en disant lesquelles.</li>
      <li>Le pilote est prévenu par mail et par une notification. Le procès-verbal reste au dossier de l'aperçu (« Ouvrir pour imprimer »).</li>
      <li>Sur l'écran de publication, Pupitre dit si ce qui serait publié est bien ce qui a été validé, ou si quelque chose a changé depuis.</li>
    </ol>
    <p class="aide-note">Passé son délai, un aperçu disparaît de lui-même ; les validations données restent au dossier. C'est une signature électronique simple, pas une signature qualifiée.</p>
  </section>

  <section class="carte aide-carte" id="faire-publier">
    <h3>Publier, et revenir en arrière</h3>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Publication', 'site') ?> (l'écran « Le site »). L'état du site, dans la barre du haut, y mène aussi.</li>
      <li>Carte « Écarts entre Pupitre et le site » : ouvrez un fichier pour voir ce qui change, en rouge ce qui part, en vert ce qui arrive. La carte « Agenda » liste les dates qui passeront à « publiée ».</li>
      <li>Le pilote clique « Publier ». Les fichiers remplacés sont sauvegardés.</li>
      <li>Une erreur ? « Revenir à la publication précédente » remet le site comme avant. Ce que vous avez saisi dans Pupitre ne change pas : les écarts réapparaissent, à corriger puis à publier de nouveau.</li>
    </ol>
    <p class="aide-note">Publier écrit les fichiers du site ; leur mise en ligne sur le serveur du site reste une étape manuelle. « Renouveler la version des fichiers » ne sert qu'après une modification technique du site, quand aucun contenu n'a changé.</p>
  </section>

  <section class="carte aide-carte" id="faire-photos">
    <h3>Récupérer les photos d'un concert</h3>
    <ol class="aide-etapes">
      <li>Sur la fiche du concert, « Contact communication » : le « Nom », l'« Adresse e-mail » et la « Langue du mail » de la personne qui, chez l'organisateur, partagera photos et vidéos. Laissé vide, ce sont les agents (les comptes « Agent » actifs) qui sont le contact par défaut : chacun reçoit l'invitation à son nom, dans la langue choisie sur la fiche.</li>
      <li><?= e(function_exists('depot_quand_texte') ? depot_quand_texte() : 'Deux jours avant la première date') ?>, à partir de <?= (int) $depot_heure ?> heures, Pupitre lui envoie de lui-même l'adresse de la zone de dépôt du concert. Vous pouvez aussi l'envoyer à la main (« Envoyer l'invitation maintenant ») ou la copier (« Copier »), depuis la carte « Images du concert ».</li>
      <li>Le contact dépose ses fichiers sans compte, sur une page du site (<code>pierrebleuse.com/upload/…</code>), en français ou en anglais, jusqu'à 50 Mo par fichier. Il peut aussi laisser des liens (depuis la version 1.14), avec ses fichiers ou à leur place : autant qu'il veut, un par case (WeTransfer, Google Drive, Dropbox, une galerie…). Pour une vidéo plus lourde, la page et le mail l'invitent à l'envoyer par WeTransfer, et à en laisser le lien ou à l'adresser à communication@pierrebleuse.com.</li>
      <li>Une alerte « Images déposées » vous prévient. Ouvrez <?= $ecran('Images des concerts', 'depots') ?>, puis le concert : « Retenir » met une copie dans la médiathèque, avec le crédit indiqué par le déposant ; « Écarter » laisse le fichier dans la zone sans plus le signaler ; « Télécharger » et « Supprimer » font ce qu'ils disent. Les liens laissés sont en tête, dans « Liens laissés » : un clic les ouvre dans un nouvel onglet (un lien WeTransfer expire au bout de quelques jours) ; « Écarter » et « Supprimer » comme pour un fichier.</li>
    </ol>
    <p class="aide-note">Une zone reste ouverte <?= (int) $depot_jours ?> jours après la dernière représentation ; « Fermer la zone » l'arrête plus tôt. « Rouvrir la zone (nouveau lien) » la rétablit sous une nouvelle adresse : l'ancienne ne mène plus à rien, il faut transmettre la nouvelle (ou renvoyer l'invitation). Concerts › Espaces médias rouvre aussi plusieurs zones d'un coup. Les liens d'avant la version 1.12 (sous <code>pupitre/depot.php</code>) ne servent plus. Un concert sans contact communication à l'orchestre fait inviter les agents ; s'il n'y a aucun compte agent actif, aucune invitation ne part. L'écran « Images des concerts » liste ces concerts.</p>
  </section>

  <section class="carte aide-carte" id="faire-suivre">
    <h3>Suivre les résultats, la veille, le courrier</h3>
    <h4>Résultats des publications</h4>
    <p><?= $ecran('Résultats des publications', 'resultats') ?> montre ce qui a été publié sur les réseaux, par Pupitre ou autrement, et ce que chaque publication a donné. Chaque résultat est rapporté à l'habitude de son réseau sur la période : « × 2 » veut dire deux fois plus d'interactions que la médiane. « Venues de Pupitre » isole les publications rattachées à une action. Le relevé se fait chaque nuit et à la demande (« Relever maintenant »).</p>
    <h4>Veille</h4>
    <p><?= $ecran('Veille', 'veille') ?> réunit ce qui se publie sur l'artiste : des flux d'actualités, une recherche de l'IA sur le web, les sources que vous suivez, et ce que vous ajoutez à la main (« Ajouter un signalement »). Un signalement arrive « à lire ». Vous pouvez « Retenir », « En faire un article » (la fiche d'un article de presse s'ouvre, préremplie), « Partager » (une publication est créée) ou « Écarter ». La collecte tourne chaque nuit et à la demande (« Collecter maintenant ») ; la recherche de l'IA, deux fois par semaine.</p>
    <h4>Sources suivies</h4>
    <p>Sur <?= $ecran('Veille', 'veille', [], '#sources') ?>, carte « Sources suivies », « Ajouter une source » : collez une adresse, Pupitre reconnaît ce que c'est. Un <strong>flux RSS ou Atom</strong> (un média, une salle, un orchestre : chaque entrée nouvelle est signalée, filtrée par vos mots-clés si vous en donnez) ; une <strong>page à surveiller</strong> (une rubrique, une page d'auteur, l'agenda d'une salle : au premier relevé Pupitre prend ses repères, puis signale tout lien nouveau dont le texte ou l'adresse porte un mot-clé, par défaut le nom de l'artiste, après avoir lu la page liée) ; une <strong>adresse annoncée</strong> (un article à paraître dont on connaît l'adresse : interrogée jusqu'à ce qu'elle existe vraiment, puis signalée, avec une alerte à traiter et, si vous l'avez demandé, un mail ; la source se ferme). Choisissez la fréquence (toutes les heures, toutes les trois heures, une fois par jour) ; une source qui ne répond plus est relevée moins souvent et signalée. « Relever maintenant », « Suspendre », « Retirer » sur chaque ligne ; trente sources au plus.</p>
    <h4>Courrier</h4>
    <p><?= $ecran('Courrier', 'courrier') ?> a deux onglets. « Envois » : chaque mail parti de Pupitre (lien de connexion, aperçu à valider, invitation à déposer des images). « Retours » : les réponses, messages d'absence et avis de non-remise, rattachés à l'envoi auquel ils répondent. Pupitre ne garde que les retours de ses propres envois ; le reste de la boîte ne le regarde pas. « Relever la boîte » relève sans attendre.</p>
  </section>
  <?= $retour ?>
</section>

<?php /* ================================================================== 4. Les règles de préparation */ ?>
<section class="aide-section" id="regles">
  <h2><?= $chapitre('regles') ?>Régler les règles de préparation</h2>
  <p class="aide-chapo">Une règle prépare : à sa date, elle crée une action « à préparer », déjà rattachée à ses concerts. Elle ne publie rien et n'envoie rien. Tout se règle sur <?= $ecran('Règles de préparation', 'regles') ?> ; le réglage revient au pilote.</p>

  <div class="aide-vigueur">
    <p class="aide-vigueur__titre">Réglages en vigueur aujourd'hui · <?= $en_service ? 'règles en service' : 'règles pas encore en service' ?></p>
    <dl class="aide-vigueur__liste">
      <div><dt>Lettre du mois</dt><dd><?= $r['lettre']['active'] ? 'préparée à partir du ' . e($quantieme($jour_lettre)) . ', envoi prévu le ' . e($quantieme($jour_envoi)) : 'non préparée' ?></dd></div>
      <div><dt>Éditions trimestrielles</dt><dd><?= $trimestres ? e(implode(', ', $trimestres)) : 'aucune' ?></dd></div>
      <div><dt>Annonce de chaque concert</dt><dd><?= $r['annonce']['active'] && $reseaux_regle ? e($jours_annonce . ' jours avant, sur ' . implode(', ', $reseaux_regle)) : 'non préparée' ?></dd></div>
      <div><dt>Texte proposé par l'IA</dt><dd><?= $r['annonce']['ia'] ? 'oui' . ($relie['ia'] ? '' : ' (l\'IA n\'est pas configurée sur ce poste)') : 'non' ?></dd></div>
      <div><dt>Zone de dépôt des images</dt><dd><?= e('partagée d\'elle-même J-' . (int) ($r['depot']['jours'] ?? 2) . ', à partir de ' . (int) $depot_heure . ' h') ?></dd></div>
      <div><dt>In pictures</dt><dd><?= e('attendu J+' . (int) ($r['retour']['jours'] ?? 3) . ' après la dernière date (date proposée, à déplacer au besoin)') ?></dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <h3>Mettre les règles en service</h3>
    <p>Tant que le pilote n'a pas enregistré les réglages une première fois, <strong>rien ne se prépare</strong>. D'ici là, l'écran montre, dans la carte « Ce que les règles prépareraient aujourd'hui », la liste exacte de ce qui serait créé, sans rien créer.</p>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Règles de préparation', 'regles') ?> et relisez les réglages proposés, à gauche, et l'aperçu, à droite.</li>
      <li>Ajustez ce qui doit l'être (voir ci-dessous).</li>
      <li>Cliquez « Enregistrer et mettre en service ». Les règles s'appliquent aussitôt : les actions annoncées dans l'aperçu sont créées.</li>
    </ol>
    <p>Ensuite, les règles tournent d'elles-mêmes : à chaque passage des tâches de fond et, sur un poste qui n'en a pas, à l'ouverture du tableau de bord. Le bouton « Appliquer maintenant » les fait tourner sans attendre. La carte « Préparé par les règles » liste ce qu'elles ont créé.</p>
  </div>

  <div class="carte aide-carte">
    <h3>La lettre du mois</h3>
    <h4>« Préparer chaque mois la lettre du mois suivant »</h4>
    <p>Décochée, plus aucune lettre n'est préparée. Les lettres déjà préparées restent.</p>
    <h4>« À partir du » : le jour de préparation</h4>
    <p>Un jour du mois, de 1 à 28. À partir de ce jour, la lettre du mois suivant est créée dans <?= $ecran('Newsletter', 'newsletter') ?>, intitulée « Lettre de » suivi du mois, avec les concerts annoncés qui ont une date dans ce mois. Une alerte « Lettre à préparer » la signale ; elle devient prioritaire si la date d'envoi passe sans que la lettre soit prête. La lettre arrive dans la mise en page du <a href="#modeles-lettre">modèle de lettre</a> de sa nature (« mois » ou « trimestre », à défaut le premier modèle chargé).</p>
    <h4>« Envoi prévu le » : le jour d'envoi</h4>
    <p>La date prévue de la lettre, à 10 heures. Un jour postérieur au jour de préparation tombe dans le mois en cours (préparée le 20, à envoyer le 28). Un jour antérieur s'entend du mois de la lettre (préparée le 20, à envoyer le 1er du mois suivant).</p>
    <h4>« Édition trimestrielle : la lettre de ces mois-là est plus riche »</h4>
    <p>Cochez les mois voulus. La lettre de ces mois s'intitule « Lettre trimestrielle » et porte, en plus des concerts du mois, les grandes dates des douze mois qui suivent : les concerts marqués « À la une » sur leur fiche. Il n'y a jamais deux lettres pour un même mois : l'édition trimestrielle tient lieu de lettre du mois.</p>
    <div class="aide-exemple">
      <p class="aide-exemple__titre">Exemples, avec les réglages en vigueur</p>
      <p>Le <?= e($quantieme($jour_lettre)) ?> novembre <?= $an ?>, Pupitre prépare « Lettre de décembre <?= $an ?> » avec les concerts annoncés de décembre. Sa date d'envoi prévue : le <?= e($ex_envoi) ?>, à 10 heures.</p>
      <?php if ($ex_trimestre): ?><p>Le <?= e($ex_trimestre['le']) ?>, la lettre préparée est « <?= e($ex_trimestre['titre']) ?> » : aux concerts du mois s'ajoutent les concerts « à la une » qui ont une date annoncée entre le <?= e($ex_trimestre['du']) ?> et le <?= e($ex_trimestre['au']) ?>.</p><?php endif; ?>
    </div>
    <p class="aide-note"><strong>Choisir les dates dont on parle.</strong> La liste d'une lettre n'est pas figée : sur la fiche de la lettre, cochez ou décochez les concerts dans « Concerts concernés ». Pour qu'un concert compte parmi les grandes dates des prochaines éditions trimestrielles, cochez « À la une » sur sa fiche.</p>
  </div>

  <div class="carte aide-carte">
    <h3>L'annonce de chaque concert</h3>
    <h4>« Préparer une publication d'annonce pour chaque concert annoncé »</h4>
    <p>Pour chaque concert annoncé par son organisateur et dont la première date est à venir, Pupitre crée une publication « à préparer » par réseau choisi, intitulée « Annonce · » suivi du titre du concert. Un concert déjà commencé ne s'annonce plus. Chaque annonce est préparée avec le <a href="#modeles-publication">modèle « Annonce de concert »</a> : le texte suit sa consigne, et les visuels se génèrent à la première ouverture de la fiche.</p>
    <h4>« Combien de jours avant la première date »</h4>
    <p>De 1 à 90. La publication est datée de ce nombre de jours avant la première date, à 10 heures. Si cette date est déjà passée quand la règle tourne (concert annoncé tard, règles mises en service tard), elle est datée du lendemain. Pupitre prépare les annonces des concerts dont la première date tombe dans les <?= (int) ($jours_annonce + 30) ?> jours (ce nombre de jours, plus trente).</p>
    <h4>« Sur quels réseaux »</h4>
    <p>Instagram, Facebook, YouTube, LinkedIn : une publication par réseau coché, réunies en une seule annonce à plusieurs onglets (voir <a href="#multi-reseaux">Publier sur plusieurs réseaux en une fois</a>). Cocher un réseau de plus prépare, au passage suivant, les annonces qui manquent sur ce réseau ; en décocher un ne supprime rien de ce qui est déjà préparé.</p>
    <h4>« Faire proposer le texte par l'IA, en anglais, d'après la fiche du concert »</h4>
    <p>Cochée, chaque annonce préparée reçoit une proposition de texte, à relire sur la publication (d'après la consigne du modèle « Annonce de concert », la fiche du concert et les extraits de presse vérifiés). La même option coche d'avance la case « Demander à l'IA le texte de chaque réseau, en anglais » d'une nouvelle publication. Décochée, ou sans IA configurée, les publications sont préparées sans texte.</p>
    <div class="aide-exemple">
      <p class="aide-exemple__titre">Exemple, avec les réglages en vigueur</p>
      <p>Un concert dont la première date est le <?= e(date_fr($ex_concert)) ?>, annoncé par son organisateur : Pupitre prépare <?= $reseaux_regle ? 'une publication par réseau (' . e(implode(', ', $reseaux_regle)) . ')' : 'ses publications' ?>, datée<?= count($reseaux_regle) > 1 ? 's' : '' ?> du <?= e(date_fr($ex_annonce)) ?> à 10 heures, <?= e((string) $jours_annonce) ?> jours avant.</p>
    </div>
    <p class="aide-note"><strong>Une publication faite à la main vaut l'annonce.</strong> Si une publication existe déjà pour le même concert sur le même réseau, la règle n'en crée pas une seconde.</p>
  </div>

  <div class="carte aide-carte">
    <h3>Ce qu'une règle ne fait jamais</h3>
    <ul class="aide-liste">
      <li><strong>Elle ne publie pas, elle n'envoie pas.</strong> Une action préparée attend d'être relue, puis programmée par une personne.</li>
      <li><strong>Elle ne revient pas sur vos corrections.</strong> Une fois préparée, l'action est à vous : son texte, sa date, ses concerts ne sont plus touchés, même si vous changez les réglages ensuite.</li>
      <li><strong>Elle ne recrée pas ce que vous supprimez.</strong> Chaque lettre, chaque annonce n'est préparée qu'une fois.</li>
      <li><strong>Elle n'empêche rien.</strong> Vous pouvez toujours créer une publication ou une lettre à la main, à côté ou à la place.</li>
    </ul>
    <p>Changer un réglage ne vaut que pour ce qui n'est pas encore préparé.</p>
  </div>
  <?= $retour ?>
</section>

  <section class="carte aide-carte" id="faire-mails">
    <h3>Écrire les textes des mails de Pupitre</h3>
    <p>Pupitre envoie une dizaine de mails : lien de connexion, choix du mot de passe, aperçu à valider et sa réponse, invitation à déposer des images, article attendu paru, point de l'équipe, mails de l'inscription à la lettre. Tous ont la même mise en page, à la charte du site : l'en-tête à sa couleur de fond avec son logo, ses polices (Inria Serif, Inter), et le même pied de page.</p>
    <ol class="aide-etapes">
      <li><?= $ecran('Mails', 'mails') ?> : ouvrez le mail à écrire. Ceux qui partent en deux langues ont un formulaire par langue.</li>
      <li>Écrivez l'objet, le titre, le texte et le libellé du bouton. Une ligne vide sépare deux paragraphes.</li>
      <li>Les informations que Pupitre pose lui-même s'écrivent entre accolades : <code>{{nom}}</code>, <code>{{lien}}</code>, <code>{{date}}</code>… Chaque mail liste les siennes sous ses champs.</li>
      <li>« Enregistrer » : l'aperçu, à droite, montre le mail avec des informations d'exemple. Le texte sert dès le prochain envoi.</li>
      <li>« Reprendre le texte d'origine » revient au texte de départ.</li>
    </ol>
    <p class="aide-note">Un mail ne part pas sans objet. Un mail qui porte un lien garde son bouton, ou <code>{{lien}}</code> dans son texte. Une messagerie qui ne charge pas les polices du site (Gmail, Outlook) affiche Georgia et Helvetica. La lettre d'information n'est pas concernée : sa mise en page est la vôtre (« Modèles de lettre »).</p>
  </section>

  <section class="carte aide-carte" id="faire-statistiques">
    <h3>Lire les statistiques du site</h3>
    <p>Pupitre lit la fréquentation du site dans Metricool et la montre sur un écran. Le site est mesuré par le traceur de Metricool, qui ne dépose aucun cookie : il compte toutes les visites, sans rien demander aux visiteurs. Il faut donc trois choses : le site relié dans Metricool, à la marque des vrais comptes de l'artiste (Connexions › Site web) ; son code de suivi dans Administration › Réglages › Référencement (déjà posé par la mise à jour 1.12 ; Metricool le donne en script ou en image « c3po.jpg » : les deux se collent, Pupitre écrit toujours le script, plus complet), puis le site publié ; et la liaison de Pupitre à Metricool, qui sert déjà aux réseaux sociaux. Google Analytics, s'il est aussi posé, se consulte dans Google Analytics même.</p>
    <ol class="aide-etapes">
      <li>Ouvrez <?= $ecran('Statistiques du site', 'statistiques') ?>. Tant qu'il manque quelque chose, l'écran le dit.</li>
      <li>Choisissez la période : 7 jours, 28 jours, 90 jours ou 12 mois. Elle s'arrête hier, la journée en cours n'étant pas finie.</li>
      <li>Les trois chiffres du haut (visiteurs, visites, pages vues) sont comparés à la période d'avant, de même longueur ; le quatrième dit les visites du jour. Les visiteurs s'additionnent jour par jour, comme dans Metricool : une personne revenue deux jours compte deux fois.</li>
      <li>Le graphique montre les visites : par jour sur 7 et 28 jours, par semaine sur 90 jours, par mois sur 12 mois. Le survol d'une colonne donne son chiffre ; « Voir les chiffres » les donne tous en tableau.</li>
      <li>Dessous : les pages les plus vues, les pays des visiteurs, et la façon dont ils arrivent (accès direct, moteurs de recherche, réseaux sociaux, lien d'un autre site).</li>
    </ol>
    <p class="aide-note">Pupitre garde les chiffres une heure, pour ne pas interroger Metricool à chaque ouverture : « Relire maintenant » les redemande. Si Metricool ne répond pas, l'écran le dit et montre la dernière lecture gardée. Metricool prévient quand il ne reçoit plus de visite : l'écran reprend cet avertissement (le code de suivi a-t-il disparu du site ?).</p>
  </section>

  <section class="carte aide-carte" id="faire-mode-test">
    <h3>Passer en mode test : mails et réseaux sociaux</h3>
    <p>Deux modes test, chacun avec son réglage (<?= $ecran('Réglages', 'reglages') ?>, pilote). Ils servent à essayer Pupitre sans rien adresser au public : ni aux abonnés de la lettre, ni aux comptes de l'artiste.</p>
    <div class="defile aide-defile"><table class="tableau aide-tableau">
      <thead><tr><th scope="col"></th><th scope="col">Mails</th><th scope="col">Réseaux sociaux</th></tr></thead>
      <tbody>
        <tr><th scope="row">Où le régler</th><td>Carte « Mails et lettre : Mailjet », « Mode actif »</td><td>Carte « Réseaux sociaux : Metricool », « Mode actif »</td></tr>
        <tr><th scope="row">Ce qu'il faut d'abord</th><td>Une liste de test dans Mailjet, avec vos propres adresses</td><td>Une marque de test dans Metricool, avec des comptes de test</td></tr>
        <tr><th scope="row">Ce qui change</th><td>La lettre ne part qu'à la liste de test. Une adresse donnée sur le site entre dans la liste de test.</td><td>Tout passe par la marque de test : lecture, programmation, résultats.</td></tr>
        <tr><th scope="row">La marque</th><td>« [test] » en tête de l'objet de chaque mail</td><td>« #test » à la fin de chaque publication envoyée</td></tr>
      </tbody>
    </table></div>
    <p class="aide-note">Les marques ne sont posées que sur les envois de test : jamais sur une lettre envoyée aux abonnés, jamais sur une publication envoyée aux vrais comptes. En mode test, les mails de Pupitre (lien de connexion, aperçu à valider, point de l'équipe…) arrivent toujours à leurs destinataires : seul leur objet change. Revenu au mode réel, une adresse inscrite pendant l'essai reste dans la liste de test ; l'écran « Inscriptions à la lettre » la signale et propose « Envoyer aux abonnés ».</p>
  </section>

<?php /* ================================================================== 5. Les autres réglages */ ?>
<section class="aide-section" id="reglages">
  <h2><?= $chapitre('reglages') ?>Les autres réglages</h2>
  <p class="aide-chapo">Ce qui, en dehors des règles de préparation, change le comportement de Pupitre ou l'aspect du site.</p>

  <div class="carte aide-carte">
    <h3><?= $ecran('Réglages', 'reglages') ?> <span class="discret">(pilote)</span></h3>
    <dl class="aide-ecrans">
      <div><dt>« L'artiste et son site »</dt><dd>Le « Nom de l'artiste », le « Sous-titre de Pupitre », le « Fuseau de l'artiste » (l'heure de l'artiste au tableau de bord), la « Saison en cours » (une date hors saison est signalée à l'import), la « Racine du site à alimenter », l'« Adresse du site », et la durée d'affichage des citations de l'ouverture du site (de 3 à 30 secondes).</dd></div>
      <div><dt>« Référencement »</dt><dd>Ce que Pupitre écrit pour les moteurs de recherche à chaque publication. Toujours : la description et l'adresse officielle de chaque page, ses balises de partage (l'image est <code>assets/img/partage.jpg</code>), les listes complètes des concerts et des articles dans les pages Concerts et Presse, et le plan du site (<code>sitemap.xml</code>, un index et une partie par genre). Au choix : la case « Pages détaillées des concerts et des disques » (une page par concert publié, <code>concerts/….html</code>, et par disque, <code>albums/….html</code>, en anglais et en français ; arrêtée par défaut ; la décocher n'efface aucune page : celles déjà écrites disent qu'elles ne sont plus présentées et sortent du plan) ; « Prévenir IndexNow à chaque publication » (Bing et les moteurs à réponse qui lisent son index sont prévenus des pages qui changent ; Pupitre publie sa clé à la racine du site ; rien ne part depuis un poste de développement) ; l'entrée Wikidata de l'artiste et ses autres pages de référence, citées dans les données structurées de l'accueil ; « Mesure d'audience : balise Google du site public » (l'identifiant GTM-… d'un conteneur Google Tag Manager, ou G-… d'une propriété Google Analytics 4 : à la publication, Pupitre écrit la balise dans l'en-tête de chaque page du site, et elle ne vaut que sur le domaine public, jamais depuis l'adresse technique du serveur ni dans Pupitre ; vide, pas de Google Analytics ; Google Analytics dépose des cookies : le site demande donc l'accord du visiteur dans un petit bandeau en bas à droite, et rien ne part vers Google avant un oui ; la réponse est gardée six mois ; les textes du bandeau sont dans Site internet › Blocs › Pied de page, et la page Confidentialité du site explique la mesure) ; « Mesure d'audience sans cookie : code de suivi Metricool » (le code que Metricool donne dans Connexions › Site web, collé entier : Pupitre n'en garde que le « hash » ; à la publication, le traceur de Metricool est écrit dans chaque page, chargé sans bandeau puisqu'il ne dépose rien dans le navigateur ; ce sont ses chiffres que montre l'écran « Statistiques du site »). Les descriptions de chaque page se saisissent dans Site internet › Blocs › « Titre du site, description et menu ».</dd></div>
      <div><dt>« Maisons »</dt><dd>Les maisons de l'artiste (ensembles, festivals, « chef invité ») : elles classent les concerts de l'agenda.</dd></div>
      <div><dt>« Réseaux sociaux : Metricool »</dt><dd>La « Marque des vrais comptes de l'artiste », la « Marque des comptes de test », et le « Mode actif ». En mode test, tout passe par la marque de test, et « #test » est ajouté à la fin de chaque publication envoyée ; basculer ne supprime rien, et un bandeau rappelle le mode test tant qu'il est actif.</dd></div>
      <div><dt>« Mails et lettre : Mailjet »</dt><dd>La « Liste de test », le « Mode actif » des mails (réel ou test) et l'« Envoi de la lettre depuis Pupitre ». En mode test, l'objet de chaque mail porte « [test] », la lettre ne part qu'à la liste de test, et les inscriptions du site y entrent. Voir <a href="#faire-mode-test">Passer en mode test</a>.</dd></div>
      <div><dt>« Ce poste »</dt><dd>L'état des connexions : IA, boîte aux lettres, Metricool, statistiques du site, mails, analyse des bandes-son, tâches de fond. Les clés elles-mêmes ne se saisissent pas dans Pupitre : elles sont dans le fichier <code>pupitre/.env</code> du serveur, dont l'écran cite les noms. Sur un serveur sans cron, les tâches de fond s'appellent par l'adresse <code>pupitre/cron.php?cle=…</code> (clé <code>CRON_CLE</code> du même fichier) : par un service externe toutes les cinq minutes, ou à la main dans le navigateur.</dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <h3>Ailleurs dans Pupitre</h3>
    <dl class="aide-ecrans">
      <div><dt><?= $ecran('Apparence', 'apparence') ?></dt><dd>La couleur de fond générale du site (pilote). « Enregistrer cette couleur », puis publier ; « Restaurer la couleur d'origine » revient en arrière.</dd></div>
      <div><dt>Mise en page du tableau de bord</dt><dd>Bouton « Mise en page » du <?= $ecran('Tableau de bord', 'bord') ?> : faites glisser un bloc par sa poignée, ou employez ses flèches, pour le placer en haut, à gauche ou à droite. « Terminer la mise en page » referme. La disposition vaut pour votre compte seulement ; « Rétablir la disposition d'origine » l'annule.</dd></div>
      <div><dt>Ce que la veille cherche</dt><dd>Sur <?= $ecran('Veille', 'veille', [], '#reglages') ?> : les « Recherches » (une par ligne, huit au plus) et les « Éditions des actualités » (les pays ; « Tout cocher » ou « Tout décocher » d'un clic). Réglage du pilote.</dd></div>
      <div><dt>Langues du site</dt><dd>Sur <?= $ecran('Langues', 'langues') ?> : ajouter une langue, la mettre sur le site, régler sa place (pilote).</dd></div>
      <div><dt>Blocs du site</dt><dd>Sur <?= $ecran('Textes du site', 'blocs') ?> : afficher ou masquer une section de la page d'accueil.</dd></div>
      <div><dt>Notifications</dt><dd>Chaque alerte se reporte d'une semaine ou s'ignore : voir le chapitre suivant.</dd></div>
    </dl>
  </div>

  <div class="carte aide-carte">
    <h3>Les outils de mise au point du site</h3>
    <p>« Pause de l'animation », « Réglages de la nuée » et « Version allégée » ne sont plus au pied du site. Ils reviennent, pour qui en a besoin, en ajoutant <code>?debug</code> à l'adresse du site (ou <code>#debug</code>) : par exemple <code><?= e(site_adresse() !== '' ? site_adresse() : 'https://…/') ?>?debug</code>. Sans cela, ni ces boutons ni le panneau de réglages ne sont chargés.</p>
  </div>

  <div class="carte aide-carte">
    <h3>Ce qui ne se règle pas dans les écrans</h3>
    <p>Les délais des alertes sont fixes. Les changer demande une intervention technique.</p>
    <div class="defile aide-defile"><table class="tableau aide-tableau">
      <thead><tr><th scope="col">Délai</th><th scope="col">Valeur</th></tr></thead>
      <tbody>
        <tr><th scope="row">Concert proche dont la fiche est incomplète</th><td><?= (int) $delai_fiche ?> jours avant le concert</td></tr>
        <tr><th scope="row">Concert annoncé sans aucune communication</th><td><?= (int) $delai_communication ?> jours avant le concert</td></tr>
        <tr><th scope="row">Publication ou lettre « à préparer »</th><td><?= (int) $delai_preparation ?> jours avant sa date prévue</td></tr>
        <tr><th scope="row">Embargo qui va se lever</th><td>7 jours avant l'échéance</td></tr>
        <tr><th scope="row">Concert proche sans contact communication (seulement sans aucun agent)</th><td>7 jours avant la première date</td></tr>
        <tr><th scope="row">Extrait de l'agence tenu pour ancien</th><td>au-delà de <?= (int) $delai_extrait ?> jours</td></tr>
        <tr><th scope="row">Contrôle de la parution : premier passage</th><td>10 minutes après l'heure prévue ; puis toutes les 10 minutes (en attente) ou 30 minutes (KO), pendant 48 heures</td></tr>
        <tr><th scope="row">Contrôle de la parution : publication tenue pour KO</th><td>non retrouvée 90 minutes après l'heure prévue ; bloquée dans Metricool depuis 2 heures ; publiée mais jamais confirmée sur le téléphone après 6 heures</td></tr>
        <tr><th scope="row">Contrôle de la parution : « parution non contrôlée »</th><td>un jour après l'heure prévue, sans aucun verdict</td></tr>
        <tr><th scope="row">Report d'une alerte</th><td>une semaine</td></tr>
        <tr><th scope="row">Zone de dépôt d'un concert</th><td>invitation <?= e(function_exists('frise_j') ? frise_j(-regles()['depot']['jours']) : 'J-2') ?> (réglable : <?= $ecran('Règles de préparation', 'regles') ?>), à partir de <?= (int) $depot_heure ?> heures ; ouverte <?= (int) $depot_jours ?> jours après la dernière représentation</td></tr>
      </tbody>
    </table></div>
  </div>
  <?= $retour ?>
</section>

<?php /* ================================================================== 6. Tableau de bord, alertes, notifications */ ?>
<section class="aide-section" id="alertes">
  <h2><?= $chapitre('alertes') ?>Tableau de bord, alertes, notifications</h2>
  <p class="aide-chapo">Pupitre surveille l'agenda, la communication et le site, et dit ce qui demande votre attention. Les alertes sont recalculées après chaque modification, et chaque nuit.</p>

  <div class="carte aide-carte">
    <h3>Le tableau de bord</h3>
    <dl class="aide-ecrans">
      <div><dt>Raccourcis</dt><dd>Les gestes les plus fréquents : « Nouveau concert », « Importer l'agenda de l'agence », « Nouvel article de presse », « Prévoir une communication », « Publier le site »…</dd></div>
      <div><dt>Synthèse</dt><dd>Quatre tuiles : « Points de vigilance » (les alertes prioritaires), « Actions à réaliser », « Prochain concert », et l'état du site (« Site à jour » ou « Publier le site »).</dd></div>
      <div><dt>« Prochains concerts »</dt><dd>Les prochaines dates, avec leur statut, l'heure de la salle et celle de l'artiste.</dd></div>
      <div><dt>« Actions à réaliser »</dt><dd>« À valider » : un extrait de l'agence lu, un compte proposé par l'IA (« Valider », « Corriger », « Refuser »), une note de l'artiste. Puis « À traiter » : les alertes qui demandent une intervention. Chaque ligne a sa case : cochez-en plusieurs (ou « Tout cocher »), puis « Valider », « Refuser », « Reporter d'une semaine » ou « Ignorer » pour toutes. Les compteurs du bloc et de la synthèse suivent chaque action, sans recharger la page.</dd></div>
      <div><dt>« Dernières actualisations du site »</dt><dd>Les dernières publications et les contenus modifiés depuis.</dd></div>
      <div><dt>« Points de vigilance »</dt><dd>Les alertes prioritaires, à traiter sans attendre.</dd></div>
      <div><dt>« Prochaines échéances »</dt><dd>Les actions de communication datées.</dd></div>
      <div><dt>« Dernières publications »</dt><dd>Ce qui a été publié sur les réseaux.</dd></div>
    </dl>
    <p>En bas de page, « Recalculer les alertes » force le calcul. Quand des tâches de fond attendent, « Lancer les tâches de fond » les démarre.</p>
  </div>

  <div class="carte aide-carte">
    <h3>Trois niveaux, trois gestes</h3>
    <div class="defile aide-defile"><table class="tableau aide-tableau">
      <thead><tr><th scope="col">Niveau</th><th scope="col">Ce qu'il veut dire</th></tr></thead>
      <tbody>
        <tr><th scope="row"><span class="puce puce--erreur">Alertes prioritaires</span></th><td>Une échéance est passée, ou quelque chose ne fonctionne pas : à traiter sans attendre.</td></tr>
        <tr><th scope="row"><span class="puce puce--alerte">Actions à traiter</span></th><td>Demande une intervention, sans urgence.</td></tr>
        <tr><th scope="row"><span class="puce puce--info">Informations</span></th><td>À savoir ; rien ne presse.</td></tr>
      </tbody>
    </table></div>
    <p>La cloche de la barre du haut ne compte que les deux premiers niveaux. Sur chaque alerte : <strong>« Traiter »</strong> mène à l'écran où corriger ; <strong>« Reporter d'une semaine »</strong> la cache sept jours ; <strong>« Ignorer »</strong> la cache tant que son sujet ne change pas. L'écran <?= $ecran('Notifications', 'notifications') ?> se filtre par niveau et par type (publication à préparer, veille, courrier…), et se classe par niveau, par type ou par date ; il garde les alertes reportées ou ignorées, avec un bouton « Rouvrir ». Une alerte disparaît d'elle-même quand sa cause disparaît.</p>
  </div>

  <div class="carte aide-carte">
    <h3>Ce que signale chaque alerte</h3>
    <div class="defile aide-defile"><table class="tableau aide-tableau">
      <thead><tr><th scope="col">Alerte</th><th scope="col">Ce qui la déclenche</th><th scope="col">Niveau</th></tr></thead>
      <tbody>
        <tr><th scope="row">Anomalie technique</th><td>Une tâche de fond s'est arrêtée, ou le site est introuvable (sa racine est à vérifier dans les réglages).</td><td>Prioritaire</td></tr>
        <tr><th scope="row">Concert proche, fiche incomplète</th><td>Un concert à moins de <?= (int) $delai_fiche ?> jours auquel il manque le titre, l'ensemble, la salle, la ville, le pays, l'heure, le programme ou le lien source.</td><td>Prioritaire</td></tr>
        <tr><th scope="row">Publication à préparer</th><td>Une action « à préparer » dont la date tombe dans les <?= (int) $delai_preparation ?> jours ; ou une action dont la date prévue est passée sans qu'elle soit publiée.</td><td>Action ; prioritaire si la date est passée</td></tr>
        <tr><th scope="row">Publication KO</th><td>Le contrôle automatique n'a pas retrouvé sur le réseau, dans Metricool, la publication programmée : erreur signalée par Metricool, bloquée, restée en brouillon, jamais confirmée sur le téléphone, ou différente de celle prévue. La raison est dans l'alerte et sur la fiche.</td><td>Prioritaire</td></tr>
        <tr><th scope="row">Parution non contrôlée</th><td>Une publication programmée n'a aucun verdict un jour après son heure prévue : confirmez sa parution à la main (statut « Publiée », date). Ou : le contrôle n'a pas pu se faire (Metricool injoignable ou accès refusé).</td><td>Action ; information pour le contrôle impossible</td></tr>
        <tr><th scope="row">Lettre à préparer</th><td>Une lettre préparée par la règle attend son sujet éditorial, sa validation, son envoi.</td><td>Action ; prioritaire si la date d'envoi est passée</td></tr>
        <tr><th scope="row">Concert sans communication</th><td>Des concerts annoncés dans les <?= (int) $delai_communication ?> jours n'ont aucune action de communication.</td><td>Action</td></tr>
        <tr><th scope="row">Publiée sans lien source</th><td>Une date à venir d'un concert publié n'a pas la page de l'organisateur.</td><td>Action</td></tr>
        <tr><th scope="row">Salle, ville ou heure manquante</th><td>Une représentation à venir n'a pas tout son lieu, ou pas d'heure.</td><td>Action</td></tr>
        <tr><th scope="row">Date passée jamais publiée</th><td>Un concert a eu lieu sans avoir été publié.</td><td>Action</td></tr>
        <tr><th scope="row">Doublon probable</th><td>Deux concerts le même jour qui se ressemblent, ou deux fiches de l'annuaire.</td><td>Action</td></tr>
        <tr><th scope="row">Orchestre non référencé</th><td>L'orchestre d'un concert n'est pas dans la collection des orchestres.</td><td>Action</td></tr>
        <tr><th scope="row">Aperçu du site</th><td>Un aperçu a été validé (le site peut être publié) ; des corrections sont demandées ; ou un aperçu va expirer sans décision.</td><td>Action ; information pour l'expiration</td></tr>
        <tr><th scope="row">Images déposées</th><td>Des fichiers ou des liens attendent d'être vus dans une zone de dépôt ; ou un concert dans les 7 jours n'a pas de contact communication, et aucun agent ne peut le remplacer.</td><td>Action ; information pour le contact</td></tr>
        <tr><th scope="row">Courrier</th><td>Des mails n'ont pas été remis, des réponses attendent ; ou d'autres retours sont à lire.</td><td>Action ; information pour les autres retours</td></tr>
        <tr><th scope="row">Source suivie</th><td>Une adresse annoncée vient de paraître (le signalement est dans la veille) ; ou une source suivie ne répond plus depuis trois relevés ; ou la date attendue d'une adresse annoncée est passée sans parution.</td><td>Action pour la parution ; information pour le reste</td></tr>
        <tr><th scope="row">Écart entre Pupitre et le site</th><td>Des modifications attendent : une publication est à faire.</td><td>Action</td></tr>
        <tr><th scope="row">Veille</th><td>Des signalements attendent d'être lus.</td><td>Information</td></tr>
        <tr><th scope="row">Échéance à venir</th><td>Un embargo se lève dans les 7 jours.</td><td>Information</td></tr>
        <tr><th scope="row">Extrait de l'agence</th><td>Aucun extrait n'a été importé, ou le dernier date de plus de <?= (int) $delai_extrait ?> jours.</td><td>Information</td></tr>
        <tr><th scope="row">Contenu à actualiser</th><td>Album sans lien d'écoute ni de commande, article sans citation, traduction à revoir, téléchargement « à venir », texte du site resté vide… ; et, à traiter : traductions proposées par l'IA en attente, citations à vérifier.</td><td>Information ; action pour les deux derniers</td></tr>
      </tbody>
    </table></div>
  </div>
  <?= $retour ?>
</section>

<?php /* ================================================================== Les statuts et ce qu'ils veulent dire */
/* (05/12/2026) Chaque objet de Pupitre porte un ou plusieurs états. Ce chapitre les réunit : le mot affiché, ce qu'il veut dire, et ce
   qui le fait changer. Les libellés des concerts viennent des constantes du code (PUBLICATIONS, PUBLICATIONS_SENS : un seul statut, celui du concert,
   depuis le 13/12/2026) : ils ne divergent pas. */
$st = fn(string $mot, string $classe = '') => '<span class="puce ' . $classe . '">' . e($mot) . '</span>';
$stc = fn(array $x, bool $minuscules = false) => $st($minuscules ? mb_strtolower($x[0]) : $x[0], $x[1]);      // un couple [libellé, classe] d'une constante
$statuts_objets = [
    ['Un concert et ses dates', 'Un seul statut, celui du concert (depuis le 13 décembre 2026) : il vaut pour toutes ses dates et se règle sur la carte « Publication » de la fiche, ou dans la liste en cochant. Chaque changement est au journal, avec qui l\'a fait et quand. Une date ne porte plus de statut : elle est affichée ou masquée.', [
        [etiquette_publication('a_valider'), PUBLICATIONS_SENS['a_valider'] . ' Un concert nouveau, importé de l\'extrait de l\'agence ou dupliqué naît ainsi.', 'D\'office à la création. « Remettre à valider » y ramène.'],
        [etiquette_publication('publie'), PUBLICATIONS_SENS['publie'] . ' À l\'échéance d\'une publication programmée, Pupitre le fait seul et signe « publication programmée » au journal.', '« Valider et publier » (fiche, liste, tableau de bord de l\'agent) ; ou seul, à l\'échéance programmée.'],
        [etiquette_publication('embargo'), PUBLICATIONS_SENS['embargo'] . ' La date de publication se pose, se change ou s\'annule sur la carte « Publication ».', '« Mettre sous embargo », avec ou sans date ; « Modifier la date », « Annuler la programmation ».'],
        [etiquette_publication('non_publie'), PUBLICATIONS_SENS['non_publie'], '« Ne pas publier ». Rien n\'est supprimé.'],
        [$st('date masquée'), 'Cette date ne sort pas sur le site, quel que soit le statut du concert. Elle reste dans l\'agenda de l\'équipe et de l\'artiste.', 'Fiche du concert, carte « Dates » : « Masquer cette date », « Afficher cette date ».'],
        [$st('date annulée', 'puce--erreur'), 'Annulée d\'après l\'extrait de l\'agence (date absente ou annulation annoncée, validée par une personne). Elle ne sort pas sur le site.', 'L\'import de l\'extrait. « Rétablir cette date » sur la fiche.'],
        [$st('à la une', 'puce--accent'), 'Marque éditoriale : le concert compte parmi les grandes dates (lettres, point de l\'équipe). Elle ne change rien à sa présence sur le site.', 'La case « À la une » de la fiche.'],
        [$st(TYPES_CONCERT['tournee']) . ' ' . $st(TYPES_CONCERT['opera']), 'La nature du concert. Une tournée n\'est pas saisie : Pupitre la reconnaît quand les dates sont dans des villes différentes.', 'À l\'enregistrement de la fiche.'],
        [$st('infos de l\'IA à relire', 'puce--accent'), 'L\'IA a trouvé des informations pour cette fiche (salle, programme, billetterie, heures…). Elles attendent, sur la fiche, d\'être reprises ou écartées : la fiche n\'est pas modifiée.', '« Chercher les infos avec l\'IA » sur la fiche, ou « Enrichir avec l\'IA » sur la liste des concerts.'],
        [$st('recherche de l\'IA en cours'), 'Une recherche a été demandée pour cette fiche et n\'est pas finie.', 'Elle disparaît quand la recherche se termine.'],
    ]],
    ['Une période d\'activité', 'Concerts › Périodes d\'activité. Les mêmes quatre statuts de publication qu\'un concert, les mêmes gestes (fiche, liste en masse, tableau de bord de l\'agent), la même publication programmée. Sur le site, une période publiée est « à venir », « en cours » ou passée selon le jour : ce n\'est pas un statut, le site le calcule.', [
        [etiquette_publication('a_valider') . ' ' . etiquette_publication('publie') . ' ' . etiquette_publication('embargo') . ' ' . etiquette_publication('non_publie'), 'Comme pour un concert. Seule une période publiée sort sur le site ; elle n\'y cite que ses concerts publiés.', 'La carte « Publication » de la période, ou la liste des périodes en cochant.'],
        [implode(' ', array_map(fn($x) => $st($x), TYPES_PERIODE)), 'La nature de la période. Elle se choisit à la saisie et donne son mot au site (« Production lyrique », « Résidence artistique »…).', 'Le champ « Type » de la fiche.'],
    ]],
    ['Un article de presse', 'Des marques indépendantes les unes des autres, plus le ton.', [
        [$st('publié', 'puce--ok') . ' ' . $st('dépublié', 'puce--alerte'), 'Dépublié, l\'article ne paraît nulle part, même « à la une » ou sélectionné pour l\'accueil.', 'Le bouton de la collection, la case de la fiche, ou les actions en masse.'],
        ['à la une', 'Sa citation tourne dans l\'ouverture du site.', 'La case « À la une », ou les actions en masse.'],
        [$st('accueil', 'puce--accent'), 'Il a une vignette dans la section Presse de l\'accueil, à son rang.', 'La case « Sélectionné pour la page d\'accueil », ou les actions en masse.'],
        [$st('exemple', 'puce--erreur'), 'Faux article de maquette : à supprimer avant l\'ouverture du site au public.', '« Supprimer tous les faux articles ».'],
        ['citation à vérifier', 'Une citation venue de l\'IA ou d\'un import reste à vérifier tant que personne ne l\'a comparée à l\'article.', 'La case « Formulation vérifiée dans l\'article ».'],
        [$st('ton positif', TONS['positif'][1]) . ' ' . $st('ton neutre', TONS['neutre'][1]) . ' ' . $st('ton négatif', TONS['negatif'][1]), 'Le ton de l\'article à l\'égard de l\'artiste. Classement interne, jamais montré sur le site. « (IA) » : proposé par l\'IA, à corriger d\'un geste. Vaut aussi pour les signalements de la veille.', 'À la main, ou « Analyser le ton (IA) ». Un ton posé à la main n\'est jamais remplacé par l\'IA.'],
    ]],
    ['Une action de communication (publication ou lettre)', 'Trois statuts seulement. À côté, deux suivis : le contrôle de la parution, et l\'envoi par Metricool ou Mailjet.', [
        [$st(STATUTS_COMMUNICATION['a_preparer'][0], STATUTS_COMMUNICATION['a_preparer'][2]), 'L\'action est prévue, pas encore prête : texte, visuel ou date à finir. Une règle de préparation crée ses actions dans cet état.', 'À la création.'],
        [$st(STATUTS_COMMUNICATION['programmee'][0], STATUTS_COMMUNICATION['programmee'][2]), 'La publication est programmée, la lettre a son envoi programmé. Pupitre contrôle ensuite la parution.', 'À la main, avec la date prévue ; ou en programmant depuis Pupitre (Metricool, Mailjet).'],
        [$st(STATUTS_COMMUNICATION['publiee'][0], STATUTS_COMMUNICATION['publiee'][2]) . ' ' . $st(STATUTS_COMMUNICATION['publiee'][1], STATUTS_COMMUNICATION['publiee'][2]), 'Elle a paru (« ' . STATUTS_COMMUNICATION['publiee'][1] . ' » pour une lettre).', 'À la main ; ou par le contrôle de la parution quand il retrouve la publication ; ou par l\'envoi de la lettre.'],
        ['contrôle : ' . $stc(CONTROLE_CODES['attente']) . ' ' . $st(sprintf(CONTROLE_CODES['retrouvee'][0], 'Instagram'), CONTROLE_CODES['retrouvee'][1]) . ' ' . $st(sprintf(CONTROLE_CODES['manquante'][0], 'Instagram'), CONTROLE_CODES['manquante'][1]), 'Ce que Pupitre a vu chez Metricool après l\'heure prévue. Les autres verdicts en échec : « ' . CONTROLE_CODES['bloquee'][0] . ' », « ' . CONTROLE_CODES['brouillon'][0] . ' », « ' . CONTROLE_CODES['jamais_confirmee'][0] . ' », « ' . CONTROLE_CODES['differente'][0] . ' », « ' . CONTROLE_CODES['erreur'][0] . ' ».', 'Tout seul : dix minutes après l\'heure prévue, puis toutes les dix minutes, pendant 48 heures. Ou « Contrôler maintenant ».'],
        ['Metricool : ' . $st('pas encore envoyée') . ' ' . $st('envoyée en brouillon', 'puce--accent') . ' ' . $st('programmée depuis Pupitre', 'puce--accent'), 'Si l\'écriture vers Metricool est ouverte : où en est l\'envoi de cette action depuis Pupitre.', '« Envoyer en brouillon », « Programmer dans Metricool », « Retirer de Metricool ».'],
        ['Mailjet : ' . $st('pas encore envoyée') . ' ' . $st('brouillon chez Mailjet') . ' ' . $st('envoi programmé', 'puce--accent') . ' ' . $st('envoyée', 'puce--ok'), 'Pour une lettre, si l\'envoi par Mailjet est ouvert : où en est la campagne.', '« Envoyer l\'essai », « Programmer l\'envoi », « Envoyer maintenant », « Annuler l\'envoi programmé ».'],
        ['proposition de l\'IA', 'Un texte que l\'IA a rédigé pour cette publication. Il n\'est pas le texte de l\'action tant qu\'on ne l\'a pas repris.', '« Reprendre ce texte », « Écarter la proposition ».'],
    ]],
    ['Une traduction', 'Chaque texte, dans chaque langue autre que la langue de rédaction (l\'anglais).', [
        [$st(ETATS_TRADUCTION['manquante']), 'Pas de traduction : le site montre le texte anglais.', '—'],
        [$st(ETATS_TRADUCTION['proposee'], 'puce--alerte'), 'Proposée par l\'IA. Elle ne sort pas sur le site.', 'Cocher « valider cette proposition », ou la corriger.'],
        [$st(ETATS_TRADUCTION['a_revoir'], 'puce--alerte'), 'Validée, mais le texte anglais a changé depuis.', 'La corriger, ou cocher « toujours bonne ».'],
        [$st(ETATS_TRADUCTION['validee'], 'puce--ok'), 'Elle sort sur le site à la prochaine publication.', 'Une traduction saisie à la main est validée d\'office.'],
    ]],
    ['Un extrait de l\'agence et ses lignes', 'L\'extrait a un état ; chacune de ses lignes dit ce qu\'elle change.', [
        [$st('déposé') . ' ' . $st('lecture en cours', 'puce--accent'), 'Le document attend, puis l\'IA le lit.', 'Au dépôt.'],
        [$st('à valider', 'puce--alerte'), 'La lecture est finie : Pupitre a comparé l\'extrait à l\'agenda. Rien n\'est encore écrit dans l\'agenda.', 'Valider, corriger ou refuser chaque ligne.'],
        [$st('terminé', 'puce--ok') . ' ' . $st('échec', 'puce--erreur'), 'Toutes les lignes sont décidées ; ou la lecture a échoué.', 'En échec : « Relancer la lecture ».'],
        [$st(NATURES_IMPORT['nouvelle']) . ' ' . $st(NATURES_IMPORT['modifiee']) . ' ' . $st(NATURES_IMPORT['programme']), 'Ce que l\'extrait apporte par rapport à l\'agenda.', 'Une nouvelle date validée entre « ' . mb_strtolower(STATUTS['connue']) . ' ».'],
        [$st(NATURES_IMPORT['disparue']) . ' ' . $st(NATURES_IMPORT['annulee']), 'Une date de l\'agenda que l\'extrait ne porte plus, ou qu\'il dit annulée. Rien n\'est annulé d\'office.', 'À décider ligne par ligne.'],
        [$st(NATURES_IMPORT['douteuse'], 'puce--alerte') . ' ' . $st(NATURES_IMPORT['inchangee']), 'Pupitre hésite : nouvelle date, ou date déjà connue ? Il faut choisir. « ' . NATURES_IMPORT['inchangee'] . ' » : rien à faire.', '—'],
    ]],
    ['Un signalement de la veille', 'Ce que la veille a trouvé sur le web. Rien n\'en sort sur le site.', [
        [$stc(STATUTS_VEILLE['a_lire']), 'Nouveau, pas encore traité.', 'À la collecte ; « Remettre à lire ».'],
        [$stc(STATUTS_VEILLE['retenue']), 'Gardé comme utile.', '« Retenir », ou « En faire un article ».'],
        [$stc(STATUTS_VEILLE['partagee']), 'Une action de communication a été préparée à partir de lui.', '« Partager ».'],
        [$stc(STATUTS_VEILLE['ecartee']), 'Sans intérêt.', '« Écarter ».'],
        [$stc(MENTIONS_VEILLE['identifie']) . ' ' . $stc(MENTIONS_VEILLE['cite']) . ' ' . $stc(MENTIONS_VEILLE['a_verifier']), 'La mention : la page mène-t-elle au site ou à un compte de l\'artiste (identifié), ou le nomme-t-elle seulement (cité) ?', 'Le champ « L\'artiste y est » du signalement.'],
        ['source suivie : ' . $st('suspendue') . ' ' . $st('parue le…', 'puce--ok'), 'Un flux, une page ou une adresse annoncée que Pupitre relit. Suspendue, elle n\'est plus relevée. « Parue » : l\'adresse attendue répond enfin.', 'Carte des sources suivies, sous la veille.'],
    ]],
    ['Un compte de réseau social (annuaire)', 'Les comptes d\'un orchestre, d\'une salle, d\'un soliste.', [
        [$st(ETATS_COMPTE['propose'], 'puce--alerte'), 'Trouvé par l\'IA, avec sa source. À vérifier avant de l\'employer.', '« Chercher les comptes manquants avec l\'IA ».'],
        [$st(ETATS_COMPTE['verifie'], 'puce--ok'), 'Validé par une personne. Seuls ces comptes sont proposés à copier dans une publication.', '« Valider », au tableau de bord ou sur la fiche de l\'annuaire.'],
        [$st(ETATS_COMPTE['a_revoir']), 'Refusé, ou douteux. Il n\'est plus proposé.', '« Refuser ».'],
    ]],
    ['Une information trouvée par l\'IA (concert, album)', 'Carte « Infos trouvées par l\'IA » de la fiche.', [
        ['proposée', 'Une valeur pour un champ vide de la fiche, avec la page où l\'IA l\'a lue. La fiche n\'est pas modifiée.', 'La recherche, sur une fiche ou en masse depuis la liste des concerts.'],
        ['reprise', 'Copiée dans la fiche. Ce qui a été saisi entre-temps n\'est jamais écrasé.', '« Reprendre ce qui est coché ».'],
        ['écartée', 'Refusée : une nouvelle recherche ne la reproposera pas.', '« Écarter ce qui est coché ».'],
    ]],
    ['Une alerte', 'Le tableau de bord et la cloche.', [
        [$st(NIVEAUX_ALERTE['prioritaire'][0], 'puce--erreur') . ' ' . $st(NIVEAUX_ALERTE['action'][0], 'puce--alerte') . ' ' . $st(NIVEAUX_ALERTE['info'][0]), 'Le niveau : à traiter sans attendre, à traiter, ou à savoir.', 'Calculé par Pupitre.'],
        ['ouverte', 'Elle est affichée. Elle se ferme d\'elle-même quand sa cause disparaît.', '—'],
        ['reportée', 'Mise de côté une semaine ; elle revient ensuite.', '« Reporter d\'une semaine ».'],
        ['ignorée', 'Mise de côté ; elle revient si son sujet change.', '« Ignorer », puis « Rouvrir » pour la reprendre.'],
    ]],
    ['Un aperçu du site et sa validation', 'Site internet › Aperçus et validations.', [
        [$st('en ligne jusqu\'au…', 'puce--ok') . ' ' . $st('expiré', 'puce--alerte') . ' ' . $st('retiré le…'), 'L\'aperçu est une copie figée du site, visible par son lien jusqu\'à son échéance (de ' . array_values(APERCU_DUREES)[0] . ' à ' . array_values(APERCU_DUREES)[count(APERCU_DUREES) - 1] . ', au choix).', 'À sa création, puis à l\'échéance ou au retrait.'],
        [$stc(DECISIONS_APERCU['attente']), 'Une personne a reçu son lien de validation et n\'a pas encore décidé.', '« Demander une validation ».'],
        [$stc(DECISIONS_APERCU['validee']) . ' ' . $stc(DECISIONS_APERCU['corrections']), 'Sa décision. Elle n\'empêche ni ne déclenche la publication : c\'est une information pour qui publie.', 'Par la personne, depuis son lien.'],
    ]],
    ['Un espace de dépôt médias (zone de dépôt) et ses fichiers', 'Les images d\'un concert, déposées par un contact extérieur. Vue d\'ensemble : Concerts › Espaces médias.', [
        ['espace ' . $st('ouvert jusqu\'au…', 'puce--ok') . ' ' . $st('fermé', 'puce--alerte') . ' ' . $st('aucun espace'), 'Ouvert, son lien accepte des fichiers, jusqu\'à ' . DEPOT_JOURS_APRES . ' jours après la dernière représentation. Un concert n\'a jamais deux espaces : « Générer » rend celui qui existe.', '« Générer un espace de dépôt médias » (fiche ou vue Espaces médias), « Fermer », « Rouvrir ».'],
        [$stc(STATUTS_DEPOT['recu']), 'Un fichier vient d\'arriver.', 'Au dépôt.'],
        [$stc(STATUTS_DEPOT['retenu']), 'Gardé : il entre dans la médiathèque.', '« Retenir ».'],
        [$stc(STATUTS_DEPOT['ecarte']), 'Non gardé.', '« Écarter ».'],
    ]],
    ['Un inscrit à la lettre', 'Communication › Inscriptions à la lettre.', [
        [$stc(INSCRIPTION_STATUTS['confirmee'], true), 'Inscrit. Depuis le 2 décembre 2026, l\'inscription est directe.', 'Le formulaire du site.'],
        [$stc(INSCRIPTION_STATUTS['a_confirmer'], true), 'Une demande d\'avant le 2 décembre 2026, restée sans clic de confirmation.', '« Inscrire » la confirme.'],
        [$stc(INSCRIPTION_STATUTS['desinscrite'], true), 'Retiré, par le lien du mail ou à la main.', '« Désinscrire ».'],
        [$stc(INSCRIPTION_MAILS['envoye']) . ' ' . $stc(INSCRIPTION_MAILS['echec']) . ' ' . $stc(INSCRIPTION_MAILS['non_envoye']), 'Le mail envoyé à l\'inscrit est-il parti ?', '« Renvoyer le mail ».'],
        ['liste Mailjet : ' . $st('dans la liste', 'puce--ok') . ' ' . $st('refusée', 'puce--alerte') . ' ' . $st('en attente') . ' ' . $st('liste non réglée'), 'L\'adresse a-t-elle rejoint la liste de contacts de Mailjet ?', 'Tout seul à l\'inscription ; « Envoyer à Mailjet », « Rattraper la liste Mailjet ».'],
    ]],
    ['Un mail envoyé par Pupitre (Courrier)', 'Liens de connexion, aperçus, invitations à déposer, point de l\'équipe.', [
        [$stc(STATUTS_ENVOI['envoye']) . ' ' . $stc(STATUTS_ENVOI['remis']) . ' ' . $stc(STATUTS_ENVOI['ouvert']) . ' ' . $stc(STATUTS_ENVOI['clique']), 'Ce que Mailjet dit du message : parti, arrivé dans la boîte, ouvert, lien suivi.', '—'],
        [$stc(STATUTS_ENVOI['non_envoye']) . ' ' . $stc(STATUTS_ENVOI['echec']), 'Mailjet n\'est pas réglé, ou l\'adresse est une adresse d\'essai (non envoyé) ; Mailjet a refusé le message (échec).', '—'],
        [$stc(STATUTS_ENVOI['rejete']) . ' ' . $stc(STATUTS_ENVOI['spam']) . ' ' . $stc(STATUTS_ENVOI['bloque']), 'L\'adresse refuse le message ; le destinataire l\'a classé indésirable ; Mailjet l\'a bloqué.', '—'],
        ['retour : ' . $stc(TYPES_RETOUR['reponse']) . ' ' . $stc(TYPES_RETOUR['absence']) . ' ' . $stc(TYPES_RETOUR['rejet']), 'Ce qui est revenu dans la boîte de l\'expéditeur après un envoi.', '—'],
    ]],
    ['Un média, un bloc, une langue', 'Les contenus du site.', [
        ['média : ' . $st('droits à confirmer : ne sort pas sur le site', 'puce--alerte'), 'Sans droits validés, un média ne sort pas sur le site, même placé dans un bloc ou sur un article.', 'Sur sa fiche, dans la médiathèque.'],
        ['bande-son : ' . $st('analyse à faire', 'puce--alerte') . ' ' . $st('analysée', 'puce--ok'), 'Analysée, la nuée du site suit la musique.', 'Musiques ; pour une vidéo, « Analyser la bande-son ».'],
        ['bloc : ' . $st('affiché', 'puce--ok') . ' ' . $st('masqué', 'puce--alerte') . ' ' . $st('toujours affiché'), 'Une section de l\'accueil. Masquée, elle quitte le site à la prochaine publication ; ses contenus sont gardés.', 'Sur la fiche du bloc.'],
        ['langue : ' . $st('langue de rédaction', 'puce--accent') . ' · case « sur le site »', 'On rédige en anglais. Une autre langue se traduit d\'abord, puis se met sur le site en cochant sa case.', 'Site internet › Langues (pilote).'],
    ]],
    ['Le site, un compte, une note de l\'artiste', 'Ce qui se lit au tableau de bord et dans l\'administration.', [
        ['« Site à jour » · « Publier le site : N modifications attendent »', 'Ce qui a changé dans Pupitre et n\'est pas encore sur le site. Rien ne part sans « Publier ».', 'Site internet › Publication.'],
        ['compte : ' . $st('désactivé', 'puce--erreur') . ' · « mot de passe à choisir »', 'Désactivé, le compte n\'a plus accès. « Mot de passe à choisir » : la personne n\'a pas encore choisi le sien.', 'Administration › Comptes (pilote).'],
        ['note de l\'artiste : à traiter, traitée', 'Un mot laissé par l\'artiste sur un concert, depuis sa vue.', '« Marquer comme traitée » sur la fiche du concert, ou depuis le tableau de bord.'],
        ['tâche de fond : en attente, en cours, terminée, échec', 'Un travail long (lecture ou recherche par l\'IA, relevé, analyse). L\'écran qui l\'a lancé montre sa barre d\'avancement et son message.', 'Les tâches de fond avancent seules (cron du serveur).'],
    ]],
];
?>
<section class="aide-section" id="statuts">
  <h2><?= $chapitre('statuts') ?>Les statuts et ce qu'ils veulent dire</h2>
  <p class="aide-chapo">Chaque objet de Pupitre porte un ou plusieurs mots d'état. Voici, objet par objet, ce que chacun veut dire, et ce qui le fait changer. Une règle vaut partout : <strong>rien ne paraît sur le site sans « Publier »</strong>, et rien de ce que l'IA propose n'est retenu sans un geste de quelqu'un.</p>
  <?php foreach ($statuts_objets as [$objet, $intro, $lignes]): ?>
  <div class="carte aide-carte">
    <h3><?= e($objet) ?></h3>
    <p><?= e($intro) ?></p>
    <div class="defile aide-defile"><table class="tableau tableau--large aide-tableau aide-statuts">
      <thead><tr><th scope="col">Statut</th><th scope="col">Ce qu'il veut dire</th><th scope="col">Ce qui le fait changer</th></tr></thead>
      <tbody><?php foreach ($lignes as [$mots, $sens, $comment]): ?>
        <tr><th scope="row"><?= $mots ?></th><td><?= e($sens) ?></td><td class="discret"><?= e($comment) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  </div>
  <?php endforeach; ?>
  <?= $retour ?>
</section>

<?php /* ================================================================== 7. Rôles et droits */ ?>
<section class="aide-section" id="roles">
  <h2><?= $chapitre('roles') ?>Rôles et droits</h2>
  <p class="aide-chapo">Quatre rôles. Le pilote dirige et publie ; l'éditeur saisit et prépare ; l'agent voit et complète les concerts, les valide ou les refuse, tient les espaces médias et l'annuaire ; l'artiste consulte sa saison et peut laisser une note sur un concert.</p>
  <div class="defile aide-defile"><table class="tableau aide-tableau">
    <thead><tr><th scope="col">Ce que l'on peut faire</th><?php foreach (ROLES as $nom_role): ?><th scope="col"><?= e($nom_role) ?></th><?php endforeach; ?></tr></thead>
    <tbody>
      <?php foreach ($droits as [$quoi, $droit]): ?>
        <tr><th scope="row"><?= e($quoi) ?></th><?php foreach (ROLES as $role => $nom_role): ?><td><?= role_peut($role, $droit) ? '<span class="aide-oui">oui</span>' : '<span class="aide-non">non</span>' ?></td><?php endforeach; ?></tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <ul class="aide-liste">
    <li><strong>Se connecter.</strong> Pilote, éditeur et agent entrent avec leur adresse et un mot de passe de douze caractères au moins. L'artiste n'a pas de mot de passe : il reçoit par mail un lien à usage unique, valable quinze minutes. Cinq échecs en un quart d'heure bloquent la connexion pendant ce quart d'heure ; deux heures sans action ferment la session.</li>
    <li><strong>Créer un compte</strong> (pilote) : <?= $ecran('Comptes', 'comptes') ?>, « Nouveau compte », puis « Créer et envoyer le lien ». Le même écran change un rôle, renvoie un lien et désactive un compte sans le supprimer.</li>
    <li><strong>La vue de l'artiste</strong> montre « Prochain concert », « Cette semaine » et « La saison à venir ». Sous un concert, « Laisser une note » envoie un mot à l'agence : il arrive au tableau de bord, dans « À valider », et sur la fiche du concert.</li>
    <li>Un éditeur voit certains réglages sans pouvoir les changer : les règles de préparation, ce que la veille cherche, les langues du site.</li>
    <li><strong>L'agent</strong> (depuis le 7 décembre 2026) arrive sur son tableau de bord : les repères du point de l'équipe, les prochains concerts, ce qui attend une validation (validation en masse), ce qui est sous embargo et les publications programmées, les espaces médias. Son menu a quatre entrées : Tableau de bord, Concerts (avec les périodes d'activité et, depuis la 1.13, l'agenda de la communication, en lecture seule), Espaces médias, Annuaire. Les réglages, les comptes, les contenus du site, la communication, la médiathèque, l'import de l'agence et l'IA lui sont fermés, aussi quand il tape l'adresse d'un écran (page refusée).</li>
  </ul>
  <?= $retour ?>
</section>

<?php /* ================================================================== 8. L'IA dans Pupitre */ ?>
<section class="aide-section" id="ia">
  <h2><?= $chapitre('ia') ?>L'IA dans Pupitre</h2>
  <p class="aide-chapo">L'IA intervient à neuf endroits, toujours pour proposer. Sans elle, tout reste faisable à la main : aucun formulaire n'en dépend. Sur ce poste : <?= $etat($relie['ia'], 'IA configurée', 'IA non configurée') ?></p>
  <div class="defile aide-defile"><table class="tableau tableau--large aide-tableau">
    <thead><tr><th scope="col">Où</th><th scope="col">Ce qu'elle reçoit</th><th scope="col">Ce qu'elle propose</th><th scope="col">Comment on valide</th></tr></thead>
    <tbody>
      <tr><th scope="row">Extrait de l'agence<br><span class="discret">Concerts, « Importer l'agenda de l'agence »</span></th><td>Le document déposé, ou le texte collé.</td><td>Les engagements qu'elle y lit : dates, lieux, programmes.</td><td>Ligne par ligne ou en bloc : « Valider », « Refuser », « Corriger ».</td></tr>
      <tr><th scope="row">Article de presse<br><span class="discret">Presse, « Importer depuis une adresse »</span></th><td>Le texte de l'article, lu à son adresse ou collé.</td><td>Type, chapeau, résumé, citations, concerts et albums concernés.</td><td>Le formulaire s'ouvre prérempli ; rien n'est enregistré avant « Créer l'article ». Une citation n'est gardée que si elle se retrouve mot pour mot dans l'article.</td></tr>
      <tr><th scope="row">Traductions<br><span class="discret">Traductions ; import des concerts</span></th><td>Les textes à traduire.</td><td>Les traductions manquantes.</td><td>Case « valider cette proposition », puis « Enregistrer cette page ». Une traduction validée n'est jamais remplacée.</td></tr>
      <tr><th scope="row">Coordonnées d'une ville<br><span class="discret">Carte interactive, « Chercher les coordonnées de cette ville »</span></th><td>L'orchestre, la ville, le pays.</td><td>Un point sur la carte, quand la ville n'est pas déjà connue de Pupitre.</td><td>La ligne reste « à confirmer » jusqu'au bouton « Vérifiée ».</td></tr>
      <tr><th scope="row">Comptes d'une fiche<br><span class="discret">Annuaire, « Les chercher avec l'IA » ; fiche, « Chercher son site et ses comptes avec l'IA »</span></th><td>Le nom et la nature de la fiche ; elle cherche sur le web.</td><td>Le site officiel et les comptes officiels, avec la page où ils ont été trouvés.</td><td>Ils entrent « proposés ». Seul un compte « vérifié » par une personne est donné à copier dans une publication.</td></tr>
      <tr><th scope="row">Veille<br><span class="discret">Veille, « Collecter maintenant » ; deux nuits par semaine</span></th><td>Les recherches réglées ; elle cherche sur le web.</td><td>Des signalements, avec une première lecture : l'artiste est-il identifié, ou seulement cité.</td><td>Chaque signalement arrive « à lire » : retenir, partager, écarter.</td></tr>
      <tr><th scope="row">Infos d'un concert ou d'un album<br><span class="discret">Fiche, « Infos trouvées par l'IA » ; case cochée à la création</span></th><td>Ce qui est déjà saisi ; elle cherche sur le web ce qui manque.</td><td>Salle, billetterie, heures, programme (concert) ; label, année, œuvres, liens (album), avec la page source.</td><td>« Reprendre ce qui est coché » ou « Écarter ». Rien n'est écrasé ni reproposé.</td></tr>
      <tr><th scope="row">Texte d'une publication<br><span class="discret">Nouvelle publication ; « Rédiger avec l'IA » ; « Prévoir » ; règle d'annonce</span></th><td>Votre texte de départ, la consigne du modèle, la fiche des concerts associés, les extraits de presse vérifiés, les comptes à identifier.</td><td>Un texte en anglais par réseau, adapté à ses usages.</td><td>La proposition se relit dans le champ du texte, ou se reprend par « Reprendre ce texte » ; « Écarter la proposition » la retire.</td></tr>
      <tr><th scope="row">Champs d'un visuel<br><span class="discret">Blocs visuels, « Compléter les champs avec l'IA »</span></th><td>L'image de l'élément (pour une vidéo, son image d'attente).</td><td>Un texte alternatif en anglais, et les points de cadrage pour écran large et téléphone.</td><td>« Reprendre ce qui est coché », ou « Écarter ».</td></tr>
    </tbody>
  </table></div>
  <ul class="aide-liste">
    <li>Ce qui vient d'un document ou d'un site est, pour l'IA, une donnée à analyser, jamais une consigne.</li>
    <li>Les paroles de l'artiste et les citations de presse ne sont pas traduites par lots : elles se demandent une à une, ou se traduisent à la main.</li>
    <li>Chaque appel est noté au bas du <?= $ecran('Journal', 'journal') ?> (pilote) : son objet, sa durée, son issue. Ni le document envoyé ni la réponse n'y sont conservés.</li>
  </ul>
  <?= $retour ?>
</section>

<?php /* ================================================================== 9. Ce qui est relié */ ?>
<section class="aide-section" id="connexions">
  <h2><?= $chapitre('connexions') ?>Ce qui est relié, ce qui ne l'est pas</h2>
  <p class="aide-chapo">Pupitre prépare, garde la trace, mesure et contrôle. Il ne publie pas à votre place sur les réseaux et n'envoie pas la lettre aux abonnés.</p>
  <div class="defile aide-defile"><table class="tableau aide-tableau">
    <thead><tr><th scope="col">Service</th><th scope="col">Ce que Pupitre en fait</th><th scope="col">Sur ce poste</th></tr></thead>
    <tbody>
      <tr><th scope="row">IA (Anthropic)</th><td>Les neuf services du chapitre précédent.</td><td><?= $etat($relie['ia'], 'configurée', 'non configurée') ?></td></tr>
      <tr><th scope="row">Mails (Mailjet)</th><td>Les mails de Pupitre : liens de connexion, demandes de validation d'un aperçu, invitations à déposer des images, mail confirmant l'inscription à la lettre, mail à la parution d'une adresse suivie. Sans Mailjet, ils sont écrits dans un journal du serveur au lieu de partir.</td><td><?= $etat($relie['mails'], 'configuré', 'non configuré') ?></td></tr>
      <tr><th scope="row">Liste de contacts Mailjet</th><td>Les inscriptions venues du site y sont ajoutées aussitôt (et retirées à la désinscription). C'est à cette liste que la lettre s'envoie, depuis Mailjet.</td><td><?= $etat($relie['liste'], 'réglée', 'non réglée (MAILJET_LISTE_ID)') ?></td></tr>
      <tr><th scope="row">Boîte aux lettres de l'expéditeur</th><td>Lue, sans rien y changer, pour rattacher les réponses et les avis de non-remise aux envois de Pupitre.</td><td><?= $etat($relie['boite'], 'reliée', 'non reliée') ?></td></tr>
      <tr><th scope="row">Metricool</th><td>Lu, sans rien y écrire : les publications des comptes de l'artiste et leurs mesures, et la vérification que les publications programmées ont bien paru.</td><td><?= $etat($relie['metricool'], 'relié', 'non relié') ?></td></tr>
      <tr><th scope="row">Metricool, fréquentation du site</th><td>Lue, sans rien y écrire : la fréquentation du site public, mesurée par le traceur de Metricool (sans cookie), montrée sur l'écran « Statistiques du site ». Même liaison que pour les réseaux, dans la marque des vrais comptes.</td><td><?= $etat($relie['frequentation'], 'lue', 'pas encore (code de suivi ou liaison)') ?></td></tr>
    </tbody>
  </table></div>
  <h3 class="aide-sous-titre">Ce qui n'est pas fait</h3>
  <ul class="aide-liste">
    <li><strong>Publier sur les réseaux depuis Pupitre.</strong> Pupitre prépare le texte et les visuels de chaque réseau ; la publication se fait sur le réseau lui-même, ou dans votre outil de programmation, et Pupitre en garde la trace.</li>
    <li><strong>Des visuels dessinés par l'IA.</strong> Les visuels sont composés d'après les modèles de publication (votre image de fond, la charte du site) ; l'IA n'en crée pas.</li>
    <li><strong>Valider et envoyer la lettre aux abonnés.</strong> Pupitre compose la lettre dans votre mise en page et suit son envoi ; la validation avant envoi et l'envoi lui-même se font dans l'outil d'envoi.</li>
    <li><strong>Programmer une publication dans Metricool depuis Pupitre.</strong> Pupitre lit Metricool (résultats, contrôle de la parution) ; il n'y écrit pas encore.</li>
    <li><strong>Envoyer la lettre depuis Pupitre.</strong> Les inscriptions venues du site sont dans Pupitre et dans la liste Mailjet ; la lettre composée ici s'envoie depuis Mailjet, à cette liste.</li>
    <li><strong>La mise en ligne du site.</strong> « Publier » écrit les fichiers du site. Sur le poste de travail, leur envoi vers le serveur reste manuel ; quand Pupitre tourne sur le serveur du site, le site est à jour aussitôt.</li>
    <li><strong>Le rangement des images déposées ailleurs que sur le serveur</strong> (un espace de stockage partagé, par exemple).</li>
  </ul>
  <?= $retour ?>
</section>

<?php /* ================================================================== 10. Sauvegardes, journal, retour en arrière */ ?>
<section class="aide-section" id="securite">
  <h2><?= $chapitre('securite') ?>Sauvegardes, journal, retour en arrière</h2>
  <p class="aide-chapo">Pupitre est fait pour que l'on puisse se tromper sans dégât : presque tout se défait.</p>
  <div class="carte aide-carte">
    <dl class="aide-ecrans">
      <div><dt>Revenir sur une publication</dt><dd>Chaque publication sauvegarde les fichiers qu'elle remplace. « Revenir à la publication précédente » (<?= $ecran('Publication', 'site') ?>, pilote) remet le site comme avant. Ce que vous avez saisi dans Pupitre reste.</dd></div>
      <div><dt>Retirer sans supprimer</dt><dd>Un concert, un album, un article se « dépublie » ; un bloc se « masque » ; un élément de bloc visuel se décoche. Rien n'est perdu, tout se remet d'un geste. Préférez toujours cela à « Supprimer ».</dd></div>
      <div><dt>Le journal</dt><dd><?= $ecran('Journal', 'journal') ?> garde chaque création, modification, suppression, changement de statut et validation, avec son auteur et sa date. Il se filtre par objet et par personne. Chaque fiche montre aussi le sien. Il n'est jamais retouché.</dd></div>
      <div><dt>Les médias</dt><dd>Un média employé quelque part ne se supprime pas : sa fiche dit où il sert (« Employé ici »).</dd></div>
      <div><dt>Les alertes</dt><dd>Une alerte reportée ou ignorée se rouvre depuis <?= $ecran('Notifications', 'notifications') ?>.</dd></div>
      <div><dt>La base de données</dt><dd><?= $ecran('Base de données', 'base') ?> (pilote) : « Sauvegarder la base maintenant ». Une sauvegarde est faite d'office avant chaque mise à niveau. Restaurer une sauvegarde remplace toute la base : c'est une opération technique, hors des écrans.</dd></div>
      <div><dt>Quand Pupitre demande une mise à niveau</dt><dd>Après une évolution, Pupitre n'ouvre plus que l'écran « Base de données » : le pilote clique « Sauvegarder, puis mettre la base à niveau », et tout rouvre.</dd></div>
    </dl>
  </div>
  <?= $retour ?>
</section>

<?php /* ================================================================== 11. Lexique */ ?>
<section class="aide-section" id="lexique">
  <h2><?= $chapitre('lexique') ?>Lexique</h2>
  <dl class="aide-lexique">
    <div><dt>Action</dt><dd>Une publication sur un réseau, ou une lettre. Elle a un statut, une date prévue, et les concerts qu'elle concerne.</dd></div>
    <div><dt>À la une</dt><dd>Mise en avant d'un concert (sur le site, et parmi les grandes dates de la lettre trimestrielle) ou d'un article de presse.</dd></div>
    <div><dt>Annoncée</dt><dd>Statut d'une date que l'organisateur a rendue publique. Elle paraîtra sur le site à la prochaine publication.</dd></div>
    <div><dt>Aperçu</dt><dd>Une copie figée du site tel qu'il serait publié, à une adresse temporaire, pour le montrer ou le faire valider.</dd></div>
    <div><dt>À préparer, programmée, publiée</dt><dd>Les trois statuts d'une action. Pour une lettre, le dernier se dit « envoyée ».</dd></div>
    <div><dt>Bloc</dt><dd>Une section de la page d'accueil du site. Il s'affiche ou se masque.</dd></div>
    <div><dt>Date masquée</dt><dd>Une date d'un concert que le site ne montre pas, quel que soit le statut du concert. Elle se masque et s'affiche sur la fiche du concert.</dd></div>
    <div><dt>Contact communication</dt><dd>La personne qui, chez l'organisateur d'un concert, partagera photos et vidéos. Elle reçoit l'adresse de la zone de dépôt.</dd></div>
    <div><dt>Contrôle de la parution</dt><dd>La vérification automatique, dans Metricool, qu'une publication programmée a bien paru sur son réseau. Verdict : en attente, retrouvée ou KO.</dd></div>
    <div><dt>Dépublier</dt><dd>Retirer du site sans supprimer. Le contraire de « publier » un concert, un album ou un article.</dd></div>
    <div><dt>Écart</dt><dd>Une différence entre ce que dit Pupitre et ce que montre le site. Publier efface les écarts.</dd></div>
    <div><dt>Embargo</dt><dd>Un concert retenu jusqu'à une date programmée, ou jusqu'à un geste. « Sous embargo », il ne sort pas sur le site ; à l'échéance, Pupitre le publie de lui-même.</dd></div>
    <div><dt>Lien source</dt><dd>La page de l'organisateur qui annonce la date. Sans lui, Pupitre reprend la page de l'organisateur du concert.</dd></div>
    <div><dt>Maison</dt><dd>Un cadre d'activité de l'artiste (un ensemble, un festival, « chef invité »). Elle classe les concerts de l'agenda.</dd></div>
    <div><dt>Modèle de lettre</dt><dd>La mise en page HTML d'une lettre, que vous chargez, avec ses zones actives où Pupitre range le contenu qui change.</dd></div>
    <div><dt>Modèle de publication</dt><dd>Ce qui dit à Pupitre comment préparer un type de publication : la consigne donnée à l'IA, un texte-type, et le visuel à générer sur votre image de fond. Annonce de concert, Les concerts du mois, Retour sur un concert.</dd></div>
    <div><dt>Procès-verbal</dt><dd>La trace d'une validation d'aperçu : qui a validé ou demandé des corrections, quand, sur quoi.</dd></div>
    <div><dt>Proposition</dt><dd>Ce que l'IA soumet : un texte, une traduction, un compte, un cadrage, une information trouvée sur le web. Elle attend d'être reprise ou écartée.</dd></div>
    <div><dt>Publier</dt><dd>Deux sens. « Publier » le site : écrire sur le site tout ce qui a changé dans Pupitre (pilote). « Publier » un concert, un album, un article : l'autoriser à paraître à la prochaine publication du site.</dd></div>
    <div><dt>Règle de préparation</dt><dd>Ce que Pupitre crée de lui-même à date fixe : la lettre du mois, l'annonce de chaque concert.</dd></div>
    <div><dt>Représentation</dt><dd>Une date d'un concert. Un concert en a une ou plusieurs ; chacune a son statut.</dd></div>
    <div><dt>Signalement</dt><dd>Un article, une page ou une publication repérés par la veille.</dd></div>
    <div><dt>Source suivie</dt><dd>Ce que la veille relève à la fréquence choisie : un flux RSS ou Atom, une page à surveiller (ses nouveaux liens), ou l'adresse annoncée d'un article à paraître.</dd></div>
    <div><dt>Zone active</dt><dd>Dans la mise en page d'une lettre, l'endroit marqué où Pupitre range un contenu qui change (<code>{{zone:concerts}}</code>…). Une zone que Pupitre ne connaît pas est une zone libre : un texte que l'on saisit.</dd></div>
    <div><dt>Zone de dépôt</dt><dd>La page, propre à un concert, où son contact communication dépose photos et vidéos, sans compte.</dd></div>
  </dl>
  <?= $retour ?>
</section>

</div>
</div>
