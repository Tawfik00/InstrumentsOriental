<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Entity\Product;
use App\Exception\PaymentException;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Mailer\OrderConfirmationMailer;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResult;
use App\Service\PaymentService;
use App\Tests\Support\TraductionFrancaiseTrait;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * PaymentService, garde `pay` et abonné `completed.pay` : transaction, idempotence, stock, e-mail.
 */
final class PaymentServiceTest extends KernelTestCase
{
    use Factories;
    use MailerAssertionsTrait;
    use ResetDatabase;
    use TraductionFrancaiseTrait;

    private PaymentService $service;
    private WorkflowInterface $workflow;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->service = self::getContainer()->get(PaymentService::class);
        $this->workflow = self::getContainer()->get('state_machine.order_process');
    }

    private function connexion(): Connection
    {
        return self::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    private function statut(Order $commande): string
    {
        return (string) $this->connexion()->fetchOne('SELECT status FROM orders WHERE id = ?', [$commande->getId()->toBinary()]);
    }

    private function stock(Product $produit): int
    {
        return (int) $this->connexion()->fetchOne('SELECT stock FROM products WHERE id = ?', [$produit->getId()->toBinary()]);
    }

    /**
     * @return array{0: Order, 1: Product}
     */
    private function commandeEnAttente(int $stock = 5, int $quantite = 2): array
    {
        $produit = ProductFactory::createOne(['name' => 'Oud de test', 'priceInCents' => 12500, 'stock' => $stock]);
        $commande = OrderFactory::new()->withItems([[$produit, $quantite]])->pendingPayment()->create();

        return [$commande, $produit];
    }

    public function testLeSuccesPayeLaCommandeDecrementeLeStockEtEnvoieUnEmail(): void
    {
        [$commande, $produit] = $this->commandeEnAttente();

        $resultat = $this->service->complete($commande, PaymentResult::Succeeded);

        self::assertSame(PaymentOutcome::Paid, $resultat);
        self::assertSame('paid', $this->statut($commande));
        self::assertSame(3, $this->stock($produit), 'Le stock doit baisser de la quantité commandée.');
        self::assertQueuedEmailCount(0);
        self::assertEmailCount(1);
    }

    public function testLEchecNEcritRienEtNEnvoieRien(): void
    {
        [$commande, $produit] = $this->commandeEnAttente();

        $resultat = $this->service->complete($commande, PaymentResult::Declined);

        self::assertSame(PaymentOutcome::Declined, $resultat);
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        self::assertEmailCount(0);
    }

    public function testLAbandonAnnuleLaCommande(): void
    {
        [$commande, $produit] = $this->commandeEnAttente();

        $resultat = $this->service->complete($commande, PaymentResult::Abandoned);

        self::assertSame(PaymentOutcome::Cancelled, $resultat);
        self::assertSame('cancelled', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        self::assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{0: string, 1: PaymentResult, 2: PaymentOutcome|null}>
     */
    public static function matriceDIdempotence(): iterable
    {
        foreach (['paid', 'shipped', 'refunded'] as $statut) {
            foreach (PaymentResult::cases() as $resultat) {
                yield $statut.' + '.$resultat->value => [$statut, $resultat, PaymentOutcome::AlreadyPaid];
            }
        }
        yield 'cancelled + abandoned' => ['cancelled', PaymentResult::Abandoned, PaymentOutcome::Cancelled];
        yield 'cancelled + succeeded' => ['cancelled', PaymentResult::Succeeded, null];
        yield 'cancelled + declined' => ['cancelled', PaymentResult::Declined, null];
        yield 'cart + succeeded' => ['cart', PaymentResult::Succeeded, null];
    }

    #[DataProvider('matriceDIdempotence')]
    public function testLaMatriceDIdempotence(string $statut, PaymentResult $resultat, ?PaymentOutcome $attendu): void
    {
        $produit = ProductFactory::createOne(['stock' => 5]);
        $fabrique = OrderFactory::new()->withItems([[$produit, 1]]);
        $fabrique = match ($statut) {
            'paid' => $fabrique->paid(),
            'shipped' => $fabrique->shipped(),
            'refunded' => $fabrique->refunded(),
            'cancelled' => $fabrique->cancelled(),
            'cart' => $fabrique,
            default => throw new \InvalidArgumentException(\sprintf('Statut de test inconnu : %s', $statut)),
        };
        $commande = $fabrique->create();
        $stockAvant = $this->stock($produit);

        if (null === $attendu) {
            $this->expectException(PaymentException::class);
        }

        try {
            $obtenu = $this->service->complete($commande, $resultat);
            self::assertSame($attendu, $obtenu);
        } finally {
            self::assertEmailCount(0, null, 'Aucun e-mail ne doit partir pour une commande déjà payée ou refusée.');
            self::assertSame($stockAvant, $this->stock($produit), 'Le stock ne doit pas bouger.');
            self::assertSame($statut, $this->statut($commande));
        }
    }

    public function testUnStockInsuffisantModifieEnSqlRefuseLePaiementSousVerrou(): void
    {
        [$commande, $produit] = $this->commandeEnAttente(5, 2);
        // La carte d'identité contient encore stock = 5 : la relecture sous verrou doit voir 1.
        $this->connexion()->executeStatement('UPDATE products SET stock = 1 WHERE id = ?', [$produit->getId()->toBinary()]);

        try {
            $this->service->complete($commande, PaymentResult::Succeeded);
            self::fail('Un PaymentException était attendu.');
        } catch (PaymentException $e) {
            self::assertStringContainsString('Stock insuffisant pour « Oud de test » : 2 demandé(s), 1 disponible(s)', self::enFrancais($e->getTranslatable()));
        }

        self::assertEmailCount(0);
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(1, $this->stock($produit));
    }

    public function testUnProduitSupprimeRefuseLePaiement(): void
    {
        [$commande, $produit] = $this->commandeEnAttente();
        $this->connexion()->executeStatement('DELETE FROM products WHERE id = ?', [$produit->getId()->toBinary()]);
        // La base a passé product_id à NULL (SET NULL) : on repart d'une commande relue, comme dans une vraie requête.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $id = $commande->getId();
        $em->clear();
        $commande = $em->find(Order::class, $id);

        try {
            $this->service->complete($commande, PaymentResult::Succeeded);
            self::fail('Un PaymentException était attendu.');
        } catch (PaymentException $e) {
            self::assertStringContainsString('n\'est plus disponible', self::enFrancais($e->getTranslatable()));
        }

        self::assertEmailCount(0);
        self::assertSame('pending_payment', $this->statut($commande));
    }

    public function testLaGardeBloqueLeStockInsuffisant(): void
    {
        [$commande, $produit] = $this->commandeEnAttente(5, 2);
        $produit->setStock(1);

        self::assertFalse($this->workflow->can($commande, 'pay'));
        $codes = array_map(
            static fn ($b): string => $b->getCode(),
            iterator_to_array($this->workflow->buildTransitionBlockerList($commande, 'pay')),
        );
        self::assertSame(['insufficient_stock'], $codes);
    }

    public function testLaGardeBloqueUnProduitInactif(): void
    {
        [$commande, $produit] = $this->commandeEnAttente();
        $produit->setIsActive(false);

        self::assertFalse($this->workflow->can($commande, 'pay'));
        $codes = array_map(
            static fn ($b): string => $b->getCode(),
            iterator_to_array($this->workflow->buildTransitionBlockerList($commande, 'pay')),
        );
        self::assertSame(['product_unavailable'], $codes);
    }

    public function testLaGardeAutoriseUnStockSuffisant(): void
    {
        [$commande] = $this->commandeEnAttente(2, 2);

        self::assertTrue($this->workflow->can($commande, 'pay'), 'Stock égal à la quantité : le paiement doit être possible.');
    }

    public function testLAbonneDecrementeLeStockSansEnvoyerDEmailHorsPaymentService(): void
    {
        [$commande, $produit] = $this->commandeEnAttente();

        $this->workflow->apply($commande, 'pay');
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertSame(3, $this->stock($produit));
        self::assertEmailCount(0, null, 'L\'e-mail est préparé, jamais envoyé hors PaymentService.');
    }

    public function testUnEmailPrepareNEstPasEnvoyeSiLaTransactionEchoue(): void
    {
        [$commande, $produit] = $this->commandeEnAttente();
        // Un écouteur tardif fait échouer la transaction APRÈS que l'abonné a préparé l'e-mail.
        self::getContainer()->get('event_dispatcher')->addListener(
            'workflow.order_process.completed.pay',
            static function (): never {
                throw new \RuntimeException('échec simulé');
            },
            -100,
        );

        try {
            $this->service->complete($commande, PaymentResult::Succeeded);
            self::fail('Une exception était attendue.');
        } catch (\RuntimeException $e) {
            self::assertSame('échec simulé', $e->getMessage());
        }

        // Le message préparé a été écarté : même un envoi explicite n'envoie rien.
        self::getContainer()->get(OrderConfirmationMailer::class)->sendPrepared($commande);
        self::assertEmailCount(0, null, 'Aucun e-mail ne doit partir si la transaction échoue.');
        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit), 'La transaction annulée ne doit pas décrémenter le stock.');
    }

    public function testUneExpirationDeVerrouDonneUnePaymentExceptionSansEmail(): void
    {
        [$commande, $produit] = $this->commandeEnAttente();

        // Simule une expiration de verrou levée pendant la transition `pay`.
        self::getContainer()->get('event_dispatcher')->addListener(
            'workflow.order_process.completed.pay',
            static function (): void {
                throw new LockWaitTimeoutException(new class('Lock wait timeout exceeded') extends \Exception implements DriverException {
                    public function getSQLState(): string
                    {
                        return 'HY000';
                    }
                }, null);
            },
            -100,
        );

        try {
            $this->service->complete($commande, PaymentResult::Succeeded);
            self::fail('Une PaymentException était attendue.');
        } catch (PaymentException $e) {
            self::assertSame('Le paiement n\'a pas pu être finalisé, veuillez réessayer.', self::enFrancais($e->getTranslatable()));
        }

        self::assertSame('pending_payment', $this->statut($commande));
        self::assertSame(5, $this->stock($produit));
        self::assertEmailCount(0);
    }
}
