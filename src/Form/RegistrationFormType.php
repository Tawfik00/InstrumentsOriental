<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\RegistrationData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulaire d'inscription : aucun champ de rôle, CSRF actif par défaut.
 *
 * Libellés et aide : clés du domaine `messages` ; messages d'erreur : clés du domaine `validators` (ADR 0007).
 *
 * @extends AbstractType<RegistrationData>
 */
final class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'register.form.first_name.label',
                'attr' => ['autocomplete' => 'given-name', 'maxlength' => 100],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'register.form.last_name.label',
                'attr' => ['autocomplete' => 'family-name', 'maxlength' => 100],
            ])
            ->add('email', EmailType::class, [
                'label' => 'register.form.email.label',
                'attr' => ['autocomplete' => 'email', 'dir' => 'ltr'],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'first_options' => [
                    'label' => 'register.form.password.label',
                    'help' => 'register.form.password.help',
                    'attr' => ['autocomplete' => 'new-password', 'dir' => 'ltr'],
                ],
                'second_options' => [
                    'label' => 'register.form.password_confirm.label',
                    'attr' => ['autocomplete' => 'new-password', 'dir' => 'ltr'],
                ],
                'invalid_message' => 'register.form.password.mismatch',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RegistrationData::class,
            'csrf_protection' => true,
        ]);
    }
}
