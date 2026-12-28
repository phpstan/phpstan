<?php declare(strict_types = 1);

namespace App\Stripe;

/** Something happened to a payment, which does not say whether it is ours. */
final readonly class StripePaymentChanged
{
    public function __construct(public string $paymentIntentId)
    {
    }
}
