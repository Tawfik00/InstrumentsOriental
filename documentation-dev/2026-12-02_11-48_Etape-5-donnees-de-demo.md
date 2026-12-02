# Étape 5 — Données de démo (Foundry)

- **Date** : 2026-12-02 11:48
- **Branche** : feature/04-install-bundles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Recueil des choix humains (`user` obligatoire sur `Order`, pas d'adresse de livraison pour l'instant, lancement de l'étape 5 sur la branche courante), orchestration, fiche et mémoire |
| testeur | sonnet | Factories Foundry, story de démo, `AppFixtures`, 12 images de démo — OK (`fixtures:load` rejouable) |
| verificateur | haiku | Lints, `cache:clear`, `schema:validate`, double `fixtures:load`, comptages SQL, PHPUnit, contrôles statiques — **OK** |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `src/Factory/UserFactory.php` — créé
- `src/Factory/CategoryFactory.php` — créé
- `src/Factory/ProductFactory.php` — créé
- `src/Factory/OrderFactory.php` — créé
- `src/Factory/OrderItemFactory.php` — créé
- `src/Story/AppStory.php` — modifié
- `src/DataFixtures/AppFixtures.php` — modifié
- `fixtures/images/bendir-marocain.jpg` — créé
- `fixtures/images/daf-persan.jpg` — créé
- `fixtures/images/derbouka-cuivre.jpg` — créé
- `fixtures/images/duduk-armenien.jpg` — créé
- `fixtures/images/ney-kurde.jpg` — créé
- `fixtures/images/ney-turc.jpg` — créé
- `fixtures/images/oud-collection.jpg` — créé
- `fixtures/images/oud-damas.jpg` — créé
- `fixtures/images/oud-turc.jpg` — créé
- `fixtures/images/qanun-egyptien.jpg` — créé
- `fixtures/images/qanun-turc.jpg` — créé
- `fixtures/images/riq-egyptien.jpg` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_11-48_Etape-5-donnees-de-demo.md` — créé

## Résumé des changements

- Factories Foundry pour les 5 entités, montants en centimes `int`.
  - `UserFactory` hache le mot de passe via `UserPasswordHasherInterface`, avec les états `admin()` et `withPlainPassword()`.
  - `ProductFactory` a les états `inactive()` et `outOfStock()`, et copie `fixtures/images/<imageFilename>` vers `public/uploads/products/`.
  - `OrderFactory` et `OrderItemFactory` passent par `Order::addItem()` : le snapshot est copié et le total recalculé.
- Story de démo : 3 catégories (Cordes, Vents, Percussions), 12 produits, 4 utilisateurs et 4 paniers.
  - Produits : 3 ouds dont un inactif, 2 qanûn, 2 ney, 1 duduk en rupture de stock, 1 derbouka, 1 daf, 1 bendir et 1 riq.
  - Les paniers sont tous au statut `cart`, sans aucun appel à `setStatus()`.
- Comptes de démo (mot de passe `password`) :
  - `admin@instruments-oriental.test` (ROLE_ADMIN) ;
  - `client@instruments-oriental.test`, `leila.haddad@…` et `julien.moreau@…` (ROLE_USER).
- Rechargement : `docker compose exec php php bin/console doctrine:fixtures:load -n`.

## Raison

Étape 5 de `PLAN.md` : disposer de données réalistes avant le catalogue (étape 6), le panier et le back-office.

Les images sources sont versionnées dans `fixtures/images/`, parce que `public/uploads/products/` est ignoré par git. Elles ont été générées localement avec GD : aucun téléchargement.

## Vérification

`verificateur` : **OK**.

- Ce qui passe :
  - `lint:container`, `lint:twig`, `lint:yaml`, `cache:clear` et `doctrine:schema:validate` ;
  - `fixtures:load -n` lancé deux fois de suite, avec les mêmes comptages (4 users, 3 categories, 12 products, 4 orders tous en `cart`, 6 order_items) ;
  - les 12 images sont présentes ;
  - `strict_types`, aucun `float`, aucun `setStatus(`, aucune réflexion.
- Réserves :
  - PHPUnit ne contient aucun test (« No tests executed ») ;
  - `OrderItemFactory` n'est pas utilisée par la story, à valider lors des premiers tests ;
  - mot de passe de démo en clair dans `UserFactory::DEFAULT_PASSWORD`, acceptable pour des données de démo.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire », « Décisions » (choix humains sur la commande invité et l'adresse), « Points ouverts ».

## Message de commit proposé

```
feat: factories Foundry, story de démo et images pour les données de démo
```
