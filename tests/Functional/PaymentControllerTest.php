<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\UserActionRateLimiter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Parcours de paiement factice : les trois boutons, l'idempotence, le stock épuisé, les accès et le CSRF.
 */
final class PaymentControllerTest extends WebTestCase
{
    use CheckoutTestTrait;
    use Factories;
    use ResetDatabase;

    private const UUID_INEXISTANT = '018f0000-0000-7000-8000-000000000000';

    private function statut(Order $commande): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM orders WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM products WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    private function connexion(): \Doctrine\DBAL\Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    private function url(Order $commande, string $suffixe = ''): string
    {
        return '/fr/commande/'.$commande->getId()->toRfc4122().'/paiement'.$suffixe;
    }

    private function urlCommande(Order $commande): string
    {
        return '/fr/compte/commandes/'.$commande->getId()->toRfc4122();
    }

    /**
     * @return array{0: KernelBrowser, 1: User, 2: Product, 3: Product, 4: Order}
     */
    private function scenario(int $stockOud = 4, int $stockRiq = 9): array
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne(['email' => 'acheteur@instruments-oriental.test']);
        $oud = ProductFactory::createOne(['name' => 'Oud de test', 'priceInCents' => 129000, 'stock' => $stockOud]);
        $riq = ProductFactory::createOne(['name' => 'Riq de test', 'priceInCents' => 14500, 'stock' => $stockRiq]);
        $commande = OrderFactory::new(['user' => $utilisateur])->withItems([[$oud, 1], [$riq, 2]])->pendingPayment()->create();
        $client->loginUser($utilisateur);

