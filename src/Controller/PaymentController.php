<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Payment\PaymentGatewayInterface;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Point d'entrée du paiement, indépendant de la passerelle active.
 */
#[IsGranted('ROLE_USER')]
final class PaymentController extends AbstractController
{
    #[Route('/commande/{id}/paiement', name: 'app_payment_start', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::PAY, subject: 'order', statusCode: 404)]
    public function start(#[MapEntity(id: 'id')] Order $order, PaymentGatewayInterface $gateway): RedirectResponse
    {
        if (OrderStatus::PendingPayment !== $order->getStatus()) {
            $this->addFlash('info', new TranslatableMessage('payment.flash.not_pending'));

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()->toRfc4122()]);
        }

        return $this->redirect($gateway->createPaymentUrl($order));
    }
}
