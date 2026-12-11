# Traduction de l'interface publique (fr, en, ar) et écriture de droite à gauche

- **Date** : 2026-12-11 14:06
- **Branche** : feature/14-traduction

## Agents intervenus

| Agent | Niveau | Rôle / résultat |
|-------|--------|-----------------|
| session principale | opus (claude-opus-5-5) | questions de cadrage à l'humain, orchestration, rédaction de la fiche, mise à jour de la mémoire |
| architecte | opus | ADR 0007, plan en 6 lots `dev-symfony` et 2 lots `testeur`, deux lignes dans « Décisions » |
| dev-symfony | sonnet | lots 1 à 6 : routage `/{_locale}`, sécurité, messages traduisibles, gabarits, catalogues fr/en/ar, sélecteur de langue, prix et dates localisés, e-mail, RTL, pages d'erreur. Résultat : 73 tests en échec, tous attendus (URL non préfixées, messages devenus des clés) |
| devops | sonnet | étape CI « traductions manquantes » (9 appels `debug:translation --only-missing --domain`), échec vérifié en retirant une clé, actionlint OK, documentation |
| testeur | sonnet | adaptation des 257 tests (URL `/fr`, clés, constructeur du mailer), nouveaux tests : parité des catalogues, prix, `LocaleExtension`, routage, sécurité, Live, paiement, e-mail, back-office. Résultat : 364 tests OK |
| auditeur-securite | opus | 0 critique, 0 haute, 0 moyenne ; 3 basses (B1 Host recopié dans les URL absolues, B2 chaîne de requête recopiée dans le sélecteur, B3 `access_control` non ancré) |
| dev-symfony | sonnet | correctifs B2 (liste blanche `page`) et B3 (`(?:/|$)`), tests ajoutés. Résultat : 376 tests OK |
| verificateur | haiku | verdict OK |

**Échecs et reprises** : aucun. B1 n'est pas corrigé : il est ajouté comme point bloquant à la checklist préprod (`trusted_hosts`, `server_name` nginx ou `router.default_uri`).

## Fichier(s) modifié(s)

- `docs/architecture/decisions/0007-traduction-i18n.md` — créé
- `.claude/MEMORY.md` — modifié
- `PLAN.md` — modifié (étape traduction cochée)
- `.github/workflows/ci.yml` — modifié
- `docs/devops/github-actions.md` — modifié
- `composer.json` — modifié
- `composer.lock` — modifié
- `config/reference.php` — modifié
- `config/services.yaml` — modifié
- `config/packages/translation.yaml` — modifié
- `config/packages/security.yaml` — modifié
- `config/packages/twig.yaml` — modifié
- `config/routes.yaml` — modifié
- `config/routes/ux_live_component.yaml` — modifié
- `src/Controller/Unlocalized/LocaleRedirectController.php` — créé
- `src/Controller/CheckoutController.php` — modifié
- `src/Controller/FakePaymentController.php` — modifié
- `src/Controller/PaymentController.php` — modifié
- `src/Controller/RegistrationController.php` — modifié
- `src/Dto/RegistrationData.php` — modifié
- `src/Entity/Category.php` — modifié
- `src/Entity/Product.php` — modifié
- `src/Entity/User.php` — modifié
- `src/Enum/OrderStatus.php` — modifié
- `src/EventSubscriber/OrderWorkflowGuardSubscriber.php` — modifié
- `src/Exception/CartException.php` — modifié
- `src/Exception/CheckoutException.php` — modifié
- `src/Exception/PaymentException.php` — modifié
- `src/Form/RegistrationFormType.php` — modifié
- `src/Mailer/OrderConfirmationMailer.php` — modifié
- `src/Model/Cart/CartSummary.php` — modifié
- `src/Service/CartService.php` — modifié
- `src/Service/CheckoutService.php` — modifié
- `src/Service/PaymentService.php` — modifié
- `src/Service/UserActionRateLimiter.php` — modifié
- `src/Twig/Components/AddToCartButtonComponent.php` — modifié
- `src/Twig/Components/CartLiveComponent.php` — modifié
- `src/Twig/LocaleExtension.php` — créé
- `src/Twig/PriceExtension.php` — modifié
- `templates/base.html.twig` — modifié
- `templates/home/index.html.twig` — modifié
- `templates/catalogue/_card.html.twig` — modifié
- `templates/catalogue/index.html.twig` — modifié
- `templates/catalogue/show.html.twig` — modifié
- `templates/cart/index.html.twig` — modifié
- `templates/components/AddToCartButton.html.twig` — modifié
- `templates/components/Cart.html.twig` — modifié
- `templates/components/CartCounter.html.twig` — modifié
- `templates/checkout/recap.html.twig` — modifié
- `templates/order/show.html.twig` — modifié
- `templates/payment/fake.html.twig` — modifié
- `templates/account/index.html.twig` — modifié
- `templates/security/login.html.twig` — modifié
- `templates/security/register.html.twig` — modifié
- `templates/emails/order_confirmation.html.twig` — modifié
- `templates/emails/order_confirmation.txt.twig` — modifié
- `templates/bundles/TwigBundle/Exception/_error_page.html.twig` — créé
- `templates/bundles/TwigBundle/Exception/error.html.twig` — créé
- `templates/bundles/TwigBundle/Exception/error403.html.twig` — créé
- `templates/bundles/TwigBundle/Exception/error404.html.twig` — créé
- `translations/messages+intl-icu.fr.yaml` — créé
- `translations/messages+intl-icu.en.yaml` — créé
- `translations/messages+intl-icu.ar.yaml` — créé
- `translations/validators.fr.yaml` — créé
- `translations/validators.en.yaml` — créé
- `translations/validators.ar.yaml` — créé
- `translations/emails+intl-icu.fr.yaml` — créé
- `translations/emails+intl-icu.en.yaml` — créé
- `translations/emails+intl-icu.ar.yaml` — créé
- `assets/styles/app.css` — modifié
- `tests/Support/TraductionFrancaiseTrait.php` — créé
- `tests/Unit/Translation/CatalogueParityTest.php` — créé
- `tests/Unit/Twig/PriceExtensionTest.php` — créé
- `tests/Unit/Twig/LocaleExtensionTest.php` — créé
- `tests/Functional/LocaleRoutingTest.php` — créé
- `tests/Functional/LocaleSecurityTest.php` — créé
- `tests/Functional/LocalePaymentTest.php` — créé
- `tests/Functional/AccessControlPatternTest.php` — créé
- `tests/Functional/Twig/Components/CartComponentsLocaleTest.php` — créé
- `tests/Functional/Admin/BackOfficeTest.php` — modifié
- `tests/Functional/CatalogueControllerTest.php` — modifié
- `tests/Functional/CheckoutControllerTest.php` — modifié
- `tests/Functional/CheckoutTestTrait.php` — modifié
- `tests/Functional/OrderControllerTest.php` — modifié
- `tests/Functional/PaymentControllerTest.php` — modifié
- `tests/Functional/RegistrationNameTest.php` — modifié
- `tests/Functional/StockBoutEnBoutTest.php` — modifié
- `tests/Functional/Twig/Components/CartComponentsTest.php` — modifié
- `tests/Integration/CheckoutServiceTest.php` — modifié
- `tests/Integration/OrderProcessTest.php` — modifié
- `tests/Integration/PaymentServiceTest.php` — modifié
- `tests/Unit/Mailer/OrderConfirmationMailerTest.php` — modifié
- `tests/Unit/Model/Cart/CartSummaryTest.php` — modifié
- `tests/Unit/Service/CartServiceTest.php` — modifié
- `documentation-dev/2026-12-11_14-06_Traduction-fr-en-ar-RTL.md` — créé

