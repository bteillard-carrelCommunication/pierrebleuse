<?php
/**
 * L'IA qui travaille sur des fichiers, dans son propre bac à sable (version 1.8, 12/12/2026).
 *
 * Deux briques de l'API d'Anthropic, toutes deux hors bêta (aucun en-tête « anthropic-beta » n'est requis pour elles) :
 *
 *   - l'API des fichiers (/v1/files) : déposer un fichier, le relire, le supprimer ;
 *   - l'outil « exécution de code » (code_execution) : le modèle écrit et lance lui-même des commandes dans un conteneur
 *     isolé, chez Anthropic (Python 3.11, Pillow, numpy ; PAS d'accès à Internet, aucun paquet à installer). Un fichier
 *     déposé puis cité dans le message par un bloc « container_upload » s'y trouve à son arrivée ; un fichier que le code
 *     écrit dans le dossier $OUTPUT_DIR de sa commande est rendu avec la réponse, par son identifiant, et se télécharge.
 *
 * Pupitre s'en sert pour faire PRODUIRE un fichier par l'IA (le logo d'un média, inclus/logos.php) au lieu de le
 * fabriquer lui-même. Le conteneur n'ayant pas d'accès à Internet, c'est Pupitre qui télécharge les images sources et
 * les dépose ; l'IA les traite ; Pupitre récupère le résultat, le contrôle, puis efface de l'API tout ce qu'il y a mis.
 *
 * Un fichier déposé ne se retélécharge pas (« downloadable » faux) ; seul un fichier produit par l'IA se télécharge.
 * Les fichiers restent chez Anthropic jusqu'à leur suppression : ia_fichier_supprimer() est appelé dans tous les cas.
 * Coût : les jetons de l'appel, plus le temps de conteneur (5 minutes au moins par appel, 1 550 heures offertes par
 * mois et par organisation, 0,05 $ l'heure ensuite). Chaque appel est noté dans appels_ia, comme les autres.
 */

defined('PUPITRE') or exit;

const IA_OUTIL_CODE = 'code_execution_20260521';

/** L'adresse de l'API des fichiers, déduite de celle des messages (la fausse API des essais suit la même règle). */
function ia_fichiers_adresse(string $suite = ''): string
{
    return preg_replace('#/messages/?$#', '/files', ia_adresse()) . $suite;
}

/** Une requête à l'API des fichiers. Rend [code HTTP, corps brut, erreur cURL]. */
function ia_fichiers_requete(string $methode, string $suite, ?string $corps = null, array $entetes = [], int $delai = 120): array
{
    $ch = curl_init(ia_fichiers_adresse($suite));
    $o = [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => $delai,
        CURLOPT_HTTPHEADER => array_merge(['anthropic-version: ' . IA_VERSION, 'x-api-key: ' . env('ANTHROPIC_API_KEY')], $entetes)];
    if ($corps !== null) $o[CURLOPT_POSTFIELDS] = $corps;
    curl_setopt_array($ch, $o);
    $brut = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl = curl_errno($ch);
    curl_close($ch);
    return [$http, is_string($brut) ? $brut : '', $curl];
}

/** Dépose un fichier dans l'API (il y reste une heure au plus si rien ne le supprime avant). Rend [identifiant, erreur]. */
function ia_fichier_deposer(string $octets, string $nom, string $mime): array
{
    if (!ia_configuree()) return ['', 'La clé de l\'API n\'est pas renseignée.'];
    $nom = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename($nom)) ?: 'fichier';
    $borne = '----pupitre' . bin2hex(random_bytes(12));
    $corps = '--' . $borne . "\r\nContent-Disposition: form-data; name=\"expires_in_seconds\"\r\n\r\n3600\r\n"
        . '--' . $borne . "\r\nContent-Disposition: form-data; name=\"file\"; filename=\"" . $nom . "\"\r\nContent-Type: " . $mime . "\r\n\r\n" . $octets . "\r\n"
        . '--' . $borne . "--\r\n";
    [$http, $brut, $curl] = ia_fichiers_requete('POST', '', $corps, ['content-type: multipart/form-data; boundary=' . $borne]);
    $d = json_decode($brut, true);
    $id = (string) ($d['id'] ?? '');
    if ($curl !== 0 || $http < 200 || $http >= 300 || !preg_match('/^file_[A-Za-z0-9_-]+$/', $id)) {
        return ['', 'dépôt refusé par l\'API (HTTP ' . $http . ($curl ? ', cURL ' . $curl : '') . ') ' . mb_substr((string) ($d['error']['message'] ?? ''), 0, 160)];
    }
    return [$id, ''];
}

