<?php

declare(strict_types=1);

namespace App\Model\Cart;

use App\Entity\Product;
use App\Service\CartService;

/**
 * Ligne de panier : produit relu en base et quantité issue de la session.
 */
final readonly class CartLine
{
    public function __construct(
        public Product $product,
        public int $quantity,
    ) {
    }

    public function getProductId(): string
    {
        return $this->product->getId()->toRfc4122();
    }

    public function getUnitPriceInCents(): int
    {
        return $this->product->getPriceInCents();
    }

    public function getSubtotalInCents(): int
    {
        return $this->product->getPriceInCents() * $this->quantity;
    }

    public function getMaxQuantity(): int
    {
        return min($this->product->getStock(), CartService::MAX_QUANTITY_PER_LINE);
    }
}
