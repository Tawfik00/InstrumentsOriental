<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use Twig\Attribute\AsTwigFunction;

/**
 * Expose les catégories au layout (navigation) sans passer par chaque contrôleur.
 */
final class CatalogueExtension
{
    public function __construct(private readonly CategoryRepository $categoryRepository)
    {
    }

    /**
     * @return list<Category>
     */
    #[AsTwigFunction('nav_categories')]
    public function navCategories(): array
    {
        return $this->categoryRepository->findOrdered();
    }
}
