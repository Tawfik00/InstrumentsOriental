# Plan pour bien débuter

[Retour à l'accueil](README.md)

Feuille de route conseillée par Claude pour faire avancer le projet, de la stack Docker jusqu'à la préproduction.
Chaque étape indique l'agent à utiliser (voir `.claude/models.md`) et se termine par un passage de `verificateur`.

> **Méthode conseillée pour chaque étape**
> 1. Créer une branche dédiée (ex. : `feature/03-docker`) — Claude ne crée ni branche ni commit.
> 2. `/clear` avant de commencer : une étape = une conversation propre.
> 3. Pour une étape structurante, passer en mode plan (`Shift+Tab`) ou demander l'agent `architecte` avant de coder.
> 4. Terminer par `verificateur`, relire le `git diff`, puis committer soi-même.
> 5. Vérifier qu'une note a bien été ajoutée dans `documentation-dev/` et que `.claude/MEMORY.md` est à jour.

---

## Étape 0 — Décisions et préalables

Ces choix bloquaient la suite du projet (modèle de données, fixtures, textes) : **tranchés le 2026-11-30** dans le `README.md`.

- [x] Choisir la **famille d'instruments** : instruments orientaux (oud, qanûn, ney, derbouka, daf / bendir, riq, duduk).
- [x] Définir le **public cible** : passionnés de musique et acheteurs d'instruments orientaux d'exception.
- [x] Lister les **langues étrangères** de la future traduction : anglais, arabe.
- [x] Reporter ces décisions dans `.claude/MEMORY.md` (section « Décisions », 2026-11-30).
- [x] Ajouter un `.gitattributes` (fins de ligne LF).
- [x] Mettre à jour le « Point de reprise » de `.claude/MEMORY.md` (fait le 2026-11-30, branche `fearture/01-claude-first-tests`).

## Étape 1 — Stack Docker de dev

**Agent :** `devops` (Sonnet)

- [x] `compose.yaml` avec les 5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit).
- [x] Dossier `docker/` : `Dockerfile` PHP (extensions `intl`, `pdo_mysql`, `gd` pour Liip, `zip`, Composer ; opcache est intégré à PHP 8.5), configuration Nginx.
- [x] Volumes persistants pour la base, healthcheck MariaDB.
- [x] Ports : site `8000`, phpMyAdmin `8080`, Mailpit `8025`.
- [x] Attention WSL : travailler dans le système de fichiers Linux (`/home/...`), pas dans `/mnt/c/...` (performances et droits).
- [x] Vérification : `docker compose up -d --build` puis `docker compose ps` (tous les services `healthy` / `running`) — fait le 2026-11-30 ; liaison Nginx → php-fpm à confirmer à l'étape 2.

## Étape 2 — Squelette Symfony 7.4 LTS

**Agent :** `dev-symfony` (Sonnet)

- [x] Générer le squelette `--webapp` **dans le conteneur `php`** — Symfony 7.4.25, `extra.symfony.docker: false` (aucun compose Flex concurrent).
- [x] Configurer `.env` / `.env.local` : `DATABASE_URL` (MariaDB 11.4), `MAILER_DSN` (Mailpit) — connexion MariaDB 11.4.14 vérifiée.
- [x] Vérifier que `http://localhost:8000` affiche la page d'accueil Symfony — « Welcome to Symfony! » servie via Nginx → php-fpm (statut HTTP 404 normal sans route).
- [x] Ne jamais committer `.env.local` ni de secrets — `.env.local` et la clé `prod.decrypt.private.php` ignorés.
- Vérifié le 2026-12-02 : `lint:container`, `lint:twig`, `lint:yaml` OK ; PHPUnit opérationnel (aucun test encore).

## Étape 3 — Installation des bundles

**Agent :** `dev-symfony` (Sonnet)

- [x] `vich/uploader-bundle`, `liip/imagine-bundle`
- [x] `easycorp/easyadmin-bundle` (v5)
- [x] `symfony/ux-twig-component`, `symfony/ux-live-component`, `symfony/ux-turbo`
- [x] `symfony/workflow`
- [x] En `--dev` : `doctrine/doctrine-fixtures-bundle`, `zenstruck/foundry`
- [x] Lints : `lint:container`, `lint:twig`, `lint:yaml` (via `verificateur`).
- Vérifié le 2026-12-02 : Vich 3.0, Liip 2.19, EasyAdmin 5.10, UX Twig / Live / Turbo 3.8, Workflow 7.4 ; fixtures-bundle 4.3 et Foundry 2.17 en `require-dev` ; lints OK.

## Étape 4 — Modèle de données

**Agents :** `architecte` (Opus) → `dev-symfony` → `migrations` → `verificateur`

