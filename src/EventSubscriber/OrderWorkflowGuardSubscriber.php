<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Gardes métier : une commande vide ne peut pas être validée ; un paiement exige des produits disponibles en stock.
 *
 * Le message d'un blocage est une clé de traduction (domaine `messages`), ses paramètres sont dans le blocage (ADR 0007).
 */
final class OrderWorkflowGuardSubscriber
{
    #[AsEventListener(event: 'workflow.order_process.guard.checkout')]
    public function onGuardCheckout(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        if ($order->getItems()->isEmpty() || $order->getTotalInCents() <= 0) {
            $event->addTransitionBlocker(new TransitionBlocker('workflow.blocker.order_empty', 'order_empty'));
        }
    }

    /**
     * Ne pose aucun verrou : évaluée aussi par can() / workflow_can(), hors transaction.
     * PaymentService verrouille les produits avant d'appliquer `pay`.
     */
    #[AsEventListener(event: 'workflow.order_process.guard.pay')]
    public function onGuardPay(GuardEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();

            if (null === $product || !$product->isActive()) {
                $event->addTransitionBlocker(new TransitionBlocker(
                    'workflow.blocker.product_unavailable',
                    'product_unavailable',
                    ['name' => $item->getProductName()],
                ));

                continue;
            }

            if ($product->getStock() < $item->getQuantity()) {
                $event->addTransitionBlocker(new TransitionBlocker(
                    'workflow.blocker.insufficient_stock',
                    'insufficient_stock',
                    ['name' => $item->getProductName(), 'requested' => $item->getQuantity(), 'available' => $product->getStock()],
                ));
            }
        }
    }
}
