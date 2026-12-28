<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsorship\SponsorshipId;
use RuntimeException;
use Stripe\Exception\CardException;
use Stripe\Invoice;
use Stripe\SetupIntent;
use Stripe\StripeClient;

final readonly class StripePaymentMethodClient
{
    public function __construct(private StripeClient $stripe)
    {
    }

    /** @return string the client secret with which the browser saves a card */
    public function createSetup(string $subscriptionId, SponsorshipId $id): string
    {
        return $this->stripe->setupIntents->create([
            'customer' => $this->customerId($subscriptionId),
            'allowed_payment_method_types' => ['card'],
            'usage' => 'off_session',
            'metadata' => StripeCatalog::METADATA + [StripeCatalog::SPONSORSHIP_ID => $id->toString()],
        ])->client_secret ?? throw new RuntimeException('Stripe did not return a client secret.');
    }

    /** @return ?string the ID of the card that the sponsor saved last */
    public function findSaved(string $subscriptionId, SponsorshipId $id): ?string
    {
        // the newest first
        foreach ($this->stripe->setupIntents->all(['customer' => $this->customerId($subscriptionId)])->autoPagingIterator() as $setup) {
            if ($setup->status === SetupIntent::STATUS_SUCCEEDED && (StripeCatalog::metadata($setup->metadata)[StripeCatalog::SPONSORSHIP_ID] ?? null) === $id->toString()) {
                return is_string($setup->payment_method) ? $setup->payment_method : $setup->payment_method?->id;
            }
        }

        return null;
    }

    public function useFor(string $subscriptionId, string $cardId): void
    {
        $this->stripe->subscriptions->update($subscriptionId, ['default_payment_method' => $cardId]);
    }

    /** The invoice of a renewal that a card has not paid. */
    public function dueRenewal(string $subscriptionId): ?Invoice
    {
        $invoice = $this->stripe->subscriptions->retrieve($subscriptionId, ['expand' => ['latest_invoice']])->latest_invoice;

        return $invoice instanceof Invoice && $invoice->status === Invoice::STATUS_OPEN && $invoice->billing_reason === 'subscription_cycle' ? $invoice : null;
    }

    /** @return ?string the client secret of the payment when it needs the sponsor, null when it is paid */
    public function pay(string $invoiceId, string $cardId): ?string
    {
        try {
            $this->stripe->invoices->pay($invoiceId, ['payment_method' => $cardId, 'off_session' => false]);

            return null;
        } catch (CardException) {
            return $this->stripe->invoices->retrieve($invoiceId, ['expand' => ['confirmation_secret']])->confirmation_secret->client_secret
                ?? throw new RuntimeException('Stripe did not return a client secret.');
        }
    }

    private function customerId(string $subscriptionId): string
    {
        $customer = $this->stripe->subscriptions->retrieve($subscriptionId)->customer;

        return is_string($customer) ? $customer : $customer->id;
    }
}
