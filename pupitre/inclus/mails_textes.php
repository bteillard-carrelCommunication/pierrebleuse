<?php
/**
 * Les textes des mails (13/12/2026) : aucun mail de Pupitre ne porte de texte écrit dans le programme. Chaque mail a ses
 * textes (objet, titre, texte, bouton…), qui se saisissent dans Pupitre et y restent en mémoire : écran
 * Administration › Mails (pages/reglages/mails.php), et, pour le point de l'équipe, l'écran du point lui-même.
 *
 * Ce que le programme apporte, lui, ce sont les INFORMATIONS : un nom, un lien, une date, un titre de concert. Elles
 * s'écrivent dans les textes sous la forme {{nom}}, {{lien}}… ; chaque mail dit lesquelles il connaît (MAILS, 'variables').
 *
 * MAILS : le registre. Pour chaque mail : son libellé, quand il part, ses langues, ses champs, ses variables
 * ([ce qu'elle porte, un exemple pour l'aperçu]), et le texte D'ORIGINE (celui d'avant le 13/12, repris tel quel) : il sert
 * tant que rien n'a été saisi, et au bouton « Reprendre le texte d'origine ». Un champ vidé à l'écran reste vide.
 *
 * Réglage `mails_textes` (JSON) : { mail: { langue: { champ: texte } } }. Seul ce qui a été saisi y figure.
 *
 * Écriture d'un texte : une ligne vide sépare deux paragraphes. Un paragraphe dont l'information est vide (une note que
 * personne n'a écrite, des remarques absentes) disparaît : variables marquées 'bloc'. {{lien}} seul sur sa ligne est porté
 * par le bouton dans le mail en HTML, et reste écrit en toutes lettres dans sa version texte.
 */

defined('PUPITRE') or exit;

/** Les champs d'un mail : libellé, nombre de lignes de saisie (1 : un champ d'une ligne). */
const MAILS_CHAMPS = [
    'sujet' => ['Objet du mail', 1],
    'titre' => ['Titre, en tête du message', 1],
    'texte' => ['Texte', 9],
    'fin' => ['Texte de fin, après les rubriques', 4],
    'bouton' => ['Libellé du bouton', 1],
    'mention' => ['Ligne qui précède le lien de désinscription', 1],
];

