<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Product;
use App\Exception\CartException;
use App\Repository\ProductRepository;
use App\Service\CartService;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class CartServiceTest extends TestCase
{
    private Session $session;
    private RequestStack $requestStack;

    /** @var array<string, Product> catalogue simulé, indexé par UUID RFC 4122 (produits actifs uniquement) */
    private array $catalogue = [];

    /** @var Stub&ProductRepository */
    private ProductRepository $repository;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $this->requestStack = new RequestStack();
        $this->requestStack->push($request);

        $this->catalogue = [];
        $this->repository = $this->createStub(ProductRepository::class);
        $this->repository->method('findOneActive')->willReturnCallback(
            fn (string $id): ?Product => $this->catalogue[Uuid::fromString($id)->toRfc4122()] ?? null,
        );
        $this->repository->method('findActiveByIds')->willReturnCallback(
            function (array $ids): array {
                $trouves = [];
                foreach ($ids as $id) {
                    $cle = $id->toRfc4122();
                    if (isset($this->catalogue[$cle])) {
                        $trouves[$cle] = $this->catalogue[$cle];
                    }
                }

                return $trouves;
            },
        );
    }

    private function produit(int $prix = 1000, int $stock = 20, string $nom = 'Oud', bool $actif = true): Product
    {
        $produit = (new Product())->setName($nom)->setPriceInCents($prix)->setStock($stock)->setIsActive($actif);
        if ($actif) {
            $this->catalogue[$produit->getId()->toRfc4122()] = $produit;
        }

        return $produit;
    }

    private function service(?ProductRepository $repository = null): CartService
    {
        return new CartService($this->requestStack, $repository ?? $this->repository);
    }

    /** @return array<string, int> */
    private function panierEnSession(): array
    {
        return $this->session->get(CartService::SESSION_KEY, []);
    }

    public function testAjoutNominalStockeUneCleRfc4122EnMinusculesEtUneValeurEntiere(): void
    {
        $produit = $this->produit();
        $id = $produit->getId()->toRfc4122();

        $quantite = $this->service()->add($id);

        self::assertSame(1, $quantite);
        self::assertSame([$id => 1], $this->panierEnSession(), 'La session doit contenir [uuid => int].');
        self::assertSame(strtolower($id), array_key_first($this->panierEnSession()));
    }

    public function testAjoutCumuleLesQuantites(): void
    {
        $id = $this->produit()->getId()->toRfc4122();
        $service = $this->service();

        $service->add($id, 2);
        $quantite = $service->add($id, 3);

        self::assertSame(5, $quantite);
        self::assertSame([$id => 5], $this->panierEnSession());
    }

    public function testUnUuidEnMajusculesEstNormaliseSansCreerDeDoublon(): void
    {
        $id = $this->produit()->getId()->toRfc4122();
        $service = $this->service();

        $service->add($id);
        $service->add(strtoupper($id));

        self::assertSame([$id => 2], $this->panierEnSession(), 'Une seule ligne en minuscules est attendue.');
    }

    public function testLaQuantiteEstPlafonneeADixParLigne(): void
    {
        $id = $this->produit(1000, 50)->getId()->toRfc4122();
        $service = $this->service();

        self::assertSame(8, $service->add($id, 8));
        self::assertSame(10, $service->add($id, 8), 'Le plafond de 10 doit être respecté lors du cumul.');
        self::assertSame([$id => 10], $this->panierEnSession());
    }

    public function testLaQuantiteEstPlafonneeAuStock(): void
    {
        $id = $this->produit(1000, 3)->getId()->toRfc4122();

        self::assertSame(3, $this->service()->add($id, 5), 'Stock 3, ajout de 5 : résultat 3.');
        self::assertSame([$id => 3], $this->panierEnSession());
    }

    public function testUneQuantiteNulleOuNegativeEstRefuseSansInterrogerLeRepository(): void
    {
        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(self::never())->method('findOneActive');
        $repository->expects(self::never())->method('findActiveByIds');
        $service = $this->service($repository);
        $id = $this->produit()->getId()->toRfc4122();

        foreach ([0, -1] as $quantite) {
            try {
                $service->add($id, $quantite);
                self::fail(\sprintf('Une CartException était attendue pour la quantité %d.', $quantite));
            } catch (CartException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame([], $this->panierEnSession());
    }

    public function testUnUuidInvalideEstRefuseSansInterrogerLeRepository(): void
    {
        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(self::never())->method('findOneActive');
        $repository->expects(self::never())->method('findActiveByIds');

        $this->expectException(CartException::class);

        $this->service($repository)->add('pas-un-uuid');
    }

    public function testUnProduitInconnuEstRefuse(): void
    {
        $this->expectException(CartException::class);

        $this->service()->add(Uuid::v7()->toRfc4122());
    }

    public function testUnProduitInactifEstRefuse(): void
    {
        $inactif = $this->produit(1000, 5, 'Qanûn', false);

        $this->expectException(CartException::class);

        $this->service()->add($inactif->getId()->toRfc4122());
    }

    public function testUnProduitEnRuptureDeStockEstRefuse(): void
    {
        $id = $this->produit(1000, 0)->getId()->toRfc4122();

        try {
            $this->service()->add($id);
            self::fail('Un produit en rupture de stock doit être refusé.');
        } catch (CartException $e) {
            self::assertSame('cart.error.out_of_stock', $e->getTranslatable()->getMessage(), 'La clé de traduction doit désigner la rupture de stock.');
            self::assertArrayHasKey('name', $e->getTranslatable()->getParameters());
        }
    }

    public function testLaCinquanteEtUniemeLigneEstRefusee(): void
    {
        $service = $this->service();
        for ($i = 0; $i < CartService::MAX_LINES; ++$i) {
            $service->add($this->produit()->getId()->toRfc4122());
        }
        self::assertCount(50, $this->panierEnSession());

        $supplementaire = $this->produit()->getId()->toRfc4122();
        try {
            $service->add($supplementaire);
            self::fail('La 51e ligne aurait dû être refusée.');
        } catch (CartException) {
            self::assertCount(50, $this->panierEnSession(), 'Le panier doit rester à 50 lignes.');
        }
    }

    public function testUneLigneExistanteResteModifiableQuandLePanierEstPlein(): void
    {
        $service = $this->service();
        $premier = $this->produit()->getId()->toRfc4122();
        $service->add($premier);
        for ($i = 1; $i < CartService::MAX_LINES; ++$i) {
            $service->add($this->produit()->getId()->toRfc4122());
        }

        self::assertSame(2, $service->add($premier), 'Une ligne déjà présente doit pouvoir être incrémentée.');
    }

    public function testDefinirLaQuantiteACeroRetireLaLigne(): void
    {
        $id = $this->produit()->getId()->toRfc4122();
        $service = $this->service();
        $service->add($id, 2);

        self::assertSame(0, $service->setQuantity($id, 0));
        self::assertSame([], $this->panierEnSession());
    }

    public function testDefinirLaQuantiteFixeLaValeurPlafonnee(): void
    {
        $id = $this->produit(1000, 4)->getId()->toRfc4122();

        self::assertSame(4, $this->service()->setQuantity($id, 9));
    }

    public function testDecrementerDepuisUnRetireLaLigne(): void
    {
        $id = $this->produit()->getId()->toRfc4122();
        $service = $this->service();
        $service->add($id);

        self::assertSame(0, $service->decrement($id));
        self::assertSame([], $this->panierEnSession(), 'La ligne doit disparaître de la session.');
    }

    public function testDecrementerDiminueLaQuantiteDeUn(): void
    {
        $id = $this->produit()->getId()->toRfc4122();
        $service = $this->service();
        $service->add($id, 3);

        self::assertSame(2, $service->decrement($id));
    }

    public function testIncrementerAjouteUnExemplaire(): void
    {
        $id = $this->produit()->getId()->toRfc4122();
        $service = $this->service();
        $service->add($id);

        self::assertSame(2, $service->increment($id));
    }

    public function testRetirerEstIdempotentEtToleraUnUuidInvalide(): void
    {
        $id = $this->produit()->getId()->toRfc4122();
        $service = $this->service();
        $service->add($id);

        $service->remove($id);
        $service->remove($id);
        $service->remove('pas-un-uuid');

        self::assertSame([], $this->panierEnSession());
    }

    public function testViderSupprimeToutLePanier(): void
    {
        $service = $this->service();
        $service->add($this->produit()->getId()->toRfc4122());
        $service->add($this->produit()->getId()->toRfc4122());

        $service->clear();

        self::assertSame([], $this->panierEnSession());
        self::assertTrue($service->getSummary()->isEmpty());
    }

    public function testLesSousTotauxEtLeTotalSontExactsEnCentimes(): void
    {
        $oud = $this->produit(158000, 5, 'Oud');
        $ney = $this->produit(4500, 5, 'Ney');
        $service = $this->service();
        $service->add($oud->getId()->toRfc4122(), 2);
        $service->add($ney->getId()->toRfc4122(), 1);

        $recap = $service->getSummary();

        self::assertSame(320500, $recap->totalInCents, '158000 x 2 + 4500 = 320500 centimes.');
        self::assertSame(3, $recap->itemCount);
        self::assertCount(2, $recap->lines);
        self::assertSame(316000, $recap->lines[0]->getSubtotalInCents());
        self::assertSame(4500, $recap->lines[1]->getSubtotalInCents());
        self::assertSame([], $recap->notices);
        self::assertSame(320500, $service->getTotalInCents());
        self::assertCount(2, $service->getLines());
    }

    public function testUnRecapitulatifDePanierVideNeLitPasLeRepository(): void
    {
        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(self::never())->method('findActiveByIds');

        $recap = $this->service($repository)->getSummary();

        self::assertTrue($recap->isEmpty());
        self::assertSame(0, $recap->totalInCents);
    }

    public function testUnProduitDevenuIndisponibleEstPurgeAvecNoticeEtSessionReecrite(): void
    {
        $garde = $this->produit(1000, 5, 'Daf');
        $disparu = $this->produit(2000, 5, 'Riq');
        $service = $this->service();
        $service->add($garde->getId()->toRfc4122(), 2);
        $service->add($disparu->getId()->toRfc4122(), 1);

        unset($this->catalogue[$disparu->getId()->toRfc4122()]);
        $recap = $service->getSummary();

        self::assertCount(1, $recap->lines);
        self::assertSame(2000, $recap->totalInCents);
        self::assertCount(1, $recap->notices, 'Une notice de retrait est attendue.');
        self::assertSame([$garde->getId()->toRfc4122() => 2], $this->panierEnSession(), 'La session doit être réécrite sans le produit purgé.');
    }

    public function testUnProduitEnRuptureEstPurgeAvecNoticeNommantLeProduit(): void
    {
        $produit = $this->produit(1000, 5, 'Duduk');
        $service = $this->service();
        $service->add($produit->getId()->toRfc4122(), 2);

        $produit->setStock(0);
        $recap = $service->getSummary();

        self::assertTrue($recap->isEmpty());
        self::assertSame('cart.notice.product_removed', $recap->notices[0]->getMessage(), 'La notice doit être un message traduisible.');
        self::assertSame('Duduk', $recap->notices[0]->getParameters()['name'] ?? null, 'La notice doit nommer le produit retiré.');
        self::assertSame([], $this->panierEnSession());
    }

    public function testUnStockBaisseRamenelaQuantiteAvecNotice(): void
    {
        $produit = $this->produit(1000, 10, 'Derbouka');
        $id = $produit->getId()->toRfc4122();
        $service = $this->service();
        $service->add($id, 6);

        $produit->setStock(2);
        $recap = $service->getSummary();

        self::assertSame(2, $recap->lines[0]->quantity);
        self::assertSame(2000, $recap->totalInCents);
        self::assertSame(2, $recap->itemCount);
        self::assertCount(1, $recap->notices);
        self::assertSame([$id => 2], $this->panierEnSession(), 'La session doit refléter la quantité ramenée.');
    }

    public function testUneSessionCorrompueEstIgnoree(): void
    {
        $this->session->set(CartService::SESSION_KEY, 'corrompu');

        self::assertTrue($this->service()->getSummary()->isEmpty());
        self::assertSame(0, $this->service()->getItemCount());
    }

    public function testLesEntreesMalFormeesDeLaSessionSontIgnorees(): void
    {
        $valide = $this->produit()->getId()->toRfc4122();
        $this->session->set(CartService::SESSION_KEY, [
            'pas-un-uuid' => 3,
            $valide => 2,
            Uuid::v7()->toRfc4122() => '5',
            Uuid::v7()->toRfc4122() => 0,
        ]);

        $recap = $this->service()->getSummary();

        self::assertCount(1, $recap->lines);
        self::assertSame(2, $recap->itemCount);
        self::assertSame(2000, $recap->totalInCents);
    }

    public function testLeNombreDArticlesVautZeroSansSessionDemarree(): void
    {
        self::assertFalse($this->session->isStarted());

        self::assertSame(0, $this->service()->getItemCount());
        self::assertFalse($this->session->isStarted(), 'Lire le compteur ne doit pas démarrer la session.');
    }

    public function testLeNombreDArticlesEstLaSommeDesQuantites(): void
    {
        $service = $this->service();
        $service->add($this->produit()->getId()->toRfc4122(), 3);
        $service->add($this->produit()->getId()->toRfc4122(), 2);

        self::assertSame(5, $service->getItemCount());
    }

    public function testLaQuantiteDUnProduitAbsentOuInvalideVautZero(): void
    {
        $service = $this->service();

        self::assertSame(0, $service->getQuantity('pas-un-uuid'));
        self::assertSame(0, $service->getQuantity(Uuid::v7()->toRfc4122()));
    }
}
