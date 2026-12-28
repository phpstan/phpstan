<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsorship\EndReason;
use Stripe\Event;
use Stripe\Invoice;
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
        Event::CUSTOMER_SUBSCRIPTION_DELETED,
    ];

    /** @return StripeInvoiceChanged|StripeRenewalDrafted|StripeSubscriptionEnded|null null when the event is of no interest to us */
    public static function message(Event $event): StripeInvoiceChanged | StripeRenewalDrafted | StripeSubscriptionEnded | null
    {
        if (!in_array($event->type, self::EVENTS, true)) {
            return null;
        }

        $object = $event->data->object;
        if ($object instanceof Invoice) {
            return self::invoiceMessage($event->type, $object);
        }

        if ($object instanceof Subscription && StripeCatalog::isOurs(StripeCatalog::metadata($object->metadata))) {
            return new StripeSubscriptionEnded(
                StripeCatalog::metadata($object->metadata)[StripeCatalog::SPONSORSHIP_ID] ?? '',
                match ($object->cancellation_details?->reason) {
                    'payment_failed' => EndReason::NotPaid,
                    'payment_disputed' => EndReason::DisputeLost,
                    default => EndReason::Cancelled,
                },
            );
        }

        return null;
    }

    private static function invoiceMessage(string $type, Invoice $invoice): StripeInvoiceChanged | StripeRenewalDrafted | null
    {
        $metadata = StripeCatalog::invoiceMetadata($invoice);
        if (!StripeCatalog::isOurs($metadata)) {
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
