<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Effet constaté sur la commande après application d'un résultat de paiement.
 */
enum PaymentOutcome: string
{
    case Paid = 'paid';
    case AlreadyPaid = 'already_paid';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
}
