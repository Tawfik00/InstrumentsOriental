# Étape 9 — Commande et workflow `order_process` (+ base de test, politique de mot de passe)

- **Date** : 2026-12-02 15:07
- **Branche** : feature/09-commande

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, transmission des plans, diagnostic de la politique de mot de passe et correctif (choix humain « assouplir »), fiche, `PLAN.md` et mémoire |
| devops | sonnet | Base de test `app_test` : script d'init MariaDB (droits sur `app\_test%`), application manuelle sur le volume existant sans perte de données — OK |
| architecte | opus | Plan de l'étape 9, ADR 0005, `database-schema.md` (diagramme d'états, `getReference()`), ligne « Décisions » — OK, aucune migration |
| dev-symfony | sonnet | Workflow `order_process`, garde de `checkout`, `CheckoutService` transactionnel, récapitulatif + confirmation (CSRF), page de commande, `OrderVoter` (404), « Mes commandes » — OK (parcours curl) |
| testeur | sonnet | `OrderFactory` via le workflow (`withTransitions`), `AppStory` à 5 statuts, tests unitaires, d'intégration et fonctionnels : 121 tests, 311 assertions — OK |
| verificateur | haiku | Lints, `schema:validate` dev et test, `workflow:dump`, routes, fixtures, PHPUnit, HTTP, mots de passe, contrôles statiques — **OK** |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `compose.yaml` — modifié
- `docker/mariadb/initdb/01-test-database.sh` — créé
- `docs/architecture/decisions/0005-workflow-commande-et-checkout.md` — créé
- `docs/architecture/database-schema.md` — modifié
- `config/packages/workflow.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `src/EventSubscriber/OrderWorkflowGuardSubscriber.php` — créé
- `src/Exception/CheckoutException.php` — créé
- `src/Dto/CheckoutRequest.php` — créé
- `src/Security/Voter/OrderVoter.php` — créé
- `src/Service/CheckoutService.php` — créé
- `src/Controller/CheckoutController.php` — créé
- `src/Controller/OrderController.php` — créé
- `src/Controller/AccountController.php` — modifié
- `src/Entity/Order.php` — modifié
- `src/Model/Cart/CartSummary.php` — modifié
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/OrderRepository.php` — modifié
- `src/Factory/OrderFactory.php` — modifié
- `src/Story/AppStory.php` — modifié
- `src/Dto/RegistrationData.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `templates/components/Cart.html.twig` — modifié
- `templates/checkout/recap.html.twig` — créé
- `templates/order/show.html.twig` — créé
- `templates/account/index.html.twig` — modifié
- `tests/Unit/Entity/OrderTest.php` — créé
- `tests/Unit/Enum/OrderStatusTest.php` — créé
- `tests/Unit/Model/Cart/CartSummaryFingerprintTest.php` — créé
- `tests/Unit/Security/OrderVoterTest.php` — créé
- `tests/Integration/OrderProcessTest.php` — créé
- `tests/Integration/CheckoutServiceTest.php` — créé
- `tests/Functional/CheckoutTestTrait.php` — créé
- `tests/Functional/CheckoutControllerTest.php` — créé
- `tests/Functional/OrderControllerTest.php` — créé
- `tests/Functional/AppStoryTest.php` — créé
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_15-07_Etape-9-commande-et-workflow.md` — créé

## Résumé des changements

- **Base de test :**
  - `app_test` est créée par un script d'init MariaDB monté dans `/docker-entrypoint-initdb.d`, qui donne à `app` les droits sur le motif `app\_test%` (compatible ParaTest) ;
  - le script a été appliqué une fois à la main sur le volume existant, et la base de démo est intacte.
