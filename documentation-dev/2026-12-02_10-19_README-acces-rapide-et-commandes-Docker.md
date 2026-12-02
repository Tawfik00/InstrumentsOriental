# README : accès rapide et commandes Docker

- **Date** : 2026-12-02 10:19
- **Branche** : feature/04-install-bundles

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | ajout des deux sections au début du README, rédaction de la fiche |

## Fichier(s) modifié(s)

- `README.md` — modifié
- `documentation-dev/2026-12-02_10-19_README-acces-rapide-et-commandes-Docker.md` — créé

## Résumé des changements

- Section « Accès rapide (environnement de dev) » : tableau des URL Nginx (:8000), phpMyAdmin (:8080), Mailpit (:8025), ports repris de `compose.yaml`.
- Section « Commandes Docker principales » : démarrage, état, logs, shell, console Symfony, Composer, redémarrage, arrêt, suppression (avec avertissement sur `down -v`).

## Raison

Demande de l'utilisateur : disposer en tête du README des liens et commandes du quotidien.

## Vérification

Sans objet (documentation uniquement). Ports et volume nommé `database_data` vérifiés dans `compose.yaml` ; image `php:8.5-fpm` (Debian) donc `bash` disponible.

## Mémoire

Inchangé.

## Message de commit proposé

```
docs: ajouter les liens localhost et les commandes Docker en tête du README
```