const MAILS = [
    'connexion' => [
        'libelle' => 'Lien de connexion',
        'quand' => 'À l\'artiste, quand il demande à entrer dans Pupitre.',
        'champs' => ['sujet', 'titre', 'texte', 'bouton'],
        'variables' => ['nom' => ['le nom du destinataire', 'Pierre Bleuse'], 'pupitre' => ['le nom de ce Pupitre', 'Pierre Bleuse'], 'lien' => ['le lien de connexion, porté par le bouton', 'https://exemple.test/lien']],
        'textes' => ['fr' => [
            'sujet' => 'Votre lien de connexion à Pupitre',
            'titre' => 'Votre lien de connexion',
            'texte' => "Bonjour {{nom}},\n\nVoici votre lien de connexion à Pupitre ({{pupitre}}) :\n\n{{lien}}\n\nIl est valable quinze minutes et ne sert qu'une fois.\nSi vous n'avez rien demandé, ignorez ce message.",
            'bouton' => 'Entrer dans Pupitre',
        ]],
    ],
    'mot_de_passe' => [
        'libelle' => 'Choix du mot de passe',
        'quand' => 'À un membre de l\'équipe : à la création de son compte, ou quand il a oublié son mot de passe.',
        'champs' => ['sujet', 'titre', 'texte', 'bouton'],
        'variables' => ['nom' => ['le nom du destinataire', 'Camille Martin'], 'pupitre' => ['le nom de ce Pupitre', 'Pierre Bleuse'], 'lien' => ['le lien de choix du mot de passe, porté par le bouton', 'https://exemple.test/lien']],
        'textes' => ['fr' => [
            'sujet' => 'Pupitre : choisir votre mot de passe',
            'titre' => 'Choisir votre mot de passe',
            'texte' => "Bonjour {{nom}},\n\nVoici le lien pour choisir votre mot de passe Pupitre ({{pupitre}}) :\n\n{{lien}}\n\nIl est valable quinze minutes et ne sert qu'une fois.\nSi vous n'avez rien demandé, ignorez ce message.",
            'bouton' => 'Choisir mon mot de passe',
        ]],
    ],
    'apercu_demande' => [
        'libelle' => 'Aperçu du site à valider',
        'quand' => 'À la personne à qui l\'on demande de valider un aperçu du site (Site internet › Aperçus et validations).',
        'champs' => ['sujet', 'titre', 'texte', 'bouton'],
        'variables' => ['nom' => ['le nom du destinataire', 'Pierre Bleuse'], 'demandeur' => ['la personne qui demande la validation', 'Camille Martin'], 'artiste' => ['le nom de l\'artiste', 'Pierre Bleuse'],
            'apercu' => ['le titre de l\'aperçu', 'Agenda de janvier'], 'note' => ['la note jointe à la demande, s\'il y en a une', 'Trois nouvelles dates en janvier.', 'bloc'],
            'expire' => ['jusqu\'à quand l\'aperçu est consultable', '20/12/2026 à 18:00'], 'lien' => ['le lien personnel vers l\'aperçu, porté par le bouton', 'https://exemple.test/apercu']],
        'textes' => ['fr' => [
            'sujet' => 'Aperçu à valider : {{apercu}}',
            'titre' => 'Un aperçu attend votre validation',
            'texte' => "Bonjour {{nom}},\n\n{{demandeur}} vous propose de découvrir les évolutions du site de {{artiste}} avant leur publication : « {{apercu}} ».\n\n{{note}}\n\nLe lien ci-dessous ouvre l'aperçu du site. Une fois que vous l'aurez parcouru, le bouton « Valider », en bas de l'écran, vous permettra de donner votre accord ou de demander des corrections.\n\n{{lien}}\n\nCe lien vous est personnel : ne le transférez pas. L'aperçu est consultable jusqu'au {{expire}}.",
            'bouton' => 'Ouvrir l\'aperçu',
        ]],
    ],
    'apercu_valide' => [
        'libelle' => 'Aperçu validé',
        'quand' => 'À la personne qui a demandé la validation, quand l\'aperçu est validé.',
        'champs' => ['sujet', 'titre', 'texte', 'bouton'],
        'variables' => ['nom' => ['le nom du destinataire', 'Camille Martin'], 'valideur' => ['la personne qui a validé', 'Pierre Bleuse'], 'apercu' => ['le titre de l\'aperçu', 'Agenda de janvier'],
            'date' => ['le jour et l\'heure de la décision', '14/12/2026 à 09:30'], 'remarques' => ['ses remarques, s\'il en a laissé', 'Parfait, merci.', 'bloc'], 'lien' => ['le lien vers l\'aperçu dans Pupitre, porté par le bouton', 'https://exemple.test/pupitre']],
        'textes' => ['fr' => [
            'sujet' => 'Aperçu validé : {{apercu}}',
            'titre' => 'Aperçu validé',
            'texte' => "Bonjour {{nom}},\n\n{{valideur}} a validé l'aperçu « {{apercu}} », le {{date}}.\n\nSes remarques :\n{{remarques}}\n\nLe procès-verbal de validation est dans Pupitre. Vous pouvez publier.\n\n{{lien}}",
            'bouton' => 'Voir le procès-verbal',
        ]],
    ],
    'apercu_corrections' => [
        'libelle' => 'Aperçu : corrections demandées',
        'quand' => 'À la personne qui a demandé la validation, quand des corrections sont demandées.',
        'champs' => ['sujet', 'titre', 'texte', 'bouton'],
        'variables' => ['nom' => ['le nom du destinataire', 'Camille Martin'], 'valideur' => ['la personne qui demande des corrections', 'Pierre Bleuse'], 'apercu' => ['le titre de l\'aperçu', 'Agenda de janvier'],
            'date' => ['le jour et l\'heure de la décision', '14/12/2026 à 09:30'], 'remarques' => ['ses remarques', 'La date du 12 est à 20 h, pas 19 h 30.', 'bloc'], 'lien' => ['le lien vers l\'aperçu dans Pupitre, porté par le bouton', 'https://exemple.test/pupitre']],
        'textes' => ['fr' => [
            'sujet' => 'Corrections demandées : {{apercu}}',
            'titre' => 'Corrections demandées',
            'texte' => "Bonjour {{nom}},\n\n{{valideur}} demande des corrections sur l'aperçu « {{apercu}} », le {{date}}.\n\nSes remarques :\n{{remarques}}\n\nRien n'est publié : l'aperçu reste consultable, et un nouvel aperçu pourra lui être envoyé après correction.\n\n{{lien}}",
            'bouton' => 'Voir les remarques',
        ]],
    ],
    'depot' => [
        'libelle' => 'Invitation à déposer des images',
        'quand' => 'Au contact « communication » d\'un concert (à défaut, à chacun des agents), pour qu\'il dépose ses photos et vidéos (Espaces médias). Dans la langue choisie sur la fiche du concert.',
        'champs' => ['sujet', 'titre', 'texte', 'bouton'],
        'variables' => ['nom' => ['le nom du contact (ou de l\'agent)', 'Anna Keller'], 'artiste' => ['le nom de l\'artiste', 'Pierre Bleuse'], 'concert' => ['le titre du concert', 'Mahler, Symphony No. 5'],
            'date' => ['la première date du concert', ['fr' => '12 janvier 2027', 'en' => '12 January 2027']], 'lieu' => ['la salle et la ville', 'Philharmonie, Paris'], 'taille' => ['la taille acceptée par fichier', '50 Mo'],
            'gros' => ['l\'adresse où envoyer par WeTransfer une vidéo plus lourde', 'communication@pierrebleuse.com'],
            'expire' => ['jusqu\'à quand l\'espace reste ouvert', ['fr' => '12 février 2027', 'en' => '12 February 2027']], 'lien' => ['l\'adresse de l\'espace de dépôt, portée par le bouton', 'https://exemple.test/depot']],
        'textes' => [
            'fr' => [
                'sujet' => 'Photos et vidéos : {{concert}}, {{date}}',
                'titre' => 'Vos photos et vidéos du concert',
                'texte' => "Bonjour {{nom}},\n\nL'équipe de {{artiste}} serait très heureuse de recevoir vos photos et vos courtes vidéos du concert « {{concert}} » ({{date}} · {{lieu}}).\n\nVous pouvez les déposer ici, sans créer de compte :\n\n{{lien}}\n\nPhotos et vidéos sont acceptées, jusqu'à {{taille}} par fichier ; une vidéo plus lourde peut nous parvenir par WeTransfer, à {{gros}}. Pensez à nous indiquer le crédit à mentionner. Le lien reste ouvert jusqu'au {{expire}}.\n\nUn grand merci, et très bon concert !",
                'bouton' => 'Déposer des photos ou des vidéos',
            ],
            'en' => [
                'sujet' => 'Photos and videos: {{concert}}, {{date}}',
                'titre' => 'Your photos and videos from the concert',
                'texte' => "Hello {{nom}},\n\n{{artiste}}'s team would be delighted to receive your photos and short videos from the concert “{{concert}}” ({{date}} · {{lieu}}).\n\nYou can drop them here, no account needed:\n\n{{lien}}\n\nPhotos and videos are welcome, up to {{taille}} per file; a larger video can reach us with WeTransfer, at {{gros}}. Please let us know the credit to mention. The link stays open until {{expire}}.\n\nThank you very much, and have a wonderful concert!",
                'bouton' => 'Upload photos or videos',
            ],
        ],
    ],
    'veille' => [
        'libelle' => 'Article attendu paru',
        'quand' => 'À la personne qui suivait, dans la veille, une adresse annoncée : le jour où l\'article paraît.',
        'champs' => ['sujet', 'titre', 'texte', 'bouton'],
        'variables' => ['nom' => ['le nom du destinataire', 'Camille Martin'], 'article' => ['le titre de l\'article, s\'il a pu être lu', 'Pierre Bleuse, l\'élan', 'bloc'], 'adresse' => ['l\'adresse de l\'article', 'https://exemple.test/article'],
            'lien' => ['le lien vers la veille de Pupitre, porté par le bouton', 'https://exemple.test/pupitre']],
        'textes' => ['fr' => [
            'sujet' => 'Veille : l\'article attendu est paru',
            'titre' => 'Un article attendu est paru',
            'texte' => "L'adresse annoncée que vous suiviez dans la veille vient de paraître.\n\n{{article}}\n\n{{adresse}}\n\nLe signalement est dans la veille de Pupitre, à lire.",
            'bouton' => 'Ouvrir la veille',
        ]],
    ],
    'point' => [
        'libelle' => 'Point de l\'équipe',
        'quand' => 'Aux membres de l\'équipe, à jour et heure fixes ou à la demande (Pilotage de la communication › Point de l\'équipe). Les rubriques et leurs données viennent de Pupitre ; le reste se saisit ici.',
        'champs' => ['sujet', 'titre', 'texte', 'fin', 'bouton'],
        'variables' => ['artiste' => ['le nom de l\'artiste', 'Pierre Bleuse'], 'date' => ['la date du point', '14 décembre 2026'], 'jour' => ['la date du point, avec le jour', 'lundi 14 décembre 2026'],
            'bilan' => ['le nombre de dates de la période', '12 dates d\'ici au 14 mars 2027'], 'lien' => ['l\'adresse de Pupitre, portée par le bouton', 'https://exemple.test/pupitre']],
        'textes' => ['fr' => [
            'sujet' => 'Point de l\'équipe · {{artiste}} · {{date}}',
            'titre' => 'Point de l\'équipe',
            'texte' => "Voici le point du {{jour}}. {{bilan}}.\n\nCe message est interne à l'équipe : il nomme aussi des dates qui ne sont pas encore publiques.",
            'fin' => '',
            'bouton' => 'Ouvrir Pupitre',
        ]],
    ],
    'inscription_bienvenue' => [
        'libelle' => 'Lettre : inscription enregistrée',
        'quand' => 'À la personne qui vient de s\'inscrire à la lettre d\'information, depuis le site. Dans la langue de la page.',
        'champs' => ['sujet', 'titre', 'texte', 'bouton', 'mention'],
        'variables' => ['artiste' => ['le nom de l\'artiste', 'Pierre Bleuse'], 'lien' => ['l\'adresse du site, portée par le bouton', 'https://exemple.test/']],
        'textes' => [
            'fr' => ['sujet' => 'Votre inscription à la lettre de {{artiste}}', 'titre' => 'Bienvenue',
                'texte' => "Votre inscription à la lettre d'information de {{artiste}} est enregistrée : vous recevrez ses concerts et son actualité, une fois par mois.\n\nSi vous n'êtes pas à l'origine de cette inscription, le lien ci-dessous vous désinscrit en un clic.",
                'bouton' => 'Voir le site', 'mention' => 'Pour vous désinscrire à tout moment :'],
            'en' => ['sujet' => 'Your subscription to {{artiste}}\'s newsletter', 'titre' => 'Welcome',
                'texte' => "Your subscription to {{artiste}}'s newsletter is recorded: you will receive concerts and news, once a month.\n\nIf you did not subscribe, the link below unsubscribes you in one click.",
                'bouton' => 'Visit the website', 'mention' => 'To unsubscribe at any time:'],
        ],
    ],
    'inscription_deja' => [
        'libelle' => 'Lettre : adresse déjà inscrite',
        'quand' => 'À la personne qui s\'inscrit à la lettre avec une adresse qui la reçoit déjà.',
        'champs' => ['sujet', 'titre', 'texte', 'bouton'],
        'variables' => ['artiste' => ['le nom de l\'artiste', 'Pierre Bleuse'], 'lien' => ['le lien de désinscription, porté par le bouton', 'https://exemple.test/desinscrire']],
        'textes' => [
            'fr' => ['sujet' => 'Vous êtes déjà inscrit à la lettre de {{artiste}}', 'titre' => 'Déjà inscrit',
                'texte' => "Cette adresse reçoit déjà la lettre d'information de {{artiste}} : il n'y a rien à faire.\n\nSi vous ne souhaitez plus la recevoir :", 'bouton' => 'Me désinscrire'],
            'en' => ['sujet' => 'You are already subscribed to {{artiste}}\'s newsletter', 'titre' => 'Already subscribed',
                'texte' => "This address already receives {{artiste}}'s newsletter: there is nothing to do.\n\nIf you no longer wish to receive it:", 'bouton' => 'Unsubscribe'],
        ],
    ],
    'inscription_confirmer' => [
        'libelle' => 'Lettre : inscription à confirmer',
        'quand' => 'Aux seules demandes d\'inscription d\'avant le 02/12/2026 restées en attente (depuis, l\'inscription est directe).',
        'champs' => ['sujet', 'titre', 'texte', 'bouton', 'mention'],
        'variables' => ['artiste' => ['le nom de l\'artiste', 'Pierre Bleuse'], 'lien' => ['le lien de confirmation, porté par le bouton', 'https://exemple.test/confirmer']],
        'textes' => [
            'fr' => ['sujet' => 'Confirmez votre inscription à la lettre de {{artiste}}', 'titre' => 'Une dernière étape',
                'texte' => "Vous avez demandé à recevoir la lettre d'information de {{artiste}} : ses concerts et son actualité, une fois par mois.\n\nPour confirmer votre inscription, cliquez sur le bouton ci-dessous. Sans ce clic, rien n'est enregistré.\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez simplement ce message.",
                'bouton' => 'Je confirme mon inscription', 'mention' => 'Pour vous désinscrire à tout moment :'],
            'en' => ['sujet' => 'Please confirm your subscription to {{artiste}}\'s newsletter', 'titre' => 'One last step',
                'texte' => "You asked to receive {{artiste}}'s newsletter: concerts and news, once a month.\n\nTo confirm your subscription, click the button below. Without this click, nothing is recorded.\n\nIf you did not make this request, simply ignore this message.",
                'bouton' => 'Confirm my subscription', 'mention' => 'To unsubscribe at any time:'],
        ],
    ],
];

