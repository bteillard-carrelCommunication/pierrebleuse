<?php
/**
 * Périodes d'activité artistique (07/12/2026) : production lyrique, résidence, répétitions, enregistrement, tournée, autre.
 *
 * Une période a un début et une fin, une institution ou un orchestre, un lieu, une description, un visuel facultatif
 * (médiathèque). Elle peut réunir des concerts de l'agenda sans les dupliquer (periodes_concerts). Elle suit le même
 * statut de publication que les concerts (PUBLICATIONS, publication_changer : inclus/agenda.php) : seule une période
 * « publiée » sort sur le site, dans data/agenda.js sous la clé « periodes » (inclus/site/export.php), où elle prend
 * place dans la chronologie de l'agenda avec son propre dessin (js/agenda.js, repli_agenda).
 * Les textes se saisissent dans la langue de rédaction et se traduisent sur l'écran « Traductions » (TRADUISIBLES).
 */

defined('PUPITRE') or exit;

const TYPES_PERIODE = [
    'production_lyrique' => 'Production lyrique',
    'residence' => 'Résidence artistique',
    'repetitions' => 'Répétitions',
    'enregistrement' => 'Enregistrement',
    'tournee' => 'Tournée',
    'autre' => 'Autre activité',
];

function periode_lire(int $id): ?array
{
    $p = bd_ligne('SELECT * FROM periodes WHERE id = ?', [$id]);
    if (!$p) return null;
    $p['concerts'] = periode_concerts($id);
    return $p;
}

/** Les concerts rattachés à une période, dans l'ordre de leur première date. */
function periode_concerts(int $periode_id): array
{
    return bd_lignes("SELECT c.id, c.cle, c.titre_en, c.ville_en, c.publication, (SELECT MIN(r.date) FROM representations r WHERE r.concert_id = c.id) AS premiere
        FROM periodes_concerts x JOIN concerts c ON c.id = x.concert_id WHERE x.periode_id = ? ORDER BY premiere, c.id", [$periode_id]);
}

/** Les périodes auxquelles un concert est rattaché. */
function periodes_de_concert(int $concert_id): array
{
    if (!bd_table_existe('periodes_concerts')) return [];
    return bd_lignes('SELECT p.* FROM periodes_concerts x JOIN periodes p ON p.id = x.periode_id WHERE x.concert_id = ? ORDER BY p.debut, p.id', [$concert_id]);
}

/**
 * Les périodes, avec le nombre de concerts rattachés. Filtres : type, publication, du et au (une période qui touche
 * l'intervalle), q (titre, institution, ville, lieu). Dans l'ordre de leur début.
 */
function periodes_lister(array $filtres = []): array
{
    $ou = ['1'];
    $params = [];
    if (!empty($filtres['type']) && isset(TYPES_PERIODE[$filtres['type']])) { $ou[] = 'p.type = ?'; $params[] = $filtres['type']; }
    if (!empty($filtres['publication']) && isset(PUBLICATIONS[$filtres['publication']])) { $ou[] = 'p.publication = ?'; $params[] = $filtres['publication']; }
    if (!empty($filtres['du'])) { $ou[] = 'p.fin >= ?'; $params[] = $filtres['du']; }
    if (!empty($filtres['au'])) { $ou[] = 'p.debut <= ?'; $params[] = $filtres['au']; }
    if (trim((string) ($filtres['q'] ?? '')) !== '') {
        $comme = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim((string) $filtres['q'])) . '%';
        $ou[] = '(p.titre_en LIKE ? OR p.institution_en LIKE ? OR p.ville_en LIKE ? OR p.salle_en LIKE ?)';
        array_push($params, $comme, $comme, $comme, $comme);
    }
    return bd_lignes('SELECT p.*, (SELECT COUNT(*) FROM periodes_concerts x WHERE x.periode_id = p.id) AS nb_concerts FROM periodes p WHERE ' . implode(' AND ', $ou) . ' ORDER BY p.debut, p.fin, p.id', $params);
}

/** La clé d'une période dans les fichiers du site : « periode-2027-red-fox », unique. */
function periode_cle(string $titre, string $debut, ?int $sauf = null): string
{
    $base = 'periode-' . substr($debut, 0, 4) . '-' . (slug($titre, 40) ?: 'activite');
    $cle = $base;
    $n = 2;
    while (bd_valeur('SELECT id FROM periodes WHERE cle = ? AND id <> ?', [$cle, $sauf ?? 0])) $cle = $base . '-' . $n++;
    return $cle;
}

/**
 * Enregistre une période depuis un formulaire : [identifiant, erreurs]. Une nouvelle période naît « à valider ».
 * $f['concerts'] : les identifiants des concerts rattachés (la clé absente laisse les rattachements tels quels).
 */
