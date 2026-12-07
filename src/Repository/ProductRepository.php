<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Category;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Product>
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Produits actifs (optionnellement d'une catégorie), triés par catégorie puis par nom.
     *
     * @return Paginator<Product>
     */
    public function findActivePaginated(?Category $category, int $page, int $perPage): Paginator
    {
        $qb = $this->createQueryBuilder('p')
            ->addSelect('c')
            ->innerJoin('p.category', 'c')
            ->andWhere('p.isActive = true')
            ->orderBy('c.position', 'ASC')
            ->addOrderBy('c.name', 'ASC')
            ->addOrderBy('p.name', 'ASC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if (null !== $category) {
            $qb->andWhere('p.category = :category')->setParameter('category', $category->getId(), UuidType::NAME);
        }

        return new Paginator($qb);
    }

    /**
     * Derniers produits actifs ajoutés (page d'accueil).
     *
     * @return list<Product>
     */
    public function findLatestActive(int $limit): array
    {
        return $this->createQueryBuilder('p')
            ->addSelect('c')
            ->innerJoin('p.category', 'c')
            ->andWhere('p.isActive = true')
            ->orderBy('p.createdAt', 'DESC')
            ->addOrderBy('p.name', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Produit actif par identifiant, null s'il est inactif ou inconnu (=> 404).
     */
    public function findOneActive(string $id): ?Product
    {
        if (!Uuid::isValid($id)) {
            return null;
        }

        return $this->createQueryBuilder('p')
            ->addSelect('c')
            ->innerJoin('p.category', 'c')
            ->andWhere('p.id = :id')
            ->andWhere('p.isActive = true')
            ->setParameter('id', Uuid::fromString($id), UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Produits actifs parmi une liste d'identifiants, en une seule requête.
     *
     * @param list<Uuid> $ids
     *
     * @return array<string, Product> indexés par UUID RFC 4122
     */
    public function findActiveByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<Product> $products */
        $products = $this->createQueryBuilder('p')
            ->addSelect('c')
            ->innerJoin('p.category', 'c')
            ->andWhere('p.isActive = true')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $id): string => $id->toBinary(), $ids), ArrayParameterType::BINARY)
            ->getQuery()
            ->getResult();

        $indexed = [];
        foreach ($products as $product) {
            $indexed[$product->getId()->toRfc4122()] = $product;
        }

        return $indexed;
    }

    /**
     * Produits (actifs ou non) relus en base pour la validation de commande, sans verrou.
     *
     * @param list<Uuid> $ids
     *
     * @return array<string, Product> indexés par UUID RFC 4122
     */
    public function findByIdsForCheckout(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<Product> $products */
        $products = $this->createQueryBuilder('p')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $id): string => $id->toBinary(), $ids), ArrayParameterType::BINARY)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        $indexed = [];
        foreach ($products as $product) {
            $indexed[$product->getId()->toRfc4122()] = $product;
        }

        return $indexed;
    }

    /**
     * Verrouille en écriture (SELECT ... FOR UPDATE) et relit les produits d'une commande à payer.
     * Ordre stable (clé primaire) pour éviter les interblocages entre paiements concurrents.
     * À appeler dans une transaction.
     *
     * @param list<Uuid> $ids
     *
     * @return array<string, Product> indexés par UUID RFC 4122
     */
    public function findByIdsForPayment(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        /** @var list<Product> $products */
        $products = $this->createQueryBuilder('p')
            ->andWhere('p.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $id): string => $id->toBinary(), $ids), ArrayParameterType::BINARY)
            ->orderBy('p.id', 'ASC')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        $indexed = [];
        foreach ($products as $product) {
            $indexed[$product->getId()->toRfc4122()] = $product;
        }

        return $indexed;
    }
}
