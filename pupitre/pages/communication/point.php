<?php
/**
 * Point de l'équipe : le mail interne qui part à jour et heure fixes vers les membres de l'équipe (les dates des
 * prochains mois, les publications prévues, les points de vigilance). Réglage, aperçu, essai, envoi à la demande.
 * Tout est dans inclus/point_equipe.php. Droit « communication » (pilote, éditeur).
 */

defined('PUPITRE') or exit;

$titre = 'Point de l\'équipe';
$r = point_reglages();
$moi = compte();
$erreurs = [];
$saisie = null;

if (est_post()) {
    $action = recu('action');
    if ($action === 'reglages') {
        [$adresses, $refusees] = point_adresses_lire(recu('destinataires'));
        if ($refusees) $erreurs[] = 'Adresse illisible : ' . implode(', ', array_slice($refusees, 0, 5)) . '. Une adresse par ligne.';
        if (count($adresses) > POINT_DESTINATAIRES_MAX) $erreurs[] = 'Trop de destinataires : ' . POINT_DESTINATAIRES_MAX . ' au plus.';
        $rubriques = array_values(array_intersect(array_keys(POINT_RUBRIQUES), is_array($_POST['rubriques'] ?? null) ? $_POST['rubriques'] : []));
        if (!$rubriques) $erreurs[] = 'Gardez au moins une rubrique.';
        $nouveau = [
            'actif' => recu('actif') === '1',
            'jour' => isset(POINT_JOURS[(int) recu('jour')]) ? (int) recu('jour') : 1,
            'heure' => max(0, min(23, (int) recu('heure'))),
            'mois' => max(1, min(12, (int) recu('mois'))),
            'destinataires' => $adresses,
            'rubriques' => $rubriques,
        ];
        if ($nouveau['actif'] && !$adresses && !$refusees) $erreurs[] = 'Pour programmer l\'envoi, donnez au moins un destinataire.';
        if (!$erreurs) {
            reglage_ecrire('point_equipe', json_encode($nouveau, JSON_UNESCAPED_UNICODE));
            journaliser('modification', 'reglages', null, 'Point de l\'équipe : réglage',
                ['actif' => $r['actif'] ? 'oui' : 'non', 'jour' => POINT_JOURS[$r['jour']], 'heure' => $r['heure'], 'mois' => $r['mois'], 'destinataires' => count($r['destinataires']), 'rubriques' => implode(', ', $r['rubriques'])],
                ['actif' => $nouveau['actif'] ? 'oui' : 'non', 'jour' => POINT_JOURS[$nouveau['jour']], 'heure' => $nouveau['heure'], 'mois' => $nouveau['mois'], 'destinataires' => count($adresses), 'rubriques' => implode(', ', $rubriques)]);
            message('ok', $nouveau['actif'] ? 'Enregistré. Le point partira chaque ' . POINT_JOURS[$nouveau['jour']] . ', à partir de ' . $nouveau['heure'] . ' h, vers ' . pluriel(count($adresses), 'destinataire', 'destinataires') . '.' : 'Enregistré. L\'envoi programmé est arrêté.');
            rediriger(url('point'));
        }
        $saisie = $nouveau + ['texte' => recu('destinataires')];
    } elseif ($action === 'textes') {
        // les textes du mail : saisis ici, gardés en mémoire (inclus/mails_textes.php)
        $textes_recus = is_array($_POST['textes'] ?? null) ? $_POST['textes'] : [];
        $erreurs = mail_textes_enregistrer('point', 'fr', $textes_recus);
        if (!$erreurs) {
            message('ok', 'Textes enregistrés : ils serviront à chaque envoi du point, jusqu\'à ce que vous les changiez.');
            rediriger(url('point') . '#textes');
        }
    } elseif ($action === 'textes_origine') {
        mail_textes_reprendre('point', 'fr');
        message('ok', 'Le point a repris ses textes d\'origine.');
        rediriger(url('point') . '#textes');
    } elseif ($action === 'essai') {
        $b = point_envoyer([$moi['email']]);
        message($b['envoyes'] ? 'ok' : 'alerte', $b['envoyes'] ? 'Un essai vient de partir vers ' . $moi['email'] . '.' : 'L\'essai n\'est pas parti : les mails ne sont pas configurés sur ce poste, ou votre adresse est une adresse d\'essai. Le message est dans stockage/journaux/mails.log.');
        rediriger(url('point'));
    } elseif ($action === 'envoyer') {
        if (!$r['destinataires']) message('erreur', 'Aucun destinataire : enregistrez d\'abord la liste.');
        else {
            $b = point_envoyer();
            journaliser('envoi', 'point', null, 'Point de l\'équipe : envoi à la demande', null, $b);
            message($b['envoyes'] ? 'ok' : 'alerte', ucfirst(pluriel($b['envoyes'], 'message parti', 'messages partis')) . ' sur ' . $b['adresses'] . ($b['echecs'] ? ' ; ' . $b['echecs'] . ' en échec ou non envoyés (voir Courrier › Envois).' : '.'));
        }
        rediriger(url('point'));
    }
}

