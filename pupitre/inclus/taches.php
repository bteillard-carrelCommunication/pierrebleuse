<?php
/**
 * Tâches de fond : une table, exécutée par cron/taches.php.
 *
 * Une page dépose une tâche (tache_creer) et suit son avancement (ajax/tache.php). Le cron les
 * exécute une à une. Sur le poste local, le bouton « Lancer maintenant » démarre le même script
 * en arrière-plan : une requête web ne porte jamais un travail long.
 */

defined('PUPITRE') or exit;

/** Types de tâches : type => fonction qui l'exécute (elle reçoit la tâche, sa charge décodée). */
const TACHES = [
    'import_lecture' => 'import_tache',
    'analyse_son' => 'analyse_tache',
    'traduction' => 'traduction_tache',
    'article_lecture' => 'article_tache',
    'metricool_releve' => 'metricool_tache',
    'annuaire_completer' => 'annuaire_completer_tache',
    'veille' => 'veille_tache',
    'veille_sources' => 'veille_sources_tache',
    'courrier' => 'courrier_tache',
    'publication_redaction' => 'publication_redaction_tache',
    'visuel_completer' => 'visuel_completer_tache',
    'objet_infos' => 'objet_infos_tache',
    'ton_analyse' => 'ton_tache',
    'logo_media' => 'logo_media_tache',
];

const TACHE_DELAI = 1200;      // une tâche « en cours » depuis vingt minutes est tenue pour interrompue

