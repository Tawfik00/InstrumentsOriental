# 0003 — Statut de commande : enum `OrderStatus` et marking store du workflow

- **Date :** 2026-12-02
- **Statut :** accepté (structure de données) ; les transitions détaillées seront arrêtées à l'étape 9

## Contexte

CLAUDE.md §4.3 impose un workflow `state_machine` nommé `order_process`, une `BackedEnum` `App\Enum\OrderStatus` (états `cart`, `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded`) et interdit de changer le statut autrement que par une transition. Il faut savoir si le composant Workflow de Symfony 7.4 sait lire et écrire une propriété typée enum.

Vérification faite dans `vendor/symfony/workflow/MarkingStore/MethodMarkingStore.php` (7.4) : en mode `single_state`, `getMarking()` convertit une `\BackedEnum` en sa valeur, et `setMarking()` appelle `$type::from($place)` lorsque le premier paramètre du setter public est typé par une `BackedEnum`. La configuration du framework accepte aussi `places: 'App\Enum\OrderStatus::*'`.

## Décision

- `Order::$status` est une propriété privée typée `OrderStatus`, mappée `#[ORM\Column(type: 'string', length: 20, enumType: OrderStatus::class)]`, initialisée à `OrderStatus::Cart`.
- Le marking store est de type `method`, `property: status` : il utilise `getStatus(): OrderStatus` et `setStatus(OrderStatus $status, array $context = []): void`.
- `setStatus()` est public par nécessité technique, documenté `@internal` « réservé au marking store du workflow `order_process` » ; il met aussi à jour `updatedAt`. Aucun autre code (contrôleur, service, EasyAdmin, fixtures) ne l'appelle : les changements passent par `WorkflowInterface::apply()` (fixtures : par des transitions également, ou par l'état initial).
- Colonne `VARCHAR(20)`, pas de type natif `ENUM`.
- Configuration prévue à l'étape 9 (indicative) : `type: state_machine`, `supports: App\Entity\Order`, `initial_marking: cart`, `places: 'App\Enum\OrderStatus::*'`, transitions proposées `checkout` (cart → pending_payment), `pay` (pending_payment → paid), `ship` (paid → shipped), `cancel` (cart, pending_payment → cancelled), `refund` (paid, shipped → refunded). Seul le nom `pay` est imposé (événement `workflow.order_process.completed.pay`).

## Conséquences

- Pas de marking store personnalisé à maintenir ; `workflow:dump order_process` fonctionne directement.
- Le typage enum empêche toute valeur hors liste, en PHP comme à l'hydratation Doctrine.
- Le respect de l'interdiction de `setStatus()` repose sur une convention : à contrôler en revue (`grep -rn "setStatus(" src/` ne doit trouver que la déclaration) et éventuellement par une règle PHPStan si l'outil est adopté.

## Alternatives écartées

- **Marking store personnalisé** (écriture par réflexion ou closure liée, sans setter public) : supprime le setter mais ajoute du code non standard pour un gain faible.
- **Propriété publique** ou `public private(set)` : la première expose l'écriture directe, la seconde est refusée par le marking store (écriture hors portée de la classe).
- **Statut stocké en `string` brute** : perd la garantie de type de l'enum imposée par le cahier des charges.
- **Type natif `ENUM` MariaDB** : tout ajout d'état impose un `ALTER TABLE` sur la liste.
