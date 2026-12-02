# 0004 — Panier actif en session, distinct de l'entité `Order`

- **Date :** 2026-12-02
- **Statut :** accepté (étape 8 de `PLAN.md`)

## Contexte

CLAUDE.md §4.2 impose un panier géré par `App\Service\CartService` en session (`RequestStack::getSession()`), limité aux paires `[productUuid => quantity]`. Or le modèle de données (ADR 0003) fait aussi démarrer une `Order` au statut `OrderStatus::Cart` (`initial_marking: cart`), et `Order::addItem()` n'est autorisé qu'à ce statut. Les fixtures créent d'ailleurs des commandes au statut `cart`. Deux notions de « panier » coexistent donc : il faut fixer laquelle fait foi et quand l'une devient l'autre.

Contraintes : accès anonyme au panier, prix jamais figés avant la commande, aucun `float`, aucune modification de statut hors workflow, contrôle des entrées venant du navigateur (arguments des `LiveAction`).

## Décision

1. **Le panier actif vit uniquement en session**, sous la clé `app_cart`, au format `array<string, int>` : UUID du produit au format RFC 4122 canonique (minuscules) → quantité entière. Aucune entité `Order` n'est créée ni lue à l'étape 8. Le panier est accessible aux visiteurs anonymes.
2. **Rien d'autre n'est stocké en session** : nom, prix, image et stock sont **relus en base** à chaque affichage ; un prix modifié dans le back-office s'applique immédiatement au panier.
3. **Règles de quantité** : minimum 1 par ligne (une quantité < 1 supprime la ligne) ; maximum `min(stock, 10)` par ligne (`CartService::MAX_QUANTITY_PER_LINE = 10`) ; au plus 50 lignes distinctes (`MAX_LINES`, borne la taille de la session). Toute quantité excessive est **plafonnée** (avec message), jamais refusée en bloc.
4. **Produit indisponible** (UUID inconnu, produit supprimé, `isActive = false`, stock à 0) : à la lecture, la ligne est **purgée de la session avec un message** affiché dans le panier (« X n'est plus disponible et a été retiré ») ; à l'ajout, l'opération est refusée par une exception de domaine `App\Exception\CartException`. Un UUID syntaxiquement invalide est refusé de la même façon (aucune requête SQL).
5. **Aucune réservation de stock** : le panier n'engage pas le stock. Le contrôle définitif a lieu dans la transaction de création de commande (étape 9) et la décrémentation après `pay` (étape 10, `Product::decreaseStock()`).
6. **Passage panier → commande (étape 9)** : `cart` reste un état du workflow (imposé par CLAUDE.md §4.3), mais **transitoire** : le service de checkout crée l'`Order` (marquage initial `cart`), y ajoute les lignes snapshot via `Order::addItem()` à partir des produits relus en base, applique la transition `checkout` (`cart` → `pending_payment`) et persiste le tout **dans une même transaction**, puis vide le panier de session. Aucune `Order` au statut `cart` n'est destinée à persister durablement côté boutique. Les commandes `cart` des fixtures sont des données de démonstration du back-office ; leur révision (passage par transitions) relève de l'étape 9.
7. **Cycle de vie de la session** : à la connexion, la stratégie de fixation de session `migrate` (défaut Symfony) conserve les attributs, donc le panier anonyme est conservé ; à la déconnexion, la session est invalidée et le panier est perdu (comportement accepté).

## Conséquences

- Le panier ne touche ni au schéma ni au workflow : aucune migration à l'étape 8.
- Le total affiché est toujours cohérent avec les prix courants ; le snapshot de prix n'existe qu'au niveau d'`OrderItem`, au moment de la commande.
- Le compteur d'articles de l'en-tête lit la session sans requête SQL ; il peut être momentanément surévalué si un produit est désactivé entre deux visites (corrigé à l'ouverture du panier).
- Pour ne pas démarrer une session (et rendre la réponse `private`) sur chaque page pour un simple visiteur, la lecture du compteur renvoie 0 sans toucher à la session quand aucune session n'existe encore.
- Le panier n'est pas partagé entre appareils et ne survit pas à la déconnexion.

## Alternatives écartées

- **Panier persistant en base (`Order` au statut `cart`, une par utilisateur)** : contredit CLAUDE.md §4.2, impose un utilisateur (`orders.user_id` obligatoire), multiplie les écritures et des commandes `cart` orphelines à purger.
- **Stocker prix / nom en session** : risque d'afficher un prix périmé ou falsifié ; le snapshot appartient à `OrderItem`, pas au panier.
- **Purge silencieuse sans message** : l'acheteur verrait sa ligne disparaître sans explication.
- **Refus d'une quantité supérieure au stock** : plus frustrant qu'un plafonnement explicite.
- **Réservation de stock au panier** : nécessite expiration et tâche de nettoyage, disproportionné pour un démonstrateur.
