<?php

declare(strict_types=1);

namespace App\Mailer;

use App\Entity\Order;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * E-mail de confirmation de commande : préparé pendant la transaction, envoyé après le commit.
 */
final class OrderConfirmationMailer implements ResetInterface
{
    /** @var array<string, TemplatedEmail> e-mails préparés, indexés par UUID de commande */
    private array $prepared = [];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'MAILER_FROM')]
        private readonly string $sender,
        private readonly TranslatorInterface $translator,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * L'e-mail est rédigé dans la locale de la requête en cours (celle de la page de paiement de l'acheteur).
     */
    public function prepare(Order $order): void
    {
        $locale = $this->localeSwitcher->getLocale();
        $user = $order->getUser();

        $lines = [];
        foreach ($order->getItems() as $item) {
            // Lecture du snapshot uniquement, jamais du produit courant.
            $lines[] = [
                'name' => $item->getProductName(),
                'quantity' => $item->getQuantity(),
                'unitPriceInCents' => $item->getUnitPriceInCents(),
                'lineTotalInCents' => $item->getLineTotalInCents(),
            ];
        }

        // Contexte scalaire uniquement ; la clé « email » est réservée par TemplatedEmail.
        $this->prepared[$order->getId()->toRfc4122()] = (new TemplatedEmail())
            ->from(Address::create($this->sender))
            ->to(new Address($user->getEmail(), $user->getFirstName().' '.$user->getLastName()))
            ->subject($this->translator->trans('confirmation.subject', ['reference' => $order->getReference()], 'emails', $locale))
            ->locale($locale)
            ->htmlTemplate('emails/order_confirmation.html.twig')
            ->textTemplate('emails/order_confirmation.txt.twig')
            ->context([
                'locale' => $locale,
                'reference' => $order->getReference(),
                'customerName' => $user->getFirstName(),
                'lines' => $lines,
                'totalInCents' => $order->getTotalInCents(),
                'orderUrl' => $this->urlGenerator->generate('app_order_show', ['id' => $order->getId()->toRfc4122(), '_locale' => $locale], UrlGeneratorInterface::ABSOLUTE_URL),
            ]);
    }

    public function sendPrepared(Order $order): void
    {
        $key = $order->getId()->toRfc4122();
        $message = $this->prepared[$key] ?? null;
        unset($this->prepared[$key]);

        if (null === $message) {
            return;
        }

        try {
            $this->mailer->send($message);
        } catch (TransportExceptionInterface $e) {
            // Le paiement est déjà validé : on journalise sans relancer.
            $this->logger->error('Échec de l\'envoi de la confirmation de commande {reference}', [
                'reference' => $order->getReference(),
                'exception' => $e,
            ]);
        }
    }

    public function discard(Order $order): void
    {
        unset($this->prepared[$order->getId()->toRfc4122()]);
    }

    public function reset(): void
    {
        $this->prepared = [];
    }
}
