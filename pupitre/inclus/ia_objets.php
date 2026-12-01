<?php
/**
 * L'IA cherche les informations d'un objet qu'on vient de saisir : un concert, un album.
 *
 * Même règle que partout dans Pupitre : l'IA propose, une personne valide. L'IA lit le web (outil de recherche de
 * l'API, inclus/ia_recherche.php), ne propose que ce qu'elle a lu sur une page qu'elle cite, et seulement pour ce qui
 * manque à la fiche : rien de déjà saisi n'est jamais touché. Chaque information entre dans `propositions_ia`, avec sa
 * source ; la fiche la montre dans une carte « Infos trouvées par l'IA », où l'on coche ce qu'on reprend.
 *
 * Une proposition décidée (reprise ou écartée) reste en base : une nouvelle recherche ne la repropose pas.
 */

defined('PUPITRE') or exit;

/**
 * Champs d'une fiche que l'IA peut proposer : objet => [clé => [libellé, colonne, longueur maximale, nature]].
 * Natures : texte, url, annee, date, lignes (une ligne par élément, plusieurs éléments), maison (une fiche de l'annuaire).
 */
const INFOS_CHAMPS = [
    'concert' => [
        'ensemble' => ['Orchestre ou ensemble', 'ensemble_en', 255, 'texte'],
        'salle' => ['Salle', 'salle_en', 255, 'texte'],
        'ville' => ['Ville', 'ville_en', 120, 'texte'],
        'pays' => ['Pays', 'pays_en', 120, 'texte'],
        'lien_billetterie' => ['Billetterie', 'lien_billetterie', 500, 'url'],
        'page_organisateur' => ['Page de l\'organisateur', 'page_organisateur', 500, 'url'],
        'description' => ['Description', 'description_en', 1200, 'texte'],
        'mentions' => ['Informations complémentaires', 'mentions_en', 600, 'texte'],
    ],
    'disque' => [
        'maison' => ['Label', 'maison_id', 190, 'maison'],
        'annee' => ['Année', 'annee', 4, 'annee'],
        'date_sortie' => ['Date de sortie', 'date_sortie', 10, 'date'],
        'ensemble' => ['Orchestre ou ensemble', 'ensemble', 190, 'texte'],
        'descriptif' => ['Descriptif', 'descriptif_en', 1200, 'texte'],
        'compositeurs' => ['Compositeurs', 'compositeurs', 255, 'lignes'],
        'oeuvres' => ['Œuvres', 'oeuvres_en', 255, 'lignes'],
        'interpretes' => ['Interprètes', 'interpretes_en', 255, 'lignes'],
    ],
];

/** Une adresse débarrassée de ses paramètres de suivi (utm_…, fbclid…), le reste de sa requête gardé. '' si elle n'est pas une adresse complète. */
function url_sans_suivi(string $u): string
{
    $u = trim($u);
    if ($u === '' || !adresse_valide($u)) return '';
    $p = parse_url($u);
    if (empty($p['host'])) return '';
    $params = [];
    parse_str($p['query'] ?? '', $params);
    foreach (array_keys($params) as $k) if (preg_match('/^(utm_|fbclid|gclid|mc_|xtor|at_|cmp$)/i', (string) $k)) unset($params[$k]);
    return ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . ($p['path'] ?? '') . ($params ? '?' . http_build_query($params) : '');
}

/** La fiche d'un objet, lue pour la recherche : concert (concert_lire) ou album (disque_lire). null si elle n'existe pas. */
function infos_fiche(string $objet, int $id): ?array
{
    return $objet === 'concert' ? concert_lire($id) : ($objet === 'disque' ? disque_lire($id) : null);
}

/** Le nom d'une fiche, pour les messages et le journal. */
function infos_nom(string $objet, array $f): string
{
    return $objet === 'concert' ? (string) $f['titre_en'] : trim(preg_replace('/\*/', '', (string) $f['titre']));
}

/**
 * Ce qui manque à une fiche et que l'IA peut chercher : ['champs' => [clé => libellé], 'heures' => [dates sans heure], 'programme' => bool,
 * 'participants' => bool, 'liens' => bool]. Une salle, une ville ou un pays ne se cherchent pas pour une tournée : chaque date porte son lieu.
 */
