<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Exception\CartException;
use App\Model\Cart\CartSummary;
use App\Service\CartService;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Panier interactif : la session fait foi, le composant n'a aucun état propre.
 */
#[AsLiveComponent('Cart')]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    public ?TranslatableInterface $message = null;

    public bool $error = false;

    public function __construct(private readonly CartService $cartService)
    {
    }

    public function getSummary(): CartSummary
    {
        return $this->cartService->getSummary();
    }

    #[LiveAction]
    public function increment(#[LiveArg] string $productId): void
    {
        $this->run(fn () => $this->cartService->increment($productId));
    }

    #[LiveAction]
    public function decrement(#[LiveArg] string $productId): void
    {
        $this->run(fn () => $this->cartService->decrement($productId));
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $productId): void
    {
        $this->run(fn () => $this->cartService->remove($productId));
    }

    #[LiveAction]
    public function updateQuantity(#[LiveArg] string $productId, #[LiveArg] mixed $quantity): void
    {
        // Valeur reçue du navigateur, donc non fiable : non entière ou hors de la plage int => ignorée avec message.
        $valid = \is_int($quantity) || \is_string($quantity) ? filter_var($quantity, \FILTER_VALIDATE_INT) : false;

        if (false === $valid) {
            $this->message = new TranslatableMessage('cart.live.invalid_quantity');
            $this->error = true;
            $this->emit('cart:updated');

            return;
        }

        $this->run(fn () => $this->cartService->setQuantity($productId, $valid));
    }

    #[LiveAction]
    public function clear(): void
    {
        $this->run(fn () => $this->cartService->clear());
    }

    private function run(\Closure $operation): void
    {
        try {
            $operation();
            $this->error = false;
        } catch (CartException $e) {
            $this->message = $e->getTranslatable();
            $this->error = true;
        }

        $this->emit('cart:updated');
    }
}
