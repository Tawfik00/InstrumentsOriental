<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Traduit en français (via le vrai traducteur du conteneur) les messages portés par les exceptions de domaine
 * et les blocages du workflow, pour vérifier le texte final sans dépendre de la clé.
 *
 * À utiliser dans un KernelTestCase dont le noyau est démarré.
 */
trait TraductionFrancaiseTrait
{
    private static function enFrancais(TranslatableInterface $message): string
    {
        $traducteur = self::getContainer()->get(TranslatorInterface::class);

        return $message->trans($traducteur, 'fr');
    }
}
