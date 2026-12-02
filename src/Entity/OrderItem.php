<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\OrderItemRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;

/**
 * Ligne de commande : archive immuable (snapshot du produit à l'achat).
 */
#[ORM\Entity(repositoryClass: OrderItemRepository::class, readOnly: true)]
#[ORM\Table(name: 'order_items')]
class OrderItem
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    /** Lien conservé pour la décrémentation du stock ; null si le produit est supprimé. */
    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Product $product;

    #[ORM\Column(type: Types::STRING, length: 150)]
    private string $productName;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $productImage;

    #[ORM\Column(type: Types::INTEGER)]
    private int $unitPriceInCents;

    #[ORM\Column(type: Types::INTEGER)]
    private int $quantity;

    /**
     * Appelé uniquement par Order::addItem().
     *
     * @throws \InvalidArgumentException si la quantité est inférieure à 1
     */
    public function __construct(Order $order, Product $product, int $quantity)
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité d\'une ligne doit être au moins 1.');
        }

        $this->id = new UuidV7();
        $this->order = $order;
        $this->product = $product;
        $this->productName = $product->getName();
        $this->productImage = $product->getImageFilename();
        $this->unitPriceInCents = $product->getPriceInCents();
        $this->quantity = $quantity;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getProductImage(): ?string
    {
        return $this->productImage;
    }

    public function getUnitPriceInCents(): int
    {
        return $this->unitPriceInCents;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getLineTotalInCents(): int
    {
        return $this->unitPriceInCents * $this->quantity;
    }
}
