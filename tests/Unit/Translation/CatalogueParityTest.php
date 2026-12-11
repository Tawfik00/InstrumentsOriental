<?php

declare(strict_types=1);

namespace App\Tests\Unit\Translation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Cohérence des catalogues de traduction (ADR 0007) : mêmes clés en fr, en et ar, aucune clé laissée à traduire,
 * messages ICU syntaxiquement valides.
 */
final class CatalogueParityTest extends TestCase
{
    private const array LOCALES = ['fr', 'en', 'ar'];

    /** @var array<string, bool> domaine => format ICU */
    private const array DOMAINES = [
        'messages' => true,
        'validators' => false,
        'emails' => true,
    ];

    private static function fichier(string $domaine, string $locale): string
    {
        $suffixe = self::DOMAINES[$domaine] ? '+intl-icu' : '';

        return \dirname(__DIR__, 3).'/translations/'.$domaine.$suffixe.'.'.$locale.'.yaml';
    }

    /**
     * @return array<string, string> clé pointée => valeur
     */
    private static function charger(string $domaine, string $locale): array
    {
        $fichier = self::fichier($domaine, $locale);
        self::assertFileExists($fichier, \sprintf('Le catalogue %s (%s) doit exister.', $domaine, $locale));

        $plat = [];
        self::aplatir(Yaml::parseFile($fichier), '', $plat);

        return $plat;
    }

    /**
     * @param array<array-key, mixed> $noeud
     * @param array<string, string>   $plat
     */
    private static function aplatir(array $noeud, string $prefixe, array &$plat): void
    {
        foreach ($noeud as $cle => $valeur) {
            $chemin = '' === $prefixe ? (string) $cle : $prefixe.'.'.$cle;
            if (\is_array($valeur)) {
                self::aplatir($valeur, $chemin, $plat);
            } else {
                $plat[$chemin] = (string) $valeur;
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function domaines(): iterable
    {
        foreach (array_keys(self::DOMAINES) as $domaine) {
            yield $domaine => [$domaine];
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function domainesEtLocales(): iterable
    {
        foreach (array_keys(self::DOMAINES) as $domaine) {
            foreach (self::LOCALES as $locale) {
                yield $domaine.' '.$locale => [$domaine, $locale];
            }
        }
    }

    #[DataProvider('domaines')]
    public function testLesTroisLanguesOntExactementLesMemesCles(string $domaine): void
    {
        $reference = array_keys(self::charger($domaine, 'fr'));
        sort($reference);
        self::assertNotEmpty($reference, 'Le catalogue français ne doit pas être vide.');

        foreach (['en', 'ar'] as $locale) {
            $cles = array_keys(self::charger($domaine, $locale));
            sort($cles);

            self::assertSame([], array_values(array_diff($reference, $cles)), \sprintf('Clés manquantes en %s (domaine %s).', $locale, $domaine));
            self::assertSame([], array_values(array_diff($cles, $reference)), \sprintf('Clés en trop en %s (domaine %s) par rapport au français.', $locale, $domaine));
        }
    }

    #[DataProvider('domainesEtLocales')]
    public function testAucuneValeurNEstMarqueeANeTraduire(string $domaine, string $locale): void
    {
        foreach (self::charger($domaine, $locale) as $cle => $valeur) {
            self::assertStringStartsNotWith('__', $valeur, \sprintf('La clé « %s » (%s, %s) est encore préfixée « __ » : traduction manquante.', $cle, $domaine, $locale));
            self::assertNotSame('', trim($valeur), \sprintf('La clé « %s » (%s, %s) est vide.', $cle, $domaine, $locale));
        }
    }

    #[DataProvider('domainesEtLocales')]
    public function testLesMessagesIcuSontValides(string $domaine, string $locale): void
    {
        if (!self::DOMAINES[$domaine]) {
            $this->expectNotToPerformAssertions();

            return;
        }

        foreach (self::charger($domaine, $locale) as $cle => $valeur) {
            $formateur = @\MessageFormatter::create($locale, $valeur);

            self::assertNotNull($formateur, \sprintf('Message ICU invalide pour « %s » (%s, %s) : %s', $cle, $domaine, $locale, intl_get_error_message()));
        }
    }

    #[DataProvider('domaines')]
    public function testLesParametresDeChaqueMessageSontIdentiquesDansToutesLesLangues(string $domaine): void
    {
        $francais = self::charger($domaine, 'fr');

        foreach (['en', 'ar'] as $locale) {
            foreach (self::charger($domaine, $locale) as $cle => $valeur) {
                if (!isset($francais[$cle])) {
                    continue;
                }
                self::assertSame(
                    self::parametres($francais[$cle]),
                    self::parametres($valeur),
                    \sprintf('Les paramètres de « %s » diffèrent entre fr et %s (%s).', $cle, $locale, $domaine),
                );
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function parametres(string $message): array
    {
        // Un paramètre est un nom suivi de « , » (plural, select) ou de « } » ; les bras « one {…} » ne correspondent pas.
        preg_match_all('/\{\{?\s*([A-Za-z_][A-Za-z0-9_]*)\s*[,}]/', $message, $trouves);
        $noms = array_values(array_unique($trouves[1]));
        sort($noms);

        return $noms;
    }
}