function infos_manques(string $objet, array $f): array
{
    $m = ['champs' => [], 'heures' => [], 'programme' => false, 'participants' => false, 'liens' => false];
    foreach (INFOS_CHAMPS[$objet] as $cle => [$libelle, $col, , $nature]) {
        if ($objet === 'concert' && ($f['type'] ?? '') === 'tournee' && in_array($cle, ['salle', 'ville', 'pays'], true)) continue;
        $vide = $nature === 'annee' || $nature === 'maison' ? empty($f[$col]) : trim((string) ($f[$col] ?? '')) === '';
        if ($vide) $m['champs'][$cle] = $libelle;
    }
    if ($objet === 'concert') {
        foreach ($f['representations'] ?? [] as $r) if ($r['statut'] !== 'annulee' && !$r['heure']) $m['heures'][] = $r['date'];
        $m['programme'] = empty($f['programme']);
        $m['participants'] = empty($f['participants']);
    } else {
        $m['liens'] = empty($f['liens']) && trim((string) $f['lien']) === '';
    }
    return $m;
}

/** Y a-t-il quelque chose à chercher ? */
function infos_a_chercher(array $m): bool
{
    return $m['champs'] || $m['heures'] || $m['programme'] || $m['participants'] || $m['liens'];
}

/**
 * Cherche sur le web ce qui manque à la fiche d'un concert ou d'un album, et range les trouvailles « proposées ».
 * Rend [nombre de propositions, remarques de l'IA, erreur].
 */
