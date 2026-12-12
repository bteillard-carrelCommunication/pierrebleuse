<?php
/**
 * Import d'une revue de presse préparée par une autre IA (docs/pupitre/MODELE-IMPORT-REVUE-DE-PRESSE.md).
 *
 * Le fichier JSON (format « pupitre-revue-de-presse/1 ») donne, pour chaque article : son média, son titre, sa
 * date, ses citations, ses résumés, et les indices du concert ou de l'album dont il parle. Pupitre :
 *   - rattache chaque article à son média de l'annuaire (la fiche est créée si le média est nouveau) ;
 *   - retrouve les albums (par leur titre) et les concerts (par leur date, puis leur ville, leur salle ou leur orchestre) ;
 *   - fusionne avec un article déjà présent quand c'est le même (même adresse, ou même média et même titre) : seuls les
 *     champs vides sont complétés, rien n'est écrasé ;
 *   - range les citations « à vérifier » (verifiee = 0) tant que le texte intégral de l'article n'a pas permis de les retrouver
 *     mot pour mot ; les traductions et les textes de l'autre IA arrivent « proposés », à valider sur l'écran « Traductions ».
 * Les articles entrent non publiés : une personne les relit avant qu'ils paraissent.
 */

defined('PUPITRE') or exit;

const PRESSE_IMPORT_FORMAT = 'pupitre-revue-de-presse/1';

/** Pays d'un média, du français (langue du modèle) à la langue de rédaction. */
const PRESSE_PAYS_EN = ['États-Unis' => 'United States', 'Royaume-Uni' => 'United Kingdom', 'Danemark' => 'Denmark', 'Allemagne' => 'Germany', 'Espagne' => 'Spain',
    'France' => 'France', 'Singapour' => 'Singapore', 'Nouvelle-Zélande' => 'New Zealand', 'Italie' => 'Italy', 'Pays-Bas' => 'Netherlands', 'Suisse' => 'Switzerland',
    'Belgique' => 'Belgium', 'Autriche' => 'Austria', 'Suède' => 'Sweden', 'Finlande' => 'Finland', 'Japon' => 'Japan', 'Canada' => 'Canada', 'Australie' => 'Australia'];

const PRESSE_LANGUES_NOM = ['fr' => 'French', 'en' => 'English', 'de' => 'German', 'es' => 'Spanish', 'da' => 'Danish', 'it' => 'Italian', 'nl' => 'Dutch', 'sv' => 'Swedish', 'fi' => 'Finnish', 'pt' => 'Portuguese'];

/** Guillemets d'une citation, selon sa langue (la colonne garde la citation « avec ses guillemets »). */
function presse_citation_guillemets(string $texte, string $langue): string
{
    $texte = trim($texte);
    if (preg_match('/^[«“„"‘\']/u', $texte)) return $texte;                      // déjà entre guillemets
    return match ($langue) {
        'fr' => '« ' . $texte . ' »', 'de' => '„' . $texte . '“', 'es', 'it' => '«' . $texte . '»', 'da' => '»' . $texte . '«',
        default => '“' . $texte . '”',
    };
}

/** Une chaîne lue dans le JSON : coupée, ou '' si absente. */
function presse_chaine($v, int $max = 5000): string
{
    return is_string($v) ? mb_substr(trim(str_replace("\r\n", "\n", $v)), 0, $max) : '';
}

