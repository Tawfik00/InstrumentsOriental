<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model\Cart;

use App\Entity\Product;
use App\Model\Cart\CartLine;
use App\Service\CartService;
use PHPUnit\Framework\TestCase;

final class CartLineTest extends TestCase
{
    private function produit(int $prixEnCentimes, int $stock): Product
    {
        return (new Product())->setName('Oud')->setPriceInCents($prixEnCentimes)->setStock($stock);
    }

    public function testLeSousTotalEstLePrixUnitaireMultiplieParLaQuantiteEnEntier(): void
    {
        $ligne = new CartLine($this->produit(158000, 5), 2);

        self::assertSame(316000, $ligne->getSubtotalInCents(), 'Le sous-total doit être un entier exact en centimes.');
        self::assertSame(158000, $ligne->getUnitPriceInCents());
    }

    public function testLeSousTotalNEstJamaisArrondi(): void
    {
        $ligne = new CartLine($this->produit(1999, 10), 3);

        self::assertSame(5997, $ligne->getSubtotalInCents(), '3 x 19,99 EUR doivent donner 5997 centimes exactement.');
    }

    public function testLIdentifiantDeProduitEstAuFormatRfc4122(): void
    {
        $produit = $this->produit(100, 1);
        $ligne = new CartLine($produit, 1);

        self::assertSame($produit->getId()->toRfc4122(), $ligne->getProductId());
    }

    public function testLaQuantiteMaximaleEstLeStockQuandIlEstInferieurAuPlafond(): void
    {
        $ligne = new CartLine($this->produit(100, 3), 1);

        self::assertSame(3, $ligne->getMaxQuantity(), 'Le maximum doit suivre le stock (3 < 10).');
    }

    public function testLaQuantiteMaximaleEstPlafonneeAuPlafondParLigne(): void
    {
        $ligne = new CartLine($this->produit(100, 99), 1);

        self::assertSame(CartService::MAX_QUANTITY_PER_LINE, $ligne->getMaxQuantity(), 'Le maximum doit être plafonné à 10.');
    }
}
