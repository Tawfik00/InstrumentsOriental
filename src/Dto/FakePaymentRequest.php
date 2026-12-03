<?php

declare(strict_types=1);

namespace App\Dto;

use App\Payment\PaymentResult;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Bouton choisi sur la page de la passerelle factice.
 */
final readonly class FakePaymentRequest
{
    public function __construct(
        #[Assert\NotNull]
        public ?PaymentResult $outcome = null,
    ) {
    }
}