function periode_enregistrer(?int $id, array $f): array
{
    $t = fn(string $k, int $max = 255) => mb_substr(trim((string) ($f[$k] ?? '')), 0, $max);
    $erreurs = [];
    $d = recu_tr($f, 'titre', 255) + recu_tr($f, 'institution', 255) + recu_tr($f, 'salle', 255) + recu_tr($f, 'ville', 120) + recu_tr($f, 'pays', 120) + recu_tr($f, 'description', 5000) + [
        'type' => isset(TYPES_PERIODE[$f['type'] ?? '']) ? $f['type'] : 'autre',
        'debut' => $t('debut', 10),
        'fin' => $t('fin', 10),
        'media_id' => ctype_digit((string) ($f['media_id'] ?? '')) ? (int) $f['media_id'] : null,
        'notes_internes' => $t('notes_internes', 5000),
    ];
    if ($d['titre_en'] === '') $erreurs[] = 'Le titre est obligatoire.';
    if (!date_valide($d['debut']) || !date_valide($d['fin'])) $erreurs[] = 'Les dates de début et de fin s\'écrivent AAAA-MM-JJ.';
    elseif ($d['fin'] < $d['debut']) $erreurs[] = 'La fin ne peut pas précéder le début.';
    if ($d['media_id'] && !bd_valeur("SELECT id FROM medias WHERE id = ? AND type = 'image'", [$d['media_id']])) $erreurs[] = 'Le visuel choisi n\'est pas une image de la médiathèque.';
    $concerts = array_values(array_unique(array_filter(array_map('intval', is_array($f['concerts'] ?? null) ? $f['concerts'] : []))));
    if ($erreurs) return [$id, $erreurs];

    return [bd_transaction(function () use ($id, $d, $concerts, $f) {
        if ($id === null) {
            $d['cle'] = periode_cle($d['titre_en'], $d['debut']);
            $d['publication'] = 'a_valider';
            $id = objet_enregistrer('periodes', null, $d, 'periode', $d['titre_en']);
        } else {
            objet_enregistrer('periodes', $id, $d, 'periode', $d['titre_en']);
        }
        if (array_key_exists('concerts', $f)) periode_concerts_poser($id, $concerts, $d['titre_en']);
        return $id;
    }), []];
}

/** Rattache à une période exactement ces concerts (ceux qui existent) ; journalise le changement. */
function periode_concerts_poser(int $periode_id, array $concert_ids, string $titre): void
{
    $avant = array_map('intval', bd_colonne('SELECT concert_id FROM periodes_concerts WHERE periode_id = ? ORDER BY concert_id', [$periode_id]));
    $voulus = [];
    if ($concert_ids) {
        $marques = implode(',', array_fill(0, count($concert_ids), '?'));
        $voulus = array_map('intval', bd_colonne("SELECT id FROM concerts WHERE id IN ($marques) ORDER BY id", $concert_ids));
    }
    if ($avant === $voulus) return;
    bd_supprimer('periodes_concerts', ['periode_id' => $periode_id]);
    foreach ($voulus as $cid) bd_inserer('periodes_concerts', ['periode_id' => $periode_id, 'concert_id' => $cid]);
    $noms = fn(array $ids) => $ids ? array_values(bd_colonne('SELECT titre_en FROM concerts WHERE id IN (' . implode(',', $ids) . ') ORDER BY id')) : [];
    journaliser('modification', 'periode', $periode_id, $titre . ', concerts rattachés', ['concerts' => $noms($avant)], ['concerts' => $noms($voulus)]);
}

function periode_supprimer(int $id): void
{
    $p = bd_ligne('SELECT * FROM periodes WHERE id = ?', [$id]);
    if (!$p) return;
    bd_transaction(function () use ($id, $p) {
        bd_supprimer('periodes_concerts', ['periode_id' => $id]);
        bd_requete("DELETE FROM traductions WHERE objet = 'periodes' AND objet_id = ?", [(string) $id]);
        objet_supprimer('periodes', $id, 'periode', $p['titre_en']);
    });
    $GLOBALS['traductions_perimees'] = true;
}

/** Change le statut de publication d'une période (publication_changer). Rend un message d'erreur, ou null. */
function periode_publication_changer(int $id, string $nouveau, array $champs = [], bool $automatique = false): ?string
{
    return publication_changer('periodes', $id, $nouveau, $champs, $automatique);
}

/** Les périodes sous embargo dont l'échéance est arrivée : publiées, sans personne (travaux réguliers). Rend leur nombre. */
function periodes_publier_programmees(): int
{
    if (!bd_table_existe('periodes')) return 0;
    $n = 0;
    foreach (bd_colonne("SELECT id FROM periodes WHERE publication = 'embargo' AND publier_le IS NOT NULL AND publier_le <= ? ORDER BY publier_le, id", [date('Y-m-d H:i:s')]) as $id) {
        if (publication_changer('periodes', (int) $id, 'publie', [], true) === null) $n++;
    }
    return $n;
}

/** Où se tient une période, en une ligne : lieu, ville, pays. */
function periode_lieu(array $p): string
{
    return implode(', ', array_filter([$p['salle_en'], $p['ville_en'], $p['pays_en']], 'strlen'));
}

/** « 13 mars – 28 avril 2027 », « 13–15 avril 2027 », « 16 mai 2027 » : la plage d'une période, en français, pour Pupitre. */
function periode_plage(string $debut, string $fin): string
{
    if ($debut === $fin) return date_fr($debut);
    [$ya, $ma, $da] = array_map('intval', explode('-', $debut));
    [$yb, $mb] = array_map('intval', explode('-', $fin));
    if ($ya === $yb && $ma === $mb) return ($da === 1 ? '1er' : $da) . '–' . date_fr($fin);
    if ($ya === $yb) return date_fr($debut, false, false) . ' – ' . date_fr($fin);
    return date_fr($debut) . ' – ' . date_fr($fin);
}
