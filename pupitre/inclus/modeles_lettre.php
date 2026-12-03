<?php
/**
 * Modèles de lettre : une mise en page HTML chargée par l'utilisateur, avec ses ZONES ACTIVES, où se range le contenu dynamique.
 *
 * Pupitre ne dessine pas la lettre : l'utilisateur apporte sa mise en page (celle de son outil d'envoi, ou la sienne), et y marque
 * où vont les concerts du mois, les dates à venir, l'édito… Pupitre remplit ces zones d'après ses données et ce qu'on y saisit ; la lettre
 * obtenue se relit à l'écran, se télécharge, et se colle dans l'outil d'envoi.
 *
 * Écriture d'un modèle (HTML ordinaire ; les marques passent partout, dans un tableau comme dans un paragraphe) :
 *
 *   {{objet}} {{mois}} {{annee}} {{artiste}} {{lien_site}}     des valeurs simples ;
 *   {{zone:edito}}                                             une zone : Pupitre y pose son rendu par défaut ;
 *   <!-- zone:concerts --> … {{item.titre}} … <!-- /zone -->   une zone dont VOUS écrivez le rendu d'un élément : il est répété pour chacun ;
 *   <!-- si:concerts --> … <!-- /si -->                        un passage qui n'existe que si la zone a du contenu (un titre de rubrique) ;
 *   <!-- si-vide:concerts --> … <!-- /si-vide -->              l'inverse (03/12/2026) : un passage qui n'existe que si la zone est vide (« pas de concert ce mois-ci ») ;
 *   <!-- si-item:billetterie --> … <!-- /si-item -->              dans un élément, un passage qui n'existe que si ce champ a une valeur.
 *
 * Zones connues (ZONES_CONNUES) : concerts, grandes_dates, a_venir, presse, publications (des listes), edito (un texte). Toute autre
 * zone est une zone libre : un texte que l'on saisit sur la lettre. Les accolades d'un autre outil (Mailjet : {{var:…}}, [[UNSUB_LINK_EN]])
 * ne sont pas touchées.
 */

defined('PUPITRE') or exit;

/** Zones que Pupitre sait remplir : nom => [nature, libellé, ce qu'elle contient]. */
const ZONES_CONNUES = [
    'concerts' => ['liste', 'Concerts du mois', 'Les concerts annoncés du mois de la lettre : ceux qui sont cochés sur la fiche de la lettre.'],
    'grandes_dates' => ['liste', 'Grandes dates', 'Les concerts « à la une » des douze mois à venir.'],
    'a_venir' => ['liste', 'Dates à venir', 'Les prochains concerts annoncés, après le mois de la lettre.'],
    'presse' => ['liste', 'Presse', 'Les derniers articles publiés de la revue de presse, avec leur extrait vérifié.'],
    'publications' => ['liste', 'Publications sur les réseaux', 'Les publications des réseaux parues le mois dernier, avec leur lien.'],
    'edito' => ['texte', 'Édito', 'Le texte de la lettre : celui du champ « Édito » de sa fiche.'],
];

/** Champs d'un élément de liste, tels qu'un modèle peut les écrire ({{item.titre}}) : liste => [champ => libellé]. */
const ZONES_CHAMPS = [
    'concerts' => ['date' => 'dates en clair (« 3 & 5 Dec »)', 'date_longue' => 'première date (« Thursday 3 December 2026 »)', 'heure' => 'heure', 'titre' => 'titre', 'orchestre' => 'orchestre ou ensemble',
        'salle' => 'salle', 'ville' => 'ville', 'pays' => 'pays', 'lieu' => 'salle, ville', 'programme' => 'œuvres', 'solistes' => 'solistes', 'lien' => 'page du concert sur le site', 'billetterie' => 'billetterie', 'description' => 'début de la description'],
    'presse' => ['media' => 'média', 'titre' => 'titre', 'date' => 'date', 'auteur' => 'auteur', 'extrait' => 'extrait vérifié', 'lien' => 'adresse de l\'article'],
    'publications' => ['reseau' => 'réseau', 'titre' => 'intitulé', 'texte' => 'début du texte', 'date' => 'date', 'lien' => 'adresse de la publication'],
];

