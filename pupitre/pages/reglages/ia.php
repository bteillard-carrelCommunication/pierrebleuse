<?php
/**
 * Consommation de l'IA (pilote) : les appels du mois, par service et par modèle, les jetons, les recherches sur le web,
 * le coût estimé d'après les tarifs saisis ici, un budget mensuel facultatif. Les douze derniers mois. Export CSV.
 *
 * Réservé au droit « reglages » (pilote) : la page, ses totaux et l'export. Les calculs sont dans inclus/ia_conso.php.
 * Ni le contenu envoyé à l'IA ni ses réponses ne sont conservés : il n'y a ici que des comptes.
 */

defined('PUPITRE') or exit;

$titre = 'Consommation de l\'IA';
$mois = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', recu('mois')) ? recu('mois') : date('Y-m');

if (est_post() && recu('action') === 'tarifs') {
    $avant = ia_tarifs();
    $modeles = [];
    foreach (is_array($_POST['tarif'] ?? null) ? $_POST['tarif'] : [] as $m => $p) {
        $m = mb_substr(trim((string) $m), 0, 80);
        if ($m === '' || !is_array($p)) continue;
        $entree = ia_prix_lire((string) ($p['entree'] ?? ''));
        $sortie = ia_prix_lire((string) ($p['sortie'] ?? ''));
        if ($entree > 0 || $sortie > 0) $modeles[$m] = ['entree' => $entree, 'sortie' => $sortie];
    }
    $apres = ['devise' => mb_substr(trim(recu('devise')), 0, 4) ?: '$', 'recherche' => ia_prix_lire(recu('recherche')), 'budget' => ia_prix_lire(recu('budget')), 'modeles' => $modeles];
    reglage_ecrire('ia_tarifs', json_encode($apres, JSON_UNESCAPED_UNICODE));
    journaliser('modification', 'reglages', null, 'Consommation de l\'IA : tarifs et budget', ['tarifs' => json_encode($avant, JSON_UNESCAPED_UNICODE)], ['tarifs' => json_encode($apres, JSON_UNESCAPED_UNICODE)]);
    message('ok', 'Tarifs enregistrés. Les coûts affichés sont recalculés, mois passés compris.');
    rediriger(url('ia', ['mois' => $mois]) . '#tarifs');
}

// export CSV du mois : une ligne par appel, sans aucun contenu (la table n'en garde pas)
if (recu('export') === 'csv') {
    $debut = $mois . '-01 00:00:00';
    $fin = date('Y-m-d H:i:s', strtotime($debut . ' +1 month'));
    $rech = ia_recherches_notees() ? 'recherches' : '0 AS recherches';
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="consommation-ia-' . $mois . '.csv"');
    $s = fopen('php://output', 'w');
    fwrite($s, "\xEF\xBB\xBF");
    fputcsv($s, ['date', 'service', 'modele', 'jetons_lus', 'jetons_ecrits', 'recherches', 'duree_s', 'resultat', 'erreur'], ';', '"', '');
    foreach (bd_lignes("SELECT cree_le, objet, modele, jetons_entree, jetons_sortie, $rech, duree_ms, resultat, erreur FROM appels_ia WHERE cree_le >= ? AND cree_le < ? ORDER BY id", [$debut, $fin]) as $a) {
        fputcsv($s, [$a['cree_le'], $a['objet'], $a['modele'], (int) $a['jetons_entree'], (int) $a['jetons_sortie'], (int) $a['recherches'], str_replace('.', ',', (string) round($a['duree_ms'] / 1000, 1)), $a['resultat'], $a['erreur']], ';', '"', '');
    }
    exit;
}

