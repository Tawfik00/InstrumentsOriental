<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Product;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NumericFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * Catalogue : les produits ne sont pas supprimés mais désactivés (isActive).
 *
 * @extends AbstractCrudController<Product>
 */
#[IsGranted('ROLE_ADMIN')]
final class ProductCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('produit')
            ->setEntityLabelInPlural('Produits')
            ->setPageTitle(Crud::PAGE_INDEX, 'Produits')
            ->setPageTitle(Crud::PAGE_NEW, 'Nouveau produit')
            ->setPageTitle(Crud::PAGE_EDIT, 'Modifier le produit')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name', 'description']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::DELETE);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('category', 'Catégorie'))
            ->add(BooleanFilter::new('isActive', 'Actif'))
            ->add(NumericFilter::new('stock', 'Stock'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->hideOnForm();

        yield TextField::new('name', 'Nom');

        yield AssociationField::new('category', 'Catégorie');

        yield TextareaField::new('description', 'Description')
            ->hideOnIndex();

        // Montant stocké en centimes (int) ; saisi et affiché en euros.
        // input=integer : le formulaire renvoie un int (et non un float) au setter.
        yield MoneyField::new('priceInCents', 'Prix')
            ->setCurrency('EUR')
            ->setStoredAsCents(true)
            ->setFormTypeOption('input', 'integer');

        yield IntegerField::new('stock', 'Stock');

        yield BooleanField::new('isActive', 'Actif');

        // Lecture seule : aperçu dans la liste et le détail, à partir du nom de fichier en base.
        yield ImageField::new('imageFilename', 'Image')
            ->setBasePath('/uploads/products')
            ->hideOnForm();

        // Saisie : upload Vich (type MIME et taille contrôlés par Assert\Image sur l'entité).
        yield Field::new('imageFile', 'Image')
            ->setFormType(VichImageType::class)
            ->onlyOnForms();

        yield DateTimeField::new('updatedAt', 'Mis à jour le')
            ->hideOnForm();
    }
}
