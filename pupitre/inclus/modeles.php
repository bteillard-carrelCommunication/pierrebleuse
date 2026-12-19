<?php
/**
 * Modèles de publication : « Annonce de concert », « Les concerts du mois », « Retour sur… ».
 *
 * Un modèle dit comment Pupitre prépare une publication :
 *   - le TEXTE : la consigne donnée à l'IA (en plus des consignes communes aux publications), et un texte de repli,
 *     avec {{titre}}, {{date}}… , quand l'IA n'est pas là ou échoue ;
 *   - le VISUEL : la disposition (un concert à venir, les concerts d'un mois, un concert passé), l'image de fond fournie
 *     pour le modèle (médiathèque), son cadrage, le voile qui l'assombrit, la couleur du texte, la ligne au-dessus du titre.
 * Le visuel est dessiné dans le navigateur (ressources/js/pupitre.js, [data-gabarit]) : une seule fonction de dessin sert à la fiche
 * d'une publication et à l'aperçu du modèle.
 *
 * « Prévoir » depuis un concert (communications_prevoir) crée d'un geste la publication de chaque réseau, pré-rédigée par l'IA, avec
 * le modèle qui convient à la date du concert : à venir, « Annonce de concert » ; passé, « Retour sur… ».
 */

defined('PUPITRE') or exit;

/** Ce que présente un modèle : disposition => [libellé, ce que le visuel montre]. */
const DISPOSITIONS = [
    'annonce' => ['Un concert à venir', 'La date, le titre, l\'orchestre et le lieu d\'un concert.'],
    'mois' => ['Les concerts d\'un mois', 'La liste des concerts annoncés d\'un mois, dans l\'ordre des dates.'],
    'retour' => ['Un concert passé', 'Le titre, la date et le lieu d\'un concert qui a eu lieu, et un extrait de presse si l\'on en a un.'],
];

/** Les modèles livrés avec Pupitre : à compléter par l'image de fond de chacun (écran « Modèles de publication »). */
function modeles_publication_de_depart(): array
{
    return [
        ['cle' => 'annonce', 'nom' => 'Annonce de concert', 'disposition' => 'annonce', 'kicker' => '', 'voile' => 80,
            'consigne' => "Annonce d'un concert à venir. Une accroche courte d'abord (le concert, avec l'orchestre ou la salle), puis les faits utiles : quand, où, ce qu'on y entendra (œuvres et solistes, tels que la fiche les donne), puis l'invitation à réserver, avec le lien de billetterie selon l'usage du réseau. Sobre, chaleureux, au singulier si c'est naturel.",
            'texte_modele' => "{{titre}}\n{{date}} · {{lieu}}\n{{programme}}\nTickets: {{billetterie}}"],
        ['cle' => 'mois', 'nom' => 'Les concerts du mois', 'disposition' => 'mois', 'kicker' => 'Concerts', 'voile' => 85,
            'consigne' => "Les concerts du mois. Une courte introduction, puis une ligne par concert, dans l'ordre chronologique : la ou les dates, le titre ou l'orchestre, la ville. Ne reporte que les concerts donnés, aucun autre ; n'invente aucun détail. Termine par une invitation à retrouver le détail sur le site, sans adresse web si le réseau ne la rend pas cliquable.",
            'texte_modele' => "Concerts in {{mois}}:\n{{liste}}"],
        ['cle' => 'retour', 'nom' => 'Retour sur un concert', 'disposition' => 'retour', 'kicker' => 'Looking back at', 'voile' => 80,
            'consigne' => "Retour sur un concert qui a eu lieu : un message de remerciement et de souvenir, au passé, à la première personne. Cite l'orchestre, la salle, le programme et les solistes tels que la fiche les donne. Ne raconte rien de ce qui n'est pas donné : ni l'ambiance, ni le public, ni les réactions. Si des extraits de presse vérifiés sont fournis, tu peux en citer un, entre guillemets, avec le nom du média ; sinon n'en parle pas.",
            'texte_modele' => "Looking back at {{titre}}, {{date}}, {{lieu}}.\n{{citation}}"],
    ];
}

function modele_lire(int $id): ?array
{
    return bd_table_existe('modeles_publication') ? bd_ligne('SELECT * FROM modeles_publication WHERE id = ?', [$id]) : null;
}

