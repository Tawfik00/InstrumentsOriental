# Étape 1 : stack Docker de dev

- **Date** : 2026-11-30 16:02
- **Branche** : fearture/02-docker-with-devops

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Brief de `devops`, contrôle de `docker compose ps`, lancement de `verificateur`, mise à jour de `PLAN.md` et `.claude/MEMORY.md`, rédaction de la fiche |
| devops | sonnet | Création de `compose.yaml`, `docker/` et ajout à `.gitignore` ; build et démarrage de la stack, vérifications réelles : réussi |
| verificateur | haiku | Partie Docker : OK ; partie Symfony (PHPUnit, lints) : non exécutable, squelette absent |

**Échecs et reprises** : premier build de `devops` en échec, car `docker-php-ext-install opcache` est impossible sous PHP 8.5, où opcache est intégré au cœur. L'agent a corrigé lui-même (retrait de la ligne et commentaire dans le Dockerfile), sans changer de niveau.

## Fichier(s) modifié(s)

- `compose.yaml` — créé
- `docker/php/Dockerfile` — créé
- `docker/php/php.ini` — créé
- `docker/nginx/default.conf` — créé
- `.gitignore` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-11-30_16-02_Etape-1-stack-Docker-de-dev.md` — créé

## Résumé des changements

- `compose.yaml` (projet `instruments-oriental`), 5 services :
  - `nginx` (1.27-alpine, port 8000, dépôt monté en lecture seule) ;
  - `php` (build local, bind mount vers `/var/www/html`) ;
  - `database` (mariadb:11.4, volume `database_data`, healthcheck, port 3306) ;
  - `phpmyadmin` (port 8080) ;
  - `mailer` (Mailpit, interface sur 8025, SMTP interne `mailer:1025`).
- Variables `DOCKER_*` avec valeurs de dev par défaut, sans conflit avec le futur `.env` de Symfony.
- `docker/php/Dockerfile` : php:8.5-fpm (8.5.13), extensions `intl`, `pdo_mysql`, `zip`, `gd` (freetype, jpeg, webp), Composer 2.11.3, utilisateur non root `app` (UID/GID 1000 en arguments de build).
- `docker/php/php.ini` : fuseau Europe/Brussels, uploads 8 Mo / POST 10 Mo, opcache de dev.
- `docker/nginx/default.conf` : racine `public/`, front controller Symfony (seul `index.php` transmis à php-fpm), dotfiles refusés, `client_max_body_size 10M`.
- `.gitignore` : ajout de `/compose.override.yaml`.
- `PLAN.md` : étape 1 cochée.

## Raison

Étape 1 de `PLAN.md` : la stack doit exister avant de générer le squelette Symfony dans le conteneur `php` (étape 2).

## Vérification

- **Partie Docker : OK** (`verificateur`).
  - `docker compose config -q` réussit.
  - 5 services Up ; `database` et `mailer` sont healthy.
  - PHP 8.5.13 avec les extensions attendues ; `uid=1000(app)` ; `nginx -t` réussit.
  - HTTP : 8000 → 404 de Nginx (attendu sans `public/index.php`), 8080 → 200, 8025 → 200.
- **Partie Symfony : non exécutable** (squelette absent), à revérifier dès l'étape 2. La liaison Nginx → php-fpm n'est pas encore testée.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire » (stack cochée), « Décisions » (conventions Docker), « Points ouverts » (pièges de l'étape 2, base `app_test`, port 3306 et Mailpit non épinglé).

## Message de commit proposé

```
feat: ajouter la stack Docker de dev (nginx, php 8.5-fpm, MariaDB 11.4, phpMyAdmin, Mailpit)
```
