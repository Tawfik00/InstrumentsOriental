<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CatalogueQuery;
use App\Entity\Category;
use App\Entity\Product;
use App\Repository\ProductRepository;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class CatalogueController extends AbstractController
{
    private const int PER_PAGE = 9;

    public function __construct(private readonly ProductRepository $productRepository)
    {
    }

    #[Route('/catalogue', name: 'app_catalogue', methods: ['GET'])]
    public function index(#[MapQueryString] CatalogueQuery $query = new CatalogueQuery()): Response
    {
        return $this->renderList(null, $query);
    }

    /**
     * Un slug inconnu donne une 404 (résolution par #[MapEntity]).
     */
    #[Route('/catalogue/{slug}', name: 'app_catalogue_category', requirements: ['slug' => Requirement::ASCII_SLUG], methods: ['GET'])]
    public function category(
        #[MapEntity(mapping: ['slug' => 'slug'])] Category $category,
        #[MapQueryString] CatalogueQuery $query = new CatalogueQuery(),
    ): Response {
        return $this->renderList($category, $query);
    }

    #[Route('/produit/{id}', name: 'app_product_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function show(#[MapEntity(expr: 'repository.findOneActive(id)')] Product $product): Response
    {
        return $this->render('catalogue/show.html.twig', ['product' => $product]);
    }

    private function renderList(?Category $category, CatalogueQuery $query): Response
    {
        $paginator = $this->productRepository->findActivePaginated($category, $query->page, self::PER_PAGE);
        $pages = max(1, (int) ceil(\count($paginator) / self::PER_PAGE));

        if ($query->page > $pages) {
            throw $this->createNotFoundException();
        }

        return $this->render('catalogue/index.html.twig', [
            'category' => $category,
            'products' => $paginator,
            'page' => $query->page,
            'pages' => $pages,
        ]);
    }
}
