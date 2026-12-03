<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Passerelle factice : renvoie vers la page interne de simulation.
 */
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function createPaymentUrl(Order $order): string
    {
        return $this->urlGenerator->generate('app_payment_fake', ['id' => $order->getId()->toRfc4122()]);
    }
}
