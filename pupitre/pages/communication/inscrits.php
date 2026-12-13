<?php
/**
 * Inscriptions à la lettre d'information : les adresses venues du formulaire du site (inclus/lettre.php).
 *
 * Depuis le 02/12/2026, une adresse donnée sur le site est inscrite aussitôt : « confirmée », envoyée à la liste
 * Mailjet réglée dans .env, et prévenue par un mail de confirmation dont l'issue se lit ici (envoyé, en échec, non
 * envoyé). Elle devient « désinscrite » quand elle se retire. « À confirmer » ne concerne plus que les demandes
 * d'avant, faites au temps de la double confirmation : leur lien vaut toujours, et l'on peut les confirmer d'ici.
 * Ici : la liste, le rattrapage de la liste Mailjet, le renvoi du mail de confirmation, la confirmation à la main
 * d'une ancienne demande, la désinscription ou la suppression d'une adresse, l'ajout à la main d'une adresse dont
 * le consentement a été recueilli ailleurs, et l'export en CSV.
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
        message(inscription_mailjet_configure() ? 'ok' : 'alerte', inscription_mailjet_configure() ? pluriel($n, 'adresse envoyée à la liste Mailjet', 'adresses envoyées à la liste Mailjet') . (mails_mode() === 'test' ? ' (liste de test).' : '.') : inscription_liste_manque());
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
        // le mail de confirmation d'une inscription : « votre inscription est enregistrée », avec le lien de désinscription
        if ($i['statut'] === 'confirmee') message(inscription_mail($i, 'bienvenue') ? 'ok' : 'alerte', inscription_mail_etat());
    } elseif ($i && $action === 'confirmer') {
        // une demande d'avant le 02/12/2026, restée « à confirmer » : inscrite d'ici, comme si son lien avait été cliqué
        if ($i['statut'] === 'a_confirmer') {
            bd_modifier('lettre_inscrits', ['statut' => 'confirmee', 'confirme_le' => date('Y-m-d H:i:s'), 'desinscrit_le' => null], ['id' => $i['id']]);
            journaliser('statut', 'lettre_inscrit', (int) $i['id'], 'Inscription à la lettre confirmée à la main', ['statut' => $i['statut']], ['statut' => 'confirmee']);
            $GLOBALS['donnees_modifiees'] = true;
            $i = bd_ligne('SELECT * FROM lettre_inscrits WHERE id = ?', [$i['id']]);
            inscription_mailjet_pousser($i);
            inscription_mail($i, 'bienvenue');
            message('ok', 'Adresse inscrite' . (inscription_mailjet_configure() ? ', envoyée à la liste Mailjet' : '') . ' et prévenue par mail.');
        }
    } elseif ($i && $action === 'pousser') {
        $pousse = inscription_mailjet_pousser($i);
        message($pousse ? 'ok' : 'alerte', !inscription_mailjet_configure() ? inscription_liste_manque()
            : ($pousse ? (mails_mode() === 'test' ? 'Adresse envoyée à la liste de test.' : 'Adresse envoyée à la liste des abonnés.') : 'Mailjet n\'a pas pris cette adresse : la raison est notée sur sa ligne.'));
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
    return 'Mail de confirmation envoyé.';
}

if ($pretes && recu('export') === 'csv') {
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inscrits-lettre-' . date('Ymd') . ($statut !== '' ? '-' . $statut : '') . '.csv"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF" . "email;langue;statut;demande;confirmation;desinscription;mailjet;mail\n";
    foreach (inscriptions_lister($statut) as $l) {
        echo implode(';', [$l['email'], $l['langue'], $l['statut'], $l['demande_le'] ?? $l['cree_le'], $l['confirme_le'] ?? '', $l['desinscrit_le'] ?? '', $l['mailjet_le'] ? 'oui' : ($l['erreur'] !== '' ? 'erreur' : 'non'), (string) ($l['mail_etat'] ?? '')]) . "\n";
    }
    exit;
}

$liste = inscriptions_lister($statut);
$d = inscriptions_decompte();
$mailjet = inscription_mailjet_configure();
$mode_test = mails_mode() === 'test';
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
<?php if ($mode_test): ?>
  <div class="bandeau"><div class="bandeau__textes"><span class="libelle">Mode test</span><span class="bandeau__titre">Les mails sont en mode test : une adresse donnée sur le site entre dans la liste de test, pas dans celle des abonnés.</span></div>
    <?php if (peut('reglages')): ?><a class="bouton bouton--sombre" href="<?= e(url('reglages')) ?>#mailjet-lettre">Revenir au mode réel</a><?php endif; ?></div>
<?php endif; ?>
<p class="intro">Les adresses venues du formulaire du site. Une adresse est inscrite dès qu'elle est donnée : elle part dans la liste de contacts Mailjet (celle des abonnés, <code>MAILJET_LISTE_ID</code> ; en mode test, la liste de test) et reçoit un mail de confirmation, avec son lien de désinscription. Chaque lettre envoyée depuis Mailjet porte aussi le sien ; Pupitre n'envoie pas la lettre lui-même.</p>

<?php if (!$pretes): ?>
  <p class="message message--alerte">La base n'est pas à niveau (migration 018) : les inscriptions ne sont pas encore ouvertes.</p>
<?php else: ?>
<div class="indicateurs">
  <?= indicateur('Confirmées', $d['confirmee'], 'reçoivent la lettre', ['icone' => 'ok', 'lien' => url('inscrits', ['statut' => 'confirmee'])]) ?>
  <?php if ($d['a_confirmer']): ?><?= indicateur('À confirmer', $d['a_confirmer'], 'demandes d\'avant le 02/12, lien non cliqué', ['icone' => 'brouillon', 'lien' => url('inscrits', ['statut' => 'a_confirmer'])]) ?><?php endif; ?>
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
    <thead><tr><th scope="col">Adresse</th><th scope="col">Langue</th><th scope="col">État</th><th scope="col">Mail de confirmation</th><th scope="col">Liste Mailjet</th><th scope="col"></th></tr></thead>
    <tbody>
    <?php foreach ($liste as $l): [$libelle, $classe] = INSCRIPTION_STATUTS[$l['statut']] ?? [$l['statut'], '']; ?>
      <tr>
        <td><strong><?= e($l['email']) ?></strong><br><span class="discret"><?= e($l['source']) ?> · demandée <?= e(il_y_a($l['demande_le'] ?? $l['cree_le'])) ?></span></td>
        <td><?= e(strtoupper($l['langue'])) ?></td>
        <td><span class="puce <?= e($classe) ?>"><?= e(mb_strtolower($libelle)) ?></span>
          <?php if ($l['confirme_le']): ?><br><span class="discret">confirmée le <?= e(date_fr(substr($l['confirme_le'], 0, 10))) ?></span><?php endif; ?>
          <?php if ($l['desinscrit_le']): ?><br><span class="discret">désinscrite le <?= e(date_fr(substr($l['desinscrit_le'], 0, 10))) ?></span><?php endif; ?></td>
        <td><?php $me = (string) ($l['mail_etat'] ?? ''); if (isset(INSCRIPTION_MAILS[$me])): ?><span class="puce <?= e(INSCRIPTION_MAILS[$me][1]) ?>"><?= e(INSCRIPTION_MAILS[$me][0]) ?></span><?php if (!empty($l['mail_le'])): ?><br><span class="discret"><?= e(il_y_a($l['mail_le'])) ?></span><?php endif; ?>
            <?php else: ?><span class="discret">—</span><?php endif; ?></td>
        <td><?php if ($l['statut'] !== 'confirmee'): ?><span class="discret">—</span>
            <?php elseif ($l['mailjet_le']): $ou = inscription_ou($l); $en_test = $ou === 'test' || ($ou === 'ici' && $mode_test); ?><span class="puce <?= $en_test ? 'puce--alerte' : 'puce--ok' ?>"><?= $en_test ? 'dans la liste de test' : 'dans la liste' ?></span>
            <?php elseif ($l['erreur'] !== ''): ?><span class="puce puce--alerte">refusée</span><br><span class="discret"><?= e($l['erreur']) ?></span>
            <?php else: ?><span class="puce"><?= $mailjet ? 'en attente' : 'liste non réglée' ?></span><?php endif; ?></td>
        <td><form method="post" class="actions"><?= champ_csrf() ?><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
          <?php if ($l['statut'] === 'a_confirmer'): ?><button type="submit" name="action" value="confirmer" class="bouton bouton--petit bouton--doux" title="Demande d'avant le 02/12/2026 : l'inscrire sans attendre le clic sur son lien">Inscrire</button><?php endif; ?>
          <?php if ($l['statut'] === 'confirmee'): ?><button type="submit" name="action" value="renvoyer" class="bouton bouton--petit">Renvoyer le mail</button><?php endif; ?>
          <?php if ($l['statut'] === 'confirmee' && !$l['mailjet_le'] && $mailjet): ?><button type="submit" name="action" value="pousser" class="bouton bouton--petit">Envoyer à Mailjet</button>
          <?php elseif ($l['statut'] === 'confirmee' && $mailjet && !$mode_test && inscription_ou($l) === 'test'): ?><button type="submit" name="action" value="pousser" class="bouton bouton--petit" title="Cette adresse s'est inscrite pendant un essai : elle n'est que dans la liste de test" data-confirmer="Ajouter cette adresse à la liste des abonnés ? Elle recevra la lettre.">Envoyer aux abonnés</button><?php endif; ?>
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
      <li><span class="item__titre">1. Le site</span><span class="discret">Le visiteur donne son adresse (formulaire « Restons en contact ») : elle est inscrite aussitôt et paraît ici « confirmée ».</span></li>
      <li><span class="item__titre">2. La liste et le mail</span><span class="discret">Elle part dans la liste Mailjet, et reçoit un mail de confirmation (« votre inscription est enregistrée ») avec son lien de désinscription. Ce tableau dit si le mail est parti.</span></li>
      <li><span class="item__titre">3. La lettre</span><span class="discret">Elle se compose dans Pupitre et s'envoie depuis Mailjet, à cette liste. Chaque lettre porte le lien de désinscription de Mailjet, qui retire l'adresse de la liste ; le lien du mail de confirmation la retire aussi d'ici.</span></li>
      <li><span class="item__titre">Une demande ne paraît pas ici ?</span><span class="discret">Le journal <code>stockage/journaux/lettre.log</code> note chaque demande écartée (piège à robots rempli, trop de demandes depuis la même connexion) et chaque échec.</span></li>
    </ul>
    <p class="aide">Envoi des mails : <?= $envoi ? '<span class="puce puce--ok">Mailjet configuré</span>' : '<span class="puce puce--alerte">Mailjet non configuré : les mails sont écrits dans le journal, pas envoyés</span>' ?> · Liste de contacts : <?= $mailjet ? ($mode_test ? '<span class="puce puce--alerte">liste de test</span>' : '<span class="puce puce--ok">réglée</span>') : '<span class="puce puce--alerte">' . e($mode_test ? 'liste de test à choisir dans les réglages' : 'MAILJET_LISTE_ID à renseigner dans pupitre/.env') . '</span>' ?></p>
  </div>
</div>
</div>
<?php endif; ?>
