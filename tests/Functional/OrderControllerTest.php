<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\save;

final class OrderControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLeProprietaireVoitSaCommandeEnSnapshot(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $produit = ProductFactory::createOne(['name' => 'Ney de test', 'priceInCents' => 18500, 'stock' => 5]);
        $commande = OrderFactory::new(['user' => $proprietaire])->withItems([[$produit, 2]])->pendingPayment()->create();

        // Le produit change après l'achat : la page doit afficher le snapshot.
        $produit->setName('Nom modifié')->setPriceInCents(1);
        save($produit);

        $client->loginUser($proprietaire);
        $client->request('GET', '/fr/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Commande n° '.$commande->getReference());
        self::assertSelectorTextContains('body', 'En attente de paiement');
        self::assertSelectorTextContains('body', 'Ney de test');
        self::assertSelectorTextNotContains('body', 'Nom modifié');
        self::assertMatchesRegularExpression('/370,00/u', (string) $client->getResponse()->getContent(), '2 x 18500 = 37000 centimes.');
    }

    public function testUneCommandeNonEnAttenteNAffichePasLeMessageDePaiement(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $commande = OrderFactory::new(['user' => $proprietaire])
            ->withItems([[ProductFactory::createOne(['stock' => 5]), 1]])
            ->shipped()
            ->create();

        $client->loginUser($proprietaire);
        $client->request('GET', '/fr/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Expédiée');
        self::assertSelectorTextNotContains('body', 'En attente de paiement —');
    }

    public function testLaCommandeDUnAutreUtilisateurRenvoie404(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->withItems([[ProductFactory::createOne(['stock' => 5]), 1]])->pendingPayment()->create();

        $client->loginUser(UserFactory::createOne());
        $client->request('GET', '/fr/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnAdministrateurNeVoitPasLaCommandeDUnClient(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->withItems([[ProductFactory::createOne(['stock' => 5]), 1]])->pendingPayment()->create();

        $client->loginUser(UserFactory::new()->admin()->create());
        $client->request('GET', '/fr/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnUuidInexistantRenvoie404(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr/compte/commandes/01990000-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnIdentifiantNonUuidRenvoie404(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr/compte/commandes/42');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->withItems([[ProductFactory::createOne(['stock' => 5]), 1]])->pendingPayment()->create();

        $client->request('GET', '/fr/compte/commandes/'.$commande->getId()->toRfc4122());

        self::assertResponseRedirects('/fr/connexion');
    }

    public function testLeCompteListeSeulementLesCommandesDeLUtilisateurHorsPanier(): void
    {
        $client = static::createClient();
        $moi = UserFactory::createOne();
        $autre = UserFactory::createOne();
        $produit = ProductFactory::createOne(['priceInCents' => 12500, 'stock' => 50]);

        $mienneEnAttente = OrderFactory::new(['user' => $moi])->withItems([[$produit, 1]])->pendingPayment()->create();
        $mienneExpediee = OrderFactory::new(['user' => $moi])->withItems([[$produit, 2]])->shipped()->create();
        OrderFactory::new(['user' => $moi])->withItems([[$produit, 3]])->create(); // panier : exclu
        $dautrui = OrderFactory::new(['user' => $autre])->withItems([[$produit, 1]])->pendingPayment()->create();

        $client->loginUser($moi);
        $crawler = $client->request('GET', '/fr/compte');

        self::assertResponseIsSuccessful();
        $liens = $crawler->filter('table.cart-table a[href^="/fr/compte/commandes/"]')->each(static fn ($n): string => (string) $n->attr('href'));
        sort($liens);
        $attendus = [
            '/fr/compte/commandes/'.$mienneEnAttente->getId()->toRfc4122(),
            '/fr/compte/commandes/'.$mienneExpediee->getId()->toRfc4122(),
        ];
        sort($attendus);
        self::assertSame($attendus, $liens, 'Seules mes commandes hors panier doivent être listées.');
        self::assertNotContains('/fr/compte/commandes/'.$dautrui->getId()->toRfc4122(), $liens);
    }

    public function testLeCompteSansCommandeAfficheUnMessage(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr/compte');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Vous n\'avez pas encore passé de commande.');
    }
}
