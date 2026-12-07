<?php
/**
 * Rôles et droits : tout est ici, et nulle part ailleurs.
 *
 *   Pilote    Carrel, direction du projet : tout (réglages, comptes, validations, publication).
 *   Éditeur   équipe Carrel : agenda, fiches, annuaire, contenus, médias, validation des imports.
 *             Ni réglages, ni comptes, ni publication.
 *   Agent     l'agence de l'artiste (07/12/2026) : les concerts (voir, compléter, valider ou refuser leur
 *             publication, les programmer), les périodes d'activité, les espaces médias, l'annuaire, et son
 *             tableau de bord. Ni réglages, ni comptes, ni règles, ni site, ni contenus éditoriaux, ni
 *             pilotage de la communication.
 *   Artiste   sa vue, en lecture. Une seule action : laisser une note sur un concert.
 *
 * Chaque page et chaque action vérifie son droit côté serveur (exiger_droit).
 */

defined('PUPITRE') or exit;

const ROLES = ['pilote' => 'Pilote', 'editeur' => 'Éditeur', 'agent' => 'Agent', 'artiste' => 'Artiste'];

const DROITS = [
    'bord'          => ['pilote', 'editeur'],            // tableau de bord, alertes, « à valider », notifications
    'agent'         => ['agent'],                        // tableau de bord de l'agent
    'aide'          => ['pilote', 'editeur', 'agent'],   // mode d'emploi, nouveautés, recherche
    'agenda'        => ['pilote', 'editeur', 'agent'],   // agenda, fiches concert, périodes d'activité, publication des concerts
    'annuaire'      => ['pilote', 'editeur', 'agent'],
    'depots'        => ['pilote', 'editeur', 'agent'],   // espaces médias : zones de dépôt des concerts, leurs fichiers
    'contenus'      => ['pilote', 'editeur'],            // contenus du site
    'medias'        => ['pilote', 'editeur'],            // médiathèque
    'import'        => ['pilote', 'editeur'],            // extrait de l'agence : dépôt et validation
    'communication' => ['pilote', 'editeur'],            // pilotage de la communication : calendrier éditorial, réseaux, lettre
    'site.voir'     => ['pilote', 'editeur'],            // écran « Le site » : écarts, prévisualisation
    'site.publier'  => ['pilote'],                       // publier, revenir à la publication précédente
    'journal'       => ['pilote', 'editeur'],
    'reglages'      => ['pilote'],
    'comptes'       => ['pilote'],
    'artiste.vue'   => ['pilote', 'editeur', 'artiste'],
    'artiste.note'  => ['artiste'],
];

function role_peut(?string $role, string $droit): bool
{
    return $role !== null && in_array($role, DROITS[$droit] ?? [], true);
}

/** Vrai si le rôle entre par mot de passe (l'artiste entre par un lien reçu par mail). */
function role_par_mot_de_passe(?string $role): bool
{
    return $role !== null && $role !== 'artiste' && isset(ROLES[$role]);
}
