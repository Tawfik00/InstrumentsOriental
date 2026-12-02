# Diagnostic Claude Code (/doctor) et allègement de CLAUDE.md

- **Date** : 2026-11-30 16:20
- **Branche** : fearture/03-install-dev-symfony

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Diagnostic `/doctor` en lecture seule, application des deux changements validés par l'humain, rédaction de la fiche |

## Fichier(s) modifié(s)

- `CLAUDE.md` — modifié
- `documentation-dev/2026-11-30_16-20_Diagnostic-Claude-Code-et-allegement-CLAUDE-md.md` — créé

Hors dépôt : `~/.claude/settings.json` (réglage utilisateur, non versionné) — modifié.

## Résumé des changements

- Diagnostic :
  - installation native saine, Claude Code 2.1.332 à jour ;
  - aucun hook, aucun refus de commande ;
  - 10 agents du projet aux en-têtes valides ;
  - trop peu d'historique (4 sessions, une seule journée) pour juger des extensions inutilisées.
- `CLAUDE.md` §1 : phrase périmée corrigée (`compose.yaml` existe depuis l'étape 1).
- `CLAUDE.md` §6 : retrait de la liste des agents par modèle, déjà fournie à chaque session par les en-têtes des agents et détaillée dans `.claude/models.md`.
- `~/.claude/settings.json` : `permissions.defaultMode` réglé sur `auto`, pour tous les projets de l'utilisateur.

## Raison

Demande de l'humain (`/doctor`) ; changements validés par l'humain.

## Vérification

Sans objet (aucun code modifié).

## Mémoire

Inchangé.

## Message de commit proposé

```
docs: actualise l'état du dépôt et allège la section agents de CLAUDE.md
```
