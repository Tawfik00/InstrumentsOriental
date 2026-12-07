<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Product;
use App\Exception\CartException;
use App\Model\Cart\CartLine;
use App\Model\Cart\CartSummary;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Panier actif stocké en session sous la forme [uuid du produit => quantité].
 *
 * Nom, prix, image et stock sont relus en base : rien d'autre n'est conservé en session.
 */
class CartService
{
    public const SESSION_KEY = 'app_cart';
    public const MAX_QUANTITY_PER_LINE = 10;
    public const MAX_LINES = 50;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $productRepository,
    ) {
    }

    /**
     * Ajoute des exemplaires ; renvoie la quantité effective de la ligne.
     *
     * @throws CartException
     */
    public function add(string $productId, int $quantity = 1): int
    {
        if ($quantity < 1) {
            throw new CartException('La quantité doit être au moins égale à 1.');
        }

        // Plafonné avant l'addition : aucun dépassement d'entier possible.
        $quantity = min($quantity, self::MAX_QUANTITY_PER_LINE);
        $id = $this->normalizeId($productId);
        $cart = $this->read();

        return $this->store($cart, $id, ($cart[$id] ?? 0) + $quantity);
    }

    /**
     * Fixe la quantité d'une ligne (< 1 : la ligne est retirée et 0 renvoyé).
     *
     * @throws CartException
     */
    public function setQuantity(string $productId, int $quantity): int
    {
        if ($quantity < 1) {
            $this->remove($productId);

            return 0;
        }

        return $this->store($this->read(), $this->normalizeId($productId), min($quantity, self::MAX_QUANTITY_PER_LINE));
    }

    /**
     * @throws CartException
     */
    public function increment(string $productId): int
    {
        return $this->add($productId, 1);
    }

    /**
     * @throws CartException
     */
    public function decrement(string $productId): int
    {
        return $this->setQuantity($productId, $this->getQuantity($productId) - 1);
    }

    /**
     * Retire une ligne ; idempotent, un identifiant invalide ou absent est ignoré.
     */
    public function remove(string $productId): void
    {
        if (!Uuid::isValid($productId)) {
            return;
        }

        $id = Uuid::fromString($productId)->toRfc4122();
        $cart = $this->read();

        if (isset($cart[$id])) {
            unset($cart[$id]);
            $this->write($cart);
        }
    }

    public function clear(): void
    {
        $this->session()->remove(self::SESSION_KEY);
    }

    /**
     * Lit le panier, purge les produits indisponibles et plafonne selon le stock (avec notices).
     */
    public function getSummary(): CartSummary
    {
        $cart = $this->read();
        if ([] === $cart) {
            return new CartSummary([], 0, 0);
        }

        $products = $this->productRepository->findActiveByIds(array_map(Uuid::fromString(...), array_keys($cart)));

        $lines = [];
        $notices = [];
        $total = 0;
        $count = 0;
        $clean = [];

        foreach ($cart as $id => $quantity) {
            $product = $products[$id] ?? null;

            if (null === $product) {
                $notices[] = 'Un article n\'est plus disponible et a été retiré du panier.';
                continue;
            }

            if ($product->getStock() < 1) {
                $notices[] = \sprintf('« %s » n\'est plus disponible et a été retiré du panier.', $product->getName());
                continue;
            }

            $max = min($product->getStock(), self::MAX_QUANTITY_PER_LINE);
            if ($quantity > $max) {
                $quantity = $max;
                $notices[] = \sprintf('Quantité de « %s » ramenée à %d (stock disponible).', $product->getName(), $max);
            }

            $line = new CartLine($product, $quantity);
            $lines[] = $line;
            $clean[$id] = $quantity;
            $total += $line->getSubtotalInCents();
            $count += $quantity;
        }

        if ($clean !== $cart) {
            $this->write($clean);
        }

        return new CartSummary($lines, $total, $count, $notices);
    }

    /**
     * @return list<CartLine>
     */
    public function getLines(): array
    {
        return $this->getSummary()->lines;
    }

    public function getTotalInCents(): int
    {
        return $this->getSummary()->totalInCents;
    }

    /**
     * Nombre d'articles lu en session, sans SQL ni démarrage de session inutile.
     */
    public function getItemCount(): int
    {
        $request = $this->requestStack->getCurrentRequest();

        if (!$this->session()->isStarted() && !$request?->hasPreviousSession()) {
            return 0;
        }

        return array_sum($this->read());
    }

    public function getQuantity(string $productId): int
    {
        if (!Uuid::isValid($productId)) {
            return 0;
        }

        return $this->read()[Uuid::fromString($productId)->toRfc4122()] ?? 0;
    }

    /**
     * Valide le produit, plafonne la quantité et écrit la ligne.
     *
     * @param array<string, int> $cart
     *
     * @throws CartException
     */
    private function store(array $cart, string $id, int $quantity): int
    {
        $product = $this->productRepository->findOneActive($id);
        $known = isset($cart[$id]);

        if (!$product instanceof Product || $product->getStock() < 1) {
            if ($known) {
                unset($cart[$id]);
                $this->write($cart);
            }

            throw new CartException($product instanceof Product ? \sprintf('« %s » est en rupture de stock.', $product->getName()) : 'Ce produit n\'est plus disponible.');
        }

        if (!$known && \count($cart) >= self::MAX_LINES) {
            throw new CartException(\sprintf('Le panier est limité à %d articles différents.', self::MAX_LINES));
        }

        $quantity = min($quantity, $product->getStock(), self::MAX_QUANTITY_PER_LINE);
        $cart[$id] = $quantity;
        $this->write($cart);

        return $quantity;
    }

    /**
     * @throws CartException
     */
    private function normalizeId(string $productId): string
    {
        if (!Uuid::isValid($productId)) {
            throw new CartException('Produit introuvable.');
        }

        return Uuid::fromString($productId)->toRfc4122();
    }

    /**
     * Lecture défensive : les entrées mal formées sont ignorées.
     *
     * @return array<string, int>
     */
    private function read(): array
    {
        $raw = $this->session()->get(self::SESSION_KEY, []);
        if (!\is_array($raw)) {
            return [];
        }

        $cart = [];
        foreach ($raw as $id => $quantity) {
            if (\is_string($id) && Uuid::isValid($id) && \is_int($quantity) && $quantity >= 1) {
                $cart[Uuid::fromString($id)->toRfc4122()] = $quantity;
            }
        }

        return $cart;
    }

    /**
     * @param array<string, int> $cart
     */
    private function write(array $cart): void
    {
        if ([] === $cart) {
            $this->session()->remove(self::SESSION_KEY);

            return;
        }

        $this->session()->set(self::SESSION_KEY, $cart);
    }

    private function session(): SessionInterface
    {
        return $this->requestStack->getSession();
    }
}
