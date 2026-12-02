# 0005 — Workflow `order_process` et création de commande (checkout)

- **Date :** 2026-12-02
- **Statut :** accepté (étape 9 de `PLAN.md`) ; complète l'ADR 0003 (transitions) et l'ADR 0004 (passage panier → commande)

## Contexte

CLAUDE.md §4.3 impose une `state_machine` `order_process` pilotant `Order::$status` (`App\Enum\OrderStatus`), sans jamais appeler `setStatus()` directement, et un événement `workflow.order_process.completed.pay` pour la décrémentation du stock et l'e-mail (étape 10). L'ADR 0004 fixe le panier en session et prévoit sa transformation en `Order` dans une transaction. Restent à arrêter : la liste des transitions, l'intégration de l'enum dans le marking store, la stratégie de contrôle du stock au checkout, le parcours HTTP, le contrôle d'accès aux commandes et le sort des commandes `cart` des fixtures.

Vérifications faites dans `vendor/` (Symfony 7.4, Doctrine ORM 3) :

- `Symfony\Component\Workflow\MarkingStore\MethodMarkingStore` : en `single_state`, `getMarking()` convertit une `\BackedEnum` renvoyée par `getStatus()` en sa valeur (`if ($marking instanceof \BackedEnum) { $marking = $marking->value; }`) ; `getSetter()` détecte par réflexion le type du premier paramètre de `setStatus()` et, s'il s'agit d'une `BackedEnum`, appelle `$subject->setStatus($type::from($marking), $context)`. Les signatures actuelles `getStatus(): OrderStatus` et `setStatus(OrderStatus $status, array $context = [])` conviennent donc telles quelles.
- `FrameworkBundle\DependencyInjection\Configuration` : `places` accepte une chaîne `FQCN::glob` (constantes de la classe, donc les cas d'une enum, normalisés en `->value`) ; `initial_marking` accepte une chaîne ou une `BackedEnum`.
- `FrameworkExtension` : pour une `state_machine`, une transition à plusieurs `from` est éclatée en autant de `Transition` de même nom ; l'alias d'autowiring est `WorkflowInterface $orderProcessStateMachine`, ou `#[Target('order_process')]`.
- `Doctrine\ORM\EntityManager::wrapInTransaction()` : en cas d'exception, **ferme l'EntityManager** puis annule la transaction.

## Décision

1. **Workflow** (`config/packages/workflow.yaml`) : `type: state_machine`, `marking_store: { type: method, property: status }`, `supports: [App\Entity\Order]`, `initial_marking: cart`, `places: 'App\Enum\OrderStatus::*'`. Transitions :
   - `checkout` : `cart` → `pending_payment` ;
   - `pay` : `pending_payment` → `paid` (nom imposé) ;
   - `cancel` : `cart`, `pending_payment` → `cancelled` ;
   - `ship` : `paid` → `shipped` ;
   - `refund` : `paid`, `shipped` → `refunded` (retour d'un instrument après livraison).
   `cancelled` et `refunded` sont terminaux. Pas d'annulation d'une commande payée : on rembourse.
2. **Garde métier** : un abonné `App\EventSubscriber\OrderWorkflowGuardSubscriber` bloque `checkout` (événement `workflow.order_process.guard.checkout`) si la commande n'a aucune ligne ou un total nul, avec un `TransitionBlocker` au message français. Aucune garde de rôle dans le workflow (les transitions `ship` / `refund` seront réservées à `ROLE_ADMIN` au niveau du back-office, étape 11) : une garde `is_granted()` bloquerait les fixtures exécutées sans jeton.
3. **Checkout** : service `App\Service\CheckoutService::checkout(User $user, string $expectedFingerprint): Order`.
   - Lit `CartService::getSummary()` ; refuse un panier vide, un panier ajusté (notices non vides) ou une empreinte différente de celle affichée sur le récapitulatif (`CartSummary::getFingerprint()`, SHA-256 de `uuid:quantité:prixUnitaire` triés) : l'acheteur confirme toujours exactement ce qu'il a vu.
   - Dans `EntityManager::wrapInTransaction()` : relit les produits **en forçant le rafraîchissement** (`Query::HINT_REFRESH`, les entités étant déjà dans l'identity map), vérifie actif + stock ≥ quantité, crée l'`Order` (statut initial `cart`), ajoute les lignes par `Order::addItem()` (snapshot), compare le total au récapitulatif, applique `checkout` via `WorkflowInterface::apply()`, persiste. Toute erreur lève `App\Exception\CheckoutException` et annule tout.
   - Vide le panier de session **après** le commit seulement.
4. **Stock au checkout : relecture fraîche sans verrou**. Le checkout ne modifie pas le stock ; un verrou pessimiste n'y protégerait rien et sérialiserait les lecteurs. Le contrôle au checkout est un filtre d'expérience utilisateur ; la garantie anti-survente appartient à la transition `pay` (étape 10), qui devra verrouiller les produits en écriture (`PESSIMISTIC_WRITE`) avant `Product::decreaseStock()`.
5. **Parcours** : `GET /commande/recapitulatif` (`app_checkout`), `POST /commande` (`app_checkout_confirm`, jeton CSRF `checkout`, DTO `CheckoutRequest` via `#[MapRequestPayload]`), puis `GET /compte/commandes/{id}` (`app_order_show`, UUID). `^/commande` exige `ROLE_USER` : un anonyme est renvoyé vers `/connexion` et retrouve le récapitulatif après connexion (le panier survit grâce à la stratégie de session `migrate`). La redirection après checkout vise `app_order_show` jusqu'à l'étape 10, qui la remplacera par la page de paiement factice.
6. **Contrôle d'accès** : `App\Security\Voter\OrderVoter`, attribut `ORDER_VIEW`, accordé au seul propriétaire. Refus traduit en **404** (`#[IsGranted(..., statusCode: 404)]`) pour ne pas révéler l'existence d'une commande. L'administration passe par EasyAdmin (étape 11).
7. **Référence affichée** : `Order::getReference()` renvoie les 12 derniers caractères hexadécimaux de l'UUIDv7 (partie aléatoire), en majuscules. Pas de colonne supplémentaire : **aucune migration**.
8. **Fixtures** : plus aucune commande `cart` durable. `OrderFactory` reçoit le workflow `order_process` par injection et une méthode `withTransitions(string ...$transitions)` qui applique les transitions après `withItems()` ; `AppStory` crée des commandes `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded`.

## Conséquences

- `workflow:dump order_process` fonctionne sans marking store personnalisé ; l'enum reste la source unique des places.
- `setStatus()` n'est toujours appelé que par le marking store (contrôle : `grep -rn "setStatus(" src/` ne trouve que la déclaration).
- Après un échec dans la transaction, l'EntityManager est fermé : le contrôleur se contente d'un flash et d'une redirection ; les tests d'intégration doivent récupérer un nouvel EntityManager (ou réinitialiser le registre) avant leurs assertions en base.
- La double soumission est neutralisée par le verrouillage de session PHP (gestionnaire natif) et le vidage du panier : la seconde requête trouve un panier vide.
- Lorsque l'étape 10 branchera l'abonné `completed.pay`, les fixtures qui appliquent `pay` décrémenteront le stock et enverront des e-mails vers Mailpit : quantités de démo choisies sous les stocks.
- Le stock peut être épuisé entre le checkout et le paiement : l'étape 10 devra traiter ce cas (garde sur `pay` ou échec explicite), sans survente.

## Alternatives écartées

- **Verrou pessimiste (`PESSIMISTIC_WRITE` ou `READ`) dès le checkout** : aucun stock n'y est écrit ; le verrou n'apporte rien et allonge les transactions concurrentes.
- **Réservation (décrémentation) du stock au checkout** : impose expiration et remise en stock des commandes abandonnées ; contraire à CLAUDE.md §4.3 (décrémentation sur `completed.pay`).
- **Réutiliser les `Product` de `getSummary()` sans rafraîchissement** : l'identity map Doctrine renverrait des valeurs potentiellement périmées.
- **Garde de checkout en expression YAML** (`subject.getItems().count() > 0`) : message non traduit et moins testable qu'un abonné.
- **Refus en 403 pour la commande d'autrui** : confirme l'existence de l'UUID.
- **Colonne `reference` séquentielle** : migration et numérotation prévisible exposée.
- **`refund` limité à `paid`** : ne couvre pas le retour d'un instrument livré.
- **Supprimer toute commande des fixtures** : le back-office (étape 11) et « Mes commandes » n'auraient rien à montrer.
