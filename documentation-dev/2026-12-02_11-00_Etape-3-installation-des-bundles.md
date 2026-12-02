# Étape 3 — Installation des bundles de la stack

- **Date** : 2026-12-02 11:00
- **Branche** : feature/04-install-bundles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, contrôle de la présence de `symfony/security-csrf`, rédaction de la fiche et mise à jour de la mémoire |
| dev-symfony | sonnet | Installation des bundles via `composer require` (deux lots), enregistrement manuel de Vich et Liip, config minimale Vich, ajout de `strict_types` aux fichiers générés — OK |
| verificateur | haiku | Lints conteneur / Twig / YAML, `cache:clear`, PHPUnit (aucun test), routes, HTTP — **OK** |

**Échecs et reprises** : aucun

## Fichier(s) modifié(s)

- `composer.json` — modifié
- `composer.lock` — modifié
- `symfony.lock` — modifié
- `config/bundles.php` — modifié
- `config/reference.php` — modifié
- `importmap.php` — modifié
- `assets/controllers.json` — modifié
- `phpunit.dist.xml` — modifié
- `config/packages/twig_component.yaml` — créé
- `config/packages/workflow.yaml` — créé
- `config/packages/zenstruck_foundry.yaml` — créé
- `config/packages/vich_uploader.yaml` — créé
- `config/routes/easyadmin.yaml` — créé
- `config/routes/ux_live_component.yaml` — créé
- `src/DataFixtures/AppFixtures.php` — créé
- `src/Story/AppStory.php` — créé
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_11-00_Etape-3-installation-des-bundles.md` — créé

## Résumé des changements

- Versions installées : `vich/uploader-bundle` 3.0.0, `liip/imagine-bundle` 2.19.0, `easycorp/easyadmin-bundle` 5.10.4, `symfony/ux-twig-component` 3.8.0, `symfony/ux-live-component` 3.8.1, `symfony/ux-turbo` 3.8.0 (déjà présent), `symfony/workflow` 7.4.24 ; en dev : `doctrine/doctrine-fixtures-bundle` 4.3.1, `zenstruck/foundry` 2.17.1.
- Recettes Vich et Liip ignorées (recipes-contrib) : bundles enregistrés à la main dans `config/bundles.php` ; `vich_uploader.yaml` minimal (`db_driver: orm`, sans mapping) car Vich ne compile pas sans. Liip sans configuration (aucun filtre).
- `workflow.yaml` vide (`workflows: null`) : `order_process` viendra à l'étape commande.
- Recette EasyAdmin : `config/routes/easyadmin.yaml` créé, aucun Dashboard (étape back-office).
- `declare(strict_types=1);` rétabli dans `config/bundles.php` et ajouté aux fichiers générés `AppFixtures.php` et `AppStory.php`.
- Modification de l'humain conservée (`phpstan/phpdoc-parser` ^2.6). `compose.yaml` et `.env` inchangés.

## Raison

Étape 3 de `PLAN.md` : disposer de toutes les briques de la stack avant le modèle de données.

## Vérification

`verificateur` : **OK** — `lint:container`, `lint:twig`, `lint:yaml` (30 fichiers), `cache:clear` et `bin/phpunit` (« No tests executed », bootstrap Foundry OK) en code 0. Route `ux_live_component` présente ; aucune route admin (normal, pas de Dashboard). `http://localhost:8000/` répond (404 « Welcome to Symfony! », aucune route `/`). Réserve non bloquante : `http://nginx/` non joint depuis le conteneur `php`.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire », « Points ouverts ».

## Message de commit proposé

```
chore: installer les bundles de la stack (Vich, Liip, EasyAdmin 5, UX, Workflow, Foundry)
```
