<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Order;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Back-office : accès par rôle, transitions du workflow en POST + CSRF, garde-fous sur les utilisateurs et le catalogue.
 */
final class BackOfficeTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    private function connexion(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    private function statut(Order $commande): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM orders WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function connecterAdmin(KernelBrowser $client): User
    {
        $admin = UserFactory::new()->admin()->create(['email' => 'admin@instruments-oriental.test']);
        $client->loginUser($admin);

        return $admin;
    }

    private function commande(string $etat): Order
    {
        $produit = ProductFactory::createOne(['stock' => 10]);
        $fabrique = OrderFactory::new()->withItems([[$produit, 1]]);
        $fabrique = match ($etat) {
            'pending' => $fabrique->pendingPayment(),
            'paid' => $fabrique->paid(),
            'shipped' => $fabrique->shipped(),
            default => throw new \InvalidArgumentException(\sprintf('Statut de test inconnu : %s', $etat)),
        };

        return $fabrique->create();
    }

    private function urlTransition(Order $commande, string $transition): string
    {
        return '/admin/commandes/'.$commande->getId()->toRfc4122().'/transition/'.$transition;
    }

    private function jeton(KernelBrowser $client, Order $commande, string $transition): string
    {
        $crawler = $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[action$="/transition/'.$transition.'"] input[name="_token"]');
        self::assertCount(1, $formulaire, 'Bouton « '.$transition.' » absent du détail.');

        return (string) $formulaire->attr('value');
    }

    private function poster(KernelBrowser $client, Order $commande, string $transition, string $jeton): void
    {
        $client->request('POST', $this->urlTransition($commande, $transition), ['_token' => $jeton]);
    }

    public function testAnonymeRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');

        self::assertResponseRedirects('http://localhost/fr/connexion');
    }

    public function testClientRecoit403(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sections(): iterable
    {
        yield 'tableau de bord' => ['/admin'];
        yield 'produits' => ['/admin/product'];
        yield 'catégories' => ['/admin/category'];
        yield 'utilisateurs' => ['/admin/user'];
        yield 'commandes' => ['/admin/order'];
    }

    #[DataProvider('sections')]
    public function testAdminAccedeAuxSections(string $url): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $this->commande('paid');
        $client->request('GET', $url);

        self::assertResponseIsSuccessful();
    }

    public function testLeDetailAfficheLesLignesSnapshot(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('paid');
        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', $commande->getItems()->first()->getProductName());
    }

    public function testLeFiltreParStatutFonctionne(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $this->commande('paid');
        $this->commande('pending');
        $client->request('GET', '/admin/order?filters[status][comparison]=%3D&filters[status][value]=paid');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, 'table tbody tr');
        self::assertSelectorTextContains('table tbody', 'Payée');
    }

    public function testShipSurCommandePayee(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('paid');

        $this->poster($client, $commande, 'ship', $this->jeton($client, $commande, 'ship'));

        self::assertResponseRedirects();
        self::assertSame('shipped', $this->statut($commande));
    }

    public function testRefundSurCommandePayee(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('paid');

        $this->poster($client, $commande, 'refund', $this->jeton($client, $commande, 'refund'));

        self::assertSame('refunded', $this->statut($commande));
    }

    public function testCancelSurCommandeEnAttente(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('pending');

        $this->poster($client, $commande, 'cancel', $this->jeton($client, $commande, 'cancel'));

        self::assertSame('cancelled', $this->statut($commande));
    }

    public function testCancelRefuseSurCommandePayee(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('paid');
        // Jeton obtenu depuis une page de détail d'une autre commande en attente : même session, autre identifiant.
        $autre = $this->commande('pending');
        $client->request('GET', '/admin/order/'.$autre->getId()->toRfc4122());
        $jeton = $client->getCrawler()->filter('form[action$="/transition/cancel"] input[name="_token"]')->attr('value');

        $this->poster($client, $commande, 'cancel', (string) $jeton);

        self::assertSame('paid', $this->statut($commande));
    }

    public function testTransitionImpossibleLaisseLeStatutInchange(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('paid');
        // Jeton `ship` valide lu sur le détail, puis la commande repasse en attente de paiement
        // (UPDATE direct, réservé au test) : la transition devient impossible.
        $jeton = $this->jeton($client, $commande, 'ship');
        $this->connexion()->executeStatement("UPDATE orders SET status = 'pending_payment' WHERE id = ?", [$commande->getId()->toBinary()]);

        $this->poster($client, $commande, 'ship', $jeton);

        self::assertResponseRedirects();
        self::assertSame('pending_payment', $this->statut($commande));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'impossible');
    }

    public function testTransitionHorsListeBlanche(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('pending');

        $this->poster($client, $commande, 'pay', 'peu-importe');

        self::assertResponseStatusCodeSame(404);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    public function testCsrfInvalideRefuse(): void
    {
        $client = static::createClient();
        $this->connecterAdmin($client);
        $commande = $this->commande('paid');

        $this->poster($client, $commande, 'ship', 'jeton-invalide');

        // Comme pour /fr/commande : un jeton CSRF invalide renvoie vers la connexion (302), sans effet.
        self::assertResponseRedirects('http://localhost/fr/connexion');
        self::assertSame('paid', $this->statut($commande));
    }

    public function testUnClientNePeutPasPosterUneTransition(): void
    {
        $client = static::createClient();
        $commande = $this->commande('paid');
        $client->loginUser(UserFactory::createOne());

        $this->poster($client, $commande, 'ship', 'jeton');

        self::assertResponseStatusCodeSame(403);
        self::assertSame('paid', $this->statut($commande));
    }

    public function testUnAdminNePeutPasRetirerSonPropreRole(): void
    {
        $client = static::createClient();
        $admin = $this->connecterAdmin($client);

        $crawler = $client->request('GET', '/admin/user/'.$admin->getId()->toRfc4122().'/edit');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form[name="User"]')->form();
        $champRoles = $formulaire['User[roles]'];
        self::assertInstanceOf(ChoiceFormField::class, $champRoles);
        $champRoles->setValue([]);
        $client->submit($formulaire);
        $client->followRedirect();

        self::assertStringContainsString('ROLE_ADMIN', (string) $this->connexion()->fetchOne('SELECT roles FROM users WHERE id = ?', [$admin->getId()->toBinary()]));
        self::assertSelectorTextContains('body', 'propre rôle administrateur');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function actionsInterdites(): iterable
    {
        yield 'création d\'utilisateur' => ['GET', '/admin/user/new'];
        yield 'suppression d\'utilisateur' => ['POST', '/admin/user/%s/delete'];
        yield 'suppression de produit' => ['POST', '/admin/product/%s/delete'];
        yield 'création de commande' => ['GET', '/admin/order/new'];
        yield 'édition de commande' => ['GET', '/admin/order/%s/edit'];
        yield 'suppression de commande' => ['POST', '/admin/order/%s/delete'];
    }

    #[DataProvider('actionsInterdites')]
    public function testActionsDesactivees(string $methode, string $url): void
    {
        $client = static::createClient();
        $admin = $this->connecterAdmin($client);

        $client->request($methode, \sprintf($url, $admin->getId()->toRfc4122()));

        self::assertTrue($client->getResponse()->isClientError(), 'Statut obtenu : '.$client->getResponse()->getStatusCode());
        self::assertNotSame(200, $client->getResponse()->getStatusCode());
    }
}
