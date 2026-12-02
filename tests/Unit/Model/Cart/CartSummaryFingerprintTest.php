<?php

declare(strict_types=1);

namespace App\Tests\Unit\Model\Cart;

use App\Entity\Product;
use App\Model\Cart\CartLine;
use App\Model\Cart\CartSummary;
use PHPUnit\Framework\TestCase;

final class CartSummaryFingerprintTest extends TestCase
{
    private function produit(string $nom, int $prixEnCentimes): Product
    {
        return (new Product())->setName($nom)->setPriceInCents($prixEnCentimes)->setStock(10);
    }

    public function testLEmpreinteEstUnSha256Hexadecimal(): void
    {
        $recap = new CartSummary([new CartLine($this->produit('Ney', 4500), 1)], 4500, 1);

        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $recap->getFingerprint(), 'L\'empreinte doit être un SHA-256 en hexadécimal.');
    }

    public function testLEmpreinteNeDependPasDeLOrdreDesLignes(): void
    {
        $ney = $this->produit('Ney', 4500);
        $daf = $this->produit('Daf', 8900);

        $a = new CartSummary([new CartLine($ney, 1), new CartLine($daf, 2)], 22300, 3);
        $b = new CartSummary([new CartLine($daf, 2), new CartLine($ney, 1)], 22300, 3);

        self::assertSame($a->getFingerprint(), $b->getFingerprint(), 'L\'ordre des lignes ne doit pas changer l\'empreinte.');
    }

    public function testLEmpreinteChangeSiLaQuantiteChange(): void
    {
        $ney = $this->produit('Ney', 4500);

        $un = new CartSummary([new CartLine($ney, 1)], 4500, 1);
        $deux = new CartSummary([new CartLine($ney, 2)], 9000, 2);

        self::assertNotSame($un->getFingerprint(), $deux->getFingerprint(), 'Une quantité différente doit produire une empreinte différente.');
    }

    public function testLEmpreinteChangeSiLePrixChange(): void
    {
        $ney = $this->produit('Ney', 4500);
        $avant = (new CartSummary([new CartLine($ney, 1)], 4500, 1))->getFingerprint();

        $ney->setPriceInCents(4600);
        $apres = (new CartSummary([new CartLine($ney, 1)], 4600, 1))->getFingerprint();

        self::assertNotSame($avant, $apres, 'Un prix différent doit produire une empreinte différente.');
    }

    public function testLEmpreinteChangeSiUnProduitEstAjoute(): void
    {
        $ney = $this->produit('Ney', 4500);
        $daf = $this->produit('Daf', 8900);

        $seul = new CartSummary([new CartLine($ney, 1)], 4500, 1);
        $deux = new CartSummary([new CartLine($ney, 1), new CartLine($daf, 1)], 13400, 2);

        self::assertNotSame($seul->getFingerprint(), $deux->getFingerprint());
    }
}
