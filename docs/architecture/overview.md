# Vue d'ensemble de l'architecture

Document rédigé à l'étape 12 de `PLAN.md` (2026-12-07), à partir du code de la branche `feature/12-qualite`. Il décrit ce qui existe ; les points non traités sont listés en fin de document.

Documents liés :
- [Schéma de la base de données](database-schema.md)
- Décisions d'architecture : [ADR 0001](decisions/0001-identifiants-uuidv7.md), [ADR 0002](decisions/0002-entite-category.md), [ADR 0003](decisions/0003-statut-commande-marking-store.md), [ADR 0004](decisions/0004-panier-en-session.md), [ADR 0005](decisions/0005-workflow-commande-et-checkout.md), [ADR 0006](decisions/0006-paiement-factice.md)
- Docker de dev : [docker-setup.md](../devops/docker-setup.md)

## 1. Stack et bundles

| Brique | Version / rôle | Où c'est configuré |
|---|---|---|
| PHP | 8.5 (`php >= 8.5`), image `php:8.5-fpm` | `composer.json`, `docker/php/Dockerfile` |
| Framework | Symfony 7.4 LTS (`--webapp`) | `composer.json`, `config/packages/` |
| ORM | Doctrine ORM 3.8, DBAL, `doctrine-bundle` 3.4, `doctrine-migrations-bundle` 4 | `config/packages/doctrine.yaml` |
| Base de données | MariaDB 11.4 | `compose.yaml`, `DATABASE_URL` dans `.env` |
| Workflow | `symfony/workflow` 7.4, machine à états `order_process` | `config/packages/workflow.yaml` |
| Sécurité | `symfony/security-bundle`, `form_login`, voters, limiteurs | `config/packages/security.yaml`, `framework.yaml` |
| Front | Twig, AssetMapper et importmap (aucun Node.js ni Webpack), Stimulus | `config/packages/asset_mapper.yaml`, `importmap.php` |
| Interactivité | Symfony UX 3.8 : `ux-twig-component`, `ux-live-component` (composants Live), `ux-turbo` | `config/packages/twig_component.yaml`, `ux_turbo.yaml` |
| Images | VichUploaderBundle 3 (stockage), LiipImagineBundle 2.19 (miniatures, driver `gd`) | `config/packages/vich_uploader.yaml`, `liip_imagine.yaml` |
| Back-office | EasyAdminBundle 5 | `src/Controller/Admin/`, `config/routes/easyadmin.yaml` |
| E-mails | `symfony/mailer` (envoi synchrone, `message_bus: false`), Mailpit en dev | `config/packages/mailer.yaml` |
| Paiement | Passerelle factice derrière `PaymentGatewayInterface` (variable `PAYMENT_GATEWAY`) | `config/services.yaml`, `src/Payment/` |
| Dev uniquement | `doctrine/doctrine-fixtures-bundle` 4.3, `zenstruck/foundry` 2.17, `phpunit/phpunit` 13.4 | `composer.json` (`require-dev`) |

Le dépôt n'utilise ni Node.js ni Webpack.

## 2. Organisation de `src/`

