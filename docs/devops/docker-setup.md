# Stack Docker de développement

Document rédigé à l'étape 12 de `PLAN.md` (2026-12-07), à partir de `compose.yaml`, `docker/` et de la configuration Symfony de la branche `feature/12-qualite`.

Hôte visé : WSL2 sous Windows 11. Le projet doit rester dans le système de fichiers Linux (`/home/...`), jamais sous `/mnt/c/...` (performances et droits).

Toutes les commandes PHP, Composer, Symfony Console et PHPUnit s'exécutent dans le conteneur `php` : `docker compose exec php ...`.

## 1. Services

Fichier : `compose.yaml` (nom de projet `instruments-oriental`). Validation : `docker compose config --quiet`.

| Service | Image | Port hôte | Rôle |
|---|---|---|---|
| `nginx` | `nginx:1.27-alpine` | `127.0.0.1:8000` → 80 | Sert `public/` et transmet `index.php` à `php:9000` |
| `php` | construite depuis `docker/php/Dockerfile` (`php:8.5-fpm`) | aucun (9000 interne) | PHP-FPM, Composer, console, PHPUnit |
| `database` | `mariadb:11.4` | `127.0.0.1:3306` → 3306 | Base `app` et base de test `app_test`, volume `database_data` |
| `phpmyadmin` | `phpmyadmin:5` | `127.0.0.1:8080` → 80 | Administration de la base |
| `mailer` | `axllent/mailpit:v1.34.0` | `127.0.0.1:8025` → 8025 | Interface des e-mails capturés (SMTP `1025` non publié, joignable sur `mailer:1025`) |

Points d'attention :
- `php` monte le dépôt en lecture-écriture (`./:/var/www/html`) ; `nginx` le monte en lecture seule.
- `php` attend que `database` soit `healthy` (healthcheck `healthcheck.sh --connect --innodb_initialized`).
- Tous les ports sont publiés sur `127.0.0.1` uniquement (jamais sur `0.0.0.0`) : la stack n'est pas joignable depuis le réseau local. Le navigateur Windows y accède via `localhost` grâce au relais de WSL2 (vérifié avec `Invoke-WebRequest http://localhost:8000`).
- phpMyAdmin se connecte automatiquement avec le compte applicatif `DOCKER_DB_USER` / `DOCKER_DB_PASSWORD` (`app` par défaut), plus en root. Pour l'administration (création de bases, droits), se connecter manuellement en `root` (déconnexion puis saisie du mot de passe root).
- L'image Mailpit est épinglée en `v1.34.0` (version en place lors de l'audit de l'étape 12 ; une mise à jour se fait en changeant le tag).

## 2. Variables `DOCKER_*`

Les variables de `compose.yaml` portent le préfixe `DOCKER_` pour ne pas entrer en conflit avec le `.env` de Symfony. Elles ont des valeurs de dev par défaut et peuvent être surchargées par l'environnement ou par un fichier `.env.local` (non versionné).

