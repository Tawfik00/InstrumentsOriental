<?php

declare(strict_types=1);

namespace App\Story;

use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démo : catalogue d'instruments orientaux, comptes et paniers.
 *
 * Comptes (mot de passe commun : « password ») :
 *  - admin@instruments-oriental.test  (ROLE_ADMIN)
 *  - client@instruments-oriental.test (ROLE_USER)
 *
 * Commandes : cinq commandes aux statuts variés (expédiée, en attente de paiement,
 * annulée, remboursée, payée), obtenus uniquement par transitions du workflow
 * `order_process` (aucun appel à setStatus()). Les commandes payées décrémentent le stock de démo
 * (abonné `completed.pay`) mais n'envoient aucun e-mail (ADR 0006).
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public function build(): void
    {
        $cordes = CategoryFactory::createOne(['name' => 'Cordes', 'slug' => 'cordes', 'position' => 1,
            'description' => 'Luths, cithares et instruments à cordes pincées du monde arabe et ottoman.']);
        $vents = CategoryFactory::createOne(['name' => 'Vents', 'slug' => 'vents', 'position' => 2,
            'description' => 'Flûtes de roseau et instruments à anche double.']);
        $percussions = CategoryFactory::createOne(['name' => 'Percussions', 'slug' => 'percussions', 'position' => 3,
            'description' => 'Tambours sur cadre et à gobelet, cymbalettes et sonnailles.']);

        $oudDamas = ProductFactory::createOne([
            'category' => $cordes, 'name' => 'Oud de Damas', 'priceInCents' => 129000, 'stock' => 4,
            'imageFilename' => 'oud-damas.jpg',
            'description' => 'Oud syrien à onze cordes, table en épicéa et coque en noyer de seize côtes, réalisé à la main dans un atelier de luthier de la vieille ville de Damas. Chevalet en ébène, rosace ajourée à la main, son chaud et rond.',
        ]);
        $oudTurc = ProductFactory::createOne([
            'category' => $cordes, 'name' => 'Oud turc d\'Istanbul', 'priceInCents' => 169000, 'stock' => 2,
            'imageFilename' => 'oud-turc.jpg',
            'description' => 'Oud de tradition stambouliote, accordé plus haut et au son brillant. Coque en acajou de vingt et une côtes, table en épicéa de montagne, vernis à la gomme-laque appliqué en plusieurs couches.',
        ]);
        ProductFactory::createOne([
            'category' => $cordes, 'name' => 'Oud de collection « Bagdad »', 'priceInCents' => 420000, 'stock' => 1,
            'imageFilename' => 'oud-collection.jpg', 'isActive' => false,
            'description' => 'Pièce unique d\'un maître luthier irakien : coque en palissandre de Madagascar, filets en os et nacre, manche en ébène. Retirée de la vente (démonstration d\'un produit inactif).',
        ]);
        $qanunEgypte = ProductFactory::createOne([
            'category' => $cordes, 'name' => 'Qanûn égyptien', 'priceInCents' => 98000, 'stock' => 3,
            'imageFilename' => 'qanun-egyptien.jpg',
            'description' => 'Cithare sur table à soixante-douze cordes, caisse en noyer incrustée de nacre, leviers de micro-intervalles (mandals) en laiton. Fabriqué au Caire selon la tradition des ateliers de Khan el-Khalili.',
        ]);
        ProductFactory::createOne([
            'category' => $cordes, 'name' => 'Qanûn turc', 'priceInCents' => 115000, 'stock' => 2,
            'imageFilename' => 'qanun-turc.jpg',
            'description' => 'Qanûn de concert à peau de poisson, caisse en érable et noyer, mécanique de leviers précise permettant les maqâms les plus subtils. Livré avec ses plectres en corne.',
        ]);

        $neyKurde = ProductFactory::createOne([
            'category' => $vents, 'name' => 'Ney en roseau (ton ré)', 'priceInCents' => 18500, 'stock' => 12,
            'imageFilename' => 'ney-kurde.jpg',
            'description' => 'Flûte oblique à six trous et un pour le pouce, taillée dans un roseau d\'Arundo donax séché trois ans. Embouchure en corne de buffle, sonorité soufflée et mystique.',
        ]);
        ProductFactory::createOne([
            'category' => $vents, 'name' => 'Ney turc (Kız neyi)', 'priceInCents' => 22000, 'stock' => 8,
            'imageFilename' => 'ney-turc.jpg',
            'description' => 'Ney de la tradition mevlevi, tonalité aiguë, fabriqué à Konya. Bagues en laiton ciselé, finition cirée à la main.',
        ]);
        $duduk = ProductFactory::createOne([
            'category' => $vents, 'name' => 'Duduk arménien', 'priceInCents' => 31000, 'stock' => 0,
            'imageFilename' => 'duduk-armenien.jpg',
            'description' => 'Hautbois à anche double, en bois d\'abricotier (Prunus armeniaca), travaillé par un facteur d\'Erevan. Timbre chaud et voilé, livré avec trois anches (actuellement en rupture de stock).',
        ]);

        $derbouka = ProductFactory::createOne([
            'category' => $percussions, 'name' => 'Derbouka en cuivre repoussé', 'priceInCents' => 12500, 'stock' => 15,
            'imageFilename' => 'derbouka-cuivre.jpg',
            'description' => 'Tambour à gobelet en cuivre repoussé et ciselé, peau de chèvre tendue à la colle. Attaque claire, idéale pour le dum, le tek et les roulements du maqsoum.',
        ]);
        $daf = ProductFactory::createOne([
            'category' => $percussions, 'name' => 'Daf persan', 'priceInCents' => 8900, 'stock' => 10,
            'imageFilename' => 'daf-persan.jpg',
            'description' => 'Tambour sur cadre profond en bois de hêtre cintré, peau de chèvre et cent vingt-quatre anneaux de métal. Fabriqué à Chiraz, instrument d\'accompagnement des chants soufis.',
        ]);
        ProductFactory::createOne([
            'category' => $percussions, 'name' => 'Bendir marocain', 'priceInCents' => 11000, 'stock' => 7,
            'imageFilename' => 'bendir-marocain.jpg',
            'description' => 'Tambour sur cadre en cèdre de l\'Atlas avec timbre en boyau tendu sous la peau, qui lui donne son souffle rauque caractéristique. Diamètre 38 cm.',
        ]);
        $riq = ProductFactory::createOne([
            'category' => $percussions, 'name' => 'Riq égyptien', 'priceInCents' => 14500, 'stock' => 9,
            'imageFilename' => 'riq-egyptien.jpg',
            'description' => 'Tambourin arabe à cinq paires de cymbalettes en laiton, cadre incrusté de nacre, peau de poisson. L\'instrument-roi de l\'orchestre de musique arabe classique.',
        ]);

        $admin = UserFactory::new()->admin()->create([
            'email' => 'admin@instruments-oriental.test', 'firstName' => 'Amina', 'lastName' => 'Administratrice',
        ]);
        $client = UserFactory::createOne([
            'email' => 'client@instruments-oriental.test', 'firstName' => 'Karim', 'lastName' => 'Benali',
        ]);
        $leila = UserFactory::createOne([
            'email' => 'leila.haddad@instruments-oriental.test', 'firstName' => 'Leïla', 'lastName' => 'Haddad',
        ]);
        $julien = UserFactory::createOne([
            'email' => 'julien.moreau@instruments-oriental.test', 'firstName' => 'Julien', 'lastName' => 'Moreau',
        ]);

        // Commandes de démo : lignes via Order::addItem(), statuts via le workflow `order_process`
        // (jamais le duduk en rupture de stock, ni le produit inactif). Le compte admin n'a aucune commande.
        OrderFactory::new(['user' => $client])->withItems([[$oudDamas, 1], [$riq, 2]])->shipped()->create();
        OrderFactory::new(['user' => $client])->withItems([[$neyKurde, 1]])->pendingPayment()->create();
        OrderFactory::new(['user' => $leila])->withItems([[$qanunEgypte, 1]])->cancelled()->create();
        OrderFactory::new(['user' => $leila])->withItems([[$daf, 1]])->refunded()->create();
        OrderFactory::new(['user' => $julien])->withItems([[$derbouka, 1], [$daf, 1], [$neyKurde, 2]])->paid()->create();

        $this->addState('admin', $admin);
        $this->addState('client', $client);
        $this->addState('oudDamas', $oudDamas);
        $this->addState('oudTurc', $oudTurc);
        $this->addState('duduk', $duduk);
    }
}
