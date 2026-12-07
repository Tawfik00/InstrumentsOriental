<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Erreur métier de la validation de commande ; le message, en français, est destiné à l'utilisateur.
 */
final class CheckoutException extends \DomainException
{
    public static function emptyCart(): self
    {
        return new self('Votre panier est vide.');
    }

    public static function cartChanged(): self
    {
        return new self('Votre panier a été modifié (prix, quantités ou disponibilité). Vérifiez-le avant de confirmer.');
    }

    public static function productUnavailable(?string $name): self
    {
        return new self(null === $name
            ? 'Un article n\'est plus disponible.'
            : \sprintf('« %s » n\'est plus disponible.', $name));
    }

    public static function insufficientStock(string $name, int $requested, int $available): self
    {
        return new self(\sprintf('Stock insuffisant pour « %s » : %d demandé(s), %d disponible(s).', $name, $requested, $available));
    }

    public static function transitionRefused(string $reason): self
    {
        return new self(\sprintf('La commande ne peut pas être validée : %s', $reason));
    }
}
