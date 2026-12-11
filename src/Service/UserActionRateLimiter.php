<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Limite par utilisateur les actions sensibles : validation de commande et simulation de paiement.
 */
final class UserActionRateLimiter
{
    /** Clé de traduction du refus (domaine `messages`). */
    public const string MESSAGE = 'rate_limit.too_many';

    public function __construct(
        private readonly RateLimiterFactory $checkoutLimiter,
        private readonly RateLimiterFactory $paymentLimiter,
    ) {
    }

    /**
     * Consomme un jeton de commande ; retourne false si la limite est dépassée.
     */
    public function consumeCheckout(User $user): bool
    {
        return $this->checkoutLimiter->create($user->getId()->toRfc4122())->consume()->isAccepted();
    }

    /**
     * Consomme un jeton de paiement ; retourne false si la limite est dépassée.
     */
    public function consumePayment(User $user): bool
    {
        return $this->paymentLimiter->create($user->getId()->toRfc4122())->consume()->isAccepted();
    }
}
