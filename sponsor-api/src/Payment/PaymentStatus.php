<?php declare(strict_types = 1);

namespace App\Payment;

enum PaymentStatus
{
    case Requested;
    /** A SEPA debit is on its way, which takes days. */
    case Processing;
    case Failed;
    case Succeeded;
    /** Voided or written off. Stripe can still collect an invoice that was written off. */
    case Abandoned;
}
