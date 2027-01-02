<?php declare(strict_types = 1);

namespace App\Stripe;

/** Something happened to a refund or a dispute of the payment, which may belong to PHPStan Pro. */
final readonly class StripeMoneyReturned
{
    public function __construct(public string $paymentIntentId)
    {
    }
}
