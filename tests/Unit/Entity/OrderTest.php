<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use PHPUnit\Framework\TestCase;

final class OrderTest extends TestCase
{
    private function produit(string $nom, int $prixEnCentimes, ?string $image = null): Product
    {
        return (new Product())->setName($nom)->setPriceInCents($prixEnCentimes)->setStock(10)->setImageFilename($image);
    }

    public function testUneNouvelleCommandeEstUnPanierVideAZeroCentime(): void
    {
        $commande = new Order(new User());

        self::assertSame(OrderStatus::Cart, $commande->getStatus());
        self::assertSame(0, $commande->getTotalInCents());
        self::assertCount(0, $commande->getItems());
        self::assertNull($commande->getUpdatedAt());
    }

    public function testLaReferenceEstFormeeDe12CaracteresHexadecimauxEnMajuscules(): void
    {
        $commande = new Order(new User());

        self::assertMatchesRegularExpression('/^[0-9A-F]{12}$/', $commande->getReference());
        self::assertSame(strtoupper(substr($commande->getId()->toRfc4122(), -12)), $commande->getReference());
    }

    public function testAddItemCopieLeSnapshotDuProduit(): void
    {
        $produit = $this->produit('Oud de Damas', 129000, 'oud-damas.jpg');
        $commande = new Order(new User());

        $ligne = $commande->addItem($produit, 2);

        self::assertSame('Oud de Damas', $ligne->getProductName());
        self::assertSame('oud-damas.jpg', $ligne->getProductImage());
        self::assertSame(129000, $ligne->getUnitPriceInCents());
        self::assertSame(2, $ligne->getQuantity());
        self::assertSame(258000, $ligne->getLineTotalInCents());
        self::assertSame($produit, $ligne->getProduct());
    }

    public function testLeSnapshotResteFigeQuandLeProduitChangeEnsuite(): void
    {
        $produit = $this->produit('Ney', 18500, 'ney.jpg');
        $commande = new Order(new User());
        $ligne = $commande->addItem($produit, 1);

        $produit->setName('Ney renommé')->setPriceInCents(99999)->setImageFilename('autre.jpg');

        self::assertSame('Ney', $ligne->getProductName(), 'Le nom du snapshot ne doit pas suivre le produit.');
        self::assertSame(18500, $ligne->getUnitPriceInCents(), 'Le prix du snapshot ne doit pas suivre le produit.');
        self::assertSame('ney.jpg', $ligne->getProductImage(), 'L\'image du snapshot ne doit pas suivre le produit.');
        self::assertSame(18500, $commande->getTotalInCents(), 'Le total ne doit pas être recalculé à partir du produit.');
    }

    public function testAddItemRecalculeLeTotalEnCentimesSansArrondi(): void
    {
        $commande = new Order(new User());

        $commande->addItem($this->produit('Derbouka', 12599), 3); // 37797
        $commande->addItem($this->produit('Daf', 8901), 1);       // 8901
        $commande->addItem($this->produit('Riq', 1), 7);          // 7

        self::assertSame(46705, $commande->getTotalInCents());
        self::assertIsInt($commande->getTotalInCents());
        self::assertCount(3, $commande->getItems());
    }

    public function testUneQuantiteInferieureAUnEstRefusee(): void
    {
        $commande = new Order(new User());

        $this->expectException(\InvalidArgumentException::class);
        $commande->addItem($this->produit('Ney', 4500), 0);
    }
}
