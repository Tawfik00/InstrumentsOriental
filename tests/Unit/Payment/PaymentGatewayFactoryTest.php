<?php

declare(strict_types=1);

namespace App\Tests\Unit\Payment;

use App\Payment\FakePaymentGateway;
use App\Payment\PaymentGatewayFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sélection de la passerelle par la valeur de PAYMENT_GATEWAY.
 */
final class PaymentGatewayFactoryTest extends TestCase
{
    private function fabrique(): PaymentGatewayFactory
    {
        return new PaymentGatewayFactory(new FakePaymentGateway($this->createStub(UrlGeneratorInterface::class)));
    }

    public function testLaValeurFakeDonneLaPasserelleFactice(): void
    {
        self::assertInstanceOf(FakePaymentGateway::class, $this->fabrique()->create('fake'));
    }

    public function testUneValeurInconnueLeveUneErreurExplicite(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Passerelle de paiement inconnue « stripe »');

        $this->fabrique()->create('stripe');
    }

    public function testUneValeurVideLeveUneErreurExplicite(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->fabrique()->create('');
    }
}
