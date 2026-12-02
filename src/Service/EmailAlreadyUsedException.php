<?php

declare(strict_types=1);

namespace App\Service;

/**
 * L'adresse e-mail est déjà utilisée (contrainte d'unicité violée au flush, inscriptions concurrentes).
 */
final class EmailAlreadyUsedException extends \RuntimeException
{
}
