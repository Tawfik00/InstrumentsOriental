<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Dto\RegistrationData;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Prénom et nom d'inscription : jeu de caractères restreint (repris dans l'e-mail de confirmation).
 */
final class RegistrationNameTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function noms(): iterable
    {
        yield 'simple' => ['Tawfik', true];
        yield 'composé' => ['Jean-Pierre', true];
        yield 'accents' => ['Élodie Françoise', true];
        yield 'apostrophe droite' => ['D\'Artagnan', true];
        yield 'apostrophe typographique' => ['D’Artagnan', true];
        yield 'point' => ['St. John', true];
        yield 'arabe' => ['محمد', true];
        yield 'chiffres' => ['Tawfik2', false];
        yield 'deux-points' => ['Admin: Total 99 €', false];
        yield 'chevrons' => ['<b>Bob</b>', false];
        yield 'saut de ligne' => ["Bob\nCc: x", false];
    }

    #[DataProvider('noms')]
    public function testLePrenomEtLeNomSontFiltres(string $valeur, bool $valide): void
    {
        self::bootKernel();
        $validateur = self::getContainer()->get(ValidatorInterface::class);

        foreach (['firstName', 'lastName'] as $champ) {
            $donnees = new RegistrationData();
            $donnees->firstName = 'Prénom';
            $donnees->lastName = 'Nom';
            $donnees->email = 'nouveau@instruments-oriental.test';
            $donnees->plainPassword = 'Un-Mot-De-Passe-Solide-42!';
            $donnees->$champ = $valeur;

            $erreurs = $validateur->validate($donnees);
            $surChamp = array_filter(iterator_to_array($erreurs), static fn ($e) => $e->getPropertyPath() === $champ);

            self::assertSame($valide, 0 === \count($surChamp), \sprintf('%s = %s', $champ, $valeur));
        }
    }

    #[DataProvider('prenomsRefuses')]
    public function testLInscriptionEstRefuseePourUnPrenomInvalide(string $prenom): void
    {
        $client = self::createClient();
        $client->request('GET', '/fr/inscription');
        $client->submitForm('S\'inscrire', [
            'registration_form[firstName]' => $prenom,
            'registration_form[lastName]' => 'Dupont',
            'registration_form[email]' => 'refuse@instruments-oriental.test',
            'registration_form[plainPassword][first]' => 'Un-Mot-De-Passe-Solide-42!',
            'registration_form[plainPassword][second]' => 'Un-Mot-De-Passe-Solide-42!',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'ne peut contenir que des lettres');
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function prenomsRefuses(): iterable
    {
        yield 'chiffres' => ['Tawfik123'];
        yield 'deux-points' => ['Total: 99'];
    }
}