/** Une mise en page de départ, que l'utilisateur remplace par la sienne : de quoi essayer les zones. */
function modele_lettre_de_depart(): array
{
    $style_date = 'font:600 12px Arial,Helvetica,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:#B84E0C';
    $style_titre = 'font:italic 22px/1.25 Georgia,\'Times New Roman\',serif;color:#12263f;padding-top:4px';
    $style_texte = 'font:14px/1.55 Arial,Helvetica,sans-serif;color:#4a5568';
    $rubrique = fn(string $t) => '<tr><td style="padding:34px 0 14px 0;font:600 13px Arial,Helvetica,sans-serif;letter-spacing:.16em;text-transform:uppercase;color:#12263f;border-bottom:2px solid #FF8B3D">' . $t . '</td></tr>';
    $concert = fn(string $nom) => "<!-- zone:$nom -->\n"
        . '<tr><td style="padding:18px 0;border-bottom:1px solid #e6e0d6"><div style="' . $style_date . '">{{item.date}}</div>'
        . '<div style="' . $style_titre . '"><a href="{{item.lien}}" style="color:#12263f;text-decoration:none">{{item.titre}}</a></div>'
        . '<div style="' . $style_texte . ';padding-top:4px">{{item.lieu}}</div><div style="' . $style_texte . '">{{item.programme}}</div>'
        . '<!-- si-item:billetterie --><div style="padding-top:8px"><a href="{{item.billetterie}}" style="font:600 13px Arial,Helvetica,sans-serif;color:#B84E0C">Tickets</a></div><!-- /si-item --></td></tr>'
        . "\n<!-- /zone -->\n";
    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{objet}}</title></head>'
        . '<body style="margin:0;padding:0;background:#f3efe8">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3efe8"><tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:100%;background:#ffffff">'
        . '<tr><td style="background:#0b1a30;padding:34px 36px"><div style="font:italic 300 30px/1.1 Georgia,\'Times New Roman\',serif;color:#ffffff">{{artiste}}</div>'
        . '<div style="font:600 12px Arial,Helvetica,sans-serif;letter-spacing:.18em;text-transform:uppercase;color:#FF8B3D;padding-top:10px">{{mois}}</div></td></tr>'
        . '<tr><td style="padding:30px 36px 36px 36px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0">'
        . '<tr><td style="font:16px/1.6 Georgia,\'Times New Roman\',serif;color:#12263f">{{zone:edito}}</td></tr>'
        . "<!-- si:concerts -->\n" . $rubrique('Concerts in {{mois}}') . "\n" . $concert('concerts') . "<!-- /si -->\n"
        . "<!-- si:grandes_dates -->\n" . $rubrique('Save the dates') . "\n" . $concert('grandes_dates') . "<!-- /si -->\n"
        . "<!-- si:a_venir -->\n" . $rubrique('Coming up') . "\n" . $concert('a_venir') . "<!-- /si -->\n"
        . "<!-- si:presse -->\n" . $rubrique('In the press')
        . "\n<!-- zone:presse -->\n" . '<tr><td style="padding:16px 0;border-bottom:1px solid #e6e0d6"><div style="' . $style_date . '">{{item.media}}</div>'
        . '<div style="' . $style_titre . '"><a href="{{item.lien}}" style="color:#12263f;text-decoration:none">{{item.extrait}}</a></div></td></tr>' . "\n<!-- /zone -->\n<!-- /si -->\n"
        . '</table></td></tr>'
        . '<tr><td style="background:#f3efe8;padding:22px 36px;font:12px/1.6 Arial,Helvetica,sans-serif;color:#6b7280">'
        . '<a href="{{lien_site}}" style="color:#B84E0C">{{lien_site}}</a><br>You receive this letter because you subscribed to {{artiste}}\'s news. <a href="[[UNSUB_LINK_EN]]" style="color:#6b7280">Unsubscribe</a></td></tr>'
        . '</table></td></tr></table></body></html>';
    return ['cle' => 'depart', 'nom' => 'Lettre de départ', 'nature' => 'mois', 'html' => $html, 'fichier' => ''];
}

