<?php

declare(strict_types=1);

namespace App\Controller\Unlocalized;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Racine « / » : redirige vers l'accueil dans la langue préférée du navigateur (français à défaut).
 *
 * Seule URL négociée : partout ailleurs, la langue est celle du préfixe d'URL (ADR 0007).
 */
final class LocaleRedirectController extends AbstractController
{
    /**
     * @param list<string> $locales
     */
    public function __construct(
        #[Autowire('%app.locales%')]
        private readonly array $locales,
        #[Autowire('%kernel.default_locale%')]
        private readonly string $defaultLocale,
    ) {
    }

    #[Route('/', name: 'app_root', methods: ['GET'])]
    public function __invoke(Request $request): RedirectResponse
    {
        $locale = $request->getPreferredLanguage($this->locales) ?? $this->defaultLocale;

        $response = $this->redirectToRoute('app_home', ['_locale' => $locale]);
        // La réponse dépend de l'en-tête : un cache partagé ne doit pas la resservir à tous.
        $response->headers->set('Vary', 'Accept-Language');
        $response->headers->set('Cache-Control', 'private');

        return $response;
    }
}
