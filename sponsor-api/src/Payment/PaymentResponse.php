<?php declare(strict_types = 1);

namespace App\Payment;

/** What the browser needs to finish a payment. */
final readonly class PaymentResponse
{
    /** @param ?string $clientSecret for Stripe.js, null when there is nothing to pay or to confirm now */
    public function __construct(public ?string $clientSecret)
    {
    }
}
