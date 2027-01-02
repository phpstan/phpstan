<?php declare(strict_types = 1);

namespace App\Stripe;

/** A finalized invoice. Drafts send no webhook that we handle. */
enum StripeInvoiceStatus: string
{
    case Open = 'open';
    case Paid = 'paid';
    case Void = 'void';
    /** Written off. It can still be paid. */
    case Uncollectible = 'uncollectible';
}
