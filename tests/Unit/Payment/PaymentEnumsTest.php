<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Entity\Order;
use App\Entity\User;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResult;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PaymentEnumsTest extends TestCase
{
    public function testLesValeursDeLEnumPaymentResultSontStables(): void
    {
        self::assertSame(['succeeded', 'declined', 'abandoned'], array_map(static fn (PaymentResult $r): string => $r->value, PaymentResult::cases()));
        self::assertSame(PaymentResult::Abandoned, PaymentResult::tryFrom('abandoned'));
        self::assertNull(PaymentResult::tryFrom('hacked'), 'Une valeur inconnue ne doit pas être acceptée.');
    }

    public function testLesValeursDeLEnumPaymentOutcomeSontStables(): void
    {
        self::assertSame(['paid', 'already_paid', 'declined', 'cancelled'], array_map(static fn (PaymentOutcome $o): string => $o->value, PaymentOutcome::cases()));
    }

    public function testLaPasserelleFactriceRenvoieLaPageDeSimulation(): void
    {
        $commande = new Order(new User());
        $generateur = $this->createMock(UrlGeneratorInterface::class);
        $generateur->expects(self::once())
            ->method('generate')
            ->with('app_payment_fake', ['id' => $commande->getId()->toRfc4122()])
            ->willReturn('/commande/'.$commande->getId()->toRfc4122().'/paiement/simulation');

        $url = (new FakePaymentGateway($generateur))->createPaymentUrl($commande);

        self::assertSame('/commande/'.$commande->getId()->toRfc4122().'/paiement/simulation', $url);
    }
}
