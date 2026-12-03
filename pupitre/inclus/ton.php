<?php
/**
 * Le ton d'un article (03/12/2026) : positif, neutre ou négatif à l'égard de l'artiste. Il se pose sur un signalement
 * de la veille (`veille`) et sur un article de la revue de presse (`articles`), à la main ou sur proposition de l'IA,
 * un par un ou par sélection multiple. C'est un classement INTERNE : il ne sort jamais sur le site.
 *
 * Colonnes (migration 021), les mêmes sur les deux tables : `ton` ('' non évalué, positif, neutre, negatif),
 * `ton_origine` ('main' ou 'ia'), `ton_confiance` (haute, moyenne, faible : IA seulement), `ton_raison` (la phrase de
 * l'IA, 300 caractères), `ton_le`.
 *
 * L'IA : tâche de fond `ton_analyse` (ton_tache()), consigne inclus/consignes/ton.md. Les textes partent par lots de
 * TON_LOT ; TON_MAX éléments au plus par demande. Ce qui est envoyé : le titre, le média, la langue et le texte dont
 * Pupitre dispose (pour un article : chapeau, résumé, citations, texte source ; pour un signalement : son extrait, et,
 * s'il est trop court, le texte de la page relu par page_recuperer(), comme un lecteur sans compte). Règles :
 *   - un ton posé à la main n'est JAMAIS remplacé par l'IA (il faut d'abord le remettre à « non évalué ») ;
 *   - l'IA ne rend que l'une des trois valeurs, contrôlé par le programme ; sans matière, « neutre », confiance faible ;
 *   - le ton de l'IA est marqué comme tel à l'écran, avec sa raison, et se corrige d'un geste.
 */

defined('PUPITRE') or exit;

/** Les tons : valeur => [libellé, classe de la puce]. */
const TONS = ['positif' => ['Positif', 'puce--ok'], 'neutre' => ['Neutre', ''], 'negatif' => ['Négatif', 'puce--erreur']];
const TON_OBJETS = ['veille' => 'signalement', 'articles' => 'article'];
const TON_LOT = 8;           // textes par appel à l'IA
const TON_MAX = 80;          // éléments par demande
const TON_TEXTE_MAX = 6000;  // caractères de texte envoyés par élément

/** Les colonnes du ton existent-elles (migration 021) ? */
function ton_pret(): bool
{
    static $oui = null;
    if ($oui === null) {
        try { $oui = bd_colonne_existe('veille', 'ton') && bd_colonne_existe('articles', 'ton'); } catch (Throwable $e) { $oui = false; }
    }
    return $oui;
}

/** Pose un ton à la main ('' : non évalué). Rend vrai si quelque chose a changé. */
function ton_poser(string $objet, int $id, string $ton): bool
{
    if (!isset(TON_OBJETS[$objet]) || ($ton !== '' && !isset(TONS[$ton]))) return false;
    $l = bd_ligne('SELECT id, ton, ton_origine FROM ' . bd_nom($objet) . ' WHERE id = ?', [$id]);
    if (!$l || ((string) $l['ton'] === $ton && ($ton === '' || $l['ton_origine'] === 'main'))) return false;
    bd_modifier($objet, ['ton' => $ton, 'ton_origine' => $ton === '' ? '' : 'main', 'ton_confiance' => '', 'ton_raison' => '', 'ton_le' => $ton === '' ? null : date('Y-m-d H:i:s')], ['id' => $id]);
    journaliser('modification', $objet === 'veille' ? 'veille' : 'article', $id, 'Ton : ' . ($ton === '' ? 'non évalué' : TONS[$ton][0]) . ' (à la main)', ['ton' => (string) $l['ton']], ['ton' => $ton]);
    return true;
}

