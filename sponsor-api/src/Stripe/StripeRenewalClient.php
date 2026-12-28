<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Vat\VatTreatment;
use RuntimeException;
use Stripe\Exception\CardException;
use Stripe\Invoice;
use Stripe\StripeClient;

final readonly class StripeRenewalClient
{
    public function __construct(private StripeClient $stripe, private StripeTaxRateClient $taxRates)
    {
    }

    /**
     * Sets the VAT of a drafted invoice and of the renewals after it. The draft has its own copy of what the
     * subscription said when it was created.
     *
     * @return bool false when the invoice can no longer be changed
     */
    public function setVat(string $invoiceId, VatTreatment $treatment): bool
    {
        $invoice = $this->stripe->invoices->retrieve($invoiceId);
        if ($invoice->status !== Invoice::STATUS_DRAFT) {
            // collectDebit() finalizes it only after its VAT was set
            return $invoice->status === Invoice::STATUS_OPEN && $invoice->auto_advance === false;
        }

        $subscription = $invoice->parent->subscription_details->subscription ?? throw new RuntimeException('The invoice has no subscription.');
        $rates = $this->taxRates->ids($treatment);
        $vat = [
            // null removes them
            'default_tax_rates' => $rates === [] ? null : $rates,
            'metadata' => [StripeCatalog::VAT_TREATMENT => $treatment->value],
        ];
        $updated = $this->stripe->subscriptions->update(is_string($subscription) ? $subscription : $subscription->id, $vat);
        if ($updated->schedule !== null) {
            // it has just changed the plan, and would keep the subscription from being cancelled or changed again
            $this->stripe->subscriptionSchedules->release(is_string($updated->schedule) ? $updated->schedule : $updated->schedule->id);
        }

        $this->stripe->invoices->update($invoiceId, $vat);

        return true;
    }

    /**
     * Charges a renewal paid by SEPA debit, before Stripe does it by itself. When a debit that Stripe sent fails, Stripe
     * cancels the subscription at once, and the sponsor could not pay in another way.
     */
    public function collectDebit(string $invoiceId): void
    {
        $invoice = $this->stripe->invoices->retrieve($invoiceId);
        if ($invoice->payment_settings->payment_method_types !== ['sepa_debit']) {
            return;
        }

        if ($invoice->status === Invoice::STATUS_DRAFT) {
            $invoice = $this->stripe->invoices->finalizeInvoice($invoiceId, ['auto_advance' => false]);
        }

        if ($invoice->status !== Invoice::STATUS_OPEN || $invoice->attempted) {
            return;
        }

        try {
            $this->stripe->invoices->pay($invoiceId, ['off_session' => true]);
        } catch (CardException) {
            // a webhook reports it, like a debit that fails later
        }
    }

    /** What the subscription charges until setVat() changes it. */
    public function chargedVat(string $subscriptionId): VatTreatment
    {
        $metadata = StripeCatalog::metadata($this->stripe->subscriptions->retrieve($subscriptionId)->metadata);

        return VatTreatment::from($metadata[StripeCatalog::VAT_TREATMENT] ?? '');
    }
}
