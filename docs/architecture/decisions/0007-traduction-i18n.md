# 0007 — Traduction de l'interface publique (fr, en, ar) et écriture de droite à gauche

- **Date :** 2026-12-11
- **Statut :** accepté (étape « Plus tard » de `PLAN.md`, branche `feature/14-traduction`) ; complète les ADR 0004 (panier), 0005 (checkout) et 0006 (paiement, e-mail)

## Contexte

Choix humains déjà tranchés :

1. locale en **préfixe d'URL** `/{_locale}` : `fr` (par défaut), `en`, `ar` ;
2. **interface seulement** (gabarits, formulaires, validation, messages flash, e-mails) : noms et descriptions des produits et catégories restent monolingues, **sans changement de schéma ni migration** ;
3. le **back-office EasyAdmin reste en français**, non préfixé.

État constaté dans le code (branche `feature/14-traduction`) :

- `config/routes.yaml` charge **tous** les contrôleurs par `resource: routing.controllers` (y compris `src/Controller/Admin/OrderTransitionController`, route `/admin/commandes/...`). EasyAdmin a son propre chargeur (`easyadmin.routes`).
- Routes publiques en français dans le chemin (`/catalogue`, `/produit/{id}`, `/panier`, `/commande/...`, `/compte/...`, `/connexion`, `/inscription`, `/deconnexion`), accueil `/` (`app_home`).
- `security.yaml` : `form_login` et `logout` par **noms de route** (`app_login`, `app_logout`, cible `app_home`) ; `access_control` par **chemins** (`^/connexion`, `^/inscription`, `^/admin`, `^/commande`, `^/compte`). Les contrôleurs sensibles portent aussi `#[IsGranted]`.
- `HttpUtils::generateUri()` (security-http 7.4) passe les attributs scalaires de la requête au générateur : `_locale` est donc repris dans les redirections vers `login_path`, `default_target_path`, `failure_path` et la cible du logout.
- `LocaleListener` renseigne le paramètre `_locale` du `RequestContext` du routeur à chaque requête (y compris la sous-requête d'erreur) : tout `path()` / `generateUrl()` hérite de la locale courante.
- CSRF stateless (`submit`, `authenticate`, `logout`) fondé sur l'en-tête Origin, indépendant du chemin ; `login_throttling` indexé par identifiant + IP.
- Route des Live Components : `/_components` (`config/routes/ux_live_component.yaml`, commentaire de la recette : `prefix: '/{_locale}/_components'`).
- Textes en dur en français : gabarits (`templates/`), `RegistrationFormType` (labels, aide, `invalid_message`), contraintes des DTO et entités (`RegistrationData`, `User`, `Category`), flashes des contrôleurs, messages des exceptions de domaine (`CartException`, `CheckoutException`, `PaymentException`), `TransitionBlocker` de `OrderWorkflowGuardSubscriber`, notices de `CartService` / `CartSummary::$notices`, messages des composants Live, `UserActionRateLimiter::MESSAGE`, `OrderStatus::label()` (aussi utilisé par l'admin), objet et corps de l'e-mail de confirmation.
- Filtre `price` (`PriceExtension`) : format français écrit à la main, en arithmétique entière. Dates via `|date('d/m/Y H:i')`. `twig/intl-extra` n'est pas installé ; `symfony/intl` l'est (ICU 76 dans le conteneur).
- `assets/styles/app.css` est déjà écrit en propriétés logiques (`margin-inline`, `padding-block`, `text-align: start/end`, `inline-size`). Restes : `letter-spacing` sur `.card__category`, flèches `&larr;` / `&rarr;` de la pagination, polices sans glyphes arabes (`Georgia` pour les titres), styles en ligne `text-align: right` de l'e-mail HTML.
- Turbo Drive (ux-turbo) met à jour les attributs `lang` et `dir` de `<html>` à chaque visite (vérifié dans `assets/vendor/@hotwired/turbo`).
- `OrderConfirmationMailer::prepare()` est appelé pendant `apply('pay')`, dans la requête HTTP de l'acheteur (`FakePaymentController`), et l'envoi a lieu après le commit, dans la même requête. Les fixtures appliquent `pay` sans envoyer d'e-mail.

## Décision

### 1. Locales et paramètres

- Paramètres dans `config/services.yaml` : `app.locales: [fr, en, ar]` et `app.locales_requirement: 'fr|en|ar'` (source unique, réutilisée par les routes et `access_control`).
- `framework.enabled_locales: '%app.locales%'`, `default_locale: fr`, `translator.fallbacks: [fr]`.
- **Pas** de `set_locale_from_accept_language` global : il changerait la langue des routes non préfixées (back-office).

### 2. Routage

- `config/routes.yaml` abandonne `routing.controllers` au profit de trois imports par attributs :
  - `src/Controller/` (namespace `App\Controller`), `exclude` : `Admin/` et `Unlocalized/`, `prefix: /{_locale}`, `requirements: { _locale: '%app.locales_requirement%' }`, `trailing_slash_on_root: false` (accueil en `/fr`, `/en`, `/ar`) ;
  - `src/Controller/Admin/` sans préfixe ;
  - `src/Controller/Unlocalized/` sans préfixe (racine et futurs webhooks Stripe).
- Tout nouveau contrôleur public est préfixé par défaut ; l'exception doit être explicite (dossier `Admin/` ou `Unlocalized/`).
- Les chemins restent en français dans toutes les langues (`/en/catalogue`, `/ar/panier`) : pas de chemins traduits.
- **`/`** : `App\Controller\Unlocalized\LocaleRedirectController` (route `app_root`, GET) redirige en **302** vers `app_home` dans la locale négociée par `Request::getPreferredLanguage(app.locales)`, `fr` à défaut ; en-têtes `Vary: Accept-Language` et `Cache-Control: private`. Pas de cookie de langue : l'URL fait foi.
- Les anciennes URL sans préfixe (`/catalogue`, liens des e-mails déjà envoyés) répondent 404 : aucune redirection héritée (bac à sable, aucun référencement à préserver).
- Live Components : `prefix: '/{_locale}/_components'`, mêmes `requirements`, `defaults: { _locale: fr }` (le défaut permet au helper de test `createLiveComponent()` de générer l'URL hors requête ; le segment reste obligatoire au matching car suivi d'un segment statique). L'URL de re-rendu (`data-live-url-value`) est générée avec la locale de la page : les actions Live sont rendues dans la bonne langue.
- Non préfixés : `/admin` (EasyAdmin et `admin_order_transition`), `/_profiler`, `/_wdt`, `/_error` (dev), `/media/cache/resolve` (LiipImagine), `/assets`.

### 3. Sécurité

- `form_login` et `logout` gardent leurs noms de route : `HttpUtils` y réinjecte `_locale` (connexion, échec, cible par défaut, cible du logout). Le *target path* mémorisé est l'URL complète, donc localisée. Les redirections internes des contrôleurs (`redirectToRoute`) héritent de la locale par le `RequestContext`.
- `access_control` réécrit pour couvrir **les deux formes**, préfixée et non préfixée (défense si un contrôleur échappait au préfixe) :
  `^/(?:(?:%app.locales_requirement%)/)?(?:connexion|inscription)` → `PUBLIC_ACCESS` ; `^/admin` → `ROLE_ADMIN` ; `^/(?:(?:%app.locales_requirement%)/)?(?:commande|compte)` → `ROLE_USER`. Les `#[IsGranted]` des contrôleurs restent.
- CSRF stateless et `login_throttling` : inchangés (indépendants du chemin) ; un test le confirme.
- Pages d'erreur : gabarits `templates/bundles/TwigBundle/Exception/error.html.twig` (et `error404`, `error403`) autonomes, sans appel base de données ni composant Live, avec `lang` / `dir` et lien `path('app_home')`. La sous-requête d'erreur reçoit la locale de la route si elle a été reconnue (`/en/produit/<uuid inconnu>` → page en anglais), `fr` sinon.

### 4. Traductions : format, domaines, clés

- **Format YAML**, arborescent, dans `translations/`.
- **Clés sémantiques** en anglais pointé, par zone puis rôle (`nav.catalogue`, `cart.flash.empty`, `checkout.error.cart_changed`, `payment.flash.paid`, `order.status.paid`, `register.form.email.label`). Le catalogue `fr` est la référence et doit reproduire **exactement** les textes actuels.
- Domaines :
  - `messages` en **ICU MessageFormat** (`messages+intl-icu.{fr,en,ar}.yaml`) : gabarits, flashes, exceptions, notices du panier, composants Live, statuts. ICU gère les pluriels arabes (`zero`, `one`, `two`, `few`, `many`, `other`) et remplace les « demandé(s) ».
  - `validators` en format **classique** (`validators.{fr,en,ar}.yaml`) : les contraintes passent des paramètres `{{ limit }}` incompatibles avec la syntaxe ICU. Contient les messages des DTO, de `User`, de `Category` (utilisé par l'admin, en `fr`) et l'`invalid_message` du formulaire d'inscription.
  - `emails` en ICU (`emails+intl-icu.{fr,en,ar}.yaml`) : objet et corps de la confirmation de commande.
  - `security` : catalogues fournis par Symfony (fr, en, ar), aucun fichier propre sauf surcharge ponctuelle.
- Messages d'origine PHP : `Symfony\Component\Translation\TranslatableMessage` (aucune traduction dans les services).
  - Les exceptions de domaine portent une clé et des paramètres et exposent `getTranslatable(): TranslatableMessage` ; `getMessage()` renvoie la clé (journaux). On ne met jamais l'exception elle-même en session.
  - `TransitionBlocker` : message = clé, paramètres dans `$parameters` ; les exceptions qui l'enveloppent passent un `TranslatableMessage` imbriqué (traduit récursivement par `TranslatableMessage::trans()`).
  - Flashes : `addFlash($type, new TranslatableMessage(...))` (objet sérialisable sans état), rendu `{{ message|trans }}` dans le layout.
  - `CartSummary::$notices` : `list<TranslatableMessage>` ; `message` des composants Live : `?TranslatableInterface`.
  - `OrderStatus` implémente `TranslatableInterface` (clé `order.status.<value>`) pour le site public ; `label()` reste en français pour le back-office.
- Paramètres provenant du catalogue (noms de produits, références) : isolés par `<bdi>` dans les gabarits ; dans les catalogues `ar`, les paramètres insérés dans une phrase sont entourés des isolants Unicode U+2068 / U+2069.
- Outillage : `translation:extract --force --format=yaml --as-tree=4 --sort=asc <locale>` (préfixe `__` des clés non traduites conservé pour `en` / `ar`) ; `debug:translation fr --only-missing` en CI (code de sortie 65 si une clé utilisée manque) ; test PHPUnit de parité des catalogues (voir conséquences).

### 5. E-mail de confirmation

- Langue = **locale de la requête qui applique `pay`** (la page de paiement de l'acheteur, préfixée). `OrderConfirmationMailer::prepare()` lit la locale courante (`LocaleSwitcher::getLocale()`), traduit l'objet avec elle, la fixe sur le message (`TemplatedEmail::locale()`, que le `BodyRenderer` applique au rendu) et génère l'URL de la commande sous cette locale.
- **Aucune colonne `locale` sur `orders`** dans cette étape : tous les déclencheurs actuels de `pay` sont des requêtes de l'acheteur. Une colonne deviendrait nécessaire avec un webhook Stripe, un envoi asynchrone par Messenger, ou des e-mails déclenchés depuis le back-office (expédition, remboursement) : question renvoyée à l'humain.

### 6. Sélecteur de langue et `hreflang`

- Extension Twig `App\Twig\LocaleExtension` : `locale_direction(locale): 'ltr'|'rtl'`, `locale_switch_urls(): array<locale, url>` (route courante, paramètres de route et chaîne de requête conservés, `_locale` remplacé ; à défaut de route courante ou pour une route non GET, `app_home` dans chaque locale), `icu_locale(locale)` (voir §7).
- Layout : `<html lang="{{ app.locale }}" dir="{{ locale_direction(app.locale) }}">` ; liens `<link rel="alternate" hreflang="…" href="(absolu)">` pour chaque locale + `hreflang="x-default"` vers `app_root` ; menu de langue (`<nav aria-label>`) avec libellés dans leur propre langue (« Français », « English », « العربية »), attributs `lang`, `hreflang`, `aria-current` sur la langue active.

### 7. RTL, polices, nombres et dates

- `dir="rtl"` sur `<html>` ; **une seule feuille de style** en propriétés logiques. Ajustements ciblés par `:lang(ar)` : `letter-spacing: normal` et pas de `text-transform` (la liaison des lettres arabes ne doit pas être cassée), `line-height` plus grand, piles de polices arabes **système** (`"Segoe UI", Tahoma, "Geeza Pro", "Noto Naskh Arabic", "Noto Sans Arabic", sans-serif`) pour `--font-text` et `--font-title`. Pas de police web externe (CSP à venir) ; une police auto-hébergée par AssetMapper (`font-src 'self'`) reste possible plus tard.
- Flèches de pagination déplacées dans les traductions (sens propre à chaque langue). Champs e-mail / mot de passe et références de commande en `dir="ltr"`.
- **Chiffres latins** pour toutes les locales : locale ICU `ar@numbers=latn` pour les montants et les dates (cohérent avec les références hexadécimales, les champs `type="number"` et les quantités ; indépendant de la version d'ICU, qui a changé le système par défaut de `ar`).
- Montants : le filtre `price` devient sensible à la locale **sans `float`**, même pour l'affichage : le motif monétaire, les symboles (séparateurs, `€`) et le groupement des chiffres viennent de `NumberFormatter` (formatage d'entiers uniquement) ; la partie entière et les deux décimales sont calculées en arithmétique entière. Devise unique EUR.
- Dates : `twig/intl-extra` et `format_datetime('medium', 'short', locale: icu_locale(app.locale))`, fuseau `Europe/Paris`.

## Conséquences

- Aucune migration, aucun changement d'entité persistée ; le workflow `order_process` et ses événements sont inchangés (seuls les messages des gardes deviennent des clés).
- Invariants préservés : montants en centimes `int` (y compris au formatage), UUIDv7 dans les URL, snapshot `OrderItem` (affiché tel quel, non traduit), transitions uniquement par le workflow, `PaymentGatewayInterface` inchangée (l'URL de la passerelle factice hérite de la locale).
- `routing.controllers` est remplacé : vérifier `debug:router` (aucune route publique sans `{_locale}`, admin intact, pas de doublon).
- Les 257 tests changent d'URL (`/fr/...`) ; leurs assertions textuelles en français restent valables puisque le catalogue `fr` reproduit les textes. Nouveaux tests : parité des catalogues (mêmes clés pour `fr`, `en`, `ar` par domaine, aucune valeur préfixée `__`), redirection de `/`, sélecteur, `lang` / `dir`, sécurité préfixée, Live Components en `/en`, e-mail en `en` et `ar`, filtre `price` par locale, admin toujours en français avec `Accept-Language: en`.
- Le contenu du catalogue reste en français dans les pages `en` / `ar` (choix humain) : les pages arabes mêlent les deux sens d'écriture, d'où `<bdi>` et les isolants.
- Les messages des exceptions ne sont plus lisibles directement (`getMessage()` = clé) : les journaux montrent des clés.
- Coût de maintenance : toute chaîne nouvelle exige trois traductions ; la CI le garantit.

## Alternatives écartées

- **Préfixes localisés** (`prefix: { fr: /fr, en: /en, ar: /ar }`) : triple chaque route (`app_home.fr`…), complique `debug:router` et les tests ; utile seulement pour des chemins traduits, non demandés.
- **`#[Route('/{_locale}')]` sur chaque contrôleur** : oubli facile sur un nouveau contrôleur, d'autant que `access_control` raisonne par chemin.
- **Redirection de `/` toujours vers `/fr`** : simple, mais ignore la langue du navigateur ; la négociation se limite à cette seule URL, sans effet ailleurs.
- **Locale en session ou cookie** : contraire au choix de l'URL comme source de vérité ; caches et liens partagés incohérents.
- **XLIFF** : meilleur pour des traducteurs outillés, mais plus verbeux à relire en revue ; YAML est déjà le format du projet.
- **Texte français comme clé** : une retouche de libellé casse les traductions, et la parité des catalogues ne peut pas être contrôlée.
- **Traduire dans les services** (injection du traducteur dans `CartService`, `CheckoutService`…) : couple le domaine à la locale de la requête ; `TranslatableMessage` reporte la traduction au rendu.
- **Feuille de style RTL séparée** (ou `rtlcss`) : inutile, la feuille est déjà en propriétés logiques, et il faudrait un outil Node.js exclu par le projet.
- **`format_currency` / `NumberFormatter::formatCurrency()`** : exigent un `float` (montant / 100), interdit par CLAUDE.md §4.1.
- **Chiffres arabes orientaux** (`٠١٢`) : incohérents avec les références, les quantités saisies et les montants des e-mails texte ; choix réversible en changeant `icu_locale()`.
- **Colonne `orders.locale`** : non nécessaire avec les déclencheurs actuels ; contraire à la consigne « pas de migration » ; renvoyée à l'humain.
