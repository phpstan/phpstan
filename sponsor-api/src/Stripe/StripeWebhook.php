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
        Event::INVOICE_FINALIZED,
        Event::INVOICE_PAID,
        Event::INVOICE_PAYMENT_FAILED,
        Event::INVOICE_PAYMENT_ACTION_REQUIRED,
        Event::INVOICE_VOIDED,
        Event::INVOICE_MARKED_UNCOLLECTIBLE,
        Event::CUSTOMER_SUBSCRIPTION_DELETED,
    ];

    /** @return StripeInvoiceChanged|StripeSubscriptionEnded|null null when the event is of no interest to us */
    public static function message(Event $event): StripeInvoiceChanged | StripeSubscriptionEnded | null
    {
        if (!in_array($event->type, self::EVENTS, true)) {
            return null;
        }

        $object = $event->data->object;
        if ($object instanceof Invoice && StripeCatalog::isOurs(StripeCatalog::invoiceMetadata($object))) {
            return new StripeInvoiceChanged($object->id);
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
}