function tache_creer(string $type, array $charge): int
{
    $c = en_cli() ? null : compte();
    return bd_inserer('taches', [
        'type' => $type,
        'charge' => json_encode($charge, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'message' => 'En attente',
        'cree_par' => $c['id'] ?? null,
    ]);
}

function tache_lire(int $id): ?array
{
    return bd_ligne('SELECT * FROM taches WHERE id = ?', [$id]);
}

/** Avancement d'une tâche, de 0 à 100, avec un message court pour l'écran. */
function tache_avancer(int $id, int $pourcent, string $message): void
{
    bd_modifier('taches', ['avancement' => max(0, min(100, $pourcent)), 'message' => mb_substr($message, 0, 500)], ['id' => $id]);
}

/** Exécute les tâches en attente, une à une. Rend [[id, type, statut, message], …]. */
function taches_executer(int $max = 10): array
{
    // un seul exécutant à la fois
    $verrou = fopen(dossier(STOCKAGE . '/journaux') . '/taches.verrou', 'c');
    if (!$verrou || !flock($verrou, LOCK_EX | LOCK_NB)) return [];
    $faites = [];
    try {
        bd_requete("UPDATE taches SET statut = 'echec', message = 'Interrompue : relancez-la.', fin_le = NOW()
                    WHERE statut = 'en_cours' AND debut_le < ?", [date('Y-m-d H:i:s', time() - TACHE_DELAI)]);
        while ($max-- > 0) {
            $t = bd_ligne("SELECT * FROM taches WHERE statut = 'en_attente' ORDER BY id LIMIT 1");
            if (!$t) break;
            $pris = bd_requete("UPDATE taches SET statut = 'en_cours', debut_le = NOW(), message = 'En cours' WHERE id = ? AND statut = 'en_attente'", [$t['id']])->rowCount();
            if (!$pris) continue;
            $t['charge'] = json_decode((string) $t['charge'], true) ?: [];
            $statut = 'terminee';
            $message = 'Terminée';
            try {
                $fonction = TACHES[$t['type']] ?? null;
                if (!$fonction) throw new RuntimeException('Type de tâche inconnu.');
                $retour = $fonction($t);
                if (is_string($retour) && $retour !== '') $message = $retour;
            } catch (Throwable $e) {
                $statut = 'echec';
                // un message lisible pour l'écran ; le détail technique va au journal, sans contenu
                $message = $e instanceof ErreurLisible ? $e->getMessage() : 'La tâche a échoué. Le détail est dans le journal de Pupitre.';
                journal_fichier('erreurs', 'tâche ' . $t['id'] . ' (' . $t['type'] . ') : ' . get_class($e) . ' ' . ($e instanceof ErreurLisible ? $e->getMessage() : basename($e->getFile()) . ':' . $e->getLine()));
            }
            bd_modifier('taches', ['statut' => $statut, 'message' => mb_substr($message, 0, 500), 'avancement' => 100, 'fin_le' => date('Y-m-d H:i:s')], ['id' => $t['id']]);
            $faites[] = [(int) $t['id'], $t['type'], $statut, $message];
        }
    } finally {
        flock($verrou, LOCK_UN);
        fclose($verrou);
    }
    return $faites;
}

/** Une erreur dont le message peut être montré tel quel à l'utilisateur. */
class ErreurLisible extends RuntimeException {}

/**
 * Chemin de PHP en ligne de commande : PHP_CLI, sinon celui qui accompagne ce PHP, sinon un PHP voisin.
 *
 * Le PHP du serveur web n'a pas toujours son binaire en ligne de commande (un MAMP dont la version
 * servie n'a que « php-cgi », un .env recopié d'un autre poste) : on cherche alors, dans le même
 * dossier d'installation, la version la plus récente qui en a un, puis les emplacements d'usage.
 * Rend '' si rien ne convient : les tâches attendront le cron.
 */
function php_cli(): string
{
    static $trouve = null;
    if ($trouve !== null) return $trouve;
    $convient = fn($c) => is_string($c) && $c !== '' && is_file($c) && is_executable($c) && !str_contains(basename($c), 'cgi') && !str_contains(basename($c), 'fpm');
    $p = env('PHP_CLI');
    if ($convient($p)) return $trouve = $p;
    foreach ([PHP_BINDIR . '/php', PHP_BINARY] as $c) {
        if ($convient($c)) return $trouve = $c;
    }
    // les versions voisines (MAMP, Homebrew, phpenv : …/php8.3.14/bin, …/php8.4.1/bin), la plus récente d'abord
    $voisins = glob(dirname(PHP_BINDIR, 2) . '/*/bin/php') ?: [];
    usort($voisins, fn($a, $b) => version_compare(preg_replace('/[^0-9.]/', '', basename(dirname($b, 2))) ?: '0', preg_replace('/[^0-9.]/', '', basename(dirname($a, 2))) ?: '0'));
    foreach (array_merge($voisins, ['/opt/homebrew/bin/php', '/usr/local/bin/php', '/usr/bin/php']) as $c) {
        if ($convient($c)) return $trouve = $c;
    }
    return $trouve = '';
}

/**
 * Démarre cron/taches.php en arrière-plan (bouton « Lancer maintenant », dépôt d'un extrait).
 * Rend faux si le poste ne le permet pas : la tâche attendra alors le cron.
 */
function taches_lancer_en_fond(): bool
{
    $php = php_cli();
    if ($php === '' || !function_exists('exec')) return false;
    $commande = 'nohup ' . escapeshellarg($php) . ' ' . escapeshellarg(RACINE . '/cron/taches.php') . ' > /dev/null 2>&1 &';
    @exec($commande, $sortie, $code);
    return $code === 0;
}

/** Y a-t-il des tâches en attente ou en cours ? */
function taches_en_cours(): int
{
    return (int) bd_valeur("SELECT COUNT(*) FROM taches WHERE statut IN ('en_attente', 'en_cours')");
}

/**
 * Travaux réguliers : ce qui se fait dans la journée, sans attendre la nuit. Les aperçus expirés sont
 * retirés ; les invitations à déposer des images partent avant les concerts (J-2, réglable). Appelés à chaque
 * passage du cron et, sur un poste sans cron, à l'ouverture du tableau de bord (au plus une fois par
 * quart d'heure, sauf $forcer). Les règles de préparation de la communication y sont appliquées
 * (inclus/regles.php), et la parution des publications programmées est contrôlée sur Metricool (inclus/metricool.php : au cron ;
 * sur le web, le script du cron est lancé en arrière-plan s'il y a quelque chose à contrôler).
 * Les publications programmées (concerts et périodes sous embargo arrivés à échéance) y sont faites (07/12/2026).
 * Rend ce qui a été fait : ['programmees' => n, 'apercus' => n, 'invitations' => n, 'regles' => n, 'publications' => n].
 */
function travaux_reguliers(bool $forcer = false): array
{
    try {
        if (!$forcer && (int) reglage('travaux_le') > time() - 900) return [];
        reglage_ecrire('travaux_le', (string) time());
        // les publications programmées d'abord : un concert ou une période sous embargo dont l'échéance est arrivée devient « publié »
        $programmees = (function_exists('concerts_publier_programmes') ? concerts_publier_programmes() : 0) + (function_exists('periodes_publier_programmees') ? periodes_publier_programmees() : 0);
        $fait = array_filter(['programmees' => $programmees, 'apercus' => apercus_purger(), 'invitations' => depots_inviter_avant(), 'regles' => count(regles_appliquer()), 'publications' => publications_controle_lancer(),
            'sources' => function_exists('veille_sources_lancer') ? veille_sources_lancer() : 0,
            'point' => function_exists('point_lancer') ? point_lancer() : 0,
            'lettres' => function_exists('lettres_envois_verifier') ? lettres_envois_verifier() : 0]);
        // une règle vient de préparer des publications (leurs textes sont demandés à l'IA), ou des sources suivies sont à
        // relever : la tâche n'attend pas le prochain passage
        if ((!empty($fait['regles']) || !empty($fait['sources'])) && !en_cli() && !cron_en_tour()) taches_lancer_en_fond();
        return $fait;
    } catch (Throwable $e) {
        journal_fichier('erreurs', 'travaux réguliers : ' . $e->getMessage());
        return [];
    }
}

/**
 * Travaux de nuit : alertes recalculées (embargos arrivés à échéance, dates passées…).
 * Une fois par jour, sauf $forcer. Rend vrai s'ils ont tourné.
 */
function travaux_de_nuit(bool $forcer = false): bool
{
    if (!$forcer && reglage('nuit_le') === date('Y-m-d')) return false;
    alertes_recalculer();
    bd_requete('DELETE FROM tentatives_connexion WHERE cree_le < ?', [date('Y-m-d H:i:s', time() - 30 * 86400)]);
    bd_requete('DELETE FROM liens_connexion WHERE expire_le < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    foreach (glob(STOCKAGE . '/imports/article-*.json') ?: [] as $f) if (filemtime($f) < time() - 2 * 86400) @unlink($f);     // lectures d'articles : des brouillons
    // le texte d'un article collé pour une lecture n'est pas gardé dans la file des tâches une fois la lecture finie
    bd_requete("UPDATE taches SET charge = NULL WHERE type = 'article_lecture' AND statut IN ('terminee', 'echec') AND fin_le < ?", [date('Y-m-d H:i:s', time() - 2 * 86400)]);
    // la veille : une collecte par nuit (flux d'actualités ; la recherche de l'IA, payante, deux fois par semaine)
    try {
        if (bd_colonne_existe('veille', 'empreinte') && veille_requetes()) tache_creer('veille', ['jours' => 14, 'ia' => in_array((int) date('N'), [1, 4], true)]);
        if (function_exists('metricool_configure') && metricool_configure() && metricool_marque()['id'] !== '' && bd_table_existe('posts_sociaux')) tache_creer('metricool_releve', ['jours' => 60]);
        // la lettre : les tentatives d'inscription de la veille sont effacées, la liste Mailjet rattrapée
        if (function_exists('inscriptions_nuit')) inscriptions_nuit();
    } catch (Throwable $e) {
        journal_fichier('erreurs', 'travaux de nuit : ' . $e->getMessage());
    }
    reglage_ecrire('nuit_le', date('Y-m-d'));
    return true;
}

/** Vrai pendant un tour des tâches de fond lancé par le web (cron.php) : tout se fait alors en ligne, comme en CLI. */
function cron_en_tour(): bool
{
    return defined('CRON_TOUR');
}

/**
 * Un tour complet des tâches de fond : ce que fait cron/taches.php à chaque passage. Appelé par le cron
 * (ligne de commande) et par cron.php (adresse web à clé, pour un service externe d'appel d'adresses ou un
 * lancement à la main sur un serveur sans cron). Rend les lignes du compte rendu, horodatées.
 */
function cron_tour(bool $nuit = false): array
{
    if (!defined('CRON_TOUR')) define('CRON_TOUR', true);
    $lignes = [];
    $dire = function (string $s) use (&$lignes) { $lignes[] = date('H:i:s') . ' ' . $s; };
    foreach (taches_executer() as [$id, $type, $statut, $message]) $dire("tâche $id ($type) : $statut · $message");
    $reguliers = travaux_reguliers(true);
    foreach ($reguliers as $quoi => $n) {
        $dire(match ($quoi) {
            'programmees' => pluriel($n, 'publication programmée faite (concert ou période arrivé à échéance)', 'publications programmées faites (concerts ou périodes arrivés à échéance)'),
            'apercus' => pluriel($n, 'aperçu expiré retiré', 'aperçus expirés retirés'),
            'regles' => pluriel($n, 'action de communication préparée par une règle', 'actions de communication préparées par des règles'),
            'publications' => pluriel($n, 'publication contrôlée sur Metricool', 'publications contrôlées sur Metricool'),
            'sources' => pluriel($n, 'source suivie à relever', 'sources suivies à relever'),
            'point' => pluriel($n, 'point de l\'équipe envoyé', 'points de l\'équipe envoyés'),
            'lettres' => pluriel($n, 'envoi de lettre confirmé par Mailjet', 'envois de lettre confirmés par Mailjet'),
            default => pluriel($n, 'invitation à déposer des images envoyée', 'invitations à déposer des images envoyées'),
        });
    }
    // les règles viennent de préparer des publications (leurs textes sont demandés à l'IA), ou des sources suivies
    // attendent leur relevé : dans la foulée
    if (!empty($reguliers['regles']) || !empty($reguliers['sources'])) foreach (taches_executer() as [$id, $type, $statut, $message]) $dire("tâche $id ($type) : $statut · $message");
    // la boîte aux lettres : relevée toutes les demi-heures, quand elle est reliée
    if (imap_configure() && strtotime(reglage('courrier_le') ?: '1970-01-01') < time() - 1800) {
        [$gardes, , $erreur] = courrier_relever();
        courrier_suivre_envois();
        $dire('courrier : ' . ($erreur !== '' ? $erreur : pluriel($gardes, 'retour rattaché', 'retours rattachés')));
        if ($gardes) alertes_recalculer();
    }
    if (travaux_de_nuit($nuit)) $dire('travaux de nuit : alertes recalculées');
    if (!$lignes) $dire('rien à faire');
    return $lignes;
}

// ---------- Analyse d'une bande-son (pupitre/outils/analyse-bande-son.py) ----------
// L'outil est rangé dans Pupitre, pas dans les outils du site : il part ainsi avec lui sur le serveur.

/** Le script d'analyse. */
function analyse_script(): string
{
    return RACINE . '/outils/analyse-bande-son.py';
}

/** Chemin d'un outil : la variable d'environnement, sinon le PATH et les emplacements courants. */
function outil(string $nom, string $variable): string
{
    $p = env($variable);
    if ($p !== '' && is_executable($p)) return $p;
    foreach (array_merge(explode(PATH_SEPARATOR, (string) getenv('PATH')), ['/opt/homebrew/bin', '/usr/local/bin', '/usr/bin']) as $d) {
        if ($d !== '' && is_executable($d . '/' . $nom)) return $d . '/' . $nom;
    }
    return '';
}

/** La commande d'analyse d'un fichier son ou vidéo, pour l'exécuter ou pour l'afficher. */
function analyse_commande(string $source, string $sortie, string $python = 'python3'): string
{
    return escapeshellarg($python) . ' ' . escapeshellarg(analyse_script()) . ' ' . escapeshellarg($source) . ' ' . escapeshellarg($sortie);
}

/** L'analyse peut-elle tourner ici ? Rend '' si oui, sinon ce qui manque. */
function analyse_possible(): string
{
    if (outil('python3', 'PYTHON3') === '') return 'python3 est introuvable';
    if (outil('ffmpeg', 'FFMPEG') === '') return 'ffmpeg est introuvable';
    if (!function_exists('exec')) return 'ce serveur ne permet pas de lancer un outil';
    if (!is_file(analyse_script())) return 'l\'outil d\'analyse manque dans Pupitre (outils/analyse-bande-son.py)';
    return '';
}

/** Les versions de Python et de ffmpeg trouvées ici, pour l'écran « Réglages » : « Python 3.11.2, ffmpeg 5.1.6 ». L'outil est écrit pour Python 3.9 et ffmpeg 8 ; un ffmpeg ancien (4.x) n'a pas le filtre aspectralstats. */
function analyse_versions(): string
{
    if (!function_exists('exec')) return '';
    $versions = [];
    foreach ([['python3', 'PYTHON3', '--version', '/Python\s+([\d.]+)/', 'Python'], ['ffmpeg', 'FFMPEG', '-version', '/ffmpeg version\s+n?([\d.]+)/', 'ffmpeg']] as [$nom, $variable, $option, $motif, $libelle]) {
        $chemin = outil($nom, $variable);
        if ($chemin === '') continue;
        $lignes = [];
        @exec(escapeshellarg($chemin) . ' ' . $option . ' 2>&1', $lignes);
        if (preg_match($motif, implode("\n", array_slice($lignes, 0, 3)), $m)) $versions[] = $libelle . ' ' . rtrim($m[1], '.');
    }
    return implode(', ', $versions);
}

/**
 * Tâche : analyse la bande-son d'un média et range le résultat dans stockage/analyses/.
 * Charge : media_id, table (musiques, ou medias_usages pour une vidéo de bloc visuel), cle (ligne à mettre à jour), nom (du fichier d'analyse).
 */
function analyse_tache(array $t): string
{
    $manque = analyse_possible();
    if ($manque !== '') throw new ErreurLisible('Analyse impossible : ' . $manque . '.');
    $m = bd_ligne('SELECT * FROM medias WHERE id = ?', [(int) ($t['charge']['media_id'] ?? 0)]);
    $source = $m ? media_fichier($m) : '';
    if ($source === '') throw new ErreurLisible('Le fichier à analyser est introuvable.');
    $nom = slug((string) ($t['charge']['nom'] ?? 'piste')) ?: 'piste';
    $sortie = dossier(STOCKAGE . '/analyses') . '/' . $nom . '.json';
    tache_avancer((int) $t['id'], 20, 'Analyse de la bande-son');
    $ffmpeg = dirname(outil('ffmpeg', 'FFMPEG'));
    $commande = 'PATH=' . escapeshellarg($ffmpeg . PATH_SEPARATOR . getenv('PATH')) . ' ' . analyse_commande($source, $sortie, outil('python3', 'PYTHON3')) . ' 2>&1';
    exec($commande, $lignes, $code);
    if ($code !== 0 || !is_file($sortie) || json_decode((string) file_get_contents($sortie)) === null) {
        journal_fichier('erreurs', 'analyse-bande-son : code ' . $code . ' · ' . mb_substr(implode(' / ', array_slice($lignes, -3)), 0, 300));
        throw new ErreurLisible('L\'analyse de la bande-son a échoué (code ' . $code . ').');
    }
    $piste = 'data/' . $nom . '.json';
    if (($t['charge']['table'] ?? '') === 'musiques') bd_modifier('musiques', ['piste' => $piste], ['id' => (int) $t['charge']['cle']]);
    if (($t['charge']['table'] ?? '') === 'medias_usages') {
        // élément d'un bloc visuel : l'analyse se range dans ses réglages
        $e = bd_ligne('SELECT * FROM medias_usages WHERE id = ?', [(int) $t['charge']['cle']]);
        if ($e) {
            $p = json_decode((string) $e['parametres'], true) ?: [];
            $p['piste'] = $piste;
            bd_modifier('medias_usages', ['parametres' => json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)], ['id' => $e['id']]);
        }
    }
    journaliser('modification', 'contenu', null, 'Analyse de bande-son : ' . $nom, ['piste' => ''], ['piste' => $piste]);
    return 'Analyse terminée : ' . $piste;
}
