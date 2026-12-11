<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Component\Translation\LocaleSwitcher;
use Twig\Attribute\AsTwigFilter;

/**
 * Formatage des montants stockés en centimes (int), sans jamais passer par un float.
 *
 * Le motif monétaire, les séparateurs et le symbole « € » viennent d'ICU (NumberFormatter,
 * qui n'est alimenté qu'avec des entiers) ; les centimes sont calculés en arithmétique entière.
 */
final class PriceExtension
{
    private const string CURRENCY = 'EUR';

    /** @var array<string, \NumberFormatter> */
    private array $formatters = [];

    public function __construct(private readonly LocaleSwitcher $localeSwitcher)
    {
    }

    /**
     * 158000 => « 1 580,00 € » en fr, « €1,580.00 » en en ; chiffres latins dans toutes les langues.
     * Sans locale explicite, la locale courante est utilisée (le back-office reste donc en français).
     */
    #[AsTwigFilter('price')]
    public function formatPrice(int $cents, ?string $locale = null): string
    {
        $formatter = $this->formatter($locale ?? $this->localeSwitcher->getLocale());
        $abs = abs($cents);

        // Partie entière formatée par ICU (groupement, symbole, position) sans décimales.
        $formatted = $formatter->format(intdiv($abs, 100));
        if (false === $formatted) {
            throw new \LogicException('Formatage du montant impossible.');
        }

        // Les décimales sont insérées juste après le dernier chiffre, quelle que soit la position du symbole.
        $separator = $formatter->getSymbol(\NumberFormatter::MONETARY_SEPARATOR_SYMBOL);
        $decimals = $separator.\sprintf('%02d', $abs % 100);
        $position = $this->lastDigitEnd($formatted);
        $result = substr($formatted, 0, $position).$decimals.substr($formatted, $position);

        return ($cents < 0 ? '-' : '').$result;
    }

    private function formatter(string $locale): \NumberFormatter
    {
        if (!isset($this->formatters[$locale])) {
            $formatter = new \NumberFormatter($locale.'@numbers=latn', \NumberFormatter::CURRENCY);
            $formatter->setTextAttribute(\NumberFormatter::CURRENCY_CODE, self::CURRENCY);
            $formatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, 0);
            $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 0);
            $this->formatters[$locale] = $formatter;
        }

        return $this->formatters[$locale];
    }

    /**
     * Position (en octets) qui suit le dernier chiffre ASCII de la chaîne.
     */
    private function lastDigitEnd(string $formatted): int
    {
        if (1 !== preg_match('/^.*\d/su', $formatted, $matches)) {
            throw new \LogicException('Aucun chiffre dans le montant formaté.');
        }

        return \strlen($matches[0]);
    }
}
