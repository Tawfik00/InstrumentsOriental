<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\OrderAdminException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applique, depuis le back-office, une transition du workflow `order_process` à une commande.
 *
 * Rôles : le workflow reste sans garde de rôle (les fixtures appliquent `ship` et `refund` en CLI,
 * sans utilisateur ni jeton). La restriction à ROLE_ADMIN est portée par le pare-feu (`^/admin`)
 * et par le contrôleur ; ce service ne la vérifie pas.
 *
 * Remboursement : aucune remise en stock automatique. La marchandise n'est pas forcément
 * retournée ; l'administrateur ajuste le stock à la main dans le CRUD Produits.
 *
 * Après une exception, l'EntityManager est fermé : l'appelant ne doit plus accéder à la base.
 */
class OrderAdminService
{
    /** Liste blanche des transitions du back-office : transition => libellé de l'action. */
    public const TRANSITIONS = [
        'ship' => 'Marquer comme expédiée',
        'refund' => 'Rembourser',
        'cancel' => 'Annuler',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Applique la transition sous verrou de ligne et renvoie le message de succès.
     *
     * @throws OrderAdminException transition hors liste blanche ou impossible pour le statut courant
     */
    public function applyTransition(Order $order, string $transition): string
    {
        if (!isset(self::TRANSITIONS[$transition])) {
            throw OrderAdminException::notAllowed($transition);
        }

        try {
            $this->entityManager->wrapInTransaction(function () use ($order, $transition): void {
                // Verrou de ligne et relecture du statut : une action concurrente attend ici.
                $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

                // Au back-office, `cancel` ne concerne que les commandes en attente de paiement.
                $allowed = 'cancel' !== $transition || OrderStatus::PendingPayment === $order->getStatus();

                if (!$allowed || !$this->orderProcess->can($order, $transition)) {
                    throw OrderAdminException::impossible(self::TRANSITIONS[$transition], $order->getStatus()->label());
                }

                $this->orderProcess->apply($order, $transition);
                $this->entityManager->flush();
            });
        } catch (RetryableException) {
            throw OrderAdminException::retry();
        }

        $this->logger->info('Back-office : transition {transition} appliquée à la commande {reference}', [
            'transition' => $transition,
            'reference' => $order->getReference(),
        ]);

        return \sprintf('Commande %s : statut passé à « %s ».', $order->getReference(), $order->getStatus()->label());
    }
}
