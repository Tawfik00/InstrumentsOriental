# Étape 12 — Qualité, audit de sécurité complet et documentation

- **Date** : 2026-12-07 10:57
- **Branche** : feature/12-qualite

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Vérification de la branche (PR #8 fusionnée, `main` = `1476aa2`) et question sur l'outillage : choix humain « les trois ». Orchestration, test navigateur du panier (Edge headless, `var/cdp/cart.js`), fiche, `PLAN.md` et mémoire |
| auditeur-securite | opus | Audit complet avant la préproduction : 0 critique, 0 haute, 3 moyennes, 4 basses, 7 infos, plus la checklist de préproduction |
| redacteur-docs | haiku | `docs/architecture/overview.md`, `docs/devops/docker-setup.md`, section « Documentation » du README — OK |
| dev-symfony | sonnet | DAMA, PHPStan niveau 6 et PHP-CS-Fixer, avec scripts Composer ; tests passés de 1 min 53 à environ 8 s — OK |
| testeur | sonnet | 29 tests (composants Live, catalogue, stock de bout en bout) ; **bug révélé** : le filtre par catégorie était toujours vide — OK |
| dev-symfony | sonnet | Correctifs : bug du catalogue, M1, M3, B1, B2, B3 — OK, 257 tests |
| devops | sonnet | Correctifs Docker : M2, I2, Mailpit épinglé, PCOV (couverture 89,8 %) — OK |
| verificateur | haiku | Lints, schéma, PHPStan, CS, audits de dépendances, PHPUnit en deux passes, fixtures, HTTP, Docker, contrôles statiques — **OK** |

**Échecs et reprises** : aucun échec d'agent. Le bug du filtre par catégorie, révélé par `testeur`, a été corrigé dans la même étape. Il était passé inaperçu depuis l'étape 6.

## Fichier(s) modifié(s)

- **Outillage :**
  - `composer.json`, `composer.lock`, `symfony.lock` — modifiés
  - `config/bundles.php`, `config/reference.php`, `phpunit.dist.xml`, `.gitignore` — modifiés
  - `.php-cs-fixer.dist.php`, `phpstan.dist.neon`, `tests/object-manager.php` — créés
- **Correctifs :**
  - `src/Repository/ProductRepository.php`, `src/EventSubscriber/LoginTimingSubscriber.php`, `src/Dto/CatalogueQuery.php` — modifiés
  - `src/Twig/Components/AddToCartButtonComponent.php`, `src/Twig/Components/CartLiveComponent.php`, `src/Service/CartService.php` — modifiés
  - `src/Entity/Product.php`, `src/Entity/User.php` — modifiés
  - `src/Controller/CheckoutController.php`, `src/Controller/FakePaymentController.php` — modifiés
  - `config/packages/framework.yaml`, `config/packages/cache.yaml` — modifiés
  - `src/Service/UserActionRateLimiter.php` — créé
- **PHPStan et PHP-CS-Fixer :** environ 30 fichiers de `src/` et de `tests/` modifiés (génériques EasyAdmin, `foreach` sur les bloqueurs du workflow, mise en forme `@Symfony`), sans changement de comportement.
- **Tests :**
  - `tests/Functional/CatalogueControllerTest.php`, `tests/Functional/StockBoutEnBoutTest.php`, `tests/Functional/Twig/Components/CartComponentsTest.php`, `tests/Unit/EventSubscriber/LoginTimingSubscriberTest.php` — créés
  - plusieurs tests existants — modifiés
- **Docker :** `compose.yaml`, `docker/nginx/default.conf`, `docker/php/Dockerfile`, `docker/php/php.ini` — modifiés
- **Documentation :**
  - `docs/architecture/overview.md`, `docs/devops/docker-setup.md` — créés
  - `README.md` — modifié
- **Suivi :**
  - `PLAN.md`, `.claude/MEMORY.md` — modifiés
  - `documentation-dev/2026-12-07_10-57_Etape-12-qualite-securite-documentation.md` — créé

## Résumé des changements

- **Outillage** (choix humain) :
  - `dama/doctrine-test-bundle` : chaque test est annulé par transaction, la suite passe d'environ 1 min 53 à environ 10 s ;
  - PHPStan niveau 6 avec les extensions Symfony, Doctrine et PHPUnit : 0 erreur, sans baseline, 4 `@phpstan-ignore` ciblés et commentés ;
  - PHP-CS-Fixer avec `@Symfony`, `@Symfony:risky`, `declare_strict_types` et `strict_param` ;
  - scripts `composer phpstan`, `cs:check` et `cs:fix`, à reprendre dans la CI ;
  - PCOV, désactivé par défaut. Couverture mesurée : 89,8 % au global, 88,3 % sur `src/Service`.
- **Tests ajoutés :**
  - composants Live `AddToCartButton`, `Cart` et `CartCounter` (`InteractsWithLiveComponents`) ;
  - catalogue (liste, pagination, filtre, 404) ;
  - stock de bout en bout, dont la course au dernier exemplaire.
  - Au total, 257 tests.
- **Bug corrigé :** `/catalogue/{slug}` affichait toujours 0 produit, parce que l'UUID était lié en texte face à `BINARY(16)`. Il est désormais lié avec `UuidType::NAME`.
- **Correctifs de l'audit :**
  - **M1** : l'oracle temporel inversé (mot de passe de plus de 4096 octets) est supprimé, plus aucune troncature dans le hash factice ;
  - **M2** : ports Docker publiés sur `127.0.0.1`, phpMyAdmin connecté avec le compte `app` et non plus root ;
  - **M3** : limiteurs par utilisateur, `checkout` à 10 par heure et `payment` à 30 par heure ;
  - **B1** : entiers hors bornes (page, quantité) qui renvoyaient une 500, désormais 404 ou valeur plafonnée ;
  - **B2** : images limitées à 4000 × 4000 px, avec `detectCorrupted` ;
  - **B3** : la session ne contient plus le hash bcrypt (`__serialize()` avec CRC32C) ;
  - **I2** : `server_tokens off`.
- **Correctifs reportés à la préproduction (étape 13) :**
  - **B4** : umask de php-fpm ;
  - **I1** : purge des miniatures ;
  - **I3** : `trusted_hosts` ;
  - **I4** : outils de dev.
- **Documentation :** vue d'ensemble de l'architecture (diagramme Mermaid du workflow) et guide Docker (premier démarrage, dépannage, PCOV).

## Raison

Étape 12 de `PLAN.md` : tests sur les parties critiques, audit de sécurité complet avant la préproduction (`CLAUDE.md` §4.5), documentation `docs/` et outillage qualité optionnel, retenu par l'humain.

## Vérification

`verificateur` : **OK**.

- **Lints et schéma :** `lint:container` (dev et test), `lint:twig` (20 fichiers), `lint:yaml` (32 fichiers), `cache:clear` et `schema:validate` (dev et test).
- **Qualité :** `composer phpstan` sans erreur, `composer cs:check` à 0 sur 95 fichiers, `composer audit` et `importmap:audit` sans alerte.
- **PHPUnit :** 257 tests, 876 assertions, 0 incomplet, sur deux passes d'environ 10 s.
- **Fixtures :** 5 commandes, une par statut.
- **HTTP :**
  - `/catalogue/cordes` affiche 4 produits ;
  - `page=PHP_INT_MAX` renvoie 404 ;
  - l'en-tête `Server: nginx` ne donne plus de version ;
  - `/admin` en anonyme renvoie 302 ;
  - phpMyAdmin et Mailpit répondent 200.
- **Docker :** 5 services, tous liés à `127.0.0.1`, PCOV présent.
- **Contrôles statiques :** `strict_types`, aucun `setStatus(`, aucun `float`, aucun `|raw`, aucune migration, aucun secret.
- **Navigateur** (session principale, Edge headless) :
  - ajout au catalogue, compteur de 0 à 1 ;
  - sur `/panier`, `+` passe à 2 et `−` revient à 1, total à jour ;
  - « Retirer » vide le panier, compteur à 0 ;
  - aucune erreur JavaScript.

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » et « À faire » mis à jour ;
- « Décisions » : outillage qualité, limiteurs `checkout` et `payment`, ports Docker ;
- « Points ouverts » :
  - fermés : port 3306 et Mailpit, durée des tests, tests JS Live ;
  - ajouté : checklist de préproduction de l'audit, pour l'étape 13.

## Message de commit proposé

```
feat: qualité et sécurité (PHPStan, PHP-CS-Fixer, DAMA, tests critiques, correctifs d'audit, durcissement Docker) et documentation
```
