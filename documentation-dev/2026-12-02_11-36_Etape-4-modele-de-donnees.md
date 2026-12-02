# Étape 4 — Modèle de données

- **Date** : 2026-12-02 11:36
- **Branche** : feature/04-install-bundles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Recueil du choix humain (catégorisation : entité `Category` ; rester sur la branche actuelle), orchestration, fiche et mémoire (Point de reprise, À faire, Points ouverts) |
| architecte | opus | Conception du schéma, `docs/architecture/database-schema.md`, ADR 0001 à 0003, section « Décisions » de la mémoire — OK |
| dev-symfony | sonnet | Entités, enum, repositories, mapping Vich `products`, correction `.gitignore` des uploads — OK (`schema:validate --skip-sync`) |
| migrations | sonnet | Migration initiale générée, relue, appliquée, réversibilité testée — OK |
| verificateur | haiku | Lints, `cache:clear`, `schema:validate`, `migrations:status`, PHPUnit, contrôles statiques — **OK** |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `docs/architecture/database-schema.md` — créé
- `docs/architecture/decisions/0001-identifiants-uuidv7.md` — créé
- `docs/architecture/decisions/0002-entite-category.md` — créé
- `docs/architecture/decisions/0003-statut-commande-marking-store.md` — créé
- `src/Enum/OrderStatus.php` — créé
- `src/Entity/User.php` — créé
- `src/Entity/Category.php` — créé
- `src/Entity/Product.php` — créé
- `src/Entity/Order.php` — créé
- `src/Entity/OrderItem.php` — créé
- `src/Repository/UserRepository.php` — créé
- `src/Repository/CategoryRepository.php` — créé
- `src/Repository/ProductRepository.php` — créé
- `src/Repository/OrderRepository.php` — créé
- `src/Repository/OrderItemRepository.php` — créé
- `config/packages/vich_uploader.yaml` — modifié
- `.gitignore` — modifié
- `public/uploads/products/.gitkeep` — créé
- `migrations/Version20261202103518.php` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_11-36_Etape-4-modele-de-donnees.md` — créé

## Résumé des changements

- Choix humain : catégorisation par entité `Category` (Cordes, Vents, Percussions en démo), `Product` → ManyToOne obligatoire.
- Identifiants UUIDv7 générés au constructeur sur toutes les entités (`BINARY(16)`), tables au pluriel (`orders` évite le mot réservé `order`).
- Montants en centimes `int` (`priceInCents`, `totalInCents`, `unitPriceInCents`) ; `imageFilename` `VARCHAR(255)` géré par Vich (JPEG/PNG/WebP, 2 Mo, `SmartUniqueNamer`).
- `Order::$status` typé `OrderStatus` (`VARCHAR(20)`), `setStatus()` `@internal` réservé au marking store du futur workflow ; `addItem()` recalcule le total et refuse hors statut `cart`.
- `OrderItem` `readOnly`, snapshot copié au constructeur, lien produit `SET NULL`.
- `Product::decreaseStock()` refuse un stock négatif.
- `.gitignore` : `.gitkeep` des uploads versionné, fichiers uploadés ignorés.
- Migration initiale : 5 tables métier + `messenger_messages` (transport Doctrine en `auto_setup=0`), FK `RESTRICT` / `CASCADE` / `SET NULL`, index nommés.

## Raison

Étape 4 de `PLAN.md` : poser le modèle de données avant les fixtures, le catalogue, le panier et la commande.

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml`, `cache:clear`, `doctrine:schema:validate` (mapping + synchro), `doctrine:migrations:status` (0 en attente), PHPUnit (« No tests executed »). Contrôles statiques : `strict_types` partout, aucun `float`, aucun appel `setStatus(` hors déclaration, aucun `GeneratedValue`, `.gitignore` des uploads conforme.

## Mémoire

`.claude/MEMORY.md` : « Décisions » (par `architecte`), « Point de reprise », « À faire », « Points ouverts » (point catégorisation retiré ; adresse de livraison, commande invité, traduction des produits ajoutés).

## Message de commit proposé

```
feat: modèle de données (entités, enum OrderStatus, migration initiale, ADR 0001-0003)
```