$textes_recus = $textes_recus ?? null;
$f = $saisie ?? $r;
$d = point_donnees($f);
$prochain = point_prochain($r);
$dernier_tour = (int) reglage('travaux_le');
$tour_recent = $dernier_tour > time() - 3600;
$n_dates = array_sum(array_map('count', $d['dates']));
?>
<div class="titre">
  <h1>Point de l'équipe</h1>
  <span class="titre__suite">
    <?php if ($r['actif'] && $r['destinataires']): ?><span class="puce puce--ok">programmé</span> chaque <?= e(POINT_JOURS[$r['jour']]) ?>, <?= (int) $r['heure'] ?> h · <?= e(pluriel(count($r['destinataires']), 'destinataire', 'destinataires')) ?>
    <?php else: ?><span class="puce puce--alerte">non programmé</span><?php endif; ?>
  </span>
</div>
<p class="intro">Un mail interne, envoyé à jour et heure fixes aux membres de l'équipe : les dates des prochains mois, les publications prévues dans la semaine, les points de vigilance. Il nomme aussi les concerts qui ne sont pas encore publics (« à valider », « sous embargo ») et les dates masquées : ne le destinez qu'à l'équipe. Les rubriques et leurs données viennent de Pupitre ; tout le reste du message (objet, titre, textes) se saisit ici et reste en mémoire.</p>

