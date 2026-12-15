<?php
/**
 * Une action de communication : une publication sur un réseau, ou une lettre. Son canal, son texte,
 * son statut, ses dates, les concerts qu'elle concerne.
 *
 *   ?id=nouvelle                  une nouvelle publication, sur un ou plusieurs réseaux à la fois (une action par réseau,
 *                                 reliées entre elles : communications_creer()) ;
 *   ?id=nouvelle&famille=lettre   une nouvelle lettre ;
 *   ?id=nouvelle&concert=12       prérattachée à un concert, avec le modèle qui convient à sa date (annonce, ou retour s'il est passé) ;
 *   ?id=nouvelle&modele=mois      avec un modèle de publication (&mois=2026-12 pour « Les concerts du mois »), ou &modele=libre : sans modèle.
 * Le visuel d'une publication se génère d'après son modèle (image de fond, disposition) ; une lettre se compose dans la mise en page d'un
 * modèle de lettre, dont les zones actives se remplissent (inclus/modeles.php, inclus/modeles_lettre.php).
 */

defined('PUPITRE') or exit;

$nouvelle = recu('id') === 'nouvelle';
$id = $nouvelle ? null : recu_entier('id');
$a = $id ? communication_lire($id) : null;
if (!$nouvelle && !$a) {
    http_response_code(404);
    $titre = 'Action introuvable';
    echo '<div class="vide"><h1>Action introuvable</h1><p><a class="bouton" href="' . e(url('editorial')) . '">Tableau de bord éditorial</a></p></div>';
    return;
}
$famille = $a ? canal_famille($a['canal']) : (recu('famille') === 'lettre' ? 'lettre' : 'social');
$GLOBALS['communication_famille'] = $famille;        // pour le menu et le fil d'Ariane
$lettre = $famille === 'lettre';
$ecran = $lettre ? 'newsletter' : 'social';
$erreurs = [];
$lot = ($a && !$lettre) ? communication_lot($a) : [];          // les réseaux de la même publication, celui-ci compris
$libres = ($a && !$lettre) ? communication_reseaux_libres($a) : [];
$modele_pub = ($a && !$lettre && !empty($a['modele_id'])) ? modele_lire((int) $a['modele_id']) : null;                   // le modèle de publication dont vient l'action
$modele_lettre = ($a && $lettre) ? modele_lettre_lire((int) ($a['modele_lettre_id'] ?? 0)) : null;                          // la mise en page de la lettre

