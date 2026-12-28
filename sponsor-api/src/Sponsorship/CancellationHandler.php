<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Email\SendEndingEmail;
use App\Invoicing\SyncTransfer;
use App\Sponsor\SponsorId;
use App\Stripe\StripeCancellationClient;
use App\Stripe\StripeChangeClient;
use App\Stripe\StripeInvoiceChanged;
use App\Stripe\StripeInvoiceChangedHandler;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/** Cancels the running sponsorship, or takes that back. */
final readonly class CancellationHandler
{
    public function __construct(
        private SponsorshipRepository $sponsorships,
        private ChangeHandler $changes,
        private StripeChangeClient $stripeChanges,
        private StripeCancellationClient $stripe,
        private StripeInvoiceChangedHandler $invoiceChanged,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
    )
    {
    }

    public function cancel(SponsorId $sponsorId): void
    {
        $id = $this->sponsorships->findRunning($sponsorId);
        $now = $this->clock->now();
        if ($this->sponsorships->load($id)->isPaidByTransfer()) {
            $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->cancel(Initiator::Sponsor, $now));
            $this->bus->dispatch(new SyncTransfer($id->toString()));
        } else {
            $this->cancelInStripe($id);
        }

        $this->bus->dispatch(new SendEndingEmail($id->toString()));
    }

    public function resume(SponsorId $sponsorId): void
    {
        $id = $this->sponsorships->findRunning($sponsorId);
        $now = $this->clock->now();
        $sponsorship = $this->sponsorships->load($id);
        // only asks whether it is possible, because nothing is saved
        $sponsorship->resume($now);
        if (!$sponsorship->isPaidByTransfer()) {
            $this->stripe->resume($sponsorship->stripeSubscriptionId());
        }

        // the webhook may have been faster
        $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->cancellationReported(null, $now));
        if ($sponsorship->isPaidByTransfer()) {
            $this->bus->dispatch(new SyncTransfer($id->toString()));
        }
    }

    /**
     * Ends a sponsorship whose renewal is not paid.
     *
     * @return bool false when the last attempt to charge it has succeeded
     */
    public function endUnpaid(SponsorshipId $id, EndReason $reason): bool
    {
        $subscriptionId = $this->sponsorships->load($id)->stripeSubscriptionId();
        $invoiceId = $this->stripe->stopRenewal($subscriptionId);
        if ($invoiceId !== null) {
            ($this->invoiceChanged)(new StripeInvoiceChanged($invoiceId));
        }

        if (!$this->sponsorships->load($id)->isRenewing($this->clock->now())) {
            return false;
        }

        $this->stripe->end($subscriptionId);
        $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->end($reason));

        return true;
    }

    /** Each step may be repeated, and the sponsorship runs until the last one, so that the sponsor can try again. */
    private function cancelInStripe(SponsorshipId $id): void
    {
        $now = $this->clock->now();
        // only asks whether it is possible, because nothing is saved
        $this->sponsorships->load($id)->cancel(Initiator::Sponsor, $now);
        $this->changes->stopUnpaidUpgrade($id);
        $subscriptionId = $this->sponsorships->load($id)->stripeSubscriptionId();
        if ($this->sponsorships->load($id)->isRenewing($now) && $this->endUnpaid($id, EndReason::Cancelled)) {
            return;
        }

        $this->stripeChanges->unschedule($subscriptionId);
        $this->stripe->cancel($subscriptionId);
        $this->sponsorships->update($id, static fn (Sponsorship $sponsorship) => $sponsorship->cancel(Initiator::Sponsor, $now));
    }
}