function modele_par_cle(string $cle): ?array
{
    return bd_table_existe('modeles_publication') ? bd_ligne('SELECT * FROM modeles_publication WHERE cle = ? AND actif = 1', [$cle]) : null;
}

/** Les modèles, dans leur ordre. Par défaut ceux qui sont en service. */
function modeles_lister(bool $actifs = true): array
{
    if (!bd_table_existe('modeles_publication')) return [];
    return bd_lignes('SELECT * FROM modeles_publication' . ($actifs ? ' WHERE actif = 1' : '') . ' ORDER BY ordre, id');
}

/** Le modèle qui convient à un concert : « Retour sur… » si toutes ses dates sont passées, sinon « Annonce de concert ». null si le modèle manque. */
function modele_pour_concert(array $concert): ?array
{
    $dates = array_column(array_filter($concert['representations'] ?? [], fn($r) => $r['statut'] !== 'annulee'), 'date');
    $passe = $dates && max($dates) < aujourdhui();
    foreach (modeles_lister() as $m) if ($m['disposition'] === ($passe ? 'retour' : 'annonce')) return $m;
    return null;
}

/** L'image de fond d'un modèle : la ligne de la médiathèque, ou null. */
function modele_fond(array $m): ?array
{
    return $m['fond_media_id'] ? (medias_par_id()[(int) $m['fond_media_id']] ?? null) : null;
}

/** Les réseaux d'un modèle : les siens, sinon ceux des règles d'annonce, sinon Instagram et Facebook. */
function modele_canaux(array $m): array
{
    $voulus = array_values(array_filter(array_map('trim', explode(',', (string) $m['canaux']))));
    $sociaux = array_keys(canaux_de('social'));
    $l = array_values(array_intersect($sociaux, $voulus ?: regles()['annonce']['canaux']));
    return $l ?: ['instagram', 'facebook'];
}

/** Les dates d'un concert, en clair et en anglais (« 13, 15 & 18 Mar 2027 ») : les dates à venir d'un concert à venir, toutes celles d'un concert passé. */
function concert_dates_en_clair(array $c, bool $passe = false): string
{
    $dates = array_column($c['dates'], 'date');
    $gardees = $passe ? $dates : (array_values(array_filter($dates, fn($d) => $d >= aujourdhui())) ?: $dates);
    if (!$gardees) return '';
    $s = dates_en_clair($gardees);
    return preg_match('/\d{4}$/', $s) ? $s : $s . ' ' . substr(end($gardees), 0, 4);
}

/** Ce que la presse a dit d'un concert : [média, titre, extrait vérifié ou ''], d'après les articles qui lui sont associés. */
function concert_presse(int $concert_id): array
{
    $l = [];
    foreach (bd_lignes("SELECT p.id, p.titre_en, p.publie, a.nom AS media FROM articles_concerts x JOIN articles p ON p.id = x.article_id LEFT JOIN annuaire a ON a.id = p.media_id WHERE x.concert_id = ? ORDER BY p.date_article DESC", [$concert_id]) as $a) {
        $c = bd_ligne('SELECT texte FROM articles_citations WHERE article_id = ? AND verifiee = 1 ORDER BY principale DESC, ordre LIMIT 1', [$a['id']]);
        $l[] = ['media' => (string) $a['media'], 'titre' => preg_replace('/\*/', '', (string) $a['titre_en']), 'extrait' => $c ? trim((string) $c['texte']) : ''];
    }
    return $l;
}

/**
 * Ce qu'on sait, pour un modèle, de ce que présente une publication : le contexte du texte de repli et des visuels. Clés : titre, ensemble,
 * date, lieu, programme (une œuvre par ligne), solistes, billetterie, mois, liste (une ligne par concert), citation, media_citation, lignes
 * (concerts d'un mois : [date, titre, lieu]).
 */
