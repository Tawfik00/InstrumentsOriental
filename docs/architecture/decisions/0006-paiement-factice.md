# 0006 — Paiement factice, décrémentation du stock et e-mail de confirmation

- **Date :** 2026-12-03
- **Statut :** accepté (étape 10 de `PLAN.md`) ; complète l'ADR 0005 (transition `pay`, verrou reporté au paiement)

## Contexte

CLAUDE.md §4.4 impose un `FakePaymentController` à trois boutons (succès → `pay`, échec → retour avec message, abandon → `cancelled`) derrière une `PaymentGatewayInterface` qui permettra de passer à Stripe Test Mode (composant Webhook) sans toucher aux contrôleurs. CLAUDE.md §4.3 impose que la décrémentation du stock et l'e-mail de confirmation (visible dans Mailpit) soient déclenchés par un `EventSubscriber` sur `workflow.order_process.completed.pay`. L'ADR 0005 a reporté sur `pay` la garantie anti-survente (verrou `PESSIMISTIC_WRITE`) et le cas « stock épuisé entre checkout et paiement ».

État constaté :

- `SendEmailMessage` est routé vers le transport Messenger `async` (Doctrine, `auto_setup=0`) : aucune table `messenger_messages`, aucun worker. En l'état, aucun e-mail n'arriverait dans Mailpit.
- `EntityManager::wrapInTransaction()` appelle `flush()` puis `commit()` après la closure ; sur exception, il **ferme l'EntityManager** et annule.
- `EntityManager::refresh(object, LockMode|int|null $lockMode)` (ORM 3) accepte un mode de verrou, utilisable seulement dans une transaction.
- Les événements `completed.*` du workflow sont émis **pendant** `apply()`, donc à l'intérieur de la transaction de l'appelant, avant le commit.
- `AppStory` et des tests appliquent `pay` par `OrderFactory` hors de toute transaction ni requête HTTP.
- Écouteurs `kernel.controller_arguments` : `IsCsrfTokenValid` (priorité 25) passe avant `IsGranted` (priorité 20).

## Décision

1. **Découpage.**
   - `App\Payment\PaymentGatewayInterface` : `createPaymentUrl(Order $order): string`, l'URL vers laquelle envoyer l'acheteur. L'implémentation `App\Payment\FakePaymentGateway` (`#[AsAlias]`) renvoie la page interne de simulation. Une future `StripePaymentGateway` créerait une session Checkout et renverrait son URL ; le résultat arriverait par webhook (consommateur `RemoteEvent`) et appellerait le même service applicatif.
   - `App\Payment\PaymentResult` (enum, réponse de la passerelle) : `Succeeded`, `Declined`, `Abandoned`.
   - `App\Payment\PaymentOutcome` (enum, effet sur la commande) : `Paid`, `AlreadyPaid`, `Declined`, `Cancelled`.
   - `App\Service\PaymentService::complete(Order $order, PaymentResult $result): PaymentOutcome` : le seul point qui applique `pay` ou `cancel` à la suite d'un paiement. Il est transactionnel et indépendant de la passerelle. Les refus métier lèvent `App\Exception\PaymentException` (message en français destiné à l'acheteur).
   - Contrôleurs : `PaymentController::start` (`GET /commande/{id}/paiement`, indépendant de la passerelle : redirige vers `createPaymentUrl()`), `FakePaymentController::show` / `submit` (`GET|POST /commande/{id}/paiement/simulation`). Le choix du bouton est porté par le DTO `App\Dto\FakePaymentRequest` (`#[MapRequestPayload]`, propriété `PaymentResult $outcome` : une valeur inconnue donne une réponse 422). Le jeton CSRF est propre à chaque commande : id `payment-<uuid RFC 4122>`, avec état (session), vérifié par `#[IsCsrfTokenValid(new Expression(...))]`.
   - Le `CheckoutController` et la page de commande pointent vers `app_payment_start`, jamais vers la page factice. `FakePaymentController` répond 404 si la passerelle active n'est pas `FakePaymentGateway`.
2. **Concurrence et idempotence.** Dans `wrapInTransaction()` : `refresh($order, PESSIMISTIC_WRITE)` (verrou de ligne sur la commande, valeurs fraîches), puis décision selon le statut relu :
   - `pending_payment` : `Succeeded` → verrou des produits puis `pay` (`Paid`) ; `Declined` → aucun changement (`Declined`) ; `Abandoned` → `cancel` (`Cancelled`).
   - `paid`, `shipped`, `refunded` : `AlreadyPaid` quel que soit le résultat (double clic, deuxième onglet, retour arrière).
   - `cancelled` : `Abandoned` → `Cancelled` (idempotent) ; sinon `PaymentException` (« commande annulée »).
   - `cart` : `PaymentException`.
   Une deuxième requête concurrente attend le verrou de la première, puis relit `paid` et répond `AlreadyPaid`. Le stock n'est décrémenté et l'e-mail envoyé qu'une fois. La fermeture de l'EntityManager sur exception est acceptée, comme à l'ADR 0005 : le contrôleur se limite à un message flash et à une redirection.