if (est_post() && recu('action') === 'supprimer' && $a) {
    communication_supprimer($id);
    message('ok', $lettre ? 'Lettre supprimée.' : 'Publication supprimée.');
    rediriger(url($ecran));
}
if (est_post() && $a && $lettre && in_array(recu('action'), ['lettre_modele', 'lettre_zones'], true)) {
    if (recu('action') === 'lettre_modele') {
        $choisi = modele_lettre_lire(recu_entier('modele_lettre') ?? 0);
        if (!$choisi) message('erreur', 'Ce modèle n\'existe pas.');
        else {
            bd_modifier('communications', ['modele_lettre_id' => (int) $choisi['id']], ['id' => $id]);
            journaliser('modification', 'communication', $id, 'Newsletter · ' . communication_libelle($a) . ' : mise en page « ' . $choisi['nom'] . ' »', null, ['modele_lettre_id' => (int) $choisi['id']]);
            message('ok', 'Mise en page changée : « ' . $choisi['nom'] . ' ».');
        }
    } else {
        // ce qu'on garde de chaque liste (les éléments décochés sont écartés) et le texte des zones libres
        $zones = ['exclus' => [], 'libres' => []];
        foreach ((array) ($_POST['zone_vus'] ?? []) as $nom_zone => $vus) {
            if (!preg_match('/^[a-z_0-9]+$/', (string) $nom_zone)) continue;
            $gardes = array_map('strval', (array) ($_POST['zone_gardes'][$nom_zone] ?? []));
            $ecartes = array_values(array_diff(array_map('strval', (array) $vus), $gardes));
            if ($ecartes) $zones['exclus'][$nom_zone] = $ecartes;
        }
        foreach ((array) ($_POST['zone_libre'] ?? []) as $nom_zone => $texte_zone) {
            if (preg_match('/^[a-z_0-9]+$/', (string) $nom_zone) && trim((string) $texte_zone) !== '') $zones['libres'][$nom_zone] = mb_substr(str_replace("\r\n", "\n", (string) $texte_zone), 0, 20000);
        }
        bd_modifier('communications', ['zones' => json_encode($zones, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], ['id' => $id]);
        journaliser('modification', 'communication', $id, 'Newsletter · ' . communication_libelle($a) . ' : composition des zones', null, ['ecartes' => array_map('count', $zones['exclus']), 'zones_libres' => array_keys($zones['libres'])]);
        message('ok', 'Composition enregistrée.');
    }
    rediriger(url('communication', ['id' => $id]) . '#mise-en-page');
}
if (est_post() && $a && $lettre && in_array(recu('action'), ['mailjet_essai', 'mailjet_programmer', 'mailjet_envoyer', 'mailjet_annuler', 'mailjet_verifier'], true)) {
    // l'envoi de la lettre par Mailjet : toujours un geste, sur cette lettre seule (inclus/mailjet_campagne.php)
    if (recu('action') === 'mailjet_verifier') {
        $etat = lettre_envoi_verifier($id);
        message($etat === 'envoyee' ? 'ok' : 'alerte', $etat === 'envoyee' ? 'Mailjet confirme : la lettre est partie.' : 'Mailjet ne dit pas encore que la lettre est partie.');
    } else {
        $r = lettre_envoyer_mailjet($id, substr(recu('action'), 8), recu('liste') === 'reel' ? 'reel' : 'test', preg_split('/[\s,;]+/', recu('adresses')) ?: []);
        message($r['ok'] ? 'ok' : 'erreur', $r['message']);
    }
    rediriger(url('communication', ['id' => $id]) . '#mailjet');
}
if (est_post() && $a && !$lettre && in_array(recu('action'), ['metricool_programmer', 'metricool_brouillon', 'metricool_retirer'], true)) {
    // l'envoi à Metricool : toujours un geste, sur cette action seule (inclus/metricool_ecriture.php)
    $r = recu('action') === 'metricool_retirer' ? publication_retirer_metricool($id) : publication_envoyer_metricool($id, recu('action') === 'metricool_brouillon');
    message($r['ok'] ? 'ok' : 'erreur', $r['message']);
    rediriger(url('communication', ['id' => $id]) . '#metricool');
}
if (est_post() && $a && !$lettre && recu('action') === 'controler') {
    // « Contrôler maintenant » : Pupitre va voir sur Metricool si la bonne publication a paru sur le bon réseau (inclus/metricool.php)
    $controle = controle_actif();
    if ($controle !== '') message('alerte', $controle);
    else {
        $verdict = publication_controler($id, true);
        message(['ok' => 'ok', 'ko' => 'erreur'][$verdict['etat']] ?? 'alerte', (string) ($verdict['message'] ?? '') !== '' ? (string) $verdict['message'] : 'Rien à contrôler pour le moment.');
    }
    rediriger(url('communication', ['id' => $id]) . '#controle');
}
if (est_post() && $a && !$lettre && in_array(recu('action'), ['rediger', 'rediger_tous', 'adopter', 'ecarter', 'visuel_ajouter', 'visuel_retirer', 'reseau_ajouter'], true)) {
    $quoi = recu('action');
    if ($quoi === 'rediger' || $quoi === 'rediger_tous') {
        // l'IA propose un texte, en anglais, d'après le texte de départ et la fiche des concerts associés : il attend d'être relu
        $concernees = array_values(array_filter($quoi === 'rediger_tous' ? $lot : [$a], fn($x) => $x['statut'] !== 'publiee'));
        if (!ia_configuree()) message('erreur', 'L\'IA n\'est pas configurée (ANTHROPIC_API_KEY dans pupitre/.env).');
        elseif (!$a['concerts'] && trim((string) $a['texte']) === '') message('alerte', 'Écrivez un texte de départ, ou associez un concert à cette publication : l\'IA rédige d\'après l\'un ou l\'autre.');
        elseif (!$concernees) message('alerte', 'Cette publication est déjà publiée : son texte ne se redemande plus.');
        else {
            $taches = [];
            foreach ($concernees as $x) $taches[(int) $x['id']] = tache_creer('publication_redaction', ['communication' => (int) $x['id']]);
            if (!taches_lancer_en_fond()) message('alerte', 'La rédaction attend le prochain passage des tâches de fond (cron).');
            elseif (count($taches) > 1) message('ok', 'Un texte est demandé à l\'IA pour chacun des ' . count($taches) . ' réseaux : chaque proposition arrive sur la fiche de son réseau.');
            rediriger(url('communication', ['id' => $id, 'tache' => $taches[$id] ?? reset($taches)]) . '#texte');
        }
    } elseif ($quoi === 'reseau_ajouter') {
        $nouveau = communication_ajouter_reseau($id, recu('canal'));
        if (!$nouveau) message('erreur', 'Ce réseau ne peut pas être ajouté : la publication y est déjà prévue.');
        else {
            message('ok', 'Réseau ajouté : la publication y reprend l\'intitulé, le texte, la date, les concerts et les visuels. Son texte se corrige sur cette fiche.');
            rediriger(url('communication', ['id' => $nouveau]));
        }
    } elseif ($quoi === 'adopter' && trim((string) $a['proposition']) !== '') {
        objet_enregistrer('communications', $id, ['texte' => $a['proposition'], 'proposition' => null, 'proposition_le' => null], 'communication', (CANAUX[$a['canal']][0] ?? '') . ' · ' . communication_libelle($a) . ' : texte proposé par l\'IA repris');
        message('ok', 'Le texte proposé est repris : relisez-le, corrigez-le, puis programmez la publication.');
    } elseif ($quoi === 'ecarter') {
        bd_modifier('communications', ['proposition' => null, 'proposition_le' => null], ['id' => $id]);
        message('ok', 'Proposition écartée.');
    } elseif ($quoi === 'visuel_ajouter') {
        // un ou plusieurs visuels se joignent par des fichiers (importés, ou générés d'après le gabarit) ; ils rejoignent la
        // médiathèque et ne partent jamais sur le site. Sur une publication à plusieurs réseaux, chacun va aux réseaux dont il a le format.
        $recus = array_merge(fichiers_recus('fichiers'), fichiers_recus('fichier'));
        if (!$recus) message('erreur', 'Choisissez le ou les fichiers à joindre.');
        $aux_autres = count($lot) > 1 && !empty($_POST['aux_autres']);
        $joints = [];
        foreach ($recus as $recu) {
            $media = media_deposer($recu, ['credit' => recu('visuel_credit')], ['image', 'video']);
            if (is_string($media)) { message('erreur', $recu['name'] . ' : ' . $media); continue; }
            if ($aux_autres) $joints[] = couper((string) $recu['name'], 40) . ' → ' . implode(', ', visuels_repartir($lot, (int) $media));
            else { visuel_joindre($id, (int) $media); $joints[] = couper((string) $recu['name'], 40); }
        }
        if (!empty($_POST['depuis_gabarit']) && bd_colonne_existe('communications', 'visuels_le')) {
            bd_requete('UPDATE communications SET visuels_le = NOW() WHERE id IN (' . implode(',', array_map(fn($x) => (int) $x['id'], $lot)) . ')');           // générés : ils ne se génèrent plus d'eux-mêmes
        }
        if ($joints) message('ok', (count($joints) > 1 ? count($joints) . ' visuels joints' : 'Visuel joint') . ($aux_autres ? ', chacun aux réseaux dont il a le format : ' : ' à la publication : ') . implode(' ; ', $joints) . '.');
    } elseif ($quoi === 'visuel_retirer' && ($u = bd_ligne("SELECT * FROM medias_usages WHERE id = ? AND objet = 'communications' AND objet_id = ?", [recu_entier('usage') ?? 0, (string) $id]))) {
        objet_supprimer('medias_usages', (int) $u['id'], 'visuel', 'Publication « ' . communication_libelle($a) . ' »');
        message('ok', 'Visuel retiré de la publication. Le fichier reste dans la médiathèque.');
    }
    rediriger(url('communication', ['id' => $id]) . (str_starts_with($quoi, 'visuel') ? '#visuels' : '#texte'));
}
if (est_post() && recu('action') === 'enregistrer') {
    $champs = $_POST + ['concerts' => is_array($_POST['concerts'] ?? null) ? $_POST['concerts'] : []];
    $crees = [];
    if ($nouvelle && $lettre && bd_colonne_existe('communications', 'modele_lettre_id') && empty($champs['modele_lettre_id'])) $champs['modele_lettre_id'] = modele_lettre_pour('mois')['id'] ?? null;
    if ($nouvelle && !$lettre) {
        // une publication nouvelle : une action par réseau coché, reliées entre elles quand il y en a plusieurs
        [$crees, $erreurs] = communications_creer($champs, is_array($_POST['canaux'] ?? null) ? $_POST['canaux'] : []);
        $nouvel_id = $crees[0] ?? null;
    } else {
        if ($a && !$lettre && count($lot) > 1) $champs['canal'] = $a['canal'];          // le réseau d'une publication à plusieurs réseaux ne se change pas : on en ajoute, on en supprime
        [$nouvel_id, $erreurs] = communication_enregistrer($id, $champs);
    }
    if (!$erreurs && $nouvelle && ($signalement = recu_entier('veille')) && function_exists('veille_decider')) {
        veille_decider($signalement, 'partagee', ['communication_id' => $nouvel_id]);       // le signalement de la veille que cette publication partage
    }
    // la proposition de l'IA était posée dans le champ : relue puis enregistrée, elle a fait son office
    if (!$erreurs && $a && !$lettre && trim((string) ($a['proposition'] ?? '')) !== '' && trim((string) $a['texte']) === '' && trim((string) recu('texte')) !== '') {
        bd_modifier('communications', ['proposition' => null, 'proposition_le' => null], ['id' => $id]);
    }
    if (!$erreurs && $crees) {
        $neuves = array_map(fn($x) => communication_lire($x), $crees);
        // les visuels donnés d'emblée : chacun va aux réseaux dont il a le format
        foreach (fichiers_recus('fichiers') as $recu) {
            $media = media_deposer($recu, ['credit' => recu('visuel_credit')], ['image', 'video']);
            if (is_string($media)) message('erreur', $recu['name'] . ' : ' . $media);
            else visuels_repartir($neuves, (int) $media);
        }
        // le texte de chaque réseau, demandé à l'IA d'après le texte de départ et la fiche des concerts
        if (!empty($_POST['adapter']) && ia_configuree() && ($neuves[0]['concerts'] || trim((string) $neuves[0]['texte']) !== '')) {
            foreach ($crees as $x) $taches_redaction[$x] = tache_creer('publication_redaction', ['communication' => $x]);
            $tache_redaction = $taches_redaction[$crees[0]];
            taches_lancer_en_fond();
        }
    }
    // la date et les concerts, reportés sur les autres réseaux de la même publication
    if (!$erreurs && $a && !$lettre && count($lot) > 1 && !empty($_POST['reporter'])) $reportees = communication_reporter($id);
    if (!$erreurs) {
        message('ok', $nouvelle ? ($lettre ? 'Lettre enregistrée.' : (count($crees) > 1 ? 'Publication prévue sur ' . count($crees) . ' réseaux : ' . implode(', ', array_map(fn($x) => CANAUX[$x['canal']][0], $neuves)) . '. Chaque réseau a sa fiche, ouverte par les onglets ci-dessous.' : 'Publication enregistrée.'))
            : 'Enregistré.' . (!empty($reportees) ? ' Date et concerts reportés sur ' . pluriel($reportees, 'autre réseau', 'autres réseaux') . '.' : ''));
        rediriger(url('communication', ['id' => $nouvel_id] + (isset($tache_redaction) ? ['tache' => $tache_redaction] : [])) . (isset($tache_redaction) ? '#texte' : ''));
    }
}

// ce que le formulaire montre : la fiche, ou ce qui vient d'être saisi
$saisie = est_post() && $erreurs;
$f = $a ?? ['canal' => $lettre ? 'lettre' : '', 'titre' => '', 'texte' => '', 'statut' => 'a_preparer', 'prevue_le' => null, 'publiee_le' => null, 'lien' => '', 'notes' => '', 'concerts' => array_filter([recu_entier('concert')])];
// une publication qui partage un signalement de la veille : son titre et son adresse sont repris
$partage = ($nouvelle && recu_entier('veille') && bd_colonne_existe('veille', 'empreinte')) ? bd_ligne('SELECT * FROM veille WHERE id = ?', [recu_entier('veille')]) : null;
if ($partage && !$saisie) {
    $f['titre'] = mb_substr('Partage : ' . $partage['titre'], 0, 255);
    $f['texte'] = '« ' . $partage['titre'] . ' »' . ($partage['site'] !== '' ? ' · ' . $partage['site'] : '') . "\n" . $partage['lien'];
    $f['notes'] = 'Signalement de la veille du ' . date_fr(substr($partage['cree_le'], 0, 10)) . ($partage['mention'] === 'cite' ? ' : l\'artiste y est cité sans être identifié.' : '.');
}
// un modèle de publication pour une publication neuve : celui qu'on a choisi (?modele=), à défaut celui que demande le concert (?concert=)
$modeles_pub = $lettre ? [] : modeles_lister();
$mois_choisi = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', recu('mois')) ? recu('mois') : date('Y-m', strtotime(substr(aujourdhui(), 0, 7) . '-01 +1 month'));
$erreur_modele = '';
if ($nouvelle && !$lettre && !$partage) {
    $cle_modele = recu('modele');
    if ($cle_modele === '' && recu_entier('concert') && ($c0 = concert_lire(recu_entier('concert')))) $modele_pub = modele_pour_concert($c0);
    elseif ($cle_modele !== '' && $cle_modele !== 'libre') $modele_pub = modele_par_cle($cle_modele);
    if ($modele_pub && !$saisie) {
        [$depart, $erreur_modele] = modele_valeurs_depart($modele_pub, recu_entier('concert'), $mois_choisi);
        if ($erreur_modele === '') {
            $f['titre'] = $depart['titre']; $f['concerts'] = $depart['concerts']; $f['prevue_le'] = $depart['date_prevue'] . ' 10:00:00';
            if (!ia_configuree()) $f['texte'] = $depart['texte_repli'];
        }
    }
}
$v = fn(string $k) => $saisie ? recu($k) : (string) ($f[$k] ?? '');
$date = fn(string $k, string $champ) => $saisie ? recu($champ) : ($f[$k] ? substr($f[$k], 0, 10) : '');
$heure = fn(string $k, string $champ) => $saisie ? recu($champ) : (($f[$k] && substr($f[$k], 11, 5) !== '00:00') ? substr($f[$k], 11, 5) : '');
$coches = $saisie ? array_map('intval', is_array($_POST['concerts'] ?? null) ? $_POST['concerts'] : []) : array_map('intval', $f['concerts']);
// les réseaux cochés d'une publication nouvelle : ceux que l'on vient de cocher, sinon ceux des règles de préparation
$canaux_coches = $saisie ? (is_array($_POST['canaux'] ?? null) ? $_POST['canaux'] : []) : (isset(CANAUX[recu('canal')]) ? [recu('canal')] : ($modele_pub ? modele_canaux($modele_pub) : regles()['annonce']['canaux']));
$titre = $nouvelle ? ($lettre ? 'Nouvelle lettre' : 'Nouvelle publication') : communication_libelle($a);
$jour = aujourdhui();
// les concerts à proposer : à venir d'abord, puis les plus récents ; ceux qui sont déjà associés restent toujours visibles
$concerts = bd_lignes("SELECT c.id, c.titre_en, c.publie, (SELECT MIN(r.date) FROM representations r WHERE r.concert_id = c.id AND r.date >= ? AND r.statut <> 'annulee') AS prochaine,
    (SELECT MAX(r.date) FROM representations r WHERE r.concert_id = c.id) AS derniere,
    (SELECT COUNT(*) FROM representations r WHERE r.concert_id = c.id AND r.statut IN ('annoncee', 'publiee')) AS annoncees
    FROM concerts c ORDER BY prochaine IS NULL, prochaine, derniere DESC", [$jour]);
$statuts = [];
foreach (STATUTS_COMMUNICATION as $k => $s) $statuts[$k] = $s[$lettre ? 1 : 0];
?>
<p class="fil"><a href="<?= e(url($ecran)) ?>"><?= e(FAMILLES_COMMUNICATION[$famille]) ?></a></p>
<div class="titre">
  <h1><?= e($titre) ?></h1>
  <?php if ($a): ?><span class="titre__suite"><?= canal_afficher($a['canal']) ?> <?= communication_puce($a) ?>
    <?php if ($modele_pub): ?><a class="puce" href="<?= e(url('modeles', ['id' => $modele_pub['id']])) ?>" title="Le modèle dont vient cette publication"><?= icone('visuels') ?><?= e($modele_pub['nom']) ?></a><?php endif; ?>
    <?php if ($modele_lettre): ?><a class="puce" href="<?= e(url('modeles_lettre', ['id' => $modele_lettre['id']])) ?>" title="La mise en page de cette lettre"><?= icone('newsletter') ?><?= e($modele_lettre['nom']) ?></a><?php endif; ?></span><?php endif; ?>
</div>
<?php if ($erreurs): ?><ul class="erreurs" role="alert"><?php foreach ($erreurs as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul><?php endif; ?>

<?php if ($a && !$lettre): ?>
<nav class="lot" aria-label="Réseaux de cette publication">
  <?php if (count($lot) > 1): ?>
    <span class="lot__titre">Une publication, <?= count($lot) ?> réseaux</span>
    <ul class="lot__reseaux">
      <?php foreach ($lot as $x): ?>
        <li><a class="lot__reseau" href="<?= e(url('communication', ['id' => $x['id']])) ?>"<?= (int) $x['id'] === $id ? ' aria-current="page"' : '' ?>><?= canal_afficher($x['canal']) ?> <?= communication_puce($x) ?><?= trim((string) ($x['proposition'] ?? '')) !== '' ? ' <span class="puce puce--accent">' . icone('ia') . 'texte proposé</span>' : '' ?></a></li>
      <?php endforeach; ?>
    </ul>
    <button type="submit" form="f-rediger_tous" class="bouton bouton--petit"<?= ia_configuree() ? '' : ' disabled title="L\'IA n\'est pas configurée"' ?>><?= icone('ia') ?>Demander à l'IA le texte de chaque réseau</button>
  <?php endif; ?>
  <?php if ($libres): ?>
    <form method="post" class="lot__ajout"><?= champ_csrf() ?><input type="hidden" name="action" value="reseau_ajouter">
      <label for="lot-canal"><?= count($lot) > 1 ? 'Ajouter un réseau' : 'Publier aussi sur' ?></label>
      <select id="lot-canal" name="canal"><?php foreach ($libres as $cle => $nom): ?><option value="<?= e($cle) ?>"><?= e($nom) ?></option><?php endforeach; ?></select>
      <button type="submit" class="bouton bouton--petit"><?= icone('plus') ?>Ajouter</button>
    </form>
  <?php endif; ?>
</nav>
<?php endif; ?>

<div class="deux">
<div>
  <?php if ($nouvelle && !$lettre && $modeles_pub): ?>
  <form method="get" class="carte" id="modele-choix">
    <input type="hidden" name="page" value="communication"><input type="hidden" name="id" value="nouvelle">
    <?php if (recu_entier('concert')): ?><input type="hidden" name="concert" value="<?= (int) recu_entier('concert') ?>"><?php endif; ?>
    <h2>Modèle de publication</h2>
    <div class="colonnes">
      <div class="champ"><label for="m-modele">Modèle</label>
        <select id="m-modele" name="modele"><option value="libre">Publication libre : sans modèle</option>
          <?php foreach ($modeles_pub as $mp): ?><option value="<?= e($mp['cle']) ?>"<?= $modele_pub && $modele_pub['id'] === $mp['id'] ? ' selected' : '' ?>><?= e($mp['nom']) ?></option><?php endforeach; ?>
        </select></div>
      <?php if ($modele_pub && $modele_pub['disposition'] === 'mois'): $mois_options = []; for ($i = 0; $i < 12; $i++) { $k = date('Y-m', strtotime(substr(aujourdhui(), 0, 7) . '-01 +' . $i . ' month')); $mois_options[$k] = MOIS_EN_LETTRES[(int) substr($k, 5, 2) - 1] . ' ' . substr($k, 0, 4); } ?>
        <?= champ_choix('mois', 'Mois présenté', $mois_options, $mois_choisi) ?>
      <?php endif; ?>
    </div>
    <?php if ($erreur_modele !== ''): ?><p class="message message--alerte"><?= e($erreur_modele) ?></p><?php endif; ?>
    <p class="aide"><?= $modele_pub ? e($modele_pub['nom']) . ' : ' . e(DISPOSITIONS[$modele_pub['disposition']][1]) . ' Le titre, la date, les concerts et les réseaux sont proposés d\'après le modèle ; l\'IA en rédige le texte et le visuel se génère d\'après son image de fond.' : 'Sans modèle : tout se saisit à la main. Un modèle prépare le texte (par l\'IA) et le visuel.' ?></p>
    <div class="actions"><button type="submit" class="bouton bouton--petit">Appliquer ce modèle</button> <a class="discret" href="<?= e(url('modeles')) ?>">Régler les modèles</a></div>
  </form>
  <?php endif; ?>
  <form method="post" class="carte" id="fiche"<?= ($nouvelle && !$lettre) ? ' enctype="multipart/form-data"' : '' ?>>
    <?= champ_csrf() ?><input type="hidden" name="action" value="enregistrer">
    <?php if ($nouvelle && $modele_pub): ?><input type="hidden" name="modele_id" value="<?= (int) $modele_pub['id'] ?>"><?php if ($modele_pub['disposition'] === 'mois'): ?><input type="hidden" name="periode" value="<?= e($mois_choisi) ?>"><?php endif; ?><?php endif; ?>
    <?php if ($partage): ?><input type="hidden" name="veille" value="<?= (int) $partage['id'] ?>">
      <p class="encart" style="margin-bottom:1rem"><?= icone('veille') ?><span><strong>Partage d'un signalement de la veille.</strong> <?= e($partage['titre']) ?><?= $partage['site'] !== '' ? ' · ' . e($partage['site']) : '' ?>. Choisissez le réseau, ajustez le texte : à l'enregistrement, le signalement sera marqué « partagé ».</span></p>
    <?php endif; ?>
    <h2><?= $lettre ? 'La lettre' : 'La publication' ?></h2>
    <?php if ($lettre): ?>
      <input type="hidden" name="canal" value="lettre">
    <?php elseif ($nouvelle): ?>
      <fieldset class="champ"><legend>Réseaux <span class="requis" aria-hidden="true">*</span></legend>
        <ul class="cases en-ligne reseaux-choix">
          <?php foreach (canaux_de('social') as $cle => $nom): ?><li><label><input type="checkbox" name="canaux[]" value="<?= e($cle) ?>"<?= in_array($cle, $canaux_coches, true) ? ' checked' : '' ?>> <?= canal_afficher($cle) ?></label></li><?php endforeach; ?>
        </ul>
        <p class="aide">Cochez-en un ou plusieurs : la publication est prévue sur chacun en une fois. Chaque réseau reçoit sa fiche, avec son texte, son statut et ses visuels.</p>
      </fieldset>
    <?php elseif (count($lot) > 1): ?>
      <input type="hidden" name="canal" value="<?= e($a['canal']) ?>">
    <?php else: ?>
      <?= champ_choix('canal', 'Réseau', canaux_de('social'), $v('canal'), ['vide' => '— choisir —', 'requis' => true]) ?>
    <?php endif; ?>
    <?= champ('titre', $lettre ? 'Objet de la lettre' : 'Intitulé', $v('titre'), ['max' => 255, 'aide' => $lettre ? 'Ce que le destinataire lit dans sa boîte.' : 'Quelques mots pour la reconnaître dans les listes. Facultatif si le texte est saisi.']) ?>
    <?php
      $proposition = (!$lettre && $a) ? trim((string) ($a['proposition'] ?? '')) : '';
      $tache_ia = recu_entier('tache') ? tache_lire(recu_entier('tache')) : null;
      // sans texte encore, la proposition de l'IA est posée dans le champ : elle n'est enregistrée que si l'on enregistre
      $texte_montre = (!$saisie && $proposition !== '' && trim((string) ($f['texte'] ?? '')) === '') ? $proposition : $v('texte');
    ?>
    <div id="texte" class="ancre">
    <?php if ($tache_ia): ?><?= suivi_tache($tache_ia) ?><?php endif; ?>
    <?php if ($proposition !== ''): ?>
      <div class="encart" style="margin-bottom:1rem"><?= icone('ia') ?><span><strong>Texte proposé par l'IA</strong>, d'après la fiche du concert<?= $a['proposition_le'] ? ' (' . e(il_y_a($a['proposition_le'])) . ')' : '' ?>.
        <?php if (trim((string) $a['texte']) === ''): ?>Il est posé dans le champ ci-dessous : relisez-le, corrigez-le, puis enregistrez.
        <?php else: ?>Votre texte actuel est gardé tant que vous ne reprenez pas celui-ci :<br><span style="white-space:pre-wrap"><?= e($proposition) ?></span><?php endif; ?>
        <br><?php if (trim((string) $a['texte']) !== ''): ?><button type="submit" form="f-adopter" class="bouton bouton--petit bouton--sombre" style="margin-top:.5rem">Reprendre ce texte</button> <?php endif; ?>
        <button type="submit" form="f-ecarter" class="bouton bouton--petit" style="margin-top:.5rem">Écarter la proposition</button></span></div>
    <?php endif; ?>
    <?= champ_texte('texte', $lettre ? ($modele_lettre ? 'Édito de la lettre' : 'Sujet éditorial, ou plan de la lettre') : ($nouvelle ? 'Texte de départ' : 'Texte de la publication'), $texte_montre, ['lignes' => $lettre ? 10 : 7, 'aide' => $lettre ? ($modele_lettre ? 'Entre dans la zone « édito » de la mise en page. Paragraphes séparés par une ligne vide ; **gras**, *italique*, [texte du lien](https://…). Les concerts du mois, les dates à venir et le reste se rangent d\'eux-mêmes dans les autres zones.' : 'Le petit sujet du mois. La liste des concerts se prépare d\'elle-même, à droite.')
        : ($nouvelle ? 'Écrivez-le une fois, dans la langue que vous voulez : il vaut pour tous les réseaux cochés. L\'IA peut ensuite l\'adapter à chacun, en anglais. Vide : elle rédige d\'après la fiche du concert.' : 'Le texte prévu, ou celui qui a été publié.')]) ?>
    <?php if ($nouvelle && !$lettre): ?>
      <?= champ_case('adapter', 'Demander à l\'IA le texte de chaque réseau, en anglais', $saisie ? !empty($_POST['adapter']) : (ia_configuree() && (bool) regles()['annonce']['ia']),
          ['aide' => ia_configuree() ? 'D\'après votre texte de départ et la fiche des concerts associés. Chaque texte arrive en proposition sur la fiche de son réseau : vous le relisez, le reprenez ou l\'écartez.' : 'L\'IA n\'est pas configurée sur ce poste : chaque réseau reçoit le texte de départ tel quel.']) ?>
      <div class="champ"><label for="fichiers-visuels">Visuels <span class="discret">(facultatif)</span></label>
        <input type="file" id="fichiers-visuels" name="fichiers[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4">
        <p class="aide">Un ou plusieurs fichiers, aux formats des réseaux (portrait 1080 × 1350, carré, story, paysage 1200 × 630…) : chacun est joint aux réseaux dont il a le format. Une fois la publication enregistrée, ils peuvent aussi être générés d'après le gabarit.</p></div>
    <?php endif; ?>
    <?php if ($a && !$lettre): ?><p class="actions" style="margin-top:-.4rem"><button type="submit" form="f-rediger" class="bouton bouton--petit"<?= ia_configuree() ? '' : ' disabled title="L\'IA n\'est pas configurée"' ?>><?= icone('ia') ?><?= $proposition !== '' || trim((string) $a['texte']) !== '' ? 'Demander un autre texte à l\'IA' : 'Rédiger avec l\'IA' ?></button>
      <span class="aide">En anglais, d'après la fiche des concerts associés, avec les comptes vérifiés à identifier.</span></p><?php endif; ?>
    </div>

    <h2>Statut et dates</h2>
    <div class="colonnes">
      <?= champ_choix('statut', 'Statut', $statuts, $v('statut') ?: 'a_preparer', ['aide' => 'Programmée : une date prévue est requise. ' . ($lettre ? 'Envoyée' : 'Publiée') . ' : sa date réelle aussi.']) ?>
      <?= champ('date_prevue', 'Date prévue', $date('prevue_le', 'date_prevue'), ['type' => 'date']) ?>
      <?= champ('heure_prevue', 'Heure prévue', $heure('prevue_le', 'heure_prevue'), ['indication' => '18:30', 'max' => 5, 'classe' => 'champ--court']) ?>
    </div>
    <?php if ($a && !$lettre && in_array($a['canal'], METRICOOL_RESEAUX_ECRITS, true) && metricool_configure()):
        $mc_souci = metricool_ecriture_actif(); $mc_manques = $mc_souci === '' ? publication_envoi_manques($a) : []; $mc_envoyee = !empty($a['metricool_le']); $mc = metricool_marque(); ?>
    <div class="controle" id="metricool">
      <p class="controle__ligne"><strong>Metricool</strong>
        <?php if ($mc_envoyee): ?><span class="puce puce--accent"><?= icone('programmee') ?><?= $a['metricool_etat'] === 'brouillon' ? 'envoyée en brouillon' : 'programmée depuis Pupitre' ?></span>
          <span class="discret">le <?= e(horodatage_fr($a['metricool_le'])) ?><?= (string) $a['reference_externe'] !== '' ? ' · ' . e((string) $a['reference_externe']) : '' ?></span>
        <?php else: ?><span class="puce">pas encore envoyée</span><?php endif; ?></p>
      <?php if ($mc_souci !== ''): ?><p class="aide"><?= e($mc_souci) ?></p>
      <?php elseif ($mc_envoyee): ?>
        <?php if ($a['statut'] !== 'publiee'): ?><p class="actions"><button type="submit" form="f-metricool" name="action" value="metricool_retirer" class="bouton bouton--petit" data-confirmer="Retirer cette publication du planning de Metricool ?">Retirer de Metricool</button>
          <span class="aide">Pour la corriger : la retirer, modifier l'action, l'enregistrer, puis la renvoyer.</span></p><?php endif; ?>
      <?php elseif ($mc_manques): ?><p class="aide">Pour l'envoyer à Metricool : <?= e(implode(' ', $mc_manques)) ?> Enregistrez l'action avant de l'envoyer.</p>
      <?php else: ?>
        <?php if ($mc['mode'] === 'test'): ?><p class="aide">Comptes de test : « <?= e(PUBLICATION_MARQUE_TEST) ?> » est ajouté à la fin du texte envoyé à Metricool. Le texte de l'action, lui, ne change pas.</p><?php endif; ?>
        <p class="actions"><button type="submit" form="f-metricool" name="action" value="metricool_programmer" class="bouton bouton--petit bouton--doux" data-confirmer="Programmer cette publication dans Metricool, sur <?= e(CANAUX[$a['canal']][0]) ?>, marque « <?= e($mc['nom'] ?: $mc['id']) ?> »<?= $mc['mode'] === 'test' ? ' (comptes de test)' : ' (VRAIS COMPTES)' ?> ?"><?= icone('programmee') ?>Programmer dans Metricool</button>
          <button type="submit" form="f-metricool" name="action" value="metricool_brouillon" class="bouton bouton--petit">Envoyer en brouillon</button>
          <span class="aide">Marque « <?= e($mc['nom'] ?: $mc['id']) ?> »<?= $mc['mode'] === 'test' ? ', comptes de test' : ', vrais comptes' ?>. Ce qui part est l'action telle qu'elle est <strong>enregistrée</strong> : texte, date prévue, visuels joints.</span></p>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php $controle = ($a && !$lettre) ? publication_controle_resume($a) : ['applicable' => false]; ?>
    <?php if ($controle['applicable']): ?>
    <div class="controle" id="controle">
      <p class="controle__ligne"><strong>Contrôle de la parution</strong> <span class="puce <?= e($controle['puce']) ?>"><?= icone($controle['etat'] === 'ko' ? 'alerte' : ($controle['etat'] === 'ok' ? 'ok' : 'horloge')) ?><?= e($controle['libelle']) ?></span></p>
      <?php if ($controle['detail'] !== ''): ?><p class="aide"><?= e($controle['detail']) ?><?= $controle['le'] ? ' <span class="discret">(vu ' . e(date_fr(substr((string) $controle['le'], 0, 10))) . ' à ' . e(substr((string) $controle['le'], 11, 5)) . ')</span>' : '' ?></p><?php endif; ?>
      <?php if (controle_actif() === ''): ?><p class="actions"><button type="submit" form="f-controler" class="bouton bouton--petit"><?= icone('actualiser') ?>Contrôler maintenant</button>
        <span class="aide">Pupitre regarde sur Metricool si la publication a paru ; il remplit lui-même la date et l'adresse quand il la retrouve.</span></p>
      <?php if (metricool_mode() === 'test'): ?><p class="aide">Mode test : Pupitre regarde la marque « <?= e(metricool_marque()['nom'] ?: 'comptes de test') ?> », pas les comptes de l'artiste. Une publication programmée sur les vrais comptes y paraîtrait « non retrouvée » (réglage « Mode actif », <a href="<?= e(url('reglages')) ?>#metricool">Réglages</a>).</p><?php endif; ?><?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="colonnes">
      <?= champ('date_publiee', $lettre ? 'Date d\'envoi' : 'Date de publication', $date('publiee_le', 'date_publiee'), ['type' => 'date', 'aide' => $lettre ? 'À remplir quand la lettre est partie.' : (metricool_configure() ? 'Pupitre la remplit tout seul quand il retrouve la publication sur le réseau (Metricool). À la main seulement si elle n\'y est pas.' : 'Metricool n\'est pas relié : à remplir à la main quand c\'est fait.')]) ?>
      <?= champ('heure_publiee', 'Heure', $heure('publiee_le', 'heure_publiee'), ['indication' => '18:30', 'max' => 5, 'classe' => 'champ--court']) ?>
      <?= champ('lien', $lettre ? 'Adresse de la lettre en ligne' : 'Adresse de la publication', $v('lien'), ['type' => 'url', 'indication' => 'https://…', 'max' => 500]) ?>
    </div>

    <h2>Concerts concernés</h2>
    <p class="aide aide--haut">Une action peut concerner plusieurs concerts<?= $lettre ? ' : une lettre annonce souvent ceux du mois' : '' ?>. C'est ce lien qui fait dire au tableau de bord éditorial qu'un concert a sa communication.</p>
    <div class="champ"><label for="chercher-concert">Chercher un concert</label><input type="search" id="chercher-concert" data-filtrer-cases="#liste-concerts" placeholder="titre, année…" autocomplete="off"></div>
    <ul class="cases cases--defile" id="liste-concerts">
      <?php foreach ($concerts as $c): $quand = $c['prochaine'] ?: $c['derniere']; ?>
        <li data-texte="<?= e(mb_strtolower($c['titre_en'] . ' ' . $quand)) ?>"><label><input type="checkbox" name="concerts[]" value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $coches, true) ? ' checked' : '' ?>> <?= e($c['titre_en']) ?></label>
          <span class="discret"><?= e(date_fr($quand)) ?><?= $c['prochaine'] ? '' : ' · passé' ?><?= ($c['prochaine'] && !(int) $c['annoncees']) ? ' · pas encore annoncé' : '' ?><?= $c['publie'] ? '' : ' · dépublié' ?></span></li>
      <?php endforeach; ?>
    </ul>

    <h2>Notes internes</h2>
    <?= champ_texte('notes', 'Notes', $v('notes'), ['lignes' => 3, 'aide' => 'Visuel prévu, personnes à mentionner, validation attendue… Rien de ceci n\'est publié.']) ?>

    <?php if ($a && !$lettre && count($lot) > 1): ?>
      <?= champ_case('reporter', 'Reporter la date prévue et les concerts sur les autres réseaux de cette publication', false, ['aide' => 'Le texte, le statut et les visuels restent propres à chaque réseau.']) ?>
    <?php endif; ?>
    <div class="actions actions--bas">
      <button type="submit" class="bouton bouton--plein"><?= $nouvelle ? ($lettre ? 'Enregistrer' : 'Prévoir la publication') : 'Enregistrer les modifications' ?></button>
      <a class="bouton" href="<?= e(url($ecran)) ?>">Retour à la liste</a>
    </div>
  </form>
  <?php if ($a && !$lettre): foreach (['rediger', 'rediger_tous', 'adopter', 'ecarter', 'controler'] as $x): ?>
  <form method="post" id="f-<?= $x ?>" hidden><?= champ_csrf() ?><input type="hidden" name="action" value="<?= $x ?>"></form>
  <?php endforeach; endif; ?>
  <?php if ($a && !$lettre): ?><form method="post" id="f-metricool" hidden><?= champ_csrf() ?></form><?php endif; ?>
  <?php if ($a): ?>
  <form method="post" class="actions"><?= champ_csrf() ?><input type="hidden" name="action" value="supprimer">
    <button type="submit" class="bouton bouton--danger bouton--petit" data-confirmer="Supprimer définitivement cette <?= $lettre ? 'lettre' : 'publication' ?> de Pupitre ?"><?= icone('corbeille') ?>Supprimer</button></form>
  <?php endif; ?>
</div>

<div>
  <div class="carte">
    <h2>Avant de communiquer</h2>
    <ul class="items">
      <li><span class="item__titre">Un concert publié seulement</span><span class="discret">On ne communique pas sur un concert « à valider » ou « sous embargo ».</span></li>
      <li><span class="item__titre">Les noms officiels</span><span class="discret">Orchestres, salles et solistes : leurs comptes et leurs mots-dièse sont sur leur fiche, dans l'annuaire.</span></li>
      <li><span class="item__titre">Ce qui se prépare tout seul</span><span class="discret">La lettre du mois, l'annonce de chaque concert : voir les <a href="<?= e(url('regles')) ?>">règles de préparation</a>. Une action préparée se corrige comme une autre.</span></li>
      <li><span class="item__titre">Rien ne part d'ici</span><span class="discret">Pupitre garde la trace : la publication elle-même se fait sur le réseau, ou dans l'outil d'envoi de la lettre.</span></li>
    </ul>
  </div>
  <?php if ($a && !$lettre): $visuels = publication_visuels($id); $formats = FORMATS_VISUEL[$a['canal']] ?? FORMATS_VISUEL['autre']; ?>
  <div class="carte" id="visuels">
    <div class="carte__tete"><h2>Visuels</h2><span class="carte__compte"><?= count($visuels) ?></span></div>
    <p class="aide aide--haut"><?php if (count($lot) > 1): ?>Les visuels de <?= e(CANAUX[$a['canal']][0] ?? 'ce réseau') ?> ; chaque réseau a les siens. <?php endif; ?>Formats attendus sur <?= e(CANAUX[$a['canal']][0] ?? 'ce réseau') ?> : <?= e(implode(' ; ', array_map(fn($x) => mb_strtolower($x[0]) . ' ' . $x[1] . ' × ' . $x[2], $formats))) ?>.</p>
    <?php foreach ($visuels as $u): $m = $u['media']; $format = visuel_format((int) $m['largeur'], (int) $m['hauteur'], $a['canal']); ?>
      <div class="visuel-ligne">
        <?= media_apercu($m, 'apercu-media apercu-media--petit') ?>
        <p><strong><?= e(couper(media_nom($m), 50)) ?></strong><?php if ($m['largeur']): ?> <span class="discret"><?= (int) $m['largeur'] ?> × <?= (int) $m['hauteur'] ?></span>
          <?= $format !== '' ? '<span class="puce puce--ok">' . e(mb_strtolower($format)) . '</span>' : '<span class="puce puce--alerte">hors des formats attendus</span>' ?><?php endif; ?></p>
        <form method="post" class="actions"><?= champ_csrf() ?><input type="hidden" name="usage" value="<?= (int) $u['id'] ?>">
          <a class="bouton bouton--petit" href="<?= e(media_adresse((int) $m['id'])) ?>" target="_blank" rel="noopener"><?= icone('recevoir') ?>Ouvrir</a>
          <button type="submit" name="action" value="visuel_retirer" class="bouton bouton--petit bouton--danger">Retirer</button></form>
      </div>
    <?php endforeach; ?>
    <form method="post" enctype="multipart/form-data" class="visuel-ajout">
      <?= champ_csrf() ?><input type="hidden" name="action" value="visuel_ajouter">
      <div class="champ"><label for="visuel-fichier">Importer des fichiers</label><input type="file" id="visuel-fichier" name="fichiers[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4" required></div>
      <?= champ('visuel_credit', 'Crédit', '', ['max' => 255]) ?>
      <?php if (count($lot) > 1): ?><?= champ_case('aux_autres', 'Joindre chaque fichier aux réseaux dont il a le format', true, ['aide' => 'Décoché : seulement à ' . (CANAUX[$a['canal']][0] ?? 'ce réseau') . '.']) ?><?php endif; ?>
      <button type="submit" class="bouton bouton--petit"><?= icone('depot') ?>Joindre</button>
      <p class="aide">Images (JPEG, PNG, WebP) ou vidéos MP4, une ou plusieurs à la fois. Les fichiers rejoignent la médiathèque ; ils ne partent jamais sur le site.</p>
    </form>
    <?php $attendus = formats_attendus($lot); $g = gabarit_donnees($a); $dispo = $g['disposition'];
          $scripts = nuee_scripts(); $nuee_dispo = (bool) $scripts;        // le moteur de la nuée du site, pour le fond « vol d'étourneaux » (inclus/nuee.php)
          $fonds = bd_lignes("SELECT * FROM medias WHERE type = 'image' AND url_externe = '' AND mime <> 'image/svg+xml' AND largeur >= 800 ORDER BY id DESC LIMIT 80");
          $auto = $modele_pub && empty($a['visuels_le']) && !$visuels && bd_colonne_existe('communications', 'visuels_le'); ?>
    <details class="gabarit" id="gabarit"<?= $auto ? ' open' : '' ?>>
      <summary><?= icone('visuels') ?><?= $modele_pub ? 'Générer les visuels d\'après le modèle « ' . e($modele_pub['nom']) . ' »' : 'Générer les visuels d\'après le gabarit' ?></summary>
      <form method="post" enctype="multipart/form-data" class="gabarit__corps" data-gabarit<?= $auto ? ' data-auto' : '' ?> data-disposition="<?= e($dispo) ?>" data-voile="<?= (int) $g['voile'] ?>" data-couleur="<?= e($g['couleur']) ?>" data-logo-affiche="<?= $g['logo'] ? '1' : '0' ?>"
            data-fond="<?= e(couleur_fond()) ?>" data-logo="<?= e(gabarit_logo()) ?>" data-signature="<?= e(reglage('artiste_nom')) ?>" data-nom="<?= e(slug(communication_libelle($a), 40) ?: 'visuel') ?>">
        <?= champ_csrf() ?><input type="hidden" name="action" value="visuel_ajouter"><input type="hidden" name="aux_autres" value="1"><input type="hidden" name="depuis_gabarit" value="1">
        <input type="file" name="fichiers[]" multiple hidden data-gabarit-fichiers><input type="hidden" name="visuel_credit" value="" data-gabarit-credit>
        <p class="aide aide--haut"><?= $modele_pub ? 'Pupitre dessine le visuel à chaque format attendu, d\'après le modèle « ' . e($modele_pub['nom']) . ' » (' . ($g['fond'] !== '' ? 'son image de fond, ' : 'pas encore d\'image de fond, ') . 'à l\'identité du site : couleur, polices, logo)'
            . ($auto ? ' : il se génère tout seul à l\'ouverture de cette page, une fois.' : '.') . ' Les textes viennent de la fiche et se corrigent ici ; rien n\'est joint avant « Générer et joindre ».'
            : 'Pupitre dessine le visuel de l\'annonce à chaque format attendu, à l\'identité du site : sa couleur de fond, ses polices, son logo. Les textes viennent de la fiche du concert et se corrigent ici ; rien n\'est joint avant « Générer et joindre ».' ?></p>
        <?php if ($dispo !== 'annonce'): ?><?= champ('g_kicker', 'Ligne au-dessus du titre', $g['kicker'], ['max' => 120]) ?><?php endif; ?>
        <?php if ($dispo !== 'mois'): ?><?= champ('g_date', 'Date', $g['date'], ['max' => 80]) ?><?php endif; ?>
        <?= champ('g_titre', $dispo === 'mois' ? 'Titre (le mois)' : 'Titre', $g['titre'], ['max' => 160]) ?>
        <?php if ($dispo === 'annonce'): ?><?= champ('g_mention', 'Orchestre, ou mention', $g['mention'], ['max' => 160]) ?><?php endif; ?>
        <?php if ($dispo !== 'mois'): ?><?= champ('g_lieu', 'Lieu', $g['lieu'], ['max' => 160]) ?><?php endif; ?>
        <?php if ($dispo === 'retour'): ?><?= champ('g_citation', 'Extrait de presse', $g['citation'], ['max' => 300, 'aide' => 'Facultatif. Les extraits vérifiés des articles associés au concert sont proposés ; sans extrait vérifié, ce champ reste vide.']) ?><?php endif; ?>
        <?php if ($dispo === 'mois'): ?><?= champ_texte('g_lignes', 'Les concerts', $g['lignes'], ['lignes' => 6, 'aide' => 'Un concert par ligne : date | titre | lieu. Les concerts annoncés du mois sont proposés ; corrigez, retirez ou ajoutez des lignes.']) ?><?php endif; ?>
        <div class="champ"><label for="g-image">Image de fond</label>
          <select id="g-image" name="g_image"><option value="">Aucune : fond uni, de la couleur du site</option>
            <?php if ($nuee_dispo): ?><option value="nuee"<?= $g['fond_nuee'] ? ' selected' : '' ?>>Le vol d'étourneaux du site<?= $g['fond_nuee'] && $modele_pub ? ' (fond du modèle « ' . e($modele_pub['nom']) . ' »)' : '' ?></option><?php endif; ?>
            <?php if ($g['fond'] !== ''): ?><option value="<?= e($g['fond']) ?>" data-credit="<?= e($g['credit']) ?>"<?= $g['fond_nuee'] ? '' : ' selected' ?>>Image du modèle « <?= e($modele_pub['nom']) ?> »</option><?php endif; ?>
            <?php foreach ($fonds as $m): if ($g['fond'] !== '' && media_adresse((int) $m['id']) === $g['fond']) continue; ?><option value="<?= e(media_adresse((int) $m['id'])) ?>" data-credit="<?= e($m['credit']) ?>"><?= e(couper(media_nom($m), 60)) ?></option><?php endforeach; ?>
          </select><p class="aide"><?= $g['voile'] > 0 ? 'Elle est assombrie vers le bas pour que le texte se lise.' : 'Le modèle n\'ajoute aucun voile : l\'image est dessinée telle quelle.' ?></p></div>
        <div class="colonnes">
          <div class="champ"><label for="g-x">Cadrage horizontal</label><input type="range" id="g-x" name="g_x" min="0" max="100" value="<?= (int) $g['cadrage'][0] ?>"></div>
          <div class="champ"><label for="g-y">Cadrage vertical</label><input type="range" id="g-y" name="g_y" min="0" max="100" value="<?= (int) $g['cadrage'][1] ?>"></div>
        </div>
        <?php if ($nuee_dispo): ?><div class="champ" data-si-nuee<?= $g['fond_nuee'] ? '' : ' hidden' ?>><label for="g-instant">Instant du vol (secondes)</label><input type="range" id="g-instant" name="g_instant" min="0" max="120" step="0.5" value="<?= e((string) $g['fond_nuee_t']) ?>">
          <p class="aide">Le vol d'étourneaux du site, arrêté à cet instant, sous le texte ; les curseurs de cadrage le cadrent, le voile du modèle s'y applique.</p></div><?php endif; ?>
        <fieldset class="champ"><legend>Formats</legend>
          <ul class="cases">
            <?php foreach ($attendus as $x): ?><li><label><input type="checkbox" name="g_format" value="<?= e($x['cle']) ?>" data-largeur="<?= (int) $x['largeur'] ?>" data-hauteur="<?= (int) $x['hauteur'] ?>" checked> <?= e($x['libelle']) ?> <span class="discret"><?= (int) $x['largeur'] ?> × <?= (int) $x['hauteur'] ?> · <?= e(implode(', ', $x['reseaux'])) ?></span></label></li><?php endforeach; ?>
          </ul></fieldset>
        <div class="gabarit__apercus" data-gabarit-apercus aria-label="Aperçu des visuels"></div>
        <div class="actions"><button type="button" class="bouton bouton--petit bouton--sombre" data-gabarit-generer><?= icone('visuels') ?>Générer et joindre</button></div>
        <p class="aide" data-gabarit-etat role="status"></p>
      </form>
    </details>
  </div>
  <?php endif; ?>
  <?php if ($a && $lettre):
      $modeles_lettre = modeles_lettre_lister();
      $analyse_lettre = $modele_lettre ? lettre_analyser((string) $modele_lettre['html']) : null;
      $adresse_apercu = chemin_pupitre() . '/lettre-apercu.php?id=' . (int) $id;
  ?>
  <?php if (bd_colonne_existe('communications', 'mailjet_etat')):
      $mj_souci = mailjet_envoi_actif(); $mj_etat = (string) ($a['mailjet_etat'] ?? ''); $mj_permises = $mj_souci === '' ? mailjet_listes_permises() : [];
      $mj_comptes = [];
      if ($mj_permises && !in_array($mj_etat, ['envoyee', 'programmee'], true)) { [$mj_l] = mailjet_listes(); foreach ($mj_l as $x) $mj_comptes[$x['id']] = $x; }
      $mj_dire = function (string $choix) use ($mj_permises, $mj_comptes): string { $i = $mj_permises[$choix] ?? ''; $x = $mj_comptes[$i] ?? null;
          return ($choix === 'reel' ? 'la liste des abonnés' : 'la liste de test') . ($x ? ' « ' . $x['nom'] . ' », ' . pluriel($x['abonnes'], 'contact', 'contacts') : ''); };
      $mj_manques = $mj_souci === '' ? lettre_envoi_manques($a) : [];
  ?>
  <div class="carte" id="mailjet">
    <div class="carte__tete"><h2>Envoi par Mailjet</h2>
      <?= $mj_etat === 'envoyee' ? '<span class="puce puce--ok">envoyée</span>' : ($mj_etat === 'programmee' ? '<span class="puce puce--accent">envoi programmé</span>' : ($mj_etat === 'brouillon' ? '<span class="puce">brouillon chez Mailjet</span>' : '<span class="puce">pas encore envoyée</span>')) ?></div>
    <?php if ($mj_etat !== '' && !empty($a['mailjet_le'])): ?><p class="aide aide--haut">Dernier geste le <?= e(horodatage_fr($a['mailjet_le'])) ?><?= (string) ($a['mailjet_liste'] ?? '') !== '' ? ' · liste n° ' . e($a['mailjet_liste']) : '' ?><?= !empty($a['mailjet_brouillon']) ? ' · campagne n° ' . (int) $a['mailjet_brouillon'] : '' ?>.</p><?php endif; ?>
    <?php if ($mj_souci !== ''): ?>
      <p class="aide"><?= e($mj_souci) ?> En attendant, téléchargez le HTML ci-dessous et envoyez-le depuis Mailjet.</p>
    <?php elseif ($mj_etat === 'envoyee'): ?>
      <p class="aide">La lettre est partie. Ouvertures, clics et désinscriptions se lisent dans Mailjet.</p>
    <?php elseif ($mj_etat === 'programmee'): ?>
      <p class="aide">Mailjet l'enverra le <?= e(date_fr(substr((string) $a['prevue_le'], 0, 10))) ?> à <?= e(substr((string) $a['prevue_le'], 11, 5)) ?>. Pour la modifier : annulez l'envoi, corrigez, enregistrez, reprogrammez.</p>
      <div class="actions">
        <form method="post"><?= champ_csrf() ?><button type="submit" name="action" value="mailjet_annuler" class="bouton bouton--petit" data-confirmer="Annuler l'envoi programmé de cette lettre ?">Annuler l'envoi programmé</button></form>
        <form method="post"><?= champ_csrf() ?><button type="submit" name="action" value="mailjet_verifier" class="bouton bouton--petit">Vérifier si elle est partie</button></form>
      </div>
    <?php else: ?>
      <form method="post" class="composition"><?= champ_csrf() ?><input type="hidden" name="liste" value="test">
        <?= champ('adresses', '1. Envoyer un essai à', $moi_adresse = (string) (compte()['email'] ?? ''), ['aide' => 'Cinq adresses au plus, séparées par une virgule. L\'essai ne va pas à la liste.']) ?>
        <div class="actions"><button type="submit" name="action" value="mailjet_essai" class="bouton bouton--petit">Envoyer l'essai</button></div>
      </form>
      <?php if ($mj_manques): ?>
        <p class="aide"><strong>2. Envoyer à une liste</strong> : pas encore possible. <?= e(implode(' ', $mj_manques)) ?></p>
      <?php else: ?>
      <form method="post" class="composition"><?= champ_csrf() ?>
        <fieldset class="champ"><legend>2. Envoyer à</legend>
          <?php $premier = true; foreach ($mj_permises as $choix => $liste_id): ?>
            <div class="champ--case"><input type="radio" id="mj-<?= e($choix) ?>" name="liste" value="<?= e($choix) ?>"<?= $premier ? ' checked' : '' ?>><label for="mj-<?= e($choix) ?>"><?= e(ucfirst($mj_dire($choix))) ?></label></div>
          <?php $premier = false; endforeach; ?>
        </fieldset>
        <div class="actions">
          <button type="submit" name="action" value="mailjet_programmer" class="bouton bouton--petit bouton--doux"<?= empty($a['prevue_le']) ? ' disabled title="La date prévue manque"' : '' ?> data-confirmer="Programmer l'envoi de cette lettre à la liste choisie<?= !empty($a['prevue_le']) ? ', le ' . e(date_fr(substr((string) $a['prevue_le'], 0, 10))) . ' à ' . e(substr((string) $a['prevue_le'], 11, 5)) : '' ?> ?">Programmer l'envoi<?= !empty($a['prevue_le']) ? ' (' . e(date_fr(substr((string) $a['prevue_le'], 0, 10), false, false)) . ', ' . e(substr((string) $a['prevue_le'], 11, 5)) . ')' : '' ?></button>
          <button type="submit" name="action" value="mailjet_envoyer" class="bouton bouton--petit" data-confirmer="Envoyer cette lettre MAINTENANT à la liste choisie ? Un envoi ne se rattrape pas.">Envoyer maintenant</button>
        </div>
        <p class="aide">Ce qui part est la lettre telle qu'elle est <strong>enregistrée</strong> (l'aperçu ci-dessous), avec pour objet son intitulé. Un essai, ou un envoi à la liste de test, porte « <?= e(MAIL_MARQUE_TEST) ?> » en tête de son objet ; un envoi aux abonnés, jamais. <?= isset($mj_permises['reel']) ? '' : (mails_mode() === 'test' ? 'Les mails sont en mode test : seule la liste de test est proposée.' : 'L\'envoi aux abonnés n\'est pas ouvert : seule la liste de test est proposée.') ?></p>
      </form>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <div class="carte" id="mise-en-page">
    <div class="carte__tete"><h2>Mise en page</h2><?php if ($modele_lettre): ?><span class="puce"><?= e($modele_lettre['nom']) ?></span><?php endif; ?></div>
    <?php if (!$modeles_lettre): ?>
      <p class="rien">Aucun modèle de lettre n'est chargé : chargez votre mise en page HTML, avec ses zones actives, pour composer la lettre.</p>
      <p class="actions"><a class="bouton bouton--petit bouton--sombre" href="<?= e(url('modeles_lettre', ['id' => 'nouveau'])) ?>">Charger un modèle</a> <a class="bouton bouton--petit" href="<?= e(url('modeles_lettre', ['id' => 'nouveau', 'depart' => 1])) ?>">Partir de la mise en page de départ</a></p>
    <?php else: ?>
      <?php if (count($modeles_lettre) > 1 || !$modele_lettre): ?>
      <form method="post" class="actions"><?= champ_csrf() ?><input type="hidden" name="action" value="lettre_modele">
        <label class="sr" for="choix-modele-lettre">Mise en page</label>
        <select id="choix-modele-lettre" name="modele_lettre"><?php foreach ($modeles_lettre as $ml): ?><option value="<?= (int) $ml['id'] ?>"<?= $modele_lettre && (int) $modele_lettre['id'] === (int) $ml['id'] ? ' selected' : '' ?>><?= e($ml['nom']) ?></option><?php endforeach; ?></select>
        <button type="submit" class="bouton bouton--petit"><?= $modele_lettre ? 'Changer de mise en page' : 'Choisir cette mise en page' ?></button></form>
      <?php endif; ?>
      <?php if ($modele_lettre): ?>
      <iframe class="lettre-apercu" title="Aperçu de la lettre" src="<?= e($adresse_apercu) ?>" sandbox></iframe>
      <p class="actions">
        <a class="bouton bouton--petit" href="<?= e($adresse_apercu . '&telecharger=1') ?>"><?= icone('recevoir') ?>Télécharger le HTML</a>
        <button type="button" class="bouton bouton--petit" data-copier-adresse="<?= e($adresse_apercu . '&vue=source') ?>" data-copie="HTML copié"><?= icone('copier') ?>Copier le HTML</button>
        <a class="bouton bouton--petit" href="<?= e($adresse_apercu) ?>" target="_blank" rel="noopener"><?= icone('externe') ?>Ouvrir l'aperçu</a></p>
      <p class="aide">L'aperçu suit l'enregistrement de la fiche et de la composition : l'édito et l'objet (champs de gauche), les concerts cochés, les zones ci-dessous. Collez le HTML dans votre outil d'envoi. Pupitre n'envoie rien.</p>
      <?php $listes = lettre_listes($a, $analyse_lettre['zones']); $libres_zones = array_filter($analyse_lettre['zones'], fn($z, $n) => $z['nature'] === 'libre', ARRAY_FILTER_USE_BOTH);
            $zones_saisies = json_decode((string) ($a['zones'] ?? ''), true)['libres'] ?? []; ?>
      <?php if ($listes || $libres_zones): ?>
      <form method="post" class="composition"><?= champ_csrf() ?><input type="hidden" name="action" value="lettre_zones">
        <?php foreach ($listes as $nom_zone => $liste): ?>
          <fieldset class="champ"><legend><?= e($liste['libelle']) ?> <span class="discret">(<code><?= e($nom_zone) ?></code>)</span></legend>
            <?php if (!$liste['tous']): ?><p class="discret">Rien à y mettre pour l'instant.</p><?php else: ?>
            <ul class="cases">
              <?php foreach ($liste['tous'] as $it): ?>
                <li><input type="hidden" name="zone_vus[<?= e($nom_zone) ?>][]" value="<?= (int) $it['id'] ?>"><label><input type="checkbox" name="zone_gardes[<?= e($nom_zone) ?>][]" value="<?= (int) $it['id'] ?>"<?= in_array((string) $it['id'], $liste['exclus'], true) ? '' : ' checked' ?>>
                  <?= e(implode(' · ', array_filter([$it['date'] ?? '', $it['titre'] ?? $it['media'] ?? '', $it['lieu'] ?? $it['reseau'] ?? ''], 'strlen'))) ?></label></li>
              <?php endforeach; ?>
            </ul><?php endif; ?>
          </fieldset>
        <?php endforeach; ?>
        <?php foreach ($libres_zones as $nom_zone => $z): ?>
          <?= champ_texte('zone_libre[' . $nom_zone . ']', $z['libelle'], (string) ($zones_saisies[$nom_zone] ?? ''), ['lignes' => 4, 'aide' => 'Zone libre de la mise en page. Mêmes marques que l\'édito.']) ?>
        <?php endforeach; ?>
        <div class="actions"><button type="submit" class="bouton bouton--petit bouton--sombre">Enregistrer la composition</button></div>
      </form>
      <?php endif; ?>
      <p class="aide"><a href="<?= e(url('modeles_lettre', ['id' => $modele_lettre['id']])) ?>">Régler ce modèle</a> · <a href="<?= e(url('modeles_lettre')) ?>">Tous les modèles de lettre</a></p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <?php
      $mois_lettre = preg_match('/^lettre-(?:mois|trimestre):(\d{4}-\d{2})$/', (string) ($a['regle'] ?? ''), $mm) ? $mm[1] : null;
      $de_la_lettre = communication_concerts($a['concerts'], $mois_lettre);
      $du_mois = $mois_lettre ? array_values(array_filter($de_la_lettre, fn($x) => $x['du_mois'])) : $de_la_lettre;
      $grandes = $mois_lettre ? array_values(array_filter($de_la_lettre, fn($x) => !$x['du_mois'])) : [];
  ?>
  <div class="carte" id="concerts-lettre">
    <div class="carte__tete"><h2><?= $mois_lettre ? 'Concerts du mois' : 'Concerts de la lettre' ?></h2><span class="carte__compte"><?= count($du_mois) ?></span></div>
    <?php if (!$du_mois): ?><p class="rien">Aucun concert annoncé associé à cette lettre.</p><?php else: ?>
      <div class="champ"><label for="liste-mois" class="sr">Liste des concerts, prête à copier</label><textarea id="liste-mois" rows="<?= min(14, 3 * count($du_mois)) ?>" readonly><?= e(lettre_liste($du_mois)) ?></textarea></div>
      <div class="actions"><button type="button" class="bouton bouton--petit" data-copier="#liste-mois" data-copie="Copié"><?= icone('copier') ?>Copier</button></div>
    <?php endif; ?>
    <?php if ($grandes): ?>
      <h3 style="margin-top:1.2rem">Grandes dates à venir <span class="discret">(concerts « à la une »)</span></h3>
      <div class="champ"><label for="liste-grandes" class="sr">Grandes dates, prêtes à copier</label><textarea id="liste-grandes" rows="<?= min(14, 3 * count($grandes)) ?>" readonly><?= e(lettre_liste($grandes)) ?></textarea></div>
      <div class="actions"><button type="button" class="bouton bouton--petit" data-copier="#liste-grandes" data-copie="Copié"><?= icone('copier') ?>Copier</button></div>
    <?php endif; ?>
    <p class="aide">La liste suit les concerts cochés à gauche, dans l'ordre des dates, avec le lien de chacun vers le site : seuls les concerts annoncés y paraissent. Pour en ajouter ou en retirer, cochez ou décochez, puis enregistrez.</p>
  </div>
  <?php endif; ?>
  <?php if ($a && !$lettre):
      $parties = parties_prenantes($a['concerts']);
      $reseau = $a['canal'];
      $identifiants = [];
      foreach ($parties as $x) if (($x['comptes'][$reseau]['etat'] ?? '') === 'verifie' && $x['comptes'][$reseau]['identifiant'] !== '') $identifiants[] = $x['comptes'][$reseau]['identifiant'];
      $dieses = array_values(array_unique(array_filter(preg_split('/[\s,;]+/', implode(' ', array_column($parties, 'mots_diese'))), fn($m) => $m !== '')));
      $sans = array_filter($parties, fn($x) => !isset($x['comptes'][$reseau]));
  ?>
  <div class="carte" id="identifier">
    <div class="carte__tete"><h2>Comptes à identifier</h2><span class="carte__compte"><?= count($identifiants) ?></span></div>
    <?php if (!$a['concerts']): ?><p class="rien">Associez un concert à cette publication : ses orchestres, sa salle et ses solistes seront proposés ici, avec leur compte sur ce réseau.</p>
    <?php elseif (!$parties): ?><p class="rien">Les concerts associés n'ont pas encore de fiche reliée dans l'annuaire (orchestre, salle, solistes).</p>
    <?php else: ?>
    <ul class="items">
      <?php foreach ($parties as $x): $c = $x['comptes'][$reseau] ?? null; ?>
        <li><span class="en-ligne"><a class="item__titre" href="<?= e(url('fiche', ['id' => $x['id']])) ?>#comptes"><?= e($x['nom']) ?></a> <span class="discret"><?= e(mb_strtolower(CATEGORIES[$x['categorie']] ?? '')) ?></span></span>
          <?php if ($c && $c['etat'] === 'verifie'): ?><span><code><?= e($c['identifiant'] ?: $c['adresse']) ?></code></span>
          <?php elseif ($c): ?><span><code><?= e($c['identifiant'] ?: $c['adresse']) ?></code> <span class="puce puce--alerte">à vérifier avant de l'employer</span></span>
          <?php else: ?><span class="discret">pas de compte <?= e(CANAUX[$reseau][0] ?? 'sur ce réseau') ?> connu<?= $x['comptes'] ? ' (il en a sur ' . e(implode(', ', array_map(fn($r) => RESEAUX_CONNUS[$r] ?? $r, array_keys($x['comptes'])))) . ')' : '' ?></span><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($identifiants || $dieses): ?>
      <div class="champ" style="margin-top:1rem"><label for="identifiants">À coller dans la publication</label><textarea id="identifiants" rows="2" readonly><?= e(trim(implode(' ', $identifiants) . ($dieses ? "\n" . implode(' ', array_map(fn($m) => '#' . ltrim($m, '#'), $dieses)) : ''))) ?></textarea></div>
      <div class="actions"><button type="button" class="bouton bouton--petit" data-copier="#identifiants" data-copie="Copié"><?= icone('copier') ?>Copier</button></div>
    <?php endif; ?>
    <?php if ($sans && peut('annuaire')): ?>
      <form method="post" action="<?= e(url('annuaire')) ?>" class="actions"><?= champ_csrf() ?><input type="hidden" name="action" value="completer">
        <button type="submit" class="bouton bouton--petit"<?= ia_configuree() ? '' : ' disabled title="L\'IA n\'est pas configurée"' ?>><?= icone('ia') ?>Chercher les comptes manquants avec l'IA</button></form>
    <?php endif; ?>
    <p class="aide">Seuls les comptes vérifiés sont donnés à copier. Un compte proposé par l'IA se vérifie sur la fiche, ou depuis le tableau de bord.</p>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <?php if ($a): ?>
  <div class="carte">
    <h2>Concerts concernés</h2>
    <?php if (!$a['concerts']): ?><p class="rien">Aucun concert associé.</p><?php else: ?>
    <ul class="items">
      <?php foreach ($a['concerts'] as $cid): $c = bd_ligne('SELECT id, titre_en FROM concerts WHERE id = ?', [$cid]); if (!$c) continue; ?>
        <li><span class="item__titre"><?= e($c['titre_en']) ?></span><a class="bouton bouton--petit" href="<?= e(url('concert', ['id' => $c['id']])) ?>">Ouvrir</a></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
  <?php $res = (!$lettre && $id) ? publication_resultats((int) $id) : null; ?>
  <?php if ($res): ?>
  <div class="carte" id="resultats">
    <div class="carte__tete"><h2>Résultats <span class="discret">relevés sur <?= e(RESEAUX_SOCIAUX[$res['reseau']] ?? $res['reseau']) ?><?= $res['releve_le'] ? ', le ' . e(date_fr(substr((string) $res['releve_le'], 0, 10))) : '' ?></span></h2></div>
    <ul class="mesures">
      <?php foreach (['impressions' => 'Impressions', 'portee' => 'Portée', 'vues' => 'Vues', 'interactions' => 'Interactions', 'likes' => 'Mentions J\'aime', 'commentaires' => 'Commentaires', 'partages' => 'Partages', 'enregistrements' => 'Enregistrements', 'clics' => 'Clics'] as $k => $lib): if ($res[$k] === null) continue; ?>
        <li><span class="mesures__valeur"><?= e(nombre_lisible((float) $res[$k])) ?></span><span class="mesures__libelle"><?= e($lib) ?></span></li>
      <?php endforeach; ?>
      <?php if ($res['engagement'] !== null): ?><li><span class="mesures__valeur"><?= e(str_replace('.', ',', (string) round((float) $res['engagement'], 2))) ?> %</span><span class="mesures__libelle">Engagement</span></li><?php endif; ?>
    </ul>
    <p class="aide">Mesures lues sur Metricool au dernier relevé (chaque nuit, ou « Relever maintenant » sur l'écran des résultats). Un chiffre absent n'est pas fourni par le réseau.
      <?php if ((string) $res['lien'] !== ''): ?><a href="<?= e($res['lien']) ?>" target="_blank" rel="noopener noreferrer">Voir la publication</a> · <?php endif; ?><a href="<?= e(url('resultats')) ?>">Tous les résultats</a></p>
  </div>
  <?php elseif (!$lettre && $a && $a['statut'] === 'publiee' && isset(RESEAUX_SOCIAUX[$a['canal']])): ?>
  <div class="carte" id="resultats"><h2>Résultats</h2><p class="rien">Pas encore de mesures pour cette publication : elles arrivent au prochain relevé de Metricool, une fois la publication rapprochée de cette action.</p></div>
  <?php endif; ?>
  <div class="carte"><h2>Journal</h2><?= journal_afficher(journal_objet('communication', $id, 12)) ?></div>
  <?php endif; ?>
</div>
</div>
