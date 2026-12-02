# 0001 — Identifiants UUIDv7 pour toutes les entités

- **Date :** 2026-12-02
- **Statut :** accepté
- **Auteur :** agent `architecte`

## Contexte

CLAUDE.md §4.1 et le cahier des charges imposent des UUIDv7 pour `Product`, `Order` et `User`, et §4.5 interdit tout identifiant séquentiel dans les URL publiques. Le modèle comporte aussi `Category` et `OrderItem`, pour lesquels rien n'est imposé.

## Décision

- Toutes les entités (`User`, `Category`, `Product`, `Order`, `OrderItem`) ont un identifiant UUIDv7, type Doctrine `uuid` (`Symfony\Bridge\Doctrine\Types\UuidType`), propriété typée `Symfony\Component\Uid\Uuid`.
- L'identifiant est généré dans le constructeur (`$this->id = new UuidV7();`), pas par `doctrine.uuid_generator`.
- Sur MariaDB (pas de type GUID natif reconnu par le bridge Doctrine de Symfony), la colonne est un `BINARY(16)`.
- Tables nommées au pluriel (`users`, `categories`, `products`, `orders`, `order_items`), ce qui évite le mot réservé `ORDER`.

## Conséquences

- Une seule convention d'identifiant dans tout le projet ; aucune entité ne peut exposer par erreur un identifiant séquentiel.
- L'identifiant est disponible avant le `persist()` (panier en session, tests unitaires sans base).
- Les requêtes QueryBuilder sur un UUID doivent typer le paramètre (`UuidType::NAME`) ou passer `toBinary()` ; `find()` et `#[MapEntity]` convertissent seuls.
- Lecture moins directe des identifiants dans phpMyAdmin (binaire).

## Alternatives écartées

- **Entier auto-incrémenté pour `Category` et `OrderItem`** : plus compact, mais deux conventions coexistantes et risque d'exposer un identifiant séquentiel (le filtrage par catégorie passe de toute façon par le slug).
- **`doctrine.uuid_generator`** : l'identifiant n'existe qu'après `persist()`.
- **Stockage en `CHAR(36)`** : lisible mais plus volumineux et non retenu par le bridge Doctrine sur cette plateforme.