$c = ia_conso($mois);
$t = $c['total'];
$tarifs = ia_tarifs();
$devise = $tarifs['devise'];
$annee = ia_conso_annee();
$mois_connus = ia_conso_mois_connus();
$chiffre = (bool) $tarifs['modeles'];
$max_annee = max(1, ...array_map(fn($m) => $m['entree'] + $m['sortie'], array_values($annee)));
$max_jour = max(1, ...array_map(fn($j) => $j['entree'] + $j['sortie'], array_values($c['jours']) ?: [['entree' => 0, 'sortie' => 0]]));
$part = fn(int $n, int $total) => $total > 0 ? str_replace('.', ',', (string) round(100 * $n / $total)) . ' %' : '—';
$duree = fn(int $ms, int $appels) => $appels > 0 ? str_replace('.', ',', (string) round($ms / 1000 / $appels, 1)) . ' s' : '—';
$ligne = function (string $nom, array $x) use ($t, $devise, $chiffre, $part, $duree): string {
    return '<tr><th scope="row" class="tableau__principal">' . e($nom) . '</th>'
        . '<td class="nombre">' . (int) $x['appels'] . ($x['appels'] > $x['reussis'] ? ' <span class="puce puce--erreur" title="appels en échec, refusés ou coupés">' . ($x['appels'] - $x['reussis']) . ' en échec</span>' : '') . '</td>'
        . '<td class="nombre">' . e(ia_jetons_lisibles((int) $x['entree'])) . '</td><td class="nombre">' . e(ia_jetons_lisibles((int) $x['sortie'])) . '</td>'
        . '<td class="nombre">' . ((int) $x['recherches'] ?: '<span class="discret">—</span>') . '</td>'
        . '<td class="nombre">' . e($part((int) $x['entree'] + (int) $x['sortie'], (int) $t['entree'] + (int) $t['sortie'])) . '</td>'
        . '<td class="nombre">' . e($duree((int) $x['duree'], (int) $x['appels'])) . '</td>'
        . ($chiffre ? '<td class="nombre insecable">' . ($x['cout'] === null ? '<span class="discret" title="modèle sans tarif saisi">non chiffré</span>' : e(ia_montant($x['cout'], $devise))) . ($x['sans_tarif'] && $x['cout'] !== null ? ' <span class="discret" title="s\'y ajoutent des appels d\'un modèle sans tarif saisi, non chiffrés">+ ' . (int) $x['sans_tarif'] . '</span>' : '') . '</td>' : '')
        . '</tr>';
};
?>
<div class="titre">
  <h1>Consommation de l'IA</h1>
  <span class="titre__suite"><?= e(mois_fr($mois)) ?> · <?= e(pluriel((int) $t['appels'], 'appel', 'appels')) ?></span>
  <div class="titre__actions"><a class="bouton" href="<?= e(url('ia', ['mois' => $mois, 'export' => 'csv'])) ?>">Exporter le mois (CSV)</a></div>
</div>
<p class="intro">Ce que Pupitre a demandé à l'IA : nombre d'appels, jetons lus et écrits, recherches sur le web, par service et par modèle. Ni les documents envoyés ni les réponses ne sont conservés. Cet écran n'est visible que des pilotes.<?= ia_configuree() ? '' : ' L\'IA n\'est pas configurée sur ce poste : aucune consommation nouvelle.' ?></p>

<form method="get" class="filtres">
  <input type="hidden" name="page" value="ia">
  <?= champ_choix('mois', 'Mois', array_combine($mois_connus, array_map('mois_fr', $mois_connus)), $mois) ?>
  <button type="submit" class="bouton">Afficher</button>
</form>

<div class="tuiles">
  <?= tuile('journal', 'Appels', $t['appels'] > $t['reussis'] ? 'dont ' . ($t['appels'] - $t['reussis']) . ' en échec' : 'tous ont abouti', ['chiffre' => (int) $t['appels'], 'classe' => 'tuile--calme']) ?>
  <?= tuile('journal', 'Jetons lus', 'ce que Pupitre envoie', ['chiffre' => ia_jetons_lisibles((int) $t['entree']), 'classe' => 'tuile--calme']) ?>
  <?= tuile('journal', 'Jetons écrits', 'ce que l\'IA répond', ['chiffre' => ia_jetons_lisibles((int) $t['sortie']), 'classe' => 'tuile--calme']) ?>
  <?php if ($chiffre): ?>
    <?= tuile('journal', 'Coût estimé', $t['sans_tarif'] ? 'hors ' . pluriel((int) $t['sans_tarif'], 'appel', 'appels') . ' sans tarif' : 'd\'après les tarifs saisis', ['chiffre' => ia_montant((float) $t['cout'], $devise), 'classe' => 'tuile--actions']) ?>
  <?php else: ?>
    <?= tuile('journal', 'Recherches sur le web', 'coût non estimé : saisir les tarifs', ['lien' => '#tarifs', 'chiffre' => (int) $t['recherches'], 'classe' => 'tuile--calme']) ?>
  <?php endif; ?>
</div>

<?php if ($chiffre && $tarifs['budget'] > 0): $pc = (int) round(100 * (float) $t['cout'] / $tarifs['budget']); ?>
<div class="carte">
  <div class="jauge<?= $pc < 80 ? ' jauge--ok' : '' ?>">
    <div class="jauge__tete"><span>Budget de <?= e(mois_fr($mois)) ?> : <?= e(ia_montant((float) $t['cout'], $devise)) ?> sur <?= e(ia_montant($tarifs['budget'], $devise)) ?></span><strong><?= $pc ?> %</strong></div>
    <div class="jauge__piste"><span style="width: <?= min(100, max(0, $pc)) ?>%"></span></div>
  </div>
  <?php if ($pc >= 100): ?><p class="message message--alerte">Le budget du mois est dépassé. Pupitre ne bloque rien : c'est un repère. Pour limiter la dépense, voir « Réduire la consommation » plus bas.</p>
  <?php elseif ($pc >= 80): ?><p class="aide">Plus de 80 % du budget du mois est consommé.</p><?php endif; ?>