/** Ce que l'API sait d'un fichier : ['filename', 'mime_type', 'size_bytes', 'downloadable', …], ou null. */
function ia_fichier_infos(string $id): ?array
{
    if (!preg_match('/^file_[A-Za-z0-9_-]+$/', $id)) return null;
    [$http, $brut] = ia_fichiers_requete('GET', '/' . $id, null, [], 30);
    $d = $http === 200 ? json_decode($brut, true) : null;
    return is_array($d) ? $d : null;
}

/** Télécharge un fichier produit par l'IA ($max octets au plus). Rend [octets, erreur]. */
function ia_fichier_telecharger(string $id, int $max = 8388608): array
{
    if (!preg_match('/^file_[A-Za-z0-9_-]+$/', $id)) return ['', 'identifiant de fichier invalide'];
    [$http, $brut, $curl] = ia_fichiers_requete('GET', '/' . $id . '/content', null, [], 120);
    if ($curl !== 0 || $http !== 200) return ['', 'fichier non rendu par l\'API (HTTP ' . $http . ')'];
    if ($brut === '' || strlen($brut) > $max) return ['', 'fichier vide ou trop lourd'];
    return [$brut, ''];
}

/** Supprime un fichier de l'API. Sans effet (et sans erreur) si l'identifiant n'existe plus. */
function ia_fichier_supprimer(string $id): void
{
    if (!ia_configuree() || !preg_match('/^file_[A-Za-z0-9_-]+$/', $id)) return;
    ia_fichiers_requete('DELETE', '/' . $id, null, [], 30);
}

/** Les identifiants de fichiers cités dans les résultats d'outil d'une réponse (les fichiers que le code a produits), dans l'ordre. */
function ia_fichiers_produits(array $blocs): array
{
    $ids = [];
    $fouiller = function ($n) use (&$fouiller, &$ids) {
        if (!is_array($n)) return;
        foreach ($n as $cle => $v) {
            if ($cle === 'file_id' && is_string($v) && preg_match('/^file_[A-Za-z0-9_-]+$/', $v)) $ids[$v] = true;
            elseif (is_array($v)) $fouiller($v);
        }
    };
    foreach ($blocs as $bloc) {
        if (is_array($bloc) && str_ends_with((string) ($bloc['type'] ?? ''), '_tool_result')) $fouiller($bloc['content'] ?? null);
    }
    return array_keys($ids);
}

/**
 * Donne au modèle un travail à faire dans son bac à sable. $contenu : les blocs du message (texte, images, et un bloc
 * ['type' => 'container_upload', 'file_id' => …] par fichier déposé). Options : effort (medium par défaut).
 * $suite, pour reprendre la même conversation dans le même conteneur (une correction demandée) : ['messages' => ceux
 * rendus par l'appel précédent, 'conteneur' => son identifiant] ; $contenu est alors le nouveau message.
 *
 * Rend ['ok', 'texte' (ce que le modèle écrit à la fin), 'fichiers' (identifiants des fichiers produits pendant CET
 * appel, dans l'ordre), 'conteneur', 'messages' (pour une suite), 'erreur'].
 */
