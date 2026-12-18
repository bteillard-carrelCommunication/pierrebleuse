<?php
/**
 * Règles de préparation de la communication : ce qui se prépare tout seul.
 *
 * Une règle ne publie rien et n'envoie rien : elle crée, à sa date, une action de communication
 * « à préparer », déjà rattachée à ses concerts, que l'on complète, corrige, déplace ou supprime
 * comme n'importe quelle autre. Trois règles (écran « Règles de préparation ») :
 *
 *   lettre du mois       à partir du 20 (réglable), la lettre du mois suivant est préparée : son objet,
 *                        les concerts annoncés de ce mois, sa date d'envoi prévue. Une alerte la signale ;
 *   lettre trimestrielle les mois choisis, la lettre est l'édition trimestrielle : s'y ajoutent les grandes
 *                        dates des douze mois à venir (les concerts « à la une ») ;
 *   annonce de concert   pour chaque concert annoncé, une publication par réseau choisi, prévue tant de
 *                        jours avant sa première date ; l'IA en propose le texte, en anglais, d'après la fiche.
 *
 * Deux repères, réglés sur le même écran, sans rien préparer d'eux-mêmes (1.13) :
 *   depot                la zone de dépôt des images est créée et partagée avec le contact « communication »
 *                        tant de jours avant la première date (2 : J-2 ; depot.php, depots_inviter_avant) ;
 *   retour               « In pictures », le retour en images, se prévoit tant de jours après la dernière date
 *                        (3 : J+3) ; c'est la date proposée, qui se déplace à la main (agenda de la communication).
 *
 * Chaque occurrence d'une règle a une clé (« lettre-mois:2026-12 », « annonce:c12:instagram ») gardée dans
 * `regles_occurrences` : elle n'est préparée qu'une fois, et une action supprimée à la main ne revient pas.
 * Une action créée à la main pour le même concert et le même réseau vaut l'occurrence : rien n'est doublé.
 *
 * Les règles tournent à chaque passage du cron et, sans cron, à l'ouverture du tableau de bord.
 */

defined('PUPITRE') or exit;

const REGLES_DEFAUT = [
    'lettre' => ['active' => 1, 'jour' => 20, 'envoi' => 28, 'trimestres' => [1, 4, 7, 10]],
    'annonce' => ['active' => 1, 'jours' => 14, 'canaux' => ['instagram', 'facebook'], 'ia' => 1],
    'depot' => ['jours' => 2],
    'retour' => ['jours' => 3],
];
const MOIS_EN_LETTRES = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
/** Formats de visuel attendus par réseau : [libellé, largeur, hauteur]. Le premier est celui du fil. */
const FORMATS_VISUEL = [
    'instagram' => [['Fil, portrait', 1080, 1350], ['Carré', 1080, 1080], ['Story ou reel', 1080, 1920]],
    'facebook' => [['Publication', 1200, 630], ['Portrait', 1080, 1350]],
    'linkedin' => [['Publication', 1200, 627], ['Portrait', 1080, 1350]],
    'youtube' => [['Vignette', 1280, 720]],
    'autre' => [['Paysage', 1200, 630]],
];

/** Les règles en vigueur : les réglages enregistrés, complétés par les valeurs par défaut. */
function regles(): array
{
    $r = json_decode(reglage('regles_communication'), true);
    $r = is_array($r) ? $r : [];
    $l = array_merge(REGLES_DEFAUT['lettre'], is_array($r['lettre'] ?? null) ? $r['lettre'] : []);
    $a = array_merge(REGLES_DEFAUT['annonce'], is_array($r['annonce'] ?? null) ? $r['annonce'] : []);
    $d = array_merge(REGLES_DEFAUT['depot'], is_array($r['depot'] ?? null) ? $r['depot'] : []);
    $t = array_merge(REGLES_DEFAUT['retour'], is_array($r['retour'] ?? null) ? $r['retour'] : []);
    return [
        'lettre' => ['active' => (int) !empty($l['active']), 'jour' => max(1, min(28, (int) $l['jour'])), 'envoi' => max(1, min(28, (int) $l['envoi'])),
            'trimestres' => array_values(array_filter(array_map('intval', (array) $l['trimestres']), fn($m) => $m >= 1 && $m <= 12))],
        'annonce' => ['active' => (int) !empty($a['active']), 'jours' => max(1, min(90, (int) $a['jours'])), 'ia' => (int) !empty($a['ia']),
            'canaux' => array_values(array_intersect(array_keys(canaux_de('social')), (array) $a['canaux']))],
        'depot' => ['jours' => max(0, min(30, (int) $d['jours']))],
        'retour' => ['jours' => max(0, min(60, (int) $t['jours']))],
    ];
}