/** Les langues d'un mail (celles de ses textes d'origine). */
function mail_langues(string $cle): array
{
    return array_keys(MAILS[$cle]['textes'] ?? []);
}

/** Ce qui a été saisi, pour tous les mails : { mail: { langue: { champ: texte } } }. */
function mails_textes_saisis(): array
{
    try {
        $t = json_decode(reglage('mails_textes'), true);
    } catch (Throwable $e) {
        $t = null;      // base injoignable : un mail part quand même, avec son texte d'origine
    }
    return is_array($t) ? $t : [];
}

/** Les textes d'un mail tels qu'ils sont enregistrés (le texte d'origine tant que rien n'a été saisi), variables non remplacées. */
function mail_textes_bruts(string $cle, string $langue = ''): array
{
    $m = MAILS[$cle] ?? null;
    if (!$m) return [];
    $langues = mail_langues($cle);
    if (!in_array($langue, $langues, true)) $langue = in_array('en', $langues, true) && $langue !== '' ? 'en' : $langues[0];
    $saisis = mails_textes_saisis()[$cle][$langue] ?? [];
    $t = [];
    foreach ($m['champs'] as $champ) {
        $t[$champ] = array_key_exists($champ, is_array($saisis) ? $saisis : []) ? (string) $saisis[$champ] : (string) ($m['textes'][$langue][$champ] ?? '');
    }
    return $t;
}

