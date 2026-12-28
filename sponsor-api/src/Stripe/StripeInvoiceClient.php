<?php declare(strict_types = 1);

namespace App\Stripe;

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
}
