<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Confirmation de commande : empreinte du récapitulatif affiché à l'utilisateur.
 */
final readonly class CheckoutRequest
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Regex('/^[a-f0-9]{64}$/')]
        public string $fingerprint = '',
    ) {
    }
}