3. **Stock épuisé entre checkout et paiement : garde sur `pay`.** `PaymentService` verrouille en écriture les produits de la commande (`ProductRepository::findByIdsForPayment()`, `FOR UPDATE` avec `HINT_REFRESH` et `ORDER BY id` pour éviter les interblocages) **avant** `apply('pay')`. La garde `workflow.order_process.guard.pay` (dans `OrderWorkflowGuardSubscriber`) refuse la transition si un produit est supprimé, inactif ou en stock insuffisant, avec un `TransitionBlocker` au message français. Elle lit donc des valeurs verrouillées et fraîches. La commande reste `pending_payment` (l'acheteur peut l'abandonner). L'abonné `completed.pay` ne fait que décrémenter (`Product::decreaseStock()`, dont la `DomainException` reste un garde-fou converti en `PaymentException`). Il ne pose pas de verrou lui-même : sous `PaymentService`, les lignes sont déjà verrouillées par la transaction en cours ; hors transaction (fixtures), un verrou lèverait `TransactionRequiredException`.
4. **E-mail synchrone, envoyé après le commit.**
   - `framework.mailer.message_bus: false` et suppression du routage de `SendEmailMessage` vers `async` : envoi SMTP direct vers Mailpit, sans worker.
   - L'abonné `App\EventSubscriber\OrderPaidSubscriber` (`EventSubscriberInterface`, `workflow.order_process.completed.pay`) décrémente le stock puis **prépare** l'e-mail : `App\Mailer\OrderConfirmationMailer::prepare($order)` construit un `TemplatedEmail` dont le contexte ne contient que des scalaires (référence, lignes du snapshot, total en centimes, URL absolue de la commande) et le garde en mémoire, indexé par l'UUID de la commande.
   - `PaymentService` appelle `sendPrepared($order)` **après** le commit et `discard($order)` en cas d'exception. Une erreur de transport est journalisée et n'annule pas le paiement.
   - Le service implémente `ResetInterface`.
   - Gabarits : `templates/emails/order_confirmation.html.twig` et `.txt.twig`. Expéditeur : variable d'environnement `MAILER_FROM` (« Instruments Oriental <commandes@instruments-oriental.test> »). Destinataire : l'utilisateur de la commande.
5. **Fixtures et tests.** Aucun traitement particulier : `OrderFactory::paid()` déclenche la garde et l'abonné, donc le stock de démo est décrémenté (données cohérentes). Les e-mails préparés hors `PaymentService` ne sont jamais envoyés : le chargement des fixtures n'envoie rien. `.env.test` fixe `MAILER_DSN=null://null` (les assertions `assertEmailCount()` restent possibles).
6. **Contrôle d'accès.** Routes sous `^/commande` (`ROLE_USER`, déjà dans `security.yaml`), UUID avec `Requirement::UUID`. `OrderVoter` reçoit un attribut `ORDER_PAY`, réservé au propriétaire (même règle que `ORDER_VIEW`) ; le refus est traduit en 404. Le statut requis (`pending_payment`) est une règle métier, pas une règle d'autorisation : une commande non payable redirige vers sa page avec un message (GET) ou produit l'issue décrite au point 2 (POST).
7. **Aucune migration.**

## Conséquences

- Passer à Stripe demande une nouvelle implémentation de l'interface, un alias et un consommateur de webhook qui appelle `PaymentService::complete()`. `CheckoutController`, `PaymentController` et les gabarits ne changent pas.
- Le paiement sérialise les commandes qui partagent un produit (verrous courts, dans l'ordre des clés) ; le checkout reste sans verrou.
- Un e-mail peut être perdu si Mailpit (ou le SMTP réel) est indisponible juste après le commit : l'erreur est journalisée, sans nouvel essai. Une file d'envoi fiable (outbox Messenger sur Doctrine + worker) reste possible plus tard.
- Un `pay` appliqué hors `PaymentService` (fixtures, tests, futur code) décrémente le stock mais n'envoie pas d'e-mail.
- Un remboursement ne remet pas le stock : décision reportée au back-office (étape 11).
- Écart CSRF / 404 : `IsCsrfTokenValid` passant avant `IsGranted`, un POST sans jeton valide sur la commande d'autrui répond comme un échec CSRF et non par 404. Risque négligeable (UUIDv7 non devinable), à signaler à l'audit.
- Les commandes `pending_payment` abandonnées sans clic n'expirent toujours pas (point ouvert existant).

## Alternatives écartées

- **E-mail envoyé directement dans l'abonné** : il partirait avant le commit, et donc même si la transaction échoue.
- **Messenger asynchrone (transport Doctrine en « outbox ») + worker** : transactionnel et robuste, mais impose une migration (`messenger_messages`, `auto_setup=0`), un conteneur de worker et des tests asynchrones. Disproportionné pour un démonstrateur.
- **Bus de commandes avec `doctrine_transaction` et `DispatchAfterCurrentBusStamp`** : schéma correct, mais introduit un second bus, l'enveloppement des exceptions (`HandlerFailedException`) et des subtilités de middleware partagé pour un seul cas d'usage.
- **Envoi au `postFlush` Doctrine** : survient encore avant le commit.
- **Verrou des produits dans l'abonné `completed.pay`** : trop tard pour la garde (qui lirait des valeurs non verrouillées), et impossible hors transaction (fixtures).
- **Laisser `decreaseStock()` échouer sans garde** : message technique, pas de `TransitionBlocker` exploitable par l'interface.
- **Neutraliser l'abonné dans les fixtures** (drapeau de contexte) : mélange des préoccupations ; décrémenter le stock de démo est cohérent.
- **Refuser (404) la page de paiement d'une commande non payable** : moins clair pour l'acheteur qu'une redirection vers sa commande avec un message.
- **Retour « échec » vers le récapitulatif `/commande/recapitulatif`** : le panier est vidé après le checkout. Le « retour au checkout » se fait donc vers l'étape de paiement de la commande, toujours payable.