/** Vrai si ce texte a été saisi (il diffère du texte d'origine, ou a été vidé). */
function mail_texte_saisi(string $cle, string $langue): bool
{
    return !empty(mails_textes_saisis()[$cle][$langue]);
}

/**
 * Pose les informations dans un texte : {{nom}} devient sa valeur. Un paragraphe dont l'information « bloc » est vide
 * disparaît ; les restes d'une information vide sont nettoyés (« Bonjour , » devient « Bonjour, », « () » s'en va).
 * Une marque inconnue est laissée telle quelle : elle se verra à l'aperçu.
 */
function mail_remplir(string $texte, array $variables, array $blocs = []): string
{
    $paragraphes = [];
    foreach (preg_split('/\n[ \t]*\n/', str_replace("\r", '', $texte)) ?: [] as $p) {
        $vide = false;
        foreach ($blocs as $b) {
            if (str_contains($p, '{{' . $b . '}}') && trim((string) ($variables[$b] ?? '')) === '') $vide = true;
        }
        if ($vide) continue;
        // une information vide laisse une marque (\x00), le temps de nettoyer ce qui l'entourait
        $p = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/', function ($m) use ($variables) {
            if (!array_key_exists($m[1], $variables)) return $m[0];
            $v = trim((string) $variables[$m[1]]);
            return $v === '' ? "\x00" : $v;
        }, $p);
        $p = preg_replace([
            '/[ \t]*\(\s*\x00\s*(?:·\s*\x00\s*)?\)/u',     // « (vide) », « (vide · vide) » : la parenthèse s'en va
            '/\x00\s*·\s*/u', '/\s*·\s*\x00/u',              // « vide · lieu », « date · vide » : le point médian s'en va
            '/,[ \t]*\x00[ \t]*$/mu',                         // « titre, vide » en fin de ligne : la virgule s'en va
            '/[ \t]*\x00/u',                                  // « Bonjour vide, » : « Bonjour, »
            '/[ \t]{2,}/',
        ], ['', '', '', '', '', ' '], (string) $p);
        if (trim((string) $p) !== '') $paragraphes[] = trim((string) $p);
    }
    return implode("\n\n", $paragraphes);
}