- **Workflow `order_process` (`state_machine`, marking store `method`, `places` tirées de l'enum) :**
  - transitions `checkout`, `pay`, `cancel` (depuis `cart` et `pending_payment`), `ship`, `refund` (depuis `paid` et `shipped`) ;
  - une garde métier refuse le `checkout` d'une commande vide.
- **Checkout (`CheckoutService`) :**
  - vérifie l'empreinte du panier (`CartSummary::getFingerprint()`), pour détecter un panier modifié entre le récapitulatif et la confirmation ;
  - relit les produits en base (`HINT_REFRESH`) et contrôle disponibilité et stock ;
  - crée la commande avec la copie snapshot des lignes via `addItem()`, puis applique `checkout` ;
  - le tout dans `wrapInTransaction` ; le panier n'est vidé qu'après le commit ;
  - le stock n'est pas décrémenté (ce sera à `pay`, étape 10).
- **Parcours :**
  - « Commander » mène au récapitulatif `/commande/recapitulatif` ;
  - confirmation par `POST /commande` (CSRF `checkout`, DTO `CheckoutRequest`) ;
  - puis `/compte/commandes/{uuid}`, avec la référence lisible `Order::getReference()` ;
  - `/commande` est réservé à `ROLE_USER` ;
  - `OrderVoter` : seul le propriétaire voit sa commande, les autres reçoivent un 404 ;
  - `/compte` contient la section « Mes commandes ».
- **Fixtures :** 5 commandes de démo (expédiée, en attente de paiement, annulée, remboursée, payée), toutes obtenues par transitions du workflow. Aucun `setStatus()`.
- **Politique de mot de passe :**
  - signalé par l'humain : aucun mot de passe de 12 caractères n'était accepté, malgré la consigne affichée ;
  - cause : `PasswordStrength` au niveau MEDIUM, qui exige 80 bits d'entropie, soit environ 14 caractères aléatoires ou plus ;
  - choix humain : 12 caractères minimum + niveau WEAK (60 bits), avec un message et une consigne clarifiés.

## Raison

Étape 9 de `PLAN.md` et `CLAUDE.md` §4.3 : le statut ne change que par le workflow, la commande est créée dans une transaction avec copie snapshot des lignes. La base de test était nécessaire aux tests d'intégration et fonctionnels. La politique de mot de passe corrige un blocage signalé par l'humain.

## Vérification

`verificateur` : **OK**.

- **Commandes :**
  - `lint:container`, `lint:twig` (14 fichiers), `lint:yaml` et `cache:clear` sont OK ;
  - `schema:validate` passe en dev et en test ;
  - `workflow:dump order_process` donne 6 places et les 5 transitions ;
  - les routes `app_checkout`, `app_checkout_confirm` et `app_order_show` existent.
- **Fixtures :** 5 commandes, une par statut, aucune en `cart`.
- **Tests :** PHPUnit donne 121 tests, 311 assertions, 0 échec, 0 erreur, aucune dépréciation.
- **HTTP :** les pages publiques répondent 200 ; un anonyme est redirigé vers `/connexion` sur `/commande/recapitulatif` et sur `/compte/commandes/{uuid}`.
- **Mots de passe :** `Motdepasse12!` et `kT9#vB2!mQ7z` sont acceptés ; `motdepasse12` et `Court1!` sont refusés.
- **Contrôles statiques :** `strict_types` dans les 26 fichiers PHP, aucun appel `setStatus(`, aucun float, aucune requête Doctrine dans les contrôleurs, aucun `|raw`, aucune migration.

Points notés :
- un POST `/commande` sans jeton CSRF ou avec un jeton invalide répond 302 vers `/connexion` et non 403 (comportement de Symfony 7.4) ; la commande est bien refusée ;
- les tests fonctionnels remplissent le panier en écrivant la session, sans tester le clic réel sur « Ajouter au panier » ;
- PHPUnit dure environ 1 min (`ResetDatabase` à chaque test) ; `dama/doctrine-test-bundle` pourrait l'accélérer, à valider par l'humain.

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » et « À faire » ;
- « Décisions » : ligne ADR 0005 par `architecte`, base de test, politique de mot de passe ;
- « Points ouverts » : base de test résolue ; étape 10 (verrou sur `pay`, e-mails dans les fixtures) ; droits `ship` / `refund` ; durée des tests.

## Message de commit proposé

```
feat: commande et workflow order_process, base de test MariaDB, tests d'intégration et fonctionnels
```
