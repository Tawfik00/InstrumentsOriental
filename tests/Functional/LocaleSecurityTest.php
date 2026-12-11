<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Sécurité avec les routes préfixées par la langue : redirections, retour après connexion, déconnexion, CSRF.
 */
final class LocaleSecurityTest extends WebTestCase
{
    use Factories;
    use ResetDatabase;

    /**
     * Soumet le formulaire de connexion avec le jeton CSRF de la page (contrôle d'Origin en mode stateless).
     */
    private function seConnecter(KernelBrowser $client, string $locale, string $email, string $motDePasse): void
    {
        $crawler = $client->request('GET', '/'.$locale.'/connexion');
        self::assertResponseIsSuccessful();
        $jeton = (string) $crawler->filter('input[name="_csrf_token"]')->attr('value');

        $client->request('POST', '/'.$locale.'/connexion', [
            '_username' => $email,
            '_password' => $motDePasse,
            '_csrf_token' => $jeton,
        ], server: ['HTTP_ORIGIN' => 'http://localhost']);
    }

    public function testUnAnonymeSurLeCompteAnglaisEstRenvoyeVersLaConnexionAnglaiseEtRevientApresConnexion(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'lecteur@instruments-oriental.test']);

        $client->request('GET', '/en/compte');
        self::assertResponseRedirects('http://localhost/en/connexion', 302, 'La connexion doit rester dans la langue de la page demandée.');

        $this->seConnecter($client, 'en', 'lecteur@instruments-oriental.test', UserFactory::DEFAULT_PASSWORD);
        self::assertResponseRedirects('http://localhost/en/compte', 302, 'Après connexion, retour sur la page demandée, en anglais.');

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="en"]');
    }

    public function testUneConnexionDirecteMeneAuCompteOuALAccueilDeLaMemeLangue(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'arabe@instruments-oriental.test']);

        $this->seConnecter($client, 'ar', 'arabe@instruments-oriental.test', UserFactory::DEFAULT_PASSWORD);

        self::assertResponseRedirects();
        self::assertStringStartsWith('http://localhost/ar', (string) $client->getResponse()->headers->get('Location'), 'La redirection de succès doit rester en arabe.');
    }

    public function testUnEchecDeConnexionResteSurLaPageDeConnexionDeLaMemeLangue(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'echec@instruments-oriental.test']);

        $this->seConnecter($client, 'ar', 'echec@instruments-oriental.test', 'mauvais-mot-de-passe');

        self::assertResponseRedirects('http://localhost/ar/connexion', 302);
    }

    public function testLeCompteSansPrefixeRepond404(): void
    {
        $client = static::createClient();
        $client->request('GET', '/compte');

        self::assertResponseStatusCodeSame(404, 'Le chemin sans préfixe de langue ne doit pas exister.');
    }

    public function testLaDeconnexionDepuisLArabeMeneALAccueilArabe(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $client->loginUser($utilisateur);

        $crawler = $client->request('GET', '/ar/compte');
        self::assertResponseIsSuccessful();
        $formulaire = $crawler->filter('form.logout-form');
        self::assertCount(1, $formulaire, 'Le formulaire de déconnexion doit être présent.');
        self::assertSame('/ar/deconnexion', $formulaire->attr('action'));

        $client->request('POST', '/ar/deconnexion', [
            '_csrf_token' => (string) $formulaire->filter('input[name="_csrf_token"]')->attr('value'),
        ], server: ['HTTP_ORIGIN' => 'http://localhost']);

        self::assertResponseRedirects('/ar', 302, 'La déconnexion depuis /ar doit mener à /ar.');
    }

    public function testLaCommandeDUnAutreUtilisateurResteRefuseeEnAnglais(): void
    {
        $client = static::createClient();
        $proprietaire = UserFactory::createOne();
        $intrus = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new(['user' => $proprietaire])->withItems([[$produit, 1]])->pendingPayment()->create();
        $client->loginUser($intrus);

        $id = $commande->getId()->toRfc4122();
        foreach (['/en/compte/commandes/'.$id, '/en/commande/'.$id.'/paiement', '/en/commande/'.$id.'/paiement/simulation'] as $url) {
            $client->request('GET', $url);

            self::assertResponseStatusCodeSame(404, 'Une commande d\'autrui doit rester introuvable : '.$url);
        }
    }

    public function testLeCsrfDeConnexionEstToujoursExigeSousUnPrefixe(): void
    {
        $client = static::createClient();
        UserFactory::createOne(['email' => 'csrf@instruments-oriental.test']);

        $client->request('POST', '/en/connexion', [
            '_username' => 'csrf@instruments-oriental.test',
            '_password' => UserFactory::DEFAULT_PASSWORD,
            '_csrf_token' => 'jeton-invalide',
        ], server: ['HTTP_ORIGIN' => 'http://evil.example']);

        self::assertResponseRedirects('http://localhost/en/connexion', 302, 'Un jeton invalide avec une Origin tierce doit être refusé.');
        $client->request('GET', '/en/compte');
        self::assertResponseRedirects('http://localhost/en/connexion', 302, 'Aucune session authentifiée ne doit avoir été créée.');
    }

    public function testLeBackOfficeAnonymeRedirigeVersLaConnexionFrancaise(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');

        self::assertResponseRedirects('http://localhost/fr/connexion');
    }
}
