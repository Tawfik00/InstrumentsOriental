# Schéma de la base de données

Conçu à l'étape 4 de `PLAN.md` (agent `architecte`, 2026-12-02). Cible : Doctrine ORM 3.8 / DBAL 4.6 sur MariaDB 11.4, Symfony 7.4.

Décisions associées :
- [ADR 0001 — Identifiants UUIDv7 pour toutes les entités](decisions/0001-identifiants-uuidv7.md)
- [ADR 0002 — Catégorisation du catalogue par une entité `Category`](decisions/0002-entite-category.md)
- [ADR 0003 — Statut de commande : enum `OrderStatus` et marking store du workflow](decisions/0003-statut-commande-marking-store.md)
- [ADR 0004 — Panier actif en session, distinct de l'entité `Order`](decisions/0004-panier-en-session.md) (aucun impact sur le schéma)
- [ADR 0005 — Workflow `order_process` et création de commande (checkout)](decisions/0005-workflow-commande-et-checkout.md) (aucune migration)

## Règles transverses

| Règle | Application |
|---|---|
| Identifiants | UUIDv7 sur **toutes** les entités, type Doctrine `uuid` (`Symfony\Bridge\Doctrine\Types\UuidType`), généré dans le constructeur (`new UuidV7()`). Sur MariaDB, stocké en `BINARY(16)`. |
| Montants | Entiers en centimes (`int`, colonne `INT`), suffixe `InCents`. Aucun `float`, aucun `decimal`. Devise implicite : euro. |
| Dates | `\DateTimeImmutable`, type Doctrine `datetime_immutable`. |
| Tables | Noms au pluriel et explicites (`#[ORM\Table(name: ...)]`) : `users`, `categories`, `products`, `orders`, `order_items`. `ORDER` est un mot réservé SQL : ne jamais laisser la table par défaut `order`. |
| Images | Seul le nom de fichier est stocké (`VARCHAR(255)`), fichiers dans `public/uploads/products/`. |
| Colonnes | Stratégie de nommage `underscore` (déjà configurée) : `priceInCents` → `price_in_cents`. |

## Diagramme

```mermaid
erDiagram
    USERS ||--o{ ORDERS : "passe"
    CATEGORIES ||--o{ PRODUCTS : "classe"
    ORDERS ||--|{ ORDER_ITEMS : "contient"
    PRODUCTS |o--o{ ORDER_ITEMS : "référence (SET NULL)"

    USERS {
        binary16 id PK "UUIDv7"
        varchar180 email UK
        json roles
        varchar255 password "haché"
        varchar100 first_name
        varchar100 last_name
        datetime created_at
    }
    CATEGORIES {
        binary16 id PK "UUIDv7"
        varchar100 name UK
        varchar100 slug UK
        text description "nullable"
        int position
    }
    PRODUCTS {
        binary16 id PK "UUIDv7"
        binary16 category_id FK "NOT NULL, RESTRICT"
        varchar150 name
        text description
        int price_in_cents
        int stock
        varchar255 image_filename "nullable"
        tinyint is_active
        datetime created_at
        datetime updated_at "nullable"
    }
    ORDERS {
        binary16 id PK "UUIDv7"
        binary16 user_id FK "NOT NULL, RESTRICT"
        varchar20 status "OrderStatus"
        int total_in_cents
        datetime created_at
        datetime updated_at "nullable"
    }
    ORDER_ITEMS {
        binary16 id PK "UUIDv7"
        binary16 order_id FK "NOT NULL, CASCADE"
        binary16 product_id FK "nullable, SET NULL"
        varchar150 product_name
        varchar255 product_image "nullable"
        int unit_price_in_cents
        int quantity
    }
```

## Entités

### `User` — table `users`

Implémente `UserInterface` et `PasswordAuthenticatedUserInterface`.

| Propriété PHP | Type PHP | Mapping Doctrine | Contraintes |
|---|---|---|---|
| `id` | `Uuid` | `uuid`, PK | généré au constructeur (`new UuidV7()`) |
| `email` | `string` | `string(180)`, unique | `NotBlank`, `Email`, `Length(max: 180)` ; `#[UniqueEntity('email')]` sur la classe |
| `roles` | `list<string>` | `json` | `getRoles()` ajoute toujours `ROLE_USER` |
| `password` | `string` | `string(255)` | haché (`UserPasswordHasherInterface`) ; jamais le mot de passe en clair |
| `firstName` | `string` | `string(100)` | `NotBlank`, `Length(max: 100)` |
| `lastName` | `string` | `string(100)` | `NotBlank`, `Length(max: 100)` |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | fixé au constructeur |
| `orders` | `Collection<int, Order>` | `OneToMany(mappedBy: 'user')` | pas de cascade |

- `getUserIdentifier()` retourne l'email.
- Le mot de passe en clair éventuel (formulaire d'inscription) vit dans un DTO, pas dans l'entité : `eraseCredentials()` reste vide (et est dépréciée en 7.3+ : ne pas y mettre de logique).

### `Category` — table `categories`

| Propriété PHP | Type PHP | Mapping Doctrine | Contraintes |
|---|---|---|---|
| `id` | `Uuid` | `uuid`, PK | généré au constructeur |
| `name` | `string` | `string(100)`, unique | `NotBlank`, `Length(max: 100)` ; `#[UniqueEntity('name')]` |
| `slug` | `string` | `string(100)`, unique | `NotBlank`, `Length(max: 100)`, `Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')` ; `#[UniqueEntity('slug')]` |
| `description` | `?string` | `text`, nullable | — |
| `position` | `int` | `integer`, défaut `0` | `PositiveOrZero` (ordre d'affichage) |
| `products` | `Collection<int, Product>` | `OneToMany(mappedBy: 'category')` | pas de cascade, pas d'`orphanRemoval` |

- Données de démo : **Cordes** (`cordes` — oud, qanûn), **Vents** (`vents` — ney, duduk), **Percussions** (`percussions` — derbouka, daf / bendir, riq).
- Le slug sert au filtrage public du catalogue (ex. `/catalogue?categorie=cordes`) ; ce n'est pas un identifiant séquentiel. Sa génération automatique depuis le nom (`SluggerInterface`) pourra être ajoutée dans le back-office (étape 11) ; à l'étape 4 il est saisi / fourni par les fixtures.
- `__toString()` retourne `name` (affichage EasyAdmin).

### `Product` — table `products`

Annoté `#[Vich\Uploadable]` (VichUploaderBundle 3 : `use Vich\UploaderBundle\Mapping\Attribute as Vich;`).

| Propriété PHP | Type PHP | Mapping Doctrine | Contraintes |
|---|---|---|---|
| `id` | `Uuid` | `uuid`, PK | généré au constructeur |
| `category` | `Category` | `ManyToOne(inversedBy: 'products')`, `JoinColumn(nullable: false, onDelete: 'RESTRICT')` | `NotNull` |
| `name` | `string` | `string(150)` | `NotBlank`, `Length(max: 150)` |
| `description` | `string` | `text` | `NotBlank` |
| `priceInCents` | `int` | `integer` | `Positive` |
| `stock` | `int` | `integer`, défaut `0` | `PositiveOrZero` |
| `imageFilename` | `?string` | `string(255)`, nullable | rempli par Vich |
| `imageFile` | `?File` | **non mappé** ; `#[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]` | `Image(maxSize: '2M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'])` |
| `isActive` | `bool` | `boolean`, défaut `true` | — (retrait du catalogue sans suppression) |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | fixé au constructeur |
| `updatedAt` | `?\DateTimeImmutable` | `datetime_immutable`, nullable | **obligatoire pour Vich** : mis à jour dans `setImageFile()` quand un fichier est fourni, sinon Doctrine ne voit aucun changement et l'upload n'est pas déclenché |

Index : `idx_products_active` sur `is_active` (l'index sur `category_id` est créé par la clé étrangère).

Méthode métier prévue pour l'étape 10 : `decreaseStock(int $quantity): void` (lève une exception de domaine si le stock deviendrait négatif). Pas de `setStock()` utilisé par le parcours d'achat ; un setter reste nécessaire pour le back-office.

### `Order` — table `orders`

| Propriété PHP | Type PHP | Mapping Doctrine | Contraintes |
|---|---|---|---|
| `id` | `Uuid` | `uuid`, PK | généré au constructeur ; c'est le numéro public de commande |
| `user` | `User` | `ManyToOne(inversedBy: 'orders')`, `JoinColumn(nullable: false, onDelete: 'RESTRICT')` | fixé au constructeur, pas de setter |
| `status` | `OrderStatus` | `string(20)`, `enumType: OrderStatus::class` | défaut `OrderStatus::Cart` ; modifié **uniquement** par le workflow `order_process` (voir ADR 0003) |
| `totalInCents` | `int` | `integer` | `PositiveOrZero` ; recalculé par l'entité à chaque ajout de ligne, jamais saisi |
| `createdAt` | `\DateTimeImmutable` | `datetime_immutable` | fixé au constructeur |
| `updatedAt` | `?\DateTimeImmutable` | `datetime_immutable`, nullable | mis à jour à chaque changement de statut |
| `items` | `Collection<int, OrderItem>` | `OneToMany(mappedBy: 'order', cascade: ['persist'])` | — |

Index : `idx_orders_status` sur `status`, `idx_orders_created_at` sur `created_at` (listes du back-office).

API de l'entité :
- `__construct(User $user)` : statut `Cart`, total `0`, `createdAt` = maintenant.
- `addItem(Product $product, int $quantity): OrderItem` : crée la ligne snapshot, l'ajoute à la collection, recalcule `totalInCents`. Refusé (exception `LogicException`) si le statut n'est plus `Cart`.
- `getStatus(): OrderStatus` et `setStatus(OrderStatus $status, array $context = []): void` : accesseurs **réservés au marking store** du workflow (docblock `@internal`) ; aucun autre code n'appelle `setStatus()`.
- `getReference(): string` (étape 9) : 12 derniers caractères hexadécimaux de l'UUID (partie aléatoire), en majuscules, pour l'affichage « Commande n° … » ; calculé, non stocké. L'URL utilise l'UUID complet.

Cycle de vie (workflow `order_process`, ADR 0005) :

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : checkout
    cart --> cancelled : cancel
    pending_payment --> paid : pay
    pending_payment --> cancelled : cancel
    paid --> shipped : ship
    paid --> refunded : refund
    shipped --> refunded : refund
    cancelled --> [*]
    refunded --> [*]
```

`cart` est transitoire : une commande est créée, remplie et passée en `pending_payment` dans la même transaction (ADR 0004 et 0005) ; aucune commande `cart` ne persiste.

### `OrderItem` — table `order_items`

Archive immuable : `#[ORM\Entity(repositoryClass: OrderItemRepository::class, readOnly: true)]`, aucun setter.

| Propriété PHP | Type PHP | Mapping Doctrine | Contraintes |
|---|---|---|---|
| `id` | `Uuid` | `uuid`, PK | généré au constructeur |
| `order` | `Order` | `ManyToOne(inversedBy: 'items')`, `JoinColumn(nullable: false, onDelete: 'CASCADE')` | — |
| `product` | `?Product` | `ManyToOne`, `JoinColumn(nullable: true, onDelete: 'SET NULL')` | lien conservé pour la décrémentation du stock ; peut devenir `null` si le produit est supprimé |
| `productName` | `string` | `string(150)` | copie de `Product::name` |
| `productImage` | `?string` | `string(255)`, nullable | copie de `Product::imageFilename` |
| `unitPriceInCents` | `int` | `integer` | copie de `Product::priceInCents` |
| `quantity` | `int` | `integer` | `Positive` (vérifié au constructeur) |

- `__construct(Order $order, Product $product, int $quantity)` copie les trois valeurs du produit ; appelé uniquement par `Order::addItem()`.
- `getLineTotalInCents(): int` = `unitPriceInCents * quantity` (calculé, non stocké).
- Le fichier image d'un produit pouvant être remplacé, `productImage` peut pointer vers un fichier disparu : les gabarits doivent prévoir une image de repli.

### Enum `App\Enum\OrderStatus`

`enum OrderStatus: string` — cas : `Cart = 'cart'`, `PendingPayment = 'pending_payment'`, `Paid = 'paid'`, `Shipped = 'shipped'`, `Cancelled = 'cancelled'`, `Refunded = 'refunded'`. Méthode `label(): string` (libellés français pour l'affichage et EasyAdmin).

## Suppressions (`onDelete`)

| Relation | Comportement | Raison |
|---|---|---|
| `products.category_id` → `categories` | `RESTRICT` | une catégorie non vide ne peut pas être supprimée |
| `orders.user_id` → `users` | `RESTRICT` | l'historique des commandes est une donnée comptable |
| `order_items.order_id` → `orders` | `CASCADE` | une ligne n'existe pas sans sa commande |
| `order_items.product_id` → `products` | `SET NULL` | la ligne garde son snapshot même si le produit disparaît ; en pratique, préférer `isActive = false` |

## Points de vigilance pour l'implémentation

- **UUID en `BINARY(16)` sur MariaDB** : dans les requêtes DQL / QueryBuilder, passer le type au paramètre (`->setParameter('id', $uuid, UuidType::NAME)`) ou `$uuid->toBinary()`. `find()` et `#[MapEntity]` gèrent la conversion seuls. Dans phpMyAdmin, les identifiants apparaissent en binaire.
- **Identifiant au constructeur** (`new UuidV7()`) plutôt que `doctrine.uuid_generator` : l'identifiant existe avant le `persist()` (utile au panier en session et aux tests).
- **Enum Doctrine** : colonne `VARCHAR(20)` via `enumType`, pas de type natif `ENUM` MariaDB (migrations plus simples si un état est ajouté).
- **Vich** : configurer le mapping `products` dans `config/packages/vich_uploader.yaml` (`uri_prefix: /uploads/products`, `upload_destination: '%kernel.project_dir%/public/uploads/products'`, `namer: Vich\UploaderBundle\Naming\SmartUniqueNamer`) — nom de fichier généré, jamais celui de l'utilisateur.
- **Pas de `float`** même dans les calculs intermédiaires : formatage en euros uniquement à l'affichage (filtre Twig dédié, plus tard).
- Migrations uniquement (`make:migration` puis `doctrine:migrations:migrate -n`), relire le SQL généré (noms de tables, `ON DELETE`, index).

## Hors périmètre (non décidé)

- Adresse de livraison et frais de port : l'expédition est simulée (« Plus tard » de `PLAN.md`) ; aucune colonne prévue.
- Traductions des noms / descriptions de produits et catégories (anglais, arabe) : à concevoir à l'étape « Plus tard » (entités de traduction ou autre) ; le schéma actuel est monolingue (français).
- Commande sans compte (invité) : non prévue, `orders.user_id` est obligatoire.