</div>
<?php endif; ?>

<?php if (!$t['appels']): ?>
  <div class="carte vide"><p>Aucun appel à l'IA en <?= e(mois_fr($mois)) ?>.</p></div>
<?php else: ?>
<div class="carte">
  <div class="carte__tete"><h2>Par service</h2></div>
  <div class="tableau-defile"><table class="tableau tableau--serre">
    <thead><tr><th>Service</th><th>Appels</th><th>Jetons lus</th><th>Jetons écrits</th><th>Recherches</th><th>Part du mois</th><th>Durée moyenne</th><?= $chiffre ? '<th>Coût estimé</th>' : '' ?></tr></thead>
    <tbody><?php foreach ($c['services'] as $nom => $x) echo $ligne($nom, $x); ?></tbody>
  </table></div>
</div>

<div class="carte">
  <div class="carte__tete"><h2>Par modèle</h2></div>
  <div class="tableau-defile"><table class="tableau tableau--serre">
    <thead><tr><th>Modèle</th><th>Appels</th><th>Jetons lus</th><th>Jetons écrits</th><th>Recherches</th><th>Part du mois</th><th>Durée moyenne</th><?= $chiffre ? '<th>Coût estimé</th>' : '' ?></tr></thead>
    <tbody><?php foreach ($c['modeles'] as $nom => $x) echo $ligne($nom, $x); ?></tbody>
  </table></div>
</div>

<div class="carte">
  <div class="carte__tete"><h2>Jour par jour</h2></div>
  <div class="tableau-defile"><table class="tableau tableau--serre">
    <thead><tr><th>Jour</th><th>Appels</th><th>Jetons (lus + écrits)</th><th><span class="sr">Proportion</span></th><?= $chiffre ? '<th>Coût estimé</th>' : '' ?></tr></thead>
    <tbody><?php foreach ($c['jours'] as $jour => $x): $n = (int) $x['entree'] + (int) $x['sortie']; ?>
      <tr><th scope="row"><?= e(date_fr($jour)) ?></th><td class="nombre"><?= (int) $x['appels'] ?></td><td class="nombre"><?= e(ia_jetons_lisibles($n)) ?></td>
        <td style="min-width: 8rem"><div class="jauge__piste" aria-hidden="true"><span style="width: <?= max(1, (int) round(100 * $n / $max_jour)) ?>%"></span></div></td>
        <?= $chiffre ? '<td class="nombre">' . e(ia_montant($x['cout'], $devise)) . '</td>' : '' ?></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</div>
<?php endif; ?>

<?php if ($c['erreurs']): ?>
<div class="carte">
  <div class="carte__tete"><h2>Appels qui n'ont pas abouti <span class="discret">les quinze derniers du mois</span></h2></div>
  <div class="tableau-defile"><table class="tableau tableau--serre">
    <thead><tr><th>Quand</th><th>Service</th><th>Modèle</th><th>Issue</th></tr></thead>
    <tbody><?php foreach ($c['erreurs'] as $a): ?>
      <tr><td class="nombre"><?= e(horodatage_fr($a['cree_le'])) ?></td><td><?= e($a['objet']) ?></td><td class="insecable"><?= e($a['modele']) ?></td>
        <td><span class="puce puce--erreur"><?= e($a['resultat']) ?></span> <span class="discret"><?= e($a['erreur']) ?></span></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</div>
<?php endif; ?>

<div class="carte">
  <div class="carte__tete"><h2>Les douze derniers mois</h2></div>
  <div class="tableau-defile"><table class="tableau tableau--serre">
    <thead><tr><th>Mois</th><th>Appels</th><th>Jetons lus</th><th>Jetons écrits</th><th>Recherches</th><th><span class="sr">Proportion</span></th><?= $chiffre ? '<th>Coût estimé</th>' : '' ?></tr></thead>
    <tbody><?php foreach (array_reverse($annee, true) as $m => $x): $n = (int) $x['entree'] + (int) $x['sortie']; ?>
      <tr<?= $x['appels'] ? '' : ' class="passee"' ?>><th scope="row"><a href="<?= e(url('ia', ['mois' => $m])) ?>"><?= e(mois_fr($m)) ?></a></th><td class="nombre"><?= (int) $x['appels'] ?></td>
        <td class="nombre"><?= e(ia_jetons_lisibles((int) $x['entree'])) ?></td><td class="nombre"><?= e(ia_jetons_lisibles((int) $x['sortie'])) ?></td><td class="nombre"><?= (int) $x['recherches'] ?: '<span class="discret">—</span>' ?></td>
        <td style="min-width: 8rem"><div class="jauge__piste" aria-hidden="true"><span style="width: <?= $n ? max(1, (int) round(100 * $n / $max_annee)) : 0 ?>%"></span></div></td>
        <?= $chiffre ? '<td class="nombre">' . e(ia_montant($x['appels'] ? $x['cout'] : 0.0, $devise)) . '</td>' : '' ?></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</div>

