<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Product;
use App\Entity\User;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Parcours complet du stock : panier, checkout, paiement réussi, décrémentation, puis course au dernier exemplaire.
 */
final class StockBoutEnBoutTest extends WebTestCase
{
    use CheckoutTestTrait;
    use Factories;
    use ResetDatabase;

    private function connexion(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    private function stock(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM products WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function statutDeLaCommandeDe(User $utilisateur): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM orders WHERE user_id = ?', [$utilisateur->getId()->toBinary()]);
    }

    private function identifiantDeLaCommandeDe(User $utilisateur): string
    {
        $binaire = $this->connexion()->fetchOne('SELECT id FROM orders WHERE user_id = ?', [$utilisateur->getId()->toBinary()]);

        return Uuid::fromBinary((string) $binaire)->toRfc4122();
    }

    /**
     * Passe la commande (POST /commande) : la commande est créée en attente de paiement, le stock n'est pas touché.
     */
    private function commander(KernelBrowser $client, User $utilisateur, Product $produit, int $quantite): void
    {
        $this->connecterAvecPanier($client, $utilisateur, [$produit->getId()->toRfc4122() => $quantite]);
        $client->request('POST', '/fr/commande', $this->lireFormulaireDeConfirmation($client));
        self::assertResponseStatusCodeSame(302, 'Le checkout doit rediriger vers le paiement.');
    }

    private function payer(KernelBrowser $client, User $utilisateur, string $resultat): void
    {
        $client->loginUser($utilisateur);
        $id = $this->identifiantDeLaCommandeDe($utilisateur);
        $crawler = $client->request('GET', '/fr/commande/'.$id.'/paiement/simulation');
        self::assertResponseIsSuccessful();
        $jeton = (string) $crawler->filter('input[name="_token"]')->attr('value');
        $client->request('POST', '/fr/commande/'.$id.'/paiement/simulation', ['_token' => $jeton, 'outcome' => $resultat]);
    }

    public function testLeCheckoutSeulNeDecrementePasLeStockEtLePaiementReussiLeFait(): void
    {
        $client = static::createClient();
        $acheteur = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5, 'priceInCents' => 9999]);

        $this->commander($client, $acheteur, $produit, 2);

        self::assertSame('pending_payment', $this->statutDeLaCommandeDe($acheteur));
        self::assertSame(5, $this->stock($produit), 'Aucune réservation : le stock est intact avant le paiement.');

        $this->payer($client, $acheteur, 'succeeded');

        self::assertSame('paid', $this->statutDeLaCommandeDe($acheteur));
        self::assertSame(3, $this->stock($produit), 'Le paiement réussi décrémente le stock de la quantité commandée.');
        self::assertEmailCount(1);
    }

    public function testUnEchecOuUnAbandonNeToucheJamaisAuStock(): void
    {
        $client = static::createClient();
        $acheteur = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->commander($client, $acheteur, $produit, 2);

        $this->payer($client, $acheteur, 'declined');
        self::assertSame('pending_payment', $this->statutDeLaCommandeDe($acheteur));
        self::assertSame(5, $this->stock($produit));

        $this->payer($client, $acheteur, 'abandoned');
        self::assertSame('cancelled', $this->statutDeLaCommandeDe($acheteur));
        self::assertSame(5, $this->stock($produit));
    }

    public function testLaDeuxiemeCommandeSurLeDernierExemplaireEstRefuseeAuPaiement(): void
    {
        $client = static::createClient();
        $premier = UserFactory::createOne();
        $second = UserFactory::createOne();
        $dernier = ProductFactory::createOne(['name' => 'Duduk unique', 'stock' => 1]);

        // Sans réservation, les deux acheteurs peuvent passer le checkout sur le dernier exemplaire.
        $this->commander($client, $premier, $dernier, 1);
        $this->commander($client, $second, $dernier, 1);
        self::assertSame(1, $this->stock($dernier));

        $this->payer($client, $premier, 'succeeded');
        self::assertSame('paid', $this->statutDeLaCommandeDe($premier));
        self::assertSame(0, $this->stock($dernier));

        $this->payer($client, $second, 'succeeded');

        self::assertSame('pending_payment', $this->statutDeLaCommandeDe($second), 'La seconde commande ne doit pas être payée.');
        self::assertSame(0, $this->stock($dernier), 'Le stock ne doit jamais devenir négatif.');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Stock insuffisant pour « Duduk unique »');
    }

    public function testUnNouveauCheckoutSurUnProduitEpuiseEstRefuse(): void
    {
        $client = static::createClient();
        $premier = UserFactory::createOne();
        $retardataire = UserFactory::createOne();
        $dernier = ProductFactory::createOne(['stock' => 1]);
        $this->commander($client, $premier, $dernier, 1);
        $this->payer($client, $premier, 'succeeded');

        $this->connecterAvecPanier($client, $retardataire, [$dernier->getId()->toRfc4122() => 1]);
        $client->request('GET', '/fr/commande/recapitulatif');

        self::assertResponseRedirects('/fr/panier', null, 'Un produit épuisé est purgé du panier avant le récapitulatif.');
        self::assertSame(0, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM orders WHERE user_id = ?', [$retardataire->getId()->toBinary()]));
    }
}