/**
 * Les textes d'un mail, prêts à partir : ['sujet' => …, 'titre' => …, 'texte' => …, 'bouton' => …, …], informations posées.
 * $variables : les informations de CE message. $langue : celle du destinataire, pour un mail qui en a plusieurs.
 */
function mail_textes(string $cle, array $variables = [], string $langue = ''): array
{
    $m = MAILS[$cle] ?? null;
    if (!$m) return ['sujet' => '', 'titre' => '', 'texte' => '', 'bouton' => ''];
    $blocs = array_keys(array_filter($m['variables'], fn($v) => ($v[2] ?? '') === 'bloc'));
    $t = ['bouton' => ''];
    foreach (mail_textes_bruts($cle, $langue) as $champ => $brut) {
        $t[$champ] = mail_remplir($brut, $variables, $blocs);
        if (in_array($champ, ['sujet', 'titre', 'bouton', 'mention'], true)) $t[$champ] = trim(preg_replace('/\s+/u', ' ', $t[$champ]));
    }
    return $t;
}

/** Les informations d'exemple d'un mail, pour son aperçu (un exemple peut dépendre de la langue : une date). */
function mail_exemple(string $cle, string $langue = ''): array
{
    return array_map(fn($v) => is_array($v[1]) ? (string) ($v[1][$langue] ?? reset($v[1])) : $v[1], MAILS[$cle]['variables'] ?? []);
}

