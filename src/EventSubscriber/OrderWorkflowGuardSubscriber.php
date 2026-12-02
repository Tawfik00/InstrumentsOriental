<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\TransitionBlocker;

/**
 * Garde métier : une commande vide ne peut pas être validée.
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
            $event->addTransitionBlocker(new TransitionBlocker('La commande ne contient aucun article.', 'order_empty'));
        }
    }
}