        return [$client, $utilisateur, $oud, $riq, $commande];
    }

    /**
     * Poste un résultat sur la page factice avec un jeton valide.
     */
    private function payer(KernelBrowser $client, Order $commande, string $resultat): void
    {
        $formulaire = $this->lireFormulaireDePaiement($client, $commande);
        $client->request('POST', $this->url($commande, '/simulation'), $formulaire + ['outcome' => $resultat]);
    }

    public function testLeCheckoutMeneALaPageDePaiementFactice(): void
    {
        $client = static::createClient();
        $produit = ProductFactory::createOne(['priceInCents' => 129000, 'stock' => 4]);
        $this->connecterAvecPanier($client, UserFactory::createOne(), [$produit->getId()->toRfc4122() => 1]);

        $client->request('POST', '/fr/commande', $this->lireFormulaireDeConfirmation($client));
        self::assertResponseStatusCodeSame(302);
        $debut = (string) $client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^/fr/commande/[0-9a-f-]{36}/paiement$#', $debut);

        $client->followRedirect();
        self::assertResponseRedirects(null, 302, 'Le point d\'entrée doit rediriger vers la passerelle.');
        self::assertStringEndsWith('/paiement/simulation', (string) $client->getResponse()->headers->get('Location'));

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Commande n°');
        self::assertMatchesRegularExpression('/1\s*290,00/u', (string) $client->getResponse()->getContent(), 'Le total doit être affiché.');
        self::assertSelectorExists('button[name="outcome"][value="succeeded"]');
        self::assertSelectorExists('button[name="outcome"][value="declined"]');
        self::assertSelectorExists('button[name="outcome"][value="abandoned"]');
    }

    public function testLeSuccesPayeLaCommandeDecrementeLeStockEtEnvoieUnEmail(): void
    {
        [$client, $utilisateur, $oud, $riq, $commande] = $this->scenario();

        $this->payer($client, $commande, 'succeeded');

        // Les e-mails sont vérifiés avant tout followRedirect() : le journal est réinitialisé au redémarrage du noyau.
        self::assertEmailCount(1, null, 'Un seul e-mail de confirmation doit être envoyé.');
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'to', 'acheteur@instruments-oriental.test');
        self::assertEmailAddressContains($email, 'from', 'commandes@instruments-oriental.test');
        self::assertEmailHeaderSame($email, 'subject', 'Confirmation de votre commande n° '.$commande->getReference());
        self::assertEmailHtmlBodyContains($email, 'Oud de test');
        self::assertEmailTextBodyContains($email, 'Riq de test');
        self::assertEmailTextBodyContains($email, "1\u{202F}580,00\u{00A0}€");

        self::assertResponseRedirects($this->urlCommande($commande));
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(3, $this->stock($oud), 'Le stock de l\'oud doit baisser de 1.');
        self::assertSame(7, $this->stock($riq), 'Le stock du riq doit baisser de 2.');

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Paiement accepté');
    }

    public function testLEchecLaisseLaCommandeEnAttenteSansEmailNiDecrementation(): void
    {
        [$client, , $oud, $riq, $commande] = $this->scenario();

        $this->payer($client, $commande, 'declined');

        self::assertEmailCount(0);
        self::assertResponseRedirects($this->url($commande));
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(4, $this->stock($oud));
        self::assertSame(9, $this->stock($riq));

        $client->followRedirect();
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Paiement refusé');
        self::assertSelectorExists('button[name="outcome"][value="succeeded"]', 'La page factice doit être de nouveau proposée.');

        // Un succès ultérieur fonctionne.
        $this->payer($client, $commande, 'succeeded');
        self::assertEmailCount(1);
        self::assertSame('paid', $this->statut($commande));
    }

    public function testLAbandonAnnuleLaCommandeSansEmailNiDecrementation(): void
    {
        [$client, , $oud, $riq, $commande] = $this->scenario();

        $this->payer($client, $commande, 'abandoned');

        self::assertEmailCount(0);
        self::assertResponseRedirects($this->urlCommande($commande));
        self::assertSame('cancelled', $this->statut($commande));
        self::assertSame(4, $this->stock($oud));
        self::assertSame(9, $this->stock($riq));

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'abandonné');

        $client->request('GET', $this->url($commande));
        self::assertResponseRedirects($this->urlCommande($commande));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'n\'est pas en attente de paiement');
    }

    public function testUnSecondSuccesEstIdempotent(): void
    {
        [$client, , $oud, $riq, $commande] = $this->scenario();
        $formulaire = $this->lireFormulaireDePaiement($client, $commande);

        $client->request('POST', $this->url($commande, '/simulation'), $formulaire + ['outcome' => 'succeeded']);
        self::assertEmailCount(1);

        $client->request('POST', $this->url($commande, '/simulation'), $formulaire + ['outcome' => 'succeeded']);
        self::assertEmailCount(0, null, 'Le second paiement ne doit envoyer aucun e-mail.');
        self::assertResponseRedirects($this->urlCommande($commande));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'déjà payée');

        self::assertSame('paid', $this->statut($commande));
        self::assertSame(3, $this->stock($oud), 'Le stock ne doit être décrémenté qu\'une fois.');
        self::assertSame(7, $this->stock($riq));
    }

    public function testUneCommandeAnnuleeRefuseLeSuccesEtAccepteLAbandon(): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $commande = OrderFactory::new(['user' => $utilisateur])->withItems([[$produit, 1]])->cancelled()->create();
        $client->loginUser($utilisateur);
        $jeton = ['_token' => $this->jetonPaiement($client, $commande)];

        $client->request('POST', $this->url($commande, '/simulation'), $jeton + ['outcome' => 'succeeded']);
        self::assertEmailCount(0);
        self::assertResponseRedirects($this->urlCommande($commande));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'annulée');
        self::assertSame('cancelled', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));

        $client->request('POST', $this->url($commande, '/simulation'), $jeton + ['outcome' => 'abandoned']);
        self::assertResponseRedirects($this->urlCommande($commande));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'abandonné');
        self::assertSame('cancelled', $this->statut($commande));
    }

    /**
     * Sur une commande non payable la page factice redirige : le jeton est donc posé directement en session.
     */
    private function jetonPaiement(KernelBrowser $client, Order $commande): string
    {
        // Charge une page quelconque pour disposer d'une session, puis génère le jeton dans cette session.
        $client->request('GET', $this->urlCommande($commande));
        $requete = new \Symfony\Component\HttpFoundation\Request();
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->setId($client->getCookieJar()->get('MOCKSESSID')->getValue());
        $session->start();
        $requete->setSession($session);
        self::getContainer()->get('request_stack')->push($requete);
        $jeton = self::getContainer()->get('security.csrf.token_manager')->getToken('payment-'.$commande->getId()->toRfc4122())->getValue();
        $session->save();

        return $jeton;
    }

    public function testLeStockEpuiseEntreLeCheckoutEtLePaiementRefuseLePaiement(): void
    {
        [$client, , $oud, $riq, $commande] = $this->scenario();
        $formulaire = $this->lireFormulaireDePaiement($client, $commande);
        $this->connexion()->executeStatement('UPDATE products SET stock = 1 WHERE id = ?', [$riq->getId()->toBinary()]);

        $client->request('POST', $this->url($commande, '/simulation'), $formulaire + ['outcome' => 'succeeded']);

        self::assertEmailCount(0);
        self::assertResponseRedirects($this->urlCommande($commande));
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(1, $this->stock($riq));
        self::assertSame(4, $this->stock($oud));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Stock insuffisant pour « Riq de test » : 2 demandé(s), 1 disponible(s)');
    }

    public function testUnProduitDesactiveEntreLeCheckoutEtLePaiementRefuseLePaiement(): void
    {
        [$client, , $oud, , $commande] = $this->scenario();
        $formulaire = $this->lireFormulaireDePaiement($client, $commande);
        $this->connexion()->executeStatement('UPDATE products SET is_active = 0 WHERE id = ?', [$oud->getId()->toBinary()]);

        $client->request('POST', $this->url($commande, '/simulation'), $formulaire + ['outcome' => 'succeeded']);

        self::assertEmailCount(0);
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(4, $this->stock($oud));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'n\'est plus disponible');
    }

    public function testUnAnonymeEstRedirigeVersLaConnexion(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->withItems([[ProductFactory::createOne(['stock' => 5]), 1]])->pendingPayment()->create();

        foreach (['', '/simulation'] as $suffixe) {
            $client->request('GET', $this->url($commande, $suffixe));
            self::assertResponseRedirects('/fr/connexion', 302, 'Un anonyme doit être renvoyé vers la connexion.');
        }

        $client->request('POST', $this->url($commande, '/simulation'), ['_token' => 'x', 'outcome' => 'succeeded']);
        self::assertResponseRedirects('/fr/connexion');
        self::assertSame('pending_payment', $this->statut($commande));
    }

    public function testLaCommandeDUnAutreClientOuDUnAdministrateurRepond404(): void
    {
        $client = static::createClient();
        $commande = OrderFactory::new()->withItems([[ProductFactory::createOne(['stock' => 5]), 1]])->pendingPayment()->create();

        foreach ([UserFactory::createOne(), UserFactory::new()->admin()->create()] as $intrus) {
            $client->loginUser($intrus);
            foreach (['', '/simulation'] as $suffixe) {
                $client->request('GET', $this->url($commande, $suffixe));
                self::assertResponseStatusCodeSame(404, 'Une commande d\'autrui doit répondre 404.');
            }
        }
    }

    public function testUnIdentifiantInexistantOuNonUuidRepond404(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/fr/commande/'.self::UUID_INEXISTANT.'/paiement');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/fr/commande/'.self::UUID_INEXISTANT.'/paiement/simulation');
        self::assertResponseStatusCodeSame(404);

        $client->request('GET', '/fr/commande/12/paiement');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUnAutreClientNePeutPasPayerAvecSonPropreJeton(): void
    {
        [$client, , , , $commande] = $this->scenario();
        $autre = OrderFactory::new(['user' => UserFactory::createOne()])
            ->withItems([[ProductFactory::createOne(['stock' => 5]), 1]])->pendingPayment()->create();
        $client->loginUser($autre->getUser());
        $jeton = $this->lireFormulaireDePaiement($client, $autre);

        $client->request('POST', $this->url($commande, '/simulation'), $jeton + ['outcome' => 'succeeded']);

        self::assertTrue($client->getResponse()->isRedirection() || 404 === $client->getResponse()->getStatusCode(), 'Le paiement d\'autrui doit être refusé.');
        self::assertEmailCount(0);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    public function testUnPostSansJetonOuAvecLeJetonDUneAutreCommandeEstRefuse(): void
    {
        [$client, $utilisateur, $oud, , $commande] = $this->scenario();
        $autre = OrderFactory::new(['user' => $utilisateur])->withItems([[$oud, 1]])->pendingPayment()->create();
        $jetonAutre = $this->lireFormulaireDePaiement($client, $autre);

        $client->request('POST', $this->url($commande, '/simulation'), ['outcome' => 'succeeded']);
        self::assertResponseRedirects('/fr/connexion', 302, 'Sans jeton, le POST doit être refusé (comme au checkout).');
        self::assertEmailCount(0);

        $client->request('POST', $this->url($commande, '/simulation'), $jetonAutre + ['outcome' => 'succeeded']);
        self::assertResponseRedirects('/fr/connexion', 302, 'Le jeton d\'une autre commande doit être refusé.');
        self::assertEmailCount(0);

        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(4, $this->stock($oud));
    }

    /**
     * @return iterable<string, array{0: array<string, string>}>
     */
    public static function entreesInvalides(): iterable
    {
        yield 'valeur inconnue' => [['outcome' => 'hacked']];
        yield 'valeur absente' => [[]];
        yield 'valeur vide' => [['outcome' => '']];
    }

    /**
     * @param array<string, string> $champs
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('entreesInvalides')]
    public function testUneEntreeInvalideRepond422(array $champs): void
    {
        [$client, , , , $commande] = $this->scenario();
        $formulaire = $this->lireFormulaireDePaiement($client, $commande);

        $client->request('POST', $this->url($commande, '/simulation'), $formulaire + $champs);

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function statutsNonPayables(): iterable
    {
        yield 'payée' => ['paid'];
        yield 'expédiée' => ['shipped'];
        yield 'annulée' => ['cancelled'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statutsNonPayables')]
    public function testUneCommandeNonPayableRedirigeVersSaPageAvecUnMessage(string $statut): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $fabrique = OrderFactory::new(['user' => $utilisateur])->withItems([[$produit, 1]]);
        $commande = match ($statut) {
            'paid' => $fabrique->paid(),
            'shipped' => $fabrique->shipped(),
            'cancelled' => $fabrique->cancelled(),
            default => throw new \InvalidArgumentException(\sprintf('Statut de test inconnu : %s', $statut)),
        };
        $commande = $commande->create();
        $client->loginUser($utilisateur);

        foreach (['', '/simulation'] as $suffixe) {
            $client->request('GET', $this->url($commande, $suffixe));
            self::assertResponseRedirects($this->urlCommande($commande));
            $client->followRedirect();
            self::assertSelectorTextContains('body', 'n\'est pas en attente de paiement');
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: bool}>
     */
    public static function statutsEtBoutonPayer(): iterable
    {
        yield 'en attente' => ['pending_payment', true];
        yield 'payée' => ['paid', false];
        yield 'expédiée' => ['shipped', false];
        yield 'annulée' => ['cancelled', false];
        yield 'remboursée' => ['refunded', false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('statutsEtBoutonPayer')]
    public function testLeBoutonPayerNEstPresentQuePourUneCommandeEnAttente(string $statut, bool $present): void
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne();
        $produit = ProductFactory::createOne(['stock' => 5]);
        $fabrique = OrderFactory::new(['user' => $utilisateur])->withItems([[$produit, 1]]);
        $commande = match ($statut) {
            'pending_payment' => $fabrique->pendingPayment(),
            'paid' => $fabrique->paid(),
            'shipped' => $fabrique->shipped(),
            'cancelled' => $fabrique->cancelled(),
            'refunded' => $fabrique->refunded(),
            default => throw new \InvalidArgumentException(\sprintf('Statut de test inconnu : %s', $statut)),
        };
        $commande = $commande->create();
        $client->loginUser($utilisateur);

        $client->request('GET', $this->urlCommande($commande));

        self::assertResponseIsSuccessful();
        self::assertCount($present ? 1 : 0, $client->getCrawler()->filter('a[href="'.$this->url($commande).'"]'));
    }

    public function testLeLimiteurDePaiementRefuseAuDelaDeTrenteTentativesParHeure(): void
    {
        [$client, $utilisateur, , , $commande] = $this->scenario();
        $client->disableReboot();
        $formulaire = $this->lireFormulaireDePaiement($client, $commande);

        $limiteur = self::getContainer()->get(UserActionRateLimiter::class);
        for ($i = 0; $i < 30; ++$i) {
            self::assertTrue($limiteur->consumePayment($utilisateur));
        }

        $client->request('POST', $this->url($commande, '/simulation'), $formulaire + ['outcome' => 'succeeded']);

        self::assertResponseRedirects($this->urlCommande($commande));
        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Trop de tentatives, réessayez plus tard.');
        self::assertSame('pending_payment', $this->statut($commande), 'Aucun effet sur la commande.');
    }
}