function ia_executer(string $objet, string $systeme, array $contenu, array $o = [], ?int $tache_id = null, ?array $suite = null): array
{
    $modele = ia_modele();
    $r = ['ok' => false, 'texte' => '', 'fichiers' => [], 'conteneur' => (string) ($suite['conteneur'] ?? ''), 'messages' => [], 'erreur' => ''];
    $debut = microtime(true);
    $jetons = [0, 0];
    $noter = function (string $issue, string $technique = '') use ($objet, &$modele, $tache_id, $debut, &$jetons) {
        bd_inserer('appels_ia', ['objet' => mb_substr($objet, 0, 80), 'modele' => mb_substr($modele, 0, 80), 'jetons_entree' => $jetons[0], 'jetons_sortie' => $jetons[1],
            'duree_ms' => (int) round((microtime(true) - $debut) * 1000), 'resultat' => $issue, 'erreur' => mb_substr($technique, 0, 255), 'tache_id' => $tache_id]);
    };
    if (!ia_configuree()) {
        $r['erreur'] = 'La clé de l\'API n\'est pas renseignée : ajoutez ANTHROPIC_API_KEY dans pupitre/.env.';
        $noter('erreur', 'clé absente');
        return $r;
    }
    $messages = array_merge((array) ($suite['messages'] ?? []), [['role' => 'user', 'content' => $contenu]]);
    $entetes = ['content-type: application/json', 'anthropic-version: ' . IA_VERSION, 'x-api-key: ' . env('ANTHROPIC_API_KEY')];
    $repli = in_array($modele, IA_MODELES_AVEC_REPLI, true);
    if ($repli) $entetes[] = 'anthropic-beta: server-side-fallback-2026-07-01';
    $texte_final = '';

    for ($tour = 1; $tour <= 5; $tour++) {
        $corps = ['model' => $modele, 'max_tokens' => 16000, 'system' => $systeme, 'messages' => $messages, 'tools' => [['type' => IA_OUTIL_CODE, 'name' => 'code_execution']]];
        if (!str_contains($modele, '4-5')) $corps['output_config'] = ['effort' => $o['effort'] ?? 'medium'];
        if ($repli) $corps['fallbacks'] = 'default';
        if ($r['conteneur'] !== '') $corps['container'] = $r['conteneur'];
        $http = 0; $curl = 0; $d = null;
        for ($essai = 1; $essai <= 3; $essai++) {
            $ch = curl_init(ia_adresse());
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $entetes, CURLOPT_CONNECTTIMEOUT => 20, CURLOPT_TIMEOUT => 600,
                CURLOPT_POSTFIELDS => json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            $brut = curl_exec($ch);
            $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curl = curl_errno($ch);
            curl_close($ch);
            $d = is_string($brut) ? json_decode($brut, true) : null;
            // une surcharge passagère de l'API se retente ; un délai dépassé (cURL 28) non : le travail a peut-être été fait et payé
            if (!in_array($http, [429, 500, 502, 503, 504, 529], true) || $essai === 3) break;
            sleep($essai * 4);
        }
        if ($curl !== 0 || $http !== 200 || !is_array($d)) {
            $type = (string) ($d['error']['type'] ?? '');
            $detail = mb_substr((string) ($d['error']['message'] ?? ''), 0, 180);
            $r['erreur'] = match (true) {
                $http === 401 => 'La clé de l\'API est refusée : vérifiez ANTHROPIC_API_KEY dans pupitre/.env.',
                $http === 400 && stripos($detail, 'code_execution') !== false => 'L\'exécution de code n\'est pas autorisée pour ce compte ou ce modèle de l\'API : un administrateur doit l\'activer dans la console d\'Anthropic.',
                $http === 400 => 'L\'API a refusé la requête. Le détail technique est dans le journal des appels.',
                $http === 429 => 'Trop de demandes en cours sur ce compte. Réessayez dans quelques minutes.',
                $curl !== 0 => 'L\'API n\'a pas répondu à temps (réseau, ou travail trop long). Réessayez.',
                default => 'Le service de l\'API est momentanément indisponible. Réessayez dans quelques minutes.',
            };
            $noter('erreur', 'HTTP ' . $http . ($type !== '' ? ' ' . $type : '') . ($curl !== 0 ? ' cURL ' . $curl : '') . ($http === 400 ? ' · ' . $detail : ''));
            return $r;
        }
        $modele = (string) ($d['model'] ?? $modele);
        $jetons[0] += (int) ($d['usage']['input_tokens'] ?? 0);
        $jetons[1] += (int) ($d['usage']['output_tokens'] ?? 0);
        if (!empty($d['container']['id'])) $r['conteneur'] = (string) $d['container']['id'];
        $blocs = is_array($d['content'] ?? null) ? $d['content'] : [];
        foreach (ia_fichiers_produits($blocs) as $id) if (!in_array($id, $r['fichiers'], true)) $r['fichiers'][] = $id;
        // le texte utile est celui qui suit le dernier résultat d'outil : ce que le modèle conclut, pas ce qu'il annonce en chemin
        $texte = '';
        foreach ($blocs as $bloc) {
            $type = (string) ($bloc['type'] ?? '');
            if ($type === 'fallback') $texte = '';
            elseif (str_ends_with($type, '_tool_result') || $type === 'server_tool_use') $texte = '';
            elseif ($type === 'text') $texte .= (string) ($bloc['text'] ?? '');
        }
        if (trim($texte) !== '') $texte_final = $texte;
        $messages[] = ['role' => 'assistant', 'content' => $blocs];
        $arret = (string) ($d['stop_reason'] ?? '');
        if ($arret === 'pause_turn') continue;                  // le tour n'est pas fini : il reprend tel quel, dans le même conteneur
        $r['messages'] = $messages;
        $r['texte'] = $texte_final;
        if ($arret === 'refusal') { $r['erreur'] = 'Le modèle a refusé de traiter cette demande.'; $noter('refus'); return $r; }
        if ($arret === 'max_tokens') { $r['erreur'] = 'La réponse du modèle est incomplète.'; $noter('tronque'); return $r; }
        $r['ok'] = true;
        $noter('ok');
        return $r;
    }
    $r['messages'] = $messages;
    $r['erreur'] = 'Le travail du modèle ne s\'est pas terminé dans le temps imparti.';
    $noter('erreur', 'pause_turn répétée');
    return $r;
}
