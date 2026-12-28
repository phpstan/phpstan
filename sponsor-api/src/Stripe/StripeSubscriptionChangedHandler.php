<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Email\SendEndingEmail;
use App\Sponsorship\Period;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRepository;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stripe\StripeClient;
use Stripe\Subscription;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/** Notices when we cancel, resume or change a sponsorship in the Stripe Dashboard. */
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
        $item = $subscription->items->first() ?? throw new RuntimeException('The subscription is empty.');
        $plan = StripeCatalog::plan($item->price);
        if ($plan === null) {
            $this->logger->error('The Stripe subscription of sponsorship {id} has a price that belongs to no tier.', ['id' => $id->toString()]);
        }

        $period = new Period(new DateTimeImmutable('@' . $item->current_period_start), new DateTimeImmutable('@' . $item->current_period_end));
        $this->sponsorships->update($id, static function (Sponsorship $sponsorship) use ($subscription, $plan, $period, $cancelledBy, $now): void {
            // Stripe tells us again once a failed payment for the change arrives
            if ($plan !== null && $subscription->status === Subscription::STATUS_ACTIVE) {
                $sponsorship->changedInStripe($plan, $period, $now);
            }

            $sponsorship->cancellationReported($cancelledBy, $now);
        });
        $this->bus->dispatch(new SendEndingEmail($message->sponsorshipId));
    }
}
