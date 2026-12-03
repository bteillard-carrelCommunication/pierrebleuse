<?php
/**
 * Consommation de l'IA (03/12/2026) : les totaux de la table `appels_ia`, par mois, par service et par modèle, pour
 * l'écran Administration › Consommation de l'IA (pages/reglages/ia.php), réservé aux pilotes (droit `reglages`).
 *
 * Ce que Pupitre sait : pour chaque appel, le service (« objet »), le modèle, les jetons lus et écrits, les recherches
 * sur le web, la durée, l'issue. Il ne garde ni ce qui a été envoyé, ni la réponse.
 *
 * Ce que Pupitre ne sait pas : le prix. Les tarifs se saisissent sur l'écran (réglage `ia_tarifs`, JSON) : pour chaque
 * modèle, le prix du million de jetons lus et du million de jetons écrits ; le prix de mille recherches ; la devise ;
 * un budget mensuel facultatif. Le coût affiché est donc une ESTIMATION : la facture du fournisseur fait foi (elle
 * compte aussi ce que Pupitre ne voit pas : arrondis, remises, appels faits ailleurs avec la même clé).
 * Sans tarif pour un modèle, ses appels sont comptés en jetons, sans coût.
 */

defined('PUPITRE') or exit;

/** La colonne `recherches` existe-t-elle (migration 021) ? Lu une fois par requête : un tour de cron peut précéder la migration. */
function ia_recherches_notees(): bool
{
    static $oui = null;
    if ($oui === null) {
        try { $oui = bd_colonne_existe('appels_ia', 'recherches'); } catch (Throwable $e) { $oui = false; }
    }
    return $oui;
}

/** Les tarifs saisis : ['devise' => '$', 'recherche' => prix de 1000 recherches, 'budget' => par mois, 'modeles' => [modèle => ['entree', 'sortie']]]. */
function ia_tarifs(): array
{
    $t = json_decode(reglage('ia_tarifs'), true);
    $t = is_array($t) ? $t : [];
    $modeles = [];
    foreach (is_array($t['modeles'] ?? null) ? $t['modeles'] : [] as $m => $p) {
        if (!is_array($p)) continue;
        $modeles[(string) $m] = ['entree' => max(0.0, (float) ($p['entree'] ?? 0)), 'sortie' => max(0.0, (float) ($p['sortie'] ?? 0))];
    }
    return [
        'devise' => mb_substr(trim((string) ($t['devise'] ?? '')), 0, 4) ?: '$',
        'recherche' => max(0.0, (float) ($t['recherche'] ?? 0)),
        'budget' => max(0.0, (float) ($t['budget'] ?? 0)),
        'modeles' => $modeles,
    ];
}

/** Lit un prix saisi (« 12,5 », « 12.5 », vide) : un nombre positif, 0 pour « non renseigné ». */
function ia_prix_lire(string $s): float
{
    $s = str_replace([' ', "\u{00a0}", "\u{202f}", ','], ['', '', '', '.'], trim($s));
    return ($s !== '' && is_numeric($s)) ? max(0.0, round((float) $s, 4)) : 0.0;
}

/** Coût estimé d'un total : null si le modèle n'a pas de tarif (on ne devine pas un prix). */
function ia_cout(array $tarifs, string $modele, int $entree, int $sortie, int $recherches = 0): ?float
{
    $p = $tarifs['modeles'][$modele] ?? null;
    if (!$p || ($p['entree'] <= 0 && $p['sortie'] <= 0)) return null;
    return $entree / 1e6 * $p['entree'] + $sortie / 1e6 * $p['sortie'] + $recherches / 1000 * $tarifs['recherche'];
}

/** Les mois pour lesquels des appels existent, du plus récent au plus ancien, le mois courant toujours en tête. */
function ia_conso_mois_connus(): array
{
    $m = bd_colonne("SELECT DISTINCT DATE_FORMAT(cree_le, '%Y-%m') FROM appels_ia ORDER BY 1 DESC LIMIT 36");
    if (!in_array(date('Y-m'), $m, true)) array_unshift($m, date('Y-m'));
    return $m;
}

/**
 * Les totaux d'un mois (AAAA-MM). Rend ['total', 'services', 'modeles', 'jours', 'erreurs'] ; chaque total porte
 * appels, reussis, entree, sortie, recherches, duree (ms), cout (null si aucun tarif ne s'applique), sans_tarif (appels non chiffrés).
 */
