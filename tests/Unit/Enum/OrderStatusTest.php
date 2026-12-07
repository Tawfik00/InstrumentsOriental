<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\OrderStatus;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    public function testChaqueStatutADeLibelleNonVide(): void
    {
        foreach (OrderStatus::cases() as $statut) {
            self::assertNotSame('', trim($statut->label()), \sprintf('Le statut « %s » doit avoir un libellé.', $statut->value));
        }
    }

    public function testLesLibellesSontDistincts(): void
    {
        $libelles = array_map(static fn (OrderStatus $s): string => $s->label(), OrderStatus::cases());

        self::assertSame($libelles, array_values(array_unique($libelles)), 'Deux statuts ne doivent pas partager le même libellé.');
    }

    public function testLesSixStatutsAttendusExistent(): void
    {
        $valeurs = array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases());
        sort($valeurs);

        self::assertSame(['cancelled', 'cart', 'paid', 'pending_payment', 'refunded', 'shipped'], $valeurs);
    }

    public function testLibellesFrancaisDeReference(): void
    {
        self::assertSame('En attente de paiement', OrderStatus::PendingPayment->label());
        self::assertSame('Payée', OrderStatus::Paid->label());
    }
}
