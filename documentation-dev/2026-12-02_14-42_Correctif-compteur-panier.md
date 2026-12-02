# Correctif — compteur du panier non rafraîchi

- **Date** : 2026-12-02 14:42
- **Branche** : feature/09-commande

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Diagnostic et correctif — OK. Le serveur a été mis hors de cause par une simulation curl et le journal du profiler (aucune requête `CartCounter/refresh` après `AddToCartButton/add`). L'erreur JavaScript a été reproduite dans Edge headless, piloté par le protocole DevTools. |
| verificateur | haiku | Lints, PHPUnit, HTTP (identifiants uniques, plus de `attr(disabled)`), diff limité à 2 fichiers — **OK** |

**Échecs et reprises** : aucun.

## Fichier(s) modifié(s)

- `templates/components/AddToCartButton.html.twig` — modifié
- `templates/catalogue/_card.html.twig` — modifié
- `documentation-dev/2026-12-02_14-42_Correctif-compteur-panier.md` — créé

## Résumé des changements

- **Bug signalé par l'humain :** après « Ajouter au panier », le compteur « Panier (N) » de l'en-tête ne changeait qu'après rechargement de la page.
- **Cause :**
  - le bouton utilisait `data-loading="attr(disabled)"`, une directive inexistante ;
  - à la connexion du composant, ux-live-component levait `Error: Unknown data-loading action "attr"` ;
  - le composant restait à moitié initialisé : l'action `add` fonctionnait, mais l'événement `cart:updated` n'était jamais diffusé au `CartCounter`.
  - Sur `/panier`, le composant `Cart` (sans cette directive) rafraîchissait bien le compteur.
- **Correctifs :**
  - `data-loading="addAttribute(disabled)"` (syntaxe valide) ;
  - identifiant unique `id="add-to-cart-{{ product.id }}"` sur chaque bouton des cartes du catalogue, où les 9 composants partageaient le même identifiant généré.

## Raison

Respecter la réactivité attendue du panier (`CLAUDE.md` §4.2) : mise à jour du compteur sans rechargement.

Le défaut n'avait pas été vu à l'étape 8, parce que les contrôles par curl n'exécutent pas le JavaScript.

## Vérification

- **Navigateur Edge headless :**
  - aucune erreur en console ;
  - après un clic, la requête `CartCounter/refresh` part bien ;
  - le compteur passe de 0 à 1 (catalogue, 1er produit), de 1 à 2 (fiche produit), puis de 2 à 3 (catalogue, 4e produit), sans rechargement.
- **`verificateur` : OK.**
  - Commandes : `lint:twig`, `lint:container` et `lint:yaml` OK ; PHPUnit : 36 tests, 80 assertions, 0 échec.
  - HTML : 9 identifiants distincts, plus aucune occurrence de `attr(disabled)`.
- **Outillage :**
  - le script de test navigateur est conservé dans `var/cdp/cdp.js` (dossier `var/` ignoré par git) ;
  - il se lance avec le `node.exe` Windows et Edge démarré avec `--headless=new --remote-debugging-port=9333`.

## Mémoire

`.claude/MEMORY.md` : « Points ouverts » (contrôle navigateur nécessaire pour le JavaScript des composants Live).

## Message de commit proposé

```
fix: compteur du panier rafraîchi sans rechargement (directive data-loading invalide, identifiants uniques)
```
