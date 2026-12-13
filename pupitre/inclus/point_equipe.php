<?php
/**
 * Le point de l'équipe (03/12/2026) : un mail qui part à jour et heure fixes (chaque lundi, par exemple) vers les
 * membres de l'équipe, et qui fait remonter ce qu'il faut avoir en tête. Écran : Pilotage de la communication ›
 * Point de l'équipe (pages/communication/point.php).
 *
 * Ce qu'il contient aujourd'hui, par rubriques (POINT_RUBRIQUES), chacune pouvant être décochée :
 *   dates          les dates des N prochains mois (3 par défaut), mois par mois, avec leur statut. C'est un mail
 *                  INTERNE : il montre aussi les concerts « à valider » et « sous embargo », et les dates masquées, marqués comme tels ;
 *   publications   les publications et lettres prévues dans les sept jours ;
 *   vigilance      les points de vigilance du tableau de bord (alertes prioritaires ouvertes).
 * Ajouter une rubrique : une entrée dans POINT_RUBRIQUES, ses données dans point_donnees(), son rendu dans
 * point_texte() et point_html().
 *
 * Réglage `point_equipe` (JSON) : actif, jour (1 = lundi … 7 = dimanche), heure (0 à 23), mois (1 à 12),
 * destinataires (adresses), rubriques. `point_equipe_le` : la date du dernier envoi programmé (un seul par jour).
 *
 * L'envoi programmé est fait par les travaux réguliers (travaux_reguliers(), inclus/taches.php) : il lui faut donc
 * les tâches de fond (cron). Le jour dit, à partir de l'heure dite, le premier tour envoie ; si aucun tour n'a lieu
 * ce jour-là, le point de la semaine n'est pas envoyé (pas de rattrapage le lendemain : il serait daté de travers).
 * Les mails partent par envoyer_mail() : une adresse d'essai (.test, example.com) n'en reçoit jamais.
 */

defined('PUPITRE') or exit;

const POINT_JOURS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];
const POINT_RUBRIQUES = [
    'dates' => 'Les dates des prochains mois',
    'publications' => 'Les publications et lettres prévues dans les sept jours',
    'vigilance' => 'Les points de vigilance du tableau de bord',
];
const POINT_DESTINATAIRES_MAX = 40;

/** Les réglages du point, complétés de leurs valeurs par défaut. */
function point_reglages(): array
{
    $r = json_decode(reglage('point_equipe'), true);
    $r = is_array($r) ? $r : [];
    $dest = [];
    foreach (is_array($r['destinataires'] ?? null) ? $r['destinataires'] : [] as $a) {
        $a = mb_strtolower(trim((string) $a));
        if ($a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL) && !in_array($a, $dest, true)) $dest[] = $a;
    }
    $rubriques = array_values(array_intersect(array_keys(POINT_RUBRIQUES), is_array($r['rubriques'] ?? null) ? $r['rubriques'] : array_keys(POINT_RUBRIQUES)));
    return [
        'actif' => !empty($r['actif']),
        'jour' => isset(POINT_JOURS[(int) ($r['jour'] ?? 1)]) ? (int) ($r['jour'] ?? 1) : 1,
        'heure' => max(0, min(23, (int) ($r['heure'] ?? 8))),
        'mois' => max(1, min(12, (int) ($r['mois'] ?? 3))),
        'destinataires' => array_slice($dest, 0, POINT_DESTINATAIRES_MAX),
        'rubriques' => $rubriques ?: ['dates'],
    ];
}

/** Lit une liste d'adresses saisie (une par ligne, ou séparées par des virgules) : [valides, refusées]. */
function point_adresses_lire(string $saisie): array
{
    $ok = $ko = [];
    foreach (preg_split('/[\s,;]+/u', $saisie) ?: [] as $a) {
        $a = mb_strtolower(trim($a, " \t\n\r<>\"'"));
        if ($a === '') continue;
        if (mb_strlen($a) <= 190 && filter_var($a, FILTER_VALIDATE_EMAIL)) { if (!in_array($a, $ok, true)) $ok[] = $a; }
        else $ko[] = $a;
    }
    return [$ok, $ko];
}

