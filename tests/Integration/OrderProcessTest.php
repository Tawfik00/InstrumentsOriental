<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\WorkflowInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Machine à états `order_process` : transitions autorisées et refusées.
 */
final class OrderProcessTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private WorkflowInterface $workflow;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->workflow = self::getContainer()->get('state_machine.order_process');
    }

    /**
     * Commande d'une ligne au statut « panier », non encore passée par le workflow.
     */
    private function panier(): Order
    {
        $produit = ProductFactory::createOne(['priceInCents' => 12500, 'stock' => 5]);

        return OrderFactory::new()->withItems([[$produit, 2]])->create();
    }

    /**
     * @param list<string> $transitions
     */
    private function appliquer(Order $commande, array $transitions): void
    {
        foreach ($transitions as $transition) {
            $this->workflow->apply($commande, $transition);
        }
    }

    public function testLeParcoursCompletMeneDuPanierAuRemboursement(): void
    {
        $commande = $this->panier();
        self::assertSame(OrderStatus::Cart, $commande->getStatus());

        $this->workflow->apply($commande, 'checkout');
        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());

        $this->workflow->apply($commande, 'pay');
        self::assertSame(OrderStatus::Paid, $commande->getStatus());

        $this->workflow->apply($commande, 'ship');
        self::assertSame(OrderStatus::Shipped, $commande->getStatus());

        $this->workflow->apply($commande, 'refund');
        self::assertSame(OrderStatus::Refunded, $commande->getStatus());
    }

    public function testUneCommandePayeePeutEtreRembourseeSansExpedition(): void
    {
        $commande = $this->panier();
        $this->appliquer($commande, ['checkout', 'pay', 'refund']);

        self::assertSame(OrderStatus::Refunded, $commande->getStatus());
    }

    public function testUnPanierPeutEtreAnnule(): void
    {
        $commande = $this->panier();
        $this->workflow->apply($commande, 'cancel');

        self::assertSame(OrderStatus::Cancelled, $commande->getStatus());
    }

    public function testUneCommandeEnAttenteDePaiementPeutEtreAnnulee(): void
    {
        $commande = $this->panier();
        $this->appliquer($commande, ['checkout', 'cancel']);

        self::assertSame(OrderStatus::Cancelled, $commande->getStatus());
    }

    /**
     * @return iterable<string, array{0: list<string>, 1: string}>
     */
    public static function transitionsRefusees(): iterable
    {
        yield 'payer un panier' => [[], 'pay'];
        yield 'expédier un panier' => [[], 'ship'];
        yield 'rembourser un panier' => [[], 'refund'];
        yield 'expédier une commande non payée' => [['checkout'], 'ship'];
        yield 'rembourser une commande non payée' => [['checkout'], 'refund'];
        yield 'valider deux fois' => [['checkout'], 'checkout'];
        yield 'annuler une commande payée' => [['checkout', 'pay'], 'cancel'];
        yield 'payer deux fois' => [['checkout', 'pay'], 'pay'];
        yield 'annuler une commande expédiée' => [['checkout', 'pay', 'ship'], 'cancel'];
        yield 'revalider une commande payée' => [['checkout', 'pay'], 'checkout'];
        yield 'payer une commande annulée' => [['checkout', 'cancel'], 'pay'];
        yield 'valider une commande annulée' => [['cancel'], 'checkout'];
        yield 'annuler deux fois' => [['cancel'], 'cancel'];
        yield 'expédier une commande annulée' => [['checkout', 'cancel'], 'ship'];
        yield 'rembourser une commande annulée' => [['checkout', 'cancel'], 'refund'];
        yield 'payer une commande remboursée' => [['checkout', 'pay', 'refund'], 'pay'];
        yield 'expédier une commande remboursée' => [['checkout', 'pay', 'refund'], 'ship'];
        yield 'annuler une commande remboursée' => [['checkout', 'pay', 'refund'], 'cancel'];
        yield 'rembourser deux fois' => [['checkout', 'pay', 'refund'], 'refund'];
    }

    /**
     * @param list<string> $prealables
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('transitionsRefusees')]
    public function testUneTransitionInterditeEstRefuseeEtLeStatutNeBougePas(array $prealables, string $transition): void
    {
        $commande = $this->panier();
        $this->appliquer($commande, $prealables);
        $statutAvant = $commande->getStatus();

        self::assertFalse($this->workflow->can($commande, $transition), \sprintf('La transition « %s » ne devrait pas être possible depuis « %s ».', $transition, $statutAvant->value));

        try {
            $this->workflow->apply($commande, $transition);
            self::fail(\sprintf('La transition « %s » aurait dû être refusée.', $transition));
        } catch (\Symfony\Component\Workflow\Exception\LogicException) {
            // refus attendu
        }

        self::assertSame($statutAvant, $commande->getStatus(), 'Le statut ne doit pas changer après un refus.');
    }

    public function testLeWorkflowIgnoreLesTransitionsInconnues(): void
    {
        $commande = $this->panier();

        $this->expectException(\Symfony\Component\Workflow\Exception\LogicException::class);
        $this->workflow->apply($commande, 'inexistante');
    }

    public function testLeCheckoutDUneCommandeSansLigneEstBloqueParLaGarde(): void
    {
        $commande = OrderFactory::createOne(); // panier vide

        self::assertFalse($this->workflow->can($commande, 'checkout'));

        try {
            $this->workflow->apply($commande, 'checkout');
            self::fail('Le checkout d\'une commande vide aurait dû être bloqué.');
        } catch (\Symfony\Component\Workflow\Exception\NotEnabledTransitionException $e) {
            $messages = array_map(static fn ($b): string => (new \Symfony\Component\Translation\TranslatableMessage($b->getMessage(), $b->getParameters()))->trans(self::getContainer()->get(\Symfony\Contracts\Translation\TranslatorInterface::class), 'fr'), iterator_to_array($e->getTransitionBlockerList()));
            self::assertContains('La commande ne contient aucun article.', $messages);
        }

        self::assertSame(OrderStatus::Cart, $commande->getStatus());
    }

    public function testLeStatutEstUneEnumEtEstRelueDepuisLaBase(): void
    {
        $commande = OrderFactory::new()
            ->withItems([[ProductFactory::createOne(['priceInCents' => 8900]), 1]])
            ->paid()
            ->create();
        $id = $commande->getId();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $relue = $em->find(Order::class, $id);

        self::assertInstanceOf(Order::class, $relue);
        self::assertSame(OrderStatus::Paid, $relue->getStatus(), 'Le statut relu doit être la BackedEnum OrderStatus::Paid.');
        self::assertSame(
            'paid',
            $em->getConnection()->fetchOne('SELECT status FROM orders WHERE id = ?', [$id->toBinary()]),
            'La valeur stockée en base doit être la chaîne « paid ».',
        );
    }

    public function testUpdatedAtEstRenseigneApresUneTransition(): void
    {
        $commande = $this->panier();
        self::assertNull($commande->getUpdatedAt());

        $this->workflow->apply($commande, 'checkout');

        // @phpstan-ignore staticMethod.impossibleType (le workflow modifie $commande par effet de bord)
        self::assertInstanceOf(\DateTimeImmutable::class, $commande->getUpdatedAt(), 'updatedAt doit être renseigné après une transition.');
    }

    public function testUneLigneNePeutPlusEtreAjouteeHorsDuStatutPanier(): void
    {
        $commande = $this->panier();
        $this->workflow->apply($commande, 'checkout');
        $produit = ProductFactory::createOne();

        $this->expectException(\LogicException::class);
        $commande->addItem($produit, 1);
    }

    public function testLesPlacesDuWorkflowCorrespondentAuxStatuts(): void
    {
        $places = array_keys($this->workflow->getDefinition()->getPlaces());
        $statuts = array_map(static fn (OrderStatus $s): string => $s->value, OrderStatus::cases());

        sort($places);
        sort($statuts);
        self::assertSame($statuts, $places);
    }
}
