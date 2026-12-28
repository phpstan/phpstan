<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Email\SendEndingEmail;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRepository;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Stripe\StripeClient;
use Stripe\Subscription;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/** Notices when we cancel or resume a sponsorship in the Stripe Dashboard. */
#[AsMessageHandler]
final readonly class StripeSubscriptionChangedHandler
{
    public function __construct(
        private SponsorshipRepository $sponsorships,
        private StripeClient $stripe,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    )
    {
    }

    public function __invoke(StripeSubscriptionChanged $message): void
    {
        $id = SponsorshipId::fromString($message->sponsorshipId);
        if (!$this->sponsorships->has($id)) {
            $this->logger->warning('A Stripe subscription changed for the unknown sponsorship {id}.', ['id' => $id->toString()]);

            return;
        }

        $subscription = $this->stripe->subscriptions->retrieve($message->subscriptionId);
        if ($subscription->status === Subscription::STATUS_CANCELED) {
            // it is over, and another webhook says why
            return;
        }

        $cancelledBy = StripeCatalog::cancelledBy($subscription);
        $now = $this->clock->now();
        $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->cancellationReported($cancelledBy, $now));
        $this->bus->dispatch(new SendEndingEmail($message->sponsorshipId));
    }
}
