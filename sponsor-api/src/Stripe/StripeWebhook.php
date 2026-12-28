<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsorship\EndReason;
use Stripe\Dispute;
use Stripe\Event;
use Stripe\Invoice;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\Subscription;

/** Turns Stripe's event into our message. PHPStan Pro uses the same account, so most events are not about sponsorships. */
final readonly class StripeWebhook
{
    /** What the webhook endpoint in Stripe is subscribed to. */
    public const array EVENTS = [
        Event::INVOICE_CREATED,
        Event::INVOICE_FINALIZED,
        Event::INVOICE_PAID,
        Event::INVOICE_PAYMENT_FAILED,
        Event::INVOICE_PAYMENT_ACTION_REQUIRED,
        Event::INVOICE_VOIDED,
        Event::INVOICE_MARKED_UNCOLLECTIBLE,
        Event::CUSTOMER_SUBSCRIPTION_UPDATED,
        Event::CUSTOMER_SUBSCRIPTION_DELETED,
        Event::PAYMENT_INTENT_PROCESSING,
        Event::REFUND_CREATED,
        Event::REFUND_UPDATED,
        Event::REFUND_FAILED,
        Event::CHARGE_DISPUTE_CREATED,
        Event::CHARGE_DISPUTE_CLOSED,
    ];

    /** @return StripeInvoiceChanged|StripeMoneyReturned|StripePaymentChanged|StripeRenewalDrafted|StripeSubscriptionChanged|StripeSubscriptionEnded|null null when the event is of no interest to us */
    public static function message(Event $event): StripeInvoiceChanged | StripeMoneyReturned | StripePaymentChanged | StripeRenewalDrafted | StripeSubscriptionChanged | StripeSubscriptionEnded | null
    {
        if (!in_array($event->type, self::EVENTS, true)) {
            return null;
        }

        $object = $event->data->object;
        if ($object instanceof Invoice) {
            return self::invoiceMessage($event->type, $object);
        }

        if ($object instanceof PaymentIntent) {
            return new StripePaymentChanged($object->id);
        }

        if ($object instanceof Refund || $object instanceof Dispute) {
            $payment = $object->payment_intent;

            return $payment === null ? null : new StripeMoneyReturned(is_string($payment) ? $payment : $payment->id);
        }

        return $object instanceof Subscription ? self::subscriptionMessage($event->type, $object) : null;
    }

    private static function subscriptionMessage(string $type, Subscription $subscription): StripeSubscriptionChanged | StripeSubscriptionEnded | null
    {
        $metadata = StripeCatalog::metadata($subscription->metadata);
        if (!StripeCatalog::isOurs($metadata)) {
            return null;
        }

        $sponsorshipId = $metadata[StripeCatalog::SPONSORSHIP_ID] ?? '';
        if ($type === Event::CUSTOMER_SUBSCRIPTION_UPDATED) {
            return new StripeSubscriptionChanged($subscription->id, $sponsorshipId);
        }

        return new StripeSubscriptionEnded($sponsorshipId, match ($subscription->cancellation_details?->reason) {
            'payment_failed' => EndReason::NotPaid,
            'payment_disputed' => EndReason::DisputeLost,
            default => EndReason::Cancelled,
        });
    }

    private static function invoiceMessage(string $type, Invoice $invoice): StripeInvoiceChanged | StripeRenewalDrafted | null
    {
        $metadata = StripeCatalog::invoiceMetadata($invoice);
        // a downgrade that we make in the Dashboard may only leave a credit for the next invoice
        if (!StripeCatalog::isOurs($metadata) || $invoice->total <= 0) {
            return null;
        }

        if ($type !== Event::INVOICE_CREATED) {
            return new StripeInvoiceChanged($invoice->id);
        }

        // all others are finalized as they are created
        return $invoice->billing_reason === 'subscription_cycle'
            ? new StripeRenewalDrafted($invoice->id, $metadata[StripeCatalog::SPONSORSHIP_ID] ?? '')
            : null;
    }
}
