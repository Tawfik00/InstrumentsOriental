# Étape 6 — Catalogue (front public)

- **Date** : 2026-12-02 12:16
- **Branche** : feature/06-catalogue

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration ; passage sur la branche existante `feature/06-catalogue` (même commit que `feature/05—Données-de-démo`, rien créé ni commité) ; fiche et mémoire |
| dev-symfony | sonnet | Layout, accueil, catalogue paginé, filtre par catégorie, détail par UUID, filtre Twig `price`, configuration LiipImagine — OK (contrôles curl) |
| verificateur | haiku | Lints, `cache:clear`, `schema:validate`, `debug:router`, PHPUnit, contrôles HTTP et statiques — **OK** |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `templates/base.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `assets/images/placeholder.svg` — créé
- `config/packages/liip_imagine.yaml` — créé
- `config/routes/liip_imagine.yaml` — créé
- `src/Controller/HomeController.php` — créé
- `src/Controller/CatalogueController.php` — créé
- `src/Dto/CatalogueQuery.php` — créé
- `src/Repository/ProductRepository.php` — modifié
- `src/Repository/CategoryRepository.php` — modifié
- `src/Twig/PriceExtension.php` — créé
- `src/Twig/CatalogueExtension.php` — créé
- `templates/home/index.html.twig` — créé
- `templates/catalogue/index.html.twig` — créé
- `templates/catalogue/_card.html.twig` — créé
- `templates/catalogue/show.html.twig` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_12-16_Etape-6-catalogue-public.md` — créé

## Résumé des changements

- **Routes** : `/` (accueil), `/catalogue` (paginé avec `?page=N`, 9 produits par page), `/catalogue/{slug}` (filtre par catégorie), `/produit/{uuid}` (détail).
- **Accueil** : un bandeau et les 4 dernières nouveautés actives.
- **Catalogue** : uniquement les produits actifs, triés par catégorie (position puis nom) puis par nom de produit. La pagination utilise le Paginator Doctrine avec le DTO `CatalogueQuery` en `#[MapQueryString]`.
- **Fiche produit** : chargée avec `#[MapEntity(expr: 'repository.findOneActive(id)')]` et une route limitée aux UUID. Un produit inactif, un produit inconnu, un slug inconnu ou une page hors plage renvoient 404.
- **Prix** : filtre Twig `price` calculé en entiers exacts (`intdiv` et modulo, aucun float), au format français (« 1 580,00 € »).
- **Stock** : affichage « En stock » ou « Rupture de stock ». Un emplacement commenté est réservé au bouton panier.
- **Miniatures** : LiipImagine avec le driver GD, filtres `product_thumb` (400x300) et `product_detail` (800x600). Une image de repli en SVG est prévue pour les produits sans image.
- **Mise en page** : layout en français, navigation par catégorie, CSS responsive avec propriétés logiques (en vue du futur affichage en arabe, de droite à gauche), aucun CDN. Le bloc FrankenPHP a été retiré.

## Raison

Étape 6 de `PLAN.md` : vitrine publique avant le panier (Live Components) et l'authentification. Les contrôleurs restent maigres : les requêtes sont dans les repositories, le formatage dans des extensions Twig.

## Vérification

`verificateur` : **OK**.

- Ce qui passe :
  - `lint:container`, `lint:twig`, `lint:yaml`, `cache:clear`, `doctrine:schema:validate` et `debug:router` ;
  - pages en 200 : `/`, `/catalogue`, `/catalogue?page=2`, `/catalogue/cordes`, et un produit actif ;
  - pages en 404 : slug inconnu, `?page=99`, produit inactif, UUID inexistant ;
  - les miniatures sont servies en `image/jpeg` ;
  - contrôles statiques conformes : `strict_types`, aucun float, aucune requête Doctrine dans les contrôleurs, aucun CDN, aucun `|raw`.
- Réserves :
  - la suite PHPUnit est vide ;
  - l'image de repli SVG n'a pas été vérifiée de bout en bout, car tous les produits de démo ont une image ;
  - `assets/app.js` contient encore le `console.log` d'origine.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire », « Points ouverts ».

## Message de commit proposé

```
feat: catalogue public (accueil, liste paginée, filtre catégorie, détail), prix en centimes et miniatures LiipImagine
```
