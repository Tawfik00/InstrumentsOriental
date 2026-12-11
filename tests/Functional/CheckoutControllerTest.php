<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\UserActionRateLimiter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CheckoutControllerTest extends WebTestCase
{
    use CheckoutTestTrait;
    use Factories;
    use ResetDatabase;

    private function nombreDeCommandes(): int
    {
        self::getContainer()->get('doctrine')->resetManager();

        return (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne('SELECT COUNT(*) FROM orders');
    }

    public function testUnAnonymeEstRedirigeVersLaConnexionDepuisLeRecapitulatif(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr/commande/recapitulatif');

        self::assertResponseRedirects('/fr/connexion', 302, 'Un anonyme doit être renvoyé vers la connexion.');
    }

    public function testUnAnonymeNePeutPasConfirmerUneCommande(): void
    {
        $client = static::createClient();

        $client->request('POST', '/fr/commande', ['_token' => 'x', 'fingerprint' => str_repeat('a', 64)]);

        self::assertResponseRedirects('/fr/connexion');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testLePanierAfficheUnLienCommanderVersLeRecapitulatifPourUnUtilisateurConnecte(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->connecterAvecPanier($client, UserFactory::createOne(), [$produit->getId()->toRfc4122() => 1]);

        $crawler = $client->request('GET', '/fr/panier');

        self::assertResponseIsSuccessful();
        $lien = $crawler->selectLink('Commander');
        self::assertCount(1, $lien, 'Le lien « Commander » doit être présent.');
        self::assertSame('/fr/commande/recapitulatif', $lien->attr('href'));
    }

    public function testLAnonymeVoitUnLienPourSeConnecterAvantDeCommander(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->remplirLePanier($client, [$produit->getId()->toRfc4122() => 1]);

        $crawler = $client->request('GET', '/fr/panier');

        self::assertResponseIsSuccessful();
        $lien = $crawler->selectLink('Se connecter pour commander');
        self::assertCount(1, $lien);
        self::assertSame('/fr/commande/recapitulatif', $lien->attr('href'));

        // Le lien mène à la connexion tant que l'on n'est pas authentifié.
        $client->click($lien->link());
        self::assertResponseRedirects('/fr/connexion');
    }

    public function testLeRecapitulatifAfficheLesLignesEtLeTotalEnCentimes(): void
    {
        $client = static::createClient();
        $oud = ProductFactory::createOne(['name' => 'Oud de test', 'priceInCents' => 129000, 'stock' => 4]);
        $riq = ProductFactory::createOne(['name' => 'Riq de test', 'priceInCents' => 14500, 'stock' => 9]);
        $this->connecterAvecPanier($client, UserFactory::createOne(), [
            $oud->getId()->toRfc4122() => 1,
            $riq->getId()->toRfc4122() => 2,
        ]);

        $client->request('GET', '/fr/commande/recapitulatif');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Récapitulatif de votre commande');
        self::assertSelectorTextContains('body', 'Oud de test');
        self::assertSelectorTextContains('body', 'Riq de test');
        self::assertSelectorExists('input[name="fingerprint"]');
        self::assertSelectorExists('input[name="_token"]');
        // 158000 centimes, formatés par le filtre « price » (espaces insécables possibles).
        self::assertMatchesRegularExpression('/1\s*580,00/u', (string) $client->getResponse()->getContent());
    }

    public function testUnPanierVideRedirigeVersLePanierAvecUnMessage(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr/commande/recapitulatif');

        self::assertResponseRedirects('/fr/panier');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Votre panier est vide.');
    }

    public function testLaConfirmationCreeLaCommandeEtRedirigeVersLePaiement(): void
    {
        $client = static::createClient();
        $oud = ProductFactory::createOne(['name' => 'Oud de test', 'priceInCents' => 129000, 'stock' => 4]);
        $riq = ProductFactory::createOne(['name' => 'Riq de test', 'priceInCents' => 14500, 'stock' => 9]);
        $this->connecterAvecPanier($client, UserFactory::createOne(), [
            $oud->getId()->toRfc4122() => 1,
            $riq->getId()->toRfc4122() => 2,
        ]);

        $formulaire = $this->lireFormulaireDeConfirmation($client);
        $client->request('POST', '/fr/commande', $formulaire);

        self::assertResponseStatusCodeSame(302);
        self::assertMatchesRegularExpression(
            '#^/fr/commande/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/paiement$#',
            (string) $client->getResponse()->headers->get('Location'),
        );

        $client->followRedirect();
        self::assertResponseRedirects();
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Paiement sécurisé');
        self::assertMatchesRegularExpression('/1\s*580,00/u', (string) $client->getResponse()->getContent());
        self::assertSelectorTextContains('body', 'Commande n°');
        self::assertSame(1, $this->nombreDeCommandes());
    }

    public function testApresLaConfirmationLePanierEstVideEtLeStockIntact(): void
    {
        $client = static::createClient();
        $oud = ProductFactory::createOne(['priceInCents' => 129000, 'stock' => 4]);
        $this->connecterAvecPanier($client, UserFactory::createOne(), [$oud->getId()->toRfc4122() => 2]);

        $client->request('POST', '/fr/commande', $this->lireFormulaireDeConfirmation($client));

        $client->request('GET', '/fr/commande/recapitulatif');
        self::assertResponseRedirects('/fr/panier', null, 'Le panier doit être vide après la commande.');

        $stock = self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT stock FROM products WHERE id = ?', [$oud->getId()->toBinary()]);
        self::assertSame(4, (int) $stock);
    }

    public function testUnPostSansJetonCsrfEstRefuseEtNeCreeAucuneCommande(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->connecterAvecPanier($client, UserFactory::createOne(), [$produit->getId()->toRfc4122() => 1]);
        $formulaire = $this->lireFormulaireDeConfirmation($client);

        $client->request('POST', '/fr/commande', ['fingerprint' => $formulaire['fingerprint']]);

        // En 7.4, IsCsrfTokenValid lève une AuthenticationException : redirection vers la connexion, pas 403.
        self::assertTrue($client->getResponse()->isRedirection(), 'Le POST sans jeton doit être refusé par une redirection.');
        self::assertResponseRedirects('/fr/connexion');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testUnPostAvecUnJetonCsrfInvalideEstRefuseEtNeCreeAucuneCommande(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->connecterAvecPanier($client, UserFactory::createOne(), [$produit->getId()->toRfc4122() => 1]);
        $formulaire = $this->lireFormulaireDeConfirmation($client);

        $client->request('POST', '/fr/commande', ['_token' => 'jeton-invalide', 'fingerprint' => $formulaire['fingerprint']]);

        self::assertTrue($client->getResponse()->isRedirection(), 'Un jeton invalide doit être refusé par une redirection.');
        self::assertResponseRedirects('/fr/connexion');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testUneEmpreinteMalFormeeEstRefuseeSansCreerDeCommande(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->connecterAvecPanier($client, UserFactory::createOne(), [$produit->getId()->toRfc4122() => 1]);
        $formulaire = $this->lireFormulaireDeConfirmation($client);

        $client->request('POST', '/fr/commande', ['_token' => $formulaire['_token'], 'fingerprint' => 'pas-un-sha256']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testUneEmpreintePerimeRedirigeVersLePanierAvecUnMessageEtAucuneCommande(): void
    {
        $client = static::createClient();
        $oud = ProductFactory::createOne(['priceInCents' => 129000, 'stock' => 5]);
        $this->connecterAvecPanier($client, UserFactory::createOne(), [$oud->getId()->toRfc4122() => 1]);
        $formulaire = $this->lireFormulaireDeConfirmation($client);

        // Le panier change après l'affichage du récapitulatif.
        $this->remplirLePanier($client, [$oud->getId()->toRfc4122() => 2]);
        $client->request('POST', '/fr/commande', $formulaire);

        self::assertResponseRedirects('/fr/panier');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Votre panier a été modifié');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testLeLimiteurDeCommandeRefuseAuDelaDeDixTentativesParHeure(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $utilisateur = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $this->connecterAvecPanier($client, $utilisateur, [$produit->getId()->toRfc4122() => 1]);
        $formulaire = $this->lireFormulaireDeConfirmation($client);

        $limiteur = self::getContainer()->get(UserActionRateLimiter::class);
        for ($i = 0; $i < 10; ++$i) {
            self::assertTrue($limiteur->consumeCheckout($utilisateur));
        }

        $client->request('POST', '/fr/commande', $formulaire);

        self::assertResponseRedirects('/fr/panier');
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Trop de tentatives, réessayez plus tard.');
        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit être créée.');
    }
}
