<?php declare(strict_types = 1);

namespace App\Payment;

/** Nobody has paid a one-time sponsorship for a day. Stripe does the same for the first payment of a subscription by itself. */
final readonly class AbandonOneTimePayment
{
    public function __construct(public string $sponsorshipId)
    {
    }
}
