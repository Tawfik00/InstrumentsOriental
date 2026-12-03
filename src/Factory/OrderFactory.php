<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\Product;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des commandes au statut initial `cart` ; les statuts suivants sont
 * atteints uniquement en appliquant des transitions du workflow `order_process`
 * (withTransitions() et raccourcis) : le statut n'est jamais forcé.
 * Attention : `pay` décrémente le stock des produits (abonné `completed.pay`) : utiliser des quantités ≤ stock.
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public function __construct(
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
    ) {
        parent::__construct();
    }

    public static function class(): string
    {
        return Order::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'user' => UserFactory::new(),
        ];
    }

    /**
     * Remplit la commande via Order::addItem() (snapshot + total recalculé).
     *
     * @param list<array{0: Product, 1: int}> $lines paires [produit, quantité]
     */
    public function withItems(array $lines): static
    {
        return $this->afterInstantiate(static function (Order $order) use ($lines): void {
            foreach ($lines as [$product, $quantity]) {
                $order->addItem($product, $quantity);
            }
        });
    }

    /**
     * Applique des transitions du workflow dans l'ordre donné.
     *
     * À appeler APRÈS withItems() : la transition `checkout` exige au moins une ligne.
     */
    public function withTransitions(string ...$transitions): static
    {
        return $this->afterInstantiate(function (Order $order) use ($transitions): void {
            foreach ($transitions as $transition) {
                $this->orderProcess->apply($order, $transition);
            }
        });
    }

    public function pendingPayment(): static
    {
        return $this->withTransitions('checkout');
    }

    public function paid(): static
    {
        return $this->withTransitions('checkout', 'pay');
    }

    public function shipped(): static
    {
        return $this->withTransitions('checkout', 'pay', 'ship');
    }

    public function cancelled(): static
    {
        return $this->withTransitions('checkout', 'cancel');
    }

    public function refunded(): static
    {
        return $this->withTransitions('checkout', 'pay', 'refund');
    }
}