- [x] Faire concevoir le schéma par `architecte` (et le documenter dans `docs/architecture/database-schema.md`).
- [x] Entités prévues : `User`, `Product` (et éventuellement une catégorie / un type d'instrument, à décider avec `architecte` : par exemple cordes — oud, qanûn ; vents — ney, duduk ; percussions — derbouka, daf / bendir, riq), `Order`, `OrderItem`.
- [x] Règles à respecter (CLAUDE.md §4.1) :
  - UUIDv7 pour `Product`, `Order`, `User` ;
  - montants en **centimes (`int`)**, jamais de `float` ;
  - `imageFilename` en `VARCHAR(255)`, jamais de BLOB ;
  - `OrderItem` = snapshot immuable (`productName`, `productImage`, `unitPriceInCents`).
- [x] Enum `App\Enum\OrderStatus` (BackedEnum).
- [x] Migrations uniquement (`make:migration` + `doctrine:migrations:migrate`), jamais de `schema:update --force`.
- Vérifié le 2026-12-02 : entités `User`, `Category` (choix humain, ADR 0002), `Product`, `Order`, `OrderItem` en UUIDv7 ; montants en centimes `int` ; `OrderItem` snapshot `readOnly` ; enum `OrderStatus` ; migration `Version20261202103518` appliquée, `schema:validate` OK ; ADR 0001 à 0003.

## Étape 5 — Données de démo

**Agent :** `testeur` (Sonnet) — propriétaire des factories / stories Foundry

- [x] Factories Foundry pour chaque entité, avec des données réalistes d'instruments orientaux (oud, qanûn, ney, derbouka, daf / bendir, riq, duduk), cohérentes avec un public d'acheteurs d'instruments d'exception (gamme et prix).
- [x] Story de démo + `doctrine:fixtures:load -n`.
- [x] Quelques images de démo dans `public/uploads/products/`.
- Vérifié le 2026-12-02 : 5 factories dans `src/Factory/`, `AppStory` (3 catégories, 12 produits, 4 utilisateurs, 4 paniers en `cart`), chargement rejouable ; images sources versionnées dans `fixtures/images/` (vraies photos libres de Wikimedia Commons, crédits dans `fixtures/images/CREDITS.md`) et copiées dans `public/uploads/products/`.

## Étape 6 — Catalogue (front public)

**Agent :** `dev-symfony` (Sonnet)

- [x] Layout Twig de base (AssetMapper, zéro Node.js).
- [x] Liste des produits, page détail (URL avec UUID), miniatures LiipImagine.
- [x] Contrôleurs maigres : la logique va dans des services / repositories.
- Vérifié le 2026-12-02 : routes `/`, `/catalogue` (paginé), `/catalogue/{slug}`, `/produit/{uuid}` (404 si inactif) ; filtre Twig `price` ; LiipImagine `product_thumb` / `product_detail` ; aucune requête Doctrine dans les contrôleurs. Reste : aucun test automatisé (prévu aux étapes 8 à 12).

## Étape 7 — Authentification

**Agents :** `dev-symfony` → `auditeur-securite` (Opus)

- [x] Inscription, connexion, déconnexion, rôles `ROLE_USER` / `ROLE_ADMIN`.
- [x] Protection CSRF, hachage des mots de passe, contrôle d'accès.
- Vérifié le 2026-12-02 : `/connexion`, `/deconnexion` (POST + CSRF), `/inscription`, `/compte`, `role_hierarchy`, throttling ; audit `auditeur-securite` fait (0 critique / 0 haute), corrections appliquées (limiteur d'inscription, temps constant à la connexion, en-têtes HTTP nginx). Le 403 sur `/admin` sera démontrable à l'étape 11.

## Étape 8 — Panier (Symfony UX Live)

**Agents :** `architecte` (si besoin) → `dev-symfony` → `testeur`

- [x] `App\Service\CartService` (session, paires `[productUuid => quantity]`).
- [x] `AddToCartButtonComponent` et `CartLiveComponent` (`#[AsLiveComponent]`), **aucun `fetch()` manuel**.
- [x] Tests unitaires du `CartService`.
- Vérifié le 2026-12-02 : ADR 0004 ; `CartService` en session (`[uuid => quantité]`, prix relus en base, plafonds 10 / stock et 50 lignes) ; composants Live `AddToCartButton`, `Cart` (`/panier`), `CartCounter` via `emit('cart:updated')` ; 36 tests unitaires OK. Tests de composants reportés (base `app_test`).

## Étape 9 — Commande et workflow `order_process`

**Agents :** `architecte` (Opus) → `dev-symfony` → `testeur`

- [x] `state_machine` `order_process` : `cart` → `pending_payment` → `paid` → `shipped` (+ `cancelled`, `refunded`).
- [x] Création de la commande depuis le panier, avec snapshot des `OrderItem`, dans une transaction.
- [x] Interdiction de `$order->setStatus(...)` direct : uniquement des transitions.
- [x] Vérifier avec `workflow:dump order_process`.
- Vérifié le 2026-12-02 : ADR 0005 ; `workflow:dump order_process` OK (6 places, 5 transitions) ; `CheckoutService` en `wrapInTransaction` avec snapshot via `addItem()` ; aucun `setStatus()` ; base `app_test` débloquée ; 121 tests (unitaires, intégration, fonctionnels) OK.

## Étape 10 — Paiement factice

**Agents :** `dev-symfony` → `testeur` → `auditeur-securite`

- [x] `PaymentGatewayInterface` + implémentation factice.
- [x] `FakePaymentController` avec 3 boutons : Succès (`pay`), Échec (flash + retour checkout), Abandon (`cancelled`).
- [x] `EventSubscriber` sur `workflow.order_process.completed.pay` : décrémentation du stock + email de confirmation (visible dans Mailpit).
- [x] Tests fonctionnels des 3 scénarios.
- Vérifié le 2026-12-03 : ADR 0006 ; verrous `PESSIMISTIC_WRITE` (commande puis produits), garde `pay`, e-mail envoyé après commit (Mailpit) ; audit `auditeur-securite` fait (0 critique / 0 haute, M1 corrigée : `PAYMENT_GATEWAY` explicite) ; 195 tests OK.

## Étape 11 — Back-office EasyAdmin

**Agent :** `admin-crud` (Haiku), `dev-symfony` si logique métier

- [x] Dashboard + CRUD `Product` (upload d'image via Vich), `User`, `Order` (lecture seule + transitions de workflow).
- [x] Accès réservé à `ROLE_ADMIN`.
- Vérifié le 2026-12-03 : `/admin` (anonyme 302, client 403, admin 200) ; CRUD Produits / Catégories / Utilisateurs (rôles seulement, garde-fou sur son propre `ROLE_ADMIN`) ; Commandes en lecture seule, transitions `ship` / `refund` / `cancel` en POST + CSRF via le workflow ; 219 tests OK.

## Étape 12 — Qualité, sécurité et documentation

**Agents :** `testeur`, `auditeur-securite`, `redacteur-docs`

- [x] Couverture de tests sur les parties critiques (panier, commande, paiement, stock).
- [x] Audit de sécurité complet (uploads, CSRF, contrôle d'accès, secrets).
- [x] Rédiger `docs/architecture/overview.md`, `docs/devops/docker-setup.md`, ADR dans `docs/architecture/decisions/`.
- [x] Optionnel : ajouter PHPStan et PHP-CS-Fixer (à décider et noter dans `MEMORY.md`).
- Vérifié le 2026-12-07 : 257 tests (~10 s avec DAMA), couverture 89,8 % (PCOV) ; PHPStan niveau 6 sans erreur, PHP-CS-Fixer sans écart ; audit complet (0 critique / 0 haute, M1-M3 et B1-B3 corrigés, checklist préprod dans `.claude/MEMORY.md`) ; bug du filtre par catégorie corrigé ; ADR 0001 à 0006 ; docs `overview.md` et `docker-setup.md`.

## Étape 13 — CI et préproduction

**Agents :** `auditeur-securite` → `devops` → `verificateur`

- [ ] GitHub Actions : installation, lints, migrations sur une base de test, PHPUnit à chaque push / pull request.
- [ ] Déploiement sur VPS de préproduction (`docs/devops/vps-preprod.md`).

## Plus tard

- [x] Traduction (Symfony Translation) en anglais et en arabe (décision de l'étape 0) ; l'arabe impose la prise en charge de l'écriture de droite à gauche (attribut `dir="rtl"`, styles adaptés).
- [ ] Passerelle Stripe en mode test (composant `Webhook`), derrière `PaymentGatewayInterface`.
- [ ] Expédition simulée (transition `shipped`) et remboursements (`refunded`).
- [ ] Production.

---

## Conseils d'utilisation de Claude Code

- **Une étape = une branche = une conversation.** `/clear` entre deux tâches pour économiser le contexte.
- **Planifier avant de coder** pour les étapes 4, 8, 9 et 10 : mode plan ou agent `architecte`.
- **Toujours relire le `git diff`** avant de committer : Claude ne committe jamais.
- **Toutes les commandes passent par le conteneur** : `docker compose exec php ...`.
- **Ne pas inventer** ce qui n'est pas décidé (par exemple la catégorisation du catalogue) : le noter dans `MEMORY.md` dès que c'est tranché.
- **`/code-review`** avant chaque pull request, **`/context`** si une session devient lente.
