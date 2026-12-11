<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mailer;

use App\Entity\Order;
use App\Entity\Product;
use App\Entity\User;
use App\Mailer\OrderConfirmationMailer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;

final class OrderConfirmationMailerTest extends TestCase
{
    private function commande(): Order
    {
        $utilisateur = (new User())->setEmail('client@test.fr')->setFirstName('Amal')->setLastName('Haddad');
        $produit = (new Product())->setName('Oud de test')->setPriceInCents(129000)->setStock(5);
        $commande = new Order($utilisateur);
        $commande->addItem($produit, 2);

        return $commande;
    }

    private function mailer(MailerInterface $mailer, ?LoggerInterface $logger = null): OrderConfirmationMailer
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('http://localhost/compte/commandes/x');

        $traducteur = $this->createStub(TranslatorInterface::class);
        $traducteur->method('trans')->willReturnCallback(static fn (string $id, array $parametres = []): string => 'Commande '.($parametres['reference'] ?? ''));

        return new OrderConfirmationMailer(
            $mailer,
            $urls,
            $logger ?? $this->createStub(LoggerInterface::class),
            'Boutique <noreply@test.fr>',
            $traducteur,
            new LocaleSwitcher('fr', []),
        );
    }

    public function testPreparerPuisEnvoyerEnvoieUneSeuleFois(): void
    {
        $envoyes = [];
        $transport = $this->createStub(MailerInterface::class);
        $transport->method('send')->willReturnCallback(static function ($message) use (&$envoyes): void {
            $envoyes[] = $message;
        });
        $commande = $this->commande();
        $mailer = $this->mailer($transport);

        $mailer->prepare($commande);
        $mailer->sendPrepared($commande);
        $mailer->sendPrepared($commande);

        self::assertCount(1, $envoyes, 'Le message préparé ne doit partir qu\'une fois.');
        self::assertInstanceOf(TemplatedEmail::class, $envoyes[0]);
        self::assertSame('client@test.fr', $envoyes[0]->getTo()[0]->getAddress());
        self::assertStringContainsString($commande->getReference(), $envoyes[0]->getSubject());
    }

    public function testEnvoyerSansPreparationNEnvoieRien(): void
    {
        $transport = $this->createMock(MailerInterface::class);
        $transport->expects(self::never())->method('send');

        $this->mailer($transport)->sendPrepared($this->commande());
    }

    public function testEcarterEtReinitialiserViderLesMessagesPrepares(): void
    {
        $transport = $this->createMock(MailerInterface::class);
        $transport->expects(self::never())->method('send');
        $mailer = $this->mailer($transport);
        $a = $this->commande();
        $b = $this->commande();

        $mailer->prepare($a);
        $mailer->discard($a);
        $mailer->sendPrepared($a);

        $mailer->prepare($b);
        $mailer->reset();
        $mailer->sendPrepared($b);
    }

    public function testUneErreurDeTransportEstJournaliseeSansEtreRelancee(): void
    {
        $transport = $this->createStub(MailerInterface::class);
        $transport->method('send')->willThrowException(new TransportException('SMTP indisponible'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $commande = $this->commande();
        $mailer = $this->mailer($transport, $logger);

        $mailer->prepare($commande);
        $mailer->sendPrepared($commande);

        $this->addToAssertionCount(1); // aucune exception ne doit remonter
    }

    public function testLeContexteNeContientQueDesScalairesEtLeSnapshot(): void
    {
        $envoye = null;
        $transport = $this->createStub(MailerInterface::class);
        $transport->method('send')->willReturnCallback(static function ($message) use (&$envoye): void {
            $envoye = $message;
        });
        $commande = $this->commande();
        $mailer = $this->mailer($transport);

        $mailer->prepare($commande);
        $mailer->sendPrepared($commande);

        $contexte = $envoye->getContext();
        self::assertArrayNotHasKey('email', $contexte, 'La clé « email » est réservée par TemplatedEmail.');
        self::assertSame(258000, $contexte['totalInCents']);
        self::assertSame([['name' => 'Oud de test', 'quantity' => 2, 'unitPriceInCents' => 129000, 'lineTotalInCents' => 258000]], $contexte['lines']);
        array_walk_recursive($contexte, static function (mixed $valeur): void {
            self::assertTrue(\is_scalar($valeur), 'Le contexte ne doit contenir aucune entité ni objet.');
        });
    }
}
