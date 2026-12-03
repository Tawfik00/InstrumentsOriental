<?php

declare(strict_types=1);

namespace App\Payment;

/**
 * Réponse normalisée d'une passerelle de paiement.
 */
enum PaymentResult: string
{
    /** « Simuler succès ». */
    case Succeeded = 'succeeded';

    /** « Simuler échec / fonds insuffisants ». */
    case Declined = 'declined';

    /** « Simuler abandon ». */
    case Abandoned = 'abandoned';
}