/**
 * Contrôle puis enregistre les textes saisis d'un mail, dans une langue. Rend la liste des erreurs (vide : enregistré).
 * Un champ égal au texte d'origine n'est pas retenu comme une saisie.
 */
function mail_textes_enregistrer(string $cle, string $langue, array $recus): array
{
    $m = MAILS[$cle] ?? null;
    if (!$m || !in_array($langue, mail_langues($cle), true)) return ['Mail inconnu.'];
    $erreurs = [];
    $nouveaux = [];
    foreach ($m['champs'] as $champ) {
        $v = trim(str_replace("\r", '', (string) ($recus[$champ] ?? '')));
        if (MAILS_CHAMPS[$champ][1] === 1) $v = trim(preg_replace('/\s+/u', ' ', $v));
        if (mb_strlen($v) > ($champ === 'texte' || $champ === 'fin' ? 6000 : 200)) $erreurs[] = MAILS_CHAMPS[$champ][0] . ' : texte trop long.';
        $nouveaux[$champ] = $v;
    }
    if ($nouveaux['sujet'] === '') $erreurs[] = 'Un mail ne part pas sans objet : donnez-lui en un.';
    if (isset($m['variables']['lien']) && ($nouveaux['bouton'] ?? '') === '' && !str_contains($nouveaux['texte'] ?? '', '{{lien}}')) {
        $erreurs[] = 'Ce mail porte un lien : gardez un libellé au bouton, ou écrivez {{lien}} dans le texte. Sans cela, le destinataire ne le recevrait pas.';
    }
    foreach ($nouveaux as $champ => $v) {
        if (preg_match_all('/\{\{\s*([^}]*?)\s*\}\}/', $v, $marques)) {
            $inconnues = array_diff(array_unique($marques[1]), array_keys($m['variables']));
            if ($inconnues) $erreurs[] = MAILS_CHAMPS[$champ][0] . ' : ' . implode(', ', array_map(fn($x) => '{{' . $x . '}}', $inconnues)) . ' n\'existe pas pour ce mail.';
        }
    }
    if ($erreurs) return array_values(array_unique($erreurs));
    $avant = mail_textes_bruts($cle, $langue);
    $tous = mails_textes_saisis();
    $saisis = [];
    foreach ($nouveaux as $champ => $v) {
        if ($v !== (string) ($m['textes'][$langue][$champ] ?? '')) $saisis[$champ] = $v;
    }
    if ($saisis) $tous[$cle][$langue] = $saisis;
    else unset($tous[$cle][$langue]);
    if (empty($tous[$cle])) unset($tous[$cle]);
    reglage_ecrire('mails_textes', json_encode($tous, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $change = array_keys(array_filter($nouveaux, fn($v, $champ) => $v !== ($avant[$champ] ?? ''), ARRAY_FILTER_USE_BOTH));
    if ($change) {
        journaliser('modification', 'reglages', null, 'Textes du mail « ' . $m['libelle'] . ' »' . (count(mail_langues($cle)) > 1 ? ' (' . $langue . ')' : ''),
            array_intersect_key($avant, array_flip($change)), array_intersect_key($nouveaux, array_flip($change)));
    }
    return [];
}

/** Rend à un mail son texte d'origine, dans une langue. */
function mail_textes_reprendre(string $cle, string $langue): void
{
    $tous = mails_textes_saisis();
    if (empty($tous[$cle][$langue])) return;
    $avant = mail_textes_bruts($cle, $langue);
    unset($tous[$cle][$langue]);
    if (empty($tous[$cle])) unset($tous[$cle]);
    reglage_ecrire('mails_textes', json_encode($tous, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    journaliser('modification', 'reglages', null, 'Textes du mail « ' . MAILS[$cle]['libelle'] . ' » : texte d\'origine repris', $avant, MAILS[$cle]['textes'][$langue]);
}

/** Les champs de saisie d'un mail (dans un formulaire) : $valeurs remplace ce qui est enregistré (saisie refusée à réafficher). */
function mail_textes_champs(string $cle, string $langue, ?array $valeurs = null): string
{
    $m = MAILS[$cle];
    $t = $valeurs ?? mail_textes_bruts($cle, $langue);
    $s = '';
    foreach ($m['champs'] as $champ) {
        [$libelle, $lignes] = MAILS_CHAMPS[$champ];
        $o = ['prefixe' => 'textes'];
        $s .= $lignes === 1 ? champ($champ, $libelle, $t[$champ] ?? '', $o) : champ_texte($champ, $libelle, $t[$champ] ?? '', $o + ['lignes' => $lignes]);
    }
    $s .= '<p class="aide">Les informations que Pupitre pose dans ce mail : ';
    $v = [];
    foreach ($m['variables'] as $nom => $x) $v[] = '<code>{{' . e($nom) . '}}</code> ' . e($x[0]);
    return $s . implode(' ; ', $v) . '. Une ligne vide sépare deux paragraphes.</p>';
}

/** L'aperçu d'un mail, en HTML : ses textes enregistrés (ou $valeurs), avec des informations d'exemple. */
function mail_apercu(string $cle, string $langue, string $corps_html = ''): string
{
    $m = MAILS[$cle];
    $ex = mail_exemple($cle, $langue);
    $t = mail_textes($cle, $ex, $langue);
    $lien = (string) ($ex['lien'] ?? '');
    return mail_gabarit($t['titre'], $t['texte'], [
        'bouton' => $t['bouton'] !== '' && $lien !== '' ? [$t['bouton'], $lien] : null,
        'corps_html' => $corps_html, 'fin' => $t['fin'] ?? '', 'langue' => $langue,
        'mention' => ($t['mention'] ?? '') !== '' ? [$t['mention'], 'https://exemple.test/desinscrire'] : null,
    ]);
}
