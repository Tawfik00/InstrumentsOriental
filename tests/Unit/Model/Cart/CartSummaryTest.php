<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model\Cart;

use App\Entity\Product;
use App\Model\Cart\CartLine;
use App\Model\Cart\CartSummary;
use PHPUnit\Framework\TestCase;

final class CartSummaryTest extends TestCase
{
    public function testUnRecapitulatifSansLigneEstVide(): void
    {
        $recap = new CartSummary([], 0, 0);

        self::assertTrue($recap->isEmpty(), 'Un récapitulatif sans ligne doit être vide.');
        self::assertSame([], $recap->notices);
    }

    public function testUnRecapitulatifAvecUneLigneNEstPasVide(): void
    {
        $produit = (new Product())->setName('Ney')->setPriceInCents(4500)->setStock(2);
        $recap = new CartSummary([new CartLine($produit, 1)], 4500, 1, ['info']);

        self::assertFalse($recap->isEmpty(), 'Un récapitulatif avec une ligne ne doit pas être vide.');
        self::assertSame(4500, $recap->totalInCents);
        self::assertSame(1, $recap->itemCount);
        self::assertSame(['info'], $recap->notices);
    }
}
