# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02** — Branche `fearture/03-install-dev-symfony`. Étape 2 de `PLAN.md` vérifiée et close : squelette Symfony 7.4.25 `--webapp` (PHP 8.5.13, `declare(strict_types=1)` dans `src/Kernel.php`, `public/index.php`, `bin/console`), `extra.symfony.docker: false`, `compose.yaml` intact. `.env` : `DATABASE_URL` (MariaDB 11.4.14, connexion OK) et `MAILER_DSN=smtp://mailer:1025` ; `APP_SECRET` de dev dans `.env.dev`. Page d'accueil Symfony servie via Nginx → php-fpm sur :8000. Linters OK, aucun test. Prochaine étape : étape 3 (installation des bundles).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (vérifié 2026-12-02)
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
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
