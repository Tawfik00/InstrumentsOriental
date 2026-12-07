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

    /**
     * Empreinte SHA-256 du contenu (produit, quantité, prix unitaire), indépendante de l'ordre des lignes.
     */
    public function getFingerprint(): string
    {
        $parts = array_map(
            static fn (CartLine $line): string => \sprintf('%s:%d:%d', $line->getProductId(), $line->quantity, $line->getUnitPriceInCents()),
            $this->lines,
        );
        sort($parts, \SORT_STRING);

        return hash('sha256', implode('|', $parts));
    }
}
