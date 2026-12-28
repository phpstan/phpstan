<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsor\PaymentMethod;
use Stripe\PaymentMethod as StripeObject;

final readonly class StripePaymentMethod
{
    /** @return ?PaymentMethod null when it is not a card */
    public static function fromStripe(StripeObject $method): ?PaymentMethod
    {
        $card = $method->card;

        return $card === null ? null : PaymentMethod::card($method->id, $card->brand, $card->last4, $card->exp_month, $card->exp_year);
    }
}
