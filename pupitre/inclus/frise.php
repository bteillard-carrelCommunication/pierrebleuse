<?php
/**
 * Agenda de la communication (1.13, 18/12/2026) : la saison en frise, et le parcours de chaque concert.
 *
 * NIVEAU 1 (page « frise ») : les concerts d'une saison (septembre à août) sur une ligne, une colonne chacun, dans l'ordre des
 *   dates ; la ligne « aujourd'hui » ; au-dessus, deux lignes pour les lettres, indépendantes des concerts : les mensuelles et
 *   les trimestrielles. Pour chaque concert : ses infos, son statut sur le site, ses publications (l'annonce avant le concert,
 *   « In pictures » après), sa zone de dépôt, son parcours en miniature.
 * NIVEAU 2 (la même page, et en tête de la fiche du concert) : le parcours d'un concert, étape par étape :
 *   site          la mise en ligne (le statut de publication du concert) ;
 *   annonce       la publication « next concert », J-n (règle « annonce », écran « Règles de préparation ») ;
 *   zone          la zone de dépôt des images, créée et partagée J-n (réglage « zone de dépôt » : l'invitation part d'elle-même) ;
 *   concert       ses dates ;
 *   retour        « In pictures », le retour en images, J+n après la dernière date (réglage « In pictures ») ; sa date se
 *                 déplace à la main, et l'on en ajoute autant qu'il faut ;
 *   publication   toute autre publication rattachée au concert (« Les concerts du mois », publication libre).
 * Rien ne se saisit ici : tout se lit dans ce que Pupitre tient déjà (concerts, représentations, communications, zones de
 * dépôt). Les seuls gestes propres à la frise : déplacer la date d'une publication pas encore partie (frise_deplacer) et
 * ajouter un « In pictures » à une date choisie (écran « prevoir », modèle « retour »).
 *
 * L'état d'une étape (ETATS_FRISE) : fait, programme, afaire, bientot (sous FRISE_BIENTOT jours, ou en attente d'un geste),
 * retard, bloque (attend autre chose : les images), avenir (pas encore préparée : une règle ou un geste viendra), na (non
 * applicable), manque (passée sans être faite, sur un concert clos depuis FRISE_CLOS jours), concert, jour.
 *
 * 1.14 (19/12/2026) :
 *   - la fiche d'un concert montre toujours « Next concert » et « In pictures », une pastille par réseau (FRISE_PASTILLES),
 *     colorée selon l'échéance (frise_pastille) : rouge en retard, orange J-1 et J, vert fait (plein) ou à deux jours et plus
 *     (contour) ;
 *   - les concerts passés restent sur la frise, accessibles, grisés (CSS .frise-concert--passe) ;
 *   - l'annonce « Next concert » est UNE étape par concert, même si ses publications forment plusieurs lots : deux actions
 *     sur le même réseau y sont signalées « en double », avec un lien vers chacune (avant : une étape par lot, d'où
 *     l'annonce affichée deux fois) ;
 *   - la zone de dépôt compte aussi les liens laissés (table depots_liens, migration 032).
 */

defined('PUPITRE') or exit;

const FRISE_BIENTOT = 7;          // jours : une étape à faire si proche devient « à faire bientôt »
const FRISE_CLOS = 30;            // jours après la dernière date : ce qui n'a pas été fait n'est plus « en retard », mais « non fait »
const FRISE_ATTENTE_IMAGES = 3;   // jours après la dernière date : une zone partagée sans image devient une étape en retard
const FRISE_RESEAUX = ['instagram', 'facebook', 'linkedin'];      // montrés sur chaque publication, même sans action (« non applicable »)
const FRISE_PASTILLES = ['instagram', 'facebook'];                // la fiche d'un concert sur la frise : Next concert et In pictures, toujours (1.14)
/** couleur d'une pastille => son sens, pour la légende */
const FRISE_COULEURS = ['fait' => 'Publié ou programmé', 'avenir' => 'Échéance à deux jours ou plus', 'proche' => 'Échéance demain ou aujourd\'hui (J-1, J)', 'retard' => 'En retard'];
/** état => [libellé, classe de la puce, pictogramme] */
const ETATS_FRISE = [
    'fait' => ['Fait', 'puce--ok', 'coche'],
    'programme' => ['Programmé', 'puce--accent', 'programmee'],
    'afaire' => ['À faire', 'puce--info', ''],
    'bientot' => ['À faire bientôt', 'puce--alerte', 'horloge'],
    'retard' => ['En retard', 'puce--erreur', 'alerte'],
    'bloque' => ['En attente', 'puce--alerte', 'horloge'],
    'avenir' => ['Pas encore préparé', 'puce--avenir', ''],
    'na' => ['Non applicable', 'puce--na', ''],
    'manque' => ['Non fait', 'puce--na', ''],
    'concert' => ['Concert', 'puce--info', ''],
    'jour' => ['Aujourd\'hui', 'puce--jour', ''],
];
const FRISE_ORDRE = ['site' => 0, 'annonce' => 1, 'zone' => 2, 'concert' => 3, 'retour' => 4, 'publication' => 5];
const FRISE_VOIR = ['tous' => 'Tous', 'traiter' => 'À traiter', 'une' => 'À la une'];

// ---------- le temps ----------

/** « 13/03 », ou « 13/03/2027 » avec l'année. */
function frise_date(?string $iso, bool $annee = false): string
{
    if (!$iso) return '';
    return substr($iso, 8, 2) . '/' . substr($iso, 5, 2) . ($annee ? '/' . substr($iso, 0, 4) : '');
}

/** Jours de $a à $b (dates AAAA-MM-JJ). */
function frise_ecart(string $a, string $b): int
{
    return (int) round((strtotime(substr($b, 0, 10) . ' 12:00') - strtotime(substr($a, 0, 10) . ' 12:00')) / 86400);
}

/** « aujourd'hui », « demain », « dans 12 jours », « hier », « il y a 4 jours ». */
function frise_dans(int $n): string
{
    return match (true) { $n === 0 => 'aujourd\'hui', $n === 1 => 'demain', $n > 1 => 'dans ' . $n . ' jours', $n === -1 => 'hier', default => 'il y a ' . -$n . ' jours' };
}

/** « J-14 », « J », « J+3 ». */
function frise_j(int $n): string
{
    return $n === 0 ? 'J' : ($n > 0 ? 'J+' . $n : 'J' . $n);
}

/** L'année de septembre de la saison d'une date : 2026 pour septembre 2026 à août 2027. */
function saison_de(string $jour): int
{
    $a = (int) substr($jour, 0, 4);
    return (int) substr($jour, 5, 2) >= 9 ? $a : $a - 1;
}

/** [premier jour, dernier jour] d'une saison. */
function saison_bornes(int $a): array
{
    return [$a . '-09-01', ($a + 1) . '-08-31'];
}

/** « 2026-27 ». */
function saison_nom(int $a): string
{
    return $a . '-' . substr((string) ($a + 1), 2);
}

/** Une échéance qui n'est pas tenue : en retard, à faire bientôt, à faire. */
function frise_selon_echeance(string $date, string $jour): string
{
    $n = frise_ecart($jour, $date);
    return $n < 0 ? 'retard' : ($n <= FRISE_BIENTOT ? 'bientot' : 'afaire');
}

/** Les repères des règles de préparation, tels que la frise les emploie. */
function frise_regles(): array
{
    $r = regles();
    $service = regles_en_service();
    return ['annonce' => $r['annonce']['jours'], 'canaux' => $r['annonce']['canaux'], 'annonce_auto' => $r['annonce']['active'] && $service && $r['annonce']['canaux'],
        'zone' => $r['depot']['jours'], 'retour' => $r['retour']['jours'], 'lettre' => $r['lettre'], 'lettre_auto' => $r['lettre']['active'] && $service];
}

// ---------- le parcours d'un concert ----------

/** Le statut d'un réseau sur une publication : [classe de la puce, libellé]. $a : l'action de ce réseau, ou null. */
function frise_reseau_etat(?array $a): array
{
    if (!$a) return ['puce--na', 'Non applicable'];
    if (($a['controle'] ?? '') === 'ko') return ['puce--erreur', 'Publication KO'];
    if ($a['statut'] === 'publiee') return ['puce--ok', 'Publiée' . ($a['publiee_le'] ? ' ' . frise_date($a['publiee_le']) : '')];
    if ($a['statut'] === 'programmee') return ['puce--accent', 'Programmée' . ($a['prevue_le'] ? ' ' . frise_date($a['prevue_le']) : '')];
    return trim((string) ($a['proposition'] ?? '')) !== '' ? ['puce--alerte', 'Texte IA à relire'] : ['puce--alerte', 'À préparer'];
}