function publication_contexte(array $a, ?array $modele = null): array
{
    $modele = $modele ?: (!empty($a['modele_id']) ? modele_lire((int) $a['modele_id']) : null);
    $disposition = $modele['disposition'] ?? 'annonce';
    $concerts = communication_concerts($a['concerts'] ?? []);
    $x = ['titre' => '', 'ensemble' => '', 'date' => '', 'lieu' => '', 'programme' => '', 'solistes' => '', 'billetterie' => '', 'mois' => '', 'liste' => '', 'citation' => '', 'media_citation' => '', 'lignes' => [],
        'artiste' => (string) reglage('artiste_nom')];
    if ($disposition === 'mois') {
        $periode = preg_match('/^\d{4}-\d{2}$/', (string) ($a['periode'] ?? '')) ? $a['periode'] : substr((string) ($a['prevue_le'] ?: aujourdhui()), 0, 7);
        $x['mois'] = date('F Y', strtotime($periode . '-01'));
        foreach ($concerts as $c) {
            if ($c['dates'] && !array_filter($c['dates'], fn($d) => substr($d['date'], 0, 7) === $periode)) continue;
            $dates = array_values(array_filter($c['dates'], fn($d) => substr($d['date'], 0, 7) === $periode)) ?: $c['dates'];
            $d = $dates[0];
            $ligne = ['date' => dates_en_clair(array_column($dates, 'date')), 'titre' => (string) $c['titre'], 'lieu' => implode(', ', array_filter([$d['ville'], $d['pays'] && $d['ville'] === '' ? $d['pays'] : ''], 'strlen'))];
            $x['lignes'][] = $ligne;
            $x['liste'] .= ($x['liste'] !== '' ? "\n" : '') . implode(' · ', array_filter([$ligne['date'], $ligne['titre'], $ligne['lieu']], 'strlen'));
        }
        $x['titre'] = $x['mois'];
        return $x;
    }
    $c = $concerts[0] ?? null;
    if (!$c) return $x;
    $d = $c['dates'][0];
    $x['titre'] = (string) $c['titre'];
    $x['ensemble'] = (string) $c['orchestre'] !== $x['titre'] ? (string) $c['orchestre'] : '';
    $x['date'] = concert_dates_en_clair($c, $disposition === 'retour');
    $x['lieu'] = implode(', ', array_filter([$d['salle'], $d['ville']], 'strlen'));
    $x['programme'] = implode("\n", array_slice($c['programme'], 0, 4));
    $x['solistes'] = implode(', ', array_slice($c['avec'], 0, 4));
    $x['billetterie'] = (string) ($d['billetterie'] ?: ($c['organisateur'] ?? ''));
    if ($disposition === 'retour') {
        foreach (concert_presse((int) $c['id']) as $p) if ($p['extrait'] !== '') { $x['citation'] = $p['extrait']; $x['media_citation'] = $p['media']; break; }
    }
    return $x;
}

/** Remplit un texte de modèle : {{clé}} remplacé par sa valeur ; une ligne dont une clé est vide perd ce qui ne tient plus (« Tickets: » sans adresse disparaît). */
function modele_texte_remplir(string $texte, array $contexte): string
{
    $lignes = [];
    foreach (preg_split('/\R/', $texte) as $ligne) {
        $vide = false;
        $ligne = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) use ($contexte, &$vide) {
            $v = $contexte[$m[1]] ?? '';
            if (is_array($v) || trim((string) $v) === '') { $vide = true; return ''; }
            return (string) $v;
        }, $ligne);
        if ($vide) {
            $ligne = preg_replace('/(,\s*)+([.,;:!?])/u', '$2', $ligne);                  // « Paris, . » devient « Paris. »
            $ligne = rtrim(preg_replace('/\s*·\s*·\s*/u', ' · ', $ligne), " ·,");
            $reste = trim(preg_replace('/[\s·:,.\-–—]+/u', ' ', $ligne));
            if ($reste === '' || (str_ends_with(rtrim($ligne), ':') && preg_match('/^[\p{L} ]+$/u', $reste))) continue;      // plus rien, ou un intitulé sans sa valeur
        }
        $lignes[] = rtrim($ligne);
    }
    return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lignes)));
}

/** Le texte de repli d'une publication, d'après son modèle et ses concerts : '' si elle n'a pas de modèle ou si le modèle n'a pas de texte. */
function publication_texte_repli(array $a): string
{
    $m = !empty($a['modele_id']) ? modele_lire((int) $a['modele_id']) : null;
    if (!$m || trim((string) $m['texte_modele']) === '') return '';
    return modele_texte_remplir((string) $m['texte_modele'], publication_contexte($a, $m));
}