/** Ce que le point fait remonter aujourd'hui. Tout est lu, rien n'est écrit. */
function point_donnees(?array $reglages = null): array
{
    $r = $reglages ?? point_reglages();
    $du = aujourdhui();
    $au = date('Y-m-d', strtotime($du . ' +' . $r['mois'] . ' months'));
    $d = ['du' => $du, 'au' => $au, 'mois' => $r['mois'], 'rubriques' => $r['rubriques'], 'dates' => [], 'publications' => [], 'vigilance' => []];

    if (in_array('dates', $r['rubriques'], true)) {
        foreach (agenda_representations(['du' => $du, 'au' => $au, 'sauf_annulees' => 1, 'type_sauf' => 'disque']) as $x) {
            $d['dates'][substr((string) $x['date'], 0, 7)][] = [
                'date' => (string) $x['date'], 'heure' => (string) ($x['heure'] ?? ''),
                'titre' => preg_replace('/\*/', '', (string) $x['titre_en']), 'ensemble' => (string) $x['ensemble_en'],
                'salle' => (string) $x['lieu_salle'], 'ville' => (string) $x['lieu_ville'], 'pays' => (string) $x['lieu_pays'],
                'statut' => (string) $x['statut'], 'masquee' => date_masquee($x), 'une' => !empty($x['temps_fort']), 'depublie' => empty($x['publie']),
                'publication' => (string) ($x['publication'] ?? ($x['publie'] ? 'publie' : 'non_publie')), 'publier_le' => (string) ($x['publier_le'] ?? ''),
                'concert_id' => (int) $x['concert_id'],
            ];
        }
    }
    if (in_array('publications', $r['rubriques'], true)) {
        $fin = date('Y-m-d 23:59:59', strtotime($du . ' +7 days'));
        foreach (bd_lignes("SELECT id, canal, titre, statut, prevue_le FROM communications WHERE statut <> 'publiee' AND prevue_le IS NOT NULL AND prevue_le >= ? AND prevue_le <= ? ORDER BY prevue_le, id LIMIT 40", [$du . ' 00:00:00', $fin]) as $c) {
            $d['publications'][] = ['id' => (int) $c['id'], 'canal' => CANAUX[$c['canal']][0] ?? (string) $c['canal'], 'titre' => (string) $c['titre'], 'prevue_le' => (string) $c['prevue_le'],
                'statut' => STATUTS_COMMUNICATION[$c['statut']][$c['canal'] === 'lettre' ? 1 : 0] ?? (string) $c['statut']];
        }
    }
    if (in_array('vigilance', $r['rubriques'], true)) {
        try {
            foreach (bd_lignes("SELECT message FROM alertes WHERE etat = 'ouverte' AND niveau = 'prioritaire' ORDER BY maj_le DESC, id DESC LIMIT 12") as $a) $d['vigilance'][] = (string) $a['message'];
        } catch (Throwable $e) {
            // base d'avant les niveaux d'alerte : rubrique vide
        }
    }
    return $d;
}

/** Une date en clair, pour le point : « lundi 7 décembre, 20 h », le lieu, le statut. */
function point_ligne_date(array $x): array
{
    $quand = date_fr($x['date'], true, false) . ($x['heure'] !== '' ? ', ' . heure_fr($x['heure']) : '');
    $quoi = $x['titre'] . ($x['ensemble'] !== '' && normaliser($x['ensemble']) !== normaliser($x['titre']) ? ' · ' . $x['ensemble'] : '');
    $ou = implode(', ', array_filter([$x['salle'], $x['ville'], $x['pays']]));
    // (13/12/2026) un seul statut, celui du concert ; une date peut seulement être masquée
    $publication = $x['publication'] ?? ($x['depublie'] ? 'non_publie' : 'publie');
    $etat = PUBLICATIONS[$publication] ?? $publication;
    $notes = array_filter([$publication === 'embargo' ? 'ne pas diffuser' : '', $publication === 'a_valider' ? 'pas encore publié' : '', !empty($x['masquee']) ? 'date masquée sur le site' : '', $x['une'] ? 'à la une' : '']);
    return [$quand, $quoi, $ou, $etat, implode(' ; ', $notes)];
}

/**
 * Les textes du point (13/12/2026) : objet, titre, texte d'introduction, texte de fin, libellé du bouton. Ils se saisissent
 * sur l'écran du point et restent en mémoire (inclus/mails_textes.php, mail « point ») ; Pupitre n'y pose que ses
 * informations : {{artiste}}, {{date}}, {{jour}}, {{bilan}}. Les rubriques et leurs données, elles, viennent de Pupitre.
 */
function point_textes(array $d): array
{
    $n = array_sum(array_map('count', $d['dates']));
    $bilan = in_array('dates', $d['rubriques'], true) ? ($n ? ucfirst(pluriel($n, 'date', 'dates')) : 'Aucune date') . ' d\'ici au ' . date_fr($d['au']) : '';
    return mail_textes('point', ['artiste' => reglage('artiste_nom'), 'date' => date_fr($d['du']), 'jour' => date_fr($d['du'], true), 'bilan' => $bilan,
        'lien' => adresse_pupitre() !== '' ? adresse_pupitre() . '/index.php' : '']);
}

