<?php declare(strict_types = 1);

namespace App\Stripe;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final readonly class StripePaymentChangedHandler
{
    public function __construct(private StripeInvoiceClient $stripe, private MessageBusInterface $bus)
    {
    }

    public function __invoke(StripePaymentChanged $message): void
    {
        $invoiceId = $this->stripe->findOurs($message->paymentIntentId);
        if ($invoiceId !== null) {
            $this->bus->dispatch(new StripeInvoiceChanged($invoiceId));
        }
    }
}
