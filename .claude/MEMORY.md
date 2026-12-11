# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-12-11 14:06** — Branche `feature/14-traduction`. Traduction de l'interface publique fr / en / ar avec RTL (ADR 0007) faite et vérifiée : 376 tests, audit sans faille haute (B2, B3 corrigés ; B1 reporté en préprod), contrôle CI des traductions manquantes. Restent : déploiement VPS de préproduction (étape 13), puis les autres étapes « Plus tard » (Stripe, expédition / remboursement).

## À faire

- [x] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops` (2026-11-30)
- [x] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony` (vérifié 2026-12-02)
- [x] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, Workflow, fixtures + Foundry) — agent `dev-symfony` (vérifié 2026-12-02)
- [x] Concevoir et créer le modèle de données (entités, enum, migration initiale) — `architecte` → `dev-symfony` → `migrations` (vérifié 2026-12-02)
- [x] Données de démo (factories + story Foundry, images) — agent `testeur` (vérifié 2026-12-02)
- [x] Catalogue public (layout, liste, détail, miniatures) — agent `dev-symfony` (vérifié 2026-12-02)
- [x] Authentification + audit de sécurité — `dev-symfony` → `auditeur-securite` → `dev-symfony` / `devops` (vérifié 2026-12-02)
- [x] Panier en session + composants Live + premiers tests — `architecte` → `dev-symfony` → `testeur` (vérifié 2026-12-02)
- [x] Commande + workflow `order_process` + base de test + tests d'intégration / fonctionnels — `devops`, `architecte` → `dev-symfony` → `testeur` (vérifié 2026-12-02)
- [x] Paiement factice + audit de sécurité — `architecte` → `dev-symfony` → `testeur` / `auditeur-securite` → `dev-symfony` (vérifié 2026-12-03)
- [x] Back-office EasyAdmin — `admin-crud` → `dev-symfony` (vérifié 2026-12-03)
- [x] Qualité, audit complet, documentation (`overview.md`, `docker-setup.md`) — étape 12 (vérifié 2026-12-07)
- [x] Mettre en place la CI GitHub Actions — étape 13 (verte sur GitHub 2026-12-11)
- [x] Traduction de l'interface fr / en / ar + RTL — étape « Plus tard » (vérifiée 2026-12-11)
- [ ] Déploiement sur le VPS de préproduction (`docs/devops/vps-preprod.md`)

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
- Authentification : `form_login` + CSRF stateless (contrôle d'Origin), déconnexion en POST avec CSRF, inscription via DTO `RegistrationData` et service `UserRegistration`, connexion automatique après inscription, pas de remember_me ni de vérification d'e-mail ; `default_locale: fr` ; limiteur d'inscription 5/h/IP ; `LoginTimingSubscriber` contre l'oracle temporel (2026-12-02).
- Risque accepté (audit étape 7, B3) : le throttling de connexion compte aussi les POST rejetés pour CSRF, donc une page tierce peut verrouiller un compte 15 min depuis l'IP de la victime — impact faible (2026-12-02).
- Panier : en session uniquement (clé `app_cart`, `[uuid RFC 4122 => int]`), accès anonyme, prix relus en base, quantité 1 à `min(stock, 10)` plafonnée avec message, 50 lignes max, produit indisponible purgé avec message, pas de réservation de stock ; `Order` au statut `cart` = état transitoire créé puis passé à `pending_payment` dans la transaction de checkout (étape 9) — ADR 0004 (2026-12-02).

- Workflow et checkout : `state_machine` `order_process` (places `App\Enum\OrderStatus::*`, transitions `checkout`, `pay`, `cancel` depuis cart/pending_payment, `ship`, `refund` depuis paid/shipped) ; `CheckoutService` transactionnel (relecture `HINT_REFRESH` sans verrou, le verrou `PESSIMISTIC_WRITE` est reporté sur `pay` à l'étape 10), empreinte du récapitulatif, panier vidé après commit ; `OrderVoter` propriétaire seul, refus en 404 ; fixtures par transitions, plus de commande `cart` — ADR 0005, aucune migration (2026-12-02).
- Paiement factice : `PaymentGatewayInterface::createPaymentUrl()` (`FakePaymentGateway`), `PaymentService::complete(Order, PaymentResult): PaymentOutcome` transactionnel (verrou `PESSIMISTIC_WRITE` sur la commande puis sur les produits triés, idempotent : `AlreadyPaid`) ; garde `guard.pay` (stock / produit actif) ; abonné `completed.pay` = décrémentation + e-mail *préparé*, envoyé par `PaymentService` après le commit ; mailer synchrone (`message_bus: false`), `MAILER_FROM`, `null://null` en test ; fixtures : stock décrémenté, aucun e-mail ; CSRF `payment-<uuid>` ; routes `/commande/{id}/paiement[/simulation]` — ADR 0006, aucune migration (2026-12-03).
- Base de test : `app_test` créée par `docker/mariadb/initdb/01-test-database.sh` (droits de `app` sur `app\_test%`), tests avec Foundry `ResetDatabase` + `Factories` (2026-12-02).
- Passerelle de paiement : variable `PAYMENT_GATEWAY` obligatoire (fabrique `PaymentGatewayFactory`), `fake` uniquement dans `.env.dev` / `.env.test`, jamais de valeur par défaut dans `.env` (audit étape 10, M1) ; prénom / nom limités aux lettres, espaces, `-`, `'`, `.` (B1) ; limiteur d'inscription sur pool `array` en test (2026-12-03).
- Back-office : EasyAdmin 5 (`MenuItem::linkTo(Fqcn)`), suppression désactivée pour produits / catégories / utilisateurs, création d'utilisateur désactivée ; commandes en lecture seule, transitions admin `ship` / `refund` / `cancel` par `POST /admin/commandes/{id}/transition/{t}` + CSRF par commande et transition ; pas de garde de rôle dans le workflow (restriction au contrôleur, fixtures CLI) ; **pas de remise en stock au remboursement** (ajustement manuel) ; pas de slug produit (URL par UUID) ; image ≤ 2 Mo (2026-12-03).
- Outillage qualité (choix humain) : PHPStan niveau 6 (`phpstan.dist.neon`, sans baseline, nécessite `cache:warmup` dev), PHP-CS-Fixer `@Symfony` + risky, `dama/doctrine-test-bundle`, PCOV désactivé par défaut ; scripts `composer phpstan`, `cs:check`, `cs:fix` (2026-12-07).
- Sécurité étape 12 : limiteurs par utilisateur `checkout` 10/h et `payment` 30/h (`UserActionRateLimiter`, pool filesystem en test car les pools array sont réinitialisés à chaque requête) ; session sans hash (`User::__serialize()` CRC32C) ; images ≤ 4000×4000 ; ports Docker sur 127.0.0.1, phpMyAdmin en compte `app`, Mailpit épinglé v1.34.0 (2026-12-07).
- Traduction (étape « Plus tard ») : locales `fr` (défaut) / `en` / `ar` en préfixe `/{_locale}` sur `src/Controller/` (imports par attributs, `Admin/` et `Unlocalized/` exclus), chemins non traduits, `/` → 302 selon Accept-Language ; `/{_locale}/_components` ; `access_control` couvrant formes préfixée et non préfixée ; interface seule (catalogue monolingue, aucune migration), back-office en français — ADR 0007 (2026-12-11).
- Traductions : YAML, clés sémantiques, `messages` et `emails` en ICU, `validators` en format classique ; `TranslatableMessage` dans exceptions, flashes, notices et composants Live ; `OrderStatus` traduisible (label admin inchangé) ; test de parité des catalogues + `debug:translation --only-missing` en CI ; e-mail dans la locale de la requête de paiement (`TemplatedEmail::locale()`), pas de colonne `orders.locale` ; RTL par `dir` + propriétés logiques, polices arabes système, chiffres latins (`ar@numbers=latn`), filtre `price` localisé sans float — ADR 0007 (2026-12-11).
- Traduction, choix humains : polices système pour l'arabe (aucune police web) ; marque traduite en arabe « الآلات الشرقية » (clés `brand.first` / `brand.second`), « Instruments Oriental » en fr et en (2026-12-11).
- Mot de passe : 12 caractères minimum + `PasswordStrength` niveau WEAK (≥ 60 bits) — MEDIUM refusait quasiment tout mot de passe de 12-13 caractères ; choix humain « assouplir » (2026-12-02).

## Points ouverts

- Traduction (ADR 0007) : textes arabes et anglais rédigés par un agent, relecture par un arabophone souhaitable avant la préprod ; contenu du catalogue resté en français sur /en et /ar ; colonne `orders.locale` à prévoir avec Stripe, un envoi asynchrone ou des e-mails déclenchés depuis l'admin (migration).
- Audit traduction, B1 (bloquant en préprod) : l'en-tête Host est recopié dans les `hreflang` absolus et le lien de l'e-mail — configurer `trusted_hosts`, un `server_name` explicite dans nginx (default_server en 444), voire `router.default_uri`.
- `README.md` : la ligne `[VOTRE CHOIX]` subsiste sous la liste des instruments (à retirer par l'humain).
- Base de test `app_test` : résolu (étape 9). `OrderItemFactory` toujours non exercée par la story.
- Branches numérotées avec un cran d'avance sur `PLAN.md` (`feature/04-install-bundles` = étape 3) : se fier au numéro d'étape du plan.
- Catalogue : image de repli `assets/images/placeholder.svg` non vérifiée de bout en bout (aucun produit sans image en démo) ; `console.log` d'origine dans `assets/app.js` à retirer.
- Nommage des branches : éviter accents et tiret long (`feature/05—Données-de-démo`) — préférer `feature/NN-nom-simple`.
- Schéma : noms et descriptions de produits monolingues (traduction EN / AR à prévoir).
- Crédits photos : les licences CC BY-SA demandent de citer auteur et licence là où les images sont diffusées — prévoir une page « Crédits » (ou un lien en pied de page) reprenant `fixtures/images/CREDITS.md` avant la préproduction.
- Sécurité (audit étape 7) : énumération de comptes à l'inscription seulement freinée (5/h/IP) — un flux avec vérification d'e-mail la supprimerait (schéma à modifier) ; CSP à concevoir avec AssetMapper / importmap ; en préprod : `trusted_proxies` / `trusted_hosts` (CSRF stateless basé sur Origin), cookie `secure`, secrets via `secrets:set`, jamais de fixtures, `APP_DEBUG=0` ; ajouter `#[IsGranted('ROLE_ADMIN')]` sur le futur DashboardController EasyAdmin.
- `composer validate` signale l'absence de `name` / `description` (avertissement de publication, sans effet pour une application) — à compléter si l'on veut une sortie propre.
- Tests navigateur : composants Live couverts par `InteractsWithLiveComponents` ; contrôle réel possible via Edge headless + `var/cdp/cart.js` (`node.exe` Windows, port 9333).
- Étape 10 : close. Préprod : définir explicitement `PAYMENT_GATEWAY=fake` (sinon `EnvNotFoundException` sur les pages de paiement) et `MAILER_FROM`, réduire le délai SMTP (envoi synchrone) ; risques acceptés : échec CSRF avant contrôle d'accès (302 `/connexion`, B3) et stock exact dans le message de refus (I2). Concurrence vérifiée à la main uniquement.
- Commandes `pending_payment` abandonnées : pas d'expiration automatique (annulation manuelle dans le back-office). Un CSRF invalide sur une transition admin renvoie 302 `/connexion` (comme le reste).
- Checklist préprod (audit étape 12) : `APP_ENV=prod`/`APP_DEBUG=0`, `composer install --no-dev -o`, `dump-env`, `asset-map:compile` ; `APP_SECRET` propre via `secrets:set` ; `trusted_proxies` / `trusted_hosts`, vérifier `getClientIp()` et `isSecure()` ; HTTPS + HSTS, CSP Report-Only ; `display_errors=Off`, opcache sans validate_timestamps, umask 0022 (B4) ; ni phpMyAdmin ni Mailpit publics, MariaDB non publiée ; pas de fixtures ni de comptes `password`, commande/procédure de création d'admin ; `PAYMENT_GATEWAY` explicite + e-mails vers un puits ou auth basique globale si `fake` ; délai SMTP court ; CI avec `composer audit`, `importmap:audit`, PHPStan, CS, PHPUnit ; contrôles curl post-déploiement ; page Crédits photos. Restent aussi I1 (miniatures jamais purgées) et I5 (double commande possible sans impact financier).