## Résumé des changements

- Choix humains : préfixe d'URL `/{_locale}` (`fr` par défaut, `en`, `ar`), interface seulement (catalogue monolingue, aucune migration), back-office en français et sans préfixe, polices système pour l'arabe, marque traduite en arabe (« الآلات الشرقية »).
- Routage :
  - trois imports par attributs (public préfixé, `Admin/` et `Unlocalized/` sans préfixe) ;
  - `/` redirige en 302 selon Accept-Language, avec `Vary` ;
  - les composants Live passent sous `/{_locale}/_components` ;
  - les anciennes URL sans préfixe répondent 404.
- Sécurité : `access_control` à double forme (avec ou sans préfixe), ancré en fin de segment.
- Traductions :
  - YAML à clés sémantiques ; `messages` et `emails` en ICU (pluriels arabes), `validators` en format classique ;
  - le catalogue `fr` reprend mot pour mot les textes existants ;
  - `TranslatableMessage` dans les exceptions, flashes, notices et composants Live ; `OrderStatus` traduisible (libellé admin inchangé).
- Interface :
  - sélecteur de langue qui garde la page courante (query limitée à `page`) ;
  - `<html lang dir>`, `hreflang` et `x-default` ;
  - prix localisés sans float, chiffres latins, dates `format_datetime` ;
  - e-mail dans la locale de la requête de paiement ;
  - RTL par `dir` et propriétés logiques ;
  - pages d'erreur autonomes et traduites.
- CI : étape qui échoue si une clé manque dans `messages`, `validators` ou `emails` en fr, en ou ar.

## Raison

Étape « Plus tard » de `PLAN.md` : traduction en anglais et en arabe (décision de l'étape 0), avec prise en charge de l'écriture de droite à gauche.

## Vérification

Verdict de `verificateur` : **OK**.
- Composer : `composer validate`, `composer audit` et `importmap:audit` OK.
- Lints : conteneur, Twig (24 fichiers), YAML de `config/` (32) et de `translations/` (9) OK.
- Traductions manquantes : 0 sur les 9 combinaisons locale × domaine.
- Qualité : PHPStan niveau 6 sans erreur, PHP-CS-Fixer 0 fichier sur 106, schéma Doctrine synchronisé.
- PHPUnit : 376 tests, 3 132 assertions, OK.
- curl :
  - `/` avec Accept-Language `ar` → `/ar` ;
  - `/fr`, `/en/catalogue` et `/ar/catalogue` (`dir="rtl"`) en 200 ;
  - `/catalogue` et `/de/catalogue` en 404 ;
  - `/en/compte` → `/en/connexion` ;
  - `/admin` → `/fr/connexion`.

## Mémoire

`.claude/MEMORY.md` : « Point de reprise » ; « À faire » (traduction faite) ; « Décisions » (deux lignes ADR 0007 par `architecte`, une ligne pour les choix police et marque) ; « Points ouverts » (point RTL résolu, B1 ajouté à la checklist préprod, relecture des textes arabes, colonne `orders.locale` future).

## Message de commit proposé

```
feat: traduction de l'interface en anglais et en arabe (préfixe /{_locale}, RTL, prix et e-mails localisés, contrôle CI des traductions)
```