/** Le média d'un article : sa fiche d'annuaire, créée au besoin ; les champs vides d'une fiche existante sont complétés. Rend [identifiant, créée ?]. */
function presse_media(array $m, string $langue, bool $ecrire): array
{
    $nom = presse_chaine($m['nom'] ?? '', 190);
    if ($nom === '') return [null, false];
    $site = presse_chaine($m['site'] ?? '', 190);
    $site = $site !== '' ? 'https://' . preg_replace('#^https?://#i', '', $site) : '';
    $pays = presse_chaine($m['pays'] ?? '', 120);
    $pays = PRESSE_PAYS_EN[$pays] ?? $pays;
    $id = fiche_trouver($nom, ['media']);
    if ($id) {
        $f = bd_ligne('SELECT site, pays_en, langue FROM annuaire WHERE id = ?', [$id]);
        $maj = [];
        if ($site !== '' && trim((string) $f['site']) === '' && adresse_valide($site)) $maj['site'] = $site;
        if ($pays !== '' && trim((string) $f['pays_en']) === '') $maj['pays_en'] = $pays;
        if ($maj && $ecrire) { objet_enregistrer('annuaire', $id, $maj, 'fiche', $nom); $GLOBALS['annuaire_perime'] = true; }
        return [$id, false];
    }
    if (!$ecrire) return [0, true];
    $id = (int) objet_enregistrer('annuaire', null, ['categorie' => 'media', 'nom' => $nom, 'site' => adresse_valide($site) ? $site : '', 'pays_en' => $pays, 'langue' => $langue], 'fiche', $nom);
    $GLOBALS['annuaire_perime'] = true;
    return [$id, true];
}

/** Les albums dont parle un article : identifiants, retrouvés par leur titre (sans les astérisques d'italique, sans accents ni casse). */
function presse_albums(array $albums): array
{
    $trouves = [];
    $connus = [];
    foreach (bd_lignes('SELECT id, titre FROM disques') as $d) $connus[(int) $d['id']] = normaliser(preg_replace('/\*/', '', (string) $d['titre']));
    foreach ($albums as $a) {
        $t = normaliser(preg_replace('/\*/', '', presse_chaine($a['titre'] ?? '', 255)));
        if ($t === '') continue;
        $id = array_search($t, $connus, true);
        if ($id !== false) $trouves[] = (int) $id;
    }
    return array_values(array_unique($trouves));
}

/**
 * Les concerts dont parle un article : un concert de l'agenda a l'une des dates données (ou, pour un mois seul, une date de ce mois) ET
 * partage un indice avec l'article (ville, salle ou orchestre). Dans le doute, rien : un rattachement faux est pire qu'un rattachement absent.
 */
function presse_concerts(array $concerts): array
{
    $trouves = [];
    foreach ($concerts as $c) {
        $date = presse_chaine($c['date'] ?? '', 10);
        if (!preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $date)) continue;
        $indices = array_filter(array_map(fn($k) => normaliser(presse_chaine($c[$k] ?? '', 255)), ['ville', 'salle', 'orchestre']), 'strlen');
        if (!$indices) continue;
        $candidats = strlen($date) === 10
            ? bd_lignes('SELECT DISTINCT c.id, c.ville_en, c.salle_en, c.ensemble_en FROM concerts c JOIN representations r ON r.concert_id = c.id WHERE r.date = ?', [$date])
            : bd_lignes('SELECT DISTINCT c.id, c.ville_en, c.salle_en, c.ensemble_en FROM concerts c JOIN representations r ON r.concert_id = c.id WHERE r.date LIKE ?', [$date . '-%']);
        foreach ($candidats as $x) {
            $noms = array_filter(array_map('normaliser', [$x['ville_en'], $x['salle_en'], $x['ensemble_en']]), 'strlen');
            foreach ($indices as $i) foreach ($noms as $n) if ($i === $n || str_contains($n, $i) || str_contains($i, $n)) { $trouves[] = (int) $x['id']; continue 3; }
        }
    }
    return array_values(array_unique($trouves));
}

