<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Enum\OrderStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Commandes en lecture seule : le statut ne change que par les transitions du workflow
 * `order_process` (voir OrderTransitionController), jamais par un formulaire.
 *
 * @extends AbstractCrudController<Order>
 */
#[IsGranted('ROLE_ADMIN')]
final class OrderCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('commande')
            ->setEntityLabelInPlural('Commandes')
            ->setPageTitle(Crud::PAGE_INDEX, 'Commandes')
            ->setPageTitle(Crud::PAGE_DETAIL, static fn (Order $order): string => 'Commande '.$order->getReference())
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFilters(Filters $filters): Filters
    {
        $choices = [];
        foreach (OrderStatus::cases() as $status) {
            $choices[$status->label()] = $status->value;
        }

        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices($choices))
            ->add(DateTimeFilter::new('createdAt', 'Créée le'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->onlyOnDetail();

        yield TextField::new('reference', 'Référence')
            ->setSortable(false);

        yield TextField::new('user.email', 'Client')
            ->setSortable(false);

        $labels = [];
        $badges = [];
        foreach (OrderStatus::cases() as $status) {
            $labels[$status->label()] = $status;
            $badges[$status->value] = match ($status) {
                OrderStatus::Cart => 'secondary',
                OrderStatus::PendingPayment => 'warning',
                OrderStatus::Paid => 'success',
                OrderStatus::Shipped => 'primary',
                OrderStatus::Cancelled => 'dark',
                OrderStatus::Refunded => 'danger',
            };
        }
        yield ChoiceField::new('status', 'Statut')
            ->setChoices($labels)
            ->renderAsBadges($badges);

        // Montant stocké en centimes (int), jamais de float.
        yield MoneyField::new('totalInCents', 'Total')
            ->setCurrency('EUR')
            ->setStoredAsCents(true);

        yield DateTimeField::new('createdAt', 'Créée le');

        yield DateTimeField::new('updatedAt', 'Mise à jour le');

        yield Field::new('items', 'Lignes')
            ->setVirtual(true)
            ->setTemplatePath('admin/field/order_items.html.twig')
            ->onlyOnDetail();

        yield Field::new('transitions', 'Actions')
            ->setVirtual(true)
            ->setTemplatePath('admin/field/order_actions.html.twig')
            ->onlyOnDetail();
    }
}
