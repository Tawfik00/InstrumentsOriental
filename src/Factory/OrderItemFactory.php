<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Une ligne se crée toujours via Order::addItem() : le snapshot est copié
 * depuis le produit et le total de la commande est recalculé par l'entité.
 *
 * @extends PersistentObjectFactory<OrderItem>
 */
final class OrderItemFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return OrderItem::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'order' => OrderFactory::new(),
            'product' => ProductFactory::new(),
            'quantity' => self::faker()->numberBetween(1, 3),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::use(
            static function (array $parameters): OrderItem {
                /** @var Order $order */
                $order = $parameters['order'];
                /** @var Product $product */
                $product = $parameters['product'];

                return $order->addItem($product, (int) $parameters['quantity']);
            },
        ));
    }
}
