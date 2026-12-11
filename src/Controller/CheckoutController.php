<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\CheckoutRequest;
use App\Entity\User;
use App\Exception\CheckoutException;
use App\Service\CartService;
use App\Service\CheckoutService;
use App\Service\UserActionRateLimiter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

#[IsGranted('ROLE_USER')]
final class CheckoutController extends AbstractController
{
    #[Route('/commande/recapitulatif', name: 'app_checkout', methods: ['GET'])]
    public function recap(CartService $cartService): Response
    {
        $summary = $cartService->getSummary();

        if ($summary->isEmpty()) {
            $this->addFlash('error', new TranslatableMessage('cart.flash.empty'));

            return $this->redirectToRoute('app_cart');
        }

        return $this->render('checkout/recap.html.twig', [
            'summary' => $summary,
            'fingerprint' => $summary->getFingerprint(),
        ]);
    }

    #[Route('/commande', name: 'app_checkout_confirm', methods: ['POST'])]
    #[IsCsrfTokenValid('checkout', tokenKey: '_token')]
    public function confirm(
        #[MapRequestPayload] CheckoutRequest $request,
        #[CurrentUser] User $user,
        CheckoutService $checkoutService,
        UserActionRateLimiter $rateLimiter,
    ): RedirectResponse {
        if (!$rateLimiter->consumeCheckout($user)) {
            $this->addFlash('error', new TranslatableMessage(UserActionRateLimiter::MESSAGE));

            return $this->redirectToRoute('app_cart');
        }

        try {
            $order = $checkoutService->checkout($user, $request->fingerprint);
        } catch (CheckoutException $e) {
            $this->addFlash('error', $e->getTranslatable());

            return $this->redirectToRoute('app_cart');
        }

        $this->addFlash('success', new TranslatableMessage('checkout.flash.registered', ['reference' => $order->getReference()]));

        // Point unique de redirection : le paiement, quelle que soit la passerelle (ADR 0006).
        return $this->redirectToRoute('app_payment_start', ['id' => $order->getId()->toRfc4122()]);
    }
}