/** L'adresse, vue de Pupitre, de l'image de fond d'un modèle ; '' s'il n'en a pas. */
function modele_fond_adresse(array $m): string
{
    $f = modele_fond($m);
    return $f && $f['type'] === 'image' && ($f['url_externe'] ?? '') === '' ? media_adresse((int) $f['id']) : '';
}

/**
 * Ce que le gabarit de visuel reçoit pour une publication : sa disposition et les réglages du modèle, et les textes à dessiner (que l'écran
 * propose et que la personne corrige avant de générer).
 */
function gabarit_donnees(array $a): array
{
    $m = !empty($a['modele_id']) ? modele_lire((int) $a['modele_id']) : null;
    $x = publication_contexte($a, $m);
    $disposition = $m['disposition'] ?? 'annonce';
    return [
        'modele' => $m, 'disposition' => $disposition,
        'fond' => $m ? modele_fond_adresse($m) : '', 'credit' => $m && ($f = modele_fond($m)) ? (string) $f['credit'] : '',
        'fond_nuee' => (int) ($m['fond_nuee'] ?? 0) === 1, 'fond_nuee_t' => (float) ($m['fond_nuee_t'] ?? 12),
        'cadrage' => [(int) ($m['cadrage_x'] ?? 50), (int) ($m['cadrage_y'] ?? 30)], 'voile' => (int) ($m['voile'] ?? 80), 'couleur' => (string) ($m['couleur_texte'] ?? '#ffffff'), 'logo' => (bool) ($m['logo'] ?? 1),
        'kicker' => (string) ($m['kicker'] ?? ''),
        'date' => $disposition === 'mois' ? '' : $x['date'], 'titre' => $x['titre'], 'mention' => $x['ensemble'], 'lieu' => $x['lieu'],
        'citation' => $x['citation'] !== '' ? $x['citation'] . ($x['media_citation'] !== '' ? ' — ' . $x['media_citation'] : '') : '',
        'lignes' => implode("\n", array_map(fn($l) => implode(' | ', [$l['date'], $l['titre'], $l['lieu']]), $x['lignes'])),
    ];
}

/**
 * Ce qu'un modèle propose au départ d'une publication : le titre, les concerts, la date prévue, le mois présenté, le texte de repli.
 * $concert_id : le concert (annonce, retour) ; $mois : AAAA-MM (« Les concerts du mois » ; par défaut le mois prochain) ;
 * $date : la date voulue (AAAA-MM-JJ, au plus tôt aujourd'hui), à la place de celle du modèle (1.13 : un « In pictures » de plus, à sa date).
 * Rend [valeurs, message d'erreur] : une liste vide et un message quand il n'y a rien à présenter.
 * La date du retour (« In pictures ») : tant de jours après la dernière date (regles()['retour'], J+3 ; J+2 avant la 1.13).
 */
function modele_valeurs_depart(array $modele, ?int $concert_id, ?string $mois = null, ?string $date = null): array
{
    $jour = aujourdhui();
    $demain = ajouter_jours($jour, 1);
    $v = ['titre' => '', 'concerts' => [], 'date_prevue' => $demain, 'periode' => null];
    if ($modele['disposition'] === 'mois') {
        $mois = $mois && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mois) ? $mois : date('Y-m', strtotime(substr($jour, 0, 7) . '-01 +1 month'));
        $ids = concerts_annonces($mois . '-01', date('Y-m-t', strtotime($mois . '-01')));
        $nom_mois = MOIS_EN_LETTRES[(int) substr($mois, 5, 2) - 1] . ' ' . substr($mois, 0, 4);
        if (!$ids) return [[], 'Aucun concert annoncé en ' . $nom_mois . ' : il n\'y a rien à présenter.'];
        $v = ['titre' => 'Les concerts · ' . $nom_mois, 'concerts' => $ids, 'periode' => $mois, 'date_prevue' => max($demain, $mois . '-01')];
    } else {
        $concert = $concert_id ? concert_lire($concert_id) : null;
        if (!$concert) return [[], 'Concert introuvable.'];
        $dates = array_column(array_filter($concert['representations'], fn($r) => $r['statut'] !== 'annulee'), 'date');
        sort($dates);
        if (!$dates) return [[], 'Ce concert n\'a aucune date : il n\'y a rien à annoncer.'];
        $v['concerts'] = [(int) $concert['id']];
        if ($modele['disposition'] === 'retour') { $v['titre'] = mb_substr('Retour sur ' . $concert['titre_en'], 0, 255); $v['date_prevue'] = max($demain, ajouter_jours(end($dates), regles()['retour']['jours'])); }
        else { $v['titre'] = mb_substr('Annonce · ' . $concert['titre_en'], 0, 255); $v['date_prevue'] = max($demain, ajouter_jours($dates[0], -regles()['annonce']['jours'])); }
    }
    if ($date !== null && $date !== '' && date_valide($date)) $v['date_prevue'] = max($jour, $date);
    $v['texte_repli'] = publication_texte_repli(['modele_id' => (int) $modele['id'], 'concerts' => $v['concerts'], 'periode' => $v['periode'], 'prevue_le' => $v['date_prevue'] . ' 10:00:00']);
    return [$v, ''];
}

