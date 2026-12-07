<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Refus métier d'une transition demandée depuis le back-office ; le message, en français, est destiné à l'administrateur.
 */
final class OrderAdminException extends \DomainException
{
    public static function notAllowed(string $transition): self
    {
        return new self(\sprintf('La transition « %s » n\'est pas autorisée depuis le back-office.', $transition));
    }

    public static function impossible(string $label, string $statusLabel): self
    {
        return new self(\sprintf('Action « %s » impossible : la commande est au statut « %s ».', $label, $statusLabel));
    }

    public static function retry(): self
    {
        return new self('L\'opération n\'a pas pu être finalisée, veuillez réessayer.');
    }
}