function ia_conso(string $mois): array
{
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois)) $mois = date('Y-m');
    $debut = $mois . '-01 00:00:00';
    $fin = date('Y-m-d H:i:s', strtotime($debut . ' +1 month'));
    $rech = ia_recherches_notees() ? 'SUM(recherches)' : '0';
    $tarifs = ia_tarifs();
    $vide = fn() => ['appels' => 0, 'reussis' => 0, 'entree' => 0, 'sortie' => 0, 'recherches' => 0, 'duree' => 0, 'cout' => null, 'sans_tarif' => 0];
    $total = $vide();
    $g = ['services' => [], 'modeles' => [], 'jours' => []];
    $ajouter = function (array &$a, array $l, ?float $cout) {
        foreach (['appels', 'reussis', 'entree', 'sortie', 'recherches', 'duree'] as $k) $a[$k] += (int) $l[$k];
        if ($cout === null) $a['sans_tarif'] += (int) $l['appels'];
        else $a['cout'] = (float) $a['cout'] + $cout;
    };
    // une ligne par jour, service et modèle : le coût se calcule par modèle, puis s'additionne
    $lignes = bd_lignes("SELECT DATE(cree_le) AS jour, objet, modele, COUNT(*) AS appels, SUM(resultat = 'ok') AS reussis,
            SUM(jetons_entree) AS entree, SUM(jetons_sortie) AS sortie, $rech AS recherches, SUM(duree_ms) AS duree
        FROM appels_ia WHERE cree_le >= ? AND cree_le < ? GROUP BY DATE(cree_le), objet, modele", [$debut, $fin]);
    foreach ($lignes as $l) {
        // un appel sans jeton (clé absente, erreur avant la réponse) ne coûte rien : il n'est pas « sans tarif »
        $cout = ((int) $l['entree'] + (int) $l['sortie'] + (int) $l['recherches'] === 0) ? 0.0
            : ia_cout($tarifs, (string) $l['modele'], (int) $l['entree'], (int) $l['sortie'], (int) $l['recherches']);
        foreach (['services' => (string) $l['objet'], 'modeles' => ((string) $l['modele'] ?: '(inconnu)'), 'jours' => (string) $l['jour']] as $groupe => $cle) {
            if (!isset($g[$groupe][$cle])) $g[$groupe][$cle] = $vide();
            $ajouter($g[$groupe][$cle], $l, $cout);
        }
        $ajouter($total, $l, $cout);
    }
    $poids = fn($a, $b) => [$b['entree'] + $b['sortie'], $b['appels']] <=> [$a['entree'] + $a['sortie'], $a['appels']];
    uasort($g['services'], $poids);
    uasort($g['modeles'], $poids);
    ksort($g['jours']);
    $erreurs = bd_lignes("SELECT cree_le, objet, modele, resultat, erreur FROM appels_ia WHERE cree_le >= ? AND cree_le < ? AND resultat <> 'ok' ORDER BY id DESC LIMIT 15", [$debut, $fin]);
    return ['mois' => $mois, 'total' => $total, 'services' => $g['services'], 'modeles' => $g['modeles'], 'jours' => $g['jours'], 'erreurs' => $erreurs];
}

/** Les douze derniers mois, du plus ancien au plus récent : appels, jetons, coût estimé (null sans tarif). */
function ia_conso_annee(): array
{
    $rech = ia_recherches_notees() ? 'SUM(recherches)' : '0';
    $tarifs = ia_tarifs();
    $mois = [];
    for ($i = 11; $i >= 0; $i--) $mois[date('Y-m', strtotime(date('Y-m-01') . " -$i month"))] = ['appels' => 0, 'entree' => 0, 'sortie' => 0, 'recherches' => 0, 'cout' => null];
    $lignes = bd_lignes("SELECT DATE_FORMAT(cree_le, '%Y-%m') AS mois, modele, COUNT(*) AS appels, SUM(jetons_entree) AS entree, SUM(jetons_sortie) AS sortie, $rech AS recherches
        FROM appels_ia WHERE cree_le >= ? GROUP BY 1, modele", [array_key_first($mois) . '-01 00:00:00']);
    foreach ($lignes as $l) {
        if (!isset($mois[$l['mois']])) continue;
        $m = &$mois[$l['mois']];
        foreach (['appels', 'entree', 'sortie', 'recherches'] as $k) $m[$k] += (int) $l[$k];
        $c = ia_cout($tarifs, (string) $l['modele'], (int) $l['entree'], (int) $l['sortie'], (int) $l['recherches']);
        if ($c !== null) $m['cout'] = (float) $m['cout'] + $c;
        unset($m);
    }
    return $mois;
}

/** Les modèles rencontrés dans le journal des appels, plus celui qui est réglé : ceux dont on peut saisir le tarif. */
function ia_modeles_connus(): array
{
    $m = array_values(array_filter(bd_colonne("SELECT DISTINCT modele FROM appels_ia WHERE modele <> '' ORDER BY modele")));
    foreach ([ia_modele(), (string) env('ANTHROPIC_MODELE_RECHERCHE')] as $x) if ($x !== '' && !in_array($x, $m, true)) $m[] = $x;
    foreach (array_keys(ia_tarifs()['modeles']) as $x) if (!in_array($x, $m, true)) $m[] = $x;
    sort($m);
    return $m;
}

/** Un nombre de jetons en clair : 1 234, 12,3 k, 1,25 M. */
function ia_jetons_lisibles(int $n): string
{
    if ($n >= 1000000) return str_replace('.', ',', (string) round($n / 1e6, 2)) . "\u{00a0}M";
    if ($n >= 10000) return str_replace('.', ',', (string) round($n / 1e3, 1)) . "\u{00a0}k";
    return number_format($n, 0, ',', "\u{202f}");
}

/** Un montant estimé, dans la devise saisie. */
function ia_montant(?float $x, string $devise): string
{
    if ($x === null) return '—';
    $s = number_format($x, $x < 10 ? 2 : ($x < 100 ? 1 : 0), ',', "\u{202f}");
    return $s . "\u{00a0}" . $devise;
}
