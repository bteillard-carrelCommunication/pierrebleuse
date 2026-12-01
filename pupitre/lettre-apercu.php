<?php
/**
 * L'aperçu d'une lettre, servi à l'écran de Pupitre dans un cadre isolé, et son code HTML :
 *   lettre-apercu.php?id=12                  la lettre d'une action, remplie ;
 *   lettre-apercu.php?modele=3               un modèle, rempli avec les concerts du mois prochain et un texte d'exemple ;
 *   …&vue=source                             le HTML en texte (pour le copier) ; …&telecharger=1 : en fichier.
 * Réservé aux comptes qui ont la communication. Le cadre est isolé : aucun script, aucune requête, des images en https seulement.
 */

require __DIR__ . '/inclus/amorce.php';

$compte = exiger_connexion();
if (!role_peut($compte['role'], 'communication')) { http_response_code(403); exit; }

$a = ($i = recu_entier('id')) ? communication_lire($i) : null;
$m = null;
if ($a) {
    $m = modele_lettre_lire((int) ($a['modele_lettre_id'] ?? 0)) ?: ((recu_entier('modele') ? modele_lettre_lire(recu_entier('modele')) : null) ?: modele_lettre_pour('mois'));
} elseif (recu_entier('modele')) {
    $m = modele_lettre_lire(recu_entier('modele'));
    $mois = date('Y-m', strtotime(substr(aujourdhui(), 0, 7) . '-01 +1 month'));
    $ids = concerts_annonces($mois . '-01', date('Y-m-t', strtotime($mois . '-01')));
    if (!$ids) $ids = array_slice(concerts_annonces(aujourdhui(), ajouter_jours(aujourdhui(), 365)), 0, 3);
    $a = ['titre' => 'Lettre d\'exemple', 'texte' => "Dear friends,\n\nHere is what the coming weeks hold: **concerts**, a new recording, and a few words about what comes next. Read more on [the website](https://example.com).\n\nSee you soon.", 'regle' => '', 'concerts' => $ids,
        'prevue_le' => $mois . '-20 10:00:00', 'zones' => null, 'canal' => 'lettre'];
}
if (!$a || !$m) { http_response_code(404); exit('Lettre introuvable.'); }

$html = lettre_rendre($m, $a);
if (!preg_match('/<html\b/i', $html)) $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:16px;font-family:Arial,sans-serif">' . $html . '</body></html>';
header_remove('Cache-Control');
header('Cache-Control: no-store');
header('X-Frame-Options: SAMEORIGIN');          // l'aperçu s'affiche dans un cadre de Pupitre, et nulle part ailleurs
header("Content-Security-Policy: default-src 'none'; img-src https: data:; style-src 'unsafe-inline'; font-src https: data:; frame-ancestors 'self'; sandbox");
if (recu('vue') === 'source') { header('Content-Type: text/plain; charset=utf-8'); exit($html); }
header('Content-Type: text/html; charset=utf-8');
if (recu('telecharger') === '1') header('Content-Disposition: attachment; filename="' . (slug((string) ($a['titre'] ?? 'lettre'), 60) ?: 'lettre') . '.html"');
echo $html;
