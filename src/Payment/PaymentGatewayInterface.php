<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;

/**
 * Passerelle de paiement.
 *
 * Passer à Stripe Test Mode : fournir une implémentation qui crée une session Checkout et renvoie
 * son URL, puis un consommateur de webhook (composant Webhook / RemoteEvent) qui appelle
 * `PaymentService::complete()` avec le résultat reçu. Les contrôleurs, le panier et les gabarits
 * ne changent pas.
 */
interface PaymentGatewayInterface
{
    /**
     * URL vers laquelle rediriger l'acheteur pour payer cette commande
     * (page interne de simulation, ou page hébergée d'un prestataire).
     * Le résultat revient ensuite par PaymentService::complete().
     */
    public function createPaymentUrl(Order $order): string;
}
