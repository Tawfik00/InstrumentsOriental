# Étape 2 — Vérification et clôture du squelette Symfony 7.4

- **Date** : 2026-12-02 09:58
- **Branche** : fearture/03-install-dev-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Vérification de l'étape 2 (squelette, `.env`, page d'accueil, BDD, linters), mise à jour du plan et de la mémoire, rédaction de la fiche |

**Échecs et reprises** : aucun. Le squelette était déjà généré dans l'arbre de travail, donc aucune installation supplémentaire et aucun passage de `dev-symfony`.

## Fichier(s) modifié(s)

- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_09-58_Etape-2-verification-squelette-Symfony.md` — créé

## Résumé des changements

- Constat : le squelette Symfony 7.4.25 `--webapp` est présent (`composer.json` avec `php >=8.5` et `extra.symfony.docker: false`). `compose.yaml` est inchangé et il n'y a pas de `compose.override.yaml`.
- `.env` : `DATABASE_URL` pointe vers `database:3306` (MariaDB 11.4.14) et `MAILER_DSN=smtp://mailer:1025`. `APP_SECRET` de dev est dans `.env.dev`.
- Connexion MariaDB vérifiée (`dbal:run-sql "SELECT VERSION()"`).
- `http://localhost:8000` sert « Welcome to Symfony! » via Nginx → php-fpm, ce qui confirme la liaison restée en attente à l'étape 1. Le statut HTTP 404 est normal tant qu'aucune route n'existe.
- `.env.local`, `var/`, `vendor/` et `config/secrets/prod/prod.decrypt.private.php` sont ignorés par Git.
- Cases de l'étape 2 cochées dans `PLAN.md`. Point de reprise, « À faire » et « Points ouverts » mis à jour dans la mémoire (les pièges de l'étape 2, désormais résolus, sont retirés).

## Raison

Clore l'étape 2 de `PLAN.md` avant de passer à l'étape 3 (installation des bundles).

## Vérification

Contrôles lancés par la session principale, pas par `verificateur`, car aucun code applicatif n'a été modifié :
- `lint:container` OK
- `lint:twig` OK
- `lint:yaml` OK
- PHPUnit opérationnel, aucun test pour l'instant

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire » et « Points ouverts » mis à jour.

## Message de commit proposé

```
feat: squelette Symfony 7.4 LTS webapp configuré pour la stack Docker
```
