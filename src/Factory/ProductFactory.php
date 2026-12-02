<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Product;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Les montants sont en centimes (int), jamais en float.
 *
 * Si `imageFilename` correspond à un fichier de `fixtures/images/`, celui-ci
 * est copié dans `public/uploads/products/` (ignoré par Git) à la création.
 *
 * @extends PersistentObjectFactory<Product>
 */
final class ProductFactory extends PersistentObjectFactory
{
    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    public static function class(): string
    {
        return Product::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'category' => CategoryFactory::new(),
            'name' => self::faker()->unique()->words(3, true),
            'description' => self::faker()->paragraph(),
            'priceInCents' => self::faker()->numberBetween(50, 2000) * 100,
            'stock' => self::faker()->numberBetween(1, 20),
            'isActive' => true,
            'imageFilename' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->with(['isActive' => false]);
    }

    public function outOfStock(): static
    {
        return $this->with(['stock' => 0]);
    }

    protected function initialize(): static
    {
        return $this->afterInstantiate(function (Product $product): void {
            $filename = $product->getImageFilename();
            if (null === $filename) {
                return;
            }

            $source = $this->projectDir.'/fixtures/images/'.$filename;
            if (is_file($source)) {
                (new Filesystem())->copy($source, $this->projectDir.'/public/uploads/products/'.$filename, true);
            }
        });
    }
}
