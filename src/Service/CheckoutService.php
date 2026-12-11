<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Entity\User;
use App\Exception\CheckoutException;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Transforme le panier en commande (snapshot des lignes) puis la fait passer à « en attente de paiement ».
 *
 * Aucune décrémentation de stock ici : elle a lieu au paiement (transition `pay`).
 */
class CheckoutService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CartService $cartService,
        private readonly ProductRepository $productRepository,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
    }

    /**
     * @throws CheckoutException
     */
    public function checkout(User $user, string $expectedFingerprint): Order
    {
        $summary = $this->cartService->getSummary();

        if ($summary->isEmpty()) {
            throw CheckoutException::emptyCart();
        }

        if ([] !== $summary->notices || !hash_equals($summary->getFingerprint(), $expectedFingerprint)) {
            throw CheckoutException::cartChanged();
        }

        /** @var array<string, int> $quantities */
        $quantities = [];
        foreach ($summary->lines as $line) {
            $quantities[$line->getProductId()] = $line->quantity;
        }

        $order = $this->entityManager->wrapInTransaction(function () use ($user, $quantities, $summary): Order {
            $products = $this->productRepository->findByIdsForCheckout(array_map(Uuid::fromString(...), array_keys($quantities)));
            $order = new Order($user);

            foreach ($quantities as $productId => $quantity) {
                $product = $products[$productId] ?? null;

                if (null === $product) {
                    throw CheckoutException::productUnavailable(null);
                }

                if (!$product->isActive()) {
                    throw CheckoutException::productUnavailable($product->getName());
                }

                if ($product->getStock() < $quantity) {
                    throw CheckoutException::insufficientStock($product->getName(), $quantity, $product->getStock());
                }

                $order->addItem($product, $quantity);
            }

            if ($order->getTotalInCents() !== $summary->totalInCents) {
                throw CheckoutException::cartChanged();
            }

            try {
                $this->orderProcess->apply($order, 'checkout');
            } catch (NotEnabledTransitionException $e) {
                $blocker = null;
                foreach ($e->getTransitionBlockerList() as $blocker) {
                    break;
                }

                throw CheckoutException::transitionRefused(null === $blocker ? null : new TranslatableMessage($blocker->getMessage(), $blocker->getParameters()));
            }

            $this->entityManager->persist($order);

            return $order;
        });

        // Le panier n'est vidé qu'après le commit de la transaction.
        $this->cartService->clear();

        return $order;
    }
}
