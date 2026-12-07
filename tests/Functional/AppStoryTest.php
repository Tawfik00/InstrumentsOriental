<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Story\AppStory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Smoke test des données de démo : la story se charge et les commandes ont des statuts variés.
 */
final class AppStoryTest extends KernelTestCase
{
    use Factories;
    use MailerAssertionsTrait;
    use ResetDatabase;

    public function testLaStoryChargeCinqCommandesDeStatutsDistinctsSansPanier(): void
    {
        self::bootKernel();
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $statuts = array_map(
            static fn (Order $o): string => $o->getStatus()->value,
            $em->getRepository(Order::class)->findAll(),
        );
        sort($statuts);

        self::assertSame(['cancelled', 'paid', 'pending_payment', 'refunded', 'shipped'], $statuts);
        self::assertNotContains(OrderStatus::Cart->value, $statuts, 'Aucune commande de démo ne doit rester au statut « panier ».');
    }

    public function testLesCommandesDeDemoNeContiennentNiLeDudukNiLeProduitInactif(): void
    {
        self::bootKernel();
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $noms = $em->getConnection()->fetchFirstColumn('SELECT DISTINCT product_name FROM order_items');

        self::assertNotContains('Duduk arménien', $noms);
        self::assertNotContains('Oud de collection « Bagdad »', $noms);
    }

    public function testLeTotalDesCommandesDeDemoCorrespondALaSommeDesLignesEnCentimes(): void
    {
        self::bootKernel();
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $ecarts = $em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM orders o WHERE o.total_in_cents <> (SELECT SUM(i.unit_price_in_cents * i.quantity) FROM order_items i WHERE i.order_id = o.id)',
        );

        self::assertSame(0, (int) $ecarts, 'Le total stocké doit égaler la somme des lignes.');
    }

    public function testLeCompteAdministrateurNAAucuneCommande(): void
    {
        self::bootKernel();
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $nombre = $em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM orders o JOIN users u ON u.id = o.user_id WHERE u.email = ?',
            ['admin@instruments-oriental.test'],
        );

        self::assertSame(0, (int) $nombre);
    }

    public function testLesCommandesPayeesDeDemoDecremententLeStockSansEnvoyerDEmail(): void
    {
        self::bootKernel();
        AppStory::load();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $stocks = $em->getConnection()->fetchAllKeyValue('SELECT name, stock FROM products');
        $attendus = [
            'Oud de Damas' => 3,
            'Riq' => 7,
            'Daf' => 8,
            'Derbouka' => 14,
            'Ney' => 10,
        ];
        foreach ($attendus as $fragment => $stock) {
            $trouves = array_filter($stocks, static fn (string $nom): bool => str_contains($nom, $fragment), \ARRAY_FILTER_USE_KEY);
            self::assertNotSame([], $trouves, \sprintf('Produit « %s » introuvable.', $fragment));
            self::assertContains($stock, array_map('intval', $trouves), \sprintf('Stock attendu pour « %s » : %d.', $fragment, $stock));
        }
        self::assertEmailCount(0, null, 'Le chargement des fixtures ne doit envoyer aucun e-mail.');
    }
}