/** Les réseaux d'une publication à venir, pas encore préparée : ceux de $canaux « à venir », les autres non applicables. */
function frise_reseaux_avenir(array $canaux): array
{
    $l = [];
    foreach (array_unique(array_merge(FRISE_RESEAUX, $canaux)) as $canal) {
        if (!isset(CANAUX[$canal])) continue;
        $l[] = ['canal' => $canal, 'classe' => in_array($canal, $canaux, true) ? 'puce--avenir' : 'puce--na', 'mot' => in_array($canal, $canaux, true) ? 'À venir' : 'Non applicable', 'id' => null];
    }
    return $l;
}

/** Les réseaux d'une publication pas encore préparée, selon l'état de son étape : à venir, à préparer, en attente des images, non publiée. */
function frise_reseaux_selon(array $reseaux, string $etat): array
{
    [$classe, $mot] = match ($etat) {
        'avenir' => ['puce--avenir', 'À venir'],
        'afaire', 'bientot' => ['puce--alerte', 'À préparer'],
        'retard' => ['puce--erreur', 'À préparer'],
        'bloque' => ['puce--alerte', 'Attend les images'],
        default => ['puce--na', 'Non publiée'],
    };
    return array_map(fn($r) => $r['classe'] === 'puce--na' ? $r : ['classe' => $classe, 'mot' => $mot] + $r, $reseaux);
}

/**
 * Une publication du concert (ses actions, une par réseau, reliées en lot) devenue étape : ses réseaux, son état.
 * $genre : annonce, retour, publication. « Next concert » (1.14) : TOUTES les annonces du concert font une seule étape,
 * même publiées en plusieurs fois ; deux actions sur le même réseau y sont signalées « en double » (doublons).
 */
function frise_etape_lot(array $lot, string $genre, array $ctx): array
{
    $jour = $ctx['jour'];
    // par réseau : l'action la plus avancée (publiée, puis programmée, puis à préparer ; une publication KO en dernier)
    $rang = fn(array $a) => ($a['controle'] ?? '') === 'ko' ? 0 : match ($a['statut']) { 'publiee' => 3, 'programmee' => 2, default => 1 };
    $par_canal = $tous = [];
    foreach ($lot as $a) {
        $tous[$a['canal']][] = $a;
        if (!isset($par_canal[$a['canal']]) || $rang($a) > $rang($par_canal[$a['canal']])) $par_canal[$a['canal']] = $a;
    }
    $reseaux = [];
    foreach (array_unique(array_merge(FRISE_RESEAUX, array_keys($par_canal))) as $canal) {
        if (!isset(CANAUX[$canal])) continue;
        [$classe, $mot] = frise_reseau_etat($par_canal[$canal] ?? null);
        if (count($tous[$canal] ?? []) > 1) { $classe = 'puce--alerte'; $mot .= ' · en double (' . count($tous[$canal]) . ')'; }
        $reseaux[] = ['canal' => $canal, 'classe' => $classe, 'mot' => $mot, 'id' => isset($par_canal[$canal]) ? (int) $par_canal[$canal]['id'] : null];
    }
    // pour la fiche de la frise (pastilles) : chaque action de chaque réseau, son état et sa date ; les doublons
    $actions = [];
    foreach ($tous as $canal => $l) {
        foreach ($l as $a) {
            $d = communication_date($a);
            $actions[$canal][] = ['id' => (int) $a['id'], 'statut' => $a['statut'], 'date' => $d ? substr($d, 0, 10) : null,
                'etat' => ($a['controle'] ?? '') === 'ko' ? 'ko' : (in_array($a['statut'], ['publiee', 'programmee'], true) ? 'fait' : 'afaire')];
        }
    }
    $doublons = array_map(fn($l) => array_map(fn($a) => (int) $a['id'], $l), array_filter($tous, fn($l) => count($l) > 1));
    $dates = array_filter(array_map(fn($a) => communication_date($a), $lot));
    $date = $dates ? substr(min($dates), 0, 10) : null;
    $ko = array_filter($lot, fn($a) => ($a['controle'] ?? '') === 'ko');
    $publiees = array_filter($lot, fn($a) => $a['statut'] === 'publiee');
    if ($ko) $etat = 'retard';
    elseif (count($publiees) === count($lot)) $etat = 'fait';
    elseif (!array_filter($lot, fn($a) => $a['statut'] === 'a_preparer')) $etat = 'programme';
    elseif (!$date) $etat = 'afaire';
    else $etat = frise_selon_echeance($date, $jour);
    if ($etat === 'retard' && !$ko && $ctx['clos']) $etat = 'manque';
    $note = $ko ? CANAUX[reset($ko)['canal']][0] . ' : ' . (reset($ko)['controle_message'] ?: 'la publication n\'a pas été retrouvée sur le réseau') . '.' : '';
    // « In pictures » attend les images de la zone : passé son échéance sans image, elle est en attente, pas en retard
    if ($genre === 'retour' && in_array($etat, ['afaire', 'bientot', 'retard'], true) && $ctx['zone'] && !$ctx['images']) {
        $note = 'Attend les images de la zone de dépôt.';
        if ($etat === 'retard') $etat = 'bloque';
    }
    if ($doublons) {
        $note = trim($note . ' En double : ' . implode(', ', array_map(fn($canal, $ids) => count($ids) . ' publications ' . (CANAUX[$canal][0] ?? $canal), array_keys($doublons), $doublons))
            . '. Gardez-en une par réseau : supprimez l\'autre depuis sa page, sinon les deux partiront.');
    }
    $premier = $lot[0];
    $mot = match ($etat) {
        'fait' => 'Publié', 'programme' => 'Programmé', 'manque' => 'Non publié', 'bloque' => 'En attente des images',
        'retard' => $ko ? 'Publication KO' : 'En retard', default => ETATS_FRISE[$etat][0],
    };
    // déplacer la date : seulement ce qui n'est ni publié ni envoyé à Metricool (sinon la date se change sur la publication, avec Metricool)
    $mobiles = array_filter($lot, fn($a) => $a['statut'] !== 'publiee' && empty($a['metricool_le']));
    // plusieurs publications réunies (les annonces) : la date ne se déplace que publication par publication, depuis chacune
    $lots = array_unique(array_map(fn($a) => (int) ($a['lot'] ?: $a['id']), $lot));
    return ['cle' => $genre, 'titre' => match ($genre) { 'annonce' => 'Annonce « Next concert »', 'retour' => 'In pictures', default => communication_libelle($premier) },
        'sous' => match ($genre) { 'annonce' => 'Publication sur les réseaux sociaux', 'retour' => 'Publication du retour en images', default => 'Publication sur les réseaux sociaux' },
        'date' => $date, 'etat' => $etat, 'mot' => $mot, 'reseaux' => $reseaux, 'note' => $note, 'actions' => $actions, 'doublons' => $doublons,
        'lien' => url('communication', ['id' => (int) $premier['id']]), 'lot' => (int) ($premier['lot'] ?: $premier['id']),
        'deplacable' => (bool) $mobiles && $etat !== 'fait' && count($lots) === 1, 'metricool' => count($mobiles) < count(array_filter($lot, fn($a) => $a['statut'] !== 'publiee'))];
}

/**
 * Le parcours d'un concert : le concert, ses étapes dans l'ordre du temps, son bilan. null pour un disque, un concert
 * introuvable, ou sans aucune date. $jour : la date tenue pour aujourd'hui (les essais).
 */
