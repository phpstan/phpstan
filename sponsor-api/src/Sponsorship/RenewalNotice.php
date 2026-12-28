<?php declare(strict_types = 1);

namespace App\Sponsorship;

use App\Sponsor\PaymentMethod;
use DateTimeImmutable;

/** What a sponsor should know before Stripe charges the next period. */
enum RenewalNotice
{
    case CardExpires;
    case Renews;

    /** @param bool $addsVat whether the VAT notice tells the sponsor about this payment, or waits for VIES */
    public static function of(Plan $plan, ?PaymentMethod $method, bool $addsVat, DateTimeImmutable $renewsOn): ?self
    {
        return match (true) {
            $method?->isExpired($renewsOn) === true => self::CardExpires,
            // a monthly payment surprises nobody
            $addsVat, $plan->frequency === Frequency::Monthly => null,
            default => self::Renews,
        };
    }
}
