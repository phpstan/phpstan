<?php declare(strict_types = 1);

namespace App\Sponsor;

use App\Payment\PaymentMethodType;

final readonly class PaymentMethodResponse
{
    /**
     * @param string $lastFour digits of the card or of the IBAN
     * @param ?string $brand of a card as Stripe calls it, such as "visa"
     */
    public function __construct(
        public PaymentMethodType $type,
        public string $lastFour,
        public ?string $brand,
        public ?int $expiryMonth,
        public ?int $expiryYear,
    )
    {
    }
}
