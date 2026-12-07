<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Order;
use App\Exception\OrderAdminException;
use App\Service\OrderAdminService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Transitions du workflow `order_process` déclenchées depuis le back-office (POST + jeton CSRF).
 */
#[IsGranted('ROLE_ADMIN')]
final class OrderTransitionController extends AbstractController
{
    public function __construct(private readonly OrderAdminService $orderAdminService)
    {
    }

    /** Jeton CSRF propre à la commande et à la transition. */
    public static function tokenId(Order $order, string $transition): string
    {
        return 'admin-order-'.$order->getId()->toRfc4122().'-'.$transition;
    }

    #[Route(
        '/admin/commandes/{id}/transition/{transition}',
        name: 'admin_order_transition',
        requirements: ['id' => Requirement::UUID, 'transition' => 'ship|refund|cancel'],
        methods: ['POST'],
    )]
    #[IsCsrfTokenValid(new Expression('"admin-order-" ~ args["order"].getId().toRfc4122() ~ "-" ~ args["transition"]'), tokenKey: '_token')]
    public function apply(#[MapEntity(id: 'id')] Order $order, string $transition): RedirectResponse
    {
        try {
            $this->addFlash('success', $this->orderAdminService->applyTransition($order, $transition));
        } catch (OrderAdminException $e) {
            $this->addFlash('danger', $e->getMessage());
        }

        return $this->redirectToRoute('admin_order_detail', ['entityId' => $order->getId()->toRfc4122()]);
    }
}