| Variable | Valeur par défaut | Usage |
|---|---|---|
| `DOCKER_UID` | `1000` | UID de l'utilisateur du conteneur `php` (build arg) |
| `DOCKER_GID` | `1000` | GID de l'utilisateur du conteneur `php` (build arg) |
| `DOCKER_DB_NAME` | `app` | Base principale (`MARIADB_DATABASE`) ; la base de test s'appelle `<nom>_test` |
| `DOCKER_DB_USER` | `app` | Utilisateur applicatif (`MARIADB_USER`) |
| `DOCKER_DB_PASSWORD` | `app_dev_password` | Mot de passe de l'utilisateur applicatif |
| `DOCKER_DB_ROOT_PASSWORD` | `root_dev_password` | Mot de passe root (connexion manuelle ; phpMyAdmin n'est plus connecté en root) |

Le `DATABASE_URL` de `.env` reste écrit en dur avec les valeurs par défaut : `mysql://app:app_dev_password@database:3306/app?serverVersion=11.4.14-MariaDB&charset=utf8mb4`. Si l'on change `DOCKER_DB_USER` ou `DOCKER_DB_PASSWORD`, il faut aussi adapter `DATABASE_URL` dans `.env.local`.

Le conteneur `php` tourne avec l'utilisateur `UID:GID` (`USER` du Dockerfile) pour que les fichiers créés appartiennent à l'utilisateur WSL. Vérifier les valeurs avec `id -u` et `id -g`, puis les passer avant le build si elles diffèrent de 1000 :

```bash
DOCKER_UID=$(id -u) DOCKER_GID=$(id -g) docker compose up -d --build
```

## 3. Fichiers de configuration

### `docker/php/`
- `Dockerfile` : image `php:8.5-fpm`, extensions `intl`, `pdo_mysql`, `zip`, `gd` (avec WebP, JPEG, FreeType pour LiipImagine), Composer copié depuis `composer:2`. Opcache est intégré au cœur de PHP 8.5 (rien à installer). PCOV (installé via PECL) fournit la couverture de code. Port 9000 exposé, commande `php-fpm`.
- `php.ini` (copié dans `zz-dev.ini`) : fuseau `Europe/Brussels`, `memory_limit = 512M`, `upload_max_filesize = 8M`, `post_max_size = 10M`, `max_file_uploads = 10`, `display_errors = On`, opcache avec `validate_timestamps = 1` (rechargement à chaque requête), `pcov.enabled = 0` (couverture désactivée par défaut).

### `docker/nginx/default.conf`
- Racine `/var/www/html/public`, repli de chaque requête sur `/index.php` sauf pour les fichiers statiques existants (dont `/uploads/products/`).
- Seul `index.php` est transmis à PHP-FPM (`fastcgi_pass php:9000`). Tout autre `.php` renvoie 404 ; les fichiers cachés (sauf `.well-known`) sont refusés.
- `server_tokens off` (version de nginx masquée), `client_max_body_size 10M`, en-têtes `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`. Aucune CSP à ce stade.

### `docker/mariadb/initdb/01-test-database.sh`
- Crée la base `<DOCKER_DB_NAME>_test` (soit `app_test`) en utf8mb4 et accorde à l'utilisateur applicatif les droits sur le motif `app\_test%` (couvre aussi les variantes ParaTest). Aucun droit sur les autres bases.
- Ce script n'est exécuté **qu'au premier démarrage d'un volume vide**. Sur un volume existant, appliquer le même SQL à la main (voir section 7).

## 4. Premier démarrage

Depuis la racine du dépôt, sur l'hôte WSL :

```bash
# 1. Construire et démarrer la stack (5 services)
docker compose up -d --build
docker compose ps                     # database : healthy ; autres : running

# 2. Installer les dépendances PHP (absentes du dépôt : /vendor/ est ignoré)
docker compose exec php composer install

# 3. Appliquer les migrations
docker compose exec php php bin/console doctrine:migrations:migrate -n

# 4. Charger les données de démo (Foundry)
docker compose exec php php bin/console doctrine:fixtures:load -n
```

Accès :

| Interface | URL | Remarque |
|---|---|---|
| Site | <http://localhost:8000> | Catalogue : `/catalogue` ; connexion : `/connexion` |
| Back-office | <http://localhost:8000/admin> | Compte `ROLE_ADMIN` requis |
| phpMyAdmin | <http://localhost:8080> | Serveur `database` ; connexion automatique avec le compte `app` ; `root` par connexion manuelle |
| Mailpit | <http://localhost:8025> | Confirmations de commande reçues après un paiement factice |

### Comptes de démo (dev uniquement)

Créés par `AppStory` lors de `doctrine:fixtures:load` :

| Rôle | E-mail | Mot de passe |
|---|---|---|
| `ROLE_ADMIN` | `admin@instruments-oriental.test` | `password` |
| `ROLE_USER` | `client@instruments-oriental.test` | `password` |

Le mot de passe `password` n'est valable **qu'en dev**. Ne jamais charger les fixtures en préproduction ou en production, et ne jamais reprendre ce mot de passe hors démo.

## 5. Variables applicatives

Définies dans `.env` (commun), `.env.dev` et `.env.test` (par environnement). Les surcharges locales vont dans `.env.local` ou `.env.dev.local`, non versionnés. Les variables réelles de l'environnement priment sur les fichiers.

| Variable | Valeur dans le dépôt | Rôle |
|---|---|---|
| `APP_ENV` | `dev` (`.env`), `test` (PHPUnit) | Environnement Symfony |
| `APP_SECRET` | `dev_secret_non_sensible_a_remplacer_en_prod` (`.env.dev`), valeur propre en test | Secret applicatif (CSRF, signatures) |
| `DATABASE_URL` | `mysql://app:…@database:3306/app?serverVersion=11.4.14-MariaDB…` | Connexion Doctrine ; en test, suffixe `_test` ajouté automatiquement |
| `MAILER_DSN` | `smtp://mailer:1025` (`.env`), `null://null` (test) | Transport SMTP vers Mailpit |
| `MAILER_FROM` | `Instruments Oriental <commandes@instruments-oriental.test>` | Expéditeur des e-mails transactionnels |
| `PAYMENT_GATEWAY` | `fake` (`.env.dev`, `.env.test`), **absente de `.env`** | Passerelle de paiement active. Sans valeur, le paiement échoue explicitement. Valeurs acceptées : `fake`. Ne pas la définir en production tant qu'aucune passerelle réelle n'existe (ADR 0006). |
| `MESSENGER_TRANSPORT_DSN` | `doctrine://default?auto_setup=0` | Transport `async` déclaré ; aucun message de l'application n'y est routé, donc aucun worker à lancer |
| `DEFAULT_URI` | `http://localhost` | URL utilisée hors requête HTTP (commandes console) |

## 6. Commandes utiles

Toutes les commandes passent par le conteneur `php`.

```bash
# Cycle de vie de la stack
docker compose up -d --build                 # construire et démarrer
docker compose down                          # arrêter (données de la base conservées)
docker compose down -v                       # arrêter ET supprimer le volume de la base (destructif)
docker compose logs -f php nginx             # suivre les journaux

# Lint
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/

# Base de données et migrations
docker compose exec php php bin/console make:migration
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console doctrine:fixtures:load -n     # réinitialise les données de démo

# Workflow de commande
docker compose exec php php bin/console workflow:dump order_process   # graphe au format DOT
docker compose exec php php bin/console debug:config framework workflows

# Dépendances
docker compose exec php composer require <paquet>
docker compose exec php composer validate

# Tests
docker compose exec php php bin/phpunit
docker compose exec php php bin/phpunit tests/Integration/PaymentServiceTest.php
docker compose exec php php bin/phpunit --filter nomDeLaMethode
```

## 7. Tests et base `app_test`

### Couverture de code (PCOV)

PCOV est installé mais désactivé par défaut pour ne pas ralentir les tests. À activer ponctuellement :

```bash
docker compose exec php php -d pcov.enabled=1 bin/phpunit --coverage-text
```

Relevé du 2026-12-07 : 89,79 % des lignes au global, 88,29 % pour `src/Service`, 100 % pour `src/Payment` (5 lignes exécutables).

- En environnement `test`, Doctrine ajoute le suffixe `_test` au nom de la base (`config/packages/doctrine.yaml`) : la base utilisée est `app_test`.
- Les tests fonctionnels et d'intégration réinitialisent la base avec Foundry (`ResetDatabase`) ; il n'y a rien à charger à la main, mais la base `app_test` doit exister.

Si la base `app_test` manque (volume déjà existant au moment où le script `initdb` a été ajouté), créer la base et les droits avec le compte root. Commande vérifiée sur la stack de dev : elle est idempotente.

```bash
docker compose exec database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS \`app_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON \`app\\_test%\`.* TO \`app\`@\`%\`; FLUSH PRIVILEGES;"'
```

Si `DOCKER_DB_USER` a été modifié, remplacer `app` par la valeur choisie.

## 8. Dépannage

| Symptôme | Cause probable | Action |
|---|---|---|
| Fichiers créés dans le conteneur appartenant à `root` ou non modifiables depuis WSL | UID/GID du conteneur différent de l'utilisateur WSL | Vérifier `id -u` et `id -g`, puis reconstruire avec `DOCKER_UID=$(id -u) DOCKER_GID=$(id -g) docker compose up -d --build` |
| Erreur de permission sur `var/` ou fichiers non modifiables depuis WSL | Dossier créé avec un autre UID (souvent après un `up` lancé avec un autre utilisateur) | Vérifier `id -u`, reconstruire avec `DOCKER_UID` et `DOCKER_GID` ; si `var/` reste verrouillé, le supprimer depuis l'hôte (régénéré au prochain appel de la console) |
| Erreur « base de test inexistante » ou `Access denied` sur `app_test` | Le script `initdb` ne s'exécute que sur un volume vide | Appliquer la commande de la section 7 |
| Page 502 Bad Gateway sur `:8000` | `php-fpm` n'a pas démarré ou `nginx` ne joint pas `php:9000` | `docker compose logs php nginx` ; `docker compose up -d --build` |
| Fichier statique ou image introuvable | Seuls les fichiers existants de `public/` sont servis directement ; le reste passe par `index.php` | Vérifier la présence du fichier dans `public/uploads/products/` |
| Erreur de connexion à la base au démarrage de `php` | MariaDB pas encore `healthy` | Attendre le healthcheck (`docker compose ps`) |
| Modifications de configuration ignorées | Cache Symfony | `docker compose exec php php bin/console cache:clear` |
| « Too many requests » à l'inscription ou à la connexion | Limiteurs : inscription 5 par heure et par IP, connexion 5 tentatives par 15 minutes | Attendre l'expiration, ou vider le pool de cache utilisé par défaut par les limiteurs : `docker compose exec php php bin/console cache:pool:clear cache.app` |
| Erreur « environment variable not found: PAYMENT_GATEWAY » ou passerelle inconnue | `PAYMENT_GATEWAY` absente ou différente de `fake` | Vérifier `.env.local` ; en dev, `fake` est défini par `.env.dev` et `.env.test` |
| Aucun e-mail dans Mailpit | `MAILER_DSN` incorrect, ou paiement non validé | Vérifier `MAILER_DSN=smtp://mailer:1025` et les journaux (`docker compose logs php`) |
| Port `8000`, `8025`, `8080` ou `3306` déjà utilisé | Autre service sur l'hôte | Modifier le port côté hôte dans `compose.yaml` (en gardant le préfixe `127.0.0.1:`) |