| Dossier | Rôle | Éléments présents |
|---|---|---|
| `Controller/` | Contrôleurs minces : validation, délégation au service, réponse | Public : `HomeController`, `CatalogueController`, `CartController`, `CheckoutController`, `PaymentController`, `FakePaymentController`, `OrderController`, `AccountController`, `RegistrationController`, `SecurityController` |
| `Controller/Admin/` | Back-office EasyAdmin, réservé à `ROLE_ADMIN` | `DashboardController`, `ProductCrudController`, `CategoryCrudController`, `UserCrudController`, `OrderCrudController` (lecture seule), `OrderTransitionController` |
| `Dto/` | Entrées validées (`#[MapQueryString]`, `#[MapRequestPayload]`) | `CatalogueQuery`, `CheckoutRequest`, `FakePaymentRequest`, `RegistrationData` |
| `Service/` | Logique métier et transactions | `CartService`, `CheckoutService`, `PaymentService`, `OrderAdminService`, `UserRegistration`, `RegistrationRateLimiter` |
| `Payment/` | Passerelle de paiement (interface, factice, fabrique, enums de résultat) | `PaymentGatewayInterface`, `FakePaymentGateway`, `PaymentGatewayFactory`, `PaymentResult`, `PaymentOutcome` |
| `Mailer/` | E-mails transactionnels | `OrderConfirmationMailer` |
| `EventSubscriber/` | Gardes et effets du workflow, contre-mesure à l'énumération de comptes | `OrderWorkflowGuardSubscriber`, `OrderPaidSubscriber`, `LoginTimingSubscriber` |
| `Security/Voter/` | Contrôle d'accès par objet | `OrderVoter` (attributs `ORDER_VIEW`, `ORDER_PAY`) |
| `Twig/` | Extensions Twig et composants | `CatalogueExtension` (fonction `nav_categories`), `PriceExtension` (filtre `price`), `Components/` : `CartLiveComponent` (`Cart`), `AddToCartButtonComponent` (`AddToCartButton`), `CartCounterComponent` (`CartCounter`) |
| `Model/Cart/` | Objets de valeur du panier | `CartLine`, `CartSummary` |
| `Entity/` | Entités Doctrine | `User`, `Category`, `Product`, `Order`, `OrderItem` |
| `Enum/` | États de commande | `OrderStatus` (`cart`, `pending_payment`, `paid`, `shipped`, `cancelled`, `refunded`) |
| `Repository/` | Requêtes Doctrine | `ProductRepository`, `OrderRepository`, `OrderItemRepository`, `CategoryRepository`, `UserRepository` |
| `Exception/` | Exceptions de domaine, messages destinés à l'utilisateur | `CartException`, `CheckoutException`, `PaymentException`, `OrderAdminException` |
| `Form/` | Formulaire d'inscription | `RegistrationFormType` |
| `DataFixtures/`, `Story/`, `Factory/` | Données de démo (Foundry) | `AppFixtures` délègue à `AppStory` ; factories `User`, `Category`, `Product`, `Order`, `OrderItem` |

Le dossier `templates/` contient les gabarits par domaine (`catalogue/`, `cart/`, `checkout/`, `payment/`, `order/`, `account/`, `security/`, `admin/`, `emails/`) et `components/` pour les composants Live.

## 3. Parcours principaux

### 3.1 Catalogue
- `GET /catalogue` (`app_catalogue`), `GET /catalogue/{slug}` (`app_catalogue_category`), `GET /produit/{id}` (`app_product_show`, UUID).
- Seuls les produits actifs (`isActive`) sont listés.
- Miniatures générées par LiipImagine à partir de `public/uploads/products/` : filtres `product_thumb` (400×300) et `product_detail` (800×600).

### 3.2 Panier (session et composants Live)
- Le panier est géré par `App\Service\CartService` en session (clé `app_cart`, paires `[uuid => quantité]`, ADR 0004).
- Limites : 10 unités par ligne, 50 lignes au plus, quantité plafonnée au stock disponible avec message.
- Les prix sont relus en base à chaque affichage ; un produit devenu indisponible est retiré avec message.
- Les interactions passent par les Live Components `AddToCartButton`, `Cart` et `CartCounter` (`GET /panier` : `app_cart`). Aucun `fetch()` manuel.

### 3.3 Checkout
1. `GET /commande/recapitulatif` (`app_checkout`, `ROLE_USER`) affiche le panier et son empreinte (`CartSummary::getFingerprint()`).
2. `POST /commande` (`app_checkout_confirm`, jeton CSRF `checkout`, DTO `CheckoutRequest`) appelle `CheckoutService::checkout()`.
3. `CheckoutService` crée la `Order` et ses `OrderItem` (snapshot) dans une transaction, puis applique `checkout` (`cart` → `pending_payment`). Le panier de session est vidé après le commit. Une erreur annule tout (`CheckoutException`).
4. Redirection vers `app_payment_start`.

### 3.4 Paiement factice
1. `GET /commande/{id}/paiement` (`app_payment_start`, `PaymentController`) appelle `PaymentGatewayInterface::createPaymentUrl()`. Ce contrôleur ne connaît pas la passerelle active.
2. `FakePaymentController` (`app_payment_fake`, `app_payment_fake_submit`) affiche la page de simulation. Le formulaire porte un jeton CSRF propre à la commande (`payment-<uuid>`).
3. Trois issues : `Succeeded` (transition `pay`), `Declined` (retour avec message flash, commande inchangée), `Abandoned` (transition `cancel`).
4. `PaymentService::complete()` applique le résultat dans une transaction. Il verrouille la commande (`PESSIMISTIC_WRITE`), puis les produits, avant `pay`. Il est idempotent : une seconde soumission répond « déjà payée ».
5. Après le commit, `OrderConfirmationMailer` envoie l'e-mail de confirmation vers Mailpit. Une erreur d'envoi est journalisée et n'annule pas le paiement.

