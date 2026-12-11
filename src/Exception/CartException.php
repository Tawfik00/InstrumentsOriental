<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * Erreur métier du panier ; destinée à l'utilisateur, traduite au rendu (ADR 0007).
 *
 * getMessage() renvoie la clé de traduction (journaux) ; getTranslatable() le message à afficher.
 */
final class CartException extends \DomainException
{
    public function __construct(private readonly TranslatableMessage $translatable)
    {
        parent::__construct($translatable->getMessage());
    }

    public static function invalidQuantity(): self
    {
        return new self(new TranslatableMessage('cart.error.quantity_min'));
    }

    public static function outOfStock(string $name): self
    {
        return new self(new TranslatableMessage('cart.error.out_of_stock', ['name' => $name]));
    }

    public static function unavailable(): self
    {
        return new self(new TranslatableMessage('cart.error.unavailable'));
    }

    public static function tooManyLines(int $max): self
    {
        return new self(new TranslatableMessage('cart.error.max_lines', ['max' => $max]));
    }

    public static function notFound(): self
    {
        return new self(new TranslatableMessage('cart.error.not_found'));
    }

    public function getTranslatable(): TranslatableMessage
    {
        return $this->translatable;
    }
}
