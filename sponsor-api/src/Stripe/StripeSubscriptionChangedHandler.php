<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Email\SendEndingEmail;
use App\Infrastructure\Database\Transaction;
use App\Sponsor\Sponsor;
use App\Sponsorship\Period;
use App\Sponsorship\Sponsorship;
use App\Sponsorship\SponsorshipId;
use App\Sponsorship\SponsorshipRepository;
use DateTimeImmutable;
use Patchlevel\EventSourcing\Repository\Repository;
use Patchlevel\EventSourcing\Repository\RepositoryManager;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stripe\PaymentMethod;
use Stripe\StripeClient;
use Stripe\Subscription;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;

/** Notices when we cancel, resume or change a sponsorship in the Stripe Dashboard, and which card pays for it. */
#[AsMessageHandler]
final readonly class StripeSubscriptionChangedHandler
{
    /** @var Repository<Sponsor> */
    private Repository $sponsors;

    public function __construct(
        RepositoryManager $repositories,
        private Transaction $transaction,
        private SponsorshipRepository $sponsorships,
        private StripeClient $stripe,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    )
    {
        $this->sponsors = $repositories->get(Sponsor::class);
    }

    public function __invoke(StripeSubscriptionChanged $message): void
    {
        $id = SponsorshipId::fromString($message->sponsorshipId);
        if (!$this->sponsorships->has($id)) {
            $this->logger->warning('A Stripe subscription changed for the unknown sponsorship {id}.', ['id' => $id->toString()]);

            return;
        }

        $subscription = $this->stripe->subscriptions->retrieve($message->subscriptionId, ['expand' => ['default_payment_method']]);
        if ($subscription->status === Subscription::STATUS_CANCELED) {
            // it is over, and another webhook says why
            return;
        }

        $this->recordCard($id, $subscription->default_payment_method);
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

    private function recordCard(SponsorshipId $id, PaymentMethod | string | null $method): void
    {
        $card = $method instanceof PaymentMethod ? StripePaymentMethod::fromStripe($method) : null;
        if ($card === null) {
            return;
        }

        $sponsorId = $this->sponsorships->load($id)->sponsorId();
        $this->transaction->run(function () use ($sponsorId, $card): void {
            $sponsor = $this->sponsors->load($sponsorId);
            $sponsor->paymentMethodChanged($card);
            $sponsor->cardUpdatedByBank($card);
            $this->sponsors->save($sponsor);
        });
    }
}