### 3.5 Commandes côté client
- `GET /compte` (`app_account`) : liste des commandes de l'utilisateur.
- `GET /compte/commandes/{id}` (`app_order_show`) : détail. `OrderVoter` (`ORDER_VIEW`) n'autorise que le propriétaire ; sinon 404.

### 3.6 Back-office
- `/admin` (`DashboardController`, `#[IsGranted('ROLE_ADMIN')]`, aussi exigé par `access_control` sur `^/admin`).
- CRUD : produits, catégories, utilisateurs. Commandes en lecture seule.
- Transitions `ship`, `refund`, `cancel` : `POST /admin/commandes/{id}/transition/{transition}` (`admin_order_transition`), jeton CSRF `admin-order-<uuid>-<transition>`, délégation à `OrderAdminService`. `cancel` n'est proposé que pour une commande `pending_payment`.

## 4. Workflow `order_process`

Configuration : `config/packages/workflow.yaml`. Type `state_machine`, marking store `method` sur la propriété `status` de `App\Entity\Order`, places issues de `App\Enum\OrderStatus::*`, `initial_marking: cart`.

```mermaid
stateDiagram-v2
    [*] --> cart
    cart --> pending_payment : checkout
    pending_payment --> paid : pay
    cart --> cancelled : cancel
    pending_payment --> cancelled : cancel
    paid --> shipped : ship
    paid --> refunded : refund
    shipped --> refunded : refund
    cancelled --> [*]
    refunded --> [*]
```

Règles :
- `cart` n'est qu'un état transitoire : il n'existe que pendant la transaction de checkout (ADR 0004 et 0005). Les commandes de démo sont créées directement par transitions.
- `cancelled` et `refunded` sont terminaux. Une commande payée ne s'annule pas : elle se rembourse.
- Garde `workflow.order_process.guard.checkout` : refuse une commande vide ou à total nul (`OrderWorkflowGuardSubscriber`).
- Garde `workflow.order_process.guard.pay` : refuse si un produit est inactif, supprimé ou en stock insuffisant. Message au format « Stock insuffisant pour … ».
- Événement `workflow.order_process.completed.pay` : `OrderPaidSubscriber` décrémente le stock (`Product::decreaseStock()`) et prépare l'e-mail. Il n'envoie rien et ne flushe pas.
- Le workflow n'a pas de garde de rôle. La restriction de `ship` et `refund` aux administrateurs repose sur le back-office (ADR 0005).
- `Order::setStatus()` est marqué `@internal` et n'est appelé que par le marking store (ADR 0003). Toute modification du statut passe par `WorkflowInterface::apply()`.

Le graphe peut être régénéré avec `docker compose exec php php bin/console workflow:dump order_process`.

## 5. Règles métier clés

- **Montants en centimes (`int`).** `priceInCents`, `totalInCents`, `unitPriceInCents`, `lineTotalInCents`. Aucun `float` ni `decimal`. Le filtre Twig `price` s'occupe de l'affichage.
- **Identifiants UUIDv7** sur toutes les entités (ADR 0001), type Doctrine `uuid`, généré dans le constructeur. Les URL publiques n'exposent jamais d'identifiant séquentiel. `Order::getReference()` affiche les 12 derniers caractères hexadécimaux de l'UUID, en majuscules.
- **Snapshot de `OrderItem`.** `productName`, `productImage` et `unitPriceInCents` sont copiés au moment de l'achat. L'entité est `readOnly`. Le lien `product` passe à `NULL` si le produit est supprimé.
- **Images.** Seul le nom de fichier est stocké (`imageFilename`, `VARCHAR(255)`). Le fichier est dans `public/uploads/products/` (mapping Vich `products`). Contrainte `Assert\Image` : 2 Mo maximum, JPEG, PNG ou WebP. Aucun `BLOB`.
- **Stock.** Pas de réservation au panier. Le contrôle au checkout est indicatif ; la garantie anti-survente se trouve dans `PaymentService` (verrous puis garde `pay`).
- **Statut de commande.** Modifié uniquement par le workflow (voir section 4).

## 6. Sécurité

