# Intégration continue (GitHub Actions)

La CI joue le rôle d'environnement de **préproduction logicielle** : à chaque changement, elle installe le projet à neuf, contrôle la qualité, applique les migrations sur une base éphémère et lance les tests. Elle ne déploie rien (le déploiement sur le VPS relève de `docs/devops/vps-preprod.md`).

Fichier : `.github/workflows/ci.yml` (un seul job, `qualite-et-tests`).

## Déclencheurs et garde-fous

- `push` sur toutes les branches, et `pull_request` vers `main`.
- `concurrency` : une nouvelle exécution annule l'exécution en cours de la même référence (branche ou PR).
- `permissions: contents: read` : le jeton du workflow ne peut que lire le dépôt.
- Actions épinglées sur une version majeure : `actions/checkout@v4`, `actions/cache@v4`, `shivammathur/setup-php@v2`.
- Délai maximal : 20 minutes.

## Environnement

- `ubuntu-latest`, PHP **8.5** via `setup-php` (version stable gérée), extensions alignées sur `docker/php/Dockerfile` : `intl`, `pdo_mysql`, `gd`, `zip` (plus `ctype`, `iconv`, `mbstring`), `coverage: none`, Composer 2. Aucun Node.js.
- Service `mariadb:11.4` avec healthcheck (`healthcheck.sh`), base `app`, utilisateur `app`.
- `DATABASE_URL` est défini dans l'environnement du job (`127.0.0.1:3306`, `serverVersion=11.4.14-MariaDB` comme `.env`). En env `test`, Doctrine ajoute le suffixe `_test` : la base réellement utilisée est `app_test`.
- Le service MariaDB n'exécute pas `docker/mariadb/initdb/` : une étape accorde à `app` les droits sur `app\_test%` avec le compte root, comme le fait le script en local.
- Secrets : aucun secret réel. Les mots de passe de la base sont des valeurs jetables propres au job. `APP_SECRET` vient de `.env.test` (tests) et `.env.dev` (warmup dev), `PAYMENT_GATEWAY` et `MAILER_DSN` de `.env.test`. Ne jamais ajouter de secret de préproduction ou de production dans ce fichier.
- Cache Composer clé sur `composer.lock`.

## Étapes (dans l'ordre)

| Étape | Commande | Ce qu'un échec signifie |
|-------|----------|-------------------------|
| Validation Composer | `composer validate --no-check-publish` | `composer.json` invalide ou `composer.lock` désynchronisé (l'absence de `name` / `description` est tolérée) |
| Installation | `composer install --no-interaction --no-progress --prefer-dist` | dépendance introuvable, incompatibilité PHP, échec d'un auto-script (`importmap:install`, nécessite le réseau) |
| Audit Composer | `composer audit` | faille connue dans une dépendance : mettre à jour le paquet |
| Audit AssetMapper | `php bin/console importmap:audit` | faille connue dans un paquet JavaScript de l'importmap |
| Lints | `lint:container`, `lint:twig templates/`, `lint:yaml config/ --parse-tags` | injection de dépendances incohérente, syntaxe Twig ou YAML invalide |
| Traductions | `debug:translation <fr\|en\|ar> --only-missing --domain=<messages\|validators\|emails>` | clé utilisée dans le code (Twig, PHP) mais absente d'un catalogue (code 65) : l'ajouter dans les trois langues |
| Cache de dev | `cache:warmup --env=dev` | requis par PHPStan (`var/cache/dev/App_KernelDevDebugContainer.xml`) |
| PHPStan | `composer phpstan` | erreur de typage (niveau 6) |
| Style | `composer cs:check` | fichier non conforme : corriger avec `composer cs:fix` |
| Droits base de test | script PDO en root | service MariaDB indisponible |
| Base et migrations | `doctrine:database:create --if-not-exists --env=test`, `doctrine:migrations:migrate -n --env=test` | migration invalide sur une base vide |
| Schéma | `doctrine:schema:validate --env=test` | mapping des entités et migrations non synchronisés : une migration manque |
| Tests | `php bin/phpunit` | test en échec, ou dépréciation / notice / warning (`failOn*` actifs dans `phpunit.dist.xml`) |

## Lire un échec

1. Onglet **Actions** du dépôt, ouvrir l'exécution rouge, puis l'étape marquée d'une croix : la sortie est celle de la commande.
2. Identifier l'étape dans le tableau ci-dessus et reproduire en local (section suivante).
3. Corriger, pousser : la nouvelle exécution annule l'ancienne.

## Reproduire en local

Dans la stack Docker (`docker compose up -d`), exécuter dans le conteneur `php` :

```bash
docker compose exec php composer validate --no-check-publish
docker compose exec php composer audit
docker compose exec php php bin/console importmap:audit
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/
docker compose exec php php bin/console lint:yaml config/ --parse-tags
for l in fr en ar; do for d in messages validators emails; do
  docker compose exec php php bin/console debug:translation "$l" --only-missing --domain="$d"
done; done
docker compose exec php php bin/console cache:warmup --env=dev
docker compose exec php composer phpstan
docker compose exec php composer cs:check
docker compose exec php php bin/phpunit
```

Migrations sur une base vierge **sans toucher aux bases de dev et de test habituelles** : utiliser une base jetable (ici `ci`, soit `ci_test` en env test) avec le compte root de MariaDB pour les droits.

```bash
docker compose exec database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "GRANT ALL PRIVILEGES ON \`ci\\_test%\`.* TO \"app\"@\"%\"; FLUSH PRIVILEGES;"'
DU='mysql://app:app_dev_password@database:3306/ci?serverVersion=11.4.14-MariaDB&charset=utf8mb4'
docker compose exec -e DATABASE_URL="$DU" php php bin/console doctrine:database:create --if-not-exists --env=test
docker compose exec -e DATABASE_URL="$DU" php php bin/console doctrine:migrations:migrate -n --env=test
docker compose exec -e DATABASE_URL="$DU" php php bin/console doctrine:schema:validate --env=test
# nettoyage : supprime uniquement la base jetable ci_test
docker compose exec database sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -e "DROP DATABASE ci_test;"'
```

Valider la syntaxe du workflow (sans pousser) :

```bash
docker run --rm -v "$PWD:/repo" -w /repo rhysd/actionlint:latest
```

## Limites connues

- Le contrôle des traductions n'examine que les domaines `messages` (fichiers `messages+intl-icu.*`, le suffixe ICU est ignoré dans le nom du domaine), `validators` et `emails`, pour `fr`, `en` et `ar` ; EasyAdmin (back-office en français) est volontairement exclu. Il détecte les clés **utilisées dans le code** et absentes d'un catalogue ; il ne compare pas les catalogues entre eux et ne voit pas les clés construites dynamiquement (par exemple `order.status.*`) : une clé présente en `fr` mais oubliée en `en` / `ar` n'est signalée que si elle est référencée littéralement. Une clé absente d'un catalogue est signalée `missing` même si le repli `fr` la fournit.

- La CI ne construit pas l'image `docker/php` : elle utilise PHP 8.5 de `setup-php`. Une divergence de version mineure ou d'extension avec l'image de dev reste possible (alternative si `setup-php` posait problème : construire `docker/php` dans le job).
- Pas de couverture de code en CI (`coverage: none`) ; PCOV reste réservé au poste local.
- Pas de déploiement automatique ; la protection de branche exigeant ce job vert avant fusion se règle dans les paramètres GitHub du dépôt.
