<?php declare(strict_types = 1);

namespace App\Stripe;

/** Stripe prepared the invoice of a renewal and charges it in about an hour. */
final readonly class StripeRenewalDrafted
{
    public function __construct(public string $invoiceId, public string $sponsorshipId)
    {
    }
}
