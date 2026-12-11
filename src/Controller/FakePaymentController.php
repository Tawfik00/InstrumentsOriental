<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\FakePaymentRequest;
use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use App\Exception\PaymentException;
use App\Payment\FakePaymentGateway;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentOutcome;
use App\Security\Voter\OrderVoter;
use App\Service\PaymentService;
use App\Service\UserActionRateLimiter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Interface imitant une passerelle bancaire (simulation) : fait partie de la passerelle factice.
 */
#[IsGranted('ROLE_USER')]
final class FakePaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentGatewayInterface $gateway,
    ) {
    }

    #[Route('/commande/{id}/paiement/simulation', name: 'app_payment_fake', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::PAY, subject: 'order', statusCode: 404)]
    public function show(#[MapEntity(id: 'id')] Order $order): Response
    {
        $this->assertFakeGatewayActive();

        if (OrderStatus::PendingPayment !== $order->getStatus()) {
            $this->addFlash('info', new TranslatableMessage('payment.flash.not_pending'));

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()->toRfc4122()]);
        }

        return $this->render('payment/fake.html.twig', ['order' => $order]);
    }

    #[Route('/commande/{id}/paiement/simulation', name: 'app_payment_fake_submit', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(OrderVoter::PAY, subject: 'order', statusCode: 404)]
    #[IsCsrfTokenValid(new Expression('"payment-" ~ args["order"].getId().toRfc4122()'), tokenKey: '_token')]
    public function submit(
        #[MapEntity(id: 'id')] Order $order,
        #[MapRequestPayload] FakePaymentRequest $request,
        #[CurrentUser] User $user,
        PaymentService $paymentService,
        UserActionRateLimiter $rateLimiter,
    ): RedirectResponse {
        $this->assertFakeGatewayActive();

        if (!$rateLimiter->consumePayment($user)) {
            $this->addFlash('error', new TranslatableMessage(UserActionRateLimiter::MESSAGE));

            return $this->redirectToRoute('app_order_show', ['id' => $order->getId()->toRfc4122()]);
        }

        // Lu avant l'appel : l'EntityManager est fermé après une PaymentException.
        $id = $order->getId()->toRfc4122();

        try {
            $outcome = $paymentService->complete($order, $request->outcome);
        } catch (PaymentException $e) {
            $this->addFlash('error', $e->getTranslatable());

            return $this->redirectToRoute('app_order_show', ['id' => $id]);
        }

        return match ($outcome) {
            PaymentOutcome::Paid => $this->redirectWithFlash('success', new TranslatableMessage('payment.flash.paid'), 'app_order_show', $id),
            PaymentOutcome::AlreadyPaid => $this->redirectWithFlash('info', new TranslatableMessage('payment.flash.already_paid'), 'app_order_show', $id),
            PaymentOutcome::Declined => $this->redirectWithFlash('error', new TranslatableMessage('payment.flash.declined'), 'app_payment_start', $id),
            PaymentOutcome::Cancelled => $this->redirectWithFlash('info', new TranslatableMessage('payment.flash.cancelled'), 'app_order_show', $id),
        };
    }

    private function redirectWithFlash(string $type, TranslatableMessage $message, string $route, string $id): RedirectResponse
    {
        $this->addFlash($type, $message);

        return $this->redirectToRoute($route, ['id' => $id]);
    }

    private function assertFakeGatewayActive(): void
    {
        if (!$this->gateway instanceof FakePaymentGateway) {
            throw $this->createNotFoundException();
        }
    }
}
