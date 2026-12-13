<?php
/**
 * Mails (13/12/2026) : tous les mails que Pupitre envoie, leur gabarit commun et leurs textes.
 *
 * Le gabarit est le même pour tous (inclus/mail.php) : en-tête à la couleur du site avec son logo, polices du site,
 * pied fixe. Les textes se saisissent ici et restent en mémoire (inclus/mails_textes.php) : le programme n'y pose que
 * ses informations ({{nom}}, {{lien}}…). Droit « réglages » (pilote). Les textes du point de l'équipe se saisissent
 * aussi sur l'écran du point, par ceux qui le tiennent.
 */

defined('PUPITRE') or exit;

$titre = 'Mails';
$erreurs = [];
$recus = null;
$ouvert = recu('ouvert');
$langue_ouverte = recu('langue');

if (est_post()) {
    $cle = recu('mail');
    $langue = recu('langue');
    if (isset(MAILS[$cle]) && in_array($langue, mail_langues($cle), true)) {
        $ouvert = $cle;
        $langue_ouverte = $langue;
        if (recu('action') === 'origine') {
            mail_textes_reprendre($cle, $langue);
            message('ok', '« ' . MAILS[$cle]['libelle'] . ' » a repris son texte d\'origine.');
            rediriger(url('mails', ['ouvert' => $cle]) . '#mail-' . $cle);
        }
        $recus = is_array($_POST['textes'] ?? null) ? $_POST['textes'] : [];
        $erreurs = mail_textes_enregistrer($cle, $langue, $recus);
        if (!$erreurs) {
            message('ok', '« ' . MAILS[$cle]['libelle'] . ' » : textes enregistrés. Ils servent dès le prochain envoi.');
            rediriger(url('mails', ['ouvert' => $cle]) . '#mail-' . $cle);
        }
    }
}

$charte = mail_charte();
$noms_langues = ['fr' => 'Français', 'en' => 'Anglais'];
$corps_point = fn() => point_html(point_donnees());
?>
<div class="titre">
  <h1>Mails</h1>
  <span class="titre__suite"><?= e(pluriel(count(MAILS), 'mail', 'mails')) ?> · un seul gabarit</span>
</div>
<p class="intro">Tous les mails que Pupitre envoie ont la même mise en page, à la charte du site : l'en-tête à sa couleur de fond avec son logo, ses polices, et le même pied de page. Leurs textes se saisissent ici et restent en mémoire ; Pupitre n'y ajoute que ses informations (un nom, un lien, une date), écrites <code>{{ainsi}}</code>. La lettre d'information elle-même n'est pas ici : sa mise en page est la vôtre (Modèles de lettre).</p>

<div class="carte" id="gabarit">
  <h2>Le gabarit commun</h2>
  <dl class="memo">
    <dt>En-tête</dt><dd>La couleur de fond du site (<code><?= e($charte['fond']) ?></code>, réglée sur <a href="<?= e(url('apparence')) ?>">Apparence</a>) et son logo<?= $charte['site'] !== '' ? '' : ' (adresse du site inconnue : le nom de l\'artiste le remplace)' ?>.</dd>
    <dt>Polices</dt><dd>Celles du site : Inria Serif pour les titres, Inter pour le texte. Une messagerie qui ne charge pas de police (Gmail, Outlook) affiche Georgia et Helvetica à la place.</dd>
    <dt>Pied de page</dt><dd><?= e(sprintf(MAIL_PIED[0], $charte['artiste'])) ?><br><?= sprintf(e(MAIL_PIED[1]), '<a href="' . e(MAIL_CARREL[1]) . '" target="_blank" rel="noopener">' . e(MAIL_CARREL[0]) . '</a>') ?></dd>
  </dl>
</div>

<?php foreach (MAILS as $cle => $m): $langues = mail_langues($cle); $est_ouvert = $ouvert === $cle; $saisi = (bool) array_filter($langues, fn($l) => mail_texte_saisi($cle, $l)); ?>
<details class="carte mail-textes" id="mail-<?= e($cle) ?>"<?= $est_ouvert ? ' open' : '' ?>>
  <summary><strong><?= e($m['libelle']) ?></strong> <span class="puce<?= $saisi ? ' puce--accent' : '' ?>"><?= $saisi ? 'texte saisi' : 'texte d\'origine' ?></span><?= count($langues) > 1 ? ' <span class="discret">' . e(implode(', ', array_map(fn($l) => mb_strtolower($noms_langues[$l] ?? $l), $langues))) . '</span>' : '' ?></summary>
  <p class="aide aide--haut" style="margin-top:.8rem"><?= e($m['quand']) ?><?php if ($cle === 'point'): ?> Ces textes se règlent aussi sur <a href="<?= e(url('point')) ?>#textes">l'écran du point</a>.<?php endif; ?></p>
  <?php foreach ($langues as $langue): $fautif = $est_ouvert && $erreurs && $langue_ouverte === $langue; ?>
  <div class="deux deux--apercu mail-textes__langue">
    <form method="post">
      <?= champ_csrf() ?><input type="hidden" name="mail" value="<?= e($cle) ?>"><input type="hidden" name="langue" value="<?= e($langue) ?>">
      <?php if (count($langues) > 1): ?><h3><?= e($noms_langues[$langue] ?? $langue) ?></h3><?php endif; ?>
      <?php if ($fautif): ?><ul class="erreurs" role="alert"><?php foreach ($erreurs as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul><?php endif; ?>
      <?= mail_textes_champs($cle, $langue, $fautif ? $recus : null) ?>
      <div class="actions">
        <button type="submit" name="action" value="enregistrer" class="bouton bouton--plein">Enregistrer</button>
        <?php if (mail_texte_saisi($cle, $langue)): ?><button type="submit" name="action" value="origine" class="bouton bouton--doux" data-confirmer="Reprendre le texte d'origine de ce mail ? Celui que vous avez saisi sera remplacé.">Reprendre le texte d'origine</button><?php endif; ?>
      </div>
    </form>
    <div>
      <p class="aide aide--haut">Aperçu, avec des informations d'exemple. Objet : « <?= e(mail_textes($cle, mail_exemple($cle, $langue), $langue)['sujet']) ?> ».</p>
      <iframe class="lettre-apercu" loading="lazy" title="Aperçu du mail « <?= e($m['libelle']) ?> »" sandbox="allow-same-origin" srcdoc="<?= e(mail_apercu($cle, $langue, $cle === 'point' ? $corps_point() : '')) ?>"></iframe>
    </div>
  </div>
  <?php endforeach; ?>
</details>
<?php endforeach; ?>
