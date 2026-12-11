<?php

declare(strict_types=1);

namespace App\Exception;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Refus métier d'un paiement ; destiné à l'acheteur, traduit au rendu (ADR 0007).
 *
 * getMessage() renvoie la clé de traduction (journaux) ; getTranslatable() le message à afficher.
 */
final class PaymentException extends \DomainException
{
    public function __construct(private readonly TranslatableMessage $translatable)
    {
        parent::__construct($translatable->getMessage());
    }

    public static function notPayable(): self
    {
        return new self(new TranslatableMessage('payment.error.not_payable'));
    }

    public static function cancelled(): self
    {
        return new self(new TranslatableMessage('payment.error.cancelled'));
    }

    /**
     * @param TranslatableInterface|null $reason motif du blocage (message du workflow), traduit récursivement
     */
    public static function refused(?TranslatableInterface $reason): self
    {
        return new self(new TranslatableMessage('payment.error.refused', [
            'reason' => $reason ?? new TranslatableMessage('workflow.blocker.default'),
        ]));
    }

    public static function stockChanged(): self
    {
        return new self(new TranslatableMessage('payment.error.stock_changed'));
    }

    public static function retry(): self
    {
        return new self(new TranslatableMessage('payment.error.retry'));
    }

    public function getTranslatable(): TranslatableMessage
    {
        return $this->translatable;
    }
}
