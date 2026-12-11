<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Order;
use App\Entity\User;
use App\Service\CartService;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Cookie;

/**
 * Outils communs aux tests fonctionnels du parcours de commande.
 */
trait CheckoutTestTrait
{
    /**
     * Remplit le panier en écrivant directement la session du client (clé de CartService).
     *
     * Choix : c'est la méthode la plus robuste. La LiveAction exige les props hydratées et leur
     * somme de contrôle (`_checksum`, liée au secret du noyau) lues dans le HTML rendu, et
     * `InteractsWithLiveComponents` teste le composant isolément, hors du client HTTP qui porte
     * l'authentification. Ici seul l'état du panier importe : les composants Live relèvent des tests du panier.
     * La session de test (MockFileSessionStorage) est la même que celle lue par l'application.
     *
     * @param array<string, int> $contenu [uuid du produit => quantité]
     */
    private function remplirLePanier(KernelBrowser $client, array $contenu): void
    {
        $session = self::getContainer()->get('session.factory')->createSession();
        $cookie = $client->getCookieJar()->get('MOCKSESSID');

        if (null !== $cookie) {
            $session->setId($cookie->getValue());
        }
        $session->start();
        $session->set(CartService::SESSION_KEY, $contenu);
        $session->save();

        $client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    /**
     * Connecte l'utilisateur puis remplit le panier (loginUser crée la session, le panier s'y ajoute).
     *
     * @param array<string, int> $contenu
     */
    private function connecterAvecPanier(KernelBrowser $client, User $utilisateur, array $contenu): void
    {
        $client->loginUser($utilisateur);
        $this->remplirLePanier($client, $contenu);
    }

    /**
     * Extrait l'empreinte et le jeton CSRF du récapitulatif.
     *
     * @return array{fingerprint: string, _token: string}
     */
    private function lireFormulaireDeConfirmation(KernelBrowser $client): array
    {
        $crawler = $client->request('GET', '/fr/commande/recapitulatif');
        self::assertResponseIsSuccessful();

        return [
            'fingerprint' => (string) $crawler->filter('input[name="fingerprint"]')->attr('value'),
            '_token' => (string) $crawler->filter('input[name="_token"]')->attr('value'),
        ];
    }

    /**
     * Lit le jeton CSRF du formulaire de la page de paiement factice d'une commande.
     *
     * @return array{_token: string}
     */
    private function lireFormulaireDePaiement(KernelBrowser $client, Order $commande): array
    {
        $crawler = $client->request('GET', '/fr/commande/'.$commande->getId()->toRfc4122().'/paiement/simulation');
        self::assertResponseIsSuccessful();

        return ['_token' => (string) $crawler->filter('input[name="_token"]')->attr('value')];
    }
}
