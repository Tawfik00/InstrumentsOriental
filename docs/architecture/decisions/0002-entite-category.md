# 0002 — Catégorisation du catalogue par une entité `Category`

- **Date :** 2026-12-02
- **Statut :** accepté (choix de l'humain le 2026-12-02, détails fixés par l'agent `architecte`)

## Contexte

Le cahier des charges laisse au stagiaire le choix d'une « catégorie ou type d'instrument ». Le catalogue porte sur les instruments orientaux : oud, qanûn, ney, duduk, derbouka, daf / bendir, riq. L'humain a tranché pour une entité `Category` éditable dans EasyAdmin.

## Décision

- Entité `Category` (table `categories`) : `id` UUIDv7, `name` unique (100), `slug` unique (100, minuscules et tirets), `description` facultative, `position` (ordre d'affichage, entier ≥ 0).
- `Product` → `ManyToOne` `Category`, **obligatoire** (`nullable: false`), `onDelete: 'RESTRICT'` : une catégorie contenant des produits ne peut pas être supprimée.
- Une seule catégorie par produit, pas de hiérarchie.
- Catégories de démo : Cordes (`cordes` — oud, qanûn), Vents (`vents` — ney, duduk), Percussions (`percussions` — derbouka, daf / bendir, riq).
- Le slug sert au filtrage public du catalogue ; il est saisi (back-office) ou fourni par les fixtures, sa génération automatique pourra être ajoutée à l'étape 11.

## Conséquences

- Le back-office gère les catégories sans déploiement ; une nouvelle famille d'instruments ne demande pas de migration.
- Tout produit est classé : le catalogue peut être filtré sans cas « sans catégorie ».
- Avant de supprimer une catégorie, il faut réaffecter ses produits (erreur de contrainte sinon : prévoir un message clair dans EasyAdmin).
- Les libellés sont en français uniquement ; leur traduction (anglais, arabe) reste à concevoir.

## Alternatives écartées

- **Enum PHP `InstrumentFamily`** : simple, mais non éditable dans le back-office et toute nouvelle famille impose code + migration.
- **Champ texte libre sur `Product`** : pas de cohérence, filtrage peu fiable.
- **Arborescence (catégorie parente)** ou **ManyToMany** : inutiles pour trois familles stables, complexité non justifiée.
- **Catégorie facultative / `SET NULL`** : produirait des produits orphelins invisibles dans le filtrage.
