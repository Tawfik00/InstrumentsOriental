<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\LocaleExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Aides de gabarit multilingues : sens d'écriture, locale ICU, URL du sélecteur de langue.
 */
final class LocaleExtensionTest extends TestCase
{
    private function generateur(): UrlGeneratorInterface
    {
        $routes = new RouteCollection();
        $routes->add('app_home', new Route('/{_locale}', [], ['_locale' => 'fr|en|ar']));
        $routes->add('app_catalogue', new Route('/{_locale}/catalogue/{slug}', ['slug' => null], ['_locale' => 'fr|en|ar']));
        $routes->add('app_produit', new Route('/{_locale}/produit/{id}', [], ['_locale' => 'fr|en|ar']));

        return new UrlGenerator($routes, new RequestContext('', 'GET', 'localhost'));
    }

    /**
     * @param array<string, mixed>|null $parametresDeRoute
     * @param array<string, mixed>      $query
     */
    private function extension(?string $route, ?array $parametresDeRoute, string $methode = 'GET', array $query = []): LocaleExtension
    {
        $pile = new RequestStack();
        if (null !== $route) {
            $requete = Request::create('/', $methode, 'GET' === $methode ? $query : []);
            $requete->attributes->set('_route', $route);
            $requete->attributes->set('_route_params', $parametresDeRoute);
            $pile->push($requete);
        }

        return new LocaleExtension($pile, $this->generateur(), ['fr', 'en', 'ar']);
    }

    public function testLeSensDEcritureEstDroiteAGauchePourLArabeSeulement(): void
    {
        $extension = $this->extension(null, null);

        self::assertSame('ltr', $extension->direction('fr'));
        self::assertSame('ltr', $extension->direction('en'));
        self::assertSame('rtl', $extension->direction('ar'));
    }

    public function testLaLocaleIcuForceLesChiffresLatins(): void
    {
        $extension = $this->extension(null, null);

        self::assertSame('fr@numbers=latn', $extension->icuLocale('fr'));
        self::assertSame('ar@numbers=latn', $extension->icuLocale('ar'));
    }

    public function testLesUrlsDuSelecteurConserventLaRouteLesParametresEtLaQuery(): void
    {
        $extension = $this->extension('app_catalogue', ['_locale' => 'fr', 'slug' => 'cordes'], 'GET', ['page' => '2']);

        self::assertSame([
            'fr' => '/fr/catalogue/cordes?page=2',
            'en' => '/en/catalogue/cordes?page=2',
            'ar' => '/ar/catalogue/cordes?page=2',
        ], $extension->switchUrls(), 'Route, slug et numéro de page doivent être conservés.');
    }

    public function testLesUrlsAbsoluesSontDemandeesPourHreflang(): void
    {
        $extension = $this->extension('app_produit', ['_locale' => 'en', 'id' => 'abc']);

        $urls = $extension->switchUrls(true);

        self::assertSame('http://localhost/ar/produit/abc', $urls['ar']);
        self::assertSame('http://localhost/fr/produit/abc', $urls['fr']);
    }

    public function testSansRequeteLeSelecteurRepliSurLAccueilDeChaqueLangue(): void
    {
        $extension = $this->extension(null, null);

        self::assertSame(['fr' => '/fr', 'en' => '/en', 'ar' => '/ar'], $extension->switchUrls());
    }

    public function testUneRouteNonLocaliseeRepliSurLAccueil(): void
    {
        $extension = $this->extension('admin_dashboard', []);

        self::assertSame(['fr' => '/fr', 'en' => '/en', 'ar' => '/ar'], $extension->switchUrls(), 'Une route sans _locale ne peut pas être traduite.');
    }

    public function testUneRouteEnPostRepliSurLAccueil(): void
    {
        $extension = $this->extension('app_produit', ['_locale' => 'fr', 'id' => 'abc'], 'POST');

        self::assertSame(['fr' => '/fr', 'en' => '/en', 'ar' => '/ar'], $extension->switchUrls(), 'Un POST ne doit pas être rejoué par un lien.');
    }

    public function testDesParametresIncompatiblesRepliSurLAccueil(): void
    {
        // Le paramètre obligatoire « id » est absent : la génération échoue, le repli s'applique.
        $extension = $this->extension('app_produit', ['_locale' => 'fr']);

        self::assertSame(['fr' => '/fr', 'en' => '/en', 'ar' => '/ar'], $extension->switchUrls());
    }

    public function testLaQueryEstFiltreeParListeBlanche(): void
    {
        $extension = $this->extension('app_catalogue', ['_locale' => 'fr', 'slug' => 'cordes'], 'GET', [
            'page' => '2',
            '_csrf_token' => 'SECRET',
            '_fragment' => 'x',
            'inconnue' => 'v',
            'tableau' => ['a'],
        ]);

        $urls = $extension->switchUrls(true);

        self::assertSame('http://localhost/en/catalogue/cordes?page=2', $urls['en']);
        self::assertStringNotContainsString('SECRET', implode('', $urls));
        self::assertStringNotContainsString('#', implode('', $urls));
    }

    public function testUnePageEnTableauEstEcartee(): void
    {
        $extension = $this->extension('app_catalogue', ['_locale' => 'fr', 'slug' => 'cordes'], 'GET', ['page' => ['1']]);

        self::assertSame('/en/catalogue/cordes', $extension->switchUrls()['en']);
    }
}
