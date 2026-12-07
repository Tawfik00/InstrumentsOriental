<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Choisit la passerelle de paiement active d'après la variable d'environnement `PAYMENT_GATEWAY`.
 *
 * Aucune valeur par défaut : sans variable explicite (par exemple en production), l'application
 * refuse de démarrer le paiement plutôt que d'exposer la passerelle factice.
 */
final class PaymentGatewayFactory
{
    public const FAKE = 'fake';

    public function __construct(
        private readonly FakePaymentGateway $fakeGateway,
    ) {
    }

    public function create(string $name): PaymentGatewayInterface
    {
        return match ($name) {
            self::FAKE => $this->fakeGateway,
            default => throw new \InvalidArgumentException(\sprintf('Passerelle de paiement inconnue « %s » (PAYMENT_GATEWAY) : valeurs acceptées : %s.', $name, self::FAKE)),
        };
    }
}
