<?php
/**
 * Réglages (pilote) : nom et sous-titre, fuseau, saison, racine du site, maisons. Les langues ont
 * leurs écrans (Langues, Traductions), la couleur de fond aussi (Apparence).
 * Rien de propre à l'artiste n'est écrit dans le code : tout est ici.
 */

defined('PUPITRE') or exit;

$titre = 'Réglages';
$maisons_liste = [
    'table' => 'maisons', 'ajout' => 'Ajouter une maison',
    'retenir' => fn(array $l) => bd_valeur('SELECT COUNT(*) FROM concerts WHERE maison_id = ?', [$l['id']])
        ? 'La maison « ' . $l['nom_en'] . ' » est employée par des concerts : elle ne peut pas être retirée.' : '',
    'champs' => [
        ['cle', 'ligne', 'Clé', 'requis' => true, 'max' => 40, 'aide' => 'Identifiant court, sans espace : il figure dans les fichiers du site.'],
        ['nom', 'bi', 'Nom', 'requis' => true],
    ],
];
$erreurs = [];

if (est_post() && recu('action') === 'reglages') {
    $nouveaux = [
        'artiste_nom' => recu('artiste_nom'),
        'sous_titre' => recu('sous_titre'),
        'fuseau' => recu('fuseau'),
        'site_racine' => recu('site_racine'),
        'site_adresse' => recu('site_adresse'),
        'saison_debut' => recu('saison_debut'),
        'saison_fin' => recu('saison_fin'),
        'citations_duree' => recu('citations_duree') === '' ? '7' : recu('citations_duree'),
    ];
    if ($nouveaux['artiste_nom'] === '') $erreurs[] = 'Le nom de l\'artiste est obligatoire.';
    if (!in_array($nouveaux['fuseau'], timezone_identifiers_list(), true)) $erreurs[] = 'Fuseau inconnu.';
    if (!adresse_valide($nouveaux['site_adresse'])) $erreurs[] = 'L\'adresse du site doit être complète (https://…).';
    foreach (['saison_debut', 'saison_fin'] as $k) {
        if ($nouveaux[$k] !== '' && !date_valide($nouveaux[$k])) $erreurs[] = 'Les dates de la saison s\'écrivent AAAA-MM-JJ.';
    }
    if (($nouveaux['saison_debut'] === '') !== ($nouveaux['saison_fin'] === '')) $erreurs[] = 'Donnez les deux dates de la saison, ou aucune.';
    if (!ctype_digit($nouveaux['citations_duree']) || (int) $nouveaux['citations_duree'] < 3 || (int) $nouveaux['citations_duree'] > 30) $erreurs[] = 'La durée d\'une citation se donne en secondes, de 3 à 30.';
    $racine = $nouveaux['site_racine'] ?: '..';
    $chemin = realpath(($racine[0] === '/') ? $racine : RACINE . '/' . $racine);
    if (!$chemin || !is_dir($chemin . '/data')) $erreurs[] = 'La racine du site est introuvable : on y attend un dossier data/.';
    if (!$erreurs) {
        $avant = array_intersect_key(reglages_tous(), $nouveaux);
        foreach ($nouveaux as $k => $v) reglage_ecrire($k, $v);
        journaliser('modification', 'reglages', null, 'Réglages', $avant, $nouveaux);
        message('ok', 'Réglages enregistrés.');
        rediriger(url('reglages'));
    }
}
if (est_post() && recu('action') === 'referencement') {
    // ce que Pupitre écrit pour les moteurs (inclus/site/referencement.php) : pages détaillées, IndexNow, identité de l'artiste
    $cles = ['pages_detaillees', 'indexnow', 'identite_wikidata', 'identite_liens', 'mesure_id', 'mesure_metricool'];
    $avant = array_combine($cles, array_map('reglage', $cles));
    $apres = ['pages_detaillees' => recu('pages_detaillees') === '1' ? '1' : '0', 'indexnow' => recu('indexnow') === '1' ? '1' : '0',
        'identite_wikidata' => trim(recu('identite_wikidata')), 'identite_liens' => trim(str_replace("\r", '', recu('identite_liens'))),
        'mesure_id' => strtoupper(trim(recu('mesure_id'))), 'mesure_metricool' => mesure_metricool_extraire(recu('mesure_metricool'))];
    if ($apres['identite_wikidata'] !== '' && !preg_match('/^Q\d+$/', $apres['identite_wikidata'])) $erreurs[] = 'L\'entrée Wikidata s\'écrit Q suivi de chiffres (Q24936302).';
    if ($apres['mesure_id'] !== '' && !mesure_id_valide($apres['mesure_id'])) $erreurs[] = 'La balise de mesure s\'écrit GTM- suivi de lettres et de chiffres (un conteneur Google Tag Manager), ou G- suivi de lettres et de chiffres (une propriété Google Analytics 4).';
    if (trim(recu('mesure_metricool')) !== '' && $apres['mesure_metricool'] === '') $erreurs[] = 'Le code de suivi Metricool est illisible : collez le code que Metricool donne à installer (Connexions › Site web : le script, ou l\'image « c3po.jpg »), ou le seul « hash » qu\'il contient (des lettres et des chiffres).';
    foreach (array_filter(array_map('trim', explode("\n", $apres['identite_liens']))) as $u) {
        if (!adresse_valide($u)) $erreurs[] = 'Adresse illisible parmi les pages de référence : ' . $u;
    }
    if (!$erreurs) {
        foreach ($apres as $k => $v) reglage_ecrire($k, $v);
        if ($apres['indexnow'] === '1') indexnow_cle();          // la clé est tirée dès l'ouverture : la publication la pose à la racine du site
        journaliser('modification', 'reglages', null, 'Réglages : référencement', $avant, $apres);
        message('ok', 'Réglages du référencement enregistrés.' . ($apres['pages_detaillees'] !== $avant['pages_detaillees'] || $apres['indexnow'] !== $avant['indexnow'] || $apres['mesure_id'] !== $avant['mesure_id'] || $apres['mesure_metricool'] !== $avant['mesure_metricool'] ? ' Publiez le site pour qu\'ils prennent effet.' : ''));
        rediriger(url('reglages') . '#referencement');
    }
}
if (est_post() && recu('action') === 'metricool') {
    // les deux marques (vrais comptes, comptes de test) et le mode actif
    $avant = ['reelle' => reglage('metricool_marque_reelle'), 'test' => reglage('metricool_marque_test'), 'mode' => metricool_mode(), 'ecriture' => metricool_ecriture()];
    $noms = [];
    foreach (is_array($_POST['noms'] ?? null) ? $_POST['noms'] : [] as $id => $nom) $noms[preg_replace('/\D/', '', (string) $id)] = mb_substr((string) $nom, 0, 120);
    $apres = ['reelle' => preg_replace('/\D/', '', recu('marque_reelle')), 'test' => preg_replace('/\D/', '', recu('marque_test')), 'mode' => recu('mode') === 'test' ? 'test' : 'reel', 'ecriture' => isset(METRICOOL_ECRITURES[recu('ecriture')]) ? recu('ecriture') : ''];
    if ($apres['mode'] === 'test' && $apres['test'] === '') $erreurs[] = 'Pour passer en mode test, choisissez d\'abord la marque des comptes de test.';
    if ($apres['reelle'] !== '' && $apres['reelle'] === $apres['test']) $erreurs[] = 'La marque de test doit être une autre marque que celle des vrais comptes.';
    if (!$erreurs) {
        reglage_ecrire('metricool_marque_reelle', $apres['reelle']);
        reglage_ecrire('metricool_marque_reelle_nom', $noms[$apres['reelle']] ?? (recu('marque_reelle') === $avant['reelle'] ? reglage('metricool_marque_reelle_nom') : ''));
        reglage_ecrire('metricool_marque_test', $apres['test']);
        reglage_ecrire('metricool_marque_test_nom', $noms[$apres['test']] ?? (recu('marque_test') === $avant['test'] ? reglage('metricool_marque_test_nom') : ''));
        reglage_ecrire('metricool_mode', $apres['mode']);
        reglage_ecrire('metricool_ecriture', $apres['ecriture']);
        journaliser('modification', 'reglages', null, 'Réglages : Metricool', $avant, $apres);
        message('ok', $apres['mode'] !== $avant['mode']
            ? ($apres['mode'] === 'test' ? 'Mode test : Pupitre lit désormais les comptes de test, pas ceux de l\'artiste.' : 'Retour aux vrais comptes de l\'artiste.')
            : 'Réglages de Metricool enregistrés.');
        rediriger(url('reglages') . '#metricool');
    }
}
if (est_post() && recu('action') === 'mailjet_lettre') {
    // le mode des mails (réel, test) ; l'envoi d'une lettre par Mailjet : arrêté, vers la liste de test, ou aussi vers les abonnés ; la liste de test
    $avant = ['mode' => mails_mode(), 'envoi' => mailjet_envoi(), 'liste_test' => reglage('mailjet_liste_test')];
    $apres = ['mode' => recu('mails_mode') === 'test' ? 'test' : 'reel', 'envoi' => isset(MAILJET_ENVOIS[recu('mailjet_envoi')]) ? recu('mailjet_envoi') : '', 'liste_test' => preg_replace('/\D/', '', recu('mailjet_liste_test'))];
    if ($apres['mode'] === 'test' && $apres['liste_test'] === '') $erreurs[] = 'Pour passer en mode test, choisissez d\'abord la liste de test.';
    $liste_abonnes = preg_replace('/\D/', '', (string) env('MAILJET_LISTE_ID'));
    if ($apres['envoi'] !== '' && $apres['liste_test'] === '') $erreurs[] = 'Pour ouvrir l\'envoi, choisissez d\'abord la liste de test.';
    if ($apres['liste_test'] !== '' && $apres['liste_test'] === $liste_abonnes) $erreurs[] = 'La liste de test doit être une autre liste que celle des abonnés.';
    if ($apres['envoi'] === 'reel' && $liste_abonnes === '') $erreurs[] = 'La liste des abonnés n\'est pas réglée (MAILJET_LISTE_ID dans pupitre/.env) : l\'envoi aux abonnés ne peut pas être ouvert.';
    if (!$erreurs) {
        reglage_ecrire('mails_mode', $apres['mode']);
        reglage_ecrire('mailjet_envoi', $apres['envoi']);
        reglage_ecrire('mailjet_liste_test', $apres['liste_test']);
        $nom_liste = (string) (is_array($_POST['noms_listes'] ?? null) ? ($_POST['noms_listes'][$apres['liste_test']] ?? '') : '');
        reglage_ecrire('mailjet_liste_test_nom', mb_substr($nom_liste !== '' ? $nom_liste : ($apres['liste_test'] === $avant['liste_test'] ? reglage('mailjet_liste_test_nom') : ''), 0, 120));
        journaliser('modification', 'reglages', null, 'Réglages : mails (mode, envoi de la lettre par Mailjet)', $avant, $apres);
        $dit_envoi = $apres['envoi'] === '' ? 'Envoi de la lettre par Mailjet arrêté : elle se télécharge, comme avant.' : ($apres['envoi'] === 'test' ? 'Envoi de la lettre ouvert vers la liste de test seulement.' : ($apres['mode'] === 'test' ? 'Envoi de la lettre ouvert ; en mode test, elle ne part qu\'à la liste de test.' : 'Envoi de la lettre ouvert, y compris vers la liste des abonnés.'));
        message('ok', ($apres['mode'] !== $avant['mode']
            ? ($apres['mode'] === 'test' ? 'Mails en mode test : l\'objet de chaque mail porte « [test] », la lettre ne part qu\'à la liste de test, les inscriptions du site y entrent. ' : 'Mails revenus au mode réel : plus de « [test] », les inscriptions du site entrent dans la liste des abonnés. ')
            : '') . $dit_envoi);
        rediriger(url('reglages') . '#mailjet-lettre');
    }
}
if (est_post() && recu('action') === 'maisons') {
    $recues = is_array($_POST['lignes'] ?? null) ? $_POST['lignes'] : [];
    foreach ($recues as &$l) if (is_array($l)) $l['cle'] = slug((string) ($l['cle'] ?? ''), 40);
    unset($l);
    $erreurs = liste_enregistrer('Maisons', $maisons_liste, $recues);
    if (!$erreurs) {
        message('ok', 'Maisons enregistrées.');
        rediriger(url('reglages'));
    }
}