/**
 * Les actions d'annonce (« Next concert ») d'un concert, quel que soit leur état : au modèle « Annonce de concert », ou
 * préparées par la règle « annonce ». Dans l'ordre de création.
 */
function concert_annonces(int $concert_id): array
{
    return array_map('intval', bd_colonne("SELECT k.id FROM communications k JOIN communications_concerts x ON x.communication_id = k.id
        LEFT JOIN modeles_publication m ON m.id = k.modele_id WHERE x.concert_id = ? AND (m.disposition = 'annonce' OR k.regle LIKE 'annonce:%') ORDER BY k.id", [$concert_id]));
}

/**
 * Prévoit une publication à partir d'un modèle, d'un geste : une action par réseau, reliées entre elles, avec la date, les concerts et le
 * modèle. Le texte de chaque réseau est demandé à l'IA (tâche de fond) ; sans IA, c'est le texte de repli du modèle.
 * $o : concert (identifiant) ou mois (AAAA-MM), modele (clé, facultative : à défaut, celui qui convient à la date du concert), date
 * (AAAA-MM-JJ, facultative : à la place de la date proposée par le modèle).
 * Rend [identifiants des actions, tâches (identifiant d'action => identifiant de tâche), message d'erreur].
 */
function communications_prevoir(array $o): array
{
    $concert = !empty($o['concert']) ? concert_lire((int) $o['concert']) : null;
    $modele = !empty($o['modele']) ? modele_par_cle((string) $o['modele']) : null;
    if (!$modele) $modele = $concert ? modele_pour_concert($concert) : modele_par_cle('mois');
    if (!$modele) return [[], [], 'Aucun modèle de publication n\'est disponible : voyez l\'écran « Modèles de publication ».'];
    // « Next concert » : une seule annonce par concert (1.14, 19/12/2026) ; la préparer une seconde fois rend celle qui existe
    // (quatrième valeur : true), au lieu d'en créer une autre qui partirait aussi
    if ($concert && ($modele['disposition'] ?? '') === 'annonce' && ($deja = concert_annonces((int) $concert['id']))) return [$deja, [], '', true];
    [$d, $erreur] = modele_valeurs_depart($modele, $concert ? (int) $concert['id'] : null, $o['mois'] ?? null, $o['date'] ?? null);
    if ($erreur !== '') return [[], [], $erreur];
    $f = ['statut' => 'a_preparer', 'heure_prevue' => '10:00', 'modele_id' => (int) $modele['id'], 'notes' => 'Préparée à partir du modèle « ' . $modele['nom'] . ' ».',
        'titre' => $d['titre'], 'concerts' => $d['concerts'], 'periode' => $d['periode'], 'date_prevue' => $d['date_prevue'], 'texte' => ''];
    [$ids, $erreurs] = communications_creer($f, modele_canaux($modele));
    if ($erreurs) return [$ids, [], implode(' ', $erreurs)];
    $taches = [];
    foreach ($ids as $id) {
        if (ia_configuree()) {
            $taches[(int) $id] = tache_creer('publication_redaction', ['communication' => (int) $id]);
        } elseif ($d['texte_repli'] !== '') {
            bd_modifier('communications', ['texte' => $d['texte_repli']], ['id' => (int) $id]);          // sans IA : le texte du modèle, à compléter
        }
    }
    return [$ids, $taches, ''];
}