/**
 * Les règles sont-elles en service ? Elles le deviennent quand le pilote enregistre leurs réglages une première
 * fois : rien ne se prépare tant que personne n'a relu ce qu'elles vont faire.
 */
function regles_en_service(): bool
{
    return reglage('regles_communication') !== '';
}

/** Concerts annoncés (ou publiés) qui ont une date dans la période : [id, …], dans l'ordre des dates. */
function concerts_annonces(string $du, string $au, bool $a_la_une = false): array
{
    return array_map('intval', bd_colonne("SELECT c.id FROM concerts c JOIN representations r ON r.concert_id = c.id
        WHERE r.statut IN ('annoncee', 'publiee') AND r.date BETWEEN ? AND ? AND c.type <> 'disque' AND c.publie = 1" . ($a_la_une ? ' AND c.temps_fort = 1' : '') . '
        GROUP BY c.id ORDER BY MIN(r.date)', [$du, $au]));
}

/** Une occurrence est-elle déjà préparée (ou l'a-t-elle été) ? */
function regle_faite(string $cle): bool
{
    return (bool) bd_valeur('SELECT 1 FROM regles_occurrences WHERE cle = ?', [$cle]);
}

/** Crée l'action d'une occurrence, et retient l'occurrence. Rend l'identifiant de l'action. */
function regle_preparer(string $cle, array $action, array $concerts): int
{
    return bd_transaction(function () use ($cle, $action, $concerts) {
        $libelle = (CANAUX[$action['canal']][0] ?? '') . ' · ' . $action['titre'];
        $id = (int) objet_enregistrer('communications', null, $action + ['statut' => 'a_preparer', 'origine' => 'regle', 'regle' => $cle], 'communication', $libelle . ' (préparée par une règle)');
        foreach (array_unique($concerts) as $c) bd_inserer('communications_concerts', ['communication_id' => $id, 'concert_id' => (int) $c]);
        bd_requete('INSERT INTO regles_occurrences (cle, communication_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE communication_id = VALUES(communication_id)', [$cle, $id]);
        return $id;
    });
}

/**
 * Applique les règles. $jour : la date tenue pour aujourd'hui (pour les essais). $a_blanc : ne prépare rien,
 * dit seulement ce qui le serait (l'aperçu de l'écran des règles).
 * Rend ce qui vient d'être préparé : [[clé, identifiant de l'action (0 à blanc), libellé, date prévue], …].
 */
function regles_appliquer(?string $jour = null, bool $a_blanc = false): array
{
    if (!bd_table_existe('regles_occurrences') || (!$a_blanc && !regles_en_service())) return [];
    $jour = $jour ?? aujourdhui();
    $r = regles();
    $faites = [];

    // ---- la lettre du mois suivant, à partir du jour dit ; l'édition trimestrielle, les mois choisis
    if ($r['lettre']['active'] && (int) substr($jour, 8, 2) >= $r['lettre']['jour']) {
        $mois = date('Y-m', strtotime(substr($jour, 0, 7) . '-01 +1 month'));
        $trimestrielle = in_array((int) substr($mois, 5, 2), $r['lettre']['trimestres'], true);
        $cle = ($trimestrielle ? 'lettre-trimestre:' : 'lettre-mois:') . $mois;
        // une seule lettre par mois : l'édition trimestrielle tient lieu de lettre du mois
        if (!regle_faite('lettre-mois:' . $mois) && !regle_faite('lettre-trimestre:' . $mois)) {
            $nom = MOIS_EN_LETTRES[(int) substr($mois, 5, 2) - 1] . ' ' . substr($mois, 0, 4);
            $debut = $mois . '-01';
            $du_mois = concerts_annonces($debut, date('Y-m-t', strtotime($debut)));
            $grandes = $trimestrielle ? concerts_annonces($debut, date('Y-m-d', strtotime($debut . ' +12 months')), true) : [];
            // le jour d'envoi : ce mois-ci s'il suit le jour de préparation (le 28 pour une lettre préparée le 20), sinon le mois de la lettre (le 1er)
            $envoi = ($r['lettre']['envoi'] > $r['lettre']['jour'] ? substr($jour, 0, 8) : $mois . '-') . sprintf('%02d', $r['lettre']['envoi']);
            if ($envoi <= $jour) $envoi = ajouter_jours($jour, 3);
            $modele_lettre = bd_table_existe('modeles_lettre') ? modele_lettre_pour($trimestrielle ? 'trimestre' : 'mois') : null;
            $id = $a_blanc ? 0 : regle_preparer($cle, ($modele_lettre ? ['modele_lettre_id' => (int) $modele_lettre['id']] : []) + ['canal' => 'lettre', 'titre' => ($trimestrielle ? 'Lettre trimestrielle · ' : 'Lettre de ') . $nom, 'texte' => '', 'prevue_le' => $envoi . ' 10:00:00',
                'notes' => 'Préparée par la règle « lettre du mois » : ' . pluriel(count($du_mois), 'concert annoncé', 'concerts annoncés') . ' en ' . $nom
                    . ($trimestrielle ? ', ' . pluriel(count($grandes), 'grande date', 'grandes dates') . ' sur douze mois (concerts « à la une »)' : '') . '. Reste à écrire : le sujet éditorial.'], array_merge($du_mois, $grandes));
            $faites[] = [$cle, $id, ($trimestrielle ? 'Lettre trimestrielle · ' : 'Lettre de ') . $nom . ' (' . pluriel(count($du_mois), 'concert', 'concerts') . ($trimestrielle ? ', ' . pluriel(count($grandes), 'grande date', 'grandes dates') : '') . ')', $envoi];
        }
    }

    // ---- une publication d'annonce par concert annoncé et par réseau choisi
    if ($r['annonce']['active'] && $r['annonce']['canaux']) {
        $horizon = ajouter_jours($jour, $r['annonce']['jours'] + 30);
        $modeles = bd_table_existe('modeles_publication');
        // un concert s'annonce avant sa première date : celui qui a déjà commencé (ou qui a lieu aujourd'hui) ne s'annonce plus
        foreach (bd_lignes("SELECT c.id, c.titre_en, MIN(r.date) AS premiere FROM concerts c JOIN representations r ON r.concert_id = c.id
                WHERE r.statut IN ('annoncee', 'publiee') AND c.type <> 'disque' AND c.publie = 1 GROUP BY c.id, c.titre_en HAVING MIN(r.date) > ? AND MIN(r.date) <= ? ORDER BY premiere", [$jour, $horizon]) as $c) {
            $ensemble = [];
            foreach ($r['annonce']['canaux'] as $canal) {
                $cle = 'annonce:c' . $c['id'] . ':' . $canal;
                if (regle_faite($cle)) continue;
                // une publication déjà prévue à la main pour ce concert sur ce réseau vaut l'annonce ; pas un « In pictures » (modèle « retour »),
                // qui se prévoit désormais à l'avance depuis l'agenda de la communication (1.13)
                $deja = bd_valeur('SELECT k.id FROM communications k JOIN communications_concerts x ON x.communication_id = k.id'
                    . ($modeles ? ' LEFT JOIN modeles_publication m ON m.id = k.modele_id' : '') . ' WHERE x.concert_id = ? AND k.canal = ?'
                    . ($modeles ? " AND COALESCE(m.disposition, '') <> 'retour'" : '') . ' ORDER BY k.id LIMIT 1', [$c['id'], $canal]);
                if ($deja) { if (!$a_blanc) bd_requete('INSERT IGNORE INTO regles_occurrences (cle, communication_id) VALUES (?, ?)', [$cle, $deja]); continue; }
                $quand = max(ajouter_jours($jour, 1), ajouter_jours($c['premiere'], -$r['annonce']['jours']));
                if ($a_blanc) { $faites[] = [$cle, 0, (CANAUX[$canal][0] ?? $canal) . ' · ' . $c['titre_en'], $quand]; continue; }
                $modele_annonce = bd_table_existe('modeles_publication') ? modele_par_cle('annonce') : null;
                $id = regle_preparer($cle, ($modele_annonce ? ['modele_id' => (int) $modele_annonce['id']] : []) + ['canal' => $canal, 'titre' => mb_substr('Annonce · ' . $c['titre_en'], 0, 255), 'texte' => '', 'prevue_le' => $quand . ' 10:00:00',
                    'notes' => 'Préparée par la règle « annonce de concert » : ' . $r['annonce']['jours'] . ' jours avant le ' . date_fr($c['premiere']) . '. Reste à faire : relire le texte, ajouter le visuel.'], [(int) $c['id']]);
                if ($r['annonce']['ia'] && ia_configuree()) tache_creer('publication_redaction', ['communication' => $id]);
                $faites[] = [$cle, $id, (CANAUX[$canal][0] ?? $canal) . ' · ' . $c['titre_en'], $quand];
                $ensemble[] = $id;
            }
            if (count($ensemble) > 1 && bd_colonne_existe('communications', 'lot')) bd_requete('UPDATE communications SET lot = ? WHERE id IN (' . implode(',', $ensemble) . ')', [$ensemble[0]]);
        }
    }
    if ($faites && !$a_blanc) {
        reglage_ecrire('regles_le', date('Y-m-d H:i:s'));
        $GLOBALS['donnees_modifiees'] = true;
    }
    return $faites;
}

/** Les concerts d'une action, tels qu'une lettre ou une publication les présente : dates, lieu, programme, liens. */
function communication_concerts(array $ids, ?string $mois = null, bool $court = false): array
{
    $l = [];
    foreach (array_values(array_filter(array_map('intval', $ids))) as $id) {
        $c = bd_ligne('SELECT * FROM concerts WHERE id = ?', [$id]);
        if (!$c) continue;
        // une date annoncée, ou une date passée qui n'a pas été annulée : un concert qui a eu lieu se raconte même si son statut n'a jamais été « annoncé »
        $reps = bd_lignes("SELECT * FROM representations WHERE concert_id = ? AND (statut IN ('annoncee', 'publiee') OR (date < ? AND statut <> 'annulee')) ORDER BY date, heure", [$id, aujourdhui()]);
        if (!$reps) continue;
        $du_mois = $mois !== null && (bool) array_filter($reps, fn($r) => substr($r['date'], 0, 7) === $mois);
        // dans la lettre d'un mois, les dates déjà passées à son envoi ne s'annoncent plus
        if ($mois !== null && ($a_venir = array_values(array_filter($reps, fn($r) => $r['date'] >= $mois . '-01')))) $reps = $a_venir;
        $l[] = [
            'id' => $id, 'titre' => $c['titre_en'], 'orchestre' => $c['ensemble_en'], 'a_la_une' => (bool) $c['temps_fort'],
            'du_mois' => $du_mois,
            'dates' => array_map(fn($r) => ['date' => $r['date'], 'heure' => $r['heure'] ? substr($r['heure'], 0, 5) : null,
                'salle' => lieu($r, $c, 'salle'), 'ville' => lieu($r, $c, 'ville'), 'pays' => lieu($r, $c, 'pays'), 'billetterie' => $r['lien_billetterie'] ?: $c['lien_billetterie']], $reps),
            'programme' => array_map(fn($p) => trim($p['compositeur_en'] . ' : ' . $p['oeuvre_en'], ' :'), bd_lignes('SELECT compositeur_en, oeuvre_en FROM programme WHERE concert_id = ? ORDER BY ordre, id', [$id])),
            'avec' => array_map(fn($p) => trim($p['nom'] . ($p['role_en'] !== '' ? ', ' . $p['role_en'] : '')), bd_lignes('SELECT nom, role_en FROM participants WHERE concert_id = ? ORDER BY ordre, id', [$id])),
            'description' => $court ? '' : trim((string) $c['description_en']),
            'page' => site_adresse() . 'concerts.html#c-' . rawurlencode((string) $c['cle']),
            'organisateur' => (string) $c['page_organisateur'],
        ];
        if ($court) { $l[count($l) - 1]['programme'] = array_slice($l[count($l) - 1]['programme'], 0, 3); $l[count($l) - 1]['avec'] = array_slice($l[count($l) - 1]['avec'], 0, 3); }
    }
    usort($l, fn($a, $b) => $a['dates'][0]['date'] <=> $b['dates'][0]['date']);
    return $l;
}

/** Des dates en clair, en anglais, regroupées par mois : « 13, 15 & 18 Mar », « 28 Feb & 1 Mar ». */
function dates_en_clair(array $dates): string
{
    $par_mois = [];
    foreach (array_unique($dates) as $d) $par_mois[date('M', strtotime($d)) . (substr($d, 0, 4) !== substr($dates[0], 0, 4) ? ' ' . substr($d, 0, 4) : '')][] = (int) substr($d, 8, 2);
    $morceaux = [];
    foreach ($par_mois as $mois => $jours) {
        $dernier = array_pop($jours);
        $morceaux[] = ($jours ? implode(', ', $jours) . ' & ' : '') . $dernier . ' ' . $mois;
    }
    return implode(' & ', $morceaux);
}

/** La liste des concerts d'une lettre, en clair et en anglais : une ligne par concert, prête à relire ou à copier. */
function lettre_liste(array $concerts): string
{
    $lignes = [];
    foreach ($concerts as $c) {
        $d = $c['dates'][0];
        $lignes[] = dates_en_clair(array_column($c['dates'], 'date')) . ' · ' . $c['titre'] . (($ou = implode(', ', array_filter([$d['salle'], $d['ville']], 'strlen'))) !== '' ? ' · ' . $ou : '') . "\n" . $c['page'];
    }
    return implode("\n\n", $lignes);
}

/**
 * Demande à l'IA le texte d'une publication, en anglais : d'après le texte de départ écrit par l'équipe quand il y en a un
 * (elle l'adapte au réseau), et d'après les fiches des concerts associés. Le texte est rangé
 * dans `proposition` : il ne devient celui de la publication que lorsqu'une personne le reprend.
 * Rend [texte, remarques, erreur].
 */
function publication_rediger(int $communication_id, ?int $tache_id = null): array
{
    $a = communication_lire($communication_id);
    if (!$a || canal_famille($a['canal']) !== 'social') return ['', '', 'Publication introuvable.'];
    $modele = !empty($a['modele_id']) ? modele_lire((int) $a['modele_id']) : null;
    $mois = ($modele['disposition'] ?? '') === 'mois' && preg_match('/^\d{4}-\d{2}$/', (string) ($a['periode'] ?? '')) ? $a['periode'] : null;
    $concerts = communication_concerts($a['concerts'], $mois, $mois !== null);
    if ($mois !== null) $concerts = array_slice(array_values(array_filter($concerts, fn($c) => $c['du_mois'])), 0, 14);
    $depart = trim((string) $a['texte']);
    if (!$concerts && $depart === '') return ['', '', 'Écrivez un texte de départ, ou associez un concert annoncé : l\'IA rédige d\'après l\'un ou l\'autre.'];
    $comptes = [];
    $dieses = [];
    foreach (parties_prenantes($a['concerts']) as $p) {
        $c = $p['comptes'][$a['canal']] ?? null;
        if ($c && $c['etat'] === 'verifie' && $c['identifiant'] !== '') $comptes[] = ['nom' => $p['nom'], 'identifiant' => $c['identifiant']];
        foreach (preg_split('/[\s,;]+/', (string) $p['mots_diese']) as $m) if ($m !== '') $dieses[] = '#' . ltrim($m, '#');
    }
    $demande = "Réseau : " . (CANAUX[$a['canal']][0] ?? $a['canal']) . "\nArtiste (celui qui publie) : " . (reglage('artiste_nom') ?: 'le chef d\'orchestre') . "\n"
        . "Aujourd'hui : " . aujourdhui() . ($a['prevue_le'] ? ' ; publication prévue le ' . substr($a['prevue_le'], 0, 10) : '') . "\n"
        . ($a['titre'] !== '' ? "Intention notée par l'équipe : " . $a['titre'] . "\n" : '')
        . ($depart !== '' ? "\nTexte de départ écrit par l'équipe, à adapter à ce réseau :\n<<<\n" . $depart . "\n>>>\n" : '')
        . ($modele ? "Modèle de publication choisi : « " . $modele['nom'] . " »" . ($mois ? ' ; mois présenté : ' . date('F Y', strtotime($mois . '-01')) : '') . "\n" : '')
        . ($concerts ? "\nConcerts (faits tirés des fiches) :\n" . json_encode($concerts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
            : "\nAucun concert n'est associé : ne cite ni date ni lieu qui ne figure dans le texte de départ.")
        . (($modele['disposition'] ?? '') === 'retour' && $concerts ? "\n\nCe que la presse a dit de ce concert (extraits vérifiés seulement ; sans extrait, n'en parle pas) :\n"
            . json_encode(array_values(array_filter(array_map(fn($p) => array_filter(['media' => $p['media'], 'titre' => $p['titre'], 'extrait' => $p['extrait']], fn($v) => $v !== ''), concert_presse((int) $concerts[0]['id'])), fn($p) => !empty($p['extrait']))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '')
        . "\n\nComptes vérifiés à identifier sur ce réseau : " . ($comptes ? json_encode($comptes, JSON_UNESCAPED_UNICODE) : 'aucun')
        . "\nMots-dièse de l'équipe : " . ($dieses ? implode(' ', array_unique($dieses)) : 'aucun');
    $schema = schema_objet(['texte' => ['type' => 'string'], 'remarques' => ['type' => 'string']]);
    $consigne = ia_consignes('publication-reseau') . ($modele && trim((string) $modele['consigne']) !== '' ? "\n\n## Modèle de publication : " . $modele['nom'] . "\n" . trim((string) $modele['consigne']) : '');
    [$d, $erreur] = ia_structure('rédaction d\'une publication (' . $a['canal'] . ')', $consigne, [ia_bloc_texte($demande)], $schema,
        fn(array $d) => trim((string) ($d['texte'] ?? '')) === '' ? ['le texte est vide'] : [], 'medium', $tache_id);
    if ($d === null) {
        // l'IA n'a pas répondu : le texte du modèle prend le relais, à compléter, pour que la publication ne reste pas vide
        if ($depart === '' && ($repli = publication_texte_repli($a)) !== '') {
            bd_modifier('communications', ['texte' => $repli], ['id' => $communication_id]);
            $erreur .= ' Le texte de repli du modèle a été posé : complétez-le.';
        }
        return ['', '', $erreur];
    }
    $texte = trim((string) $d['texte']);
    bd_modifier('communications', ['proposition' => $texte, 'proposition_le' => date('Y-m-d H:i:s')], ['id' => $communication_id]);
    return [$texte, trim((string) ($d['remarques'] ?? '')), ''];
}

/** Tâche de fond : rédaction d'une publication. Charge : communication. */
function publication_redaction_tache(array $t): string
{
    [$texte, $remarques, $erreur] = publication_rediger((int) ($t['charge']['communication'] ?? 0), (int) $t['id']);
    if ($erreur !== '') throw new ErreurLisible($erreur);
    return 'Texte proposé (' . mb_strlen($texte) . ' caractères) : à relire sur la publication.' . ($remarques !== '' ? ' ' . $remarques : '');
}

/** Les visuels d'une publication : les médias que l'on y a joints, avec leur fiche. Ils ne partent jamais sur le site. */
function publication_visuels(int $communication_id): array
{
    $medias = medias_par_id();
    $l = [];
    foreach (bd_lignes("SELECT * FROM medias_usages WHERE objet = 'communications' AND objet_id = ? AND role = 'visuel' ORDER BY ordre, id", [(string) $communication_id]) as $u) {
        $u['media'] = $medias[(int) $u['media_id']] ?? null;
        if ($u['media']) $l[] = $u;
    }
    return $l;
}

/** Joint un média de la médiathèque à une publication (une seule fois). Rend vrai s'il vient d'être joint. */
function visuel_joindre(int $communication_id, int $media_id): bool
{
    $a = bd_ligne('SELECT * FROM communications WHERE id = ?', [$communication_id]);
    $m = bd_ligne('SELECT * FROM medias WHERE id = ?', [$media_id]);
    if (!$a || !$m || !in_array($m['type'], ['image', 'video'], true)) return false;
    if (bd_valeur("SELECT 1 FROM medias_usages WHERE objet = 'communications' AND objet_id = ? AND role = 'visuel' AND media_id = ?", [(string) $communication_id, $media_id])) return false;
    $ordre = (int) bd_valeur("SELECT COALESCE(MAX(ordre), -1) + 1 FROM medias_usages WHERE objet = 'communications' AND objet_id = ? AND role = 'visuel'", [(string) $communication_id]);
    objet_enregistrer('medias_usages', null, ['media_id' => $media_id, 'objet' => 'communications', 'objet_id' => (string) $communication_id, 'role' => 'visuel', 'nature' => $m['type'] === 'video' ? 'video' : 'image', 'publie' => 0, 'ordre' => $ordre],
        'visuel', (CANAUX[$a['canal']][0] ?? 'Publication') . ' · « ' . communication_libelle($a) . ' » · ' . media_nom($m));
    return true;
}

/**
 * Répartit un visuel entre les réseaux d'une publication : il est joint à ceux dont il tient un format attendu ; s'il
 * ne tient le format d'aucun (ou si c'est une vidéo), il est joint à tous, et chaque fiche le signale « hors des formats
 * attendus ». Rend les noms des réseaux servis.
 */
function visuels_repartir(array $actions, int $media_id): array
{
    $m = bd_ligne('SELECT * FROM medias WHERE id = ?', [$media_id]);
    if (!$m) return [];
    $au_format = $m['type'] === 'image' ? array_filter($actions, fn($x) => visuel_format((int) $m['largeur'], (int) $m['hauteur'], $x['canal']) !== '') : [];
    $servis = [];
    foreach ($au_format ?: $actions as $x) {
        visuel_joindre((int) $x['id'], $media_id);
        $servis[] = CANAUX[$x['canal']][0] ?? $x['canal'];
    }
    return $servis;
}

/**
 * Les formats de visuel qu'attendent les réseaux d'une publication, sans doublon (deux formats de mêmes proportions à
 * 3 % près n'en font qu'un) : [['cle', 'libelle', 'largeur', 'hauteur', 'reseaux' => noms], …].
 */
function formats_attendus(array $actions): array
{
    $l = [];
    foreach ($actions as $x) {
        foreach (FORMATS_VISUEL[$x['canal']] ?? FORMATS_VISUEL['autre'] as [$libelle, $largeur, $hauteur]) {
            $nom = CANAUX[$x['canal']][0] ?? $x['canal'];
            foreach ($l as &$f) {
                if (abs($f['largeur'] / $f['hauteur'] - $largeur / $hauteur) / ($largeur / $hauteur) <= 0.03) {
                    if (!in_array($nom, $f['reseaux'], true)) $f['reseaux'][] = $nom;
                    continue 2;
                }
            }
            unset($f);
            $l[] = ['cle' => $largeur . 'x' . $hauteur, 'libelle' => $libelle, 'largeur' => $largeur, 'hauteur' => $hauteur, 'reseaux' => [$nom]];
        }
        unset($f);
    }
    return $l;
}

/**
 * Les textes que le gabarit de visuel propose pour une publication, tirés de la fiche de son premier concert :
 * ['date', 'titre', 'mention', 'lieu']. Sans concert : l'intitulé de la publication. Tout se corrige avant de générer.
 */
function gabarit_textes(array $a): array
{
    $c = communication_concerts($a['concerts'])[0] ?? null;
    if (!$c) return ['date' => '', 'titre' => preg_replace('/^Annonce · /u', '', trim((string) $a['titre'])), 'mention' => '', 'lieu' => ''];
    $a_venir = array_values(array_filter(array_column($c['dates'], 'date'), fn($d) => $d >= aujourdhui())) ?: array_column($c['dates'], 'date');
    $d = $c['dates'][0];
    return [
        'date' => preg_match('/\d{4}$/', $jours = dates_en_clair($a_venir)) ? $jours : $jours . ' ' . substr(end($a_venir), 0, 4),
        'titre' => (string) $c['titre'],
        'mention' => (string) $c['orchestre'] !== (string) $c['titre'] ? (string) $c['orchestre'] : '',
        'lieu' => implode(', ', array_filter([$d['salle'], $d['ville']], 'strlen')),
    ];
}

/** Le logo de l'artiste, tel que le site le montre sur fond sombre : son adresse vue de Pupitre, ou '' s'il n'y en a pas. */
function gabarit_logo(): string
{
    $racine = site_racine();
    $f = $racine !== '' ? (glob($racine . '/assets/img/logo-*-blanc.png') ?: []) : [];
    return $f ? chemin_pupitre() . '/../assets/img/' . rawurlencode(basename($f[0])) : '';
}

/** Le format d'un visuel face à ceux qu'attend un réseau : le libellé du format qu'il tient (à 3 % près), ou ''. */
function visuel_format(?int $largeur, ?int $hauteur, string $canal): string
{
    if (!$largeur || !$hauteur) return '';
    foreach (FORMATS_VISUEL[$canal] ?? FORMATS_VISUEL['autre'] as [$libelle, $l, $h]) {
        if (abs($largeur / $hauteur - $l / $h) / ($l / $h) <= 0.03) return $libelle;
    }
    return '';
}

// ---------- Blocs visuels : compléter les champs d'une image avec l'IA ----------

/** Fichier où attend la proposition de l'IA pour un élément de bloc visuel. */
function visuel_proposition_fichier(int $element_id): string
{
    return dossier(STOCKAGE . '/ia') . '/visuel-' . $element_id . '.json';
}

function visuel_proposition(int $element_id): ?array
{
    $f = visuel_proposition_fichier($element_id);
    $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
    return is_array($d) ? $d : null;
}

/**
 * Demande à l'IA de regarder l'image d'un élément de bloc visuel (pour une vidéo : son image d'attente) et de
 * proposer son texte alternatif (en anglais) et son cadrage. La proposition attend dans stockage/ia/ : rien
 * n'est écrit dans l'élément tant qu'une personne ne la reprend pas. Rend [proposition, erreur].
 */
function visuel_completer(int $element_id, ?int $tache_id = null): array
{
    $e = element_lire($element_id);
    if (!$e) return [null, 'Élément introuvable.'];
    $medias = medias_par_id();
    $m = $e['media'] ?? ($medias[(int) $e['media_id']] ?? null);
    if ($m && $m['type'] !== 'image') $m = $medias[(int) ($e['affiche_id'] ?? 0)] ?? null;         // une vidéo : son image d'attente
    $fichier = $m ? media_fichier($m) : '';
    if (!$m || $fichier === '') return [null, 'L\'IA a besoin d\'un fichier image déposé dans la médiathèque (pour une vidéo : son image d\'attente).'];
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($fichier);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return [null, 'Ce format d\'image ne se lit pas par l\'IA (JPEG, PNG ou WebP attendus).'];
    if (filesize($fichier) > 4500000) return [null, 'Cette image est trop lourde pour être lue par l\'IA (4,5 Mo au plus) : déposez-en une version allégée.'];
    $bloc = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode((string) file_get_contents($fichier))]];
    $demande = "Site du chef d'orchestre : " . (reglage('artiste_nom') ?: 'non précisé') . ".\nL'image sert dans le bloc « " . $e['objet_id'] . " » de la page d'accueil, en grand format."
        . (trim((string) $e['alt_en']) !== '' ? "\nTexte alternatif actuel (à améliorer s'il le faut) : " . $e['alt_en'] : '');
    $point = ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => '[horizontal, vertical], en pourcentage, de 0 à 100'];
    $schema = schema_objet(['alt' => ['type' => 'string'], 'position' => $point, 'mobile' => $point, 'remarque' => ['type' => 'string']]);
    $bornes = fn($p) => is_array($p) && count($p) === 2 && min($p) >= 0 && max($p) <= 100;
    [$d, $erreur] = ia_structure('complément d\'un visuel', ia_consignes('visuel'), [$bloc, ia_bloc_texte($demande)], $schema,
        fn(array $d) => array_filter([trim((string) ($d['alt'] ?? '')) === '' ? 'le texte alternatif est vide' : '', $bornes($d['position'] ?? null) ? '' : 'position : deux nombres de 0 à 100', $bornes($d['mobile'] ?? null) ? '' : 'mobile : deux nombres de 0 à 100']),
        'medium', $tache_id);
    if ($d === null) return [null, $erreur];
    $p = ['alt' => mb_substr(trim((string) $d['alt']), 0, 500), 'position' => array_map('intval', $d['position']), 'mobile' => array_map('intval', $d['mobile']), 'remarque' => trim((string) ($d['remarque'] ?? '')), 'le' => date('Y-m-d H:i:s')];
    file_put_contents(visuel_proposition_fichier($element_id), json_encode($p, JSON_UNESCAPED_UNICODE));
    return [$p, ''];
}

/** Tâche de fond : compléter un visuel. Charge : element. */
function visuel_completer_tache(array $t): string
{
    [$p, $erreur] = visuel_completer((int) ($t['charge']['element'] ?? 0), (int) $t['id']);
    if ($erreur !== '') throw new ErreurLisible($erreur);
    return 'Proposition prête : texte alternatif et cadrage, à reprendre ou à écarter.' . ($p['remarque'] !== '' ? ' ' . $p['remarque'] : '');
}
