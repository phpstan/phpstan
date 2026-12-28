<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Email\SendEndingEmail;
use App\Stripe\StripePaymentMethodClient;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsMessageHandler]
final readonly class EndUnpaidRenewalHandler
{
    public function __construct(
        private SponsorshipRepository $sponsorships,
        private StripePaymentMethodClient $stripe,
        private CancellationHandler $cancellations,
        private MessageBusInterface $bus,
    )
    {
    }

    public function __invoke(EndUnpaidRenewal $message): void
    {
        $id = SponsorshipId::fromString($message->sponsorshipId);
        $sponsorship = $this->sponsorships->load($id);
        if ($sponsorship->isDebitSent() || $this->stripe->dueRenewal($sponsorship->stripeSubscriptionId())?->next_payment_attempt !== null) {
            return;
        }

        $this->cancellations->endUnpaid($id, EndReason::NotPaid);
        $this->bus->dispatch(new SendEndingEmail($id->toString()));
    }
}
