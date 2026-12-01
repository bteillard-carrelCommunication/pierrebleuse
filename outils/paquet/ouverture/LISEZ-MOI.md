# OUVERTURE : à ne rien déposer avant

Ces trois fichiers servent le jour où le nouveau site REMPLACE l'ancien WordPress sur `www.pierrebleuse.com`.
Ils ne sont pas dans `A_DEPOSER/` exprès : les poser trop tôt enverrait des visiteurs et des robots vers un site
qui n'est pas prêt.

| Fichier | Où le poser | Rôle |
|---|---|---|
| `htaccess-redirections.txt` | racine du site, renommé en `.htaccess` | redirige les anciennes adresses WordPress (301) |
| `robots.txt` | racine du site | autorise les robots, sauf `/pupitre/` et `/apercu/` ; annonce le plan du site |
| `sitemap.xml` | racine du site | liste les 6 pages du site |

Le détail, les conditions et la marche à suivre sont dans le LISEZ-MOI du paquet, § 7.
Adresses supposées : `https://www.pierrebleuse.com/` (celle de l'ancien site). À corriger si l'adresse publique change.
