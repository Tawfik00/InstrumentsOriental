<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire d'inscription.
 *
 * Les messages de contraintes sont des clés du domaine `validators` (ADR 0007).
 *
 * Classe mutable (et non `readonly`) : le composant Form hydrate ses propriétés
 * via le PropertyAccessor. Elle sert de tampon : l'entité User n'est créée qu'après validation,
 * ce qui garde le mot de passe en clair hors de l'entité.
 */
#[UniqueEntity(
    fields: ['email'],
    entityClass: User::class,
    message: 'register.error.email_unavailable',
    errorPath: 'email',
)]
final class RegistrationData
{
    /** Lettres Unicode, marques combinantes, espaces, tiret, apostrophes droite et typographique, point. */
    private const NAME_PATTERN = '/^[\p{L}\p{M} .\'’-]+$/uD';
    private const NAME_MESSAGE = 'register.name.pattern';

    #[Assert\NotBlank(message: 'register.first_name.blank')]
    #[Assert\Length(max: 100, maxMessage: 'register.first_name.too_long')]
    #[Assert\Regex(pattern: self::NAME_PATTERN, message: self::NAME_MESSAGE)]
    public ?string $firstName = null;

    #[Assert\NotBlank(message: 'register.last_name.blank')]
    #[Assert\Length(max: 100, maxMessage: 'register.last_name.too_long')]
    #[Assert\Regex(pattern: self::NAME_PATTERN, message: self::NAME_MESSAGE)]
    public ?string $lastName = null;

    #[Assert\NotBlank(message: 'register.email.blank')]
    #[Assert\Email(message: 'register.email.invalid')]
    #[Assert\Length(max: 180, maxMessage: 'register.email.too_long')]
    public ?string $email = null;

    #[Assert\NotBlank(message: 'register.password.blank')]
    #[Assert\Length(min: 12, max: 4096, minMessage: 'register.password.too_short')]
    #[Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_WEAK, message: 'register.password.weak')]
    public ?string $plainPassword = null;
}
