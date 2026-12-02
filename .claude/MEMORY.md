# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02** — Branche `feature/04-install-bundles`. Étape 3 de `PLAN.md` vérifiée et close : bundles installés (Vich 3.0, Liip 2.19, EasyAdmin 5.10, UX Twig/Live 3.8, Turbo 3.8, Workflow 7.4 ; dev : fixtures 4.3, Foundry 2.17). Vich et Liip enregistrés à la main (pas de recette Flex), `vich_uploader.yaml` minimal sans mapping, `workflow.yaml` vide, aucun Dashboard EasyAdmin. Fichiers de recette `src/DataFixtures/AppFixtures.php` et `src/Story/AppStory.php` conservés. Linters et cache OK, aucun test. Prochaine étape : étape 4 (modèle de données, agent `architecte` puis `dev-symfony`).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (vérifié 2026-12-02)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, Workflow, fixtures + Foundry) — agent `dev-symfony` (vérifié 2026-12-02)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **instruments de musique orientaux** — oud, qanûn, ney, derbouka, daf / bendir, riq, duduk (source : `README.md`, 2026-11-30).
- Public cible : passionnés de musique et acheteurs d'instruments orientaux d'exception (source : `README.md`, 2026-11-30).
- Langues de la future traduction : anglais et arabe (source : `README.md`, 2026-11-30).
- Stack Docker : variables de `compose.yaml` préfixées `DOCKER_` (`DOCKER_UID`, `DOCKER_GID`, `DOCKER_DB_NAME`, `DOCKER_DB_USER`, `DOCKER_DB_PASSWORD`, `DOCKER_DB_ROOT_PASSWORD`), avec valeurs de dev par défaut, pour ne pas entrer en conflit avec le `.env` de Symfony ; conteneur `php` exécuté en utilisateur non root aligné sur l'UID WSL ; opcache intégré au cœur de PHP 8.5 (pas de `docker-php-ext-install opcache`) (2026-11-30).

## Points ouverts

- Catégorisation du catalogue (entité catégorie / type d'instrument : cordes, vents, percussions ?) : **à décider** à l'étape 4 (agent `architecte`) — ne pas inventer.
- Traduction en arabe : écriture de droite à gauche (RTL) à prévoir dans les gabarits Twig et la feuille de style le moment venu (étape « Plus tard » de `PLAN.md`).
- `README.md` : la ligne `[VOTRE CHOIX]` subsiste sous la liste des instruments (à retirer par l'humain).
- Base de test `app_test` : l'utilisateur `app` n'a des droits que sur `app` — accorder les droits ou passer par `.env.test.local` (à trancher à l'étape des tests).
- Port 3306 publié sur l'hôte et image `axllent/mailpit:latest` non épinglée : à confirmer ou resserrer.
- Branches numérotées avec un cran d'avance sur `PLAN.md` (`feature/04-install-bundles` = étape 3) : se fier au numéro d'étape du plan.
