<?php
/**
 * Inscriptions à la lettre d'information : les adresses venues du formulaire du site (inclus/lettre.php).
 *
 * Une adresse est « à confirmer » tant que le lien reçu par mail n'a pas été cliqué, « confirmée » ensuite (et envoyée
 * à la liste Mailjet réglée dans .env), « désinscrite » quand elle se retire. Ici : la liste, le rattrapage de la liste
 * Mailjet, le renvoi d'un mail de confirmation, la désinscription ou la suppression d'une adresse, l'ajout à la main
 * d'une adresse dont le consentement a été recueilli ailleurs, et l'export en CSV.
 */

defined('PUPITRE') or exit;

$titre = 'Inscriptions à la lettre';
$pretes = inscriptions_pretes();
$statut = isset(INSCRIPTION_STATUTS[recu('statut')]) ? recu('statut') : '';

if (est_post() && $pretes) {
    $action = recu('action');
    $i = recu_entier('id') ? bd_ligne('SELECT * FROM lettre_inscrits WHERE id = ?', [recu_entier('id')]) : null;
    if ($action === 'synchroniser') {
        $n = inscriptions_synchroniser();
        message(inscription_mailjet_configure() ? 'ok' : 'alerte', inscription_mailjet_configure() ? pluriel($n, 'adresse envoyée à la liste Mailjet', 'adresses envoyées à la liste Mailjet') . '.' : 'La liste Mailjet n\'est pas réglée (MAILJET_LISTE_ID dans pupitre/.env).');
    } elseif ($action === 'ajouter') {
        // à la main, par l'équipe : confirmée d'emblée, le consentement a été recueilli ailleurs
        $email = inscription_adresse(recu('email'));
        if ($email === '') message('erreur', 'Vérifiez l\'adresse e-mail.');
        elseif (bd_valeur('SELECT id FROM lettre_inscrits WHERE email = ?', [$email])) message('alerte', 'Cette adresse est déjà connue.');
        else {
            $id = bd_inserer('lettre_inscrits', ['email' => $email, 'langue' => in_array(recu('langue'), ['fr', 'en'], true) ? recu('langue') : 'fr', 'statut' => 'confirmee', 'jeton' => bin2hex(random_bytes(32)),
                'source' => 'pupitre', 'demande_le' => date('Y-m-d H:i:s'), 'confirme_le' => date('Y-m-d H:i:s')]);
            journaliser('creation', 'lettre_inscrit', (int) $id, 'Inscription ajoutée à la main', null, ['consentement' => recu('consentement')]);
            $GLOBALS['donnees_modifiees'] = true;
            inscription_mailjet_pousser(bd_ligne('SELECT * FROM lettre_inscrits WHERE id = ?', [$id]));
            message('ok', 'Adresse ajoutée' . (inscription_mailjet_configure() ? ' et envoyée à la liste Mailjet.' : '.'));
        }
    } elseif ($i && $action === 'renvoyer') {
        if ($i['statut'] === 'a_confirmer') {
            bd_modifier('lettre_inscrits', ['demande_le' => date('Y-m-d H:i:s')], ['id' => $i['id']]);
            $i['demande_le'] = date('Y-m-d H:i:s');
            message(inscription_mail($i) ? 'ok' : 'alerte', inscription_mail_etat());
        }
    } elseif ($i && $action === 'pousser') {
        message(inscription_mailjet_pousser($i) ? 'ok' : 'alerte', inscription_mailjet_configure() ? 'Adresse envoyée à la liste Mailjet.' : 'La liste Mailjet n\'est pas réglée.');
    } elseif ($i && $action === 'desinscrire') {
        inscription_retirer($i);
        message('ok', 'Adresse désinscrite.');
    } elseif ($i && $action === 'supprimer') {
        bd_requete('DELETE FROM lettre_inscrits WHERE id = ?', [$i['id']]);
        journaliser('suppression', 'lettre_inscrit', (int) $i['id'], 'Inscription supprimée', ['statut' => $i['statut']], null);
        $GLOBALS['donnees_modifiees'] = true;
        message('ok', 'Adresse supprimée.');
    }
    rediriger(url('inscrits', array_filter(['statut' => $statut])));
}

/** Ce qu'il faut dire d'un mail de confirmation qu'on vient d'envoyer. */
function inscription_mail_etat(): string
{
    if (env('MAILJET_CLE') === '' || env('MAILJET_SECRET') === '' || env('MAIL_EXPEDITEUR') === '') return 'Mailjet n\'est pas configuré : le mail est écrit dans le journal des mails, pas envoyé.';
    return 'Mail de confirmation renvoyé.';
}