function modele_lettre_lire(int $id): ?array
{
    return bd_table_existe('modeles_lettre') ? bd_ligne('SELECT * FROM modeles_lettre WHERE id = ?', [$id]) : null;
}

/** Les modèles de lettre, dans leur ordre. Par défaut ceux qui sont en service. */
function modeles_lettre_lister(bool $actifs = true): array
{
    if (!bd_table_existe('modeles_lettre')) return [];
    return bd_lignes('SELECT * FROM modeles_lettre' . ($actifs ? ' WHERE actif = 1' : '') . ' ORDER BY ordre, id');
}

/** Le modèle d'une nature (« mois », « trimestre »), à défaut un modèle « mois », à défaut le premier. null s'il n'y en a aucun. */
function modele_lettre_pour(string $nature): ?array
{
    $tous = modeles_lettre_lister();
    foreach ([$nature, 'mois', null] as $n) foreach ($tous as $m) if ($n === null || $m['nature'] === $n) return $m;
    return null;
}

/** Un HTML débarrassé de ce qu'une lettre n'a pas à porter : scripts, cadres, objets, gestionnaires d'événements, adresses « javascript: ». */
function lettre_nettoyer(string $html): string
{
    $html = preg_replace('#<(script|iframe|object|embed|applet)\b[^>]*>.*?</\1\s*>#is', '', $html);
    $html = preg_replace('#<(script|iframe|object|embed|applet)\b[^>]*/?>#is', '', $html);
    $html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
    $html = preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i', '$1=$2#$2', $html);
    return $html;
}

/**
 * Lit un modèle : ses zones, ses valeurs simples, et ce qui mérite attention. Rend ['zones' => [nom => ['forme' => bloc|simple|si, 'nature' => liste|texte|libre,
 * 'libelle' => …]], 'variables' => [noms], 'avertissements' => [textes], 'infos' => [textes]].
 */