function point_sujet(array $d): string
{
    return point_textes($d)['sujet'];
}

function point_intro(array $d): string
{
    return point_textes($d)['texte'];
}

/** Le point en texte seul (partie texte du mail, aperçu en clair). */
function point_texte(array $d): string
{
    $l = point_intro($d) !== '' ? [point_intro($d), ''] : [];
    if (in_array('dates', $d['rubriques'], true)) {
        $l[] = 'LES DATES DES ' . ($d['mois'] > 1 ? $d['mois'] . ' PROCHAINS MOIS' : 'QUATRE PROCHAINES SEMAINES');
        if (!$d['dates']) $l[] = 'Aucune date sur la période.';
        foreach ($d['dates'] as $mois => $lignes) {
            $l[] = '';
            $l[] = mb_strtoupper(mois_fr($mois));
            foreach ($lignes as $x) {
                [$quand, $quoi, $ou, $etat, $notes] = point_ligne_date($x);
                $l[] = '- ' . $quand . ' : ' . $quoi . ($ou !== '' ? ' (' . $ou . ')' : '') . ' [' . $etat . ($notes !== '' ? ' ; ' . $notes : '') . ']';
            }
        }
        $l[] = '';
    }
    if (in_array('publications', $d['rubriques'], true)) {
        $l[] = 'PUBLICATIONS ET LETTRES PRÉVUES DANS LES SEPT JOURS';
        if (!$d['publications']) $l[] = 'Rien de prévu.';
        foreach ($d['publications'] as $p) $l[] = '- ' . date_fr($p['prevue_le'], true, false) . ' · ' . $p['canal'] . ' : ' . ($p['titre'] !== '' ? $p['titre'] : '(sans titre)') . ' [' . $p['statut'] . ']';
        $l[] = '';
    }
    if (in_array('vigilance', $d['rubriques'], true)) {
        $l[] = 'POINTS DE VIGILANCE';
        if (!$d['vigilance']) $l[] = 'Aucun.';
        foreach ($d['vigilance'] as $m) $l[] = '- ' . $m;
        $l[] = '';
    }
    return rtrim(implode("\n", $l));
}

/** Les rubriques en HTML, pour le corps du mail (styles en ligne : les messageries ne lisent rien d'autre). */
function point_html(array $d): string
{
    $c = mail_charte();
    $police = 'font-family:' . $c['sans'];
    $titre = fn(string $s) => '<h2 style="margin:28px 0 10px;font-family:' . $c['serif'] . ';font-size:21px;line-height:1.25;font-weight:400;color:' . $c['fond'] . '">' . e($s) . '</h2>';
    $vide = fn(string $s) => '<p style="margin:0 0 12px;' . $police . ';font-size:15px;line-height:1.5;color:' . $c['doux'] . '">' . e($s) . '</p>';
    $couleurs = ['a_valider' => ['#FCE9D9', '#8A3A07'], 'embargo' => ['#E6ECF5', '#12263F'], 'publie' => ['#E3F1E7', '#1F5F37'], 'non_publie' => ['#EEF1F5', '#586273']];
    $s = '';
    if (in_array('dates', $d['rubriques'], true)) {
        $s .= $titre($d['mois'] > 1 ? 'Les dates des ' . $d['mois'] . ' prochains mois' : 'Les dates du mois qui vient');
        if (!$d['dates']) $s .= $vide('Aucune date sur la période.');
        foreach ($d['dates'] as $mois => $lignes) {
            $s .= '<p style="margin:16px 0 6px;' . $police . ';font-size:12px;line-height:1.3;font-weight:600;letter-spacing:1.5px;text-transform:uppercase;color:' . $c['doux'] . '">' . e(mois_fr($mois)) . '</p>'
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse">';
            foreach ($lignes as $x) {
                [$quand, $quoi, $ou, $etat, $notes] = point_ligne_date($x);
                [$fond, $encre] = $couleurs[$x['publication'] ?? 'publie'] ?? ['#EEF1F5', '#586273'];
                $s .= '<tr><td valign="top" style="padding:9px 12px 9px 0;border-top:1px solid ' . $c['trait'] . ';' . $police . ';font-size:14px;line-height:1.45;color:' . $c['texte'] . ';width:34%"><strong>' . e($quand) . '</strong></td>'
                    . '<td valign="top" style="padding:9px 0;border-top:1px solid ' . $c['trait'] . ';' . $police . ';font-size:14px;line-height:1.45;color:' . $c['texte'] . '">' . e($quoi)
                    . ($ou !== '' ? '<br><span style="color:' . $c['doux'] . '">' . e($ou) . '</span>' : '')
                    . '<br><span style="display:inline-block;margin-top:4px;padding:2px 8px;border-radius:10px;background:' . $fond . ';color:' . $encre . ';font-size:12px;line-height:1.4">' . e($etat) . '</span>'
                    . ($notes !== '' ? ' <span style="color:' . $c['doux'] . ';font-size:12px">' . e($notes) . '</span>' : '') . '</td></tr>';
            }
            $s .= '</table>';
        }
    }
    $liste = function (array $lignes) use ($police, $c): string {
        $x = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse">';
        foreach ($lignes as $l) $x .= '<tr><td style="padding:8px 0;border-top:1px solid ' . $c['trait'] . ';' . $police . ';font-size:14px;line-height:1.45;color:' . $c['texte'] . '">' . $l . '</td></tr>';
        return $x . '</table>';
    };
    if (in_array('publications', $d['rubriques'], true)) {
        $s .= $titre('Publications et lettres prévues dans les sept jours');
        $s .= $d['publications'] ? $liste(array_map(fn($p) => '<strong>' . e(date_fr($p['prevue_le'], true, false)) . '</strong> · ' . e($p['canal']) . ' : ' . e($p['titre'] !== '' ? $p['titre'] : '(sans titre)')
            . ' <span style="color:' . $c['doux'] . ';font-size:12px">' . e($p['statut']) . '</span>', $d['publications'])) : $vide('Rien de prévu.');
    }
    if (in_array('vigilance', $d['rubriques'], true)) {
        $s .= $titre('Points de vigilance');
        $s .= $d['vigilance'] ? $liste(array_map('e', $d['vigilance'])) : $vide('Aucun.');
    }
    return $s;
}

