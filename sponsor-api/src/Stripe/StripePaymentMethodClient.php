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

    /** @return string the client secret with which the browser saves a card or an IBAN */
    public function createSetup(string $subscriptionId, SponsorshipId $id, bool $allowsDebit): string
    {
        return $this->stripe->setupIntents->create([
            'customer' => $this->customerId($subscriptionId),
            'allowed_payment_method_types' => $allowsDebit ? ['card', 'sepa_debit'] : ['card'],
            'usage' => 'off_session',
            'metadata' => StripeCatalog::METADATA + [StripeCatalog::SPONSORSHIP_ID => $id->toString()],
        ])->client_secret ?? throw new RuntimeException('Stripe did not return a client secret.');
    }

    /** @return ?string the ID of what the sponsor saved last */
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

    /** @param bool $isDebitSent whether a debit from the previous account is on its way */
    public function useFor(string $subscriptionId, string $methodId, bool $isDebitSent): void
    {
        $this->stripe->subscriptions->update($subscriptionId, [
            'default_payment_method' => $methodId,
            'payment_settings' => [
                'payment_method_types' => [$this->stripe->paymentMethods->retrieve($methodId)->type],
                // once the debit arrives, Stripe would go back to its account
                'save_default_payment_method' => $isDebitSent ? 'off' : 'on_subscription',
            ],
        ]);
    }

    /** The invoice of a renewal that is not paid. */
    public function dueRenewal(string $subscriptionId): ?Invoice
    {
        $invoice = $this->stripe->subscriptions->retrieve($subscriptionId, ['expand' => ['latest_invoice']])->latest_invoice;

        return $invoice instanceof Invoice && $invoice->status === Invoice::STATUS_OPEN && $invoice->billing_reason === 'subscription_cycle' ? $invoice : null;
    }

    /** @return ?string the client secret of the payment when it needs the sponsor, null when it is paid or a debit is on its way */
    public function pay(string $invoiceId, string $methodId): ?string
    {
        try {
            // off-session, because the sponsor has just confirmed this card, and most banks then do not ask again
            $this->stripe->invoices->pay($invoiceId, ['payment_method' => $methodId, 'off_session' => true]);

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