function lettre_analyser(string $html): array
{
    $zones = [];
    $note = function (string $nom, string $forme) use (&$zones) {
        $c = ZONES_CONNUES[$nom] ?? null;
        $zones[$nom] ??= ['formes' => [], 'nature' => $c ? $c[0] : 'libre', 'libelle' => $c ? $c[1] : 'Zone libre « ' . $nom . ' »'];
        $zones[$nom]['formes'][$forme] = true;
    };
    if (preg_match_all('/<!--\s*zone:([a-z_0-9]+)\s*-->/', $html, $m)) foreach ($m[1] as $nom) $note($nom, 'bloc');
    if (preg_match_all('/\{\{\s*zone:([a-z_0-9]+)\s*\}\}/', $html, $m)) foreach ($m[1] as $nom) $note($nom, 'simple');
    if (preg_match_all('/<!--\s*si(?:-vide)?:([a-z_0-9]+)\s*-->/', $html, $m)) foreach ($m[1] as $nom) $note($nom, 'si');
    $variables = [];
    if (preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', $html, $m)) $variables = array_values(array_unique(array_diff($m[1], ['item', 'zone'])));
    $avert = [];
    $infos = [];
    $nets = array_diff(array_keys($zones), array_keys(ZONES_CONNUES));
    foreach ($nets as $nom) $infos[] = 'La zone « ' . $nom . ' » n\'est pas une zone que Pupitre remplit : c\'est une zone libre, un texte que vous saisirez sur la lettre.';
    if (!$zones) $avert[] = 'Aucune zone active n\'est marquée : la lettre sortirait telle quelle. Marquez-en au moins une, par exemple {{zone:edito}} ou un bloc <!-- zone:concerts --> … <!-- /zone -->.';
    if (preg_match_all('/<img\b[^>]*\ssrc\s*=\s*["\']?(?!https?:|\{\{|cid:)([^"\'\s>]+)/i', $html, $m)) $avert[] = 'Des images n\'ont pas d\'adresse complète (' . implode(', ', array_slice(array_unique($m[1]), 0, 3)) . '…) : dans une lettre, une image doit être à une adresse https:// publique, sinon elle n\'apparaîtra pas chez le destinataire.';
    if (!preg_match('/unsub|desinscri|désinscri|\{\{\s*var:|\[\[UNSUB/i', $html)) $avert[] = 'Aucun lien de désinscription n\'est dans cette mise en page : votre outil d\'envoi doit l\'ajouter (Mailjet : [[UNSUB_LINK_EN]]).';
    if (preg_match('/\{%|\{\{\s*var:|\[\[[A-Z_]+\]\]/', $html)) $infos[] = 'Des marques de votre outil d\'envoi (Mailjet…) sont présentes : Pupitre les laisse telles quelles.';
    if (preg_match('/<script\b|<iframe\b|\son[a-z]+\s*=/i', $html)) $infos[] = 'Les scripts, cadres et gestionnaires d\'événements sont retirés à l\'enregistrement : une lettre n\'en porte pas.';
    foreach ($zones as $nom => &$z) { $z['formes'] = array_keys($z['formes']); }
    unset($z);
    return ['zones' => $zones, 'variables' => $variables, 'avertissements' => $avert, 'infos' => $infos];
}

/** Un texte saisi, en HTML de lettre : paragraphes, retours à la ligne, **gras**, *italique*, [lien](https://…). Tout le reste est échappé. */
function lettre_markup(string $texte): string
{
    $texte = trim(str_replace("\r\n", "\n", $texte));
    if ($texte === '') return '';
    $paras = [];
    foreach (preg_split("/\n{2,}/", $texte) as $p) {
        $h = htmlspecialchars($p, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $h = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/', fn($m) => '<a href="' . $m[2] . '" style="color:#B84E0C">' . $m[1] . '</a>', $h);
        $h = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $h);
        $h = preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/s', '<em>$1</em>', $h);
        $paras[] = '<p style="margin:0 0 1em 0">' . nl2br($h, false) . '</p>';
    }
    return implode('', $paras);
}

/** Un élément de liste, tel qu'un modèle le lit : toutes les valeurs sont du texte. */
function lettre_element_concert(array $c, ?string $mois = null): array
{
    $dates = $c['dates'];
    if ($mois !== null && ($du_mois = array_values(array_filter($dates, fn($d) => substr($d['date'], 0, 7) === $mois)))) $dates = $du_mois;
    else {
        $a_venir = array_values(array_filter($dates, fn($d) => $d['date'] >= aujourdhui()));
        if ($a_venir) $dates = $a_venir;
    }
    $d = $dates[0];
    $jours = array_column($dates, 'date');
    $texte_dates = dates_en_clair($jours);
    if (count(array_unique(array_map(fn($x) => substr($x, 0, 4), $jours))) === 1 && substr($jours[0], 0, 4) !== date('Y')) $texte_dates .= ' ' . substr($jours[0], 0, 4);
    return [
        'id' => (int) $c['id'], 'date' => $texte_dates, 'date_longue' => date('l j F Y', strtotime($d['date'])), 'heure' => $d['heure'] ? heure_en($d['heure']) : '',
        'titre' => (string) $c['titre'], 'orchestre' => (string) $c['orchestre'] !== (string) $c['titre'] ? (string) $c['orchestre'] : '',
        'salle' => (string) $d['salle'], 'ville' => (string) $d['ville'], 'pays' => (string) $d['pays'], 'lieu' => implode(', ', array_filter([$d['salle'], $d['ville']], 'strlen')),
        'programme' => implode(' · ', array_slice($c['programme'], 0, 3)), 'solistes' => implode(', ', array_slice($c['avec'], 0, 3)),
        'lien' => (string) $c['page'], 'billetterie' => (string) ($d['billetterie'] ?: $c['organisateur']), 'description' => couper((string) $c['description'], 220),
    ];
}

/** « 20:30 » en « 8:30 pm » (la lettre est en anglais). */
function heure_en(string $h): string
{
    $t = strtotime('2000-01-01 ' . $h);
    if (!$t) return $h;
    return date('i', $t) === '00' ? date('g a', $t) : date('g:i a', $t);
}

/** Le mois qu'une lettre présente (AAAA-MM) : celui que sa règle a préparé, sinon celui de sa date prévue. */
function lettre_mois(array $a): string
{
    if (preg_match('/^lettre-(?:mois|trimestre):(\d{4}-\d{2})$/', (string) ($a['regle'] ?? ''), $m)) return $m[1];
    return substr((string) ($a['prevue_le'] ?: aujourdhui()), 0, 7);
}

/**
 * Le contenu dynamique d'une lettre : ['variables' => [nom => texte], 'zones' => [nom => ['nature' => 'liste', 'items' => [...]] ou ['nature' => 'texte', 'html' => '…']]].
 * Les éléments que la fiche de la lettre a écartés (zones : exclus) n'y sont pas ; ils sont rendus dans 'tous' pour que l'écran les propose.
 */
function lettre_donnees(array $a, ?array $zones_noms = null): array
{
    $zones = json_decode((string) ($a['zones'] ?? ''), true);
    $zones = is_array($zones) ? $zones : [];
    $exclus = is_array($zones['exclus'] ?? null) ? $zones['exclus'] : [];
    $libres = is_array($zones['libres'] ?? null) ? $zones['libres'] : [];
    $mois = lettre_mois($a);
    $debut = $mois . '-01';
    $fin_mois = date('Y-m-t', strtotime($debut));
    $x = ['variables' => [], 'zones' => []];
    $x['variables'] = [
        'objet' => trim((string) $a['titre']) ?: 'Letter', 'mois' => date('F Y', strtotime($debut)), 'annee' => substr($mois, 0, 4), 'artiste' => (string) reglage('artiste_nom'),
        'lien_site' => rtrim(site_adresse(), '/') ?: '', 'date_envoi' => $a['prevue_le'] ? date('j F Y', strtotime(substr($a['prevue_le'], 0, 10))) : '',
    ];
    $reste = fn(string $nom, array $items) => ['nature' => 'liste', 'tous' => $items, 'items' => array_values(array_filter($items, fn($i) => !in_array((string) $i['id'], array_map('strval', (array) ($exclus[$nom] ?? [])), true)))];
    // les concerts du mois : ceux de la fiche de la lettre qui ont une date dans le mois (tous, si elle n'a pas été préparée pour un mois)
    $lies = communication_concerts($a['concerts'] ?? [], preg_match('/^lettre-/', (string) ($a['regle'] ?? '')) ? $mois : null);
    $items = [];
    foreach ($lies as $c) {
        if ($c['du_mois'] || !preg_match('/^lettre-/', (string) ($a['regle'] ?? ''))) $items[] = lettre_element_concert($c, $mois);
    }
    $x['zones']['concerts'] = $reste('concerts', $items);
    // les grandes dates : les concerts « à la une » des douze mois à venir
    $ids = concerts_annonces($debut, date('Y-m-d', strtotime($debut . ' +12 months')), true);
    $x['zones']['grandes_dates'] = $reste('grandes_dates', array_map(fn($c) => lettre_element_concert($c), communication_concerts($ids)));
    // les dates à venir : les prochains concerts annoncés, après le mois de la lettre, sans ceux que « grandes dates » montre déjà
    $deja = array_column($x['zones']['grandes_dates']['items'], 'id');
    $ids = array_slice(array_values(array_diff(concerts_annonces(ajouter_jours($fin_mois, 1), date('Y-m-d', strtotime($fin_mois . ' +12 months')), false), $deja)), 0, 6);
    $x['zones']['a_venir'] = $reste('a_venir', array_map(fn($c) => lettre_element_concert($c), communication_concerts($ids)));
    // la presse : les derniers articles publiés
    $presse = [];
    foreach (bd_lignes('SELECT p.*, m.nom AS media FROM articles p LEFT JOIN annuaire m ON m.id = p.media_id WHERE p.publie = 1 ORDER BY p.date_article DESC, p.id DESC LIMIT 3') as $p) {
        $c = bd_ligne('SELECT texte FROM articles_citations WHERE article_id = ? AND verifiee = 1 ORDER BY principale DESC, ordre LIMIT 1', [$p['id']]);
        $presse[] = ['id' => (int) $p['id'], 'media' => (string) $p['media'], 'titre' => preg_replace('/\*/', '', (string) $p['titre_en']), 'date' => $p['date_article'], 'auteur' => (string) $p['auteur'],
            'extrait' => $c ? trim((string) $c['texte']) : preg_replace('/\*/', '', (string) $p['titre_en']), 'lien' => (string) ($p['lien'] ?: rtrim(site_adresse(), '/') . '/presse.html')];
    }
    $x['zones']['presse'] = $reste('presse', $presse);
    // les publications des réseaux du mois dernier
    $pubs = [];
    foreach (bd_lignes("SELECT * FROM communications WHERE statut = 'publiee' AND lien <> '' AND canal <> 'lettre' AND publiee_le >= ? ORDER BY publiee_le DESC LIMIT 6", [date('Y-m-d', strtotime($debut . ' -35 days'))]) as $k) {
        $pubs[] = ['id' => (int) $k['id'], 'reseau' => CANAUX[$k['canal']][0] ?? $k['canal'], 'titre' => communication_libelle($k), 'texte' => couper(trim(preg_replace('/\s+/u', ' ', (string) $k['texte'])), 140), 'date' => date('j M', strtotime($k['publiee_le'])), 'lien' => (string) $k['lien']];
    }
    $x['zones']['publications'] = $reste('publications', $pubs);
    // l'édito : le texte de la lettre ; les zones libres : ce qu'on y a saisi
    $x['zones']['edito'] = ['nature' => 'texte', 'html' => lettre_markup((string) $a['texte'])];
    foreach (array_diff(array_keys($zones_noms ?? []), array_keys(ZONES_CONNUES)) as $nom) $x['zones'][$nom] = ['nature' => 'texte', 'html' => lettre_markup((string) ($libres[$nom] ?? ''))];
    return $x;
}

/** Une zone a-t-elle du contenu ? */
function lettre_zone_remplie(array $donnees, string $nom): bool
{
    $z = $donnees['zones'][$nom] ?? null;
    if (!$z) return false;
    return $z['nature'] === 'liste' ? (bool) $z['items'] : trim(strip_tags((string) $z['html'])) !== '';
}

/** Le rendu par défaut d'une liste, quand le modèle ne dit pas comment écrire un élément : un tableau sobre, en styles intégrés. */
function lettre_liste_defaut(string $nom, array $items): string
{
    $h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">';
    foreach ($items as $i) {
        $titre = htmlspecialchars((string) ($i['titre'] ?? ''), ENT_QUOTES, 'UTF-8');
        $lien = (string) ($i['lien'] ?? '');
        $haut = htmlspecialchars((string) ($i['date'] ?? $i['media'] ?? $i['reseau'] ?? ''), ENT_QUOTES, 'UTF-8');
        $bas = htmlspecialchars((string) ($i['lieu'] ?? $i['texte'] ?? $i['extrait'] ?? ''), ENT_QUOTES, 'UTF-8');
        $h .= '<tr><td style="padding:0 0 16px 0"><div style="font:600 12px Arial,Helvetica,sans-serif;letter-spacing:.14em;text-transform:uppercase;opacity:.75">' . $haut . '</div>'
            . '<div style="font:italic 20px/1.3 Georgia,serif">' . ($lien !== '' ? '<a href="' . htmlspecialchars($lien, ENT_QUOTES, 'UTF-8') . '" style="color:inherit;text-decoration:none">' . $titre . '</a>' : $titre) . '</div>'
            . ($bas !== '' ? '<div style="font:14px/1.5 Arial,Helvetica,sans-serif;opacity:.8">' . $bas . '</div>' : '') . '</td></tr>';
    }
    return $h . '</table>';
}

/**
 * Un élément dans le rendu qu'un modèle en a écrit : {{item.champ}} (ou {{champ}}) remplacés ; <!-- si-item:champ --> … <!-- /si-item --> n'existe que
 * si le champ a une valeur (un bouton « Tickets » sans billetterie) ; un lien sans adresse ne garde que son texte.
 */
function lettre_element_remplir(string $gabarit, array $item): string
{
    $s = preg_replace_callback('/<!--\s*si-item:([a-z_]+)\s*-->(.*?)<!--\s*\/si-item\s*-->/s', fn($m) => trim((string) ($item[$m[1]] ?? '')) !== '' ? $m[2] : '', $gabarit);
    $s = preg_replace_callback('/\{\{\s*(?:item\.)?([a-z_]+)\s*\}\}/', fn($m) => array_key_exists($m[1], $item) ? htmlspecialchars((string) $item[$m[1]], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $m[0], $s);
    return preg_replace('#<a\b[^>]*\shref\s*=\s*(["\'])\s*\1[^>]*>(.*?)</a>#is', '$2', $s);
}

/** Rend une lettre : le modèle, ses zones remplies, ses valeurs posées. $a : l'action de la lettre (communication_lire) ; $donnees : celles de lettre_donnees(), calculées une fois. */
function lettre_rendre(array $modele, array $a, ?array $donnees = null): string
{
    $html = (string) $modele['html'];
    $donnees ??= lettre_donnees($a, lettre_analyser($html)['zones']);
    // 1. les passages conditionnels
    $html = preg_replace_callback('/<!--\s*si:([a-z_0-9]+)\s*-->(.*?)<!--\s*\/si\s*-->/s', fn($m) => lettre_zone_remplie($donnees, $m[1]) ? $m[2] : '', $html);
    $html = preg_replace_callback('/<!--\s*si-vide:([a-z_0-9]+)\s*-->(.*?)<!--\s*\/si-vide\s*-->/s', fn($m) => lettre_zone_remplie($donnees, $m[1]) ? '' : $m[2], $html);
    // 2. les zones dont le modèle écrit un élément
    $html = preg_replace_callback('/<!--\s*zone:([a-z_0-9]+)\s*-->(.*?)<!--\s*\/zone\s*-->/s', function ($m) use ($donnees) {
        $z = $donnees['zones'][$m[1]] ?? null;
        if (!$z) return '';
        if ($z['nature'] === 'texte') return (string) $z['html'];
        return implode('', array_map(fn($i) => lettre_element_remplir($m[2], $i), $z['items']));
    }, $html);
    // 3. les zones posées d'un mot : le rendu par défaut
    $html = preg_replace_callback('/\{\{\s*zone:([a-z_0-9]+)\s*\}\}/', function ($m) use ($donnees) {
        $z = $donnees['zones'][$m[1]] ?? null;
        if (!$z) return '';
        return $z['nature'] === 'texte' ? (string) $z['html'] : ($z['items'] ? lettre_liste_defaut($m[1], $z['items']) : '');
    }, $html);
    // 4. les valeurs simples ; ce que Pupitre ne connaît pas (les marques d'un autre outil) reste tel quel
    $html = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) use ($donnees) {
        if (isset($donnees['variables'][$m[1]])) return htmlspecialchars((string) $donnees['variables'][$m[1]], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        if (($donnees['zones'][$m[1]]['nature'] ?? '') === 'texte') return (string) $donnees['zones'][$m[1]]['html'];
        return $m[0];
    }, $html);
    return $html;
}

/** Les éléments d'une liste d'une lettre, pour l'écran : [nom de zone => ['libelle', 'tous' => éléments, 'exclus' => identifiants]]. */
function lettre_listes(array $a, array $zones): array
{
    $d = lettre_donnees($a, $zones);
    $z = json_decode((string) ($a['zones'] ?? ''), true);
    $exclus = is_array($z['exclus'] ?? null) ? $z['exclus'] : [];
    $l = [];
    foreach ($zones as $nom => $info) {
        if (($info['nature'] ?? '') !== 'liste' || !isset($d['zones'][$nom])) continue;
        $l[$nom] = ['libelle' => $info['libelle'], 'tous' => $d['zones'][$nom]['tous'], 'exclus' => array_map('strval', (array) ($exclus[$nom] ?? []))];
    }
    return $l;
}
