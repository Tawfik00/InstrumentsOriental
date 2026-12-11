<?php

declare(strict_types=1);

namespace App\Tests\Unit\Twig;

use App\Twig\PriceExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Filtre `price` : montants en centimes (int) formatés selon la locale, sans arrondi flottant.
 */
final class PriceExtensionTest extends TestCase
{
    private function extension(string $localeCourante = 'fr'): PriceExtension
    {
        return new PriceExtension(new LocaleSwitcher($localeCourante, []));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function montants(): iterable
    {
        // Français : espace fine insécable (U+202F) pour les milliers, espace insécable (U+00A0) avant « € ».
        yield 'fr zéro' => ['fr', 0, "0,00\u{00A0}€"];
        yield 'fr un centime' => ['fr', 1, "0,01\u{00A0}€"];
        yield 'fr 19,99' => ['fr', 1999, "19,99\u{00A0}€"];
        yield 'fr 1 290' => ['fr', 129000, "1\u{202F}290,00\u{00A0}€"];
        yield 'fr grand montant' => ['fr', 123456789012, "1\u{202F}234\u{202F}567\u{202F}890,12\u{00A0}€"];

        yield 'en zéro' => ['en', 0, '€0.00'];
        yield 'en un centime' => ['en', 1, '€0.01'];
        yield 'en 19.99' => ['en', 1999, '€19.99'];
        yield 'en 1,290' => ['en', 129000, '€1,290.00'];
        yield 'en grand montant' => ['en', 123456789012, '€1,234,567,890.12'];

        // Arabe : chiffres latins, marque de droite à gauche (U+200F) en tête, espace insécable avant « € ».
        yield 'ar zéro' => ['ar', 0, "\u{200F}0.00\u{00A0}€"];
        yield 'ar un centime' => ['ar', 1, "\u{200F}0.01\u{00A0}€"];
        yield 'ar 19.99' => ['ar', 1999, "\u{200F}19.99\u{00A0}€"];
        yield 'ar 1,290' => ['ar', 129000, "\u{200F}1,290.00\u{00A0}€"];
        yield 'ar grand montant' => ['ar', 123456789012, "\u{200F}1,234,567,890.12\u{00A0}€"];
    }

    #[DataProvider('montants')]
    public function testLeMontantEstFormateSelonLaLocaleExplicite(string $locale, int $centimes, string $attendu): void
    {
        self::assertSame($attendu, $this->extension()->formatPrice($centimes, $locale), \sprintf('Montant %d centimes en %s.', $centimes, $locale));
    }

    #[DataProvider('montants')]
    public function testSansLocaleExpliciteLaLocaleCouranteEstUtilisee(string $locale, int $centimes, string $attendu): void
    {
        self::assertSame($attendu, $this->extension($locale)->formatPrice($centimes), 'La locale courante doit servir de défaut.');
    }

    public function testLesChiffresRestentLatinsEnArabe(): void
    {
        $resultat = $this->extension()->formatPrice(129000, 'ar');

        self::assertSame(0, preg_match('/[\x{0660}-\x{0669}\x{06F0}-\x{06F9}]/u', $resultat), 'Aucun chiffre arabe oriental ne doit apparaître.');
    }

    public function testLesCentimesSontExactsSansArrondiFlottant(): void
    {
        $extension = $this->extension();

        // Valeurs classiques où un calcul flottant (centimes / 100) dérive : 0,29 ; 1,15 ; 4,35 ; 8,2.
        foreach ([29 => '0,29', 115 => '1,15', 435 => '4,35', 820 => '8,20', 99999 => '999,99'] as $centimes => $attendu) {
            self::assertSame($attendu."\u{00A0}€", $extension->formatPrice($centimes, 'fr'), \sprintf('%d centimes doivent s\'afficher exactement.', $centimes));
        }
    }
}
