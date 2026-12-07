<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Refus métier d'un paiement ; le message, en français, est destiné à l'acheteur.
 */
final class PaymentException extends \DomainException
{
    public static function notPayable(): self
    {
        return new self('Cette commande n\'est pas en attente de paiement.');
    }

    public static function cancelled(): self
    {
        return new self('Cette commande a été annulée : elle ne peut plus être payée.');
    }

    public static function refused(string $reason): self
    {
        return new self(\sprintf('Paiement impossible : %s Vous pouvez annuler la commande depuis la page de paiement.', $reason));
    }

    public static function stockChanged(): self
    {
        return new self('Paiement impossible : le stock d\'un article a changé. Vous pouvez annuler la commande depuis la page de paiement.');
    }

    public static function retry(): self
    {
        return new self('Le paiement n\'a pas pu être finalisé, veuillez réessayer.');
    }
}
