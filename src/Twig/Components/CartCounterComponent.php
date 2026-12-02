<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Compteur d'articles de l'en-tête, rafraîchi par l'événement « cart:updated ».
 */
#[AsLiveComponent('CartCounter')]
final class CartCounterComponent
{
    use DefaultActionTrait;

    public function __construct(private readonly CartService $cartService)
    {
    }

    public function getCount(): int
    {
        return $this->cartService->getItemCount();
    }

    #[LiveListener('cart:updated')]
    public function refresh(): void
    {
        // Le re-rendu suffit : le compteur est relu en session.
    }
}
