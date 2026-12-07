<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Lecture et édition des rôles uniquement : pas de création, pas de suppression.
 * Le mot de passe n'est ni affiché ni éditable (champ absent du CRUD).
 * Garde-fou : un administrateur ne peut pas retirer son propre ROLE_ADMIN.
 * Les autres champs sont affichés en lecture seule dans le formulaire.
 *
 * @extends AbstractCrudController<User>
 */
#[IsGranted('ROLE_ADMIN')]
final class UserCrudController extends AbstractCrudController
{
    public function __construct(private readonly Security $security)
    {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('utilisateur')
            ->setEntityLabelInPlural('Utilisateurs')
            ->setPageTitle(Crud::PAGE_INDEX, 'Utilisateurs')
            ->setPageTitle(Crud::PAGE_EDIT, 'Modifier les rôles')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['email', 'firstName', 'lastName']);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'Identifiant')
            ->hideOnForm();

        yield EmailField::new('email', 'E-mail')
            ->setFormTypeOption('disabled', true);

        yield TextField::new('firstName', 'Prénom')
            ->setFormTypeOption('disabled', true);

        yield TextField::new('lastName', 'Nom')
            ->setFormTypeOption('disabled', true);

        yield ChoiceField::new('roles', 'Rôles')
            ->setChoices(['ROLE_USER' => 'ROLE_USER', 'ROLE_ADMIN' => 'ROLE_ADMIN'])
            ->allowMultipleChoices()
            ->renderAsBadges();

        yield DateTimeField::new('createdAt', 'Créé le')
            ->hideOnForm();
    }

    /**
     * @param User $entityInstance
     */
    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $current = $this->security->getUser();

        if ($current instanceof User
            && $current->getId()->equals($entityInstance->getId())
            && !\in_array('ROLE_ADMIN', $entityInstance->getRoles(), true)
        ) {
            // On rétablit le rôle : le reste de la modification est conservé.
            $entityInstance->setRoles([...$entityInstance->getRoles(), 'ROLE_ADMIN']);
            $this->addFlash('danger', 'Vous ne pouvez pas retirer votre propre rôle administrateur : il a été conservé.');
        }

        parent::updateEntity($entityManager, $entityInstance);
    }
}
