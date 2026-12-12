<?php
/**
 * Contrôle, sans base : les pages de texte du site (mentions légales, confidentialité, crédits) rédigées dans Pupitre.
 *
 *     php pupitre/tests/pages-site.php
 *
 * 1. La conversion du texte simple en HTML (inclus/pages_site.php) : titres, paragraphes, listes, lignes
 *    « intitulé :: texte », liens, passages à compléter, et ce qui ne doit jamais passer (balises, adresses douteuses).
 * 2. Les zones : un bloc par langue rédigée, un seul affiché ; une page sans texte n'a pas de zone.
 * 3. Les trois pages du site portent leurs repères, et les textes de départ de la migration 020 s'y écrivent.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require __DIR__ . '/../inclus/config.php';
require RACINE . '/inclus/fonctions.php';
require RACINE . '/inclus/site/export.php';
require RACINE . '/inclus/site/repli.php';
require RACINE . '/inclus/pages_site.php';

$ok = $ko = 0;
$verifier = function (bool $cond, string $titre, $detail = '') use (&$ok, &$ko) {
    if ($cond) { $ok++; echo "  ok    $titre\n"; }
    else { $ko++; echo "  ÉCHEC $titre", $detail !== '' ? ' — ' . mb_substr(is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 600) : '', "\n"; }
};
$html = fn(string $t): string => implode("\n", page_texte_html($t));

echo "Conversion\n";
$verifier($html("## Éditeur du site") === '<h2>Éditeur du site</h2>', 'un intertitre', $html("## Éditeur du site"));
$verifier($html("Un.\n\nDeux.") === "<p>Un.</p>\n<p>Deux.</p>", 'une ligne vide sépare deux paragraphes', $html("Un.\n\nDeux."));
$verifier($html("Ligne 1\nLigne 2") === '<p>Ligne 1<br>Ligne 2</p>', 'un retour à la ligne reste un retour à la ligne');
$verifier($html("- un\n- deux") === "<ul>\n  <li>un</li>\n  <li>deux</li>\n</ul>", 'une liste à puces', $html("- un\n- deux"));
$verifier($html("Éditeur :: Ortus Creatio\nRCS Nanterre\nContact :: Le gérant") === "<dl>\n  <dt>Éditeur</dt>\n  <dd>Ortus Creatio<br>RCS Nanterre</dd>\n  <dt>Contact</dt>\n  <dd>Le gérant</dd>\n</dl>", 'des lignes « intitulé :: texte », avec leur suite', $html("Éditeur :: Ortus Creatio\nRCS Nanterre\nContact :: Le gérant"));
$verifier($html("## Titre\nTexte sans ligne vide") === "<h2>Titre</h2>\n<p>Texte sans ligne vide</p>", 'un titre suivi d\'un texte, sans ligne vide entre eux');
$verifier($html("Voir [les crédits](credits.html) et [le contact](./#contact).") === '<p>Voir <a href="credits.html">les crédits</a> et <a href="./#contact">le contact</a>.</p>', 'des liens vers des pages du site', $html("Voir [les crédits](credits.html) et [le contact](./#contact)."));
$verifier($html("[Philippe Pouyfourcat](https://www.linkedin.com/in/philippe-pouyfourcat/).") === '<p><a href="https://www.linkedin.com/in/philippe-pouyfourcat/">Philippe Pouyfourcat</a>.</p>', 'un lien vers une adresse https');
$verifier($html("Écrire à communication@pierrebleuse.com.") === '<p>Écrire à <a href="mailto:communication@pierrebleuse.com">communication@pierrebleuse.com</a>.</p>', 'une adresse e-mail seule devient un lien, sans le point final', $html("Écrire à communication@pierrebleuse.com."));
$verifier($html("Voir https://www.cnil.fr/, par exemple.") === '<p>Voir <a href="https://www.cnil.fr/">cnil.fr</a>, par exemple.</p>', 'une adresse https seule devient un lien, sans la virgule', $html("Voir https://www.cnil.fr/, par exemple."));
$verifier($html("[+33 6 89 90 57 31](tel:+33689905731)") === '<p><a href="tel:+33689905731">+33 6 89 90 57 31</a></p>', 'un numéro de téléphone');
$verifier($html("[écrire à a@b.fr](mailto:a@b.fr)") === '<p><a href="mailto:a@b.fr">écrire à a@b.fr</a></p>', 'pas de lien dans un lien', $html("[écrire à a@b.fr](mailto:a@b.fr)"));
$verifier($html("Berlioz, *Symphonie fantastique*, **important**") === '<p>Berlioz, <i>Symphonie fantastique</i>, <strong>important</strong></p>', 'italique et gras');
$verifier($html("SARL ==au capital de … €==") === '<p>SARL <mark class="a-completer">au capital de … €</mark></p>', 'un passage à compléter');
$verifier(page_texte_a_completer("a ==b== c ==d==") === 2 && page_texte_a_completer("a = b == c") === 0, 'les passages à compléter se comptent');
$verifier($html("Contact : n° 6") === '<p>Contact&nbsp;: n°&nbsp;6</p>', 'les espaces insécables sont posées', $html("Contact : n° 6"));
$verifier($html("Dernière mise à jour : 2 décembre 2026") === '<p class="legal__maj">Dernière mise à jour&nbsp;: 2 décembre 2026</p>' && str_contains($html("Last updated: 2 December 2026"), 'class="legal__maj"'), 'la mention de mise à jour est composée en petit');
// {{date}} : la date de la dernière mise en ligne, dans la langue du texte ; la publication la remet à son propre jour
$maj = fn(string $t, string $langue, string $jour): string => implode("\n", page_texte_html($t, $langue, $jour));
$verifier($maj("Last updated: {{date}}", 'en', '2026-12-07') === '<p class="legal__maj">Last updated: <time data-maj="en" datetime="2026-12-07">7 December 2026</time></p>', '{{date}} en anglais', $maj("Last updated: {{date}}", 'en', '2026-12-07'));
$verifier($maj("Dernière mise à jour : {{date}}", 'fr', '2027-01-01') === '<p class="legal__maj">Dernière mise à jour&nbsp;: <time data-maj="fr" datetime="2027-01-01">1er janvier 2027</time></p>', '{{date}} en français, le premier du mois', $maj("Dernière mise à jour : {{date}}", 'fr', '2027-01-01'));
$verifier(str_contains($maj("Mis à jour le {{date}}", 'fr', ''), 'datetime="' . date('Y-m-d') . '"'), '{{date}} sans jour connu : aujourd\'hui');
$verifier($html("Un texte sans date {date}") === '<p>Un texte sans date {date}</p>', 'des accolades simples restent du texte');
require_once RACINE . '/inclus/publication.php';
$page = "<p>a</p>\n" . $maj("Last updated: {{date}}", 'en', '2026-12-07') . "\n" . $maj("Dernière mise à jour : {{date}}", 'fr', '2026-12-07');
$datee = publication_dater($page, '2026-12-11');
$verifier(str_contains($datee, '<time data-maj="en" datetime="2026-12-11">11 December 2026</time>') && str_contains($datee, '<time data-maj="fr" datetime="2026-12-11">11 décembre 2026</time>') && !str_contains($datee, '2026-12-07'), 'la publication remet ces dates à son jour, dans chaque langue', $datee);
$verifier(publication_dater($datee, '2026-12-11') === $datee && publication_dater($page, '') === $page, '… et ne change rien quand le jour est le même, ou inconnu');
$verifier(version_jour('20261211b') === '2026-12-11' && version_jour('20261211153000') === '2026-12-11' && version_jour('') === '' && version_jour('abc') === '', 'le jour d\'un numéro de version');
echo "Ce qui ne passe pas\n";
$verifier($html('<script>alert(1)</script> & <b>gras</b>') === '<p>&lt;script&gt;alert(1)&lt;/script&gt; &amp; &lt;b&gt;gras&lt;/b&gt;</p>', 'une balise saisie est affichée telle quelle, jamais exécutée', $html('<script>alert(1)</script> & <b>gras</b>'));
$verifier(!str_contains($html('[clic](javascript:alert(1))'), '<a') && !str_contains($html('[clic](data:text/html,x)'), '<a'), 'une adresse javascript: ou data: ne devient pas un lien', $html('[clic](javascript:alert(1))'));
$verifier(!str_contains($html('[x](https://a.b/"onmouseover="alert(1))'), 'onmouseover="'), 'un guillemet dans une adresse ne ferme pas l\'attribut', $html('[x](https://a.b/"onmouseover="alert(1))'));
$verifier($html("  \n\n  ") === '' && page_texte_html('') === [], 'un texte vide ne rend rien');

echo "Zones\n";
$site = ['langues' => ['reference' => 'en', 'defaut' => 'en', 'liste' => [['code' => 'en'], ['code' => 'fr']]]];
$z = repli_pages(['credits' => ['fr' => "## Crédits\n\nTexte.", 'en' => "## Credits\n\nText."], 'mentions' => ['fr' => 'Seulement en français.'], 'confidentialite' => ['fr' => '  ']], $site, 'en');
$divs = fn(array $l) => array_values(array_filter($l, fn($x) => str_starts_with($x, '<div')));
$verifier(isset($z['PAGE-CREDITS'], $z['PAGE-MENTIONS']) && !isset($z['PAGE-CONFIDENTIALITE']), 'une page sans texte n\'a pas de zone : elle reste telle quelle', array_keys($z));
$verifier($divs($z['PAGE-CREDITS']) === ['<div class="legal" data-langue-bloc="en" lang="en">', '<div class="legal" data-langue-bloc="fr" lang="fr" hidden>'], 'un bloc par langue, celui de la langue de la page affiché', $divs($z['PAGE-CREDITS']));
$verifier($divs($z['PAGE-MENTIONS']) === ['<div class="legal" data-langue-bloc="fr" lang="fr">'], 'rédigée dans une seule langue : ce bloc est affiché', $divs($z['PAGE-MENTIONS']));
$zf = repli_pages(['credits' => ['fr' => 'a', 'en' => 'b', 'de' => 'c']], $site, 'fr');
$verifier($divs($zf['PAGE-CREDITS']) === ['<div class="legal" data-langue-bloc="en" lang="en" hidden>', '<div class="legal" data-langue-bloc="fr" lang="fr">'], 'une langue que le site ne propose pas n\'est pas écrite', $divs($zf['PAGE-CREDITS']));

echo "Pages du site et textes de départ\n";
$racine = realpath($argv[1] ?? RACINE . '/..');
$depart = [];
foreach (PAGES_SITE as $cle => $p) {
    foreach (['fr', 'en'] as $l) $depart[$cle][$l] = (string) @file_get_contents(RACINE . "/sql/migrations/donnees/020-pages/$cle.$l.txt");
}
$verifier(!array_filter(array_merge(...array_values($depart)), fn($t) => trim($t) === ''), 'la migration 020 porte les six textes de départ');
$zones = repli_pages($depart, $site, 'en');
foreach (PAGES_SITE as $cle => $p) {
    $page = (string) @file_get_contents($racine . '/' . $p['fichier']);
    $trouves = [];
    repli_contexte(['@langue' => null]);
    $nouvelle = repli_appliquer($page, $zones, $trouves);
    $verifier(in_array($p['zone'], $trouves, true), $p['fichier'] . ' porte ses repères ' . $p['zone'] . '-STATIQUE', $trouves);
    $verifier(substr_count($nouvelle, 'data-langue-bloc=') === 2 && substr_count($nouvelle, '<main') === 1 && str_contains($nouvelle, '</footer>'), '… et reçoit ses deux blocs, sans rien perdre autour');
}
$credits = implode("\n", $zones['PAGE-CREDITS']);
$verifier(substr_count($credits, '<a href="https://www.linkedin.com/in/philippe-pouyfourcat/">Philippe Pouyfourcat</a>') === 2, 'les crédits nomment la direction artistique de l\'identité visuelle, avec son lien, dans les deux langues');

echo "\n$ok contrôles passés, $ko échoués\n";
exit($ko ? 1 : 0);
