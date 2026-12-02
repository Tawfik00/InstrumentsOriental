# Étape 7 — Authentification (et corrections de l'audit de sécurité)

- **Date** : 2026-12-02 13:32
- **Branche** : feature/07-authentification

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus | Orchestration, choix des corrections à appliquer après audit, acceptation documentée du point B3, fiche, `PLAN.md` et mémoire |
| dev-symfony | sonnet | Connexion, déconnexion, inscription, page compte, navigation selon le rôle, throttling — OK (contrôles curl) |
| auditeur-securite | opus | Audit obligatoire après authentification : 0 critique, 0 haute, 1 moyenne, 5 basses — rapport |
| dev-symfony | sonnet | Corrections M1, B1, B2, B5 — OK (contrôles curl) |
| devops | sonnet | Correction B4 (en-têtes HTTP nginx) + `expose_php = Off` — OK |
| verificateur | haiku | Lints, `cache:clear`, `debug:router`, PHPUnit, parcours HTTP, en-têtes, contrôles statiques — tous OK ; verdict formel « ÉCHEC » dû uniquement à `composer validate` (voir ci-dessous) |

**Échecs et reprises** :
- `verificateur` a rendu un verdict formel ÉCHEC, causé uniquement par `composer validate`.
- Ce n'est pas une erreur : la commande signale des « publish errors » (`name` et `description` absents de `composer.json`) mais indique « valid for simple usage ». Ces champs ne servent qu'à publier un package, pas à une application (`type: project`). Le défaut existait déjà avant l'étape 7.
- Aucune reprise nécessaire.

## Fichier(s) modifié(s)

- `config/packages/security.yaml` — modifié
- `config/packages/framework.yaml` — modifié
- `config/packages/translation.yaml` — modifié
- `config/reference.php` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `src/Controller/SecurityController.php` — créé
- `src/Controller/RegistrationController.php` — créé
- `src/Controller/AccountController.php` — créé
- `src/Dto/RegistrationData.php` — créé
- `src/Form/RegistrationFormType.php` — créé
- `src/Service/UserRegistration.php` — créé
- `src/Service/RegistrationRateLimiter.php` — créé
- `src/Service/EmailAlreadyUsedException.php` — créé
- `src/EventSubscriber/LoginTimingSubscriber.php` — créé
- `templates/security/login.html.twig` — créé
- `templates/security/register.html.twig` — créé
- `templates/account/index.html.twig` — créé
- `templates/base.html.twig` — modifié
- `assets/styles/app.css` — modifié
- `docker/nginx/default.conf` — modifié
- `docker/php/php.ini` — modifié
- `PLAN.md` — modifié
- `.claude/MEMORY.md` — modifié
- `documentation-dev/2026-12-02_13-32_Etape-7-authentification.md` — créé

## Résumé des changements

### Authentification

- **Configuration de sécurité :**
  - utilisateurs chargés depuis l'entité `User` (par e-mail) ;
  - connexion par formulaire (`form_login`) protégée par CSRF ;
  - `ROLE_ADMIN` hérite de `ROLE_USER` ;
  - `/admin` est réservé à `ROLE_ADMIN`, `/compte` à `ROLE_USER` ;
  - blocage après 5 tentatives de connexion ratées en 15 minutes (`symfony/rate-limiter` installé).
- **Routes :** `/connexion`, `/deconnexion` (POST uniquement, jeton CSRF), `/inscription`, `/compte`.
- **Inscription :**
  - le formulaire utilise un DTO `RegistrationData`, donc le mot de passe en clair ne passe jamais par l'entité ;
  - mot de passe de 12 caractères minimum, avec contrôle de robustesse `PasswordStrength` (hors ligne) ;
  - message d'unicité de l'e-mail neutre ;
  - le service `UserRegistration` hache le mot de passe et attribue `ROLE_USER` uniquement ;
  - l'utilisateur est connecté automatiquement après son inscription.
- **Navigation :** elle dépend de l'état de connexion, le lien « Administration » n'apparaît que pour `ROLE_ADMIN`, et les messages flash s'affichent dans le layout.
- **Langue :** `default_locale` passe à `fr`, pour que les erreurs de sécurité et de validation s'affichent en français.

### Corrections de l'audit

- **M1 — énumération de comptes par l'inscription :** limiteur `registration`, 5 soumissions par heure et par IP, réponse 429 au-delà.
- **B1 — oracle temporel sur la connexion :** `LoginTimingSubscriber` effectue une vérification factice quand l'utilisateur est inconnu. Mesuré : 0,44 s dans les deux cas, contre 0,039 s et 0,44 s avant.
- **B2 — déconnexion :** passée en POST avec CSRF. Un GET répond 405 ; un POST venant d'une autre origine ou sans jeton répond 403.
- **B4 — en-têtes HTTP :** nginx envoie `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff` et `Referrer-Policy`. `X-Powered-By` est masqué par `expose_php = Off`.
- **B5 — inscriptions concurrentes :** la `UniqueConstraintViolationException` devient une erreur de formulaire neutre (422) au lieu d'une erreur 500.
- **B3 — verrouillage à distance d'un compte :** accepté et non corrigé.
  - Le throttling compte aussi les POST de connexion rejetés pour CSRF invalide.
  - Une page tierce peut donc verrouiller le compte d'une victime pendant 15 minutes, depuis l'adresse IP de la victime.
  - L'impact est jugé faible, et le risque est noté dans la mémoire.

## Raison

Étape 7 de `PLAN.md` et exigences de `CLAUDE.md` §4.5 : mots de passe hachés, CSRF, rôles, et audit obligatoire après l'authentification.

## Vérification

`verificateur` : tous les contrôles de l'étape passent.

- **Commandes :** `lint:container`, `lint:twig` (8 fichiers), `lint:yaml`, `cache:clear`, mapping Doctrine et `debug:router` sont OK.
- **Parcours HTTP :**
  - `/compte` sans être connecté redirige vers `/connexion` ;
  - la connexion du client fonctionne ;
  - un GET sur `/deconnexion` répond 405 ;
  - une déconnexion venant d'une autre origine répond 403 ;
  - une déconnexion légitime fonctionne ;
  - une connexion venant d'une autre origine est refusée.
- **En-têtes :** présents, et `X-Powered-By` est absent.
- **Contrôles statiques :** `strict_types`, aucun champ `roles` dans le formulaire, aucun `|raw`, aucun float, aucun `setStatus(`.

Réserves :
- verdict formel « ÉCHEC » à cause de `composer validate` uniquement (avertissement de publication sans objet, voir plus haut) ;
- PHPUnit ne contient toujours aucun test ;
- le refus 403 de `/admin` pour un client ne peut pas être démontré tant que la route n'existe pas (étape 11).

## Mémoire

`.claude/MEMORY.md` : « Point de reprise », « À faire », « Décisions » (choix d'authentification, B3 accepté), « Points ouverts » (vérification d'e-mail, CSP, préprod).

## Message de commit proposé

```
feat: authentification (connexion, inscription, compte) durcie après audit de sécurité
```
