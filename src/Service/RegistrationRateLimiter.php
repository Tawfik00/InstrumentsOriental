<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Limite le nombre de soumissions du formulaire d'inscription par adresse IP.
 */
final class RegistrationRateLimiter
{
    public function __construct(
        private readonly RateLimiterFactory $registrationLimiter,
    ) {
    }

    /**
     * Consomme un jeton ; retourne false si la limite est dépassée.
     */
    public function consume(Request $request): bool
    {
        return $this->registrationLimiter
            ->create($request->getClientIp() ?? 'inconnue')
            ->consume()
            ->isAccepted();
    }
}