<form method="post" class="carte" id="tarifs">
  <?= champ_csrf() ?><input type="hidden" name="action" value="tarifs">
  <h2>Tarifs et budget</h2>
  <p class="aide aide--haut">Pupitre compte les jetons ; il ne connaît pas les prix. Recopiez ici ceux de la page de tarifs de votre fournisseur, pour chaque modèle employé : le coût affiché est alors une <strong>estimation</strong>. La facture du fournisseur fait foi (elle compte aussi les appels faits ailleurs avec la même clé). Un modèle sans tarif est compté en jetons, sans coût. Laisser vide pour ne pas chiffrer.</p>
  <div class="tableau-defile"><table class="tableau tableau--serre">
    <thead><tr><th>Modèle</th><th>Prix du million de jetons lus</th><th>Prix du million de jetons écrits</th></tr></thead>
    <tbody><?php foreach (ia_modeles_connus() as $i => $m): $p = $tarifs['modeles'][$m] ?? ['entree' => 0, 'sortie' => 0]; ?>
      <tr><th scope="row" class="insecable"><?= e($m) ?><?= $m === ia_modele() ? ' <span class="puce">modèle réglé</span>' : '' ?></th>
        <td><label class="sr" for="te-<?= $i ?>">Prix du million de jetons lus, <?= e($m) ?></label><input type="text" inputmode="decimal" id="te-<?= $i ?>" name="tarif[<?= e($m) ?>][entree]" value="<?= $p['entree'] > 0 ? e(str_replace('.', ',', (string) $p['entree'])) : '' ?>" style="max-width: 9rem" autocomplete="off"></td>
        <td><label class="sr" for="ts-<?= $i ?>">Prix du million de jetons écrits, <?= e($m) ?></label><input type="text" inputmode="decimal" id="ts-<?= $i ?>" name="tarif[<?= e($m) ?>][sortie]" value="<?= $p['sortie'] > 0 ? e(str_replace('.', ',', (string) $p['sortie'])) : '' ?>" style="max-width: 9rem" autocomplete="off"></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <div class="colonnes">
    <?= champ('recherche', 'Prix de mille recherches sur le web', $tarifs['recherche'] > 0 ? str_replace('.', ',', (string) $tarifs['recherche']) : '', ['classe' => 'champ--court', 'aide' => 'Les recherches (veille, comptes des parties prenantes, informations sur un concert) sont facturées à part des jetons.']) ?>
    <?= champ('devise', 'Devise', $devise, ['max' => 4, 'classe' => 'champ--court', 'aide' => 'Celle de la page de tarifs : $, €…']) ?>
    <?= champ('budget', 'Budget mensuel', $tarifs['budget'] > 0 ? str_replace('.', ',', (string) $tarifs['budget']) : '', ['classe' => 'champ--court', 'aide' => 'Facultatif. Une jauge compare le coût estimé du mois à ce montant. Pupitre ne bloque jamais un appel.']) ?>
  </div>
  <div class="actions actions--bas"><button type="submit" class="bouton bouton--plein">Enregistrer</button></div>
</form>

<div class="carte">
  <h2>Réduire la consommation</h2>
  <ul class="aide-liste">
    <li><strong>Ce qui tourne sans geste de personne</strong> : la recherche de la veille, les nuits de lundi et de jeudi (Veille › recherches) ; le texte des annonces de concerts, si l'option est cochée (Communication › Règles de préparation). Tout le reste part d'un bouton.</li>
    <li><strong>Ce qui pèse le plus</strong> : la lecture d'un extrait de l'agence (le document entier est envoyé) et les recherches sur le web.</li>
    <li><strong>Le garde-fou réel est chez le fournisseur</strong> : une limite de dépense se règle sur sa console, par clé. Pupitre mesure, il ne plafonne pas.</li>
    <li><strong>Sans IA</strong>, tout reste faisable à la main : retirer la clé de <code>pupitre/.env</code> arrête toute consommation.</li>
  </ul>
</div>
