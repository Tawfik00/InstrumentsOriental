# Mémoire du projet

Mémoire partagée et versionnée : décisions, préférences, points ouverts. À mettre à jour à la fin de chaque tâche significative.

## Point de reprise

- **2026-11-30** — Branche `fearture/01-claude-first-tests`. Dépôt toujours en pré-installation : documentation et configuration uniquement. Étape 0 de `PLAN.md` tranchée dans le `README.md` (commit `7d88ede`) : instruments orientaux, public cible, langues anglais + arabe (voir « Décisions »). `documentation-dev/` ne contenait que `_modele.md` avant la fiche de cette session. Aucun squelette Symfony, aucun `compose.yaml`, aucun test. Prochaine étape : étape 1 (stack Docker, agent `devops`) de `PLAN.md`.

## À faire

- [ ] Créer la stack Docker de dev (`compose.yaml` : `nginx`, `php` 8.5-fpm, `database` MariaDB 11.4, `phpmyadmin`, `mailer` Mailpit) — agent `devops`
- [ ] Générer le squelette Symfony 7.4 LTS `--webapp` — agent `dev-symfony`
- [ ] Installer les bundles de la stack (Vich, Liip, EasyAdmin 5, Symfony UX, fixtures + Foundry)
- [ ] Rédiger `docs/devops/docker-setup.md` et `docs/architecture/overview.md` — agent `redacteur-docs`
- [ ] Mettre en place la CI GitHub Actions (préproduction)

## Décisions

- Fixtures de démo : `doctrine/doctrine-fixtures-bundle` + `zenstruck/foundry` (2026-11-26).
- Poste de dev : PHP 8.4 minimum, Composer et Symfony CLI aussi installés dans WSL pour l'outillage local ; le projet s'exécute toujours dans Docker (commandes via `docker compose exec php`, pas de `symfony serve`) (2026-11-27).
- Traçabilité : la session principale (jamais un sous-agent) rédige une fiche `documentation-dev/` par action ou enchaînement, selon `_modele.md`, à partir des comptes rendus « Fin de mission » normalisés des agents ; `redacteur-docs` se limite à `docs/` et `README.md` (2026-11-30).
- Famille d'instruments : **instruments de musique orientaux** — oud, qanûn, ney, derbouka, daf / bendir, riq, duduk (source : `README.md`, 2026-11-30).
- Public cible : passionnés de musique et acheteurs d'instruments orientaux d'exception (source : `README.md`, 2026-11-30).
- Langues de la future traduction : anglais et arabe (source : `README.md`, 2026-11-30).

## Points ouverts

- Catégorisation du catalogue (entité catégorie / type d'instrument : cordes, vents, percussions ?) : **à décider** à l'étape 4 (agent `architecte`) — ne pas inventer.
- Traduction en arabe : écriture de droite à gauche (RTL) à prévoir dans les gabarits Twig et la feuille de style le moment venu (étape « Plus tard » de `PLAN.md`).
- `README.md` : la ligne `[VOTRE CHOIX]` subsiste sous la liste des instruments (à retirer par l'humain).