function objet_infos_chercher(string $objet, int $id, ?int $tache_id = null): array
{
    $f = infos_fiche($objet, $id);
    if (!$f) return [0, '', 'Fiche introuvable.'];
    $nom = infos_nom($objet, $f);
    $manques = infos_manques($objet, $f);
    if (!infos_a_chercher($manques)) return [0, 'La fiche est déjà complète : il n\'y a rien à chercher.', ''];

    $connu = ['titre' => $nom];
    if ($objet === 'concert') {
        $connu += array_filter([
            'orchestre_ou_ensemble' => $f['ensemble_en'], 'salle' => $f['salle_en'], 'ville' => $f['ville_en'], 'pays' => $f['pays_en'],
            'billetterie' => $f['lien_billetterie'], 'page_organisateur' => $f['page_organisateur'], 'description' => couper((string) $f['description_en'], 300),
            'dates' => array_map(fn($r) => array_filter(['date' => $r['date'], 'heure' => $r['heure'], 'statut' => STATUTS[$r['statut']] ?? $r['statut'], 'salle' => $r['salle_en'], 'ville' => $r['ville_en']], fn($v) => $v !== null && $v !== ''), $f['representations']),
            'programme_deja_saisi' => array_map(fn($p) => trim($p['compositeur_en'] . ' : ' . $p['oeuvre_en'], ' :'), $f['programme']),
            'participants_deja_saisis' => array_map(fn($p) => trim($p['nom'] . ', ' . $p['role_en'], ' ,'), $f['participants']),
        ], fn($v) => $v !== '' && $v !== [] && $v !== null);
        $manque = array_merge(array_values($manques['champs']), $manques['heures'] ? ['heures (' . implode(', ', $manques['heures']) . ')'] : [],
            $manques['programme'] ? ['programme (œuvres)'] : [], $manques['participants'] ? ['participants (solistes…)'] : []);
    } else {
        $connu += array_filter([
            'annee' => $f['annee'], 'date_sortie' => $f['date_sortie'], 'label' => $f['maison'] ?? '', 'orchestre_ou_ensemble' => $f['ensemble'],
            'compositeurs' => lignes((string) $f['compositeurs']), 'oeuvres' => lignes((string) $f['oeuvres_en']), 'interpretes' => lignes((string) $f['interpretes_en']),
            'descriptif' => couper((string) $f['descriptif_en'], 300), 'liens_deja_saisis' => array_map(fn($l) => $l['nom'] . ' : ' . $l['url'], $f['liens'] ?? []),
        ], fn($v) => $v !== '' && $v !== [] && $v !== null);
        $manque = array_merge(array_values($manques['champs']), $manques['liens'] ? ['liens d\'écoute et de commande'] : []);
    }
    $demande = 'Fiche d\'un ' . ($objet === 'concert' ? 'concert' : 'album') . " à compléter :\n" . json_encode($connu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
        . "\n\nChef d'orchestre : " . (reglage('artiste_nom') ?: 'celui de ce site') . '. Aujourd\'hui : ' . aujourdhui() . '.'
        . "\nCe qui manque et que tu peux chercher : " . implode(' ; ', $manque) . '.'
        . "\nLe format de ta réponse est celui d'un " . ($objet === 'concert' ? 'concert' : 'album') . '.';
    $r = ia_chercher('recherche d\'infos (' . ($objet === 'concert' ? 'concert' : 'album') . ')', ia_consignes('chercher-infos'), $demande, ['recherches' => 6, 'effort' => 'medium'], $tache_id);
    if (!$r['ok']) return [0, '', $r['erreur']];
    $d = json_extraire($r['texte']);
    if ($d === null) return [0, '', 'La réponse de l\'IA n\'a pas pu être lue. Rien n\'a été retenu : réessayez.'];
    $n = infos_poser($objet, $id, $f, $manques, $d);
    $remarques = trim((string) ($d['remarques'] ?? ''));
    journaliser('creation', $objet, $id, $nom . ' : recherche d\'infos par l\'IA', null, array_filter(['proposees' => $n, 'remarques' => $remarques, 'recherches' => $r['recherches']]));
    return [$n, $remarques, ''];
}

/** Une proposition de plus : rangée « proposée » sauf si la même a déjà été décidée ou posée. Rend 1 si elle entre, 0 sinon. */
function infos_ranger(string $objet, int $id, string $champ, string $cle, string $valeur, string $source, string $confiance): int
{
    if (trim($valeur) === '') return 0;
    if (bd_valeur('SELECT 1 FROM propositions_ia WHERE objet = ? AND objet_id = ? AND champ = ? AND cle = ? AND valeur = ? LIMIT 1', [$objet, $id, $champ, $cle, $valeur])) return 0;
    bd_inserer('propositions_ia', ['objet' => $objet, 'objet_id' => $id, 'champ' => $champ, 'cle' => mb_substr($cle, 0, 500), 'valeur' => $valeur,
        'source' => mb_substr(url_sans_suivi($source), 0, 500), 'confiance' => in_array($confiance, ['haute', 'moyenne'], true) ? $confiance : '']);
    return 1;
}

/**
 * Range ce que l'IA propose : seulement pour ce qui manque, seulement avec une source lue (une adresse complète) et une confiance
 * « haute » ou « moyenne ». Les propositions encore en attente d'une recherche précédente sont remplacées. Rend le nombre de propositions posées.
 */
function infos_poser(string $objet, int $id, array $f, array $manques, array $d): int
{
    bd_requete("DELETE FROM propositions_ia WHERE objet = ? AND objet_id = ? AND etat = 'propose'", [$objet, $id]);
    $n = 0;
    $bonne = function ($x): bool {
        return is_array($x) && in_array($x['confiance'] ?? '', ['haute', 'moyenne'], true) && url_sans_suivi((string) ($x['source'] ?? '')) !== '';
    };
    foreach (INFOS_CHAMPS[$objet] as $cle => [, , $max, $nature]) {
        if (!isset($manques['champs'][$cle])) continue;
        $x = $d['champs'][$cle] ?? null;
        if (!$bonne($x)) continue;
        $v = $x['valeur'] ?? null;
        $valeur = '';
        if ($nature === 'lignes') {
            $l = array_values(array_filter(array_map(fn($s) => mb_substr(trim((string) $s), 0, $max), is_array($v) ? $v : preg_split('/\R/', (string) $v)), 'strlen'));
            $valeur = implode("\n", array_slice($l, 0, 40));
        } else {
            $v = is_scalar($v) ? trim(preg_replace('/\s+/u', ' ', (string) $v)) : '';
            if ($nature === 'url') $valeur = url_sans_suivi($v);
            elseif ($nature === 'annee') $valeur = preg_match('/^(19|20)\d{2}$/', $v) ? $v : '';
            elseif ($nature === 'date') $valeur = preg_match('/^\d{4}(-(0[1-9]|1[0-2])(-(0[1-9]|[12]\d|3[01]))?)?$/', $v) ? $v : '';
            else $valeur = mb_substr($v, 0, $max);
        }
        $n += infos_ranger($objet, $id, $cle, '', $valeur, (string) $x['source'], (string) $x['confiance']);
    }
    if ($objet === 'concert') {
        foreach (is_array($d['heures'] ?? null) ? $d['heures'] : [] as $x) {
            if (!$bonne($x) || !in_array($x['date'] ?? '', $manques['heures'], true)) continue;
            $h = heure_lire((string) ($x['heure'] ?? ''));
            if ($h) $n += infos_ranger('concert', $id, 'heure', (string) $x['date'], $h, (string) $x['source'], (string) $x['confiance']);
        }
        if ($manques['programme']) {
            $l = [];
            foreach (is_array($d['programme'] ?? null) ? $d['programme'] : [] as $x) {
                if (!$bonne($x)) continue;
                $c = mb_substr(trim((string) ($x['compositeur'] ?? '')), 0, 255);
                $o = mb_substr(trim((string) ($x['oeuvre'] ?? '')), 0, 500);
                if ($c !== '' || $o !== '') $l[] = ['compositeur' => $c, 'oeuvre' => $o, 'source' => (string) $x['source'], 'confiance' => (string) $x['confiance']];
            }
            if ($l) $n += infos_ranger('concert', $id, 'programme', '', json_encode(array_slice($l, 0, 30), JSON_UNESCAPED_UNICODE), (string) $l[0]['source'], (string) $l[0]['confiance']);
        }
        if ($manques['participants']) {
            $l = [];
            foreach (is_array($d['participants'] ?? null) ? $d['participants'] : [] as $x) {
                if (!$bonne($x)) continue;
                $nom = mb_substr(trim((string) ($x['nom'] ?? '')), 0, 255);
                // l'artiste du site n'est pas un participant : il dirige tous ses concerts
                if ($nom === '' || normaliser($nom) === normaliser((string) reglage('artiste_nom'))) continue;
                $l[] = ['nom' => $nom, 'role' => mb_substr(trim((string) ($x['role'] ?? '')), 0, 255), 'source' => (string) $x['source'], 'confiance' => (string) $x['confiance']];
            }
            if ($l) $n += infos_ranger('concert', $id, 'participants', '', json_encode(array_slice($l, 0, 30), JSON_UNESCAPED_UNICODE), (string) $l[0]['source'], (string) $l[0]['confiance']);
        }
    } elseif ($manques['liens']) {
        foreach (is_array($d['liens'] ?? null) ? $d['liens'] : [] as $x) {
            if (!$bonne($x)) continue;
            $url = url_sans_suivi((string) ($x['url'] ?? ''));
            $nature = ($x['nature'] ?? '') === 'commande' ? 'commande' : 'ecoute';
            if ($url === '') continue;
            $n += infos_ranger('disque', $id, 'lien', $url, json_encode(['nature' => $nature, 'nom' => mb_substr(trim((string) ($x['nom'] ?? '')), 0, 120), 'url' => $url], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) $x['source'], (string) $x['confiance']);
        }
    }
    if ($n) $GLOBALS['notifications_perimees'] = true;
    return $n;
}

/** Tâche de fond : chercher les infos d'une fiche. Charge : objet (concert ou disque), id. */
function objet_infos_tache(array $t): string
{
    $objet = (string) ($t['charge']['objet'] ?? '');
    [$n, $remarques, $erreur] = objet_infos_chercher($objet, (int) ($t['charge']['id'] ?? 0), (int) $t['id']);
    if ($erreur !== '') throw new ErreurLisible($erreur);
    return $n ? pluriel($n, 'information trouvée', 'informations trouvées') . ', à relire sur la fiche : reprenez ce qui est juste.' . ($remarques !== '' ? ' ' . $remarques : '')
        : 'Rien de plus trouvé avec assez de certitude.' . ($remarques !== '' ? ' ' . $remarques : '');
}

/** Les propositions en attente d'un objet. */
function infos_propositions(string $objet, int $id): array
{
    return bd_lignes("SELECT * FROM propositions_ia WHERE objet = ? AND objet_id = ? AND etat = 'propose' ORDER BY id", [$objet, $id]);
}

/** Libellé et texte lisible d'une proposition : [libellé, valeur affichée]. */
function infos_afficher(string $objet, array $p): array
{
    $champ = (string) $p['champ'];
    if (isset(INFOS_CHAMPS[$objet][$champ])) return [INFOS_CHAMPS[$objet][$champ][0], (string) $p['valeur']];
    $v = json_decode((string) $p['valeur'], true);
    return match ($champ) {
        'heure' => ['Heure du ' . date_fr((string) $p['cle'], false, false), heure_fr((string) $p['valeur'])],
        'programme' => ['Programme (' . pluriel(count((array) $v), 'œuvre', 'œuvres') . ')', implode("\n", array_map(fn($x) => trim(($x['compositeur'] ?? '') . ' : ' . ($x['oeuvre'] ?? ''), ' :'), (array) $v))],
        'participants' => ['Participants (' . count((array) $v) . ')', implode("\n", array_map(fn($x) => trim(($x['nom'] ?? '') . ', ' . ($x['role'] ?? ''), ' ,'), (array) $v))],
        'lien' => [(NATURES_LIEN[$v['nature'] ?? ''] ?? 'Lien'), trim(($v['nom'] ?? '') . ' · ' . ($v['url'] ?? ''), ' ·')],
        default => [$champ, (string) $p['valeur']],
    };
}

/** Marque une proposition décidée. */
function infos_decider(int $pid, string $etat): void
{
    bd_modifier('propositions_ia', ['etat' => $etat, 'decide_le' => date('Y-m-d H:i:s')], ['id' => $pid]);
}

/**
 * Reprend une proposition dans la fiche. Ce qui a été saisi depuis n'est jamais écrasé. Rend '' si la proposition est reprise,
 * sinon pourquoi elle ne l'est pas.
 */
function infos_reprendre(array $p): string
{
    $objet = (string) $p['objet'];
    $id = (int) $p['objet_id'];
    $f = infos_fiche($objet, $id);
    if (!$f) return 'La fiche n\'existe plus.';
    $nom = infos_nom($objet, $f);
    $champ = (string) $p['champ'];
    $valeur = (string) $p['valeur'];
    $note = ' (proposition de l\'IA reprise)';
    if (isset(INFOS_CHAMPS[$objet][$champ])) {
        [$libelle, $col, , $nature] = INFOS_CHAMPS[$objet][$champ];
        if (($nature === 'annee' || $nature === 'maison') ? !empty($f[$col]) : trim((string) $f[$col]) !== '') return $libelle . ' a été renseigné depuis.';
        if ($nature === 'maison') {
            $mid = fiche_assurer('maison_de_disques', $valeur);
            if (!$mid) return 'Le label n\'a pas pu être créé.';
            objet_enregistrer('disques', $id, ['maison_id' => $mid], 'disque', $nom . ' : ' . $libelle . $note);
        } elseif ($nature === 'annee') {
            objet_enregistrer('disques', $id, ['annee' => (int) $valeur], 'disque', $nom . ' : ' . $libelle . $note);
        } else {
            $maj = [$col => $valeur];
            if ($objet === 'disque' && $champ === 'ensemble' && ($e = fiche_trouver($valeur, ['orchestre', 'ensemble']))) $maj['ensemble_id'] = $e;
            objet_enregistrer($objet === 'concert' ? 'concerts' : 'disques', $id, $maj, $objet, $nom . ' : ' . $libelle . $note);
            if ($objet === 'concert') {
                if (in_array($champ, ['ensemble', 'salle'], true)) { concert_relier_tout($id); concert_orchestre_reconnaitre($id); }
                // le fuseau de la salle se déduit du pays et de la ville, quand on les connaît enfin
                $c = bd_ligne('SELECT fuseau, pays_en, ville_en FROM concerts WHERE id = ?', [$id]);
                if ($c && $c['fuseau'] === '' && in_array($champ, ['pays', 'ville'], true) && ($z = fuseau_deviner((string) $c['pays_en'], (string) $c['ville_en'], $f['representations'][0]['date'] ?? null)) !== '') bd_modifier('concerts', ['fuseau' => $z], ['id' => $id]);
            }
        }
    } elseif ($champ === 'heure') {
        $rep = array_values(array_filter($f['representations'], fn($r) => $r['date'] === (string) $p['cle']))[0] ?? null;
        if (!$rep) return 'Cette date n\'existe plus.';
        if ($rep['heure']) return 'L\'heure a été renseignée depuis.';
        bd_modifier('representations', ['heure' => $valeur], ['id' => $rep['id']]);
        journaliser('modification', 'concert', $id, $nom . ', ' . date_fr($rep['date']) . ' : heure' . $note, ['heure' => null], ['heure' => $valeur]);
    } elseif ($champ === 'programme') {
        if ($f['programme']) return 'Le programme a été saisi depuis.';
        $l = json_decode($valeur, true) ?: [];
        foreach ($l as $i => $x) bd_inserer('programme', ['concert_id' => $id, 'ordre' => $i, 'compositeur_id' => fiche_trouver((string) $x['compositeur'], ['compositeur']), 'compositeur_en' => (string) $x['compositeur'], 'oeuvre_en' => (string) $x['oeuvre']]);
        journaliser('modification', 'concert', $id, $nom . ', programme' . $note, ['programme' => []], ['programme' => array_map(fn($x) => ['compositeur_en' => $x['compositeur'], 'oeuvre_en' => $x['oeuvre']], $l)]);
    } elseif ($champ === 'participants') {
        if ($f['participants']) return 'Les participants ont été saisis depuis.';
        $l = json_decode($valeur, true) ?: [];
        foreach ($l as $i => $x) bd_inserer('participants', ['concert_id' => $id, 'ordre' => $i, 'nom' => (string) $x['nom'], 'role_en' => (string) $x['role']]);
        participants_relier($id);
        journaliser('modification', 'concert', $id, $nom . ', participants' . $note, ['participants' => []], ['participants' => array_map(fn($x) => ['nom' => $x['nom'], 'role_en' => $x['role']], $l)]);
    } elseif ($champ === 'lien') {
        $l = json_decode($valeur, true) ?: [];
        if (empty($l['url']) || bd_valeur('SELECT 1 FROM disques_liens WHERE disque_id = ? AND url = ? LIMIT 1', [$id, $l['url']])) return 'Ce lien est déjà dans la fiche.';
        $nature = ($l['nature'] ?? '') === 'commande' ? 'commande' : 'ecoute';
        $plateforme = plateforme_deviner((string) ($l['nom'] ?? ''), (string) $l['url']);
        $nom_lien = trim((string) ($l['nom'] ?? '')) ?: ($plateforme !== '' ? PLATEFORMES[$plateforme][0] : (string) parse_url((string) $l['url'], PHP_URL_HOST));
        $ordre = (int) bd_valeur('SELECT COALESCE(MAX(ordre), -1) + 1 FROM disques_liens WHERE disque_id = ? AND nature = ?', [$id, $nature]);
        bd_inserer('disques_liens', ['disque_id' => $id, 'nature' => $nature, 'plateforme' => $plateforme, 'nom' => mb_substr($nom_lien, 0, 120), 'url' => mb_substr((string) $l['url'], 0, 500), 'ordre' => $ordre]);
        journaliser('modification', 'disque', $id, $nom . ' : lien « ' . NATURES_LIEN[$nature] . ' »' . $note, null, ['nom' => $nom_lien, 'url' => $l['url']]);
    } else {
        return 'Proposition inconnue.';
    }
    $GLOBALS['donnees_modifiees'] = true;
    return '';
}

/**
 * Traite les envois de la carte « Infos trouvées par l'IA » d'une fiche (actions infos_chercher, infos_reprendre, infos_ecarter) puis
 * redirige. À appeler en tête de l'écran, avant toute sortie. $adresse : l'écran de la fiche.
 */
function infos_traiter(string $objet, int $id, string $adresse): void
{
    $action = recu('action');
    if (!est_post() || !in_array($action, ['infos_chercher', 'infos_reprendre', 'infos_ecarter'], true) || !infos_fiche($objet, $id)) return;
    if ($action === 'infos_chercher') {
        if (!ia_configuree()) message('erreur', 'L\'IA n\'est pas configurée (ANTHROPIC_API_KEY dans pupitre/.env).');
        elseif (!infos_a_chercher(infos_manques($objet, infos_fiche($objet, $id)))) message('ok', 'La fiche est déjà complète : il n\'y a rien à chercher.');
        else {
            $tache = tache_creer('objet_infos', ['objet' => $objet, 'id' => $id]);
            if (!taches_lancer_en_fond()) message('alerte', 'La recherche attend le prochain passage des tâches de fond (cron).');
            rediriger($adresse . (str_contains($adresse, '?') ? '&' : '?') . 'tache=' . $tache . '#infos-ia');
        }
    } else {
        $voulues = array_values(array_unique(array_filter(array_map('intval', is_array($_POST['prop'] ?? null) ? $_POST['prop'] : []))));
        if (!$voulues) message('alerte', 'Cochez au moins une information.');
        $reprises = 0;
        $refus = [];
        foreach ($voulues as $pid) {
            $p = bd_ligne("SELECT * FROM propositions_ia WHERE id = ? AND objet = ? AND objet_id = ? AND etat = 'propose'", [$pid, $objet, $id]);
            if (!$p) continue;
            if ($action === 'infos_ecarter') { infos_decider($pid, 'ecartee'); continue; }
            $pourquoi = infos_reprendre($p);
            if ($pourquoi === '') { infos_decider($pid, 'reprise'); $reprises++; } else { infos_decider($pid, 'ecartee'); $refus[] = $pourquoi; }
        }
        if ($action === 'infos_reprendre') {
            if ($reprises) message('ok', pluriel($reprises, 'information reprise', 'informations reprises') . ' dans la fiche. Relisez-la : elle n\'est publiée sur le site qu\'avec la prochaine publication.');
            foreach (array_unique($refus) as $r) message('alerte', $r);
        } elseif ($voulues) {
            message('ok', 'Propositions écartées : elles ne reviendront pas.');
        }
        $GLOBALS['notifications_perimees'] = true;
    }
    rediriger($adresse . '#infos-ia');
}

/**
 * La carte « Infos trouvées par l'IA » d'une fiche : le bouton de recherche, le suivi de la recherche en cours, et les propositions à cocher.
 * $adresse : l'écran de la fiche (pour le suivi).
 */
function infos_carte(string $objet, int $id): string
{
    $f = infos_fiche($objet, $id);
    if (!$f) return '';
    $props = infos_propositions($objet, $id);
    $tache = recu_entier('tache') ? tache_lire((int) recu_entier('tache')) : null;
    if ($tache && ($tache['type'] ?? '') !== 'objet_infos') $tache = null;
    $manques = infos_manques($objet, $f);
    $h = '<div class="carte" id="infos-ia"><div class="carte__tete"><h2>Infos trouvées par l\'IA</h2><span class="carte__compte">' . count($props) . '</span></div>';
    if ($tache) $h .= suivi_tache($tache);
    if ($props) {
        $h .= '<form method="post">' . champ_csrf() . '<ul class="items infos-ia">';
        foreach ($props as $p) {
            [$libelle, $texte] = infos_afficher($objet, $p);
            $h .= '<li><label class="infos-ia__ligne"><input type="checkbox" name="prop[]" value="' . (int) $p['id'] . '" checked> <span><strong>' . e($libelle) . '</strong><br><span class="infos-ia__valeur">' . nl2br(e($texte)) . '</span></span></label>'
                . '<span class="discret">' . ($p['source'] !== '' ? '<a href="' . e($p['source']) . '" target="_blank" rel="noopener">page lue</a>' : '') . ($p['confiance'] !== '' ? ' · confiance ' . e($p['confiance']) : '') . '</span></li>';
        }
        $h .= '</ul><p class="actions"><button type="submit" name="action" value="infos_reprendre" class="bouton bouton--petit bouton--sombre">Reprendre ce qui est coché</button> '
            . '<button type="submit" name="action" value="infos_ecarter" class="bouton bouton--petit">Écarter ce qui est coché</button></p>'
            . '<p class="aide">Rien n\'entre dans la fiche tant que vous ne l\'avez pas repris. Chaque information vient d\'une page que l\'IA a lue : ouvrez-la pour vérifier.</p></form>';
    } elseif (!$tache) {
        $h .= '<p class="rien">' . (infos_a_chercher($manques) ? 'Rien de proposé pour l\'instant. L\'IA peut chercher sur le web ce qui manque à cette fiche : '
            . e(mb_strtolower(implode(', ', array_filter(array_merge(array_values($manques['champs']), $manques['heures'] ? ['heures'] : [], $manques['programme'] ? ['programme'] : [], $manques['participants'] ? ['participants'] : [], $manques['liens'] ? ['liens'] : []))))) . '.'
            : 'La fiche est complète : il n\'y a rien à chercher.') . '</p>';
    }
    if (infos_a_chercher($manques) || $tache) {
        $h .= '<form method="post" class="actions">' . champ_csrf() . '<button type="submit" name="action" value="infos_chercher" class="bouton bouton--petit"'
            . (ia_configuree() ? '' : ' disabled title="L\'IA n\'est pas configurée"') . '>' . icone('ia') . ($props ? 'Chercher de nouveau' : 'Chercher les infos avec l\'IA') . '</button></form>';
    }
    return $h . '</div>';
}
