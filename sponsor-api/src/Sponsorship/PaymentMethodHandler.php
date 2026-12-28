<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsor\SponsorId;
use App\Stripe\StripeInvoiceChanged;
use App\Stripe\StripeInvoiceChangedHandler;
use App\Stripe\StripePaymentMethodClient;
use App\Stripe\StripeSubscriptionChanged;
use App\Stripe\StripeSubscriptionChangedHandler;

/** Replaces the card of the running sponsorship, and pays for an overdue renewal with it. */
final readonly class PaymentMethodHandler
{
    public function __construct(
        private SponsorshipRepository $sponsorships,
        private StripePaymentMethodClient $stripe,
        private StripeInvoiceChangedHandler $invoiceChanged,
        private StripeSubscriptionChangedHandler $subscriptionChanged,
    )
    {
    }

    public function start(SponsorId $sponsorId): PaymentMethodFormResponse
    {
        $id = $this->sponsorships->findRunning($sponsorId);
        $subscriptionId = $this->subscriptionId($id);

        return new PaymentMethodFormResponse($this->stripe->createSetup($subscriptionId, $id), $this->stripe->dueRenewal($subscriptionId)?->amount_remaining);
    }

    /** @return ?string the client secret when the bank wants a confirmation of the overdue payment or refused it, null when all is done */
    public function useSaved(SponsorId $sponsorId): ?string
    {
        $id = $this->sponsorships->findRunning($sponsorId);
        $subscriptionId = $this->subscriptionId($id);
        $card = $this->stripe->findSaved($subscriptionId, $id) ?? throw new SponsorshipRefused('No card was saved.');
        $this->stripe->useFor($subscriptionId, $card);
        // the portal shows the result without waiting for the webhooks
        ($this->subscriptionChanged)(new StripeSubscriptionChanged($subscriptionId, $id->toString()));

        $due = $this->stripe->dueRenewal($subscriptionId);
        if ($due === null) {
            return null;
        }

        $clientSecret = $this->stripe->pay($due->id, $card);
        ($this->invoiceChanged)(new StripeInvoiceChanged($due->id));

        return $clientSecret;
    }

    private function subscriptionId(SponsorshipId $id): string
    {
        $sponsorship = $this->sponsorships->load($id);
        if ($sponsorship->isPaidByTransfer()) {
            throw new SponsorshipRefused('The sponsorship is paid by bank transfer.');
        }

        return $sponsorship->stripeSubscriptionId();
    }
}