/** Citations de l'article, normalisées : [texte avec guillemets, langue, traduction en langue de rédaction, [langue => traduction proposée], principale]. */
function presse_citations(array $a, string $langue_article): array
{
    $l = [];
    foreach ((array) ($a['citations'] ?? []) as $c) {
        $texte = presse_chaine($c['texte'] ?? '', 5000);
        if ($texte === '') continue;
        $langue = preg_match('/^[a-z]{2,3}$/', mb_strtolower(presse_chaine($c['langue'] ?? ''))) ? mb_strtolower(presse_chaine($c['langue'])) : $langue_article;
        $tr = [];
        foreach ((array) ($c['traductions'] ?? []) as $lg => $t) if (is_string($t) && trim($t) !== '' && $lg !== $langue) $tr[(string) $lg] = presse_chaine($t, 5000);
        $ref = $tr[langue_reference()] ?? '';
        unset($tr[langue_reference()]);
        $l[] = ['texte' => presse_citation_guillemets($texte, $langue), 'langue' => $langue, 'traduction' => $ref, 'ia_tr' => $tr, 'principale' => !empty($c['principale'])];
    }
    return $l;
}

/**
 * Importe un fichier de revue de presse déjà décodé. Options :
 *   ecrire     faux (défaut) : à blanc, rien n'est écrit, le compte rendu dit ce qui le serait ;
 *   titres_en  [adresse de l'article => titre en langue de rédaction] : titres fournis quand le fichier n'en donne pas.
 * Rend ['articles' => [ligne…], 'erreurs' => [...], 'medias_crees' => n, 'logos_demandes' => n (recherches de logo déposées pour les nouveaux médias)]. Chaque ligne : titre, media, action (créé | fusionné | refusé),
 * id, albums, concerts, citations, notes.
 */