- **Rôles.** `ROLE_USER` par défaut ; `ROLE_ADMIN` hérite de `ROLE_USER` (`role_hierarchy`).
- **Contrôle d'accès** (`config/packages/security.yaml`, première règle qui correspond) :
  - `^/connexion` et `^/inscription` : public ;
  - `^/admin` : `ROLE_ADMIN` ;
  - `^/commande` et `^/compte` : `ROLE_USER`.
- **Mots de passe.** Hachés via `PasswordAuthenticatedUserInterface` (algorithme `auto`). Le mot de passe en clair ne vit que dans le DTO `RegistrationData`, traité par le service `UserRegistration`.
- **Connexion.** `form_login` avec CSRF, déconnexion en POST avec CSRF. `login_throttling` : 5 tentatives par 15 minutes. `LoginTimingSubscriber` ajoute une vérification factice quand le compte n'existe pas, pour atténuer l'oracle temporel.
- **Inscription.** Limiteur `registration` : 5 soumissions par heure et par IP (`RegistrationRateLimiter`, `framework.yaml`).
- **CSRF.** Sur tous les formulaires d'état : inscription, checkout (`checkout`), paiement factice (`payment-<uuid>`), transitions admin (`admin-order-<uuid>-<transition>`).
- **Contrôle par objet.** `OrderVoter` : `ORDER_VIEW` et `ORDER_PAY`, réservés au propriétaire. Un refus renvoie 404 (`#[IsGranted(..., statusCode: 404)]`) pour ne pas révéler l'existence d'une commande.
- **Jeton de CSRF et 404.** Sur la route de paiement factice, `IsCsrfTokenValid` s'exécute avant `IsGranted` : un POST sans jeton valide sur une commande d'autrui répond comme un échec CSRF (ADR 0006).

Limites connues (non traitées dans le code à ce jour) :
- pas de Content-Security-Policy (en-têtes Nginx limités à `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`) ;
- pas d'expiration automatique des commandes `pending_payment` abandonnées ;
- e-mail envoyé de façon synchrone, sans file d'attente : un échec SMTP après commit n'est pas rejoué ;
- le transport Messenger `async` est déclaré mais aucun message de l'application n'y est routé.

## 7. Tests

- `phpunit.dist.xml` : `APP_ENV=test`, échec sur déprécations, notices et avertissements, extension Foundry.
- Base de test : suffixe `_test` ajouté par Doctrine (`when@test`), soit `app_test`. Elle est créée par `docker/mariadb/initdb/01-test-database.sh` (voir [docker-setup.md](../devops/docker-setup.md)).
- 19 fichiers de tests, répartis en trois niveaux :
  - `tests/Unit/` (10 fichiers) : entités, enums, panier (`CartService`, `CartLine`, `CartSummary`), paiement (enums, fabrique de passerelle), voter, mailer ;
  - `tests/Integration/` (3 fichiers) : `CheckoutServiceTest`, `OrderProcessTest` (workflow), `PaymentServiceTest` ;
  - `tests/Functional/` (6 fichiers et un trait `CheckoutTestTrait`) : commande, paiement factice, back-office, inscription, données de démo. Le catalogue n'a pas de test fonctionnel dédié à ce stade.
- Les tests fonctionnels et d'intégration utilisent `ResetDatabase` et `Factories` de Foundry. Les données s'appuient sur les factories et sur `AppStory`.
- Commandes : `docker compose exec php php bin/phpunit` ; un seul fichier : `docker compose exec php php bin/phpunit tests/Integration/PaymentServiceTest.php`.

## 8. Données de démo

`AppStory` (chargée par `doctrine:fixtures:load`) crée trois catégories (Cordes, Vents, Percussions), des produits avec photos versionnées dans `fixtures/images/`, deux comptes et cinq commandes aux statuts variés. Les commandes sont produites uniquement par transitions du workflow. Les comptes et le mot de passe de démo sont décrits dans [docker-setup.md](../devops/docker-setup.md).

## 9. Points à définir

- Famille d'instruments : la liste figure dans `README.md`, mais une ligne `[VOTRE CHOIX]` subsiste sous cette liste. À retirer par l'humain.
- Traduction (anglais, arabe) : non entreprise. Le schéma stocke les noms et descriptions en une seule langue. L'arabe demandera une mise en page de droite à gauche.
- Préproduction (étape 13) : `trusted_proxies` et `trusted_hosts`, cookies `secure`, secrets via `secrets:set`, `APP_DEBUG=0`, CI GitHub Actions. Non documentés à ce stade.
