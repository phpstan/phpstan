<?php declare(strict_types = 1);

namespace App\Sponsor;

final readonly class PaymentMethodResponse
{
    /** @param string $brand as Stripe calls it, such as "visa" */
    public function __construct(public string $brand, public string $lastFour, public int $expiryMonth, public int $expiryYear)
    {
    }
}
