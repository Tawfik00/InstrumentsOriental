<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\RegistrationData;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Création d'un compte client (lève EmailAlreadyUsedException en cas d'inscription concurrente) : hachage du mot de passe, rôle ROLE_USER, persistance.
 */
final class UserRegistration
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function register(RegistrationData $data): User
    {
        $user = (new User())
            ->setFirstName((string) $data->firstName)
            ->setLastName((string) $data->lastName)
            ->setEmail(mb_strtolower(trim((string) $data->email)))
            ->setRoles(['ROLE_USER']);
        $user->setPassword($this->passwordHasher->hashPassword($user, (string) $data->plainPassword));

        $this->entityManager->persist($user);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $e) {
            throw new EmailAlreadyUsedException(previous: $e);
        }

        return $user;
    }
}
