<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\CategoryFactory;
use App\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CatalogueControllerTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    public function testLaListeAfficheLesProduitsActifsEtMasqueLesInactifs(): void
    {
        $client = static::createClient();
        ProductFactory::createOne(['name' => 'Oud visible']);
        ProductFactory::new(['name' => 'Ney masqué'])->inactive()->create();

        $client->request('GET', '/fr/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Oud visible');
        self::assertSelectorTextNotContains('body', 'Ney masqué');
    }

    public function testLeFiltreParCategorieNeMontreQueSesProduits(): void
    {
        $client = static::createClient();
        $cordes = CategoryFactory::createOne(['name' => 'Cordes', 'slug' => 'cordes']);
        $vents = CategoryFactory::createOne(['name' => 'Vents', 'slug' => 'vents']);
        ProductFactory::createOne(['name' => 'Oud de test', 'category' => $cordes]);
        ProductFactory::createOne(['name' => 'Ney de test', 'category' => $vents]);

        $client->request('GET', '/fr/catalogue/cordes');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Cordes');
        self::assertSelectorTextContains('.grid', 'Oud de test');
        self::assertSelectorTextNotContains('.grid', 'Ney de test');
    }

    public function testUnSlugDeCategorieInconnuRenvoie404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr/catalogue/inexistante');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLaPaginationDecoupeParNeufProduits(): void
    {
        $client = static::createClient();
        $categorie = CategoryFactory::createOne();
        ProductFactory::createMany(10, ['category' => $categorie]);

        $crawler = $client->request('GET', '/fr/catalogue');
        self::assertResponseIsSuccessful();
        self::assertCount(9, $crawler->filter('.grid > *'), 'La première page contient 9 produits.');
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');

        $crawler = $client->request('GET', '/fr/catalogue?page=2');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.grid > *'), 'La seconde page contient le dixième produit.');
        self::assertSelectorTextContains('.pagination', 'Page 2 sur 2');
    }

    public function testLaPaginationFonctionneDansUneCategorie(): void
    {
        $client = static::createClient();
        $cordes = CategoryFactory::createOne(['name' => 'Cordes', 'slug' => 'cordes']);
        $vents = CategoryFactory::createOne(['name' => 'Vents', 'slug' => 'vents']);
        ProductFactory::createMany(10, ['category' => $cordes]);
        ProductFactory::createMany(3, ['category' => $vents]);

        $crawler = $client->request('GET', '/fr/catalogue/cordes');
        self::assertResponseIsSuccessful();
        self::assertCount(9, $crawler->filter('.grid > *'));
        self::assertSelectorTextContains('.pagination', 'Page 1 sur 2');

        $crawler = $client->request('GET', '/fr/catalogue/cordes?page=2');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.grid > *'));
        self::assertSelectorTextContains('.pagination', 'Page 2 sur 2');

        $client->request('GET', '/fr/catalogue/vents?page=2');
        self::assertResponseStatusCodeSame(404, 'Seulement 3 produits dans cette catégorie.');
    }

    public function testUnNumeroDePageHorsBornesRenvoie404SansErreur500(): void
    {
        $client = static::createClient();
        ProductFactory::createOne();

        foreach (['9223372036854775807', '10001', '99999999999999999999', '-1', 'abc'] as $page) {
            $client->request('GET', '/fr/catalogue?page='.$page);
            self::assertResponseStatusCodeSame(404, 'page='.$page);
        }
    }

    public function testUnePageAuDelaDuDernierNumeroOuInvalideRenvoie404(): void
    {
        $client = static::createClient();
        ProductFactory::createOne();

        $client->request('GET', '/fr/catalogue?page=2');
        self::assertResponseStatusCodeSame(404, 'Page au-delà de la dernière.');

        $client->request('GET', '/fr/catalogue?page=0');
        self::assertResponseStatusCodeSame(404, 'Page nulle refusée par la validation.');
    }

    public function testLaFicheProduitAfficheLeDetailEtLePrixEnEuros(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['name' => 'Qanûn de test', 'priceInCents' => 123456, 'stock' => 3]);

        $client->request('GET', '/fr/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Qanûn de test');
        self::assertMatchesRegularExpression('/1\s?234,56/u', (string) $client->getResponse()->getContent());
    }

    public function testUnProduitInactifRenvoie404SurSaFiche(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::new()->inactive()->create();

        $client->request('GET', '/fr/produit/'.$produit->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnUuidInconnuRenvoie404SurLaFiche(): void
    {
        $client = static::createClient();

        $client->request('GET', '/fr/produit/019b0000-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }
}