if ($pretes && recu('export') === 'csv') {
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inscrits-lettre-' . date('Ymd') . ($statut !== '' ? '-' . $statut : '') . '.csv"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF" . "email;langue;statut;demande;confirmation;desinscription;mailjet\n";
    foreach (inscriptions_lister($statut) as $l) {
        echo implode(';', [$l['email'], $l['langue'], $l['statut'], $l['demande_le'] ?? $l['cree_le'], $l['confirme_le'] ?? '', $l['desinscrit_le'] ?? '', $l['mailjet_le'] ? 'oui' : ($l['erreur'] !== '' ? 'erreur' : 'non')]) . "\n";
    }
    exit;
}

$liste = inscriptions_lister($statut);
$d = inscriptions_decompte();
$mailjet = inscription_mailjet_configure();
$envoi = env('MAILJET_CLE') !== '' && env('MAILJET_SECRET') !== '' && env('MAIL_EXPEDITEUR') !== '';
?>
<div class="titre">
  <h1>Inscriptions à la lettre</h1>
  <span class="titre__suite"><?= e(pluriel($d['confirmee'], 'adresse confirmée', 'adresses confirmées')) ?></span>
  <div class="titre__actions">
    <?php if ($pretes && $liste): ?><a class="bouton" href="<?= e(url('inscrits', array_filter(['export' => 'csv', 'statut' => $statut]))) ?>"><?= icone('document') ?>Exporter (CSV)</a><?php endif; ?>
    <?php if ($pretes && $mailjet): ?><form method="post" class="en-ligne"><?= champ_csrf() ?><button type="submit" name="action" value="synchroniser" class="bouton">Rattraper la liste Mailjet</button></form><?php endif; ?>
  </div>
</div>
<p class="intro">Les adresses venues du formulaire du site. Une adresse n'est inscrite qu'après le clic sur le lien de confirmation reçu par mail ; elle part alors dans la liste de contacts Mailjet réglée dans <code>pupitre/.env</code> (MAILJET_LISTE_ID). Chaque lettre envoyée depuis Mailjet porte son lien de désinscription ; Pupitre n'envoie pas la lettre lui-même.</p>

<?php if (!$pretes): ?>
  <p class="message message--alerte">La base n'est pas à niveau (migration 018) : les inscriptions ne sont pas encore ouvertes.</p>
<?php else: ?>
<div class="indicateurs">
  <?= indicateur('Confirmées', $d['confirmee'], 'reçoivent la lettre', ['icone' => 'ok', 'lien' => url('inscrits', ['statut' => 'confirmee'])]) ?>
  <?= indicateur('À confirmer', $d['a_confirmer'], 'lien de confirmation pas encore cliqué', ['icone' => 'brouillon', 'lien' => url('inscrits', ['statut' => 'a_confirmer'])]) ?>
  <?= indicateur('Désinscrites', $d['desinscrite'], 'ne reçoivent plus la lettre', ['icone' => 'newsletter', 'lien' => url('inscrits', ['statut' => 'desinscrite'])]) ?>
  <?= indicateur('Dans la liste Mailjet', $d['mailjet'], $mailjet ? ($d['attente_mailjet'] ? pluriel($d['attente_mailjet'], 'confirmée en attente', 'confirmées en attente') : 'à jour') : 'liste non réglée', ['icone' => 'newsletter']) ?>
</div>

