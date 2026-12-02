<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Component\PasswordHasher\Hasher\PasswordHasherFactoryInterface;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;

/**
 * Atténue l'oracle temporel de la connexion : quand l'utilisateur est introuvable,
 * aucun hachage n'est calculé et la réponse est bien plus rapide qu'avec un e-mail existant.
 * On effectue donc une vérification factice au même coût.
 */
final class LoginTimingSubscriber
{
    public function __construct(
        private readonly PasswordHasherFactoryInterface $hasherFactory,
        private readonly CacheInterface $cache,
    ) {
    }

    #[AsEventListener(event: LoginFailureEvent::class)]
    public function onLoginFailure(LoginFailureEvent $event): void
    {
        if (!$this->isUserNotFound($event->getException())) {
            return;
        }

        $hasher = $this->hasherFactory->getPasswordHasher(User::class);
        // Haché une seule fois (PHP-FPM ne partage pas la mémoire entre requêtes) puis mis en cache.
        $dummyHash = $this->cache->get(
            'login_dummy_hash',
            static fn (): string => $hasher->hash('mot-de-passe-factice-non-utilise'),
        );

        $submitted = (string) $event->getRequest()->request->get('_password', '');
        // Même plafond de longueur que le hasher : évite de hacher une entrée démesurée.
        $hasher->verify($dummyHash, mb_substr($submitted, 0, 4096));
    }

    private function isUserNotFound(?\Throwable $exception): bool
    {
        for (; $exception !== null; $exception = $exception->getPrevious()) {
            if ($exception instanceof UserNotFoundException) {
                return true;
            }
        }

        return false;
    }
}