function frise_parcours(int $id, ?string $jour = null): ?array
{
    $jour = $jour ?? aujourdhui();
    $c = bd_ligne('SELECT * FROM concerts WHERE id = ?', [$id]);
    if (!$c || $c['type'] === 'disque') return null;
    $reps = bd_lignes("SELECT * FROM representations WHERE concert_id = ? AND statut <> 'annulee' ORDER BY date, heure, id", [$id]);
    if (!$reps) return null;
    $R = frise_regles();
    $premiere = $reps[0]['date'];
    $derniere = end($reps)['date'];
    $moment = $derniere < $jour ? 'passe' : ($premiere <= $jour ? 'en_cours' : 'avenir');
    $clos = $moment === 'passe' && ajouter_jours($derniere, FRISE_CLOS) < $jour;
    $uniques = fn(string $champ) => array_values(array_unique(array_filter(array_map(fn($r) => lieu($r, $c, $champ), $reps), 'strlen')));
    $villes = $uniques('ville');
    $pays = $uniques('pays');
    $salles = $uniques('salle');

    // la zone de dépôt et ce qu'elle a reçu
    $zone = depot_de_concert($id);
    $fichiers = $zone ? bd_ligne("SELECT COUNT(*) AS n, COALESCE(SUM(statut = 'retenu'), 0) AS retenus FROM depots_fichiers WHERE depot_id = ? AND statut <> 'ecarte'", [$zone['id']]) : null;
    // les liens laissés (1.14) comptent comme des images reçues : la zone a servi, « In pictures » n'attend plus
    $liens = $zone && bd_table_existe('depots_liens') ? (int) bd_valeur("SELECT COUNT(*) FROM depots_liens WHERE depot_id = ? AND statut <> 'ecarte'", [$zone['id']]) : 0;
    $images = (int) ($fichiers['n'] ?? 0) + $liens;
    // à qui va l'invitation : le contact « communication » de l'orchestre ; à défaut, les agents (18/12/2026)
    $destinataires = depot_destinataires($c);
    $contact = (bool) $destinataires;
    $aux_agents = depot_aux_agents($destinataires);
    $ctx = ['jour' => $jour, 'clos' => $clos, 'zone' => (bool) $zone, 'images' => $images];

    // les actions de communication rattachées au concert : les publications par lot, les lettres à part
    $lots = [];
    $lettres = [];
    foreach (bd_lignes('SELECT k.*, m.disposition FROM communications k JOIN communications_concerts x ON x.communication_id = k.id
                        LEFT JOIN modeles_publication m ON m.id = k.modele_id WHERE x.concert_id = ? ORDER BY k.prevue_le IS NULL, k.prevue_le, k.id', [$id]) as $a) {
        if (canal_famille($a['canal']) === 'lettre') { $lettres[] = $a; continue; }
        $lots[(int) ($a['lot'] ?: $a['id'])][] = $a;
    }
    $genre = function (array $lot): string {
        foreach ($lot as $a) {
            if (($a['disposition'] ?? '') === 'retour' || str_starts_with((string) $a['regle'], 'retour:')) return 'retour';
            if (($a['disposition'] ?? '') === 'annonce' || str_starts_with((string) $a['regle'], 'annonce:')) return 'annonce';
        }
        return 'publication';
    };

    $etapes = [];
    // 1. la mise en ligne sur le site
    $s = ['cle' => 'site', 'titre' => 'Mise en ligne sur le site', 'lien' => url('concert', ['id' => $id]) . '#publication'];
    $etapes[] = $s + match ($c['publication']) {
        'publie' => ['sous' => 'Le concert est dans l\'agenda du site', 'date' => null, 'etat' => 'fait', 'mot' => 'Publié sur le site'],
        'embargo' => $c['publier_le']
            ? ['sous' => 'Sous embargo jusqu\'à l\'annonce de l\'organisateur', 'date' => substr($c['publier_le'], 0, 10), 'etat' => 'programme', 'mot' => 'Publication le ' . frise_date($c['publier_le'], true), 'geste' => 'Changer l\'échéance']
            : ['sous' => 'Sous embargo, sans échéance', 'date' => null, 'etat' => $moment === 'avenir' ? 'afaire' : 'manque', 'mot' => 'Sous embargo', 'geste' => 'Fixer l\'échéance'],
        'a_valider' => ['sous' => 'Le concert attend d\'être validé', 'date' => null, 'etat' => $moment === 'avenir' ? 'bientot' : 'manque', 'mot' => 'À valider',
            'note' => 'Tant qu\'il n\'est pas publié, la règle ne prépare pas son annonce.', 'geste' => 'Valider et publier'],
        default => ['sous' => 'Le concert ne sort pas sur le site', 'date' => null, 'etat' => 'na', 'mot' => 'Non publié'],
    };

    // 2. l'annonce « next concert » : UNE étape, qui réunit toutes les publications d'annonce du concert (1.14 : deux
    //    publications en faisaient deux étapes), ou l'échéance de la règle
    $annonces = array_values(array_filter($lots, fn($l) => $genre($l) === 'annonce'));
    if ($annonces) $etapes[] = frise_etape_lot(array_merge(...$annonces), 'annonce', $ctx);
    if (!$annonces) {
        $echeance = ajouter_jours($premiere, -$R['annonce']);
        $prepare_le = ajouter_jours($premiere, -($R['annonce'] + 30));          // la règle prépare l'annonce trente jours avant son échéance
        $e = ['cle' => 'annonce', 'titre' => 'Annonce « Next concert »', 'sous' => 'Publication sur les réseaux sociaux', 'date' => $echeance,
            'reseaux' => frise_reseaux_avenir($R['canaux'] ?: ['instagram', 'facebook']), 'prevoir' => 'annonce'];
        if ($moment !== 'avenir') $e += ['etat' => $clos || $moment === 'passe' ? 'manque' : frise_selon_echeance($echeance, $jour), 'mot' => 'Pas d\'annonce', 'prevoir' => null];
        elseif ($c['publication'] !== 'publie') $e += ['etat' => 'avenir', 'mot' => 'Après la mise en ligne', 'note' => 'La règle « annonce » prépare la publication d\'un concert publié.'];
        elseif ($R['annonce_auto'] && $prepare_le > $jour) $e += ['etat' => 'avenir', 'mot' => 'Préparée le ' . frise_date($prepare_le) . ' par la règle'];
        else $e += ['etat' => frise_selon_echeance($echeance, $jour), 'mot' => 'À préparer'];
        $e['reseaux'] = frise_reseaux_selon($e['reseaux'], $e['etat']);
        $etapes[] = $e;
    }

    // 3. la zone de dépôt : la créer et la partager avec le contact « communication »
    $dZ = ajouter_jours($premiere, -$R['zone']);
    $z = ['cle' => 'zone', 'titre' => 'Zone de dépôt des images', 'sous' => 'Création et partage avec l\'organisateur', 'date' => $dZ, 'lien' => url('concert', ['id' => $id]) . '#depot'];
    if (!$zone && !$contact) {
        $z += $moment === 'avenir'
            ? ['etat' => frise_ecart($jour, $dZ) < 0 ? 'retard' : (frise_ecart($jour, $dZ) <= 30 ? 'bientot' : 'afaire'), 'mot' => 'Contact à saisir',
                'note' => 'Sans contact « communication », ni agent pour le remplacer, la zone ne peut pas être partagée.', 'geste' => 'Saisir le contact', 'lien' => url('concert', ['id' => $id]) . '#contact-com']
            : ['etat' => 'na', 'mot' => 'Pas de zone de partage', 'note' => 'Aucun contact « communication » n\'avait été saisi.'];
    } elseif (!$zone) {
        $z += $moment === 'avenir'
            ? ['etat' => 'avenir', 'mot' => ($dZ > $jour ? 'Partagée d\'elle-même le ' . frise_date($dZ) : 'Partagée au prochain passage'), 'note' => 'Pupitre génère la zone et envoie l\'invitation ' . ($aux_agents ? 'aux agents (pas de contact à l\'orchestre)' : 'au contact') . ', à partir de ' . DEPOT_HEURE_ENVOI . ' h.', 'geste' => 'Partager maintenant']
            : ['etat' => $clos ? 'manque' : 'retard', 'mot' => 'Zone non partagée', 'geste' => 'Partager maintenant'];
    } else {
        $details = ['Générée le ' . frise_date($zone['cree_le']), $zone['invite_le'] ? 'Partagée le ' . frise_date($zone['invite_le']) . (depot_agents() && $zone['invite_a'] === depot_adresses(depot_agents()) ? ', aux agents' : '') : 'Pas encore partagée',
            $zone['ouvert_le'] ? 'Ouverte par le contact le ' . frise_date($zone['ouvert_le']) : 'Pas encore ouverte par le contact'];
        if (!depot_ouvert($zone)) $details[] = 'Fermée';
        $etat = $zone['invite_le'] ? 'fait' : ($moment === 'avenir' ? frise_selon_echeance($dZ, $jour) : ($clos ? 'manque' : 'retard'));
        $mot = $zone['invite_le'] ? 'Partagée' : 'Générée, non partagée';
        $puce = null;
        $geste = $zone['invite_le'] ? null : ($contact ? 'Envoyer l\'invitation' : 'Saisir le contact');
        if ($images) {
            $retenus = (int) $fichiers['retenus'];
            $n_fichiers = $images - $liens;
            $recu = implode(' · ', array_filter([$n_fichiers ? pluriel($n_fichiers, 'image reçue', 'images reçues') : '', $liens ? pluriel($liens, 'lien reçu', 'liens reçus') : '']));
            $puce = $retenus ? ['puce--ok', $recu . ' · ' . pluriel($retenus, 'retenue', 'retenues')] : ['puce--alerte', $recu . ' · à trier'];
            $geste = $retenus ? 'Voir les images' : 'Trier les images';
            $z['lien'] = url('depot', ['concert' => $id]);
        } elseif ($zone['invite_le']) {
            if ($moment === 'passe' && frise_ecart($derniere, $jour) > FRISE_ATTENTE_IMAGES && !$clos) {
                $etat = 'retard'; $mot = 'Aucune image reçue'; $geste = 'Relancer le contact'; $z['echeance'] = ajouter_jours($derniere, FRISE_ATTENTE_IMAGES);
            } else {
                $puce = ['puce--info', $clos ? 'Aucune image reçue' : 'En attente des images'];
            }
        }
        $z += ['etat' => $etat, 'mot' => $mot, 'details' => $details, 'puce' => $puce, 'geste' => $geste];
    }
    $etapes[] = $z;

    // 4. le concert
    $aujourdhui = (bool) array_filter($reps, fn($r) => $r['date'] === $jour);
    $etapes[] = ['cle' => 'concert', 'titre' => TYPES_CONCERT[$c['type']] ?? 'Concert', 'sous' => count($reps) > 1 ? pluriel(count($reps), 'représentation', 'représentations') : trim(implode(', ', array_merge($villes, $pays)), ', '),
        'date' => $premiere, 'fin' => $derniere, 'etat' => $moment === 'avenir' ? 'concert' : ($moment === 'en_cours' ? 'jour' : 'concert'),
        'mot' => match ($moment) { 'avenir' => ucfirst(frise_dans(frise_ecart($jour, $premiere))), 'en_cours' => $aujourdhui ? 'Aujourd\'hui' : 'En cours', default => $premiere === $derniere ? 'Joué' : 'Du ' . frise_date($premiere) . ' au ' . frise_date($derniere) },
        'dates' => count($reps) > 1 ? array_map(fn($r) => frise_date($r['date']) . ($r['heure'] ? ' · ' . heure_fr($r['heure']) : '') . (count($villes) > 1 ? ' · ' . lieu($r, $c, 'ville') : ''), $reps) : []];

    // 5. In pictures : chaque retour en images prévu ; à défaut, son échéance
    $retours = array_values(array_filter($lots, fn($l) => $genre($l) === 'retour'));
    foreach ($retours as $i => $l) {
        $e = frise_etape_lot($l, 'retour', $ctx);
        if (count($retours) > 1) $e['titre'] = 'In pictures ' . ($i + 1);
        $etapes[] = $e;
    }
    $dR = ajouter_jours($derniere, $R['retour']);
    if (!$retours) {
        $e = ['cle' => 'retour', 'titre' => 'In pictures', 'sous' => 'Publication du retour en images', 'date' => $dR, 'reseaux' => frise_reseaux_avenir(modele_canaux(modele_par_cle('retour') ?? ['canaux' => ''])), 'prevoir' => 'retour'];
        if ($moment !== 'passe') $e += ['etat' => 'avenir', 'mot' => 'Après le concert', 'note' => $zone || $contact ? 'Se prépare avec les images reçues dans la zone de dépôt.' : ''];
        elseif ($clos) $e += ['etat' => 'manque', 'mot' => 'Pas de retour en images'];
        elseif ($zone && !$images) $e += ['etat' => frise_ecart($dR, $jour) > 0 ? 'bloque' : 'afaire', 'mot' => 'En attente des images', 'note' => 'Attend les images de la zone de dépôt.'];
        else $e += ['etat' => frise_selon_echeance($dR, $jour), 'mot' => 'À préparer'];
        $e['reseaux'] = frise_reseaux_selon($e['reseaux'], $e['etat']);
        $etapes[] = $e;
    }

    // 6. les autres publications rattachées au concert
    foreach ($lots as $l) if ($genre($l) === 'publication') $etapes[] = frise_etape_lot($l, 'publication', $ctx);

    // l'ordre du temps ; ce qui n'a pas de date (le site) vient en tête
    foreach ($etapes as $i => &$e) {
        $e += ['fin' => null, 'note' => '', 'reseaux' => [], 'details' => [], 'puce' => null, 'geste' => null, 'lien' => null, 'prevoir' => null, 'deplacable' => false, 'metricool' => false, 'echeance' => null, 'dates' => [], 'lot' => null, 'actions' => [], 'doublons' => []];
        $e['rang'] = $i;
        $e['j'] = $e['date'] === null ? null : ($e['cle'] === 'retour' || ($e['cle'] === 'publication' && $e['date'] > $derniere) ? frise_ecart($derniere, $e['date']) : frise_ecart($premiere, $e['date']));
    }
    unset($e);
    usort($etapes, fn($a, $b) => [$a['date'] ?? '0000', FRISE_ORDRE[$a['cle']], $a['rang']] <=> [$b['date'] ?? '0000', FRISE_ORDRE[$b['cle']], $b['rang']]);

    $actions = array_filter($etapes, fn($e) => !in_array($e['etat'], ['concert', 'jour', 'na'], true));
    return [
        'id' => $id, 'titre' => $c['titre_en'], 'type' => $c['type'], 'ensemble' => $c['ensemble_en'], 'salle' => implode(' · ', $salles), 'lieu' => implode(', ', $villes) . ($pays ? ', ' . implode(', ', $pays) : ''),
        'une' => (bool) $c['temps_fort'], 'publication' => $c['publication'], 'publier_le' => $c['publier_le'],
        'reps' => $reps, 'premiere' => $premiere, 'derniere' => $derniere, 'moment' => $moment, 'aujourdhui' => $aujourdhui, 'clos' => $clos,
        'zone' => $zone, 'images' => $images, 'liens' => $liens, 'retenues' => (int) ($fichiers['retenus'] ?? 0), 'contact' => $contact,
        'etapes' => $etapes, 'lettres' => $lettres, 'jour' => $jour,
        'bilan' => ['faites' => count(array_filter($actions, fn($e) => $e['etat'] === 'fait')), 'total' => count($actions),
            'retard' => count(array_filter($etapes, fn($e) => $e['etat'] === 'retard')), 'bientot' => count(array_filter($etapes, fn($e) => in_array($e['etat'], ['bientot', 'bloque'], true)))],
    ];
}

/** Un concert demande-t-il une action (en retard, à faire bientôt, en attente) ? */
function frise_a_traiter(array $p): bool
{
    return $p['bilan']['retard'] > 0 || $p['bilan']['bientot'] > 0;
}

/** Les parcours des concerts d'une saison, dans l'ordre des dates. */
function frise_concerts(int $saison, ?string $jour = null): array
{
    [$du, $au] = saison_bornes($saison);
    $ids = bd_colonne("SELECT c.id FROM concerts c JOIN representations r ON r.concert_id = c.id
                       WHERE c.type <> 'disque' AND r.statut <> 'annulee' AND r.date BETWEEN ? AND ? GROUP BY c.id", [$du, $au]);
    $l = [];
    foreach ($ids as $id) if ($p = frise_parcours((int) $id, $jour)) $l[] = $p;
    usort($l, fn($a, $b) => [$a['premiere'], $a['derniere'], $a['id']] <=> [$b['premiere'], $b['derniere'], $b['id']]);
    return $l;
}

/**
 * Les lettres d'une période, indépendantes des concerts : celles qui existent, et celles que la règle « lettre » préparera.
 * Chaque lettre : [date, genre (mois, trimestre), titre, etat, mot, id].
 */
function frise_lettres(string $du, string $au, ?string $jour = null): array
{
    $jour = $jour ?? aujourdhui();
    $l = [];
    $quand = "COALESCE(IF(k.statut = 'publiee', k.publiee_le, NULL), k.prevue_le)";
    foreach (bd_lignes("SELECT k.*, ml.nature FROM communications k LEFT JOIN modeles_lettre ml ON ml.id = k.modele_lettre_id
                        WHERE k.canal = 'lettre' AND $quand BETWEEN ? AND ? ORDER BY $quand, k.id", [$du . ' 00:00:00', $au . ' 23:59:59']) as $k) {
        $date = substr((string) communication_date($k), 0, 10);
        $genre = str_starts_with((string) $k['regle'], 'lettre-trimestre:') || ($k['nature'] ?? '') === 'trimestre' || stripos((string) $k['titre'], 'trimestri') !== false ? 'trimestre' : 'mois';
        $etat = match ($k['statut']) { 'publiee' => 'fait', 'programmee' => 'programme', default => frise_selon_echeance($date, $jour) };
        $l[] = ['date' => $date, 'genre' => $genre, 'titre' => communication_libelle($k), 'etat' => $etat,
            'mot' => match ($etat) { 'fait' => 'Envoyée le ' . frise_date($date), 'programme' => 'Programmée le ' . frise_date($date), default => ETATS_FRISE[$etat][0] . ' · envoi prévu le ' . frise_date($date) },
            'court' => match ($etat) { 'fait' => 'envoyée ' . frise_date($date), 'programme' => 'programmée ' . frise_date($date), 'retard' => 'en retard · ' . frise_date($date), default => 'à faire · ' . frise_date($date) }, 'id' => (int) $k['id']];
    }
    // celles que la règle préparera : une par mois, la trimestrielle tenant lieu de lettre du mois
    $R = frise_regles();
    if ($R['lettre_auto']) {
        $lr = $R['lettre'];
        for ($m = substr($jour, 0, 7) . '-01'; $m <= $au; $m = date('Y-m-01', strtotime($m . ' +1 month'))) {
            $mois = substr($m, 0, 7);
            if (regle_faite('lettre-mois:' . $mois) || regle_faite('lettre-trimestre:' . $mois)) continue;
            $avant = date('Y-m', strtotime($m . ' -1 month'));
            $envoi = ($lr['envoi'] > $lr['jour'] ? $avant : $mois) . '-' . sprintf('%02d', $lr['envoi']);
            $prepare = $avant . '-' . sprintf('%02d', $lr['jour']);
            if ($prepare < $jour || $envoi < $du || $envoi > $au) continue;
            if (array_filter($l, fn($x) => abs(frise_ecart($x['date'], $envoi)) <= 10)) continue;      // une lettre faite à la main tient lieu de celle-ci
            $trimestre = in_array((int) substr($mois, 5, 2), $lr['trimestres'], true);
            $l[] = ['date' => $envoi, 'genre' => $trimestre ? 'trimestre' : 'mois', 'titre' => ($trimestre ? 'Lettre trimestrielle · ' : 'Lettre de ') . MOIS_FR[(int) substr($mois, 5, 2) - 1] . ' ' . substr($mois, 0, 4),
                'etat' => 'avenir', 'mot' => 'Préparée le ' . frise_date($prepare) . ' par la règle, envoi prévu le ' . frise_date($envoi), 'court' => 'prévue ' . frise_date($envoi), 'id' => null];
        }
    }
    usort($l, fn($a, $b) => $a['date'] <=> $b['date']);
    return $l;
}

/**
 * Déplace la date prévue d'une publication (toutes ses actions, sur chaque réseau) : seulement ce qui n'est ni publié ni
 * envoyé à Metricool, l'heure gardée. Rend [actions déplacées, actions laissées (envoyées à Metricool)] ; une chaîne si la
 * demande ne tient pas.
 */
function frise_deplacer(int $lot, string $date)
{
    if (!date_valide($date)) return 'Date illisible.';
    $actions = bd_lignes('SELECT * FROM communications WHERE lot = ? OR (id = ? AND lot IS NULL)', [$lot, $lot]);
    if (!$actions) return 'Publication introuvable.';
    $n = 0;
    $laissees = 0;
    foreach ($actions as $a) {
        if ($a['statut'] === 'publiee') continue;
        if (!empty($a['metricool_le'])) { $laissees++; continue; }
        $heure = $a['prevue_le'] ? substr($a['prevue_le'], 11, 8) : '10:00:00';
        $nouvelle = $date . ' ' . ($heure === '00:00:00' ? '10:00:00' : $heure);
        if ($nouvelle === $a['prevue_le']) continue;
        objet_enregistrer('communications', (int) $a['id'], ['prevue_le' => $nouvelle], 'communication', (CANAUX[$a['canal']][0] ?? '') . ' · ' . communication_libelle($a) . ' : date déplacée depuis l\'agenda de la communication');
        $n++;
    }
    if ($n) $GLOBALS['donnees_modifiees'] = true;
    return [$n, $laissees];
}

// ---------- affichage ----------

/** La position d'une date sur la piste de l'agenda, en colonnes : 0 = le premier concert, 1 = le second… entre deux, au prorata du temps. */
function frise_position(string $date, array $premieres): float
{
    $n = count($premieres);
    if (!$n) return 0;
    if ($date <= $premieres[0]) return max(-0.1, -frise_ecart($date, $premieres[0]) / 60);
    for ($i = 0; $i < $n - 1; $i++) {
        if ($date >= $premieres[$i] && $date < $premieres[$i + 1]) {
            $t = frise_ecart($premieres[$i], $premieres[$i + 1]);
            return $i + ($t ? frise_ecart($premieres[$i], $date) / $t : 0);
        }
    }
    return $n - 1 + min(1.6, frise_ecart($premieres[$n - 1], $date) / 30);
}

/** Le titre d'une lettre, sans « Lettre de » : « Janvier 2027 ». */
function frise_lettre_court(string $titre): string
{
    $t = trim(preg_replace('/^(La )?lettre (trimestrielle( · | de | d\'|\s+)|de |d\'|du )/iu', '', $titre));
    return mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
}

/** La puce d'un état de la frise, avec son libellé. */
function frise_puce(string $etat, string $mot = ''): string
{
    [$libelle, $classe, $picto] = ETATS_FRISE[$etat] ?? ETATS_FRISE['afaire'];
    return '<span class="puce ' . $classe . '">' . ($picto !== '' ? icone($picto) : '') . e($mot !== '' ? $mot : $libelle) . '</span>';
}

/** Le statut d'un concert sur le site, en puce. */
function frise_puce_site(array $p): string
{
    return match ($p['publication']) {
        'publie' => '<span class="puce puce--ok">' . icone('coche') . 'Publié sur le site</span>',
        'embargo' => '<span class="puce puce--info">' . icone('embargo') . 'Sous embargo' . ($p['publier_le'] ? ' → ' . e(frise_date($p['publier_le'])) : '') . '</span>',
        'a_valider' => '<span class="puce puce--alerte">' . icone('alerte') . 'À valider</span>',
        default => '<span class="puce">Non publié</span>',
    };
}

/** Les réseaux d'une étape : une ligne par réseau, son pictogramme, son statut (un lien vers l'action, pour qui peut l'ouvrir). */
function frise_reseaux_html(array $reseaux, string $classe = 'frise-reseaux'): string
{
    if (!$reseaux) return '';
    $com = peut('communication');
    $s = '<ul class="' . $classe . '">';
    foreach ($reseaux as $r) {
        $puce = '<span class="puce ' . e($r['classe']) . '">' . e($r['mot']) . '</span>';
        $s .= '<li>' . icone(CANAUX[$r['canal']][1] ?? 'social') . '<span class="frise-reseaux__nom">' . e(CANAUX[$r['canal']][0] ?? $r['canal']) . '</span>'
            . ($com && $r['id'] ? '<a href="' . e(url('communication', ['id' => $r['id']])) . '">' . $puce . '</a>' : $puce) . '</li>';
    }
    return $s . '</ul>';
}

/** Le parcours en miniature : un point par étape, à sa couleur. */
function frise_mini_html(array $p): string
{
    $s = '<div class="frise-mini" aria-hidden="true"><div class="frise-mini__points">';
    foreach ($p['etapes'] as $e) $s .= '<span class="frise-mini__point e-' . e($e['etat']) . '" title="' . e($e['titre'] . ' : ' . $e['mot']) . '"></span>';
    $b = $p['bilan'];
    $morceaux = [$b['faites'] . '/' . $b['total'] . ' faites'];
    if ($b['retard']) $morceaux[] = '<strong>' . e($b['retard'] . ' en retard') . '</strong>';
    if ($b['bientot']) $morceaux[] = '<b>' . e($b['bientot'] . ' à faire bientôt') . '</b>';
    return $s . '</div></div><p class="frise-mini__resume">' . implode(' · ', $morceaux) . '</p>';
}

/** Les dates d'un concert, en bref : « 18/12/2026 · 19 h 30 », « 13/03 → 28/03/2027 · 5 dates ». */
function frise_dates_courtes(array $p): string
{
    if ($p['premiere'] === $p['derniere']) return frise_date($p['premiere'], true) . (($h = implode(' & ', array_filter(array_map(fn($r) => heure_fr($r['heure']), $p['reps'])))) !== '' ? ' · ' . $h : '');
    return frise_date($p['premiere']) . ' → ' . frise_date($p['derniere'], true) . ' · ' . count($p['reps']) . ' dates';
}

/**
 * Où en est un réseau pour « Next concert » (annonce) ou « In pictures » (retour), sur la fiche de la frise (1.14, demande
 * du 19/12/2026) : [couleur, date, identifiant de l'action, libellé]. Couleurs : « retard » (rouge) passé l'échéance sans être
 * fait ; « proche » (orange) l'échéance est aujourd'hui ou demain (J-1 et J) ; « fait » (vert plein) publié ou programmé ;
 * « avenir » (vert) l'échéance est encore à deux jours ou plus. L'échéance : la date prévue de l'action la plus proche qui
 * n'est pas faite ; sans action sur ce réseau, celle de l'étape (la règle, J-n avant ou J+n après le concert).
 */
function frise_pastille(array $etapes, string $canal, string $jour): array
{
    $actions = [];
    foreach ($etapes as $e) foreach ($e['actions'][$canal] ?? [] as $a) $actions[] = $a;
    $reste = array_values(array_filter($actions, fn($a) => $a['etat'] !== 'fait'));
    if ($actions && !$reste) {
        usort($actions, fn($a, $b) => (string) $b['date'] <=> (string) $a['date']);
        $a = $actions[0];
        return ['fait', $a['date'], $a['id'], ($a['statut'] === 'publiee' ? 'publiée' : 'programmée') . ($a['date'] ? ' le ' . frise_date($a['date']) : '')];
    }
    usort($reste, fn($a, $b) => [(string) ($a['date'] ?? '9999'), $a['id']] <=> [(string) ($b['date'] ?? '9999'), $b['id']]);
    $a = $reste[0] ?? null;
    $date = $a['date'] ?? null;
    if ($date === null) { $dates = array_filter(array_column($etapes, 'date')); $date = $dates ? min($dates) : null; }
    $id = $a['id'] ?? null;
    if ($a && $a['etat'] === 'ko') return ['retard', $date, $id, 'publication KO'];
    $quoi = $a ? 'à publier' : 'pas encore préparée';
    if ($date === null) return ['avenir', null, $id, $quoi];
    $n = frise_ecart($jour, $date);
    return match (true) {
        $n < 0 => ['retard', $date, $id, 'en retard : attendue le ' . frise_date($date) . ', ' . $quoi],
        $n <= 1 => ['proche', $date, $id, $quoi . ' ' . frise_dans($n) . ' (' . frise_date($date) . ')'],
        default => ['avenir', $date, $id, $quoi . ', le ' . frise_date($date) . ' (' . frise_dans($n) . ')'],
    };
}

/** Une ligne de la fiche : « Next concert » ou « In pictures », son échéance, une pastille par réseau (FRISE_PASTILLES). */
function frise_pastilles_html(array $p, string $cle): string
{
    $etapes = array_values(array_filter($p['etapes'], fn($e) => $e['cle'] === $cle));
    $com = peut('communication');
    $s = '';
    $attente = $faites = [];
    foreach (FRISE_PASTILLES as $canal) {
        [$couleur, $date, $id, $mot] = frise_pastille($etapes, $canal, $p['jour']);
        if ($date !== null) { if ($couleur === 'fait') $faites[] = $date; else $attente[] = $date; }
        $nom = CANAUX[$canal][0] ?? $canal;
        $contenu = icone(CANAUX[$canal][1] ?? 'social') . '<span class="sr">' . e($nom . ' : ' . $mot) . '</span>';
        $attr = ' class="frise-pastille frise-pastille--' . $couleur . '" title="' . e($nom . ' : ' . $mot) . '"';
        $s .= '<li>' . ($com && $id ? '<a href="' . e(url('communication', ['id' => $id])) . '"' . $attr . '>' . $contenu . '</a>' : '<span' . $attr . '>' . $contenu . '</span>') . '</li>';
    }
    $quand = $attente ? min($attente) : ($faites ? max($faites) : null);
    $repere = $quand === null ? '' : frise_j(frise_ecart($cle === 'annonce' ? $p['premiere'] : $p['derniere'], $quand)) . ' · ' . frise_date($quand);
    return '<div class="frise-pub frise-pub--' . e($cle) . '"><dt>' . e($cle === 'annonce' ? 'Next concert' : 'In pictures') . ($repere !== '' ? ' <small>' . e($repere) . '</small>' : '') . '</dt>'
        . '<dd><ul class="frise-pastilles">' . $s . '</ul></dd></div>';
}

/** La fiche d'un concert sur la piste de l'agenda (niveau 1). $lien : l'adresse qui ouvre son parcours. */
function frise_colonne_html(array $p, bool $choisi, string $lien): string
{
    $b = $p['bilan'];
    $alerte = $b['retard'] ? '<span class="noeud__alertes">' . $b['retard'] . '</span>' : ($b['bientot'] ? '<span class="noeud__alertes noeud__alertes--alerte">' . $b['bientot'] . '</span>' : '');
    $etiquette = $p['titre'] . ', ' . frise_dates_courtes($p) . ($p['moment'] === 'passe' ? ', passé' : '') . ($b['retard'] ? ', ' . $b['retard'] . ' en retard' : '') . ($b['bientot'] ? ', ' . $b['bientot'] . ' à faire bientôt' : '');
    // la zone de dépôt, en une ligne
    if ($p['images']) $zone = '<a class="frise-zone frise-zone--fait" href="' . e(peut('depots') ? url('depot', ['concert' => $p['id']]) : $lien) . '">' . icone('medias') . ($p['images'] > $p['liens'] ? 'Images reçues (' . ($p['images'] - $p['liens']) . ')' . ($p['liens'] ? ' · ' . pluriel($p['liens'], 'lien', 'liens') : '') : pluriel($p['liens'], 'lien reçu', 'liens reçus')) . '</a>' . ($p['retenues'] ? '' : ' <span class="puce puce--alerte">à trier</span>');
    elseif (!$p['zone'] && !$p['contact']) $zone = '<span class="frise-zone">' . icone('depot') . '<span>Pas de zone de partage' . ($p['moment'] === 'avenir' ? ' <small>· contact à saisir</small>' : '') . '</span></span>';
    elseif (!$p['zone']) $zone = '<span class="frise-zone">' . icone('depot') . '<span>' . ($p['moment'] === 'avenir' ? 'Zone prévue le ' . e(frise_date(ajouter_jours($p['premiere'], -frise_regles()['zone']))) : 'Zone non partagée') . '</span></span>';
    elseif ($p['zone']['invite_le']) $zone = '<span class="frise-zone">' . icone('depot') . '<span>Zone partagée · ' . (array_filter($p['etapes'], fn($e) => $e['cle'] === 'zone' && $e['etat'] === 'retard') ? '<strong class="frise-zone__ko">aucune image</strong>' : 'en attente des images') . '</span></span>';
    else $zone = '<span class="frise-zone">' . icone('depot') . '<span>Zone de dépôt générée</span></span>';

    return '<li class="frise-concert frise-concert--' . e($p['moment']) . ($p['aujourdhui'] ? ' frise-concert--jour' : '') . ($choisi ? ' frise-concert--choisi' : '') . '" data-premiere="' . e($p['premiere']) . '" data-derniere="' . e($p['derniere']) . '" data-id="' . $p['id'] . '">'
        . '<a class="noeud" href="' . e($lien) . '" aria-label="' . e($etiquette) . '" tabindex="-1">' . ($p['une'] ? '<span class="noeud__une">' . icone('etoile') . '</span>' : '') . $alerte . '</a>'
        . '<article class="frise-fiche">'
        . '<h3><a class="frise-fiche__titre" href="' . e($lien) . '"' . ($choisi ? ' aria-current="true"' : '') . '>' . e($p['titre']) . '</a></h3>'
        . '<p class="frise-fiche__date">' . e(frise_dates_courtes($p)) . ($p['aujourdhui'] ? ' <span class="puce puce--jour">Aujourd\'hui</span>' : '') . ($p['une'] ? ' <span class="puce puce--accent">À la une</span>' : '') . '</p>'
        . '<ul class="frise-fiche__infos"><li>' . e($p['ensemble']) . '</li><li title="' . e($p['salle']) . '">' . e($p['salle']) . '</li><li>' . e($p['lieu']) . '</li></ul>'
        . '<dl class="frise-fiche__etats">'
        . '<div><dt>Site</dt><dd>' . frise_puce_site($p) . '</dd></div>'
        . frise_pastilles_html($p, 'annonce') . frise_pastilles_html($p, 'retour')
        . '<div><dt>Images</dt><dd>' . $zone . '</dd></div>'
        . '</dl>' . frise_mini_html($p) . '</article></li>';
}

/**
 * Le niveau 1 : la bande de la saison, puis la piste (lettres, mois, aujourd'hui, concerts). $liste : les parcours montrés ;
 * $lettres : frise_lettres() ; $lien : fn(int $id) => l'adresse qui ouvre le parcours d'un concert ; $choisi : son identifiant.
 */
function frise_piste_html(array $liste, array $lettres, int $saison, ?int $choisi, callable $lien, string $jour): string
{
    [$debut, $fin] = saison_bornes($saison);
    $pct = fn(string $d) => max(0, min(100, frise_ecart($debut, $d) / max(1, frise_ecart($debut, $fin)) * 100));
    // la saison en un coup d'œil : douze mois, chaque concert, aujourd'hui ; la fenêtre visible est posée par frise.js
    $bande = '<div class="frise-bande" data-debut="' . e($debut) . '" data-fin="' . e($fin) . '"><div class="frise-bande__fond"></div>';
    for ($k = 0; $k < 12; $k++) {
        $m = date('Y-m-d', strtotime($debut . ' +' . $k . ' months'));
        $bande .= '<span class="frise-bande__mois" style="left:' . round($pct($m), 2) . '%">' . e(MOIS_COURTS[(int) substr($m, 5, 2) - 1]) . '</span>';
    }
    $bande .= '<div class="frise-bande__fenetre" data-frise-fenetre hidden></div>';
    foreach ($liste as $p) {
        $a = $pct($p['premiere']);
        $classe = $p['bilan']['retard'] ? ' frise-bande__concert--alerte' : ($p['moment'] === 'passe' ? ' frise-bande__concert--passe' : '');
        $bande .= '<a class="frise-bande__concert' . $classe . ($p['id'] === $choisi ? ' frise-bande__concert--choisi' : '') . '" href="' . e($lien($p['id'])) . '" style="left:' . round($a, 2) . '%;width:calc(' . round($pct($p['derniere']) - $a, 2) . '% + 24px)" aria-label="' . e($p['titre'] . ', ' . frise_dates_courtes($p)) . '"></a>';
    }
    if ($jour >= $debut && $jour <= $fin) $bande .= '<div class="frise-bande__jour" style="left:' . round($pct($jour), 2) . '%"><span>' . e(frise_date($jour)) . '</span></div>';
    $bande .= '</div>';
    if (!$liste) return $bande . etat_vide('concerts', 'Aucun concert à montrer', 'Aucun concert de cette saison ne répond à ce choix.');

    $premieres = array_column($liste, 'premiere');
    $pos = fn(string $d) => round(frise_position($d, $premieres), 3);
    $largeur = count($liste);
    $s = '';
    // les lettres : deux lignes, indépendantes des concerts
    foreach (['mois' => 'Lettres mensuelles', 'trimestre' => 'Lettres trimestrielles'] as $genre => $nom) {
        $s .= '<div class="frise-lettres frise-lettres--' . $genre . '"><span class="frise-lettres__nom">' . icone('newsletter') . e($nom) . '</span>';
        foreach (array_filter($lettres, fn($l) => $l['genre'] === $genre) as $l) {
            $u = $pos($l['date']);
            if ($u > $largeur + 0.6) continue;
            $largeur = max($largeur, (int) ceil($u + 1));
            $contenu = '<span class="frise-lettre__point e-' . e($l['etat']) . '"></span><span class="frise-lettre__texte"><span class="frise-lettre__titre">' . e(frise_lettre_court($l['titre'])) . '</span> <span class="frise-lettre__mot">' . e($l['court']) . '</span></span>';
            $attr = ' class="frise-lettre" style="--u:' . $u . '" title="' . e($l['titre'] . ' : ' . $l['mot']) . '"';
            $s .= $l['id'] && peut('communication') ? '<a href="' . e(url('communication', ['id' => $l['id']])) . '"' . $attr . '>' . $contenu . '</a>' : '<span' . $attr . '>' . $contenu . '</span>';
        }
        $s .= '</div>';
    }
    // les mois : un repère là où le mois change
    $avant = '';
    foreach ($liste as $i => $p) {
        $mois = substr($p['premiere'], 0, 7);
        if ($mois !== $avant) $s .= ($i ? '<span class="frise-piste__repere" style="--u:' . $i . '"></span>' : '') . '<span class="frise-piste__mois" style="--u:' . $i . '">' . e(MOIS_COURTS[(int) substr($mois, 5, 2) - 1] . ' ' . substr($mois, 0, 4)) . '</span>';
        $avant = $mois;
    }
    // aujourd'hui : sur le concert du jour, sinon au prorata du temps entre deux concerts
    $u_jour = null;
    foreach ($liste as $i => $p) if ($p['premiere'] <= $jour && $p['derniere'] >= $jour) { $u_jour = $i; break; }
    $u_jour ??= $pos($jour);
    if ($jour >= $debut && $jour <= $fin) $s .= '<div class="frise-piste__jour" style="--u:' . $u_jour . '" data-frise-jour><span>Aujourd\'hui · ' . e(frise_date($jour)) . '</span></div>';
    $colonnes = '';
    foreach ($liste as $p) $colonnes .= frise_colonne_html($p, $p['id'] === $choisi, $lien($p['id']));
    return $bande . '<div class="frise-piste" data-frise-piste tabindex="0" role="region" aria-label="Frise des concerts de la saison : flèches gauche et droite pour la faire défiler"'
        . ($choisi ? ' data-choisi="' . $choisi . '"' : '') . '><div class="frise-piste__interieur" style="--n:' . $largeur . '">' . $s
        . '<div class="frise-piste__axe"></div><ol class="frise-piste__liste">' . $colonnes . '</ol></div></div>';
}

/**
 * Le niveau 2 : le parcours d'un concert, en frise. $o : 'entete' (le titre du concert et ses gestes ; sur la page de l'agenda),
 * 'precedent', 'suivant' (adresses), 'retour' (où revenir après un geste : 'frise' ou 'concert'), 'frise' (paramètres de
 * l'adresse de l'agenda).
 */
function frise_parcours_html(array $p, array $o = []): string
{
    $jour = $p['jour'];
    $com = peut('communication');
    $etapes = $p['etapes'];
    $n = count($etapes);
    // la ligne « aujourd'hui » : entre les deux étapes qui l'encadrent, au prorata du temps
    $dates = array_map(fn($e) => $e['date'] ?? $jour, $etapes);
    $k = null;
    foreach ($dates as $i => $d) if ($d > $jour) { $k = $i; break; }
    $sur = false;
    if ($k === 0) { $pos = 0; $bord = 'debut'; }
    elseif ($k === null) { $pos = 100; $bord = 'fin'; }
    else {
        $bord = '';
        $t = frise_ecart($dates[$k - 1], $dates[$k]);
        $f = $t ? frise_ecart($dates[$k - 1], $jour) / $t : 0;
        $pos = ($k - 1 + $f) / $n * 100;
        $sur = $f == 0 && $etapes[$k - 1]['date'] === $jour;
    }
    $rang_jour = $k ?? $n;
    $libelle_jour = 'Aujourd\'hui' . match (true) {
        $jour < $p['premiere'] => ' · ' . frise_j(frise_ecart($p['premiere'], $jour)),
        $jour > $p['derniere'] => ' · ' . pluriel(frise_ecart($p['derniere'], $jour), 'jour', 'jours') . ' après',
        default => '',
    };
    $retour = ($o['retour'] ?? 'frise') === 'concert' ? 'concert' : 'frise';
    $s = '';
    if (!empty($o['entete'])) {
        $s .= '<div class="frise-n2__tete"><span class="frise-n2__noeud frise-n2__noeud--' . e($p['moment']) . '">' . icone($p['une'] ? 'etoile' : 'concerts') . '</span>'
            . '<div class="frise-n2__titre"><p class="surtitre">Parcours du concert</p><h2><a href="' . e(url('concert', ['id' => $p['id']])) . '">' . e($p['titre']) . '</a></h2>'
            . '<p class="frise-n2__infos"><strong>' . e(frise_dates_courtes($p)) . '</strong> · ' . e(TYPES_CONCERT[$p['type']] ?? 'Concert') . ' · ' . e(implode(' · ', array_filter([$p['ensemble'], $p['salle'], $p['lieu']], 'strlen'))) . '</p>'
            . '<p class="frise-n2__puces">' . frise_puce_site($p) . ($p['une'] ? ' <span class="puce puce--accent">À la une</span>' : '')
            . ($p['bilan']['retard'] ? ' <span class="puce puce--erreur">' . e($p['bilan']['retard'] . ' en retard') . '</span>' : '')
            . ($p['bilan']['bientot'] ? ' <span class="puce puce--alerte">' . e($p['bilan']['bientot'] . ' à faire bientôt') . '</span>' : '')
            . ' <span class="puce">' . e($p['bilan']['faites'] . '/' . $p['bilan']['total'] . ' étapes faites') . '</span></p></div>'
            . '<div class="frise-n2__gestes">'
            . (!empty($o['precedent']) ? '<a class="bouton bouton--petit" href="' . e($o['precedent']) . '" aria-label="Concert précédent">' . icone('chevron-gauche') . '</a>' : '')
            . (!empty($o['suivant']) ? '<a class="bouton bouton--petit" href="' . e($o['suivant']) . '" aria-label="Concert suivant">' . icone('chevron-droite') . '</a>' : '')
            . '<a class="bouton bouton--petit bouton--plein" href="' . e(url('concert', ['id' => $p['id']])) . '">Ouvrir la fiche</a></div></div>';
    }

    $items = '';
    foreach ($etapes as $i => $e) {
        if ($i === $rang_jour) $items .= '<li class="frise-etape__jour" aria-hidden="true">Aujourd\'hui · ' . e(frise_date($jour)) . '</li>';
        $j = $e['j'] === null ? ($e['cle'] === 'site' ? 'En ligne' : '') : ($e['cle'] === 'concert' ? 'J' : (($e['cle'] === 'retour' && count($p['reps']) > 1) ? frise_j($e['j']) . ' après la dernière date' : frise_j($e['j'])));
        if ($e['cle'] === 'site' && $e['date'] === null && $e['etat'] !== 'fait') $j = 'Dès validation';
        $date = $e['date'] ? ($e['fin'] && $e['fin'] !== $e['date'] ? frise_date($e['date'], true) . ' → ' . frise_date($e['fin'], true) : frise_date($e['date'], true)) : '';
        $point = '<span class="frise-etape__point e-' . e($e['etat']) . '">' . ($e['etat'] === 'fait' ? icone('coche') : ($e['etat'] === 'retard' ? icone('alerte') : '')) . '</span>';
        $corps = '<p class="frise-etape__j">' . e($j) . '</p><p class="frise-etape__date">' . e($date) . '</p>'
            . '<h3>' . e($e['titre']) . '</h3><p class="frise-etape__sous">' . e($e['sous']) . '</p>'
            . '<p class="frise-etape__etat">' . frise_puce($e['etat'], $e['mot']) . '</p>'
            . frise_reseaux_html($e['reseaux'], 'frise-reseaux frise-etape__details');
        if ($e['details'] || $e['puce']) {
            $corps .= '<ul class="frise-etape__details">';
            foreach ($e['details'] as $d) $corps .= '<li>' . e($d) . '</li>';
            if ($e['puce']) $corps .= '<li><span class="puce ' . e($e['puce'][0]) . '">' . e($e['puce'][1]) . '</span></li>';
            $corps .= '</ul>';
        }
        if ($e['dates']) { $corps .= '<ul class="frise-etape__details">'; foreach ($e['dates'] as $d) $corps .= '<li>' . e($d) . '</li>'; $corps .= '</ul>'; }
        if ($e['note'] !== '') $corps .= '<p class="frise-etape__note">' . e($e['note']) . '</p>';
        if ($e['doublons'] && $com) {
            $corps .= '<ul class="frise-etape__details frise-etape__doublons">';
            foreach ($e['doublons'] as $canal => $ids) {
                $corps .= '<li>' . e(CANAUX[$canal][0] ?? $canal) . ' : ' . implode(', ', array_map(fn($k, $id) => '<a href="' . e(url('communication', ['id' => $id])) . '">publication ' . ($k + 1) . '</a>', array_keys($ids), $ids)) . '</li>';
            }
            $corps .= '</ul>';
        }
        // les gestes : chacun selon le droit qu'il demande
        $gestes = '';
        if (in_array($e['cle'], ['annonce', 'retour', 'publication'], true) && $e['lien'] && $com) $gestes .= '<a class="frise-etape__geste" href="' . e($e['lien']) . '">' . ($e['etat'] === 'fait' ? 'Voir la publication' : 'Ouvrir la publication') . '</a>';
        if ($e['prevoir'] && $com && $e['etat'] !== 'manque') $gestes .= '<form method="post" action="' . e(url('prevoir')) . '">' . champ_csrf() . '<input type="hidden" name="concert" value="' . $p['id'] . '"><input type="hidden" name="modele" value="' . e($e['prevoir']) . '">'
            . '<input type="hidden" name="date" value="' . e(max(ajouter_jours($jour, 1), (string) $e['date'])) . '"><button type="submit" class="frise-etape__geste">' . 'Préparer maintenant' . '</button></form>';
        if ($e['cle'] === 'site' && $e['geste'] && peut('agenda')) $gestes .= '<a class="frise-etape__geste" href="' . e($e['lien']) . '">' . e($e['geste']) . '</a>';
        if ($e['cle'] === 'zone' && $e['geste'] && peut('depots')) $gestes .= '<a class="frise-etape__geste" href="' . e($e['lien']) . '">' . e($e['geste']) . '</a>';
        if ($e['deplacable'] && $com) $gestes .= '<details class="frise-deplacer"><summary>Déplacer la date</summary><form method="post" action="' . e(url('frise')) . '">' . champ_csrf()
            . '<input type="hidden" name="action" value="deplacer"><input type="hidden" name="lot" value="' . (int) $e['lot'] . '"><input type="hidden" name="concert" value="' . $p['id'] . '"><input type="hidden" name="retour" value="' . $retour . '">'
            . '<label class="sr" for="deplacer-' . (int) $e['lot'] . '">Nouvelle date</label><input type="date" id="deplacer-' . (int) $e['lot'] . '" name="date" value="' . e((string) $e['date']) . '" required>'
            . '<button type="submit" class="bouton bouton--petit">Déplacer</button></form>' . ($e['metricool'] ? '<p class="frise-etape__note">Ce qui est déjà programmé dans Metricool se déplace depuis la publication.</p>' : '') . '</details>';
        elseif ($e['metricool'] && $com && $e['etat'] !== 'fait') $gestes .= '<p class="frise-etape__note">Programmé dans Metricool : la date se change depuis la publication.</p>';
        $items .= '<li class="frise-etape frise-etape--' . e($e['cle']) . ' frise-etape--' . e($e['etat']) . '">' . $point . $corps . ($gestes !== '' ? '<div class="frise-etape__gestes">' . $gestes . '</div>' : '') . '</li>';
    }
    if ($rang_jour === $n) $items .= '<li class="frise-etape__jour" aria-hidden="true">Aujourd\'hui · ' . e(frise_date($jour)) . '</li>';

    $gauche = $bord === 'fin' ? 'calc(100% - 2px)' : ($sur ? 'calc(' . round($pos, 3) . '% + 9px)' : round($pos, 3) . '%');
    $s .= '<div class="frise-n2__cadre"><div class="frise-n2" style="--etapes:' . $n . '">'
        . '<div class="frise-n2__axe"></div><div class="frise-n2__axe frise-n2__axe--passe" style="width:' . ($bord === 'fin' ? 100 : round($pos, 3)) . '%"></div>'
        . '<div class="frise-n2__jour' . ($bord === 'fin' ? ' frise-n2__jour--fin' : '') . ($sur ? ' frise-n2__jour--sur' : '') . '" style="left:' . $gauche . '"><span>' . e($libelle_jour) . '</span></div>'
        . '<ol class="frise-n2__etapes">' . $items . '</ol></div></div>';

    // ajouter un In pictures, à la date choisie
    if ($com) {
        $retours = array_filter($etapes, fn($e) => $e['cle'] === 'retour' && $e['lot']);
        $proposee = max(ajouter_jours($jour, 1), $retours ? ajouter_jours(max(array_column($retours, 'date')), 7) : ajouter_jours($p['derniere'], frise_regles()['retour']));
        $s .= '<form method="post" action="' . e(url('prevoir')) . '" class="frise-n2__ajout">' . champ_csrf() . '<input type="hidden" name="concert" value="' . $p['id'] . '"><input type="hidden" name="modele" value="retour">'
            . '<label for="ajout-retour-' . $p['id'] . '">' . ($retours ? 'Un autre « In pictures » le' : 'Préparer « In pictures » pour le') . '</label><input type="date" id="ajout-retour-' . $p['id'] . '" name="date" value="' . e($proposee) . '" required>'
            . '<button type="submit" class="bouton bouton--petit">' . icone('plus') . ($retours ? 'Ajouter un In pictures' : 'Préparer In pictures') . '</button>'
            . '<span class="aide">Une publication par réseau, au modèle « Retour sur un concert » ; l\'IA en propose le texte.</span></form>';
    }

    // ce qui reste à faire, par échéance
    $reste = array_filter($etapes, fn($e) => in_array($e['etat'], ['retard', 'bientot', 'bloque', 'afaire'], true));
    usort($reste, fn($a, $b) => ($a['echeance'] ?? $a['date'] ?? '0000') <=> ($b['echeance'] ?? $b['date'] ?? '0000'));
    $s .= '<div class="frise-n2__bas"><div class="frise-reste"><h3>Reste à faire</h3>';
    if (!$reste) $s .= '<p class="rien">Rien : tout est fait, programmé, ou préparé plus tard par les règles.</p>';
    else {
        $s .= '<ul>';
        foreach ($reste as $e) {
            $q = $e['echeance'] ?? $e['date'];
            $s .= '<li><span class="frise-reste__quand">' . e($q ? frise_date($q) . ' · ' . frise_dans(frise_ecart($jour, $q)) : 'Maintenant') . '</span>' . frise_puce($e['etat'], $e['mot'])
                . '<span><strong>' . e($e['titre']) . '</strong>' . ($e['geste'] ? ' · ' . e($e['geste']) : '') . '</span></li>';
        }
        $s .= '</ul>';
    }
    $s .= '</div>';
    // les lettres qui citent le concert : à part, elles ne sont pas une étape du concert
    $s .= '<div class="frise-reste"><h3>Lettres qui citent ce concert</h3>';
    if (!$p['lettres']) $s .= '<p class="rien">Aucune pour l\'instant. La lettre du mois cite d\'elle-même les concerts annoncés du mois.</p>';
    else {
        $s .= '<ul>';
        foreach ($p['lettres'] as $l) {
            $d = communication_date($l);
            $s .= '<li><span class="frise-reste__quand">' . e($d ? frise_date($d, true) : 'sans date') . '</span>' . communication_puce($l)
                . ($com ? '<a href="' . e(url('communication', ['id' => $l['id']])) . '">' . e(communication_libelle($l)) . '</a>' : '<span>' . e(communication_libelle($l)) . '</span>') . '</li>';
        }
        $s .= '</ul>';
    }
    return $s . '</div></div>';
}
