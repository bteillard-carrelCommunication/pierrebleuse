<?php
/**
 * Centre de notifications, en pleine page : tout ce qui demande l'attention. Les alertes se traitent,
 * se reportent ou s'ignorent ; les validations mènent à l'écran où décider. Les actions sont celles du
 * tableau de bord (pages/tableau-de-bord.php), qui les exécute.
 *
 * Trois façons de s'y retrouver, qui se combinent (02/12/2026) : le niveau (les onglets), le type de
 * notification (liste « Type »), et le classement : par niveau (les plus pressantes d'abord), par type
 * (les notifications d'un même type ensemble) ou par date (les plus récentes d'abord). La liste suit
 * chaque choix sans recharger la page, et une action faite ici non plus (data-vivant).
 */

defined('PUPITRE') or exit;

$titre = 'Notifications';
$notifs = notifications_lire();
$decompte = notifications_decompte($notifs);
$niveau = isset(NIVEAUX_ALERTE[recu('niveau')]) ? recu('niveau') : '';
// les types présents, avec leur nombre (au niveau choisi) : la liste « Type » ne propose que ce qui existe
$au_niveau = $niveau === '' ? $notifs : array_values(array_filter($notifs, fn($n) => $n['niveau'] === $niveau));
$types = [];
foreach ($au_niveau as $n) $types[$n['type']] = ($types[$n['type']] ?? 0) + 1;
ksort($types, SORT_LOCALE_STRING);
$type = isset($types[recu('type')]) ? recu('type') : '';
$classements = ['niveau' => 'Niveau, puis date', 'type' => 'Type de notification', 'date' => 'Date, la plus récente d\'abord'];
$classement = isset($classements[recu('tri')]) ? recu('tri') : 'niveau';
$montrees = $type === '' ? $au_niveau : array_values(array_filter($au_niveau, fn($n) => $n['type'] === $type));
$cachees = array_values(array_filter(alertes_lire(true), fn($a) => $a['etat'] !== 'ouverte'));
$descriptions = [
    'prioritaire' => 'Une échéance est passée, ou quelque chose ne fonctionne pas : à traiter sans attendre.',
    'action' => 'Demande une intervention, sans urgence : une validation, une information à compléter, une publication à préparer.',
    'info' => 'À savoir. Rien ne presse : un contenu à actualiser, un rappel.',
];
$garder = array_filter(['niveau' => $niveau, 'type' => $type, 'tri' => $classement === 'niveau' ? '' : $classement], 'strlen');
$boutons = function (array $n) use ($garder): string {
    $s = '<a class="bouton bouton--petit bouton--doux" href="' . e($n['lien']) . '">' . ($n['alerte'] ? 'Traiter' : 'Ouvrir') . '</a>';
    if (!$n['alerte']) return $s;
    foreach (['reporter' => 'Reporter d\'une semaine', 'ignorer' => 'Ignorer'] as $quoi => $libelle) {
        $s .= '<form method="post" action="' . e(url('bord')) . '">' . champ_csrf() . '<input type="hidden" name="action" value="alerte"><input type="hidden" name="retour" value="notifications">'
            . '<input type="hidden" name="retour_filtres" value="' . e(http_build_query($garder)) . '">'
            . '<input type="hidden" name="id" value="' . (int) $n['alerte'] . '"><input type="hidden" name="quoi" value="' . $quoi . '"><button type="submit" class="bouton bouton--petit">' . $libelle . '</button></form>';
    }
    return $s;
};
// les groupes à afficher, selon le classement : [titre, description, notifications, clé]
$groupes = [];
if ($classement === 'type') {
    $par_type = [];
    foreach ($montrees as $n) $par_type[$n['type']][] = $n;
    ksort($par_type, SORT_LOCALE_STRING);
    foreach ($par_type as $t => $l) $groupes[] = [$t, '', $l, 't' . substr(md5($t), 0, 8)];
} elseif ($classement === 'date') {
    $l = $montrees;
    usort($l, fn($x, $y) => strtotime((string) ($y['quand'] ?? '1970-01-01')) <=> strtotime((string) ($x['quand'] ?? '1970-01-01')));
    if ($l) $groupes[] = ['Les plus récentes d\'abord', 'Une notification sans date (une validation en attente, par exemple) vient à la fin.', $l, 'date'];
} else {
    foreach (NIVEAUX_ALERTE as $k => [$libelle]) {
        $l = array_values(array_filter($montrees, fn($n) => $n['niveau'] === $k));
        if ($l) $groupes[] = [$libelle, $descriptions[$k], $l, $k];
    }
}
?>
<div class="titre" id="notifs-titre">
  <h1>Notifications</h1>
  <span class="titre__suite"><?= $decompte['a_traiter'] ? e(pluriel($decompte['a_traiter'], 'point à traiter', 'points à traiter')) : 'rien à traiter' ?><?= $decompte['info'] ? ' · ' . e(pluriel($decompte['info'], 'information', 'informations')) : '' ?></span>
  <div class="titre__actions">
    <form method="post" action="<?= e(url('bord')) ?>"><?= champ_csrf() ?><input type="hidden" name="retour" value="notifications"><button type="submit" name="action" value="recalculer" class="bouton"><?= icone('actualiser') ?>Recalculer</button></form>
  </div>
