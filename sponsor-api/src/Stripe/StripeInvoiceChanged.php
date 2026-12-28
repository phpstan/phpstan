<?php declare(strict_types = 1);

namespace App\Stripe;

/** Something happened to one of our invoices. The handler asks Stripe what. */
final readonly class StripeInvoiceChanged
{
    public function __construct(public string $invoiceId)
    {
    }
}
