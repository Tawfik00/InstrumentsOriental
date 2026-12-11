<?php

declare(strict_types=1);

namespace App\Tests\Functional\Twig\Components;

use App\Entity\Product;
use App\Factory\ProductFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Composants Live dans les autres langues : l'action est rejouée sous `/{locale}/_components`,
 * donc les messages sont rendus dans la langue de la page.
 */
final class CartComponentsLocaleTest extends KernelTestCase
{
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;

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

    private function bouton(Product $produit, string $locale): TestLiveComponent
    {
        return $this->createLiveComponent('AddToCartButton', ['product' => $produit, 'showQuantity' => true], $this->client)
            ->setRouteLocale($locale);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function langues(): iterable
    {
        yield 'anglais' => ['en', 'Added to the cart.', 'Quantity limited to 2 for this item.'];
        yield 'arabe' => ['ar', 'تمت الإضافة إلى السلة.', 'تم تحديد الكمية بـ 2 لهذا المنتج.'];
        yield 'français' => ['fr', 'Ajouté au panier.', 'Quantité limitée à 2 pour cet article.'];
    }

    #[DataProvider('langues')]
    public function testLeMessageAjouteAuPanierEstTraduit(string $locale, string $attendu, string $limite): void
    {
        $composant = $this->bouton(ProductFactory::createOne(['stock' => 5, 'name' => 'Oud de test']), $locale);

        $composant->call('add');

        self::assertStringContainsString($attendu, (string) $composant->render(), 'Le message de succès doit être dans la langue « '.$locale.' ».');
        self::assertStringNotContainsString('cart.live.added', (string) $composant->render(), 'La clé brute ne doit jamais s\'afficher.');
    }

    #[DataProvider('langues')]
    public function testLeMessageDeQuantiteLimiteeEstTraduit(string $locale, string $ajoute, string $limite): void
    {
        $composant = $this->bouton(ProductFactory::createOne(['stock' => 2, 'name' => 'Oud de test']), $locale);

        $composant->set('quantity', 5)->call('add');

        self::assertStringContainsString($limite, (string) $composant->render(), 'Le message de plafonnement doit être traduit, chiffres latins compris.');
    }

    public function testLeBoutonEnRuptureEstTraduitEnAnglais(): void
    {
        $composant = $this->bouton(ProductFactory::createOne(['stock' => 0]), 'en');

        self::assertStringContainsString('Out of stock', (string) $composant->render());
        self::assertStringNotContainsString('Rupture de stock', (string) $composant->render());
    }

    public function testLePanierVideEstTraduitEnArabe(): void
    {
        $panier = $this->createLiveComponent('Cart', [], $this->client)->setRouteLocale('ar');

        self::assertStringNotContainsString('Votre panier est vide.', (string) $panier->render());
        self::assertStringContainsString('سلتك فارغة.', (string) $panier->render());
    }
}
