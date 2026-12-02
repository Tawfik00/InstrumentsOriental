# Photos réelles des instruments de démo

- **Date** : 2026-12-02 12:47
- **Branche** : feature/07-authentification

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Diagnostic de l'affichage des images (branche 07 créée avant la fusion de l'étape 6, corrigé par l'humain) ; recherche, choix et mise au format de 12 photos libres de Wikimedia Commons ; crédits ; rechargement des fixtures ; fiche et mémoire — OK |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `fixtures/images/oud-damas.jpg` — modifié
- `fixtures/images/oud-turc.jpg` — modifié
- `fixtures/images/oud-collection.jpg` — modifié
- `fixtures/images/qanun-egyptien.jpg` — modifié
- `fixtures/images/qanun-turc.jpg` — modifié
- `fixtures/images/ney-kurde.jpg` — modifié
- `fixtures/images/ney-turc.jpg` — modifié
- `fixtures/images/duduk-armenien.jpg` — modifié
- `fixtures/images/derbouka-cuivre.jpg` — modifié
- `fixtures/images/daf-persan.jpg` — modifié
- `fixtures/images/bendir-marocain.jpg` — modifié
- `fixtures/images/riq-egyptien.jpg` — modifié
- `fixtures/images/CREDITS.md` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_12-47_Photos-reelles-instruments.md` — créé

## Résumé des changements

- Les 12 visuels générés (dégradé et nom de l'instrument) sont remplacés par de vraies photos d'instruments, sous licence libre (CC0, CC BY-SA) et issues de Wikimedia Commons. Les noms de fichiers sont inchangés : ni `AppStory` ni le code ne sont modifiés.
- Les photos sont mises au format 1200x900 (4:3, environ 35 à 155 Ko) :
  - les photos proches du 4:3 sont recadrées ;
  - les instruments très hauts ou très allongés (ouds, ney, duduk) sont centrés sur un fond flouté tiré de la même photo ;
  - le ney persan a été pivoté à l'horizontale.
- `fixtures/images/CREDITS.md` indique, pour chaque fichier, l'œuvre d'origine, l'auteur et la licence.
- Les fixtures ont été rechargées et le cache LiipImagine vidé.

## Raison

Demande humaine : afficher de vraies photos d'instruments à la place des visuels générés à l'étape 5.

## Vérification

Sans objet pour `verificateur` : aucun code ni aucune configuration modifiés, seulement des images et un fichier Markdown. Contrôles faits par la session principale :
- `doctrine:fixtures:load -n` passe ;
- les fichiers copiés dans `public/uploads/products/` sont identiques aux sources ;
- les miniatures `product_thumb` répondent 200 `image/jpeg` après vidage du cache ;
- planche contact des 12 photos contrôlée visuellement.

## Mémoire

`.claude/MEMORY.md` : « Décisions » (photos libres et crédits), « Points ouverts » (crédits à afficher sur le site).

## Message de commit proposé

```
feat: vraies photos d'instruments (Wikimedia Commons, licences libres) pour les données de démo
```
