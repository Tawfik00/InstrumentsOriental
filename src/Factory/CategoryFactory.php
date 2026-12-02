<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Category;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return Category::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'name' => self::faker()->unique()->words(2, true),
            'description' => self::faker()->sentence(),
            'position' => self::faker()->numberBetween(0, 20),
        ];
    }

    /**
     * Dérive le slug du nom lorsqu'il n'est pas fourni.
     */
    protected function initialize(): static
    {
        return $this->beforeInstantiate(static function (array $parameters): array {
            if (!isset($parameters['slug'])) {
                $parameters['slug'] = strtolower((new AsciiSlugger())->slug((string) $parameters['name'])->toString());
            }

            return $parameters;
        });
    }
}
