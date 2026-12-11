<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\User;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Parcours de commande et de paiement dans les autres langues : flashes traduits, redirections préfixées,
 * e-mail de confirmation rédigé dans la langue de la page de paiement, back-office toujours en français.
 */
final class LocalePaymentTest extends WebTestCase
{
    use CheckoutTestTrait;
    use Factories;
    use ResetDatabase;

    /**
     * @return array{0: KernelBrowser, 1: Order, 2: User}
     */
    private function scenario(): array
    {
        $client = static::createClient();
        $utilisateur = UserFactory::createOne(['email' => 'acheteur@instruments-oriental.test', 'firstName' => 'Amal']);
        $oud = ProductFactory::createOne(['name' => 'Oud de test', 'priceInCents' => 129000, 'stock' => 4]);
        $riq = ProductFactory::createOne(['name' => 'Riq de test', 'priceInCents' => 14500, 'stock' => 9]);
        $commande = OrderFactory::new(['user' => $utilisateur])->withItems([[$oud, 1], [$riq, 2]])->pendingPayment()->create();
        $client->loginUser($utilisateur);

        return [$client, $commande, $utilisateur];
    }

    private function payer(KernelBrowser $client, Order $commande, string $locale, string $resultat): void
    {
        $id = $commande->getId()->toRfc4122();
        $crawler = $client->request('GET', '/'.$locale.'/commande/'.$id.'/paiement/simulation');
        self::assertResponseIsSuccessful();
        $client->request('POST', '/'.$locale.'/commande/'.$id.'/paiement/simulation', [
            '_token' => (string) $crawler->filter('input[name="_token"]')->attr('value'),
            'outcome' => $resultat,
        ]);
    }

    private function statut(Order $commande): string
    {
        return (string) self::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->fetchOne('SELECT status FROM orders WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    public function testLaPageDePaiementEnArabeEstTraduiteEtDeDroiteAGauche(): void
    {
        [$client, $commande] = $this->scenario();

        $client->request('GET', '/ar/commande/'.$commande->getId()->toRfc4122().'/paiement/simulation');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="ar"][dir="rtl"]');
        self::assertSelectorTextContains('body', 'محاكاة النجاح');
        self::assertSelectorTextContains('body', 'محاكاة الإلغاء');
        self::assertSelectorTextNotContains('body', 'Simuler');
        self::assertSelectorExists('button[name="outcome"][value="succeeded"]', 'Les valeurs techniques des boutons ne se traduisent pas.');
    }

    public function testLEchecEnArabeAfficheLeFlashTraduitEtResteSousLePrefixe(): void
    {
        [$client, $commande] = $this->scenario();

        $this->payer($client, $commande, 'ar', 'declined');

        self::assertResponseRedirects('/ar/commande/'.$commande->getId()->toRfc4122().'/paiement', 302, 'La redirection après échec doit rester préfixée /ar.');
        self::assertSame('pending_payment', $this->statut($commande));

        $client->followRedirect();
        self::assertStringStartsWith('/ar/', (string) $client->getResponse()->headers->get('Location'));
        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'تم رفض الدفع', 'Le flash d\'échec doit être en arabe.');
        self::assertSelectorTextNotContains('body', 'Paiement refusé');
    }

