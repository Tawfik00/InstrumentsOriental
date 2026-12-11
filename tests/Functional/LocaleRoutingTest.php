<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Routage par préfixe de langue (ADR 0007) : redirection de la racine, lang / dir, hreflang, locales refusées.
 */
final class LocaleRoutingTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function negociations(): iterable
    {
        yield 'arabe' => ['ar', '/ar'];
        yield 'anglais' => ['en', '/en'];
        yield 'anglais avec qualité' => ['en-GB,en;q=0.9,fr;q=0.5', '/en'];
        yield 'langue non gérée : repli français' => ['de', '/fr'];
        yield 'français' => ['fr-FR,fr;q=0.9', '/fr'];
        yield 'préférence arabe avant français' => ['ar;q=0.9,fr;q=0.5', '/ar'];
    }

    #[DataProvider('negociations')]
    public function testLaRacineRedirigeSelonAcceptLanguage(string $acceptLanguage, string $cible): void
    {
        $client = static::createClient();
        $client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => $acceptLanguage]);

        self::assertResponseRedirects($cible, 302, \sprintf('Accept-Language « %s » doit mener à %s.', $acceptLanguage, $cible));
        self::assertStringContainsString('Accept-Language', (string) $client->getResponse()->headers->get('Vary'), 'La réponse doit varier selon Accept-Language.');
        self::assertTrue($client->getResponse()->headers->hasCacheControlDirective('private'), 'La redirection ne doit pas être mise en cache partagé.');
    }

    public function testLaRacineSansAcceptLanguageRedirigeVersLeFrancais(): void
    {
        $client = static::createClient();
        $client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => '']);

        self::assertResponseRedirects('/fr', 302);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function locales(): iterable
    {
        yield 'français' => ['fr', 'ltr'];
        yield 'anglais' => ['en', 'ltr'];
        yield 'arabe' => ['ar', 'rtl'];
    }

    #[DataProvider('locales')]
    public function testLeHtmlPorteLaLangueEtLeSensDEcriture(string $locale, string $sens): void
    {
        $client = static::createClient();
        $client->request('GET', '/'.$locale);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(\sprintf('html[lang="%s"][dir="%s"]', $locale, $sens), \sprintf('<html> doit porter lang="%s" et dir="%s".', $locale, $sens));
    }

    #[DataProvider('locales')]
    public function testLesLiensHreflangEtXDefaultSontPresents(string $locale, string $sens): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/'.$locale.'/catalogue');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(\sprintf('html[dir="%s"]', $sens));
        foreach (['fr', 'en', 'ar'] as $autre) {
            $lien = $crawler->filter(\sprintf('link[rel="alternate"][hreflang="%s"]', $autre));
            self::assertCount(1, $lien, \sprintf('Un hreflang « %s » est attendu.', $autre));
            self::assertSame('http://localhost/'.$autre.'/catalogue', $lien->attr('href'), 'Le hreflang doit être une URL absolue de la même page.');
        }
        $defaut = $crawler->filter('link[rel="alternate"][hreflang="x-default"]');
        self::assertCount(1, $defaut, 'Un hreflang x-default est attendu.');
        self::assertSame('http://localhost/', $defaut->attr('href'), 'x-default doit pointer vers la racine négociée.');
    }

    public function testLeSelecteurDeLangueMarqueLaLangueActive(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en/catalogue?page=1');

        self::assertSelectorExists('nav[aria-label] a[hreflang="en"][aria-current="true"]');
        self::assertSelectorNotExists('nav[aria-label] a[hreflang="fr"][aria-current]');
        self::assertCount(1, $crawler->filter('a[lang="ar"][hreflang="ar"]'), 'Le lien vers l\'arabe doit exister.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function urlsRefusees(): iterable
    {
        yield 'locale inconnue' => ['/de/catalogue'];
        yield 'catalogue sans préfixe' => ['/catalogue'];
        yield 'panier sans préfixe' => ['/panier'];
        yield 'connexion sans préfixe' => ['/connexion'];
    }

    #[DataProvider('urlsRefusees')]
    public function testLesUrlsSansLocaleValideRepondent404(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseStatusCodeSame(404, \sprintf('%s ne doit pas exister.', $url));
    }

    public function testUnePageIntrouvableEstRendueDansLaLangueDeLURL(): void
    {
        // Hors débogage : les gabarits d'erreur du projet remplacent la page de diagnostic de Symfony.
        $client = static::createClient(['debug' => false]);
        $client->request('GET', '/ar/produit/019b0000-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorExists('html[lang="ar"][dir="rtl"]', 'La page d\'erreur doit suivre la locale de la route.');
    }
}
