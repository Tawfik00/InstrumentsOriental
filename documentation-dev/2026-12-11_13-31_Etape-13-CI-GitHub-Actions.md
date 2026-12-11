# Étape 13 (partie 1) : CI GitHub Actions

- **Date** : 2026-12-11 13:31
- **Branche** : feature/13-ci-preprod

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| (session précédente, non tracée) | inconnu | rédaction de `.github/workflows/ci.yml`, de `docs/devops/github-actions.md` et du badge du `README.md` : aucun compte rendu « Fin de mission » disponible |
| session principale | opus (claude-opus-5-5) | relecture des fichiers, exécution locale des contrôles de la CI dans le conteneur `php`, rédaction de la fiche, mise à jour de la mémoire |

**Échecs et reprises** : la délégation à `verificateur` a été refusée par le mode de permissions ; la session principale a lancé elle-même les mêmes contrôles.

## Fichier(s) modifié(s)

- `.github/workflows/ci.yml` — créé
- `docs/devops/github-actions.md` — créé
- `README.md` — modifié (badge CI)
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-11_13-31_Etape-13-CI-GitHub-Actions.md` — créé

## Résumé des changements

- Workflow `CI` : un seul job, `qualite-et-tests`. Il se lance à chaque `push` et à chaque `pull_request` vers `main`, avec `permissions: contents: read`, `concurrency` (annulation de l'exécution en cours) et un délai maximal de 20 min.
- PHP 8.5 via `setup-php` (extensions alignées sur `docker/php/Dockerfile`), service `mariadb:11.4` avec healthcheck et cache Composer.
- Étapes : `composer validate`, `composer install`, `composer audit`, `importmap:audit`, lints (conteneur, Twig, YAML), warmup dev puis PHPStan, PHP-CS-Fixer, droits sur `app\_test%`, création de la base de test, migrations, `doctrine:schema:validate`, PHPUnit.
- Aucun secret réel : seulement des mots de passe jetables propres au job.
- La documentation `docs/devops/github-actions.md` décrit les déclencheurs, l'environnement, le tableau des étapes, comment lire un échec, comment reproduire en local (y compris les migrations sur une base jetable `ci_test`) et les limites connues.

## Raison

Étape 13 de `PLAN.md` : la CI tient lieu de préproduction logicielle et reprend les contrôles de la checklist préprod (audit de l'étape 12). Le déploiement sur le VPS (`docs/devops/vps-preprod.md`) reste à faire.

## Vérification

Contrôles lancés par la session principale (sans `verificateur`, voir plus haut) dans le conteneur `php` : **OK**.
- `composer validate`, `composer audit`, `importmap:audit` : OK (aucune vulnérabilité).
- `lint:container`, `lint:twig` (20 fichiers), `lint:yaml --parse-tags` (32 fichiers) : OK.
- PHPStan niveau 6 : aucune erreur. PHP-CS-Fixer : 0 fichier à corriger sur 95.
- `doctrine:schema:validate --env=test` : OK.
- PHPUnit : 257 tests, 876 assertions, OK.
- Pas encore fait : la syntaxe du workflow n'a pas été vérifiée par `actionlint`, et le workflow n'a pas encore tourné sur GitHub. À contrôler dans l'onglet Actions après le push.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » et « À faire » (CI faite, déploiement VPS à faire).

## Message de commit proposé

```
ci: intégration continue GitHub Actions (lints, audits, PHPStan, CS, migrations sur MariaDB éphémère, PHPUnit) et documentation
```
