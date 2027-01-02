<?php declare(strict_types = 1);

namespace App\Stripe;

use App\Sponsor\PaymentMethod;
use Stripe\PaymentMethod as StripeObject;

final readonly class StripePaymentMethod
{
    /** @return ?PaymentMethod null for what we do not offer */
    public static function fromStripe(StripeObject $method): ?PaymentMethod
    {
        $card = $method->type === 'card' ? $method->card : null;
        $debit = $method->type === 'sepa_debit' ? $method->sepa_debit : null;

        return match (true) {
            $card !== null => PaymentMethod::card($method->id, $card->brand, $card->last4, $card->exp_month, $card->exp_year),
            $debit !== null => PaymentMethod::sepaDebit($method->id, $debit->last4 ?? ''),
            default => null,
        };
    }
}
