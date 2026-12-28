<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Payment\PaymentId;
use App\Sponsorship\SponsorshipId;
use Stripe\Invoice;
use Stripe\PaymentIntent;
use Stripe\StripeClient;

final readonly class StripeInvoiceClient
{
    public function __construct(private StripeClient $stripe)
    {
    }

    public function find(string $id): StripeInvoice
    {
        $invoice = $this->stripe->invoices->retrieve($id);
        $payment = null;
        $payments = $this->stripe->invoicePayments->all(['invoice' => $id, 'expand' => ['data.payment.payment_intent.latest_charge']]);
        foreach ($payments as $invoicePayment) {
            if ($invoicePayment->is_default) {
                $payment = $invoicePayment->payment['payment_intent'] ?? null;
            }
        }

        return StripeInvoice::fromStripe($invoice, $payment instanceof PaymentIntent ? $payment : null);
    }

    /**
     * Makes sure that the invoice of a one-time sponsorship can no longer be paid.
     *
     * @return ?string its ID, null when Stripe has none
     */
    public function voidOneTime(string $customerId, SponsorshipId $id): ?string
    {
        foreach ($this->stripe->invoices->all(['customer' => $customerId])->autoPagingIterator() as $invoice) {
            if ((StripeCatalog::metadata($invoice->metadata)[StripeCatalog::SPONSORSHIP_ID] ?? null) !== $id->toString()) {
                continue;
            }

            if ($invoice->status === Invoice::STATUS_DRAFT) {
                // the signup was interrupted before anybody could pay it
                $this->stripe->invoices->delete($invoice->id);

                return null;
            }

            if ($invoice->status === Invoice::STATUS_OPEN) {
                $this->stripe->invoices->voidInvoice($invoice->id);
            }

            return $invoice->id;
        }

        return null;
    }

    /** The payout report of PHPStan Pro reads the number from this key. */
    public function shareInvoiceNumber(PaymentId $id, string $number): void
    {
        $this->stripe->invoices->update($id->toString(), ['metadata' => ['fakturoid_number' => $number]]);
    }
}
