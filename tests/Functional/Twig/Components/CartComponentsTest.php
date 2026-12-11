<?php

declare(strict_types=1);

namespace App\Tests\Functional\Twig\Components;

use App\Entity\Product;
use App\Factory\ProductFactory;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

/**
 * Composants Live AddToCartButton, Cart et CartCounter (le panier vit en session, accès anonyme).
 */
final class CartComponentsTest extends KernelTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;
    private KernelBrowser $client;

    /**
     * Ouvre une session partagée par tous les appels du client de test : le stockage « mock » ne pose
     * aucun cookie de lui-même, sans cela chaque requête Live repartirait d'un panier vide.
     */
    protected function setUp(): void
    {
        self::bootKernel();
        $this->client = self::getContainer()->get('test.client'); // @phpstan-ignore symfonyContainer.serviceNotFound
        $this->client->disableReboot();
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->start();
        $session->set('_test', true);
        $session->save();
        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    private function produit(int $stock = 5, int $prix = 12500): Product
    {
        return ProductFactory::createOne(['stock' => $stock, 'priceInCents' => $prix, 'name' => 'Oud de test']);
    }

    /**
     * Quantité d'un produit dans la session du client de test (celle qu'ont écrite les actions Live).
     */
    private function quantiteEnSession(Product $produit): int
    {
        $session = self::getContainer()->get('session.factory')->createSession();
        $cookie = $this->client->getCookieJar()->get('MOCKSESSID');
        if (null === $cookie) {
            return 0;
        }
        $session->setId($cookie->getValue());
        $session->start();
        $panier = $session->get(CartService::SESSION_KEY, []);

        return $panier[$produit->getId()->toRfc4122()] ?? 0;
    }

    private function boutonAjout(Product $produit, bool $afficherQuantite = true): TestLiveComponent
    {
        return $this->createLiveComponent('AddToCartButton', ['product' => $produit, 'showQuantity' => $afficherQuantite], $this->client);
    }

    public function testLeBoutonAjouteUnExemplaireEtEmetCartUpdated(): void
    {
        $produit = $this->produit();
        $composant = $this->boutonAjout($produit);

        $composant->call('add');

        self::assertStringContainsString('Ajouté au panier.', (string) $composant->render());
        $this->assertComponentEmitEvent($composant, 'cart:updated');
        self::assertSame(1, $this->quantiteEnSession($produit));
    }

    public function testLeBoutonAjouteLaQuantiteSaisieEtLeCompteurSeRafraichit(): void
    {
        $produit = $this->produit();
        $composant = $this->boutonAjout($produit);

        $composant->set('quantity', 3)->call('add');
        self::assertSame(3, $this->quantiteEnSession($produit));

        $compteur = $this->createLiveComponent('CartCounter', [], $this->client);
        $compteur->emit('cart:updated');
        self::assertStringContainsString('Panier (3)', (string) $compteur->render());
    }

    public function testLaQuantiteEstPlafonneeAuStockAvecMessage(): void
    {
        $produit = $this->produit(stock: 2);
        $composant = $this->boutonAjout($produit);

        $composant->set('quantity', 5)->call('add');

        self::assertStringContainsString('Quantité limitée à 2 pour cet article.', (string) $composant->render());
        self::assertSame(2, $this->quantiteEnSession($produit));
    }

    public function testLaQuantiteEstPlafonneeADixMemeAvecUnGrosStock(): void
    {
        $produit = $this->produit(stock: 50);
        $composant = $this->boutonAjout($produit);

        $composant->set('quantity', 25)->call('add');

        // La saisie est ramenée à 10 par le composant avant l'ajout : pas de dépassement à signaler.
        self::assertStringContainsString('Ajouté au panier.', (string) $composant->render());
        self::assertSame(10, $this->quantiteEnSession($produit));
    }

    public function testUneQuantiteNegativeEstRamenneeAUn(): void
    {
        $produit = $this->produit();
        $composant = $this->boutonAjout($produit);

        $composant->set('quantity', -4)->call('add');

        self::assertStringContainsString('Ajouté au panier.', (string) $composant->render());
        self::assertSame(1, $this->quantiteEnSession($produit));
    }

    public function testUnProduitEnRuptureAfficheUnBoutonDesactiveSansAction(): void
    {
        $produit = $this->produit(stock: 0);
        $composant = $this->boutonAjout($produit);

        $html = (string) $composant->render();

        self::assertStringContainsString('Rupture de stock', $html);
        self::assertStringNotContainsString('data-live-action-param="add"', $html, 'Aucune action d\'ajout ne doit être proposée.');
    }

    public function testUnProduitDevenuInactifRefuseLAjoutAvecMessage(): void
    {
        $produit = $this->produit();
        $composant = $this->boutonAjout($produit);

        // Le produit est désactivé entre l'affichage et le clic.
        $produit->setIsActive(false);
        save($produit);
        $composant->call('add');

        self::assertStringContainsString('add-to-cart__message--error', (string) $composant->render());
        self::assertSame(0, $this->quantiteEnSession($produit));
    }

    public function testLeCompteurAfficheZeroQuandLePanierEstVide(): void
    {
        $compteur = $this->createLiveComponent('CartCounter', [], $this->client);

        self::assertStringContainsString('Panier (0)', (string) $compteur->render());
    }

    public function testLeCompteurSeRafraichitApresCartUpdated(): void
    {
        $this->boutonAjout($this->produit())->set('quantity', 2)->call('add');
        $compteur = $this->createLiveComponent('CartCounter', [], $this->client);

        $compteur->emit('cart:updated');

        self::assertStringContainsString('Panier (2)', (string) $compteur->render());
    }

    public function testLePanierVideAfficheLeMessageDeVide(): void
    {
        $panier = $this->createLiveComponent('Cart', [], $this->client);

        self::assertStringContainsString('Votre panier est vide.', (string) $panier->render());
    }

    public function testLePanierAfficheLesLignesLeSousTotalEtLeTotalEnCentimes(): void
    {
        $oud = $this->produit(prix: 12599);
        $ney = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 1001, 'name' => 'Ney de test']);
        $this->boutonAjout($oud)->set('quantity', 2)->call('add');
        $this->boutonAjout($ney)->call('add');

        $this->client->request('GET', '/fr/panier');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertMatchesRegularExpression('/251,98/u', $html, '2 x 12599 = 25198 centimes.');
        self::assertMatchesRegularExpression('/261,99/u', $html, 'Total : 25198 + 1001 = 26199 centimes.');
        self::assertStringContainsString('Ney de test', $html);
    }

    public function testIncrementerDecrementerEtRetirerMettentLePanierAJour(): void
    {
        $produit = $this->produit();
        $id = $produit->getId()->toRfc4122();
        $this->boutonAjout($produit)->call('add');
        $panier = $this->createLiveComponent('Cart', [], $this->client);

        $panier->call('increment', ['productId' => $id]);
        self::assertSame(2, $this->quantiteEnSession($produit));
        $this->assertComponentEmitEvent($panier, 'cart:updated');

        $panier->call('decrement', ['productId' => $id]);
        self::assertSame(1, $this->quantiteEnSession($produit));

        $panier->call('remove', ['productId' => $id]);
        self::assertSame(0, $this->quantiteEnSession($produit));
        self::assertStringContainsString('Votre panier est vide.', (string) $panier->render());
    }

    public function testDecrementerLaDerniereUniteRetireLaLigne(): void
    {
        $produit = $this->produit();
        $this->boutonAjout($produit)->call('add');
        $panier = $this->createLiveComponent('Cart', [], $this->client);

        $panier->call('decrement', ['productId' => $produit->getId()->toRfc4122()]);

        self::assertSame(0, $this->quantiteEnSession($produit));
    }

    public function testIncrementerAuDelaDuStockPlafonneSansErreur(): void
    {
        $produit = $this->produit(stock: 1);
        $this->boutonAjout($produit)->call('add');
        $panier = $this->createLiveComponent('Cart', [], $this->client);

        $panier->call('increment', ['productId' => $produit->getId()->toRfc4122()]);

        self::assertSame(1, $this->quantiteEnSession($produit), 'Plafonné au stock.');
    }

    public function testUnIdentifiantInvalideAfficheUneErreurEtEmetQuandMemeCartUpdated(): void
    {
        $panier = $this->createLiveComponent('Cart', [], $this->client);

        $panier->call('increment', ['productId' => 'pas-un-uuid']);

        self::assertStringContainsString('Produit introuvable.', (string) $panier->render());
        $this->assertComponentEmitEvent($panier, 'cart:updated');
    }

    public function testViderLePanierSupprimeToutesLesLignes(): void
    {
        $a = $this->produit();
        $b = $this->produit();
        $this->boutonAjout($a)->call('add');
        $this->boutonAjout($b)->call('add');
        $panier = $this->createLiveComponent('Cart', [], $this->client);

        $panier->call('clear');

        self::assertSame(0, $this->quantiteEnSession($a) + $this->quantiteEnSession($b));
        self::assertStringContainsString('Votre panier est vide.', (string) $panier->render());
    }

    public function testMettreAJourLaQuantiteFixeLaValeurPuisZeroRetireLaLigne(): void
    {
        $produit = $this->produit();
        $id = $produit->getId()->toRfc4122();
        $this->boutonAjout($produit)->set('quantity', 3)->call('add');
        $panier = $this->createLiveComponent('Cart', [], $this->client);

        $panier->call('updateQuantity', ['productId' => $id, 'quantity' => 4]);
        self::assertSame(4, $this->quantiteEnSession($produit));

        $panier->call('updateQuantity', ['productId' => $id, 'quantity' => 0]);
        self::assertSame(0, $this->quantiteEnSession($produit));
    }

    public function testUneQuantiteGigantesqueEstPlafonneeSansErreur(): void
    {
        $produit = $this->produit(stock: 50);
        $composant = $this->boutonAjout($produit);

        $composant->set('quantity', \PHP_INT_MAX)->call('add');
        self::assertSame(10, $this->quantiteEnSession($produit));

        // Un second ajout ne doit pas provoquer de dépassement d'entier.
        $composant->set('quantity', \PHP_INT_MAX)->call('add');
        self::assertSame(10, $this->quantiteEnSession($produit));
    }

    public function testLeServiceDuPanierPlafonneAvantLAddition(): void
    {
        $produit = $this->produit(stock: 50);
        $requete = new Request();
        $requete->setSession(self::getContainer()->get('session.factory')->createSession());
        self::getContainer()->get(RequestStack::class)->push($requete);
        $service = self::getContainer()->get(CartService::class);

        self::assertSame(10, $service->add($produit->getId()->toRfc4122(), \PHP_INT_MAX));
        self::assertSame(10, $service->add($produit->getId()->toRfc4122(), \PHP_INT_MAX));
        self::assertSame(10, $service->setQuantity($produit->getId()->toRfc4122(), \PHP_INT_MAX));
    }

    public function testMettreAJourLaQuantiteAvecUneValeurHorsBornesNeProvoquePasDErreur(): void
    {
        $produit = $this->produit(stock: 50);
        $id = $produit->getId()->toRfc4122();
        $this->boutonAjout($produit)->set('quantity', 2)->call('add');
        $panier = $this->createLiveComponent('Cart', [], $this->client);

        $panier->call('updateQuantity', ['productId' => $id, 'quantity' => (string) \PHP_INT_MAX]);
        self::assertSame(10, $this->quantiteEnSession($produit), 'Plafonné à 10.');

        foreach (['abc', '1.5', '99999999999999999999', '', '1e30'] as $valeur) {
            $panier->call('updateQuantity', ['productId' => $id, 'quantity' => $valeur]);
            self::assertStringContainsString('Quantité invalide.', (string) $panier->render(), $valeur);
            self::assertSame(10, $this->quantiteEnSession($produit), 'Valeur ignorée : '.$valeur);
        }
    }
}