<div class="deux">
<div>
  <nav class="onglets" aria-label="Inscriptions par état">
    <a href="<?= e(url('inscrits')) ?>"<?= $statut === '' ? ' aria-current="page"' : '' ?>>Toutes</a>
    <?php foreach (INSCRIPTION_STATUTS as $s => [$libelle]): ?>
      <a href="<?= e(url('inscrits', ['statut' => $s])) ?>"<?= $statut === $s ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="carte__compte"><?= (int) $d[$s] ?></span></a>
    <?php endforeach; ?>
  </nav>
  <?php if (!$liste): ?>
    <div class="carte"><?= etat_vide('newsletter', 'Aucune adresse', $statut === '' ? 'Les inscriptions faites sur le site apparaîtront ici, dès la demande.' : 'Aucune adresse dans cet état.') ?></div>
  <?php else: ?>
  <div class="carte defile"><table class="tableau">
    <thead><tr><th scope="col">Adresse</th><th scope="col">Langue</th><th scope="col">État</th><th scope="col">Mailjet</th><th scope="col"></th></tr></thead>
    <tbody>
    <?php foreach ($liste as $l): [$libelle, $classe] = INSCRIPTION_STATUTS[$l['statut']] ?? [$l['statut'], '']; ?>
      <tr>
        <td><strong><?= e($l['email']) ?></strong><br><span class="discret"><?= e($l['source']) ?> · demandée <?= e(il_y_a($l['demande_le'] ?? $l['cree_le'])) ?></span></td>
        <td><?= e(strtoupper($l['langue'])) ?></td>
        <td><span class="puce <?= e($classe) ?>"><?= e(mb_strtolower($libelle)) ?></span>
          <?php if ($l['confirme_le']): ?><br><span class="discret">confirmée le <?= e(date_fr(substr($l['confirme_le'], 0, 10))) ?></span><?php endif; ?>
          <?php if ($l['desinscrit_le']): ?><br><span class="discret">désinscrite le <?= e(date_fr(substr($l['desinscrit_le'], 0, 10))) ?></span><?php endif; ?></td>
        <td><?php if ($l['statut'] !== 'confirmee'): ?><span class="discret">—</span>
            <?php elseif ($l['mailjet_le']): ?><span class="puce puce--ok">dans la liste</span>
            <?php elseif ($l['erreur'] !== ''): ?><span class="puce puce--alerte">refusée</span><br><span class="discret"><?= e($l['erreur']) ?></span>
            <?php else: ?><span class="puce"><?= $mailjet ? 'en attente' : 'liste non réglée' ?></span><?php endif; ?></td>
        <td><form method="post" class="actions"><?= champ_csrf() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
          <?php if ($l['statut'] === 'a_confirmer'): ?><button type="submit" name="action" value="renvoyer" class="bouton bouton--petit">Renvoyer la confirmation</button><?php endif; ?>
          <?php if ($l['statut'] === 'confirmee' && !$l['mailjet_le'] && $mailjet): ?><button type="submit" name="action" value="pousser" class="bouton bouton--petit">Envoyer à Mailjet</button><?php endif; ?>
          <?php if ($l['statut'] !== 'desinscrite'): ?><button type="submit" name="action" value="desinscrire" class="bouton bouton--petit" data-confirmer="Désinscrire cette adresse ?">Désinscrire</button><?php endif; ?>
          <button type="submit" name="action" value="supprimer" class="bouton bouton--petit bouton--doux" data-confirmer="Supprimer cette adresse de Pupitre ? (Elle n'est pas retirée de la liste Mailjet.)">Supprimer</button>
        </form></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>

<div>
  <form method="post" class="carte">
    <?= champ_csrf() ?><input type="hidden" name="action" value="ajouter">
    <h2>Ajouter une adresse à la main</h2>
    <p class="aide">Pour une personne qui a demandé la lettre autrement (en concert, par mail) : elle est inscrite d'emblée, sans mail de confirmation. Notez où le consentement a été donné.</p>
    <?= champ('email', 'Adresse e-mail', '', ['type' => 'email', 'requis' => true]) ?>
    <div class="colonnes">
      <?= champ_choix('langue', 'Langue', ['fr' => 'Français', 'en' => 'English'], 'fr') ?>
      <?= champ('consentement', 'Consentement recueilli', '', ['indication' => 'en concert le…, par mail du…', 'max' => 190]) ?>
    </div>
    <button type="submit" class="bouton"><?= icone('plus') ?>Ajouter</button>
  </form>

  <div class="carte">
    <h2>Comment ça marche</h2>
    <ul class="items">
      <li><span class="item__titre">1. Le site</span><span class="discret">Le visiteur donne son adresse (formulaire « Restons en contact ») ; elle arrive ici « à confirmer », avec un mail de confirmation.</span></li>
      <li><span class="item__titre">2. La confirmation</span><span class="discret">Le clic sur le lien du mail la rend « confirmée », puis l'envoie à la liste Mailjet. Le lien vaut trente jours.</span></li>
      <li><span class="item__titre">3. La lettre</span><span class="discret">Elle se compose dans Pupitre et s'envoie depuis Mailjet, à cette liste. Chaque lettre porte le lien de désinscription de Mailjet, qui retire l'adresse de la liste ; le lien du mail de confirmation la retire aussi d'ici.</span></li>
    </ul>
    <p class="aide">Envoi des mails : <?= $envoi ? '<span class="puce puce--ok">Mailjet configuré</span>' : '<span class="puce puce--alerte">Mailjet non configuré : les mails sont écrits dans le journal, pas envoyés</span>' ?> · Liste de contacts : <?= $mailjet ? '<span class="puce puce--ok">réglée</span>' : '<span class="puce puce--alerte">MAILJET_LISTE_ID à renseigner dans pupitre/.env</span>' ?></p>
  </div>
</div>
</div>
<?php endif; ?>
