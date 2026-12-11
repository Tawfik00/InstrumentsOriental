<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\AccessMapInterface;

/**
 * Les motifs d'access_control sont ancrés en fin de segment : un chemin voisin n'hérite d'aucune règle.
 */
final class AccessControlPatternTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function chemins(): iterable
    {
        yield 'connexion' => ['/fr/connexion', ['PUBLIC_ACCESS']];
        yield 'connexion sans langue' => ['/connexion', ['PUBLIC_ACCESS']];
        yield 'inscription' => ['/en/inscription', ['PUBLIC_ACCESS']];
        yield 'compte' => ['/en/compte', ['ROLE_USER']];
        yield 'commande récapitulatif' => ['/fr/commande/recapitulatif', ['ROLE_USER']];
        yield 'admin' => ['/admin', ['ROLE_ADMIN']];
        yield 'connexionX voisin' => ['/fr/connexionX', []];
        yield 'inscription-pro voisin' => ['/fr/inscription-pro/x', []];
        yield 'commandes voisin' => ['/fr/commandes-pro', []];
        yield 'compte-pro voisin' => ['/fr/compte-pro', []];
    }

    /**
     * @param list<string> $attendu
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('chemins')]
    public function testLaRegleAppliqueeEstCelleAttendue(string $chemin, array $attendu): void
    {
        self::bootKernel();
        $map = self::getContainer()->get('security.access_map');
        self::assertInstanceOf(AccessMapInterface::class, $map);

        [$attributs] = $map->getPatterns(Request::create($chemin));

        self::assertSame($attendu, array_map('strval', $attributs ?? []));
    }
}
