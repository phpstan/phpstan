<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Payment\Debit;
use App\Payment\PaymentId;
use App\Sponsorship\SponsorshipId;
use RuntimeException;
use Stripe\Charge;
use Stripe\Dispute;
use Stripe\Invoice;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\StripeClient;
use Stripe\StripeObject;

final readonly class StripeInvoiceClient
{
    public function __construct(private StripeClient $stripe)
    {
    }

    public function find(string $id): StripeInvoice
    {
        return StripeInvoice::fromStripe($this->stripe->invoices->retrieve($id), $this->payment($id));
    }

    private function payment(string $id): ?PaymentIntent
    {
        $payment = null;
        $payments = $this->stripe->invoicePayments->all(['invoice' => $id, 'expand' => ['data.payment.payment_intent.latest_charge']]);
        foreach ($payments as $invoicePayment) {
            if ($invoicePayment->is_default) {
                $payment = $invoicePayment->payment['payment_intent'] ?? null;
            }
        }

        return $payment instanceof PaymentIntent ? $payment : null;
    }

    /** @return ?string the ID of the invoice that the payment is for, null when it is not ours */
    public function findOurs(string $paymentIntentId): ?string
    {
        $payments = $this->stripe->invoicePayments->all([
            'payment' => ['type' => 'payment_intent', 'payment_intent' => $paymentIntentId],
            'expand' => ['data.invoice'],
        ]);
        foreach ($payments as $invoicePayment) {
            $invoice = $invoicePayment->invoice;
            if ($invoice instanceof Invoice && StripeCatalog::isOurs(StripeCatalog::invoiceMetadata($invoice))) {
                return $invoice->id;
            }
        }

        return null;
    }

    /** @return list<Refund> */
    public function refunds(string $paymentIntentId): array
    {
        return iterator_to_array($this->stripe->refunds->all(['payment_intent' => $paymentIntentId])->autoPagingIterator(), false);
    }

    /** @return list<Dispute> */
    public function disputes(string $paymentIntentId): array
    {
        return iterator_to_array($this->stripe->disputes->all(['payment_intent' => $paymentIntentId])->autoPagingIterator(), false);
    }

    public function void(string $id): void
    {
        if ($this->stripe->invoices->retrieve($id)->status === Invoice::STATUS_OPEN) {
            $this->stripe->invoices->voidInvoice($id);
        }
    }

    public function debit(PaymentId $id): Debit
    {
        $charge = $this->payment($id->toString())?->latest_charge;
        $debit = $charge instanceof Charge ? $charge->payment_method_details['sepa_debit'] ?? null : null;
        $lastFour = $debit instanceof StripeObject ? $debit['last4'] : null;
        $mandateId = $debit instanceof StripeObject ? $debit['mandate'] : null;
        $mandate = is_string($mandateId) ? $this->stripe->mandates->retrieve($mandateId)->payment_method_details['sepa_debit'] ?? null : null;
        $reference = $mandate instanceof StripeObject ? $mandate['reference'] : null;
        if (!is_string($lastFour) || !is_string($reference)) {
            throw new RuntimeException(sprintf('Invoice %s is not paid by a SEPA debit.', $id->toString()));
        }

        return new Debit($lastFour, $reference);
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
