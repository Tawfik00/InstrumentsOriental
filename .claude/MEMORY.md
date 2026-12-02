# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-02 12:16** — Branche `feature/06-catalogue`. Étape 6 de `PLAN.md` vérifiée et close : layout, accueil (4 nouveautés), `/catalogue` paginé (9 par page), `/catalogue/{slug}`, `/produit/{uuid}` (404 si inactif), filtre Twig `price` (centimes → « 1 580,00 € »), LiipImagine (`product_thumb`, `product_detail`, driver GD). Aucun test PHPUnit encore. Prochaine étape : étape 7 de `PLAN.md` (authentification) — puis audit `auditeur-securite` obligatoire.

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (vérifié 2026-12-02)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, Workflow, fixtures + Foundry) — agent `dev-symfony` (vérifié 2026-12-02)
- [x] Concevoir et créer le modèle de données (entités, enum, migration initiale) — `architecte` → `dev-symfony` → `migrations` (vérifié 2026-12-02)
- [x] Données de démo (factories + story Foundry, images) — agent `testeur` (vérifié 2026-12-02)
- [x] Catalogue public (layout, liste, détail, miniatures) — agent `dev-symfony` (vérifié 2026-12-02)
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
- Identifiants : UUIDv7 (type Doctrine `uuid`, `BINARY(16)` sur MariaDB) sur **toutes** les entités, générés au constructeur ; tables au pluriel (`users`, `categories`, `products`, `orders`, `order_items`) — ADR 0001 (2026-12-02).
- Catégorisation : entité `Category` (name et slug uniques, position) éditable dans EasyAdmin, `Product` → ManyToOne obligatoire, `onDelete RESTRICT` ; démo Cordes / Vents / Percussions — choix humain, détails ADR 0002 (2026-12-02).
- Statut de commande : `Order::$status` typé `OrderStatus` (`VARCHAR(20)`, `enumType`), marking store `method` / `property: status` (supporté nativement en 7.4) ; `setStatus()` public `@internal`, réservé au workflow — ADR 0003 (2026-12-02).
- Modèle : `Product` avec `stock`, `isActive` (retrait sans suppression), `updatedAt` (exigé par Vich) ; `Order.totalInCents` stocké, recalculé par `Order::addItem()` ; `OrderItem` `readOnly`, snapshot + lien `product` `SET NULL` ; `orders.user_id` obligatoire `RESTRICT` — `docs/architecture/database-schema.md` (2026-12-02).
- Commande : `user` obligatoire (pas de commande invité) et pas d'adresse de livraison ni de frais de port pour l'instant — choix humain (2026-12-02).
- Données de démo : commandes de démo uniquement au statut `cart` tant que le workflow `order_process` n'est pas configuré ; images sources versionnées dans `fixtures/images/` (2026-12-02).
- Photos de démo : vraies photos libres de Wikimedia Commons (CC0 / CC BY-SA) au format 1200x900, sources et licences dans `fixtures/images/CREDITS.md` ; garder les mêmes noms de fichiers pour en changer (2026-12-02).

## Points ouverts

- Traduction en arabe : écriture de droite à gauche (RTL) à prévoir dans les gabarits Twig et la feuille de style le moment venu (étape « Plus tard » de `PLAN.md`).
- `README.md` : la ligne `[VOTRE CHOIX]` subsiste sous la liste des instruments (à retirer par l'humain).
- Base de test `app_test` : l'utilisateur `app` n'a des droits que sur `app` — accorder les droits ou passer par `.env.test.local` (à trancher à l'étape des tests). `OrderItemFactory` non exercée par la story : à couvrir dans les premiers tests.
- Port 3306 publié sur l'hôte et image `axllent/mailpit:latest` non épinglée : à confirmer ou resserrer.
- Branches numérotées avec un cran d'avance sur `PLAN.md` (`feature/04-install-bundles` = étape 3) : se fier au numéro d'étape du plan.
- Catalogue : image de repli `assets/images/placeholder.svg` non vérifiée de bout en bout (aucun produit sans image en démo) ; `console.log` d'origine dans `assets/app.js` à retirer.
- Nommage des branches : éviter accents et tiret long (`feature/05—Données-de-démo`) — préférer `feature/NN-nom-simple`.
- Schéma : noms et descriptions de produits monolingues (traduction EN / AR à prévoir).
- Crédits photos : les licences CC BY-SA demandent de citer auteur et licence là où les images sont diffusées — prévoir une page « Crédits » (ou un lien en pied de page) reprenant `fixtures/images/CREDITS.md` avant la préproduction.
