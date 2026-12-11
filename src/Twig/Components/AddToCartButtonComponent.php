<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Product;
use App\Exception\CartException;
use App\Service\CartService;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent('AddToCartButton')]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public Product $product;

    #[LiveProp]
    public bool $showQuantity = false;

    #[LiveProp(writable: true)]
    public int $quantity = 1;

    public ?TranslatableInterface $message = null;

    public bool $error = false;

    public function __construct(private readonly CartService $cartService)
    {
    }

    public function isAvailable(): bool
    {
        return $this->product->isActive() && $this->product->getStock() > 0;
    }

    public function getMaxQuantity(): int
    {
        return max(1, min($this->product->getStock(), CartService::MAX_QUANTITY_PER_LINE));
    }

    #[LiveAction]
    public function add(): void
    {
        $this->quantity = min(max(1, $this->quantity), CartService::MAX_QUANTITY_PER_LINE);

        try {
            $requested = $this->quantity;
            $inCart = $this->cartService->getQuantity($this->product->getId()->toRfc4122());
            $effective = $this->cartService->add($this->product->getId()->toRfc4122(), $requested);

            $this->message = $effective < $inCart + $requested
                ? new TranslatableMessage('cart.live.quantity_limited', ['max' => $effective])
                : new TranslatableMessage('cart.live.added');
            $this->error = false;
            $this->emit('cart:updated');
        } catch (CartException $e) {
            $this->message = $e->getTranslatable();
            $this->error = true;
        }
    }
}