/** Ce que Pupitre sait d'un élément, pour l'IA : ['titre', 'media', 'langue', 'texte'] ; null s'il n'existe pas. */
function ton_matiere(string $objet, int $id): ?array
{
    $couper = fn(string $s) => mb_substr(trim(preg_replace('/\s+/u', ' ', $s)), 0, TON_TEXTE_MAX);
    if ($objet === 'articles') {
        $a = article_lire($id);
        if (!$a) return null;
        $parties = array_filter([(string) ($a['chapeau_en'] ?? ''), (string) ($a['resume_en'] ?? '')]);
        foreach ($a['citations'] as $c) if (trim((string) $c['texte']) !== '') $parties[] = '« ' . trim((string) $c['texte']) . ' »';
        if (trim((string) ($a['texte_source'] ?? '')) !== '') $parties[] = (string) $a['texte_source'];
        return ['titre' => preg_replace('/\*/', '', (string) $a['titre_en']), 'media' => (string) ($a['media'] ?? ''), 'langue' => (string) $a['langue'], 'texte' => $couper(implode("\n", $parties))];
    }
    $v = bd_ligne('SELECT * FROM veille WHERE id = ?', [$id]);
    if (!$v) return null;
    $texte = trim((string) ($v['extrait'] ?? ''));
    // un extrait trop court pour juger : Pupitre relit la page, comme un lecteur sans compte ; un échec n'arrête rien
    if (mb_strlen($texte) < 400 && (string) $v['lien'] !== '') {
        try {
            $p = page_recuperer((string) $v['lien']);
            if (!empty($p['ok'])) {
                $lu = page_analyser((string) $p['html'], (string) ($p['url'] ?? $v['lien']));
                if (mb_strlen((string) $lu['texte']) > mb_strlen($texte)) $texte = (string) $lu['texte'];
                elseif ($texte === '' && (string) $lu['description'] !== '') $texte = (string) $lu['description'];
            }
        } catch (Throwable $e) {
            // page illisible : on jugera sur le titre et l'extrait
        }
    }
    return ['titre' => (string) $v['titre'], 'media' => (string) ($v['site'] ?? ''), 'langue' => (string) ($v['langue'] ?? ''), 'texte' => $couper($texte)];
}

/** Les éléments qu'une demande peut analyser : ceux qui existent et dont le ton n'a pas été posé à la main. [retenus, déjà posés à la main]. */
function ton_candidats(string $objet, array $ids): array
{
    $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, TON_MAX);
    if (!$ids || !isset(TON_OBJETS[$objet])) return [[], 0];
    $retenus = [];
    $main = 0;
    foreach (bd_lignes('SELECT id, ton, ton_origine FROM ' . bd_nom($objet) . ' WHERE id IN (' . implode(',', $ids) . ')') as $l) {
        if ((string) $l['ton'] !== '' && $l['ton_origine'] === 'main') $main++;
        else $retenus[] = (int) $l['id'];
    }
    return [$retenus, $main];
}

/**
 * Demande le ton à l'IA pour ces éléments. Rend ['analyses' => n, 'main' => laissés (posés à la main), 'erreur' => ''].
 * Un lot refusé arrête la suite ; ce qui a été analysé avant reste.
 */
