# Étape 10 — Paiement factice (+ audit de sécurité obligatoire)

- **Date** : 2026-12-03 12:49
- **Branche** : feature/10-paiement

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Vérification de la branche (créée depuis `main` à jour, `d498272`), orchestration, arbitrage des correctifs d'audit, fiche, `PLAN.md` et mémoire |
| architecte | opus | Plan d'implémentation et ADR 0006 (passerelle, verrous, garde `pay`, e-mail après commit), ligne « Décisions » — OK, aucune migration |
| dev-symfony | sonnet | Implémentation : passerelle, `PaymentService`, abonné `completed.pay`, contrôleurs, gabarits, e-mail ; parcours curl des 3 boutons — OK |
| testeur | sonnet | Tests unitaires, d'intégration et fonctionnels du paiement : 178 tests — OK, aucun bug applicatif trouvé |
| auditeur-securite | opus | Audit obligatoire après le paiement : 0 critique, 0 haute, 1 moyenne (M1), 3 basses, 7 infos ; test de concurrence réel (6 POST simultanés, une seule décrémentation, un seul e-mail) |
| dev-symfony | sonnet | Correctifs d'audit M1, B1, B2, I5 + tests associés : 195 tests — OK |
| verificateur | haiku | **ÉCHEC** : isolation des tests (limiteur d'inscription persistant entre exécutions) |
| dev-symfony | sonnet | Pool `cache.adapter.array` pour le limiteur en `when@test` — OK |
| verificateur | haiku | **OK** |

**Échecs et reprises** : premier passage de `verificateur` en ÉCHEC. `RegistrationNameTest` recevait « Trop de tentatives d'inscription », parce que le quota de 5/h était épuisé par les exécutions précédentes. Corrigé par `dev-symfony` (pool en mémoire en test), puis revérifié OK sur deux exécutions consécutives.

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0006-paiement-factice.md` — créé
- `.env` — modifié (`MAILER_FROM`, commentaire `PAYMENT_GATEWAY` sans valeur)
- `.env.dev` — modifié (`PAYMENT_GATEWAY=fake`)
- `.env.test` — modifié (`MAILER_DSN=null://null`, `PAYMENT_GATEWAY=fake`)
- `config/packages/mailer.yaml` — modifié (`message_bus: false`)
- `config/packages/messenger.yaml` — modifié (routage `SendEmailMessage` retiré)
- `config/packages/cache.yaml` — modifié (pool `cache.rate_limiter_test` en `when@test`)
- `config/packages/framework.yaml` — modifié (limiteur sur ce pool en `when@test`)
- `config/services.yaml` — modifié (passerelle par fabrique, `%env(PAYMENT_GATEWAY)%`)
- `src/Payment/PaymentGatewayInterface.php`, `FakePaymentGateway.php`, `PaymentGatewayFactory.php`, `PaymentResult.php`, `PaymentOutcome.php` — créés
- `src/Exception/PaymentException.php` — créé
- `src/Service/PaymentService.php` — créé
- `src/Mailer/OrderConfirmationMailer.php` — créé
- `src/EventSubscriber/OrderPaidSubscriber.php` — créé
- `src/EventSubscriber/OrderWorkflowGuardSubscriber.php` — modifié (garde `guard.pay`)
- `src/Dto/FakePaymentRequest.php` — créé
- `src/Dto/RegistrationData.php` — modifié (`Regex` prénom / nom)
- `src/Controller/PaymentController.php`, `FakePaymentController.php` — créés
- `src/Controller/CheckoutController.php` — modifié (redirection vers le paiement)
- `src/Repository/ProductRepository.php` — modifié (`findByIdsForPayment`)
- `src/Security/Voter/OrderVoter.php` — modifié (`ORDER_PAY`)
- `src/Story/AppStory.php`, `src/Factory/OrderFactory.php` — modifiés (docblocks)
- `templates/payment/fake.html.twig` — créé
- `templates/emails/order_confirmation.html.twig`, `order_confirmation.txt.twig` — créés
- `templates/order/show.html.twig` — modifié (bouton « Payer »)
- `assets/styles/app.css` — modifié
- `tests/Functional/PaymentControllerTest.php`, `RegistrationNameTest.php` — créés
- `tests/Integration/PaymentServiceTest.php` — créé
- `tests/Unit/Payment/PaymentEnumsTest.php`, `PaymentGatewayFactoryTest.php` — créés
- `tests/Unit/Mailer/OrderConfirmationMailerTest.php` — créé
- `tests/Functional/CheckoutControllerTest.php`, `CheckoutTestTrait.php`, `AppStoryTest.php`, `tests/Unit/Security/OrderVoterTest.php` — modifiés
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-03_12-49_Etape-10-paiement-factice.md` — créé

## Résumé des changements

- **Parcours :**
  - après « Confirmer la commande », le client arrive sur `/commande/{id}/paiement`, qui redirige vers la passerelle choisie ;
  - la passerelle factice est servie sur `/commande/{id}/paiement/simulation` et propose 3 boutons :
    - **Succès** : transition `pay` ;
    - **Échec** : message flash, la commande reste payable ;
    - **Abandon** : transition `cancel` ;
  - la page de commande affiche « Payer » tant que la commande est `pending_payment`.
- **Extensibilité :** `PaymentGatewayInterface::createPaymentUrl()`. La passerelle est choisie par `PAYMENT_GATEWAY` (fabrique) ; une future passerelle Stripe s'ajoutera sans toucher aux contrôleurs.
- **`PaymentService::complete()` :**
  - transactionnel ;
  - verrouille la commande (`PESSIMISTIC_WRITE`), puis ses produits, triés par identifiant ;
  - idempotent : double clic ou second onglet donnent « déjà payée », sans double décrémentation ;
  - un verrou expiré ou un interblocage donne un message « réessayez ».
- **Garde `guard.pay` :** refuse le paiement si un produit est devenu inactif, a été supprimé, ou si son stock est insuffisant.
- **Abonné `completed.pay` :** décrémente le stock et *prépare* l'e-mail.
- **E-mail :** n'est envoyé qu'après le commit ; il est écarté si la transaction échoue. Le mailer est synchrone et visible dans Mailpit.
- **Fixtures :** les commandes de démo payées décrémentent le stock, sans envoyer d'e-mail.
- **Accès :** `OrderVoter::PAY` est réservé au propriétaire (404 sinon) ; jeton CSRF propre à chaque commande (`payment-<uuid>`) ; `outcome` hors enum → 422.
- **Correctifs d'audit :**
  - **M1** : la passerelle factice n'est plus active d'office ; `PAYMENT_GATEWAY` est obligatoire, définie seulement en dev et en test ;
  - **B1** : prénom et nom limités aux lettres, espaces, tirets, apostrophes et points (ils sont repris dans l'e-mail) ;
  - **B2** : `RetryableException` traduite en `PaymentException` ;
  - **I5** : `match` exhaustif.
- **Points de l'audit laissés tels quels :**
  - **B3** : l'échec CSRF passe avant le contrôle d'accès, avec une redirection 302 vers `/connexion` (déjà documenté) ;
  - **I2** : le message de refus indique le stock exact.

## Raison

Étape 10 de `PLAN.md`, `CLAUDE.md` §4.3 (stock et e-mail via `completed.pay`), §4.4 (paiement factice extensible) et §4.5 (audit de sécurité obligatoire après le paiement). Le verrou anti-survente était reporté depuis l'ADR 0005.

## Vérification

`verificateur` : **OK** (après une reprise).

- **Lints :** `lint:container` (dev et test), `lint:twig` (17 fichiers), `lint:yaml` (32 fichiers) et `cache:clear` sont OK.
- **Schéma :** `schema:validate` passe en dev et en test.
- **Routes et événements :**
  - 3 routes de paiement présentes ;
  - `completed.pay` → `OrderPaidSubscriber` ;
  - `guard.pay` → `OrderWorkflowGuardSubscriber`.
- **PHPUnit :** 195 tests, 638 assertions, 0 échec, 0 erreur, 0 dépréciation, **sur deux exécutions consécutives sans vider le cache**.
- **Fixtures :** 5 commandes (une par statut), stock minimal 0, Mailpit vide.
- **Parcours réel :**
  - Succès : commande « Payée » et 1 e-mail dans Mailpit ;
  - pages publiques en 200 ;
  - anonyme redirigé vers `/connexion`.
- **Contrôles statiques :** `strict_types` partout, aucun appel `setStatus(`, aucun `float`, aucun `|raw`, aucune migration, aucun secret ajouté.
- **Audit :** les 6 POST « succès » concurrents décrémentent le stock une seule fois et produisent un seul e-mail.

Points notés :
- La concurrence réelle n'est pas couverte par PHPUnit ; elle a été vérifiée à la main par `auditeur-securite`.
- En prod, sans `PAYMENT_GATEWAY`, les pages de paiement échouent avec `EnvNotFoundException` (choix explicite requis).
- Un remboursement ne remet pas le stock.

## Mémoire

`.claude/MEMORY.md` :
- « Point de reprise » et « À faire » ;
- « Décisions » : ligne ADR 0006 ajoutée par `architecte`, plus la ligne `PAYMENT_GATEWAY` et la ligne sur le limiteur en test ;
- « Points ouverts » : étape 10 close ; ajout du point préprod `PAYMENT_GATEWAY`, de la remise en stock au remboursement et des risques acceptés B3 et I2.

## Message de commit proposé

```
feat: paiement factice (passerelle extensible, verrous, garde pay, décrémentation du stock, e-mail après commit) et correctifs d'audit
```
