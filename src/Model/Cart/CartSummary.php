<?php

declare(strict_types=1);

namespace App\Model\Cart;

/**
 * Vue calculée du panier (lecture seule).
 */
final readonly class CartSummary
{
    /**
     * @param list<CartLine> $lines
     * @param list<string>   $notices messages sur les lignes purgées ou ajustées
     */
    public function __construct(
        public array $lines,
        public int $totalInCents,
        public int $itemCount,
        public array $notices = [],
    ) {
    }

    public function isEmpty(): bool
    {
        return [] === $this->lines;
    }
}
