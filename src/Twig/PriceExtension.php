<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Attribute\AsTwigFilter;

/**
 * Formatage des montants stockés en centimes (int), sans passer par un float.
 */
final class PriceExtension
{
    /**
     * 158000 => « 1 580,00 € » (espace fine insécable, virgule, espace insécable avant €).
     */
    #[AsTwigFilter('price')]
    public function formatPrice(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);
        $euros = number_format(intdiv($abs, 100), 0, '', "\u{202F}");

        return \sprintf("%s%s,%02d\u{00A0}€", $sign, $euros, $abs % 100);
    }
}