function presse_importer(array $d, array $o = []): array
{
    $ecrire = !empty($o['ecrire']);
    $rapport = ['articles' => [], 'erreurs' => [], 'medias_crees' => 0, 'logos_demandes' => 0];
    $medias_neufs = [];
    if (($d['format'] ?? '') !== PRESSE_IMPORT_FORMAT) { $rapport['erreurs'][] = 'Format inconnu : « ' . ($d['format'] ?? '?') . ' » au lieu de « ' . PRESSE_IMPORT_FORMAT . ' ».'; return $rapport; }
    $ref = langue_reference();
    $traduire = function (string $objet, int $id, string $champ, array $par_langue) {
        foreach ($par_langue as $lg => $t) if (isset(langues_toutes()[$lg]) && trim((string) $t) !== '') traduction_poser($objet, (string) $id, $champ, (string) $lg, (string) $t, 'ia');
    };

    foreach ((array) ($d['articles'] ?? []) as $a) {
        $lien = presse_chaine($a['lien'] ?? '', 500);
        $langue = preg_match('/^[a-z]{2,3}$/', mb_strtolower(presse_chaine($a['langue'] ?? ''))) ? mb_strtolower(presse_chaine($a['langue'])) : '';
        $titre_origine = presse_chaine($a['titre'] ?? '', 500);
        $titre_en = presse_chaine($a['titre_en'] ?? '', 500);
        if ($titre_en === '' && $langue === $ref) $titre_en = $titre_origine;
        $titre_en = presse_chaine($o['titres_en'][$lien] ?? '', 500) ?: $titre_en;          // un titre fourni à l'appel prime : c'est celui d'un article déjà en collection, ou une traduction relue
        $ligne = ['titre' => $titre_en ?: $titre_origine, 'media' => presse_chaine($a['media']['nom'] ?? ''), 'action' => '', 'id' => null, 'albums' => [], 'concerts' => [], 'citations' => 0, 'notes' => []];
        if ($titre_en === '') { $ligne['action'] = 'refusé'; $ligne['notes'][] = 'aucun titre en ' . $ref . ' : à fournir'; $rapport['articles'][] = $ligne; continue; }
        if ($ligne['media'] === '') { $ligne['action'] = 'refusé'; $ligne['notes'][] = 'média absent'; $rapport['articles'][] = $ligne; continue; }
        $date = presse_chaine($a['date'] ?? '', 10);
        if ($date !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])(-(0[1-9]|[12]\d|3[01]))?$/', $date)) { $ligne['notes'][] = 'date illisible (« ' . $date . ' ») : laissée vide'; $date = ''; }
        if ($lien !== '' && !adresse_valide($lien)) { $ligne['notes'][] = 'adresse incomplète : laissée vide'; $lien = ''; }
        $type = isset(TYPES_ARTICLE[$a['type'] ?? '']) ? $a['type'] : '';

        [$media_id, $media_cree] = presse_media((array) ($a['media'] ?? []), $langue, $ecrire);
        if ($media_cree) { $rapport['medias_crees']++; $ligne['notes'][] = 'nouveau média'; if ($media_id) $medias_neufs[] = (int) $media_id; }
        $albums = presse_albums((array) ($a['sujet']['albums'] ?? []));
        $concerts = presse_concerts((array) ($a['sujet']['concerts'] ?? []));
        $ligne['albums'] = $albums;
        $ligne['concerts'] = $concerts;
        foreach ((array) ($a['sujet']['concerts'] ?? []) as $c) {
            if (!presse_concerts([$c])) $ligne['notes'][] = 'concert hors agenda : ' . implode(', ', array_filter([presse_chaine($c['date'] ?? ''), presse_chaine($c['ville'] ?? ''), presse_chaine($c['orchestre'] ?? '')], 'strlen'));
        }
        foreach ((array) ($a['sujet']['albums'] ?? []) as $x) {
            if (!presse_albums([$x])) $ligne['notes'][] = 'album hors discographie : « ' . presse_chaine($x['titre'] ?? '') . ' »';
        }

        $chapeau_en = presse_chaine($a['chapeau'][$ref] ?? '', 3000);
        $resume_en = presse_chaine($a['resume'][$ref] ?? '', 5000);
        $auteur = presse_chaine($a['auteur'] ?? '', 190);
        $citations = presse_citations($a, $langue);
        $ligne['citations'] = count($citations);

        // l'article est-il déjà dans la collection ? (même adresse, ou même média et même titre)
        $existant = null;
        if ($media_id || $lien !== '') {
            foreach (article_doublons(['lien' => $lien, 'media_id' => $media_id ?: null, 'titre_en' => $titre_en, 'date_article' => $date]) as [$b, $raison]) {
                if (in_array($raison, ['même adresse', 'même média, même titre'], true)) { $existant = (int) $b['id']; break; }
            }
        }
        // le titre d'origine d'un article ni en langue de rédaction ni en français n'a pas de place dans les traductions du site : il se garde dans les informations
        $infos = '';
        if ($titre_origine !== '' && $titre_origine !== $titre_en && !in_array($langue, [$ref, 'fr'], true)) $infos = 'Original title (' . (PRESSE_LANGUES_NOM[$langue] ?? $langue) . '): ' . $titre_origine;

        if ($existant) {
            $ligne['action'] = 'fusionné';
            $ligne['id'] = $existant;
            if (!$ecrire) { $rapport['articles'][] = $ligne; continue; }
            $x = bd_ligne('SELECT * FROM articles WHERE id = ?', [$existant]);
            $maj = [];
            foreach (['auteur' => $auteur, 'date_article' => $date, 'lien' => $lien, 'langue' => $langue, 'type' => $type, 'chapeau_' . $ref => $chapeau_en, 'resume_' . $ref => $resume_en, 'infos_' . $ref => $infos] as $k => $v) {
                if ($v !== '' && trim((string) ($x[$k] ?? '')) === '') $maj[$k] = $v;
            }
            if (!$x['media_id'] && $media_id) $maj['media_id'] = $media_id;
            if ($maj) objet_enregistrer('articles', $existant, $maj, 'article', preg_replace('/\*/', '', $x['titre_en']) . ' (complété par l\'import de presse)');
            $id = $existant;
        } else {
            $ligne['action'] = 'créé';
            if (!$ecrire) { $rapport['articles'][] = $ligne; continue; }
            $d_art = ['cle' => article_cle((string) $ligne['media'], $titre_en), 'type' => $type, 'media_id' => $media_id ?: null, 'titre_' . $ref => $titre_en, 'chapeau_' . $ref => $chapeau_en, 'resume_' . $ref => $resume_en,
                'infos_' . $ref => $infos, 'auteur' => $auteur, 'date_article' => $date, 'langue' => $langue, 'lien' => $lien, 'publie' => 0, 'une' => 0, 'accueil' => 0, 'exemple' => 0, 'origine' => 'main',
                'ordre' => (int) bd_valeur('SELECT COALESCE(MIN(ordre), 0) - 1 FROM articles')];
            $id = (int) objet_enregistrer('articles', null, $d_art, 'article', $titre_en . ' (import de presse)');
        }
        $ligne['id'] = $id;

        // les traductions proposées : l'original d'un titre en français, le chapeau et le résumé dans les autres langues
        $propose = ['chapeau' => (array) ($a['chapeau'] ?? []), 'resume' => (array) ($a['resume'] ?? [])];
        if ($langue === 'fr' && $titre_origine !== '' && $titre_origine !== $titre_en) $propose['titre'] = ['fr' => $titre_origine];
        foreach ($propose as $champ => $par_langue) {
            unset($par_langue[$ref]);
            $traduire('articles', $id, $champ, $par_langue);
        }
        // les citations qui manquent (même texte, aux guillemets et à la ponctuation près), rangées « à vérifier »
        $presentes = array_map(fn($c) => texte_nu($c['texte']), bd_lignes('SELECT texte FROM articles_citations WHERE article_id = ?', [$id]));
        $a_une_principale = (bool) bd_valeur('SELECT COUNT(*) FROM articles_citations WHERE article_id = ? AND principale = 1', [$id]);
        $ordre = (int) bd_valeur('SELECT COALESCE(MAX(ordre), -1) + 1 FROM articles_citations WHERE article_id = ?', [$id]);
        foreach ($citations as $c) {
            if (in_array(texte_nu($c['texte']), $presentes, true)) continue;
            $principale = (!$a_une_principale && $c['principale']) ? 1 : 0;
            if ($principale) $a_une_principale = true;
            $cid = bd_inserer('articles_citations', ['article_id' => $id, 'texte' => $c['texte'], 'langue' => $c['langue'], 'traduction_' . $ref => $c['traduction'], 'principale' => $principale, 'verifiee' => 0, 'ordre' => $ordre++]);
            foreach ($c['ia_tr'] as $lg => $t) if (isset(langues_toutes()[$lg])) traduction_poser('articles_citations', (string) $cid, 'traduction', (string) $lg, $t, 'ia');
        }
        $principale = bd_ligne('SELECT texte FROM articles_citations WHERE article_id = ? ORDER BY principale DESC, ordre, id LIMIT 1', [$id]);
        bd_modifier('articles', ['verbatim' => $principale['texte'] ?? ''], ['id' => $id]);
        // les concerts et les albums retrouvés s'ajoutent à ceux que l'article avait déjà
        $a_c = array_map('intval', bd_colonne('SELECT concert_id FROM articles_concerts WHERE article_id = ?', [$id]));
        $a_d = array_map('intval', bd_colonne('SELECT disque_id FROM articles_disques WHERE article_id = ?', [$id]));
        article_relations_poser($id, array_merge($a_c, $concerts), array_merge($a_d, $albums));
        $rapport['articles'][] = $ligne;
    }
    if ($ecrire) $GLOBALS['donnees_modifiees'] = true;
    // les médias entrés dans l'annuaire avec cet import : leur logo est cherché en tâche de fond, et proposé sur leur fiche (inclus/logos.php)
    if ($ecrire && function_exists('logo_media_demander')) foreach (array_unique($medias_neufs) as $fiche) if (logo_media_demander($fiche)) $rapport['logos_demandes']++;
    return $rapport;
}
