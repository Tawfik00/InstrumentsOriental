<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de la query string du catalogue (?page=2).
 */
final readonly class CatalogueQuery
{
    public function __construct(
        #[Assert\Positive]
        public int $page = 1,
    ) {
    }
}
