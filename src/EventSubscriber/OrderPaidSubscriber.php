<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Order;
use App\Mailer\OrderConfirmationMailer;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Effets du paiement : décrémentation des stocks et préparation de l'e-mail de confirmation.
 *
 * Ni verrou, ni flush, ni envoi ici : le verrou des produits est posé par `PaymentService` avant
 * `apply('pay')`, et l'e-mail n'est envoyé qu'après le commit (ADR 0006).
 */
final class OrderPaidSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly OrderConfirmationMailer $confirmationMailer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['workflow.order_process.completed.pay' => 'onOrderPaid'];
    }

    public function onOrderPaid(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$order instanceof Order) {
            return;
        }

        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null === $product) {
                throw new \LogicException('Produit absent à la décrémentation du stock : la garde aurait dû refuser le paiement.');
            }

            $product->decreaseStock($item->getQuantity());
        }

        $this->confirmationMailer->prepare($order);
    }
}
