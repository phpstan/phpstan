<?php declare(strict_types = 1);

namespace App\Queue;

use App\Invoicing\IssueCreditNote;
use App\Invoicing\IssueInvoice;
use App\Invoicing\SyncTransfer;
use App\Payment\AbandonOneTimePayment;
use App\Payment\GiveUpDebit;
use App\Sponsorship\CheckRenewal;
use App\Sponsorship\EndUnpaidRenewal;
use App\Stripe\StripeInvoiceChanged;
use App\Stripe\StripeMoneyReturned;
use App\Stripe\StripePaymentChanged;
use App\Stripe\StripeRenewalDrafted;
use App\Stripe\StripeSubscriptionChanged;
use App\Stripe\StripeSubscriptionEnded;

/** The queue handles the messages of one group one at a time, in the order they were sent. A message that fails holds up its group, not the others. */
final readonly class MessageGroup
{
    /** Many of these do not say which sponsorship they are about, and there are few of them. */
    private const string STRIPE = 'stripe';

    public static function of(object $message): string
    {
        return match (true) {
            // Fakturoid would accept two invoices for one payment
            $message instanceof IssueInvoice, $message instanceof IssueCreditNote => $message->paymentId,
            $message instanceof SyncTransfer => $message->sponsorshipId,
            $message instanceof AbandonOneTimePayment,
            $message instanceof CheckRenewal,
            $message instanceof EndUnpaidRenewal,
            $message instanceof GiveUpDebit,
            $message instanceof StripeInvoiceChanged,
            $message instanceof StripeMoneyReturned,
            $message instanceof StripePaymentChanged,
            $message instanceof StripeRenewalDrafted,
            $message instanceof StripeSubscriptionChanged,
            $message instanceof StripeSubscriptionEnded => self::STRIPE,
            // an email is sent once only if its message is never handled twice at the same time
            default => hash('xxh128', serialize($message)),
        };
    }
}