</div>

<div id="notifs-page" data-vivant="#notifs-titre, #notifs-page">
<nav class="onglets" aria-label="Filtrer par niveau">
  <a href="<?= e(url('notifications', array_diff_key($garder, ['niveau' => 1, 'type' => 1]))) ?>"<?= $niveau === '' ? ' aria-current="page"' : '' ?>>Tout <span class="carte__compte"><?= count($notifs) ?></span></a>
  <?php foreach (NIVEAUX_ALERTE as $k => [$libelle]): ?>
    <a href="<?= e(url('notifications', ['niveau' => $k] + array_diff_key($garder, ['niveau' => 1, 'type' => 1]))) ?>"<?= $niveau === $k ? ' aria-current="page"' : '' ?>><?= e($libelle) ?> <span class="carte__compte"><?= (int) $decompte[$k] ?></span></a>
  <?php endforeach; ?>
</nav>

<form method="get" class="filtres" data-vivant="#notifs-liste">
  <input type="hidden" name="page" value="notifications"><?php if ($niveau !== ''): ?><input type="hidden" name="niveau" value="<?= e($niveau) ?>"><?php endif; ?>
  <?= champ_choix('type', 'Type de notification', array_combine(array_keys($types), array_map(fn($t, $n) => $t . ' (' . $n . ')', array_keys($types), $types)), $type, ['vide' => 'Tous les types']) ?>
  <?= champ_choix('tri', 'Classer par', $classements, $classement) ?>
  <button type="submit" class="bouton">Filtrer</button>
</form>

<div id="notifs-liste">
<?php if (!$montrees): ?>
  <div class="carte"><?= etat_vide('ok', ($niveau === '' && $type === '') ? 'Tout est en ordre' : 'Rien pour ce choix', ($niveau === '' && $type === '') ? 'Aucune alerte, aucune action à traiter, aucune information.' : '') ?></div>
<?php endif; ?>
<?php foreach ($groupes as [$libelle, $description, $du_groupe, $cle]): ?>
<section class="carte carte--plate" aria-labelledby="n-<?= e($cle) ?>">
  <div class="notifs__tete"><h2 id="n-<?= e($cle) ?>"><?= e($libelle) ?></h2><span class="carte__compte"><?= count($du_groupe) ?></span></div>
  <?php if ($description !== ''): ?><p class="aide" style="margin:0;padding:0 1.1rem .8rem"><?= e($description) ?></p><?php endif; ?>
  <div class="notifs__liste" style="max-height:none">
    <?php foreach ($du_groupe as $n) echo notification_afficher($n, $boutons($n)); ?>
  </div>
</section>
<?php endforeach; ?>

<?php if ($cachees && $niveau === '' && $type === ''): ?>
<details class="carte"><summary>Alertes reportées ou ignorées (<?= count($cachees) ?>)</summary>
  <ul class="items">
  <?php foreach ($cachees as $a): ?>
    <li><span class="item__titre"><?= e(TYPES_ALERTE[$a['type']] ?? $a['type']) ?></span><span><?= e($a['message']) ?></span>
      <span class="discret"><?= $a['etat'] === 'reportee' ? 'reportée au ' . e(date_fr($a['reportee_au'])) : 'ignorée : elle reviendra si son sujet change' ?></span>
      <form method="post" action="<?= e(url('bord')) ?>" class="item__actions"><?= champ_csrf() ?><input type="hidden" name="action" value="alerte"><input type="hidden" name="retour" value="notifications"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="quoi" value="rouvrir"><button type="submit" class="bouton bouton--petit">Rouvrir</button></form></li>
  <?php endforeach; ?>
  </ul>
</details>
<?php endif; ?>
</div>
</div>
<p class="aide">Les notifications sont recalculées après chaque modification, et chaque nuit. « Reporter » cache une alerte une semaine ; « Ignorer » la cache tant que son sujet ne change pas.</p>