function ton_analyser(string $objet, array $ids, ?int $tache_id = null): array
{
    [$retenus, $main] = ton_candidats($objet, $ids);
    $b = ['analyses' => 0, 'main' => $main, 'erreur' => ''];
    if (!$retenus) return $b;
    if (!ia_configuree()) { $b['erreur'] = 'L\'IA n\'est pas configurée : le ton se pose à la main.'; return $b; }
    $schema = schema_objet(['analyses' => ['type' => 'array', 'items' => schema_objet([
        'cle' => ['type' => 'string'],
        'ton' => ['type' => 'string', 'enum' => array_keys(TONS)],
        'confiance' => ['type' => 'string', 'enum' => ['haute', 'moyenne', 'faible']],
        'raison' => ['type' => 'string'],
    ])]]);
    $artiste = reglage('artiste_nom');
    $fait = 0;
    foreach (array_chunk($retenus, TON_LOT) as $lot) {
        $liste = [];
        foreach ($lot as $id) {
            $m = ton_matiere($objet, $id);
            if ($m) $liste[] = ['cle' => (string) $id] + $m;
        }
        if (!$liste) continue;
        $cles = array_column($liste, 'cle');
        $demande = "Artiste : " . ($artiste !== '' ? $artiste : '(non précisé)') . "\nÉléments à classer (JSON) :\n" . json_encode($liste, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        [$d, $erreur] = ia_structure('ton d\'un article', ia_consignes('ton'), [ia_bloc_texte($demande)], $schema, function (array $d) use ($cles) {
            $rendues = array_map(fn($x) => (string) ($x['cle'] ?? ''), is_array($d['analyses'] ?? null) ? $d['analyses'] : []);
            $manquent = array_diff($cles, $rendues);
            if ($manquent) return ['il manque l\'analyse des clés : ' . implode(', ', $manquent)];
            foreach ($d['analyses'] as $x) if (!isset(TONS[$x['ton'] ?? ''])) return ['ton inconnu pour la clé ' . ($x['cle'] ?? '?')];
            return [];
        }, 'medium', $tache_id);
        if ($d === null) { $b['erreur'] = $erreur; break; }
        foreach ($d['analyses'] as $x) {
            $id = (int) $x['cle'];
            if (!in_array((string) $id, $cles, true)) continue;       // une clé que nous n'avons pas donnée : ignorée
            bd_modifier($objet, ['ton' => $x['ton'], 'ton_origine' => 'ia', 'ton_confiance' => in_array($x['confiance'] ?? '', ['haute', 'moyenne', 'faible'], true) ? $x['confiance'] : '',
                'ton_raison' => mb_substr(trim((string) ($x['raison'] ?? '')), 0, 300), 'ton_le' => date('Y-m-d H:i:s')], ['id' => $id]);
            $b['analyses']++;
        }
        $fait += count($lot);
        if ($tache_id) tache_avancer($tache_id, (int) round(100 * $fait / count($retenus)), $b['analyses'] . ' sur ' . count($retenus));
    }
    if ($b['analyses']) journaliser('creation', $objet === 'veille' ? 'veille' : 'article', null, 'Ton proposé par l\'IA : ' . pluriel($b['analyses'], TON_OBJETS[$objet], TON_OBJETS[$objet] . 's'), null, ['analyses' => $b['analyses'], 'laisses' => $b['main']]);
    return $b;
}

/** La tâche de fond : charge ['objet' => veille|articles, 'ids' => […]]. */
function ton_tache(array $t): string
{
    $objet = (string) ($t['charge']['objet'] ?? '');
    $b = ton_analyser($objet, is_array($t['charge']['ids'] ?? null) ? $t['charge']['ids'] : [], (int) $t['id']);
    if (!$b['analyses'] && $b['erreur'] !== '') throw new ErreurLisible($b['erreur']);
    return ucfirst(pluriel($b['analyses'], 'ton proposé', 'tons proposés')) . ($b['main'] ? ' ; ' . $b['main'] . ' déjà posé' . ($b['main'] > 1 ? 's' : '') . ' à la main, laissé' . ($b['main'] > 1 ? 's' : '') : '')
        . ($b['erreur'] !== '' ? ' ; la suite a été arrêtée : ' . $b['erreur'] : '') . '.';
}

/** Dépose la demande d'analyse et la lance. Rend le message à montrer. */
function ton_demander(string $objet, array $ids): array
{
    if (!ton_pret()) return ['alerte', 'La base doit d\'abord être mise à niveau (écran « Base de données »).'];
    if (!ia_configuree()) return ['alerte', 'L\'IA n\'est pas configurée : le ton se pose à la main.'];
    [$retenus, $main] = ton_candidats($objet, $ids);
    if (!$retenus) return ['alerte', $main ? 'Rien à demander : le ton de ' . ($main > 1 ? 'ces éléments a été posé' : 'cet élément a été posé') . ' à la main. Remettez-le à « non évalué » pour le redemander.' : 'Cochez d\'abord les éléments à analyser.'];
    tache_creer('ton_analyse', ['objet' => $objet, 'ids' => $retenus]);
    $part = taches_lancer_en_fond();
    return ['ok', 'Ton demandé à l\'IA pour ' . pluriel(count($retenus), TON_OBJETS[$objet], TON_OBJETS[$objet] . 's') . ($main ? ' (' . $main . ' posé' . ($main > 1 ? 's' : '') . ' à la main, laissé' . ($main > 1 ? 's' : '') . ')' : '')
        . ($part ? ' : rechargez la page dans un instant.' : ' : il sera posé au prochain tour des tâches de fond.')];
}

/** La puce du ton d'une ligne (signalement ou article) ; '' s'il n'est pas évalué. */
function ton_puce(array $l): string
{
    $t = (string) ($l['ton'] ?? '');
    if (!isset(TONS[$t])) return '';
    $ia = ($l['ton_origine'] ?? '') === 'ia';
    $titre = $ia ? 'Proposé par l\'IA' . (($l['ton_confiance'] ?? '') !== '' ? ', confiance ' . $l['ton_confiance'] : '') . ((string) ($l['ton_raison'] ?? '') !== '' ? ' : ' . $l['ton_raison'] : '') : 'Posé à la main';
    return '<span class="puce ' . TONS[$t][1] . '" title="' . e($titre) . '">ton ' . e(mb_strtolower(TONS[$t][0])) . ($ia ? ' <span class="discret">(IA)</span>' : '') . '</span>';
}
