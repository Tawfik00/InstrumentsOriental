<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventSubscriber;

use App\EventSubscriber\LoginTimingSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\CustomCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Contracts\Cache\CacheInterface;

final class LoginTimingSubscriberTest extends TestCase
{
    /**
     * Hasher espion : mémorise les mots de passe reçus par verify().
     *
     * @param list<string> $verifies
     */
    private function sujet(array &$verifies): LoginTimingSubscriber
    {
        $hasher = new class($verifies) implements PasswordHasherInterface {
            /** @param list<string> $verifies */
            public function __construct(private array &$verifies)
            {
            }

            public function hash(#[\SensitiveParameter] string $plainPassword): string
            {
                return 'hash-factice';
            }

            public function verify(string $hashedPassword, #[\SensitiveParameter] string $plainPassword): bool
            {
                $this->verifies[] = $plainPassword;

                return false;
            }

            public function needsRehash(string $hashedPassword): bool
            {
                return false;
            }
        };

        $factory = $this->createStub(PasswordHasherFactoryInterface::class);
        $factory->method('getPasswordHasher')->willReturn($hasher);

        $cache = $this->createStub(CacheInterface::class);
        $cache->method('get')->willReturn('hash-factice');

        return new LoginTimingSubscriber($factory, $cache);
    }

    private function evenement(AuthenticationException $exception, string $motDePasse): LoginFailureEvent
    {
        return new LoginFailureEvent(
            $exception,
            $this->createStub(AuthenticatorInterface::class),
            Request::create('/connexion', 'POST', ['_password' => $motDePasse]),
            null,
            'main',
            new Passport(
                new UserBadge('x', static fn () => null),
                new CustomCredentials(static fn () => true, 'x'),
            ),
        );
    }

    public function testLeMotDePasseSoumisEstTransmisSansTroncatureAuHasher(): void
    {
        $verifies = [];
        $long = str_repeat('a', 5000);

        $this->sujet($verifies)->onLoginFailure($this->evenement(new UserNotFoundException(), $long));

        self::assertSame([$long], $verifies, 'Pas de troncature : le hasher rejette lui-même les entrées trop longues.');
    }

    public function testAucuneVerificationFactiveSiLUtilisateurExiste(): void
    {
        $verifies = [];

        $this->sujet($verifies)->onLoginFailure($this->evenement(new BadCredentialsException(), 'secret'));

        self::assertSame([], $verifies);
    }
}
