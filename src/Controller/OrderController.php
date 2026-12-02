<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Order;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class OrderController extends AbstractController
{
    #[Route('/compte/commandes/{id}', name: 'app_order_show', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: 404)]
    public function show(#[MapEntity(id: 'id')] Order $order): Response
    {
        return $this->render('order/show.html.twig', ['order' => $order]);
    }
}