$r = reglages_tous();
[$saison_debut, $saison_fin] = saison();
$analyse = analyse_possible();
?>
<div class="titre"><h1>Réglages</h1></div>
<?php if ($erreurs): ?><ul class="erreurs"><?php foreach ($erreurs as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul><?php endif; ?>

<div class="deux">
  <div>
    <form method="post" class="carte">
      <?= champ_csrf() ?><input type="hidden" name="action" value="reglages">
      <h2>L'artiste et son site</h2>
      <div class="colonnes">
        <?= champ('artiste_nom', 'Nom de l\'artiste', recu('artiste_nom') ?: $r['artiste_nom'], ['requis' => true]) ?>
        <?= champ('sous_titre', 'Sous-titre de Pupitre', est_post() ? recu('sous_titre') : $r['sous_titre'], ['aide' => 'Affiché sous « Pupitre ». Vide : le nom de l\'artiste.']) ?>
      </div>
      <div class="colonnes">
        <?= champ_choix('fuseau', 'Fuseau de l\'artiste', array_combine(timezone_identifiers_list(), timezone_identifiers_list()), recu('fuseau') ?: $r['fuseau'], ['aide' => 'Sert à l\'heure de l\'artiste du tableau de bord et à dater le journal.']) ?>
      </div>
      <div class="colonnes">
        <?= champ('saison_debut', 'Saison en cours : début', est_post() ? recu('saison_debut') : $r['saison_debut'], ['type' => 'date', 'aide' => 'Vide : du ' . date_fr($saison_debut) . ' au ' . date_fr($saison_fin) . '.']) ?>
        <?= champ('saison_fin', 'Saison en cours : fin', est_post() ? recu('saison_fin') : $r['saison_fin'], ['type' => 'date', 'aide' => 'Une date hors saison est signalée à l\'import.']) ?>
      </div>
      <?= champ('site_racine', 'Racine du site à alimenter', recu('site_racine') ?: $r['site_racine'], ['aide' => 'Dossier du site, relatif à pupitre/ ou absolu. Aujourd\'hui : ' . (site_racine() ?: 'introuvable')]) ?>
      <?= champ('site_adresse', 'Adresse du site', est_post() ? recu('site_adresse') : $r['site_adresse'], ['type' => 'url', 'indication' => 'https://…', 'aide' => 'Pour les liens « voir sur le site ». Vide : ' . site_adresse()]) ?>
      <?= champ('citations_duree', 'Citations de l\'ouverture du site : durée d\'affichage (secondes)', est_post() ? recu('citations_duree') : (string) citations_duree(), ['type' => 'number', 'max' => 2, 'classe' => 'champ--court', 'aide' => 'L\'ouverture fait tourner la phrase de l\'artiste (Site internet › Blocs › Ouverture, où une case la montre ou la masque), si elle existe et si elle est montrée, puis la citation principale de chaque article de presse publié « à la une ». De 3 à 30 secondes ; 5 à 10 conviennent. Le site suit à la prochaine publication.']) ?>
      <div class="actions"><button type="submit" class="bouton bouton--plein">Enregistrer</button></div>
    </form>

    <form method="post" class="carte" id="referencement">
      <?= champ_csrf() ?><input type="hidden" name="action" value="referencement">
      <h2>Référencement</h2>
      <p class="aide">À chaque publication, Pupitre écrit déjà pour les moteurs de recherche la description et l'adresse officielle de chaque page, ses balises de partage, les listes complètes des concerts et des articles et le plan du site (sitemap.xml). Ici, ce qui s'ouvre ou se règle en plus.</p>
      <?php $ref = est_post() && recu('action') === 'referencement'; $pd = $ref ? recu('pages_detaillees') === '1' : fiches_actives(); $in = $ref ? recu('indexnow') === '1' : indexnow_actif(); ?>
      <div class="champ">
        <div class="champ--case"><input type="checkbox" id="pages-detaillees" name="pages_detaillees" value="1"<?= $pd ? ' checked' : '' ?>><label for="pages-detaillees">Pages détaillées des concerts et des disques</label></div>
        <p class="aide">Une page par concert publié (concerts/….html) et par disque (albums/….html), en anglais et en français, listée dans le plan du site. Sur le site, la fiche dépliée d'un concert ou d'un disque y mène par un lien discret ; le clic sur un concert déplie toujours sa fiche sur place. Décochée : la publication suivante retire ces liens, les pages déjà écrites disent qu'elles ne sont plus présentées et sortent du plan.</p>
      </div>
      <div class="champ">
        <div class="champ--case"><input type="checkbox" id="indexnow" name="indexnow" value="1"<?= $in ? ' checked' : '' ?>><label for="indexnow">Prévenir IndexNow à chaque publication</label></div>
        <p class="aide">IndexNow prévient Bing (et, par son index, ChatGPT et Copilot) des pages qui changent, en quelques minutes au lieu de jours. Pupitre publie sa clé à la racine du site<?= preg_match('/^[0-9a-f]{32}$/', reglage('indexnow_cle')) ? ' (' . e(reglage('indexnow_cle')) . '.txt)' : '' ?> et signale les pages dont le contenu change. Rien ne part depuis un poste de développement.</p>
      </div>
      <?= champ('identite_wikidata', 'Entrée Wikidata de l\'artiste', $ref ? recu('identite_wikidata') : $r['identite_wikidata'], ['indication' => 'Q…', 'classe' => 'champ--court', 'aide' => 'Citée dans les données structurées de l\'accueil : elle relie le site à l\'artiste tel que les moteurs le connaissent déjà.']) ?>
      <?= champ_texte('identite_liens', 'Autres pages de référence de l\'artiste', $ref ? recu('identite_liens') : $r['identite_liens'], ['lignes' => 4, 'aide' => 'Une adresse par ligne (Wikipédia, agence, MusicBrainz, Discogs…). Les comptes sociaux du site y sont déjà. Toutes paraissent dans les données structurées de l\'accueil.']) ?>
      <?php $hote_mesure = mesure_hote(referencement_base(site_racine())); // l'hôte que la publication garde : celui de l'adresse publique du site (robots.txt, adresses canoniques) ?>
      <?= champ('mesure_id', 'Mesure d\'audience : balise Google du site public', $ref ? recu('mesure_id') : $r['mesure_id'], ['indication' => 'GTM-… ou G-…', 'classe' => 'champ--court',
          'aide' => 'L\'identifiant du conteneur Google Tag Manager (GTM-…) ou de la propriété Google Analytics 4 (G-…) que Google donne à installer. À la publication, Pupitre écrit la balise dans l\'en-tête de chaque page du site ; elle ne se charge que sur ' . ($hote_mesure !== '' ? e($hote_mesure) : 'l\'adresse du site (réglage « Adresse du site », à renseigner)') . ', jamais depuis l\'adresse technique du serveur ni dans Pupitre, et seulement pour les visiteurs qui l\'acceptent : Google Analytics dépose des cookies, un petit bandeau en bas à droite du site leur pose la question. Ses chiffres se lisent dans Google Analytics. Vide : pas de Google Analytics, pas de bandeau.']) ?>
      <?php $mc = $ref ? recu('mesure_metricool') : $r['mesure_metricool']; ?>
      <?= champ_texte('mesure_metricool', 'Mesure d\'audience sans cookie : code de suivi Metricool', $mc, ['lignes' => 2,
          'aide' => 'Dans Metricool, Connexions › Site web : collez ici le code de suivi entier (le script, ou l\'image « c3po.jpg »), ou le seul « hash » qu\'il contient ; Pupitre n\'en garde que le hash et écrit toujours le script, plus complet (pages vues, provenances)' . (mesure_metricool() !== '' ? ' (aujourd\'hui ' . e(mesure_metricool()) . ')' : '') . '. À la publication, il l\'écrit dans l\'en-tête de chaque page ; le traceur ne se charge que sur ' . ($hote_mesure !== '' ? e($hote_mesure) : 'l\'adresse du site') . '. Il ne dépose aucun cookie et n\'écrit rien dans le navigateur des visiteurs : il se charge sans bandeau. Ses chiffres paraissent dans Site internet › Statistiques du site. Vide : rien.']) ?>
      <p class="aide">L'image de partage (réseaux sociaux, messageries) est le fichier <code><?= e(PARTAGE_IMAGE) ?></code> du site<?= is_file(site_racine() . '/' . PARTAGE_IMAGE) ? '' : ' — absent aujourd\'hui : les partages n\'ont pas d\'image' ?>. La description de chaque page se saisit dans Site internet › Blocs › « Titre du site, description et menu ».</p>
      <div class="actions"><button type="submit" class="bouton bouton--plein">Enregistrer</button></div>
    </form>

    <form method="post" class="carte">
      <?= champ_csrf() ?><input type="hidden" name="action" value="maisons">
      <h2>Maisons</h2>
      <p class="intro">Les maisons de l'artiste (ensembles, festivals, « chef invité ») : elles classent les concerts de l'agenda.</p>
      <?= liste_formulaire($maisons_liste, ($erreurs && recu('action') === 'maisons') ? array_values(array_filter($_POST['lignes'] ?? [], 'is_array')) : bd_lignes('SELECT * FROM maisons ORDER BY ordre, id'), 'lignes', $erreurs && recu('action') === 'maisons') ?>
      <div class="actions"><button type="submit" class="bouton bouton--plein">Enregistrer les maisons</button></div>
    </form>
  </div>

  <div>
    <div class="carte">
      <h2>Réseaux de l'artiste</h2>
      <ul class="items">
        <?php foreach (bd_lignes('SELECT * FROM reseaux ORDER BY ordre, id') as $x): ?>
          <li><span class="item__titre"><?= e($x['nom']) ?></span><span class="discret"><?= $x['url'] !== '' ? e($x['url']) : 'adresse à fournir' ?></span></li>
        <?php endforeach; ?>
      </ul>
      <p class="actions"><a class="bouton bouton--petit" href="<?= e(url('contenu', ['type' => 'contacts'])) ?>">Modifier les réseaux</a></p>
    </div>
    <?php
      $mc_mode = metricool_mode();
      [$mc_marques, $mc_erreur] = metricool_configure() ? metricool_marques() : [[], ''];
      $mc_choix = [];
      foreach ($mc_marques as $m) $mc_choix[$m['id']] = $m['nom'] . ($m['reseaux'] ? ' · ' . implode(', ', array_map(fn($x) => RESEAUX_SOCIAUX[$x] ?? $x, $m['reseaux'])) : ' · aucun réseau connecté');
      // une marque déjà réglée reste proposée même si la liste n'a pas pu être lue
      foreach (['reelle', 'test'] as $k) { $id = reglage('metricool_marque_' . $k); if ($id !== '' && !isset($mc_choix[$id])) $mc_choix[$id] = (reglage('metricool_marque_' . $k . '_nom') ?: 'Marque') . ' · n° ' . $id; }
    ?>
    <?php /* la lettre : envoi par Mailjet (inclus/mailjet_campagne.php) */
      $mj_pret = env('MAILJET_CLE') !== '' && env('MAILJET_SECRET') !== '';
      [$mj_listes, $mj_erreur] = $mj_pret ? mailjet_listes() : [[], ''];
      $mj_test = reglage('mailjet_liste_test');
      $mj_abonnes = preg_replace('/\D/', '', (string) env('MAILJET_LISTE_ID'));
      $mj_choix = [];
      foreach ($mj_listes as $x) if ($x['id'] !== $mj_abonnes) $mj_choix[$x['id']] = $x['nom'] . ' · ' . pluriel($x['abonnes'], 'contact', 'contacts');
      if ($mj_test !== '' && !isset($mj_choix[$mj_test])) $mj_choix[$mj_test] = (reglage('mailjet_liste_test_nom') ?: 'Liste') . ' (n° ' . $mj_test . ')';
      $mj_nom_abonnes = ''; foreach ($mj_listes as $x) if ($x['id'] === $mj_abonnes) $mj_nom_abonnes = $x['nom'] . ' · ' . pluriel($x['abonnes'], 'contact', 'contacts');
    ?>
    <form method="post" class="carte" id="mailjet-lettre">
      <?= champ_csrf() ?><input type="hidden" name="action" value="mailjet_lettre">
      <?php $mj_mode = est_post() && recu('action') === 'mailjet_lettre' ? (recu('mails_mode') === 'test' ? 'test' : 'reel') : mails_mode(); ?>
      <div class="carte__tete"><h2>Mails et lettre : Mailjet</h2><?= mails_mode() === 'test' ? '<span class="puce puce--alerte">mode test</span>' : '<span class="puce puce--ok">mode réel</span>' ?></div>
      <?php if (!$mj_pret): ?>
        <p class="message message--alerte">Mailjet n'est pas relié : renseignez <code>MAILJET_CLE</code>, <code>MAILJET_SECRET</code> et <code>MAIL_EXPEDITEUR</code> dans <code>pupitre/.env</code>.</p>
      <?php elseif ($mj_erreur !== ''): ?><p class="message message--alerte"><?= e($mj_erreur) ?></p><?php endif; ?>
      <p class="aide aide--haut">Deux listes de contacts dans Mailjet : celle des abonnés, et une liste de test qui ne contient que des adresses de l'équipe. Le mode dit laquelle sert.</p>
      <?php if ($mj_choix): ?>
        <?= champ_choix('mailjet_liste_test', 'Liste de test', $mj_choix, est_post() && recu('action') === 'mailjet_lettre' ? recu('mailjet_liste_test') : $mj_test, ['vide' => '— aucune —', 'aide' => 'Une liste de Mailjet qui ne contient que des adresses de l\'équipe.']) ?>
        <?php foreach ($mj_listes as $x): ?><input type="hidden" name="noms_listes[<?= e($x['id']) ?>]" value="<?= e($x['nom']) ?>"><?php endforeach; ?>
      <?php else: ?>
        <?= champ('mailjet_liste_test', 'Liste de test (son numéro dans Mailjet)', est_post() && recu('action') === 'mailjet_lettre' ? recu('mailjet_liste_test') : $mj_test, ['max' => 12, 'classe' => 'champ--court', 'aide' => 'Mailjet › Contacts › la liste › son identifiant.']) ?>
      <?php endif; ?>
      <p class="aide">Liste des abonnés (<code>MAILJET_LISTE_ID</code> dans <code>pupitre/.env</code>) : <?= $mj_abonnes === '' ? 'non réglée' : e(($mj_nom_abonnes !== '' ? $mj_nom_abonnes . ' · ' : '') . 'n° ' . $mj_abonnes) ?>.</p>
      <fieldset class="champ"><legend>Mode actif</legend>
        <div class="champ--case"><input type="radio" id="mj-mode-reel" name="mails_mode" value="reel"<?= $mj_mode === 'reel' ? ' checked' : '' ?>><label for="mj-mode-reel">Réel : les mails partent tels quels, les inscriptions du site entrent dans la liste des abonnés</label></div>
        <div class="champ--case"><input type="radio" id="mj-mode-test" name="mails_mode" value="test"<?= $mj_mode === 'test' ? ' checked' : '' ?>><label for="mj-mode-test">Test : l'objet de chaque mail porte « [test] », la lettre ne part qu'à la liste de test, les inscriptions du site entrent dans la liste de test</label></div>
      </fieldset>
      <?= champ_choix('mailjet_envoi', 'Envoi de la lettre depuis Pupitre', MAILJET_ENVOIS, est_post() && recu('action') === 'mailjet_lettre' ? recu('mailjet_envoi') : mailjet_envoi(), ['aide' => 'Arrêté, la lettre se compose dans Pupitre, se télécharge et s\'envoie depuis Mailjet. Ouvert, elle part de sa fiche : un essai, puis la programmation ou l\'envoi, toujours sur un bouton, jamais tout seul. Une lettre envoyée à la liste de test porte « [test] » dans son objet.']) ?>
      <p class="aide">Basculer ne déplace aucune adresse. En mode test, les mails de Pupitre (lien de connexion, aperçu à valider, point de l'équipe…) arrivent toujours à leurs destinataires : seul leur objet change.</p>
      <div class="actions"><button type="submit" class="bouton bouton--plein">Enregistrer</button></div>
    </form>
    <form method="post" class="carte" id="metricool">
      <?= champ_csrf() ?><input type="hidden" name="action" value="metricool">
      <div class="carte__tete"><h2>Réseaux sociaux : Metricool</h2><?= $mc_mode === 'test' ? '<span class="puce puce--alerte">mode test</span>' : '<span class="puce puce--ok">vrais comptes</span>' ?></div>
      <?php if (!metricool_configure()): ?>
        <p class="message message--alerte">Metricool n'est pas relié : renseignez <code>METRICOOL_JETON</code> et <code>METRICOOL_UTILISATEUR</code> dans <code>pupitre/.env</code> (Metricool › Paramètres du compte › API). Les marques se choisiront ensuite dans une liste ; d'ici là, leur numéro peut être saisi.</p>
      <?php elseif ($mc_erreur !== ''): ?>
        <p class="message message--erreur" role="alert"><?= e($mc_erreur) ?></p>
      <?php endif; ?>
      <?php foreach ($mc_marques as $m): ?><input type="hidden" name="noms[<?= e($m['id']) ?>]" value="<?= e($m['nom']) ?>"><?php endforeach; ?>
      <?php if ($mc_choix): ?>
        <?= champ_choix('marque_reelle', 'Marque des vrais comptes de l\'artiste', $mc_choix, reglage('metricool_marque_reelle'), ['vide' => '— choisir —']) ?>
        <?= champ_choix('marque_test', 'Marque des comptes de test', $mc_choix, reglage('metricool_marque_test'), ['vide' => '— aucune —', 'aide' => 'Une marque dont les comptes ne servent qu\'aux essais : rien de ce qui s\'y fait ne touche l\'artiste.']) ?>
      <?php else: ?>
        <div class="colonnes">
          <?= champ('marque_reelle', 'Marque des vrais comptes (numéro)', reglage('metricool_marque_reelle'), ['max' => 20, 'indication' => '1234567']) ?>
          <?= champ('marque_test', 'Marque des comptes de test (numéro)', reglage('metricool_marque_test'), ['max' => 20]) ?>
        </div>
      <?php endif; ?>
      <fieldset class="champ"><legend>Mode actif</legend>
        <div class="champ--case"><input type="radio" id="mc-reel" name="mode" value="reel"<?= $mc_mode === 'reel' ? ' checked' : '' ?>><label for="mc-reel">Vrais comptes : Pupitre lit les comptes de l'artiste (et y programme, si l'écriture est ouverte vers eux)</label></div>
        <div class="champ--case"><input type="radio" id="mc-test" name="mode" value="test"<?= $mc_mode === 'test' ? ' checked' : '' ?>><label for="mc-test">Comptes de test : tout passe par la marque de test, le temps d'un essai ; « #test » est ajouté à la fin des publications envoyées</label></div>
      </fieldset>
      <?= champ_choix('ecriture', 'Écriture vers Metricool', METRICOOL_ECRITURES, metricool_ecriture(), ['aide' => 'Arrêtée, Pupitre ne fait que lire. Ouverte, la fiche d\'une action propose « Programmer dans Metricool » et « Envoyer en brouillon » (Instagram, Facebook, LinkedIn) : toujours un bouton, jamais un envoi automatique. Commencez par les comptes de test.']) ?>
      <p class="aide">Basculer ne supprime rien : les publications relevées restent rangées avec leur marque, et l'écran « Résultats des publications » ne montre que celles du mode actif. Un bandeau rappelle le mode test tant qu'il est actif.</p>
      <div class="actions"><button type="submit" class="bouton bouton--plein">Enregistrer</button>
        <?php if (peut('communication')): ?><a class="bouton" href="<?= e(url('resultats')) ?>"><?= icone('mesures') ?>Résultats des publications</a>
          <a class="bouton" href="<?= e(url('comptes_sociaux')) ?>"><?= icone('mesures') ?>Comptes sociaux</a><?php endif; ?></div>
    </form>
    <div class="carte">
      <h2>Ce poste</h2>
      <ul class="items">
        <li><span class="item__titre">IA</span><span><?= ia_configuree() ? '<span class="puce puce--ok">clé renseignée</span> modèle ' . e(ia_modele()) : '<span class="puce puce--alerte">clé absente</span> ANTHROPIC_API_KEY dans pupitre/.env' ?></span></li>
        <li><span class="item__titre">Boîte aux lettres</span><span><?= imap_configure() ? '<span class="puce puce--ok">reliée</span> ' . e(env('IMAP_UTILISATEUR')) : '<span class="puce puce--alerte">non reliée</span> IMAP_HOTE, IMAP_UTILISATEUR, IMAP_MOT_DE_PASSE dans pupitre/.env : les retours de mail ne sont pas suivis' ?></span></li>
        <li><span class="item__titre">Metricool</span><span><?= metricool_configure() ? '<span class="puce puce--ok">jeton renseigné</span>' : '<span class="puce puce--alerte">non relié</span> METRICOOL_JETON et METRICOOL_UTILISATEUR dans pupitre/.env' ?></span></li>
        <li><span class="item__titre">Statistiques du site</span><span><?php $fq = frequentation_manque(); ?><?= $fq === '' && mesure_metricool() !== '' ? '<span class="puce puce--ok">lues dans Metricool</span>' : '<span class="puce puce--alerte">' . ($fq !== '' ? 'non lues' : 'code de suivi absent') . '</span> ' . e($fq !== '' ? $fq : 'Le code de suivi de Metricool n\'est pas réglé (carte « Référencement »).') ?> Voir <a href="<?= e(url('statistiques')) ?>">Statistiques du site</a></span></li>
        <li><span class="item__titre">Mails</span><span><?= env('MAILJET_CLE') !== '' && env('MAILJET_SECRET') !== '' && env('MAIL_EXPEDITEUR') !== '' ? '<span class="puce puce--ok">Mailjet configuré</span>' : '<span class="puce puce--alerte">Mailjet non configuré</span> les messages sont écrits dans stockage/journaux/mails.log' ?></span></li>
        <li><span class="item__titre">Analyse des bandes-son</span><span><?= $analyse === '' ? '<span class="puce puce--ok">possible</span> ' . e(analyse_versions() ?: 'python3 et ffmpeg trouvés') : '<span class="puce puce--alerte">impossible ici</span> ' . e($analyse) ?></span></li>
        <li><span class="item__titre">Tâches de fond</span><span><?= php_cli() !== '' ? '<span class="puce puce--ok">lancement possible</span>' : '<span class="puce puce--alerte">PHP en ligne de commande introuvable</span> renseignez PHP_CLI' ?><br><span class="discret">Cron : toutes les cinq minutes, <code><?= e((php_cli() ?: 'php') . ' ' . RACINE . '/cron/taches.php') ?></code></span></span></li>
      </ul>
      <form method="post" action="<?= e(url('bord')) ?>" class="actions"><?= champ_csrf() ?><input type="hidden" name="action" value="lancer"><button type="submit" class="bouton bouton--petit">Lancer les tâches maintenant</button></form>
    </div>
  </div>
</div>