<?php if ($erreurs): ?><ul class="erreurs" role="alert"><?php foreach ($erreurs as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul><?php endif; ?>

<?php if ($r['actif'] && !$tour_recent): ?>
  <p class="message message--alerte">Les tâches de fond n'ont pas tourné depuis plus d'une heure<?= $dernier_tour ? ' (dernier tour : ' . e(horodatage_fr(date('Y-m-d H:i:s', $dernier_tour))) . ')' : '' ?>. L'envoi programmé en dépend : sans elles, le point ne part pas. Voir Administration › Réglages, « Ce poste ».</p>
<?php endif; ?>
<?php if (!env('MAILJET_CLE') || !env('MAIL_EXPEDITEUR')): ?>
  <p class="message message--alerte">Les mails ne sont pas configurés sur ce poste : rien ne part, les messages sont écrits dans stockage/journaux/mails.log.</p>
<?php endif; ?>

<div class="deux deux--apercu">
<div>
  <form method="post" class="carte">
    <?= champ_csrf() ?><input type="hidden" name="action" value="reglages">
    <h2>Envoi programmé</h2>
    <?= champ_case('actif', 'Envoyer le point chaque semaine', !empty($f['actif']), ['aide' => $prochain !== '' ? 'Prochain envoi : ' . $prochain . '.' : 'Décoché : rien ne part tout seul ; l\'envoi à la demande reste possible.']) ?>
    <div class="colonnes">
      <?= champ_choix('jour', 'Jour', POINT_JOURS, (int) $f['jour']) ?>
      <?= champ_choix('heure', 'À partir de', array_combine(range(0, 23), array_map(fn($h) => $h . ' h', range(0, 23))), (int) $f['heure'], ['aide' => 'Le point part au premier tour des tâches de fond après cette heure.']) ?>
      <?= champ_choix('mois', 'Dates sur', array_combine(range(1, 12), array_map(fn($m) => pluriel($m, 'mois', 'mois'), range(1, 12))), (int) $f['mois']) ?>
    </div>
    <fieldset class="champ"><legend>Rubriques</legend>
      <?php foreach (POINT_RUBRIQUES as $cle => $libelle): ?>
        <label class="en-ligne"><input type="checkbox" name="rubriques[]" value="<?= e($cle) ?>"<?= in_array($cle, $f['rubriques'], true) ? ' checked' : '' ?>> <?= e($libelle) ?></label><br>
      <?php endforeach; ?>
    </fieldset>
    <?= champ_texte('destinataires', 'Destinataires', $saisie['texte'] ?? implode("\n", $r['destinataires']), ['lignes' => 7, 'aide' => 'Une adresse par ligne, ' . POINT_DESTINATAIRES_MAX . ' au plus. Chacun reçoit son propre message : personne ne voit les adresses des autres.']) ?>
    <div class="actions actions--bas"><button type="submit" class="bouton bouton--plein">Enregistrer</button></div>
  </form>

  <form method="post" class="carte" id="textes">
    <?= champ_csrf() ?>
    <h2>Textes du mail</h2>
    <p class="aide aide--haut">Ce que vous écrivez ici part dans chaque point, jusqu'à ce que vous le changiez. Un champ laissé vide n'écrit rien dans le message.</p>
    <?= mail_textes_champs('point', 'fr', $textes_recus) ?>
    <div class="actions">
      <button type="submit" name="action" value="textes" class="bouton bouton--plein">Enregistrer les textes</button>
      <?php if (mail_texte_saisi('point', 'fr')): ?><button type="submit" name="action" value="textes_origine" class="bouton bouton--doux" data-confirmer="Reprendre les textes d'origine du point ? Ceux que vous avez saisis seront remplacés.">Reprendre les textes d'origine</button><?php endif; ?>
    </div>
  </form>

  <div class="carte">
    <h2>Envoyer maintenant</h2>
    <p class="aide aide--haut">L'essai ne part que vers vous. L'envoi à la demande part vers toute la liste enregistrée, sans changer l'envoi programmé.</p>
    <div class="actions">
      <form method="post"><?= champ_csrf() ?><button type="submit" name="action" value="essai" class="bouton">M'envoyer un essai (<?= e($moi['email']) ?>)</button></form>
      <form method="post"><?= champ_csrf() ?><button type="submit" name="action" value="envoyer" class="bouton bouton--doux"<?= $r['destinataires'] ? '' : ' disabled' ?> data-confirmer="Envoyer le point maintenant à <?= e(pluriel(count($r['destinataires']), 'destinataire', 'destinataires')) ?> ?">Envoyer à toute la liste</button></form>
    </div>
  </div>
</div>

<div>
  <div class="carte">
    <div class="carte__tete"><h2>Aperçu <span class="discret">ce qui partirait aujourd'hui</span></h2></div>
    <p class="aide aide--haut">Objet : « <?= e(point_sujet($d)) ?> ». <?= e(ucfirst(pluriel($n_dates, 'date', 'dates'))) ?> du <?= e(date_fr($d['du'])) ?> au <?= e(date_fr($d['au'])) ?>.</p>
    <?php $tp = point_textes($d); $lien_p = adresse_pupitre() !== '' ? adresse_pupitre() . '/index.php' : ''; ?>
    <iframe class="lettre-apercu" style="height:56rem" title="Aperçu du point de l'équipe" sandbox="allow-same-origin" srcdoc="<?= e(mail_gabarit($tp['titre'], $tp['texte'], ['corps_html' => point_html($d), 'fin' => $tp['fin'] ?? '', 'bouton' => $lien_p !== '' && $tp['bouton'] !== '' ? [$tp['bouton'], $lien_p] : null])) ?>"></iframe>
  </div>
</div>
</div>