/**
 * Envoie le point. $destinataires : ceux du réglage par défaut. Rend ['envoyes' => n, 'echecs' => n, 'adresses' => n].
 * Un mail par destinataire (personne ne voit les adresses des autres).
 */
function point_envoyer(?array $destinataires = null): array
{
    $r = point_reglages();
    $destinataires = $destinataires ?? $r['destinataires'];
    $d = point_donnees($r);
    $t = point_textes($d);
    $texte = point_texte($d);
    $lien = adresse_pupitre() !== '' ? adresse_pupitre() . '/index.php' : '';
    $o = ['titre' => $t['titre'], 'corps_html' => point_html($d), 'fin' => $t['fin'] ?? '', 'bouton' => $lien !== '' && $t['bouton'] !== '' ? [$t['bouton'], $lien] : null, 'nature' => 'point'];
    // le message HTML reprend le texte d'introduction (et non tout le texte seul, qui porte aussi les rubriques)
    $o['html'] = mail_gabarit($t['titre'], $t['texte'], $o);
    $bilan = ['envoyes' => 0, 'echecs' => 0, 'adresses' => count($destinataires)];
    foreach ($destinataires as $a) {
        $ok = envoyer_mail($a, '', $t['sujet'], $texte, $o);
        $bilan[$ok ? 'envoyes' : 'echecs']++;
    }
    return $bilan;
}

/** L'envoi programmé est-il dû maintenant ? Le jour dit, à partir de l'heure dite, une seule fois ce jour-là. */
function point_du(?array $reglages = null, ?int $maintenant = null): bool
{
    $r = $reglages ?? point_reglages();
    $t = $maintenant ?? time();
    if (!$r['actif'] || !$r['destinataires']) return false;
    if ((int) date('N', $t) !== $r['jour'] || (int) date('G', $t) < $r['heure']) return false;
    return reglage('point_equipe_le') !== date('Y-m-d', $t);
}

/** Appelé par les travaux réguliers : envoie le point s'il est dû. Rend 1 s'il est parti, 0 sinon. */
function point_lancer(): int
{
    if (!point_du()) return 0;
    reglage_ecrire('point_equipe_le', date('Y-m-d'));       // noté avant l'envoi : un échec ne le fait pas repartir à chaque tour
    $b = point_envoyer();
    journaliser('envoi', 'point', null, 'Point de l\'équipe : envoi programmé', null, $b);
    return $b['envoyes'] > 0 ? 1 : 0;
}

/** La date du prochain envoi programmé, en clair, ou '' s'il n'y en a pas. */
function point_prochain(?array $reglages = null): string
{
    $r = $reglages ?? point_reglages();
    if (!$r['actif'] || !$r['destinataires']) return '';
    for ($i = 0; $i < 8; $i++) {
        $t = strtotime(date('Y-m-d') . " +$i days");
        if ((int) date('N', $t) !== $r['jour']) continue;
        if ($i === 0 && (reglage('point_equipe_le') === date('Y-m-d') || (int) date('G') > 23)) continue;
        return date_fr(date('Y-m-d', $t), true) . ', à partir de ' . $r['heure'] . ' h';
    }
    return '';
}
