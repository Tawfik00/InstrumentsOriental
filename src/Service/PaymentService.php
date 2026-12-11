<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\PaymentException;
use App\Mailer\OrderConfirmationMailer;
use App\Payment\PaymentOutcome;
use App\Payment\PaymentResult;
use App\Repository\ProductRepository;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Applique le résultat d'une passerelle de paiement à une commande, de façon transactionnelle et idempotente.
 *
 * Indépendant de la passerelle : le futur webhook Stripe appellera aussi `complete()`.
 */
class PaymentService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductRepository $productRepository,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
        private readonly OrderConfirmationMailer $confirmationMailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Après une exception, l'EntityManager est fermé : l'appelant ne doit plus accéder à la base.
     *
     * @throws PaymentException refus métier (commande annulée, non payable, stock insuffisant)
     */
    public function complete(Order $order, PaymentResult $result): PaymentOutcome
    {
        try {
            $outcome = $this->entityManager->wrapInTransaction(function () use ($order, $result): PaymentOutcome {
                // Verrou de ligne sur la commande et valeurs fraîches (une requête concurrente attend ici).
                $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);

                return match ($order->getStatus()) {
                    OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Refunded => PaymentOutcome::AlreadyPaid,
                    OrderStatus::Cancelled => PaymentResult::Abandoned === $result
                        ? PaymentOutcome::Cancelled
                        : throw PaymentException::cancelled(),
                    OrderStatus::Cart => throw PaymentException::notPayable(),
                    OrderStatus::PendingPayment => $this->applyResult($order, $result),
                };
            });
        } catch (\Throwable $e) {
            $this->confirmationMailer->discard($order);

            // Expiration de verrou ou interblocage : transaction annulée, l'acheteur peut réessayer.
            if ($e instanceof RetryableException) {
                throw PaymentException::retry();
            }

            throw $e;
        }

        // L'e-mail part seulement une fois le paiement validé en base.
        if (PaymentOutcome::Paid === $outcome) {
            $this->confirmationMailer->sendPrepared($order);
        }

        $this->logger->info('Paiement : {outcome} pour la commande {reference}', [
            'outcome' => $outcome->value,
            'reference' => $order->getReference(),
        ]);

        return $outcome;
    }

    private function applyResult(Order $order, PaymentResult $result): PaymentOutcome
    {
        if (PaymentResult::Declined === $result) {
            return PaymentOutcome::Declined;
        }

        if (PaymentResult::Abandoned === $result) {
            $this->orderProcess->apply($order, 'cancel');

            return PaymentOutcome::Cancelled;
        }

        // Verrou des produits AVANT la garde, pour qu'elle lise des valeurs fraîches et verrouillées.
        $ids = [];
        foreach ($order->getItems() as $item) {
            $product = $item->getProduct();
            if (null !== $product) {
                $ids[] = $product->getId();
            }
        }
        $this->productRepository->findByIdsForPayment($ids);

        try {
            $this->orderProcess->apply($order, 'pay');
        } catch (NotEnabledTransitionException $e) {
            $blocker = null;
            foreach ($e->getTransitionBlockerList() as $blocker) {
                break;
            }

            throw PaymentException::refused(null === $blocker ? null : new TranslatableMessage($blocker->getMessage(), $blocker->getParameters()));
        } catch (PaymentException $e) { // @phpstan-ignore catch.neverThrown (levée par les abonnés du workflow)
            throw $e;
        } catch (\DomainException) { // @phpstan-ignore catch.neverThrown (levée par les abonnés du workflow)
            // Garde-fou de Product::decreaseStock().
            throw PaymentException::stockChanged();
        }

        return PaymentOutcome::Paid;
    }
}
