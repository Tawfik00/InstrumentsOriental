<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Aides de gabarit pour le multilinguisme : sens d'écriture, liens de changement de langue, locale ICU (ADR 0007).
 */
final class LocaleExtension
{
    /** Locales écrites de droite à gauche. */
    private const array RTL_LOCALES = ['ar'];

    /** Paramètres de query conservés dans les liens de langue (liste blanche). */
    private const array QUERY_PARAMS_KEPT = ['page'];

    /**
     * @param list<string> $locales
     */
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%app.locales%')]
        private readonly array $locales,
    ) {
    }

    /**
     * @return 'ltr'|'rtl'
     */
    #[AsTwigFunction('locale_direction')]
    public function direction(string $locale): string
    {
        return \in_array($locale, self::RTL_LOCALES, true) ? 'rtl' : 'ltr';
    }

    /**
     * Locale ICU pour les montants et les dates : chiffres latins pour toutes les langues
     * (cohérents avec les références, les quantités saisies et les e-mails texte).
     */
    #[AsTwigFunction('icu_locale')]
    public function icuLocale(string $locale): string
    {
        return $locale.'@numbers=latn';
    }

    /**
     * URL de la page courante dans chaque langue (route, paramètres et query string conservés).
     * Hors route GET localisée (erreur, formulaire en POST, route non préfixée), renvoie l'accueil de chaque langue.
     *
     * @return array<string, string> locale => URL
     */
    #[AsTwigFunction('locale_switch_urls')]
    public function switchUrls(bool $absolute = false): array
    {
        $referenceType = $absolute ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH;
        $request = $this->requestStack->getMainRequest();
        $route = $request?->attributes->get('_route');
        $routeParams = $request?->attributes->get('_route_params');

        $samePage = $request?->isMethod('GET')
            && \is_string($route)
            && \is_array($routeParams)
            && \array_key_exists('_locale', $routeParams);

        $urls = [];
        foreach ($this->locales as $locale) {
            if ($samePage) {
                try {
                    $urls[$locale] = $this->urlGenerator->generate(
                        $route,
                        [...$this->safeQuery($request), ...$routeParams, '_locale' => $locale],
                        $referenceType,
                    );

                    continue;
                } catch (RoutingException) {
                    // Paramètres incompatibles avec la route : repli sur l'accueil.
                }
            }

            $urls[$locale] = $this->urlGenerator->generate('app_home', ['_locale' => $locale], $referenceType);
        }

        return $urls;
    }

    /**
     * Query conservée : liste blanche, valeurs scalaires uniquement, jamais de clé préfixée par « _ ».
     *
     * @return array<string, string|int|float|bool>
     */
    private function safeQuery(Request $request): array
    {
        $kept = [];
        foreach ($request->query->all() as $key => $value) {
            $key = (string) $key;
            if (str_starts_with($key, '_') || !\in_array($key, self::QUERY_PARAMS_KEPT, true) || !\is_scalar($value)) {
                continue;
            }
            $kept[$key] = $value;
        }

        return $kept;
    }
}
