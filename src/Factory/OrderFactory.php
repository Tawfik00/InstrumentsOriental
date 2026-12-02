<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\Product;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Crée des commandes au statut initial `cart` uniquement : le statut n'est
 * jamais forcé (il appartient au workflow `order_process`).
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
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
}