    public function testLAbandonEnArabeAnnuleLaCommandeEtRedirigeVersLaPageArabe(): void
    {
        [$client, $commande] = $this->scenario();

        $this->payer($client, $commande, 'ar', 'abandoned');

        self::assertResponseRedirects('/ar/compte/commandes/'.$commande->getId()->toRfc4122(), 302);
        self::assertSame('cancelled', $this->statut($commande));

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'تم إلغاء الدفع', 'Le flash d\'abandon doit être en arabe.');
        self::assertSelectorTextContains('body', 'ملغى', 'Le statut « cancelled » doit être traduit en arabe.');
    }

    public function testLeSuccesEnAnglaisAfficheLeFlashAnglaisEtLeStatutTraduit(): void
    {
        [$client, $commande] = $this->scenario();

        $this->payer($client, $commande, 'en', 'succeeded');
        self::assertResponseRedirects('/en/compte/commandes/'.$commande->getId()->toRfc4122(), 302);
        self::assertSame('paid', $this->statut($commande));

        $client->followRedirect();
        self::assertSelectorTextContains('body', 'Payment accepted');
        self::assertSelectorTextContains('body', 'Paid');
        self::assertMatchesRegularExpression('/€1,290\.00/u', (string) $client->getResponse()->getContent(), 'Le prix doit suivre le format anglais.');
    }

    /**
     * @return iterable<string, array{string, string, string, string, string}>
     */
    public static function emails(): iterable
    {
        yield 'anglais' => ['en', 'ltr', 'Confirmation of your order no. ', 'Hello', '€1,290.00'];
        yield 'arabe' => ['ar', 'rtl', 'تأكيد طلبك رقم ', 'مرحبًا', "\u{200F}1,290.00\u{00A0}€"];
    }

    #[DataProvider('emails')]
    public function testLEmailDeConfirmationEstRedigeDansLaLangueDeLaPageDePaiement(string $locale, string $sens, string $debutObjet, string $salutation, string $montant): void
    {
        [$client, $commande] = $this->scenario();

        $this->payer($client, $commande, $locale, 'succeeded');

        self::assertEmailCount(1, null, 'Un seul e-mail de confirmation doit partir.');
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        $reference = $commande->getReference();
        $objet = (string) $email->getSubject();

        self::assertStringContainsString($debutObjet, $objet, 'L\'objet doit être traduit.');
        self::assertStringContainsString($reference, $objet);
        self::assertEmailHtmlBodyContains($email, \sprintf('lang="%s"', $locale));
        self::assertEmailHtmlBodyContains($email, \sprintf('dir="%s"', $sens));
        self::assertEmailHtmlBodyContains($email, $salutation);
        self::assertEmailTextBodyContains($email, $salutation);
        self::assertEmailTextBodyContains($email, $montant);
        self::assertEmailHtmlBodyContains($email, 'http://localhost/'.$locale.'/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertEmailTextBodyContains($email, 'http://localhost/'.$locale.'/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertEmailHtmlBodyContains($email, 'Oud de test', 'Le snapshot du produit n\'est pas traduit.');
    }

    public function testLEmailEnFrancaisPorteToujoursLeLienPrefixeFr(): void
    {
        [$client, $commande] = $this->scenario();

        $this->payer($client, $commande, 'fr', 'succeeded');

        self::assertEmailCount(1);
        self::assertEmailHtmlBodyContains(self::getMailerMessage(), 'http://localhost/fr/compte/commandes/'.$commande->getId()->toRfc4122());
        self::assertEmailHeaderSame(self::getMailerMessage(), 'subject', 'Confirmation de votre commande n° '.$commande->getReference());
    }

    public function testLeBackOfficeResteEnFrancaisAvecAcceptLanguageAnglais(): void
    {
        $client = static::createClient();
        $client->loginUser(UserFactory::new()->admin()->create());
        $produit = ProductFactory::createOne(['stock' => 10, 'priceInCents' => 129000]);
        $commande = OrderFactory::new()->withItems([[$produit, 1]])->paid()->create();

        $client->request('GET', '/admin/order', server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="fr"]', 'L\'interface d\'administration doit rester en français.');
        self::assertSelectorTextContains('table tbody', 'Payée');
        self::assertSelectorTextNotContains('table tbody', 'Paid');

        $client->request('GET', '/admin/order/'.$commande->getId()->toRfc4122(), server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);
        self::assertResponseIsSuccessful();
        self::assertMatchesRegularExpression('/1\s*290,00/u', (string) $client->getResponse()->getContent(), 'Les montants de l\'admin doivent rester au format français.');
        self::assertDoesNotMatchRegularExpression('/€1,290\.00/u', (string) $client->getResponse()->getContent());
    }
}
