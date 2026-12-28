<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsor\BillingDetails;
use App\Sponsor\SponsorId;
use App\Sponsorship\Plan;
use App\Sponsorship\SponsorshipId;
use App\Vat\VatTreatment;
use RuntimeException;
use Stripe\Invoice;
use Stripe\StripeClient;

/**
 * Every call has an idempotency key made of our ID, so that repeating it never creates a second object.
 *
 * The payment_method_types also keep out the wallets and local methods that are on in the Dashboard for others.
 */
final readonly class StripeSignupClient
{
    public function __construct(private StripeClient $stripe, private StripeTaxRateClient $taxRates)
    {
    }

    public function createCustomer(SponsorId $sponsorId, BillingDetails $billing): string
    {
        return $this->stripe->customers->create($this->customer($billing) + [
            'metadata' => StripeCatalog::METADATA + ['sponsor_id' => $sponsorId->toString()],
        ], ['idempotency_key' => 'customer-' . $sponsorId->toString()])->id;
    }

    public function updateCustomer(string $customerId, BillingDetails $billing): void
    {
        $this->stripe->customers->update($customerId, $this->customer($billing));
    }

    /** @return array{string, string} the ID of the subscription, and the client secret of its first payment */
    public function createSubscription(SponsorshipId $id, string $customerId, Plan $plan, VatTreatment $treatment): array
    {
        $subscription = $this->stripe->subscriptions->create([
            'customer' => $customerId,
            'items' => [[
                'price_data' => [
                    'currency' => 'eur',
                    'product' => StripeCatalog::product($plan->tier),
                    'unit_amount' => $plan->price(),
                    'recurring' => ['interval' => 'month', 'interval_count' => $plan->frequency->months()],
                ],
            ]],
            'default_tax_rates' => $this->taxRates->ids($treatment),
            'payment_behavior' => 'default_incomplete',
            'payment_settings' => [
                'payment_method_types' => ['card'],
                'save_default_payment_method' => 'on_subscription',
            ],
            'metadata' => $this->metadata($id, $treatment),
            'expand' => ['latest_invoice.confirmation_secret'],
        ], ['idempotency_key' => 'subscription-' . $id->toString()]);

        $invoice = $subscription->latest_invoice;
        if (!$invoice instanceof Invoice) {
            throw new RuntimeException('Stripe did not return the first invoice.');
        }

        return [$subscription->id, $this->clientSecret($invoice)];
    }

    /** @return string the client secret of the payment */
    public function createInvoice(SponsorshipId $id, string $customerId, int $netAmount, VatTreatment $treatment): string
    {
        $invoice = $this->stripe->invoices->create([
            'customer' => $customerId,
            'currency' => 'eur',
            // Stripe would otherwise retry a declined payment by itself
            'auto_advance' => false,
            'default_tax_rates' => $this->taxRates->ids($treatment),
            'payment_settings' => ['payment_method_types' => ['card']],
            'metadata' => $this->metadata($id, $treatment),
        ], ['idempotency_key' => 'invoice-' . $id->toString()]);
        $this->stripe->invoiceItems->create([
            'customer' => $customerId,
            'invoice' => $invoice->id,
            'price_data' => ['currency' => 'eur', 'product' => StripeCatalog::ONE_TIME_PRODUCT, 'unit_amount' => $netAmount],
        ], ['idempotency_key' => 'invoice-item-' . $id->toString()]);

        return $this->clientSecret($this->stripe->invoices->finalizeInvoice(
            $invoice->id,
            ['expand' => ['confirmation_secret']],
            ['idempotency_key' => 'invoice-finalize-' . $id->toString()],
        ));
    }

    /** @return array{name: string, email: string, address: array{line1: string, city: string, postal_code: string, country: string}} */
    private function customer(BillingDetails $billing): array
    {
        return [
            'name' => $billing->name,
            'email' => $billing->email,
            'address' => [
                'line1' => $billing->street,
                'city' => $billing->city,
                'postal_code' => $billing->postalCode,
                'country' => $billing->country,
            ],
        ];
    }

    private function clientSecret(Invoice $invoice): string
    {
        return $invoice->confirmation_secret->client_secret ?? throw new RuntimeException('Stripe did not return a client secret.');
    }

    /** @return array<string, string> */
    private function metadata(SponsorshipId $id, VatTreatment $treatment): array
    {
        return StripeCatalog::METADATA + [
            StripeCatalog::SPONSORSHIP_ID => $id->toString(),
            StripeCatalog::VAT_TREATMENT => $treatment->value,
        ];
    }
}
