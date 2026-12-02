<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Fabrique d'utilisateurs. Le mot de passe est toujours haché via le
 * password hasher de Symfony ; seul le haché est stocké.
 *
 * @extends PersistentObjectFactory<User>
 */
final class UserFactory extends PersistentObjectFactory
{
    /** Mot de passe de démo commun à tous les comptes (environnement de dev uniquement). */
    public const DEFAULT_PASSWORD = 'password';

    public function __construct(private readonly UserPasswordHasherInterface $passwordHasher)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return User::class;
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array|callable
    {
        return [
            'email' => self::faker()->unique()->safeEmail(),
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
            'roles' => [],
            'password' => $this->hash(self::DEFAULT_PASSWORD),
        ];
    }

    /**
     * Compte administrateur (ROLE_ADMIN).
     */
    public function admin(): static
    {
        return $this->with(['roles' => ['ROLE_ADMIN']]);
    }

    /**
     * Fixe le mot de passe en clair, haché immédiatement.
     */
    public function withPlainPassword(string $plainPassword): static
    {
        return $this->with(['password' => $this->hash($plainPassword)]);
    }

    private function hash(string $plainPassword): string
    {
        return $this->passwordHasher->hashPassword(new User(), $plainPassword);
    }
}
