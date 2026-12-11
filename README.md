# TP-WEB2026-Symfony-With-Claude

[![CI](https://github.com/Tawfik00/InstrumentsOriental/actions/workflows/ci.yml/badge.svg)](https://github.com/Tawfik00/InstrumentsOriental/actions/workflows/ci.yml)

Création d'un site d'e-commerce sur les instruments de musique orientaux.

## Accès rapide (environnement de dev)

| Service | URL |
|---------|-----|
| Site Symfony (Nginx) | <http://localhost:8000> |
| phpMyAdmin | <http://localhost:8080> |
| Mailpit (emails capturés) | <http://localhost:8025> |

## Commandes Docker principales

```bash
docker compose up -d --build      # construire et démarrer la stack

docker compose exec php bash      # ouvrir un shell dans le conteneur php

docker compose down               # arrêter et supprimer les conteneurs (données BDD conservées)

```

## Projet instruments de musique

Choix de la famille ou des sortes d'instruments :
Oud, Qanûn,Ney, Derbouka, Daf ou bendir, Riq, Duduk
[VOTRE CHOIX]

## Liste des commandes claudes

- [Complètes](https://github.com/WebDevCF2m2026/Cours-Claude-Code-novembre-2026/blob/main/README.md)
- [Résumé](RESUME.md)

- [Conversation utilisateur/Claude](CONVERSATION.md)

## Documentation

- [Vue d'ensemble de l'architecture](docs/architecture/overview.md) : stack, couches, parcours, workflow de commande, sécurité, tests.
- [Schéma de la base de données](docs/architecture/database-schema.md).
- [Décisions d'architecture (ADR 0001 à 0006)](docs/architecture/decisions/).
- [Stack Docker de dev](docs/devops/docker-setup.md) : services, variables `DOCKER_*`, premier démarrage, comptes de démo, dépannage.

## Prérequis à installer

[Prérequis à installer pour le projet](PREREQUIS.md)

## Plan pour bien débuter

[Plan pour débuter](PLAN.md)

# E-Commerce Sandbox (Symfony 7.4 LTS)

**Objectif** : Présentation d'une famille d'instruments de musique orientaux. Ce dépôt contient une plateforme e-commerce factice (sandbox / démonstrateur technique) construite avec **Symfony 7.4 LTS**.
L'objectif est de produire un code de qualité production (architecture propre, typage strict, transactions ACID) tout en simulant les processus externes lourds (paiement, expédition, emails).

**Public cible** : Passionnés de musique et acheteurs d'instruments orientaux d'exception liés à ceux-ci. 

**Langue du projet** : Ce projet se fait entièrement en français : code (commentaires, messages de validation, noms de commits), documentation, et échanges. Par contre, il sera dans un second temps mis en dans des langues étrangères 
- anglais
- arabe
  

**Stack** : Symfony 7.4 LTS --webapp | PHP 8.5 | MariaDB 11.4 | Docker en development | ImportMap | AssetMapper | Symfony UX.

**Stack Docker de dev** : 

En `WSL` sous Windows 11, utilisation d'images Docker

5 services : `nginx`, `php` (8.5-fpm), `database` (MariaDB 11.4), `phpmyadmin`, `mailer` (Mailpit). 
- **Langage :** PHP 8.5+ (`declare(strict_types=1);` obligatoire en haut de chaque fichier PHP).
- **ORM :** Doctrine ORM 3.x (Migrations obligatoires, aucun `doctrine:schema:update --force`).
- **Front-end :** Twig + **AssetMapper** (zéro Node.js / Webpack) + **Symfony UX** (`ux-twig-component`, `ux-live-component`, `ux-turbo`).
- **Gestion des Images :** `VichUploaderBundle` + `LiipImagineBundle` pour la génération de miniatures, stockées dans `public/uploads/products/`.
- **Back-office :** `EasyAdminBundle` 5.

**Environnements** : dev (Docker local) → préproduction (GitHub CI) | La production se fera dans un second temps.

