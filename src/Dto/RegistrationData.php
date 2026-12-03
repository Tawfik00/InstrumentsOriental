<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire d'inscription.
 *
 * Classe mutable (et non `readonly`) : le composant Form hydrate ses propriétés
 * via le PropertyAccessor. Elle sert de tampon : l'entité User n'est créée qu'après validation,
 * ce qui garde le mot de passe en clair hors de l'entité.
 */
#[UniqueEntity(
    fields: ['email'],
    entityClass: User::class,
    message: 'Impossible de créer un compte avec cette adresse e-mail.',
    errorPath: 'email',
)]
final class RegistrationData
{
    /** Lettres Unicode, marques combinantes, espaces, tiret, apostrophes droite et typographique, point. */
    private const NAME_PATTERN = '/^[\p{L}\p{M} .\'’-]+$/uD';
    private const NAME_MESSAGE = 'Ce champ ne peut contenir que des lettres, espaces, tirets, apostrophes et points.';

    #[Assert\NotBlank(message: 'Veuillez saisir votre prénom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le prénom ne peut pas dépasser {{ limit }} caractères.')]
    #[Assert\Regex(pattern: self::NAME_PATTERN, message: self::NAME_MESSAGE)]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'Veuillez saisir votre nom.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    #[Assert\Regex(pattern: self::NAME_PATTERN, message: self::NAME_MESSAGE)]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'Veuillez saisir votre adresse e-mail.')]
    #[Assert\Email(message: 'Cette adresse e-mail n\'est pas valide.')]
    #[Assert\Length(max: 180, maxMessage: 'L\'adresse e-mail ne peut pas dépasser {{ limit }} caractères.')]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'Veuillez saisir un mot de passe.')]
    #[Assert\Length(min: 12, max: 4096, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.')]
    #[Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_WEAK, message: 'Ce mot de passe est trop prévisible : mélangez majuscules, minuscules, chiffres et symboles, ou allongez-le.')]
    public ?string $plainPassword = null;
}
