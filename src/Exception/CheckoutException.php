<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Erreur métier de la validation de commande ; destinée à l'utilisateur, traduite au rendu (ADR 0007).
 *
 * getMessage() renvoie la clé de traduction (journaux) ; getTranslatable() le message à afficher.
 */
final class CheckoutException extends \DomainException
{
    public function __construct(private readonly TranslatableMessage $translatable)
    {
        parent::__construct($translatable->getMessage());
    }

    public static function emptyCart(): self
    {
        return new self(new TranslatableMessage('checkout.error.empty_cart'));
    }

    public static function cartChanged(): self
    {
        return new self(new TranslatableMessage('checkout.error.cart_changed'));
    }

    public static function productUnavailable(?string $name): self
    {
        return new self(null === $name
            ? new TranslatableMessage('checkout.error.item_unavailable')
            : new TranslatableMessage('checkout.error.product_unavailable', ['name' => $name]));
    }

    public static function insufficientStock(string $name, int $requested, int $available): self
    {
        return new self(new TranslatableMessage('checkout.error.insufficient_stock', [
            'name' => $name,
            'requested' => $requested,
            'available' => $available,
        ]));
    }

    /**
     * @param TranslatableInterface|null $reason motif du blocage (message du workflow), traduit récursivement
     */
    public static function transitionRefused(?TranslatableInterface $reason): self
    {
        return new self(new TranslatableMessage('checkout.error.transition_refused', [
            'reason' => $reason ?? new TranslatableMessage('workflow.blocker.default'),
        ]));
    }

    public function getTranslatable(): TranslatableMessage
    {
        return $this->translatable;
    }
}
