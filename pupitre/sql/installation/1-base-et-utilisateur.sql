-- Pupitre : création de la base et de l'utilisateur MySQL.
-- À lancer avec un compte administrateur (root, phpMyAdmin ou client mysql). Rejouable :
-- la base n'est pas écrasée ; le mot de passe du compte est remis à la valeur donnée.
--
-- Avant de lancer : remplacer MOT_DE_PASSE_A_CHOISIR (par exemple : openssl rand -hex 24),
-- puis reporter base, utilisateur et mot de passe dans pupitre/.env (BD_NOM, BD_UTILISATEUR,
-- BD_MOT_DE_PASSE). Le mot de passe réel n'est jamais commité.
--
-- Le plugin d'authentification est nommé EXPLICITEMENT : MySQL 8.4 a désactivé
-- mysql_native_password, et un compte créé sans plugin sur un serveur plus ancien y est ensuite
-- refusé, ou coupé sans message (vécu sur le conteneur mutualisé, 17/09 et 30/11/2026).
--
-- Nom de base : `pupitre_pierre-bleuse` (conteneur mutualisé de préproduction). Sur le MAMP de cet
-- ordinateur, la base s'appelle `pupitre` et l'utilisateur est 'pupitre'@'127.0.0.1' :
-- adapter les trois noms ci-dessous si l'on recrée ce poste à l'identique.
-- Origine : '%' convient à un MySQL qui n'est pas exposé hors du serveur ; sur le conteneur
-- mutualisé, 'pupitre'@'172.%' (le conteneur web s'y présente en 172.x, renuméroté depuis septembre).

CREATE USER IF NOT EXISTS 'pupitre'@'%';
ALTER USER 'pupitre'@'%' IDENTIFIED WITH caching_sha2_password BY 'MOT_DE_PASSE_A_CHOISIR';

CREATE DATABASE IF NOT EXISTS `pupitre_pierre-bleuse`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- tous les droits sur SA base, et seulement elle : Pupitre crée, modifie et supprime ses tables
-- lui-même (migrations, sauvegardes, restauration)
GRANT ALL PRIVILEGES ON `pupitre_pierre-bleuse`.* TO 'pupitre'@'%';

FLUSH PRIVILEGES;

-- Contrôle : USAGE ON *.* et ALL PRIVILEGES ON `pupitre_pierre-bleuse`.*
SHOW GRANTS FOR 'pupitre'@'%';
