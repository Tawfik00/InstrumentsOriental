<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\Order;
use App\Entity\User;
use App\Security\Voter\OrderVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class OrderVoterTest extends TestCase
{
    private function jeton(?User $utilisateur): TokenInterface
    {
        if (null === $utilisateur) {
            $jeton = $this->createStub(TokenInterface::class);
            $jeton->method('getUser')->willReturn(null);

            return $jeton;
        }

        return new UsernamePasswordToken($utilisateur, 'main', $utilisateur->getRoles());
    }

    public function testLeProprietaireEstAutorise(): void
    {
        $proprietaire = new User();
        $commande = new Order($proprietaire);

        self::assertSame(VoterInterface::ACCESS_GRANTED, (new OrderVoter())->vote($this->jeton($proprietaire), $commande, [OrderVoter::VIEW]));
    }

    public function testUnAutreUtilisateurEstRefuse(): void
    {
        $commande = new Order(new User());

        self::assertSame(VoterInterface::ACCESS_DENIED, (new OrderVoter())->vote($this->jeton(new User()), $commande, [OrderVoter::VIEW]));
    }

    public function testUnAdministrateurNEstPasAutoriseSurLaCommandeDAutrui(): void
    {
        $admin = new User();
        $admin->setRoles(['ROLE_ADMIN']);
        $commande = new Order(new User());

        self::assertSame(VoterInterface::ACCESS_DENIED, (new OrderVoter())->vote($this->jeton($admin), $commande, [OrderVoter::VIEW]));
    }

    public function testUnAnonymeEstRefuse(): void
    {
        $commande = new Order(new User());

        self::assertSame(VoterInterface::ACCESS_DENIED, (new OrderVoter())->vote($this->jeton(null), $commande, [OrderVoter::VIEW]));
    }

    public function testUnSujetSansRapportOuUnAutreAttributEstIgnore(): void
    {
        $utilisateur = new User();
        $voter = new OrderVoter();

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->jeton($utilisateur), new \stdClass(), [OrderVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($this->jeton($utilisateur), new Order($utilisateur), ['AUTRE_ATTRIBUT']));
    }

    public function testLePaiementEstReserveAuProprietaire(): void
    {
        $proprietaire = new User();
        $admin = new User();
        $admin->setRoles(['ROLE_ADMIN']);
        $commande = new Order($proprietaire);
        $voter = new OrderVoter();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($this->jeton($proprietaire), $commande, [OrderVoter::PAY]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->jeton(new User()), $commande, [OrderVoter::PAY]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->jeton($admin), $commande, [OrderVoter::PAY]), 'L\'administrateur ne peut pas payer la commande d\'autrui.');
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($this->jeton(null), $commande, [OrderVoter::PAY]));
    }
}
