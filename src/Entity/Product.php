<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ProductRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV7;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Mapping\Attribute as Vich;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
#[ORM\Table(name: 'products')]
#[ORM\Index(name: 'idx_products_active', columns: ['is_active'])]
#[Vich\Uploadable]
class Product
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Category::class, inversedBy: 'products')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    // Null tant que le formulaire n'est pas soumis (la colonne, elle, est obligatoire).
    // @phpstan-ignore doctrine.associationType
    private ?Category $category = null;

    #[ORM\Column(type: Types::STRING, length: 150)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 150)]
    private string $name = '';

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    private string $description = '';

    /** Prix unitaire en centimes (jamais de float). */
    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\Positive]
    private int $priceInCents = 0;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    #[Assert\PositiveOrZero]
    private int $stock = 0;

    /** Nom du fichier image généré par Vich (jamais de binaire en base). */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $imageFilename = null;

    #[Vich\UploadableField(mapping: 'products', fileNameProperty: 'imageFilename')]
    #[Assert\Image(
        maxSize: '2M',
        mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
        maxWidth: 4000,
        maxHeight: 4000,
        detectCorrupted: true,
        maxWidthMessage: 'L\'image est trop large ({{ width }} px) : {{ max_width }} px au maximum.',
        maxHeightMessage: 'L\'image est trop haute ({{ height }} px) : {{ max_height }} px au maximum.',
        corruptedMessage: 'Le fichier image est corrompu ou illisible.',
    )]
    private ?File $imageFile = null;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $isActive = true;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->id = new UuidV7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(Category $category): static
    {
        $this->category = $category;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getPriceInCents(): int
    {
        return $this->priceInCents;
    }

    public function setPriceInCents(int $priceInCents): static
    {
        $this->priceInCents = $priceInCents;

        return $this;
    }

    public function getStock(): int
    {
        return $this->stock;
    }

    /**
     * Réservé au back-office ; le parcours d'achat utilise decreaseStock().
     */
    public function setStock(int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    /**
     * Décrémente le stock après paiement.
     *
     * @throws \InvalidArgumentException si la quantité n'est pas strictement positive
     * @throws \DomainException          si le stock est insuffisant
     */
    public function decreaseStock(int $quantity): void
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à retirer doit être strictement positive.');
        }

        if ($quantity > $this->stock) {
            throw new \DomainException(\sprintf('Stock insuffisant pour « %s » : %d demandé(s), %d disponible(s).', $this->name, $quantity, $this->stock));
        }

        $this->stock -= $quantity;
    }

    public function getImageFilename(): ?string
    {
        return $this->imageFilename;
    }

    public function setImageFilename(?string $imageFilename): static
    {
        $this->imageFilename = $imageFilename;

        return $this;
    }

    public function getImageFile(): ?File
    {
        return $this->imageFile;
    }

    /**
     * Met à jour `updatedAt` quand un fichier est fourni : sans changement de
     * propriété mappée, Doctrine ne déclencherait pas l'événement d'upload Vich.
     */
    public function setImageFile(?File $imageFile = null): void
    {
        $this->imageFile = $imageFile;

        if (null !== $imageFile) {
            $this->updatedAt = new \DateTimeImmutable();
        }
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
