<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Exception\CheckoutException;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Model\Cart\CartSummary;
use App\Repository\ProductRepository;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Tests\Support\TraductionFrancaiseTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Validation de commande : panier -> commande `pending_payment` (snapshot, total en centimes, stock intact).
 */
final class CheckoutServiceTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;
    use TraductionFrancaiseTrait;

    private CartService $panier;
    private CheckoutService $checkout;
    private User $client;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        // Une requête fictive porte une session en mémoire pour CartService.
        $requete = new Request();
        $requete->setSession(new Session(new MockArraySessionStorage()));
        $container->get(RequestStack::class)->push($requete);

        $this->panier = $container->get(CartService::class);
        $this->checkout = $container->get(CheckoutService::class);
        $this->client = UserFactory::createOne();
    }

    private function produit(string $nom, int $prix, int $stock = 10): Product
    {
        return ProductFactory::createOne(['name' => $nom, 'priceInCents' => $prix, 'stock' => $stock, 'imageFilename' => null]);
    }

    private function empreinte(): string
    {
        return $this->panier->getSummary()->getFingerprint();
    }

    /**
     * Nouvel EntityManager : l'ancien est fermé si une transaction a échoué.
     */
    private function em(): EntityManagerInterface
    {
        self::getContainer()->get('doctrine')->resetManager();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }

    private function nombreDeCommandes(): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM orders');
    }

    private function nombreDeLignes(): int
    {
        return (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM order_items');
    }

    public function testLeCasNominalCreeUneCommandeEnAttenteDePaiementPourLUtilisateur(): void
    {
        $oud = $this->produit('Oud', 129000, 4);
        $riq = $this->produit('Riq', 14500, 9);
        $this->panier->add($oud->getId()->toRfc4122(), 1);
        $this->panier->add($riq->getId()->toRfc4122(), 2);

        $commande = $this->checkout->checkout($this->client, $this->empreinte());

        self::assertSame(OrderStatus::PendingPayment, $commande->getStatus());
        self::assertSame($this->client->getId()->toRfc4122(), $commande->getUser()->getId()->toRfc4122());
        self::assertSame(158000, $commande->getTotalInCents(), '1 x 129000 + 2 x 14500 = 158000 centimes.');
        self::assertCount(2, $commande->getItems());

        $relue = $this->em()->find(Order::class, $commande->getId());
        self::assertInstanceOf(Order::class, $relue, 'La commande doit être persistée.');
        self::assertSame(OrderStatus::PendingPayment, $relue->getStatus());
        self::assertSame(158000, $relue->getTotalInCents());

        $lignes = [];
        foreach ($relue->getItems() as $ligne) {
            $lignes[$ligne->getProductName()] = [$ligne->getUnitPriceInCents(), $ligne->getQuantity(), $ligne->getLineTotalInCents()];
        }
        self::assertSame(['Oud' => [129000, 1, 129000], 'Riq' => [14500, 2, 29000]], $lignes);
    }

    public function testLePanierEstVideEtLeStockResteInchange(): void
    {
        $oud = $this->produit('Oud', 129000, 4);
        $this->panier->add($oud->getId()->toRfc4122(), 3);

        $this->checkout->checkout($this->client, $this->empreinte());

        self::assertSame(0, $this->panier->getItemCount(), 'Le panier doit être vidé après la validation.');
        $stock = $this->em()->getConnection()->fetchOne('SELECT stock FROM products WHERE id = ?', [$oud->getId()->toBinary()]);
        self::assertSame(4, (int) $stock, 'Le stock ne se décrémente qu\'au paiement (étape suivante), pas à la validation.');
    }

    public function testLeSnapshotResteFigeQuandLeProduitChangeApresLaCommande(): void
    {
        $oud = $this->produit('Oud de Damas', 129000);
        $this->panier->add($oud->getId()->toRfc4122(), 1);
        $commande = $this->checkout->checkout($this->client, $this->empreinte());
        $idCommande = $commande->getId();

        $em = $this->em();
        $produit = $em->find(Product::class, $oud->getId());
        $produit->setName('Oud renommé')->setPriceInCents(1);
        $em->flush();

        $em = $this->em();
        $ligne = $em->find(Order::class, $idCommande)->getItems()->first();
        self::assertInstanceOf(OrderItem::class, $ligne);
        self::assertSame('Oud de Damas', $ligne->getProductName(), 'Le nom de la ligne doit rester celui de l\'achat.');
        self::assertSame(129000, $ligne->getUnitPriceInCents(), 'Le prix de la ligne doit rester celui de l\'achat.');
        self::assertSame(129000, $em->find(Order::class, $idCommande)->getTotalInCents());
    }

    public function testUnPanierVideLeveUneExceptionEtNeCreeAucuneCommande(): void
    {
        try {
            $this->checkout->checkout($this->client, str_repeat('a', 64));
            self::fail('Un panier vide aurait dû lever une CheckoutException.');
        } catch (CheckoutException $e) {
            self::assertSame('Votre panier est vide.', self::enFrancais($e->getTranslatable()));
        }

        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testUneEmpreinteDifferenteLeveUneExceptionEtConserveLePanier(): void
    {
        $oud = $this->produit('Oud', 129000);
        $this->panier->add($oud->getId()->toRfc4122(), 1);

        try {
            $this->checkout->checkout($this->client, str_repeat('0', 64));
            self::fail('Une empreinte erronée aurait dû lever une CheckoutException.');
        } catch (CheckoutException $e) {
            self::assertStringContainsString('Votre panier a été modifié', self::enFrancais($e->getTranslatable()));
        }

        self::assertSame(1, $this->panier->getItemCount(), 'Le panier doit être conservé.');
        self::assertSame(0, $this->nombreDeCommandes());
    }

    public function testUnPrixModifieEntreLeRecapitulatifEtLaConfirmationEstRefuse(): void
    {
        $oud = $this->produit('Oud', 129000);
        $this->panier->add($oud->getId()->toRfc4122(), 1);
        $empreinteDuRecapitulatif = $this->empreinte();

        $em = $this->em();
        $em->find(Product::class, $oud->getId())->setPriceInCents(139000);
        $em->flush();

        try {
            $this->checkout->checkout($this->client, $empreinteDuRecapitulatif);
            self::fail('Un prix modifié aurait dû lever une CheckoutException.');
        } catch (CheckoutException $e) {
            self::assertStringContainsString('Votre panier a été modifié', self::enFrancais($e->getTranslatable()));
        }

        self::assertSame(1, $this->panier->getItemCount());
        self::assertSame(0, $this->nombreDeCommandes());
    }

    /**
     * Rejoue la validation avec un récapitulatif « périmé » (pris avant la modification en base) :
     * simule une course entre la lecture du panier et la transaction, que seules les
     * vérifications faites dans la transaction peuvent rattraper.
     */
    private function checkoutAvecRecapitulatifPerime(CartSummary $perime): Order
    {
        $container = self::getContainer();
        $em = $this->em();

        $panierPerime = new class($container->get(RequestStack::class), $container->get(ProductRepository::class), $perime) extends CartService {
            public function __construct(RequestStack $requestStack, ProductRepository $productRepository, private readonly CartSummary $fige)
            {
                parent::__construct($requestStack, $productRepository);
            }

            public function getSummary(): CartSummary
            {
                return $this->fige;
            }
        };

        $service = new CheckoutService($em, $panierPerime, $container->get(ProductRepository::class), $container->get('state_machine.order_process'));

        return $service->checkout($em->getReference(User::class, $this->client->getId()), $perime->getFingerprint());
    }

    public function testUnStockQuiChuteDansLaTransactionLeveUneExceptionSansEffetDeBord(): void
    {
        $oud = $this->produit('Oud', 129000, 5);
        $this->panier->add($oud->getId()->toRfc4122(), 3);
        $perime = $this->panier->getSummary();

        $em = $this->em();
        $em->find(Product::class, $oud->getId())->setStock(1);
        $em->flush();

        try {
            $this->checkoutAvecRecapitulatifPerime($perime);
            self::fail('Un stock insuffisant aurait dû lever une CheckoutException.');
        } catch (CheckoutException $e) {
            self::assertSame('Stock insuffisant pour « Oud » : 3 demandé(s), 1 disponible(s).', self::enFrancais($e->getTranslatable()));
        }

        self::assertSame(0, $this->nombreDeCommandes());
        self::assertSame(0, $this->nombreDeLignes());
    }

    public function testUnProduitDevenuInactifDansLaTransactionLeveUneException(): void
    {
        $oud = $this->produit('Oud', 129000);
        $this->panier->add($oud->getId()->toRfc4122(), 1);
        $perime = $this->panier->getSummary();

        $em = $this->em();
        $em->find(Product::class, $oud->getId())->setIsActive(false);
        $em->flush();

        try {
            $this->checkoutAvecRecapitulatifPerime($perime);
            self::fail('Un produit inactif aurait dû lever une CheckoutException.');
        } catch (CheckoutException $e) {
            self::assertSame('« Oud » n\'est plus disponible.', self::enFrancais($e->getTranslatable()));
        }

        self::assertSame(0, $this->nombreDeCommandes());
        self::assertSame(0, $this->nombreDeLignes());
    }

    public function testLeRollbackNeLaisseAucuneLigneQuandLeSecondProduitDevientIndisponible(): void
    {
        $oud = $this->produit('Oud', 129000);
        $ney = $this->produit('Ney', 18500, 8);
        $this->panier->add($oud->getId()->toRfc4122(), 1);
        $this->panier->add($ney->getId()->toRfc4122(), 2);
        $perime = $this->panier->getSummary();

        // Le 1er produit passe la vérification (une ligne est ajoutée), le 2e échoue : tout doit être annulé.
        $em = $this->em();
        $em->find(Product::class, $ney->getId())->setIsActive(false);
        $em->flush();

        try {
            $this->checkoutAvecRecapitulatifPerime($perime);
            self::fail('Le second produit indisponible aurait dû faire échouer toute la commande.');
        } catch (CheckoutException) {
            // attendu
        }

        self::assertSame(0, $this->nombreDeCommandes(), 'Aucune commande ne doit subsister (rollback).');
        self::assertSame(0, $this->nombreDeLignes(), 'Aucune ligne ne doit subsister (rollback).');
    }

    public function testUnStockInsuffisantAvantLaValidationEstSignaleParLePanierLuiMeme(): void
    {
        $oud = $this->produit('Oud', 129000, 5);
        $this->panier->add($oud->getId()->toRfc4122(), 3);
        $empreinte = $this->empreinte();

        $em = $this->em();
        $em->find(Product::class, $oud->getId())->setStock(1);
        $em->flush();

        try {
            $this->checkout->checkout($this->client, $empreinte);
            self::fail('Une quantité ramenée par le panier aurait dû lever une CheckoutException.');
        } catch (CheckoutException $e) {
            self::assertStringContainsString('Votre panier a été modifié', self::enFrancais($e->getTranslatable()));
        }

        self::assertSame(0, $this->nombreDeCommandes());
        self::assertSame(1, $this->panier->getItemCount(), 'La quantité est ramenée à 1 par le panier, jamais supprimée.');
    }

    public function testUnProduitInactifAvantLaValidationVideLePanierEtRefuseLaCommande(): void
    {
        $oud = $this->produit('Oud', 129000);
        $this->panier->add($oud->getId()->toRfc4122(), 1);
        $empreinte = $this->empreinte();

        $em = $this->em();
        $em->find(Product::class, $oud->getId())->setIsActive(false);
        $em->flush();

        try {
            $this->checkout->checkout($this->client, $empreinte);
            self::fail('Un produit inactif aurait dû lever une CheckoutException.');
        } catch (CheckoutException $e) {
            self::assertSame('Votre panier est vide.', self::enFrancais($e->getTranslatable()));
        }

        self::assertSame(0, $this->nombreDeCommandes());
    }
}
