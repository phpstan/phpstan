<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsorship\Initiator;
use Stripe\Invoice;
use Stripe\StripeClient;
use Stripe\Subscription;

final readonly class StripeCancellationClient
{
    public function __construct(private StripeClient $stripe, private StripeInvoiceClient $invoices)
    {
    }

    /** The subscription will not be renewed. Stripe refuses it while a change is scheduled. */
    public function cancel(string $subscriptionId): void
    {
        $this->stripe->subscriptions->update($subscriptionId, [
            'cancel_at_period_end' => true,
            'metadata' => [StripeCatalog::CANCELLED_BY => Initiator::Sponsor->value],
        ]);
    }

    public function resume(string $subscriptionId): void
    {
        $this->stripe->subscriptions->update($subscriptionId, [
            'cancel_at_period_end' => false,
            'metadata' => [StripeCatalog::CANCELLED_BY => ''],
        ]);
    }

    /**
     * Stops the payment of a renewal. Stripe would go on charging it even after the subscription ends.
     *
     * @return ?string the ID of the last invoice, which may have been paid in the meantime
     */
    public function stopRenewal(string $subscriptionId): ?string
    {
        $invoice = $this->stripe->subscriptions->retrieve($subscriptionId, ['expand' => ['latest_invoice']])->latest_invoice;
        if (!$invoice instanceof Invoice) {
            return null;
        }

        if ($invoice->status === Invoice::STATUS_DRAFT) {
            // a draft can be neither voided nor deleted
            $invoice = $this->stripe->invoices->finalizeInvoice($invoice->id, ['auto_advance' => false]);
        }

        // nothing can stop a debit that is on its way
        if ($invoice->status === Invoice::STATUS_OPEN && !$this->invoices->find($invoice->id)->isDebitSent) {
            $this->stripe->invoices->voidInvoice($invoice->id);
        }

        return $invoice->id;
    }

    public function end(string $subscriptionId): void
    {
        if ($this->stripe->subscriptions->retrieve($subscriptionId)->status !== Subscription::STATUS_CANCELED) {
            $this->stripe->subscriptions->cancel($subscriptionId);
        }
    }
}
